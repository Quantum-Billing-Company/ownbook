<?php

namespace App\Support;

use InvalidArgumentException;

/**
 * Checks an uploaded video and removes its private details, reading only the parts it
 * needs, so a file of several GB takes a moment and almost no memory. No ffmpeg.
 *
 * MP4 and MOV files are a list of "atoms": 4 bytes size, 4 bytes type, content. Phones
 * write the GPS location and device into "udta" and "meta" atoms inside "moov". Those
 * are blanked in place (type "free", content zero), which changes no other position in
 * the file.
 */
class VideoFile
{
    /** Atoms that hold the ones we look for. */
    protected const CONTAINERS = ['moov', 'trak', 'mdia'];

    /**
     * @return array{mime: string, extension: string}
     */
    public static function check(string $path): array
    {
        $size = (int) filesize($path);
        $fh = fopen($path, 'r+b');
        if (! $fh) {
            throw new InvalidArgumentException(__('Only MP4, MOV and WebM videos are accepted.'));
        }

        try {
            $head = (string) fread($fh, 4096);

            // WebM (the EBML header names the document type).
            if (str_starts_with($head, "\x1A\x45\xDF\xA3") && str_contains(substr($head, 0, 128), 'webm')) {
                return ['mime' => 'video/webm', 'extension' => 'webm'];
            }

            if (substr($head, 4, 4) !== 'ftyp') {
                throw new InvalidArgumentException(__('Only MP4, MOV and WebM videos are accepted.'));
            }

            $found = ['moov' => false, 'video' => false];
            $blank = [];
            self::walk($fh, 0, $size, $found, $blank, 0);

            if (! $found['moov']) {
                throw new InvalidArgumentException(__('This video file is not complete. Export or copy it again, then upload it.'));
            }
            if (! $found['video']) {
                throw new InvalidArgumentException(__('Only MP4, MOV and WebM videos are accepted.'));
            }

            foreach ($blank as [$start, $header, $length]) {
                self::blank($fh, $start, $header, $length);
            }
        } finally {
            fclose($fh);
        }

        // MOV is the same format; browsers play it when it is sent as MP4.
        return ['mime' => 'video/mp4', 'extension' => 'mp4'];
    }

    /** @param resource $fh */
    protected static function walk($fh, int $from, int $to, array &$found, array &$blank, int $depth): void
    {
        $pos = $from;
        while ($pos + 8 <= $to) {
            fseek($fh, $pos);
            $h = (string) fread($fh, 16);
            if (strlen($h) < 8) {
                return;
            }
            $length = unpack('N', $h)[1];
            $type = substr($h, 4, 4);
            $header = 8;
            if ($length === 1 && strlen($h) === 16) {
                $length = unpack('J', $h, 8)[1];
                $header = 16;
            } elseif ($length === 0) {
                if ($depth > 0) {
                    return; // the end mark some QuickTime files put in a list
                }
                $length = $to - $pos;
            }
            if ($length < $header || $length > $to - $pos) {
                if ($depth === 0) {
                    throw new InvalidArgumentException(__('This video file is not complete. Export or copy it again, then upload it.'));
                }

                return;
            }

            if ($type === 'moov') {
                $found['moov'] = true;
            }
            if ($type === 'hdlr' && $depth === 3) {
                fseek($fh, $pos + $header + 8);
                if (fread($fh, 4) === 'vide') {
                    $found['video'] = true;
                }
            } elseif ($type === 'udta' || $type === 'meta') {
                $blank[] = [$pos, $header, $length];
            } elseif (in_array($type, self::CONTAINERS, true) && $depth < 3) {
                self::walk($fh, $pos + $header, $pos + $length, $found, $blank, $depth + 1);
            }

            $pos += $length;
        }
    }

    /** @param resource $fh */
    protected static function blank($fh, int $start, int $header, int $length): void
    {
        fseek($fh, $start + 4);
        fwrite($fh, 'free');
        fseek($fh, $start + $header);
        for ($left = $length - $header; $left > 0; $left -= 65536) {
            fwrite($fh, str_repeat("\0", min(65536, $left)));
        }
    }
}
