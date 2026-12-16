<?php

namespace App\Support;

use Illuminate\Foundation\Application;

/**
 * Where Ownbook keeps its code, its data and its web files.
 *
 * A zip install from a release uses this layout, so an update never touches
 * the owner's data:
 *
 *   <site>/public/                 web files of the active release, plus uploads/
 *   <site>/public/.ownbook-release.php   points at the active release
 *   <site>/releases/<version>/     the code and vendor/ of one release, never edited
 *   <site>/shared/.env             settings written by the installer
 *   <site>/shared/storage/         sessions, cache, logs, keys, private files
 *   <site>/shared/database/        the SQLite file, when SQLite is used
 *
 * A plain checkout (git clone, composer install) has none of this and keeps
 * its own .env, storage/ and public/, like any Laravel app.
 */
final class ReleaseLayout
{
    /** The site folder that holds releases/ and shared/, or null for a plain checkout. */
    public static function siteRoot(string $basePath): ?string
    {
        $basePath = rtrim($basePath, '/\\');
        $releases = dirname($basePath);

        if (basename($releases) !== 'releases' || $releases === $basePath) {
            return null;
        }

        $site = dirname($releases);

        return is_dir($site.DIRECTORY_SEPARATOR.'shared'.DIRECTORY_SEPARATOR.'storage') ? $site : null;
    }

    public static function sharedDirectory(string $basePath): ?string
    {
        $site = self::siteRoot($basePath);

        return $site === null ? null : $site.DIRECTORY_SEPARATOR.'shared';
    }

    /** The version folder name of the running release, or null for a plain checkout. */
    public static function release(string $basePath): ?string
    {
        return self::siteRoot($basePath) === null ? null : basename(rtrim($basePath, '/\\'));
    }

    /** Point the app at shared/.env, shared/storage and the published public/ folder. */
    public static function apply(Application $application): Application
    {
        $site = self::siteRoot($application->basePath());
        if ($site === null) {
            return $application;
        }

        $shared = $site.DIRECTORY_SEPARATOR.'shared';
        $application->useEnvironmentPath($shared);
        $application->useStoragePath($shared.DIRECTORY_SEPARATOR.'storage');
        $application->usePublicPath($site.DIRECTORY_SEPARATOR.'public');

        return $application;
    }

    /** The version this code was built as (VERSION file), or "dev". */
    public static function version(string $basePath): string
    {
        $file = rtrim($basePath, '/\\').DIRECTORY_SEPARATOR.'VERSION';
        $version = is_file($file) ? trim((string) file_get_contents($file)) : '';

        return $version !== '' ? $version : 'dev';
    }
}
