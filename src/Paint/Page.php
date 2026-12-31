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

    /** How many transforms are in force, under which what lies off the page may still be seen */
    public int $transformed = 0;

    /** The transforms in force as one, which moves destinations and bookmarks */
    public ?Matrix $matrix = null;

    /** Where destinations and bookmarks are collected, to be added in tree order */
    public ?AnchorList $anchors = null;

    /** @param int $rotation Degrees by which the finished page is turned to the right */
    public function __construct(public readonly float $width, public readonly float $height, public readonly int $rotation = 0)
    {
    }

    public function add(Command $command): void
    {
        if (! $command instanceof Destination && ! $command instanceof Bookmark) {
            $this->commands[] = $command;

            return;
        }
        if ($this->isRepeat) {
            return;
        }
        if ($this->matrix !== null) {
            $at = $this->matrix->apply($command->x, $command->y);
            $command = $command instanceof Destination
                ? new Destination($command->name, ...$at)
                : new Bookmark($command->level, $command->title, ...$at);
        }
        if ($this->anchors !== null) {
            $this->anchors->items[] = $command;
        } else {
            $this->commands[] = $command;
        }
    }
}
