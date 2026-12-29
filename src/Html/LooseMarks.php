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
    /** @var list<array{'string', string, string}|array{'running', string, Box}|array{'id', string, string}> */
    private array $marks = [];

    private ?Box $last = null;

    public static function place(Box $root): void
    {
        $pass = new self;
        $pass->walk($root);
        if ($pass->marks === []) {
            return;
        }
        $notes = $root->notes ??= new BoxNotes;
        foreach ($pass->marks as $mark) {
            // A link to the end leads to the last block; strings count on the last page.
            if ($mark[0] !== 'id') {
                $notes->endMarks[] = $mark;
            } elseif ($pass->last === null) {
                $notes->marks[] = $mark;
            } else {
                $last = $pass->last->notes ??= new BoxNotes;
                $last->marks[] = $mark;
            }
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
            $this->last = $child;
            $this->walk($child);
            $kept[] = $child;
        }
        $box->children = $kept;
    }

    private function collect(Box $box): void
    {
        array_push($this->marks, ...($box->notes->marks ?? []));
        foreach ($box->children as $child) {
            $this->collect($child);
        }
    }
}
