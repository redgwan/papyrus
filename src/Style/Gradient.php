<?php

declare(strict_types=1);

namespace Papyrus\Style;

/**
 * A linear-gradient() or radial-gradient() as written. Where it starts and ends is known
 * only once the size of the box is.
 */
final readonly class Gradient
{
    /**
     * @param  non-empty-list<array{Color|null, Length|null}>  $stops  Colour stops with their position, or
     *                                                                null to space them evenly; a stop
     *                                                                without a colour is a hint
     * @param  float  $angle  Linear: degrees clockwise from "to top"
     * @param  array{int, int}|null  $corner  Linear "to <corner>": -1 or 1 across and down, instead of the angle
     * @param  bool  $circle  Radial: a circle rather than an ellipse
     * @param  string|array{Length}|array{Length, Length}  $size  Radial: closest-side, farthest-side,
     *                                                            closest-corner, farthest-corner or radii
     * @param  array{Length, Length}  $center  Radial
     */
    public function __construct(
        public array $stops,
        public bool $radial = false,
        public bool $repeating = false,
        public float $angle = 180.0,
        public ?array $corner = null,
        public bool $circle = false,
        public string|array $size = 'farthest-corner',
        public array $center = [new Length(0, 50), new Length(0, 50)],
    ) {
    }
}
