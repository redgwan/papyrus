<?php

declare(strict_types=1);

namespace Papyrus\Layout;

use Papyrus\Text\Font;

/** A run of text in one font, or an image. */
final readonly class LineItem
{
    /**
     * @param  float  $baselineShift  How far the item sits above (+) the line's baseline
     * @param  float  $height  Image height; 0 for text
     */
    public function __construct(
        public Box $box,
        public float $x,
        public float $width,
        public float $baselineShift = 0.0,
        public string $text = '',
        public ?Font $font = null,
        public float $height = 0.0,
        public bool $rtl = false,
    ) {
    }
}
