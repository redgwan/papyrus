<?php

declare(strict_types=1);

namespace Papyrus\Style;

/**
 * One line drawn through text, belonging to the element that declared it. Descendants share
 * the object, which is how the painter tells one element's line from another's.
 */
final readonly class Decoration
{
    /** @param string $line underline, overline or line-through */
    public function __construct(public string $line, public Color $color, public float $fontSize)
    {
    }
}
