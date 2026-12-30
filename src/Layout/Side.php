<?php

declare(strict_types=1);

namespace Papyrus\Layout;

/** The side a box floats to, or the floats that a box clears. */
enum Side
{
    case Left;
    case Right;
    case Both;

    public function holds(self $side): bool
    {
        return $this === self::Both || $this === $side;
    }
}
