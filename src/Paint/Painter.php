<?php

declare(strict_types=1);

namespace Papyrus\Paint;

use Papyrus\Budget;
use Papyrus\Layout\Box;
use Papyrus\Layout\Fragment;
use Papyrus\Style\Color;
use Papyrus\Text\FontProvider;

/** Turns one page's fragments into drawing commands. */
final class Painter
{
    /** Bullets drawn as shapes, since many fonts lack the glyphs */
    private const array BULLETS = ['•', '◦', '▪'];

    private const int CIRCLE_POINTS = 24;

    private LinePainter $lines;

    private LostAnchors $anchors;

    private BackgroundPainter $backgrounds;

    private Layers $layers;

    public function __construct(private readonly FontProvider $fonts, ?BackgroundPainter $backgrounds = null, ?Layers $layers = null)
    {
        $this->backgrounds = $backgrounds ?? new BackgroundPainter;
        $this->layers = $layers ?? new Layers;
        $this->lines = new LinePainter($fonts, $this->backgrounds, $this->layers);
        $this->anchors = new LostAnchors;
    }

    /**
     * @param  Fragment  $root  Its border box starts at ($x, $y); its own x and y are ignored
     * @param  float  $containerWidth  Width of the page content area
     */
    public function paint(Fragment $root, Page $page, float $x, float $y, float $containerWidth): void
    {
        $canvas = $this->canvasBox($root->box);
        if ($canvas !== null && $canvas->style->visible) {
            $this->backgrounds->canvas($page, $canvas->style);
        }

        $this->stacked($root, $page, $x, $y, $containerWidth, $canvas, false);
    }

    /**
     * Paints a box that is composited as one, and then those of its own inside it, which
     * come over the rest of its content (CSS 2.2 appendix E).
     */
    private function stacked(Fragment $root, Page $page, float $x, float $y, float $containerWidth, ?Box $canvas, bool $repeated): void
    {
        $page->isRepeat = $repeated;
        $close = $this->layers->open($page, $root->box->style, $x, $y, $root->width, $root->height);
        if ($close !== null) {
            // Every block's background and borders come first, then the content.
            $inside = [];
            $this->content($this->blocks($root, $page, $x, $y, $containerWidth, $canvas, $repeated, $inside), $page);
            foreach ($inside as [$fragment, $left, $top, $container, $again]) {
                $this->stacked($fragment, $page, $left, $top, $container, $canvas, $again);
            }
            $this->layers->close($page, $close);
        }
        $page->isRepeat = false;
    }

    /**
     * Paints the block boxes in tree order.
     *
     * @return list<array{Fragment, float, float, float|null, bool}> Fragments with lines or a marker, with the
     *                                                         origin and width of their content box;
     *                                                         a null width marks the end of a list item;
     *                                                         and whether it repeats what another page has
     *
     * @param  list<array{Fragment, float, float, float, bool}>  $layered  Receives the boxes to paint on their own
     */
    private function blocks(Fragment $root, Page $page, float $x, float $y, float $containerWidth, ?Box $canvas, bool $isRepeat, array &$layered): array
    {
        $content = [];
        $stack = [[$root, $x, $y, $containerWidth, $isRepeat]];
        while (($entry = array_pop($stack)) !== null) {
            Budget::check();
            [$fragment, $left, $top, $container, $repeated] = $entry;
            $page->isRepeat = $repeated = $repeated || $fragment->repeated;
            if ($container === null) {
                $content[] = [$fragment, 0.0, 0.0, null, $repeated];

                continue;
            }
            $box = $fragment->box;
            $style = $box->style;
            if ($fragment !== $root && $this->layers->isLayer($style)) {
                $layered[] = [$fragment, $left, $top, $container, $repeated];

                continue;
            }
            $this->box($fragment, $page, $left, $top, $container, $box === $canvas);
            $paddingLeft = $style->paddingLeft->resolve($container);
            $contentLeft = $left + $style->borderLeftWidth + $paddingLeft;
            $contentTop = $top + ($fragment->isFirst ? $style->borderTopWidth + $style->paddingTop->resolve($container) : 0.0);
            $contentWidth = max(0.0, $fragment->width - $style->borderLeftWidth - $style->borderRightWidth
                - $paddingLeft - $style->paddingRight->resolve($container));

            $isItem = $box->marker !== null && ($fragment->hasMarker ?? $fragment->isFirst);
            if ($isItem || $fragment->lines !== []) {
                $content[] = [$fragment, $contentLeft, $contentTop, $contentWidth, $repeated];
            }
            if ($isItem) {
                $stack[] = [$fragment, 0.0, 0.0, null, $repeated];
            }
            foreach ($this->anchors->of($fragment) as $anchor) {
                $this->anchor($anchor, $page, $left, $top);
            }
            for ($i = count($fragment->children) - 1; $i >= 0; $i--) {
                $child = $fragment->children[$i];
                $stack[] = [$child, $left + $child->x, $top + $child->y, $contentWidth, $repeated];
            }
        }
        $page->isRepeat = false;

        return $content;
    }

    /** @param list<array{Fragment, float, float, float|null, bool}> $content */
    private function content(array $content, Page $page): void
    {
        /** @var list<array{Fragment, float, float}> $markers List items still waiting for a line */
        $markers = [];
        foreach ($content as [$fragment, $left, $top, $width, $repeated]) {
            $page->isRepeat = $repeated;
            if ($width === null) {
                $last = $markers[count($markers) - 1] ?? null;
                if ($last !== null && $last[0] === $fragment) {
                    array_pop($markers);
                    $this->markerWithoutLine($fragment->box, $page, $last[1], $last[2]);
                }

                continue;
            }
            if ($fragment->box->marker !== null && ($fragment->hasMarker ?? $fragment->isFirst)) {
                $markers[] = [$fragment, $left, $top];
            }
            foreach ($fragment->lines as $line) {
                Budget::check();
                $lineTop = $top + $line->y;
                $this->lines->paint($line, $page, $left, $lineTop, $width);
                foreach ($markers as [$item, $itemLeft]) {
                    $this->marker($item->box, $page, $itemLeft, $lineTop + $line->baseline);
                }
                $markers = [];
            }
        }
        $page->isRepeat = false;
    }

    private function anchor(Box $box, Page $page, float $x, float $y): void
    {
        if ($box->id !== null) {
            $page->add(new Destination($box->id, $x, $y));
        }
        if ($box->bookmarkLevel !== null) {
            $page->add(new Bookmark($box->bookmarkLevel, $box->bookmarkTitle, $x, $y));
        }
    }

    /** The box whose background covers the page: the root if it has one, else the body. */
    private function canvasBox(Box $root): ?Box
    {
        if (BackgroundPainter::visible($root->style)) {
            return $root;
        }

        return array_find($root->children, static fn (Box $child): bool => $child->isBody);
    }

    private function box(Fragment $fragment, Page $page, float $x, float $y, float $container, bool $onCanvas): void
    {
        $box = $fragment->box;
        $style = $box->style;
        if ($fragment->isFirst) {
            $this->anchor($box, $page, $x, $y);
        }
        if (! $style->visible) {
            return;
        }
        $top = $fragment->isFirst || $fragment->topEdge;
        $bottom = $fragment->isLast || $fragment->bottomEdge;
        // A part of a split box is positioned and sized on its own, without the cut edges.
        $area = BoxArea::of($style, $x, $y, $fragment->width, $fragment->height, $container, top: $top, bottom: $bottom);
        if ($onCanvas) {
            // The box whose background covers the page still has its own shadows.
            $this->backgrounds->shadows($page, $style, $area);
        } else {
            $this->backgrounds->paint($page, $style, $area);
        }
        BorderPainter::borders($page, $style, $x, $y, $fragment->width, $fragment->height, top: $top, bottom: $bottom);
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
        $leading = $style->lineHeight === null
            ? $font->lineGap($style->fontSize)
            : $style->lineHeight - $ascent - $font->descent($style->fontSize);
        $this->marker($box, $page, $contentLeft, $contentTop + $leading / 2 + $ascent);
    }

    private function marker(Box $box, Page $page, float $contentLeft, float $baseline): void
    {
        $style = $box->style;
        $text = $box->marker ?? '';
        if (! $style->visible || $style->color->alpha <= 0 || $style->fontSize <= 0 || $text === '') {
            return;
        }
        if (in_array($text, self::BULLETS, true)) {
            $this->bullet($text, $page, $contentLeft, $baseline, $style->fontSize, $style->color);

            return;
        }
        $runs = [];
        $total = 0.0;
        foreach ($this->fonts->runs($text, $style->fontFamily, $style->fontWeight, $style->italic) as $run) {
            $width = $run['font']->width($run['text'], $style->fontSize) + $style->letterSpacing * $run['font']->letters($run['text']);
            $runs[] = [$run, $width];
            $total += $width;
        }
        $x = $contentLeft - $style->fontSize / 2 - $total;
        foreach ($runs as [$run, $width]) {
            $page->add(new DrawText($x, $baseline, $run['text'], $run['font'], $style->fontSize, $style->color, $style->letterSpacing));
            $x += $width;
        }
    }

    /** A disc, ring or square 0.35em wide, around half the x-height, ending 0.5em left of the content. */
    private function bullet(string $bullet, Page $page, float $contentLeft, float $baseline, float $size, Color $color): void
    {
        $width = $size * 0.35;
        $left = $contentLeft - $size / 2 - $width;
        $middle = $baseline - $size * 0.27;
        if ($bullet === '▪') {
            $page->add(new FillRect($left, $middle - $width / 2, $width, $width, $color));

            return;
        }
        $circle = static function (float $radius) use ($left, $width, $middle): array {
            $points = [];
            for ($i = 0; $i < self::CIRCLE_POINTS; $i++) {
                $angle = 2 * M_PI * $i / self::CIRCLE_POINTS;
                $points[] = [$left + $width / 2 + $radius * cos($angle), $middle + $radius * sin($angle)];
            }

            return $points;
        };
        $points = $circle($width / 2);
        if ($bullet === '◦') {
            // One outline: round the outside, then back round the inside.
            $inner = $circle($width / 2 - $size / 20);
            $points = [...$points, $points[0], $inner[0], ...array_reverse($inner)];
        }
        $page->add(new FillPolygon($points, $color));
    }
}
