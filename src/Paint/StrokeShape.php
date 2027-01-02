<?php

declare(strict_types=1);

namespace Papyrus\Paint;

use Papyrus\Style\Color;

final readonly class StrokeShape implements Command
{
    /** @param list<float> $dash Alternating dash and gap lengths; empty for a solid line */
    public function __construct(
        public RoundedRect $shape,
        public float $width,
        public Color $color,
        public array $dash = [],
        public bool $roundCaps = false,
    ) {
    }
}
