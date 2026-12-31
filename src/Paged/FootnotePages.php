<?php

declare(strict_types=1);

namespace Papyrus\Paged;

use Papyrus\Budget;
use Papyrus\Diagnostics\Warnings;
use Papyrus\Layout\BlockLayout;
use Papyrus\Layout\Box;
use Papyrus\Layout\BoxSizes;
use Papyrus\Layout\BreakToken;
use Papyrus\Layout\Constraints;
use Papyrus\Layout\Footnote;
use Papyrus\Layout\Fragment;
use Papyrus\Layout\TableLayout;
use Papyrus\Layout\TableModels;

/**
 * Fills pages with text and the footnotes called in it. The layout of the text does not know about
 * notes: it is given less height until those called on the page fit under it. See
 * docs/adr/0025-footnotes.md for the rules, and for what is given up when they cannot all be kept.
 */
final class FootnotePages
{
    private const float EPSILON = 0.01;

    /** How much less than a line needs moves it on */
    private const float STEP = 0.05;

    /** Layouts of one page, and those of them before the interval is halved */
    private const int MAX_LAYOUTS = 8;

    private const int MAX_AIMED = 3;

    private readonly FootnoteCalls $calls;

    /** @var \WeakMap<PageStyle, FootnoteArea> */
    private readonly \WeakMap $areas;

    private FootnoteArea $area;

    private float $height = 0.0;

    /** Where the text goes on */
    private ?BreakToken $token = null;

    private bool $isTextDone = false;

    /** @var list<array{Footnote, BreakToken|null}> Notes called on earlier pages that are not done, from $first on */
    private array $open = [];

    /** The first of them; those before it are done and stay until the list is empty, so that no page copies it */
    private int $first = 0;

    /** @var array<int, true> by index: notes whose call has been printed */
    private array $begun = [];

    /** @var array<int, float> by index: heights of whole notes, margins included */
    private array $whole = [];

    /** The room in which the text could not go on beside notes from earlier pages */
    private float $refused = -INF;

    /** @param \WeakMap<Box, array{float, int}> $solid Kept from page to page for BlockLayout */
    public function __construct(
        private readonly Box $root,
        private readonly float $width,
        PageStyles $styles,
        private readonly LineCache $lines,
        private readonly \WeakMap $solid,
        private readonly TableModels $tables,
        private readonly Warnings $warnings,
    ) {
        $this->calls = new FootnoteCalls;
        $this->areas = FootnoteArea::all($styles, new Warnings);
        $this->area = $this->areas[$styles->page(1)];
    }

    public function isDone(): bool
    {
        return $this->isTextDone && ! $this->isOpen();
    }

    /** @param float $height Of the page's content area */
    public function next(PageStyle $style, float $height): PageContent
    {
        $this->area = $this->areas[$style]->on($height, $this->warnings);
        $this->height = $height;
        if (! $this->isOpen()) {
            return $this->accept($this->search($height, 0.0, false, true) ?? $this->force(), []);
        }

        $room = $height - $this->area->edges();
        if (! $this->isTextDone) {
            [$notes, $used, $first, $token] = $this->carry(min($this->area->limit($height), $room));
            $left = $room - $used;
            $isClosed = $first < count($this->open);
            if ($left > max(self::EPSILON, $this->refused)) {
                $text = $this->search($left, $used, $isClosed, false);
                if ($text !== null) {
                    $this->refused = -INF;
                    $this->goOnAt($first, $token);

                    return $this->accept($text, $notes);
                }
                $this->refused = $left;
            }
        }
        // Only notes, which may use the whole page.
        [$notes, , $first, $token] = $this->carry($room);
        $this->goOnAt($first, $token);
        $empty = new Fragment($this->root, width: BoxSizes::borderBoxWidth($this->root->style, $this->width), isFirst: false, isLast: false);

        return new PageContent($empty, $this->area->fragment($notes, $height));
    }

    private function isOpen(): bool
    {
        return $this->first < count($this->open);
    }

    /**
     * Places notes from earlier pages, at least a line of the first.
     *
     * @return array{list<array{Fragment, float, float}>, float, int, BreakToken|null} the notes, their
     *                                    height, and which one goes on where
     */
    private function carry(float $room): array
    {
        $notes = [];
        $used = 0.0;
        for ($i = $this->first, $count = count($this->open); $i < $count; $i++) {
            Budget::check();
            [$note, $token] = $this->open[$i];
            $placed = $this->place($note, $token, $room - $used, $notes === []);
            if ($placed === null) {
                return [$notes, $used, $i, $token];
            }
            $notes[] = $placed;
            $used += $placed[1];
            if ($placed[0]->breakToken !== null) {
                return [$notes, $used, $i, $placed[0]->breakToken];
            }
        }

        return [$notes, $used, $count, null];
    }

    private function goOnAt(int $first, ?BreakToken $token): void
    {
        $this->first = $first;
        if (! $this->isOpen()) {
            $this->open = [];
            $this->first = 0;
        } else {
            $this->open[$first][1] = $token;
        }
    }

    /**
     * Finds a height for the text that leaves room for the notes called in it.
     *
     * @param  float  $height  The most it can have
     * @param  float  $used  What notes from earlier pages take
     * @param  bool  $isClosed  They go on on the next page, so no other note may begin
     * @param  bool  $isPageTop  The text must place something
     * @return array{Fragment, list<array{Fragment, float, float}>, list<Footnote>}|null the text, the new notes, all whose call it holds
     */
    private function search(float $height, float $used, bool $isClosed, bool $isPageTop): ?array
    {
        $best = null;
        $works = 0.0;
        $fails = $height;
        for ($i = 1; ; $i++) {
            $text = $this->text($height, $isPageTop);
            if ($text->moveToNextPage) {
                return $best;
            }
            $calls = $this->calls->on($text, $this->width, $this->begun);
            $notes = $this->under($text, $calls, $used, $isClosed);
            if ($notes !== null) {
                $best = [$text, $notes, self::notes($calls)];
                if ($i <= self::MAX_AIMED) {
                    return $best;
                }
                $works = $height;
            } else {
                $fails = $height;
                if ($calls === []) {
                    return $best;
                }
            }
            if ($i >= self::MAX_LAYOUTS) {
                return $best;
            }
            // A page that kept its first call although it was too low for it may still give it up when lower.
            $isStuck = $notes === null && $calls[0]->bottom > $height + self::EPSILON;
            $next = $i < self::MAX_AIMED && ! $isStuck ? $this->aim($calls, $used, $isClosed) : INF;
            if ($next > $fails - self::EPSILON) {
                if ($i >= self::MAX_AIMED && $fails - $works < $this->height / 16) {
                    return $best;
                }
                $next = ($works + $fails) / 2;
            }
            if ($next <= self::EPSILON) {
                return $best;
            }
            $height = $next;
        }
    }

    /**
     * The notes of these calls, if they fit under the text: all as a whole, but for the last,
     * which may go on on the next page.
     *
     * @param  list<FootnoteCall>  $calls
     * @return list<array{Fragment, float, float}>|null
     */
    private function under(Fragment $text, array $calls, float $used, bool $isClosed): ?array
    {
        $bottom = $text->y + $text->height;
        $room = $calls === [] && $used <= 0.0 ? INF : $this->height - $this->area->edges() - $used - $bottom;
        if ($room < -self::EPSILON) {
            return null;
        }
        if ($calls === []) {
            return [];
        }
        if ($isClosed) {
            return null;
        }
        $room = min($room, $this->area->limit($this->height) - $used);
        usort($calls, static fn (FootnoteCall $a, FootnoteCall $b): int => $a->note->index <=> $b->note->index);
        $last = count($calls) - 1;
        $whole = [];
        $split = null;
        foreach ($calls as $i => $call) {
            Budget::check();
            $height = $this->whole($call->note);
            if ($height <= $room + self::EPSILON) {
                $whole[] = $call->note;
                $room -= $height;

                continue;
            }
            $split = $i === $last && self::maySplit($call) ? $this->place($call->note, null, $room, false) : null;
            if ($split === null) {
                return null;
            }
        }
        $notes = [];
        foreach ($whole as $note) {
            $notes[] = $this->place($note, null, INF, false) ?? throw new \LogicException('A note that fits has no place.');
        }

        return $split === null ? $notes : [...$notes, $split];
    }

    /**
     * The height with which the notes would fit, going by where the calls stand now.
     *
     * @param  list<FootnoteCall>  $calls  from top to bottom
     */
    private function aim(array $calls, float $used, bool $isClosed): float
    {
        if ($isClosed) {
            return $calls[0]->bottom - self::STEP;
        }
        $limit = $this->area->limit($this->height);
        $free = $this->height - $this->area->edges();
        $latest = -1;
        foreach ($calls as $i => $call) {
            Budget::check();
            $height = $this->whole($call->note);
            $room = min($limit - $used, $free - $used - $call->bottom);
            if ($height <= $room + self::EPSILON) {
                $used += $height;
                $latest = max($latest, $call->note->index);

                continue;
            }
            if ($call->note->index > $latest && self::maySplit($call) && $this->place($call->note, null, $room, false) !== null) {
                // More text would only push more of the note away.
                $next = isset($calls[$i + 1]) ? $calls[$i + 1]->bottom - self::STEP : INF;
                $height = min(max($call->bottom, $free - $limit), $next);
                if ($height >= $call->bottom) {
                    return $height;
                }
            }
            $edge = $call->note->policy === 'block' && ! $call->isTopParagraph ? $call->paragraph ?? $call->bottom : $call->bottom;

            return min($edge - self::STEP, $free - $used);
        }

        return $free - $used;
    }

    /** Other policies than "auto" give way at the top of a page. */
    private static function maySplit(FootnoteCall $call): bool
    {
        return match ($call->note->policy) {
            'line' => $call->isTop,
            'block' => $call->isTopParagraph || ($call->paragraph === null && $call->isTop),
            default => true,
        };
    }

    /**
     * No height leaves room for the notes: the text ends with its first call, and the notes begin
     * under it as far as they can.
     *
     * @return array{Fragment, list<array{Fragment, float, float}>, list<Footnote>}
     */
    private function force(): array
    {
        $text = $this->text($this->height, true);
        $calls = $this->calls->on($text, $this->width, $this->begun);
        for ($i = 0; $i < 2 && $calls !== []; $i++) {
            // A lower page may move the first call up, as the rows of a table no longer stay whole.
            $text = $this->text(max(self::STEP, min($this->height, $calls[0]->bottom)), true);
            $calls = $this->calls->on($text, $this->width, $this->begun);
        }
        $called = self::notes($calls);
        $room = $this->height - $this->area->edges() - $text->y - $text->height;
        $notes = [];
        foreach ($called as $note) {
            Budget::check();
            $placed = $room > self::EPSILON ? $this->place($note, null, $room, true) : null;
            if ($placed === null || $placed[1] > $room + self::EPSILON) {
                $this->warnings->add('A footnote begins on the page after its call, as there was no room for it');
                break;
            }
            $notes[] = $placed;
            $room -= $placed[1];
            if ($placed[0]->breakToken !== null) {
                break;
            }
        }

        return [$text, $notes, $called];
    }

    /**
     * Makes this the page: only now its notes count as begun, and the text goes on after it.
     *
     * @param  array{Fragment, list<array{Fragment, float, float}>, list<Footnote>}  $page
     * @param  list<array{Fragment, float, float}>  $carried  Notes from earlier pages, which come first
     */
    private function accept(array $page, array $carried): PageContent
    {
        [$text, $notes, $called] = $page;
        $this->token = $text->breakToken;
        $this->isTextDone = $this->token === null;
        foreach ($called as $i => $note) {
            $this->begun[$note->index] = true;
            $token = isset($notes[$i]) ? $notes[$i][0]->breakToken : null;
            if (! isset($notes[$i]) || $token !== null) {
                $this->open[] = [$note, $token];
            }
        }
        $all = [...$carried, ...$notes];

        return new PageContent($text, $all === [] ? null : $this->area->fragment($all, $this->height), $called);
    }

    private function text(float $height, bool $isPageTop): Fragment
    {
        // A new layout each time, as it keeps places on the page.
        return (new BlockLayout($this->lines, $this->solid, $this->tables))
            ->layoutRoot($this->root, new Constraints($this->width, $height, $isPageTop), $this->token, $this->height);
    }

    /**
     * @param  list<FootnoteCall>  $calls
     * @return list<Footnote> in the order of the document
     */
    private static function notes(array $calls): array
    {
        $notes = array_map(static fn (FootnoteCall $call): Footnote => $call->note, $calls);
        usort($notes, static fn (Footnote $a, Footnote $b): int => $a->index <=> $b->index);

        return $notes;
    }

    /** The height of a note with its margins, when nothing breaks it. */
    private function whole(Footnote $note): float
    {
        return $this->whole[$note->index] ??= $this->place($note, null, INF, false)[1] ?? INF;
    }

    /**
     * What fits of a note, with the height it takes and the margin above it; null when nothing does.
     *
     * @param  bool  $isForced  At least a line has to stay, even if it needs more room
     * @return array{Fragment, float, float}|null
     */
    private function place(Footnote $note, ?BreakToken $token, float $room, bool $isForced): ?array
    {
        $style = $note->box->style;
        $width = $this->area->width;
        $above = $token === null ? max(0.0, $style->marginTop?->resolve($width) ?? 0.0) : 0.0;
        $below = max(0.0, $style->marginBottom?->resolve($width) ?? 0.0);
        if ($isForced && $above >= $room) {
            // A margin must not push the first line off the page.
            $above = 0.0;
        }
        if ($room - $above <= self::EPSILON && ! $isForced && $token === null && $this->whole($note) > $room + self::EPSILON) {
            return null;
        }
        $constraints = new Constraints($width, min(TableLayout::ENDLESS, $room - $above), $isForced);
        $layout = new BlockLayout($this->lines, $this->solid, $this->tables);
        $fragment = $layout->layoutFootnote($note->box, $constraints, $token, $this->height);
        if ($fragment->moveToNextPage) {
            return null;
        }
        if ($fragment->breakToken !== null && ! $isForced
            && (($token === null && $style->breakInside === 'avoid') || ! self::showsText($fragment))) {
            return null;
        }
        if ($fragment->breakToken !== null) {
            self::trim($fragment, $width);
        }
        $height = $above + $fragment->height;
        // The page may cut off the margin below.
        $height += $fragment->breakToken !== null ? 0.0 : min($below, max(0.0, $room - $height));

        return [$fragment, $height, $above];
    }

    /** A part that goes on is as high as the room it had. Without the rest of it, its last line is at the bottom of the page. */
    private static function trim(Fragment $fragment, float $container): void
    {
        $style = $fragment->box->style;
        if ($fragment->isLast || $style->display === 'table') {
            return;
        }
        $end = $fragment->isFirst ? $style->borderTopWidth + $style->paddingTop->resolve($container) : 0.0;
        $line = $fragment->lines[count($fragment->lines) - 1] ?? null;
        $end += $line === null ? 0.0 : $line->y + $line->height;
        $inner = max(0.0, $fragment->width - BoxSizes::horizontalEdges($style, $container));
        foreach ($fragment->children as $child) {
            self::trim($child, $inner);
            $end = max($end, $child->y + $child->height);
        }
        foreach ($fragment->floats as $float) {
            $end = max($end, $float->y + $float->height);
        }
        $fragment->height = min($fragment->height, $end);
    }

    private static function showsText(Fragment $fragment): bool
    {
        return $fragment->lines !== [] || array_any($fragment->children, self::showsText(...)) || array_any($fragment->floats, self::showsText(...));
    }
}
