<?php

declare(strict_types=1);

namespace Papyrus\Style;

/** A computed length: CSS pixels plus a percentage of a base known only at layout time. */
final readonly class Length
{
    /** Beyond this Css\Calc accepts no number. Nested percentages could otherwise grow until they are infinite. */
    private const float LARGEST = 1e12;

    public function __construct(public float $px, public float $percent = 0.0)
    {
    }

    public function resolve(float $base): float
    {
        if ($this->percent === 0.0) {
            return $this->px;
        }

        return max(-self::LARGEST, min(self::LARGEST, $this->px + $this->percent * $base / 100));
    }
}
