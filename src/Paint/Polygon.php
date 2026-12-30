<?php

declare(strict_types=1);

namespace Papyrus\Paint;

final readonly class Polygon implements Shape
{
    /** @param non-empty-list<array{float, float}> $points */
    public function __construct(public array $points)
    {
    }
}
