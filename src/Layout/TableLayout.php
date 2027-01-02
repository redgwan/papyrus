<?php

declare(strict_types=1);

namespace Papyrus\Layout;

use Papyrus\Budget;
use Papyrus\Style\ComputedStyle;
use Papyrus\Style\Placement;

/**
 * Lays out tables one page at a time. See docs/adr/0012-table-layout.md.
 *
 * Every page starts with the header rows, if they repeat, and ends with the footer rows. The rows
 * between are placed until one does not fit. That row moves to the next page or is split; cells
 * that span over the break are split in any case.
 */
final class TableLayout
{
    private const float EPSILON = 0.01;

    /** Room without an end, to find out how high content is */
    public const float ENDLESS = 1e9;

    /** @param array{float, float} $page Width and height of the page's content area */
    public function __construct(private readonly BlockLayout $blocks, private readonly TableModels $models, private readonly array $page)
    {
    }

    public function layout(Box $table, Constraints $constraints, ?BreakToken $token): Fragment
    {
        if ($token !== null && ! $token instanceof TableBreakToken) {
            throw new \LogicException('A table was given the break token of another kind of box.');
        }
        $grid = $this->models->grid($table);
        $shape = $this->models->shape($table, $constraints->width);
        $isCollapsed = $table->style->borderCollapse;
        $fragment = new Fragment($shape->box, width: $shape->width, isFirst: $token === null);
        $gap = $shape->spacing[1];
        $count = count($grid->rows);

        [$head, $foot] = $this->repeated($table, $shape, $constraints, $token);
        $topEdge = $token === null || $head !== null || $isCollapsed ? $shape->edges[0] : 0.0;
        $start = $token->row ?? ($head === null ? 0 : $grid->headRows);
        $end = $foot === null ? $count : $count - $grid->footRows;
        $topGap = $count > 0 ? $gap : 0.0;
        if ($constraints->atPageTop && $head === null && $start < $count && $constraints->available < self::ENDLESS / 2) {
            $least = $token !== null && $token->isRowSplit ? 0.0 : $this->leastOf($table, $shape, $start);
            if ($topEdge + $topGap + $least > $constraints->available) {
                if ($token === null && $topEdge > 0 && $least <= $constraints->available && $constraints->available > self::EPSILON) {
                    // The rows would begin below the page: only the table's top edge stands on this one.
                    $fragment->height = $constraints->available;
                    $fragment->isLast = false;
                    $fragment->breakToken = new TableBreakToken(0, [], false, 0.0, $constraints->available, false);

                    return $fragment;
                }
                $topGap = max(0.0, min($topGap, $constraints->available - $topEdge - $least));
            }
        }
        $bodyTop = $topEdge + $topGap;
        $top = $bodyTop + ($head->height ?? 0.0);
        $below = $foot->height ?? 0.0;
        $borders = $this->models->borders($table);
        if ($borders !== null) {
            $top += $head === null ? 0.0 : self::jointGap($borders, $grid, $grid->headRows, $start, $token !== null && $token->isRowSplit);
            $below += $foot === null ? 0.0 : self::jointGap($borders, $grid, $end, $end, true);
        }
        // What must stay free under the rows on every page, and what only under the table's end
        $limit = $constraints->available - $below;
        $extra = $constraints->reserve;
        if ($foot !== null || $isCollapsed) {
            $limit -= $shape->edges[2];
        } else {
            $extra += $shape->edges[2];
        }

        $body = new TablePart;
        $next = $this->fill($body, $table, $shape, $start, $end, $token, $limit - $top, $extra, $constraints->atPageTop);
        $last = array_key_last($body->rows);
        $footGap = $borders === null || $foot === null || $last === null ? 0.0 : self::jointGap($borders, $grid, $end, $last + 1, $body->endsInRow);
        $height = $top + $body->height + $footGap + ($foot->height ?? 0.0) + $shape->edges[2];
        if ($count === 0 && $token === null) {
            $height = max($height, min($this->wantedHeight($table->style, $shape, true), $constraints->atPageTop ? $constraints->available - $constraints->reserve : $this->page[1]));
        }
        if ($next === null || ($start === $end && ! $constraints->atPageTop && $height + $constraints->reserve > $constraints->available + self::EPSILON)) {
            $fragment->moveToNextPage = true;

            return $fragment;
        }

        $isLast = $next === true;
        if ($isLast && $token === null && $body->rows !== []) {
            $wanted = min($this->wantedHeight($table->style, $shape), $constraints->available - $constraints->reserve);
            if ($wanted > $height) {
                $rows = $this->growing($grid, $body);
                $body->stretch(($wanted - $height) / count($rows), $rows);
                $height = $wanted;
            }
        }
        if (! $isLast) {
            $consumed = ($token->consumed ?? 0.0) + max(0.0, $constraints->available);
            $fragment->breakToken = new TableBreakToken($next->row, $next->open, $next->isRowSplit, $next->rowConsumed, $consumed, $next->forced);
            $fragment->isLast = false;
            $height -= $foot === null && ! $isCollapsed ? $shape->edges[2] : 0.0;
        }
        $fragment->height = $height;
        $fragment->topEdge = $head !== null;
        $fragment->bottomEdge = $foot !== null;

        $parts = [[$bodyTop, $head, $token !== null], [$top, $body, false], [$top + $body->height + $footGap, $foot, ! $isLast]];
        $shown = [];
        foreach ($parts as [$y, $part, $isRepeat]) {
            if ($part !== null && $part->rows !== []) {
                $holder = new Fragment(new Box(BoxKind::Block, new ComputedStyle(display: 'block')), width: $shape->contentWidth());
                $holder->repeated = $isRepeat;
                $this->finish($holder, $table, $shape, $part, $y);
                $fragment->children[] = $holder;
                $shown[] = [$y, $part];
            }
        }
        if ($borders !== null) {
            array_push($fragment->children, ...$this->lines($borders, $grid, $shape, $shown));
        }

        return $fragment;
    }

    /** What a table needs at the top of a page: its edges, its header and one line of its first row. */
    public function leastHeight(Box $table, float $width): float
    {
        $grid = $this->models->grid($table);
        $shape = $this->models->shape($table, $width);
        $height = $shape->edges[0] + $shape->edges[2] + 2 * $shape->spacing[1];
        $row = 0;
        if ($grid->headRows > 0 && $grid->headRows < count($grid->rows)) {
            $head = $this->repeatable($table, $shape, 0, $grid->headRows);
            $height += $head->height ?? 0.0;
            $row = $head === null ? 0 : $grid->headRows;
        }

        return $height + $this->leastOf($table, $shape, $row);
    }

    /** The edges of a row's cells and one line of each. */
    private function leastOf(Box $table, TableShape $shape, int $row): float
    {
        $cached = $this->models->least[$table] ?? null;
        if ($cached === null || $cached[0] !== $shape || $cached[1] !== $row) {
            $height = 0.0;
            foreach ($this->models->grid($table)->cells[$row] ?? [] as $cell) {
                $box = $this->models->cellBox($table, $cell);
                $height = max($height, $this->blocks->leastCellHeight($box, $shape->cellWidth($cell), $shape->contentWidth()));
            }
            $cached = [$shape, $row, $height];
            $this->models->least[$table] = $cached;
        }

        return $cached[2];
    }

    /**
     * The header and footer, if they are shown on this page apart from the other rows. They repeat
     * when they may not be split and take up at most a quarter of the page each. Inside nested
     * tables the page may be much smaller, so together they must also leave half of it free, and
     * enough for the next row to begin.
     *
     * @return array{TablePart|null, TablePart|null}
     */
    private function repeated(Box $table, TableShape $shape, Constraints $constraints, ?TableBreakToken $token): array
    {
        $grid = $this->models->grid($table);
        $count = count($grid->rows);
        $end = $count - $grid->footRows;
        $row = $token->row ?? 0;
        $head = $foot = null;
        if ($end <= $grid->headRows) {
            return [null, null];
        }
        if ($grid->headRows > 0 && ($token === null || $row >= $grid->headRows)) {
            $head = $this->repeatable($table, $shape, 0, $grid->headRows);
        }
        if ($grid->footRows > 0 && $row < $end) {
            $foot = $this->repeatable($table, $shape, $end, $count);
        }
        $taken = ($head->height ?? 0.0) + ($foot->height ?? 0.0) + $shape->edges[0] + $shape->edges[2];
        if (($head === null && $foot === null) || ! $constraints->atPageTop || $constraints->available > self::ENDLESS / 2) {
            return [$head, $foot];
        }
        $next = max($row, $head === null ? 0 : $grid->headRows);
        $least = $token !== null && $token->isRowSplit ? 0.0 : $this->leastOf($table, $shape, $next);
        $isTooMuch = $taken > $constraints->available / 2
            || $taken + 2 * $shape->spacing[1] + $least + $constraints->reserve > $constraints->available;

        return $isTooMuch ? [null, null] : [$head, $foot];
    }

    private function repeatable(Box $table, TableShape $shape, int $from, int $to): ?TablePart
    {
        $grid = $this->models->grid($table);
        if ($grid->groups[$grid->groupOf[$from]][0]->style->breakInside !== 'avoid') {
            return null;
        }
        $group = $grid->groups[$grid->groupOf[$from]][0];
        $limit = $this->page[1] / 4;
        // A group that is too high stays so on every page.
        if (($this->models->unrepeatable[$group] ?? null) === [$shape, $limit]) {
            return null;
        }
        $part = new TablePart;
        if (self::pixels($group->style->height) <= $limit && $this->fill($part, $table, $shape, $from, $to, null, $limit, 0.0, true) === true && $part->height <= $limit) {
            return $part;
        }
        $this->models->unrepeatable[$group] = [$shape, $limit];

        return null;
    }

    /**
     * Places rows until one does not fit. All y are from the top of the part.
     *
     * @param  float  $limit  Height the rows may use, with the space after the last one
     * @param  float  $extra  Height that must also stay free under the last row of all
     * @return TableBreakToken|true|null True when all rows are placed, null when none could be
     */
    private function fill(TablePart $part, Box $table, TableShape $shape, int $start, int $end, ?TableBreakToken $token, float $limit, float $extra, bool $atPageTop): TableBreakToken|true|null
    {
        $grid = $this->models->grid($table);
        $gap = $shape->spacing[1];
        /** @var array<int, OpenCell> $open by object id of the cell: cells that have begun */
        $open = [];
        foreach ($token->open ?? [] as $cell) {
            $open[spl_object_id($cell->cell)] = $cell->at(0.0);
        }
        $isResumed = $token !== null && $token->isRowSplit;
        $part->startsInRow = $isResumed;
        $y = 0.0;
        for ($r = $start; $r < $end; $r++) {
            Budget::check();
            $y = $this->fillGroup($part, $grid, $r, $start, $y, $limit, 0.0);
            if ($r > $start && $this->forcedBefore($grid, $r)) {
                return $this->breakBefore($part, $shape, $r, $open, true);
            }
            $isResumed = $isResumed && $r === $start;
            $own = [];
            if ($isResumed) {
                $own = array_filter($open, static fn (OpenCell $cell): bool => $cell->cell->row === $r);
            } else {
                foreach ($grid->cells[$r] as $cell) {
                    $own[spl_object_id($cell)] = new OpenCell($cell, $this->models->cellBox($table, $cell), top: $y);
                }
            }
            $reserve = $r === $end - 1 ? $extra : 0.0;
            $atTop = $atPageTop && $r === $start;
            $room = $limit - $gap - $y;

            // The cells that end here decide the height of the row.
            /** @var array<int, OpenCell> $ending */
            $ending = array_filter($own, static fn (OpenCell $cell): bool => $cell->cell->rowSpan === 1);
            foreach ($grid->ending[$r] ?? [] as $cell) {
                $id = spl_object_id($cell);
                $ending[$id] = $open[$id] ?? $own[$id];
            }
            $consumed = $isResumed ? $token->rowConsumed ?? 0.0 : 0.0;
            $least = $this->leastRowHeight($grid->rows[$r], $ending, $y) - $consumed;
            $height = max(0.0, $least);
            $natural = 0.0;
            $isWhole = true;
            // Resumed cells keep this fragment even if the row is split: laying them out twice at
            // every level of nested tables would take exponential time.
            $placed = [];
            foreach ($ending as $id => $cell) {
                $offset = $y - $cell->top;
                $tall = $cell->isFresh() ? $this->models->tall[$cell->box] ?? null : null;
                if ($tall !== null && $tall - $offset > $room + self::EPSILON) {
                    $isWhole = false;
                    $natural = max($natural, $tall - $offset);

                    continue;
                }
                // Resumed content may still run over many pages, so it is never measured as a whole.
                $available = $cell->isFresh() ? self::ENDLESS : $room + $offset;
                $placed[$id] = $this->cell($cell, $shape, $available, $atTop, $cell->isFresh() ? 0.0 : $reserve);
                $isComplete = $placed[$id]->breakToken === null && ! $placed[$id]->moveToNextPage;
                $need = $isComplete ? $placed[$id]->height : INF;
                $isWhole = $isWhole && $isComplete;
                $natural = max($natural, $need - $offset);
                if ($cell->isFresh() && $need - $offset > $room + self::EPSILON && $room < self::ENDLESS / 2) {
                    $this->models->tall[$cell->box] = $need;
                }
            }
            [$shifts, $aligned] = $isWhole ? $this->baselines($placed, $ending) : [[], 0.0];
            $height = max($height, $natural, $aligned);
            $part->isSet[$r] = $this->hasSetHeight($grid, $r);
            if ($isWhole && $height + $reserve <= $room + self::EPSILON) {
                foreach ($ending as $id => $cell) {
                    $part->cells[] = [$cell, $placed[$id], $r, $shifts[$id] ?? 0.0];
                    unset($open[$id]);
                }
                $open += array_diff_key($own, $ending);
                // Cells that began on an earlier page or in this row can only make this row higher.
                $spanning = array_filter($ending, static fn (OpenCell $cell): bool => $cell->isFresh() && $cell->cell->row < $r);
                if ($spanning === []) {
                    $part->rows[$r] = [$y, $height];
                    $y += $height + $gap;
                    $part->height = $y;

                    continue;
                }
                $others = array_diff_key($ending, $spanning);
                $height = max(0.0, $aligned, $this->leastRowHeight($grid->rows[$r], $others, $y) - $consumed);
                foreach ($others as $id => $cell) {
                    $height = max($height, $placed[$id]->height - $y + $cell->top);
                }
                $part->rows[$r] = [$y, $height];
                uasort($spanning, static fn (OpenCell $a, OpenCell $b): int => $a->cell->rowSpan <=> $b->cell->rowSpan);
                foreach ($spanning as $id => $cell) {
                    $y = $part->spread($cell->cell->row, $r, max($placed[$id]->height, self::setHeight($cell->box->style)));
                }
                $open = array_map(static fn (OpenCell $cell): OpenCell => $part->placed($cell), $open);
                $y += $gap;
                $part->height = $y;

                continue;
            }

            $spans = array_any($own, static fn (OpenCell $cell): bool => $cell->cell->lastRow() > $r)
                || array_any($open, static fn (OpenCell $cell): bool => $cell->cell->lastRow() > $r);
            // What must not be broken moves even if it is too high for any page, as blocks do. An
            // endless height stands for a forced break inside, which moving would not avoid.
            [$group, $first] = $grid->groups[$grid->groupOf[$r]];
            $isKept = ! $isResumed && $height < INF && ($grid->rows[$r]->style->breakInside === 'avoid'
                || ($group->style->breakInside === 'avoid' && ($first > $start || ($first === $start && ! $atPageTop)))
                || (! $spans && $height <= min($this->page) / 2));
            if ($isKept && $atPageTop && $height > $this->page[1] && $room > self::EPSILON) {
                // Split in any case, so it does not leave rows that must stay with it alone on a page.
                $tied = $r;
                while ($tied > $start && $this->avoidBefore($grid, $tied)) {
                    $tied--;
                }
                $isKept = $tied > $start;
            }
            if (! $atTop && ($isKept || $room <= self::EPSILON)) {
                return $this->backUp($part, $grid, $shape, $r, $start, $open, $atPageTop);
            }

            // Each cell takes what it can of the room that is left.
            $cut = [];
            $isWhole = true;
            $hasContent = false;
            $isDeferred = false;
            foreach ($own as $id => $cell) {
                $cut[$id] = $cell->isFresh() || ! isset($placed[$id])
                    ? $this->cell($cell, $shape, $room, $atTop, $cell->cell->lastRow() === $r ? $reserve : 0.0)
                    : $placed[$id];
                $isDeferred = $isDeferred || $cut[$id]->moveToNextPage;
                $hasContent = $hasContent || (! $cut[$id]->moveToNextPage && ($cut[$id]->lines !== [] || $cut[$id]->children !== [] || $cut[$id]->floats !== []));
            }
            if (! $atTop && $isDeferred && ! $hasContent) {
                return $this->backUp($part, $grid, $shape, $r, $start, $open, $atPageTop);
            }
            foreach ($open as $id => $cell) {
                $cut[$id] ??= ! $cell->isFresh() && isset($placed[$id]) ? $placed[$id] : $this->cell($cell, $shape, $room + $y - $cell->top, $atTop, $cell->cell->lastRow() === $r ? $reserve : 0.0);
            }
            $open += $own;
            $reach = 0.0;
            $isForced = false;
            foreach ($cut as $id => $cell) {
                $isWhole = $isWhole && (! isset($ending[$id]) || (! $cell->moveToNextPage && $cell->breakToken === null));
                $isForced = $isForced || ($cell->breakToken->forced ?? false);
                if ($cell->breakToken === null && ! $cell->moveToNextPage && $open[$id]->cell->lastRow() === $r) {
                    $reach = max($reach, $cell->height - $y + $open[$id]->top);
                }
            }
            // At the top of a page everything may fit but the space reserved below it. Cells that
            // reach into the next row are split before that one.
            $height = max($reach, $least);
            if ($isWhole && ($atTop ? $least <= $room || $room <= self::EPSILON : $height + $reserve <= $room + self::EPSILON)) {
                foreach ($ending as $id => $cell) {
                    $part->cells[] = [$cell, $cut[$id], $r, 0.0];
                    unset($open[$id]);
                }
                $part->rows[$r] = [$y, $height];
                $y += $height + $gap;
                $part->height = $y;

                continue;
            }
            foreach ($cut as $id => $cell) {
                if ($cell->breakToken !== null) {
                    // One line may be higher than the room.
                    $reach = max($reach, min($cell->height, self::contentHeight($cell)) - $y + $open[$id]->top);
                }
            }
            $height = max(0.0, $room, $reach);
            $part->rows[$r] = [$y, $height];
            $part->endsInRow = true;
            $part->height = $y + $height + $gap;
            $states = [];
            foreach ($open as $id => $cell) {
                $states[] = $this->suspend($part, $cell, $cut[$id], $r);
            }

            return new TableBreakToken($r, $states, true, $consumed + $height, 0.0, $isForced);
        }
        $this->fillGroup($part, $grid, $end, $start, $y, $limit, $extra);

        return true;
    }

    /**
     * If a row group with a set height ends above row $r, its rows share what it lacks, as far as
     * the page has room. Like a table's height it counts only when the whole group is on one page.
     *
     * @return float The y at which row $r begins
     */
    private function fillGroup(TablePart $part, TableGrid $grid, int $r, int $start, float $y, float $limit, float $extra): float
    {
        if ($r === $start) {
            return $y;
        }
        [$group, $first, $end] = $grid->groups[$grid->groupOf[$r - 1]];
        $wanted = self::pixels($group->style->height);
        if ($end !== $r || $wanted <= 0 || $first < $start || ($first === $start && $part->startsInRow)) {
            return $y;
        }
        [$top, $height] = $part->rows[$r - 1];
        $has = $top + $height - $part->rows[$first][0];
        $missing = min($wanted - $has, $limit - $extra - $y);
        $free = array_filter(array_slice($part->rows, -($r - $first), null, true), static fn (int $i): bool => ! $part->isSet[$i], ARRAY_FILTER_USE_KEY);
        if ($missing > 0 && $free !== [] && array_sum(array_column($free, 1)) <= 0) {
            // Rows without a set height come first even if they are empty.
            $part->stretch($missing / count($free), array_fill_keys(array_keys($free), true));
        } elseif ($missing > 0) {
            $part->height += $part->spread($first, $r - 1, $has + $missing) - $top - $height;
        }

        return $part->height;
    }

    /**
     * Row $r moves to the next page, and rows above it that must stay with it.
     *
     * @param  array<int, OpenCell>  $open
     */
    private function backUp(TablePart $part, TableGrid $grid, TableShape $shape, int $r, int $start, array $open, bool $atPageTop): ?TableBreakToken
    {
        $at = $r;
        while ($at > $start && $this->avoidBefore($grid, $at)) {
            $at--;
        }
        if ($at === $start) {
            if (! $atPageTop) {
                return null;
            }
            // Keeping them together would leave the page empty.
            $at = $r;
        }

        return $this->breakBefore($part, $shape, $at, $open, false);
    }

    /**
     * Ends the page before row $r. Cells that span over the break are split there.
     *
     * @param  array<int, OpenCell>  $open
     */
    private function breakBefore(TablePart $part, TableShape $shape, int $r, array $open, bool $forced): TableBreakToken
    {
        foreach ($part->cells as [$cell, , $last]) {
            if ($cell->cell->row < $r && $last >= $r) {
                $open[spl_object_id($cell->cell)] = $part->placed($cell);
            }
        }
        $part->cut($r);
        [$top, $height] = $part->rows[array_key_last($part->rows)] ?? [0.0, 0.0];
        $bottom = $top + $height;
        $part->height = $bottom + $shape->spacing[1];
        $states = [];
        foreach ($open as $cell) {
            if ($cell->cell->row < $r) {
                $states[] = $this->suspend($part, $cell, $this->cell($cell, $shape, $bottom - $cell->top, false, 0.0), $r - 1);
            }
        }

        return new TableBreakToken($r, $states, false, 0.0, 0.0, $forced);
    }

    /** Records the part of a cell on this page and says how it goes on. */
    private function suspend(TablePart $part, OpenCell $cell, Fragment $fragment, int $row): OpenCell
    {
        $isMoved = $fragment->moveToNextPage;
        if ($isMoved) {
            $fragment = new Fragment($cell->box, width: $fragment->width, isFirst: $cell->isFresh());
        }
        $fragment->isLast = false;
        $part->cells[] = [$cell, $fragment, $row, 0.0];

        return new OpenCell(
            $cell->cell,
            $cell->box,
            $isMoved ? $cell->token ?? new BreakToken(0) : $fragment->breakToken,
            ! $isMoved && $fragment->breakToken === null,
        );
    }

    private function cell(OpenCell $cell, TableShape $shape, float $available, bool $atPageTop, float $reserve): Fragment
    {
        $width = $shape->cellWidth($cell->cell);
        if ($cell->isDone) {
            return new Fragment($cell->box, width: $width, isFirst: false);
        }

        return $this->blocks->layoutCell($cell->box, $width, new Constraints($shape->contentWidth(), $available, $atPageTop, $reserve), $cell->token);
    }

    /**
     * The height that the row and the cells in it ask for. Percentages count as auto.
     *
     * @param  array<int, OpenCell>  $cells
     * @param  float  $y  Top of the row
     */
    private function leastRowHeight(Box $row, array $cells, float $y): float
    {
        $least = self::pixels($row->style->height);
        foreach ($cells as $cell) {
            // A cell of several rows gives its own height to the last one, as far as it is missing.
            $height = self::setHeight($cell->box->style);
            if ($height > 0 && $cell->isFresh()) {
                $least = max($least, $height - $y + $cell->top);
            }
        }

        return $least;
    }

    /** The border-box height set for a cell, or 0 */
    private static function setHeight(ComputedStyle $style): float
    {
        $height = self::pixels($style->height);
        $edges = $style->borderTopWidth + $style->borderBottomWidth + $style->paddingTop->px + $style->paddingBottom->px;

        return $height <= 0 || $style->borderBox ? $height : $height + $edges;
    }

    private function hasSetHeight(TableGrid $grid, int $r): bool
    {
        return self::pixels($grid->rows[$r]->style->height) > 0
            || array_any($grid->cells[$r], static fn (TableCell $cell): bool => $cell->rowSpan === 1 && self::pixels($cell->box->style->height) > 0);
    }

    /**
     * The rows that take a table's extra height: those between header and footer, if there are any,
     * of these the ones in groups without a set height, of these the ones without a set height, and
     * of these the ones with cells, always if there are any.
     *
     * @return non-empty-array<int, true>
     */
    private function growing(TableGrid $grid, TablePart $part): array
    {
        $all = array_fill_keys(array_keys($part->rows), true);
        $end = count($grid->rows) - $grid->footRows;
        $between = array_filter($all, static fn (int $r): bool => $r >= $grid->headRows && $r < $end, ARRAY_FILTER_USE_KEY) ?: $all;
        $free = array_filter($between, static fn (int $r): bool => self::pixels($grid->groups[$grid->groupOf[$r]][0]->style->height) <= 0, ARRAY_FILTER_USE_KEY) ?: $between;
        $rows = array_filter($free, static fn (int $r): bool => ! $part->isSet[$r], ARRAY_FILTER_USE_KEY) ?: $free;
        $rows = array_filter($rows, static fn (int $r): bool => $grid->cells[$r] !== [], ARRAY_FILTER_USE_KEY) ?: $rows;

        return $rows === [] ? throw new \LogicException('A table without rows cannot be stretched.') : $rows;
    }

    /** @param bool $isEmpty Then max-height counts, as there are no rows that need more. */
    private function wantedHeight(ComputedStyle $style, TableShape $shape, bool $isEmpty = false): float
    {
        $edges = $style->borderBox ? 0.0 : $shape->edges[0] + $shape->edges[2];
        $height = self::pixels($style->height);
        if ($isEmpty && $style->maxHeight !== null && $style->maxHeight->percent === 0.0) {
            $height = min($height, $style->maxHeight->px);
        }

        return max($height, self::pixels($style->minHeight)) + $edges;
    }

    private static function pixels(?\Papyrus\Style\Length $length): float
    {
        return $length === null || $length->percent !== 0.0 ? 0.0 : $length->px;
    }

    /**
     * How far down cells on the baseline move so that their first lines meet, and the height that takes.
     *
     * @param  array<int, Fragment>  $placed
     * @param  array<int, OpenCell>  $cells
     * @return array{array<int, float>, float}
     */
    private function baselines(array $placed, array $cells): array
    {
        $baselines = [];
        foreach ($placed as $id => $fragment) {
            if ($cells[$id]->cell->rowSpan === 1 && $fragment->isFirst && ! in_array($fragment->box->style->verticalAlign, ['top', 'middle', 'bottom'], true)) {
                $baselines[$id] = self::baseline($fragment);
            }
        }
        $baselines = array_filter($baselines, is_float(...));
        if ($baselines === []) {
            return [[], 0.0];
        }
        $lowest = max($baselines);
        $height = 0.0;
        $shifts = [];
        foreach ($baselines as $id => $baseline) {
            $shifts[$id] = $lowest - $baseline;
            $height = max($height, $shifts[$id] + $placed[$id]->height);
        }

        return [$shifts, $height];
    }

    /** The baseline of the first line in a fragment, from its top. */
    private static function baseline(Fragment $fragment): ?float
    {
        if ($fragment->lines !== []) {
            return self::topOf($fragment) + $fragment->lines[0]->y + $fragment->lines[0]->baseline;
        }
        foreach ($fragment->children as $child) {
            $baseline = self::baseline($child);
            if ($baseline !== null) {
                return $child->y + $baseline;
            }
        }

        return null;
    }

    private static function topOf(Fragment $fragment): float
    {
        // Percentage padding is rare enough to be ignored here.
        return $fragment->isFirst ? $fragment->box->style->borderTopWidth + $fragment->box->style->paddingTop->px : 0.0;
    }

    /** Where the content of a split cell ends. */
    private static function contentHeight(Fragment $fragment): float
    {
        $height = 0.0;
        foreach ($fragment->lines as $line) {
            $height = max($height, self::topOf($fragment) + $line->y + $line->height);
        }
        foreach ([...$fragment->children, ...$fragment->floats] as $child) {
            $height = max($height, $child->y + ($child->isLast ? $child->height : self::contentHeight($child)));
        }

        return $height;
    }

    private function forcedBefore(TableGrid $grid, int $r): bool
    {
        return in_array('page', $this->breaks($grid, $r), true);
    }

    private function avoidBefore(TableGrid $grid, int $r): bool
    {
        return in_array('avoid', $this->breaks($grid, $r), true)
            || ($grid->groupOf[$r - 1] === $grid->groupOf[$r] && $grid->groups[$grid->groupOf[$r]][0]->style->breakInside === 'avoid');
    }

    /** @return list<string> all break values between this row and the one before it */
    private function breaks(TableGrid $grid, int $r): array
    {
        $values = [$grid->rows[$r - 1]->style->breakAfter, $grid->rows[$r]->style->breakBefore];
        if ($grid->groupOf[$r - 1] !== $grid->groupOf[$r]) {
            $values[] = $grid->groups[$grid->groupOf[$r - 1]][0]->style->breakAfter;
            $values[] = $grid->groups[$grid->groupOf[$r]][0]->style->breakBefore;
        }

        return $values;
    }

    /** Gives cells their final height and place, with the backgrounds of rows and columns below them. */
    private function finish(Fragment $holder, Box $table, TableShape $shape, TablePart $part, float $y): void
    {
        $grid = $this->models->grid($table);
        $cells = [];
        $backgrounds = [];
        // One for all the stand-ins below: a table may have tens of thousands of rows with a mark.
        $plain = new ComputedStyle(display: 'block');
        foreach ($part->rows as $r => [$top, $rowHeight]) {
            Budget::check();
            $holder->height = max($holder->height, $y + $top + $rowHeight);
            $isStart = $r !== array_key_first($part->rows) || ! $part->startsInRow;
            $group = $grid->groups[$grid->groupOf[$r]];
            foreach ($isStart ? ($r === $group[1] ? [$group[0], $grid->rows[$r]] : [$grid->rows[$r]]) : [] as $box) {
                if ($box->id !== null || ($box->notes->marks ?? []) !== []) {
                    // Rows have no fragment of their own, but links may lead to them.
                    $target = new Box(BoxKind::Block, $plain);
                    $target->id = $box->id;
                    $target->notes = $box->notes;
                    $holder->children[] = new Fragment($target, y: $y + $top, width: $shape->contentWidth());
                }
            }
        }
        // In the order of the document, which is the order text is read out in.
        usort($part->cells, static fn (array $a, array $b): int => [$a[0]->cell->row, $a[0]->cell->column] <=> [$b[0]->cell->row, $b[0]->cell->column]);
        foreach ($part->cells as [$open, $fragment, $last, $shift]) {
            $cell = $open->cell;
            $style = $fragment->box->style;
            $natural = $fragment->height;
            [$lastTop, $lastHeight] = $part->rows[$last];
            $top = $part->placed($open)->top;
            $fragment->x = $shape->cellLeft($cell);
            $fragment->y = $y + $top;
            $fragment->height = $lastTop + $lastHeight - $top;
            $free = $fragment->height - $natural;
            if ($open->isFresh() && $fragment->isLast) {
                self::moveDown($fragment, match ($style->verticalAlign) {
                    'top' => 0.0,
                    'middle' => max(0.0, $free / 2),
                    'bottom' => max(0.0, $free),
                    default => $shift,
                });
            }
            if (! $style->emptyCells && ! $style->borderCollapse && $fragment->box->children === []) {
                if ($fragment->box->id === null && ($fragment->box->notes->marks ?? []) === []) {
                    continue;
                }
                $target = new Box(BoxKind::Block, $plain);
                $target->id = $fragment->box->id;
                $target->notes = $fragment->box->notes;
                $cells[] = new Fragment($target, $fragment->x, $fragment->y, $fragment->width, isFirst: $fragment->isFirst);

                continue;
            }
            $cells[] = $fragment;
            $columns = $grid->columnBoxes[$cell->column] ?? [null, null];
            // The backgrounds of relative rows and groups move with their cells.
            $shifts = $fragment->box->notes->shifts ?? [];
            foreach ([$columns[1], $columns[0], $grid->groups[$grid->groupOf[$cell->row]][0], $grid->rows[$cell->row]] as $level => $box) {
                $layer = $box === null ? null : $this->models->layer($box->style, match (true) {
                    $shifts === [] || $level < 2 => [],
                    $level === 3 => $shifts,
                    default => array_values(array_filter($shifts, static fn (Placement $shift): bool => $shift === $box->style->placement)),
                });
                if ($layer !== null) {
                    $backgrounds[$level][] = new Fragment($layer, $fragment->x, $fragment->y, $fragment->width, $fragment->height);
                }
            }
        }
        ksort($backgrounds);
        foreach ($backgrounds as $level) {
            array_push($holder->children, ...self::merge($level, $shape->rtl));
        }
        array_push($holder->children, ...$cells);
    }

    /**
     * Joins neighbouring parts of one background, so that no hairline shows between them.
     *
     * @param  list<Fragment>  $fragments  Those of a row in the order of its columns
     * @return list<Fragment>
     */
    private static function merge(array $fragments, bool $rtl): array
    {
        $rows = [];
        foreach ($fragments as $fragment) {
            $last = $rows[count($rows) - 1] ?? null;
            if ($last !== null && $last->box === $fragment->box && abs($last->y - $fragment->y) < 1e-6 && abs($last->height - $fragment->height) < 1e-6
                && abs($rtl ? $fragment->x + $fragment->width - $last->x : $last->x + $last->width - $fragment->x) < 1e-6) {
                $last->x = min($last->x, $fragment->x);
                $last->width += $fragment->width;
            } else {
                $rows[] = $fragment;
            }
        }
        $result = [];
        foreach ($rows as $fragment) {
            $last = $result[count($result) - 1] ?? null;
            if ($last !== null && $last->box === $fragment->box && abs($last->x - $fragment->x) < 1e-6 && abs($last->width - $fragment->width) < 1e-6
                && abs($last->y + $last->height - $fragment->y) < 1e-6) {
                $last->height += $fragment->height;
            } else {
                $result[] = $fragment;
            }
        }

        return $result;
    }

    private static function moveDown(Fragment $fragment, float $distance): void
    {
        if ($distance <= 0) {
            return;
        }
        foreach ($fragment->lines as $line) {
            $line->y += $distance;
        }
        foreach ([...$fragment->children, ...$fragment->floats] as $child) {
            $child->y += $distance;
        }
    }

    /**
     * Where a repeated header or footer meets a row that is not its neighbour in the table, the
     * border between them may be wider than the one that row has left room for.
     *
     * @param  int  $line  The line at the edge of the header or footer
     * @param  int  $own  The row's own line, which is not drawn when the row is cut there
     */
    private static function jointGap(TableBorders $borders, TableGrid $grid, int $line, int $own, bool $isCut): float
    {
        $gap = 0.0;
        for ($c = 0; $c < $grid->columns && ($line !== $own || $isCut); $c++) {
            $a = $borders->across($line, $c);
            $b = $borders->across($own, $c);
            $gap = max($gap, $isCut ? $borders->width($a) / 2 : ($borders->width($borders->stronger($a, $b)) - $borders->width($b)) / 2);
        }

        return $gap;
    }

    /**
     * The collapsed borders of the rows on this page. Stronger lines are painted later, so that
     * they stay whole where lines meet.
     *
     * @param  list<array{float, TablePart}>  $parts
     * @return list<Fragment>
     */
    private function lines(TableBorders $borders, TableGrid $grid, TableShape $shape, array $parts): array
    {
        if ($grid->columns === 0 || $parts === []) {
            return [];
        }
        /** @var array<int, array{int, float, float}> $rows number, top and bottom */
        $rows = [];
        /** @var array<int, true> $cutBelow lines that have a cut row below them, and above them */
        $cutBelow = $cutAbove = [];
        foreach ($parts as [$y, $part]) {
            if ($part->startsInRow) {
                $cutBelow[count($rows)] = true;
            }
            if ($part->endsInRow) {
                $cutAbove[count($rows) + count($part->rows)] = true;
            }
            foreach ($part->rows as $r => [$top, $height]) {
                $rows[] = [$r, $y + $top, $y + $top + $height];
            }
        }
        $count = count($rows);
        $x = $shape->lines();
        // The line above each row, and the one below the last
        $across = [];
        for ($i = 0; $i <= $count; $i++) {
            $line = [];
            for ($c = 0; $c < $grid->columns; $c++) {
                $above = $i === 0 || isset($cutAbove[$i]) ? TableBorders::NONE : $borders->across($rows[$i - 1][0] + 1, $c);
                $below = $i === $count || isset($cutBelow[$i]) ? TableBorders::NONE : $borders->across($rows[$i][0], $c);
                $line[] = match (true) {
                    $above === $below, $below === TableBorders::NONE => $above,
                    $above === TableBorders::NONE => $below,
                    default => $borders->stronger($above, $below),
                };
            }
            $across[] = $line;
        }

        /** @var list<array{int, Fragment}> $lines */
        $lines = [];
        $half = static fn (int ...$sides): float => max(0.0, ...array_map($borders->width(...), $sides)) / 2;
        for ($c = 0; $c <= $grid->columns; $c++) {
            Budget::check();
            for ($i = 0; $i < $count; $i = $j) {
                $j = $i + 1;
                $border = $borders->down($rows[$i][0], $c);
                if (! $borders->isDrawn($border)) {
                    continue;
                }
                while ($j < $count && $borders->down($rows[$j][0], $c) === $border) {
                    $j++;
                }
                $top = $rows[$i][1] - $half($across[$i][$c - 1] ?? 0, $across[$i][$c] ?? 0);
                $bottom = $rows[$j - 1][2] + $half($across[$j][$c - 1] ?? 0, $across[$j][$c] ?? 0);
                $width = $borders->width($border);
                $lines[] = [$border, new Fragment($borders->box($border, false), $x[$c] - $width / 2, $top, $width, $bottom - $top)];
            }
        }
        foreach ($across as $i => $line) {
            Budget::check();
            $isUnderHeader = $i > 0 && $i < $count && $rows[$i - 1][0] === $grid->headRows - 1;
            $y = $i < $count && ! $isUnderHeader ? $rows[$i][1] : $rows[$i - 1][2];
            $above = $rows[$i - 1][0] ?? -1;
            $below = $rows[$i][0] ?? -1;
            for ($c = 0; $c < $grid->columns; $c = $end) {
                $end = $c + 1;
                $border = $line[$c];
                if (! $borders->isDrawn($border)) {
                    continue;
                }
                while ($end < $grid->columns && $line[$end] === $border) {
                    $end++;
                }
                [$from, $to] = $shape->rtl ? [$end, $c] : [$c, $end];
                $left = $x[$from] - $half($borders->down($above, $from), $borders->down($below, $from));
                $right = $x[$to] + $half($borders->down($above, $to), $borders->down($below, $to));
                $width = $borders->width($border);
                $lines[] = [$border, new Fragment($borders->box($border, true), $left, $y - $width / 2, $right - $left, $width)];
            }
        }
        usort($lines, static fn (array $a, array $b): int => $borders->compare($a[0], $b[0]));

        return array_column($lines, 1);
    }
}
