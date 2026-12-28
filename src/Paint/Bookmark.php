<?php

declare(strict_types=1);

namespace Papyrus\Paint;

/** An entry in the PDF outline. */
final readonly class Bookmark implements Command
{
    public function __construct(public int $level, public string $title, public float $x, public float $y)
    {
    }
}
