<?php

declare(strict_types=1);

namespace Papyrus\Paint;

use Papyrus\Style\Color;
use Papyrus\Text\Font;
use Papyrus\Text\GlyphRun;

/** Text drawn with glyphs chosen by a shaper for this font. */
final readonly class DrawGlyphs implements Command
{
    /** @param float $y Baseline position */
    public function __construct(
        public float $x,
        public float $y,
        public GlyphRun $run,
        public Font $font,
        public float $size,
        public Color $color,
        public float $letterSpacing = 0.0,
    ) {
    }
}
