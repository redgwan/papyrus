<?php

declare(strict_types=1);

namespace Papyrus\Paint;

use Papyrus\Layout\Box;
use Papyrus\Layout\BoxKind;
use Papyrus\Layout\Fragment;

/**
 * Inline boxes with an id or bookmark that get no area on any line, so their block has to
 * stand in for them: all of them when the block has no lines, and otherwise those a line
 * would have been for had anything visible followed the last forced break.
 */
final class LostAnchors
{
    /** @var \WeakMap<Box, array{list<Box>, list<Box>, bool}> All anchors of a block, the trailing ones, and whether it has text */
    private \WeakMap $anchors;

    public function __construct()
    {
        $this->anchors = new \WeakMap;
    }

    /**
     * @param  bool  $isExact  Leaves out those that a line on a later page will hold, for callers who
     *                         must not take them for printed
     * @return list<Box> To be placed at the top of this fragment
     */
    public function of(Fragment $fragment, bool $isExact = false): array
    {
        if (! $fragment->isFirst || ! $fragment->box->hasInlineChildren()) {
            return [];
        }
        [$all, $trailing, $hasText] = $this->anchors[$fragment->box] ??= $this->find($fragment->box);
        if ($isExact && $fragment->lines === [] && ! $fragment->isLast) {
            return $hasText ? $trailing : $all;
        }
        if ($fragment->lines === []) {
            // With only floats of the block on this page, its lines are still to come.
            return $fragment->isLast || $fragment->floats === [] ? $all : [];
        }
        // A split block's other areas are on later pages, so only the static answer will do.
        if (! $fragment->isLast || $all === []) {
            return $trailing;
        }
        /** @var \WeakMap<Box, true> $placed */
        $placed = new \WeakMap;
        foreach ($fragment->lines as $line) {
            foreach ($line->boxes as $area) {
                $placed[$area->box] = true;
            }
        }

        return array_values(array_filter($all, static fn (Box $box): bool => ! isset($placed[$box])));
    }

    /** @return array{list<Box>, list<Box>, bool} */
    private function find(Box $block): array
    {
        $all = [];
        $trailing = [];
        $broken = $hasText = false;
        $stack = array_reverse($block->children);
        while (($box = array_pop($stack)) !== null) {
            if ($box->kind === BoxKind::LineBreak) {
                $broken = true;
                $trailing = [];
            } elseif ($box->kind === BoxKind::Image || ($box->kind === BoxKind::Text && trim($box->text) !== '')) {
                $broken = false;
                $hasText = true;
                $trailing = [];
            }
            if ($box->kind !== BoxKind::Image && ($box->id !== null || $box->bookmarkLevel !== null || ($box->notes->marks ?? []) !== [])) {
                $all[] = $box;
                if ($broken) {
                    $trailing[] = $box;
                }
            }
            // A float has a fragment of its own.
            for ($i = $box->kind === BoxKind::Float ? -1 : count($box->children) - 1; $i >= 0; $i--) {
                $stack[] = $box->children[$i];
            }
        }

        return [$all, $trailing, $hasText];
    }
}
