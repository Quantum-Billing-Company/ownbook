<?php

namespace App\Support;

use App\Models\DirectoryRequest;
use App\Models\Setting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Throwable;

/**
 * The Ownbook Reader list (the feeds.json file in Quantum-Billing-Company/ownbook-feed).
 *
 * No Ownbook install holds a GitHub key. A site that wants to join (or leave) sends a
 * request to the directory hub (an Ownbook site, faceprintlab.com by default). The hub
 * checks that the request really comes from that site (it fetches a one-time proof from
 * the site's own /api/directory/proof/{token}) and that the site's /feed is an Ownbook
 * feed, then keeps the request in a public list (/api/directory/requests). A scheduled
 * GitHub Action in ownbook-feed reads that list, checks each site again and opens a pull
 * request; nothing is listed until the owner of ownbook-feed merges it.
 */
class Directory
{
    public const PROOF_TEXT = 'ownbook-directory-proof';

    public const PROOF_MINUTES = 10;

    /** Answers the hub gives (error codes). */
    public const ERRORS = ['not_https', 'unreachable', 'no_proof', 'not_ownbook', 'invalid', 'busy', 'hub', 'no_hub'];

    /** The text for a result code, in the current language. */
    public static function text(string $code): string
    {
        return match ($code) {
            'asked_join' => __('Your request to join the Ownbook Reader list was sent. Each site is checked by hand before it is listed.'),
            'asked_leave' => __('Your request to leave the Ownbook Reader list was sent.'),
            'not_https' => __('Your site needs an https address first.'),
            'unreachable' => __('The directory could not open your site. Check that it is online and try again.'),
            'no_proof' => __('The directory could not confirm that the request came from your site.'),
            'not_ownbook' => __('The directory could not read your site\'s feed.'),
            'invalid' => __('The request was not valid.'),
            'busy' => __('The directory has too many requests right now. Try again later.'),
            'hub' => __('This site is the directory itself.'),
            default => __('The directory could not be reached. Try again later.'),
        };
    }

    public static function hubUrl(): string
    {
        return rtrim((string) config('services.directory.hub'), '/');
    }

    /** This site's own address (APP_URL), not the address the current visitor typed. */
    public static function ownUrl(): string
    {
        return rtrim((string) config('app.url'), '/');
    }

    /** True on the site that receives the requests (its address has the hub's host). */
    public static function isHub(): bool
    {
        $hub = parse_url(static::hubUrl(), PHP_URL_HOST);

        return is_string($hub) && strtolower($hub) === strtolower((string) parse_url(static::ownUrl(), PHP_URL_HOST));
    }

    /** "https://example.com" or "https://example.com/blog", or null when not a plain web address. */
    public static function normalizeSite(string $url): ?string
    {
        $url = trim($url);
        $p = parse_url($url);
        if (! $p || empty($p['host']) || ! in_array(strtolower($p['scheme'] ?? ''), ['http', 'https'], true)
            || isset($p['user']) || isset($p['pass']) || isset($p['query']) || isset($p['fragment']) || strlen($url) > 200) {
            return null;
        }
        $port = isset($p['port']) ? ':'.$p['port'] : '';
        $path = rtrim($p['path'] ?? '', '/');
        if ($path !== '' && ! preg_match('#^(/[A-Za-z0-9._\-~]+)+$#', $path)) {
            return null;
        }

        return strtolower($p['scheme']).'://'.strtolower($p['host']).$port.$path;
    }

    // ---- The asking site ----

    /**
     * Ask the hub to add this site to the Reader list ('join') or take it off ('leave').
     *
     * @return array{ok:bool, message:string}
     */
    public static function ask(string $action): array
    {
        $action = $action === 'leave' ? 'leave' : 'join';
        if (static::isHub()) {
            return static::remember($action, false, 'hub');
        }

        $site = static::normalizeSite(static::ownUrl());
        if ($site === null || ! str_starts_with($site, 'https://')) {
            return static::remember($action, false, 'not_https');
        }

        $token = Str::random(40);
        Setting::put('directory_proof', hash('sha256', $token).'|'.(time() + static::PROOF_MINUTES * 60));

        try {
            $response = Http::timeout(30)->connectTimeout(8)->acceptJson()->asJson()
                ->withUserAgent('Ownbook/'.config('app.version').' (directory request)')
                ->post(static::hubUrl().'/api/directory/join', [
                    'site' => $site,
                    'token' => $token,
                    'action' => $action,
                    'version' => (string) config('app.version'),
                ]);
            $code = $response->successful() && $response->json('ok') === true
                ? 'ok'
                : (string) ($response->json('error') ?: ($response->status() === 429 ? 'busy' : 'no_hub'));
        } catch (Throwable) {
            $code = 'no_hub';
        } finally {
            Setting::put('directory_proof', '');
        }

        Cache::forget('directory_listed');

        return static::remember($action, $code === 'ok', $code);
    }

    /** True when the one-time token matches the proof this site saved a moment ago. */
    public static function proofMatches(string $token): bool
    {
        [$hash, $until] = array_pad(explode('|', (string) Setting::get('directory_proof'), 2), 2, '0');

        return $hash !== '' && (int) $until >= time() && hash_equals($hash, hash('sha256', $token));
    }

    protected static function remember(string $action, bool $ok, string $code): array
    {
        Setting::put('directory_status', ($ok ? 'asked_' : 'failed_').$action);
        Setting::put('directory_error', $ok ? '' : (in_array($code, static::ERRORS, true) ? $code : 'no_hub'));
        Setting::put('directory_asked_at', (string) time());

        return ['ok' => $ok, 'message' => static::text($ok ? 'asked_'.$action : $code)];
    }

    /**
     * Whether this site's feed is in the Reader list now (read from GitHub, kept for a few
     * hours; null when the list could not be read).
     */
    public static function isListed(): ?bool
    {
        $feed = static::ownUrl().'/feed';
        $cached = Cache::get('directory_listed');
        if (is_array($cached) && ($cached['feed'] ?? '') === $feed) {
            return $cached['listed'];
        }

        $listed = null;
        try {
            $response = Http::timeout(4)->connectTimeout(3)->get((string) config('services.directory.list'));
            if ($response->successful() && is_array($response->json('feeds'))) {
                $own = rtrim(strtolower($feed), '/');
                $listed = collect($response->json('feeds'))
                    ->contains(fn ($f) => is_array($f) && rtrim(strtolower((string) ($f['url'] ?? '')), '/') === $own);
            }
        } catch (Throwable) {
            $listed = null;
        }
        Cache::put('directory_listed', ['feed' => $feed, 'listed' => $listed], now()->addHours($listed === null ? 1 : 6));

        return $listed;
    }

    // ---- The hub ----

    /**
     * Check a request from another site and keep it. Returns an error code or 'ok'.
     */
    public static function receive(string $siteInput, string $token, string $action, string $version = ''): string
    {
        if (! static::isHub()) {
            return 'invalid';
        }
        $site = static::normalizeSite($siteInput);
        if ($site === null || ! in_array($action, ['join', 'leave'], true) || ! preg_match('/^[A-Za-z0-9]{40}$/', $token)) {
            return 'invalid';
        }
        if (! str_starts_with($site, 'https://')) {
            return 'not_https';
        }
        if (strtolower((string) parse_url($site, PHP_URL_HOST)) === strtolower((string) parse_url(static::ownUrl(), PHP_URL_HOST))) {
            return 'hub';
        }
        if (DirectoryRequest::where('updated_at', '>', now()->subDay())->count() >= 200) {
            return 'busy';
        }

        // 1. The request must come from the site itself: it answers its own one-time proof.
        try {
            $proof = SafeFetcher::get($site.'/api/directory/proof/'.$token, 500_000, 'text/plain');
        } catch (InvalidArgumentException) {
            return 'unreachable';
        }
        if ($proof['status'] !== 200 || trim($proof['body']) !== static::PROOF_TEXT) {
            return 'no_proof';
        }

        // 2. The site has an Ownbook feed; its title and description come from there.
        try {
            $feed = static::readFeed($site.'/feed');
        } catch (InvalidArgumentException) {
            return 'not_ownbook';
        }

        DirectoryRequest::updateOrCreate(['site_url' => $site], [
            'feed_url' => $site.'/feed',
            'action' => $action,
            'title' => $feed['title'],
            'description' => $feed['description'],
            'version' => Str::limit(preg_replace('/[^A-Za-z0-9.\-+]/', '', $version), 30, ''),
        ])->touch();

        return 'ok';
    }

    /**
     * Read an Ownbook RSS feed: its title and description, cleaned and shortened.
     *
     * @return array{title:string, description:string}
     *
     * @throws InvalidArgumentException when it is not an Ownbook feed
     */
    public static function readFeed(string $url): array
    {
        $res = SafeFetcher::get($url, 3_000_000, 'application/rss+xml, application/xml;q=0.9, */*;q=0.5');
        if ($res['status'] !== 200) {
            throw new InvalidArgumentException('Feed answered '.$res['status']);
        }

        return static::parseFeed($res['body']);
    }

    /** @return array{title:string, description:string} */
    public static function parseFeed(string $xml): array
    {
        $previous = libxml_use_internal_errors(true);
        $doc = simplexml_load_string($xml, \SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOCDATA);
        libxml_use_internal_errors($previous);
        if ($doc === false || ! isset($doc->channel) || trim((string) $doc->channel->generator) !== 'Ownbook') {
            throw new InvalidArgumentException('Not an Ownbook feed');
        }
        $clean = fn (string $s, int $max) => Str::limit(trim(preg_replace('/\s+/u', ' ', preg_replace('/[\p{Cc}\p{Cf}]/u', ' ', strip_tags($s)))), $max, '');
        $title = $clean((string) $doc->channel->title, 80);
        if ($title === '') {
            throw new InvalidArgumentException('Feed has no title');
        }

        return ['title' => $title, 'description' => $clean((string) $doc->channel->description, 200)];
    }
}
