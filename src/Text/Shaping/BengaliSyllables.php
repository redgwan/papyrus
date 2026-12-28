<?php

declare(strict_types=1);

namespace Papyrus\Text\Shaping;

/**
 * Divides Bengali text into syllables: the classes of its characters and the grammar that
 * HarfBuzz's hb-ot-shaper-indic-machine.rl gives for Indic scripts, less what Bengali lacks.
 *
 * @internal
 */
final class BengaliSyllables
{
    // Categories, one letter each so that a text's categories can be matched by a pattern.
    public const CONSONANT = 'C';

    public const RA = 'R';

    public const VOWEL = 'V';

    public const NUKTA = 'N';

    public const HALANT = 'H';

    public const ZWNJ = 'Z';

    public const ZWJ = 'J';

    public const MATRA = 'M';

    public const MODIFIER = 'S';

    public const ACCENT = 'A';

    public const PLACEHOLDER = 'G';

    public const DOTTED_CIRCLE = 'D';

    public const SYMBOL = 'Y';

    /** Vedic signs that precede a consonant */
    public const PREFIXED = 'K';

    public const SUPERSCRIPT = 'E';

    public const OTHER = 'X';

    // Places in a syllable, from left to right.
    public const REPH = 1;

    public const BEFORE_BASE_MATRA = 2;

    public const BEFORE_BASE = 3;

    public const BASE = 4;

    public const BELOW_BASE = 8;

    public const AFTER_BELOW = 9;

    public const POST_BASE = 11;

    public const AFTER_POST = 12;

    public const MARKS = 13;

    public const LAST = 14;

    // Kinds of syllable.
    public const COMPLETE = 1;

    /** Lacks a base, so it is drawn on a dotted circle */
    public const BROKEN = 2;

    /** Not a syllable; nothing is reordered */
    public const NONE = 3;

    private const MAX_LENGTH = 64;

    /** Everything that can follow the base and its nuktas */
    private const TAIL = '(?>(?>[ZJ]?H(?>JN?)?)[CR]J?N{0,2})*+(?>HZ|[ZJ]?H(?>JN?)?|(?>[ZJ]*+MN?H?)*+)(?>[ZJ]?[SE][SE]?Z?)?A*+';

    /** Tried in this order; the longest match wins and the first of equals */
    private const PATTERNS = [
        '~\GK?[CR]J?N{0,2}'.self::TAIL.'~' => self::COMPLETE,
        '~\G(?>RH)?VN{0,2}'.self::TAIL.'~' => self::COMPLETE,
        '~\G(?>RH)?VN{0,2}J~' => self::COMPLETE,
        '~\G(?>K?G|(?>RH)?D)N{0,2}'.self::TAIL.'~' => self::COMPLETE,
        '~\GYN?(?>[ZJ]?[SE][SE]?Z?)?A*+~' => self::NONE,
        '~\GE~' => self::NONE,
        '~\G(?>RH)?N{0,2}'.self::TAIL.'~' => self::BROKEN,
    ];

    /** @var array<int, array{string, int}> */
    private static array $known = [];

    /** @return array{string, int} Category and place in the syllable */
    public static function classify(int $character): array
    {
        return self::$known[$character] ?? self::look($character);
    }

    /** Numbers the syllables of a text. Returns whether any is broken. */
    public static function mark(Buffer $buffer): bool
    {
        $text = '';
        foreach ($buffer->glyphs as $glyph) {
            $text .= $glyph->category;
        }
        $length = strlen($text);
        $number = 0;
        $broken = false;
        for ($start = 0; $start < $length; $start = $end) {
            [$size, $type] = self::next($text, $start);
            $end = $start + $size;
            $broken = $broken || $type === self::BROKEN;
            if ($size > self::MAX_LENGTH) {
                $buffer->mergeClusters($start, $end);
            }
            for ($i = $start; $i < $end; $i++) {
                if (($i - $start) % self::MAX_LENGTH === 0) {
                    $number++;
                }
                $buffer->glyphs[$i]->syllable = $number;
                $buffer->glyphs[$i]->syllableType = $type;
            }
        }

        return $broken;
    }

    /** @return array{int, int} Length and type of the syllable at $start */
    private static function next(string $text, int $start): array
    {
        if ($text[$start] === self::OTHER) {
            return [1, self::NONE];
        }
        $best = [0, self::NONE];
        foreach (self::PATTERNS as $pattern => $type) {
            if (preg_match($pattern, $text, $match, 0, $start) === 1 && strlen($match[0]) > $best[0]) {
                $best = [strlen($match[0]), $type];
            }
        }

        return $best[0] === 0 ? [1, self::NONE] : $best;
    }

    /** @return array{string, int} */
    private static function look(int $c): array
    {
        $in = static fn (int ...$ranges): bool => array_any(
            array_chunk($ranges, 2),
            static fn (array $range): bool => $c >= $range[0] && $c <= ($range[1] ?? $range[0]),
        );
        $found = match (true) {
            $c === 0x09B0, $c === 0x09F0 => [self::RA, self::BASE],
            $in(0x0995, 0x09A8, 0x09AA, 0x09AF, 0x09B2, 0x09B2, 0x09B6, 0x09B9, 0x09CE, 0x09CE, 0x09DC, 0x09DD, 0x09DF, 0x09DF, 0x09F1, 0x09F1, 0x1CF2, 0x1CF3) => [self::CONSONANT, self::BASE],
            $in(0x0985, 0x098C, 0x098F, 0x0990, 0x0993, 0x0994, 0x09E0, 0x09E1) => [self::VOWEL, self::BASE],
            $c === 0x09BC => [self::NUKTA, self::LAST],
            $c === 0x09CD => [self::HALANT, self::BELOW_BASE],
            $c === Characters::ZWNJ => [self::ZWNJ, self::LAST],
            $c === Characters::ZWJ => [self::ZWJ, self::LAST],
            $c === 0x09BF, $c === 0x09C7, $c === 0x09C8 => [self::MATRA, self::BEFORE_BASE_MATRA],
            $in(0x09C1, 0x09C4, 0x09E2, 0x09E3) => [self::MATRA, self::AFTER_BELOW],
            $c === 0x09BE, $c === 0x09C0, $c === 0x09CB, $c === 0x09CC, $c === 0x09D7 => [self::MATRA, self::AFTER_POST],
            $in(0x0981, 0x0983, 0x09FE, 0x09FE) => [self::MODIFIER, self::MARKS],
            $in(0x0951, 0x0952, 0x1CD0, 0x1CD2, 0x1CD4, 0x1CE8, 0x1CED, 0x1CED, 0x1CF4, 0x1CF4, 0x1CF7, 0x1CF9) => [self::ACCENT, self::MARKS],
            $c === Characters::DOTTED_CIRCLE => [self::DOTTED_CIRCLE, self::BASE],
            $c === 0x09BD, $in(0x1CE9, 0x1CEC, 0x1CEE, 0x1CF1) => [self::SYMBOL, self::MARKS],
            $in(0x1CF5, 0x1CF6) => [self::PREFIXED, self::BASE],
            $c === 0x00B2, $c === 0x00B3 => [self::SUPERSCRIPT, self::MARKS],
            $c === 0x2D, $c === 0xA0, $c === 0xD7, $c === 0x0980, $c === 0x09FC, $c === 0x1CFA, $c === 0x2022,
            $in(0x30, 0x39, 0x09E6, 0x09EF, 0x2010, 0x2015, 0x25FB, 0x25FE) => [self::PLACEHOLDER, self::BASE],
            default => [self::OTHER, self::LAST],
        };
        // What is not in the list is not worth remembering, and could be a million characters.
        return $found[0] === self::OTHER ? $found : self::$known[$c] = $found;
    }
}
