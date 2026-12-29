<?php

declare(strict_types=1);

namespace Papyrus\Paint;

/**
 * What follows, up to the matching EndGroup, is composited on its own and then painted
 * with this opacity as one object.
 */
final readonly class BeginGroup implements Command
{
    public function __construct(public float $opacity)
    {
    }
}
