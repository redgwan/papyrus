<?php

declare(strict_types=1);

namespace Papyrus\Layout;

/** A cell that has begun and still has rows, content or height to come. */
final readonly class OpenCell
{
    /**
     * @param  Box  $box  The cell's box, with the borders it really has
     * @param  BreakToken|null  $token  Where its content goes on; null when nothing was placed yet
     * @param  bool  $isDone  All its content has been placed
     * @param  float  $top  Its top edge on the current page
     */
    public function __construct(
        public TableCell $cell,
        public Box $box,
        public ?BreakToken $token = null,
        public bool $isDone = false,
        public float $top = 0.0,
    ) {
    }

    public function isFresh(): bool
    {
        return $this->token === null && ! $this->isDone;
    }

    public function at(float $top): self
    {
        return new self($this->cell, $this->box, $this->token, $this->isDone, $top);
    }
}
