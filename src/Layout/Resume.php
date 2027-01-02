<?php

declare(strict_types=1);

namespace Papyrus\Layout;

/** What a break token says about floats. */
final readonly class Resume
{
    /**
     * @param  InlinePosition|null  $position  Where a paragraph beside floats goes on; line numbers mean
     *                                         nothing there. Lines are counted from here.
     * @param  float|null  $width  Width of the container as the child to resume saw it, when a float took some of it
     * @param  list<OpenFloat>  $floats  On the box of a formatting context: floats to be placed or continued
     * @param  bool  $isDone  Only floats are left
     */
    public function __construct(
        public ?InlinePosition $position = null,
        public ?float $width = null,
        public array $floats = [],
        public bool $isDone = false,
    ) {
    }

    /** @param list<OpenFloat> $floats */
    public function withFloats(array $floats): self
    {
        return new self($this->position, $this->width, $floats, $this->isDone);
    }
}
