<?php

declare(strict_types=1);

namespace Papyrus\Paint;

use Papyrus\Style\BorderStyle;
use Papyrus\Style\Color;
use Papyrus\Style\ComputedStyle;

/**
 * Backgrounds and borders of one border box. Sides are numbered top, right, bottom, left.
 * Filled sides meet in mitres. A corner next to a dashed or dotted side belongs to the
 * filled side, or to the horizontal one when both are stroked, so nothing is drawn twice.
 */
final class BorderPainter
{
    public static function background(Page $page, Color $color, float $x, float $y, float $width, float $height): void
    {
        if ($color->alpha > 0 && $width > 0 && $height > 0) {
            $page->add(new FillRect($x, $y, $width, $height, $color));
        }
    }

    /** The flags leave out the edges of a sliced box. */
    public static function borders(
        Page $page,
        ComputedStyle $style,
        float $x,
        float $y,
        float $width,
        float $height,
        bool $top = true,
        bool $right = true,
        bool $bottom = true,
        bool $left = true,
    ): void {
        $styles = [$style->borderTopStyle, $style->borderRightStyle, $style->borderBottomStyle, $style->borderLeftStyle];
        $colors = [$style->borderTopColor, $style->borderRightColor, $style->borderBottomColor, $style->borderLeftColor];
        $widths = [
            $top ? $style->borderTopWidth : 0.0,
            $right ? $style->borderRightWidth : 0.0,
            $bottom ? $style->borderBottomWidth : 0.0,
            $left ? $style->borderLeftWidth : 0.0,
        ];
        foreach ($styles as $side => $line) {
            if ($line === BorderStyle::None || $line === BorderStyle::Hidden) {
                $widths[$side] = 0.0;
            }
        }
        $widths[0] = max(0.0, min($widths[0], $height));
        $widths[2] = max(0.0, min($widths[2], $height - $widths[0]));
        $widths[3] = max(0.0, min($widths[3], $width));
        $widths[1] = max(0.0, min($widths[1], $width - $widths[3]));
        $present = array_keys(array_filter($widths, static fn (float $w): bool => $w > 0));
        if ($present === [] || $width <= 0 || $height <= 0) {
            return;
        }
        $rounded = RoundedRect::of($style, $x, $y, $width, $height, $top, $right, $bottom, $left);
        if ($rounded !== null) {
            RoundedBorderPainter::paint($page, $rounded, $widths, $styles, $colors);

            return;
        }
        $box = [$x, $y, $x + $width, $y + $height];

        $first = $present[0];
        $kind = self::kind($styles[$first], $widths[$first]);
        $uniform = $kind === BorderStyle::Solid || $kind === BorderStyle::Double;
        foreach ($present as $side) {
            $uniform = $uniform && self::kind($styles[$side], $widths[$side]) === $kind && $colors[$side] == $colors[$first];
        }
        if ($uniform) {
            if ($colors[$first]->alpha > 0) {
                foreach (self::bands($kind, $first) as [$from, $to]) {
                    self::ring($page, $box, $widths, $from, $to, $colors[$first]);
                }
            }

            return;
        }

        $stroked = [false, false, false, false];
        foreach ($present as $side) {
            $stroked[$side] = $styles[$side] === BorderStyle::Dashed || $styles[$side] === BorderStyle::Dotted;
        }
        foreach ($present as $side) {
            if ($colors[$side]->alpha <= 0) {
                continue;
            }
            if ($stroked[$side]) {
                self::stroke($page, $box, $widths, $stroked, $side, $styles[$side], $colors[$side]);

                continue;
            }
            foreach (self::bands(self::kind($styles[$side], $widths[$side]), $side) as [$from, $to, $shade]) {
                $color = $colors[$side];
                if ($shade !== 1.0) {
                    $color = new Color($color->red * $shade, $color->green * $shade, $color->blue * $shade, $color->alpha);
                }
                $page->add(new FillPolygon(self::trapezoid($box, $widths, $stroked, $side, $from, $to), $color));
            }
        }
    }

    /** @internal */
    public static function kind(BorderStyle $style, float $width): BorderStyle
    {
        return $style === BorderStyle::Double && $width < 3 ? BorderStyle::Solid : $style;
    }

    /**
     * The filled strips of a side, as fractions of its width from the outside, with their shade.
     *
     * @return list<array{float, float, float}>
     */
    public static function bands(BorderStyle $style, int $side): array
    {
        // Light comes from the top left.
        $sunken = $side === 0 || $side === 3 ? 2 / 3 : 1.0;
        $raised = $side === 0 || $side === 3 ? 1.0 : 2 / 3;

        return match ($style) {
            BorderStyle::Double => [[0.0, 1 / 3, 1.0], [2 / 3, 1.0, 1.0]],
            BorderStyle::Inset => [[0.0, 1.0, $sunken]],
            BorderStyle::Outset => [[0.0, 1.0, $raised]],
            BorderStyle::Groove => [[0.0, 0.5, $sunken], [0.5, 1.0, $raised]],
            BorderStyle::Ridge => [[0.0, 0.5, $raised], [0.5, 1.0, $sunken]],
            default => [[0.0, 1.0, 1.0]],
        };
    }

    /**
     * Four rectangles that do not overlap.
     *
     * @param  array{float, float, float, float}  $box
     * @param  array<int, float>  $widths
     */
    private static function ring(Page $page, array $box, array $widths, float $from, float $to, Color $color): void
    {
        $x = $box[0] + $from * $widths[3];
        $y = $box[1] + $from * $widths[0];
        $right = $box[2] - $from * $widths[1];
        $bottom = $box[3] - $from * $widths[2];
        $depth = $to - $from;
        $t = $depth * $widths[0];
        $b = $depth * $widths[2];
        $side = $bottom - $b - $y - $t;
        self::background($page, $color, $x, $y, $right - $x, $t);
        self::background($page, $color, $right - $depth * $widths[1], $y + $t, $depth * $widths[1], $side);
        self::background($page, $color, $x, $bottom - $b, $right - $x, $b);
        self::background($page, $color, $x, $y + $t, $depth * $widths[3], $side);
    }

    /**
     * @param  array{float, float, float, float}  $box
     * @param  array<int, float>  $widths
     * @param  array<int, bool>  $stroked
     * @return non-empty-list<array{float, float}>
     */
    private static function trapezoid(array $box, array $widths, array $stroked, int $side, float $from, float $to): array
    {
        // Corner insets at a depth: none where the neighbour is stroked, so this side takes the corner.
        $inset = static fn (int $other, float $depth): float => $stroked[$other] ? 0.0 : $depth * $widths[$other];
        [$x1, $y1, $x2, $y2] = $box;
        $edge = static function (float $depth) use ($inset, $widths, $side, $x1, $y1, $x2, $y2): array {
            $across = $depth * $widths[$side];

            return match ($side) {
                0 => [[$x1 + $inset(3, $depth), $y1 + $across], [$x2 - $inset(1, $depth), $y1 + $across]],
                1 => [[$x2 - $across, $y1 + $inset(0, $depth)], [$x2 - $across, $y2 - $inset(2, $depth)]],
                2 => [[$x2 - $inset(1, $depth), $y2 - $across], [$x1 + $inset(3, $depth), $y2 - $across]],
                default => [[$x1 + $across, $y2 - $inset(2, $depth)], [$x1 + $across, $y1 + $inset(0, $depth)]],
            };
        };
        [$a, $b] = $edge($from);
        [$d, $c] = $edge($to);

        return [$a, $b, $c, $d];
    }

    /**
     * A line along the middle of a dashed or dotted side, with the pattern fitted to its length.
     *
     * @param  array{float, float, float, float}  $box
     * @param  array<int, float>  $widths
     * @param  array<int, bool>  $stroked
     */
    private static function stroke(Page $page, array $box, array $widths, array $stroked, int $side, BorderStyle $style, Color $color): void
    {
        $width = $widths[$side];
        $horizontal = $side % 2 === 0;
        if ($horizontal) {
            $start = $box[0] + ($stroked[3] ? 0.0 : $widths[3]);
            $end = $box[2] - ($stroked[1] ? 0.0 : $widths[1]);
            $across = $side === 0 ? $box[1] + $width / 2 : $box[3] - $width / 2;
        } else {
            $start = $box[1] + $widths[0];
            $end = $box[3] - $widths[2];
            $across = $side === 3 ? $box[0] + $width / 2 : $box[2] - $width / 2;
        }
        $length = $end - $start;
        if ($length <= 0) {
            return;
        }
        $dotted = $style === BorderStyle::Dotted;
        $dash = [];
        if ($dotted) {
            // Zero-length dashes with round caps, the outer dots touching the ends.
            $inner = max(0.0, $length - $width);
            $gaps = $inner > 0 ? max(1, (int) round($inner / (2 * $width))) : 0;
            $start += ($length - $inner) / 2;
            $end = $start + $inner;
            if ($gaps > 0) {
                // Slightly short, so rounding cannot lose the last dot.
                $dash = [0.0, $inner / $gaps - 0.0001];
            }
        } else {
            $dashes = max(1, (int) round(($length / (3 * $width) + 1) / 2));
            if ($dashes > 1) {
                $unit = $length / (2 * $dashes - 1);
                $dash = [$unit, $unit];
            }
        }
        $page->add($horizontal
            ? new StrokeLine($start, $across, $end, $across, $width, $color, $dash, $dotted)
            : new StrokeLine($across, $start, $across, $end, $width, $color, $dash, $dotted));
    }
}
