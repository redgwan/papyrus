<?php

declare(strict_types=1);

namespace Papyrus\Html;

/**
 * One instance of a counter, and those it hides. Never changed, so a counter's earlier
 * state costs nothing to keep.
 *
 * @internal
 */
final readonly class CounterNode
{
    /** @param int $level Depth of the element that created the instance */
    public function __construct(public int $value, public int $level, public ?CounterNode $outer)
    {
    }
}
