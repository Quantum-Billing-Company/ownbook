<?php

namespace App\Support;

/**
 * Cleans text copied from Facebook pages.
 */
class FacebookText
{
    /**
     * Drop the "See less" button label that Facebook shows after a long post is opened.
     * Only at the end of a line (the end of the post, or before the shared post's part),
     * so the words inside a sentence stay. Nothing else in the text changes.
     */
    public static function clean(?string $text): ?string
    {
        if ($text === null || ! str_contains($text, 'See less')) {
            return $text;
        }

        return preg_replace('/(?:[ \t\x{00A0}]*See less)+[ \t\x{00A0}]*(?=\R|\z)/u', '', $text) ?? $text;
    }
}
