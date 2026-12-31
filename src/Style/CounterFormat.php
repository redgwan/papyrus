<?php

declare(strict_types=1);

namespace Papyrus\Style;

use Papyrus\PapyrusException;

/** A counter value written in one of the supported list styles. */
final class CounterFormat
{
    private const array ROMAN = [
        'm' => 1000, 'cm' => 900, 'd' => 500, 'cd' => 400, 'c' => 100, 'xc' => 90,
        'l' => 50, 'xl' => 40, 'x' => 10, 'ix' => 9, 'v' => 5, 'iv' => 4, 'i' => 1,
    ];

    /** The additive symbols of "hebrew" in CSS Counter Styles 3; 15 and 16 are written as 9+6 and 9+7. */
    private const array HEBREW = [
        10000 => 'י׳', 9000 => 'ט׳', 8000 => 'ח׳', 7000 => 'ז׳', 6000 => 'ו׳', 5000 => 'ה׳', 4000 => 'ד׳', 3000 => 'ג׳',
        2000 => 'ב׳', 1000 => 'א׳', 400 => 'ת', 300 => 'ש', 200 => 'ר', 100 => 'ק', 90 => 'צ', 80 => 'פ', 70 => 'ע',
        60 => 'ס', 50 => 'נ', 40 => 'מ', 30 => 'ל', 20 => 'כ', 19 => 'יט', 18 => 'יח', 17 => 'יז', 16 => 'טז', 15 => 'טו',
        10 => 'י', 9 => 'ט', 8 => 'ח', 7 => 'ז', 6 => 'ו', 5 => 'ה', 4 => 'ד', 3 => 'ג', 2 => 'ב', 1 => 'א',
    ];

    /** The digit zero of scripts that count in tens; the others follow it */
    private const array ZEROS = [
        'devanagari' => 0x0966, 'bengali' => 0x09E6, 'gurmukhi' => 0x0A66, 'gujarati' => 0x0AE6, 'oriya' => 0x0B66,
        'tamil' => 0x0BE6, 'telugu' => 0x0C66, 'kannada' => 0x0CE6, 'malayalam' => 0x0D66,
        'arabic-indic' => 0x0660, 'persian' => 0x06F0,
    ];

    /** The styles that write a number and are not in CounterLetters */
    private const array NUMBERINGS = [
        'decimal', 'decimal-leading-zero', 'lower-alpha', 'upper-alpha', 'lower-latin', 'upper-latin',
        'lower-roman', 'upper-roman', 'lower-greek', 'hebrew',
    ];

    /** How symbols() makes numbers out of its strings */
    public const array SYMBOL_SYSTEMS = ['symbolic', 'cyclic', 'numeric', 'alphabetic', 'fixed'];

    /** A symbol repeated more often than this for one number is hard to count, so decimals are used. */
    private const int MAX_SYMBOLS = 60;

    private const string SYMBOLS = 'symbols(';

    /**
     * The style that symbols() stands for.
     *
     * @param  value-of<self::SYMBOL_SYSTEMS>  $system
     * @param  non-empty-list<string>  $symbols
     */
    public static function symbols(string $system, array $symbols): string
    {
        return self::SYMBOLS.implode("\0", [$system, ...$symbols]);
    }

    /** @throws PapyrusException for a name that no number can be written in */
    public static function check(string $style): void
    {
        if (! isset(self::ZEROS[$style]) && ! in_array($style, self::NUMBERINGS, true) && ! CounterLetters::has($style)) {
            throw new PapyrusException('Unknown number format "'.mb_strimwidth(mb_scrub($style, 'UTF-8'), 0, 40, '...', 'UTF-8').'": use a list style such as decimal, lower-roman, bengali or bengali-consonants.');
        }
    }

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
            'hebrew' => self::hebrew($value),
            default => isset(self::ZEROS[$style]) ? self::digits($value, self::ZEROS[$style]) : self::scripted($value, $style),
        };
    }

    private static function scripted(int $value, string $style): string
    {
        if (str_starts_with($style, self::SYMBOLS)) {
            $symbols = explode("\0", substr($style, strlen(self::SYMBOLS)));
            $system = array_shift($symbols);

            return $symbols === [] ? (string) $value : self::symbolic($value, $system, $symbols);
        }
        $letters = CounterLetters::alphabet($style);

        return $letters === null ? CounterLetters::format($value, $style) ?? (string) $value : self::alphabetic($value, $letters);
    }

    /** @param non-empty-list<string> $symbols */
    private static function symbolic(int $value, string $system, array $symbols): string
    {
        $count = count($symbols);
        if ($system === 'numeric' && $count > 1) {
            $result = '';
            $left = abs($value);
            do {
                $result = $symbols[$left % $count].$result;
                $left = intdiv($left, $count);
            } while ($left > 0);

            return ($value < 0 ? '-' : '').$result;
        }
        if ($system === 'cyclic') {
            return $symbols[(($value - 1) % $count + $count) % $count];
        }
        if ($value < 1) {
            return (string) $value;
        }
        $times = intdiv($value - 1, $count) + 1;

        return match (true) {
            $system === 'alphabetic' && $count > 1 => self::alphabetic($value, $symbols),
            $system === 'fixed' => $symbols[$value - 1] ?? (string) $value,
            $times > self::MAX_SYMBOLS => (string) $value,
            default => str_repeat($symbols[($value - 1) % $count], $times),
        };
    }

    private static function hebrew(int $value): string
    {
        if ($value < 1 || $value > 10999) {
            return (string) $value;
        }
        $result = '';
        foreach (self::HEBREW as $size => $symbol) {
            while ($value >= $size) {
                $result .= $symbol;
                $value -= $size;
            }
        }

        return $result;
    }

    private static function digits(int $value, int $zero): string
    {
        return (string) preg_replace_callback('/\d/', static fn (array $m): string => (string) mb_chr($zero + (int) $m[0], 'UTF-8'), (string) $value);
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
