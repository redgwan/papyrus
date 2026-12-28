<?php

declare(strict_types=1);

namespace Papyrus\Paint;

use Papyrus\Layout\Box;
use Papyrus\Layout\BoxKind;
use Papyrus\Layout\Fragment;
use Papyrus\Text\FontProvider;

/** Turns one page's fragments into drawing commands. */
final class Painter
{
    private LinePainter $lines;

    public function __construct(private readonly FontProvider $fonts)
    {
        $this->lines = new LinePainter;
    }

    /**
     * @param  Fragment  $root  Its border box starts at ($x, $y); its own x and y are ignored
     * @param  float  $containerWidth  Width of the page content area
     */
    public function paint(Fragment $root, Page $page, float $x, float $y, float $containerWidth): void
    {
        $canvas = $this->canvasBox($root->box);
        if ($canvas !== null && $canvas->style->visible) {
            BorderPainter::background($page, $canvas->style->backgroundColor, 0, 0, $page->width, $page->height);
        }

        /** @var list<array{Fragment, float, float}> $markers List items still waiting for a line */
        $markers = [];
        // A null container width marks the way out of a list item.
        $stack = [[$root, $x, $y, $containerWidth]];
        while (($entry = array_pop($stack)) !== null) {
            [$fragment, $left, $top, $container] = $entry;
            $box = $fragment->box;
            $style = $box->style;
            if ($container === null) {
                $last = $markers[count($markers) - 1] ?? null;
                if ($last !== null && $last[0] === $fragment) {
                    array_pop($markers);
                    $this->markerWithoutLine($box, $page, $last[1], $last[2]);
                }

                continue;
            }

            $this->box($fragment, $page, $left, $top, $box === $canvas);
            $paddingLeft = $style->paddingLeft->resolve($container);
            $contentLeft = $left + $style->borderLeftWidth + $paddingLeft;
            $contentTop = $top + ($fragment->isFirst ? $style->borderTopWidth + $style->paddingTop->resolve($container) : 0.0);
            $contentWidth = max(0.0, $fragment->width - $style->borderLeftWidth - $style->borderRightWidth
                - $paddingLeft - $style->paddingRight->resolve($container));

            if ($box->marker !== null && $fragment->isFirst) {
                $markers[] = [$fragment, $contentLeft, $contentTop];
                $stack[] = [$fragment, 0.0, 0.0, null];
            }
            foreach ($fragment->lines as $line) {
                $lineTop = $contentTop + $line->y;
                $this->lines->paint($line, $page, $contentLeft, $lineTop, $contentWidth);
                foreach ($markers as [$item, $itemLeft]) {
                    $this->marker($item->box, $page, $itemLeft, $lineTop + $line->baseline);
                }
                $markers = [];
            }
            for ($i = count($fragment->children) - 1; $i >= 0; $i--) {
                $child = $fragment->children[$i];
                $stack[] = [$child, $left + $child->x, $top + $child->y, $contentWidth];
            }
        }
    }

    /** The box whose background covers the page: the root, else the body (the root's only block child). */
    private function canvasBox(Box $root): ?Box
    {
        if ($root->style->backgroundColor->alpha > 0) {
            return $root;
        }

        return count($root->children) === 1 && $root->children[0]->kind === BoxKind::Block ? $root->children[0] : null;
    }

    private function box(Fragment $fragment, Page $page, float $x, float $y, bool $onCanvas): void
    {
        $box = $fragment->box;
        $style = $box->style;
        if ($fragment->isFirst) {
            if ($box->id !== null) {
                $page->add(new Destination($box->id, $x, $y));
            }
            if ($box->bookmarkLevel !== null) {
                $page->add(new Bookmark($box->bookmarkLevel, $box->bookmarkTitle, $x, $y));
            }
        }
        if (! $style->visible) {
            return;
        }
        if (! $onCanvas) {
            BorderPainter::background($page, $style->backgroundColor, $x, $y, $fragment->width, $fragment->height);
        }
        BorderPainter::borders($page, $style, $x, $y, $fragment->width, $fragment->height, top: $fragment->isFirst, bottom: $fragment->isLast);
        if ($box->link !== null && $fragment->width > 0 && $fragment->height > 0) {
            $page->add(new Link($x, $y, $fragment->width, $fragment->height, $box->link));
        }
    }

    /** For an item without lines: places the marker where its first line would be. */
    private function markerWithoutLine(Box $box, Page $page, float $contentLeft, float $contentTop): void
    {
        $style = $box->style;
        $font = $this->fonts->primary($style->fontFamily, $style->fontWeight, $style->italic);
        $ascent = $font->ascent($style->fontSize);
        $leading = $style->lineHeight - $ascent - $font->descent($style->fontSize);
        $this->marker($box, $page, $contentLeft, $contentTop + $leading / 2 + $ascent);
    }

    private function marker(Box $box, Page $page, float $contentLeft, float $baseline): void
    {
        $style = $box->style;
        $text = $box->marker ?? '';
        if (! $style->visible || $style->color->alpha <= 0 || $style->fontSize <= 0 || $text === '') {
            return;
        }
        $runs = [];
        $total = 0.0;
        foreach ($this->fonts->runs($text, $style->fontFamily, $style->fontWeight, $style->italic) as $run) {
            $width = $run['font']->width($run['text'], $style->fontSize) + $style->letterSpacing * mb_strlen($run['text']);
            $runs[] = [$run, $width];
            $total += $width;
        }
        $x = $contentLeft - $style->fontSize / 2 - $total;
        foreach ($runs as [$run, $width]) {
            $page->add(new DrawText($x, $baseline, $run['text'], $run['font'], $style->fontSize, $style->color, $style->letterSpacing));
            $x += $width;
        }
    }
}
