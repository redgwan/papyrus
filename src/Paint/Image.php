<?php

declare(strict_types=1);

namespace Papyrus\Paint;

/** A decoded-enough image: its bytes are known to be a supported format with these dimensions. */
final readonly class Image
{
    public function __construct(public string $bytes, public int $width, public int $height)
    {
    }
}
