<?php

declare(strict_types=1);

namespace Papyrus\Paint;

use Papyrus\Layout\Box;
use Papyrus\Style\Decoration;
use Papyrus\Text\Font;

/** The neighbouring items of one line that carry one decoration. */
final class DecorationStretch
{
    public float $to;

    /** Baseline shift and font of the least shifted text; null when only images carry it */
    public ?float $shift = null;

    public ?Font $font = null;

    public bool $visible = false;

    /**
     * @param  int  $last  Index of the last item so far
     * @param  Box  $box  The first item's box
     */
    public function __construct(public readonly Decoration $decoration, public readonly Box $box, public int $last, public float $from)
    {
        $this->to = $from;
    }
}
