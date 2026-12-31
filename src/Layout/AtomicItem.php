<?php

declare(strict_types=1);

namespace Papyrus\Layout;

/** An inline-block on a line. Its place and size are those of its border box. */
final readonly class AtomicItem extends LineItem
{
    public function __construct(Box $box, float $x, float $width, float $baselineShift, float $height, public Fragment $fragment)
    {
        parent::__construct($box, $x, $width, $baselineShift, height: $height);
    }
}
