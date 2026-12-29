<?php

declare(strict_types=1);

namespace Papyrus\Layout;

/** The border-box area an inline element covers on one line. y is relative to the line's top. */
final readonly class InlineBoxArea
{
    /** Whether the left and the right edge are those of the box, and not where it was cut */
    public bool $left;

    public bool $right;

    /**
     * @param  bool  $isFirst  Whether this is where the box starts, and $isLast where it ends
     * @param  ?bool  $left  Given when the line was reordered, which may put the start on the right
     * @param  bool  $reordered  Whether the box may have several areas on the line
     */
    public function __construct(
        public Box $box,
        public float $x,
        public float $y,
        public float $width,
        public float $height,
        public bool $isFirst,
        public bool $isLast,
        ?bool $left = null,
        ?bool $right = null,
        public bool $reordered = false,
    ) {
        $this->left = $left ?? $isFirst;
        $this->right = $right ?? $isLast;
    }
}
