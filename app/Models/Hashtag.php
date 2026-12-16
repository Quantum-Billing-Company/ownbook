<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Str;

class Hashtag extends Model
{
    protected $fillable = ['name'];

    public function posts(): BelongsToMany
    {
        return $this->belongsToMany(Post::class);
    }

    /**
     * Normalise "#Laravel Tips" into "laraveltips". Supports Arabic and other letters.
     */
    public static function normalize(string $tag): string
    {
        $tag = ltrim(trim($tag), '#');
        $tag = preg_replace('/[^\p{L}\p{N}_]+/u', '', $tag) ?? '';

        return Str::lower(Str::limit($tag, 60, ''));
    }

    public function url(): string
    {
        return route('hashtag.show', $this->name);
    }
}
