<?php

declare(strict_types=1);

namespace Papyrus\Layout;

use Papyrus\Text\Font;

/** One step of a block's inline content, in logical order. */
final class InlinePiece
{
    /** Embedding level of the bidirectional algorithm; null where all runs left to right */
    public ?int $level = null;

    /** Level of the paragraph, where $level is set */
    public int $base = 0;

    /** While measuring: the width depends on the block's, so it may shrink to nothing. */
    public bool $flexible = false;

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

    public function wraps(): bool
    {
        return self::allowsWrap($this->box);
    }

    public static function allowsWrap(Box $box): bool
    {
        return ! in_array($box->style->whiteSpace, ['nowrap', 'pre'], true);
    }
}
