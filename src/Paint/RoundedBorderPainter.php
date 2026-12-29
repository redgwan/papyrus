<?php

declare(strict_types=1);

namespace Papyrus\Paint;

use Papyrus\Style\BorderStyle;
use Papyrus\Style\Color;

/**
 * Borders around rounded corners. Sides are numbered top, right, bottom, left. Where the
 * sides differ, each is clipped to the wedge between the lines from the box's outer to its
 * inner corners.
 */
final class RoundedBorderPainter
{
    /**
     * @param  array<int, float>  $widths  Already fitted to the box
     * @param  array<int, BorderStyle>  $styles
     * @param  array<int, Color>  $colors
     */
    public static function paint(Page $page, RoundedRect $outer, array $widths, array $styles, array $colors): void
    {
        $present = array_keys(array_filter($widths, static fn (float $w): bool => $w > 0));
        $first = $present[0];
        $kind = BorderPainter::kind($styles[$first], $widths[$first]);
        $uniform = true;
        foreach ($present as $side) {
            $uniform = $uniform && BorderPainter::kind($styles[$side], $widths[$side]) === $kind && $colors[$side] == $colors[$first];
        }
        $dashed = $kind === BorderStyle::Dashed || $kind === BorderStyle::Dotted;
        if ($uniform && ($kind === BorderStyle::Solid || $kind === BorderStyle::Double
            || ($dashed && count($present) === 4 && count(array_unique($widths)) === 1))) {
            if ($colors[$first]->alpha <= 0) {
                return;
            }
            if ($dashed) {
                self::stroke($page, $outer, $widths, $widths[$first], $kind, $colors[$first]);

                return;
            }
            foreach (BorderPainter::bands($kind, $first) as [$from, $to]) {
                self::ring($page, $outer, $widths, $from, $to, $colors[$first]);
            }

            return;
        }
        foreach ($present as $side) {
            if ($colors[$side]->alpha <= 0) {
                continue;
            }
            $page->add(new BeginClip([self::wedge($outer, $widths, $side)]));
            if ($styles[$side] === BorderStyle::Dashed || $styles[$side] === BorderStyle::Dotted) {
                self::stroke($page, $outer, $widths, $widths[$side], $styles[$side], $colors[$side]);
            } else {
                foreach (BorderPainter::bands(BorderPainter::kind($styles[$side], $widths[$side]), $side) as [$from, $to, $shade]) {
                    $color = $colors[$side];
                    if ($shade !== 1.0) {
                        $color = new Color($color->red * $shade, $color->green * $shade, $color->blue * $shade, $color->alpha);
                    }
                    self::ring($page, $outer, $widths, $from, $to, $color);
                }
            }
            $page->add(new EndClip);
        }
    }

    /**
     * The part of the border between two depths, as fractions of the widths.
     *
     * @param  array<int, float>  $widths
     */
    private static function ring(Page $page, RoundedRect $outer, array $widths, float $from, float $to, Color $color): void
    {
        $edge = static fn (float $at): RoundedRect => $outer->inset($at * $widths[0], $at * $widths[1], $at * $widths[2], $at * $widths[3]);
        $page->add(new FillShape([$edge($from), $edge($to)], $color));
    }

    /**
     * A dashed or dotted line along the middle of the border, fitted to the whole outline.
     *
     * @param  array<int, float>  $widths
     */
    private static function stroke(Page $page, RoundedRect $outer, array $widths, float $width, BorderStyle $style, Color $color): void
    {
        $middle = $outer->inset($widths[0] / 2, $widths[1] / 2, $widths[2] / 2, $widths[3] / 2);
        $length = $middle->perimeter();
        if ($length <= 0) {
            return;
        }
        $dotted = $style === BorderStyle::Dotted;
        if ($dotted) {
            $count = max(1, (int) min(1e6, round($length / (2 * $width))));
            $dash = [0.0, $length / $count];
        } else {
            $count = max(1, (int) min(1e6, round($length / (6 * $width))));
            $dash = [$length / (2 * $count), $length / (2 * $count)];
        }
        $page->add(new StrokeShape($middle, $width, $color, $dash, $dotted));
    }

    /**
     * What belongs to one side: bounded by the lines from two outer corners through the
     * inner ones, carried on to the middle of the box, where a rounded corner may reach.
     *
     * @param  array<int, float>  $widths
     */
    private static function wedge(RoundedRect $outer, array $widths, int $side): Polygon
    {
        $x1 = $outer->x;
        $y1 = $outer->y;
        $x2 = $x1 + $outer->width;
        $y2 = $y1 + $outer->height;
        /** The point where the line from a corner meets the box's middle. */
        $reach = static function (float $cx, float $cy, float $dx, float $dy) use ($outer): array {
            $k = min(
                $dx == 0.0 ? INF : $outer->width / 2 / abs($dx),
                $dy == 0.0 ? INF : $outer->height / 2 / abs($dy),
            );
            $k = is_finite($k) ? $k : 0.0;

            return [$cx + $k * $dx, $cy + $k * $dy];
        };
        [$t, $r, $b, $l] = $widths;
        $corners = [
            [[$x1, $y1], $reach($x1, $y1, $l, $t)],
            [[$x2, $y1], $reach($x2, $y1, -$r, $t)],
            [[$x2, $y2], $reach($x2, $y2, -$r, -$b)],
            [[$x1, $y2], $reach($x1, $y2, $l, -$b)],
        ];
        $a = $corners[$side];
        $z = $corners[($side + 1) % 4];

        return new Polygon([$a[0], $z[0], $z[1], $a[1]]);
    }
}
