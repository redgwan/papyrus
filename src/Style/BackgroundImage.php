<?php

declare(strict_types=1);

namespace Papyrus\Style;

/** A url() background image, not yet loaded. */
final readonly class BackgroundImage
{
    /** @param string $directory Of the stylesheet that names it, relative to the base directory */
    public function __construct(public string $url, public string $directory = '')
    {
    }
}
