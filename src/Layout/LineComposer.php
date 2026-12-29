<?php

declare(strict_types=1);

namespace Papyrus\Layout;

use Papyrus\Budget;
use Papyrus\Style\ComputedStyle;
use Papyrus\Text\Font;

/**
 * Turns the words chosen for each line into a Line: positions, alignment and line height.
 * It is called for the lines of one block in order, as inline boxes may span several.
 */
final class LineComposer
{
    /** @var list<array{box: Box, shift: float, node: ?InlineNode}> Inline boxes open at the current position */
    private array $open = [];

    /** How far the line reaches above and below its baseline */
    private float $above = 0.0;

    private float $below = 0.0;

    public function __construct(
        private readonly TextMeasurer $measurer,
        private readonly ComputedStyle $style,
        private readonly float $width,
        private readonly bool $bidi = false,
    ) {
    }

    /**
     * @param  list<InlineWord>  $words
     * @param  bool  $wrapped  The line ends at a break opportunity rather than a forced break
     * @param  bool  $justify  Spaces may be stretched if the block is justified
     */
    public function compose(array $words, float $indent, bool $wrapped, bool $justify): Line
    {
        $pieces = [];
        foreach ($words as $word) {
            array_push($pieces, ...$word->pieces);
        }
        $this->trim($pieces, $wrapped);
        $base = 0;
        if ($this->bidi) {
            $base = $pieces === [] ? (int) ($this->style->direction === 'rtl') : $pieces[0]->base;
            $this->resetTrailing($pieces, $base);
        }
        $last = $words === [] ? null : $words[count($words) - 1];
        if ($wrapped && $last?->hyphen !== null) {
            $last->hyphen->text .= '-';
        }
        $justify = $justify && $this->style->textAlign === 'justify';

        $this->above = $this->below = -INF;
        $this->extend($this->style, 0.0);
        // Positions are kept as a natural x and the number of spaces before it, for justification.
        /** @var list<array{box: Box, shift: float, x: float, spaces: int, isFirst: bool}> $areas */
        $areas = [];
        $active = [];
        /** @var array<int, array{float, int}> $ends Where the areas closed on this line end */
        $ends = [];
        foreach ($this->open as ['box' => $box, 'shift' => $shift, 'node' => $node]) {
            $this->extend($box->style, $shift);
            if ($node !== null) {
                $node->starts = $node->ends = false;
                $node->items = 0;
                $node->last = -1;
            }
            $active[] = count($areas);
            $areas[] = ['box' => $box, 'shift' => $shift, 'x' => 0.0, 'spaces' => 0, 'isFirst' => false];
        }

        /** @var list<array{box: Box, x: float, width: float, shift: float, text: string, font: ?Font, height: float, spaces: int, own: int, level: int, node: ?InlineNode, before: float, advance: float}> $items */
        $items = [];
        /** @var array{box: Box, font: Font, text: string, shift: float, own: int, level: int, node: ?InlineNode}|null $run */
        $run = null;
        $x = 0.0;
        $spaces = 0;
        $flush = function () use (&$run, &$items, &$x, &$spaces): void {
            if ($run === null) {
                return;
            }
            $width = $this->measurer->width($run['text'], $run['font'], $run['box']->style);
            $items[] = ['box' => $run['box'], 'x' => $x, 'width' => $width, 'shift' => $run['shift'], 'text' => $run['text'],
                'font' => $run['font'], 'height' => 0.0, 'spaces' => $spaces, 'own' => $run['own'],
                'level' => $run['level'], 'node' => $run['node'], 'before' => 0.0, 'advance' => $width];
            $x += $width;
            $spaces += $run['own'];
            $run = null;
        };

        foreach ($pieces as $piece) {
            Budget::check();
            $shift = $this->open === [] ? 0.0 : $this->open[count($this->open) - 1]['shift'];
            switch ($piece->kind) {
                case InlinePieceKind::Text:
                case InlinePieceKind::Space:
                    if ($piece->text === '' || $piece->font === null) {
                        break;
                    }
                    $isSpace = $piece->kind === InlinePieceKind::Space;
                    if ($run !== null && ($run['box'] !== $piece->box || $run['font'] !== $piece->font || $run['level'] !== $piece->level
                        || ($justify && ! $isSpace && $run['own'] > 0))) {
                        $flush();
                    }
                    if ($run === null) {
                        $this->extend($piece->box->style, $shift);
                        // A normal line height also makes room for fallback fonts (CSS Inline 3, 5.3).
                        if ($piece->box->style->lineHeight === null) {
                            $size = $piece->box->style->fontSize;
                            $this->room($piece->font->ascent($size), $piece->font->descent($size), $piece->font->lineGap($size), null, $shift);
                        }
                        $run = ['box' => $piece->box, 'font' => $piece->font, 'text' => '', 'shift' => $shift, 'own' => 0,
                            'level' => $piece->level, 'node' => $this->node()];
                        $this->count($run['node']);
                    }
                    $run['text'] .= $piece->text;
                    $run['own'] += $isSpace ? strlen($piece->text) : 0;
                    break;
                case InlinePieceKind::Open:
                    $flush();
                    $shift += $piece->box->style->baselineShift;
                    $node = null;
                    if ($this->bidi) {
                        $node = new InlineNode($piece->box, $shift, $this->node());
                        $node->start = [$piece->width, $piece->before];
                    }
                    $this->open[] = ['box' => $piece->box, 'shift' => $shift, 'node' => $node];
                    $this->extend($piece->box->style, $shift);
                    $active[] = count($areas);
                    $areas[] = ['box' => $piece->box, 'shift' => $shift, 'x' => $x + $piece->before, 'spaces' => $spaces, 'isFirst' => true];
                    $x += $piece->width;
                    break;
                case InlinePieceKind::Close:
                    $flush();
                    $node = $this->node();
                    if ($node !== null) {
                        $node->end = [$piece->width, $piece->after];
                        $node->ends = true;
                        // A box with nothing in it on this line still has its place among the items.
                        if ($node->items === 0) {
                            $items[] = ['box' => $piece->box, 'x' => $x, 'width' => 0.0, 'shift' => $shift, 'text' => '', 'font' => null,
                                'height' => -1.0, 'spaces' => $spaces, 'own' => 0, 'level' => $piece->level, 'node' => $node, 'before' => 0.0, 'advance' => 0.0];
                            $this->count($node);
                        }
                    }
                    $index = array_pop($active);
                    array_pop($this->open);
                    if ($index !== null) {
                        $ends[$index] = [$x + $piece->width - $piece->after, $spaces];
                    }
                    $x += $piece->width;
                    break;
                case InlinePieceKind::Image:
                    $flush();
                    $shift += $piece->box->style->baselineShift;
                    $this->above = max($this->above, $shift + $piece->marginBottom + $piece->height + $piece->marginTop);
                    $this->below = max($this->below, -$shift);
                    $items[] = ['box' => $piece->box, 'x' => $x + $piece->before, 'width' => $piece->width - $piece->before - $piece->after,
                        'shift' => $shift + $piece->marginBottom, 'text' => '', 'font' => null, 'height' => $piece->height,
                        'spaces' => $spaces, 'own' => 0, 'level' => $piece->level, 'node' => $this->node(), 'before' => $piece->before,
                        'advance' => $piece->width];
                    $this->count($this->node());
                    $x += $piece->width;
                    break;
                case InlinePieceKind::Break:
                    break;
            }
        }
        $flush();

        $free = $this->width - $indent - $x;
        $stretch = $justify && $spaces > 0 && $free > 0 ? $free / $spaces : 0.0;
        $rtl = $base % 2 === 1;
        $offset = $this->offset($indent, $stretch > 0 ? 0.0 : $free, $rtl);
        $baseline = $this->above;

        if ($this->bidi) {
            // Reordering moves items and boxes; their widths and the line's stay the same.
            [$items, $boxes, $x, $spaces] = VisualOrder::arrange($items);
            $areaList = array_map(fn (array $area): InlineBoxArea => $this->area(
                $area['node']->box,
                $offset + $area['x'] + $stretch * $area['spaces'],
                $area['end'] - $area['x'] + $stretch * ($area['endSpaces'] - $area['spaces']),
                $baseline - $area['node']->shift,
                $area['isFirst'],
                $area['isLast'],
                $area['left'],
                $area['right'],
            ), $boxes);
            $items = array_values(array_filter($items, static fn (array $item): bool => $item['height'] >= 0));

            return new Line($this->lineItems($items, $offset, $stretch), $areaList, $this->above + $this->below, $baseline);
        }

        return new Line(
            $this->lineItems($items, $offset, $stretch),
            array_map(function (int $index, array $area) use ($ends, $x, $spaces, $offset, $stretch, $baseline): InlineBoxArea {
                Budget::check();
                [$endX, $endSpaces] = $ends[$index] ?? [$x, $spaces];

                return $this->area(
                    $area['box'],
                    $offset + $area['x'] + $stretch * $area['spaces'],
                    $endX - $area['x'] + $stretch * ($endSpaces - $area['spaces']),
                    $baseline - $area['shift'],
                    $area['isFirst'],
                    isset($ends[$index]),
                );
            }, array_keys($areas), $areas),
            $this->above + $this->below,
            $baseline,
        );
    }

    /**
     * @param  list<array{box: Box, x: float, width: float, shift: float, text: string, font: ?Font, height: float, spaces: int, own: int, level: int, node: ?InlineNode, before: float, advance: float}>  $items
     * @return list<LineItem>
     */
    private function lineItems(array $items, float $offset, float $stretch): array
    {
        return array_map(static fn (array $item): LineItem => new LineItem(
            $item['box'],
            $offset + $item['x'] + $stretch * $item['spaces'],
            $item['width'] + $stretch * $item['own'],
            $item['shift'],
            $item['text'],
            $item['font'],
            $item['height'],
            $item['level'] % 2 === 1,
        ), $items);
    }

    /** Where the content starts, from the left. The indent is at the start of the line. */
    private function offset(float $indent, float $free, bool $rtl): float
    {
        $align = match ($this->style->textAlign) {
            'start', 'justify' => $rtl ? 'right' : 'left',
            'end' => $rtl ? 'left' : 'right',
            '-webkit-center' => 'center',
            default => $this->style->textAlign,
        };
        // A right-to-left line that is too long sticks out on the left, its end.
        if ($rtl) {
            return $free < 0 ? $free : match ($align) {
                'left' => 0.0,
                'center' => $free / 2,
                default => $free,
            };
        }

        return $indent + match ($align) {
            'right' => max(0.0, $free),
            'center' => max(0.0, $free / 2),
            default => 0.0,
        };
    }

    private function node(): ?InlineNode
    {
        return $this->open === [] ? null : $this->open[count($this->open) - 1]['node'];
    }

    /** Counts an item in the boxes that hold it, stopping where that is known already. */
    private function count(?InlineNode $node): void
    {
        for (; $node !== null && $node->items++ === 0; $node = $node->parent);
    }

    /**
     * Rule L1: white space that ends a line goes to the side where the paragraph ends.
     *
     * @param  list<InlinePiece>  $pieces
     */
    private function resetTrailing(array $pieces, int $base): void
    {
        for ($i = count($pieces) - 1; $i >= 0; $i--) {
            $piece = $pieces[$i];
            if ($piece->kind === InlinePieceKind::Space) {
                $piece->level = $base;
            } elseif ($piece->kind === InlinePieceKind::Image || ($piece->kind === InlinePieceKind::Text && $piece->text !== '')) {
                return;
            }
        }
    }

    /**
     * Removes collapsible spaces at the end of a line, and preserved ones that hang at a wrap.
     *
     * @param  list<InlinePiece>  $pieces
     */
    private function trim(array $pieces, bool $wrapped): void
    {
        for ($i = count($pieces) - 1; $i >= 0; $i--) {
            $piece = $pieces[$i];
            if ($piece->kind === InlinePieceKind::Space) {
                $mode = $piece->box->style->whiteSpace;
                if ($mode === 'pre' || ($mode === 'pre-wrap' && ! $wrapped)) {
                    return;
                }
                $piece->text = '';
                $piece->width = 0.0;
            } elseif ($piece->kind === InlinePieceKind::Image || ($piece->kind === InlinePieceKind::Text && $piece->text !== '')) {
                return;
            }
        }
    }

    /** Makes room for the line-height of a style around a baseline raised by $shift (CSS 2.2 section 10.8). */
    private function extend(ComputedStyle $style, float $shift): void
    {
        [$ascent, $descent, $gap] = $this->measurer->metrics($style);
        $this->room($ascent, $descent, $gap, $style->lineHeight, $shift);
    }

    /** Half-leading goes on both sides; a normal line height (null) has the font's line gap as leading. */
    private function room(float $ascent, float $descent, float $gap, ?float $lineHeight, float $shift): void
    {
        $leading = $lineHeight === null ? $gap / 2 : ($lineHeight - $ascent - $descent) / 2;
        $this->above = max($this->above, $shift + $ascent + $leading);
        $this->below = max($this->below, $descent + $leading - $shift);
    }

    private function area(Box $box, float $x, float $width, float $baseline, bool $isFirst, bool $isLast, ?bool $left = null, ?bool $right = null): InlineBoxArea
    {
        $style = $box->style;
        [$ascent, $descent] = $this->measurer->metrics($style);
        $top = $style->borderTopWidth + $style->paddingTop->resolve($this->width);
        $bottom = $style->borderBottomWidth + $style->paddingBottom->resolve($this->width);

        return new InlineBoxArea($box, $x, $baseline - $ascent - $top, $width, $top + $ascent + $descent + $bottom, $isFirst, $isLast,
            $left, $right, $this->bidi);
    }
}
