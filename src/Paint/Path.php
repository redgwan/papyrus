<?php

declare(strict_types=1);

namespace Papyrus\Paint;

/** A closed outline of straight lines and Bezier curves. */
final readonly class Path implements Shape
{
    /**
     * @param  non-empty-list<list<array{float, float}>>  $steps  Each leads on from the one
     *                                before: to a point, or by a curve with two control points and an
     *                                end. The first is the point to start at.
     */
    public function __construct(public array $steps)
    {
    }
}
