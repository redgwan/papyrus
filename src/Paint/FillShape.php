<?php

declare(strict_types=1);

namespace Papyrus\Paint;

use Papyrus\Style\Color;

/** Fills outlines by the even-odd rule, so that a shape inside another is a hole. */
final readonly class FillShape implements Command
{
    /** @param non-empty-list<Shape> $shapes */
    public function __construct(public array $shapes, public Color $color)
    {
    }
}
