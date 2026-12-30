<?php

declare(strict_types=1);

namespace Papyrus\Paint;

/**
 * A decoded-enough image: its bytes are known to be a supported format. Width and
 * height are the natural size for layout; reduced bytes may hold fewer pixels.
 * A vector picture has a drawing and no bytes.
 */
final readonly class Image
{
    public function __construct(public string $bytes, public int $width, public int $height, public ?Drawing $drawing = null)
    {
    }
}
