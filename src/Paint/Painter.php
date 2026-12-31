<?php

declare(strict_types=1);

namespace Papyrus\Paint;

use Papyrus\Budget;
use Papyrus\Layout\AtomicItem;
use Papyrus\Layout\Box;
use Papyrus\Layout\Fragment;
use Papyrus\Style\Color;
use Papyrus\Style\ComputedStyle;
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

    /** Whether the page positions something, so that boxes are painted by their stacking context */
    private bool $positions = false;

    /** @var list<array{int, list<Command>}|null> Positioned boxes and layers of the stacking context being painted */
    private array $found = [];

    /** How many commands the page had after the background of the box last painted as a whole */
    private int $behind = 0;

    /** @var array{Box|null, bool} The box whose background covers the page, and whether this is a repeat */
    private array $painting = [null, false];

    public function __construct(private readonly FontProvider $fonts, ?BackgroundPainter $backgrounds = null, ?Layers $layers = null)
    {
        $this->backgrounds = $backgrounds ?? new BackgroundPainter;
        $this->layers = $layers ?? new Layers;
        $this->lines = new LinePainter($fonts, $this->backgrounds, $this->layers);
        $this->anchors = new LostAnchors;
        $this->lines->atomic = $this->atomic(...);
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

        $this->positions = $root->box->notes->positions ?? false;
        $this->found = [];
        $this->painting = [$canvas, false];
        $blocks = new AnchorList;
        $lines = new AnchorList;
        $this->stacked($root, $page, $x, $y, $containerWidth, $canvas, false, $blocks, $lines, true);
        $page->anchors = null;
        // Those of the block boxes first, then those on the lines, each in tree order.
        $blocks->appendTo($page->commands);
        $lines->appendTo($page->commands);
    }

    /**
     * Paints a box that is composited as one, and then those of its own inside it, which
     * come over the rest of its content (CSS 2.2 appendix E).
     */
    private function stacked(Fragment $root, Page $page, float $x, float $y, float $containerWidth, ?Box $canvas, bool $repeated, AnchorList $blockAnchors, AnchorList $lineAnchors, bool $isContext = false): void
    {
        $page->isRepeat = $repeated;
        $isContext = $this->positions && ($isContext || $this->isContext($root->box->style));
        $outer = [];
        if ($isContext) {
            $outer = $this->found;
            $this->found = [];
        }
        $close = $this->layers->open($page, $root->box->style, $x, $y, $root->width, $root->height);
        if ($close !== null) {
            // Every block's background and borders come first, then the content.
            $inside = $floats = [];
            $page->anchors = $blockAnchors;
            $content = $this->blocks($root, $page, $x, $y, $containerWidth, $canvas, $repeated, $inside, $floats);
            $behind = $this->behind;
            foreach ($floats as [$fragment, $left, $top, $container, $again, $blocks, $lines]) {
                $this->stacked($fragment, $page, $left, $top, $container, $canvas, $again, $blocks, $lines);
            }
            $page->isRepeat = false;
            $page->anchors = $lineAnchors;
            $this->content($content, $page);
            foreach ($inside as [$fragment, $left, $top, $container, $again, $blocks, $lines]) {
                if (! $this->positions) {
                    $this->stacked($fragment, $page, $left, $top, $container, $canvas, $again, $blocks, $lines);

                    continue;
                }
                // Painted aside, and put in its place in the context later. What it finds follows it.
                $slot = count($this->found);
                $this->found[] = null;
                $kept = $page->commands;
                $page->commands = [];
                $anchors = $page->anchors;
                $this->stacked($fragment, $page, $left, $top, $container, $canvas, $again, $blocks, $lines);
                $page->anchors = $anchors;
                array_splice($this->found, $slot, 1, [[$fragment->box->style->placement->zIndex ?? 0, $page->commands]]);
                $page->commands = $kept;
            }
            if ($isContext) {
                $this->assemble($page, $behind);
            }
            $this->layers->close($page, $close);
        }
        if ($isContext) {
            $this->found = $outer;
        }
        $page->isRepeat = false;
    }

    /** A positioned box with a z-index, a fixed box, and every layer, keep what is inside to themselves. */
    private function isContext(ComputedStyle $style): bool
    {
        $placement = $style->placement;

        return ($placement?->position !== null && ($placement->zIndex !== null || $placement->position === 'fixed'))
            || $style->opacity < 1 || $style->blendMode !== 'normal' || $style->transform !== [];
    }

    /**
     * Those with a negative z-index go under everything but the context's own background, the
     * others on top: by z-index, and in the order of the document among equals (CSS 2.2, E).
     *
     * @param  int  $behind  Where the negative ones go
     */
    private function assemble(Page $page, int $behind): void
    {
        $units = array_values(array_filter($this->found));
        if ($units === []) {
            return;
        }
        usort($units, static fn (array $a, array $b): int => $a[0] <=> $b[0]);
        $negative = [];
        $others = [];
        foreach ($units as [$z, $commands]) {
            Budget::check();
            foreach ($commands as $command) {
                if ($z < 0) {
                    $negative[] = $command;
                } else {
                    $others[] = $command;
                }
            }
        }
        if ($negative !== []) {
            array_splice($page->commands, $behind, 0, $negative);
        }
        foreach ($others as $command) {
            $page->commands[] = $command;
        }
    }

    /** An inline-block is painted as a whole where its line has it. */
    private function atomic(AtomicItem $item, Page $page, float $x, float $y, float $container): void
    {
        $fragment = $item->fragment;
        // Where a relative one was shifted to
        $x += $fragment->x;
        $y += $fragment->y;
        $anchors = $page->anchors;
        $blocks = new AnchorList;
        $lines = new AnchorList;
        if ($anchors !== null) {
            array_push($anchors->items, $blocks, $lines);
        }
        $repeated = $page->isRepeat;
        [$canvas] = $this->painting;
        if ($this->positions && ($fragment->box->style->placement?->position !== null)) {
            // Positioned, so it comes over the rest, at its z-index.
            $slot = count($this->found);
            $this->found[] = null;
            $kept = $page->commands;
            $page->commands = [];
            $this->stacked($fragment, $page, $x, $y, $container, $canvas, $repeated, $blocks, $lines);
            array_splice($this->found, $slot, 1, [[$fragment->box->style->placement->zIndex ?? 0, $page->commands]]);
            $page->commands = $kept;
        } else {
            $this->stacked($fragment, $page, $x, $y, $container, $canvas, $repeated, $blocks, $lines);
        }
        $page->anchors = $anchors;
        $page->isRepeat = $repeated;
    }

    /**
     * Paints the block boxes in tree order.
     *
     * @return list<array{0: Fragment, 1: float, 2: float, 3: float|null, 4: bool, 5?: AnchorList}> Fragments
     *                                                         with lines or a marker, with the origin and width
     *                                                         of their content box; a null width marks the end
     *                                                         of a list item; and whether it repeats what
     *                                                         another page has. With a list, where a box painted
     *                                                         on its own stands: its border box and the width
     *                                                         around it
     *
     * @param  list<array{Fragment, float, float, float, bool, AnchorList, AnchorList}>  $layered  Receives the boxes to paint on their own
     * @param  list<array{Fragment, float, float, float, bool, AnchorList, AnchorList}>  $floats  Receives those to paint under the text
     */
    private function blocks(Fragment $root, Page $page, float $x, float $y, float $containerWidth, ?Box $canvas, bool $isRepeat, array &$layered, array &$floats): array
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
            if ($fragment !== $root && ($this->layers->isLayer($style) || ($this->positions && $style->placement?->position !== null))) {
                $blocks = new AnchorList;
                $lines = new AnchorList;
                if ($page->anchors !== null) {
                    $page->anchors->items[] = $blocks;
                }
                $content[] = [$fragment, $left, $top, $container, $repeated, $lines];
                $layered[] = [$fragment, $left, $top, $container, $repeated, $blocks, $lines];

                continue;
            }
            $this->box($fragment, $page, $left, $top, $container, $box === $canvas);
            if ($fragment === $root) {
                $this->behind = count($page->commands);
            }
            [$contentLeft, $contentTop, $contentWidth] = self::contentBox($fragment, $left, $top, $container);

            $isItem = $box->marker !== null && ($fragment->hasMarker ?? $fragment->isFirst);
            if ($isItem || $fragment->lines !== []) {
                $content[] = [$fragment, $contentLeft, $contentTop, $contentWidth, $repeated];
            }
            if ($isItem) {
                $stack[] = [$fragment, 0.0, 0.0, null, $repeated];
            }
            // Ids that nothing follows lead to the end of the document.
            if ($fragment === $root && $fragment->isLast) {
                foreach ($box->notes->endMarks ?? [] as [$kind, $name]) {
                    if ($kind === 'id') {
                        $page->add(new Destination($name, $left, $top + $fragment->height));
                    }
                }
            }
            foreach ($this->anchors->of($fragment) as $anchor) {
                $this->anchor($anchor, $page, $left, $top);
            }
            foreach ($fragment->floats as $float) {
                // Each is painted as a whole, as if it stood alone (CSS 2.2 appendix E, step 5).
                $blocks = new AnchorList;
                $lines = new AnchorList;
                if ($page->anchors !== null) {
                    array_push($page->anchors->items, $blocks, $lines);
                }
                $entry = [$float, $left + $float->x, $top + $float->y, $contentWidth, $repeated || $float->repeated, $blocks, $lines];
                if ($this->layers->isLayer($float->box->style) || ($this->positions && $float->box->style->placement?->position !== null)) {
                    $layered[] = $entry;
                } else {
                    $floats[] = $entry;
                }
            }
            for ($i = count($fragment->children) - 1; $i >= 0; $i--) {
                $child = $fragment->children[$i];
                $stack[] = [$child, $left + $child->x, $top + $child->y, $contentWidth, $repeated];
            }
        }
        $page->isRepeat = false;

        return $content;
    }

    /** @return array{float, float, float} left, top and width */
    private static function contentBox(Fragment $fragment, float $left, float $top, float $container): array
    {
        $style = $fragment->box->style;
        $paddingLeft = $style->paddingLeft->resolve($container);

        return [
            $left + $style->borderLeftWidth + $paddingLeft,
            $top + ($fragment->isFirst ? $style->borderTopWidth + $style->paddingTop->resolve($container) : 0.0),
            max(0.0, $fragment->width - $style->borderLeftWidth - $style->borderRightWidth
                - $paddingLeft - $style->paddingRight->resolve($container)),
        ];
    }

    /** Where the baseline of the first line in a box lies, if it has one. */
    private static function firstBaseline(Fragment $root, float $left, float $top, float $container): ?float
    {
        $stack = [[$root, $left, $top, $container]];
        while (($entry = array_pop($stack)) !== null) {
            Budget::check();
            [$fragment, $left, $top, $container] = $entry;
            [$x, $y, $width] = self::contentBox($fragment, $left, $top, $container);
            if ($fragment->lines !== []) {
                return $y + $fragment->lines[0]->y + $fragment->lines[0]->baseline;
            }
            for ($i = count($fragment->children) - 1; $i >= 0; $i--) {
                $child = $fragment->children[$i];
                $stack[] = [$child, $left + $child->x, $top + $child->y, $width];
            }
        }

        return null;
    }

    /** @param list<array{0: Fragment, 1: float, 2: float, 3: float|null, 4: bool, 5?: AnchorList}> $content */
    private function content(array $content, Page $page): void
    {
        /** @var list<array{Fragment, float, float, float}> $markers List items still waiting for a line */
        $markers = [];
        foreach ($content as $entry) {
            [$fragment, $left, $top, $width, $repeated] = $entry;
            $page->isRepeat = $repeated;
            if ($width === null) {
                $last = $markers[count($markers) - 1] ?? null;
                if ($last !== null && $last[0] === $fragment) {
                    array_pop($markers);
                    $this->markerWithoutLine($fragment, $page, $last[1], $last[2], $last[3]);
                }

                continue;
            }
            if (isset($entry[5])) {
                // Its lines come later, but a list marker waiting for the first one is not part of it.
                if ($page->anchors !== null) {
                    $page->anchors->items[] = $entry[5];
                }
                $baseline = $markers === [] ? null : self::firstBaseline($fragment, $left, $top, $width);
                if ($baseline !== null) {
                    foreach ($markers as [$item, $itemLeft, , $itemWidth]) {
                        $this->marker($item, $page, $itemLeft, $itemWidth, $baseline);
                    }
                    $markers = [];
                }

                continue;
            }
            if ($fragment->box->marker !== null && ($fragment->hasMarker ?? $fragment->isFirst)) {
                $markers[] = [$fragment, $left, $top, $width];
            }
            foreach ($fragment->lines as $line) {
                Budget::check();
                $lineTop = $top + $line->y;
                $this->lines->paint($line, $page, $left, $lineTop, $width);
                foreach ($markers as [$item, $itemLeft, , $itemWidth]) {
                    $this->marker($item, $page, $itemLeft, $itemWidth, $lineTop + $line->baseline);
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
        foreach ($box->notes->marks ?? [] as [$kind, $name]) {
            if ($kind === 'id') {
                $page->add(new Destination($name, $x, $y));
            }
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
    private function markerWithoutLine(Fragment $item, Page $page, float $contentLeft, float $contentTop, float $width): void
    {
        $style = $item->box->style;
        $font = $this->fonts->primary($style->fontFamily, $style->fontWeight, $style->italic);
        $ascent = $font->ascent($style->fontSize);
        $leading = $style->lineHeight === null
            ? $font->lineGap($style->fontSize)
            : $style->lineHeight - $ascent - $font->descent($style->fontSize);
        $this->marker($item, $page, $contentLeft, $width, $contentTop + $leading / 2 + $ascent);
    }

    /** Beside the start of the item: to its left, or to its right when it runs from right to left. */
    private function marker(Fragment $item, Page $page, float $contentLeft, float $width, float $baseline): void
    {
        $box = $item->box;
        $style = $box->style;
        $text = $box->marker ?? '';
        if (! $style->visible || $style->color->alpha <= 0 || $style->fontSize <= 0 || $text === '') {
            return;
        }
        $rtl = $style->direction === 'rtl';
        $edge = $rtl ? $contentLeft + $width - $item->intrusion : $contentLeft + $item->intrusion;
        if (in_array($text, self::BULLETS, true)) {
            $this->bullet($text, $page, $edge, $baseline, $style->fontSize, $style->color, $rtl);

            return;
        }
        // From right to left, the full stop comes out on the left of the number. Hebrew letters
        // are written from the right in either case, so the full stop is kept apart from them.
        $parts = str_ends_with($text, '.') && ($rtl || preg_match('/[\x{05D0}-\x{05EA}]/u', $text) === 1)
            ? [substr($text, 0, -1), '.'] : [$text];
        if ($rtl) {
            $parts = array_reverse($parts);
        }
        $runs = [];
        $total = 0.0;
        foreach ($parts as $part) {
            foreach ($this->fonts->runs($part, $style->fontFamily, $style->fontWeight, $style->italic) as $run) {
                $size = $run['font']->width($run['text'], $style->fontSize, $style->language)
                    + $style->letterSpacing * $run['font']->letters($run['text'], $style->language);
                $runs[] = [$run, $size];
                $total += $size;
            }
        }
        $x = $rtl ? $edge + $style->fontSize / 2 : $edge - $style->fontSize / 2 - $total;
        foreach ($runs as [$run, $size]) {
            $page->add(new DrawText($x, $baseline, $run['text'], $run['font'], $style->fontSize, $style->color, $style->letterSpacing, language: $style->language));
            $x += $size;
        }
    }

    /** A disc, ring or square 0.35em wide, around half the x-height, 0.5em before the content. */
    private function bullet(string $bullet, Page $page, float $edge, float $baseline, float $size, Color $color, bool $rtl): void
    {
        $width = $size * 0.35;
        $left = $rtl ? $edge + $size / 2 : $edge - $size / 2 - $width;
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
