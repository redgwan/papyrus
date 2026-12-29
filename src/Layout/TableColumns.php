<?php

declare(strict_types=1);

namespace Papyrus\Layout;

/** What the cells ask of each column, and how a table's width is shared out: CSS Tables 3, "Computing column measures" and "Available width distribution". */
final class TableColumns
{
    /** @var array<int, float> Smallest and preferred width of each column */
    public array $min;

    /** @var array<int, float> */
    public array $max;

    /** @var array<int, float> Percentage of the table's width, or 0 */
    public array $percent;

    /** @var array<int, bool> Whether a width in pixels was set */
    private array $isSet;

    /** @var array<int, float> The widest width set in pixels */
    private array $set;

    /** @var array<int, bool> */
    private array $hasCells;

    /** @param float $spacing Between two columns */
    public function __construct(private readonly int $count, private readonly float $spacing)
    {
        $this->min = $this->max = $this->percent = $this->set = $count === 0 ? [] : array_fill(0, $count, 0.0);
        $this->isSet = $this->hasCells = $count === 0 ? [] : array_fill(0, $count, false);
    }

    /** Counts a cell of one column, or a column box, which has no content. */
    public function add(int $column, float $min, float $max, float $percent, bool $isSet, bool $isCell = true): void
    {
        $this->min[$column] = max($this->min[$column], $min);
        $this->max[$column] = max($this->max[$column], $min, $max);
        $this->percent[$column] = max($this->percent[$column], $percent);
        if ($isSet) {
            $this->isSet[$column] = true;
            $this->set[$column] = max($this->set[$column], $max);
        }
        $this->hasCells[$column] = $this->hasCells[$column] || $isCell;
    }

    /** Ends the cells of one column. A width set by any of them holds for the others, unless their content needs more. */
    public function settle(): void
    {
        foreach ($this->isSet as $c => $isSet) {
            $this->max[$c] = $isSet ? max($this->min[$c], $this->set[$c]) : $this->max[$c];
        }
    }

    /** Counts a cell of several columns, after settle(). Those of fewer columns must come first. */
    public function addSpan(int $first, int $span, float $min, float $max, float $percent): void
    {
        $columns = range($first, $first + $span - 1);
        $this->hasCells[$first] = true;
        $gaps = $this->spacing * ($span - 1);
        $sum = static fn (array $values): float => array_sum(array_intersect_key($values, array_flip($columns)));

        $percent -= $sum($this->percent);
        if ($percent > 0) {
            $open = array_filter($columns, fn (int $c): bool => $this->percent[$c] === 0.0);
            $total = array_sum(array_map(fn (int $c): float => $this->max[$c], $open));
            foreach ($open as $c) {
                $this->percent[$c] = $total > 0 ? $percent * $this->max[$c] / $total : $percent / count($open);
            }
        }

        $missing = $min - $gaps - $sum($this->min);
        if ($missing > 0) {
            // First up to what the columns would like anyway, then beyond.
            $room = $sum($this->max) - $sum($this->min);
            $part = min($missing, $room);
            foreach ($room > 0 ? $columns : [] as $c) {
                $this->min[$c] += $part * ($this->max[$c] - $this->min[$c]) / $room;
            }
            $this->min = $this->grow($this->min, $missing - $part, $columns);
        }
        foreach ($columns as $c) {
            $this->max[$c] = max($this->max[$c], $this->min[$c]);
        }
        $this->max = $this->grow($this->max, $max - $gaps - $sum($this->max), $columns);
    }

    /** Percentages add up to 100 at most; later columns lose theirs first. */
    public function finish(): void
    {
        $left = 100.0;
        foreach ($this->percent as $c => $percent) {
            $this->percent[$c] = min($percent, $left);
            $left -= $this->percent[$c];
        }
    }

    public function narrowest(): float
    {
        return array_sum($this->min);
    }

    /** The width at which every column gets what it prefers, percentages included. */
    public function preferred(): float
    {
        $width = array_sum($this->max);
        $rest = 0.0;
        foreach ($this->percent as $c => $percent) {
            if ($percent > 0) {
                $width = max($width, $this->max[$c] * 100 / $percent);
            } else {
                $rest += $this->max[$c];
            }
        }
        $left = 100 - array_sum($this->percent);

        return $rest > 0 && $left < 100 ? max($width, $left > 0.001 ? $rest * 100 / $left : INF) : $width;
    }

    /**
     * @param  array<int, float>|null  $smaller  Widths to fall back towards when even the narrowest do not fit
     * @return array<int, float>
     */
    public function share(float $width, ?array $smaller = null): array
    {
        $guesses = $smaller === null ? [$this->min] : [$smaller, $this->min];
        $withPercent = $withSet = $preferred = $this->min;
        foreach ($this->min as $c => $min) {
            if ($this->percent[$c] > 0) {
                $withPercent[$c] = $withSet[$c] = $preferred[$c] = max($min, $this->percent[$c] * $width / 100);
            } else {
                $withSet[$c] = $this->isSet[$c] ? $this->max[$c] : $min;
                $preferred[$c] = $this->max[$c];
            }
        }
        array_push($guesses, $withPercent, $withSet, $preferred);
        $below = $guesses[0];
        $sum = array_sum($below);
        if ($width <= $sum) {
            return $below;
        }
        foreach ($guesses as $guess) {
            $total = array_sum($guess);
            if ($width <= $total) {
                $part = $total > $sum ? ($width - $sum) / ($total - $sum) : 0.0;

                return array_map(static fn (float $a, float $b): float => $a + $part * ($b - $a), $below, $guess);
            }
            [$below, $sum] = [$guess, $total];
        }

        return $this->grow($below, $width - $sum, array_keys($below));
    }

    /**
     * Widths for table-layout: fixed. Content does not count.
     *
     * @param  list<array{float, float}|null>  $set  pixels and percentage of each column, which add up; null is auto
     * @return array<int, float>
     */
    public static function fixed(array $set, float $width): array
    {
        $widths = array_map(static fn (?array $value): float => $value[0] ?? 0.0, $set);
        $shares = array_filter(array_map(static fn (?array $value): float => $value[1] ?? 0.0, $set));
        if ($shares !== []) {
            // Percentages count up to 100 together. Then columns with one shrink to the room beside the others.
            $all = max(100.0, array_sum($shares));
            foreach ($shares as $c => $percent) {
                $widths[$c] += $percent * $width / $all;
            }
            $wanted = array_sum(array_intersect_key($widths, $shares));
            $room = max(0.0, $width - array_sum($widths) + $wanted);
            foreach ($wanted > $room ? $shares : [] as $c => $percent) {
                $widths[$c] *= $room / $wanted;
            }
        }
        $excess = $width - array_sum($widths);
        if ($excess <= 0) {
            return $widths;
        }
        $auto = count(array_filter($set, is_null(...)));
        // Columns with a percentage only grow if there are no others.
        $growing = array_diff_key($widths, $shares);
        $growing = array_sum($growing) > 0 ? $growing : $widths;
        $total = array_sum($growing);
        foreach ($set as $c => $value) {
            $widths[$c] += $excess * match (true) {
                $auto > 0 => $value === null ? 1 / $auto : 0.0,
                $total > 0 => ($growing[$c] ?? 0.0) / $total,
                default => 1 / count($set),
            };
        }

        return $widths;
    }

    /**
     * Adds to the widths of some columns by the rules for "distributing excess width".
     *
     * @param  array<int, float>  $widths
     * @param  list<int>  $columns
     * @return array<int, float>
     */
    private function grow(array $widths, float $excess, array $columns): array
    {
        if ($excess <= 0 || $columns === []) {
            return $widths;
        }
        $free = array_filter($columns, fn (int $c): bool => ! $this->isSet[$c] && $this->percent[$c] <= 0 && $this->hasCells[$c]);
        $set = array_filter($columns, fn (int $c): bool => $this->isSet[$c] && $this->percent[$c] <= 0);
        $percent = array_filter($columns, fn (int $c): bool => $this->percent[$c] > 0);
        $filled = array_filter($columns, fn (int $c): bool => $this->hasCells[$c]);
        $weights = [];
        foreach ([[$free, $this->max], [$free, null], [$set, $this->max], [$percent, $this->percent], [$filled, null], [$columns, null]] as [$some, $by]) {
            foreach ($some as $c) {
                $weights[$c] = $by === null ? 1.0 : $by[$c];
            }
            if (array_sum($weights) > 0) {
                break;
            }
            $weights = [];
        }
        $total = array_sum($weights);
        foreach ($weights as $c => $weight) {
            $widths[$c] += $excess * $weight / $total;
        }

        return $widths;
    }
}
