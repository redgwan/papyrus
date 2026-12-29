<?php

declare(strict_types=1);

namespace Papyrus\Import;

/** @internal */
final readonly class PdfDict
{
    /** @param array<array-key, mixed> $items PHP turns a name such as "1" into an int key */
    public function __construct(public array $items)
    {
    }

    public function get(string $key): mixed
    {
        return $this->items[$key] ?? null;
    }

    public function has(string $key): bool
    {
        return isset($this->items[$key]);
    }
}
