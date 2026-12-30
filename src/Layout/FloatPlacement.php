<?php

declare(strict_types=1);

namespace Papyrus\Layout;

use Papyrus\Budget;
use Papyrus\Style\ComputedStyle;
use Papyrus\Style\Side;

/** Finds the places of floats, and of the boxes that must not overlap them. */
final class FloatPlacement
{
    private const float EPSILON = 0.01;

    public function __construct(private readonly BlockLayout $blocks, private readonly TableModels $models)
    {
    }

    /**
     * Places a float, or moves it to the next page if it does not fit.
     *
     * @param  float  $y  The highest place allowed
     * @param  bool  $isAlone  Nothing precedes it on this page, so something of it must be placed
     * @return Fragment|null With its place in the context
     */
    public function place(FloatContext $context, OpenFloat $float, float $y, bool $isAlone): ?Fragment
    {
        Budget::check();
        $box = $float->box;
        $style = $box->style;
        $token = $float->token;
        $container = $float->right - $float->left;
        if ($token === null && $style->placement?->clear !== null) {
            $y = max($y, $context->clear($style->placement->clear));
        }
        if ($context->isWaiting || $y === INF) {
            $context->move($float);

            return null;
        }
        $width = $this->width($box, $container);
        [$before, $after] = $this->margins($box, $container);
        $outer = $before + $width + $after;
        $band = $context->area->find($y, $outer, $float->left, $float->right);
        $room = $context->limit - $band->y;
        $isAlone = $isAlone && $context->isEmpty();
        $margin = $token === null ? $style->marginTop?->resolve($container) ?? 0.0 : 0.0;
        if ($isAlone && $margin > 0 && $margin + $this->blocks->leastHeight($box, $container) >= $room) {
            // A margin must not push the first content off the page.
            $margin = 0.0;
        }
        $constraints = new Constraints($container, $room - $margin, $isAlone, $context->reserve);
        $isFitted = $this->isFitted($box);
        $fragment = $band->y === INF ? null : $this->blocks->layoutIndependent($box, $isFitted ? $width : null, $constraints, $token);
        $next = $fragment?->breakToken;
        if ($fragment === null || $fragment->moveToNextPage
            || ($next !== null && ! $next->forced && $token === null && ! $isAlone && $style->breakInside === 'avoid')) {
            $context->move($float);

            return null;
        }

        $x = $float->side() === Side::Left ? $band->left : $band->right - $outer;
        $below = $next !== null ? INF : $style->marginBottom?->resolve($container) ?? 0.0;
        $context->reach($band->y + $margin + $fragment->height + min(0.0, $below));
        $context->area->occupy($float->side(), $x, $band->y, $outer, $margin + $fragment->height + $below);
        if ($next !== null) {
            $context->open[] = $float->goingOn($next);
        }
        $fragment->x = $x + $before;
        $fragment->y = $band->y + $margin;
        if (! $isFitted && ! self::isTable($box)) {
            // Laid out in the whole width, which its percentages refer to.
            $shift = self::isWrapper($box) ? $this->blocks->captionArea($box, $container)[0] : 0.0;
            foreach ($fragment->children as $child) {
                $child->x -= $shift;
            }
            $fragment->width = $width;
        }

        return $fragment;
    }

    /**
     * Begins a page with the floats left from the page before.
     *
     * @param  list<OpenFloat>  $floats
     * @return list<Fragment>
     */
    public function carry(FloatContext $context, array $floats): array
    {
        $fragments = [];
        foreach ($floats as $i => $float) {
            if ($context->isWaiting) {
                array_push($context->open, ...array_slice($floats, $i));
                break;
            }
            $fragment = $this->place($context, $float, 0.0, $context->isAtPageTop);
            if ($fragment !== null) {
                $fragments[] = self::hold($fragment, $float);
            }
        }
        $context->isResumed = $fragments !== [];

        return $fragments;
    }

    /** The boxes around a float that has left its ancestors: they carry the effects of those. */
    private static function hold(Fragment $fragment, OpenFloat $float): Fragment
    {
        foreach (array_reverse($float->effects) as $style) {
            $box = new Box(BoxKind::Block, new ComputedStyle(
                display: 'block',
                opacity: $style->opacity,
                blendMode: $style->blendMode,
                transform: $style->transform,
                transformOrigin: $style->transformOrigin,
            ));
            $holder = new Fragment($box, $fragment->x, $fragment->y, $fragment->width, $fragment->height);
            $fragment->x = $fragment->y = 0.0;
            $holder->floats = [$fragment];
            $fragment = $holder;
        }
        // As wide as the float's container, which its percentages refer to.
        $holder = new Fragment(new Box(BoxKind::Block, new ComputedStyle(display: 'block')), $float->left, width: $float->right - $float->left);
        $fragment->x -= $float->left;
        $holder->floats = [$fragment];

        return $holder;
    }

    /**
     * The place of a box with a formatting context of its own, which must not overlap floats
     * (CSS 2.2, 9.5). With a set width it goes where it fits, otherwise it takes the room there
     * is if its content can be that narrow.
     *
     * @param  float  $y  The highest place allowed
     * @param  float  $left  Left edge of its container
     * @param  float|null  $known  Width of the container as the box saw it on the page where it began
     * @return array{float, float, float, float}|null Its y, then left edge and width of the container
     *                                                to align it in, then the width to lay it out in;
     *                                                null when it must go to the next page
     */
    public function beside(FloatContext $context, Box $box, float $y, float $left, float $width, ?float $known): ?array
    {
        $isAuto = $known === null && $this->isAuto($box);
        [$before, $after] = $this->margins($box, $width);
        $needed = $this->neededWidth($box, $known ?? $width, $isAuto);
        while (true) {
            Budget::check();
            $band = $context->area->band($y, INF, $left, $left + $width);
            if (! $band->isNarrow) {
                return [$y, $left, $width, $known ?? $width];
            }
            // Its margins may lie under the floats.
            $from = max($band->left, $left + $before);
            $room = min($band->right, $left + $width - $after) - $from;
            if ($needed <= $room + self::EPSILON) {
                $container = $room + $before + $after;
                if (self::isWrapper($box) && ! $isAuto) {
                    // The table and its captions stand somewhere in the block around them.
                    return [$y, $from - $this->blocks->captionArea($box, $known ?? $width)[0], $container, $known ?? $width];
                }

                return [$y, $from - $before, $container, $isAuto ? $container : $known ?? $width];
            }
            if ($band->next === INF) {
                return null;
            }
            $y = $band->next;
        }
    }

    /**
     * Whether such a box fits beside the floats at a height.
     *
     * @param  FloatSpace  $space  Left edge of the box's container, and the height
     * @param  list<Box>  $others  Floats that are to stand there as well
     */
    public function fitsBeside(FloatSpace $space, Box $box, float $width, array $others): bool
    {
        $band = $space->context->area->band($space->y, INF, $space->x, $space->x + $width);
        [$before, $after] = $this->margins($box, $width);
        $sides = ['left' => $band->left - $space->x, 'right' => $space->x + $width - $band->right];
        foreach ($others as $float) {
            $sides[$float->style->placement?->float === Side::Right ? 'right' : 'left'] += $this->outerWidth($float, $width);
        }
        $room = $width - max($before, $sides['left']) - max($after, $sides['right']);

        return $sides === ['left' => 0.0, 'right' => 0.0] || $this->neededWidth($box, $width, $this->isAuto($box)) <= $room + self::EPSILON;
    }

    private function isAuto(Box $box): bool
    {
        return (self::isWrapper($box) ? self::table($box) : $box)->style->width === null;
    }

    /** Width a border box needs, at least if it can adapt itself. */
    private function neededWidth(Box $box, float $width, bool $isAuto): float
    {
        if (! $isAuto) {
            return $this->width($box, $width);
        }
        $style = self::isWrapper($box) ? self::table($box)->style : $box->style;

        return $this->models->floatWidths($box, false)[0] - ($style->marginLeft->px ?? 0.0) - ($style->marginRight->px ?? 0.0);
    }

    /** The width of a float's margin box. */
    public function outerWidth(Box $box, float $container): float
    {
        return array_sum($this->margins($box, $container)) + $this->width($box, $container);
    }

    /** Width of the border box. */
    private function width(Box $box, float $container): float
    {
        return match (true) {
            self::isTable($box) => $this->models->shape($box, $container)->width,
            self::isWrapper($box) => $this->blocks->captionArea($box, $container)[1],
            $box->notes->isReplaced ?? false => $this->blocks->imageWidth($box, $container),
            $box->style->width === null && $box->style->placement?->float !== null => $this->models->shrinkToFit($box, $container),
            default => BoxSizes::borderBoxWidth($box->style, $container),
        };
    }

    /** Whether the box is told how wide to be. Others find it out from their container. */
    private function isFitted(Box $box): bool
    {
        return ! self::isTable($box) && ! self::isWrapper($box) && ! ($box->notes->isReplaced ?? false);
    }

    /** @return array{float, float} Left and right; auto margins of a float are zero */
    private function margins(Box $box, float $container): array
    {
        // Those of a table with captions are on the table inside.
        $style = self::isWrapper($box) ? self::table($box)->style : $box->style;

        return [$style->marginLeft?->resolve($container) ?? 0.0, $style->marginRight?->resolve($container) ?? 0.0];
    }

    private static function isTable(Box $box): bool
    {
        return $box->style->display === 'table';
    }

    /** The block around a table and its captions */
    private static function isWrapper(Box $box): bool
    {
        return ! self::isTable($box) && $box->children !== []
            && ($box->children[0]->style->display === 'table-caption' || $box->children[count($box->children) - 1]->style->display === 'table-caption');
    }

    private static function table(Box $wrapper): Box
    {
        return array_find($wrapper->children, self::isTable(...)) ?? $wrapper;
    }
}
