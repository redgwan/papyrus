<?php

declare(strict_types=1);

namespace Papyrus\Paint;

use Papyrus\Style\Length;

/** A map of the plane in CSS pixels, y downwards: x' = a x + c y + e, y' = b x + d y + f. */
final readonly class Matrix
{
    /** Beyond this the numbers of a PDF no longer say where things are. */
    private const float LIMIT = 1e7;

    private const float FLAT = 1e-8;

    public function __construct(
        public float $a = 1.0,
        public float $b = 0.0,
        public float $c = 0.0,
        public float $d = 1.0,
        public float $e = 0.0,
        public float $f = 0.0,
    ) {
    }

    /**
     * The transform of a box whose border box is given.
     *
     * @param  list<array{string, list<Length|float>}>  $functions
     * @param  array{Length, Length}  $origin
     */
    public static function of(array $functions, array $origin, float $x, float $y, float $width, float $height): self
    {
        $ox = $x + $origin[0]->resolve($width);
        $oy = $y + $origin[1]->resolve($height);
        $matrix = new self(e: $ox, f: $oy);
        foreach ($functions as [$name, $arguments]) {
            $number = static fn (int $i, float $default = 0.0): float => is_float($arguments[$i] ?? null) ? $arguments[$i] : $default;
            $length = static fn (int $i, float $base): float => ($arguments[$i] ?? null) instanceof Length ? $arguments[$i]->resolve($base) : 0.0;
            $matrix = $matrix->times(match ($name) {
                'translate' => new self(e: $length(0, $width), f: $length(1, $height)),
                'scale' => new self(a: $number(0, 1.0), d: $number(1, 1.0)),
                'rotate' => new self(cos(deg2rad($number(0))), sin(deg2rad($number(0))), -sin(deg2rad($number(0))), cos(deg2rad($number(0)))),
                'skew' => new self(b: tan(deg2rad($number(1))), c: tan(deg2rad($number(0)))),
                default => new self($number(0, 1.0), $number(1), $number(2), $number(3, 1.0), $number(4), $number(5)),
            });
        }

        return $matrix->times(new self(e: -$ox, f: -$oy));
    }

    /** This map after $first. */
    public function times(self $first): self
    {
        return new self(
            $this->a * $first->a + $this->c * $first->b,
            $this->b * $first->a + $this->d * $first->b,
            $this->a * $first->c + $this->c * $first->d,
            $this->b * $first->c + $this->d * $first->d,
            $this->a * $first->e + $this->c * $first->f + $this->e,
            $this->b * $first->e + $this->d * $first->f + $this->f,
        );
    }

    /** Whether the map flattens the plane to a line or a point. */
    public function isFlat(): bool
    {
        return abs($this->a * $this->d - $this->b * $this->c) < self::FLAT;
    }

    public function isUsable(): bool
    {
        foreach ([$this->a, $this->b, $this->c, $this->d, $this->e, $this->f] as $entry) {
            if (! is_finite($entry) || abs($entry) > self::LIMIT) {
                return false;
            }
        }

        return ! $this->isFlat();
    }

    /** @return array{float, float} */
    public function apply(float $x, float $y): array
    {
        return [$this->a * $x + $this->c * $y + $this->e, $this->b * $x + $this->d * $y + $this->f];
    }
}
