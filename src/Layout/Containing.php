<?php

declare(strict_types=1);

namespace Papyrus\Layout;

/** A containing block on one page: its padding box in the coordinates of the page area. */
final readonly class Containing
{
    /**
     * @param  object|null  $key  Says which box it is on every page; null is the page area
     * @param  float  $height  Of the part on this page
     * @param  float  $before  Height of the parts on earlier pages
     * @param  bool  $ends  Whether no part follows
     * @param  float|null  $definite  The whole height, where the style sets it
     */
    public function __construct(
        public ?object $key,
        public float $x,
        public float $y,
        public float $width,
        public float $height,
        public float $before = 0.0,
        public bool $ends = true,
        public ?float $definite = null,
        public bool $rtl = false,
    ) {
    }

    /** The height of the whole block, when it is known by now */
    public function whole(): ?float
    {
        return $this->definite ?? ($this->ends ? $this->before + $this->height : null);
    }

    /** Where the whole block would begin, seen from this page */
    public function top(): float
    {
        return $this->y - $this->before;
    }
}
