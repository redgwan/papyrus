<?php

declare(strict_types=1);

namespace Papyrus\Tests\Visual;

/** One rasterised page, reduced to what the comparison needs. */
final readonly class Page
{
    /**
     * @param  string  $rgb  three bytes per pixel, row by row
     * @param  array<int, int>  $colours  0xRRGGBB => samples found inside an area of exactly that colour
     */
    public function __construct(
        public int $width,
        public int $height,
        public string $rgb,
        public array $colours = [],
    ) {}
}
