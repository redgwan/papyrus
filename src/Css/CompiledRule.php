<?php

declare(strict_types=1);

namespace Papyrus\Css;

/**
 * A rule's declarations as longhand entries, ready to be merged in cascade order.
 *
 * An entry is [value, source]: source is null for a checked value, or the property as written
 * when the value contains var() and can only be checked per element.
 *
 * @phpstan-type Entry array{list<Token>, string|null}
 */
final readonly class CompiledRule
{
    /**
     * @param  array<string, Entry>  $normal
     * @param  array<string, Entry>  $important
     * @param  int  $normalKey  sorts normal declarations, specificity excluded
     * @param  int  $importantKey  likewise, with origin and layer order reversed
     */
    public function __construct(
        public array $normal,
        public array $important,
        public int $origin,
        public int $normalKey = 0,
        public int $importantKey = 0,
    ) {
    }
}
