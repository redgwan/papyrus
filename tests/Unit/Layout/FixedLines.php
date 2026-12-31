<?php

declare(strict_types=1);

namespace Papyrus\Tests\Unit\Layout;

use Papyrus\Layout\Box;
use Papyrus\Layout\InlineLayout;
use Papyrus\Layout\InlinePosition;
use Papyrus\Layout\InlineText;
use Papyrus\Layout\Line;
use Papyrus\Layout\LineItem;
use Papyrus\Layout\LineSteps;
use Papyrus\Style\ComputedStyle;

/** Turns text such as "a b c" into one 10px line per word. */
final class FixedLines implements InlineLayout
{
    public function strutHeight(ComputedStyle $style): float
    {
        return 10.0;
    }

    public function lines(Box $block, float $width): array
    {
        $words = array_filter(explode(' ', $block->children[0]->text), static fn (string $w): bool => $w !== '');

        return array_map(
            static fn (string $word): Line => new Line([new LineItem($block, 0, $width, text: $word)], [], 10.0, 8.0),
            array_values($words),
        );
    }

    public function text(Box $block, float $width): InlineText
    {
        throw new \LogicException('Not for documents with floats.');
    }

    public function steps(InlineText $text, ?InlinePosition $from = null): LineSteps
    {
        throw new \LogicException('Not for documents with floats.');
    }

    /** Every character is 10px wide. */
    public function widths(Box $block, bool $breakWords): array
    {
        $words = array_filter(explode(' ', $block->children[0]->text), static fn (string $w): bool => $w !== '');
        $longest = $words === [] ? 0 : max(array_map(strlen(...), $words));

        return [10.0 * ($breakWords ? min(1, $longest) : $longest), 10.0 * strlen(implode(' ', $words))];
    }
}
