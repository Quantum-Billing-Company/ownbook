<?php

namespace App\Models;

use App\Support\Reactions;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Str;

class Post extends Model
{
    public const TYPES = ['status', 'article', 'photo', 'video', 'link', 'audio', 'document'];

    public const FORMATS = ['markdown', 'html'];

    public const STATUSES = ['published', 'draft'];

    protected $fillable = [
        'user_id', 'category_id', 'type', 'title', 'slug', 'body', 'body_format', 'link_url', 'link_preview',
        'source_url', 'status', 'allow_comments', 'published_at', 'categorized_at', 'pinned_order',
    ];

    protected function casts(): array
    {
        return [
            'link_preview' => 'array',
            'reaction_counts' => 'array',
            'allow_comments' => 'boolean',
            'published_at' => 'datetime',
            'categorized_at' => 'datetime',
            'pinned_order' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        // A fingerprint of the post's words, so an import can tell the post is already here.
        static::saving(function (Post $post) {
            if (! $post->exists || $post->isDirty(['body', 'body_format'])) {
                $post->content_hash = \App\Support\ContentHash::of($post->plainText());
            }
        });

        // Remove the stored files too (the database removes the rows on its own).
        static::deleting(function (Post $post) {
            $post->attachments()->get()->each->delete();
            // The database removes these too where it can; hosts with foreign keys off need it here.
            \Illuminate\Support\Facades\DB::table('post_view_days')->where('post_id', $post->id)->delete();
            \Illuminate\Support\Facades\DB::table('post_viewers')->where('post_id', $post->id)->delete();
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function hashtags(): BelongsToMany
    {
        return $this->belongsToMany(Hashtag::class);
    }

    public function comments(): HasMany
    {
        return $this->hasMany(Comment::class);
    }

    public function approvedComments(): HasMany
    {
        return $this->hasMany(Comment::class)->where('status', Comment::APPROVED);
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(Attachment::class)->orderBy('sort_order')->orderBy('id');
    }

    public function images()
    {
        return $this->attachments->where('kind', 'image')->values();
    }

    public function videos()
    {
        return $this->attachments->where('kind', 'video')->values();
    }

    public function audios()
    {
        return $this->attachments->where('kind', 'audio')->values();
    }

    public function files()
    {
        return $this->attachments->where('kind', 'file')->values();
    }

    public function embed(): ?array
    {
        return \App\Support\Embed::detect($this->link_url);
    }

    /**
     * The whole post as HTML for feed readers (RSS content:encoded): pictures, the text,
     * players as links, videos, audio and files. Every address is absolute; no scripts or iframes.
     */
    public function feedHtml(): string
    {
        $out = '';
        foreach ($this->images() as $img) {
            $size = $img->width ? ' width="'.(int) $img->width.'" height="'.(int) $img->height.'"' : '';
            $out .= '<p><img src="'.e(url($img->url())).'" alt="'.e($img->original_name ?? '').'"'.$size.'></p>';
        }

        if ($this->body) {
            if ($this->isHtml()) {
                // Players become plain links: feed readers don't run embedded players.
                $html = preg_replace_callback('~<figure data-embed="([^"]*)">(.*?)</figure>~s', function ($m) {
                    $url = html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');

                    return preg_match('~^https?://~i', $url) ? '<p><a href="'.e($url).'">'.e($url).'</a></p>' : '';
                }, (string) $this->body);
            } else {
                $html = (string) \App\Support\Markdown::render($this->body);
            }
            // Addresses on this site that start with / become full addresses.
            $root = rtrim(url('/'), '/');
            $html = preg_replace('~\s(src|href)="/(?!/)~i', ' $1="'.$root.'/', $html);
            $out .= $html;
        }

        if ($this->link_url) {
            $title = $this->link_preview['title'] ?? $this->link_url;
            if (! empty($this->link_preview['image'])) {
                $out .= '<p><a href="'.e($this->link_url).'"><img src="'.e(url(asset($this->link_preview['image']))).'" alt=""></a></p>';
            }
            $out .= '<p>🔗 <a href="'.e($this->link_url).'">'.e($title).'</a></p>';
        }

        foreach ($this->videos() as $video) {
            $link = '<a href="'.e(url($video->url())).'">';
            if ($video->poster_path) {
                $out .= '<p>'.$link.'<img src="'.e(url($video->posterUrl())).'" alt=""></a></p>';
            }
            $out .= '<p>🎬 '.$link.e($video->original_name ?: 'Video').'</a></p>';
        }
        foreach ($this->audios() as $audio) {
            $out .= '<p>🎙 <a href="'.e(url($audio->url())).'">'.e($audio->original_name ?: 'Audio').'</a></p>';
        }
        foreach ($this->files() as $file) {
            $out .= '<p>📎 <a href="'.e(url($file->url())).'">'.e($file->original_name).'</a> ('.e($file->humanSize()).')</p>';
        }

        if ($this->hashtags->isNotEmpty()) {
            $out .= '<p>'.$this->hashtags->map(fn ($t) => '<a href="'.e($t->url()).'">#'.e($t->name).'</a>')->implode(' ').'</p>';
        }

        return $out;
    }

    public function isHtml(): bool
    {
        return $this->body_format === 'html';
    }

    public function bodyHtml(): \Illuminate\Support\HtmlString
    {
        return $this->isHtml()
            ? \App\Support\RichText::render($this->body)
            : \App\Support\Markdown::render($this->body);
    }

    public function plainText(): string
    {
        return $this->isHtml() ? \App\Support\RichText::toText($this->body) : (string) $this->body;
    }

    /**
     * The original post this one was copied from (source_url), as [url, site name], or
     * null when there is none or it is not a web address.
     *
     * @return array{url: string, site: string}|null
     */
    public function sourceLink(): ?array
    {
        $url = (string) $this->source_url;
        if (! preg_match('#^https?://#i', $url) || ! ($host = parse_url($url, PHP_URL_HOST))) {
            return null;
        }
        $host = strtolower(preg_replace('/^(www|m|mobile|web)\./i', '', $host));
        $names = ['facebook.com' => 'Facebook', 'fb.watch' => 'Facebook', 'fb.com' => 'Facebook', 'instagram.com' => 'Instagram',
            'x.com' => 'X', 'twitter.com' => 'X', 'linkedin.com' => 'LinkedIn', 'threads.net' => 'Threads', 'youtube.com' => 'YouTube', 'tiktok.com' => 'TikTok'];

        return ['url' => $url, 'site' => $names[$host] ?? $host];
    }

    /** The website fingerprint of a signed-in owner or member (the owner is "u", members "v"). */
    public static function fingerprintFor(?User $user): ?string
    {
        if (! $user) {
            return null;
        }

        return $user->is_owner ? 'u'.$user->id : ($user->visitor_id ? 'v'.$user->visitor_id : null);
    }

    /**
     * The reaction a signed-in owner or member gave this post on the website, or null.
     */
    public function reactionBy(?User $user): ?string
    {
        $fingerprint = static::fingerprintFor($user);

        return $fingerprint === null ? null : $this->likes()->where('fingerprint', $fingerprint)->value('reaction');
    }

    /** Reaction counts, most first: ['like' => 3, 'love' => 1]. */
    public function reactionCounts(): array
    {
        $counts = Reactions::sorted($this->reaction_counts);
        // Likes counted before reactions existed (or by an older copy of the site).
        if ($counts === [] && $this->likes_count > 0) {
            $counts = ['like' => (int) $this->likes_count];
        }

        return $counts;
    }

    public function likes(): MorphMany
    {
        return $this->morphMany(Like::class, 'likeable');
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query->where('status', 'published')
            ->whereNotNull('published_at')
            ->where('published_at', '<=', now());
    }

    public function scopeUncategorized(Builder $query): Builder
    {
        return $query->whereNull('categorized_at');
    }

    public function isPublished(): bool
    {
        return $this->status === 'published' && $this->published_at !== null && $this->published_at->lte(now());
    }

    public static function uniqueSlug(?string $source, ?int $ignoreId = null): string
    {
        $base = \App\Support\Slug::make(Str::limit((string) $source, 60, '')) ?: 'post';
        $slug = $base;
        $i = 2;

        while (static::where('slug', $slug)->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))->exists()) {
            $slug = $base.'-'.$i++;
        }

        return $slug;
    }

    public function url(): string
    {
        return route('post.show', $this->slug);
    }

    /**
     * A short version of the text that keeps its line breaks, for the feed's "Read more".
     */
    public function excerptWithLines(int $limit = 500): string
    {
        $source = preg_replace('#<(script|style)\b[^>]*>.*?</\1>#is', ' ', (string) $this->body);
        $html = $this->isHtml() ? $source : Str::markdown($source, ['html_input' => 'strip', 'renderer' => ['soft_break' => '<br>']]);
        $html = preg_replace('~\n~', ' ', $html);
        $html = preg_replace(['~<br[^>]*>~i', '~</(p|div|h[2-4]|blockquote|ul|ol)>~i', '~</li>~i'], ["\n", "\n\n", "\n"], $html);
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace(['/[^\S\n]+/u', '/ ?\n ?/u', '/\n{3,}/u'], [' ', "\n", "\n\n"], $text);

        return Str::limit(trim($text), $limit);
    }

    public function excerpt(int $limit = 280): string
    {
        $source = preg_replace('#<(script|style)\b[^>]*>.*?</\1>#is', ' ', (string) $this->body);
        $text = $this->isHtml()
            ? strip_tags(preg_replace('~<(br|/p|/div|/h[2-4]|/li)[^>]*>~i', '$0 ', $source))
            : strip_tags(Str::markdown($source, ['html_input' => 'strip']));

        return Str::limit(trim(preg_replace('/\s+/u', ' ', html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8'))), $limit);
    }

    /**
     * Delete the post with its comments, likes (on the post and its comments) and
     * uploaded files. The web dashboard and the owner's AI tools both use this.
     */
    public function deleteWithEverything(): void
    {
        $commentIds = $this->comments()->pluck('id');
        Like::where('likeable_type', (new Comment)->getMorphClass())->whereIn('likeable_id', $commentIds)->delete();
        $this->likes()->delete();
        $wasPinned = $this->isPinned();
        $this->delete();
        if ($wasPinned) {
            static::renumberPins(static::pinned()->get());
        }
    }

    /**
     * Posts saved before share links were resolved: follow a Facebook share link once
     * (tried at most once a day) and keep the post's own address, so it shows as a player.
     */
    public function resolveFacebookLinkOnce(): void
    {
        if (! \App\Support\FacebookLink::needsResolving($this->link_url)
            || ! \Illuminate\Support\Facades\Cache::add('fb-resolve:'.$this->id, 1, now()->addDay())) {
            return;
        }

        $resolved = \App\Support\FacebookLink::resolve((string) $this->link_url);
        if ($resolved) {
            $this->forceFill(['link_url' => $resolved, 'link_preview' => null])->saveQuietly();
        }
    }

    /** Drafts and posts set to publish later: everything visitors can't see yet. */
    public function scopeUnpublished(Builder $query): Builder
    {
        return $query->where(fn ($q) => $q->where('status', 'draft')
            ->orWhereNull('published_at')
            ->orWhere('published_at', '>', now()));
    }

    public function isScheduled(): bool
    {
        return $this->status === 'published' && $this->published_at !== null && $this->published_at->isFuture();
    }

    public function isPinned(): bool
    {
        return $this->pinned_order !== null;
    }

    /** Pinned posts in their sidebar order. */
    public function scopePinned(Builder $query): Builder
    {
        return $query->whereNotNull('pinned_order')->orderBy('pinned_order')->orderBy('id');
    }

    /**
     * Pin the post to the sidebar at a place in the list (1 is the top; null puts it at
     * the end), or unpin it. The others move up or down so the places stay 1, 2, 3...
     */
    public function pinAt(?int $position): void
    {
        $others = static::pinned()->where('id', '!=', $this->id)->get()->values();
        $position = $position === null ? $others->count() + 1 : max(1, min($position, $others->count() + 1));
        $others->splice($position - 1, 0, [$this]);
        static::renumberPins($others);
    }

    public function unpin(): void
    {
        $this->forceFill(['pinned_order' => null])->saveQuietly();
        static::renumberPins(static::pinned()->get());
    }

    protected static function renumberPins($posts): void
    {
        foreach ($posts->values() as $i => $post) {
            if ($post->pinned_order !== $i + 1) {
                $post->forceFill(['pinned_order' => $i + 1])->saveQuietly();
            }
        }
    }

    public function recountComments(): void
    {
        $this->forceFill(['comments_count' => $this->approvedComments()->count()])->saveQuietly();
    }

    public function syncHashtags(array $tags): void
    {
        $ids = collect($tags)
            ->map(fn ($t) => Hashtag::normalize((string) $t))
            ->filter()
            ->unique()
            ->take(30)
            ->map(fn ($name) => Hashtag::firstOrCreate(['name' => $name])->id)
            ->all();

        $this->hashtags()->sync($ids);
    }

    /**
     * Compact representation used by the MCP tools.
     */
    public function toSummary(bool $withBody = false): array
    {
        $data = [
            'id' => $this->id,
            'type' => $this->type,
            'title' => $this->title,
            'excerpt' => $withBody ? null : $this->excerpt(),
            'body' => $withBody ? $this->body : null,
            'body_format' => $this->body_format,
            'link_url' => $this->link_url,
            'link_preview' => $this->link_preview ? array_filter(['title' => $this->link_preview['title'] ?? null, 'description' => $this->link_preview['description'] ?? null, 'site_name' => $this->link_preview['site_name'] ?? null, 'image' => isset($this->link_preview['image']) ? asset($this->link_preview['image']) : null]) : null,
            'embed' => ($e = $this->embed()) ? ['provider' => $e['provider'], 'kind' => $e['kind']] : null,
            'attachments' => $this->relationLoaded('attachments') || $this->exists ? $this->attachments->map->toSummary()->values()->all() : [],
            'source_url' => $this->source_url,
            'pinned' => $this->pinned_order,
            'category' => $this->category?->name,
            'hashtags' => $this->hashtags->pluck('name')->map(fn ($n) => '#'.$n)->all(),
            'status' => $this->status,
            'published_at' => $this->published_at?->toIso8601String(),
            'likes' => $this->likes_count,
            'reactions' => $this->reactionCounts() ?: null,
            'comments' => $this->comments_count,
            'shares' => $this->shares_count,
            'comments_open' => $this->allow_comments,
            'url' => $this->url(),
        ];

        return array_filter($data, fn ($v) => $v !== null);
    }
}
