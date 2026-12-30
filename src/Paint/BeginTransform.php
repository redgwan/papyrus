<?php

declare(strict_types=1);

namespace Papyrus\Paint;

/**
 * What follows, up to the matching EndTransform, is drawn through this map, links and
 * anchors included. Coordinates of the commands are those before it.
 */
final readonly class BeginTransform implements Command
{
    public function __construct(public Matrix $matrix)
    {
    }
}
