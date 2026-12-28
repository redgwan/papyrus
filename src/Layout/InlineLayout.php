<?php

declare(strict_types=1);

namespace Papyrus\Layout;

interface InlineLayout
{
    /**
     * Breaks a block's inline content into lines. The result does not depend on pages:
     * the block decides which lines go where.
     *
     * @return list<Line> Empty when the block has no visible inline content
     */
    public function lines(Box $block, float $width): array;
}
