<?php

declare(strict_types=1);

namespace Papyrus\Import;

use Papyrus\PapyrusException;

/**
 * One page as a reader of the PDF shows it: cropped, turned by /Rotate and scaled by
 * /UserUnit. Sizes are in points.
 *
 * @internal
 */
final readonly class ImportedPage
{
    /** Ten times the largest size Acrobat shows */
    private const float MAX_SIZE = 144000.0;

    /**
     * @param  array{float, float, float, float}  $box  The visible part, in the page's own units
     * @param  array{float, float, float, float, float, float}  $matrix  From the page's own units to [0, 0, width, height]
     */
    private function __construct(
        public ?int $number,
        public PdfDict $dict,
        public array $box,
        public array $matrix,
        public float $width,
        public float $height,
        public mixed $resources,
    ) {
    }

    /** @param array<string, mixed> $inherited */
    public static function of(PdfReader $reader, ?int $number, PdfDict $dict, array $inherited): self
    {
        $media = self::rectangle($reader, $inherited['MediaBox'] ?? null) ?? [0.0, 0.0, 612.0, 792.0];
        $crop = self::rectangle($reader, $inherited['CropBox'] ?? null) ?? $media;
        $box = [max($media[0], $crop[0]), max($media[1], $crop[1]), min($media[2], $crop[2]), min($media[3], $crop[3])];
        if ($box[2] <= $box[0] || $box[3] <= $box[1]) {
            $box = $media;
        }
        [$x0, $y0, $x1, $y1] = $box;
        $unit = $reader->resolve($dict->get('UserUnit'));
        $unit = (is_int($unit) || is_float($unit)) && $unit > 0 && $unit <= 75000 ? (float) $unit : 1.0;
        $rotate = $reader->resolve($inherited['Rotate'] ?? 0);
        $rotate = is_int($rotate) ? (($rotate % 360) + 360) % 360 : 0;
        $matrix = match ($rotate) {
            90 => [0.0, -1.0, 1.0, 0.0, -$y0, $x1],
            180 => [-1.0, 0.0, 0.0, -1.0, $x1, $y1],
            270 => [0.0, 1.0, -1.0, 0.0, $y1, -$x0],
            default => [1.0, 0.0, 0.0, 1.0, -$x0, -$y0],
        };
        [$width, $height] = $rotate === 90 || $rotate === 270 ? [$y1 - $y0, $x1 - $x0] : [$x1 - $x0, $y1 - $y0];
        if ($width * $unit < 1 || $height * $unit < 1 || $width * $unit > self::MAX_SIZE || $height * $unit > self::MAX_SIZE) {
            throw new PapyrusException('The imported PDF has a page of an impossible size.');
        }

        return new self(
            $number,
            $dict,
            $box,
            array_map(static fn (float $v): float => $v * $unit, $matrix),
            $width * $unit,
            $height * $unit,
            $inherited['Resources'] ?? null,
        );
    }

    /**
     * A point of the page where it lands on the upright page.
     *
     * @return array{float, float}
     */
    public function point(float $x, float $y): array
    {
        [$a, $b, $c, $d, $e, $f] = $this->matrix;

        return [$a * $x + $c * $y + $e, $b * $x + $d * $y + $f];
    }

    /** @return array{float, float, float, float}|null */
    public static function rectangle(PdfReader $reader, mixed $value): ?array
    {
        $value = $reader->resolve($value);
        if (! is_array($value) || count($value) !== 4) {
            return null;
        }
        $numbers = [];
        foreach ($value as $item) {
            $item = $reader->resolve($item);
            if ((! is_int($item) && ! is_float($item)) || abs($item) > 1e7) {
                return null;
            }
            $numbers[] = (float) $item;
        }
        [$a, $b, $c, $d] = $numbers;

        return [min($a, $c), min($b, $d), max($a, $c), max($b, $d)];
    }
}
