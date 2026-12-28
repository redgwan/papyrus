<?php

declare(strict_types=1);

namespace Papyrus\Paint;

/** A finished page: its size in CSS pixels and what to draw, in painting order. */
final class Page
{
    /** @var list<Command> */
    public array $commands = [];

    public function __construct(public readonly float $width, public readonly float $height)
    {
    }

    public function add(Command $command): void
    {
        $this->commands[] = $command;
    }
}
