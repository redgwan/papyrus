<?php

declare(strict_types=1);

namespace Papyrus\Layout;

/** An inline element on a line that is being reordered, where it may end up in several places. */
final class VisualElement
{
    /** The piece that closes it, when it ends on this line */
    public ?InlinePiece $end = null;

    public bool $used = false;

    /** Places it is in, in visual order, and how many of them have been laid out */
    public int $parts = 0;

    public int $placed = 0;

    /** @param InlinePiece|null $start The piece that opens it, when it starts on this line */
    public function __construct(
        public readonly Box $box,
        public readonly float $shift,
        public readonly ?InlinePiece $start = null,
    ) {
    }

    /**
     * Margin and then border with padding on its left ($right false) or right side, as far
     * as that side is on this line.
     *
     * @return array{float, float}|null
     */
    public function side(bool $right): ?array
    {
        $starting = $right === ($this->box->style->direction === 'rtl');
        $piece = $starting ? $this->start : $this->end;
        if ($piece === null) {
            return null;
        }
        $margin = $starting ? $piece->before : $piece->after;

        return [$margin, $piece->width - $margin];
    }
}
