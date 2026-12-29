<?php

declare(strict_types=1);

namespace Papyrus\Layout;

use Papyrus\Style\ComputedStyle;

interface InlineLayout
{
    /**
     * Breaks a block's inline content into lines. The result does not depend on pages:
     * the block decides which lines go where.
     *
     * @return list<Line> Empty when the block has no visible inline content
     */
    public function lines(Box $block, float $width): array;

    /** The height of a line that has nothing but the strut of this style. */
    public function strutHeight(ComputedStyle $style): float;
}
