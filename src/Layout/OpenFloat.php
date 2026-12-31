<?php

declare(strict_types=1);

namespace Papyrus\Layout;

use Papyrus\Style\ComputedStyle;
use Papyrus\Style\Side;

/** A float and the room it may take across. In a break token it is still to be placed, or to go on. */
final readonly class OpenFloat
{
    /**
     * @param  float  $left  Edges of its container, in the context's coordinates. FloatPaths finds them anew for a page of another width
     * @param  BreakToken|null  $token  Null when it has not begun
     * @param  list<ComputedStyle>  $effects  Styles of ancestors that are drawn as one with it, outermost first
     */
    public function __construct(
        public Box $box,
        public float $left,
        public float $right,
        public ?BreakToken $token = null,
        public array $effects = [],
    ) {
    }

    public function side(): Side
    {
        return $this->box->style->placement->float ?? Side::Left;
    }

    public function goingOn(BreakToken $token): self
    {
        return new self($this->box, $this->left, $this->right, $token, $this->effects);
    }

    public function between(float $left, float $right): self
    {
        return new self($this->box, $left, $right, $this->token, $this->effects);
    }

    public function in(ComputedStyle $style): self
    {
        return new self($this->box, $this->left, $this->right, $this->token, [$style, ...$this->effects]);
    }
}
