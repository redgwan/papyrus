<?php

declare(strict_types=1);

namespace Papyrus\Paint;

use Papyrus\Style\Color;

final readonly class FillPolygon implements Command
{
    /** @param non-empty-list<array{float, float}> $points */
    public function __construct(public array $points, public Color $color)
    {
    }
}
