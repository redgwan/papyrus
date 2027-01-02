<?php

declare(strict_types=1);

namespace Papyrus\Paint;

final readonly class DrawImage implements Command
{
    public function __construct(public float $x, public float $y, public float $width, public float $height, public Image $image)
    {
    }
}
