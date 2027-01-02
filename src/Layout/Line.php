<?php

declare(strict_types=1);

namespace Papyrus\Layout;

/** A finished line. y is relative to the block's content box; item x to the line's left edge. */
final class Line
{
    public float $y = 0.0;

    /**
     * @param  list<LineItem>  $items  In visual order
     * @param  list<InlineBoxArea>  $boxes  Outer boxes first, for backgrounds, borders and links
     * @param  float  $baseline  Distance from the top of the line
     */
    public function __construct(
        public readonly array $items,
        public readonly array $boxes,
        public readonly float $height,
        public readonly float $baseline,
    ) {
    }
}
