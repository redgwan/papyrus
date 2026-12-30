<?php

declare(strict_types=1);

namespace Papyrus\Paint;

use Papyrus\Diagnostics\Warnings;
use Papyrus\Limits;
use Papyrus\Style\BackgroundImage;
use Papyrus\Style\ComputedStyle;
use Papyrus\Style\Gradient;
use Papyrus\Style\Length;

/**
 * Background colour and images. One instance serves one document, as it counts the tiles
 * drawn against Limits.
 */
final class BackgroundPainter
{
    /** @var array<string, array<string, Image|null>> by directory, then URL */
    private array $loaded = [];

    private int $tiles = 0;

    private readonly Gradients $gradients;

    private readonly Shadows $shadows;

    public function __construct(
        private readonly ?ImageSource $images = null,
        private readonly Warnings $warnings = new Warnings,
        private readonly Limits $limits = new Limits,
    ) {
        $this->gradients = new Gradients($warnings, $limits);
        $this->shadows = new Shadows($warnings, $limits);
    }

    /** Whether a style has a colour or an image to show. */
    public static function visible(ComputedStyle $style): bool
    {
        return $style->backgroundColor->alpha > 0
            || array_any($style->backgroundImage, static fn (BackgroundImage|Gradient|null $image): bool => $image !== null);
    }

    /** The background of the page: all of it, margins included, is positioning and painting area. */
    public function canvas(Page $page, ComputedStyle $style): void
    {
        BorderPainter::background($page, $style->backgroundColor, 0, 0, $page->width, $page->height);
        $area = new BoxArea(0, 0, $page->width, $page->height);
        $this->layers($page, $style, $area, $area);
    }

    /** The shadows alone, for the box whose background is painted as the page's. */
    public function shadows(Page $page, ComputedStyle $style, BoxArea $area): void
    {
        $this->shadows->outer($page, $style, $area);
        $this->shadows->inner($page, $style, $area);
    }

    /** @param BoxArea|null $position What positions and sizes the images, when not $area itself */
    public function paint(Page $page, ComputedStyle $style, BoxArea $area, ?BoxArea $position = null): void
    {
        $this->shadows->outer($page, $style, $area);
        if ($style->backgroundColor->alpha > 0) {
            // The colour is clipped as the bottom layer is.
            $clip = $style->backgroundClip[(count($style->backgroundImage) - 1) % max(1, count($style->backgroundClip))] ?? 'border-box';
            [$x, $y, $width, $height] = $area->rectangle($clip);
            $shape = $area->shape($clip);
            if ($shape === null) {
                BorderPainter::background($page, $style->backgroundColor, $x, $y, $width, $height);
            } elseif ($width > 0 && $height > 0) {
                $page->add(new FillShape([$shape], $style->backgroundColor));
            }
        }
        $this->layers($page, $style, $area, $position ?? $area);
        $this->shadows->inner($page, $style, $area);
    }

    private function layers(Page $page, ComputedStyle $style, BoxArea $area, BoxArea $position): void
    {
        // The first layer is on top, so it is drawn last.
        for ($i = count($style->backgroundImage) - 1; $i >= 0; $i--) {
            $source = $style->backgroundImage[$i];
            $image = $source instanceof BackgroundImage ? $this->load($source) : $source;
            if ($image === null) {
                continue;
            }
            $clip = $style->backgroundClip[$i % count($style->backgroundClip)];
            $shape = $area->shape($clip);
            if ($shape !== null) {
                $page->add(new BeginClip([$shape]));
            }
            $this->layer(
                $page,
                $image,
                $area->rectangle($clip),
                $position->rectangle($style->backgroundOrigin[$i % count($style->backgroundOrigin)]),
                $style->backgroundSize[$i % count($style->backgroundSize)],
                $style->backgroundPosition[$i % count($style->backgroundPosition)],
                $style->backgroundRepeat[$i % count($style->backgroundRepeat)],
            );
            if ($shape !== null) {
                $page->add(new EndClip);
            }
        }
    }

    private function load(BackgroundImage $source): ?Image
    {
        if ($this->images === null) {
            return null;
        }
        // Nested, so that a long data: URL is hashed once and never copied.
        if (! array_key_exists($source->url, $this->loaded[$source->directory] ?? [])) {
            $this->loaded[$source->directory][$source->url] = $this->images->image($source->url, $source->directory);
        }

        return $this->loaded[$source->directory][$source->url];
    }

    /**
     * @param  array{float, float, float, float}  $clip
     * @param  array{float, float, float, float}  $origin
     * @param  'cover'|'contain'|array{Length|null, Length|null}  $size
     * @param  array{Length, Length}  $position
     * @param  array{bool, bool}  $repeat
     */
    private function layer(Page $page, Image|Gradient $image, array $clip, array $origin, string|array $size, array $position, array $repeat): void
    {
        [$areaX, $areaY, $areaWidth, $areaHeight] = $origin;
        [$width, $height] = self::size($size, $image, $areaWidth, $areaHeight);
        // What is off the page is not tiled, unless a transform may bring it back.
        $moved = $page->transformed > 0;
        $left = $moved ? $clip[0] : max(0.0, $clip[0]);
        $top = $moved ? $clip[1] : max(0.0, $clip[1]);
        $right = $moved ? $clip[0] + $clip[2] : min($page->width, $clip[0] + $clip[2]);
        $bottom = $moved ? $clip[1] + $clip[3] : min($page->height, $clip[1] + $clip[3]);
        if ($width <= 0 || $height <= 0 || $right <= $left || $bottom <= $top) {
            return;
        }
        [$x, $columns] = self::along($areaX + $position[0]->resolve($areaWidth - $width), $width, $left, $right, $repeat[0]);
        [$y, $rows] = self::along($areaY + $position[1]->resolve($areaHeight - $height), $height, $top, $bottom, $repeat[1]);
        if ($columns < 1 || $rows < 1) {
            return;
        }
        $count = $columns * $rows;
        if ($count > 1) {
            $limit = match (true) {
                $count > $this->limits->maxBackgroundTiles => 'maxBackgroundTiles',
                $count > $this->limits->maxTotalBackgroundTiles - $this->tiles => 'maxTotalBackgroundTiles',
                default => null,
            };
            if ($limit === null) {
                $this->tiles += (int) $count;
            } else {
                $this->warnings->add("A repeated background needs too many tiles (Limits::$limit); the image was stretched instead");
                if ($repeat[0]) {
                    [$x, $width, $columns] = [$left, $right - $left, 1.0];
                }
                if ($repeat[1]) {
                    [$y, $height, $rows] = [$top, $bottom - $top, 1.0];
                }
            }
        }
        $area = [(int) $columns, (int) $rows, $left, $top, $right - $left, $bottom - $top];
        if ($image instanceof Image) {
            $page->add(new TileImage($image, $x, $y, $width, $height, ...$area));

            return;
        }
        $fill = $this->gradients->fill($image, $width, $height);
        if ($fill instanceof GradientFill) {
            $page->add(new FillGradient($fill, $x, $y, $width, $height, ...$area));

            return;
        }
        // One colour: what the tiles cover of the clip.
        $from = max($left, $repeat[0] ? $left : $x);
        $till = max($top, $repeat[1] ? $top : $y);
        BorderPainter::background(
            $page,
            $fill,
            $from,
            $till,
            min($right, $repeat[0] ? $right : $x + $width) - $from,
            min($bottom, $repeat[1] ? $bottom : $y + $height) - $till,
        );
    }

    /**
     * A vector picture may lack a width, a height or proportions, which CSS then takes from the
     * area (CSS Images 3, default sizing).
     *
     * @param  'cover'|'contain'|array{Length|null, Length|null}  $size
     * @return array{float, float}
     */
    private static function vectorSize(string|array $size, Drawing $drawing, float $areaWidth, float $areaHeight): array
    {
        $ratio = $drawing->ratio();
        $fit = static function (bool $cover) use ($ratio, $areaWidth, $areaHeight): array {
            if ($ratio === null || $ratio <= 0) {
                return [$areaWidth, $areaHeight];
            }
            $width = $cover ? max($areaWidth, $areaHeight / $ratio) : min($areaWidth, $areaHeight / $ratio);

            return [$width, $width * $ratio];
        };
        if (is_string($size)) {
            return $fit($size === 'cover');
        }
        $width = $size[0] === null ? null : max(0.0, $size[0]->resolve($areaWidth));
        $height = $size[1] === null ? null : max(0.0, $size[1]->resolve($areaHeight));
        if ($width === null && $height === null) {
            [$width, $height] = [$drawing->width, $drawing->height];
            if ($width === null && $height === null) {
                return $fit(false);
            }
        }
        $width ??= $height !== null && $ratio !== null && $ratio > 0 ? $height / $ratio : $drawing->width ?? $areaWidth;
        $height ??= $ratio !== null ? $width * $ratio : $drawing->height ?? $areaHeight;

        return [$width, $height];
    }

    /**
     * @param  'cover'|'contain'|array{Length|null, Length|null}  $size
     * @return array{float, float}
     */
    private static function size(string|array $size, Image|Gradient $image, float $areaWidth, float $areaHeight): array
    {
        if ($image instanceof Gradient) {
            // A gradient has no size or proportions of its own.
            $sizes = is_string($size) ? [null, null] : $size;

            return [
                $sizes[0] === null ? $areaWidth : max(0.0, $sizes[0]->resolve($areaWidth)),
                $sizes[1] === null ? $areaHeight : max(0.0, $sizes[1]->resolve($areaHeight)),
            ];
        }
        if ($image->drawing !== null) {
            return self::vectorSize($size, $image->drawing, $areaWidth, $areaHeight);
        }
        if (is_string($size)) {
            $across = $areaWidth / $image->width;
            $down = $areaHeight / $image->height;
            $scale = $size === 'cover' ? max($across, $down) : min($across, $down);

            return [$image->width * $scale, $image->height * $scale];
        }
        $width = $size[0] === null ? null : max(0.0, $size[0]->resolve($areaWidth));
        $height = $size[1] === null ? null : max(0.0, $size[1]->resolve($areaHeight));

        // One auto side keeps the image's proportions.
        return [
            $width ?? ($height === null ? (float) $image->width : $height * $image->width / $image->height),
            $height ?? ($width === null ? (float) $image->height : $width * $image->height / $image->width),
        ];
    }

    /**
     * Where the first copy starts along one side, and how many there are.
     *
     * @return array{float, float} the count is a float, as it can be far beyond any limit
     */
    private static function along(float $at, float $size, float $from, float $to, bool $repeat): array
    {
        if (! $repeat) {
            return [$at, $at < $to && $at + $size > $from ? 1.0 : 0.0];
        }
        $start = $at + floor(($from - $at) / $size + 1e-7) * $size;

        return [$start, ceil(($to - $start) / $size - 1e-7)];
    }
}
