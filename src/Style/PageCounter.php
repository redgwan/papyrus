<?php

declare(strict_types=1);

namespace Papyrus\Style;

/**
 * What an element or an @page rule does to the "page" counter. It is counted by the page, not
 * through the document as other counters are, so it is kept apart from them.
 *
 * @internal
 */
final class PageCounter
{
    /**
     * @return array{int|null, int|null, int|null}|null reset, increment and set; null when the style leaves it alone
     */
    public static function change(ComputedStyle $style): ?array
    {
        $reset = $increment = $set = null;
        // The last of several resets or sets wins, and increments add up, as for other counters.
        foreach ($style->counterReset as [$name, $value]) {
            $reset = $name === 'page' ? $value : $reset;
        }
        foreach ($style->counterIncrement as [$name, $value]) {
            $increment = $name === 'page' ? self::add($increment ?? 0, $value) : $increment;
        }
        foreach ($style->counterSet as [$name, $value]) {
            $set = $name === 'page' ? $value : $set;
        }

        return $reset === null && $increment === null && $set === null ? null : [$reset, $increment, $set];
    }

    /** Stops at the ends of the 32-bit range, like the other counters. */
    public static function add(int $value, int $step): int
    {
        return max(-2147483648, min(2147483647, $value + $step));
    }
}
