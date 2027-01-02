<?php

declare(strict_types=1);

namespace Papyrus\Style;

/** An sRGB colour with components from 0 to 1. */
final readonly class Color
{
    public function __construct(public float $red, public float $green, public float $blue, public float $alpha = 1.0)
    {
    }
}
