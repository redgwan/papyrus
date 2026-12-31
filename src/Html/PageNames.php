<?php

declare(strict_types=1);

namespace Papyrus\Html;

use Closure;
use Papyrus\Budget;
use Papyrus\Diagnostics\Warnings;
use Papyrus\Layout\Box;
use Papyrus\Layout\BoxKind;
use Papyrus\Style\ComputedStyle;

/**
 * Breaks the page wherever the "page" property changes (CSS Paged Media 3, "Using named pages").
 * Layout then sees an ordinary forced break, and Layout\PageTurns finds the name that follows it.
 */
final class PageNames
{
    /** @var \WeakMap<ComputedStyle, ComputedStyle> a style => the same with a break before */
    private \WeakMap $broken;

    /**
     * @param  Closure(ComputedStyle, array<string, mixed>): ComputedStyle  $restyle
     * @param  Closure(Box, Box): Box  $replaced  Told of a box and of the one that takes its place
     */
    public function __construct(private readonly Closure $restyle, private readonly Closure $replaced, private readonly Warnings $warnings)
    {
        $this->broken = new \WeakMap;
    }

    public function apply(Box $root): Box
    {
        $this->visit($root, '');

        return $root;
    }

    /**
     * @param  string  $name  Of the page the box is on unless it says otherwise
     * @return array{string, string} the names its first and its last box ask for
     */
    private function visit(Box $box, string $name): array
    {
        Budget::check();
        $name = $box->style->placement->page ?? $name;
        if ($box->style->display === 'table-row') {
            $this->ignore($box->children);

            return [$name, $name];
        }
        if ($box->children === [] || $box->hasInlineChildren()) {
            $this->ignore($box->children);

            return [$name, $name];
        }
        $start = $end = null;
        foreach ($box->children as $i => $child) {
            if (in_array($child->style->display, ['table-header-group', 'table-footer-group', 'table-column', 'table-column-group'], true)) {
                // They stand on every page of the table.
                $this->ignore([$child]);

                continue;
            }
            [$first, $last] = $this->visit($child, $name);
            if ($end !== null && $first !== $end && $child->style->breakBefore !== 'page') {
                $style = $this->broken[$child->style] ??= ($this->restyle)($child->style, ['breakBefore' => 'page']);
                $box->children[$i] = ($this->replaced)($child, $child->withStyle($style));
            }
            $start ??= $first;
            $end = $last;
        }

        return [$start ?? $name, $end ?? $name];
    }

    /**
     * Boxes beside the flow of the page, in floats and cells, choose no page.
     *
     * @param  list<Box>  $boxes
     */
    private function ignore(array $boxes): void
    {
        while (($box = array_pop($boxes)) !== null) {
            Budget::check();
            if ($box->kind === BoxKind::Text) {
                continue;
            }
            if ($box->kind !== BoxKind::Inline && ($box->style->placement->page ?? null) !== null) {
                $this->warnings->add('Ignored "page" in a table cell, a repeated header or footer row, or a float: only what stands in the flow of the page can choose one');

                return;
            }
            array_push($boxes, ...$box->children);
        }
    }
}
