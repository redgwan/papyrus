<?php

declare(strict_types=1);

namespace Papyrus\Paint;

use Papyrus\Style\Color;
use Papyrus\Text\Font;

final readonly class DrawText implements Command
{
    /**
     * @param float $y Baseline position
     * @param bool $rtl Whether the text, which is in logical order, is shown from right to left
     */
    public function __construct(
        public float $x,
        public float $y,
        public string $text,
        public Font $font,
        public float $size,
        public Color $color,
        public float $letterSpacing = 0.0,
        public bool $rtl = false,
    ) {
    }
}
