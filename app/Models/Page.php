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
