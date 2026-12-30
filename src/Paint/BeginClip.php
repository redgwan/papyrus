<?php

declare(strict_types=1);

namespace Papyrus\Paint;

/** Limits what follows, up to the matching EndClip, to the inside of the shapes (even-odd). */
final readonly class BeginClip implements Command
{
    /** @param non-empty-list<Shape> $shapes */
    public function __construct(public array $shapes)
    {
    }
}
