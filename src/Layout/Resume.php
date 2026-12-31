<?php

declare(strict_types=1);

namespace Papyrus\Layout;

/** What a break token says beyond a place among children or lines: about floats, and about the width of the page. */
final readonly class Resume
{
    /**
     * @param  InlinePosition|null  $position  Where a paragraph beside floats goes on; line numbers mean
     *                                         nothing there. Lines are counted from here.
     * @param  float|null  $width  Width of the container as the child to resume saw it, when a float took some of it;
     *                             0 when it is to be found anew
     * @param  list<OpenFloat>  $floats  On the box of a formatting context: floats to be placed or continued
     * @param  bool  $isDone  Only floats are left
     * @param  float|null  $inside  Content width of the box when this was written. The next page may be
     *                              wider or narrower, and then line numbers, $width and the edges of $floats mean nothing
     */
    public function __construct(
        public ?InlinePosition $position = null,
        public ?float $width = null,
        public array $floats = [],
        public bool $isDone = false,
        public ?float $inside = null,
    ) {
    }

    /**
     * @param  list<OpenFloat>  $floats
     * @param  float|null  $inside  Content width that their edges are for, unless that is known
     */
    public function withFloats(array $floats, ?float $inside = null): self
    {
        $inside ??= $this->inside;

        return new self($this->position, $inside === $this->inside || $this->width === null ? $this->width : 0.0, $floats, $this->isDone, $inside);
    }

    /** Whether this was written at another width. */
    public function isFrom(float $width): bool
    {
        return $this->inside !== null && $this->inside !== $width;
    }
}
