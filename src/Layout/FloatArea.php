<?php

declare(strict_types=1);

namespace Papyrus\Layout;

use Papyrus\Budget;
use Papyrus\Style\Side;

/**
 * The floats of one formatting context on one page (CSS 2.2, 9.5.1). The origin is the top left
 * corner of the context's box on this page.
 */
final class FloatArea
{
    /** Absorbs rounding, so that a line at the very end of a float is not beside it. */
    private const float EPSILON = 0.01;

    /** The top of the last float. No later one may be higher. */
    public float $top = -INF;

    private readonly FloatEdge $left;

    private readonly FloatEdge $right;

    public function __construct()
    {
        $this->left = new FloatEdge;
        $this->right = new FloatEdge;
    }

    /**
     * The first place for a float of this outer width. Its height does not matter: below the last
     * float's top, room can only grow.
     *
     * @param  float  $y  The highest place allowed
     * @param  float  $left  Left edge of the float's container
     */
    public function find(float $y, float $width, float $left, float $right): Band
    {
        $band = $this->band(max($y, $this->top), 0.0, $left, $right);
        while ($band->isNarrow && $width > $band->right - $band->left + self::EPSILON) {
            Budget::check();
            $band = $this->band($band->next, 0.0, $left, $right);
        }

        return $band;
    }

    /** The narrowest room in a container over some height, from $y on. */
    public function band(float $y, float $height, float $left, float $right): Band
    {
        $from = $y + self::EPSILON;
        $to = max($from, $y + $height - self::EPSILON);
        [$fromLeft, $leftEnd] = $this->left->over($from, $to, $this->top);
        [$fromRight, $rightEnd] = $this->right->over($from, $to, $this->top);

        return new Band(
            $y,
            max($left, $fromLeft),
            min($right, -$fromRight),
            min($leftEnd, $rightEnd),
            $fromLeft > $left + self::EPSILON || -$fromRight < $right - self::EPSILON,
        );
    }

    /** Records a float at a place that find() gave. Sizes are those of its margin box. */
    public function occupy(Side $side, float $x, float $y, float $width, float $height): void
    {
        $this->left->close($this->top, $y);
        $this->right->close($this->top, $y);
        $this->top = max($this->top, $y);
        $bottom = $y + max(0.0, $height);
        if ($side === Side::Left) {
            $this->left->add($y, $bottom, $x + max(0.0, $width));
        } else {
            $this->right->add($y, $bottom, -$x);
        }
    }

    /** The bottom of the lowest float that a box with this value of clear must be below. */
    public function bottom(Side $clear): float
    {
        return max(
            $clear->holds(Side::Left) ? $this->left->bottom : -INF,
            $clear->holds(Side::Right) ? $this->right->bottom : -INF,
        );
    }
}
