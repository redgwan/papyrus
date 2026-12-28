<?php

declare(strict_types=1);

namespace Papyrus\Layout;

use Papyrus\Style\ComputedStyle;
use Papyrus\Style\Length;

/** Lays out block containers one page at a time. See docs/architecture.md for the contract. */
final class BlockLayout
{
    /** Absorbs rounding, so content that fits exactly is not pushed to the next page. */
    private const float EPSILON = 0.01;

    /** @var \WeakMap<Box, array{float, list<Line>}> */
    private \WeakMap $lines;

    /** @var \WeakMap<Box, array{float, bool}> */
    private \WeakMap $selfCollapsing;

    public function __construct(private readonly InlineLayout $inline)
    {
        $this->lines = new \WeakMap;
        $this->selfCollapsing = new \WeakMap;
    }

    /** Lays out the root box, whose margins do not collapse with its children's. */
    public function layoutRoot(Box $root, Constraints $constraints, ?BreakToken $token = null): Fragment
    {
        return $this->layout($root, $constraints, $token, true);
    }

    /** The first or resumed fragment of a box. Its x and its vertical margins are up to the parent. */
    private function layout(Box $box, Constraints $constraints, ?BreakToken $token, bool $isRoot = false): Fragment
    {
        $style = $box->style;
        $isFirst = $token === null;
        $consumed = $token->consumed ?? 0.0;
        $width = $this->borderBoxWidth($style, $constraints->width);
        $contentWidth = max(0.0, $width - $this->horizontalEdges($style, $constraints->width));
        $top = $isFirst ? $style->borderTopWidth + $style->paddingTop->resolve($constraints->width) : 0.0;
        $bottom = $style->borderBottomWidth + $style->paddingBottom->resolve($constraints->width);

        $fragment = new Fragment($box, width: $width, isFirst: $isFirst);
        // Room for the bottom edge is kept only where the box could end on this page.
        $limit = $constraints->available - $bottom;
        if ($box->hasInlineChildren()) {
            $end = $this->placeLines($fragment, $contentWidth, $top, $limit, $constraints->atPageTop, $token);
        } else {
            $left = $style->borderLeftWidth + $style->paddingLeft->resolve($constraints->width);
            $end = $this->placeChildren($fragment, $contentWidth, $left, $top, $limit, $constraints->atPageTop, $token, $isRoot);
            if ($box->children === [] && $box->marker !== null) {
                $end += $style->lineHeight;
            }
        }
        if ($fragment->moveToNextPage) {
            return $fragment;
        }
        if ($fragment->breakToken !== null) {
            return $this->split($fragment, $fragment->breakToken, $constraints->available, $end, $consumed);
        }

        $count = $box->hasInlineChildren() ? count($this->linesOf($box, $contentWidth)) : count($box->children);

        return $this->finish($fragment, $constraints, $end + $bottom, $consumed, $count);
    }

    /** Content continues on the next page: the fragment fills the rest of this one. */
    private function split(Fragment $fragment, BreakToken $token, float $available, float $end, float $consumed): Fragment
    {
        $fragment->height = max($available, $end);
        $fragment->isLast = false;
        $fragment->breakToken = new BreakToken($token->child, $token->inner, $consumed + $fragment->height, $token->forced);

        return $fragment;
    }

    /** All content is placed. A fixed or minimum height may still run past this page. */
    private function finish(Fragment $fragment, Constraints $constraints, float $natural, float $consumed, int $count): Fragment
    {
        $style = $fragment->box->style;
        $available = $constraints->available;
        $height = max(0.0, $this->borderBoxHeight($style, $constraints->width, $natural + $consumed) - $consumed);
        if ($height > $available + self::EPSILON) {
            $contentFits = $natural <= $available + self::EPSILON && $available > self::EPSILON;
            if (! $constraints->atPageTop && (! $contentFits || $style->breakInside === 'avoid')) {
                return $this->defer($fragment);
            }
            if ($contentFits) {
                $fragment->height = $available;
                $fragment->isLast = false;
                $fragment->breakToken = new BreakToken($count, null, $consumed + $available);

                return $fragment;
            }
        }
        $fragment->height = $height;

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
    private function placeLines(Fragment $fragment, float $width, float $top, float $limit, bool $atPageTop, ?BreakToken $token): float
    {
        $box = $fragment->box;
        $lines = $this->linesOf($box, $width);
        $start = $token->child ?? 0;
        $total = count($lines);
        $y = $top;
        $end = $start;
        while ($end < $total && $y + $lines[$end]->height <= $limit + self::EPSILON) {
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

    /** Returns the y at which the children end, before this box's bottom padding. */
    private function placeChildren(Fragment $fragment, float $width, float $left, float $top, float $limit, bool $atPageTop, ?BreakToken $token, bool $isRoot): float
    {
        $box = $fragment->box;
        $style = $box->style;
        $collapsesTop = $token === null && ! $isRoot && $this->collapsesThroughTop($style);
        $start = $token->child ?? 0;
        $y = $top;
        $pending = new MarginStrut;
        // While true, only margins that already belong to an ancestor have been seen.
        $adjoinsTop = $collapsesTop;
        $hasContent = false;
        $count = count($box->children);

        for ($i = $start; $i < $count; $i++) {
            $child = $box->children[$i];
            $inner = $i === $start ? $token?->inner : null;
            $resuming = $inner !== null;
            $forcedHere = $i > $start && $this->forcedBetween($box->children[$i - 1], $child);
            if ($forcedHere) {
                $fragment->breakToken = new BreakToken($i, null, 0.0, true);

                return $y;
            }

            $empty = ! $resuming && $this->isSelfCollapsing($child, $width);
            $margin = $resuming ? new MarginStrut : $this->topMargins($child, $width);
            if ($i === $start && $token !== null && ! $token->forced && ! $resuming) {
                // Margins next to an unforced break are dropped.
                $margin = new MarginStrut;
            }
            $strut = $pending->with($margin);
            $childY = $adjoinsTop ? $y : $y + $strut->sum();
            $childAtTop = $atPageTop && ! $hasContent;
            $placed = $this->layout($child, new Constraints($width, $limit - $childY, $childAtTop), $inner);

            $splitsAvoid = $placed->breakToken !== null && ! $placed->breakToken->forced && $child->style->breakInside === 'avoid';
            if ($placed->moveToNextPage || ($splitsAvoid && ! $resuming && ! $childAtTop)) {
                return $this->breakBefore($fragment, $i, $start, $atPageTop, $y);
            }

            $placed->x = $left + $this->offsetX($child->style, $width, $placed->width);
            $placed->y = $childY;
            $fragment->children[] = $placed;

            if ($placed->breakToken !== null) {
                $fragment->breakToken = new BreakToken($i, $placed->breakToken, 0.0, $placed->breakToken->forced);

                return $childY + $placed->height;
            }
            if ($empty) {
                $pending = $strut->with($this->bottomMargins($child, $width));

                continue;
            }
            $adjoinsTop = false;
            $hasContent = true;
            $y = $childY + $placed->height;
            $pending = $this->bottomMargins($child, $width);
        }

        // A margin that adjoins the bottom edge moves outside, unless it still adjoins the top.
        if ($adjoinsTop || (! $isRoot && $this->collapsesThroughBottom($style))) {
            return $y;
        }

        // Margins are cut off at the end of the page.
        return $y + min($pending->sum(), max(0.0, $limit - $y));
    }

    /**
     * Child $i does not fit. Breaks before it, or earlier when "avoid" ties it to the boxes above.
     */
    private function breakBefore(Fragment $fragment, int $i, int $start, bool $atPageTop, float $y): float
    {
        $children = $fragment->box->children;
        $at = $i;
        while ($at > $start && $this->avoidBetween($children[$at - 1], $children[$at])) {
            $at--;
        }
        if ($at === $start) {
            if (! $atPageTop) {
                $this->defer($fragment);

                return $y;
            }
            $at = $i;
        }
        $removed = $i - $at;
        if ($removed > 0) {
            $fragment->children = array_slice($fragment->children, 0, count($fragment->children) - $removed);
        }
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
        return $this->breakAfter($before) === 'avoid' || $this->breakBeforeValue($after) === 'avoid';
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
        if ($box->children === [] || $box->hasInlineChildren()) {
            return null;
        }

        return $box->children[$first ? 0 : count($box->children) - 1];
    }

    /** The box's top margin together with those of first children that collapse through it. */
    private function topMargins(Box $box, float $width): MarginStrut
    {
        $strut = MarginStrut::of($box->style->marginTop?->resolve($width) ?? 0.0);
        if ($box->hasInlineChildren() || ! $this->collapsesThroughTop($box->style)) {
            return $strut;
        }
        $inner = $this->contentWidthFor($box->style, $width);
        foreach ($box->children as $child) {
            $strut = $strut->with($this->topMargins($child, $inner));
            if (! $this->isSelfCollapsing($child, $inner)) {
                break;
            }
            $strut = $strut->with($this->bottomMargins($child, $inner));
        }

        return $strut;
    }

    private function bottomMargins(Box $box, float $width): MarginStrut
    {
        $strut = MarginStrut::of($box->style->marginBottom?->resolve($width) ?? 0.0);
        if ($box->hasInlineChildren() || ! $this->collapsesThroughBottom($box->style)) {
            return $strut;
        }
        $inner = $this->contentWidthFor($box->style, $width);
        foreach (array_reverse($box->children) as $child) {
            $strut = $strut->with($this->bottomMargins($child, $inner));
            if (! $this->isSelfCollapsing($child, $inner)) {
                break;
            }
            $strut = $strut->with($this->topMargins($child, $inner));
        }

        return $strut;
    }

    private function collapsesThroughTop(ComputedStyle $style): bool
    {
        return ! $style->hasSpacingAbove();
    }

    private function collapsesThroughBottom(ComputedStyle $style): bool
    {
        return ! $style->hasSpacingBelow() && $style->height === null && self::isZero($style->minHeight);
    }

    private function isSelfCollapsing(Box $box, float $width): bool
    {
        $cached = $this->selfCollapsing[$box] ?? null;
        if ($cached === null || $cached[0] !== $width) {
            $cached = [$width, $this->findSelfCollapsing($box, $width)];
            $this->selfCollapsing[$box] = $cached;
        }

        return $cached[1];
    }

    private function findSelfCollapsing(Box $box, float $width): bool
    {
        $style = $box->style;
        if ($style->hasSpacingAbove() || $style->hasSpacingBelow() || ! self::isZero($style->minHeight)
            || ($style->height !== null && ! self::isZero($style->height)) || $box->marker !== null) {
            return false;
        }
        $inner = $this->contentWidthFor($style, $width);
        if ($box->hasInlineChildren()) {
            return $this->linesOf($box, $inner) === [];
        }

        return array_all($box->children, fn (Box $child): bool => $this->isSelfCollapsing($child, $inner));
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

    /** Percentage heights count as auto: the page flow has no definite height to refer to. */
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

    private function offsetX(ComputedStyle $style, float $container, float $width): float
    {
        $left = $style->marginLeft?->resolve($container);
        $right = $style->marginRight?->resolve($container);
        $free = $container - $width - ($left ?? 0.0) - ($right ?? 0.0);
        if ($left !== null) {
            return $left;
        }

        return max(0.0, $right === null ? $free / 2 : $free);
    }

    private static function isZero(Length $length): bool
    {
        return $length->px === 0.0 && $length->percent === 0.0;
    }
}
