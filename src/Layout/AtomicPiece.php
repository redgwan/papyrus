<?php

declare(strict_types=1);

namespace Papyrus\Layout;

/** An inline-block on its way into a line, which treats it like a picture. */
final class AtomicPiece extends InlinePiece
{
    /** While measuring: the narrowest the piece can be */
    public float $least = 0.0;

    /** Laid out already; null while measuring */
    public ?Fragment $fragment = null;

    /** How far the border box reaches below the baseline; null when its bottom margin edge stands on it */
    public ?float $drop = null;
}
