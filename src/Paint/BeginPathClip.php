<?php

declare(strict_types=1);

namespace Papyrus\Paint;

/** Like BeginClip, for the path of a drawing, ended by EndClip. */
final readonly class BeginPathClip implements Command
{
    public function __construct(public string $path, public bool $evenOdd = false)
    {
    }
}
