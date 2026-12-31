<?php

declare(strict_types=1);

namespace Papyrus\Paint;

use Papyrus\Style\Color;
use Papyrus\Text\Font;

final readonly class DrawText implements Command
{
    /**
     * @param float $y    Baseline position
     * @param string $text In logical order
     * @param bool|null $rtl  Whether it is drawn from right to left; null to go by its script
     * @param bool $unread  Drawn, but not read out: the letter of a drop cap
     * @param string $readBefore  Read out before the text, though drawn elsewhere
     */
    public function __construct(
        public float $x,
        public float $y,
        public string $text,
        public Font $font,
        public float $size,
        public Color $color,
        public float $letterSpacing = 0.0,
        public ?bool $rtl = null,
        public string $language = '',
        public bool $unread = false,
        public string $readBefore = '',
    ) {
    }
}
