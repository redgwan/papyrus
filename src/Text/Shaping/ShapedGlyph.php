<?php

declare(strict_types=1);

namespace Papyrus\Text\Shaping;

/** One glyph to draw, in font units, with y growing upwards as in the font. */
final readonly class ShapedGlyph
{
    /**
     * @param int $advance How far the pen moves after this glyph
     * @param int $xOffset Where to draw the glyph relative to the pen, which the offsets do not move
     * @param int $cluster Byte offset in the text where the glyph's cluster starts; never decreases
     */
    public function __construct(
        public int $gid,
        public int $advance,
        public int $xOffset,
        public int $yOffset,
        public int $cluster,
    ) {}
}
