<?php

declare(strict_types=1);

namespace Papyrus\Layout;

/** A set of adjoining vertical margins, collapsed as CSS 2.2 section 8.3.1 describes. */
final readonly class MarginStrut
{
    public function __construct(private float $positive = 0.0, private float $negative = 0.0)
    {
    }

    public static function of(float $margin): self
    {
        return new self(max(0.0, $margin), min(0.0, $margin));
    }

    public function with(self $other): self
    {
        return new self(max($this->positive, $other->positive), min($this->negative, $other->negative));
    }

    public function sum(): float
    {
        return $this->positive + $this->negative;
    }
}
