<?php

declare(strict_types=1);

namespace Papyrus\Css;

use Papyrus\Budget;
use Papyrus\PapyrusException;

/** What custom properties may cost over a whole document, in stored entries and built tokens. */
final class VariableBudget
{
    private int $spent = 0;

    private int $passed = 0;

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

    /** Values that are used and dropped cost time only, so they are allowed ten times as much. */
    public function chargeUse(int $cost): void
    {
        Budget::check();
        Budget::need($cost * Compiler::TOKEN_BYTES);
        $this->passed += $cost;
        if ($this->passed > 10 * $this->limit) {
            throw new PapyrusException("var() is used to produce too many tokens (Limits::\$maxVariableCost)");
        }
    }
}
