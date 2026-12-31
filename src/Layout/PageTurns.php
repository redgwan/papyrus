<?php

declare(strict_types=1);

namespace Papyrus\Layout;

use Papyrus\Style\Side;

/**
 * What the boxes that meet at a page break ask of the next page: its name, whether it must be a
 * left or a right one, and whether a box that sets the name begins there. Names change only at forced breaks, see Html\PageNames.
 */
final readonly class PageTurns
{
    public function __construct(private Box $root, private TableModels $tables)
    {
    }

    /** @return array{string, Side|null} for the first page */
    public function first(): array
    {
        return [self::name($this->root, '')[0], self::before($this->root)];
    }

    /** @return array{string, Side|null, bool}|null null when nothing changes */
    public function after(BreakToken $token): ?array
    {
        $box = $this->root;
        $name = $box->style->placement->page ?? '';
        while ($token->forced) {
            if ($token instanceof TableBreakToken) {
                return $token->isRowSplit ? null : $this->row($box, $token->row, $name);
            }
            $child = $box->children[$token->child] ?? null;
            if ($child === null || $box->hasInlineChildren()) {
                return null;
            }
            if ($token->inner === null) {
                $above = $box->children[$token->child - 1] ?? null;

                [$name, $begins] = self::name($child, $name);

                return [$name, self::before($child) ?? ($above === null ? null : self::behind($above)), $begins];
            }
            $name = $child->style->placement->page ?? $name;
            $box = $child;
            $token = $token->inner;
        }

        return null;
    }

    /** @return array{string, Side|null, bool}|null */
    private function row(Box $table, int $row, string $name): ?array
    {
        $grid = $this->tables->grid($table);
        $box = $grid->rows[$row] ?? null;
        if ($box === null) {
            return null;
        }
        $above = $grid->rows[$row - 1] ?? null;
        $group = $grid->groups[$grid->groupOf[$row]];
        $side = $box->style->placement?->sideBefore;
        if ($group[1] === $row) {
            $side ??= $group[0]->style->placement?->sideBefore;
            $side ??= $above === null ? null : $grid->groups[$grid->groupOf[$row - 1]][0]->style->placement?->sideAfter;
        }

        $own = $box->style->placement->page ?? null;
        $around = $group[0]->style->placement->page ?? null;

        return [
            $own ?? $around ?? $name,
            $side ?? $above?->style->placement?->sideAfter,
            $own !== null || ($around !== null && $group[1] === $row),
        ];
    }

    /**
     * The name that a box begins with, and whether it or one inside it sets that name.
     *
     * @return array{string, bool}
     */
    private static function name(Box $box, string $name): array
    {
        $begins = false;
        for (; $box !== null; $box = self::edge($box, true)) {
            $own = $box->style->placement->page ?? null;
            $begins = $begins || $own !== null;
            $name = $own ?? $name;
        }

        return [$name, $begins];
    }

    /** Of several sides the last one in the flow wins, which before a box is the innermost. */
    private static function before(Box $box): ?Side
    {
        $side = null;
        for (; $box !== null; $box = self::edge($box, true)) {
            $side = $box->style->placement->sideBefore ?? $side;
        }

        return $side;
    }

    /** And after one, the outermost. */
    private static function behind(Box $box): ?Side
    {
        for (; $box !== null; $box = self::edge($box, false)) {
            $side = $box->style->placement?->sideAfter;
            if ($side !== null) {
                return $side;
            }
        }

        return null;
    }

    private static function edge(Box $box, bool $first): ?Box
    {
        if ($box->children === [] || $box->hasInlineChildren() || $box->style->display === 'table-row') {
            return null;
        }
        if ($box->style->display !== 'table') {
            return $box->children[$first ? 0 : count($box->children) - 1];
        }
        $isBody = static fn (Box $child): bool => $child->style->display === 'table-row-group';
        $isGroup = static fn (Box $child): bool => ! str_starts_with($child->style->display, 'table-column');
        $children = $first ? $box->children : array_reverse($box->children);

        return array_find($children, $isBody) ?? array_find($children, $isGroup);
    }
}
