<?php

declare(strict_types=1);

namespace Papyrus\Layout;

use Papyrus\Style\Length;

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
        foreach ($pieces as $piece) {
            if ($piece->kind === InlinePieceKind::Float) {
                $floats[$piece->box] = count($floats);
            }
        }
        $this->floats = $floats;
    }

    /** The same for another width of the block, which saves looking for line breaks again; null when something in it depends on the width. */
    public function at(float $width): ?self
    {
        $isFluid = static fn (?Length $length): bool => $length !== null && $length->percent !== 0.0;
        foreach ($this->pieces as $piece) {
            $style = $piece->box->style;
            if ($piece->kind === InlinePieceKind::Image || (($piece->kind === InlinePieceKind::Open || $piece->kind === InlinePieceKind::Close)
                && ($isFluid($style->marginLeft) || $isFluid($style->marginRight) || $isFluid($style->paddingLeft) || $isFluid($style->paddingRight)))) {
                return null;
            }
        }

        return new self($this->block, $width, $this->pieces, $this->marked);
    }
}
