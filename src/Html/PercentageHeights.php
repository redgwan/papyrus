<?php

declare(strict_types=1);

namespace Papyrus\Html;

use Closure;
use Papyrus\Budget;
use Papyrus\Layout\Box;
use Papyrus\Layout\BoxKind;
use Papyrus\Style\ComputedStyle;
use Papyrus\Style\Length;

/**
 * Turns percentage heights into pixels where the block around the box has a set height. Others stay
 * and count as auto, as do those of table parts.
 *
 * 100 % or more cannot fit beside other content: on a block as high as the page, what follows would
 * take a page of its own each time. So it counts as auto too if content follows in the same block,
 * and for a box that is not split also if content stands before it.
 */
final class PercentageHeights
{
    /** @var \WeakMap<Box, true> blocks made for the content of others, which percentages look through */
    private \WeakMap $passing;

    /** @var \WeakMap<ComputedStyle, array{float, bool, ComputedStyle}> container height, whether 100 % is auto, and the result */
    private \WeakMap $known;

    private bool $isNeeded = false;

    /**
     * @param  Closure(ComputedStyle, array<string, mixed>): ComputedStyle  $restyle
     * @param  Closure(list<Box>): bool  $isBlank  Whether inline content leaves no trace in a line
     */
    public function __construct(private readonly Closure $restyle, private readonly Closure $isBlank)
    {
        $this->reset();
    }

    /** To be told of every style, so that documents without such heights cost nothing. */
    public function note(ComputedStyle $style): void
    {
        $this->isNeeded = $this->isNeeded || $style->minHeight->percent !== 0.0
            || ($style->height->percent ?? 0.0) !== 0.0 || ($style->maxHeight->percent ?? 0.0) !== 0.0;
    }

    /** $box is not an element's: its children belong to the block around it. */
    public function lookThrough(Box $box): Box
    {
        $this->passing[$box] = true;

        return $box;
    }

    /** @param Box $root The finished tree, which has no container */
    public function resolve(Box $root): Box
    {
        $result = $this->isNeeded ? $this->box($root, null, false, false) : $root;
        $this->reset();

        return $result;
    }

    /** @param Box $root Boxes that are not in the tree: a running element, which stands in a page margin */
    public function apart(Box $root): Box
    {
        return $this->isNeeded ? $this->box($root, null, false, false) : $root;
    }

    private function reset(): void
    {
        $this->passing = new \WeakMap();
        $this->known = new \WeakMap();
        $this->isNeeded = false;
    }

    /**
     * @param  float|null  $base  Height of the container, if it is set
     * @param  bool  $before  Whether content above takes some of it
     * @param  bool  $after  Whether content below does
     */
    private function box(Box $box, ?float $base, bool $before, bool $after): Box
    {
        Budget::check();
        if ($box->kind === BoxKind::Float || $box->kind === BoxKind::Positioned) {
            // Out of the flow, so it takes no height from others, nor they from it. A positioned box
            // learns its containing block only on the page.
            $box->children = [$this->box($box->children[0], $box->kind === BoxKind::Float ? $base : null, false, false)];

            return $box;
        }
        $isPassing = $box->kind === BoxKind::Inline || $box->kind === BoxKind::Atomic || isset($this->passing[$box]) || self::holdsCaption($box);
        if (! $isPassing) {
            if ($base !== null && ($box->kind === BoxKind::Block || $box->kind === BoxKind::Image) && ! str_starts_with($box->style->display, 'table-')) {
                $isWhole = $box->kind === BoxKind::Image || $box->style->breakInside === 'avoid';
                $style = $this->style($box->style, $base, $after || ($before && $isWhole));
                $box = $style === $box->style ? $box : $box->withStyle($style);
            }
            $height = $box->kind === BoxKind::Block ? self::contentHeight($box->style) : null;
            // Below other content even the inside of a box of the full height has less room than that.
            $before = $before && $base !== null && $height !== null && self::isFull($height, $base);
            $after = false;
            $base = $height;
        }
        if ($box->children !== []) {
            $box->children = $this->boxes($box->children, $base, $before, $after);
        }

        return $box;
    }

    /**
     * @param  list<Box>  $boxes
     * @return list<Box>
     */
    private function boxes(array $boxes, ?float $base, bool $before, bool $after): array
    {
        $above = $below = [];
        if ($base === null || count($boxes) < 2) {
            // Nothing else can take height from the box.
        } elseif ($boxes[0]->kind !== BoxKind::Block) {
            return $this->lines($boxes, $base, $before, $after);
        } else {
            $isSolid = array_map(fn (Box $box): bool => $this->isSolid($box, true), $boxes);
            $above = self::neighbours($boxes, $isSolid, 1);
            $below = self::neighbours($boxes, $isSolid, -1);
        }
        foreach ($boxes as $i => $box) {
            $boxes[$i] = $this->box(
                $box,
                $base,
                $before || (isset($above[$i]) && ! self::overlap($above[$i], $box)),
                $after || (isset($below[$i]) && ! self::overlap($box, $below[$i])),
            );
        }

        return $boxes;
    }

    /**
     * What shares a line with an image takes no height from it, only what stands on other lines.
     *
     * @param  list<Box>  $boxes  Inline content
     * @return list<Box>
     */
    private function lines(array $boxes, float $base, bool $before, bool $after): array
    {
        $lines = $solid = [];
        $line = 0;
        foreach ($boxes as $i => $box) {
            $lines[$i] = $line;
            if ($box->kind === BoxKind::LineBreak) {
                $line++;
            } elseif ($this->isSolid($box)) {
                $solid[] = $line;
            }
        }
        foreach ($boxes as $i => $box) {
            $boxes[$i] = $this->box($box, $base, $before || ($solid[0] ?? $line) < $lines[$i], $after || ($solid[count($solid) - 1] ?? 0) > $lines[$i]);
        }

        return $boxes;
    }

    /**
     * For each box the nearest one with content on one side, unless a forced break stands between.
     *
     * @param  list<Box>  $boxes
     * @param  list<bool>  $isSolid
     * @param  1|-1  $step  1 looks at the boxes above, -1 at those below
     * @return array<int, Box|null>
     */
    private static function neighbours(array $boxes, array $isSolid, int $step): array
    {
        $result = [];
        $nearest = $previous = null;
        for ($i = $step > 0 ? 0 : count($boxes) - 1; isset($boxes[$i]); $i += $step) {
            [$upper, $lower] = $step > 0 ? [$previous, $boxes[$i]] : [$boxes[$i], $previous];
            if ($upper?->style->breakAfter === 'page' || $lower?->style->breakBefore === 'page') {
                $nearest = null;
            }
            $result[$i] = $nearest;
            $nearest = $isSolid[$i] ? $boxes[$i] : $nearest;
            $previous = $boxes[$i];
        }

        return $result;
    }

    /** A negative margin makes room for the lower box, as in "margin-top: -50px" on a footer. */
    private static function overlap(Box $upper, Box $lower): bool
    {
        $isNegative = static fn (?Length $margin): bool => $margin !== null && ($margin->px < 0 || $margin->percent < 0);

        return $isNegative($upper->style->marginBottom) || $isNegative($lower->style->marginTop);
    }

    /** Whether a box takes height: it shows something, or has a height, padding or border of its own. */
    private function isSolid(Box $box, bool $hasBase = false): bool
    {
        Budget::check();
        if ($box->kind !== BoxKind::Block) {
            return $box->kind !== BoxKind::Float && $box->kind !== BoxKind::Positioned && ! ($this->isBlank)([$box]);
        }
        $style = $box->style;
        $has = static fn (?Length $length): bool => $length !== null && ($length->percent === 0.0 ? $length->px > 0 : $hasBase);

        return $box->marker !== null || $has($style->height) || $has($style->minHeight)
            || $style->borderTopWidth > 0 || $style->borderBottomWidth > 0
            || $style->paddingTop->px > 0 || $style->paddingTop->percent > 0
            || $style->paddingBottom->px > 0 || $style->paddingBottom->percent > 0
            || array_any($box->children, fn (Box $child): bool => $this->isSolid($child));
    }

    /** Only the block around a table and its captions has a caption as a child. */
    private static function holdsCaption(Box $box): bool
    {
        return array_any($box->children, static fn (Box $child): bool => $child->style->display === 'table-caption');
    }

    private function style(ComputedStyle $style, float $base, bool $isFullAuto): ComputedStyle
    {
        $known = $this->known[$style] ?? null;
        if ($known === null || $known[0] !== $base || $known[1] !== $isFullAuto) {
            $changes = [];
            foreach (['height', 'minHeight', 'maxHeight'] as $name) {
                $length = $style->$name;
                if ($length instanceof Length && $length->percent !== 0.0) {
                    $changes[$name] = new Length(max(0.0, $length->resolve($base)));
                }
            }
            if ($isFullAuto) {
                $limit = $style->maxHeight?->resolve($base) ?? INF;
                if (isset($changes['height']) && self::isFull(min($limit, $changes['height']->px), $base)) {
                    $changes['height'] = null;
                }
                if (isset($changes['minHeight']) && self::isFull($changes['minHeight']->px, $base)) {
                    $changes['minHeight'] = new Length(0);
                }
            }
            $known = [$base, $isFullAuto, $changes === [] ? $style : ($this->restyle)($style, $changes)];
            $this->known[$style] = $known;
        }

        return $known[2];
    }

    private static function isFull(float $height, float $base): bool
    {
        return $base > 0 && $height > $base - 0.01;
    }

    /** The height that percentages in a block refer to, or null when it depends on the content or on the width. */
    private static function contentHeight(ComputedStyle $style): ?float
    {
        $pixels = static fn (?Length $length): ?float => $length === null || $length->percent !== 0.0 ? null : $length->px;
        $height = $pixels($style->height);
        if ($height === null || str_starts_with($style->display, 'table')
            || ($style->borderBox && ($style->paddingTop->percent !== 0.0 || $style->paddingBottom->percent !== 0.0))) {
            return null;
        }
        $height = max(min($height, $pixels($style->maxHeight) ?? INF), $pixels($style->minHeight) ?? 0.0);
        $edges = $style->borderBox
            ? $style->borderTopWidth + $style->borderBottomWidth + $style->paddingTop->px + $style->paddingBottom->px
            : 0.0;

        return max(0.0, $height - $edges);
    }
}
