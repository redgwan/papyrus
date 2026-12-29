<?php

declare(strict_types=1);

namespace Papyrus\Text\Shaping;

use Papyrus\Text\Bidi\Unicode;

/**
 * Puts the marks of Arabic and Hebrew text into the order fonts expect, and combines a letter
 * with a mark where the font has one glyph for both. Follows HarfBuzz's hb-ot-shape-normalize
 * and hb-ot-shaper-arabic.
 *
 * @internal
 */
final class Normalizer
{
    /** Marks sorted together at most; a longer run is left as it is */
    private const MAX_MARKS = 32;

    /** Letters that Unicode takes apart into a letter and a mark */
    private const DECOMPOSED = [
        0x0622 => [0x0627, 0x0653], 0x0623 => [0x0627, 0x0654], 0x0624 => [0x0648, 0x0654], 0x0625 => [0x0627, 0x0655],
        0x0626 => [0x064A, 0x0654], 0x06C0 => [0x06D5, 0x0654], 0x06C2 => [0x06C1, 0x0654], 0x06D3 => [0x06D2, 0x0654],
    ];

    /** Hebrew presentation forms, which are taken apart before a mark but never put together */
    private const PRESENTATION_FORMS = [
        0xFB1D => [0x05D9, 0x05B4], 0xFB1F => [0x05F2, 0x05B7], 0xFB2A => [0x05E9, 0x05C1], 0xFB2B => [0x05E9, 0x05C2],
        0xFB2C => [0x05E9, 0x05BC, 0x05C1], 0xFB2D => [0x05E9, 0x05BC, 0x05C2], 0xFB2E => [0x05D0, 0x05B7],
        0xFB2F => [0x05D0, 0x05B8], 0xFB30 => [0x05D0, 0x05BC], 0xFB31 => [0x05D1, 0x05BC], 0xFB32 => [0x05D2, 0x05BC],
        0xFB33 => [0x05D3, 0x05BC], 0xFB34 => [0x05D4, 0x05BC], 0xFB35 => [0x05D5, 0x05BC], 0xFB36 => [0x05D6, 0x05BC],
        0xFB38 => [0x05D8, 0x05BC], 0xFB39 => [0x05D9, 0x05BC], 0xFB3A => [0x05DA, 0x05BC], 0xFB3B => [0x05DB, 0x05BC],
        0xFB3C => [0x05DC, 0x05BC], 0xFB3E => [0x05DE, 0x05BC], 0xFB40 => [0x05E0, 0x05BC], 0xFB41 => [0x05E1, 0x05BC],
        0xFB43 => [0x05E3, 0x05BC], 0xFB44 => [0x05E4, 0x05BC], 0xFB46 => [0x05E6, 0x05BC], 0xFB47 => [0x05E7, 0x05BC],
        0xFB48 => [0x05E8, 0x05BC], 0xFB49 => [0x05E9, 0x05BC], 0xFB4A => [0x05EA, 0x05BC], 0xFB4B => [0x05D5, 0x05B9],
        0xFB4C => [0x05D1, 0x05BF], 0xFB4D => [0x05DB, 0x05BF], 0xFB4E => [0x05E4, 0x05BF],
    ];

    /**
     * HarfBuzz's order where it is not that of the combining classes: shadda comes before the
     * vowels, and the Hebrew points are ordered as they are stacked.
     */
    private const ORDER = [
        10 => 22, 11 => 15, 12 => 16, 13 => 17, 14 => 23, 15 => 18, 16 => 19, 17 => 20, 18 => 21, 19 => 14, 20 => 24,
        21 => 12, 22 => 25, 23 => 13, 24 => 10, 25 => 11,
        27 => 28, 28 => 29, 29 => 30, 30 => 31, 31 => 32, 32 => 33, 33 => 27,
    ];

    /** Marks of class 220 or 230 that belong to the letter itself and go before its vowels */
    private const MODIFIERS = [0x0654, 0x0655, 0x0658, 0x06DC, 0x06E3, 0x06E7, 0x06E8, 0x08CA, 0x08CB, 0x08CD, 0x08CE, 0x08CF, 0x08D3, 0x08F3];

    public static function apply(FontData $font, Buffer $buffer): void
    {
        $glyphs = [];
        $count = count($buffer->glyphs);
        foreach ($buffer->glyphs as $i => $glyph) {
            $parts = self::DECOMPOSED[$glyph->character] ?? self::PRESENTATION_FORMS[$glyph->character] ?? null;
            $next = $i + 1 < $count ? $buffer->glyphs[$i + 1] : null;
            if ($parts === null || (($next === null || ($next->flags & Characters::MARK) === 0) && $font->glyph($glyph->character) !== 0)
                || array_any($parts, static fn (int $part): bool => $font->glyph($part) === 0)) {
                $glyphs[] = $glyph;
                continue;
            }
            foreach ($parts as $part) {
                $glyphs[] = self::glyph($part, $glyph->cluster);
            }
        }

        $result = [];
        for ($i = 0, $count = count($glyphs); $i < $count; $i++) {
            $glyph = $glyphs[$i];
            if (Unicode::combiningClass($glyph->character) === 0) {
                $result[] = $glyph;
                continue;
            }
            $marks = [$glyph];
            while ($i + 1 < $count && Unicode::combiningClass($glyphs[$i + 1]->character) !== 0) {
                $marks[] = $glyphs[++$i];
            }
            array_push($result, ...self::sort($marks));
        }

        $buffer->glyphs = self::compose($font, $result);
    }

    private static function glyph(int $character, int $cluster): Glyph
    {
        return new Glyph($character, Characters::flags($character), $cluster);
    }

    /**
     * @param non-empty-list<Glyph> $marks
     *
     * @return list<Glyph>
     */
    private static function sort(array $marks): array
    {
        if (count($marks) === 1 || count($marks) > self::MAX_MARKS) {
            return $marks;
        }
        $rank = static function (Glyph $glyph): int {
            $class = Unicode::combiningClass($glyph->character);

            return self::ORDER[$class] ?? $class;
        };
        usort($marks, static fn (Glyph $a, Glyph $b): int => $rank($a) <=> $rank($b));
        // The first modifier marks of each class move to the front.
        $front = 0;
        foreach ([220, 230] as $class) {
            for ($i = 0, $count = count($marks); $i < $count && $rank($marks[$i]) < $class; $i++);
            for ($end = $i; $end < $count && $rank($marks[$end]) === $class && in_array($marks[$end]->character, self::MODIFIERS, true); $end++);
            if ($end > $i) {
                $moved = array_splice($marks, $i, $end - $i);
                array_splice($marks, $front, 0, $moved);
                $front += $end - $i;
            }
        }

        // Patah or qamats, sheva or hiriq, then meteg or a mark below: the last two change places.
        for ($i = 2, $count = count($marks); $i < $count; $i++) {
            if (in_array($rank($marks[$i - 2]), [20, 21], true) && in_array($rank($marks[$i - 1]), [22, 23], true)
                && in_array($rank($marks[$i]), [25, 220], true)) {
                [$marks[$i - 1], $marks[$i]] = [$marks[$i], $marks[$i - 1]];
                break;
            }
        }

        return array_values($marks);
    }

    /**
     * @param list<Glyph> $glyphs
     *
     * @return list<Glyph>
     */
    private static function compose(FontData $font, array $glyphs): array
    {
        $result = [];
        $starter = -1;
        $blocked = 0;
        foreach ($glyphs as $glyph) {
            $class = Unicode::combiningClass($glyph->character);
            if ($class !== 0 && $starter >= 0 && $blocked < $class) {
                $letter = $result[$starter];
                $whole = null;
                foreach (self::DECOMPOSED as $code => [$base, $mark]) {
                    if ($base === $letter->character && $mark === $glyph->character) {
                        $whole = $code;
                        break;
                    }
                }
                if ($whole !== null && $font->glyph($whole) !== 0) {
                    $result[$starter] = self::glyph($whole, $letter->cluster);
                    continue;
                }
            }
            if ($class === 0) {
                $starter = count($result);
                $blocked = 0;
            } else {
                $blocked = $class;
            }
            $result[] = $glyph;
        }

        return array_values($result);
    }
}
