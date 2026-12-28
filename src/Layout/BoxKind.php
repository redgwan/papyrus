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

    public function isInlineLevel(): bool
    {
        return $this !== self::Block;
    }
}
