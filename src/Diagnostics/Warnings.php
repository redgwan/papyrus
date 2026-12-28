<?php

declare(strict_types=1);

namespace Papyrus\Diagnostics;

/** Collects each distinct problem once, so ignored input is never silent. */
final class Warnings
{
    /** @var array<string, true> */
    private array $messages = [];

    public function add(string $message): void
    {
        $this->messages[$message] = true;
    }

    /** @return list<string> */
    public function all(): array
    {
        return array_map(strval(...), array_keys($this->messages));
    }
}
