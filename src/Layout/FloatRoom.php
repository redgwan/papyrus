<?php

declare(strict_types=1);

namespace Papyrus\Layout;

/** The room for one line beside floats. Floats in its text take their places here. */
final class FloatRoom extends LineRoom
{
    /** How many floats have got a place, or go to the next page */
    public int $placed = 0;

    /** @var list<OpenFloat> Those that must go below the line, and all after them */
    public array $below = [];

    public Band $band;

    /**
     * @param  FloatSpace  $space  Where the block's border box is
     * @param  float  $contentLeft  Left edge of the block's content in it
     * @param  float  $y  Top of the line in the context
     * @param  float  $height  Over which the line must not touch a float
     * @param  float  $blockWidth  Width of the block's content
     * @param  Fragment  $fragment  Receives the floats
     * @param  bool  $isAlone  Nothing precedes the line on this page
     */
    public function __construct(
        private readonly FloatPlacement $floats,
        private readonly FloatSpace $space,
        private readonly float $contentLeft,
        private readonly float $y,
        private readonly float $height,
        private readonly float $blockWidth,
        private readonly Fragment $fragment,
        private readonly bool $isAlone,
    ) {
        parent::__construct($blockWidth);
        $this->measure();
    }

    private function measure(): void
    {
        $this->band = $this->space->context->area->band($this->y, $this->height, $this->space->x + $this->contentLeft, $this->space->x + $this->contentLeft + $this->blockWidth);
        $this->left = $this->band->left - $this->space->x - $this->contentLeft;
        $this->width = $this->band->width();
    }

    public function isNarrow(): bool
    {
        return $this->band->isNarrow;
    }

    public function float(Box $float, float $taken, bool $hasContent): void
    {
        $open = new OpenFloat($float->children[0], $this->space->x + $this->contentLeft, $this->space->x + $this->contentLeft + $this->blockWidth);
        if ($this->below !== [] || ($hasContent && ! $this->fits($open, $taken))) {
            $this->below[] = $open;

            return;
        }
        $this->placed++;
        self::place($this->floats, $this->space, $open, $this->y, $this->isAlone && ! $hasContent, $this->fragment);
        $this->measure();
    }

    /** Puts a float into the fragment of the block that holds it. */
    public static function place(FloatPlacement $floats, FloatSpace $space, OpenFloat $float, float $y, bool $isAlone, Fragment $fragment): void
    {
        $placed = $floats->place($space->context, $float, $y, $isAlone);
        if ($placed !== null) {
            $placed->x -= $space->x;
            $placed->y -= $space->y;
            $fragment->floats[] = $placed;
        }
    }

    /** Whether there is room beside the text that is on the line already. */
    private function fits(OpenFloat $float, float $taken): bool
    {
        $context = $this->space->context;
        $clear = $float->box->style->placement?->clear;
        if ($context->isWaiting) {
            return true;
        }
        if ($clear !== null && $context->clear($clear) > $this->y) {
            return false;
        }
        $outer = $this->floats->outerWidth($float->box, $this->blockWidth);
        $band = $context->area->find($this->y, $outer, $float->left, $float->right);

        return $band->y <= $this->y && $taken + $outer <= $band->right - $band->left + 0.01;
    }
}
