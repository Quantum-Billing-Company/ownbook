<?php

namespace App\Support;

use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Receives a video in small pieces, so the host's upload_max_filesize and post_max_size
 * don't limit its size, and an upload that was cut off goes on where it stopped.
 *
 * Pieces are added to storage/app/private/video-uploads/<id>.part, outside the web
 * folder. When the post is saved, take() checks the file and moves it to public/uploads,
 * where the web server itself sends it: visitors stream only the part they watch (HTTP
 * range requests) and PHP is not involved. Uploads never posted are removed after 2 days.
 */
class VideoUpload
{
    public const MAX = 4 * 1024 * 1024 * 1024;

    protected const KEEP_SECONDS = 2 * 86400;

    /** Space left free on the disk for the rest of the site. */
    protected const SPARE = 100 * 1024 * 1024;

    protected function __construct(public readonly string $id, public readonly string $name, public readonly int $size) {}

    public static function start(string $name, int $size): self
    {
        if ($size > self::MAX) {
            throw new InvalidArgumentException(__('Videos can be up to :size GB.', ['size' => self::maxGb()]));
        }

        $dir = self::dir();
        if (! is_dir($dir) && ! @mkdir($dir, 0755, true) && ! is_dir($dir)) {
            throw new InvalidArgumentException(__('The storage folder is not writable.'));
        }
        self::prune();

        $free = function_exists('disk_free_space') ? @disk_free_space($dir) : false;
        if ($free !== false && $free < $size + self::SPARE) {
            throw new InvalidArgumentException(__('There is not enough disk space on the server for this video.'));
        }

        $name = trim(str_replace(["\0", '/', '\\'], '', $name)) ?: 'video';
        $upload = new self(Str::random(40), Str::limit($name, 180, ''), $size);
        if (@file_put_contents($upload->part(), '') === false
            || @file_put_contents($upload->info(), json_encode(['name' => $upload->name, 'size' => $size], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)) === false) {
            throw new InvalidArgumentException(__('The storage folder is not writable.'));
        }

        return $upload;
    }

    public static function find(?string $id): ?self
    {
        if (! is_string($id) || ! preg_match('/^[A-Za-z0-9]{40}$/D', $id)) {
            return null;
        }
        $info = json_decode((string) @file_get_contents(self::dir().'/'.$id.'.json'), true);
        if (! is_array($info) || ! is_file(self::dir().'/'.$id.'.part')) {
            return null;
        }

        return new self($id, (string) $info['name'], (int) $info['size']);
    }

    /** How many bytes have arrived. */
    public function offset(): int
    {
        clearstatcache(true, $this->part());

        return (int) @filesize($this->part());
    }

    public function isComplete(): bool
    {
        return $this->offset() === $this->size;
    }

    /**
     * Add a piece. False when it does not start where the file ends (a repeated or lost
     * piece); the browser then goes on from offset().
     */
    public function append(string $piece, int $offset): bool
    {
        $out = fopen($this->part(), 'r+b');
        $in = fopen($piece, 'rb');
        if (! $out || ! $in) {
            throw new InvalidArgumentException(__('The storage folder is not writable.'));
        }

        $length = (int) fstat($in)['size'];

        try {
            flock($out, LOCK_EX);
            fseek($out, 0, SEEK_END);
            $end = ftell($out);
            if ($offset !== $end || $end + $length > $this->size) {
                return false;
            }
            if (stream_copy_to_stream($in, $out) !== $length || ! fflush($out)) {
                ftruncate($out, $end);
                throw new InvalidArgumentException(__('There is not enough disk space on the server for this video.'));
            }

            return true;
        } finally {
            flock($out, LOCK_UN);
            fclose($out);
            fclose($in);
        }
    }

    /**
     * Check the finished video and move it to the public folder.
     *
     * @return array{path:string, disk:string, mime:string, size:int, original_name:string}
     */
    public static function take(string $id): array
    {
        $upload = self::find($id) ?? throw new InvalidArgumentException(__('The video upload was not found. Choose the video again.'));
        if (! $upload->isComplete()) {
            throw new InvalidArgumentException(__('The video has not finished uploading.'));
        }

        $type = VideoFile::check($upload->part());
        [$path, $absolute] = Uploads::newPublicFile($type['extension']);
        if (! @rename($upload->part(), $absolute)) {
            throw new InvalidArgumentException(__('The uploads folder is not writable. Check the permissions of public/uploads.'));
        }
        @chmod($absolute, 0644);
        $upload->delete();

        return ['path' => $path, 'disk' => 'public', 'mime' => $type['mime'], 'size' => $upload->size, 'original_name' => $upload->name];
    }

    public function delete(): void
    {
        @unlink($this->part());
        @unlink($this->info());
    }

    /** Size of one piece: up to 8 MB, and always under what this host takes in one request. */
    public static function pieceSize(): int
    {
        $limits = [8 * 1024 * 1024];
        foreach (['upload_max_filesize', 'post_max_size'] as $key) {
            $bytes = ini_parse_quantity((string) ini_get($key) ?: '0');
            if ($bytes > 0) {
                $limits[] = $bytes - 65536; // room for the form fields around the piece
            }
        }

        return max(65536, min($limits));
    }

    public static function maxGb(): int
    {
        return intdiv(self::MAX, 1024 ** 3);
    }

    /** Remove uploads that were never posted. */
    protected static function prune(): void
    {
        foreach (glob(self::dir().'/*.json') ?: [] as $info) {
            $part = substr($info, 0, -5).'.part';
            $last = max((int) @filemtime($info), (int) @filemtime($part));
            if ($last < time() - self::KEEP_SECONDS) {
                @unlink($part);
                @unlink($info);
            }
        }
    }

    protected static function dir(): string
    {
        return storage_path('app/private/video-uploads');
    }

    protected function part(): string
    {
        return self::dir().'/'.$this->id.'.part';
    }

    protected function info(): string
    {
        return self::dir().'/'.$this->id.'.json';
    }
}
