<?php

declare(strict_types=1);

namespace Papyrus\Layout;

use Papyrus\Style\ComputedStyle;
use Papyrus\Style\Side;

/**
 * One block formatting context on one page: its floats, and those that go on to the next page.
 * It is never kept for another page.
 */
final class FloatContext
{
    public readonly FloatArea $area;

    /**
     * Floats still to be placed or continued, in the order of the document. When a box is taken
     * back, those met in it are cut off the end. The area needs no such undoing, as the page ends
     * then for this context.
     *
     * @var list<OpenFloat>
     */
    public array $open = [];

    /** A float has moved to the next page, so all after it do: their order stays (CSS Fragmentation 3, 5.1) */
    public bool $isWaiting = false;

    /** Floats from the page before stand at the top of this one */
    public bool $isResumed = false;

    private ?Side $moved = null;

    /** Where the lowest float ends, without a margin below it */
    private float $bottom = 0.0;

    /**
     * @param  float  $limit  Where the page ends
     * @param  float  $reserve  Height that the context's bottom edges need above that
     * @param  bool  $isAtPageTop  Nothing precedes the context on this page
     */
    public function __construct(public readonly float $limit, public readonly float $reserve, public readonly bool $isAtPageTop)
    {
        $this->area = new FloatArea;
    }

    /** Whether no float stands on this page yet. */
    public function isEmpty(): bool
    {
        return $this->area->top === -INF;
    }

    /** Whether a box here has only floats beside it, so that the next page has no more room for it. */
    public function isTop(float $y): bool
    {
        return $this->isAtPageTop && $y <= 0.01;
    }

    /** Whether a float stands beside or below this height. */
    public function reaches(float $y): bool
    {
        return $this->area->bottom(Side::Both) > $y + 0.01;
    }

    /** The y below which a box with this value of clear must stay; INF when that is on a later page. */
    public function clear(Side $clear): float
    {
        return $this->moved !== null && ($this->moved === Side::Both || $clear->holds($this->moved)) ? INF : $this->area->bottom($clear);
    }

    public function move(OpenFloat $float): void
    {
        $side = $float->side();
        $this->moved = $this->moved === null || $this->moved === $side ? $side : Side::Both;
        $this->isWaiting = true;
        $this->open[] = $float;
    }

    /** @param float $bottom Where the float ends, without a margin below it */
    public function reach(float $bottom): void
    {
        $this->bottom = max($this->bottom, $bottom);
    }

    /** The end of the context's content, which includes its floats (CSS 2.2, 10.6.7). The page may cut a margin. */
    public function end(float $flow): float
    {
        return max($flow, $this->bottom, min($this->area->bottom(Side::Both), $this->limit - $this->reserve));
    }

    /** A float leaves its ancestors behind when it moves on, but not their effects. */
    public function keepEffects(int $from, ComputedStyle $style): void
    {
        if ($style->opacity < 1 || $style->blendMode !== 'normal' || $style->transform !== []) {
            $open = array_map(static fn (OpenFloat $float): OpenFloat => $float->in($style), array_slice($this->open, $from));
            array_splice($this->open, $from, null, $open);
        }
    }
}
