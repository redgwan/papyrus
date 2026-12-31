<?php

declare(strict_types=1);

namespace Papyrus\Text;

/**
 * Where the first letter of a text is, as ::first-letter and CSS Pseudo-Elements 4 count it: one
 * typographic letter unit, never a code point, with the punctuation before and after it.
 */
final class FirstLetter
{
    /** Bytes looked at: far more than any first letter takes */
    public const int WINDOW = 1024;

    /** A longer run of punctuation is not a first letter */
    private const int MAX_UNITS = 64;

    /** Spaces that may stand between a letter and the punctuation after it: not those between words */
    private const string SPACE = '/^[\x{1680}\x{2000}-\x{200A}\x{202F}\x{205F}]/u';

    /** Before the letter any space may, as in browsers: "« Oui »". Not the ideographic one. */
    private const string SPACE_BEFORE = '/^(?!\x{3000})[\p{Zs}\t\r\n\f]/u';

    /** Spaces that stay with the letter they come before, the no-break ones among them */
    private const string LEADING = '/^\p{Zs}/u';

    /** Characters that show nothing and go with what follows */
    private const string UNSEEN = '/^[\p{Cc}\x{AD}\x{61C}\x{200B}\x{200E}\x{200F}\x{202A}-\x{202E}\x{2060}\x{2066}-\x{2069}\x{FEFF}]/u';

    /**
     * @param  bool  $preserved  White space is kept, so a line break before the letter means there is none
     * @return array{int, int, bool}|null Bytes where it starts and ends, and whether more text could make
     *                                    it longer; null when the text has no first letter. An end of -1
     *                                    means that no letter has been reached yet.
     */
    public static function find(string $text, bool $preserved, string $language = ''): ?array
    {
        $start = strspn($text, $preserved ? " \t" : " \t\r\n\f");
        $part = mb_strcut($text, $start, self::WINDOW, 'UTF-8');
        if (! mb_check_encoding($part, 'UTF-8')) {
            return null;
        }
        $units = Clusters::split($part);
        $isCut = strlen($text) - $start > strlen($part);
        $count = count($units);
        $at = $start;
        $i = 0;
        $punctuated = false;
        for (; $i < $count && $i < self::MAX_UNITS; $i++) {
            $unit = $units[$i];
            if (preg_match('/^\p{P}/u', $unit) === 1) {
                $punctuated = true;
            } elseif (preg_match(self::UNSEEN, $unit) !== 1 && preg_match($punctuated ? self::SPACE_BEFORE : self::LEADING, $unit) !== 1) {
                break;
            }
            if ($preserved && ($unit === "\n" || $unit === "\r" || $unit === "\r\n")) {
                return null;
            }
            $at += strlen($unit);
        }
        if ($i === $count) {
            return $isCut ? null : [$start, -1, true];
        }
        if ($i === self::MAX_UNITS || preg_match('/^[\p{L}\p{N}\p{S}]/u', $units[$i]) !== 1) {
            return null;
        }
        $letter = $units[$i++];
        // Units that Unicode takes apart, but a reader and the fonts do not.
        while ($i < $count && self::isOneWith($letter, $units[$i], $language)) {
            $letter .= $units[$i++];
        }
        $at += strlen($letter);
        $end = $at;
        for (; $i < $count && $i < self::MAX_UNITS; $i++) {
            $unit = $units[$i];
            $at += strlen($unit);
            if (preg_match('/^(?![\p{Ps}\p{Pd}])\p{P}/u', $unit) === 1) {
                $end = $at;
            } elseif (preg_match(self::SPACE, $unit) !== 1) {
                return [$start, $end, false];
            }
        }

        return [$start, $end, $i === $count && ! $isCut];
    }

    private static function isOneWith(string $letter, string $next, string $language): bool
    {
        // Lam and alef make one ligature, which Arabic writing does not take apart.
        if (preg_match('/^[\x{644}\x{6B5}-\x{6B8}]\p{M}*$/u', $letter) === 1
            && preg_match('/^[\x{622}\x{623}\x{625}\x{627}\x{671}-\x{673}\x{675}]/u', $next) === 1) {
            return true;
        }
        // A Sinhala conjunct is written with a joiner.
        if (str_ends_with($letter, "\u{DCA}\u{200D}") && preg_match('/^[\x{D9A}-\x{DC6}]/u', $next) === 1) {
            return true;
        }

        // Dutch writes "IJ" as one letter.
        return ($language === 'nl' || str_starts_with($language, 'nl-')) && ($letter === 'I' || $letter === 'i') && ($next === 'J' || $next === 'j');
    }
}
