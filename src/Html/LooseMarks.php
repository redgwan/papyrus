<?php

declare(strict_types=1);

namespace Papyrus\Html;

use Papyrus\Layout\Box;
use Papyrus\Layout\BoxKind;
use Papyrus\Layout\BoxNotes;

/**
 * Takes out the blocks that are only there for marks. Beside a forced break such a block would
 * make an empty page. Its marks go to the next block, wherever that is, or to the end of the
 * document.
 */
final class LooseMarks
{
    /** @var list<array{'string', string, string}|array{'running', string, Box}> */
    private array $marks = [];

    /** @var list<string> */
    private array $ids = [];

    private ?Box $last = null;

    public static function place(Box $root): void
    {
        $pass = new self;
        $pass->walk($root);
        foreach ($pass->ids as $id) {
            if ($pass->last !== null) {
                $pass->last->id ??= $id;
            }
        }
        if ($pass->marks !== []) {
            $notes = $root->notes ??= new BoxNotes;
            $notes->endMarks = $pass->marks;
        }
    }

    private function walk(Box $box): void
    {
        // Inline content holds no blocks.
        if ($box->children === [] || $box->children[0]->kind !== BoxKind::Block) {
            return;
        }
        $kept = [];
        foreach ($box->children as $child) {
            if ($child->notes?->loose) {
                $this->collect($child);

                continue;
            }
            if ($this->marks !== []) {
                $notes = $child->notes ??= new BoxNotes;
                $notes->marks = [...$this->marks, ...$notes->marks];
                $this->marks = [];
            }
            // A link target goes along when the block has none of its own; else it waits.
            if ($this->ids !== [] && $child->id === null) {
                $child->id = array_shift($this->ids);
            }
            $this->last = $child;
            $this->walk($child);
            $kept[] = $child;
        }
        $box->children = $kept;
    }

    private function collect(Box $box): void
    {
        array_push($this->marks, ...($box->notes->marks ?? []));
        if ($box->id !== null) {
            $this->ids[] = $box->id;
        }
        foreach ($box->children as $child) {
            $this->collect($child);
        }
    }
}
