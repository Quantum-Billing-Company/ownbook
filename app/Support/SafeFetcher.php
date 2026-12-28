<?php

namespace App\Support;

use InvalidArgumentException;

/**
 * Fetches a public web address for link previews and image copies.
 *
 * It refuses anything that could reach the server itself or a private network:
 * only http/https on ports 80 and 443, every resolved address must be public,
 * the connection is pinned to the checked address, and each redirect is checked again.
 * Only the owner (dashboard, owner MCP, extension import) can make the site fetch.
 */
class SafeFetcher
{
    public const MAX_REDIRECTS = 3;

    /**
     * @return array{url:string, status:int, type:string, body:string}
     */
    public static function get(string $url, int $maxBytes = 2_000_000, ?string $accept = null, ?callable $stopAt = null): array
    {
        if (! function_exists('curl_init')) {
            throw new InvalidArgumentException(__('This server has no cURL, so links cannot be fetched.'));
        }

        for ($hop = 0; $hop <= self::MAX_REDIRECTS; $hop++) {
            [$host, $port, $ip] = self::check($url);

            $body = '';
            $tooBig = false;
            $ch = curl_init();
            curl_setopt_array($ch, [
                CURLOPT_URL => $url,
                CURLOPT_RETURNTRANSFER => false,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_CONNECTTIMEOUT => 5,
                CURLOPT_TIMEOUT => 10,
                CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
                CURLOPT_HTTPHEADER => [
                    'Accept: '.($accept ?: 'text/html,application/xhtml+xml;q=0.9,*/*;q=0.5'),
                    'Accept-Language: en,ar;q=0.8,*;q=0.5',
                ],
                CURLOPT_USERAGENT => 'Mozilla/5.0 (compatible; LLMSocialSite/1.0; link preview)',
                CURLOPT_ENCODING => '',
                CURLOPT_HEADER => false,
                CURLOPT_WRITEFUNCTION => function ($ch, $chunk) use (&$body, &$tooBig, $maxBytes) {
                    $body .= $chunk;
                    if (strlen($body) > $maxBytes) {
                        $tooBig = true;

                        return 0;
                    }

                    return strlen($chunk);
                },
            ]);

            $proxy = (string) config('services.fetch.proxy', '');
            if ($proxy !== '') {
                curl_setopt($ch, CURLOPT_PROXY, $proxy);
            } else {
                // Never route through a proxy from the environment, and connect only to the checked address.
                curl_setopt($ch, CURLOPT_PROXY, '');
                curl_setopt($ch, CURLOPT_RESOLVE, [$host.':'.$port.':'.(str_contains($ip, ':') ? '['.$ip.']' : $ip)]);
            }

            if ($ca = (string) config('services.fetch.ca_bundle', '')) {
                curl_setopt($ch, CURLOPT_CAINFO, $ca);
            }

            curl_exec($ch);
            $error = curl_error($ch);
            $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            $type = (string) curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
            $location = (string) (curl_getinfo($ch, CURLINFO_REDIRECT_URL) ?: '');
            curl_close($ch);

            if ($tooBig) {
                if ($maxBytes > 1_000_000 && str_contains($type, 'html')) {
                    // A long page: the head (where preview tags live) is already in $body.
                    return ['url' => $url, 'status' => $status, 'type' => $type, 'body' => $body];
                }
                throw new InvalidArgumentException(__('The file at that address is too large.'));
            }

            if ($error !== '' && $status === 0) {
                throw new InvalidArgumentException('The address could not be reached ('.$error.').');
            }

            if ($status >= 300 && $status < 400 && $location !== '') {
                // The caller only needs to know where it leads (for example a share link).
                if ($stopAt !== null && $stopAt($location)) {
                    return ['url' => $location, 'status' => $status, 'type' => '', 'body' => ''];
                }
                $url = $location;

                continue;
            }

            return ['url' => $url, 'status' => $status, 'type' => $type, 'body' => $body];
        }

        throw new InvalidArgumentException(__('The address redirected too many times.'));
    }

    /**
     * Validate a URL and resolve it to one public IP address.
     *
     * @return array{0:string, 1:int, 2:string}
     */
    public static function check(string $url): array
    {
        $parts = parse_url($url);
        $scheme = strtolower($parts['scheme'] ?? '');

        if (! in_array($scheme, ['http', 'https'], true) || empty($parts['host'])) {
            throw new InvalidArgumentException(__('Only http and https web addresses can be fetched.'));
        }

        if (isset($parts['user']) || isset($parts['pass'])) {
            throw new InvalidArgumentException(__('Web addresses with a user name or password are not fetched.'));
        }

        $port = (int) ($parts['port'] ?? ($scheme === 'https' ? 443 : 80));
        if (! in_array($port, [80, 443], true)) {
            throw new InvalidArgumentException(__('Only the standard web ports (80 and 443) can be fetched.'));
        }

        $host = strtolower(trim($parts['host'], '[]'));

        if (filter_var($host, FILTER_VALIDATE_IP)) {
            $ips = [$host];
        } else {
            if (in_array($host, ['localhost'], true) || str_ends_with($host, '.localhost') || str_ends_with($host, '.local') || str_ends_with($host, '.internal') || ! str_contains($host, '.')) {
                throw new InvalidArgumentException(__('That address points to a private network.'));
            }
            $ips = self::resolve($host);
        }

        if ($ips === []) {
            throw new InvalidArgumentException(__('That web address does not exist.'));
        }

        foreach ($ips as $ip) {
            if (! self::isPublicIp($ip)) {
                throw new InvalidArgumentException(__('That address points to a private network, so it is not fetched.'));
            }
        }

        return [$host, $port, $ips[0]];
    }

    protected static function resolve(string $host): array
    {
        $ips = [];

        $v4 = @gethostbynamel($host);
        if (is_array($v4)) {
            $ips = $v4;
        }

        if (function_exists('dns_get_record')) {
            $v6 = @dns_get_record($host, DNS_AAAA);
            foreach (is_array($v6) ? $v6 : [] as $record) {
                if (! empty($record['ipv6'])) {
                    $ips[] = $record['ipv6'];
                }
            }
        }

        return array_values(array_unique($ips));
    }

    public static function isPublicIp(string $ip): bool
    {
        // IPv4 written inside IPv6 (::ffff:10.0.0.1, ::10.0.0.1, 64:ff9b::10.0.0.1).
        if (str_contains($ip, ':') && preg_match('/(\d{1,3}(?:\.\d{1,3}){3})$/', $ip, $m)) {
            return self::isPublicIp($m[1]);
        }

        if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            return false;
        }

        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            $long = ip2long($ip);
            $blocked = [
                ['0.0.0.0', 8], ['100.64.0.0', 10], ['127.0.0.0', 8], ['169.254.0.0', 16],
                ['192.0.0.0', 24], ['192.0.2.0', 24], ['198.18.0.0', 15], ['198.51.100.0', 24],
                ['203.0.113.0', 24], ['224.0.0.0', 4], ['240.0.0.0', 4],
            ];
            foreach ($blocked as [$net, $bits]) {
                $mask = -1 << (32 - $bits);
                if (($long & $mask) === (ip2long($net) & $mask)) {
                    return false;
                }
            }

            return true;
        }

        $bin = inet_pton($ip);
        if ($bin === false) {
            return false;
        }
        $first = ord($bin[0]);
        $second = ord($bin[1]);

        // ::/8 (loopback, unspecified, mapped), fc00::/7 unique local, fe80::/10 link local, ff00::/8 multicast, 2001:db8::/32 docs.
        if ($first === 0 || ($first & 0xFE) === 0xFC || ($first === 0xFE && ($second & 0xC0) === 0x80) || $first === 0xFF) {
            return false;
        }
        if (substr($bin, 0, 4) === "\x20\x01\x0d\xb8") {
            return false;
        }

        return true;
    }

    /**
     * Download an image from the web and store it on the site.
     */
    public static function copyImage(string $url): array
    {
        $res = self::get($url, Uploads::IMAGE_MAX, 'image/avif,image/webp,image/png,image/jpeg,image/gif;q=0.9,*/*;q=0.5');

        if ($res['status'] !== 200) {
            throw new InvalidArgumentException('The image could not be downloaded (HTTP '.$res['status'].').');
        }

        $name = basename((string) parse_url($res['url'], PHP_URL_PATH)) ?: 'image';

        return Uploads::storeImage($res['body'], $name);
    }
}
