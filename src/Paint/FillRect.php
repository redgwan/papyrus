<?php

declare(strict_types=1);

namespace Papyrus\Paint;

use Papyrus\Style\Color;

final readonly class FillRect implements Command
{
    public function __construct(public float $x, public float $y, public float $width, public float $height, public Color $color)
    {
    }
}
