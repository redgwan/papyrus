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
        if (count($present) < 4) {
            $page->add(new BeginClip(self::clearOfMissingSides($outer, $widths)));
            self::sides($page, $outer, $widths, $styles, $colors, $present);
            $page->add(new EndClip);

            return;
        }
        self::sides($page, $outer, $widths, $styles, $colors, $present);
    }

    /**
     * Where a side has no width, the outer and inner edge of the border are one, and filling
     * between them would leave a hairline. This clip, read by the even-odd rule, is the box
     * without a strip along each such edge, where nothing is to be painted anyway.
     *
     * @param  array<int, float>  $widths
     * @return non-empty-list<Polygon>
     */
    private static function clearOfMissingSides(RoundedRect $outer, array $widths): array
    {
        $x1 = $outer->x;
        $y1 = $outer->y;
        $x2 = $x1 + $outer->width;
        $y2 = $y1 + $outer->height;
        $box = static fn (float $a, float $b, float $c, float $d): Polygon => new Polygon([[$a, $b], [$c, $b], [$c, $d], [$a, $d]]);
        [$t, $r, $b, $l] = $widths;
        $widest = max($t, $r, $b, $l);
        // Deeper than half of a dashed line reaches.
        $across = max(0.5, min($widest / 2 + 0.5, $outer->width / 4));
        $down = max(0.5, min($widest / 2 + 0.5, $outer->height / 4));
        // The strips reach outward past anything a line along the edge would cover.
        $out = $widest + 1;
        $clip = [$box($x1 - $out - 1, $y1 - $out - 1, $x2 + $out + 1, $y2 + $out + 1)];
        /** @var list<array{float, float}> $ends How far along the two edges each corner reaches, from the top left on */
        $ends = [];
        foreach ([[$t, $l], [$t, $r], [$b, $r], [$b, $l]] as $i => [$horizontal, $vertical]) {
            [$rx, $ry] = $outer->radii[$i];
            if ($horizontal > 0 || $vertical > 0) {
                $ends[$i] = [max($rx, $vertical), max($ry, $horizontal)];

                continue;
            }
            // Both sides of the corner are missing: all of it goes.
            $ends[$i] = [max($rx, $across), max($ry, $down)];
            [$x, $dx] = $i === 0 || $i === 3 ? [$x1, 1] : [$x2, -1];
            [$y, $dy] = $i < 2 ? [$y1, 1] : [$y2, -1];
            $clip[] = $box($x - $dx * $out, $y - $dy * $out, $x + $dx * $ends[$i][0], $y + $dy * $ends[$i][1]);
        }
        foreach ([[$t, $y1, 1, 0, 1], [$b, $y2, -1, 3, 2]] as [$width, $y, $dy, $from, $to]) {
            [$start, $end] = [$x1 + $ends[$from][0], $x2 - $ends[$to][0]];
            if ($width <= 0 && $end > $start) {
                $clip[] = $box($start, $y - $dy * $out, $end, $y + $dy * $down);
            }
        }
        foreach ([[$l, $x1, 1, 0, 3], [$r, $x2, -1, 1, 2]] as [$width, $x, $dx, $from, $to]) {
            [$start, $end] = [$y1 + $ends[$from][1], $y2 - $ends[$to][1]];
            if ($width <= 0 && $end > $start) {
                $clip[] = $box($x - $dx * $out, $start, $x + $dx * $across, $end);
            }
        }

        return $clip;
    }

    /**
     * @param  array<int, float>  $widths
     * @param  array<int, BorderStyle>  $styles
     * @param  array<int, Color>  $colors
     * @param  list<int>  $present
     */
    private static function sides(Page $page, RoundedRect $outer, array $widths, array $styles, array $colors, array $present): void
    {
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
