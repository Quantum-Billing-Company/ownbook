<?php

namespace App\Support;

use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;

class Markdown
{
    public static function render(?string $text): HtmlString
    {
        $html = Str::markdown((string) $text, [
            'html_input' => 'strip',
            'allow_unsafe_links' => false,
            // Keep single line breaks as typed or pasted, as people expect in a social post.
            'renderer' => ['soft_break' => "<br>\n"],
        ]);

        return new HtmlString($html);
    }
}
