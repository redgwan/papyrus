<?php

declare(strict_types=1);

namespace Papyrus\Layout;

use Papyrus\Text\Font;

/**
 * Content of one level on a line that is being reordered: text of one box and font, an image,
 * or nothing at all, which holds the place of an element without content.
 */
final class VisualRun
{
    /** For an item aligned with the top or bottom of the line, its key */
    public ?int $aligned = null;

    public string $text = '';

    /** Bytes of white space, which justification widens */
    public int $spaces = 0;

    public float $width = 0.0;

    /** @param list<VisualElement> $chain Inline elements around the content, outermost first */
    public function __construct(
        public readonly Box $box,
        public readonly array $chain,
        public readonly int $level,
        public readonly float $shift = 0.0,
        public readonly ?Font $font = null,
        public readonly ?InlinePiece $image = null,
    ) {
    }
}
