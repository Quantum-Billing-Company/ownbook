<?php

namespace App\Support;

/**
 * Post reactions, like Facebook's: one per person, Like by default. Drawn with standard
 * emoji, so each device shows its own pictures. A like from before reactions is a Like.
 */
class Reactions
{
    /** code => [emoji, English label] in the order the picker shows them. */
    public const ALL = [
        'like' => ['👍', 'Like'],
        'love' => ['❤️', 'Love'],
        'care' => ['🤗', 'Care'],
        'haha' => ['😆', 'Haha'],
        'wow' => ['😮', 'Wow'],
        'sad' => ['😢', 'Sad'],
        'angry' => ['😡', 'Angry'],
    ];

    public static function valid(?string $code): bool
    {
        return is_string($code) && isset(self::ALL[$code]);
    }

    public static function emoji(string $code): string
    {
        return self::ALL[$code][0] ?? self::ALL['like'][0];
    }

    /** The reaction's name in the current language. */
    public static function label(string $code): string
    {
        return __(self::ALL[$code][1] ?? self::ALL['like'][1]);
    }

    /**
     * Clean counts: only known reactions with a count, most first (ties keep the picker's
     * order).
     *
     * @return array<string, int>
     */
    public static function sorted(?array $counts): array
    {
        $out = [];
        foreach (array_keys(self::ALL) as $code) {
            $n = (int) ($counts[$code] ?? 0);
            if ($n > 0) {
                $out[$code] = $n;
            }
        }
        $order = array_flip(array_keys(self::ALL));
        uksort($out, fn ($a, $b) => [$out[$b], $order[$a]] <=> [$out[$a], $order[$b]]);

        return $out;
    }
}
