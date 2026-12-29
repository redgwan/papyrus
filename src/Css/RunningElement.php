<?php

declare(strict_types=1);

namespace Papyrus\Css;

/** element() in a page margin box. */
final readonly class RunningElement
{
    /** @param string $keyword first, start, last or first-except */
    public function __construct(public string $name, public string $keyword)
    {
    }
}
