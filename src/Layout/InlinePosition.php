<?php

declare(strict_types=1);

namespace Papyrus\Layout;

/**
 * The start of a line in a block's inline content. Breaking can go on from here at any width,
 * which a line number does not allow.
 */
final readonly class InlinePosition
{
    /**
     * @param  int  $piece  Index of the piece that comes next
     * @param  int  $offset  Bytes of that piece on earlier lines
     * @param  int  $at  Where that is in InlineText::$marked
     * @param  list<Box>  $boxes  The block and the inline boxes open here
     * @param  string  $indicLetter  The last Indic letter before, whose font a danda takes
     * @param  int  $atoms  Parts of the word starting here that are on earlier lines: it was broken inside
     * @param  int  $floats  Floats of the block that are placed already, some perhaps from beyond this position
     * @param  bool  $isStart  No line has been placed before
     */
    public function __construct(
        public int $piece = 0,
        public int $offset = 0,
        public int $at = 0,
        public array $boxes = [],
        public string $indicLetter = '',
        public int $atoms = 0,
        public int $floats = 0,
        public bool $isStart = true,
    ) {
    }

    public function with(int $atoms, int $floats, bool $isStart): self
    {
        return new self($this->piece, $this->offset, $this->at, $this->boxes, $this->indicLetter, $atoms, $floats, $isStart);
    }
}
