<?php

declare(strict_types=1);

namespace Papyrus\Paged;

use Papyrus\Css\Declaration;

/** The @page rules resolved for one kind of page. */
final readonly class PageStyle
{
    /**
     * @param  list<Declaration>  $context  Declarations of the page context, weakest first
     * @param  array<string, list<Declaration>>  $marginBoxes  Likewise, per margin box
     */
    public function __construct(
        public float $width,
        public float $height,
        public float $marginTop,
        public float $marginRight,
        public float $marginBottom,
        public float $marginLeft,
        public array $context = [],
        public array $marginBoxes = [],
    ) {
    }

    public function contentWidth(): float
    {
        return $this->width - $this->marginLeft - $this->marginRight;
    }
}
