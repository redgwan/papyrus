<?php

declare(strict_types=1);

namespace Papyrus\Layout;

/** Where a box stands among the floats around it: its border box begins at ($x, $y) in their context. */
final readonly class FloatSpace
{
    public function __construct(public FloatContext $context, public float $x, public float $y)
    {
    }

    public function at(float $x, float $y): self
    {
        return new self($this->context, $this->x + $x, $this->y + $y);
    }
}
