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

        return $cell->colSpan < 1 ? 0.0 : $this->x[$last] + $this->widths[$last] - $this->x[$cell->column];
    }
}
