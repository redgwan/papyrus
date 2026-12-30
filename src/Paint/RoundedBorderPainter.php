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
            $line = $styles[$side] === BorderStyle::Dashed || $styles[$side] === BorderStyle::Dotted;
            $page->add(new BeginClip([self::wedge($outer, $widths, $styles, $side)]));
            if ($line) {
                // The line runs round the whole box, but sides without width show none of it.
                $missing = count($present) < 4;
                if ($missing) {
                    // With room to either side, so that the clip does not thin the line.
                    $page->add(new BeginClip(self::band($outer, $widths, -0.25, 1.25)));
                }
                self::stroke($page, $outer, $widths, $widths[$side], $styles[$side], $colors[$side]);
                if ($missing) {
                    $page->add(new EndClip);
                }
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
        $page->add(new FillShape(self::band($outer, $widths, $from, $to), $color));
    }

    /**
     * The outlines of that part, to be read by the even-odd rule. Where a side has no width,
     * its outer and inner edge are one, and filling between them would leave a hairline; so
     * each run of sides that are there gets an outline of its own, out along the one edge and
     * back along the other.
     *
     * @param  array<int, float>  $widths
     * @return non-empty-list<Shape>
     */
    private static function band(RoundedRect $outer, array $widths, float $from, float $to): array
    {
        $edge = static fn (float $at): RoundedRect => $outer->inset($at * $widths[0], $at * $widths[1], $at * $widths[2], $at * $widths[3]);
        [$first, $second] = [$edge($from), $edge($to)];
        $runs = [];
        for ($side = 0; $side < 4; $side++) {
            // A run starts after a missing side.
            if ($widths[$side] <= 0 || $widths[($side + 3) % 4] > 0) {
                continue;
            }
            for ($sides = 1; $sides < 3 && $widths[($side + $sides) % 4] > 0; $sides++);
            $back = [];
            $steps = $second->along($side, $sides);
            // The same way backwards: each step ends where the one before it did.
            for ($i = count($steps) - 1; $i > 0; $i--) {
                $end = $steps[$i - 1][count($steps[$i - 1]) - 1];
                $back[] = count($steps[$i]) === 3 ? [$steps[$i][1], $steps[$i][0], $end] : [$end];
            }
            $runs[] = new Path([...$first->along($side, $sides), [$steps[count($steps) - 1][count($steps[count($steps) - 1]) - 1]], ...$back]);
        }

        return $runs === [] ? [$first, $second] : $runs;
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
     * inner ones. Each is carried on until opposite borders would meet, as their widths
     * share the box, and at least past the curve of its corner, but never into the opposite
     * border. A dashed line runs round the whole box, so beside one the line stops at the
     * middle, short of the other sides.
     *
     * @param  array<int, float>  $widths
     * @param  array<int, BorderStyle>  $styles
     */
    private static function wedge(RoundedRect $outer, array $widths, array $styles, int $side): Polygon
    {
        $x1 = $outer->x;
        $y1 = $outer->y;
        $x2 = $x1 + $outer->width;
        $y2 = $y1 + $outer->height;
        [$t, $r, $b, $l] = $widths;
        $corners = [];
        foreach ([[$x1, $y1, $l, $t], [$x2, $y1, -$r, $t], [$x2, $y2, -$r, -$b], [$x1, $y2, $l, -$b]] as $i => [$x, $y, $dx, $dy]) {
            [$rx, $ry] = $outer->radii[$i];
            // The sides that meet in this corner.
            $toMiddle = array_any(
                [$i < 2 ? 0 : 2, $i === 0 || $i === 3 ? 3 : 1],
                static fn (int $s): bool => $widths[$s] > 0 && ($styles[$s] === BorderStyle::Dashed || $styles[$s] === BorderStyle::Dotted),
            );
            $k = min(
                $dx == 0.0 ? INF : $outer->width / ($toMiddle ? 2 * abs($dx) : $l + $r),
                $dy == 0.0 ? INF : $outer->height / ($toMiddle ? 2 * abs($dy) : $t + $b),
            );
            if (! $toMiddle && $rx > 0) {
                $k = max($k, min($dx == 0.0 ? INF : $rx / abs($dx), $dy == 0.0 ? INF : $ry / abs($dy)));
            }
            $oppositeX = $dx > 0 ? $r : $l;
            $oppositeY = $dy > 0 ? $b : $t;
            // Along a side without width two opposite borders meet: one point divides them.
            if (! $toMiddle && $dx == 0.0 && $dy != 0.0 && $oppositeY > 0) {
                $k = self::meet($k, abs($dy), $outer->height, $ry, $outer->radii[3 - $i][1]);
            } elseif (! $toMiddle && $dy == 0.0 && $dx != 0.0 && $oppositeX > 0) {
                $k = self::meet($k, abs($dx), $outer->width, $rx, $outer->radii[$i ^ 1][0]);
            }
            $k = min(
                $k,
                $dx == 0.0 ? INF : ($outer->width - $oppositeX) / abs($dx),
                $dy == 0.0 ? INF : ($outer->height - $oppositeY) / abs($dy),
            );
            $k = is_finite($k) ? $k : 0.0;
            $corners[] = [[$x, $y], [$x + $k * $dx, $y + $k * $dy]];
        }
        $a = $corners[$side];
        $z = $corners[($side + 1) % 4];

        return new Polygon([$a[0], $z[0], $z[1], $a[1]]);
    }

    /**
     * Keeps the curve of the opposite corner for the border there. $k and the result count
     * in widths of the border.
     */
    private static function meet(float $k, float $width, float $size, float $radius, float $other): float
    {
        return max($radius / $width, min($k, ($size - min($other, $size - $width)) / $width));
    }
}
