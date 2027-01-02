<?php

declare(strict_types=1);

namespace Papyrus\Layout;

/** The room between the floats at some height, in the coordinates of a FloatArea. */
final readonly class Band
{
    /**
     * @param  float  $y  Where the band begins
     * @param  float  $next  The first y below at which a float ends and gives more room; INF without one
     * @param  bool  $isNarrow  Whether a float reaches in
     */
    public function __construct(public float $y, public float $left, public float $right, public float $next, public bool $isNarrow)
    {
    }

    public function width(): float
    {
        return max(0.0, $this->right - $this->left);
    }
}
