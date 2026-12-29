<?php

declare(strict_types=1);

namespace Papyrus\Import;

use Papyrus\Style\Color;

/** A watermark as asked for: of text, or of an image file. @internal */
final readonly class WatermarkSpec
{
    /** @param float|null $size Font size or image width in CSS pixels */
    public function __construct(
        public ?string $text,
        public ?string $image,
        public ?float $size,
        public float $angle,
        public float $opacity,
        public bool $behind,
        public ?PageRanges $pages,
        public ?Color $color = null,
        public string $family = 'sans-serif',
        public int $weight = 700,
    ) {
    }
}
