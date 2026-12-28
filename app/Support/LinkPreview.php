<?php

namespace App\Support;

use DOMDocument;
use DOMXPath;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Throwable;

/**
 * Reads a page's title, description and picture (OpenGraph and meta tags) for a link card.
 * The picture is copied onto the site so visitors never load it from the other site.
 */
class LinkPreview
{
    /** Sites that only show a sign-in page to servers. They are shown with their own embed instead. */
    public const NO_FETCH_HOSTS = ['facebook.com', 'fb.watch', 'fb.com', 'instagram.com', 'threads.net'];

    /**
     * @return array{url:string, title:?string, description:?string, image:?string, site_name:?string}|null
     */
    public static function fetch(string $url, bool $copyImage = true): ?array
    {
        $host = strtolower(preg_replace('/^(www\.|m\.|web\.)/', '', (string) parse_url($url, PHP_URL_HOST)));
        if (in_array($host, self::NO_FETCH_HOSTS, true)) {
            return null;
        }

        return Cache::remember('link-preview:'.sha1($url.($copyImage ? '1' : '0')), now()->addDay(), function () use ($url, $copyImage) {
            $res = SafeFetcher::get($url);

            if ($res['status'] >= 400) {
                throw new InvalidArgumentException(__('The page answered with an error (HTTP :status).', ['status' => $res['status']]));
            }

            if (! str_contains(strtolower($res['type']), 'html')) {
                return ['url' => $res['url'], 'title' => basename((string) parse_url($res['url'], PHP_URL_PATH)) ?: $res['url'], 'description' => null, 'image' => null, 'site_name' => parse_url($res['url'], PHP_URL_HOST)];
            }

            $meta = self::parse($res['body'], $res['type']);
            $image = null;

            if ($copyImage && $meta['image']) {
                $imageUrl = self::absolute($meta['image'], $res['url']);
                try {
                    $image = $imageUrl ? SafeFetcher::copyImage($imageUrl)['path'] : null;
                } catch (Throwable) {
                    $image = null;
                }
            }

            return [
                'url' => $res['url'],
                'title' => $meta['title'] ? Str::limit($meta['title'], 200) : null,
                'description' => $meta['description'] ? Str::limit($meta['description'], 400) : null,
                'image' => $image,
                'site_name' => $meta['site_name'] ? Str::limit($meta['site_name'], 80) : parse_url($res['url'], PHP_URL_HOST),
            ];
        });
    }

    public static function parse(string $html, string $contentType = ''): array
    {
        $charset = 'UTF-8';
        if (preg_match('/charset=([\w-]+)/i', $contentType, $m) || preg_match('/<meta[^>]+charset=["\']?([\w-]+)/i', substr($html, 0, 4096), $m)) {
            $charset = strtoupper($m[1]);
        }
        if ($charset !== 'UTF-8' && function_exists('mb_convert_encoding')) {
            $converted = @mb_convert_encoding($html, 'UTF-8', $charset);
            if (is_string($converted)) {
                $html = $converted;
            }
        }

        $doc = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        $xp = new DOMXPath($doc);

        $meta = function (array $names) use ($xp): ?string {
            foreach ($names as $name) {
                foreach (['property', 'name', 'itemprop'] as $attr) {
                    $node = $xp->query('//meta[translate(@'.$attr.',"ABCDEFGHIJKLMNOPQRSTUVWXYZ","abcdefghijklmnopqrstuvwxyz")="'.$name.'"]/@content')->item(0);
                    if ($node && trim($node->nodeValue) !== '') {
                        return trim(html_entity_decode($node->nodeValue, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                    }
                }
            }

            return null;
        };

        $title = $meta(['og:title', 'twitter:title']);
        if (! $title) {
            $node = $xp->query('//title')->item(0);
            $title = $node ? trim(preg_replace('/\s+/u', ' ', $node->textContent)) : null;
        }

        return [
            'title' => $title ?: null,
            'description' => $meta(['og:description', 'twitter:description', 'description']),
            'image' => $meta(['og:image:secure_url', 'og:image', 'og:image:url', 'twitter:image', 'twitter:image:src']),
            'site_name' => $meta(['og:site_name', 'application-name']),
        ];
    }

    public static function absolute(string $maybeRelative, string $base): ?string
    {
        if (preg_match('~^https?://~i', $maybeRelative)) {
            return $maybeRelative;
        }
        if (str_starts_with($maybeRelative, '//')) {
            return (parse_url($base, PHP_URL_SCHEME) ?: 'https').':'.$maybeRelative;
        }
        $p = parse_url($base);
        if (empty($p['host'])) {
            return null;
        }
        $root = $p['scheme'].'://'.$p['host'].(isset($p['port']) ? ':'.$p['port'] : '');
        if (str_starts_with($maybeRelative, '/')) {
            return $root.$maybeRelative;
        }
        $dir = rtrim(dirname($p['path'] ?? '/'), '/');

        return $root.$dir.'/'.$maybeRelative;
    }

    /**
     * Find the first web address in a piece of text.
     */
    public static function firstUrl(?string $text): ?string
    {
        if ($text && preg_match('~https?://[^\s<>"\'\]\[]+~iu', $text, $m)) {
            return rtrim($m[0], '.,;:!?)»”');
        }

        return null;
    }
}
