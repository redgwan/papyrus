<?php

declare(strict_types=1);

namespace Papyrus\Paint;

/** Loads the images that painting needs. */
interface ImageSource
{
    /** @param string $directory relative to the base directory */
    public function image(string $url, string $directory = ''): ?Image;
}
