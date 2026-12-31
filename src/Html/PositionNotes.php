<?php

declare(strict_types=1);

namespace Papyrus\Html;

use Papyrus\Budget;
use Papyrus\Diagnostics\Warnings;
use Papyrus\Layout\Box;
use Papyrus\Layout\BoxKind;
use Papyrus\Layout\BoxNotes;
use Papyrus\Limits;

/**
 * Marks what the positioning of a page has to look at, gathers the fixed boxes, and holds the
 * number of positioned boxes to its limit.
 */
final class PositionNotes
{
    private int $count = 0;

    /** @var list<Box> */
    private array $fixed = [];

    private function __construct(private readonly Warnings $warnings, private readonly Limits $limits)
    {
    }

    public static function mark(Box $root, Warnings $warnings, Limits $limits): void
    {
        $pass = new self($warnings, $limits);
        $pass->visit($root);
        $notes = $root->notes ??= new BoxNotes;
        $notes->positions = true;
        $notes->fixed = $pass->fixed;
    }

    /** @return bool Whether a positioned or shifted box stands in the line content of the box around */
    private function visit(Box $box, bool $isTransformed = false): bool
    {
        Budget::check();
        $placement = $box->style->placement;
        $found = false;
        $isTransformed = $isTransformed || $box->style->transform !== [];
        if (($placement?->position !== null || $box->style->transform !== []) && $box->kind !== BoxKind::Text) {
            // What knows a containing block again on the next page, where a cell is a copy.
            $box->notes ??= new BoxNotes;
        }
        foreach ($box->children as $i => $child) {
            if ($child->kind === BoxKind::Text) {
                continue;
            }
            if ($child->kind === BoxKind::Positioned) {
                $inner = $child->children[0];
                $isFixed = $inner->style->placement?->position === 'fixed';
                if (++$this->count > $this->limits->maxPositioned || ($isFixed && count($this->fixed) >= $this->limits->maxFixed)) {
                    $this->warnings->add('Left out positioned boxes: too many (Limits::$maxPositioned, $maxFixed)');
                    $child->children = [];

                    continue;
                }
                if ($isFixed && ! $isTransformed) {
                    $this->fixed[] = $child;
                }
            }
            $found = $this->visit($child, $isTransformed) || $found;
        }
        if ($placement?->position === 'relative' && str_starts_with($box->style->display, 'table-') && $box->style->display !== 'table-cell' && $box->style->display !== 'table-caption') {
            $this->shift($box, $placement);
        }
        $isShifted = $box->kind === BoxKind::Inline && $placement?->position === 'relative';
        $isRelative = ($box->kind === BoxKind::Image || $box->kind === BoxKind::Atomic) && $box->style->placement?->position === 'relative';
        if ($box->kind === BoxKind::Positioned) {
            return true;
        }
        if ($box->kind === BoxKind::Atomic) {
            return true;
        }
        if ($box->kind === BoxKind::Block) {
            if ($found && $box->hasInlineChildren()) {
                $notes = $box->notes ??= new BoxNotes;
                $notes->positions = true;
            }

            return false;
        }

        return $found || $isShifted || $isRelative;
    }

    /** Rows and row groups have no fragments of their own, so their cells are shifted. */
    private function shift(Box $part, \Papyrus\Style\Placement $placement): void
    {
        foreach ($part->children as $child) {
            if ($child->style->display === 'table-cell') {
                $notes = $child->notes ??= new BoxNotes;
                $notes->shifts[] = $placement;
            } else {
                $this->shift($child, $placement);
            }
        }
    }
}
