<?php

declare(strict_types=1);

namespace Papyrus\Layout;

/** The border-box area an inline element covers on one line. y is relative to the line's top. */
final readonly class InlineBoxArea
{
    public function __construct(
        public Box $box,
        public float $x,
        public float $y,
        public float $width,
        public float $height,
        public bool $isFirst,
        public bool $isLast,
    ) {
    }
}
