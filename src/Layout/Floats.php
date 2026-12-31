<?php

declare(strict_types=1);

namespace Papyrus\Layout;

/** Finds the floats in inline content. */
final class Floats
{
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
