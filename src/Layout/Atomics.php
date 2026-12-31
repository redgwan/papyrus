<?php

declare(strict_types=1);

namespace Papyrus\Layout;

use Papyrus\Budget;

/**
 * Sizes and lays out inline-blocks, each as one block that no page breaks. What it made is kept
 * for the current and the previous page, like the lines that hold it.
 */
final class Atomics
{
    /** @var \WeakMap<Box, array{float, Fragment, float|null}> By box: container width, fragment and baseline */
    private \WeakMap $current;

    /** @var \WeakMap<Box, array{float, Fragment, float|null}> */
    private \WeakMap $previous;

    public function __construct(private readonly InlineLayout $inline, private readonly TableModels $models)
    {
        $this->current = new \WeakMap;
        $this->previous = new \WeakMap;
    }

    public function nextPage(): void
    {
        $this->previous = $this->current;
        $this->current = new \WeakMap;
    }

    /** @return array{float, float} The narrowest and widest margin box */
    public function widths(Box $box): array
    {
        return $this->models->floatWidths($box, false);
    }

    /**
     * @param  float  $container  Width of the containing block
     * @return array{Fragment, float|null} The box, and how far its baseline is below its top, if it has one
     */
    public function layout(Box $box, float $container): array
    {
        $cached = $this->current[$box] ?? $this->previous[$box] ?? null;
        if ($cached === null || $cached[0] !== $container) {
            Budget::check();
            $style = $box->style;
            $width = $style->width === null ? $this->models->shrinkToFit($box, $container) : BoxSizes::borderBoxWidth($style, $container);
            $layout = new BlockLayout($this->inline, null, $this->models);
            $fragment = $layout->layoutIndependent($box, $width, new Constraints($container, TableLayout::ENDLESS, true), null);
            // With overflow other than visible, the bottom margin edge is the baseline.
            $baseline = $style->placement?->isContext ? null
                : self::baseline($fragment, $container, ! ($box->notes->isInlineTable ?? false));
            $cached = [$container, $fragment, $baseline];
        }
        $this->current[$box] = $cached;

        return [$cached[1], $cached[2]];
    }

    /** The baseline of the first or last line in the flow of a box, from the top of its border box. */
    private static function baseline(Fragment $fragment, float $container, bool $last): ?float
    {
        Budget::check();
        $style = $fragment->box->style;
        if ($fragment->lines !== []) {
            $line = $fragment->lines[$last ? count($fragment->lines) - 1 : 0];

            return $style->borderTopWidth + $style->paddingTop->resolve($container) + $line->y + $line->baseline;
        }
        $width = BoxSizes::contentWidthFor($style, $container);
        $count = count($fragment->children);
        for ($i = 0; $i < $count; $i++) {
            $child = $fragment->children[$last ? $count - 1 - $i : $i];
            $found = self::baseline($child, $width, $last);
            if ($found !== null) {
                return $child->y + $found;
            }
        }

        return null;
    }
}
