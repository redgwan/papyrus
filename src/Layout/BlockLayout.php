<?php

declare(strict_types=1);

namespace Papyrus\Layout;

use Papyrus\Budget;
use Papyrus\Style\ComputedStyle;
use Papyrus\Style\Length;

/** Lays out block containers one page at a time. See docs/architecture.md for the contract. */
final class BlockLayout
{
    /** Absorbs rounding, so content that fits exactly is not pushed to the next page. */
    private const float EPSILON = 0.01;

    /** @var \WeakMap<Box, array{float, list<Line>}> */
    private \WeakMap $lines;

    /** @var \WeakMap<Box, array{float, MarginStrut|null}> */
    private \WeakMap $throughMargins;

    /** @var \WeakMap<Box, array{float, int}> */
    private \WeakMap $lastSolid;

    private readonly TableModels $models;

    /** @var array{float, float} Width and height of the page's content area */
    private array $page = [0.0, 0.0];

    /**
     * @param  \WeakMap<Box, array{float, int}>|null  $lastSolid  kept from page to page, so that it is found once
     * @param  TableModels|null  $models  likewise
     */
    public function __construct(private readonly InlineLayout $inline, ?\WeakMap $lastSolid = null, ?TableModels $models = null)
    {
        $this->models = $models ?? new TableModels($inline);
        if ($lastSolid === null) {
            /** @var \WeakMap<Box, array{float, int}> $lastSolid */
            $lastSolid = new \WeakMap;
        }
        $this->lastSolid = $lastSolid;
        $this->lines = new \WeakMap;
        $this->throughMargins = new \WeakMap;
    }

    /** Not kept, as the two would hold each other in memory until PHP looks for cycles. */
    private function tables(): TableLayout
    {
        return new TableLayout($this, $this->models, $this->page);
    }

    /** Lays out the root box, whose margins do not collapse with its children's. Its y is its top margin. */
    public function layoutRoot(Box $root, Constraints $constraints, ?BreakToken $token = null): Fragment
    {
        $this->page = [$constraints->width, $constraints->available];
        $margin = $token === null ? $root->style->marginTop?->resolve($constraints->width) ?? 0.0 : 0.0;
        if ($margin > 0 && $margin + $this->leastHeight($root, $constraints->width) >= $constraints->available) {
            // A margin must not push the first content off the page.
            $margin = 0.0;
        }
        $fragment = $this->layout($root, new Constraints($constraints->width, $constraints->available - $margin, $constraints->atPageTop, $constraints->reserve), $token, true);
        $fragment->y = $margin;

        return $fragment;
    }

    /**
     * The content of a table cell. It is as high as its content, whatever its height property says.
     *
     * @param  float  $width  Border-box width
     * @param  Constraints  $constraints  The width is the table's, for percentages
     */
    public function layoutCell(Box $cell, float $width, Constraints $constraints, ?BreakToken $token): Fragment
    {
        return $this->layout($cell, $constraints, $token, true, $width);
    }

    /** What a cell needs at the top of a page. */
    public function leastCellHeight(Box $cell, float $width, float $tableWidth): float
    {
        $style = $cell->style;

        return $this->leastHeight($cell, $tableWidth, max(0.0, $width - $this->horizontalEdges($style, $tableWidth)))
            + $style->borderBottomWidth + $style->paddingBottom->resolve($tableWidth);
    }

    /** The first or resumed fragment of a box. Its x and its vertical margins are up to the parent. */
    private function layout(Box $box, Constraints $constraints, ?BreakToken $token, bool $isRoot = false, ?float $cellWidth = null): Fragment
    {
        $fragment = $this->part($box, $constraints, $token, $isRoot, $cellWidth);
        if ($box->marker === null || ($token !== null && ! $token->marker)) {
            return $fragment;
        }
        $next = $fragment->breakToken;
        if ($next !== null && $next->remaining === null && ! self::hasLines($fragment)) {
            // A number stays with the first line.
            $fragment->breakToken = new BreakToken($next->child, $next->inner, $next->consumed, $next->forced, marker: true);
            $fragment->hasMarker = false;
        } else {
            $fragment->hasMarker = true;
        }

        return $fragment;
    }

    private static function hasLines(Fragment $fragment): bool
    {
        return $fragment->lines !== [] || array_any($fragment->children, self::hasLines(...));
    }

    private function part(Box $box, Constraints $constraints, ?BreakToken $token, bool $isRoot, ?float $cellWidth): Fragment
    {
        Budget::check();
        if (self::isTable($box)) {
            return $this->tables()->layout($box, $constraints, $token);
        }
        $style = $box->style;
        $width = $cellWidth ?? $this->borderBoxWidth($style, $constraints->width);
        $fragment = new Fragment($box, width: $width, isFirst: $token === null);
        if ($token?->remaining !== null) {
            return $this->fill($fragment, $token->remaining, $constraints->available, $token->consumed);
        }

        $contentWidth = max(0.0, $width - $this->horizontalEdges($style, $constraints->width));
        $top = $token === null ? $style->borderTopWidth + $style->paddingTop->resolve($constraints->width) : 0.0;
        $bottom = $style->borderBottomWidth + $style->paddingBottom->resolve($constraints->width);
        // A set height that ends on this page is not longer for what its content runs over it.
        $endsHere = $cellWidth === null && $style->height !== null && $style->height->percent === 0.0
            && $this->borderBoxHeight($style, $constraints->width, 0.0) - ($token->consumed ?? 0.0) <= $constraints->available - $constraints->reserve + self::EPSILON;
        $reserve = $endsHere ? 0.0 : $bottom + $constraints->reserve;
        $inner = new Constraints($contentWidth, $constraints->available, $constraints->atPageTop, $reserve);
        if ($top > 0 && $constraints->atPageTop && $box->children !== [] && $constraints->available > self::EPSILON) {
            $least = $this->leastHeight($box, $constraints->width, $contentWidth);
            if ($least > $constraints->available && $least - $top <= $constraints->available) {
                // The top edge leaves no room for the first line, which would run off the page.
                // What is left of the edge ends with the page, as margins do.
                $fragment->height = $constraints->available;
                $fragment->isLast = false;
                $fragment->breakToken = new BreakToken(0, null, max($top, $constraints->available));

                return $fragment;
            }
        }
        if ($box->hasInlineChildren()) {
            $end = $this->placeLines($fragment, $inner, $top, $token);
        } else {
            $left = $style->borderLeftWidth + $style->paddingLeft->resolve($constraints->width);
            $end = $this->placeChildren($fragment, $inner, $left, $top, $token, $isRoot, $endsHere);
        }
        if ($fragment->moveToNextPage) {
            return $fragment;
        }
        if ($fragment->breakToken !== null) {
            return $this->split($fragment, $fragment->breakToken, $constraints->available, $end, $token->consumed ?? 0.0);
        }
        if ($box->marker !== null && $token === null && $end === $top) {
            $end += $this->inline->strutHeight($style);
        }

        return $this->finish($fragment, $constraints, $end, $end + $bottom, $token->consumed ?? 0.0, $cellWidth !== null);
    }

    /** Content continues on the next page: the fragment fills the rest of this one. */
    private function split(Fragment $fragment, BreakToken $token, float $available, float $end, float $consumed): Fragment
    {
        $fragment->height = max($available, $end);
        $fragment->isLast = false;
        $fragment->breakToken = new BreakToken($token->child, $token->inner, $consumed + $fragment->height, $token->forced);

        return $fragment;
    }

    /** All content is placed, ending at $end. The box's own height may still run past this page. */
    private function finish(Fragment $fragment, Constraints $constraints, float $end, float $natural, float $consumed, bool $isCell): Fragment
    {
        $style = $fragment->box->style;
        $available = $constraints->available;
        $height = $isCell ? $natural : $this->borderBoxHeight($style, $constraints->width, $natural + $consumed) - $consumed;
        if ($consumed > 0) {
            // Content that outgrew a fixed height keeps its place, so nothing is drawn over it.
            $height = max($height, $natural);
        }
        $limit = $available - $constraints->reserve + self::EPSILON;
        $tooTall = $height > $available + self::EPSILON;
        if ($height > $limit && ! $constraints->atPageTop
            && (! $tooTall || $natural > $limit || $available <= self::EPSILON || $style->breakInside === 'avoid')) {
            return $this->defer($fragment);
        }
        if (! $tooTall || $end > $available) {
            $fragment->height = $height;

            return $fragment;
        }

        return $this->fill($fragment, $height, $available, $consumed);
    }

    /** Places as much of a box's remaining, contentless height as the page has room for. */
    private function fill(Fragment $fragment, float $height, float $available, float $consumed): Fragment
    {
        $fragment->height = $height;
        if ($height > $available + self::EPSILON && $available > self::EPSILON) {
            $fragment->height = $available;
            $fragment->isLast = false;
            $fragment->breakToken = new BreakToken(0, null, $consumed + $available, false, $height - $available);
        }

        return $fragment;
    }

    private function defer(Fragment $fragment): Fragment
    {
        $fragment->children = [];
        $fragment->lines = [];
        $fragment->breakToken = null;
        $fragment->moveToNextPage = true;

        return $fragment;
    }

    /** Returns the y at which the lines end. */
    private function placeLines(Fragment $fragment, Constraints $constraints, float $top, ?BreakToken $token): float
    {
        $box = $fragment->box;
        $atPageTop = $constraints->atPageTop;
        $lines = $this->linesOf($box, $constraints->width);
        $start = $token->child ?? 0;
        $total = count($lines);
        $reserve = $constraints->reserve;
        if ($atPageTop && $total > 0 && $top + $lines[$total - 1]->height + $reserve > $constraints->available) {
            // Not even the last line alone leaves enough room, so the edges are split instead.
            $reserve = 0.0;
        }
        $y = $top;
        $end = $start;
        while ($end < $total) {
            $needed = $lines[$end]->height + ($end === $total - 1 ? $reserve : 0.0);
            if ($y + $needed > $constraints->available + self::EPSILON) {
                break;
            }
            $y += $lines[$end]->height;
            $end++;
        }
        if ($end < $total) {
            $wanted = $end;
            $remaining = $total - $end;
            if ($remaining < $box->style->widows) {
                $wanted = max($start, $total - $box->style->widows);
            }
            if ($start === 0 && $wanted < min($box->style->orphans, $total)) {
                $wanted = 0;
            }
            if ($box->style->breakInside === 'avoid' && $start === 0) {
                $wanted = 0;
            }
            if ($wanted <= $start) {
                if (! $atPageTop) {
                    $this->defer($fragment);

                    return $top;
                }
                // Orphans, widows and "avoid" give way when a whole page is not enough.
                $wanted = max($end, $start + 1);
            }
            $end = $wanted;
        }
        $y = $top;
        Budget::needItems($end - $start);
        for ($i = $start; $i < $end; $i++) {
            $line = clone $lines[$i];
            $line->y = $y - $top;
            $fragment->lines[] = $line;
            $y += $line->height;
        }
        if ($end < $total) {
            $fragment->breakToken = new BreakToken($end);
        }

        return $y;
    }

    /**
     * Returns the y at which the children end, before this box's bottom padding.
     *
     * @param  bool  $endsHere  This box has a set height, which ends on this page
     */
    private function placeChildren(Fragment $fragment, Constraints $constraints, float $left, float $top, ?BreakToken $token, bool $isRoot, bool $endsHere): float
    {
        $box = $fragment->box;
        $width = $constraints->width;
        $limit = $constraints->available;
        $start = $token->child ?? 0;
        $count = count($box->children);
        $y = $top;
        $pending = new MarginStrut;
        // While true, only margins that already belong to an ancestor have been seen.
        $adjoinsTop = $token === null && ! $isRoot && $this->collapsesThroughTop($box);
        // Margins next to an unforced break are dropped.
        $dropMargins = $token !== null && ! $token->forced && $token->inner === null;
        $hasContent = false;
        // The box ends with this child: only boxes without height follow it.
        $last = max($start, $this->lastSolid($box, $width));
        $hasCaption = array_any($box->children, self::isCaption(...));
        $caption = $hasCaption ? $this->captionArea($box, $width) : null;
        $outer = [$left, $width];

        for ($i = $start; $i < $count; $i++) {
            $child = $box->children[$i];
            // A caption is as wide as its table.
            [$left, $width] = $caption !== null && self::isCaption($child) ? [$outer[0] + $caption[0], $caption[1]] : $outer;
            $inner = $i === $start ? $token?->inner : null;
            if ($i > $start && $this->forcedBetween($box->children[$i - 1], $child)) {
                $fragment->breakToken = new BreakToken($i, forced: true);

                return $y;
            }

            $through = $inner === null ? $this->throughMargins($child, $width) : null;
            if ($inner === null && ! $dropMargins) {
                $pending = $pending->with($through ?? $this->topMargins($child, $width));
            }
            $childAtTop = $constraints->atPageTop && ! $hasContent;
            $childY = $adjoinsTop ? $y : $y + $pending->sum();
            if ($through !== null) {
                $childY = min($childY, max($y, $limit));
            } elseif ($childAtTop && $childY > $y && $limit < TableLayout::ENDLESS / 2 && $childY + $this->leastHeight($child, $width) >= $limit) {
                // A margin must not push the first content off the page.
                $childY = $y;
            }
            $room = $through === null ? $limit - $childY : max(0.0, $limit - $childY);
            $reserve = $i === $last ? $constraints->reserve : 0.0;
            $placed = $this->layout($child, new Constraints($width, $room, $childAtTop, $reserve), $inner);

            $splitsAvoid = $placed->breakToken !== null && ! $placed->breakToken->forced && $child->style->breakInside === 'avoid';
            if ($placed->moveToNextPage || ($splitsAvoid && $inner === null && ! $childAtTop)) {
                return $this->breakBefore($fragment, $i, $start, $constraints, $y);
            }

            $centre = $box->style->textAlign === '-webkit-center';
            $placed->x = $left + $this->offsetX($child->style, $width, $placed->width, $centre, $box->style->direction === 'rtl');
            $placed->y = $childY;
            $fragment->children[] = $placed;
            if ($endsHere && $i >= $last && $placed->breakToken !== null && self::isEmptyRest($child, $placed->breakToken)) {
                // The empty end of a child that is higher than this box needs no page of its own.
                $placed->breakToken = null;
            }
            if ($placed->breakToken !== null) {
                $fragment->breakToken = new BreakToken($i, $placed->breakToken, 0.0, $placed->breakToken->forced);

                return $childY + $placed->height;
            }
            if ($through === null) {
                $adjoinsTop = false;
                $dropMargins = false;
                $hasContent = true;
                $y = $childY + $placed->height;
                $pending = $this->bottomMargins($child, $width);
            }
        }

        // A margin that adjoins the bottom edge moves outside, unless it still adjoins the top.
        if ($adjoinsTop || (! $isRoot && $this->collapsesThroughBottom($box))) {
            return $y;
        }

        // Margins are cut off at the end of the page.
        return $y + min($pending->sum(), max(0.0, $limit - $constraints->reserve - $y));
    }

    /** Whether nothing but height is left of a box that was split. */
    private static function isEmptyRest(Box $box, BreakToken $token): bool
    {
        while ($token->remaining === null) {
            if ($token->inner === null || $token->marker || $token->child !== count($box->children) - 1) {
                return false;
            }
            $box = $box->children[$token->child];
            $token = $token->inner;
        }

        return true;
    }

    /** Index of the last child that has a height, or 0 */
    private function lastSolid(Box $box, float $width): int
    {
        $cached = $this->lastSolid[$box] ?? null;
        if ($cached === null || $cached[0] !== $width) {
            $last = count($box->children) - 1;
            while ($last > 0 && $this->throughMargins($box->children[$last], $width) !== null) {
                $last--;
            }
            $cached = [$width, $last];
            $this->lastSolid[$box] = $cached;
        }

        return $cached[1];
    }

    /** Child $i does not fit. Breaks before it, or earlier when "avoid" ties it to the boxes above. */
    private function breakBefore(Fragment $fragment, int $i, int $start, Constraints $constraints, float $y): float
    {
        $children = $fragment->box->children;
        $at = $i;
        while ($at > $start && $this->avoidBetween($children[$at - 1], $children[$at])) {
            $at--;
        }
        $first = $start;
        while ($first < $at && $this->throughMargins($children[$first], $constraints->width) !== null) {
            $first++;
        }
        if ($first === $at) {
            // Nothing visible would stay on this page.
            if (! $constraints->atPageTop) {
                $this->defer($fragment);

                return $y;
            }
            $at = $i;
        }
        $fragment->children = array_slice($fragment->children, 0, $at - $start);
        $fragment->breakToken = new BreakToken($at);
        $last = $fragment->children[count($fragment->children) - 1] ?? null;

        return $last === null ? $y : $last->y + $last->height;
    }

    private function forcedBetween(Box $before, Box $after): bool
    {
        return $this->breakAfter($before) === 'page' || $this->breakBeforeValue($after) === 'page';
    }

    private function avoidBetween(Box $before, Box $after): bool
    {
        return self::isCaption($before) || self::isCaption($after) || $this->breakAfter($before) === 'avoid' || $this->breakBeforeValue($after) === 'avoid';
    }

    /** break-before, including one passed up from a first child. A forced break wins over avoid. */
    private function breakBeforeValue(Box $box): string
    {
        $result = 'auto';
        for ($current = $box; $current !== null; $current = $this->edgeChild($current, true)) {
            if ($current->style->breakBefore === 'page') {
                return 'page';
            }
            $result = $current->style->breakBefore === 'avoid' ? 'avoid' : $result;
        }

        return $result;
    }

    private function breakAfter(Box $box): string
    {
        $result = 'auto';
        for ($current = $box; $current !== null; $current = $this->edgeChild($current, false)) {
            if ($current->style->breakAfter === 'page') {
                return 'page';
            }
            $result = $current->style->breakAfter === 'avoid' ? 'avoid' : $result;
        }

        return $result;
    }

    private function edgeChild(Box $box, bool $first): ?Box
    {
        if ($box->children === [] || $box->hasInlineChildren() || $box->style->display === 'table-row') {
            return null;
        }
        if (self::isTable($box) && $first) {
            return array_find($box->children, static fn (Box $child): bool => ! str_starts_with($child->style->display, 'table-column'));
        }

        return $box->children[$first ? 0 : count($box->children) - 1];
    }

    /** The box's top margin together with those of first children that collapse through it. */
    private function topMargins(Box $box, float $width): MarginStrut
    {
        return $this->edgeMargins($box, $width, true);
    }

    private function bottomMargins(Box $box, float $width): MarginStrut
    {
        return $this->edgeMargins($box, $width, false);
    }

    /** For boxes that do not collapse through themselves. */
    private function edgeMargins(Box $box, float $width, bool $top): MarginStrut
    {
        $style = $box->style;
        $strut = MarginStrut::of(($top ? $style->marginTop : $style->marginBottom)?->resolve($width) ?? 0.0);
        if (self::isTable($box) || $box->hasInlineChildren() || ! ($top ? $this->collapsesThroughTop($box) : $this->collapsesThroughBottom($box))) {
            return $strut;
        }
        $inner = $this->contentWidthFor($style, $width);
        foreach ($top ? $box->children : array_reverse($box->children) as $child) {
            $through = $this->throughMargins($child, $inner);
            if ($through === null) {
                return $strut->with($this->edgeMargins($child, $inner, $top));
            }
            $strut = $strut->with($through);
        }

        return $strut;
    }

    private function collapsesThroughTop(Box $box): bool
    {
        return ! $box->style->hasSpacingAbove() && ! self::keepsMargins($box);
    }

    private function collapsesThroughBottom(Box $box): bool
    {
        $style = $box->style;

        return ! $style->hasSpacingBelow() && ! self::keepsMargins($box) && ($style->height === null || $style->height->percent !== 0.0)
            && self::isZeroOrIndefinite($style->minHeight);
    }

    /** All margins of a box that has no height, so its top and bottom margins adjoin; otherwise null. */
    private function throughMargins(Box $box, float $width): ?MarginStrut
    {
        $cached = $this->throughMargins[$box] ?? null;
        if ($cached === null || $cached[0] !== $width) {
            $cached = [$width, $this->findThroughMargins($box, $width)];
            $this->throughMargins[$box] = $cached;
        }

        return $cached[1];
    }

    private function findThroughMargins(Box $box, float $width): ?MarginStrut
    {
        Budget::check();
        $style = $box->style;
        if (self::isTable($box) || self::keepsMargins($box)) {
            return null;
        }
        if ($style->hasSpacingAbove() || $style->hasSpacingBelow() || $box->marker !== null
            || ! self::isZeroOrIndefinite($style->minHeight)
            || ($style->height !== null && ! self::isZeroOrIndefinite($style->height))) {
            return null;
        }
        $strut = MarginStrut::of($style->marginTop?->resolve($width) ?? 0.0)
            ->with(MarginStrut::of($style->marginBottom?->resolve($width) ?? 0.0));
        $inner = $this->contentWidthFor($style, $width);
        if ($box->hasInlineChildren()) {
            return $this->linesOf($box, $inner) === [] ? $strut : null;
        }
        foreach ($box->children as $child) {
            $through = $this->throughMargins($child, $inner);
            if ($through === null) {
                return null;
            }
            $strut = $strut->with($through);
        }

        return $strut;
    }

    /** What a box needs at the top of a page: its top edges and its first line, without margins. */
    private function leastHeight(Box $box, float $width, ?float $contentWidth = null): float
    {
        $height = 0.0;
        while (true) {
            if (self::isTable($box)) {
                return $height + $this->tables()->leastHeight($box, $width);
            }
            $style = $box->style;
            $height += $style->borderTopWidth + $style->paddingTop->resolve($width);
            $width = $contentWidth ?? $this->contentWidthFor($style, $width);
            $contentWidth = null;
            if ($box->hasInlineChildren()) {
                return $height + (($this->linesOf($box, $width)[0] ?? null)->height ?? 0.0);
            }
            $next = array_find($box->children, fn (Box $child): bool => $this->throughMargins($child, $width) === null);
            if ($next === null) {
                return $height;
            }
            $box = $next;
        }
    }

    private static function isTable(Box $box): bool
    {
        return $box->style->display === 'table';
    }

    private static function isCaption(Box $box): bool
    {
        return $box->style->display === 'table-caption';
    }

    /** Captions, and the block around a table and its captions, start a formatting context of their own. */
    private static function keepsMargins(Box $box): bool
    {
        return self::isCaption($box) || ($box->children !== []
            && (self::isCaption($box->children[0]) || self::isCaption($box->children[count($box->children) - 1])));
    }

    /**
     * Left edge and width of the captions in the block around a table.
     *
     * @return array{float, float}
     */
    private function captionArea(Box $wrapper, float $width): array
    {
        $table = array_find($wrapper->children, self::isTable(...));
        $tableWidth = $table === null ? $width : $this->models->shape($table, $width)->width;
        $least = $this->models->captionWidth($wrapper, $width);
        $rtl = $wrapper->style->direction === 'rtl';
        $left = $table === null ? 0.0 : $this->offsetX($table->style, $width, $tableWidth, $wrapper->style->textAlign === '-webkit-center', $rtl);
        $captionWidth = max($tableWidth, min($width, $least));

        // Captions wider than their table stick out at its end.
        return [$rtl ? $left - ($captionWidth - $tableWidth) : $left, $captionWidth];
    }

    /** @return list<Line> */
    private function linesOf(Box $box, float $width): array
    {
        $cached = $this->lines[$box] ?? null;
        if ($cached === null || $cached[0] !== $width) {
            $cached = [$width, $this->inline->lines($box, $width)];
            $this->lines[$box] = $cached;
        }

        return $cached[1];
    }

    private function borderBoxWidth(ComputedStyle $style, float $container): float
    {
        $edges = $this->horizontalEdges($style, $container);
        $margins = ($style->marginLeft?->resolve($container) ?? 0.0) + ($style->marginRight?->resolve($container) ?? 0.0);
        $width = $style->width === null
            ? $container - $margins
            : $this->toBorderBox($style->width->resolve($container), $edges, $style);
        if ($style->maxWidth !== null) {
            $width = min($width, $this->toBorderBox($style->maxWidth->resolve($container), $edges, $style));
        }

        return max($edges, $width, $this->toBorderBox($style->minWidth->resolve($container), $edges, $style));
    }

    /** BoxBuilder has resolved the percentages that refer to a set height. The others count as auto. */
    private function borderBoxHeight(ComputedStyle $style, float $container, float $natural): float
    {
        $edges = $style->borderTopWidth + $style->borderBottomWidth
            + $style->paddingTop->resolve($container) + $style->paddingBottom->resolve($container);
        $definite = static fn (?Length $length): bool => $length !== null && $length->percent === 0.0;
        $height = $style->height !== null && $definite($style->height)
            ? $this->toBorderBox($style->height->px, $edges, $style)
            : $natural;
        if ($style->maxHeight !== null && $definite($style->maxHeight)) {
            $height = min($height, $this->toBorderBox($style->maxHeight->px, $edges, $style));
        }
        if ($definite($style->minHeight)) {
            $height = max($height, $this->toBorderBox($style->minHeight->px, $edges, $style));
        }

        return max($edges, $height);
    }

    private function toBorderBox(float $size, float $edges, ComputedStyle $style): float
    {
        return $style->borderBox ? max($size, $edges) : $size + $edges;
    }

    private function horizontalEdges(ComputedStyle $style, float $container): float
    {
        return $style->borderLeftWidth + $style->borderRightWidth
            + $style->paddingLeft->resolve($container) + $style->paddingRight->resolve($container);
    }

    private function contentWidthFor(ComputedStyle $style, float $container): float
    {
        return max(0.0, $this->borderBoxWidth($style, $container) - $this->horizontalEdges($style, $container));
    }

    /** Where a block child sits across its container, whose direction says which margin gives way. */
    private function offsetX(ComputedStyle $style, float $container, float $width, bool $centre, bool $rtl): float
    {
        $start = ($rtl ? $style->marginRight : $style->marginLeft)?->resolve($container);
        $end = ($rtl ? $style->marginLeft : $style->marginRight)?->resolve($container);
        $free = $container - $width - ($start ?? 0.0) - ($end ?? 0.0);
        if ($start !== null) {
            $offset = $centre && $end !== null ? $start + max(0.0, $free / 2) : $start;
        } else {
            $offset = max(0.0, $end === null ? $free / 2 : $free);
        }

        return $rtl ? $container - $width - $offset : $offset;
    }

    /** Percentages left by BoxBuilder have nothing to refer to and count as unset. */
    private static function isZeroOrIndefinite(Length $length): bool
    {
        return $length->percent !== 0.0 || $length->px === 0.0;
    }
}
