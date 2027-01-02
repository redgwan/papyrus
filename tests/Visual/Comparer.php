<?php

declare(strict_types=1);

namespace Papyrus\Tests\Visual;

/**
 * Says whether two pages look the same. The limits were measured: see docs/testing.md.
 *
 * Shapes: a pixel differs when one of its channels is off by more than
 * PIXEL_TOLERANCE, and only PIXEL_ALLOWANCE pixels of a page may differ.
 *
 * Colours: a colour that fills areas of one page must fill areas of the other.
 * A faint change, too weak for the first test, is caught here.
 */
final class Comparer
{
    public const int PIXEL_TOLERANCE = 64;

    public const int PIXEL_ALLOWANCE = 4;

    /** A colour counts as present from this many samples... */
    private const int COLOUR_SAMPLES = 40;

    /** ...and as missing when the other page has fewer than this share of them. */
    private const float COLOUR_SHARE = 0.25;

    private const int COLOUR_TOLERANCE = 2;

    /** @return string|null what is wrong, or null when the pages match */
    public static function compare(Page $expected, Page $actual): ?string
    {
        if ($expected->width !== $actual->width || $expected->height !== $actual->height) {
            return "page size is {$actual->width}x{$actual->height}, expected {$expected->width}x{$expected->height}";
        }
        $problems = [];
        $pixels = self::differingPixels($expected, $actual);
        if ($pixels > self::PIXEL_ALLOWANCE) {
            $problems[] = sprintf('%d pixels differ by more than %d (%d allowed)', $pixels, self::PIXEL_TOLERANCE, self::PIXEL_ALLOWANCE);
        }
        foreach (['gone' => [$expected, $actual], 'new' => [$actual, $expected]] as $what => [$from, $to]) {
            $colours = self::missing($from->colours, $to->colours);
            if ($colours !== []) {
                $problems[] = "colours $what: ".implode(', ', array_map(static fn (int $c): string => sprintf('#%06x', $c), array_slice($colours, 0, 8)));
            }
        }

        return $problems === [] ? null : implode('; ', $problems);
    }

    /** The expected page, faded, with differences above the tolerance in red and weaker ones in orange. */
    public static function difference(Page $expected, Page $actual): \GdImage
    {
        $width = max($expected->width, $actual->width);
        $height = max($expected->height, $actual->height);
        $image = imagecreatetruecolor(max(1, $width), max(1, $height));
        for ($y = 0; $y < $height; $y++) {
            for ($x = 0; $x < $width; $x++) {
                $a = $x < $expected->width && $y < $expected->height ? substr($expected->rgb, ($y * $expected->width + $x) * 3, 3) : '';
                $b = $x < $actual->width && $y < $actual->height ? substr($actual->rgb, ($y * $actual->width + $x) * 3, 3) : '';
                $distance = $a === '' || $b === '' ? 255 : self::distance($a, $b, 0);
                $grey = $a === '' ? 255 : 170 + intdiv(ord($a[0]) + ord($a[1]) + ord($a[2]), 9);
                imagesetpixel($image, $x, $y, match (true) {
                    $distance > self::PIXEL_TOLERANCE => 0xE00000,
                    $distance > 8 => 0xFF9900,
                    default => $grey << 16 | $grey << 8 | $grey,
                });
            }
        }

        return $image;
    }

    private static function differingPixels(Page $expected, Page $actual): int
    {
        if ($expected->rgb === $actual->rgb) {
            return 0;
        }
        $count = 0;
        for ($i = 0, $length = strlen($expected->rgb); $i < $length; $i += 3) {
            if (self::distance($expected->rgb, $actual->rgb, $i) > self::PIXEL_TOLERANCE) {
                $count++;
            }
        }

        return $count;
    }

    private static function distance(string $a, string $b, int $at): int
    {
        return max(
            abs(ord($a[$at]) - ord($b[$at])),
            abs(ord($a[$at + 1]) - ord($b[$at + 1])),
            abs(ord($a[$at + 2]) - ord($b[$at + 2])),
        );
    }

    /**
     * @param  array<int, int>  $from
     * @param  array<int, int>  $in
     * @return list<int> colours present in $from and missing in $in
     */
    private static function missing(array $from, array $in): array
    {
        $missing = [];
        $range = range(-self::COLOUR_TOLERANCE, self::COLOUR_TOLERANCE);
        foreach ($from as $colour => $samples) {
            if ($samples < self::COLOUR_SAMPLES) {
                continue;
            }
            $found = 0;
            foreach ($range as $r) {
                foreach ($range as $g) {
                    foreach ($range as $b) {
                        $red = ($colour >> 16) + $r;
                        $green = ($colour >> 8 & 255) + $g;
                        $blue = ($colour & 255) + $b;
                        if (min($red, $green, $blue) >= 0 && max($red, $green, $blue) <= 255) {
                            $found += $in[$red << 16 | $green << 8 | $blue] ?? 0;
                        }
                    }
                }
            }
            if ($found < $samples * self::COLOUR_SHARE) {
                $missing[] = $colour;
            }
        }

        return $missing;
    }
}
