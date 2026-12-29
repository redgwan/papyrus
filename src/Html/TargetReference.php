<?php

declare(strict_types=1);

namespace Papyrus\Html;

/**
 * A target-counter() or target-text() waiting until the whole document is known.
 *
 * @internal
 */
final readonly class TargetReference
{
    /**
     * @param  string  $href  The address as written
     * @param  string|null  $counter  Null for target-text()
     * @param  string  $format  The list style of a counter, or the part of the text
     */
    public function __construct(
        public string $href,
        public ?string $counter,
        public string $format,
        public ?string $separator = null,
    ) {
    }
}
