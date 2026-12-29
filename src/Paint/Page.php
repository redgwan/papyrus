<?php

declare(strict_types=1);

namespace Papyrus\Paint;

/** A finished page: its size in CSS pixels and what to draw, in painting order. */
final class Page
{
    /** @var list<Command> */
    public array $commands = [];

    /** While set, destinations and bookmarks are left out: what is drawn stands on another page too */
    public bool $isRepeat = false;

    public function __construct(public readonly float $width, public readonly float $height)
    {
    }

    public function add(Command $command): void
    {
        if (! $this->isRepeat || (! $command instanceof Destination && ! $command instanceof Bookmark)) {
            $this->commands[] = $command;
        }
    }
}
