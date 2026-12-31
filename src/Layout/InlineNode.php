<?php

declare(strict_types=1);

namespace Papyrus\Layout;

/**
 * An inline box on a line that is put into visual order, with its place in the tree.
 *
 * @internal
 */
final class InlineNode
{
    public readonly int $depth;

    /** Whether the box starts and ends on the current line */
    public bool $starts = true;

    public bool $ends = false;

    /** Items of the current line that stand directly or indirectly in the box */
    public int $items = 0;

    /** The last of them in visual order */
    public int $last = -1;

    /** @var array{float, float} Width and margin of the edge where the box starts, and where it ends */
    public array $start = [0.0, 0.0];

    /** @var array{float, float} */
    public array $end = [0.0, 0.0];

    public function __construct(public readonly Box $box, public readonly float $shift, public readonly ?self $parent)
    {
        $this->depth = $parent === null ? 0 : $parent->depth + 1;
    }
}
