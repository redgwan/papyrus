<?php

declare(strict_types=1);

namespace Papyrus\Paint;

use Papyrus\Budget;
use Papyrus\Diagnostics\Warnings;
use Papyrus\Limits;
use Papyrus\Style\BoxShadow;
use Papyrus\Style\Color;
use Papyrus\Style\ComputedStyle;

/**
 * Box shadows, drawn as vectors. A blurred one is a stack of nested shapes, each adding a
 * little, so that together they fade as a Gaussian blur would. One instance serves one
 * document, as it counts the shapes against Limits.
 */
final class Shadows
{
    private const int MIN_STEPS = 6;

    private const int MAX_STEPS = 24;

    /** Keeps what is drawn within what a PDF number can say. */
    private const float FAR = 1e6;

    private int $shapes = 0;

    public function __construct(
        private readonly Warnings $warnings = new Warnings,
        private readonly Limits $limits = new Limits,
    ) {
    }

    /** The shadows around a box, seen only outside its border; they go under its background. */
    public function outer(Page $page, ComputedStyle $style, BoxArea $area): void
    {
        foreach ($this->shadows($style, false) as $shadow) {
            $box = $area->shape('border-box') ?? new RoundedRect(...$area->rectangle('border-box'));
            $spread = self::bounded($shadow->spread);
            $solid = self::spread($box, $spread)->moved(self::bounded($shadow->x), self::bounded($shadow->y));
            if ($box->width <= 0 || $box->height <= 0 || $solid->width <= 0 || $solid->height <= 0) {
                continue;
            }
            $margin = abs(self::bounded($shadow->x)) + abs(self::bounded($shadow->y)) + abs($spread) + 2 * min(self::FAR, $shadow->blur) + 1;
            // A shadow ends where its box was cut.
            [$top, $right, $bottom, $left] = array_map(static fn (bool $kept): float => $kept ? $margin : 0.0, $area->edges);
            $around = new RoundedRect($box->x - $left, $box->y - $top, $box->width + $left + $right, $box->height + $top + $bottom);
            $page->add(new BeginClip([$around, $box]));
            foreach ($this->steps($shadow) as [$offset, $color]) {
                $shape = self::grown($solid, $offset, $shadow->blur / 2);
                if ($shape->width > 0 && $shape->height > 0) {
                    $page->add(new FillShape([$shape], $color));
                }
            }
            $page->add(new EndClip);
        }
    }

    /** The inset shadows, inside the padding box; they go over the background. */
    public function inner(Page $page, ComputedStyle $style, BoxArea $area): void
    {
        foreach ($this->shadows($style, true) as $shadow) {
            $box = $area->shape('padding-box') ?? new RoundedRect(...$area->rectangle('padding-box'));
            if ($box->width <= 0 || $box->height <= 0) {
                continue;
            }
            $spread = self::bounded($shadow->spread);
            $x = self::bounded($shadow->x);
            $y = self::bounded($shadow->y);
            $margin = abs($x) + abs($y) + abs($spread) + 2 * min(self::FAR, $shadow->blur) + 1;
            // The hole that stays light; past a cut edge it goes on.
            [$top, $right, $bottom, $left] = array_map(static fn (bool $kept): float => $kept ? $spread : -$margin, $area->edges);
            // A negative spread makes the hole larger.
            $hole = ($spread < 0 && $top === $spread && $right === $spread && $bottom === $spread && $left === $spread
                ? self::spread($box, -$spread)
                : $box->inset($top, $right, $bottom, $left))->moved($x, $y);
            $around = new RoundedRect($box->x - $margin, $box->y - $margin, $box->width + 2 * $margin, $box->height + 2 * $margin);
            $page->add(new BeginClip([$box]));
            foreach ($this->steps($shadow) as [$offset, $color]) {
                $light = self::grown($hole, -$offset, $shadow->blur / 2);
                $page->add(new FillShape($light->width > 0 && $light->height > 0 ? [$around, $light] : [$around], $color));
            }
            $page->add(new EndClip);
        }
    }

    /** @return list<BoxShadow> The visible ones of a kind, the bottom one first */
    private function shadows(ComputedStyle $style, bool $inset): array
    {
        if ($style->boxShadow === []) {
            return [];
        }
        // Collapsed borders are drawn over all cells together.
        if ($style->borderCollapse && $style->display === 'table-cell') {
            $this->warnings->add('"box-shadow" on cells of tables with collapsed borders is not supported');

            return [];
        }

        return array_values(array_reverse(array_filter(
            $style->boxShadow,
            static fn (BoxShadow $shadow): bool => $shadow->inset === $inset && $shadow->color->alpha > 0,
        )));
    }

    /**
     * How far each shape reaches beyond the sharp shadow, and its colour.
     *
     * @return list<array{float, Color}>
     */
    private function steps(BoxShadow $shadow): array
    {
        Budget::check();
        $blur = min(self::FAR, $shadow->blur);
        if ($blur <= 0) {
            return [[0.0, $shadow->color]];
        }
        $count = max(self::MIN_STEPS, min(self::MAX_STEPS, (int) ceil($blur)));
        if ($this->shapes + $count > $this->limits->maxShadowLayers) {
            $this->warnings->add('Too many blurred shadows (Limits::$maxShadowLayers); the rest are drawn sharp');

            return [[0.0, $shadow->color]];
        }
        $this->shapes += $count;
        $color = $shadow->color;
        $steps = [];
        $reached = 0.0;
        for ($i = 0; $i < $count; $i++) {
            $offset = $blur - 2 * $blur * $i / $count;
            // The blur's standard deviation is half its radius.
            $wanted = $i === $count - 1
                ? $color->alpha
                : $color->alpha * self::cumulative(-($offset - $blur / $count) / ($blur / 2));
            $alpha = $reached >= 1 ? 0.0 : round(1 - (1 - $wanted) / (1 - $reached), 3);
            if ($alpha > 0) {
                $steps[] = [$offset, new Color($color->red, $color->green, $color->blue, min(1.0, $alpha))];
                $reached = 1 - (1 - $reached) * (1 - min(1.0, $alpha));
            }
        }

        return $steps;
    }

    /** The share of a normal distribution below $x, within 0.0001 (Zelen and Severo). */
    private static function cumulative(float $x): float
    {
        $t = 1 / (1 + 0.2316419 * abs($x));
        $tail = exp(-$x * $x / 2) / sqrt(2 * M_PI)
            * $t * (0.319381530 + $t * (-0.356563782 + $t * (1.781477937 + $t * (-1.821255978 + $t * 1.330274429))));

        return $x >= 0 ? 1 - $tail : $tail;
    }

    /**
     * Larger on every side by the spread. A radius smaller than it grows by less, so that
     * a nearly square corner stays one (CSS Backgrounds 3).
     */
    private static function spread(RoundedRect $rect, float $by): RoundedRect
    {
        $grow = static fn (float $radius): float => $by > 0 && $radius < $by
            ? $radius + $by * (1 + ($radius / $by - 1) ** 3)
            : max(0.0, $radius + $by);
        $radii = $rect->radii;
        foreach ($radii as $i => [$rx, $ry]) {
            if ($rx > 0) {
                $radii[$i] = [$grow($rx), $grow($ry)];
            }
        }

        return new RoundedRect($rect->x - $by, $rect->y - $by, $rect->width + 2 * $by, $rect->height + 2 * $by, $radii);
    }

    /** Larger by $by on every side, with no corner sharper than $least, as a blur rounds them all. */
    private static function grown(RoundedRect $rect, float $by, float $least): RoundedRect
    {
        $least = min(self::FAR, $least);
        $radii = $rect->radii;
        foreach ($radii as $i => [$rx, $ry]) {
            // Without a blur the corners stay as they are, only larger.
            $radii[$i] = $least > 0 ? [max($least, $rx + $by), max($least, $ry + $by)] : [max(0.0, $rx + $by), max(0.0, $ry + $by)];
        }

        return new RoundedRect($rect->x - $by, $rect->y - $by, $rect->width + 2 * $by, $rect->height + 2 * $by, $radii);
    }

    private static function bounded(float $length): float
    {
        return max(-self::FAR, min(self::FAR, $length));
    }
}
