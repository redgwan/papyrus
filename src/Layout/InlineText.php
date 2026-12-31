<?php

declare(strict_types=1);

namespace Papyrus\Layout;

use Papyrus\Budget;

/** A block's inline content, ready to be broken into lines at any width. Breaking does not change it. */
final readonly class InlineText
{
    /** @var \WeakMap<Box, int> The floats, counted from 0 */
    public \WeakMap $floats;

    /**
     * @param  float  $width  Of the block, which percentages in the content refer to
     * @param  list<InlinePiece>  $pieces
     * @param  string  $marked  Their text with a mark wherever a line may wrap
     */
    public function __construct(public Box $block, public float $width, public array $pieces, public string $marked)
    {
        /** @var \WeakMap<Box, int> $floats */
        $floats = new \WeakMap;
        Budget::needItems(count($pieces));
        foreach ($pieces as $piece) {
            if ($piece->kind === InlinePieceKind::Float) {
                $floats[$piece->box] = count($floats);
            }
        }
        $this->floats = $floats;
    }
}
