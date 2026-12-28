<?php

declare(strict_types=1);

namespace Papyrus\Css;

/** What relative units resolve against. The viewport is the page content box. All in px. */
final readonly class ValueContext
{
    public function __construct(
        public float $fontSize = 16.0,
        public float $rootFontSize = 16.0,
        public float $viewportWidth = 0.0,
        public float $viewportHeight = 0.0,
    ) {
    }
}
