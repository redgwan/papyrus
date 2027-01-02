<?php

declare(strict_types=1);

namespace Papyrus\Layout;

/** The room for one line. This one has no floats beside it, and passes over those in the text. */
class LineRoom
{
    /** @param float $left From the left edge of the block's content box */
    public function __construct(public float $width, public float $left = 0.0)
    {
    }

    /** Whether there is more room further down. */
    public function isNarrow(): bool
    {
        return false;
    }

    /**
     * A float stands in the text here. It may take some of this line's room.
     *
     * @param  float  $taken  Width of the content before it on this line, without the spaces at its end
     * @param  bool  $hasContent  Whether there is any
     */
    public function float(Box $float, float $taken, bool $hasContent): void
    {
    }
}
