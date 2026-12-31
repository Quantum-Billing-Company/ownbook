<?php

namespace App\Models;

use App\Support\Markdown;
use App\Support\RichText;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;

class Page extends Model
{
    protected $fillable = ['title', 'slug', 'body', 'body_format', 'is_published', 'show_in_menu', 'show_in_sidebar', 'show_in_footer', 'sort_order'];

    protected function casts(): array
    {
        return [
            'is_published' => 'boolean',
            'show_in_menu' => 'boolean',
            'show_in_sidebar' => 'boolean',
            'show_in_footer' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    /** Common pages offered in the editor: address => [title, where to link it]. */
    public const STARTERS = [
        'about-us' => ['About us', ['header']],
        'contact' => ['Contact us', ['header']],
        'jobs' => ['Jobs', ['header']],
        'privacy-policy' => ['Privacy policy', ['footer']],
        'terms-of-service' => ['Terms of service', ['footer']],
        'cookie-policy' => ['Cookie policy', ['footer']],
    ];

    protected static function booted(): void
    {
        // A new page goes to the end of the list unless it is given a place.
        static::creating(function (Page $page) {
            $page->sort_order ??= (int) static::max('sort_order') + 1;
        });
    }

    /** The owner's order, used everywhere pages are listed or linked. */
    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('sort_order')->orderBy('title')->orderBy('id');
    }

    /** Published pages linked in one place: show_in_menu (header), show_in_sidebar or show_in_footer. */
    public static function linkedIn(string $place): \Illuminate\Support\Collection
    {
        return static::where('is_published', true)->where($place, true)->ordered()->get(['id', 'title', 'slug']);
    }

    /** Move up (-1) or down (1) in the list. Numbers every page 1, 2, 3... */
    public function move(int $by): void
    {
        DB::transaction(function () use ($by) {
            $ids = static::ordered()->pluck('id')->all();
            $from = array_search($this->id, $ids, true);
            if (isset($ids[$from + $by])) {
                [$ids[$from], $ids[$from + $by]] = [$ids[$from + $by], $ids[$from]];
            }
            foreach ($ids as $i => $id) {
                static::whereKey($id)->toBase()->update(['sort_order' => $i + 1]);
            }
        });
        $this->refresh();
    }

    /** Set the text. HTML is cleaned, and pictures from other sites are copied to this one. */
    public function setBody(string $body, string $format): void
    {
        $this->body_format = $format === 'html' ? 'html' : 'markdown';
        $this->body = $this->body_format === 'html' ? RichText::cleanPage($body) : trim($body);
    }

    public function isHtml(): bool
    {
        return $this->body_format === 'html';
    }

    public function bodyHtml(): HtmlString
    {
        return $this->isHtml() ? RichText::render($this->body) : Markdown::render($this->body);
    }

    /** The text as HTML for the page editor (a Markdown page becomes HTML when saved there). */
    public function editorHtml(): string
    {
        return $this->isHtml() ? (string) $this->body : trim((string) Markdown::render($this->body));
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
        $page->setBody($markdown, 'markdown');
        $page->is_published = true;
        $page->save();

        return $page;
    }

    /** The page's text without Markdown or HTML, on one line. */
    public function excerptText(): string
    {
        if ($this->isHtml()) {
            return trim(preg_replace('/\s+/u', ' ', RichText::toText($this->body)));
        }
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
            'body_format' => $this->body_format,
            'published' => $this->is_published,
            'in_menu' => $this->show_in_menu,
            'in_sidebar' => $this->show_in_sidebar,
            'in_footer' => $this->show_in_footer,
            'sort_order' => $this->sort_order,
            'url' => $this->url(),
        ], fn ($v) => $v !== null);
    }
}
