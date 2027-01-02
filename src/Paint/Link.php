<?php

declare(strict_types=1);

namespace Papyrus\Paint;

/** A clickable area. The target is an absolute URL, or "#name" for a Destination. */
final readonly class Link implements Command
{
    public function __construct(public float $x, public float $y, public float $width, public float $height, public string $target)
    {
    }
}
