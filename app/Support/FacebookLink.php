<?php

namespace App\Support;

use Throwable;

/**
 * Facebook share links (facebook.com/share/p/..., /share/v/..., /share/r/..., fb.watch/...)
 * are short links that Facebook's embed players don't accept: they show "This Facebook
 * post is no longer available". They redirect to the real post address, so they are
 * resolved once, when a post is saved, and the real address is stored instead.
 */
class FacebookLink
{
    /** Query keys that are part of a Facebook post's address (the rest is tracking). */
    protected const KEEP_QUERY = ['story_fbid', 'id', 'v', 'fbid', 'set'];

    public static function isFacebook(?string $url): bool
    {
        $host = strtolower((string) parse_url((string) $url, PHP_URL_HOST));

        return in_array($host, ['fb.watch', 'fb.me', 'fb.com', 'www.fb.com'], true)
            || $host === 'facebook.com' || str_ends_with($host, '.facebook.com');
    }

    /** A short or share link that has to be followed to find the real post address. */
    public static function needsResolving(?string $url): bool
    {
        if (! self::isFacebook($url)) {
            return false;
        }
        $host = strtolower((string) parse_url((string) $url, PHP_URL_HOST));
        $path = (string) parse_url((string) $url, PHP_URL_PATH);

        return in_array($host, ['fb.watch', 'fb.me'], true) || (bool) preg_match('~^/share/~i', $path);
    }

    /** The address of a post, video, reel or photo itself (what the embed players accept). */
    public static function isCanonical(?string $url): bool
    {
        if (! self::isFacebook($url) || self::needsResolving($url)) {
            return false;
        }
        $path = (string) parse_url((string) $url, PHP_URL_PATH);
        parse_str((string) parse_url((string) $url, PHP_URL_QUERY), $q);

        return (bool) preg_match('~^/(?:[^/]+/(?:posts|videos|photos)/|reel/|photo/?$|photo\.php|permalink\.php|story\.php|groups/[^/]+/(?:posts|permalink)/)~i', $path)
            || isset($q['story_fbid']) || isset($q['fbid']) || (str_starts_with($path, '/watch') && isset($q['v']));
    }

    /** The www.facebook.com address with tracking parts (rdid, share_url, mibextid...) removed. */
    public static function clean(string $url): string
    {
        $path = (string) parse_url($url, PHP_URL_PATH);
        parse_str((string) parse_url($url, PHP_URL_QUERY), $q);
        $q = array_intersect_key($q, array_flip(self::KEEP_QUERY));

        return 'https://www.facebook.com'.($path ?: '/').($q ? '?'.http_build_query($q) : '');
    }

    /**
     * Follow a share link to the post it points to. Returns the cleaned post address, or
     * null when Facebook doesn't say (for example it asks to log in: the post isn't public).
     *
     * @param  callable|null  $fetch  for tests: fn(string $url, callable $stopAt): array{url:string, body:string}
     */
    public static function resolve(string $url, ?callable $fetch = null): ?string
    {
        if (! self::needsResolving($url)) {
            return self::isCanonical($url) ? self::clean($url) : null;
        }

        $fetch ??= fn (string $u, callable $stopAt) => SafeFetcher::get($u, 2_000_000, null, $stopAt);

        try {
            $res = $fetch($url, fn (string $next) => self::isCanonical($next));
        } catch (Throwable) {
            return null;
        }

        if (self::isCanonical($res['url'] ?? '')) {
            return self::clean($res['url']);
        }

        // Some answers are a page with the post's address in its tags instead of a redirect.
        $body = (string) ($res['body'] ?? '');
        foreach (['~<meta[^>]+property=["\']og:url["\'][^>]+content=["\']([^"\']+)~i', '~<link[^>]+rel=["\']canonical["\'][^>]+href=["\']([^"\']+)~i'] as $re) {
            if (preg_match($re, $body, $m)) {
                $found = html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
                if (self::isCanonical($found)) {
                    return self::clean($found);
                }
            }
        }

        return null;
    }

    /** The resolved address when the link needs it and Facebook gives one, else the link as it was. */
    public static function normalise(string $url): string
    {
        return self::needsResolving($url) ? (self::resolve($url) ?? $url) : $url;
    }
}
