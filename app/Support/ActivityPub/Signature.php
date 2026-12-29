<?php

namespace App\Support\ActivityPub;

/**
 * HTTP Signatures (draft-cavage-http-signatures-12, rsa-sha256), the way Mastodon,
 * Threads and other fediverse servers sign and check what they send each other.
 */
class Signature
{
    /** Requests older or newer than this (by their Date header) are refused. */
    public const MAX_SKEW = 12 * 3600;

    /**
     * Headers to add to an outgoing request so the other server knows it came from
     * this site. $body is null for GET.
     *
     * @return array<string, string>
     */
    public static function sign(string $method, string $url, ?string $body, string $keyId, string $privateKey): array
    {
        $parts = parse_url($url);
        $target = ($parts['path'] ?? '/').(isset($parts['query']) ? '?'.$parts['query'] : '');
        $host = $parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : '');

        $headers = [
            'Host' => $host,
            'Date' => gmdate('D, d M Y H:i:s').' GMT',
        ];
        $names = ['(request-target)', 'host', 'date'];
        if ($body !== null) {
            $headers['Digest'] = 'SHA-256='.base64_encode(hash('sha256', $body, true));
            $headers['Content-Type'] = Federation::CONTENT_TYPE;
            $names[] = 'digest';
            $names[] = 'content-type';
        }

        $lines = [];
        foreach ($names as $name) {
            $lines[] = $name === '(request-target)'
                ? '(request-target): '.strtolower($method).' '.$target
                : $name.': '.$headers[static::canonical($name)];
        }
        openssl_sign(implode("\n", $lines), $signature, $privateKey, OPENSSL_ALGO_SHA256);

        $headers['Signature'] = sprintf('keyId="%s",algorithm="rsa-sha256",headers="%s",signature="%s"',
            $keyId, implode(' ', $names), base64_encode($signature));

        return $headers;
    }

    /**
     * Read a Signature header into its parts.
     *
     * @return array{keyId:string, headers:list<string>, signature:string, algorithm:string}|null
     */
    public static function parse(?string $header): ?array
    {
        if (! $header) {
            return null;
        }
        preg_match_all('/(\w+)="([^"]*)"/', $header, $m, PREG_SET_ORDER);
        $out = [];
        foreach ($m as [, $k, $v]) {
            $out[$k] = $v;
        }
        if (empty($out['keyId']) || empty($out['signature'])) {
            return null;
        }

        return [
            'keyId' => $out['keyId'],
            'headers' => preg_split('/\s+/', strtolower(trim($out['headers'] ?? 'date'))),
            'signature' => $out['signature'],
            'algorithm' => strtolower($out['algorithm'] ?? 'rsa-sha256'),
        ];
    }

    /**
     * Check a signed request against the sender's public key. Throws with the reason
     * when it does not hold.
     *
     * @param  array<string, string>  $headers  lower-case header names => values
     */
    public static function verify(array $parsed, string $method, string $target, array $headers, string $body, string $publicKeyPem): void
    {
        if (! in_array($parsed['algorithm'], ['rsa-sha256', 'hs2019'], true)) {
            throw new \RuntimeException('unsupported signature algorithm');
        }

        $signed = $parsed['headers'];
        if ($method === 'post' && (! in_array('digest', $signed, true) || ! in_array('(request-target)', $signed, true))) {
            throw new \RuntimeException('the signature must cover the digest and the request target');
        }
        if (! in_array('date', $signed, true) && ! in_array('(created)', $signed, true)) {
            throw new \RuntimeException('the signature must cover the date');
        }

        if (isset($headers['date'])) {
            $time = strtotime($headers['date']);
            if ($time === false || abs(time() - $time) > self::MAX_SKEW) {
                throw new \RuntimeException('the Date header is too old or in the future');
            }
        }

        if ($method === 'post') {
            $digest = (string) ($headers['digest'] ?? '');
            $want = base64_encode(hash('sha256', $body, true));
            $match = false;
            foreach (explode(',', $digest) as $one) {
                [$alg, $value] = array_pad(explode('=', trim($one), 2), 2, '');
                if (strtolower($alg) === 'sha-256' && hash_equals($want, $value)) {
                    $match = true;
                }
            }
            if (! $match) {
                throw new \RuntimeException('the Digest header does not match the body');
            }
        }

        $lines = [];
        foreach ($signed as $name) {
            if ($name === '(request-target)') {
                $lines[] = '(request-target): '.$method.' '.$target;
            } elseif ($name === '(created)' || $name === '(expires)') {
                throw new \RuntimeException('unsupported signature field '.$name);
            } elseif (array_key_exists($name, $headers)) {
                $lines[] = $name.': '.$headers[$name];
            } else {
                throw new \RuntimeException('a signed header is missing: '.$name);
            }
        }

        $key = openssl_pkey_get_public($publicKeyPem);
        if ($key === false) {
            throw new \RuntimeException('the sender\'s public key is not readable');
        }
        $raw = base64_decode($parsed['signature'], true);
        if ($raw === false || openssl_verify(implode("\n", $lines), $raw, $key, OPENSSL_ALGO_SHA256) !== 1) {
            throw new \RuntimeException('the signature does not match');
        }
    }

    protected static function canonical(string $name): string
    {
        return implode('-', array_map('ucfirst', explode('-', $name)));
    }
}
