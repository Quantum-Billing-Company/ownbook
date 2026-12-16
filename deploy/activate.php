<?php

/**
 * Ownbook update, step 2: switch the site to this release.
 *
 * public/index.php hands a POST to /ownbook-update here, before any other code
 * loads, when shared/update/ticket.json names this release. The dashboard wrote
 * that ticket after it unpacked the release and checked it against SHA256SUMS.
 *
 * This script runs from the new release and uses nothing from the old one:
 *  1. checks the one-time token from the ticket (15 minutes, used once);
 *  2. checks every file of this release against SHA256SUMS again;
 *  3. puts the site into maintenance mode;
 *  4. boots this release in-process (shared hosts often disable exec) and runs
 *     "migrate --force" and "optimize";
 *  5. copies this release's public/ files into the site's public/ folder
 *     (uploads/ is never touched) and points .ownbook-release.php here;
 *  6. leaves maintenance mode and loads /up; if it answers with an error, it
 *     goes back to the previous release;
 *  7. removes old releases (keeping the previous one) and the uploaded zip.
 *
 * Database changes are never undone: migrations must work with the release
 * before them, and a failed one is fixed by a new migration.
 */

declare(strict_types=1);

if (! isset($ownbookUpdateSite) || ! is_string($ownbookUpdateSite)) {
    http_response_code(404);
    exit;
}

final class OwnbookReleaseActivator
{
    private string $shared;

    private string $releases;

    private string $public;

    private string $release;

    private string $releaseDir;

    /** @var array<string, mixed> */
    private array $ticket = [];

    /** @var resource|null */
    private $lock = null;

    private ?object $app = null;

    public function __construct(private readonly string $site)
    {
        $this->shared = $site.'/shared';
        $this->releases = $site.'/releases';
        $this->public = $site.'/public';
        $this->releaseDir = dirname(__DIR__);
        $this->release = basename($this->releaseDir);
    }

    public function handle(): never
    {
        @set_time_limit(300);
        ignore_user_abort(true);

        try {
            $this->authenticate();
        } catch (OwnbookUpdateFailure $e) {
            $this->page(403, 'Update not started', $e->getMessage(), false);
        }

        $previous = $this->activeRelease();
        $steps = [];

        try {
            $this->verifyRelease();
            $steps[] = 'All files of version '.$this->release.' match their checksums.';
            $this->prepareShared();
        } catch (Throwable $e) {
            $this->log('update_refused', $e);
            $this->page(500, 'Update not started', $e->getMessage(), true);
        }

        $published = false;
        $switched = false;
        $this->maintenance(true);

        try {
            $kernel = $this->kernel();
            $this->artisan($kernel, 'migrate', ['--force' => true, '--no-interaction' => true]);
            $steps[] = 'The database tables are up to date.';
            $this->artisan($kernel, 'optimize', ['--no-interaction' => true]);
            $steps[] = 'Settings, routes, pages and events are cached.';

            $this->publish($this->releaseDir);
            $published = true;
            $this->writePointer($this->release);
            $switched = true;
            $this->maintenance(false);

            $health = $this->healthCheck();
            if ($health === false) {
                throw new OwnbookUpdateFailure('The site did not answer correctly after the switch.');
            }
            $steps[] = $health === true
                ? 'The site answers on '.$this->url('/up').'.'
                : 'The server could not load its own address to check it. Open the site to make sure it works.';

            if ($previous !== null && $previous !== $this->release) {
                $this->removeObsoletePublicFiles($this->releases.'/'.$previous, $this->releaseDir);
            }
            $this->prune($previous);
            $this->removeZip();
            @file_put_contents($this->shared.'/update/history.json', json_encode([
                'active' => $this->release,
                'previous' => $previous,
                'updated_at' => date(DATE_ATOM),
            ], JSON_UNESCAPED_SLASHES));
            $this->log('update_done', null, ['from' => $previous]);
        } catch (Throwable $e) {
            $back = false;
            try {
                if ($previous !== null && $previous !== $this->release && is_dir($this->releases.'/'.$previous)) {
                    if ($published) {
                        $this->publish($this->releases.'/'.$previous);
                        $this->removeObsoletePublicFiles($this->releaseDir, $this->releases.'/'.$previous);
                    }
                    if ($switched) {
                        $this->writePointer($previous);
                    }
                    $back = true;
                }
            } catch (Throwable $rollback) {
                $this->log('rollback_failed', $rollback);
            } finally {
                $this->maintenance(false);
            }
            $this->log('update_failed', $e, ['rolled_back' => $back]);
            $message = $e->getMessage();
            $message .= $back
                ? "\n\nThe site is back on version {$previous}."
                : ($previous === null ? '' : "\n\nThe site is still on version {$previous}.");
            $this->page(500, 'Update failed', $message, true);
        }

        $this->page(200, 'Updated to version '.$this->release, implode("\n", $steps), true);
    }

    private function authenticate(): void
    {
        $file = $this->shared.'/update/ticket.json';
        $this->lock = @fopen($this->shared.'/update/lock', 'c');
        if ($this->lock === false || ! flock($this->lock, LOCK_EX | LOCK_NB)) {
            throw new OwnbookUpdateFailure('Another update is running. Wait a minute and try again.');
        }

        $ticket = json_decode((string) @file_get_contents($file), true);
        // One use only: the ticket goes before anything else happens.
        @unlink($file);

        $token = (string) ($_POST['token'] ?? '');
        if (! is_array($ticket)
            || ($ticket['release'] ?? null) !== $this->release
            || ! is_string($ticket['token_sha256'] ?? null)
            || ! hash_equals($ticket['token_sha256'], hash('sha256', $token))) {
            throw new OwnbookUpdateFailure('This update link is not valid. Start again from the dashboard.');
        }
        if ((int) ($ticket['expires'] ?? 0) < time()) {
            throw new OwnbookUpdateFailure('This update link has expired. Start again from the dashboard.');
        }

        $this->ticket = $ticket;
    }

    private function verifyRelease(): void
    {
        $sums = $this->releaseDir.'/SHA256SUMS';
        if (! hash_equals((string) ($this->ticket['manifest_sha256'] ?? ''), (string) @hash_file('sha256', $sums))) {
            throw new OwnbookUpdateFailure('The checksum list changed since the release was unpacked.');
        }

        $expected = [];
        foreach (file($sums, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
            if (preg_match('~\A([0-9a-f]{64})  \./(.+)\z~', $line, $m) !== 1) {
                throw new OwnbookUpdateFailure('SHA256SUMS has a line in the wrong format.');
            }
            $expected[$m[2]] = $m[1];
        }

        $seen = 0;
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($this->releaseDir, FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            /** @var SplFileInfo $file */
            if ($file->isLink()) {
                throw new OwnbookUpdateFailure('The release contains a symbolic link.');
            }
            if (! $file->isFile()) {
                continue;
            }
            $relative = str_replace('\\', '/', substr($file->getPathname(), strlen($this->releaseDir) + 1));
            // Files the release writes itself once it runs.
            if ($relative === 'SHA256SUMS' || str_starts_with($relative, 'bootstrap/cache/')) {
                continue;
            }
            if (! isset($expected[$relative]) || ! hash_equals($expected[$relative], (string) hash_file('sha256', $file->getPathname()))) {
                throw new OwnbookUpdateFailure("A file in the new release is missing from its checksum list or damaged: {$relative}");
            }
            $seen++;
        }
        $expectedCount = count(array_filter(array_keys($expected), fn (string $p) => ! str_starts_with($p, 'bootstrap/cache/')));
        if ($seen !== $expectedCount) {
            throw new OwnbookUpdateFailure('Some files of the new release are missing.');
        }
    }

    private function prepareShared(): void
    {
        foreach (['storage/app/private', 'storage/app/public', 'storage/framework/cache', 'storage/framework/sessions',
            'storage/framework/views', 'storage/logs', 'database', 'updates', 'update'] as $dir) {
            $this->ensureDir($this->shared.'/'.$dir);
        }
        $this->ensureDir($this->releaseDir.'/bootstrap/cache');
        $this->ensureDir($this->public.'/uploads');

        if (! is_file($this->shared.'/.env')) {
            throw new OwnbookUpdateFailure('shared/.env is missing, so the site settings cannot be found.');
        }
    }

    private function maintenance(bool $on): void
    {
        $framework = $this->shared.'/storage/framework';
        if (! $on) {
            @unlink($framework.'/maintenance.php');
            @unlink($framework.'/down');

            return;
        }

        $stub = $this->releaseDir.'/vendor/laravel/framework/src/Illuminate/Foundation/Console/stubs/maintenance-mode.stub';
        $down = json_encode([
            'except' => [],
            'redirect' => null,
            'retry' => 60,
            'refresh' => 15,
            'secret' => null,
            'status' => 503,
            'template' => '<!doctype html><html lang="en"><meta charset="utf-8"><meta name="viewport" content="width=device-width"><title>Updating</title>'
                .'<body style="font-family:system-ui,sans-serif;max-width:520px;margin:15vh auto;padding:0 16px"><h1>This site is being updated</h1><p>Please try again in a minute.</p></body></html>',
        ], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);

        $this->atomicWrite($framework.'/down', $down);
        $this->atomicWrite($framework.'/maintenance.php', (string) file_get_contents($stub));
    }

    /** Boot this release in-process. Its bootstrap/app.php switches to shared/.env and shared/storage. */
    private function kernel(): object
    {
        foreach (glob($this->releaseDir.'/bootstrap/cache/*.php') ?: [] as $cached) {
            @unlink($cached);
        }

        require_once $this->releaseDir.'/vendor/autoload.php';
        $this->app = require $this->releaseDir.'/bootstrap/app.php';

        return $this->app->make(Illuminate\Contracts\Console\Kernel::class);
    }

    /** @param array<string, mixed> $parameters */
    private function artisan(object $kernel, string $command, array $parameters): void
    {
        $output = new Symfony\Component\Console\Output\BufferedOutput;
        $status = $kernel->call($command, $parameters, $output);
        if ($status !== 0) {
            throw new OwnbookUpdateFailure($command.' failed: '.substr(trim($output->fetch()), 0, 1500));
        }
    }

    /** @return list<string> */
    private function publicManifest(string $releaseDir): array
    {
        $lines = file($releaseDir.'/PUBLIC_MANIFEST', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if ($lines === false) {
            throw new OwnbookUpdateFailure('A release has no PUBLIC_MANIFEST.');
        }

        $files = [];
        foreach ($lines as $line) {
            $segments = explode('/', $line);
            if ($line === '' || str_contains($line, '\\') || str_contains($line, "\0") || in_array('..', $segments, true)
                || in_array('', $segments, true) || ($segments[0] === 'uploads' && $line !== 'uploads/.htaccess')
                || str_starts_with($line, '.ownbook-release')) {
                continue;
            }
            $files[] = $line;
        }

        return $files;
    }

    private function publish(string $releaseDir): void
    {
        foreach ($this->publicManifest($releaseDir) as $relative) {
            $source = $releaseDir.'/public/'.$relative;
            $target = $this->public.'/'.$relative;
            if (! is_file($source)) {
                throw new OwnbookUpdateFailure("A web file is missing from the release: {$relative}");
            }
            $this->ensureDir(dirname($target));
            $this->atomicWrite($target, (string) file_get_contents($source));
            if (str_ends_with($target, '.php') && function_exists('opcache_invalidate')) {
                @opcache_invalidate($target, true);
            }
        }
    }

    private function removeObsoletePublicFiles(string $oldRelease, string $newRelease): void
    {
        if (! is_file($oldRelease.'/PUBLIC_MANIFEST')) {
            return;
        }
        $keep = array_flip($this->publicManifest($newRelease));
        foreach ($this->publicManifest($oldRelease) as $relative) {
            if (! isset($keep[$relative])) {
                @unlink($this->public.'/'.$relative);
            }
        }
    }

    private function writePointer(string $release): void
    {
        $pointer = $this->public.'/.ownbook-release.php';
        $this->atomicWrite($pointer, "<?php\n\n// The active Ownbook release. Written by the updater.\nreturn __DIR__.'/../releases/".$release."';\n");
        if (function_exists('opcache_invalidate')) {
            @opcache_invalidate($pointer, true);
        }
    }

    private function activeRelease(): ?string
    {
        $pointer = $this->public.'/.ownbook-release.php';
        if (! is_file($pointer)) {
            return null;
        }
        $contents = (string) file_get_contents($pointer);

        return preg_match("~/releases/([0-9A-Za-z][0-9A-Za-z.+_-]{0,63})'~", $contents, $m) === 1 ? $m[1] : null;
    }

    /** @return bool|null true when /up answered 200, false for another status, null when it could not be loaded */
    private function healthCheck(): ?bool
    {
        if (! function_exists('curl_init')) {
            return null;
        }
        $ch = curl_init($this->url('/up'));
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_TIMEOUT => 20,
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_HTTPHEADER => ['Cache-Control: no-cache'],
        ]);
        curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $failed = curl_errno($ch) !== 0;
        curl_close($ch);

        if ($failed || $code === 0) {
            return null;
        }

        return $code === 200;
    }

    private function prune(?string $previous): void
    {
        foreach (glob($this->releases.'/*', GLOB_ONLYDIR) ?: [] as $dir) {
            $name = basename($dir);
            if ($name === $this->release || $name === $previous) {
                continue;
            }
            $this->removeTree($dir);
        }
        foreach (glob($this->releases.'/.staging-*', GLOB_ONLYDIR) ?: [] as $dir) {
            $this->removeTree($dir);
        }
    }

    private function removeZip(): void
    {
        $zip = basename((string) ($this->ticket['zip'] ?? ''));
        if ($zip !== '' && str_ends_with($zip, '.zip')) {
            @unlink($this->shared.'/updates/'.$zip);
        }
    }

    private function url(string $path): string
    {
        $url = '';
        if ($this->app !== null) {
            $url = (string) $this->app->make('config')->get('app.url');
        }
        if ($url === '') {
            $https = (! empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
            $url = ($https ? 'https' : 'http').'://'.($_SERVER['HTTP_HOST'] ?? 'localhost');
        }

        return rtrim($url, '/').$path;
    }

    private function removeTree(string $dir): void
    {
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST,
        );
        foreach ($iterator as $item) {
            /** @var SplFileInfo $item */
            $item->isDir() && ! $item->isLink() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
        }
        @rmdir($dir);
    }

    private function atomicWrite(string $target, string $contents): void
    {
        $tmp = $target.'.tmp-'.bin2hex(random_bytes(4));
        if (file_put_contents($tmp, $contents) === false || ! @rename($tmp, $target)) {
            @unlink($tmp);
            throw new OwnbookUpdateFailure('Could not write '.basename($target).'. Check that the folder is writable.');
        }
        @chmod($target, 0644);
    }

    private function ensureDir(string $dir): void
    {
        if (! is_dir($dir) && ! @mkdir($dir, 0755, true) && ! is_dir($dir)) {
            throw new OwnbookUpdateFailure('Could not create the folder '.$dir.'.');
        }
    }

    /** @param array<string, mixed> $context */
    private function log(string $event, ?Throwable $e, array $context = []): void
    {
        $entry = ['time' => date(DATE_ATOM), 'event' => $event, 'release' => $this->release] + $context;
        if ($e !== null) {
            $entry['error'] = get_class($e).': '.$e->getMessage();
        }
        @file_put_contents($this->shared.'/storage/logs/update.log', json_encode($entry, JSON_UNESCAPED_SLASHES)."\n", FILE_APPEND | LOCK_EX);
    }

    private function page(int $status, string $title, string $message, bool $dashboardLink): never
    {
        if ($this->lock) {
            flock($this->lock, LOCK_UN);
        }
        http_response_code($status);
        header('Content-Type: text/html; charset=utf-8');
        header('Cache-Control: no-store');
        $h = fn (string $v) => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
        $base = rtrim((string) parse_url($this->url('/'), PHP_URL_PATH), '/');
        echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>'.$h($title).'</title></head>'
            .'<body style="font-family:system-ui,sans-serif;background:#f0f2f5;margin:0"><main style="max-width:640px;margin:40px auto;padding:0 16px">'
            .'<div style="background:#fff;border-radius:10px;padding:20px;box-shadow:0 1px 2px rgba(0,0,0,.12)">'
            .'<h1 style="margin-top:0;color:'.($status === 200 ? '#1877f2' : '#b3261e').'">'.$h($title).'</h1>'
            .'<p style="white-space:pre-wrap;line-height:1.5">'.$h($message).'</p>'
            .($dashboardLink ? '<p><a href="'.$h($base.'/dashboard/updates').'">Back to updates</a></p>' : '')
            .'</div></main></body></html>';
        exit;
    }
}

final class OwnbookUpdateFailure extends RuntimeException {}

(new OwnbookReleaseActivator($ownbookUpdateSite))->handle();
