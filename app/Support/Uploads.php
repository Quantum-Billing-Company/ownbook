<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Checks and stores uploaded images, audio and documents.
 *
 * Images and audio go into public/uploads (served directly by the web server, which
 * public/uploads/.htaccess stops from running scripts). Documents go into
 * storage/app/private/attachments and are only sent through FileController, so a
 * document can never run as code or as a web page on the site.
 */
class Uploads
{
    public const IMAGE_MAX = 10 * 1024 * 1024;

    public const AUDIO_MAX = 25 * 1024 * 1024;

    public const FILE_MAX = 20 * 1024 * 1024;

    public const IMAGE_MAX_SIDE = 2000;

    public const IMAGES = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/gif' => 'gif',
        'image/webp' => 'webp',
    ];

    public const AUDIO = [
        'audio/mpeg' => 'mp3',
        'audio/mp3' => 'mp3',
        'audio/mp4' => 'm4a',
        'audio/x-m4a' => 'm4a',
        'audio/m4a' => 'm4a',
        'audio/aac' => 'aac',
        'audio/x-hx-aac-adts' => 'aac',
        'audio/ogg' => 'ogg',
        'audio/opus' => 'opus',
        'audio/webm' => 'webm',
        'video/webm' => 'webm',
        'audio/wav' => 'wav',
        'audio/x-wav' => 'wav',
        'audio/wave' => 'wav',
        'audio/flac' => 'flac',
        'audio/x-flac' => 'flac',
        'video/mp4' => 'm4a',
        'application/ogg' => 'ogg',
    ];

    /**
     * Safe document types: extension => mime types that finfo may report for it.
     * No macro-enabled Office files, archives, HTML, SVG or scripts.
     */
    public const FILES = [
        'pdf' => ['application/pdf'],
        'txt' => ['text/plain'],
        'csv' => ['text/csv', 'text/plain', 'application/csv'],
        'md' => ['text/plain', 'text/markdown'],
        'rtf' => ['text/rtf', 'application/rtf'],
        'doc' => ['application/msword', 'application/vnd.ms-office', 'application/x-ole-storage', 'application/CDFV2'],
        'xls' => ['application/vnd.ms-excel', 'application/vnd.ms-office', 'application/x-ole-storage', 'application/CDFV2'],
        'ppt' => ['application/vnd.ms-powerpoint', 'application/vnd.ms-office', 'application/x-ole-storage', 'application/CDFV2'],
        'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip', 'application/octet-stream'],
        'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/zip', 'application/octet-stream'],
        'pptx' => ['application/vnd.openxmlformats-officedocument.presentationml.presentation', 'application/zip', 'application/octet-stream'],
        'odt' => ['application/vnd.oasis.opendocument.text', 'application/zip'],
        'ods' => ['application/vnd.oasis.opendocument.spreadsheet', 'application/zip'],
        'odp' => ['application/vnd.oasis.opendocument.presentation', 'application/zip'],
        'epub' => ['application/epub+zip', 'application/zip'],
    ];

    /** Mime type sent to browsers for each stored document type. */
    public const FILE_SERVE_MIME = [
        'pdf' => 'application/pdf',
        'txt' => 'text/plain; charset=UTF-8',
        'csv' => 'text/csv; charset=UTF-8',
        'md' => 'text/plain; charset=UTF-8',
        'rtf' => 'application/rtf',
        'doc' => 'application/msword',
        'xls' => 'application/vnd.ms-excel',
        'ppt' => 'application/vnd.ms-powerpoint',
        'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
        'odt' => 'application/vnd.oasis.opendocument.text',
        'ods' => 'application/vnd.oasis.opendocument.spreadsheet',
        'odp' => 'application/vnd.oasis.opendocument.presentation',
        'epub' => 'application/epub+zip',
    ];

    /**
     * Decode base64 (with or without a data: prefix) into binary.
     */
    public static function decodeBase64(string $data, string $what = 'file'): string
    {
        if (str_starts_with($data, 'data:')) {
            $data = substr($data, strpos($data, ',') + 1);
        }

        $binary = base64_decode(preg_replace('/\s+/', '', $data), true);

        if ($binary === false || $binary === '') {
            throw new InvalidArgumentException("The {$what} is not valid base64 data.");
        }

        return $binary;
    }

    public static function fromUploadedFile(?UploadedFile $file, string $what = 'file'): ?array
    {
        if (! $file) {
            return null;
        }

        if (! $file->isValid()) {
            throw new InvalidArgumentException("The {$what} \"{$file->getClientOriginalName()}\" did not upload: ".$file->getErrorMessage());
        }

        return ['binary' => (string) file_get_contents($file->getRealPath()), 'name' => $file->getClientOriginalName()];
    }

    protected static function mimeOf(string $binary): string
    {
        return (string) (new \finfo(FILEINFO_MIME_TYPE))->buffer($binary);
    }

    protected static function publicDir(): array
    {
        $dir = 'uploads/'.date('Y/m');
        $absolute = public_path($dir);

        if (! is_dir($absolute) && ! @mkdir($absolute, 0755, true) && ! is_dir($absolute)) {
            throw new InvalidArgumentException(__('The uploads folder is not writable. Check the permissions of public/uploads.'));
        }

        return [$dir, $absolute];
    }

    /**
     * A new, unused place in the public uploads folder.
     *
     * @return array{0: string, 1: string} the public path and the full path
     */
    public static function newPublicFile(string $extension): array
    {
        [$dir, $absolute] = self::publicDir();
        $name = self::randomName($extension);

        return [$dir.'/'.$name, $absolute.'/'.$name];
    }

    protected static function randomName(string $extension): string
    {
        return Str::lower(Str::random(24)).'.'.$extension;
    }

    /**
     * Store an image. JPEGs are re-saved, which removes camera data such as GPS location
     * and applies the photo's rotation. Very large images are scaled down.
     *
     * @return array{path:string, mime:string, size:int, width:?int, height:?int, disk:string, original_name:?string}
     */
    public static function storeImage(string $binary, ?string $originalName = null): array
    {
        if (strlen($binary) > self::IMAGE_MAX) {
            throw new InvalidArgumentException(__('Images can be up to 10 MB each.'));
        }

        $mime = self::mimeOf($binary);

        if (! isset(self::IMAGES[$mime])) {
            throw new InvalidArgumentException($originalName ? __('Only JPEG, PNG, GIF and WebP images are accepted (":name" is not one).', ['name' => $originalName]) : __('Only JPEG, PNG, GIF and WebP images are accepted.'));
        }

        $info = @getimagesizefromstring($binary);
        if ($info === false) {
            throw new InvalidArgumentException(__('The image could not be read.'));
        }

        [$width, $height] = $info;
        $binary = self::processImage($binary, $mime, $width, $height);

        [$dir, $absolute] = self::publicDir();
        $name = self::randomName(self::IMAGES[$mime]);
        file_put_contents($absolute.'/'.$name, $binary);

        return [
            'path' => $dir.'/'.$name,
            'disk' => 'public',
            'mime' => $mime,
            'size' => strlen($binary),
            'width' => $width,
            'height' => $height,
            'original_name' => $originalName ? Str::limit($originalName, 180, '') : null,
        ];
    }

    /**
     * A profile picture: cropped to a square from the middle, scaled to 256 x 256 and saved
     * again as JPEG, which also removes camera data such as GPS location.
     *
     * @return string the public path
     */
    public static function storeAvatar(string $binary): string
    {
        if (strlen($binary) > self::IMAGE_MAX) {
            throw new InvalidArgumentException(__('The picture can be up to 10 MB.'));
        }
        $mime = self::mimeOf($binary);
        if (! isset(self::IMAGES[$mime])) {
            throw new InvalidArgumentException(__('Only JPEG, PNG, GIF and WebP pictures are accepted.'));
        }
        $info = @getimagesizefromstring($binary);
        if ($info === false || $info[0] * $info[1] > 40_000_000) {
            throw new InvalidArgumentException(__('The picture could not be read.'));
        }
        if (! function_exists('imagecreatefromstring')) {
            throw new InvalidArgumentException(__('This server cannot resize pictures (the PHP GD extension is missing).'));
        }

        $image = @imagecreatefromstring($binary);
        if (! $image) {
            throw new InvalidArgumentException(__('The picture could not be read.'));
        }
        if ($mime === 'image/jpeg' && function_exists('exif_read_data')) {
            $exif = @exif_read_data('data://image/jpeg;base64,'.base64_encode($binary));
            $rotated = match ((int) ($exif['Orientation'] ?? 1)) {
                3 => imagerotate($image, 180, 0),
                6 => imagerotate($image, -90, 0),
                8 => imagerotate($image, 90, 0),
                default => null,
            };
            if ($rotated) {
                imagedestroy($image);
                $image = $rotated;
            }
        }

        $w = imagesx($image);
        $h = imagesy($image);
        $side = min($w, $h);
        $size = 256;
        $square = imagecreatetruecolor($size, $size);
        imagefill($square, 0, 0, imagecolorallocate($square, 255, 255, 255));
        imagecopyresampled($square, $image, 0, 0, (int) (($w - $side) / 2), (int) (($h - $side) / 2), $size, $size, $side, $side);
        imagedestroy($image);

        ob_start();
        imagejpeg($square, null, 88);
        $out = (string) ob_get_clean();
        imagedestroy($square);

        [$dir, $absolute] = self::publicDir();
        $name = self::randomName('jpg');
        file_put_contents($absolute.'/'.$name, $out);

        return $dir.'/'.$name;
    }

    /**
     * The site icon: cropped to a square from the middle and saved as PNG in the sizes
     * browsers and phones use (transparency is kept). Returns size => public path.
     *
     * @return array<int, string>
     */
    public static function storeSiteIcon(string $binary): array
    {
        if (strlen($binary) > self::IMAGE_MAX) {
            throw new InvalidArgumentException(__('The icon can be up to 10 MB.'));
        }
        $mime = self::mimeOf($binary);
        if (! isset(self::IMAGES[$mime])) {
            throw new InvalidArgumentException(__('Only JPEG, PNG, GIF and WebP pictures are accepted.'));
        }
        $info = @getimagesizefromstring($binary);
        if ($info === false || $info[0] * $info[1] > 40_000_000) {
            throw new InvalidArgumentException(__('The picture could not be read.'));
        }
        if (! function_exists('imagecreatefromstring')) {
            throw new InvalidArgumentException(__('This server cannot resize pictures (the PHP GD extension is missing).'));
        }
        $image = @imagecreatefromstring($binary);
        if (! $image) {
            throw new InvalidArgumentException(__('The picture could not be read.'));
        }

        $w = imagesx($image);
        $h = imagesy($image);
        $side = min($w, $h);
        [$dir, $absolute] = self::publicDir();
        $base = self::randomName('');
        $paths = [];
        foreach ([32, 180, 192] as $size) {
            $square = imagecreatetruecolor($size, $size);
            imagealphablending($square, false);
            imagesavealpha($square, true);
            imagefill($square, 0, 0, imagecolorallocatealpha($square, 0, 0, 0, 127));
            imagecopyresampled($square, $image, 0, 0, (int) (($w - $side) / 2), (int) (($h - $side) / 2), $size, $size, $side, $side);
            $name = rtrim($base, '.').'-'.$size.'.png';
            imagepng($square, $absolute.'/'.$name, 6);
            imagedestroy($square);
            $paths[$size] = $dir.'/'.$name;
        }
        imagedestroy($image);

        return $paths;
    }

    /**
     * Re-encode with GD where it helps. Animated GIFs and GD-less hosts keep the original.
     */
    protected static function processImage(string $binary, string $mime, int &$width, int &$height): string
    {
        if (! function_exists('imagecreatefromstring') || $mime === 'image/gif') {
            return $binary;
        }

        $tooBig = max($width, $height) > self::IMAGE_MAX_SIDE;
        if ($mime !== 'image/jpeg' && ! $tooBig) {
            return $binary;
        }

        if ($width * $height > 40_000_000) {
            throw new InvalidArgumentException(__('The image has too many pixels.'));
        }

        $image = @imagecreatefromstring($binary);
        if (! $image) {
            return $binary;
        }

        if ($mime === 'image/jpeg' && function_exists('exif_read_data')) {
            $exif = @exif_read_data('data://image/jpeg;base64,'.base64_encode($binary));
            $rotated = match ((int) ($exif['Orientation'] ?? 1)) {
                3 => imagerotate($image, 180, 0),
                6 => imagerotate($image, -90, 0),
                8 => imagerotate($image, 90, 0),
                default => null,
            };
            if ($rotated) {
                imagedestroy($image);
                $image = $rotated;
            }
        }

        $w = imagesx($image);
        $h = imagesy($image);

        if (max($w, $h) > self::IMAGE_MAX_SIDE) {
            $scale = self::IMAGE_MAX_SIDE / max($w, $h);
            $nw = max(1, (int) round($w * $scale));
            $nh = max(1, (int) round($h * $scale));
            $scaled = imagecreatetruecolor($nw, $nh);
            imagealphablending($scaled, false);
            imagesavealpha($scaled, true);
            imagecopyresampled($scaled, $image, 0, 0, 0, 0, $nw, $nh, $w, $h);
            imagedestroy($image);
            $image = $scaled;
            $w = $nw;
            $h = $nh;
        }

        ob_start();
        $ok = match ($mime) {
            'image/jpeg' => imagejpeg($image, null, 85),
            'image/png' => imagepng($image, null, 6),
            'image/webp' => function_exists('imagewebp') ? imagewebp($image, null, 85) : false,
            default => false,
        };
        $out = ob_get_clean();
        imagedestroy($image);

        if (! $ok || $out === '' || $out === false) {
            return $binary;
        }

        $width = $w;
        $height = $h;

        return $out;
    }

    /**
     * Store an audio file or an in-browser recording as it is (no conversion, so no ffmpeg is needed).
     */
    public static function storeAudio(string $binary, ?string $originalName = null): array
    {
        if (strlen($binary) > self::AUDIO_MAX) {
            throw new InvalidArgumentException(__('Audio files can be up to 25 MB.'));
        }

        $mime = self::mimeOf($binary);

        if (! isset(self::AUDIO[$mime])) {
            throw new InvalidArgumentException(__('Only MP3, M4A, AAC, OGG, Opus, WebM, WAV and FLAC audio is accepted.'));
        }

        // finfo reports some MP4 audio as video/mp4; serve it as audio.
        $serveMime = match ($mime) {
            'video/mp4', 'audio/x-m4a', 'audio/m4a' => 'audio/mp4',
            'video/webm' => 'audio/webm',
            'audio/mp3' => 'audio/mpeg',
            'audio/x-wav', 'audio/wave' => 'audio/wav',
            'audio/x-flac' => 'audio/flac',
            'application/ogg' => 'audio/ogg',
            'audio/x-hx-aac-adts' => 'audio/aac',
            default => $mime,
        };

        [$dir, $absolute] = self::publicDir();
        $name = self::randomName(self::AUDIO[$mime]);
        file_put_contents($absolute.'/'.$name, $binary);

        return [
            'path' => $dir.'/'.$name,
            'disk' => 'public',
            'mime' => $serveMime,
            'size' => strlen($binary),
            'width' => null,
            'height' => null,
            'original_name' => $originalName ? Str::limit($originalName, 180, '') : 'Recording',
        ];
    }

    /**
     * Store a document (PDF, Office, text) privately.
     */
    public static function storeFile(string $binary, string $originalName): array
    {
        if (strlen($binary) > self::FILE_MAX) {
            throw new InvalidArgumentException(__('Files can be up to 20 MB each.'));
        }

        $originalName = trim(str_replace(["\0", '/', '\\'], '', $originalName)) ?: 'file';
        $extension = Str::lower(pathinfo($originalName, PATHINFO_EXTENSION));

        if (! isset(self::FILES[$extension])) {
            throw new InvalidArgumentException(__('":name" is not an accepted file type. Accepted: :types.', ['name' => $originalName, 'types' => implode(', ', array_map('strtoupper', array_keys(self::FILES)))]));
        }

        $mime = self::mimeOf($binary);

        if (! in_array($mime, self::FILES[$extension], true)) {
            throw new InvalidArgumentException(__('":name" does not look like a real .:ext file.', ['name' => $originalName, 'ext' => $extension]));
        }

        if ($extension === 'pdf' && ! str_starts_with($binary, '%PDF-')) {
            throw new InvalidArgumentException(__('":name" is not a valid PDF.', ['name' => $originalName]));
        }

        if (in_array($extension, ['txt', 'csv', 'md'], true) && preg_match('/<\s*(script|html|iframe|svg)\b/i', substr($binary, 0, 4096))) {
            throw new InvalidArgumentException(__('":name" contains web page code and was not accepted.', ['name' => $originalName]));
        }

        $dir = 'attachments/'.date('Y/m');
        $absolute = storage_path('app/private/'.$dir);

        if (! is_dir($absolute) && ! @mkdir($absolute, 0755, true) && ! is_dir($absolute)) {
            throw new InvalidArgumentException(__('The storage folder is not writable.'));
        }

        $name = self::randomName($extension);
        file_put_contents($absolute.'/'.$name, $binary);

        return [
            'path' => $dir.'/'.$name,
            'disk' => 'private',
            'mime' => self::FILE_SERVE_MIME[$extension],
            'size' => strlen($binary),
            'width' => null,
            'height' => null,
            'original_name' => Str::limit($originalName, 180, ''),
        ];
    }

    public static function delete(string $disk, string $path): void
    {
        $full = $disk === 'private' ? storage_path('app/private/'.$path) : public_path($path);

        if (str_contains($path, '..')) {
            return;
        }

        if (is_file($full)) {
            @unlink($full);
        }
    }

    public static function acceptedFileExtensions(): string
    {
        return implode(',', array_map(fn ($e) => '.'.$e, array_keys(self::FILES)));
    }
}
