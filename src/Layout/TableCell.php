<?php

declare(strict_types=1);

namespace Papyrus\Layout;

/** A cell's place in the grid. */
final readonly class TableCell
{
    public function __construct(
        public Box $box,
        public int $row,
        public int $column,
        public int $rowSpan,
        public int $colSpan,
    ) {
    }

    public function lastRow(): int
    {
        return $this->row + $this->rowSpan - 1;
    }
}
