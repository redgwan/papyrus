<?php

declare(strict_types=1);

namespace Papyrus\Layout;

/**
 * Places the lines of one block that has floats in it or beside it. Each line is broken for the
 * room at its height, and the floats in the text get their places on the way.
 */
final class LinesBesideFloats
{
    private const float EPSILON = 0.01;

    /** How often a line that turns out higher than expected is broken again before it takes the narrowest room */
    private const int MAX_TRIES = 3;

    private readonly LineSteps $steps;

    private readonly FloatContext $context;

    private readonly bool $isAlone;

    /** Where breaking goes on when a line did not get a place */
    private InlinePosition $position;

    /** What the line broken last had */
    private FloatRoom $room;

    /** @param FloatSpace $space Where the block's border box is */
    public function __construct(
        private readonly InlineLayout $inline,
        private readonly FloatPlacement $floats,
        private readonly Fragment $fragment,
        private readonly Constraints $constraints,
        private readonly FloatSpace $space,
        private readonly float $contentLeft,
        private readonly ?BreakToken $token,
    ) {
        $this->context = $space->context;
        $this->isAlone = $constraints->atPageTop && $this->context->isEmpty();
        $position = $token?->resume?->position;
        $this->steps = $inline->steps($inline->text($fragment->box, $constraints->width), $position);
        if ($position === null && $token !== null && $token->child > 0) {
            // The pages before had no floats, so they counted lines.
            $this->steps->lines($token->child);
        }
        $this->position = $this->steps->position() ?? new InlinePosition;
    }

    /** @return float The y at which the lines on this page end */
    public function place(float $top): float
    {
        $fragment = $this->fragment;
        $style = $fragment->box->style;
        $available = $this->constraints->available;
        $isFirstPart = $this->token === null || $this->position->isStart;
        /** @var list<array{InlinePosition, int, int}> $starts of each line, with the floats placed and open before it */
        $starts = [];
        $y = $top;
        $isWhole = true;
        $before = [count($fragment->floats), count($this->context->open)];
        while (($start = $this->steps->position()) !== null) {
            $clear = $this->steps->clearAt($start);
            if ($clear !== null) {
                $y = max($y, $this->context->clear($clear) - $this->space->y);
            }
            $starts[] = [$start, count($fragment->floats), count($this->context->open)];
            $this->position = $start;
            $line = $this->line($y, $fragment->lines === []);
            if ($line === null && $y !== INF) {
                // Only floats were left.
                array_pop($starts);
                break;
            }
            $needed = $line->height ?? 0.0;
            if ($this->steps->isDone()) {
                $reserve = $this->constraints->reserve;
                // If not even the last line alone leaves enough room, the edges are split instead.
                $needed += $this->constraints->atPageTop && $top + $needed + $reserve > $available ? 0.0 : $reserve;
            }
            if ($line === null || $y + $needed > $available + self::EPSILON) {
                if ($line === null || $fragment->lines !== [] || ! $this->isAlone || count($fragment->floats) > $starts[count($starts) - 1][1]) {
                    $isWhole = false;
                    break;
                }
                // One line has to stand on this page, whatever its height.
            }
            $line->y = $y - $top;
            $fragment->lines[] = $line;
            $y += $line->height;
            foreach ($this->room->below as $float) {
                FloatRoom::place($this->floats, $this->space, $float, $this->space->y + $y, false, $fragment);
            }
        }
        // A drop cap and the lines beside it stay on one page.
        if (! $this->constraints->atPageTop && ! $this->context->isTop($this->space->y) && $this->partsDropCap($y, $isWhole, ...$before)) {
            $fragment->defer();

            return $top;
        }
        if ($isWhole) {
            return $this->clearEnd($y);
        }

        $count = count($fragment->lines);
        $wanted = $count;
        // Counted at the full width. Lines given back may come out longer than beside a float here,
        // and then there is a line less, which is better than to give back ever more.
        $this->steps->seek($starts[$count][0]);
        $left = count($this->steps->lines($style->widows));
        if ($left < $style->widows) {
            $wanted = max(0, $count - $style->widows + $left);
        }
        if ($isFirstPart && ($wanted < min($style->orphans, $count + $left) || $style->breakInside === 'avoid')) {
            $wanted = 0;
        }
        if ($wanted === 0) {
            $isStuck = $count === 0 && $fragment->floats === [];
            $mayMove = ($count > 0 || $style->breakInside === 'avoid') && ! $this->context->isTop($this->space->y);
            if (! $this->isAlone && ($isStuck || $mayMove)) {
                $fragment->defer();

                return $top;
            }
            // Orphans, widows and "avoid" give way when a whole page is not enough.
            $wanted = $count;
        }
        if ($wanted === $count && ($count === 0 || count($fragment->floats) > $starts[$count][1])) {
            // The floats before a line leave it no room, so they stand here without it.
            $starts[$count] = [$this->position, count($fragment->floats), count($this->context->open)];
        }
        [$position, $floats, $open] = $starts[$wanted];
        $fragment->lines = array_slice($fragment->lines, 0, $wanted);
        $fragment->floats = array_slice($fragment->floats, 0, $floats);
        $this->context->open = array_slice($this->context->open, 0, $open);
        $fragment->breakToken = new BreakToken(0, resume: new Resume($position));
        $last = $fragment->lines[$wanted - 1] ?? null;

        return $last === null ? $top : $top + $last->y + $last->height;
    }

    /**
     * Whether the page ends between a drop cap of this block and lines beside it: the cap has no
     * place here, or the next line would still stand beside it.
     *
     * @param  int  $placed  Floats of the fragment that are not this block's own
     * @param  int  $open  Likewise, of those that wait for a place
     */
    private function partsDropCap(float $y, bool $isWhole, int $placed, int $open): bool
    {
        for ($i = $open, $count = count($this->context->open); $i < $count; $i++) {
            if ($this->context->open[$i]->box->notes->isDropCap ?? false) {
                return true;
            }
        }
        if ($isWhole) {
            return false;
        }
        for ($i = $placed, $count = count($this->fragment->floats); $i < $count; $i++) {
            $float = $this->fragment->floats[$i];
            if (($float->box->notes->isDropCap ?? false) && $float->y + $float->height > $y + self::EPSILON) {
                return true;
            }
        }

        return false;
    }

    /** A line break at the very end may clear floats too. */
    private function clearEnd(float $y): float
    {
        $end = $this->steps->end();
        $clear = $this->steps->clearAt($end);
        $bottom = $clear === null ? -INF : $this->context->clear($clear) - $this->space->y;
        if ($bottom === INF) {
            $this->fragment->breakToken = new BreakToken(0, resume: new Resume($end));

            return $y;
        }

        return max($y, min($bottom, $this->constraints->available - $this->constraints->reserve));
    }

    /**
     * The next line, broken for the room there is.
     *
     * @param  float  $y  Its top; changed when it has to go further down, to INF when it has no place on this page
     */
    private function line(float &$y, bool $isFirst): ?Line
    {
        $strut = $this->inline->strutHeight($this->fragment->box->style);
        $height = $strut;
        $tries = 0;
        while ($y < INF) {
            $this->room = $room = new FloatRoom($this->floats, $this->space, $this->contentLeft, $this->space->y + $y, $height, $this->constraints->width, $this->fragment, $this->isAlone && $isFirst);
            $line = $this->steps->next($room);
            // Floats that have a place keep it.
            $from = $this->position;
            $this->position = $from->with($from->atoms, $from->floats + $room->placed, $from->isStart);
            if ($this->steps->isBlocked) {
                $y = $room->band->next - $this->space->y;
                $height = $strut;
                $tries = 0;
            } elseif (! $this->steps->isStale) {
                if ($line === null || $line->height <= $height || ! $this->isNarrower($room, $y, $line->height)) {
                    return $line;
                }
                $height = ++$tries < self::MAX_TRIES ? $line->height : INF;
            }
            $this->steps->seek($this->position);
        }

        return null;
    }

    /** Whether a line of this height would touch a float. */
    private function isNarrower(FloatRoom $room, float $y, float $height): bool
    {
        $left = $this->space->x + $this->contentLeft;
        $band = $this->context->area->band($this->space->y + $y, $height, $left, $left + $this->constraints->width);

        return $band->left > $room->band->left + self::EPSILON || $band->right < $room->band->right - self::EPSILON;
    }
}
