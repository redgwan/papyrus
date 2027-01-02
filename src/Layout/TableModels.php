<?php

declare(strict_types=1);

namespace Papyrus\Layout;

use Papyrus\Budget;
use Papyrus\Diagnostics\Warnings;
use Papyrus\Limits;
use Papyrus\Style\BorderStyle;
use Papyrus\Style\ComputedStyle;
use Papyrus\Style\Length;
use Papyrus\Style\Placement;
use Papyrus\Style\Side;

/**
 * What is worked out once per table and holds for all pages: its grid, its collapsed borders and
 * its widths. A nested table's measures are kept as well, so that deep nesting does not multiply
 * the work. The same goes for the widths of floats and of other boxes beside them.
 */
final class TableModels
{
    private const float EPSILON = 0.01;

    /** Rows times columns of all grids so far */
    private int $slots = 0;

    /** @var \WeakMap<Box, TableGrid> */
    private \WeakMap $grids;

    /** @var \WeakMap<Box, TableBorders> */
    private \WeakMap $borders;

    /** @var \WeakMap<Box, array<int, TableColumns>> without and with broken words */
    private \WeakMap $columns;

    /** @var \WeakMap<Box, array{float, TableShape}> */
    private \WeakMap $shapes;

    /** @var \WeakMap<ComputedStyle, array<string, ComputedStyle>> */
    private \WeakMap $bordered;

    /** @var \WeakMap<ComputedStyle, Box> */
    private \WeakMap $layers;

    /** @var \WeakMap<Box, array<string, Box>> Layers that move with a relative row or group */
    private \WeakMap $shifted;

    /** @var \WeakMap<Box, float> Heights of cells that did not fit where they were first tried */
    public \WeakMap $tall;

    /** @var \WeakMap<Box, array{TableShape, int, float}> By table: the least height of the row last asked for */
    public \WeakMap $least;

    /** @var \WeakMap<Box, array{TableShape, float}> By row group: the width and page height at which it is too high to repeat */
    public \WeakMap $unrepeatable;

    /** @var \WeakMap<Box, array{float, float}> By the block around a table: its width and the least width of its captions */
    private \WeakMap $captions;

    /** @var \WeakMap<Box, array<int, array{float, float}>> without and with broken words */
    private \WeakMap $outer;

    /** @var \WeakMap<Box, array{float, float}> By float: the width of its container and its own */
    private \WeakMap $fitted;

    public function __construct(
        private readonly InlineLayout $inline,
        private readonly Limits $limits = new Limits,
        private readonly ?Warnings $warnings = null,
    ) {
        $this->grids = new \WeakMap;
        $this->borders = new \WeakMap;
        $this->columns = new \WeakMap;
        $this->shapes = new \WeakMap;
        $this->bordered = new \WeakMap;
        $this->layers = new \WeakMap;
        $this->shifted = new \WeakMap;
        $this->tall = new \WeakMap;
        $this->least = new \WeakMap;
        $this->unrepeatable = new \WeakMap;
        $this->captions = new \WeakMap;
        $this->outer = new \WeakMap;
        $this->fitted = new \WeakMap;
    }

    public function grid(Box $table): TableGrid
    {
        $grid = $this->grids[$table] ?? null;
        if ($grid === null) {
            $grid = new TableGrid($table, $this->limits, $this->slots);
            $this->slots += $grid->slots;
            $this->grids[$table] = $grid;
        }

        return $grid;
    }

    /** Null unless the table's borders collapse. */
    public function borders(Box $table): ?TableBorders
    {
        if (! $table->style->borderCollapse) {
            return null;
        }

        return $this->borders[$table] ??= new TableBorders($this->grid($table), $table->style);
    }

    /** The cell as it is laid out: with the collapsed borders' inner halves, which the table paints. */
    public function cellBox(Box $table, TableCell $cell): Box
    {
        $borders = $this->borders($table);

        return $borders === null ? $cell->box : $cell->box->withStyle($this->withBorders($cell->box->style, $borders->around($cell)));
    }

    /** A box with nothing but the backgrounds of a row, row group or column; null when it has none. */
    /** @param list<Placement> $shifts How a relative row or group moves its background */
    public function layer(ComputedStyle $style, array $shifts = []): ?Box
    {
        if ($style->backgroundColor->alpha <= 0 && array_filter($style->backgroundImage) === []) {
            return null;
        }

        $layer = $this->layers[$style] ??= new Box(BoxKind::Block, new ComputedStyle(...[
            'display' => 'block',
            ...array_filter(
                get_object_vars($style),
                static fn (string $name): bool => str_starts_with($name, 'background') || $name === 'visible' || $name === 'color',
                ARRAY_FILTER_USE_KEY,
            ),
        ]));
        if ($shifts === []) {
            return $layer;
        }
        // One and the same for a row, so that the backgrounds of its cells can be joined.
        $key = implode(' ', array_map('spl_object_id', $shifts));
        $known = $this->shifted[$layer][$key] ?? null;
        if ($known === null) {
            $known = new Box(BoxKind::Block, $layer->style);
            $known->notes = new BoxNotes;
            $known->notes->shifts = $shifts;
            $this->shifted[$layer] = [...$this->shifted[$layer] ?? [], $key => $known];
        }

        return $known;
    }

    public function shape(Box $table, float $container): TableShape
    {
        $cached = $this->shapes[$table] ?? null;
        if ($cached === null || $cached[0] !== $container) {
            $cached = [$container, $this->findShape($table, $container)];
            $this->shapes[$table] = $cached;
        }

        return $cached[1];
    }

    /** The width that the captions around a table need at least, if the block around them has this width. */
    public function captionWidth(Box $wrapper, float $width): float
    {
        $cached = $this->captions[$wrapper] ?? null;
        if ($cached === null || $cached[0] !== $width) {
            $least = 0.0;
            foreach ($wrapper->children as $child) {
                if ($child->style->display === 'table-caption') {
                    $style = $child->style;
                    $edges = $style->borderLeftWidth + $style->borderRightWidth + $style->paddingLeft->resolve($width) + $style->paddingRight->resolve($width);
                    $least = max($least, $edges + $this->contentWidths($child, true)[0]);
                }
            }
            $cached = [$width, $least];
            $this->captions[$wrapper] = $cached;
        }

        return $cached[1];
    }

    /**
     * The narrowest and widest a block's content can be.
     *
     * @return array{float, float}
     */
    public function contentWidths(Box $box, bool $breakWords): array
    {
        Budget::check();
        if ($box->hasInlineChildren()) {
            $widths = $this->inline->widths($box, $breakWords);

            return $box->notes !== null && $box->notes->floats ? $this->withFloats($box, $widths, $breakWords) : $widths;
        }
        $min = $max = 0.0;
        foreach ($box->children as $child) {
            [$childMin, $childMax] = $this->outerWidths($child, $breakWords);
            $min = max($min, $childMin);
            // A caption must fit, but does not make its table wider.
            $max = max($max, $child->style->display === 'table-caption' ? $childMin : $childMax);
        }

        return [$min, $max];
    }

    /**
     * Floats stand side by side, and beside the text of their own paragraph.
     *
     * @param  array{float, float}  $text
     * @return array{float, float}
     */
    private function withFloats(Box $box, array $text, bool $breakWords): array
    {
        [$min, $max] = $text;
        $left = $right = 0.0;
        foreach (Floats::in($box) as $float) {
            [$floatMin, $floatMax] = $this->floatWidths($float, $breakWords);
            $clear = $float->style->placement?->clear;
            if ($clear !== null) {
                $left = $clear->holds(Side::Left) ? 0.0 : $left;
                $right = $clear->holds(Side::Right) ? 0.0 : $right;
            }
            if ($float->style->placement?->float === Side::Right) {
                $right += $floatMax;
            } else {
                $left += $floatMax;
            }
            $min = max($min, $floatMin);
            $max = max($max, $text[1] + $left + $right);
        }

        return [$min, $max];
    }

    /**
     * The narrowest and widest margin box of a float, or of another box that is as wide as its
     * content. Percentages count as auto.
     *
     * @return array{float, float}
     */
    public function floatWidths(Box $box, bool $breakWords): array
    {
        $known = $this->outer[$box] ?? [];
        if (! isset($known[(int) $breakWords])) {
            $known[(int) $breakWords] = $this->outerWidths($box, $breakWords);
            $this->outer[$box] = $known;
        }

        return $known[(int) $breakWords];
    }

    /**
     * The width of a float without a set one: that of its content, as far as there is room
     * (CSS 2.2, 10.3.5). Kept from page to page, as it is asked for wherever the float goes on.
     *
     * @return float Of the border box
     */
    public function shrinkToFit(Box $box, float $container): float
    {
        $known = $this->fitted[$box] ?? null;
        if ($known === null || $known[0] !== $container) {
            $style = $box->style;
            $edges = BoxSizes::horizontalEdges($style, $container);
            $available = $container - ($style->marginLeft?->resolve($container) ?? 0.0) - ($style->marginRight?->resolve($container) ?? 0.0);
            [$min, $max] = $this->contentWidths($box, false);
            if ($min + $edges > $available + self::EPSILON) {
                // As in tables, better to break words where the document allows it.
                $min = $this->contentWidths($box, true)[0];
            }
            $known = [$container, BoxSizes::within($style, min(max($min + $edges, $available), $max + $edges), $container)];
            $this->fitted[$box] = $known;
        }

        return $known[1];
    }

    /** @return array{float, float} */
    private function outerWidths(Box $box, bool $breakWords): array
    {
        $style = $box->style;
        $margins = ($style->marginLeft->px ?? 0.0) + ($style->marginRight->px ?? 0.0);
        if ($style->display === 'table') {
            [$min, $max] = $this->tableWidths($box, $breakWords);
        } else {
            $edges = self::edges($style);
            [$min, $max] = $this->limited($style, $edges, ...$this->contentWidths($box, $breakWords));
            if (self::isPixels($style->width)) {
                $min = $max = $this->limited($style, $edges, self::content($style, $style->width, $edges), self::content($style, $style->width, $edges))[0];
            }
            $min += $edges;
            $max += $edges;
        }

        return [max(0.0, $min + $margins), max(0.0, $max + $margins)];
    }

    /** @return array{float, float} */
    private function tableWidths(Box $table, bool $breakWords): array
    {
        $style = $table->style;
        [, $right, , $left] = $this->tableEdges($table);
        $extra = $left + $right + $this->gaps($table);
        if ($style->tableFixed && self::isPixels($style->width)) {
            $width = max($this->withinPixels($table, $this->specified($table, $style->width, 0.0)), $extra + self::pixels($this->firstRow($table)));

            return [$width, $width];
        }
        $columns = $this->columns($table, $breakWords);
        $min = $extra + $columns->narrowest();
        $max = $extra + $columns->preferred();
        // An endless width asks for all there is.
        $max = min($max, 1e6);
        if (self::isPixels($style->width)) {
            // Breaking words makes the content narrower, but never the table.
            $max = $this->withinPixels($table, $this->specified($table, $style->width, 0.0));
            $min = max($min, $max);
        } elseif ($style->maxWidth !== null || $style->minWidth->px > 0) {
            $min = max($min, $this->withinPixels($table, 0.0));
            $max = $this->withinPixels($table, $max);
        }

        return [$min, max($min, $max)];
    }

    /** What each column asks for in automatic layout. */
    private function columns(Box $table, bool $breakWords): TableColumns
    {
        $known = $this->columns[$table] ?? [];
        if (isset($known[(int) $breakWords])) {
            return $known[(int) $breakWords];
        }
        $grid = $this->grid($table);
        $borders = $this->borders($table);
        $columns = new TableColumns($grid->columns, $this->spacing($table->style)[0]);
        foreach ($grid->columnBoxes as $c => $boxes) {
            foreach ($boxes as $i => $box) {
                $style = $box?->style;
                if ($style === null || ($i === 1 && self::columnWidth($boxes[0]?->style) !== null)) {
                    continue;
                }
                $set = self::columnWidth($style);
                $isSet = self::isPixels($set);
                $width = $isSet ? $set->px : 0.0;
                $columns->add($c, max($style->minWidth->px, $width), $width, $set->percent ?? 0.0, $isSet, false);
            }
        }
        /** @var array<int, list<array{TableCell, float, float, float}>> $spans */
        $spans = [];
        foreach ($grid->cells as $cells) {
            foreach ($cells as $cell) {
                $style = $cell->box->style;
                $edges = $borders === null
                    ? self::edges($style)
                    : $borders->around($cell)[1] + $borders->around($cell)[3] + $style->paddingLeft->px + $style->paddingRight->px;
                [$min, $max] = $this->limited($style, $edges, ...$this->contentWidths($cell->box, $breakWords));
                $set = self::columnWidth($style);
                $isSet = self::isPixels($set);
                if ($isSet) {
                    $max = max($min, self::content($style, $set, $edges));
                }
                $percent = $set->percent ?? 0.0;
                if ($cell->colSpan === 1) {
                    $columns->add($cell->column, $min + $edges, $max + $edges, $percent, $isSet);
                } else {
                    $spans[$cell->colSpan][] = [$cell, $min + $edges, $max + $edges, $percent];
                }
            }
        }
        $columns->settle();
        ksort($spans);
        foreach ($spans as $span => $cells) {
            foreach ($cells as [$cell, $min, $max, $percent]) {
                Budget::check();
                $columns->addSpan($cell->column, $span, $min, $max, $percent);
            }
        }
        $columns->finish();
        $known[(int) $breakWords] = $columns;
        $this->columns[$table] = $known;

        return $columns;
    }

    private function findShape(Box $table, float $container): TableShape
    {
        $style = $table->style;
        $grid = $this->grid($table);
        $edges = $this->tableEdges($table, $container);
        $spacing = $this->spacing($style);
        $extra = $edges[1] + $edges[3] + $this->gaps($table);
        $margins = ($style->marginLeft?->resolve($container) ?? 0.0) + ($style->marginRight?->resolve($container) ?? 0.0);
        $available = max(0.0, $container - $margins);
        $wanted = $style->width === null ? null : $this->specified($table, $style->width, $container);

        if ($style->tableFixed && $wanted !== null) {
            $set = $this->firstRow($table);
            $width = max($this->withinLimits($table, $wanted, $container), $extra + self::pixels($set));
            $widths = TableColumns::fixed($set, $width - $extra);
        } else {
            $columns = $this->columns($table, false);
            $width = $wanted ?? min($extra + $columns->preferred(), $available);
            $width = $this->withinLimits($table, $width, $container);
            $narrowest = $extra + $columns->narrowest();
            $smaller = null;
            if ($narrowest > max($width, $available) + self::EPSILON) {
                // Better to break words, where the document allows it, than to run off the page.
                $width = max($width, $available);
                $smaller = $this->columns($table, true);
                $width = max($width, $extra + $smaller->narrowest());
            } else {
                $width = max($width, $narrowest);
            }
            $widths = $columns->share($width - $extra, $smaller?->min);
        }
        if ($grid->columns > 0 && $width > $available + 0.5) {
            $this->warnings?->add('A table is wider than the space it has; part of it may be cut off');
        }

        // From right to left the columns are the same, counted from the other edge.
        $rtl = $style->direction === 'rtl';
        $x = [];
        $at = $edges[$rtl ? 1 : 3] + $spacing[0];
        foreach ($widths as $columnWidth) {
            $x[] = $rtl ? $width - $at - $columnWidth : $at;
            $at += $columnWidth + $spacing[0];
        }
        $borders = $this->borders($table);
        $box = $borders === null ? $table : $table->withStyle($this->withBorders($style, $borders->outside(count($grid->rows), $grid->columns), true));

        return new TableShape($box, $width, $x, $widths, $edges, $spacing, $rtl);
    }

    /**
     * The columns' widths as set by <col> or the first row, for fixed layout.
     *
     * @return list<array{float, float}|null> pixels and percentage, which add up
     */
    private function firstRow(Box $table): array
    {
        $grid = $this->grid($table);
        $borders = $this->borders($table);
        $gap = $this->spacing($table->style)[0];
        $set = $grid->columns === 0 ? [] : array_fill(0, $grid->columns, null);
        foreach ($grid->columnBoxes as $c => $boxes) {
            $width = self::columnWidth($boxes[0]?->style) ?? self::columnWidth($boxes[1]?->style);
            if ($width !== null) {
                $set[$c] = [$width->percent === 0.0 ? $width->px : 0.0, $width->percent];
            }
        }
        foreach ($grid->cells[0] ?? [] as $cell) {
            $style = $cell->box->style;
            $wanted = self::columnWidth($style);
            if ($wanted === null) {
                continue;
            }
            $edges = $borders === null
                ? self::edges($style)
                : $borders->around($cell)[1] + $borders->around($cell)[3] + $style->paddingLeft->px + $style->paddingRight->px;
            $width = $wanted->percent === 0.0
                ? [max(0.0, self::content($style, $wanted, $edges) + $edges - $gap * ($cell->colSpan - 1)) / $cell->colSpan, 0.0]
                // The percentage is that of the content box. Like Chromium, spans leave out the edges.
                : [$style->borderBox || $cell->colSpan > 1 ? 0.0 : $edges, $wanted->percent / $cell->colSpan];
            for ($c = $cell->column; $c < $cell->column + $cell->colSpan; $c++) {
                $set[$c] ??= $width;
            }
        }

        return array_values($set);
    }

    /**
     * What the columns need at least in fixed layout. Those with a percentage shrink, their edges included.
     *
     * @param  list<array{float, float}|null>  $set
     */
    private static function pixels(array $set): float
    {
        return (float) array_sum(array_map(static fn (?array $value): float => $value === null || $value[1] !== 0.0 ? 0.0 : $value[0], $set));
    }

    /** All horizontal space between and beside the columns. */
    private function gaps(Box $table): float
    {
        $columns = $this->grid($table)->columns;

        return $columns === 0 ? 0.0 : $this->spacing($table->style)[0] * ($columns + 1);
    }

    /** @return array{float, float} */
    private function spacing(ComputedStyle $style): array
    {
        return $style->borderCollapse ? [0.0, 0.0] : $style->borderSpacing;
    }

    /**
     * Border and padding of the table: top, right, bottom, left.
     *
     * @return array{float, float, float, float}
     */
    private function tableEdges(Box $table, float $container = 0.0): array
    {
        $borders = $this->borders($table);
        if ($borders !== null) {
            $grid = $this->grid($table);

            return $borders->outside(count($grid->rows), $grid->columns);
        }
        $style = $table->style;

        return [
            $style->borderTopWidth + $style->paddingTop->resolve($container),
            $style->borderRightWidth + $style->paddingRight->resolve($container),
            $style->borderBottomWidth + $style->paddingBottom->resolve($container),
            $style->borderLeftWidth + $style->paddingLeft->resolve($container),
        ];
    }

    /** The border-box width that a width property asks for. */
    private function specified(Box $table, Length $width, float $container): float
    {
        [, $right, , $left] = $this->tableEdges($table, $container);

        return $table->style->borderBox ? $width->resolve($container) : $width->resolve($container) + $left + $right;
    }

    private function withinLimits(Box $table, float $width, float $container): float
    {
        $style = $table->style;
        if ($style->maxWidth !== null) {
            $width = min($width, $this->specified($table, $style->maxWidth, $container));
        }

        return max($width, $this->specified($table, $style->minWidth, $container));
    }

    /** Like withinLimits(), while there is no container yet that a percentage could refer to. */
    private function withinPixels(Box $table, float $width): float
    {
        $style = $table->style;
        if (self::isPixels($style->maxWidth)) {
            $width = min($width, $this->specified($table, $style->maxWidth, 0.0));
        }

        return $style->minWidth->percent === 0.0 ? max($width, $this->specified($table, $style->minWidth, 0.0)) : $width;
    }

    /**
     * Content widths within min-width and max-width. Percentages have nothing to refer to yet.
     *
     * @return array{float, float}
     */
    private function limited(ComputedStyle $style, float $edges, float $min, float $max): array
    {
        if (self::isPixels($style->maxWidth)) {
            $most = self::content($style, $style->maxWidth, $edges);
            $min = min($min, $most);
            $max = min($max, $most);
        }
        $least = $style->minWidth->percent === 0.0 ? self::content($style, $style->minWidth, $edges) : 0.0;
        $min = max($min, $least);

        return [$min, max($min, $max)];
    }

    /** What a cell or column asks for. A sum of pixels and a percentage counts as auto, as in browsers. */
    private static function columnWidth(?ComputedStyle $style): ?Length
    {
        $width = $style?->width;

        return $width === null || ($width->px !== 0.0 && $width->percent !== 0.0) ? null : $width;
    }

    /** @phpstan-assert-if-true Length $length */
    private static function isPixels(?Length $length): bool
    {
        return $length !== null && $length->percent === 0.0;
    }

    private static function content(ComputedStyle $style, Length $length, float $edges): float
    {
        return max(0.0, $style->borderBox ? $length->px - $edges : $length->px);
    }

    private static function edges(ComputedStyle $style): float
    {
        return $style->borderLeftWidth + $style->borderRightWidth + $style->paddingLeft->px + $style->paddingRight->px;
    }

    /**
     * A style whose borders take up room but are not painted.
     *
     * @param  array{float, float, float, float}  $widths
     */
    private function withBorders(ComputedStyle $style, array $widths, bool $isTable = false): ComputedStyle
    {
        $key = implode(' ', $widths);
        $this->bordered[$style] ??= [];
        if (! isset($this->bordered[$style][$key])) {
            $changes = [];
            foreach (['Top', 'Right', 'Bottom', 'Left'] as $i => $side) {
                $changes["border{$side}Width"] = $widths[$i];
                $changes["border{$side}Style"] = BorderStyle::None;
                if ($isTable) {
                    $changes["padding$side"] = new Length(0);
                }
            }
            $this->bordered[$style][$key] = new ComputedStyle(...[...get_object_vars($style), ...$changes]);
        }

        return $this->bordered[$style][$key];
    }
}
