<?php

declare(strict_types=1);

namespace Papyrus\Layout;

use Papyrus\Budget;
use Papyrus\Limits;
use Papyrus\PapyrusException;

/**
 * Where the cells of one table stand, spans included: the table forming algorithm of HTML.
 * Rows are numbered in the order they are shown, the header first and the footer last.
 */
final class TableGrid
{
    public int $columns = 0;

    /** @var list<Box> */
    public array $rows = [];

    /** @var list<int> The group of each row */
    public array $groupOf = [];

    /** @var list<array{Box, int, int}> Row groups that have rows: box, first row and the row after the last */
    public array $groups = [];

    /** @var list<list<TableCell>> The cells that begin in each row */
    public array $cells = [];

    /** @var array<int, list<TableCell>> Cells of several rows, by the last one */
    public array $ending = [];

    /** @var list<array{Box|null, Box|null}> Column and column group of the leading columns that have one */
    public array $columnBoxes = [];

    /** Rows in the header and in the footer */
    public int $headRows = 0;

    public int $footRows = 0;

    /** What the table counts against Limits::$maxTableSlots */
    public int $slots = 0;

    /**
     * @param  Box  $table  As Html\TableFixup leaves it
     * @param  int  $used  Slots of the document's other tables
     */
    public function __construct(Box $table, Limits $limits, int $used = 0)
    {
        /** @var list<array{Box, int, int, int, int}> $places box, row, column, row span, column span */
        $places = [];
        $begins = $ends = [];
        foreach ($table->children as $group) {
            $display = $group->style->display;
            if ($display === 'table-column' || $display === 'table-column-group') {
                $this->addColumns($group, $used, $limits);

                continue;
            }
            $count = count($group->children);
            if ($count === 0) {
                continue;
            }
            $first = count($this->rows);
            $this->groups[] = [$group, $first, $first + $count];
            if ($display === 'table-header-group') {
                $this->headRows = $count;
            } elseif ($display === 'table-footer-group') {
                $this->footRows = $count;
            }
            // For each column, the row at which it is free again
            $free = [];
            foreach ($group->children as $row) {
                Budget::check();
                $r = count($this->rows);
                $this->rows[] = $row;
                $this->groupOf[] = count($this->groups) - 1;
                $column = 0;
                foreach ($row->children as $cell) {
                    while (($free[$column] ?? 0) > $r) {
                        $column++;
                    }
                    $left = $first + $count - $r;
                    $rowSpan = $cell->rowSpan === 0 ? $left : min($cell->rowSpan, $left);
                    $places[] = [$cell, $r, $column, $rowSpan, $cell->colSpan];
                    $begins[$column] = true;
                    $end = $column + $cell->colSpan;
                    if ($rowSpan > 1) {
                        for ($c = $column; $c < $end; $c++) {
                            $free[$c] = $r + $rowSpan;
                        }
                    }
                    $column = $end;
                    $ends[$end] = true;
                    $this->columns = max($this->columns, $end);
                    $this->check($this->columns, $r + 1, 0, $limits);
                }
            }
        }
        $this->columns = max($this->columns, count($this->columnBoxes));
        $this->check($this->columns, count($this->rows), 0, $limits);

        // Columns that only ever continue another one do not count, unless a <col> made them.
        $merged = [];
        $kept = 0;
        $isFixed = $table->style->tableFixed && $table->style->width !== null;
        for ($c = 0; $c <= $this->columns; $c++) {
            if ($c % 1000 === 0) {
                Budget::check();
            }
            $isReal = $c === 0 || $c === $this->columns || $isFixed || $c < count($this->columnBoxes) || isset($begins[$c]) || isset($ends[$c]);
            $merged[$c] = $isReal ? $kept++ : $kept - 1;
        }
        // A merged column shares the number of the column before it, so an end inside one is the next real column.
        $this->columns = $kept - 1;
        $this->slots = $this->check($this->columns, count($this->rows), $used, $limits);
        $this->cells = $this->rows === [] ? [] : array_fill(0, count($this->rows), []);
        // Right-to-left tables are laid out as their mirror image: the first column is the rightmost.
        $mirrored = $table->style->direction === 'rtl';
        if ($mirrored && $this->columnBoxes !== []) {
            $this->columnBoxes = array_reverse(array_pad($this->columnBoxes, $this->columns, [null, null]));
        }
        foreach ($mirrored ? array_reverse($places) : $places as [$box, $row, $column, $rowSpan, $colSpan]) {
            $span = $merged[$column + $colSpan] - $merged[$column];
            $at = $mirrored ? $this->columns - $merged[$column] - $span : $merged[$column];
            $cell = new TableCell($box, $row, $at, $rowSpan, $span);
            $this->cells[$row][] = $cell;
            if ($rowSpan > 1) {
                $this->ending[$cell->lastRow()][] = $cell;
            }
        }
    }

    /**
     * Columns that will be merged away are only in memory while this grid is built, so until then
     * a table counts by itself. Columns of <col> elements stay.
     */
    private function check(int $columns, int $rows, int $used, Limits $limits): int
    {
        // Each column costs memory of its own, even in a table of one row.
        $slots = $columns * max(10, $rows);
        if ($used + $slots > $limits->maxTableSlots) {
            throw new PapyrusException("The tables have more than {$limits->maxTableSlots} rows times columns (Limits::\$maxTableSlots).");
        }

        return $slots;
    }

    private function addColumns(Box $box, int $used, Limits $limits): void
    {
        $isGroup = $box->style->display === 'table-column-group';
        if ($isGroup && $box->children !== []) {
            foreach ($box->children as $column) {
                Budget::check();
                for ($i = 0; $i < $column->colSpan; $i++) {
                    $this->columnBoxes[] = [$column, $box];
                }
                $this->check(count($this->columnBoxes), 0, $used, $limits);
            }

            return;
        }
        Budget::check();
        for ($i = 0; $i < $box->colSpan; $i++) {
            $this->columnBoxes[] = $isGroup ? [null, $box] : [$box, null];
        }
        $this->check(count($this->columnBoxes), 0, $used, $limits);
    }
}
