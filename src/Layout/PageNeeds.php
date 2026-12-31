<?php

declare(strict_types=1);

namespace Papyrus\Layout;

/** What a document needs that only its layout into pages can tell. */
final readonly class PageNeeds
{
    /**
     * @param  list<array{Box, list<string|PageNumberRef>}>  $numbers  Text boxes that show the page of a target
     * @param  bool  $marks  Whether any box carries a string, a running element or a page counter change
     * @param  bool  $renumbers  Whether any box changes the page counter
     * @param  list<Footnote>  $footnotes  In the order of the document
     */
    public function __construct(public array $numbers, public bool $marks, public bool $renumbers = false, public array $footnotes = [])
    {
    }
}
