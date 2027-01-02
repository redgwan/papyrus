<?php

declare(strict_types=1);

namespace Papyrus\Tests\Unit\Layout;

use Papyrus\Layout\Box;
use Papyrus\Layout\InlineLayout;
use Papyrus\Layout\InlinePosition;
use Papyrus\Layout\InlineText;
use Papyrus\Layout\LineBuilder;
use Papyrus\Layout\LineSteps;
use Papyrus\Style\ComputedStyle;

/** Counts how often text is laid out and measured. */
final class CountingLines implements InlineLayout
{
    public int $laidOut = 0;

    public int $measured = 0;

    private readonly LineBuilder $lines;

    public function __construct()
    {
        $this->lines = new LineBuilder(new FakeFonts);
    }

    public function lines(Box $block, float $width): array
    {
        $this->laidOut++;

        return $this->lines->lines($block, $width);
    }

    public function widths(Box $block, bool $breakWords): array
    {
        $this->measured++;

        return $this->lines->widths($block, $breakWords);
    }

    public function text(Box $block, float $width): InlineText
    {
        $this->laidOut++;

        return $this->lines->text($block, $width);
    }

    public function steps(InlineText $text, ?InlinePosition $from = null): LineSteps
    {
        return $this->lines->steps($text, $from);
    }

    public function strutHeight(ComputedStyle $style): float
    {
        return $this->lines->strutHeight($style);
    }
}
