<?php

declare(strict_types=1);

namespace Papyrus\Css;

final readonly class PageRule
{
    /**
     * @param  string  $pseudo  '', first, left or right
     * @param  list<Declaration>  $declarations
     * @param  array<string, list<Declaration>>  $marginBoxes
     */
    public function __construct(public string $pseudo, public array $declarations, public array $marginBoxes)
    {
    }
}
