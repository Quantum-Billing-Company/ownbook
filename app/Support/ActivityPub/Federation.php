<?php

namespace App\Support\ActivityPub;

use App\Models\Page;
use App\Models\Post;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Str;

/**
 * ActivityPub for the site: the owner appears in Mastodon, Threads and other
 * fediverse apps as @username@site, people there can follow, and new posts reach
 * their feeds. Everything the fediverse sees is built here.
 *
 * Addresses that must never change (they are how other servers know the site and
 * its posts) use ids, not names: the actor is /ap/actor and a post is /ap/posts/{id}.
 */
class Federation
{
    public const CONTENT_TYPE = 'application/activity+json';

    public const PUBLIC = 'https://www.w3.org/ns/activitystreams#Public';

    /** Posts published longer ago than this are never sent to followers (old imports). */
    public const FRESH_HOURS = 48;

    public static function enabled(): bool
    {
        return (bool) Setting::get('activitypub_enabled');
    }

    /** The name before @ in the handle: the owner's choice, else from their name, else "me". */
    public static function username(): string
    {
        $saved = (string) Setting::get('activitypub_username');
        if (static::validUsername($saved)) {
            return $saved;
        }

        return static::suggestUsername(User::owner()?->name);
    }

    public static function validUsername(string $name): bool
    {
        return preg_match('/^[a-z0-9_]{1,30}$/', $name) === 1;
    }

    public static function suggestUsername(?string $name): string
    {
        $ascii = strtolower((string) preg_replace('/[^a-z0-9_]+/i', '_', Str::ascii((string) $name)));
        $ascii = trim(substr(trim($ascii, '_'), 0, 30), '_');

        return $ascii !== '' && static::validUsername($ascii) ? $ascii : 'me';
    }

    public static function host(): string
    {
        return strtolower((string) parse_url(url('/'), PHP_URL_HOST));
    }

    /** @username@host, as people type it in Mastodon's search. */
    public static function handle(): string
    {
        return '@'.static::username().'@'.static::host();
    }

    public static function actorId(): string
    {
        return url('/ap/actor');
    }

    public static function keyId(): string
    {
        return static::actorId().'#main-key';
    }

    public static function noteId(Post $post): string
    {
        return url('/ap/posts/'.$post->id);
    }

    public static function activityId(Post $post, string $kind): string
    {
        return static::noteId($post).'/'.$kind.'/'.(($post->updated_at ?? now())->getTimestamp());
    }

    /** Does an address (from WebFinger, a search or a follow) mean this site's actor? */
    public static function isOwnActor(?string $value): bool
    {
        $value = (string) $value;
        if ($value === '') {
            return false;
        }
        if ($value === static::actorId() || rtrim($value, '/') === rtrim(url('/'), '/')) {
            return true;
        }
        if (preg_match('/^(?:acct:)?@?([^@\s]+)@([^@\s]+)$/i', $value, $m)) {
            return strtolower($m[2]) === static::host() && strtolower($m[1]) === static::username();
        }

        return false;
    }

    /**
     * The site's key pair (RSA 2048) for signing what it sends. Made once and kept in
     * storage/app/activitypub/ (shared/storage on a release install, so updates keep it).
     *
     * @return array{private:string, public:string}
     */
    public static function keys(): array
    {
        static $cache = null;
        if ($cache !== null) {
            return $cache;
        }

        $dir = storage_path('app/activitypub');
        $file = $dir.'/actor-key.pem';
        if (! is_file($file)) {
            if (! is_dir($dir)) {
                @mkdir($dir, 0700, true);
            }
            $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
            if ($key === false || ! openssl_pkey_export($key, $pem)) {
                throw new \RuntimeException('This server could not make a key pair (OpenSSL).');
            }
            // Another request may have made one meanwhile: keep the first.
            $tmp = $file.'.'.bin2hex(random_bytes(4));
            file_put_contents($tmp, $pem);
            @chmod($tmp, 0600);
            if (! is_file($file)) {
                rename($tmp, $file);
            } else {
                @unlink($tmp);
            }
            @file_put_contents($dir.'/.htaccess', "Require all denied\n");
        }

        $private = (string) file_get_contents($file);
        $details = openssl_pkey_get_details(openssl_pkey_get_private($private));

        return $cache = ['private' => $private, 'public' => (string) $details['key']];
    }

    public static function context(): array
    {
        return [
            'https://www.w3.org/ns/activitystreams',
            'https://w3id.org/security/v1',
            [
                'manuallyApprovesFollowers' => 'as:manuallyApprovesFollowers',
                'toot' => 'http://joinmastodon.org/ns#',
                'discoverable' => 'toot:discoverable',
                'indexable' => 'toot:indexable',
                'PropertyValue' => 'schema:PropertyValue',
                'value' => 'schema:value',
                'schema' => 'http://schema.org#',
                'Hashtag' => 'as:Hashtag',
                'sensitive' => 'as:sensitive',
            ],
        ];
    }

    /** The site's profile, as fediverse apps read it. */
    public static function actor(): array
    {
        $owner = User::owner();
        $settings = Setting::all_values();
        $about = Page::about();
        $summary = $about ? Str::limit($about->excerptText(), 500) : (string) $settings['site_description'];
        $avatar = $owner?->avatarUrl();
        $icon = Setting::siteIcon();

        $links = [];
        foreach (Setting::socialLinks() as $network => $link) {
            if (count($links) >= 4) {
                break;
            }
            $links[] = ['type' => 'PropertyValue', 'name' => Setting::SOCIAL[$network], 'value' => '<a href="'.e($link).'" rel="me nofollow noopener" target="_blank">'.e(preg_replace('~^https?://(www\.)?~', '', $link)).'</a>'];
        }
        array_unshift($links, ['type' => 'PropertyValue', 'name' => 'Website', 'value' => '<a href="'.e(url('/')).'" rel="me" target="_blank">'.e(static::host()).'</a>']);

        return [
            '@context' => static::context(),
            'id' => static::actorId(),
            'type' => 'Person',
            'preferredUsername' => static::username(),
            'name' => $owner?->name ?: $settings['site_title'],
            'summary' => $summary !== '' ? '<p>'.nl2br(e($summary), false).'</p>' : '',
            'url' => url('/'),
            'icon' => [
                'type' => 'Image',
                'mediaType' => $avatar ? static::mediaTypeFromPath($avatar) : 'image/png',
                'url' => $avatar ?: $icon[192],
            ],
            'inbox' => url('/ap/actor/inbox'),
            'outbox' => url('/ap/actor/outbox'),
            'followers' => url('/ap/actor/followers'),
            'following' => url('/ap/actor/following'),
            'endpoints' => ['sharedInbox' => url('/ap/inbox')],
            'manuallyApprovesFollowers' => false,
            'discoverable' => true,
            'indexable' => true,
            'published' => ($owner?->created_at ?? now())->toIso8601ZuluString(),
            'attachment' => $links,
            'publicKey' => [
                'id' => static::keyId(),
                'owner' => static::actorId(),
                'publicKeyPem' => static::keys()['public'],
            ],
        ];
    }

    public static function webfinger(): array
    {
        return [
            'subject' => 'acct:'.static::username().'@'.static::host(),
            'aliases' => [static::actorId(), url('/')],
            'links' => [
                ['rel' => 'http://webfinger.net/rel/profile-page', 'type' => 'text/html', 'href' => url('/')],
                ['rel' => 'self', 'type' => static::CONTENT_TYPE, 'href' => static::actorId()],
            ],
        ];
    }

    /** A post as a fediverse Note. */
    public static function note(Post $post): array
    {
        $post->loadMissing(['attachments', 'hashtags']);

        $html = static::noteHtml($post);
        $tags = [];
        foreach ($post->hashtags as $tag) {
            $tags[] = ['type' => 'Hashtag', 'href' => $tag->url(), 'name' => '#'.$tag->name];
        }

        $media = [];
        foreach ($post->attachments as $a) {
            if (count($media) >= 4) {
                break;
            }
            if (in_array($a->kind, ['image', 'video', 'audio'], true)) {
                $media[] = array_filter([
                    'type' => $a->kind === 'image' ? 'Image' : 'Document',
                    'mediaType' => $a->mime ?: null,
                    'url' => $a->url(),
                    'width' => $a->kind === 'video' ? $a->width : null,
                    'height' => $a->kind === 'video' ? $a->height : null,
                    'name' => (string) ($a->original_name && $a->kind !== 'image' ? $a->original_name : ''),
                ], fn ($v) => $v !== null && $v !== '') + ($a->kind === 'image' ? ['name' => ''] : []);
            }
        }

        $published = ($post->published_at ?? $post->created_at ?? now())->toIso8601ZuluString();
        $note = [
            'id' => static::noteId($post),
            'type' => 'Note',
            'attributedTo' => static::actorId(),
            'to' => [static::PUBLIC],
            'cc' => [url('/ap/actor/followers')],
            'published' => $published,
            'url' => $post->url(),
            'content' => $html,
            'sensitive' => false,
            'attachment' => $media,
            'tag' => $tags,
        ];
        if ($post->updated_at && $post->federated_at && $post->updated_at->gt($post->federated_at)) {
            $note['updated'] = $post->updated_at->toIso8601ZuluString();
        }
        if ($locale = static::language()) {
            $note['contentMap'] = [$locale => $html];
        }

        return $note;
    }

    /**
     * The post's text for fediverse apps. Short posts go whole; long articles go as
     * their title, the first lines and a link to the post on the site.
     */
    public static function noteHtml(Post $post): string
    {
        $parts = [];
        $title = trim((string) $post->title);
        $long = $post->isHtml() || mb_strlen((string) $post->body) > 1500;

        if ($long) {
            if ($title !== '') {
                $parts[] = '<p><strong>'.e($title).'</strong></p>';
            }
            $text = $post->excerptWithLines(500);
            foreach (preg_split('/\n{2,}/u', $text) as $para) {
                if (trim($para) !== '') {
                    $parts[] = '<p>'.nl2br(e(trim($para)), false).'</p>';
                }
            }
            $parts[] = '<p><a href="'.e($post->url()).'">'.e(__('Read more', [], (string) Setting::get('site_locale'))).'</a></p>';
        } else {
            if ($title !== '') {
                $parts[] = '<p><strong>'.e($title).'</strong></p>';
            }
            $body = trim((string) $post->bodyHtml());
            // Keep only what fediverse apps show: paragraphs, line breaks, links and simple marks.
            $body = strip_tags($body, '<p><br><a><strong><b><em><i><ul><ol><li><blockquote><code><pre>');
            $body = preg_replace('~<a\s[^>]*?href="([^"]*)"[^>]*>~i', '<a href="$1" rel="nofollow noopener" target="_blank">', $body);
            if ($body !== '') {
                $parts[] = $body;
            }
        }

        $link = (string) $post->link_url;
        if ($link !== '' && preg_match('~^https?://~i', $link) && ! str_contains(implode('', $parts), e($link))) {
            $parts[] = '<p><a href="'.e($link).'" rel="nofollow noopener" target="_blank">'.e(Str::limit(preg_replace('~^https?://(www\.)?~i', '', $link), 60)).'</a></p>';
        }

        if ($post->hashtags->isNotEmpty()) {
            $parts[] = '<p>'.$post->hashtags->map(fn ($t) => '<a href="'.e($t->url()).'" class="mention hashtag" rel="tag">#<span>'.e($t->name).'</span></a>')->implode(' ').'</p>';
        }

        return implode('', $parts) ?: '<p><a href="'.e($post->url()).'">'.e($post->url()).'</a></p>';
    }

    /** The site's language as a two-letter code for contentMap, or null. */
    public static function language(): ?string
    {
        $locale = (string) Setting::get('site_locale');

        return preg_match('/^[a-z]{2,3}$/', $locale) ? $locale : null;
    }

    public static function create(Post $post): array
    {
        $note = static::note($post);

        return [
            '@context' => static::context(),
            'id' => static::activityId($post, 'create'),
            'type' => 'Create',
            'actor' => static::actorId(),
            'published' => $note['published'],
            'to' => $note['to'],
            'cc' => $note['cc'],
            'object' => $note,
        ];
    }

    public static function update(Post $post): array
    {
        $note = static::note($post);
        $note['updated'] = ($post->updated_at ?? now())->toIso8601ZuluString();

        return [
            '@context' => static::context(),
            'id' => static::activityId($post, 'update'),
            'type' => 'Update',
            'actor' => static::actorId(),
            'to' => $note['to'],
            'cc' => $note['cc'],
            'object' => $note,
        ];
    }

    public static function delete(int $postId): array
    {
        $id = url('/ap/posts/'.$postId);

        return [
            '@context' => static::context(),
            'id' => $id.'/delete/'.now()->getTimestamp(),
            'type' => 'Delete',
            'actor' => static::actorId(),
            'to' => [static::PUBLIC],
            'cc' => [url('/ap/actor/followers')],
            'object' => ['id' => $id, 'type' => 'Tombstone'],
        ];
    }

    /** The profile changed (name, picture, About): tell followers' servers. */
    public static function updateActor(): array
    {
        $actor = static::actor();
        unset($actor['@context']);

        return [
            '@context' => static::context(),
            'id' => static::actorId().'#update-'.now()->getTimestamp(),
            'type' => 'Update',
            'actor' => static::actorId(),
            'to' => [static::PUBLIC],
            'object' => $actor,
        ];
    }

    /** Can this post go to the fediverse at all (public and visible now)? */
    public static function isFederatable(Post $post): bool
    {
        return $post->isPublished();
    }

    public static function mediaTypeFromPath(string $url): string
    {
        return match (strtolower(pathinfo((string) parse_url($url, PHP_URL_PATH), PATHINFO_EXTENSION))) {
            'jpg', 'jpeg' => 'image/jpeg',
            'webp' => 'image/webp',
            'gif' => 'image/gif',
            default => 'image/png',
        };
    }

    /** Pretty JSON for fediverse apps, with the right content type. */
    public static function response(array $data, int $status = 200): \Illuminate\Http\JsonResponse
    {
        return response()->json($data, $status, [
            'Content-Type' => static::CONTENT_TYPE.'; charset=utf-8',
            'Access-Control-Allow-Origin' => '*',
            'Vary' => 'Accept',
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /** Does the request ask for ActivityPub JSON rather than a web page? */
    public static function wantsActivityJson(\Illuminate\Http\Request $request): bool
    {
        $accept = strtolower((string) $request->header('Accept'));

        return str_contains($accept, 'application/activity+json')
            || str_contains($accept, 'application/ld+json');
    }
}
