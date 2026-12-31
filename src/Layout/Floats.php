<?php

declare(strict_types=1);

namespace Papyrus\Layout;

/** Finds the floats in inline content. */
final class Floats
{
    /**
     * The blocks that stand in inline content: floats, inline-blocks and positioned boxes.
     *
     * @return \Generator<int, Box>
     */
    public static function blocksIn(Box $box): \Generator
    {
        $stack = array_reverse($box->children);
        while (($child = array_pop($stack)) !== null) {
            if ($child->kind === BoxKind::Inline) {
                array_push($stack, ...array_reverse($child->children));
            } elseif ($child->kind === BoxKind::Float || $child->kind === BoxKind::Atomic || $child->kind === BoxKind::Positioned) {
                foreach ($child->children as $block) {
                    yield $block;
                }
            }
        }
    }

    /** @return \Generator<int, Box> The floated boxes of a paragraph, in the order of the document */
    public static function in(Box $box): \Generator
    {
        $number = 0;
        foreach ($box->children as $child) {
            if ($child->kind === BoxKind::Float) {
                yield $number++ => $child->children[0];
            } elseif ($child->kind === BoxKind::Inline && $child->children !== []) {
                foreach (self::in($child) as $float) {
                    yield $number++ => $float;
                }
            }
        }
    }
}
