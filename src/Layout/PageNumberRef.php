<?php

declare(strict_types=1);

namespace Papyrus\Layout;

/** target-counter(…, page): the number of the page where the element with an id starts. */
final readonly class PageNumberRef
{
    /** @param string $id Empty for the top of the document */
    public function __construct(public string $id, public string $format)
    {
    }
}
