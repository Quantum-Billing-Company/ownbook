<?php

namespace App\Support;

use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Support\HtmlString;
use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;
use Throwable;

/**
 * Rich article HTML: cleaned when saved, players added when shown.
 *
 * Saved HTML keeps only text formatting, links, images and <figure data-embed="URL">
 * placeholders. Scripts, styles, event handlers and iframes are removed. Pictures that
 * point to other sites (for example ones pasted from Facebook) and pasted data: pictures
 * are copied onto this site.
 */
class RichText
{
    public const MAX_LENGTH = 500_000;

    public const MAX_REMOTE_IMAGES = 30;

    /** Block elements a page may use with inline styles, besides the ones articles have. */
    protected const PAGE_ELEMENTS = ['section', 'article', 'header', 'footer', 'main', 'aside', 'span', 'center', 'details', 'summary', 'dl', 'dt', 'dd', 'h5', 'h6'];

    protected static function sanitizer(bool $page = false): HtmlSanitizer
    {
        $text = ['dir', 'lang'];
        $config = (new HtmlSanitizerConfig)
            ->allowElement('p', $text)
            ->allowElement('div', $text)
            ->allowElement('br')
            ->allowElement('hr')
            ->allowElement('h2', $text)
            ->allowElement('h3', $text)
            ->allowElement('h4', $text)
            ->allowElement('strong')
            ->allowElement('b')
            ->allowElement('em')
            ->allowElement('i')
            ->allowElement('u')
            ->allowElement('s')
            ->allowElement('mark')
            ->allowElement('small')
            ->allowElement('sub')
            ->allowElement('sup')
            ->allowElement('blockquote', $text)
            ->allowElement('pre', $text)
            ->allowElement('code')
            ->allowElement('ul', $text)
            ->allowElement('ol', $text)
            ->allowElement('li', $text)
            ->allowElement('a', ['href', 'title'])
            ->allowElement('img', ['src', 'alt', 'title', 'width', 'height'])
            ->allowElement('figure', ['data-embed'])
            ->allowElement('figcaption', $text)
            ->allowElement('table')
            ->allowElement('thead')
            ->allowElement('tbody')
            ->allowElement('tr')
            ->allowElement('th', ['colspan', 'rowspan'])
            ->allowElement('td', ['colspan', 'rowspan'])
            ->blockElement('span')
            ->blockElement('font')
            ->blockElement('section')
            ->blockElement('article')
            ->blockElement('header')
            ->blockElement('footer')
            ->blockElement('main')
            ->blockElement('h1')
            ->blockElement('h5')
            ->blockElement('h6')
            ->blockElement('center')
            ->allowLinkSchemes(['https', 'http', 'mailto'])
            ->allowMediaSchemes(['https', 'http'])
            ->allowRelativeLinks()
            ->allowRelativeMedias()
            ->forceAttribute('a', 'rel', 'nofollow noopener noreferrer')
            ->forceAttribute('img', 'loading', 'lazy')
            ->withMaxInputLength(self::MAX_LENGTH);

        if ($page) {
            foreach (self::PAGE_ELEMENTS as $element) {
                $config = $config->allowElement($element, $text);
            }
            // Not on figure: players are found by its exact form.
            $config = $config->allowLinkSchemes(['https', 'http', 'mailto', 'tel'])
                ->allowAttribute('style', array_merge(self::PAGE_ELEMENTS, ['p', 'div', 'h2', 'h3', 'h4', 'strong', 'b', 'em', 'i', 'u', 's', 'mark', 'small', 'blockquote', 'pre', 'code', 'ul', 'ol', 'li', 'a', 'img', 'hr', 'figcaption', 'table', 'thead', 'tbody', 'tr', 'th', 'td']))
                ->withAttributeSanitizer(new StyleAttribute);
        }

        return new HtmlSanitizer($config);
    }

    /**
     * Clean HTML for saving. When $copyImages is true (owner only), pictures from other
     * sites and pasted data: pictures are stored on this site.
     */
    public static function clean(string $html, bool $copyImages = true, bool $page = false): string
    {
        $html = self::emojiImagesToText($html);

        if ($copyImages) {
            $html = self::localiseImages($html);
        }

        $clean = self::sanitizer($page)->sanitize($html);

        // Drop embeds that are not from a supported provider. Facebook share links are
        // followed to the post itself first (owner only, like copying pictures).
        $clean = preg_replace_callback('~<figure data-embed="([^"]*)">(.*?)</figure>~s', function ($m) use ($copyImages) {
            $url = html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
            if ($copyImages) {
                $url = FacebookLink::normalise($url);
            }

            // A Facebook link that couldn't be followed is kept and shown as a plain link.
            return Embed::detect($url) || FacebookLink::isFacebook($url) ? '<figure data-embed="'.e($url).'"></figure>' : '';
        }, $clean);

        // Pictures whose address was removed, and empty paragraphs left behind by editors.
        $clean = preg_replace('~<img(?![^>]*\ssrc=)[^>]*>~', '', $clean);
        $clean = preg_replace('~<(p|div)>(\s|&nbsp;|<br\s*/?>)*</\1>~', '', $clean);

        return trim($clean);
    }

    /**
     * Clean the HTML of a static page (owner only): like an article, plus layout elements and
     * safe inline styles. Pasted player code (an iframe from YouTube, Vimeo...) becomes a player.
     */
    public static function cleanPage(string $html): string
    {
        $html = preg_replace_callback('~<iframe\b[^>]*?\ssrc\s*=\s*(?:"([^"]*)"|\'([^\']*)\')[^>]*>(?:.*?</iframe>)?~is', function ($m) {
            return '<figure data-embed="'.e(html_entity_decode($m[1] !== '' ? $m[1] : ($m[2] ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8')).'"></figure>';
        }, $html);
        // The page's title is its h1.
        $html = preg_replace('~(</?)h1\b~i', '$1h2', $html);

        return self::clean($html, true, true);
    }

    /**
     * Facebook and some editors draw emoji as small pictures with the emoji as alt text.
     * Those become the emoji characters again, so they are not copied as pictures.
     */
    public static function emojiImagesToText(string $html): string
    {
        if (! str_contains($html, '<img')) {
            return $html;
        }

        return preg_replace_callback('~<img\b[^>]*>~i', function ($m) {
            $tag = $m[0];
            $attr = function (string $name) use ($tag): string {
                return preg_match('~\s'.$name.'\s*=\s*("([^"]*)"|\'([^\']*)\'|([^\s>]+))~i', $tag, $a)
                    ? html_entity_decode($a[2] !== '' ? $a[2] : ($a[3] ?? '') . ($a[4] ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8')
                    : '';
            };
            $alt = trim($attr('alt'));
            if ($alt === '' || mb_strlen($alt) > 16 || ! preg_match('/[^\x00-\x7F]/', $alt)) {
                return $tag;
            }
            $src = $attr('src');
            $w = (int) $attr('width');
            $h = (int) $attr('height');
            $emoji = preg_match('~/(emoji|rsrc\.php)\b|static\.xx\.fbcdn\.net|/images/emoji|emoji\.php~i', $src)
                || ($w > 0 && $w <= 48) || ($h > 0 && $h <= 48)
                || preg_match('~\bemoji\b~i', $attr('class'));

            return $emoji ? e($alt) : $tag;
        }, $html);
    }

    protected static function localiseImages(string $html): string
    {
        if (! str_contains($html, '<img')) {
            return $html;
        }

        $doc = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="UTF-8"><div id="__root">'.$html.'</div>', LIBXML_NONET | LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $ownHost = parse_url((string) config('app.url'), PHP_URL_HOST);
        $copied = 0;

        /** @var DOMElement $img */
        foreach (iterator_to_array($doc->getElementsByTagName('img')) as $img) {
            $src = trim($img->getAttribute('src'));

            try {
                if (str_starts_with($src, 'data:image/')) {
                    $stored = Uploads::storeImage(Uploads::decodeBase64($src, 'image'), 'pasted');
                    $img->setAttribute('src', asset($stored['path']));
                } elseif (preg_match('~^https?://~i', $src) && parse_url($src, PHP_URL_HOST) !== $ownHost && $copied < self::MAX_REMOTE_IMAGES) {
                    $copied++;
                    $stored = SafeFetcher::copyImage($src);
                    $img->setAttribute('src', asset($stored['path']));
                }
            } catch (Throwable) {
                if (str_starts_with($src, 'data:')) {
                    $img->parentNode?->removeChild($img);
                }
            }
            $img->removeAttribute('srcset');
        }

        $root = $doc->getElementById('__root');
        $out = '';
        foreach ($root ? $root->childNodes : [] as $child) {
            $out .= $doc->saveHTML($child);
        }

        return $out;
    }

    /**
     * HTML for showing a saved article: embed placeholders become players.
     */
    public static function render(?string $html): HtmlString
    {
        $html = preg_replace_callback('~<figure data-embed="([^"]*)">(.*?)</figure>~s', function ($m) {
            $url = html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $embed = Embed::detect($url);
            if ($embed) {
                return (string) Embed::html($embed);
            }

            // A link that can't be a player (such as an old Facebook share link) stays a link.
            return preg_match('~^https?://~i', $url) ? '<p><a href="'.e($url).'" target="_blank" rel="nofollow noopener">'.e($url).'</a></p>' : '';
        }, (string) $html);

        return new HtmlString($html);
    }

    public static function toText(?string $html): string
    {
        $html = preg_replace('~<(br|/p|/div|/h[2-4]|/li|/blockquote)[^>]*>~i', "$0\n", (string) $html);

        return trim(html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    /**
     * The address of every embed placeholder in the HTML.
     */
    public static function embedUrls(?string $html): array
    {
        preg_match_all('~<figure data-embed="([^"]*)"~', (string) $html, $m);

        return array_map(fn ($u) => html_entity_decode($u, ENT_QUOTES | ENT_HTML5, 'UTF-8'), $m[1]);
    }
}
