<?php

declare(strict_types=1);

namespace Papyrus\Html;

use Papyrus\Budget;
use Papyrus\Layout\Box;
use Papyrus\Layout\BoxKind;
use Papyrus\Style\ComputedStyle;
use Papyrus\Style\Length;

/**
 * Adds the table boxes a document leaves out (CSS Tables 3, "Fixup") and brings each table into
 * the one shape that layout expects:
 *
 *     table: columns and column groups, the header group, row groups, the footer group
 *     row group: rows; row: cells
 *
 * Captions move out of the table, into a block around both.
 */
final class TableFixup
{
    private const array ROW_GROUPS = ['table-row-group', 'table-header-group', 'table-footer-group'];

    private const array COLUMNS = ['table-column', 'table-column-group'];

    /** @var \WeakMap<ComputedStyle, array<string, ComputedStyle>> parent style => display => style */
    private \WeakMap $styles;

    /**
     * @param  \Closure(string, ComputedStyle): ComputedStyle  $compute  the style of an anonymous box
     * @param  \Closure(ComputedStyle, array<string, mixed>): ComputedStyle  $restyle
     * @param  \Closure(list<Box>): bool  $matters  whether inline content must be kept
     * @param  \Closure(ComputedStyle, list<Box>): list<Box>  $normalize  makes the children of a block
     */
    public function __construct(
        private readonly \Closure $compute,
        private readonly \Closure $restyle,
        private readonly \Closure $matters,
        private readonly \Closure $normalize,
    ) {
        $this->styles = new \WeakMap;
    }

    /** Whether a box with this style holds rows, cells or columns rather than ordinary content. */
    public function holdsParts(ComputedStyle $style): bool
    {
        return $style->display === 'table' || $style->display === 'table-row'
            || in_array($style->display, self::ROW_GROUPS, true) || in_array($style->display, self::COLUMNS, true);
    }

    /**
     * The children with missing table boxes added.
     *
     * @param  list<Box>  $children
     * @return list<Box>
     */
    public function children(ComputedStyle $style, array $children): array
    {
        $display = $style->display;
        if ($display === 'table-column') {
            return [];
        }
        if ($display === 'table-column-group') {
            return array_values(array_filter($children, static fn (Box $box): bool => $box->style->display === 'table-column'));
        }
        if ($display === 'table-row') {
            return $this->gather($style, $children, ['table-cell'], 'table-cell');
        }
        if (in_array($display, self::ROW_GROUPS, true)) {
            return $this->gather($style, $children, ['table-row'], 'table-row');
        }
        if ($display === 'table') {
            $children = $this->gather($style, $children, [...self::ROW_GROUPS, ...self::COLUMNS, 'table-row', 'table-caption'], 'table-row');

            return $this->gather($style, $children, [...self::ROW_GROUPS, ...self::COLUMNS, 'table-caption'], 'table-row-group');
        }
        if (! array_any($children, static fn (Box $box): bool => self::isPart($box))) {
            return $children;
        }

        return $this->strays($style, $children);
    }

    /**
     * A finished table, inside a block with its captions if it has any.
     *
     * @param  ComputedStyle  $parent  Of the containing block, which says where the table stands in it
     */
    public function wrap(Box $table, ComputedStyle $parent): Box
    {
        Budget::needItems(count($table->children));
        $parts = ['columns' => [], 'head' => [], 'body' => [], 'foot' => [], 'top' => [], 'bottom' => []];
        foreach ($table->children as $child) {
            $display = $child->style->display;
            $at = match (true) {
                $display === 'table-caption' => $child->style->captionSide,
                in_array($display, self::COLUMNS, true) => 'columns',
                $display === 'table-header-group' && $parts['head'] === [] => 'head',
                $display === 'table-footer-group' && $parts['foot'] === [] => 'foot',
                default => 'body',
            };
            if ($at === 'body' && $display !== 'table-row-group') {
                // Only the first header and the first footer are special.
                $child = $child->withStyle(($this->restyle)($child->style, ['display' => 'table-row-group']));
            }
            $parts[$at][] = $child;
        }
        $table->children = [...$parts['columns'], ...$parts['head'], ...$parts['body'], ...$parts['foot']];
        if ($parts['top'] === [] && $parts['bottom'] === []) {
            return $table;
        }

        $style = $table->style;
        $zero = new Length(0);
        $inner = $table->withStyle(($this->restyle)($style, [
            'marginTop' => $zero, 'marginBottom' => $zero, 'breakBefore' => 'auto', 'breakAfter' => 'auto',
            'opacity' => 1.0, 'transform' => [], 'blendMode' => 'normal', 'placement' => null,
        ]));
        $inner->id = $inner->link = null;
        $inner->isBody = false;
        $wrapper = new Box(BoxKind::Block, ($this->restyle)($this->anonymous($style, 'block'), [
            'marginTop' => $style->marginTop, 'marginBottom' => $style->marginBottom,
            'breakBefore' => $style->breakBefore, 'breakAfter' => $style->breakAfter,
            // Effects take the captions along.
            'blendMode' => $style->blendMode, 'opacity' => $style->opacity, 'transform' => $style->transform, 'transformOrigin' => $style->transformOrigin,
            'direction' => $parent->direction, 'textAlign' => $parent->textAlign,
            'placement' => $style->placement,
        ]));
        $wrapper->id = $table->id;
        $wrapper->link = $table->link;
        $wrapper->isBody = $table->isBody;
        $wrapper->children = [...$parts['top'], $inner, ...$parts['bottom']];

        return $wrapper;
    }

    private static function isPart(Box $box): bool
    {
        return $box->kind === BoxKind::Block && str_starts_with($box->style->display, 'table-');
    }

    /**
     * Wraps runs of children that are not among the allowed kinds.
     *
     * @param  list<Box>  $children
     * @param  list<string>  $allowed
     * @return list<Box>
     */
    private function gather(ComputedStyle $style, array $children, array $allowed, string $wrapper): array
    {
        Budget::needItems(count($children));
        $result = [];
        $run = [];
        $finish = function () use (&$result, &$run, $style, $wrapper): void {
            Budget::check();
            if (($this->matters)($run)) {
                $box = new Box(BoxKind::Block, $this->anonymous($style, $wrapper));
                $box->children = $wrapper === 'table-cell'
                    ? ($this->normalize)($box->style, $this->children($box->style, $run))
                    : $this->children($box->style, $run);
                $result[] = $box;
            }
            $run = [];
        };
        foreach ($children as $child) {
            if ($child->kind === BoxKind::Block && in_array($child->style->display, $allowed, true)) {
                $finish();
                $result[] = $child;
            } else {
                $run[] = $child;
            }
        }
        $finish();

        return $result;
    }

    /**
     * Puts table parts that stand outside a table into an anonymous one.
     *
     * @param  list<Box>  $children
     * @return list<Box>
     */
    private function strays(ComputedStyle $style, array $children): array
    {
        $result = [];
        /** @var list<Box> $run */
        $run = [];
        /** @var list<Box> $blank white space that may stand between two parts */
        $blank = [];
        $finish = function () use (&$result, &$run, &$blank, $style): void {
            if ($run !== []) {
                $table = new Box(BoxKind::Block, $this->anonymous($style, 'table'));
                $table->children = $this->children($table->style, $run);
                $result[] = $this->wrap($table, $style);
            }
            array_push($result, ...$blank);
            $run = $blank = [];
        };
        foreach ($children as $child) {
            if (self::isPart($child)) {
                array_push($run, ...$blank);
                $run[] = $child;
                $blank = [];
            } elseif ($run !== [] && $child->kind !== BoxKind::Block && ! ($this->matters)([$child])) {
                $blank[] = $child;
            } else {
                $finish();
                $result[] = $child;
            }
        }
        $finish();

        return $result;
    }

    private function anonymous(ComputedStyle $parent, string $display): ComputedStyle
    {
        $this->styles[$parent] ??= [];

        return $this->styles[$parent][$display] ??= ($this->compute)("display: $display", $parent);
    }
}
