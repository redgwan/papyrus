<?php

declare(strict_types=1);

namespace Papyrus\Paint;

/**
 * What follows, up to the matching EndGroup, is composited on its own and then painted
 * with this opacity and blend mode as one object.
 */
final readonly class BeginGroup implements Command
{
    /** @param string $blendMode A keyword of mix-blend-mode */
    public function __construct(public float $opacity, public string $blendMode = 'normal')
    {
    }
}
