<?php

declare(strict_types=1);

namespace Papyrus\Layout;

use Papyrus\Budget;

/**
 * Where the container of a float stands. A float that goes on to a page of another width asks,
 * as its container may have ended long before.
 */
final class FloatPaths
{
    /** @var \WeakMap<Box, array{Box|null, Box}> By float or block: the block around it in the context, null at the top, and the context */
    private \WeakMap $around;

    public function __construct()
    {
        $this->around = new \WeakMap;
    }

    /**
     * @param  Box  $context  The box that holds the floats
     * @param  list<OpenFloat>  $floats
     * @param  float  $left  Left edge of its content
     * @param  float  $width  Of its content
     * @return list<OpenFloat>
     */
    public function refit(Box $context, array $floats, float $left, float $width): array
    {
        /** @var \WeakMap<Box, array{float, float}> $areas by block: left edge and width of its content on this page */
        $areas = new \WeakMap;
        $result = [];
        foreach ($floats as $float) {
            Budget::check();
            $known = $this->around[$float->box] ?? null;
            if ($known === null || $known[1] !== $context) {
                $this->look($context);
                $known = $this->around[$float->box] ?? null;
            }
            [$at, $wide] = $this->area($known[0] ?? $context, $context, $areas, [$left, $width]);
            $result[] = $float->between($at, $at + $wide);
        }

        return $result;
    }

    /**
     * @param  \WeakMap<Box, array{float, float}>  $areas
     * @param  array{float, float}  $top
     * @return array{float, float}
     */
    private function area(Box $box, Box $context, \WeakMap $areas, array $top): array
    {
        $path = [];
        $known = null;
        while ($box !== $context && ($known = $areas[$box] ?? null) === null) {
            $path[] = $box;
            $box = $this->around[$box][0] ?? $context;
        }
        [$left, $width] = $known ?? $top;
        foreach (array_reverse($path) as $inner) {
            $style = $inner->style;
            $border = BoxSizes::borderBoxWidth($style, $width);
            $left += BoxSizes::offsetX($style, $width, $border, $box->style->textAlign === '-webkit-center', $box->style->direction === 'rtl')
                + $style->borderLeftWidth + $style->paddingLeft->resolve($width);
            $width = max(0.0, $border - BoxSizes::horizontalEdges($style, $width));
            $areas[$inner] = [$left, $width];
            $box = $inner;
        }

        return [$left, $width];
    }

    /** Notes for every block of a context that holds floats, and for the floats, what is around it. */
    private function look(Box $context): void
    {
        $stack = [$context];
        while (($box = array_pop($stack)) !== null) {
            Budget::check();
            if ($box->hasInlineChildren()) {
                foreach (Floats::in($box) as $float) {
                    $this->around[$float] = [$box, $context];
                }

                continue;
            }
            foreach ($box->children as $child) {
                if (($child->notes->floats ?? false) && ! $child->startsContext()) {
                    $this->around[$child] = [$box, $context];
                    $stack[] = $child;
                }
            }
        }
    }
}
