<?php

declare(strict_types=1);

namespace Papyrus\Paint;

/**
 * A decoded-enough image: its bytes are known to be a supported format. Width and
 * height are the natural size for layout, of the upright picture; reduced bytes may hold fewer
 * pixels. The orientation, 1 to 8 as in EXIF, says how to turn what the bytes hold.
 */
final readonly class Image
{
    public function __construct(public string $bytes, public int $width, public int $height, public int $orientation = 1)
    {
    }
}
