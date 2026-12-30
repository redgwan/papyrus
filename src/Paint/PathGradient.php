<?php

declare(strict_types=1);

namespace Papyrus\Paint;

/** A gradient as the paint of a path: the matrix leads from its coordinates to those of the path. */
final readonly class PathGradient
{
    public function __construct(public GradientFill $gradient, public Matrix $matrix)
    {
    }
}
