<?php

declare(strict_types=1);

namespace Papyrus\Css;

final readonly class Declaration
{
    public bool $hasVar;

    /** @param list<Token> $value */
    public function __construct(public string $name, public array $value, public bool $important)
    {
        $this->hasVar = array_any($value, static fn (Token $t): bool => $t->type === 'function' && $t->value === 'var');
    }
}
