<?php

namespace App\Http\Controllers;

use App\Support\ReleaseArchive;
use App\Support\ReleaseLayout;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;
use Throwable;

/**
 * One-click updates for a release install, without a terminal.
 *
 * Step 1 (here, in the running version): take the new release zip, unpack its
 * releases/<version> folder and check every file against SHA256SUMS.
 * Step 2 (the new version's deploy/activate.php, reached through public/index.php
 * before the old code loads): run the database migrations from PHP, rebuild the
 * caches, publish the new web files and switch the pointer, then check /up and
 * go back to the previous version if the site does not answer.
 */
class UpdateController extends Controller
{
    public function show(): View
    {
        $site = ReleaseLayout::siteRoot(base_path());

        return view('updates.show', [
            'releaseInstall' => $site !== null,
            'version' => config('app.version'),
            'zips' => $site !== null ? $this->waitingZips($site) : [],
            'releases' => $site !== null ? $this->installedReleases($site) : [],
            'hasZip' => class_exists(\ZipArchive::class),
            'uploadLimit' => ini_get('upload_max_filesize') ?: '?',
            'ticket' => session('update_ticket'),
        ]);
    }

    public function prepare(Request $request): RedirectResponse
    {
        $site = ReleaseLayout::siteRoot(base_path());
        if ($site === null) {
            return back()->withErrors(['update' => __('This copy runs from a plain folder. Update it with git pull, composer install and php artisan migrate.')]);
        }

        $request->validate([
            'release_zip' => ['nullable', 'file', 'mimes:zip'],
            'waiting' => ['nullable', 'string', 'max:200'],
        ]);

        $updates = $site.'/shared/updates';
        if (! is_dir($updates)) {
            @mkdir($updates, 0750, true);
        }

        if ($request->hasFile('release_zip')) {
            $name = 'upload-'.date('Ymd-His').'-'.bin2hex(random_bytes(3)).'.zip';
            $request->file('release_zip')->move($updates, $name);
            $zip = $updates.'/'.$name;
        } elseif (in_array((string) $request->input('waiting'), $this->waitingZips($site), true)) {
            $zip = $updates.'/'.$request->input('waiting');
        } else {
            return back()->withErrors(['update' => __('Choose the release zip to upload, or one that is already in shared/updates.')]);
        }

        @set_time_limit(300);

        try {
            $staged = ReleaseArchive::stage($zip, $site, ReleaseLayout::release(base_path()));
        } catch (Throwable $e) {
            Log::warning('Ownbook update could not be prepared', ['message' => $e->getMessage()]);

            return back()->withErrors(['update' => $e->getMessage()]);
        }

        $token = bin2hex(random_bytes(32));
        $ticketDir = $site.'/shared/update';
        if (! is_dir($ticketDir)) {
            @mkdir($ticketDir, 0750, true);
        }
        file_put_contents($ticketDir.'/ticket.json', json_encode([
            'release' => $staged['release'],
            'token_sha256' => hash('sha256', $token),
            'manifest_sha256' => $staged['manifest_sha256'],
            'zip' => basename($zip),
            'from' => ReleaseLayout::release(base_path()),
            'expires' => time() + 900,
        ], JSON_UNESCAPED_SLASHES));
        @chmod($ticketDir.'/ticket.json', 0640);

        return redirect()->route('updates')->with('update_ticket', [
            'release' => $staged['release'],
            'files' => $staged['files'],
            'token' => $token,
        ]);
    }

    /** Rebuild the cached settings, routes, views and events, after editing shared/.env by hand. */
    public function caches(): RedirectResponse
    {
        Artisan::call('optimize:clear');
        if (ReleaseLayout::siteRoot(base_path()) !== null) {
            Artisan::call('optimize');
        }

        return back()->with('status', __('The caches were rebuilt.'));
    }

    /** @return list<string> */
    private function waitingZips(string $site): array
    {
        $files = glob($site.'/shared/updates/*.zip') ?: [];

        return array_values(array_map('basename', array_filter($files, 'is_file')));
    }

    /** @return list<string> */
    private function installedReleases(string $site): array
    {
        $dirs = glob($site.'/releases/*', GLOB_ONLYDIR) ?: [];

        return array_values(array_filter(array_map('basename', $dirs), fn ($d) => preg_match(ReleaseArchive::VERSION_PATTERN, $d) === 1));
    }
}
