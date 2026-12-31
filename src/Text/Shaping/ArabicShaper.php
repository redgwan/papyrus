<?php

declare(strict_types=1);

namespace Papyrus\Text\Shaping;

/**
 * What Arabic and Hebrew need before the font's lookups: marks in the order fonts expect, letters
 * and marks composed where the font has them so, and the joining form of each Arabic letter.
 * Follows HarfBuzz's hb-ot-shape-normalize.cc, hb-ot-shaper-arabic.cc and hb-unicode.cc.
 *
 * @internal
 */
final class ArabicShaper
{
    /** As HarfBuzz: longer runs of marks are left as they are, which keeps sorting cheap */
    private const MAX_MARKS = 32;

    /** Combining classes as HarfBuzz orders them: Hebrew points (10 to 26) and Arabic vowels (27 to 35) */
    private const MODIFIED_CLASSES = [
        10 => 22, 15, 16, 17, 23, 18, 19, 20, 21, 14, 24, 12, 25, 13, 10, 11, 26,
        28, 29, 30, 31, 32, 33, 27, 34, 35,
    ];

    /** Modifier combining marks, which go next to their letter */
    private const MODIFIERS = [
        0x0654 => true, 0x0655 => true, 0x0658 => true, 0x06DC => true, 0x06E3 => true, 0x06E7 => true, 0x06E8 => true,
        0x08CA => true, 0x08CB => true, 0x08CD => true, 0x08CE => true, 0x08CF => true, 0x08D3 => true, 0x08F3 => true,
    ];

    /**
     * By state and joining type: the form that the previous letter turns out to have, the form of
     * this one and the next state.
     */
    private const STATES = [
        ['U' => [null, null, 0], 'L' => [null, 'isol', 2], 'R' => [null, 'isol', 1], 'D' => [null, 'isol', 2]],
        ['U' => [null, null, 0], 'L' => [null, 'isol', 2], 'R' => [null, 'isol', 1], 'D' => [null, 'isol', 2]],
        ['U' => [null, null, 0], 'L' => [null, 'isol', 2], 'R' => ['init', 'fina', 1], 'D' => ['init', 'fina', 3]],
        ['U' => [null, null, 0], 'L' => [null, 'isol', 2], 'R' => ['medi', 'fina', 1], 'D' => ['medi', 'fina', 3]],
    ];

    /** Reorders and composes the characters of a buffer. */
    public static function normalize(Buffer $buffer, FontData $font): void
    {
        $glyphs = $buffer->glyphs;
        $classes = [];
        $marks = false;
        foreach ($glyphs as $i => $glyph) {
            $class = RtlTables::COMBINING[$glyph->character] ?? 0;
            $classes[$i] = self::MODIFIED_CLASSES[$class] ?? $class;
            $marks = $marks || $classes[$i] !== 0;
        }
        if (!$marks) {
            return;
        }
        $glyphs = self::decompose($glyphs, $font);
        $classes = [];
        foreach ($glyphs as $i => $glyph) {
            $class = RtlTables::COMBINING[$glyph->character] ?? 0;
            $classes[$i] = self::MODIFIED_CLASSES[$class] ?? $class;
        }
        $count = count($glyphs);
        for ($start = 0; $start < $count; $start = $end + 1) {
            for ($end = $start; $end < $count && $classes[$end] !== 0; $end++);
            if ($end - $start >= 2 && $end - $start <= self::MAX_MARKS) {
                self::reorder($glyphs, $classes, $start, $end);
            }
        }
        $buffer->glyphs = self::compose($glyphs, $classes, $font);
    }

    /**
     * Takes apart the letters that have marks after them, so that all their marks sort together.
     *
     * @param list<Glyph> $glyphs
     *
     * @return list<Glyph>
     */
    private static function decompose(array $glyphs, FontData $font): array
    {
        static $parts = null;
        if ($parts === null) {
            $parts = [];
            foreach (RtlTables::COMPOSE as $first => $seconds) {
                foreach ($seconds as $second => $composed) {
                    $parts[$composed] = [$first, $second];
                }
            }
        }
        $out = [];
        foreach ($glyphs as $i => $glyph) {
            $next = $glyphs[$i + 1] ?? null;
            $pair = $parts[$glyph->character] ?? null;
            if ($pair !== null && $next !== null && ($next->flags & Characters::MARK) !== 0
                && $font->glyph($pair[0]) !== 0 && $font->glyph($pair[1]) !== 0) {
                foreach ($pair as $code) {
                    $out[] = new Glyph($code, Characters::flags($code), $glyph->cluster);
                }

                continue;
            }
            $out[] = $glyph;
        }

        return $out;
    }

    /**
     * Sorts one run of marks by combining class, then moves modifier marks to the front.
     *
     * @param array<int, Glyph> $glyphs
     * @param array<int, int>   $classes
     */
    private static function reorder(array &$glyphs, array &$classes, int $start, int $end): void
    {
        $marks = [];
        for ($i = $start; $i < $end; $i++) {
            $marks[] = [$classes[$i], $glyphs[$i]];
        }
        usort($marks, static fn (array $a, array $b): int => $a[0] <=> $b[0]);
        $at = 0;
        $moved = 0;
        foreach ([220, 230] as $class) {
            $length = count($marks);
            for (; $at < $length && $marks[$at][0] < $class; $at++);
            for ($to = $at; $to < $length && $marks[$to][0] === $class && isset(self::MODIFIERS[$marks[$to][1]->character]); $to++);
            if ($to === $at) {
                continue;
            }
            $taken = array_splice($marks, $at, $to - $at);
            foreach ($taken as &$mark) {
                $mark[0] = $class === 220 ? 25 : 26;
            }
            unset($mark);
            array_splice($marks, $moved, 0, $taken);
            $moved += count($taken);
            $at = $to;
        }
        foreach ($marks as $i => [$class, $glyph]) {
            $glyphs[$start + $i] = $glyph;
            $classes[$start + $i] = $class;
        }
    }

    /**
     * @param array<int, Glyph> $glyphs
     * @param array<int, int>   $classes
     *
     * @return list<Glyph>
     */
    private static function compose(array $glyphs, array $classes, FontData $font): array
    {
        $out = [];
        $starter = -1;
        $last = 0;
        foreach ($glyphs as $i => $glyph) {
            $class = $classes[$i];
            if ($starter >= 0 && ($glyph->flags & Characters::MARK) !== 0 && ($starter === count($out) - 1 || $last < $class)) {
                $composed = RtlTables::COMPOSE[$out[$starter]->character][$glyph->character] ?? 0;
                if ($composed !== 0 && $font->glyph($composed) !== 0) {
                    $out[$starter] = new Glyph($composed, Characters::flags($composed), min($out[$starter]->cluster, $glyph->cluster));

                    continue;
                }
            }
            $out[] = $glyph;
            $last = $class;
            if ($class === 0) {
                $starter = count($out) - 1;
            }
        }

        return array_values($out);
    }

    /** Asks for the isolated, initial, medial or final form of each letter. */
    public static function join(Buffer $buffer, ShapePlan $plan): void
    {
        $forms = [];
        $state = 0;
        $previous = null;
        foreach ($buffer->glyphs as $i => $glyph) {
            $type = ArabicJoining::type($glyph->character);
            if ($type === 'T') {
                continue;
            }
            [$before, $form, $state] = self::STATES[$state][$type];
            if ($before !== null && $previous !== null) {
                $forms[$previous] = $before;
            }
            if ($form !== null) {
                $forms[$i] = $form;
            }
            $previous = $i;
        }
        foreach ($forms as $i => $form) {
            $buffer->glyphs[$i]->mask |= $plan->masks[$form] ?? 0;
        }
    }
}
