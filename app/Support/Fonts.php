<?php

namespace App\Support;

/**
 * Site fonts the owner can pick in the dashboard. The files are in public/fonts/<key>/
 * (WOFF2, regular and bold, SIL Open Font License); "system" uses the device's own font.
 */
class Fonts
{
    /** key => [name shown in the dashboard, CSS family name or null for the system font] */
    public const ALL = [
        'zain' => ['Zain', 'Zain'],
        'cairo' => ['Cairo', 'Cairo'],
        'noto-kufi-arabic' => ['Noto Kufi Arabic', 'Noto Kufi Arabic'],
        'system' => ['System font', null],
    ];

    public const DEFAULT = 'zain';

    /** Base text sizes in pixels the owner can pick. */
    public const SIZES = [14, 15, 16, 17, 18, 20];

    /** Line heights the owner can pick; 1.5 is the default. */
    public const LINE_HEIGHTS = ['1', '1.5', '2', '2.5', '3', '4'];

    public static function lineHeight(mixed $value): string
    {
        $value = (string) $value;

        return in_array($value, self::LINE_HEIGHTS, true) ? $value : '1.5';
    }

    public static function valid(?string $key): bool
    {
        return is_string($key) && isset(self::ALL[$key]);
    }

    public static function current(?string $key): string
    {
        return self::valid($key) ? $key : self::DEFAULT;
    }

    public static function size(mixed $value): int
    {
        $size = (int) $value;

        return in_array($size, self::SIZES, true) ? $size : 16;
    }

    /** @font-face rules for one font (or every font, for the dashboard preview). */
    public static function faceCss(?string $only = null): string
    {
        $css = '';
        foreach (self::ALL as $key => [, $family]) {
            if ($family === null || ($only !== null && $only !== $key)) {
                continue;
            }
            foreach (['regular' => 400, 'bold' => 700] as $file => $weight) {
                $url = asset("fonts/$key/$key-$file.woff2");
                $css .= "@font-face{font-family:\"$family\";src:url(\"$url\") format(\"woff2\");font-weight:$weight;font-style:normal;font-display:swap}";
            }
        }

        return $css;
    }

    /** The CSS font-family value for a font key, with system fonts behind it. */
    public static function stack(string $key): string
    {
        $family = self::ALL[$key][1] ?? null;
        $system = 'system-ui, -apple-system, "Segoe UI", Roboto, "Noto Sans Arabic", Tahoma, sans-serif';

        return $family ? "\"$family\", $system" : $system;
    }
}
