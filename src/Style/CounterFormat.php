<?php

declare(strict_types=1);

namespace Papyrus\Style;

/** A counter value written in one of the supported list styles. */
final class CounterFormat
{
    private const array ROMAN = [
        'm' => 1000, 'cm' => 900, 'd' => 500, 'cd' => 400, 'c' => 100, 'xc' => 90,
        'l' => 50, 'xl' => 40, 'x' => 10, 'ix' => 9, 'v' => 5, 'iv' => 4, 'i' => 1,
    ];

    /** Values a style cannot express, and unknown styles, are written as decimals. */
    public static function format(int $value, string $style): string
    {
        return match ($style) {
            'none' => '',
            'disc' => "\u{2022}",
            'circle' => "\u{25E6}",
            'square' => "\u{25AA}",
            'decimal-leading-zero' => ($value < 0 ? '-' : '').str_pad((string) abs($value), 2, '0', STR_PAD_LEFT),
            'lower-alpha', 'lower-latin' => self::alphabetic($value, range('a', 'z')),
            'upper-alpha', 'upper-latin' => strtoupper(self::alphabetic($value, range('a', 'z'))),
            'lower-greek' => self::alphabetic($value, mb_str_split('αβγδεζηθικλμνξοπρστυφχψω')),
            'lower-roman' => self::roman($value),
            'upper-roman' => strtoupper(self::roman($value)),
            'bengali' => strtr((string) $value, array_combine(range(0, 9), mb_str_split('০১২৩৪৫৬৭৮৯'))),
            default => (string) $value,
        };
    }

    /** @param non-empty-list<string> $letters */
    private static function alphabetic(int $value, array $letters): string
    {
        if ($value < 1) {
            return (string) $value;
        }
        $result = '';
        while ($value > 0) {
            $value--;
            $result = $letters[$value % count($letters)].$result;
            $value = intdiv($value, count($letters));
        }

        return $result;
    }

    private static function roman(int $value): string
    {
        if ($value < 1 || $value > 3999) {
            return (string) $value;
        }
        $result = '';
        foreach (self::ROMAN as $digit => $size) {
            while ($value >= $size) {
                $result .= $digit;
                $value -= $size;
            }
        }

        return $result;
    }
}
