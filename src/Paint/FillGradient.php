<?php

declare(strict_types=1);

namespace Papyrus\Paint;

/**
 * A grid of tiles filled with a gradient, clipped to a rectangle. The first tile's top-left
 * corner is at ($x, $y).
 */
final readonly class FillGradient implements Command
{
    public function __construct(
        public GradientFill $gradient,
        public float $x,
        public float $y,
        public float $width,
        public float $height,
        public int $columns,
        public int $rows,
        public float $clipX,
        public float $clipY,
        public float $clipWidth,
        public float $clipHeight,
    ) {
    }
}
