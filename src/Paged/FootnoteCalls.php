<?php

declare(strict_types=1);

namespace Papyrus\Paged;

use Papyrus\Budget;
use Papyrus\Layout\Box;
use Papyrus\Layout\BoxSizes;
use Papyrus\Layout\Footnote;
use Papyrus\Layout\Fragment;
use Papyrus\Paint\LostAnchors;

/**
 * Finds the calls of footnotes in the finished fragments of a page. A list of fragments that is
 * added to Fragment has to be walked here too, or the notes called in it are lost.
 */
final class FootnoteCalls
{
    private const float EPSILON = 0.01;

    private readonly LostAnchors $anchors;

    public function __construct()
    {
        $this->anchors = new LostAnchors;
    }

    /**
     * @param  float  $width  Of the page's content area
     * @param  array<int, true>  $begun  Notes to leave out, by their index
     * @return list<FootnoteCall> from top to bottom, each note once
     */
    public function on(Fragment $root, float $width, array $begun): array
    {
        /** @var array<int, array{Footnote, float, float, float|null}> $found note, bottom, top of the line, top of the paragraph */
        $found = [];
        $firstLine = $firstParagraph = INF;
        $add = static function (Box $box, float $bottom, float $line, ?float $paragraph) use (&$found, $begun): void {
            $note = Footnote::calledBy($box);
            if ($note !== null && ! isset($begun[$note->index]) && ! isset($found[$note->index])) {
                $found[$note->index] = [$note, $bottom, $line, $paragraph];
            }
        };
        // Each with its top, the width around it, the bottom edges that end with it, the least bottom
        // of what is in it, as a row that is not split needs its whole height, and the room that the
        // repeated footers of tables take under it.
        $stack = [[$root, $root->y, $width, 0.0, 0.0, 0.0]];
        while (($entry = array_pop($stack)) !== null) {
            Budget::check();
            [$fragment, $top, $container, $edges, $least, $footers] = $entry;
            $style = $fragment->box->style;
            if ($style->display === 'table') {
                $body = $fragment->bottomEdge ? $fragment->children[$fragment->topEdge ? 1 : 0] ?? null : null;
                foreach ($fragment->children as $rows) {
                    $below = $footers + ($body === $rows ? max(0.0, $fragment->height - $rows->height) : 0.0);
                    foreach ($rows->children as $cell) {
                        $stack[] = [$cell, $top + $rows->y + $cell->y, $rows->width, 0.0, $least, $below];
                    }
                }

                continue;
            }
            $inner = max(0.0, $fragment->width - BoxSizes::horizontalEdges($style, $container));
            $edges = $fragment->isLast ? $edges + $style->borderBottomWidth + $style->paddingBottom->resolve($container) : 0.0;
            if ($style->display === 'table-cell' && $fragment->isLast) {
                $least = max($least, $top + $fragment->height);
            }
            $paragraph = $fragment->isFirst ? $top : null;
            $start = $top + ($fragment->isFirst ? $style->borderTopWidth + $style->paddingTop->resolve($container) : 0.0);
            $last = count($fragment->lines) - 1;
            foreach ($fragment->lines as $i => $line) {
                $lineTop = $start + $line->y;
                if ($i === 0) {
                    $firstLine = min($firstLine, $lineTop);
                    $firstParagraph = min($firstParagraph, $top);
                }
                foreach ($line->boxes as $area) {
                    if ($area->box->notes !== null && $area->isFirst) {
                        $add($area->box, max($least, $lineTop + $line->height + ($i === $last ? $edges : 0.0)) + $footers, $lineTop, $paragraph);
                    }
                }
            }
            foreach ($this->anchors->of($fragment, true) as $box) {
                $add($box, max($least, $top + $fragment->height) + $footers, $top, $paragraph);
            }
            foreach ($fragment->floats as $float) {
                $stack[] = [$float, $top + $float->y, $inner, 0.0, $least, $footers];
            }
            $end = count($fragment->children) - 1;
            foreach ($fragment->children as $i => $child) {
                $stack[] = [$child, $top + $child->y, $inner, $i === $end ? $edges : 0.0, $least, $footers];
            }
        }

        $calls = [];
        foreach ($found as [$note, $bottom, $line, $paragraph]) {
            $calls[] = new FootnoteCall($note, $bottom, $paragraph, $line <= $firstLine + self::EPSILON, $paragraph !== null && $paragraph <= $firstParagraph + self::EPSILON);
        }
        usort($calls, static fn (FootnoteCall $a, FootnoteCall $b): int => $a->bottom <=> $b->bottom ?: $a->note->index <=> $b->note->index);

        return $calls;
    }
}
