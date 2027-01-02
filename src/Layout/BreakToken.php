<?php

declare(strict_types=1);

namespace Papyrus\Layout;

/** Where a box stopped on one page, so layout can resume it on the next. Tables have their own kind. */
readonly class BreakToken
{
    /**
     * @param  int  $child  Index of the child box, or of the line, to resume at
     * @param  self|null  $inner  Token of that child when it was itself split; null starts it afresh
     * @param  float  $consumed  Border-box height already placed on earlier pages
     * @param  bool  $forced  The break came from break-before or break-after
     * @param  float|null  $remaining  Set once all content is placed: the height still to fill
     * @param  bool  $marker  No line has been placed yet, so the item's number or bullet is still to come
     * @param  Resume|null  $resume  What is needed beside floats
     */
    public function __construct(
        public int $child,
        public ?self $inner = null,
        public float $consumed = 0.0,
        public bool $forced = false,
        public ?float $remaining = null,
        public bool $marker = false,
        public ?Resume $resume = null,
    ) {
    }
}
