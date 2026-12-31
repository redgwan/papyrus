<?php

declare(strict_types=1);

namespace Papyrus\Layout;

use Papyrus\Budget;
use Papyrus\Style\Side;

/**
 * Breaks inline content one line at a time, each in the room it is given. At one width the lines
 * are those of LineBuilder::lines().
 */
final class LineSteps
{
    /** Absorbs rounding, so content that fits exactly stays on its line. */
    private const float EPSILON = 0.01;

    /** The next line has no room here: it must move down */
    public bool $isBlocked = false;

    /** A float took room that the line had been given already: ask again with what is left */
    public bool $isStale = false;

    private readonly WordSplitter $splitter;

    private readonly LineComposer $composer;

    /** @var \Generator<int, InlineWord> */
    private \Generator $words;

    /** @var list<InlineWord> Words taken from the generator but not yet from here */
    private array $ahead = [];

    /** Whether the generator's current word has been taken from it */
    private bool $isPulled = false;

    /** @var \Generator<int, InlineWord, float|null, void>|null What follows of a word that is broken inside */
    private ?\Generator $rest = null;

    /** The atoms of that word placed so far */
    private int $atoms = 0;

    /** Floats already placed */
    private int $floats = 0;

    private bool $isStart = true;

    public function __construct(private readonly InlineText $text, private readonly TextMeasurer $measurer, ?InlinePosition $from = null)
    {
        $this->splitter = new WordSplitter($measurer);
        $this->composer = new LineComposer($measurer, $text->block->style, $text->width);
        $this->seek($from ?? new InlinePosition);
    }

    public function seek(InlinePosition $from): void
    {
        $this->measurer->goOnAfter($from->indicLetter);
        $this->words = $this->splitter->wordsFrom($this->text->pieces, $this->text->marked, $this->text->block, $from);
        $this->ahead = [];
        $this->isPulled = false;
        $this->rest = null;
        $this->atoms = $from->atoms;
        $this->floats = $from->floats;
        $this->isStart = $from->isStart;
        $this->isBlocked = $this->isStale = false;
        $boxes = $from->boxes;
        if ($from->atoms > 0) {
            // The edges on earlier lines have opened and closed boxes since the word began.
            $skipped = [];
            $word = $this->word();
            if ($word !== null) {
                $this->splitter->breakWord($word, 0.0, 0.0, $from->atoms, $skipped)->current();
            }
            $boxes = $boxes === [] ? [$this->text->block] : $boxes;
            foreach ($skipped as $piece) {
                if ($piece->kind === InlinePieceKind::Open) {
                    $boxes[] = $piece->box;
                } else {
                    array_pop($boxes);
                }
            }
        }
        $this->composer->goOnIn($boxes);
    }

    /** Where the next line starts, or null when nothing is left. */
    public function position(): ?InlinePosition
    {
        return $this->word()?->start?->with($this->atoms, $this->floats, $this->isStart);
    }

    /** The position after everything, floats included. */
    public function end(): InlinePosition
    {
        return new InlinePosition(count($this->text->pieces), floats: PHP_INT_MAX, isStart: false);
    }

    /** What the line break before this position clears, if there is one. */
    public function clearAt(InlinePosition $position): ?Side
    {
        $before = $position->offset === 0 && $position->atoms === 0 ? $this->text->pieces[$position->piece - 1] ?? null : null;

        return $before?->kind === InlinePieceKind::Break ? $before->box->style->placement?->clear : null;
    }

    /** Whether the line returned last is the end of the block, floats aside. */
    public function isDone(): bool
    {
        for ($i = 0; ($word = $this->word($i)) !== null; $i++) {
            if ($word->hasContent || $word->forced || $this->atoms > 0) {
                return false;
            }
        }

        return true;
    }

    /**
     * The next lines in the whole width, floats aside.
     *
     * @return list<Line>
     */
    public function lines(int $most = PHP_INT_MAX): array
    {
        $room = new LineRoom($this->text->width);
        $lines = [];
        while (count($lines) < $most && ($line = $this->next($room)) !== null) {
            $lines[] = $line;
        }

        return $lines;
    }

    /**
     * The next line; null at the end, and when $isBlocked or $isStale says why there is none.
     * The words are lost then, so seek() has to come next.
     */
    public function next(LineRoom $room): ?Line
    {
        $this->isBlocked = $this->isStale = false;
        $style = $this->text->block->style;
        $indent = $this->isStart ? $style->textIndent->resolve($this->text->width) : 0.0;
        $words = [];
        $used = $indent;
        $trailing = 0.0;
        $hasContent = false;
        $hasFloats = count($this->text->floats) > $this->floats;
        $finish = function (bool $wrapped, bool $justify) use (&$words, $indent, $room): Line {
            $this->isStart = false;

            return $this->composer->compose($words, $indent, $wrapped, $justify, $room);
        };

        while (($word = $this->word()) !== null) {
            Budget::check();
            if ($this->atoms === 0) {
                if ($hasFloats && ! $this->pass($word, $room, $used, $trailing, $hasContent) && $hasContent) {
                    return $finish(true, true);
                }
                $fit = $word->fit();
                $kerning = $words === [] || ($word->pieces[0]->level ?? 0) === 0
                    ? 0.0
                    : LineBuilder::kerning($this->measurer, $words[count($words) - 1], $word);
                $isLong = $used + $kerning + $fit > $room->width + self::EPSILON;
                if ($hasContent && $fit > 0 && $isLong) {
                    return $finish(true, true);
                }
                $used += $kerning;
                $isLong = ! $hasContent && $used + $fit > $room->width + self::EPSILON;
                if (! $isLong || ! LineBuilder::mayBreak($word)) {
                    if ($isLong && $fit > 0 && $room->isNarrow()) {
                        $this->isBlocked = true;

                        return null;
                    }
                    if ($hasFloats && $isLong) {
                        $this->pass($word, $room, $used, $trailing, $hasContent, true);
                    }
                    $this->take();
                    $words[] = $word;
                    $used += $word->width;
                    $trailing = $word->hasContent ? $word->trailing : $trailing;
                    $hasContent = $hasContent || $word->hasContent;
                    if ($word->forced) {
                        return $finish(false, false);
                    }

                    continue;
                }
            }

            $limit = $room->width - $used;
            if ($this->rest === null) {
                $this->rest = $this->splitter->breakWord($word, $limit, $room->width, $this->atoms);
                $part = $this->rest->current();
            } else {
                $part = $this->rest->send($limit);
            }
            /** @var InlineWord $part */
            if ($room->isNarrow() && $part->fit() > $limit + self::EPSILON) {
                $this->isBlocked = true;

                return null;
            }
            if ($hasFloats) {
                $width = $room->width;
                $this->pass($part, $room, $used, $trailing, $hasContent, true);
                if ($room->width !== $width) {
                    $this->isStale = true;

                    return null;
                }
            }
            $words[] = $part;
            $used += $part->width;
            $trailing = $part->trailing;
            $hasContent = $hasContent || $part->hasContent;
            $this->atoms = (int) $this->rest->key();
            if ($this->atoms !== -1) {
                return $finish(true, true);
            }
            $this->take();
            if ($part->forced) {
                return $finish(false, false);
            }
        }

        return $hasContent ? $finish(false, false) : null;
    }

    /**
     * Hands over the floats in a word that is about to join the line.
     *
     * @param  bool  $stays  The word stays on this line even if it is too long
     * @return bool false when the text before one of them ends beyond the line
     */
    private function pass(InlineWord $word, LineRoom $room, float $used, float $trailing, bool $hasContent, bool $stays = false): bool
    {
        foreach ($word->pieces as $piece) {
            if ($piece->kind !== InlinePieceKind::Float) {
                $used += $piece->width;
                $trailing = match ($piece->kind) {
                    InlinePieceKind::Space => $trailing + $piece->width,
                    InlinePieceKind::Text, InlinePieceKind::Image => 0.0,
                    default => $trailing,
                };
                $hasContent = $hasContent || $piece->width !== 0.0;

                continue;
            }
            $number = $this->text->floats[$piece->box];
            if ($number < $this->floats) {
                continue;
            }
            if (! $stays && $hasContent && $used - $trailing > $room->width + self::EPSILON) {
                return false;
            }
            Budget::check();
            $this->floats = $number + 1;
            $room->float($piece->box, $used - $trailing, $hasContent);
        }

        return true;
    }

    private function word(int $i = 0): ?InlineWord
    {
        while (! isset($this->ahead[$i])) {
            if ($this->isPulled) {
                $this->words->next();
            }
            $this->isPulled = true;
            if (! $this->words->valid()) {
                return null;
            }
            $this->ahead[] = $this->words->current();
        }

        return $this->ahead[$i];
    }

    /** The word is on the line now. */
    private function take(): void
    {
        array_shift($this->ahead);
        $this->atoms = 0;
        $this->rest = null;
    }
}
