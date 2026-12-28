<?php

declare(strict_types=1);

namespace Papyrus\Paged;

use Papyrus\Css\Declaration;
use Papyrus\Style\ComputedStyle;

/** The @page rules resolved for one kind of page. */
final readonly class PageStyle
{
    /**
     * @param  ComputedStyle  $style  Of the page context
     * @param  array<string, list<Declaration>>  $marginBoxes  Weakest first, per margin box
     */
    public function __construct(
        public float $width,
        public float $height,
        public float $marginTop,
        public float $marginRight,
        public float $marginBottom,
        public float $marginLeft,
        public ComputedStyle $style,
        public array $marginBoxes = [],
    ) {
    }

    public function contentWidth(): float
    {
        return $this->width - $this->marginLeft - $this->marginRight;
    }
}
