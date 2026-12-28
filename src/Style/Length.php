<?php

declare(strict_types=1);

namespace Papyrus\Style;

/** A computed length: CSS pixels plus a percentage of a base known only at layout time. */
final readonly class Length
{
    public function __construct(public float $px, public float $percent = 0.0)
    {
    }

    public function resolve(float $base): float
    {
        return $this->px + $this->percent * $base / 100;
    }
}
