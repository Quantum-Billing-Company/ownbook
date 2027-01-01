<?php

namespace App\Support;

use App\Models\Attachment;
use App\Models\Category;
use App\Models\Post;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Throwable;

/**
 * Creates and edits posts with their pictures, audio, files, link preview and embeds.
 * The web composer, the owner MCP tools and the browser extension's import all use it,
 * so every way of posting behaves the same.
 *
 * Input keys: type, title, body, body_format (markdown|html), link_url, status, publish_at,
 * published_at (Carbon, imports), allow_comments, category, hashtags, source_url,
 * images (list of [binary, name]), image_urls (list of URLs to copy), audio ([binary, name]),
 * video ([upload, poster, width, height, duration]; upload is a finished VideoUpload id),
 * files (list of [binary, name]), fetch_preview (bool, default true).
 */
class PostWriter
{
    public const MAX_IMAGES = 10;

    public const MAX_FILES = 10;

    /** @var array<int, array{disk:string, path:string}> */
    protected array $stored = [];

    /** @var array<int, string> */
    public array $warnings = [];

    public function create(User $owner, array $d): Post
    {
        $d = $this->prepare($d);

        if (blank($d['body']) && blank($d['title']) && blank($d['link_url']) && $d['images'] === [] && $d['image_urls'] === [] && $d['audio'] === null && $d['video'] === null && $d['files'] === []) {
            throw new InvalidArgumentException(__('A post needs some text, a title, a link, a picture, audio or a file.'));
        }

        if (! empty($d['source_url']) && Post::where('source_url', $d['source_url'])->exists()) {
            throw new InvalidArgumentException(__('This post was already imported.'));
        }

        try {
            $attachments = $this->storeAll($d, 0, 0);

            $status = $d['status'] ?? 'published';
            $publishAt = $d['published_at'] ?? (! empty($d['publish_at']) ? Carbon::parse($d['publish_at']) : now());

            $post = DB::transaction(function () use ($owner, $d, $attachments, $status, $publishAt) {
                $post = Post::create([
                    'user_id' => $owner->id,
                    'type' => $d['type'] ?? $this->guessType($d, $attachments),
                    'title' => $d['title'],
                    'slug' => Post::uniqueSlug($d['title'] ?: mb_substr($this->plain($d) ?: ($d['type'] ?? 'post'), 0, 60)),
                    'body' => $d['body'],
                    'body_format' => $d['body_format'],
                    'link_url' => $d['link_url'],
                    'link_preview' => $this->preview($d),
                    'source_url' => $d['source_url'] ?? null,
                    'status' => $status,
                    'published_at' => $status === 'published' ? $publishAt : ($d['published_at'] ?? null),
                    'allow_comments' => $d['allow_comments'] ?? true,
                ]);

                $this->saveAttachments($post, $attachments);

                if (! empty($d['category'])) {
                    $post->category()->associate(Category::findOrCreateByName($d['category']));
                    $post->categorized_at = now();
                    $post->save();
                }

                if (! empty($d['hashtags'])) {
                    $post->syncHashtags($d['hashtags']);
                }

                return $post;
            });
        } catch (Throwable $e) {
            $this->cleanup();

            throw $e;
        }

        return $post->fresh(['category', 'hashtags', 'attachments']);
    }

    /**
     * Only keys present in $d are changed (an empty category clears it). Pictures and files in $d are added;
     * audio and video replace the old one; $removeIds removes attachments.
     */
    public function update(Post $post, array $d, array $removeIds = []): Post
    {
        $present = array_keys($d);
        if (! in_array('body_format', $present, true)) {
            // New text is read in the post's current format (so HTML is always cleaned).
            $d['body_format'] = $post->body_format;
        }
        $d = $this->prepare($d);

        $existing = $post->attachments()->get();
        $removing = $existing->whereIn('id', array_map('intval', $removeIds));
        $keep = $existing->diff($removing);
        if ($d['audio'] !== null) {
            $removing = $removing->merge($keep->where('kind', 'audio'));
            $keep = $keep->where('kind', '!=', 'audio');
        }
        if ($d['video'] !== null) {
            $removing = $removing->merge($keep->where('kind', 'video'));
            $keep = $keep->where('kind', '!=', 'video');
        }

        try {
            $attachments = $this->storeAll($d, $keep->where('kind', 'image')->count(), $keep->where('kind', 'file')->count());

            DB::transaction(function () use ($post, $d, $present, $attachments, $removing) {
                foreach (['title', 'body', 'body_format', 'link_url', 'allow_comments', 'type'] as $field) {
                    if (in_array($field, $present, true)) {
                        $post->{$field} = $d[$field];
                    }
                }

                if (in_array('link_url', $present, true)) {
                    $post->link_preview = $this->preview($d);
                }

                if (! empty($d['status'])) {
                    $post->status = $d['status'];
                    if ($d['status'] === 'published' && ! $post->published_at) {
                        $post->published_at = now();
                    }
                }

                if (! empty($d['publish_at'])) {
                    $post->published_at = Carbon::parse($d['publish_at']);
                }

                if (! empty($d['category'])) {
                    $post->category()->associate(Category::findOrCreateByName($d['category']));
                    $post->categorized_at = now();
                } elseif (in_array('category', $present, true) && $post->category_id) {
                    // An empty category given on purpose takes the post out of its category.
                    $post->category()->dissociate();
                    $post->categorized_at = null;
                }

                $post->save();

                $removing->each->delete();
                $this->saveAttachments($post, $attachments, (int) $post->attachments()->max('sort_order') + 1);

                if (in_array('hashtags', $present, true)) {
                    $post->syncHashtags($d['hashtags'] ?? []);
                }
            });
        } catch (Throwable $e) {
            $this->cleanup();

            throw $e;
        }

        return $post->fresh(['category', 'hashtags', 'attachments']);
    }

    protected function prepare(array $d): array
    {
        $d += ['type' => null, 'title' => null, 'body' => null, 'body_format' => 'markdown', 'link_url' => null,
            'images' => [], 'image_urls' => [], 'audio' => null, 'video' => null, 'files' => [], 'fetch_preview' => true];

        $d['title'] = filled($d['title']) ? trim((string) $d['title']) : null;
        $d['body_format'] = in_array($d['body_format'], Post::FORMATS, true) ? $d['body_format'] : 'markdown';

        if (filled($d['body'])) {
            $d['body'] = $d['body_format'] === 'html' ? RichText::clean((string) $d['body']) : trim((string) $d['body']);
        }
        $d['body'] = filled($d['body']) ? $d['body'] : null;

        if (filled($d['link_url'])) {
            $url = trim((string) $d['link_url']);
            if (! preg_match('~^https?://~i', $url) || strlen($url) > 2048 || ! filter_var($url, FILTER_VALIDATE_URL)) {
                throw new InvalidArgumentException(__('The link must be a full web address starting with http:// or https://.'));
            }
            // Facebook share links only work in a player once followed to the post itself.
            $d['link_url'] = $d['fetch_preview'] ? FacebookLink::normalise($url) : $url;
        } else {
            $d['link_url'] = null;
        }

        if (! empty($d['type']) && ! in_array($d['type'], Post::TYPES, true)) {
            throw new InvalidArgumentException(__('Unknown post type.'));
        }

        $d['images'] = array_values(array_filter((array) $d['images']));
        $d['image_urls'] = array_values(array_unique(array_filter((array) $d['image_urls'], fn ($u) => is_string($u) && preg_match('~^https?://~i', $u))));
        $d['files'] = array_values(array_filter((array) $d['files']));

        return $d;
    }

    /**
     * Store uploads on disk (before the database work) and return attachment rows.
     */
    protected function storeAll(array $d, int $imagesAlready, int $filesAlready): array
    {
        $rows = [];

        if ($imagesAlready + count($d['images']) + count($d['image_urls']) > self::MAX_IMAGES) {
            throw new InvalidArgumentException(__('A post can have up to :count pictures.', ['count' => self::MAX_IMAGES]));
        }
        if ($filesAlready + count($d['files']) > self::MAX_FILES) {
            throw new InvalidArgumentException(__('A post can have up to :count files.', ['count' => self::MAX_FILES]));
        }

        foreach ($d['images'] as $img) {
            $rows[] = $this->remember(['kind' => 'image'] + Uploads::storeImage($img['binary'], $img['name'] ?? null));
        }

        foreach ($d['image_urls'] as $url) {
            try {
                $rows[] = $this->remember(['kind' => 'image'] + SafeFetcher::copyImage($url));
            } catch (InvalidArgumentException $e) {
                $this->warnings[] = 'A picture could not be copied ('.$e->getMessage().').';
            }
        }

        if ($d['audio']) {
            $rows[] = $this->remember(['kind' => 'audio'] + Uploads::storeAudio($d['audio']['binary'], $d['audio']['name'] ?? null));
        }

        foreach ($d['files'] as $file) {
            $rows[] = $this->remember(['kind' => 'file'] + Uploads::storeFile($file['binary'], (string) ($file['name'] ?? 'file')));
        }

        // Last, so the uploaded video is still there to post again when something above fails.
        if ($d['video']) {
            $video = $this->remember(['kind' => 'video'] + VideoUpload::take((string) $d['video']['upload']));
            if (! empty($d['video']['poster'])) {
                try {
                    $video['poster_path'] = $this->remember(Uploads::storeImage($d['video']['poster']['binary']))['path'];
                } catch (InvalidArgumentException) {
                    // The video plays without its still picture too.
                }
            }
            foreach (['width', 'height', 'duration'] as $key) {
                $video[$key] = ($d['video'][$key] ?? null) ?: null;
            }
            $rows[] = $video;
        }

        return $rows;
    }

    protected function remember(array $row): array
    {
        $this->stored[] = ['disk' => $row['disk'], 'path' => $row['path']];

        return $row;
    }

    protected function saveAttachments(Post $post, array $rows, int $start = 0): void
    {
        foreach ($rows as $i => $row) {
            Attachment::create($row + ['post_id' => $post->id, 'sort_order' => $start + $i]);
        }
    }

    protected function cleanup(): void
    {
        foreach ($this->stored as $f) {
            Uploads::delete($f['disk'], $f['path']);
        }
        $this->stored = [];
    }

    protected function preview(array $d): ?array
    {
        if (empty($d['link_url']) || ! $d['fetch_preview']) {
            return null;
        }

        $embed = Embed::detect($d['link_url']);
        if ($embed) {
            return null;
        }

        try {
            return LinkPreview::fetch($d['link_url']);
        } catch (Throwable $e) {
            $this->warnings[] = 'No preview for the link: '.$e->getMessage();

            return null;
        }
    }

    protected function plain(array $d): string
    {
        return trim(preg_replace('/\s+/u', ' ', $d['body_format'] === 'html' ? RichText::toText($d['body']) : strip_tags((string) $d['body'])));
    }

    protected function guessType(array $d, array $rows): string
    {
        $kinds = array_column($rows, 'kind');
        $embed = Embed::detect($d['link_url']);

        return match (true) {
            filled($d['title']) && $d['body_format'] === 'html' => 'article',
            in_array('video', $kinds, true) => 'video',
            in_array('audio', $kinds, true) => 'audio',
            in_array('image', $kinds, true) => 'photo',
            in_array('file', $kinds, true) => 'document',
            $embed !== null && in_array($embed['kind'], ['video', 'video-file'], true) => 'video',
            $embed !== null && in_array($embed['kind'], ['audio', 'audio-file'], true) => 'audio',
            filled($d['link_url']) => 'link',
            filled($d['title']) => 'article',
            default => 'status',
        };
    }
}
