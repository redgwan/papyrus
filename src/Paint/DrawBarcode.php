<?php

declare(strict_types=1);

namespace Papyrus\Paint;

use Papyrus\Barcode\Symbol;
use Papyrus\Style\Color;

/** The dark modules of a code, whose grid starts at (x, y). */
final readonly class DrawBarcode implements Command
{
    public function __construct(
        public float $x,
        public float $y,
        public float $moduleWidth,
        public float $moduleHeight,
        public Symbol $symbol,
        public Color $color,
    ) {
    }
}
