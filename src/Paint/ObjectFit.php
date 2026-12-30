<?php

declare(strict_types=1);

namespace Papyrus\Paint;

use Papyrus\Style\Length;

/**
 * Where a picture goes inside its frame for object-fit and object-position. Pure geometry, so
 * that SVG images can use it with their own natural size later.
 */
final class ObjectFit
{
    /** Rounding in layout may put a picture a hair outside a frame it fits exactly. */
    private const float TOLERANCE = 1e-6;

    /**
     * @param  'fill'|'contain'|'cover'|'none'|'scale-down'  $fit
     * @param  array{float, float, float, float}  $frame  x, y, width and height
     * @param  array{Length, Length}|null  $position  null is 50% 50%, as in object-position
     * @return array{float, float, float, float} x, y, width and height of the picture
     */
    public static function picture(string $fit, array $frame, float $naturalWidth, float $naturalHeight, ?array $position): array
    {
        [$x, $y, $width, $height] = $frame;
        if (! is_finite($x) || ! is_finite($y) || ! is_finite($width) || ! is_finite($height)) {
            return [0.0, 0.0, 0.0, 0.0];
        }
        // Without a usable size there is nothing to scale: the picture fills the frame.
        if (! self::usable($naturalWidth, $naturalHeight, $width, $height)) {
            return $frame;
        }
        $across = $width / $naturalWidth;
        $down = $height / $naturalHeight;
        // Fill stretches the picture to the frame, but an absolute offset in the position still moves it.
        [$pictureWidth, $pictureHeight] = match ($fit) {
            'fill' => [$width, $height],
            'contain' => [$naturalWidth * min($across, $down), $naturalHeight * min($across, $down)],
            'cover' => [$naturalWidth * max($across, $down), $naturalHeight * max($across, $down)],
            'none' => [$naturalWidth, $naturalHeight],
            // Scale-down is contain, but never enlarged: the rest of the values.
            default => [$naturalWidth * min(1.0, min($across, $down)), $naturalHeight * min(1.0, min($across, $down))],
        };
        $position ??= [new Length(0, 50), new Length(0, 50)];
        $left = $x + $position[0]->resolve($width - $pictureWidth);
        $top = $y + $position[1]->resolve($height - $pictureHeight);
        // A position may be negative, so only its finiteness is checked.
        if (! self::usable($pictureWidth, $pictureHeight) || ! is_finite($left) || ! is_finite($top)) {
            return $frame;
        }

        return [$left, $top, $pictureWidth, $pictureHeight];
    }

    /**
     * Whether the picture sticks out of the frame, so that it has to be clipped to it.
     *
     * @param  array{float, float, float, float}  $picture
     * @param  array{float, float, float, float}  $frame
     */
    public static function overflows(array $picture, array $frame): bool
    {
        return $picture[0] < $frame[0] - self::TOLERANCE
            || $picture[1] < $frame[1] - self::TOLERANCE
            || $picture[0] + $picture[2] > $frame[0] + $frame[2] + self::TOLERANCE
            || $picture[1] + $picture[3] > $frame[1] + $frame[3] + self::TOLERANCE;
    }

    /** Positive, finite numbers only: a ratio of them is then finite too. */
    private static function usable(float ...$numbers): bool
    {
        foreach ($numbers as $number) {
            if (! is_finite($number) || $number <= 0.0) {
                return false;
            }
        }

        return true;
    }
}
