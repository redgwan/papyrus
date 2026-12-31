<?php

declare(strict_types=1);

namespace Papyrus\Layout;

use Papyrus\Budget;

/** Decides how many lines of a block stand on a page. */
final class LinePlacement
{
    /** Absorbs rounding, so content that fits exactly is not pushed to the next page. */
    private const float EPSILON = 0.01;

    /**
     * @param  list<Line>  $lines  All lines of the block
     * @return float The y at which the lines on this page end
     */
    public static function place(Fragment $fragment, array $lines, Constraints $constraints, float $top, ?BreakToken $token): float
    {
        $box = $fragment->box;
        $atPageTop = $constraints->atPageTop;
        $start = $token->child ?? 0;
        $total = count($lines);
        $reserve = $constraints->reserve;
        if ($atPageTop && $total > 0 && $top + $lines[$total - 1]->height + $reserve > $constraints->available) {
            // Not even the last line alone leaves enough room, so the edges are split instead.
            $reserve = 0.0;
        }
        $y = $top;
        $end = $start;
        while ($end < $total) {
            $needed = $lines[$end]->height + ($end === $total - 1 ? $reserve : 0.0);
            if ($y + $needed > $constraints->available + self::EPSILON) {
                break;
            }
            $y += $lines[$end]->height;
            $end++;
        }
        if ($end < $total) {
            $wanted = $end;
            $remaining = $total - $end;
            if ($remaining < $box->style->widows) {
                $wanted = max($start, $total - $box->style->widows);
            }
            if ($start === 0 && $wanted < min($box->style->orphans, $total)) {
                $wanted = 0;
            }
            if ($box->style->breakInside === 'avoid' && $start === 0) {
                $wanted = 0;
            }
            if ($wanted <= $start) {
                if (! $atPageTop) {
                    $fragment->defer();

                    return $top;
                }
                // Orphans, widows and "avoid" give way when a whole page is not enough.
                $wanted = max($end, $start + 1);
            }
            $end = $wanted;
        }
        $y = $top;
        Budget::needItems($end - $start);
        for ($i = $start; $i < $end; $i++) {
            $line = clone $lines[$i];
            $line->y = $y - $top;
            $fragment->lines[] = $line;
            $y += $line->height;
        }
        if ($end < $total) {
            $fragment->breakToken = new BreakToken($end);
        }

        return $y;
    }
}
