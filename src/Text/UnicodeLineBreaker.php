<?php

declare(strict_types=1);

namespace Papyrus\Text;

use Papyrus\Budget;
use Papyrus\Text\LineBreakTable as T;

/**
 * The line breaking algorithm of UAX #14 (Unicode 18), with the tailorings CSS Text 3 gives to
 * `line-break` and `word-break`. Without tailoring it passes Unicode's LineBreakTest.txt.
 *
 * Text is read once, with a few units of look-ahead, so that a long paragraph costs no more
 * memory than a short one.
 *
 * @internal
 *
 * @phpstan-type Unit array{class: int, flags: int, cp: int, at: int, joined: bool, letter: bool, anywhere: bool, keepAll: bool}
 */
final class UnicodeLineBreaker
{
    private const int CHUNK = 8192;

    /** @var array<int, int> Class and flags by code point */
    private static array $classes = [];

    /**
     * The boundaries between the units of the text: a character with the combining marks after it.
     * No line ever breaks inside one. Spaces do not count as the character on the left.
     *
     * @param  list<array{int, string, string}>  $styles  From which byte on `line-break` and `word-break` have
     *                                                  which value, in order; before the first, strict and
     *                                                  normal, which is UAX #14 as it stands
     * @return \Generator<int, array{bool, int, int}> By byte offset: whether a line may break there, and
     *                                               the characters on the left and right
     */
    public static function boundaries(string $text, array $styles = []): \Generator
    {
        $before = null;
        $previous = null;
        $next = null;
        $queue = [];
        // The last unit that is not a space, and the one before it
        $last = null;
        $beforeLast = null;
        // Whether "NU (SY | IS)*" ends at the previous unit, and the one before
        $numbers = false;
        $numbersBefore = false;
        $regionals = 0;
        $units = self::units($text, $styles);
        while (true) {
            while (count($queue) < 3 && $units->valid()) {
                $queue[] = $units->current();
                $units->next();
            }
            $unit = array_shift($queue);
            if ($unit === null) {
                return;
            }
            if ($previous !== null) {
                $allowed = self::allows(
                    $unit,
                    $previous,
                    $before,
                    $last,
                    $beforeLast,
                    $queue[0] ?? null,
                    $queue[1] ?? null,
                    $numbers,
                    $numbersBefore,
                    $regionals,
                );
                yield $unit['at'] => [$allowed, $last['cp'], $unit['cp']];
            }
            if ($unit['class'] !== T::SP) {
                $beforeLast = $previous;
                $last = $unit;
            }
            $last ??= $unit;
            $numbersBefore = $numbers;
            $numbers = $unit['class'] === T::NU || ($numbers && ($unit['class'] === T::SY || $unit['class'] === T::IS));
            $regionals = $unit['class'] === T::RI ? $regionals + 1 : 0;
            $before = $previous;
            $previous = $unit;
        }
    }

    /**
     * Rules LB4 to LB31 for the boundary before $b.
     *
     * @param Unit $b
     * @param Unit $a      the unit before it
     * @param Unit|null $z the unit before $a
     * @param Unit $k      the last unit before $b that is not a space
     * @param Unit|null $j the unit before $k
     * @param Unit|null $c the unit after $b
     * @param Unit|null $d the unit after $c
     */
    private static function allows(array $b, array $a, ?array $z, array $k, ?array $j, ?array $c, ?array $d, bool $numbers, bool $numbersBefore, int $regionals): bool
    {
        $x = $a['class'];
        $y = $b['class'];
        $hard = $x === T::BK || $x === T::LF || $x === T::NL || ($x === T::CR && $y !== T::LF);
        if ($b['anywhere']) {
            return $hard || !($b['joined'] || $y === T::SP || $y === T::ZW || $y === T::BK || $y === T::CR || $y === T::LF
                || $y === T::NL || $x === T::CR || ($x === T::RI && $y === T::RI && $regionals % 2 === 1)
                || ($x === T::JL && in_array($y, [T::JL, T::JV, T::H2, T::H3], true))
                || (($x === T::JV || $x === T::H2) && ($y === T::JV || $y === T::JT))
                || (($x === T::JT || $x === T::H3) && $y === T::JT));
        }
        $allowed = match (true) {
            $hard => true, // LB4, LB5
            $x === T::CR, $y === T::BK, $y === T::CR, $y === T::LF, $y === T::NL => false, // LB5, LB6
            $y === T::SP, $y === T::ZW => false, // LB7
            $k['class'] === T::ZW => true, // LB8
            $b['joined'] => false, // LB8a
            default => null,
        };

        return ($allowed ?? self::pair($b, $a, $z, $k, $j, $c, $d, $numbers, $numbersBefore, $regionals))
            && !($b['keepAll'] && $a['letter'] && $b['letter']);
    }

    /**
     * @param Unit $b
     * @param Unit $a
     * @param Unit|null $z
     * @param Unit $k
     * @param Unit|null $j
     * @param Unit|null $c
     * @param Unit|null $d
     */
    private static function pair(array $b, array $a, ?array $z, array $k, ?array $j, ?array $c, ?array $d, bool $numbers, bool $numbersBefore, int $regionals): bool
    {
        $x = $a['class'];
        $y = $b['class'];
        $kc = $k['class'];
        $zc = $z === null ? null : $z['class'];
        $startOrBreak = static fn (?array $unit): bool => $unit === null
            || in_array($unit['class'], [T::BK, T::CR, T::LF, T::NL, T::SP, T::ZW], true);
        $aksara = static fn (?array $unit): bool => $unit !== null
            && ($unit['class'] === T::AK || $unit['class'] === T::AS || $unit['cp'] === 0x25CC);

        if (
            $x === T::WJ || $y === T::WJ || $x === T::GL // LB11, LB12
            || ($y === T::GL && !in_array($x, [T::SP, T::HY, T::HH], true)) // LB12a
            || $y === T::CL || $y === T::CP || $y === T::EX || $y === T::SY // LB13
            || $kc === T::OP // LB14
            || ($kc === T::QU && ($k['flags'] & T::INITIAL_QUOTE) !== 0 // LB15a
                && ($startOrBreak($j) || in_array($j['class'] ?? null, [T::OP, T::QU, T::GL], true)))
            || ($y === T::QU && ($b['flags'] & T::FINAL_QUOTE) !== 0 // LB15b
                && ($c === null || in_array($c['class'], [T::SP, T::GL, T::WJ, T::CL, T::QU, T::CP, T::EX, T::IS, T::SY, T::BK, T::CR, T::LF, T::NL, T::ZW], true)))
        ) {
            return false;
        }
        if ($x === T::SP && $y === T::IS && ($c['class'] ?? null) === T::NU) {
            return true; // LB15c
        }
        if (
            $y === T::IS // LB15d
            || (($kc === T::CL || $kc === T::CP) && $y === T::NS) // LB16
            || ($kc === T::B2 && $y === T::B2) // LB17
        ) {
            return false;
        }
        if ($x === T::SP) {
            return true; // LB18
        }
        $wide = static fn (?array $unit): bool => $unit !== null && ($unit['flags'] & T::EAST_ASIAN) !== 0;
        if (
            ($y === T::QU && ($b['flags'] & T::INITIAL_QUOTE) === 0) // LB19
            || ($x === T::QU && ($a['flags'] & T::FINAL_QUOTE) === 0)
            || ($y === T::QU && (!$wide($a) || !$wide($c))) // LB19a
            || ($x === T::QU && (!$wide($b) || !$wide($z)))
        ) {
            return false;
        }
        if ($x === T::CB || $y === T::CB) {
            return true; // LB20
        }
        if (
            (($x === T::HY || $x === T::HH) && ($y === T::AL || $y === T::HL) // LB20a
                && ($startOrBreak($z) || $zc === T::CB || $zc === T::GL))
            || (($x === T::HY || $x === T::HH) && $zc === T::HL && $y !== T::HL) // LB21a
            || $y === T::BA || $y === T::HH || $y === T::HY || $y === T::NS || $x === T::BB // LB21
            || ($x === T::SY && $y === T::HL) // LB21b
            || $y === T::IN // LB22
        ) {
            return false;
        }
        $letter = static fn (int $class): bool => $class === T::AL || $class === T::HL;
        $ideograph = static fn (int $class): bool => $class === T::ID || $class === T::EB || $class === T::EM;
        $hangul = static fn (int $class): bool => $class === T::JL || $class === T::JV || $class === T::JT || $class === T::H2 || $class === T::H3;
        $affix = static fn (int $class): bool => $class === T::PR || $class === T::PO;
        if (
            ($letter($x) && $y === T::NU) || ($x === T::NU && $letter($y)) // LB23
            || ($x === T::PR && $ideograph($y)) || ($ideograph($x) && $y === T::PO) // LB23a
            || ($affix($x) && $letter($y)) || ($letter($x) && $affix($y)) // LB24
            // LB25
            || (($x === T::CL || $x === T::CP) && $affix($y) && $numbersBefore)
            || ($affix($y) && $numbers)
            || ($affix($x) && $y === T::OP && (($c['class'] ?? null) === T::NU || (($c['class'] ?? null) === T::IS && ($d['class'] ?? null) === T::NU)))
            || (($affix($x) || $x === T::HY || $x === T::IS) && $y === T::NU)
            || ($y === T::NU && $numbers)
            // LB26, LB27
            || ($x === T::JL && ($y === T::JL || $y === T::JV || $y === T::H2 || $y === T::H3))
            || (($x === T::JV || $x === T::H2) && ($y === T::JV || $y === T::JT))
            || (($x === T::JT || $x === T::H3) && $y === T::JT)
            || ($hangul($x) && $y === T::PO) || ($x === T::PR && $hangul($y))
            || ($letter($x) && $letter($y)) // LB28
            || ($x === T::AP && $aksara($b)) // LB28a
            || ($aksara($a) && ($y === T::VF || $y === T::VI))
            || ($x === T::VI && $aksara($z) && ($y === T::AK || $b['cp'] === 0x25CC))
            || ($aksara($a) && $aksara($b) && ($c['class'] ?? null) === T::VF)
            || ($x === T::IS && $letter($y)) // LB29
            || (($letter($x) || $x === T::NU) && $y === T::OP && !$wide($b)) // LB30
            || ($x === T::CP && !$wide($a) && ($letter($y) || $y === T::NU))
            || ($x === T::RI && $y === T::RI && $regionals % 2 === 1) // LB30a
            || ($x === T::EB && $y === T::EM) // LB30b
            || (($a['flags'] & T::PICTOGRAPHIC_UNASSIGNED) !== 0 && $y === T::EM)
        ) {
            return false;
        }

        return true; // LB31
    }

    /**
     * Characters with the marks that belong to them (LB1, LB9, LB10), classed as the styles ask.
     *
     * @param  list<array{int, string, string}>  $styles
     * @return \Generator<int, Unit>
     */
    private static function units(string $text, array $styles): \Generator
    {
        $style = 0;
        $strictness = 'strict';
        $words = 'normal';
        $unit = null;
        $joined = false;
        for ($start = 0, $length = strlen($text); $start < $length; $start += strlen($chunk)) {
            Budget::check();
            $chunk = mb_strcut($text, $start, self::CHUNK, 'UTF-8');
            $at = $start;
            /** @var array<int, int> $codes */
            $codes = unpack('N*', mb_convert_encoding($chunk, 'UTF-32BE', 'UTF-8'));
            foreach ($codes as $cp) {
                $here = $at;
                $at += $cp < 0x80 ? 1 : ($cp < 0x800 ? 2 : ($cp < 0x10000 ? 3 : 4));
                while (isset($styles[$style]) && $styles[$style][0] <= $here) {
                    [, $strictness, $words] = $styles[$style++];
                }
                $value = self::$classes[$cp] ?? self::classify($cp);
                $class = $value & 63;
                $flags = $value - $class;
                $class = match ($class) {
                    T::AI, T::SG, T::XX => T::AL,
                    T::SA => ($flags & T::MARK) !== 0 ? T::CM : T::AL,
                    default => $class,
                };
                if (($class === T::CM || $class === T::ZWJ) && $unit !== null
                    && !in_array($unit['class'], [T::BK, T::CR, T::LF, T::NL, T::SP, T::ZW], true)) {
                    $joined = $class === T::ZWJ;

                    continue;
                }
                if ($unit !== null) {
                    yield $unit;
                }
                // LB8a looks at the character before, which may be part of the unit before.
                $unit = self::unit($cp, $class, $flags, $here, $joined, $strictness, $words);
                $joined = ($value & 63) === T::ZWJ;
            }
        }
        if ($unit !== null) {
            yield $unit;
        }
    }

    /** @return Unit */
    private static function unit(int $cp, int $class, int $flags, int $at, bool $joined, string $strictness, string $words): array
    {
        if ($class === T::CM || $class === T::ZWJ) {
            [$class, $flags] = [T::AL, 0]; // LB10
        }
        $loose = $strictness === 'loose';
        if ($class === T::CJ) {
            $class = $strictness === 'normal' || $loose ? T::ID : T::NS;
        } elseif ($strictness !== 'strict' && ($cp === 0x301C || $cp === 0x30A0)) {
            // The wave dash and the double hyphen may start a line unless the style is strict.
            $class = T::ID;
        }
        // Loose also breaks before iteration marks, centred punctuation and between leaders.
        if ($loose && ($class === T::IN || in_array($cp, [0x3005, 0x303B, 0x309D, 0x309E, 0x30FD, 0x30FE, 0x30FB, 0xFF1A, 0xFF1B, 0xFF65, 0x203C, 0x2047, 0x2048, 0x2049, 0xFF01, 0xFF1F], true))) {
            $class = T::ID;
        }
        $letter = $words === 'keep-all' && (in_array($class, [T::AL, T::HL, T::NU, T::ID, T::H2, T::H3, T::JL, T::JV, T::JT, T::EB, T::AK, T::AS], true)
            || preg_match('/^[\p{L}\p{N}]$/u', (string) mb_chr($cp, 'UTF-8')) === 1);
        if ($words === 'break-all' && ($class === T::AL || $class === T::NU || $class === T::HL)) {
            $class = T::ID;
        }

        return [
            'class' => $class,
            'flags' => $flags,
            'cp' => $cp,
            'at' => $at,
            'joined' => $joined,
            'letter' => $letter,
            'anywhere' => $strictness === 'anywhere',
            'keepAll' => $words === 'keep-all',
        ];
    }

    private static function classify(int $cp): int
    {
        $low = 0;
        $high = count(T::STARTS) - 1;
        while ($low < $high) {
            $middle = ($low + $high + 1) >> 1;
            if (T::STARTS[$middle] <= $cp) {
                $low = $middle;
            } else {
                $high = $middle - 1;
            }
        }
        if (count(self::$classes) >= 8192) {
            self::$classes = [];
        }

        return self::$classes[$cp] = T::VALUES[$low];
    }
}
