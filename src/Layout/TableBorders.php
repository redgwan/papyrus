<?php

declare(strict_types=1);

namespace Papyrus\Layout;

use Papyrus\Budget;
use Papyrus\Style\BorderStyle;
use Papyrus\Style\Color;
use Papyrus\Style\ComputedStyle;

/**
 * The borders of a table with border-collapse: collapse, settled once for every edge of the
 * grid by the rules of CSS 2.2 section 17.6.2.1. Borders are numbers into a list of the few
 * different ones a table has.
 */
final class TableBorders
{
    public const int NONE = 0;

    private const int HIDDEN = 1;

    /** Strongest first. Inset and outset look like ridge and groove here, as CSS 2.2 asks. */
    private const array STYLES = [
        BorderStyle::Double, BorderStyle::Solid, BorderStyle::Dashed, BorderStyle::Dotted,
        BorderStyle::Ridge, BorderStyle::Outset, BorderStyle::Groove, BorderStyle::Inset,
    ];

    /** @var list<array{float, int, BorderStyle, Color}> Width, rank (higher wins), style and colour */
    private array $borders;

    /** @var array<string, int> */
    private array $numbers = [];

    /** @var \WeakMap<ComputedStyle, array{int, int, int, int}> top, right, bottom, left */
    private \WeakMap $ofStyle;

    /** @var list<list<int>> For each line between rows, the border above each column */
    private array $across = [];

    /** @var list<list<int>> For each row, the border at each line between columns */
    private array $down = [];

    /** @var array<string, Box> */
    private array $boxes = [];

    /** The side of a box where its columns begin and where they end: left and right, or from right to left the reverse */
    private int $start;

    private int $end;

    public function __construct(TableGrid $grid, private readonly ComputedStyle $table)
    {
        // Lines between columns are counted in the order of the columns. So the first of two
        // equal borders is the one further to the start, as CSS 2.2 asks for either direction.
        [$this->start, $this->end] = $table->direction === 'rtl' ? [1, 3] : [3, 1];
        $none = [0.0, -1, BorderStyle::None, new Color(0, 0, 0, 0)];
        $this->borders = [$none, $none];
        $this->ofStyle = new \WeakMap;
        $rows = count($grid->rows);
        /** @var array<string, list<int>> $pool equal lines share one array */
        $pool = [];
        $share = static function (array $line) use (&$pool): array {
            /** @var list<int> $line */
            return $pool[implode(',', $line)] ??= $line;
        };
        /** @var array<int, TableCell> $above */
        $above = [];
        for ($r = 0; $r <= $rows; $r++) {
            Budget::check();
            $current = array_filter($above, static fn (TableCell $cell): bool => $cell->lastRow() >= $r);
            foreach ($grid->cells[$r] ?? [] as $cell) {
                for ($c = 0; $c < $cell->colSpan; $c++) {
                    $current[$cell->column + $c] = $cell;
                }
            }
            $this->across[] = $share($this->lineAcross($grid, $r, $above, $current));
            if ($r < $rows) {
                $this->down[] = $share($this->linesDown($grid, $r, $current));
            }
            $above = $current;
        }
    }

    public function across(int $line, int $column): int
    {
        return $this->across[$line][$column] ?? self::NONE;
    }

    public function down(int $row, int $line): int
    {
        return $this->down[$row][$line] ?? self::NONE;
    }

    public function width(int $border): float
    {
        return $this->borders[$border][0];
    }

    /** The one that wins; the first of two equals. */
    public function stronger(int $a, int $b): int
    {
        if ($a === self::HIDDEN || $b === self::HIDDEN) {
            return self::HIDDEN;
        }

        return $this->compare($b, $a) > 0 ? $b : $a;
    }

    public function compare(int $a, int $b): int
    {
        return [$this->borders[$a][0], $this->borders[$a][1]] <=> [$this->borders[$b][0], $this->borders[$b][1]];
    }

    public function isDrawn(int $border): bool
    {
        return $this->borders[$border][0] > 0;
    }

    /**
     * Half the widest border along each side of a cell: the part inside it.
     *
     * @return array{float, float, float, float} top, right, bottom, left
     */
    public function around(TableCell $cell): array
    {
        $top = $right = $bottom = $left = 0.0;
        for ($c = $cell->column; $c < $cell->column + $cell->colSpan; $c++) {
            $top = max($top, $this->width($this->across($cell->row, $c)));
            $bottom = max($bottom, $this->width($this->across($cell->row + $cell->rowSpan, $c)));
        }
        for ($r = $cell->row; $r <= $cell->lastRow(); $r++) {
            $left = max($left, $this->width($this->down($r, $cell->column)));
            $right = max($right, $this->width($this->down($r, $cell->column + $cell->colSpan)));
        }

        // $left and $right are those of the start and the end.
        return $this->start === 3 ? [$top / 2, $right / 2, $bottom / 2, $left / 2] : [$top / 2, $left / 2, $bottom / 2, $right / 2];
    }

    /**
     * Half the widest border along each side of the table.
     *
     * @return array{float, float, float, float} top, right, bottom, left
     */
    public function outside(int $rows, int $columns): array
    {
        if ($rows === 0 || $columns === 0) {
            return [0.0, 0.0, 0.0, 0.0];
        }

        return $this->around(new TableCell(new Box(BoxKind::Block, $this->table), 0, 0, $rows, $columns));
    }

    /** A box that has nothing but this border, along its top or its left side. */
    public function box(int $border, bool $isAcross): Box
    {
        [$width, , $style, $color] = $this->borders[$border];
        $side = $isAcross ? 'Top' : 'Left';

        return $this->boxes["$border$side"] ??= new Box(BoxKind::Block, new ComputedStyle(...[
            'display' => 'block', "border{$side}Width" => $width, "border{$side}Style" => $style, "border{$side}Color" => $color,
        ]));
    }

    /**
     * Candidates come in the order that decides between equals: cell, row, row group, column,
     * column group, table, and the one above or on the left first.
     *
     * @param  array<int, TableCell>  $above
     * @param  array<int, TableCell>  $below
     * @return list<int>
     */
    private function lineAcross(TableGrid $grid, int $r, array $above, array $below): array
    {
        $rows = count($grid->rows);
        $shared = [];
        if ($r > 0) {
            $shared[] = $this->of($grid->rows[$r - 1]->style)[2];
        }
        if ($r < $rows) {
            $shared[] = $this->of($grid->rows[$r]->style)[0];
        }
        $before = $r > 0 ? $grid->groups[$grid->groupOf[$r - 1]] : null;
        $after = $r < $rows ? $grid->groups[$grid->groupOf[$r]] : null;
        if ($before !== $after) {
            if ($before !== null) {
                $shared[] = $this->of($before[0]->style)[2];
            }
            if ($after !== null) {
                $shared[] = $this->of($after[0]->style)[0];
            }
        }
        $winner = $this->strongest($shared);
        $isOutside = $r === 0 || $r === $rows;
        $side = $r === 0 ? 0 : 2;
        $line = [];
        for ($c = 0; $c < $grid->columns; $c++) {
            $a = $above[$c] ?? null;
            $b = $below[$c] ?? null;
            if ($a !== null && $a === $b) {
                $line[] = self::NONE;

                continue;
            }
            $candidates = [
                $a === null ? self::NONE : $this->of($a->box->style)[2],
                $b === null ? self::NONE : $this->of($b->box->style)[0],
                $winner,
            ];
            if ($isOutside) {
                foreach ($grid->columnBoxes[$c] ?? [] as $box) {
                    $candidates[] = $box === null ? self::NONE : $this->of($box->style)[$side];
                }
                $candidates[] = $this->of($this->table)[$side];
            }
            $line[] = $this->strongest($candidates);
        }

        return $line;
    }

    /**
     * @param  array<int, TableCell>  $cells
     * @return list<int>
     */
    private function linesDown(TableGrid $grid, int $r, array $cells): array
    {
        $row = $this->of($grid->rows[$r]->style);
        $group = $this->of($grid->groups[$grid->groupOf[$r]][0]->style);
        $line = [];
        for ($c = 0; $c <= $grid->columns; $c++) {
            $a = $cells[$c - 1] ?? null;
            $b = $cells[$c] ?? null;
            if ($a !== null && $a === $b) {
                $line[] = self::NONE;

                continue;
            }
            $candidates = [
                $a === null ? self::NONE : $this->of($a->box->style)[$this->end],
                $b === null ? self::NONE : $this->of($b->box->style)[$this->start],
            ];
            $isOutside = $c === 0 || $c === $grid->columns;
            $side = $c === 0 ? $this->start : $this->end;
            if ($isOutside) {
                array_push($candidates, $row[$side], $group[$side]);
            }
            $left = $grid->columnBoxes[$c - 1] ?? [null, null];
            $right = $grid->columnBoxes[$c] ?? [null, null];
            foreach ([0, 1] as $i) {
                if ($i === 0 || $left[1] !== $right[1]) {
                    $candidates[] = $left[$i] === null ? self::NONE : $this->of($left[$i]->style)[$this->end];
                    $candidates[] = $right[$i] === null ? self::NONE : $this->of($right[$i]->style)[$this->start];
                }
            }
            if ($isOutside) {
                $candidates[] = $this->of($this->table)[$side];
            }
            $line[] = $this->strongest($candidates);
        }

        return $line;
    }

    /** @param list<int> $candidates */
    private function strongest(array $candidates): int
    {
        $winner = self::NONE;
        foreach ($candidates as $candidate) {
            if ($candidate !== self::NONE && $candidate !== $winner) {
                $winner = $this->stronger($winner, $candidate);
            }
        }

        return $winner;
    }

    /** @return array{int, int, int, int} */
    private function of(ComputedStyle $style): array
    {
        return $this->ofStyle[$style] ??= [
            $this->number($style->borderTopStyle, $style->borderTopWidth, $style->borderTopColor),
            $this->number($style->borderRightStyle, $style->borderRightWidth, $style->borderRightColor),
            $this->number($style->borderBottomStyle, $style->borderBottomWidth, $style->borderBottomColor),
            $this->number($style->borderLeftStyle, $style->borderLeftWidth, $style->borderLeftColor),
        ];
    }

    private function number(BorderStyle $style, float $width, Color $color): int
    {
        if ($style === BorderStyle::Hidden) {
            return self::HIDDEN;
        }
        if ($style === BorderStyle::None || $width <= 0) {
            return self::NONE;
        }
        $key = "$style->value $width $color->red $color->green $color->blue $color->alpha";
        if (! isset($this->numbers[$key])) {
            $rank = count(self::STYLES) - (int) array_search($style, self::STYLES, true);
            $drawn = match ($style) {
                BorderStyle::Inset => BorderStyle::Ridge,
                BorderStyle::Outset => BorderStyle::Groove,
                default => $style,
            };
            $this->numbers[$key] = count($this->borders);
            $this->borders[] = [$width, $rank, $drawn, $color];
        }

        return $this->numbers[$key];
    }
}
