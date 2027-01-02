<?php

declare(strict_types=1);

namespace Papyrus\Paint;

use Papyrus\Style\Color;

/** A gradient fitted to one tile: its geometry is in CSS pixels from the tile's top left corner. */
final readonly class GradientFill
{
    /**
     * @param  list<float>  $coords  Linear: the two ends of the axis, x0 y0 x1 y1. Radial: the centre
     *                                twice with the radii of the first and last stop, cx cy r0 cx cy r1
     * @param  non-empty-list<array{float, float, Color, Color, float}>  $segments  From, to (0 to 1 along
     *                                the axis, without gaps), the colours there, and the exponent of
     *                                the interpolation, 1 being even
     * @param  float  $stretch  Radial: the height of the ellipse over its width, about the centre
     */
    public function __construct(
        public array $coords,
        public array $segments,
        public float $stretch = 1.0,
    ) {
    }

    public function isRadial(): bool
    {
        return count($this->coords) === 6;
    }
}
