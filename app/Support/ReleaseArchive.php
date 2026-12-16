<?php

namespace App\Support;

use RuntimeException;
use ZipArchive;

/**
 * Unpacks an Ownbook release zip into <site>/releases/<version> and checks every
 * file against the release's SHA256SUMS before anything can use it.
 *
 * The zip is the same one used for a new install: it holds releases/<version>/
 * (optionally under one top folder such as ownbook/). Only that folder is taken.
 */
final class ReleaseArchive
{
    public const MAX_ENTRIES = 40000;

    public const VERSION_PATTERN = '~\A[0-9A-Za-z][0-9A-Za-z.+_-]{0,63}\z~';

    /**
     * @return array{release:string, manifest_sha256:string, files:int}
     */
    public static function stage(string $zipFile, string $site, ?string $activeRelease): array
    {
        if (! class_exists(ZipArchive::class)) {
            throw new RuntimeException('This host has no PHP zip extension, so updates must be unpacked by hand.');
        }

        $zip = new ZipArchive;
        if ($zip->open($zipFile, ZipArchive::RDONLY) !== true) {
            throw new RuntimeException('The file is not a readable zip.');
        }

        try {
            if ($zip->numFiles < 1 || $zip->numFiles > self::MAX_ENTRIES) {
                throw new RuntimeException('The zip has an unexpected number of files.');
            }

            [$prefix, $release] = self::findRelease($zip);

            if ($release === $activeRelease) {
                throw new RuntimeException("Version {$release} is already running.");
            }

            $names = [];
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $stat = $zip->statIndex($i);
                $name = is_array($stat) ? (string) $stat['name'] : '';
                if (! str_starts_with($name, $prefix)) {
                    continue;
                }
                if (! self::safeEntry($name)) {
                    throw new RuntimeException('The zip contains an unsafe file name.');
                }
                if ($zip->getExternalAttributesIndex($i, $opsys, $attributes) && $opsys === ZipArchive::OPSYS_UNIX
                    && (($attributes >> 16) & 0170000) === 0120000) {
                    throw new RuntimeException('The zip contains a symbolic link, which is not allowed.');
                }
                $names[] = $name;
            }

            $releases = $site.DIRECTORY_SEPARATOR.'releases';
            self::removeLeftovers($releases, $activeRelease, $site);

            $staging = $releases.DIRECTORY_SEPARATOR.'.staging-'.bin2hex(random_bytes(6));
            if (! @mkdir($staging, 0755, true)) {
                throw new RuntimeException('Could not create a folder in releases/. Check that it is writable.');
            }

            try {
                if (! $zip->extractTo($staging, $names)) {
                    throw new RuntimeException('Unpacking the zip failed. The host may be out of disk space.');
                }

                $unpacked = $staging.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, rtrim($prefix, '/'));
                $files = self::verify($unpacked);

                foreach (['artisan', 'bootstrap/app.php', 'vendor/autoload.php', 'deploy/activate.php', 'PUBLIC_MANIFEST', 'VERSION'] as $required) {
                    if (! is_file($unpacked.DIRECTORY_SEPARATOR.$required)) {
                        throw new RuntimeException("The release is missing {$required}.");
                    }
                }
                if (trim((string) file_get_contents($unpacked.DIRECTORY_SEPARATOR.'VERSION')) !== $release) {
                    throw new RuntimeException('The release folder and its VERSION file do not match.');
                }

                $target = $releases.DIRECTORY_SEPARATOR.$release;
                if (is_dir($target)) {
                    self::removeTree($target);
                }
                if (! @rename($unpacked, $target)) {
                    throw new RuntimeException('Could not move the new release into place.');
                }

                return [
                    'release' => $release,
                    'manifest_sha256' => hash_file('sha256', $target.DIRECTORY_SEPARATOR.'SHA256SUMS'),
                    'files' => $files,
                ];
            } finally {
                self::removeTree($staging);
            }
        } finally {
            $zip->close();
        }
    }

    /**
     * Check every file against SHA256SUMS, and refuse files it does not list.
     *
     * @return int the number of files checked
     */
    public static function verify(string $directory): int
    {
        $sums = $directory.DIRECTORY_SEPARATOR.'SHA256SUMS';
        if (! is_file($sums)) {
            throw new RuntimeException('The release has no SHA256SUMS file.');
        }

        $expected = [];
        foreach (file($sums, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
            if (preg_match('~\A([0-9a-f]{64})  \./(.+)\z~', $line, $m) !== 1 || ! self::safeEntry($m[2])) {
                throw new RuntimeException('SHA256SUMS has a line in the wrong format.');
            }
            $expected[$m[2]] = $m[1];
        }

        $seen = 0;
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS),
        );
        foreach ($iterator as $file) {
            /** @var \SplFileInfo $file */
            if ($file->isLink()) {
                throw new RuntimeException('The release contains a symbolic link.');
            }
            if (! $file->isFile()) {
                continue;
            }
            $relative = str_replace(DIRECTORY_SEPARATOR, '/', substr($file->getPathname(), strlen($directory) + 1));
            if ($relative === 'SHA256SUMS') {
                continue;
            }
            if (! isset($expected[$relative])) {
                throw new RuntimeException("The release has a file its checksum list does not name: {$relative}");
            }
            if (! hash_equals($expected[$relative], (string) hash_file('sha256', $file->getPathname()))) {
                throw new RuntimeException("A file in the release is damaged: {$relative}");
            }
            $seen++;
        }

        if ($seen !== count($expected)) {
            throw new RuntimeException('Some files of the release are missing. Upload the zip again.');
        }

        return $seen;
    }

    /** No absolute paths, "..", empty segments, backslashes or NUL bytes. */
    public static function safeEntry(string $name): bool
    {
        if ($name === '' || str_contains($name, "\0") || str_contains($name, '\\') || str_starts_with($name, '/')
            || preg_match('~\A[A-Za-z]:~', $name) === 1) {
            return false;
        }

        $segments = explode('/', rtrim($name, '/'));
        foreach ($segments as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..') {
                return false;
            }
        }

        return true;
    }

    public static function removeTree(string $directory): void
    {
        if (! is_dir($directory) || is_link($directory)) {
            if (is_link($directory) || is_file($directory)) {
                @unlink($directory);
            }

            return;
        }

        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST,
        );
        foreach ($iterator as $item) {
            /** @var \SplFileInfo $item */
            $item->isDir() && ! $item->isLink() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
        }
        @rmdir($directory);
    }

    /** @return array{0:string, 1:string} the entry prefix of releases/<version>/ and the version */
    private static function findRelease(ZipArchive $zip): array
    {
        $found = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = (string) $zip->getNameIndex($i);
            if (preg_match('~\A((?:[^/]+/)?releases/)([^/]+)/VERSION\z~', $name, $m) === 1) {
                $found[$m[1].$m[2].'/'] = $m[2];
            }
        }

        if (count($found) !== 1) {
            throw new RuntimeException('This is not an Ownbook release zip (it needs exactly one releases/<version> folder).');
        }

        $release = (string) reset($found);
        if (preg_match(self::VERSION_PATTERN, $release) !== 1) {
            throw new RuntimeException('The release version has characters that are not allowed.');
        }

        return [(string) key($found), $release];
    }

    /** Remove half-unpacked folders, and releases from failed updates (all but the running one and the one before it). */
    private static function removeLeftovers(string $releases, ?string $activeRelease, string $site): void
    {
        foreach (glob($releases.DIRECTORY_SEPARATOR.'.staging-*', GLOB_ONLYDIR) ?: [] as $leftover) {
            self::removeTree($leftover);
        }

        if ($activeRelease === null) {
            return;
        }
        $history = json_decode((string) @file_get_contents($site.'/shared/update/history.json'), true);
        $keep = [$activeRelease, is_array($history) ? ($history['previous'] ?? null) : null];
        foreach (glob($releases.DIRECTORY_SEPARATOR.'*', GLOB_ONLYDIR) ?: [] as $dir) {
            if (! in_array(basename($dir), $keep, true)) {
                self::removeTree($dir);
            }
        }
    }
}
