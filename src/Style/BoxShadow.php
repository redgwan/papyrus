<?php

declare(strict_types=1);

namespace Papyrus\Style;

/** One shadow of box-shadow, lengths in px. */
final readonly class BoxShadow
{
    public function __construct(
        public float $x,
        public float $y,
        public float $blur,
        public float $spread,
        public Color $color,
        public bool $inset = false,
    ) {
    }
}
