<?php

declare(strict_types=1);

namespace Papyrus\Text;

/**
 * Where a line may wrap; white-space modes are up to the caller.
 *
 * Text without CJK characters follows a small set of rules: after spaces, hyphens and dashes, soft
 * hyphens and zero-width spaces, and around images. Next to a CJK character, UAX #14 decides
 * (UnicodeLineBreaker), and `line-break` and `word-break` adjust it.
 */
final class LineBreakOpportunities
{
    public const string MARK = "\x01";

    /** Han, kana, Hangul, Yi, and the punctuation and forms that go with them */
    private const array CJK = [
        [0x1100, 0x11FF], [0x2E80, 0xA4CF], [0xA960, 0xA97F], [0xAC00, 0xD7FF], [0xF900, 0xFAFF], [0xFE10, 0xFE6F],
        [0xFF00, 0xFFEF], [0x1AFF0, 0x1B16F], [0x1F200, 0x1F2FF], [0x20000, 0x3FFFD],
    ];

    private const string HAS_CJK = '/[\x{1100}-\x{11FF}\x{2E80}-\x{A4CF}\x{A960}-\x{A97F}\x{AC00}-\x{D7FF}\x{F900}-\x{FAFF}'
        .'\x{FE10}-\x{FE6F}\x{FF00}-\x{FFEF}\x{1AFF0}-\x{1B16F}\x{1F200}-\x{1F2FF}\x{20000}-\x{3FFFD}]/u';

    /** Characters after which the simple rules let a line end, besides spaces; images among them */
    private const string PLAIN_BOTH_SIDES = '\x{FFFC}';

    /**
     * Returns the text with MARK inserted wherever a line may break.
     * The text must be valid UTF-8 without the MARK byte.
     *
     * @param list<array{int, string, string}> $styles From which byte on `line-break` and `word-break` have
     *                                                 which value; before the first, auto and normal
     */
    public static function mark(string $text, array $styles = []): string
    {
        $glue = '\x20\n\x{00A0}\x{2060}';
        $pattern = '/(?<=\x20)(?![\x20\n])'
            .'|(?<=\x{200B})(?![\x20\n\x{200B}])'
            .'|(?<=[^\x20\n\x{00AD}]\x{00AD})(?![\x20\n])'
            .'|\p{L}\p{M}*[\-\x{2010}\x{2013}\x{2014}]+\K(?=\p{L})'
            .'|(?<!['.$glue.'\(\[{“‘])(?<=[\s\S])(?:(?<=['.self::PLAIN_BOTH_SIDES.'])|(?=['.self::PLAIN_BOTH_SIDES.']))'
            .'(?=[\s\S])(?!['.$glue.'\x{200B}\x{00AD}\p{M}\)\]},.:;!?%”’…‥])/u';
        $simple = preg_replace($pattern, self::MARK, $text) ?? $text;

        $anywhere = array_any($styles, static fn (array $style): bool => $style[1] === 'anywhere');
        if (!$anywhere && preg_match(self::HAS_CJK, $text) !== 1) {
            return $simple;
        }

        if (($styles[0][0] ?? 1) > 0) {
            array_unshift($styles, [0, 'auto', 'normal']);
        }

        return self::merge($text, $simple, $styles);
    }

    /**
     * The breaks of UAX #14 next to CJK characters and where the styles ask for more than the
     * simple rules give, and those of the simple rules elsewhere.
     *
     * @param list<array{int, string, string}> $styles
     */
    private static function merge(string $text, string $simple, array $styles): string
    {
        $result = '';
        $copied = 0;
        // The position in $simple of its next mark, and how many marks came before it
        $found = strpos($simple, self::MARK);
        $marks = 0;
        $style = 0;
        $free = false;
        foreach (UnicodeLineBreaker::boundaries($text, $styles) as $at => [$allowed, $left, $right]) {
            $plain = false;
            while ($found !== false && $found - $marks <= $at) {
                // A mark between two units, which UAX #14 does not break, stays unless CJK decides.
                if ($found - $marks === $at) {
                    $plain = true;
                } else {
                    $result .= substr($text, $copied, $found - $marks - $copied).self::MARK;
                    $copied = $found - $marks;
                }
                $found = strpos($simple, self::MARK, $found + 1);
                $marks++;
            }
            while (isset($styles[$style]) && $styles[$style][0] <= $at) {
                [, $strictness, $words] = $styles[$style++];
                $free = $strictness === 'anywhere' || $words === 'break-all';
            }
            if ($free || self::isCjk($left) || self::isCjk($right)) {
                $plain = $allowed && $text[$at] !== ' ' && $text[$at] !== "\n" && $text[$at - 1] !== "\n";
            }
            if ($plain) {
                $result .= substr($text, $copied, $at - $copied).self::MARK;
                $copied = $at;
            }
        }

        return $result.substr($text, $copied);
    }

    private static function isCjk(int $cp): bool
    {
        if ($cp < 0x1100) {
            return false;
        }
        foreach (self::CJK as [$first, $last]) {
            if ($cp <= $last) {
                return $cp >= $first;
            }
        }

        return false;
    }
}
