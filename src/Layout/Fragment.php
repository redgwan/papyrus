<?php

declare(strict_types=1);

namespace Papyrus\Layout;

/** The part of a box placed on one page. x and y are relative to the parent fragment's border box. */
final class Fragment
{
    /** @var list<Fragment> */
    public array $children = [];

    /** @var list<Line> */
    public array $lines = [];

    /**
     * Floats whose place in the text is in this box, painted over the backgrounds of all blocks and
     * under the text. The box need not contain them.
     *
     * @var list<Fragment>
     */
    public array $floats = [];

    /** How far a list item's marker moves away from its side, for floats that were there before the item */
    public float $intrusion = 0.0;

    /** Set when the box continues on the next page */
    public ?BreakToken $breakToken = null;

    /** Nothing fitted: the whole box must move to the next page and this fragment is discarded */
    public bool $moveToNextPage = false;

    /** Draws the top or bottom edge although the box began earlier or goes on: a repeated header or footer closes it */
    public bool $topEdge = false;

    public bool $bottomEdge = false;

    /** Shown before on another page, so links and bookmarks do not lead here */
    public bool $repeated = false;

    /** Whether a list item's number or bullet belongs here; null means on its first fragment */
    public ?bool $hasMarker = null;

    public function __construct(
        public readonly Box $box,
        public float $x = 0.0,
        public float $y = 0.0,
        public float $width = 0.0,
        public float $height = 0.0,
        public bool $isFirst = true,
        public bool $isLast = true,
    ) {
    }

    /** Nothing of the box stays on this page. */
    public function defer(): self
    {
        $this->children = [];
        $this->lines = [];
        $this->floats = [];
        $this->breakToken = null;
        $this->moveToNextPage = true;

        return $this;
    }
}
