<?php

declare(strict_types=1);

namespace Papyrus\Paged;

use Papyrus\Layout\Footnote;

/** Where the call of a footnote stands on a page. */
final readonly class FootnoteCall
{
    /**
     * @param  float  $bottom  What the page needs from its top to keep the line of the call
     * @param  float|null  $paragraph  Top of its paragraph, unless that began on an earlier page
     * @param  bool  $isTop  It stands in the first line of the page
     * @param  bool  $isTopParagraph  It stands in the first paragraph of the page
     */
    public function __construct(
        public Footnote $note,
        public float $bottom,
        public ?float $paragraph,
        public bool $isTop = false,
        public bool $isTopParagraph = false,
    ) {
    }
}
