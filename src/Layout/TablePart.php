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

    /** @var array<int, bool> Whether a height is set for the row or a cell of it alone */
    public array $isSet = [];

    /** Height, including the space after each row */
    public float $height = 0.0;

    /** The first row began on an earlier page, or the last one goes on */
    public bool $startsInRow = false;

    public bool $endsInRow = false;

    /** A cell with the top it has now, if it began here. Rows above it may have grown since it was opened. */
    public function placed(OpenCell $cell): OpenCell
    {
        $row = $this->rows[$cell->cell->row] ?? null;

        return $row === null || ! $cell->isFresh() || $row[0] === $cell->top ? $cell : $cell->at($row[0]);
    }

    /** Forgets this row and all after it. */
    public function cut(int $row): void
    {
        $this->rows = array_filter($this->rows, static fn (int $r): bool => $r < $row, ARRAY_FILTER_USE_KEY);
        $this->cells = array_values(array_filter($this->cells, static fn (array $placed): bool => $placed[0]->cell->row < $row && $placed[2] < $row));
    }

    /**
     * Shares height that rows $first to $last lack for a cell that spans them. Rows without a set
     * height take it, in proportion to the height they have, and the others only if there are none.
     *
     * @return float The bottom of the last row
     */
    public function spread(int $first, int $last, float $needed): float
    {
        [$top, $height] = $this->rows[$last];
        $missing = $needed - ($top + $height - $this->rows[$first][0]);
        if ($missing <= 0) {
            return $top + $height;
        }
        $free = $set = 0.0;
        for ($r = $first; $r <= $last; $r++) {
            $free += $this->isSet[$r] ? 0.0 : $this->rows[$r][1];
            $set += $this->rows[$r][1];
        }
        $moved = 0.0;
        for ($r = $first; $r <= $last; $r++) {
            [$top, $height] = $this->rows[$r];
            $more = match (true) {
                $free > 0 => $this->isSet[$r] ? 0.0 : $missing * $height / $free,
                $set > 0 => $missing * $height / $set,
                default => $r === $last ? $missing : 0.0,
            };
            $this->rows[$r] = [$top + $moved, $height + $more];
            $moved += $more;
        }

        return $this->rows[$last][0] + $this->rows[$last][1];
    }

    /**
     * Makes some rows higher by the same amount.
     *
     * @param  array<int, true>  $rows  by number
     */
    public function stretch(float $each, array $rows): void
    {
        $moved = 0.0;
        foreach ($this->rows as $r => [$top, $height]) {
            $more = isset($rows[$r]) ? $each : 0.0;
            $this->rows[$r] = [$top + $moved, $height + $more];
            $moved += $more;
        }
        $this->height += $moved;
    }
}
