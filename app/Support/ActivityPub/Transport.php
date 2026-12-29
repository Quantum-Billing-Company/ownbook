<?php

namespace App\Support\ActivityPub;

use App\Support\SafeFetcher;
use InvalidArgumentException;

/**
 * Signed HTTP requests to other fediverse servers. Like SafeFetcher, it only talks to
 * public addresses on ports 80 and 443 and pins the connection to the checked address,
 * because the addresses come from other servers. Tests swap it for a fake through the
 * container (app()->instance(Transport::class, ...)).
 */
class Transport
{
    public const MAX_BYTES = 1_000_000;

    public static function instance(): self
    {
        return app(self::class);
    }

    /**
     * Fetch an ActivityPub document (an actor, a key) and decode it.
     *
     * @return array<string, mixed>
     */
    public function getJson(string $url): array
    {
        for ($hop = 0; $hop <= 3; $hop++) {
            $res = $this->send('GET', $url, null);
            if ($res['status'] >= 300 && $res['status'] < 400 && $res['location'] !== '') {
                $url = $res['location'];

                continue;
            }
            if ($res['status'] !== 200) {
                throw new InvalidArgumentException('HTTP '.$res['status'].' from '.parse_url($url, PHP_URL_HOST));
            }
            $data = json_decode($res['body'], true);
            if (! is_array($data)) {
                throw new InvalidArgumentException('not JSON from '.parse_url($url, PHP_URL_HOST));
            }

            return $data;
        }

        throw new InvalidArgumentException('too many redirects');
    }

    /**
     * Send an activity to an inbox. Returns the HTTP status (0 when unreachable) and
     * the start of the answer.
     *
     * @return array{status:int, body:string}
     */
    public function post(string $url, string $json): array
    {
        $res = $this->send('POST', $url, $json);

        return ['status' => $res['status'], 'body' => substr($res['body'], 0, 300)];
    }

    /**
     * @return array{status:int, body:string, location:string}
     */
    protected function send(string $method, string $url, ?string $body): array
    {
        if (! function_exists('curl_init')) {
            throw new InvalidArgumentException('This server has no cURL.');
        }
        [$host, $port, $ip] = SafeFetcher::check($url);

        $keys = Federation::keys();
        $signed = Signature::sign($method, $url, $body, Federation::keyId(), $keys['private']);
        $headers = ['Accept: application/activity+json, application/ld+json; profile="https://www.w3.org/ns/activitystreams"'];
        foreach ($signed as $name => $value) {
            $headers[] = $name.': '.$value;
        }

        $out = '';
        $tooBig = false;
        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL => $url,
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 15,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_USERAGENT => 'Ownbook/'.config('app.version').' (+'.url('/').')',
            CURLOPT_ENCODING => '',
            CURLOPT_WRITEFUNCTION => function ($ch, $chunk) use (&$out, &$tooBig) {
                $out .= $chunk;
                if (strlen($out) > self::MAX_BYTES) {
                    $tooBig = true;

                    return 0;
                }

                return strlen($chunk);
            },
        ]);
        if ($body !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        }

        $proxy = (string) config('services.fetch.proxy', '');
        if ($proxy !== '') {
            curl_setopt($ch, CURLOPT_PROXY, $proxy);
        } else {
            curl_setopt($ch, CURLOPT_PROXY, '');
            curl_setopt($ch, CURLOPT_RESOLVE, [$host.':'.$port.':'.(str_contains($ip, ':') ? '['.$ip.']' : $ip)]);
        }
        if ($ca = (string) config('services.fetch.ca_bundle', '')) {
            curl_setopt($ch, CURLOPT_CAINFO, $ca);
        }

        curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $location = (string) (curl_getinfo($ch, CURLINFO_REDIRECT_URL) ?: '');
        curl_close($ch);

        if ($tooBig) {
            throw new InvalidArgumentException('the answer is too large');
        }

        return ['status' => $status, 'body' => $out, 'location' => $location];
    }
}
