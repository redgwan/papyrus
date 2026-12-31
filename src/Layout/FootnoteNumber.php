<?php

declare(strict_types=1);

namespace Papyrus\Layout;

/** Stands for the number of a footnote that only its page can tell. */
final readonly class FootnoteNumber
{
    public function __construct(public string $format)
    {
    }
}
