<?php

namespace App\Support;

use Illuminate\Support\Str;

class Slug
{
    /**
     * URL slug that keeps letters from any language, so Arabic titles give Arabic URLs.
     */
    public static function make(?string $text): string
    {
        return Str::slug((string) $text, '-', null);
    }
}
