<?php

declare(strict_types=1);

namespace Papyrus\Css;

use Papyrus\PapyrusException;

/** What custom properties may cost over a whole document, in stored entries and built tokens. */
final class VariableBudget
{
    private int $spent = 0;

    public function __construct(private readonly int $limit)
    {
    }

    public function charge(int $cost): void
    {
        $this->spent += $cost;
        if ($this->spent > $this->limit) {
            throw new PapyrusException("Custom properties need more than {$this->limit} stored entries and tokens");
        }
    }
}
