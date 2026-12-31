<?php

namespace App\Support;

use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;
use Symfony\Component\HtmlSanitizer\Visitor\AttributeSanitizer\AttributeSanitizerInterface;

/**
 * Keeps only harmless layout and color rules of a style attribute (pages only). Nothing
 * that loads a file, runs code, or can cover other parts of the site.
 */
class StyleAttribute implements AttributeSanitizerInterface
{
    protected const PROPERTIES = '/^(color|background|background-color|text-align|text-decoration|text-transform|font|font-size|font-weight|font-style|font-family|line-height|letter-spacing|white-space|vertical-align|list-style|list-style-type|(margin|padding)(-(top|right|bottom|left|inline|block|inline-start|inline-end|block-start|block-end))?|border(-(top|right|bottom|left|inline-start|inline-end|collapse|spacing|color|style|width|radius))*|box-shadow|width|max-width|min-width|height|max-height|min-height|aspect-ratio|object-fit|display|float|clear|overflow|gap|row-gap|column-gap|columns|column-count|flex|flex-(direction|wrap|flow|grow|shrink|basis)|justify-content|align-(items|content|self)|grid-template-columns|grid-column|grid-row|opacity|direction)$/';

    public function getSupportedElements(): ?array
    {
        return null;
    }

    public function getSupportedAttributes(): ?array
    {
        return ['style'];
    }

    public function sanitizeAttribute(string $element, string $attribute, string $value, HtmlSanitizerConfig $config): ?string
    {
        $keep = [];
        foreach (explode(';', $value) as $rule) {
            [$name, $css] = array_map('trim', explode(':', $rule, 2) + [1 => '']);
            $name = strtolower($name);
            // No escapes or comments (they can hide a word), and only plain functions.
            if ($css === '' || ! preg_match(self::PROPERTIES, $name) || ! preg_match('/^[\p{L}\p{N}\s#%.,()\'"+*\/!_-]+$/u', $css) || str_contains($css, '/*')) {
                continue;
            }
            preg_match_all('/([a-z-]*)\s*\(/i', $css, $m);
            if (array_diff(array_map('strtolower', $m[1]), ['', 'rgb', 'rgba', 'hsl', 'hsla', 'calc', 'min', 'max', 'clamp', 'var', 'repeat', 'minmax', 'linear-gradient']) !== []) {
                continue;
            }
            // A negative margin could pull the page's content over the header or a button.
            if (str_starts_with($name, 'margin') && preg_match('/(^|[\s(,*])-|calc/i', $css)) {
                continue;
            }
            $keep[] = $name.':'.$css;
        }

        return $keep === [] ? null : implode(';', $keep);
    }
}
