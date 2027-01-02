<?php

declare(strict_types=1);

namespace Papyrus\Layout;

/** The border-box area an inline element covers on one line. y is relative to the line's top. */
final readonly class InlineBoxArea
{
    /** Whether the left and the right border and padding are on this part */
    public bool $leftEdge;

    public bool $rightEdge;

    /**
     * @param  bool  $isFirst  Whether this is where the element starts
     * @param  bool  $split  Whether the line holds other parts of the element, in other places
     */
    public function __construct(
        public Box $box,
        public float $x,
        public float $y,
        public float $width,
        public float $height,
        public bool $isFirst,
        public bool $isLast,
        ?bool $leftEdge = null,
        ?bool $rightEdge = null,
        public bool $split = false,
    ) {
        $this->leftEdge = $leftEdge ?? $isFirst;
        $this->rightEdge = $rightEdge ?? $isLast;
    }
}
