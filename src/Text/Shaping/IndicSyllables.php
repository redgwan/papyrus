<?php

declare(strict_types=1);

namespace Papyrus\Text\Shaping;

/**
 * Divides text in an Indic script into syllables by the grammar of HarfBuzz's
 * hb-ot-shaper-indic-machine.rl. The classes of the characters are in IndicTable.
 *
 * @internal
 */
final class IndicSyllables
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

    /** A Gurmukhi vowel sign that may follow a bindi */
    public const LATE_MATRA = 'Q';

    /** A consonant sign that follows the others */
    public const MEDIAL = 'F';

    /** A Malayalam reph that is a character of its own */
    public const REPHA = 'P';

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

    public const AFTER_BASE = 5;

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
    private const TAIL = '(?>(?>[ZJ]?H(?>JN?)?)[CR]J?N{0,2})*+F?(?>HZ|[ZJ]?H(?>JN?)?|(?>[ZJ]*+(?>M|[SE]?Q)N?H?)*+)(?>[ZJ]?[SE][SE]?Z?)?A*+';

    private const REPH_BEFORE = '(?>RH|P)?';

    /** Tried in this order; the longest match wins and the first of equals */
    private const PATTERNS = [
        '~\G[PK]?[CR]J?N{0,2}'.self::TAIL.'~' => self::COMPLETE,
        '~\G'.self::REPH_BEFORE.'VN{0,2}'.self::TAIL.'~' => self::COMPLETE,
        '~\G'.self::REPH_BEFORE.'VN{0,2}J~' => self::COMPLETE,
        '~\G(?>[PK]?G|'.self::REPH_BEFORE.'D)N{0,2}'.self::TAIL.'~' => self::COMPLETE,
        '~\GYN?(?>[ZJ]?[SE][SE]?Z?)?A*+~' => self::NONE,
        '~\GE~' => self::NONE,
        '~\G'.self::REPH_BEFORE.'N{0,2}'.self::TAIL.'~' => self::BROKEN,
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
        $found = $c >= 0x0900 && $c < 0x0D80 ? substr(IndicTable::CHARACTERS, ($c - 0x0900) * 2, 2) : IndicTable::OTHERS[$c] ?? null;
        if ($found === null) {
            // Not worth remembering, and could be a million characters.
            return [self::OTHER, self::LAST];
        }

        return self::$known[$c] = [$found[0], (int) hexdec($found[1])];
    }
}
