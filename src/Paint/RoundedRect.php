<?php

declare(strict_types=1);

namespace Papyrus\Paint;

use Papyrus\Style\ComputedStyle;
use Papyrus\Style\Length;

/**
 * A rectangle with elliptical corners. Radii are pairs across and down, for the top left,
 * top right, bottom right and bottom left corner. Radii that would overlap are all scaled
 * down by the same factor, as CSS asks.
 */
final readonly class RoundedRect implements Shape
{
    /** How far from an end of a quarter ellipse the control point of its Bezier curve lies */
    public const float ARC = 0.5522847498;

    /** @var array{array{float, float}, array{float, float}, array{float, float}, array{float, float}} */
    public array $radii;

    public float $width;

    public float $height;

    /** @param array{array{float, float}, array{float, float}, array{float, float}, array{float, float}} $radii */
    public function __construct(public float $x, public float $y, float $width, float $height, array $radii = [[0.0, 0.0], [0.0, 0.0], [0.0, 0.0], [0.0, 0.0]])
    {
        $this->width = max(0.0, $width);
        $this->height = max(0.0, $height);
        foreach ($radii as $i => [$rx, $ry]) {
            // A corner with one side zero is square.
            $radii[$i] = $rx > 0 && $ry > 0 ? [$rx, $ry] : [0.0, 0.0];
        }
        $scale = 1.0;
        foreach ([
            [$this->width, $radii[0][0] + $radii[1][0]], [$this->width, $radii[3][0] + $radii[2][0]],
            [$this->height, $radii[0][1] + $radii[3][1]], [$this->height, $radii[1][1] + $radii[2][1]],
        ] as [$side, $sum]) {
            if ($sum > $side) {
                $scale = min($scale, $side / $sum);
            }
        }
        if ($scale < 1) {
            foreach ($radii as $i => [$rx, $ry]) {
                $radii[$i] = $rx * $scale > 0 && $ry * $scale > 0 ? [$rx * $scale, $ry * $scale] : [0.0, 0.0];
            }
        }
        $this->radii = $radii;
    }

    /**
     * The outer edge of a box's border, or null when all its corners are square. The flags
     * leave out the edges of a sliced box, which makes the corners on them square. Cells and
     * tables with collapsed borders have square corners too.
     */
    public static function of(
        ComputedStyle $style,
        float $x,
        float $y,
        float $width,
        float $height,
        bool $top = true,
        bool $right = true,
        bool $bottom = true,
        bool $left = true,
    ): ?self {
        if ($style->borderTopLeftRadius === null && $style->borderTopRightRadius === null
            && $style->borderBottomRightRadius === null && $style->borderBottomLeftRadius === null) {
            return null;
        }
        if ($style->borderCollapse && ($style->display === 'table' || $style->display === 'table-cell')) {
            return null;
        }
        /** @param array{Length, Length}|null $radius */
        $corner = static fn (?array $radius, bool $kept): array => $radius === null || ! $kept
            ? [0.0, 0.0]
            : [$radius[0]->resolve($width), $radius[1]->resolve($height)];
        $rect = new self($x, $y, $width, $height, [
            $corner($style->borderTopLeftRadius, $top && $left),
            $corner($style->borderTopRightRadius, $top && $right),
            $corner($style->borderBottomRightRadius, $bottom && $right),
            $corner($style->borderBottomLeftRadius, $bottom && $left),
        ]);

        return $rect->isSquare() ? null : $rect;
    }

    public function isSquare(): bool
    {
        return $this->radii === [[0.0, 0.0], [0.0, 0.0], [0.0, 0.0], [0.0, 0.0]];
    }

    /** The curve inside edges of the given widths; negative widths grow the box, but not square corners. */
    public function inset(float $top, float $right, float $bottom, float $left): self
    {
        $by = [[$left, $top], [$right, $top], [$right, $bottom], [$left, $bottom]];
        $radii = $this->radii;
        foreach ($radii as $i => [$rx, $ry]) {
            if ($rx > 0) {
                $radii[$i] = [max(0.0, $rx - $by[$i][0]), max(0.0, $ry - $by[$i][1])];
            }
        }

        return new self($this->x + $left, $this->y + $top, $this->width - $left - $right, $this->height - $top - $bottom, $radii);
    }

    public function moved(float $x, float $y): self
    {
        return new self($this->x + $x, $this->y + $y, $this->width, $this->height, $this->radii);
    }

    /**
     * The outline clockwise along neighbouring sides, counted from the top: from where the
     * corner before the first of them begins to where the corner after the last one ends.
     *
     * @return non-empty-list<list<array{float, float}>> Steps as Path takes them
     */
    public function along(int $first, int $sides): array
    {
        $steps = [];
        for ($i = $first; $i <= $first + $sides; $i++) {
            $corner = $i % 4;
            [$rx, $ry] = $this->radii[$corner];
            $x = $corner === 1 || $corner === 2 ? $this->x + $this->width : $this->x;
            $y = $corner >= 2 ? $this->y + $this->height : $this->y;
            // Inwards from the corner, across and down.
            $across = $corner === 1 || $corner === 2 ? -1 : 1;
            $down = $corner >= 2 ? -1 : 1;
            $near = [$x, $y + $down * $ry];
            $far = [$x + $across * $rx, $y];
            // Clockwise, the top left and bottom right corners start on an upright side.
            [$from, $to] = $corner % 2 === 0 ? [$near, $far] : [$far, $near];
            $steps[] = [$from];
            if ($rx > 0) {
                $control = static fn (array $end): array => [$end[0] + self::ARC * ($x - $end[0]), $end[1] + self::ARC * ($y - $end[1])];
                $steps[] = [$control($from), $control($to), $to];
            }
        }

        return $steps;
    }

    /** The length of the outline. */
    public function perimeter(): float
    {
        $length = 2 * ($this->width + $this->height);
        foreach ($this->radii as [$rx, $ry]) {
            // A quarter of an ellipse (Ramanujan) instead of the two straight pieces.
            if ($rx > 0) {
                $length += M_PI / 4 * (3 * ($rx + $ry) - sqrt((3 * $rx + $ry) * ($rx + 3 * $ry))) - $rx - $ry;
            }
        }

        return $length;
    }
}
