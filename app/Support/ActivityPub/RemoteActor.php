<?php

namespace App\Support\ActivityPub;

use Illuminate\Support\Facades\Cache;
use InvalidArgumentException;

/**
 * A person or server on another fediverse site, as much of it as Ownbook needs:
 * where to deliver to, the public key that signs their requests, and how to show them.
 */
class RemoteActor
{
    /**
     * Fetch (or read from the day's cache) the actor at $url. A key address such as
     * https://example.social/users/ana#main-key leads to the same actor.
     *
     * @return array{id:string, inbox:string, shared_inbox:?string, key_id:string, public_key:string, username:?string, name:?string, url:?string, avatar:?string, domain:string}
     */
    public static function get(string $url, bool $fresh = false): array
    {
        $url = strtok($url, '#');
        if (! preg_match('~^https?://~i', $url)) {
            throw new InvalidArgumentException('not a web address');
        }
        $key = 'ap-actor:'.hash('sha256', $url);
        if (! $fresh && is_array($cached = Cache::get($key))) {
            return $cached;
        }

        $doc = Transport::instance()->getJson($url);
        // A key document points at its owner.
        if (! isset($doc['inbox']) && isset($doc['owner']) && is_string($doc['owner']) && static::sameHost($doc['owner'], $url)) {
            $doc = Transport::instance()->getJson($doc['owner']);
        }

        $id = (string) ($doc['id'] ?? '');
        $inbox = (string) ($doc['inbox'] ?? '');
        $pk = $doc['publicKey'] ?? null;
        if (is_array($pk) && array_is_list($pk)) {
            $pk = $pk[0] ?? null;
        }
        $pem = is_array($pk) ? (string) ($pk['publicKeyPem'] ?? '') : '';
        $keyId = is_array($pk) ? (string) ($pk['id'] ?? '') : '';

        if ($id === '' || $inbox === '' || $pem === '' || ! static::sameHost($id, $url) || ! static::sameHost($inbox, $id)) {
            throw new InvalidArgumentException('not a usable actor');
        }
        if (! preg_match('~^https?://~i', $inbox)) {
            throw new InvalidArgumentException('bad inbox');
        }

        $shared = $doc['endpoints']['sharedInbox'] ?? null;
        $icon = $doc['icon'] ?? null;
        if (is_array($icon) && array_is_list($icon)) {
            $icon = $icon[0] ?? null;
        }
        $avatar = is_array($icon) ? ($icon['url'] ?? null) : (is_string($icon) ? $icon : null);
        if (is_array($avatar)) {
            $avatar = $avatar['href'] ?? null;
        }
        $profile = $doc['url'] ?? null;
        if (is_array($profile)) {
            $profile = $profile['href'] ?? ($profile[0]['href'] ?? ($profile[0] ?? null));
        }

        $actor = [
            'id' => $id,
            'inbox' => $inbox,
            'shared_inbox' => is_string($shared) && preg_match('~^https?://~i', $shared) ? $shared : null,
            'key_id' => $keyId !== '' ? $keyId : $id,
            'public_key' => $pem,
            'username' => is_string($doc['preferredUsername'] ?? null) ? mb_substr($doc['preferredUsername'], 0, 100) : null,
            'name' => is_string($doc['name'] ?? null) ? mb_substr(strip_tags($doc['name']), 0, 150) : null,
            'url' => is_string($profile) && preg_match('~^https?://~i', $profile) ? $profile : null,
            'avatar' => is_string($avatar) && preg_match('~^https://~i', $avatar) ? $avatar : null,
            'domain' => strtolower((string) parse_url($id, PHP_URL_HOST)),
        ];
        Cache::put($key, $actor, now()->addDay());

        return $actor;
    }

    public static function forget(string $url): void
    {
        Cache::forget('ap-actor:'.hash('sha256', strtok($url, '#')));
    }

    public static function sameHost(string $a, string $b): bool
    {
        $ha = strtolower((string) parse_url($a, PHP_URL_HOST));

        return $ha !== '' && $ha === strtolower((string) parse_url($b, PHP_URL_HOST));
    }
}
