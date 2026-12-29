<?php

declare(strict_types=1);

namespace Papyrus\Layout;

/** A table's widths, which are the same on every page. */
final readonly class TableShape
{
    /**
     * @param  Box  $box  The table, with the borders it really has
     * @param  float  $width  Border-box width
     * @param  array<int, float>  $x  Left edge of each column, from the table's border edge
     * @param  array<int, float>  $widths  Of the columns
     * @param  array{float, float, float, float}  $edges  Border and padding: top, right, bottom, left
     * @param  array{float, float}  $spacing  Between cells, across and down
     */
    public function __construct(
        public Box $box,
        public float $width,
        public array $x,
        public array $widths,
        public array $edges,
        public array $spacing,
        public bool $rtl = false,
    ) {
    }

    /** The width that percentages inside the table refer to */
    public function contentWidth(): float
    {
        return max(0.0, $this->width - $this->edges[1] - $this->edges[3]);
    }

    public function cellWidth(TableCell $cell): float
    {
        $last = $cell->column + $cell->colSpan - 1;

        [$left, $right] = $this->rtl ? [$last, $cell->column] : [$cell->column, $last];

        return $cell->colSpan < 1 ? 0.0 : $this->x[$right] + $this->widths[$right] - $this->x[$left];
    }

    /** The left edge of a cell, from the table's border edge */
    public function cellLeft(TableCell $cell): float
    {
        if ($cell->colSpan < 1) {
            return $this->rtl ? $this->width : 0.0;
        }

        return $this->x[$this->rtl ? $cell->column + $cell->colSpan - 1 : $cell->column];
    }

    /**
     * Where the lines between columns are drawn, counted like the columns: line 0 is before the
     * first column, which from right to left is its right side.
     *
     * @return array<int, float>
     */
    public function lines(): array
    {
        $lines = $this->x;
        if ($this->rtl) {
            foreach ($lines as $c => $x) {
                $lines[$c] = $x + $this->widths[$c];
            }
            $lines[] = $this->edges[3];
        } else {
            $lines[] = $this->edges[3] + array_sum($this->widths);
        }

        return $lines;
    }
}
