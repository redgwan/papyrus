<?php

declare(strict_types=1);

namespace Papyrus\Paint;

/**
 * The destinations and bookmarks of a page in tree order. Boxes composited on their own are
 * painted late, so each gets a list of its own in the place where it stands in the tree.
 *
 * @internal
 */
final class AnchorList
{
    /** @var list<Destination|Bookmark|AnchorList> */
    public array $items = [];

    /** @param list<Command> $into */
    public function appendTo(array &$into): void
    {
        foreach ($this->items as $item) {
            if ($item instanceof self) {
                $item->appendTo($into);
            } else {
                $into[] = $item;
            }
        }
    }
}
