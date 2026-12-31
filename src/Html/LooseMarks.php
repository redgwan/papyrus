<?php

declare(strict_types=1);

namespace Papyrus\Html;

use Papyrus\Budget;
use Papyrus\Layout\Box;
use Papyrus\Layout\BoxKind;
use Papyrus\Layout\BoxNotes;
use Papyrus\Layout\Floats;

/**
 * Takes out the blocks that are only there for marks. Beside a forced break such a block would
 * make an empty page. Its marks go to the next block, wherever that is, or to the end of the
 * document.
 */
final class LooseMarks
{
    /** @var list<array{'string', string, string}|array{'running', string, Box}|array{'id', string, string}|array{'page', int, array{int|null, int|null, int|null, string|null}}> */
    private array $marks = [];

    public static function place(Box $root): void
    {
        $pass = new self;
        $pass->walk($root);
        if ($pass->marks !== []) {
            // Not on the last block, which may get no place on a page.
            $notes = $root->notes ??= new BoxNotes;
            $notes->endMarks = $pass->marks;
        }
    }

    /** Columns, and row groups without rows, get no place on a page: they cannot hold marks. */
    public static function placeless(Box $box): bool
    {
        return match ($box->style->display) {
            'table-column', 'table-column-group' => true,
            'table-row-group', 'table-header-group', 'table-footer-group' => $box->children === [],
            default => false,
        };
    }

    private function walk(Box $box): void
    {
        if ($box->children === [] || $box->children[0]->kind !== BoxKind::Block) {
            // The only blocks in inline content are floats.
            foreach (Floats::in($box) as $float) {
                $this->walk($float);
            }

            return;
        }
        $kept = [];
        foreach ($box->children as $child) {
            Budget::check();
            if ($child->notes?->loose) {
                $this->collect($child);

                continue;
            }
            if ($this->marks !== [] && ! self::placeless($child)) {
                $notes = $child->notes ??= new BoxNotes;
                Budget::needItems(count($this->marks));
                $notes->marks = [...$this->marks, ...$notes->marks];
                $this->marks = [];
            }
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
