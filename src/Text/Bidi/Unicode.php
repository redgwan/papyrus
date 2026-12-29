<?php

declare(strict_types=1);

namespace Papyrus\Text\Bidi;

/** Looks up the properties of BidiData. */
final class Unicode
{
    private const int CACHE_MAX = 5000;

    /** @var array<int, string> */
    private static array $classes = [];

    /** The Bidi_Class as one byte; see tools/generate-bidi-data.php. */
    public static function bidiClass(int $code): string
    {
        if (isset(self::$classes[$code])) {
            return self::$classes[$code];
        }
        if (count(self::$classes) >= self::CACHE_MAX) {
            self::$classes = [];
        }

        return self::$classes[$code] = (string) self::find(BidiData::CLASSES, $code, 'L');
    }

    /** U, R, L, D, C or T */
    public static function joiningType(int $code): string
    {
        return (string) self::find(BidiData::JOINING, $code, 'U');
    }

    public static function combiningClass(int $code): int
    {
        return $code < 0x300 ? 0 : (int) self::find(BidiData::COMBINING, $code, 0);
    }

    /** The mirror image of a character, or the character itself. */
    public static function mirror(int $code): int
    {
        return BidiData::MIRRORS[$code] ?? $code;
    }

    /** @param list<array{int, int, int|string}> $ranges */
    private static function find(array $ranges, int $code, int|string $default): int|string
    {
        $low = 0;
        $high = count($ranges) - 1;
        while ($low <= $high) {
            $middle = ($low + $high) >> 1;
            [$from, $to, $value] = $ranges[$middle];
            if ($code < $from) {
                $high = $middle - 1;
            } elseif ($code > $to) {
                $low = $middle + 1;
            } else {
                return $value;
            }
        }

        return $default;
    }
}
