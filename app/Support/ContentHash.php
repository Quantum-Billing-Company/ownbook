<?php

namespace App\Support;

/**
 * A fingerprint of a post's own words, so the same post is recognised however it reached
 * the site. Facebook gives one post different addresses on different visits (its pfbid
 * links change, and a photo post can come as a photo address or a post address), so an
 * address alone can't tell that a post is already here. The same goes for a post the
 * owner wrote on the site and also on Facebook.
 *
 * Only letters and digits count (case, spaces, punctuation, emoji, Markdown marks and
 * Facebook's "See more" / "See less" labels are left out), and so do the lines the
 * extension adds for shares and quotes. Texts shorter than MIN letters get no
 * fingerprint, because short posts ("Good morning") can honestly repeat.
 * browser-extension/background.js (textKey) follows the same rules.
 */
class ContentHash
{
    public const MIN = 20;

    public static function of(?string $text): ?string
    {
        if ($text === null || trim($text) === '') {
            return null;
        }
        $lines = preg_split('/\R/u', $text) ?: [];
        $keep = [];
        foreach ($lines as $line) {
            $t = trim($line);
            // Lines the extension writes, and quoted words of someone else's post.
            if (preg_match('/^(>|Shared a post by |Reposted a post by |Quoting |\((Video on|The rest of this post is on) )/u', $t)) {
                continue;
            }
            $keep[] = $t;
        }
        $plain = implode(' ', $keep);
        $plain = preg_replace('/\b(See more|See less)\b/u', ' ', $plain) ?? $plain;
        preg_match_all('/[\p{L}\p{N}]+/u', mb_strtolower($plain, 'UTF-8'), $m);
        $letters = implode('', $m[0]);
        if (mb_strlen($letters, 'UTF-8') < self::MIN) {
            return null;
        }

        return sha1($letters);
    }
}
