<?php

declare(strict_types=1);

namespace Papyrus\Barcode;

/** A code as dark runs on a grid of modules, quiet zone included. */
final readonly class Symbol
{
    /**
     * @param  list<array<int, int>>  $runs  x, y, width and height of each dark run, in modules
     * @param  bool  $square  The code keeps its shape: it is centred in the box and fitted to its smaller side
     * @param  float  $naturalWidth  CSS pixels, used when the CSS gives no width
     * @param  float  $naturalHeight  CSS pixels, used when the CSS gives no height
     * @param  int  $cells  Modules of the code without its quiet zone, which the limits count
     */
    public function __construct(
        public int $columns,
        public int $rows,
        public array $runs,
        public bool $square,
        public float $naturalWidth,
        public float $naturalHeight,
        public int $cells,
    ) {
    }
}
