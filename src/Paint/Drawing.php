<?php

declare(strict_types=1);

namespace Papyrus\Paint;

use Papyrus\Style\Length;

/**
 * A vector picture, such as an SVG: commands in units of its own, y downwards, that the backend
 * stores once however often the picture is shown.
 */
final readonly class Drawing
{
    /**
     * @param  float|null  $width  Intrinsic size in CSS pixels, null where the picture names none
     * @param  array{float, float, float, float}|null  $viewBox  Part of the commands' plane that is
     *                                fitted to the box; without one a unit is a CSS pixel
     * @param  array{float, float}|null  $align  Where the viewBox goes when the proportions differ,
     *                                as fractions of the free space; null stretches it
     * @param  list<Command>  $commands
     */
    public function __construct(
        public ?float $width,
        public ?float $height,
        public ?array $viewBox,
        public ?array $align,
        public bool $slice,
        public array $commands,
    ) {
    }

    /** Height over width, when the picture has proportions. */
    public function ratio(): ?float
    {
        if ($this->width !== null && $this->height !== null) {
            return $this->width > 0 && $this->height > 0 ? $this->height / $this->width : null;
        }

        return $this->viewBox === null ? null : $this->viewBox[3] / $this->viewBox[2];
    }

    /**
     * The size of a background tile. A vector picture may lack a width, a height or proportions,
     * which CSS then takes from the area (CSS Images 3, default sizing).
     *
     * @param  'cover'|'contain'|array{Length|null, Length|null}  $size  Of background-size
     * @return array{float, float}
     */
    public function tileSize(string|array $size, float $areaWidth, float $areaHeight): array
    {
        $ratio = $this->ratio();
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
            [$width, $height] = [$this->width, $this->height];
            if ($width === null && $height === null) {
                return $fit(false);
            }
        }
        $width ??= $ratio !== null && $ratio > 0 ? $height / $ratio : $this->width ?? $areaWidth;
        $height ??= $ratio !== null ? $width * $ratio : $this->height ?? $areaHeight;

        return [$width, $height];
    }

    /**
     * The map that fits a viewBox into a rectangle, as preserveAspectRatio says.
     *
     * @param  array{float, float, float, float}  $viewBox  Of positive size
     * @param  array{float, float}|null  $align
     */
    public static function fit(array $viewBox, float $x, float $y, float $width, float $height, ?array $align, bool $slice): Matrix
    {
        [$left, $top, $across, $down] = $viewBox;
        $sx = $width / $across;
        $sy = $height / $down;
        if ($align !== null) {
            $sx = $sy = $slice ? max($sx, $sy) : min($sx, $sy);
            $x += ($width - $across * $sx) * $align[0];
            $y += ($height - $down * $sy) * $align[1];
        }

        return new Matrix($sx, 0.0, 0.0, $sy, $x - $left * $sx, $y - $top * $sy);
    }
}
