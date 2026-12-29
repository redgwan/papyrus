<?php

declare(strict_types=1);

namespace Papyrus\Layout;

/** Rows placed one below the other on a page: the header, the footer, or the rows between. */
final class TablePart
{
    /** @var array<int, array{float, float}> Top and height of each row, from the top of the part */
    public array $rows = [];

    /** @var list<array{OpenCell, Fragment, int, float}> Cells with the last row they cover here and how far to move their content down */
    public array $cells = [];

    /** Height, including the space after each row */
    public float $height = 0.0;

    /** The first row began on an earlier page, or the last one goes on */
    public bool $startsInRow = false;

    public bool $endsInRow = false;

    /** Forgets this row and all after it. */
    public function cut(int $row): void
    {
        $this->rows = array_filter($this->rows, static fn (int $r): bool => $r < $row, ARRAY_FILTER_USE_KEY);
        $this->cells = array_values(array_filter($this->cells, static fn (array $placed): bool => $placed[0]->cell->row < $row && $placed[2] < $row));
    }

    /** Moves rows apart to fill more height. */
    public function stretch(float $extra): void
    {
        $each = $extra / max(1, count($this->rows));
        $moved = 0.0;
        foreach ($this->rows as $r => [$top, $height]) {
            $this->rows[$r] = [$top + $moved, $height + $each];
            $moved += $each;
        }
        $this->height += $moved;
    }
}
