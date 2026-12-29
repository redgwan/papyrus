<?php

declare(strict_types=1);

namespace Papyrus\Layout;

use Papyrus\Text\Font;

/** One step of a block's inline content, in logical order. */
final class InlinePiece
{
    /** While measuring: the width depends on the block's, so it may shrink to nothing. */
    public bool $flexible = false;

    /** Embedding level of the bidirectional algorithm, and that of the paragraph. See BidiPieces. */
    public int $level = 0;

    public int $base = 0;

    /** Arabic letters join on into the neighbouring element, before or after this text. */
    public bool $joinsBefore = false;

    public bool $joinsAfter = false;

    /**
     * @param  float  $width  Total advance, margins included
     * @param  float  $before  Left margin of an opening edge or image
     * @param  float  $after  Right margin of a closing edge or image
     * @param  float  $height  Border-box height of an image
     */
    public function __construct(
        public readonly InlinePieceKind $kind,
        public readonly Box $box,
        public string $text = '',
        public float $width = 0.0,
        public ?Font $font = null,
        public readonly float $before = 0.0,
        public readonly float $after = 0.0,
        public readonly float $height = 0.0,
        public readonly float $marginTop = 0.0,
        public readonly float $marginBottom = 0.0,
    ) {
    }

    public function inheritDirection(self $from): void
    {
        $this->level = $from->level;
        $this->base = $from->base;
    }

    public function wraps(): bool
    {
        return self::allowsWrap($this->box);
    }

    public static function allowsWrap(Box $box): bool
    {
        return ! in_array($box->style->whiteSpace, ['nowrap', 'pre'], true);
    }
}
