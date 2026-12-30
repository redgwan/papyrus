<?php

declare(strict_types=1);

namespace Papyrus\Layout;

use Papyrus\Style\Side;

/** Floats met on a walk through boxes without a height, which have no place yet: how wide they are together. */
final class WaitingFloats
{
    public float $left = 0.0;

    public float $right = 0.0;

    private ?Side $sides = null;

    public function add(Side $side, float $width): void
    {
        if ($side === Side::Right) {
            $this->right += $width;
        } else {
            $this->left += $width;
        }
        $this->sides = $this->sides === null || $this->sides === $side ? $side : Side::Both;
    }

    public function isEmpty(): bool
    {
        return $this->sides === null;
    }

    /** Whether one of them stands on a side that is to be cleared. */
    public function areOn(Side $clear): bool
    {
        return $this->sides !== null && ($this->sides === Side::Both || $clear->holds($this->sides));
    }
}
