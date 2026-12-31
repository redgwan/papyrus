<?php

declare(strict_types=1);

namespace Papyrus\Layout;

use Papyrus\Style\ComputedStyle;
use Papyrus\Style\Length;

/** What a style says about the size and place of a block, once its container's width is known. */
final class BoxSizes
{
    public static function borderBoxWidth(ComputedStyle $style, float $container): float
    {
        $edges = self::horizontalEdges($style, $container);
        $margins = ($style->marginLeft?->resolve($container) ?? 0.0) + ($style->marginRight?->resolve($container) ?? 0.0);
        $width = $style->width === null
            ? $container - $margins
            : self::toBorderBox($style->width->resolve($container), $edges, $style);

        return self::within($style, $width, $container);
    }

    /** A border-box width as min-width and max-width allow it. */
    public static function within(ComputedStyle $style, float $width, float $container): float
    {
        $edges = self::horizontalEdges($style, $container);
        if ($style->maxWidth !== null) {
            $width = min($width, self::toBorderBox($style->maxWidth->resolve($container), $edges, $style));
        }

        return max($edges, $width, self::toBorderBox($style->minWidth->resolve($container), $edges, $style));
    }

    /** BoxBuilder has resolved the percentages that refer to a set height. The others count as auto. */
    public static function borderBoxHeight(ComputedStyle $style, float $container, float $natural): float
    {
        $edges = $style->borderTopWidth + $style->borderBottomWidth
            + $style->paddingTop->resolve($container) + $style->paddingBottom->resolve($container);
        $definite = static fn (?Length $length): bool => $length !== null && $length->percent === 0.0;
        $height = $style->height !== null && $definite($style->height)
            ? self::toBorderBox($style->height->px, $edges, $style)
            : $natural;
        if ($style->maxHeight !== null && $definite($style->maxHeight)) {
            $height = min($height, self::toBorderBox($style->maxHeight->px, $edges, $style));
        }
        if ($definite($style->minHeight)) {
            $height = max($height, self::toBorderBox($style->minHeight->px, $edges, $style));
        }

        return max($edges, $height);
    }

    public static function toBorderBox(float $size, float $edges, ComputedStyle $style): float
    {
        return $style->borderBox ? max($size, $edges) : $size + $edges;
    }

    public static function horizontalEdges(ComputedStyle $style, float $container): float
    {
        return $style->borderLeftWidth + $style->borderRightWidth
            + $style->paddingLeft->resolve($container) + $style->paddingRight->resolve($container);
    }

    public static function contentWidthFor(ComputedStyle $style, float $container): float
    {
        return max(0.0, self::borderBoxWidth($style, $container) - self::horizontalEdges($style, $container));
    }

    /**
     * Where a block child sits across its container, whose direction says which margin gives way.
     *
     * @param  string  $align  The container's text-align, of which the -webkit- values place blocks
     */
    public static function offsetX(ComputedStyle $style, float $container, float $width, string $align, bool $rtl): float
    {
        $start = ($rtl ? $style->marginRight : $style->marginLeft)?->resolve($container);
        $end = ($rtl ? $style->marginLeft : $style->marginRight)?->resolve($container);
        $free = $container - $width - ($start ?? 0.0) - ($end ?? 0.0);
        if ($start !== null) {
            $offset = $start + ($end === null ? 0.0 : max(0.0, match ($align) {
                '-webkit-center' => $free / 2,
                '-webkit-left' => $rtl ? $free : 0.0,
                '-webkit-right' => $rtl ? 0.0 : $free,
                default => 0.0,
            }));
        } else {
            $offset = max(0.0, $end === null ? $free / 2 : $free);
        }

        return $rtl ? $container - $width - $offset : $offset;
    }

    /** Percentages left by BoxBuilder have nothing to refer to and count as unset. */
    public static function isZeroOrIndefinite(Length $length): bool
    {
        return $length->percent !== 0.0 || $length->px === 0.0;
    }
}
