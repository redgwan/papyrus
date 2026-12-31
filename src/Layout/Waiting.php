<?php

declare(strict_types=1);

namespace Papyrus\Layout;

/**
 * A positioned box, or a part of one, that a later page has to take up. Horizontal places are
 * from the left of the page area.
 */
final class Waiting
{
    /** Set when the place depends on the end of the containing block: what was seen of the box */
    public ?float $staticX = null;

    /** From the top of the whole containing block */
    public float $staticY = 0.0;

    public bool $staticRtl = false;

    /** Set when a part is left of a box that has begun, or that did not fit */
    public ?BreakToken $token = null;

    /** Left edge and width of the border box, and width of the containing block */
    public float $x = 0.0;

    public float $width = 0.0;

    public float $containerWidth = 0.0;

    /** On the next page: the top of the box */
    public float $y = 0.0;

    /** For a box that stretches to the end of its containing block: how far above that end it stops */
    public ?float $bottom = null;

    /** Such a box stands on an earlier page already */
    public bool $isBegun = false;

    public function __construct(public readonly Box $box, public readonly ?object $key)
    {
    }
}
