<?php

declare(strict_types=1);

namespace Papyrus\Text\Shaping;

/**
 * How Arabic letters join, from ArabicShaping.txt: L, R, D (both sides), T (transparent) or U.
 *
 * @internal
 */
final class ArabicJoining
{
    public static function type(int $code): string
    {
        // Nothing below joins, and nearly all other characters are far above.
        if ($code < 0x0300) {
            return $code === 0xAD ? 'T' : 'U';
        }
        $low = 0;
        $high = count(RtlTables::JOINING) - 1;
        while ($low <= $high) {
            $middle = ($low + $high) >> 1;
            [$first, $last, $type] = RtlTables::JOINING[$middle];
            if ($code < $first) {
                $high = $middle - 1;
            } elseif ($code > $last) {
                $low = $middle + 1;
            } else {
                return $type;
            }
        }

        return 'U';
    }

    /** Whether the text ends in a letter that joins to what follows it */
    public static function joinsForward(string $text): bool
    {
        for ($i = mb_strlen($tail = mb_substr($text, -32, null, 'UTF-8'), 'UTF-8') - 1; $i >= 0; $i--) {
            $type = self::type(mb_ord(mb_substr($tail, $i, 1, 'UTF-8'), 'UTF-8'));
            if ($type !== 'T') {
                return $type === 'D' || $type === 'L';
            }
        }

        return false;
    }

    /** Whether the text starts with a letter that joins to what precedes it */
    public static function joinsBackward(string $text): bool
    {
        foreach (mb_str_split(mb_substr($text, 0, 32, 'UTF-8'), 1, 'UTF-8') as $char) {
            $type = self::type(mb_ord($char, 'UTF-8'));
            if ($type !== 'T') {
                return $type === 'D' || $type === 'R';
            }
        }

        return false;
    }
}
