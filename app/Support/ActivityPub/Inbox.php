<?php

namespace App\Support\ActivityPub;

use App\Models\Follower;
use Illuminate\Http\Request;

/**
 * What other fediverse servers send to the site: follows, unfollows, profile changes
 * and deleted accounts. Every request must be signed by the person it speaks for.
 * Replies and likes from the fediverse are not taken in yet (they are acknowledged
 * and dropped).
 */
class Inbox
{
    public const MAX_BODY = 512 * 1024;

    /**
     * @return array{0:int, 1:string} HTTP status and a short reason
     */
    public static function handle(Request $request): array
    {
        $body = (string) $request->getContent();
        if (strlen($body) > self::MAX_BODY) {
            return [413, 'too large'];
        }
        $activity = json_decode($body, true);
        if (! is_array($activity) || ! is_string($activity['type'] ?? null)) {
            return [400, 'not an activity'];
        }
        $actorId = static::id($activity['actor'] ?? null);
        if ($actorId === null) {
            return [400, 'no actor'];
        }

        $type = $activity['type'];
        // Mastodon tells every server it knows when an account is deleted, and the
        // account's key is usually gone by then. Only followers matter here.
        if ($type === 'Delete' && static::id($activity['object'] ?? null) === $actorId) {
            $follower = Follower::findActor($actorId);
            if (! $follower) {
                return [202, 'ignored'];
            }
        }
        if (! in_array($type, ['Follow', 'Undo', 'Delete', 'Update', 'Move'], true)) {
            // Replies, likes, boosts and anything else: not taken in yet.
            return [202, 'ignored'];
        }

        $sig = Signature::parse($request->header('Signature'));
        if ($sig === null) {
            return [401, 'not signed'];
        }
        $headers = [];
        foreach ($request->headers->all() as $name => $values) {
            $headers[strtolower($name)] = implode(', ', $values);
        }
        $target = $request->getRequestUri();

        try {
            $signer = RemoteActor::get($sig['keyId']);
            try {
                Signature::verify($sig, 'post', $target, $headers, $body, $signer['public_key']);
            } catch (\RuntimeException $e) {
                // The key may have changed: fetch the actor again once.
                $signer = RemoteActor::get($sig['keyId'], true);
                Signature::verify($sig, 'post', $target, $headers, $body, $signer['public_key']);
            }
        } catch (\Throwable $e) {
            if ($type === 'Delete' && isset($follower)) {
                // The account is gone (its key answers 404/410): drop the follower.
                $follower->delete();

                return [202, 'removed'];
            }

            return [401, 'signature: '.$e->getMessage()];
        }

        if ($signer['id'] !== $actorId) {
            return [403, 'signed by someone else'];
        }

        switch ($type) {
            case 'Follow':
                if (! Federation::isOwnActor(static::id($activity['object'] ?? null))) {
                    return [202, 'not for this site'];
                }
                $follower = Follower::firstOrNew(['actor_hash' => Follower::hashFor($actorId)]);
                $follower->fill([
                    'actor' => $actorId,
                    'inbox' => $signer['inbox'],
                    'shared_inbox' => $signer['shared_inbox'],
                    'username' => $signer['username'],
                    'domain' => $signer['domain'],
                    'name' => $signer['name'],
                    'url' => $signer['url'],
                    'avatar' => $signer['avatar'],
                    'follow_id' => static::id($activity),
                ])->save();
                Outbox::enqueue([
                    '@context' => 'https://www.w3.org/ns/activitystreams',
                    'id' => Federation::actorId().'#accepts/'.bin2hex(random_bytes(8)),
                    'type' => 'Accept',
                    'actor' => Federation::actorId(),
                    'object' => static::stripContext($activity),
                ], [$signer['inbox']]);
                Outbox::kick();

                return [202, 'followed'];

            case 'Undo':
                $object = $activity['object'] ?? null;
                $objectType = is_array($object) ? ($object['type'] ?? null) : null;
                $follower = Follower::findActor($actorId);
                if ($follower && ($objectType === 'Follow' || (is_string($object) && $object === $follower->follow_id))) {
                    $follower->delete();

                    return [202, 'unfollowed'];
                }

                return [202, 'ignored'];

            case 'Delete':
                if (static::id($activity['object'] ?? null) === $actorId) {
                    Follower::findActor($actorId)?->delete();
                    RemoteActor::forget($actorId);
                }

                return [202, 'ok'];

            case 'Update':
            case 'Move':
                if (static::id($activity['object'] ?? null) === $actorId || $type === 'Move') {
                    $fresh = RemoteActor::get($actorId, true);
                    if ($follower = Follower::findActor($actorId)) {
                        $follower->fill([
                            'inbox' => $fresh['inbox'],
                            'shared_inbox' => $fresh['shared_inbox'],
                            'username' => $fresh['username'],
                            'name' => $fresh['name'],
                            'url' => $fresh['url'],
                            'avatar' => $fresh['avatar'],
                        ])->save();
                    }
                }

                return [202, 'ok'];
        }

        return [202, 'ignored'];
    }

    /** The id of an object given as an address or as {"id": ...}. */
    public static function id(mixed $value): ?string
    {
        if (is_array($value)) {
            $value = $value['id'] ?? null;
        }

        return is_string($value) && preg_match('~^https?://~i', $value) ? $value : null;
    }

    protected static function stripContext(array $activity): array
    {
        unset($activity['@context'], $activity['signature']);

        return $activity;
    }
}
