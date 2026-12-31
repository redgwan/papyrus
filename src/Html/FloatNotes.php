<?php

declare(strict_types=1);

namespace Papyrus\Html;

use Papyrus\Budget;
use Papyrus\Layout\Box;
use Papyrus\Layout\BoxKind;
use Papyrus\Layout\BoxNotes;

/**
 * Marks the boxes that hold floats, or boxes that clear them, so that layout takes the short way
 * everywhere else. A box that starts a formatting context keeps its floats to itself.
 */
final class FloatNotes
{
    public static function mark(Box $root): void
    {
        self::visit($root);
    }

    /** @return array{bool, bool} Whether floats, and boxes that clear them, stand in the context around the box */
    private static function visit(Box $box): array
    {
        Budget::check();
        $floats = $clears = false;
        foreach ($box->children as $child) {
            if ($child->kind === BoxKind::Text) {
                continue;
            }
            [$hasFloats, $hasClears] = self::visit($child);
            $floats = $floats || $hasFloats || $child->kind === BoxKind::Float;
            $clears = $clears || $hasClears;
        }
        if ($box->kind === BoxKind::Float) {
            return [true, false];
        }
        // What floats in them stays in them.
        if ($box->kind === BoxKind::Atomic || $box->kind === BoxKind::Positioned) {
            return [false, false];
        }
        if ($box->kind !== BoxKind::Block) {
            return [$floats, $clears];
        }
        $isContext = $box->startsContext();
        $clears = ($clears && ! $isContext) || $box->style->placement?->clear !== null;
        if ($floats || $clears) {
            $notes = $box->notes ??= new BoxNotes;
            $notes->floats = $floats;
            $notes->clears = $clears;
        }

        // A box that must not overlap floats may move below them like one that clears them.
        return [$floats && ! $isContext, $clears || $isContext];
    }
}
