<?php

declare(strict_types=1);

namespace Papyrus\Layout;

use Papyrus\Budget;
use Papyrus\Diagnostics\Warnings;
use Papyrus\Style\ComputedStyle;
use Papyrus\Style\Length;

/**
 * Sizes and lays out inline-blocks, each as one block that no page breaks. What it made is kept
 * for the current and the previous page, like the lines that hold it.
 */
final class Atomics
{
    /** @var \WeakMap<Box, array{float, Fragment, float|null}> By box: container width, fragment and baseline */
    private \WeakMap $current;

    /** @var \WeakMap<Box, array{float, Fragment, float|null}> */
    private \WeakMap $previous;

    /** @var \WeakMap<Box, Box> Blocks as they are laid out, decided where they begin */
    private \WeakMap $unfolded;

    public function __construct(private readonly InlineLayout $inline, private readonly TableModels $models, private readonly Warnings $warnings = new Warnings)
    {
        $this->unfolded = new \WeakMap;
        $this->current = new \WeakMap;
        $this->previous = new \WeakMap;
    }

    public function nextPage(): void
    {
        $this->previous = $this->current;
        $this->current = new \WeakMap;
    }

    /**
     * A block whose inline-block is higher than a page, which a line cannot hold, with that box as
     * an ordinary block between the lines before and after it. Any other block is returned as it is.
     *
     * @param  float  $width  Of the block's content
     * @param  float  $page  Height of the page area
     */
    public function unfold(Box $block, float $width, float $page): Box
    {
        return $this->unfolded[$block] ??= $this->apart($block, $width, $page);
    }

    private function apart(Box $block, float $width, float $page): Box
    {
        $children = $run = [];
        $around = null;
        foreach ($block->children as $child) {
            $inner = $child->kind === BoxKind::Atomic ? $child->children[0] ?? null : null;
            if ($inner === null || $inner->notes?->around === null) {
                if ($child->kind === BoxKind::Inline) {
                    $this->nested($child, $width, $page);
                }
                $run[] = $child;

                continue;
            }
            if ($this->fits($inner, $width, $page)) {
                $run[] = $child;

                continue;
            }
            $this->warnings->add('An inline-block that is higher than a page was laid out as a block');
            $first = $around === null;
            $around = $inner->notes->around;
            if ($run !== []) {
                $children[] = $this->anonymous($block, $run, $around, $first);
                $run = [];
            }
            $children[] = $inner;
        }
        if ($around === null) {
            return $block;
        }
        if ($run !== []) {
            $children[] = $this->anonymous($block, $run, $around, false);
        }
        $copy = $block->withStyle($block->style);
        $copy->children = $children;

        return $copy;
    }

    private function fits(Box $inner, float $width, float $page): bool
    {
        $style = $inner->style;
        $margins = ($style->marginTop?->resolve($width) ?? 0.0) + ($style->marginBottom?->resolve($width) ?? 0.0);

        return $this->layout($inner, $width)[0]->height + $margins <= $page + 0.01;
    }

    /** An inline element cannot be taken apart, so what is too high in one is only reported. */
    private function nested(Box $element, float $width, float $page): void
    {
        foreach ($element->children as $child) {
            Budget::check();
            $inner = $child->kind === BoxKind::Atomic ? $child->children[0] ?? null : null;
            if ($inner !== null && ! $this->fits($inner, $width, $page)) {
                $this->warnings->add('An inline-block that is higher than a page, inside an inline element, runs off the page');
            } elseif ($child->kind === BoxKind::Inline) {
                $this->nested($child, $width, $page);
            }
        }
    }

    /**
     * @param  list<Box>  $run
     * @param  bool  $first  Whether it is the start of the block, which alone is indented
     */
    private function anonymous(Box $block, array $run, ComputedStyle $style, bool $first): Box
    {
        if (! $first && ($style->textIndent->px !== 0.0 || $style->textIndent->percent !== 0.0)) {
            $style = new ComputedStyle(...[...get_object_vars($style), 'textIndent' => new Length(0)]);
        }
        $box = new Box(BoxKind::Block, $style);
        $box->children = $run;
        $box->notes = new BoxNotes;
        $box->notes->positions = true;
        // Floats among the lines stay seen.
        $box->notes->floats = $block->notes->floats ?? false;

        return $box;
    }

    /** @return array{float, float} The narrowest and widest margin box */
    public function widths(Box $box): array
    {
        return $this->models->floatWidths($box, false);
    }

    /**
     * @param  float  $container  Width of the containing block
     * @return array{Fragment, float|null} The box, and how far its baseline is below its top, if it has one
     */
    public function layout(Box $box, float $container): array
    {
        $cached = $this->current[$box] ?? $this->previous[$box] ?? null;
        if ($cached === null || $cached[0] !== $container) {
            Budget::check();
            $style = $box->style;
            $width = $style->width === null ? $this->models->shrinkToFit($box, $container) : BoxSizes::borderBoxWidth($style, $container);
            $layout = new BlockLayout($this->inline, null, $this->models);
            $fragment = $layout->layoutIndependent($box, $width, new Constraints($container, TableLayout::ENDLESS, true), null);
            // With overflow other than visible, the bottom margin edge is the baseline.
            $baseline = $style->placement?->isContext ? null
                : self::baseline($fragment, $container, ! ($box->notes->isInlineTable ?? false));
            $cached = [$container, $fragment, $baseline];
        }
        $this->current[$box] = $cached;

        return [$cached[1], $cached[2]];
    }

    /** The baseline of the first or last line in the flow of a box, from the top of its border box. */
    private static function baseline(Fragment $fragment, float $container, bool $last): ?float
    {
        Budget::check();
        $style = $fragment->box->style;
        if ($fragment->lines !== []) {
            $line = $fragment->lines[$last ? count($fragment->lines) - 1 : 0];

            return $style->borderTopWidth + $style->paddingTop->resolve($container) + $line->y + $line->baseline;
        }
        $width = BoxSizes::contentWidthFor($style, $container);
        if (! $last && $style->display === 'table') {
            return self::rowBaseline($fragment, $width);
        }
        $count = count($fragment->children);
        for ($i = 0; $i < $count; $i++) {
            $child = $fragment->children[$last ? $count - 1 - $i : $i];
            $found = self::baseline($child, $width, $last);
            if ($found !== null) {
                return $child->y + $found;
            }
        }

        return null;
    }

    /**
     * The baseline of the first row of a table (CSS 2.2, 17.5.3): that of a cell aligned to it,
     * or else the bottom of the content of the lowest cell.
     */
    private static function rowBaseline(Fragment $table, float $width): ?float
    {
        $cells = self::cells($table, 0.0);
        if ($cells === []) {
            return null;
        }
        $top = min(array_column($cells, 1));
        $row = array_filter($cells, static fn (array $cell): bool => $cell[1] - $top < 0.01);
        if ($row === []) {
            return null;
        }
        // Cells that span further rows are higher than the others.
        $height = min(array_map(static fn (array $cell): float => $cell[0]->height, $row));
        $bottom = null;
        foreach ($row as [$cell, $y]) {
            Budget::check();
            $style = $cell->box->style;
            if ($style->verticalAlign === 'baseline' && ($found = self::baseline($cell, $width, false)) !== null) {
                return $y + $found;
            }
            if ($cell->height - $height < 0.01) {
                $bottom = max($bottom ?? 0.0, $y + $cell->height - $style->borderBottomWidth - $style->paddingBottom->resolve($width));
            }
        }

        return $bottom;
    }

    /** @return list<array{Fragment, float}> The cells in a table's fragment, each with its distance from the top */
    private static function cells(Fragment $fragment, float $top): array
    {
        $cells = [];
        foreach ($fragment->children as $child) {
            if ($child->box->style->display === 'table-cell') {
                $cells[] = [$child, $top + $child->y];
            } else {
                foreach (self::cells($child, $top + $child->y) as $cell) {
                    $cells[] = $cell;
                }
            }
        }

        return $cells;
    }
}
