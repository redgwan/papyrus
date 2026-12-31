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

    /** The block's inline content, prepared for steps(). */
    public function text(Box $block, float $width): InlineText;

    /** Breaks one line at a time, each at a width of its own. At one width the lines are those of lines(). */
    public function steps(InlineText $text, ?InlinePosition $from = null): LineSteps;

    /**
     * The narrowest and the widest the block's inline content can be: broken wherever it may
     * break, and only where it must.
     *
     * @param  bool  $breakWords  Count words that overflow-wrap or word-break lets lines break
     * @return array{float, float}
     */
    public function widths(Box $block, bool $breakWords): array;

    /** The height of a line that has nothing but the strut of this style. */
    public function strutHeight(ComputedStyle $style): float;
}
