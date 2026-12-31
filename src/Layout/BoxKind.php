<?php

declare(strict_types=1);

namespace Papyrus\Layout;

enum BoxKind
{
    /** Block-level; its children are all block-level or all inline-level */
    case Block;
    case Inline;
    case Text;
    case Image;
    case LineBreak;
    /** Holds a float as its only child, at the place in the text where it stands */
    case Float;
    /** Holds an inline-block or inline-table as its only child, which takes part in a line as one item */
    case Atomic;
    /** Holds an absolute or fixed box as its only child, at the place where it would have stood */
    case Positioned;

    public function isInlineLevel(): bool
    {
        return $this !== self::Block;
    }
}
