<?php

declare(strict_types=1);

namespace Papyrus\Css;

use Papyrus\Diagnostics\Warnings;
use Papyrus\Style\Color;

/** What a property value needs to know about its element and parent to be computed. */
final class PropertyContext
{
    /** @param ValueContext $values holds the parent's font size while font-size itself is computed */
    public function __construct(
        public ValueContext $values,
        public Warnings $warnings,
        public float $parentFontSize = 16.0,
        public int $parentWeight = 400,
        public Color $currentColor = new Color(0, 0, 0),
        public float $lineHeight = 19.2,
    ) {
    }
}
