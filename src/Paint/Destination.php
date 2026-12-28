<?php

declare(strict_types=1);

namespace Papyrus\Paint;

/** A named place that links can jump to. */
final readonly class Destination implements Command
{
    public function __construct(public string $name, public float $x, public float $y)
    {
    }
}
