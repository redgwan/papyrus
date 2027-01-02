<?php

declare(strict_types=1);

namespace Papyrus\Css;

final readonly class StyleRule
{
    /** @param list<Declaration> $declarations */
    public function __construct(public string $selector, public array $declarations, public ?string $layer)
    {
    }
}
