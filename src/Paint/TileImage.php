<?php

declare(strict_types=1);

namespace Papyrus\Paint;

/**
 * A grid of copies of an image, clipped to a rectangle. The first copy's top-left corner
 * is at ($x, $y).
 */
final readonly class TileImage implements Command
{
    public function __construct(
        public Image $image,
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
