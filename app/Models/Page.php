<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class Page extends Model
{
    protected $fillable = ['title', 'slug', 'body', 'is_published', 'show_in_menu', 'sort_order'];

    protected function casts(): array
    {
        return [
            'is_published' => 'boolean',
            'show_in_menu' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public static function uniqueSlug(?string $source, ?int $ignoreId = null): string
    {
        $base = \App\Support\Slug::make(Str::limit((string) $source, 60, '')) ?: 'page';
        $slug = $base;
        $i = 2;

        while (static::where('slug', $slug)->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))->exists()) {
            $slug = $base.'-'.$i++;
        }

        return $slug;
    }

    public const ABOUT_SLUG = 'about';

    /** The owner's About page, when it is written and published. */
    public static function about(): ?self
    {
        return static::where('slug', self::ABOUT_SLUG)->where('is_published', true)->whereNotNull('body')->where('body', '!=', '')->first();
    }

    /** Write the About page, or remove it when the text is empty. */
    public static function saveAbout(?string $markdown): ?self
    {
        $markdown = trim((string) $markdown);
        $page = static::where('slug', self::ABOUT_SLUG)->first();

        if ($markdown === '') {
            $page?->delete();

            return null;
        }

        $page ??= new static(['slug' => self::ABOUT_SLUG, 'title' => 'About me', 'show_in_menu' => false, 'sort_order' => 0]);
        $page->body = $markdown;
        $page->is_published = true;
        $page->save();

        return $page;
    }

    /** The page's text without Markdown, on one line. */
    public function excerptText(): string
    {
        $html = \Illuminate\Support\Str::markdown((string) $this->body, ['html_input' => 'strip']);

        return trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
    }

    public function url(): string
    {
        return route('page.show', $this->slug);
    }

    public function toSummary(bool $withBody = false): array
    {
        return array_filter([
            'id' => $this->id,
            'title' => $this->title,
            'slug' => $this->slug,
            'body' => $withBody ? $this->body : null,
            'published' => $this->is_published,
            'in_menu' => $this->show_in_menu,
            'sort_order' => $this->sort_order,
            'url' => $this->url(),
        ], fn ($v) => $v !== null);
    }
}
