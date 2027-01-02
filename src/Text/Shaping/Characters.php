<?php

declare(strict_types=1);

namespace Papyrus\Text\Shaping;

/**
 * The Unicode properties shaping needs.
 *
 * @internal
 */
final class Characters
{
    public const ZWNJ = 0x200C;

    public const ZWJ = 0x200D;

    public const DOTTED_CIRCLE = 0x25CC;

    public const MARK = 1;

    public const NON_SPACING = 2;

    /** Letters, marks and format characters: a word goes on after one */
    public const IN_WORD = 4;

    /** Invisible unless the font substitutes it */
    public const IGNORABLE = 8;

    public const SPACE = 16;

    /** Width of spaces the font may lack, as a fraction of the em; 0 keeps the width of the space glyph */
    private const SPACES = [
        0x00A0 => 0, 0x2000 => 1 / 2, 0x2001 => 1, 0x2002 => 1 / 2, 0x2003 => 1, 0x2004 => 1 / 3, 0x2005 => 1 / 4,
        0x2006 => 1 / 6, 0x2007 => 0, 0x2008 => 0, 0x2009 => 1 / 5, 0x200A => 1 / 16, 0x202F => 0, 0x205F => 4 / 18,
        0x3000 => 1,
    ];

    private const CACHE_MAX = 5000;

    /** @var array<int, int> */
    private static array $flags = [];

    public static function flags(int $character): int
    {
        if (isset(self::$flags[$character])) {
            return self::$flags[$character];
        }
        if (count(self::$flags) >= self::CACHE_MAX) {
            self::$flags = [];
        }
        $text = mb_chr($character, 'UTF-8');
        $flags = 0;
        // Two signs of Oriya are too new for some versions of PCRE.
        $isNew = $character === 0x0B53 || $character === 0x0B54;
        if ($isNew || preg_match('/^\p{M}/u', $text) === 1) {
            $flags |= self::MARK;
        }
        if ($isNew || preg_match('/^\p{Mn}/u', $text) === 1) {
            $flags |= self::NON_SPACING;
        }
        if (preg_match('/^[^\p{N}\p{P}\p{S}\p{Z}\p{Cc}]/u', $text) === 1) {
            $flags |= self::IN_WORD;
        }
        if (self::isIgnorable($character)) {
            $flags |= self::IGNORABLE;
        }
        if (isset(self::SPACES[$character])) {
            $flags |= self::SPACE;
        }

        return self::$flags[$character] = $flags;
    }

    /** The advance of a space drawn with the font's own space glyph. */
    public static function spaceWidth(int $character, int $width, int $unitsPerEm): int
    {
        $fraction = self::SPACES[$character] ?? 0;

        return $fraction === 0 ? $width : (int) round($fraction * $unitsPerEm);
    }

    private static function isIgnorable(int $character): bool
    {
        return match (true) {
            $character < 0x034F => $character === 0x00AD,
            $character < 0x200B => $character === 0x034F || $character === 0x061C || ($character >= 0x180B && $character <= 0x180F),
            $character <= 0x206F => $character <= 0x200F || ($character >= 0x202A && $character <= 0x202E) || $character >= 0x2060,
            $character <= 0xFFFF => ($character >= 0xFE00 && $character <= 0xFE0F) || $character === 0xFEFF || ($character >= 0xFFF0 && $character <= 0xFFF8),
            default => $character >= 0xE0000 && $character <= 0xE0FFF,
        };
    }
}
