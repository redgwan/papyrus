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
     * @param  int|null  $counterSet  The number such a page shows, when the rules say
     * @param  int  $counterStep  Otherwise what it adds to the number of the page before
     * @param  float|null  $content  The content width, when it is not simply what the margins leave
     * @param  int  $rotation  Degrees by which the finished page is turned to the right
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
        public ?int $counterSet = null,
        public int $counterStep = 1,
        public ?float $content = null,
        public int $rotation = 0,
    ) {
    }

    public function contentWidth(): float
    {
        return $this->content ?? $this->width - $this->marginLeft - $this->marginRight;
    }
}
