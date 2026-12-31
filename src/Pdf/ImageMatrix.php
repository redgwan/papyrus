<?php

declare(strict_types=1);

namespace Papyrus\Pdf;

/**
 * The matrix that draws a picture turned or mirrored as its EXIF orientation says, so that its
 * data stays as it is in the file.
 */
final class ImageMatrix
{
    /**
     * Maps the unit square of an image XObject, whose first row is at the top, onto the rectangle
     * that the upright picture takes: left, bottom, width and height, with y going up. For
     * orientations 5 to 8 the stored rows stand upright in it.
     *
     * @return array{float, float, float, float, float, float}
     */
    public static function of(int $orientation, float $x, float $y, float $width, float $height): array
    {
        $right = $x + $width;
        $top = $y + $height;

        return match ($orientation) {
            2 => [-$width, 0.0, 0.0, $height, $right, $y],
            3 => [-$width, 0.0, 0.0, -$height, $right, $top],
            4 => [$width, 0.0, 0.0, -$height, $x, $top],
            5 => [0.0, -$height, -$width, 0.0, $right, $top],
            6 => [0.0, -$height, $width, 0.0, $x, $top],
            7 => [0.0, $height, $width, 0.0, $x, $y],
            8 => [0.0, $height, -$width, 0.0, $right, $y],
            default => [$width, 0.0, 0.0, $height, $x, $y],
        };
    }
}
