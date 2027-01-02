<?php

declare(strict_types=1);

namespace Papyrus\Layout;

use Papyrus\Budget;
use Papyrus\Diagnostics\Warnings;
use Papyrus\Style\ComputedStyle;
use Papyrus\Style\Length;
use Papyrus\Style\Placement;

/**
 * Takes the finished fragments of each page, shifts what is relative, and lays out what is
 * absolute or fixed. One instance serves one run over the pages: it holds what waits for later
 * ones, and nothing that a discarded layout saw. See docs/adr/0027.
 *
 * Places are in the coordinates of the page area until a fragment is added to its parent.
 */
final class Positioner
{
    private const float EPSILON = 0.01;

    /** Pages that a box may lie below the one that decides its place */
    private const int MAX_PAGES_DOWN = 50;

    /** @var list<Waiting> For pages to come */
    private array $waiting = [];

    /** @var array<int, array<int, Waiting>> For this page, by the containing block they are in */
    private array $due = [];

    /** @var \WeakMap<object, float> Height of the parts of each containing block on earlier pages */
    private \WeakMap $consumed;

    /** @var \WeakMap<Box, array{float, float, bool}> Static positions of fixed boxes, once seen */
    private \WeakMap $statics;

    /** @var \WeakMap<Box, true> Fixed boxes shown on an earlier page */
    private \WeakMap $shown;

    /** @var \WeakMap<Box, true> Fixed boxes on this page already */
    private \WeakMap $placed;

    /** @var \WeakMap<Box, array{array<string, mixed>, Box}> Boxes with lengths resolved against their containing block */
    private \WeakMap $resolved;

    /** @var \WeakMap<Box, array{float, float, float}> Width of padding boxes and the two content widths */
    private \WeakMap $contentWidths;

    /** @var \WeakMap<Box, array{list<array{Box, Box|null, bool}>, \WeakMap<Box, list<Placement>>, bool}> What the lines of a block have to be read for */
    private \WeakMap $inline;

    private BlockLayout $layout;

    private float $width = 0.0;

    private float $height = 0.0;

    /**
     * @param  bool  $onePage  A header, footer or margin box: nothing is split or carried on
     */
    public function __construct(
        private readonly TableModels $models,
        private readonly Warnings $warnings,
        private readonly Box $root,
        private readonly bool $onePage = false,
    ) {
        $this->consumed = new \WeakMap;
        $this->statics = new \WeakMap;
        $this->shown = new \WeakMap;
        $this->placed = new \WeakMap;
        $this->resolved = new \WeakMap;
        $this->contentWidths = new \WeakMap;
        $this->inline = new \WeakMap;
    }

    /** Whether there is more to show on a further page. */
    public function isWaiting(): bool
    {
        return $this->waiting !== [];
    }

    /**
     * @param  Fragment  $root  The page as laid out; its x is taken from its margin
     * @return Fragment The page with everything in its place
     */
    public function page(Fragment $root, BlockLayout $layout, float $width, float $height): Fragment
    {
        $this->layout = $layout;
        $layout->onPage($width, $height);
        $this->width = $width;
        $this->height = $height;
        $this->placed = new \WeakMap;
        $this->due = [];
        foreach ($this->waiting as $waiting) {
            $this->due[$waiting->key === null ? 0 : spl_object_id($waiting->key)][] = $waiting;
        }
        $this->waiting = [];

        $area = new Containing(null, 0.0, 0.0, $width, $height, definite: $height, rtl: $this->root->style->direction === 'rtl');
        $left = $this->root->style->marginLeft?->resolve($width) ?? 0.0;
        $top = $root->y;
        $goesOn = $root->breakToken !== null;
        $root = $this->visit($root, $left, $top, $width, $height, $area, $area);

        $added = [];
        // Those whose containing block has no part in the flow here, the page area among them. The
        // parts of boxes go first, as the containing block of what waits may stand in one. Laying
        // one out may take up others that are due.
        $parts = [];
        foreach ($this->due as $key => $list) {
            foreach ($list as $i => $waiting) {
                if ($waiting->staticX === null && ($waiting->bottom === null || $waiting->key === null)) {
                    $parts[] = [$key, $i, $waiting];
                }
            }
        }
        foreach ($parts as [$key, $i, $waiting]) {
            if (isset($this->due[$key][$i])) {
                unset($this->due[$key][$i]);
                $this->resume($waiting, $waiting->key === null ? $area : null, $added);
            }
        }
        $due = $this->due;
        $this->due = [];
        foreach ($due as $list) {
            foreach ($list as $waiting) {
                if ($waiting->staticX === null) {
                    $this->resume($waiting, $waiting->key === null ? $area : null, $added);
                } elseif ($goesOn || $this->waiting !== []) {
                    $this->waiting[] = $waiting;
                } else {
                    // Its containing block has no further part after all: it stays where it stood.
                    $waiting->staticY = min($height, $waiting->staticY);
                    $this->resume($waiting, $area, $added);
                }
            }
        }
        $fixed = [];
        foreach ($this->root->notes->fixed ?? [] as $holder) {
            Budget::check();
            $box = $holder->children[0] ?? null;
            if ($box === null || isset($this->placed[$box])) {
                continue;
            }
            [$x, $y, $rtl] = $this->statics[$box] ?? [0.0, 0.0, false];
            $this->fixed($box, $area, $x, $y, $rtl, $fixed);
        }
        if ($added !== [] || $fixed !== []) {
            $root = clone $root;
            $root->floats = [...$this->relative($fixed, $left, $top), ...$root->floats, ...$this->relative($added, $left, $top)];
        }

        return $root;
    }

    /**
     * @param  list<Fragment>  $fragments  In page coordinates
     * @return list<Fragment> Relative to a border box at ($x, $y)
     */
    private function relative(array $fragments, float $x, float $y): array
    {
        foreach ($fragments as $fragment) {
            $fragment->x -= $x;
            $fragment->y -= $y;
        }

        return $fragments;
    }

    /**
     * @param  float  $x  Left edge of the fragment's border box
     * @param  float  $container  Width of the containing block's content box
     * @param  float|null  $containerHeight  Its height, where a percentage can refer to it
     * @param  Containing  $absolute  For absolute boxes
     * @param  Containing  $fixed  For fixed boxes
     * @return Fragment The fragment itself when nothing changed in it, else a copy
     */
    private function visit(Fragment $fragment, float $x, float $y, float $container, ?float $containerHeight, Containing $absolute, Containing $fixed): Fragment
    {
        Budget::check();
        $box = $fragment->box;
        $style = $box->style;
        $placement = $style->placement;
        $original = $fragment;

        [$dx, $dy] = $this->offset($box, $container, $containerHeight);
        if ($dx !== 0.0 || $dy !== 0.0) {
            $fragment = clone $fragment;
            $fragment->x += $dx;
            $fragment->y += $dy;
            $x += $dx;
            $y += $dy;
        }

        $paddingLeft = $style->paddingLeft->resolve($container);
        $borderTop = $fragment->isFirst ? $style->borderTopWidth : 0.0;
        $contentLeft = $x + $style->borderLeftWidth + $paddingLeft;
        $contentTop = $y + ($fragment->isFirst ? $borderTop + $style->paddingTop->resolve($container) : 0.0);
        $contentWidth = max(0.0, $fragment->width - $style->borderLeftWidth - $style->borderRightWidth
            - $paddingLeft - $style->paddingRight->resolve($container));
        $contentHeight = null;
        if ($style->height !== null && $style->height->percent === 0.0) {
            $edges = $style->borderTopWidth + $style->borderBottomWidth + $style->paddingTop->resolve($container) + $style->paddingBottom->resolve($container);
            $contentHeight = max(0.0, $style->height->px - ($style->borderBox ? $edges : 0.0));
        }

        $key = null;
        if (($placement?->position !== null || $style->transform !== []) && ($box->notes !== null)) {
            $key = $box->notes;
            $before = $this->consumed[$key] ?? 0.0;
            $height = max(0.0, $fragment->height - $borderTop - ($fragment->isLast ? $style->borderBottomWidth : 0.0));
            // A cell's height is a minimum.
            $definite = $contentHeight === null || str_starts_with($style->display, 'table') ? null
                : $contentHeight + $style->paddingTop->resolve($container) + $style->paddingBottom->resolve($container);
            $absolute = new Containing(
                $key, $x + $style->borderLeftWidth, $y + $borderTop,
                max(0.0, $fragment->width - $style->borderLeftWidth - $style->borderRightWidth),
                $height, $before, $fragment->isLast, $definite, $style->direction === 'rtl',
            );
            if ($style->transform !== []) {
                $fixed = $absolute;
            }
            $this->consumed[$key] = $before + $height;
        }

        foreach (['children', 'floats'] as $list) {
            foreach ($original->$list as $i => $child) {
                $new = $this->visit($child, $x + $child->x, $y + $child->y, $contentWidth, $contentHeight, $absolute, $fixed);
                if ($new !== $child) {
                    $fragment = $fragment === $original ? clone $fragment : $fragment;
                    $fragment->$list[$i] = $new;
                }
            }
        }

        $added = [];
        if ($box->notes?->positions && $box->hasInlineChildren()) {
            $lines = $this->lines($original, $contentLeft, $contentTop, $contentWidth, $contentHeight, $absolute, $fixed, $added);
            if ($lines !== $original->lines) {
                $fragment = $fragment === $original ? clone $fragment : $fragment;
                $fragment->lines = $lines;
            }
        }
        if ($key !== null && isset($this->due[spl_object_id($key)])) {
            $due = $this->due[spl_object_id($key)];
            unset($this->due[spl_object_id($key)]);
            foreach ($due as $waiting) {
                $this->resume($waiting, $absolute, $added);
            }
        }
        if ($added !== []) {
            $fragment = $fragment === $original ? clone $fragment : $fragment;
            $fragment->floats = [...$fragment->floats, ...$this->relative($added, $x, $y)];
        }

        return $fragment;
    }

    /** @return array{float, float} How far a relative box is shifted */
    private function offset(Box $box, float $width, ?float $height): array
    {
        $dx = $dy = 0.0;
        $placement = $box->style->placement;
        if ($placement?->position === 'relative') {
            [$dx, $dy] = self::shift($placement, $box->style->direction === 'rtl', $width, $height);
        }
        foreach ($box->notes->shifts ?? [] as $part) {
            [$x, $y] = self::shift($part, $box->style->direction === 'rtl', $width, $height);
            $dx += $x;
            $dy += $y;
        }

        return [$dx, $dy];
    }

    /** @return array{float, float} Of the two offsets of a direction, one wins (CSS 2.2, 9.4.3) */
    private static function shift(Placement $placement, bool $rtl, float $width, ?float $height): array
    {
        [$top, $right, $bottom, $left] = $placement->offsets;
        $x = $left !== null && ! ($rtl && $right !== null) ? $left->resolve($width) : ($right === null ? 0.0 : -$right->resolve($width));
        // A percentage of a height that depends on the content counts as auto.
        $vertical = static fn (?Length $length): ?float => $length === null || ($length->percent !== 0.0 && $height === null)
            ? null : $length->resolve($height ?? 0.0);
        $y = $vertical($top) ?? -($vertical($bottom) ?? 0.0);

        return [self::bounded($x), self::bounded($y)];
    }

    private static function bounded(float $value): float
    {
        return is_nan($value) ? 0.0 : max(-1e7, min(1e7, $value));
    }

    /**
     * Shifts what is relative in the lines, goes into inline-blocks, and lays out the positioned
     * boxes whose place in the text is here.
     *
     * @param  list<Fragment>  $added
     * @return list<Line>
     */
    private function lines(Fragment $fragment, float $left, float $top, float $width, ?float $height, Containing $absolute, Containing $fixed, array &$added): array
    {
        $box = $fragment->box;
        [$holders, $shifts, $isEmpty] = $this->inline[$box] ??= $this->read($box);
        $rtl = $box->style->direction === 'rtl';
        /** @var \WeakMap<Box, array{float, float}> $moved */
        $moved = new \WeakMap;
        foreach ($shifts as $inner => $placements) {
            $dx = $dy = 0.0;
            foreach ($placements as $placement) {
                [$x, $y] = self::shift($placement, $rtl, $width, $height);
                $dx += $x;
                $dy += $y;
            }
            $moved[$inner] = [$dx, $dy];
        }

        $lines = [];
        $isChanged = false;
        /** @var \WeakMap<Box, array{float, float, bool}> $static */
        $static = new \WeakMap;
        /** @var \WeakMap<Box, array{float, float, float, float}> $around */
        $around = new \WeakMap;
        foreach ($fragment->lines as $line) {
            Budget::check();
            $items = $areas = [];
            $changed = false;
            $hasContent = false;
            $lineTop = $top + $line->y;
            foreach ($line->items as $i => $item) {
                [$dx, $dy] = $moved[$item->box] ?? [0.0, 0.0];
                if ($item->box->kind === BoxKind::Positioned) {
                    $holder = $item->box;
                    if ($holder->style->display === 'block') {
                        // What comes before it in the text stands at its right, from right to left.
                        $isBelow = $rtl ? self::hasContent(array_slice($line->items, $i + 1)) : $hasContent;
                        $static[$holder] = [$rtl ? $left + $width + $dx : $left + $dx, $lineTop + ($isBelow ? $line->height : 0.0) + $dy, $rtl];
                    } else {
                        $static[$holder] = [$left + $item->x + $dx, $lineTop + $dy, $item->rtl];
                    }
                } else {
                    $hasContent = $hasContent || self::hasContent([$item]);
                }
                if ($item instanceof AtomicItem) {
                    $at = $lineTop + $line->baseline - $item->baselineShift - $item->height;
                    $inside = $this->visit($item->fragment, $left + $item->x + $dx, $at + $dy, $width, $height, $absolute, $fixed);
                    if ($inside !== $item->fragment || $dx !== 0.0 || $dy !== 0.0) {
                        $item = new AtomicItem($item->box, $item->x + $dx, $item->width, $item->baselineShift - $dy, $item->height, $inside);
                        $changed = true;
                    }
                } elseif ($dx !== 0.0 || $dy !== 0.0) {
                    $item = new LineItem($item->box, $item->x + $dx, $item->width, $item->baselineShift - $dy, $item->text, $item->font, $item->height, $item->rtl);
                    $changed = true;
                }
                $items[] = $item;
            }
            foreach ($line->boxes as $area) {
                [$dx, $dy] = $moved[$area->box] ?? [0.0, 0.0];
                if ($dx !== 0.0 || $dy !== 0.0) {
                    $area = new InlineBoxArea($area->box, $area->x + $dx, $area->y + $dy, $area->width, $area->height, $area->isFirst, $area->isLast, $area->leftEdge, $area->rightEdge, $area->split);
                    $changed = true;
                }
                $areas[] = $area;
                if ($area->box->style->placement?->position !== null) {
                    $rectangle = [$left + $area->x, $lineTop + $area->y, $left + $area->x + $area->width, $lineTop + $area->y + $area->height];
                    $known = $around[$area->box] ?? null;
                    // From where its first part starts to where its last part ends
                    $around[$area->box] = match (true) {
                        $known === null => $rectangle,
                        $area->box->style->direction === 'rtl' => [$rectangle[0], $known[1], $known[2], $rectangle[3]],
                        default => [$known[0], $known[1], $rectangle[2], $rectangle[3]],
                    };
                }
            }
            if ($changed) {
                $new = new Line($items, $areas, $line->height, $line->baseline);
                $new->y = $line->y;
                $line = $new;
                $isChanged = true;
            }
            $lines[] = $line;
        }

        foreach ($holders as [$holder, $inlineBox, $isTrailing]) {
            $at = $static[$holder] ?? null;
            if ($at === null) {
                // Not on a line: there is nothing else in the block, or nothing follows the last break.
                $aligned = $holder->style->display === 'block' ? null : $box->style->textAlign;
                // A block that never has a line, as nothing else is in it.
                if ($isEmpty && $fragment->isFirst) {
                    // The indent of the first line moves what would have stood on it.
                    $indent = $aligned === null ? 0.0 : $box->style->textIndent->resolve($width);
                    $at = [match (true) {
                        $aligned === 'center' || $aligned === '-webkit-center' => $left + ($width + ($rtl ? -$indent : $indent)) / 2,
                        $aligned === 'right' || ($rtl && $aligned !== 'left') => $left + $width - ($rtl ? $indent : 0.0),
                        default => $left + ($rtl ? 0.0 : $indent),
                    }, $top, $rtl];
                } elseif ($isTrailing && $fragment->breakToken === null && $fragment->lines !== []) {
                    $last = $fragment->lines[count($fragment->lines) - 1];
                    $at = [$rtl ? $left + $width : $left, $top + $last->y + $last->height, $rtl];
                } else {
                    continue;
                }
            }
            $inner = $holder->children[0] ?? null;
            if ($inner === null) {
                continue;
            }
            $isFixed = $inner->style->placement?->position === 'fixed';
            $containing = $isFixed ? $fixed : $absolute;
            if (! $isFixed && $inlineBox !== null && isset($around[$inlineBox])) {
                [$x1, $y1, $x2, $y2] = $around[$inlineBox];
                $style = $inlineBox->style;
                $containing = new Containing(
                    null,
                    $x1 + $style->borderLeftWidth,
                    $y1 + $style->borderTopWidth,
                    max(0.0, $x2 - $x1 - $style->borderLeftWidth - $style->borderRightWidth),
                    max(0.0, $y2 - $y1 - $style->borderTopWidth - $style->borderBottomWidth),
                    rtl: $style->direction === 'rtl',
                );
            }
            if ($isFixed && $containing->key === null && $containing->definite !== null) {
                $this->statics[$inner] = $at;
                $this->fixed($inner, $containing, $at[0], $at[1], $at[2], $added);
            } else {
                $fragments = $this->place($inner, $containing, $at[0], $at[1], $at[2]);
                if ($fragments !== null) {
                    $added[] = $fragments;
                }
            }
        }

        return $isChanged ? $lines : $fragment->lines;
    }

    /** @param list<LineItem> $items */
    private static function hasContent(array $items): bool
    {
        return array_any($items, static fn (LineItem $item): bool => $item->box->kind !== BoxKind::Positioned && ($item->text !== '' || $item->width > 0));
    }

    /**
     * The placeholders in the line content of a block, each with the positioned inline element
     * around it and whether nothing but white space follows the last forced break before it, and
     * what each inline element, text and picture is shifted by, and whether there is nothing else.
     *
     * @return array{list<array{Box, Box|null, bool}>, \WeakMap<Box, list<Placement>>, bool}
     */
    private function read(Box $block): array
    {
        $holders = [];
        $trailing = [];
        /** @var \WeakMap<Box, list<Placement>> $shifts */
        $shifts = new \WeakMap;
        $stack = [];
        foreach (array_reverse($block->children) as $child) {
            $stack[] = [$child, null, []];
        }
        $isBroken = false;
        $isEmpty = true;
        while (($entry = array_pop($stack)) !== null) {
            Budget::check();
            [$box, $around, $placements] = $entry;
            $placement = $box->style->placement;
            if ($box->kind === BoxKind::Positioned) {
                if ($isBroken) {
                    $trailing[count($holders)] = true;
                }
                $holders[] = [$box, $around];
            } elseif ($box->kind === BoxKind::LineBreak) {
                $isBroken = true;
                $isEmpty = false;
                $trailing = [];
            } elseif ($box->kind === BoxKind::Image || $box->kind === BoxKind::Atomic || ($box->kind === BoxKind::Text && trim($box->text) !== '')) {
                $isBroken = false;
                $isEmpty = false;
                $trailing = [];
            }
            // Text shares the style, and so the placement, of its element.
            $own = ($box->kind === BoxKind::Inline || $box->kind === BoxKind::Image) && $placement?->position === 'relative';
            if ($own) {
                $placements[] = $placement;
            }
            if ($placements !== []) {
                $shifts[$box] = $placements;
            }
            if ($box->kind === BoxKind::Inline) {
                if ($placement?->position !== null) {
                    $around = $box;
                }
                for ($i = count($box->children) - 1; $i >= 0; $i--) {
                    $stack[] = [$box->children[$i], $around, $placements];
                }
            }
        }
        $result = [];
        foreach ($holders as $i => [$holder, $around]) {
            $result[] = [$holder, $around, isset($trailing[$i])];
        }

        return [$result, $shifts, $isEmpty];
    }

    /**
     * A fixed box on one page: laid out as a whole, and counted on the first page it is on.
     *
     * @param  list<Fragment>  $added
     */
    private function fixed(Box $box, Containing $area, float $x, float $y, bool $rtl, array &$added): void
    {
        $this->placed[$box] = true;
        $fragment = $this->place($box, $area, $x, $y, $rtl, isWhole: true);
        if ($fragment !== null) {
            $fragment->repeated = isset($this->shown[$box]);
            $this->shown[$box] = true;
            $added[] = $fragment;
        }
    }

    /**
     * Takes up a box from an earlier page.
     *
     * @param  Containing|null  $containing  Its containing block, if a part of that is on this page
     * @param  list<Fragment>  $added
     */
    private function resume(Waiting $waiting, ?Containing $containing, array &$added): void
    {
        Budget::check();
        if ($waiting->staticX !== null) {
            if ($containing !== null) {
                $fragment = $this->place($waiting->box, $containing, $waiting->staticX, $containing->top() + $waiting->staticY, $waiting->staticRtl);
                if ($fragment !== null) {
                    $added[] = $fragment;
                }
            }

            return;
        }
        if ($waiting->y >= $this->height - self::EPSILON) {
            $waiting->y -= $this->height;
            $this->waiting[] = $waiting;

            return;
        }
        if ($waiting->bottom !== null) {
            $fragment = $this->stretch($waiting, $containing);
            if ($fragment !== null) {
                $added[] = $fragment;
            }

            return;
        }
        $available = $this->height - $waiting->y;
        $fragment = $this->layout->layoutIndependent($waiting->box, $waiting->width < 0 ? null : $waiting->width, new Constraints($waiting->containerWidth, $available, $waiting->y <= self::EPSILON), $waiting->token);
        if ($fragment->moveToNextPage) {
            $waiting->y = 0.0;
            $this->waiting[] = $waiting;

            return;
        }
        $added[] = $this->finish($fragment, $waiting->box, $waiting->x, $waiting->y, $waiting->containerWidth);
        if ($fragment->breakToken !== null) {
            $waiting->token = $fragment->breakToken;
            $waiting->y = 0.0;
            $this->waiting[] = $waiting;
        }
    }

    /**
     * One page of a box that ends where its containing block does, which goes on.
     *
     * @return Fragment|null None when nothing of its content fits on this page
     */
    private function stretch(Waiting $waiting, ?Containing $containing): ?Fragment
    {
        $y = $waiting->y;
        $end = $containing === null ? $y : ($containing->ends ? $containing->y + $containing->height - $waiting->bottom : INF);
        $isLast = $end <= $this->height + self::EPSILON;
        $height = max(0.0, ($isLast ? $end : $this->height) - $y);
        $width = $waiting->width < 0 ? null : $waiting->width;
        if ($waiting->token !== null || ! $waiting->isBegun) {
            $fragment = $this->layout->layoutIndependent($waiting->box, $width, new Constraints($waiting->containerWidth, max(0.0, $this->height - $y), $y <= self::EPSILON), $waiting->token);
            if ($fragment->moveToNextPage) {
                // It starts on the next page, as an ordinary box if its block ends on this one.
                $waiting->bottom = $isLast ? null : $waiting->bottom;
                $waiting->y = 0.0;
                $this->waiting[] = $waiting;

                return null;
            }
            $waiting->token = $fragment->breakToken;
            $waiting->isBegun = true;
        } else {
            $fragment = new Fragment($waiting->box, width: $waiting->width, isFirst: false);
        }
        $fragment->height = $height;
        $fragment->isLast = $isLast;
        if (! $isLast) {
            $waiting->y = 0.0;
            $this->waiting[] = $waiting;
        }

        return $this->finish($fragment, $waiting->box, $waiting->x, $y, $waiting->containerWidth);
    }

    /** Puts a fragment at its place and positions what is inside it. */
    private function finish(Fragment $fragment, Box $box, float $x, float $y, float $container): Fragment
    {
        $fragment->x = $x;
        $fragment->y = $y;
        $area = new Containing(null, 0.0, 0.0, $this->width, $this->height, definite: $this->height);

        return $this->visit($fragment, $x, $y, $container, null, $area, $area);
    }

    /**
     * Lays out an absolute box (CSS 2.2, 10.3.7 and 10.6.4).
     *
     * @param  float  $staticX  Where it would have started: its right edge, when $staticRtl
     * @param  bool  $isWhole  It may not be split: it repeats on every page
     * @return Fragment|null With its place on this page; null when that is on another one
     */
    private function place(Box $box, Containing $containing, float $staticX, float $staticY, bool $staticRtl, bool $isWhole = false): ?Fragment
    {
        Budget::check();
        $style = $box->style;
        [$top, $right, $bottom, $left] = $style->placement->offsets ?? [null, null, null, null];
        $across = $containing->width;
        $whole = $containing->whole();
        $isReplaced = $box->notes->isReplaced ?? false;
        $table = $style->display === 'table' ? $box : array_find($box->children, static fn (Box $child): bool => $child->style->display === 'table');
        $isTable = $style->display === 'table'
            || ($table !== null && array_any($box->children, static fn (Box $child): bool => $child->style->display === 'table-caption'));
        $isPercent = static fn (?Length $length): bool => $length !== null && $length->percent !== 0.0;

        $isStretched = false;
        if ($whole === null) {
            $isTopKnown = $top === null ? $bottom === null : ! $isPercent($top);
            $isAll = $style->height !== null && $style->height->percent === 100.0 && $style->height->px === 0.0;
            $isStretched = $isTopKnown && ! $isReplaced && ! $isTable && ! $isWhole && ! $this->onePage
                && (($style->height === null && $bottom !== null && ! $isPercent($bottom)) || ($isAll && $bottom === null));
            if (! $isStretched && (! $isTopKnown || $isPercent($style->height) || $isPercent($style->minHeight) || $isPercent($style->maxHeight))) {
                // Its place or size depends on where the containing block ends.
                $waiting = new Waiting($box, $containing->key);
                $waiting->staticX = $staticX;
                $waiting->staticY = $staticY - $containing->top();
                $waiting->staticRtl = $staticRtl;
                if ($containing->key !== null) {
                    $this->waiting[] = $waiting;
                }

                return null;
            }
        }

        $changes = [];
        foreach (['paddingTop', 'paddingRight', 'paddingBottom', 'paddingLeft'] as $name) {
            if ($style->$name->percent !== 0.0) {
                $changes[$name] = new Length(max(0.0, $style->$name->resolve($across)));
            }
        }
        // A table is laid out in the room there is, which is not what its percentages refer to.
        foreach ($style->display === 'table' ? ['minWidth', 'maxWidth'] : [] as $name) {
            $length = $style->$name;
            if ($length !== null && $length->percent !== 0.0) {
                $changes[$name] = new Length(max(0.0, $length->resolve($across)));
            }
        }
        $marginTop = $style->marginTop?->resolve($across);
        $marginBottom = $style->marginBottom?->resolve($across);
        if ($whole !== null) {
            foreach (['height', 'minHeight', 'maxHeight'] as $name) {
                $length = $style->$name;
                if ($length !== null && $length->percent !== 0.0) {
                    $changes[$name] = new Length(max(0.0, $length->resolve($whole)));
                }
            }
            if ($style->height === null && $top !== null && $bottom !== null && ! $isReplaced && ! $isTable) {
                $edges = $style->borderTopWidth + $style->borderBottomWidth + $style->paddingTop->resolve($across) + $style->paddingBottom->resolve($across);
                $size = max(0.0, $whole - $top->resolve($whole) - $bottom->resolve($whole) - ($marginTop ?? 0.0) - ($marginBottom ?? 0.0));
                $changes['height'] = new Length(min(1e7, $style->borderBox ? max($size, $edges) : max(0.0, $size - $edges)));
            }
        }
        if ($changes !== []) {
            $box = $this->with($box, $changes);
            $style = $box->style;
        }

        // Across
        $l = $left?->resolve($across);
        $r = $right?->resolve($across);
        if ($l === null && $r === null) {
            if ($staticRtl) {
                $r = $containing->x + $across - $staticX;
            } else {
                $l = $staticX - $containing->x;
            }
        }
        $marginLeft = $style->marginLeft?->resolve($across);
        $marginRight = $style->marginRight?->resolve($across);
        if ($isTable && $style->display !== 'table' && $table !== null) {
            $marginLeft = $table->style->marginLeft?->resolve($across);
            $marginRight = $table->style->marginRight?->resolve($across);
        }
        $available = max(0.0, $across - ($l ?? 0.0) - ($r ?? 0.0) - ($marginLeft ?? 0.0) - ($marginRight ?? 0.0));
        $edges = BoxSizes::horizontalEdges($style, $across);
        $containerWidth = $across;
        $own = null;
        if ($isTable) {
            $containerWidth = ($table->style->width ?? null) === null ? $available : $across;
        } elseif ($isReplaced) {
            $own = null;
        } elseif ($style->width !== null) {
            $own = BoxSizes::within($style, BoxSizes::toBorderBox($style->width->resolve($across), $edges, $style), $across);
        } elseif ($left !== null && $right !== null) {
            $own = BoxSizes::within($style, $available, $across);
        } else {
            $own = BoxSizes::within($style, $this->shrinkToFit($box, $available, $edges), $across);
        }
        $fragment = $this->layout->layoutIndependent($box, $own, new Constraints($containerWidth, TableLayout::ENDLESS, true), null);
        $width = $fragment->width;
        if ($isReplaced) {
            // Laid out in the whole width, which its percentages refer to.
            $width = $this->layout->imageWidth($box, $containerWidth);
        }
        if ($left !== null && $right !== null) {
            $free = $across - $l - $r - $width - ($marginLeft ?? 0.0) - ($marginRight ?? 0.0);
            if ($marginLeft === null && $marginRight === null) {
                $marginLeft = $free >= 0 ? $free / 2 : ($containing->rtl ? $free : 0.0);
            } elseif ($marginLeft === null) {
                $marginLeft = $free;
            } elseif ($marginRight !== null && $containing->rtl) {
                // Over-constrained: the end gives way.
                $l = $across - $r - $marginRight - $width - $marginLeft;
            }
            $x = $l + $marginLeft;
        } else {
            $x = $l !== null ? $l + ($marginLeft ?? 0.0) : $across - $r - ($marginRight ?? 0.0) - $width;
        }
        $x = self::bounded($containing->x + $x);
        if ($isReplaced) {
            $fragment->width = $width;
            $own = null;
        }

        // Down
        $height = $fragment->height;
        $total = $containing->top();
        if ($top !== null) {
            $t = $top->resolve($whole ?? 0.0);
            if ($bottom !== null && $whole !== null && $marginTop === null) {
                $free = $whole - $t - $bottom->resolve($whole) - $height - ($marginBottom ?? 0.0);
                $marginTop = $marginBottom === null ? $free / 2 : $free;
            }
            $y = $total + $t + ($marginTop ?? 0.0);
        } elseif ($bottom !== null && $whole !== null) {
            $y = $total + $whole - $bottom->resolve($whole) - ($marginBottom ?? 0.0) - $height;
        } else {
            $y = $staticY + ($marginTop ?? 0.0);
        }
        $y = self::bounded($y);
        if ($isWhole || $this->onePage) {
            return $this->finish($fragment, $box, $x, $y, $containerWidth);
        }
        if ($y < 0 && $containing->before > 0) {
            // Its top is on a page that is finished.
            $y = 0.0;
        }

        $waiting = new Waiting($box, $containing->key);
        $waiting->x = $x;
        $waiting->width = $own ?? -1.0;
        $waiting->containerWidth = $containerWidth;
        if ($y >= $this->height - self::EPSILON && ($height > 0 || $isStretched || $y > $this->height)) {
            if ($y > self::MAX_PAGES_DOWN * $this->height) {
                $this->warnings->add('Left out a positioned box that is more than '.self::MAX_PAGES_DOWN.' pages down');

                return null;
            }
            $waiting->y = max(0.0, $y - $this->height);
            $waiting->bottom = $isStretched ? ($bottom?->resolve(0.0) ?? 0.0) + ($marginBottom ?? 0.0) : null;
            $this->waiting[] = $waiting;

            return null;
        }
        if ($isStretched) {
            $waiting->y = $y;
            $waiting->bottom = ($bottom?->resolve(0.0) ?? 0.0) + ($marginBottom ?? 0.0);

            return $this->stretch($waiting, $containing);
        }
        if ($y + $height > $this->height + self::EPSILON) {
            // Whole lines and rows move on, as in the flow.
            $part = $this->layout->layoutIndependent($box, $own, new Constraints($containerWidth, $this->height - $y, $y <= self::EPSILON), null);
            if ($part->moveToNextPage) {
                $waiting->y = 0.0;
                $this->waiting[] = $waiting;

                return null;
            }
            if ($part->breakToken !== null) {
                $waiting->token = $part->breakToken;
                $waiting->y = 0.0;
                $this->waiting[] = $waiting;
            }
            if ($isReplaced) {
                $part->width = $width;
            }
            $fragment = $part;
        }

        return $this->finish($fragment, $box, $x, $y, $containerWidth);
    }

    /** The width of a box without a set one: that of its content, as far as there is room. */
    private function shrinkToFit(Box $box, float $available, float $edges): float
    {
        $cached = $this->contentWidths[$box] ?? null;
        if ($cached === null || $cached[0] !== $available) {
            [$min, $max] = $this->models->contentWidths($box, false);
            if ($min + $edges > $available + self::EPSILON) {
                $min = $this->models->contentWidths($box, true)[0];
            }
            $cached = [$available, $min, $max];
            $this->contentWidths[$box] = $cached;
        }

        return min(max($cached[1] + $edges, $available), $cached[2] + $edges);
    }

    /**
     * The same box with other lengths, one and the same for equal ones, so that what is kept by
     * box holds from page to page.
     *
     * @param  array<string, Length>  $changes
     */
    private function with(Box $box, array $changes): Box
    {
        $known = $this->resolved[$box] ?? null;
        if ($known === null || $known[0] != $changes) {
            $known = [$changes, $box->withStyle(new ComputedStyle(...[...get_object_vars($box->style), ...$changes]))];
            $this->resolved[$box] = $known;
        }

        return $known[1];
    }
}
