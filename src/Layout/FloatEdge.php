<?php

declare(strict_types=1);

namespace Papyrus\Layout;

/**
 * How far the floats of one side reach in, at every y. No float begins above the one before it
 * (CSS 2.2, 9.5.1, rule 5), so below the last top the edge can only move back. That part is a
 * stack of steps, and adding a float takes constant time on average.
 *
 * Distances grow with the reach of the floats: x on the left, and -x on the right.
 */
final class FloatEdge
{
    /** @var list<float> Where the steps end, the nearest end last */
    private array $ends = [];

    /** @var list<float> How far each step reaches; the nearest reaches furthest */
    private array $reach = [];

    /** @var list<float> Where the edge changes above the last top */
    private array $closedFrom = [];

    /** @var list<float> The edge from there on */
    private array $closedReach = [];

    /** The bottom of the lowest float */
    public float $bottom = -INF;

    /** Everything above $y is settled: no later float begins there. */
    public function close(float $from, float $y): void
    {
        while ($this->ends !== [] && $from < $y) {
            $last = count($this->ends) - 1;
            $this->settle($from, $this->reach[$last]);
            if ($this->ends[$last] > $y) {
                return;
            }
            $from = $this->ends[$last];
            array_pop($this->ends);
            array_pop($this->reach);
        }
        if ($from < $y) {
            $this->settle($from, -INF);
        }
    }

    private function settle(float $from, float $reach): void
    {
        $count = count($this->closedFrom);
        if ($count === 0 || $this->closedReach[$count - 1] !== $reach) {
            $this->closedFrom[] = $from;
            $this->closedReach[] = $reach;
        }
    }

    /** A float that reaches at least as far as the edge does at its top. */
    public function add(float $top, float $bottom, float $reach): void
    {
        $this->bottom = max($this->bottom, $bottom);
        if ($bottom <= $top) {
            return;
        }
        while ($this->ends !== [] && $this->ends[count($this->ends) - 1] <= $bottom) {
            array_pop($this->ends);
            array_pop($this->reach);
        }
        $this->ends[] = $bottom;
        $this->reach[] = $reach;
    }

    /**
     * The furthest reach between two heights, and the first y after $from where the edge moves back.
     *
     * @param  float  $top  The top of the last float
     * @return array{float, float}
     */
    public function over(float $from, float $to, float $top): array
    {
        if ($from >= $top) {
            return $this->step($from);
        }
        // Rare: only a negative margin leads above the last float.
        $index = self::search($this->closedFrom, $from);
        $count = count($this->closedFrom);
        $reach = $index < 0 ? -INF : $this->closedReach[$index];
        $current = $reach;
        $next = INF;
        for ($i = $index + 1; $i < $count && ($next === INF || $this->closedFrom[$i] < $to); $i++) {
            if ($this->closedReach[$i] < $current && $next === INF) {
                $next = $this->closedFrom[$i];
            }
            $current = $this->closedReach[$i];
            if ($this->closedFrom[$i] < $to) {
                $reach = max($reach, $current);
            }
        }
        [$below, $end] = $this->step($top);
        if ($top < $to) {
            $reach = max($reach, $below);
        }
        if ($next === INF) {
            $next = $below < $current ? $top : $end;
        }

        return [$reach, $next];
    }

    /** @return array{float, float} */
    private function step(float $y): array
    {
        // The steps that have ended by y are the last ones.
        $low = 0;
        $high = count($this->ends);
        if ($high > 0 && $this->ends[$high - 1] > $y) {
            return [$this->reach[$high - 1], $this->ends[$high - 1]];
        }
        while ($low < $high) {
            $middle = ($low + $high) >> 1;
            if ($this->ends[$middle] > $y) {
                $low = $middle + 1;
            } else {
                $high = $middle;
            }
        }

        return $low === 0 ? [-INF, INF] : [$this->reach[$low - 1], $this->ends[$low - 1]];
    }

    /**
     * The last index whose value is not above $y, or -1.
     *
     * @param  list<float>  $values
     */
    private static function search(array $values, float $y): int
    {
        $low = 0;
        $high = count($values);
        while ($low < $high) {
            $middle = ($low + $high) >> 1;
            if ($values[$middle] <= $y) {
                $low = $middle + 1;
            } else {
                $high = $middle;
            }
        }

        return $low - 1;
    }
}
