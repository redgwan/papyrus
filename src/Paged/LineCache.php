<?php

declare(strict_types=1);

namespace Papyrus\Paged;

use Papyrus\Layout\Box;
use Papyrus\Layout\InlineLayout;
use Papyrus\Layout\InlinePosition;
use Papyrus\Layout\InlineText;
use Papyrus\Layout\Line;
use Papyrus\Layout\LineSteps;
use Papyrus\Style\ComputedStyle;

/**
 * Keeps the lines of the blocks used on the current and the previous page, so that a block
 * split over many pages is broken once, and memory does not grow with the page count.
 */
final class LineCache implements InlineLayout
{
    /** @var \WeakMap<Box, array{float, list<Line>}> */
    private \WeakMap $current;

    /** @var \WeakMap<Box, array{float, list<Line>}> */
    private \WeakMap $previous;

    /** @var \WeakMap<Box, InlineText> The same for text that goes beside floats, before it is broken */
    private \WeakMap $texts;

    /** @var \WeakMap<Box, InlineText> */
    private \WeakMap $previousTexts;

    public function __construct(private readonly InlineLayout $inline)
    {
        $this->current = new \WeakMap;
        $this->previous = new \WeakMap;
        $this->texts = new \WeakMap;
        $this->previousTexts = new \WeakMap;
    }

    public function nextPage(): void
    {
        $this->previous = $this->current;
        $this->current = new \WeakMap;
        $this->previousTexts = $this->texts;
        $this->texts = new \WeakMap;
    }

    public function strutHeight(ComputedStyle $style): float
    {
        return $this->inline->strutHeight($style);
    }

    public function lines(Box $block, float $width): array
    {
        $cached = $this->current[$block] ?? $this->previous[$block] ?? null;
        if ($cached === null || $cached[0] !== $width) {
            $cached = [$width, $this->inline->lines($block, $width)];
        }
        $this->current[$block] = $cached;

        return $cached[1];
    }

    public function text(Box $block, float $width): InlineText
    {
        $text = $this->texts[$block] ?? $this->previousTexts[$block] ?? null;
        if ($text === null || $text->width !== $width) {
            $text = $this->inline->text($block, $width);
        }

        return $this->texts[$block] = $text;
    }

    public function steps(InlineText $text, ?InlinePosition $from = null): LineSteps
    {
        return $this->inline->steps($text, $from);
    }

    public function widths(Box $block, bool $breakWords): array
    {
        return $this->inline->widths($block, $breakWords);
    }
}
