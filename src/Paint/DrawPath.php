<?php

declare(strict_types=1);

namespace Papyrus\Paint;

use Papyrus\Style\Color;

/** An outline of a drawing, filled, stroked or both, through a map. Part of a Drawing only. */
final readonly class DrawPath implements Command
{
    /**
     * @param  string  $path  Lines "x y m", "x y l", "x1 y1 x2 y2 x y c" and "h", as a PDF writes
     *                        them: one string, since a drawing may have very many segments
     * @param  list<float>  $dash
     */
    public function __construct(
        public string $path,
        public Matrix $matrix,
        public Color|PathGradient|null $fill,
        public bool $evenOdd = false,
        public Color|PathGradient|null $stroke = null,
        public float $width = 1.0,
        public int $cap = 0,
        public int $join = 0,
        public float $miterLimit = 4.0,
        public array $dash = [],
        public float $dashOffset = 0.0,
    ) {
    }
}
