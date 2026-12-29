<?php

declare(strict_types=1);

namespace Papyrus\Layout;

/** What a document needs that only its layout into pages can tell. */
final readonly class PageNeeds
{
    /**
     * @param  list<array{Box, list<string|PageNumberRef>}>  $numbers  Text boxes that show the page of a target
     * @param  bool  $marks  Whether any box carries a string or a running element
     */
    public function __construct(public array $numbers, public bool $marks)
    {
    }
}
