<?php

declare(strict_types=1);

namespace Papyrus\Layout;

use Papyrus\Budget;
use Papyrus\Style\ComputedStyle;
use Papyrus\Style\Side;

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

    /** @var \WeakMap<Box, array{float, Line|null}> First lines of blocks that are not laid out as a whole */
    private \WeakMap $firstLines;

    /** @var \WeakMap<Box, true> Blocks that end below a float, so that margins do not reach through their bottom */
    private \WeakMap $endsCleared;

    /** Whether floats have been met, so that the lines of a block may depend on its place */
    private bool $hasFloats = false;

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
        $this->firstLines = new \WeakMap;
        $this->endsCleared = new \WeakMap;
    }

    /** Not kept, as the two would hold each other in memory until PHP looks for cycles. */
    private function tables(): TableLayout
    {
        return new TableLayout($this, $this->models, $this->page);
    }

    /** Likewise not kept. */
    private function floats(): FloatPlacement
    {
        return new FloatPlacement($this, $this->models);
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

    /**
     * A box out of the flow. Its margins and place are up to the caller.
     *
     * @param  float|null  $width  Border-box width, unless the box finds out itself
     * @param  Constraints  $constraints  The width is the container's, for percentages
     */
    public function layoutIndependent(Box $box, ?float $width, Constraints $constraints, ?BreakToken $token): Fragment
    {
        return $this->layout($box, $constraints, $token, true, $width);
    }

    /** Width of the image in a block made for it. */
    public function imageWidth(Box $wrapper, float $container): float
    {
        return $this->firstLine($wrapper, BoxSizes::contentWidthFor($wrapper->style, $container))->items[0]->width ?? 0.0;
    }

    /** What a cell needs at the top of a page. */
    public function leastCellHeight(Box $cell, float $width, float $tableWidth): float
    {
        $style = $cell->style;

        return $this->leastHeight($cell, $tableWidth, max(0.0, $width - BoxSizes::horizontalEdges($style, $tableWidth)))
            + $style->borderBottomWidth + $style->paddingBottom->resolve($tableWidth);
    }

    /** The first or resumed fragment of a box. Its x and its vertical margins are up to the parent. */
    private function layout(Box $box, Constraints $constraints, ?BreakToken $token, bool $isRoot = false, ?float $ownWidth = null): Fragment
    {
        if ($box->marker === null || ($token !== null && ! $token->marker)) {
            return $this->part($box, $constraints, $token, $isRoot, $ownWidth);
        }
        $context = $isRoot ? null : $constraints->floats?->context;
        // Its own floats do not move its marker. Those of an item that goes on may stand here already.
        $count = $context?->countBefore($token === null ? [] : self::floatsIn($box)) ?? 0;
        $fragment = $this->part($box, $constraints, $token, $isRoot, $ownWidth);
        if ($count > 0) {
            $this->moveMarker($fragment, $constraints, $count);
        }
        $next = $fragment->breakToken;
        if ($next !== null && $next->remaining === null && ! self::hasLines($fragment)) {
            // A number stays with the first line.
            $fragment->breakToken = new BreakToken($next->child, $next->inner, $next->consumed, $next->forced, marker: true, resume: $next->resume);
            $fragment->hasMarker = false;
        } else {
            $fragment->hasMarker = true;
        }

        return $fragment;
    }

    private function moveMarker(Fragment $item, Constraints $constraints, int $count): void
    {
        $space = $constraints->floats;
        if ($space === null) {
            return;
        }
        $style = $item->box->style;
        $line = self::firstLineOf($item, 0.0, $constraints->width)
            ?? [$item->isFirst ? $style->borderTopWidth + $style->paddingTop->resolve($constraints->width) : 0.0, $this->inline->strutHeight($style)];
        $isRtl = $style->direction === 'rtl';
        $edge = $isRtl ? $item->width - $style->borderRightWidth - $style->paddingRight->resolve($constraints->width)
            : $style->borderLeftWidth + $style->paddingLeft->resolve($constraints->width);
        $item->intrusion = $space->context->intrusion($isRtl ? Side::Right : Side::Left, $space->x + $edge, $space->y + $line[0], $line[1], $count);
    }

    /** @return array{float, float}|null The top, from that of the outermost fragment, and the height of its first line */
    private static function firstLineOf(Fragment $fragment, float $y, float $container): ?array
    {
        $style = $fragment->box->style;
        if ($fragment->lines !== []) {
            $top = $fragment->isFirst ? $style->borderTopWidth + $style->paddingTop->resolve($container) : 0.0;

            return [$y + $top + $fragment->lines[0]->y, $fragment->lines[0]->height];
        }
        $width = BoxSizes::contentWidthFor($style, $container);
        foreach ($fragment->children as $child) {
            $line = self::firstLineOf($child, $y + $child->y, $width);
            if ($line !== null) {
                return $line;
            }
        }

        return null;
    }

    private static function hasLines(Fragment $fragment): bool
    {
        return $fragment->lines !== [] || array_any($fragment->children, self::hasLines(...));
    }

    private function part(Box $box, Constraints $constraints, ?BreakToken $token, bool $isRoot, ?float $ownWidth): Fragment
    {
        Budget::check();
        if (self::isTable($box)) {
            return $this->tables()->layout($box, $constraints, $token);
        }
        $style = $box->style;
        $isCell = $ownWidth !== null && $style->display === 'table-cell';
        $width = $ownWidth ?? BoxSizes::borderBoxWidth($style, $constraints->width);
        $fragment = new Fragment($box, width: $width, isFirst: $token === null);
        if ($token?->remaining !== null) {
            return $this->fill($fragment, $token->remaining, $constraints->available, $token->consumed);
        }

        $contentWidth = max(0.0, $width - BoxSizes::horizontalEdges($style, $constraints->width));
        $top = $token === null ? $style->borderTopWidth + $style->paddingTop->resolve($constraints->width) : 0.0;
        $bottom = $style->borderBottomWidth + $style->paddingBottom->resolve($constraints->width);
        // A set height that ends on this page is not longer for what its content runs over it.
        $endsHere = ! $isCell && $style->height !== null && $style->height->percent === 0.0
            && BoxSizes::borderBoxHeight($style, $constraints->width, 0.0) - ($token->consumed ?? 0.0) <= $constraints->available - $constraints->reserve + self::EPSILON;
        $reserve = $endsHere ? 0.0 : $bottom + $constraints->reserve;
        $resume = $token?->resume;
        if ($resume !== null && $resume->isFrom($contentWidth)) {
            $token = $this->refit($box, $token, $resume, $contentWidth, $constraints->width);
            $resume = $token->resume;
        }
        $space = $constraints->floats;
        $context = null;
        // Without a context around it, which whoever calls has to see to, a box is one: no float gets lost.
        if ((($box->notes->floats ?? false) && ($isRoot || $space === null || $box->startsContext())) || ($resume !== null && $resume->floats !== [])) {
            $this->hasFloats = true;
            $context = new FloatContext($constraints->available, $reserve, $constraints->atPageTop);
            $space = new FloatSpace($context, 0.0, 0.0);
        } elseif ($space !== null && ($isRoot || $box->startsContext())) {
            $space = null;
        }
        $inner = new Constraints($contentWidth, $constraints->available, $constraints->atPageTop, $reserve, $space);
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
        $left = $style->borderLeftWidth + $style->paddingLeft->resolve($constraints->width);
        $carried = $context === null || $resume === null ? [] : $this->floats()->carry($context, $resume->floats);
        $fragment->floats = $carried;
        $open = $context === null ? 0 : count($context->open);
        if ($resume !== null && $resume->isDone) {
            $end = $top;
        } elseif ($box->hasInlineChildren()
            && ($resume?->position !== null || ($space !== null && (($box->notes->floats ?? false) || $space->context->reaches($space->y + $top))))) {
            // Without floats only a page of another width leads here.
            $space ??= new FloatSpace(new FloatContext($constraints->available, $reserve, $constraints->atPageTop), 0.0, 0.0);
            $end = (new LinesBesideFloats($this->inline, $this->floats(), $fragment, $inner, $space, $left, $token))->place($top);
        } elseif ($box->hasInlineChildren()) {
            $end = LinePlacement::place($fragment, $this->linesOf($box, $contentWidth), $inner, $top, $token);
        } else {
            $end = $this->placeChildren($fragment, $inner, $left, $top, $token, $isRoot, $endsHere);
        }
        if ($fragment->moveToNextPage) {
            if ($context === null || $token === null || $carried === []) {
                return $fragment;
            }
            // Floats from the page before leave no room for anything else, which stays as it was.
            $fragment->moveToNextPage = false;
            $fragment->floats = $carried;
            $fragment->breakToken = $token;
            $context->open = array_slice($context->open, 0, $open);
            $end = $top;
        }
        if ($context !== null) {
            if ($context->open !== [] && $context->isEmpty() && $end <= $top && ! $constraints->atPageTop) {
                // All there is are floats that do not fit here.
                return $fragment->defer();
            }
            $end = $context->end($end);
            $next = $fragment->breakToken;
            if ($context->open !== [] || $next?->resume?->floats) {
                $next ??= new BreakToken(0, resume: new Resume(isDone: true));
                $fragment->breakToken = new BreakToken($next->child, $next->inner, 0.0, $next->forced, null, $next->marker, ($next->resume ?? new Resume)->withFloats($context->open, $contentWidth));
            }
        }
        if ($fragment->breakToken !== null) {
            return $this->split($fragment, $fragment->breakToken, $constraints->available, $end, $token->consumed ?? 0.0);
        }
        if ($box->marker !== null && $token === null && $end === $top) {
            $end += $this->inline->strutHeight($style);
        }

        return $this->finish($fragment, $constraints, $end, $end + $bottom, $token->consumed ?? 0.0, $isCell);
    }

    /**
     * The token of a box that is wider or narrower on this page than on the one before.
     *
     * @param  float  $container  Width of the box around it
     */
    private function refit(Box $box, BreakToken $token, Resume $resume, float $width, float $container): BreakToken
    {
        $child = $token->child;
        $position = $resume->position;
        if ($position === null && $box->hasInlineChildren() && ! $resume->isDone && $child > 0) {
            // Lines were counted. Where the next one begins in the text holds at any width.
            $steps = $this->inline->steps($this->inline->text($box, (float) $resume->inside));
            $steps->lines($child);
            $position = $steps->position() ?? $steps->end();
            $child = 0;
        }
        $style = $box->style;
        $floats = $resume->floats === [] ? [] : $this->models->paths->refit(
            $box,
            $resume->floats,
            $style->borderLeftWidth + $style->paddingLeft->resolve($container),
            $width,
        );

        return new BreakToken($child, $token->inner, $token->consumed, $token->forced, $token->remaining, $token->marker, new Resume($position, $resume->width === null ? null : 0.0, $floats, $resume->isDone, $width));
    }

    /** Content continues on the next page: the fragment fills the rest of this one. */
    private function split(Fragment $fragment, BreakToken $token, float $available, float $end, float $consumed): Fragment
    {
        $fragment->height = max($available, $end);
        $fragment->isLast = false;
        $fragment->breakToken = new BreakToken($token->child, $token->inner, $consumed + $fragment->height, $token->forced, null, $token->marker, $token->resume);

        return $fragment;
    }

    /** All content is placed, ending at $end. The box's own height may still run past this page. */
    private function finish(Fragment $fragment, Constraints $constraints, float $end, float $natural, float $consumed, bool $isCell): Fragment
    {
        $style = $fragment->box->style;
        $available = $constraints->available;
        $height = $isCell ? $natural : BoxSizes::borderBoxHeight($style, $constraints->width, $natural + $consumed) - $consumed;
        if ($consumed > 0) {
            // Content that outgrew a fixed height keeps its place, so nothing is drawn over it.
            $height = max($height, $natural);
        }
        $limit = $available - $constraints->reserve + self::EPSILON;
        $tooTall = $height > $available + self::EPSILON;
        if ($height > $limit && ! $constraints->atPageTop
            && (! $tooTall || $natural > $limit || $available <= self::EPSILON || $style->breakInside === 'avoid')) {
            return $fragment->defer();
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
        $space = $constraints->floats;
        $context = $space?->context;
        /** @var array<int, int> $open by child: how many floats were open before it */
        $open = [];
        // The last box is empty and stands below a float that it clears.
        $isCleared = false;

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
            $before = $pending;
            $own = null;
            $empty = $through;
            if ($context !== null) {
                $open[$i] = count($context->open);
                if ($inner === null && ($child->notes->clears ?? false)) {
                    if (($child->notes->floats ?? false) || ($child->style->placement?->clear === null && ! $context->isEmpty())) {
                        // Whether it has a height depends on the floats.
                        $through = null;
                    }
                    $own = $through ?? $this->marginsAboveClear($child, $width, $space->at($left, $y), $pending);
                }
            }
            if ($inner === null && ! $dropMargins) {
                $pending = $pending->with($own ?? $through ?? $this->topMargins($child, $width));
            }
            $childAtTop = $constraints->atPageTop && ! $hasContent && ($context === null || $context->isEmpty());
            $childY = $adjoinsTop ? $y : $y + $pending->sum();
            if ($through !== null && $context !== null && ($child->notes->floats ?? false) && ! $adjoinsTop && ! $dropMargins) {
                // Floats in a box without a height stand where its content would, above its bottom margin.
                $childY = $y + $before->with($this->topMargins($child, $width))->sum();
            }
            if ($empty !== null || $this->isHollow($child, $width)) {
                $childY = min($childY, max($y, $limit));
            } elseif ($childAtTop && $childY > $y && $limit < TableLayout::ENDLESS / 2 && $childY + $this->leastHeight($child, $width) >= $limit) {
                // A margin must not push the first content off the page.
                $childY = $y;
            }
            $origin = $left;
            $container = $used = $width;
            $childSpace = null;
            $isMoved = false;
            if ($context !== null) {
                $clear = $inner === null ? $child->style->placement?->clear : null;
                $bottom = $clear === null ? -INF : $context->clear($clear) - $space->y;
                $isMoved = $bottom > $childY;
                if ($isMoved) {
                    // The page cuts off the margin of a float.
                    $childY = $bottom === INF ? INF : min($bottom, max($childY, $limit));
                }
                if ($childY < INF && $child->startsContext()) {
                    $known = $inner === null ? null : $token?->resume->width ?? $width;
                    $known = $known === 0.0 ? null : $known;
                    $spot = $context->isEmpty() ? [$space->y + $childY, $space->x + $left, $width, $known ?? $width]
                        : $this->floats()->beside($context, $child, $space->y + $childY, $space->x + $left, $width, $known);
                    [$childY, $origin, $container, $used] = $spot ?? [INF, 0.0, $width, $width];
                    $childY -= $space->y;
                    $origin -= $space->x;
                }
                if ($childY === INF) {
                    return $this->breakBefore($fragment, $i, $start, $constraints, $y, $token, $open);
                }
                $childSpace = $child->startsContext() ? null : $space->at(
                    $left + BoxSizes::offsetX($child->style, $width, BoxSizes::borderBoxWidth($child->style, $width), $box->style->textAlign === '-webkit-center', $box->style->direction === 'rtl'),
                    $childY,
                );
            }
            $room = $empty === null ? $limit - $childY : max(0.0, $limit - $childY);
            $reserve = $i === $last ? $constraints->reserve : 0.0;
            $placed = $this->layout($child, new Constraints($used, $room, $childAtTop, $reserve, $childSpace), $inner);

            $splitsAvoid = $placed->breakToken !== null && ! $placed->breakToken->forced && $child->style->breakInside === 'avoid';
            if ($context !== null && count($context->open) > $open[$i]) {
                $splitsAvoid = $splitsAvoid || $child->style->breakInside === 'avoid';
                $context->keepEffects($open[$i], $child->style);
            }
            if ($placed->moveToNextPage || ($splitsAvoid && $inner === null && ! $childAtTop && ($context === null || ! $context->isTop($space->y + $childY)))) {
                return $this->breakBefore($fragment, $i, $start, $constraints, $y, $token, $open);
            }
            if ($through === null && $empty !== null && $placed->height <= 0.0 && $placed->breakToken === null) {
                // Nothing in it had to clear a float after all.
                $through = $empty;
                $pending = $dropMargins ? $before : $before->with($empty);
            }
            if ($through !== null && $isMoved) {
                // What follows is as far from the floats as this box's own margins say.
                $isCleared = true;
                $adjoinsTop = $dropMargins = false;
                $y = $childY - $this->topMargins($child, $width)->sum();
                $pending = $through;
            }

            $centre = $box->style->textAlign === '-webkit-center';
            $placed->x = $origin + BoxSizes::offsetX($child->style, $container, $placed->width, $centre, $box->style->direction === 'rtl');
            $placed->y = $childY;
            $fragment->children[] = $placed;
            if ($endsHere && $i >= $last && $placed->breakToken !== null && self::isEmptyRest($child, $placed->breakToken)) {
                // The empty end of a child that is higher than this box needs no page of its own.
                $placed->breakToken = null;
            }
            if ($placed->breakToken !== null) {
                $fragment->breakToken = new BreakToken($i, $placed->breakToken, 0.0, $placed->breakToken->forced, resume: $used === $outer[1] || $caption !== null ? null : new Resume(width: $used, inside: $outer[1]));

                return $childY + $placed->height;
            }
            if ($through === null) {
                $adjoinsTop = false;
                $dropMargins = false;
                $hasContent = true;
                $isCleared = false;
                $y = $childY + $placed->height;
                $pending = $this->bottomMargins($child, $width);
            }
        }

        // A margin that adjoins the bottom edge moves outside, unless it still adjoins the top.
        if ($adjoinsTop || (! $isRoot && ! $isCleared && $this->collapsesThroughBottom($box))) {
            return $y;
        }
        if ($isCleared) {
            $this->endsCleared[$box] = true;
        }

        // Margins are cut off at the end of the page.
        return $y + min($pending->sum(), max(0.0, $limit - $constraints->reserve - $y));
    }

    /** Whether nothing but height is left of a box that was split. */
    private static function isEmptyRest(Box $box, BreakToken $token): bool
    {
        while ($token->remaining === null) {
            if ($token->inner === null || $token->marker || $token->resume !== null || $token->child !== count($box->children) - 1) {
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

    /**
     * Child $i does not fit. Breaks before it, or earlier when "avoid" ties it to the boxes above.
     *
     * @param  array<int, int>  $open  By child: how many floats were open before it
     */
    private function breakBefore(Fragment $fragment, int $i, int $start, Constraints $constraints, float $y, ?BreakToken $token, array $open): float
    {
        $context = $constraints->floats?->context;
        $children = $fragment->box->children;
        $at = $i;
        while (($above = $this->above($children, $at, $start)) !== null && $this->avoidBetween($children[$above], $children[$at])) {
            $at = $above;
        }
        $first = $start;
        while ($first < $at && $this->throughMargins($children[$first], $constraints->width) !== null
            && $fragment->children[$first - $start]->height <= 0.0 && ! self::holdsFloats($fragment->children[$first - $start])) {
            $first++;
        }
        if ($first === $at) {
            // Nothing visible would stay on this page.
            if (! $constraints->atPageTop) {
                $fragment->defer();

                return $y;
            }
            // Floats from the page before are enough for a page.
            $at = $context !== null && $context->isResumed ? $at : $i;
        }
        if ($context !== null) {
            $context->open = array_slice($context->open, 0, $open[$at]);
        }
        $fragment->children = array_slice($fragment->children, 0, $at - $start);
        // A child that has begun, but has no room on this page, goes on from where it was.
        $fragment->breakToken = $at === $start && $token !== null
            ? new BreakToken($at, $token->inner, 0.0, $token->forced, null, $token->marker, $token->resume?->withFloats([]))
            : new BreakToken($at);
        $last = $fragment->children[count($fragment->children) - 1] ?? null;

        return $last === null ? $y : $last->y + $last->height;
    }

    /**
     * The box before child $at. Blocks that hold floats alone are looked through, as CSS has none there.
     *
     * @param  list<Box>  $children
     */
    private function above(array $children, int $at, int $start): ?int
    {
        for ($i = $at - 1; $i > $start && self::isOnlyFloats($children[$i]); $i--);

        return $i >= $start ? $i : null;
    }

    private static function isOnlyFloats(Box $box): bool
    {
        return ($box->notes->floats ?? false) && $box->hasInlineChildren()
            && array_all($box->children, static fn (Box $child): bool => $child->kind === BoxKind::Float || ($child->kind === BoxKind::Text && trim($child->text) === ''));
    }

    /** Whether a box shows nothing and has no height, though its margins do not collapse through it. */
    private function isHollow(Box $box, float $width): bool
    {
        $style = $box->style;

        return $style->placement?->isContext && $this->isEmptyInside($box, $width) && ! $style->hasSpacingAbove() && ! $style->hasSpacingBelow()
            && BoxSizes::isZeroOrIndefinite($style->minHeight) && ($style->height === null || BoxSizes::isZeroOrIndefinite($style->height));
    }

    private function isEmptyInside(Box $box, float $width): bool
    {
        $inner = BoxSizes::contentWidthFor($box->style, $width);

        return ! $box->hasInlineChildren() && array_all($box->children, fn (Box $child): bool => $this->throughMargins($child, $inner) !== null && ! ($child->notes->floats ?? false));
    }

    /** Whether floats stand in the text of a box, so that it shows something without having a height. */
    private static function holdsFloats(Fragment $fragment): bool
    {
        return $fragment->floats !== [] || array_any($fragment->children, self::holdsFloats(...));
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
        if (! $top && isset($this->endsCleared[$box])) {
            return $strut;
        }
        if (self::isTable($box) || $box->hasInlineChildren() || ! ($top ? $this->collapsesThroughTop($box) : $this->collapsesThroughBottom($box))) {
            return $strut;
        }
        $inner = BoxSizes::contentWidthFor($style, $width);
        foreach ($top ? $box->children : array_reverse($box->children) as $child) {
            $through = ! $top && isset($this->endsCleared[$child]) ? null : $this->throughMargins($child, $inner);
            if ($through === null) {
                return $strut->with($this->edgeMargins($child, $inner, $top));
            }
            $strut = $strut->with($through);
        }

        return $strut;
    }

    /**
     * Like topMargins(), but a box that moves below a float leaves the margins it would collapse
     * with (CSS 2.2, 9.5.2 and 8.3.1). Whether it moves depends on where those margins lead.
     *
     * @param  FloatSpace  $space  The left edge of the box's container, and where the margins begin
     * @param  MarginStrut  $above  Margins that collapse with them
     * @param  WaitingFloats  $passed  Floats met on the way
     * @param  bool  $stops  Set when a box moves
     */
    private function marginsAboveClear(Box $box, float $width, FloatSpace $space, MarginStrut $above, WaitingFloats $passed = new WaitingFloats, bool &$stops = false): MarginStrut
    {
        $style = $box->style;
        $strut = MarginStrut::of($style->marginTop?->resolve($width) ?? 0.0);
        if ($box->startsContext() || $box->hasInlineChildren() || ! $this->collapsesThroughTop($box)) {
            return $strut;
        }
        $inner = BoxSizes::contentWidthFor($style, $width);
        $space = $space->at(BoxSizes::offsetX($style, $width, BoxSizes::borderBoxWidth($style, $width), false, false) + $style->paddingLeft->resolve($width), 0.0);
        foreach ($box->children as $child) {
            $through = $this->throughMargins($child, $inner);
            if ($child->style->placement?->clear !== null || $child->startsContext()) {
                $y = $above->with($strut)->with($through ?? $this->topMargins($child, $inner))->sum();
                if ($this->moves($child, $inner, $space->at(0.0, $y), $passed)) {
                    $stops = true;

                    return $strut;
                }
            }
            if ($through === null || ($child->notes->clears ?? false)) {
                $strut = $strut->with($this->marginsAboveClear($child, $inner, $space, $above->with($strut), $passed, $stops));
                if ($through === null || $stops) {
                    return $strut;
                }
            }
            $strut = $strut->with($through);
            if ($child->notes->floats ?? false) {
                foreach (self::floatsIn($child) as $float) {
                    $passed->add($float->style->placement->float ?? Side::Left, $this->floats()->outerWidth($float, $inner));
                }
            }
        }

        return $strut;
    }

    /**
     * Whether a box has to go below floats.
     *
     * @param  WaitingFloats  $passed  Those that have no place yet
     */
    private function moves(Box $box, float $width, FloatSpace $space, WaitingFloats $passed): bool
    {
        $clear = $box->style->placement?->clear;
        if ($clear !== null && ($space->context->clear($clear) > $space->y
            || $passed->areOn($clear))) {
            return true;
        }

        return $box->startsContext() && (! $passed->isEmpty() || $space->context->reaches($space->y))
            && ! $this->floats()->fitsBeside($space, $box, $width, $passed);
    }

    /**
     * The floats in the text of a box and of the blocks in it, in the order of the document.
     *
     * @return \Generator<int, Box>
     */
    private static function floatsIn(Box $box): \Generator
    {
        $stack = [$box];
        while (($box = array_pop($stack)) !== null) {
            if (! ($box->notes->floats ?? false)) {
                continue;
            }
            if ($box->hasInlineChildren()) {
                yield from Floats::in($box);
            } else {
                array_push($stack, ...array_reverse($box->children));
            }
        }
    }

    private function collapsesThroughTop(Box $box): bool
    {
        return ! $box->style->hasSpacingAbove() && ! self::keepsMargins($box);
    }

    private function collapsesThroughBottom(Box $box): bool
    {
        $style = $box->style;

        return ! $style->hasSpacingBelow() && ! self::keepsMargins($box) && ($style->height === null || $style->height->percent !== 0.0)
            && BoxSizes::isZeroOrIndefinite($style->minHeight);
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
            || ! BoxSizes::isZeroOrIndefinite($style->minHeight)
            || ($style->height !== null && ! BoxSizes::isZeroOrIndefinite($style->height))) {
            return null;
        }
        $strut = MarginStrut::of($style->marginTop?->resolve($width) ?? 0.0)
            ->with(MarginStrut::of($style->marginBottom?->resolve($width) ?? 0.0));
        $inner = BoxSizes::contentWidthFor($style, $width);
        if ($box->hasInlineChildren()) {
            return $this->firstLine($box, $inner) === null ? $strut : null;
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
    public function leastHeight(Box $box, float $width, ?float $contentWidth = null): float
    {
        $height = 0.0;
        while (true) {
            if (self::isTable($box)) {
                return $height + $this->tables()->leastHeight($box, $width);
            }
            $style = $box->style;
            $height += $style->borderTopWidth + $style->paddingTop->resolve($width);
            $width = $contentWidth ?? BoxSizes::contentWidthFor($style, $width);
            $contentWidth = null;
            if ($box->hasInlineChildren()) {
                return $height + ($this->firstLine($box, $width)->height ?? 0.0);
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

    /** Captions, the block around a table and its captions, and what CSS makes one start a formatting context of their own. */
    private static function keepsMargins(Box $box): bool
    {
        return $box->style->display !== 'table' && $box->startsContext();
    }

    /**
     * Left edge and width of the captions in the block around a table.
     *
     * @return array{float, float}
     */
    public function captionArea(Box $wrapper, float $width): array
    {
        $table = array_find($wrapper->children, self::isTable(...));
        $tableWidth = $table === null ? $width : $this->models->shape($table, $width)->width;
        $least = $this->models->captionWidth($wrapper, $width);
        $rtl = $wrapper->style->direction === 'rtl';
        $left = $table === null ? 0.0 : BoxSizes::offsetX($table->style, $width, $tableWidth, $wrapper->style->textAlign === '-webkit-center', $rtl);
        $captionWidth = max($tableWidth, min($width, $least));

        // Captions wider than their table stick out at its end.
        return [$rtl ? $left - ($captionWidth - $tableWidth) : $left, $captionWidth];
    }

    /** The first line in the whole width. Beside floats it may come out differently. */
    private function firstLine(Box $box, float $width): ?Line
    {
        $cached = $this->lines[$box] ?? null;
        if (! $this->hasFloats || ($cached !== null && $cached[0] === $width)) {
            return $this->linesOf($box, $width)[0] ?? null;
        }
        $first = $this->firstLines[$box] ?? null;
        if ($first === null || $first[0] !== $width) {
            $first = [$width, $this->inline->steps($this->inline->text($box, $width))->next(new LineRoom($width))];
            $this->firstLines[$box] = $first;
        }

        return $first[1];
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
}
