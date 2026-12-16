<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Category extends Model
{
    protected $fillable = ['name', 'slug', 'description'];

    public function posts(): HasMany
    {
        return $this->hasMany(Post::class);
    }

    public static function findOrCreateByName(string $name): self
    {
        $name = trim($name);
        $slug = \App\Support\Slug::make($name) ?: 'category-'.Str::lower(Str::random(6));

        return static::firstOrCreate(['slug' => $slug], ['name' => $name]);
    }

    public function url(): string
    {
        return route('category.show', $this->slug);
    }
}
