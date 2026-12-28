<?php

declare(strict_types=1);

namespace Papyrus\Css;

/** What media queries are evaluated against. Sizes are in CSS px and default to A4. */
final readonly class MediaContext
{
    public function __construct(
        public float $width = 210 * 96 / 25.4,
        public float $height = 297 * 96 / 25.4,
    ) {
    }
}
