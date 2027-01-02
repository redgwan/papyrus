<?php

declare(strict_types=1);

namespace Papyrus\Layout;

use Papyrus\Budget;
use Papyrus\Style\ComputedStyle;
use Papyrus\Text\Bidi\Bidi;
use Papyrus\Text\Font;

/**
 * Turns the words chosen for each line into a Line: positions, alignment and line height.
 * It is called for the lines of one block in order, as inline boxes may span several.
 */
final class LineComposer
{
    /** @var list<array{box: Box, shift: float}> Inline boxes open at the current position */
    private array $open = [];

    /** How far the line reaches above and below its baseline */
    private float $above = 0.0;

    private float $below = 0.0;

    /** Where the current line starts in the block, and its width */
    private float $lineLeft = 0.0;

    private float $lineWidth = 0.0;

    /** @var list<array{int, float, float, string}> Items to align with the top or bottom of the line: key, height with margins, bottom margin, which */
    private array $aligned = [];

    public function __construct(
        private readonly TextMeasurer $measurer,
        private readonly ComputedStyle $style,
        private readonly float $width,
    ) {
    }

    /** @param list<Box> $boxes The block and the inline boxes open where the next line starts */
    public function goOnIn(array $boxes): void
    {
        $this->open = [];
        $shift = 0.0;
        foreach (array_slice($boxes, 1) as $box) {
            $shift += $box->style->baselineShift;
            $this->open[] = ['box' => $box, 'shift' => $shift];
        }
    }

    /**
     * @param  list<InlineWord>  $words
     * @param  bool  $wrapped  The line ends at a break opportunity rather than a forced break
     * @param  bool  $justify  Spaces may be stretched if the block is justified
     * @param  LineRoom|null  $room  When it is not the whole width
     */
    public function compose(array $words, float $indent, bool $wrapped, bool $justify, ?LineRoom $room = null): Line
    {
        $this->lineLeft = $room->left ?? 0.0;
        $this->lineWidth = $room->width ?? $this->width;
        $pieces = [];
        foreach ($words as $word) {
            array_push($pieces, ...$word->pieces);
        }
        $this->trim($pieces, $wrapped);
        $last = $words === [] ? null : $words[count($words) - 1];
        if ($wrapped && $last?->hyphen !== null) {
            $last->hyphen->text .= '-';
        }
        $justify = $justify && $this->style->textAlign === 'justify';

        $this->above = $this->below = -INF;
        $this->aligned = [];
        $this->extend($this->style, 0.0);
        $first = $pieces[0] ?? null;
        if ($first !== null && $first->level !== null) {
            return $this->reordered($pieces, $indent, $justify, $first->base);
        }
        // Positions are kept as a natural x and the number of spaces before it, for justification.
        /** @var list<array{box: Box, shift: float, x: float, spaces: int, isFirst: bool}> $areas */
        $areas = [];
        $active = [];
        /** @var array<int, array{float, int}> $ends Where the areas closed on this line end */
        $ends = [];
        foreach ($this->open as ['box' => $box, 'shift' => $shift]) {
            $this->extend($box->style, $shift);
            $active[] = count($areas);
            $areas[] = ['box' => $box, 'shift' => $shift, 'x' => 0.0, 'spaces' => 0, 'isFirst' => false];
        }

        /** @var list<array{box: Box, x: float, width: float, shift: float, text: string, font: ?Font, height: float, spaces: int, own: int}> $items */
        $items = [];
        /** @var array{box: Box, font: Font, text: string, shift: float, own: int}|null $run */
        $run = null;
        $x = 0.0;
        $spaces = 0;
        // The last text of the line, after whose last character there is no gap to widen
        $final = $justify ? $this->lastText($pieces) : null;
        $flush = function () use (&$run, &$items, &$x, &$spaces): void {
            if ($run === null) {
                return;
            }
            $width = $this->measurer->width($run['text'], $run['font'], $run['box']->style);
            $items[] = ['box' => $run['box'], 'x' => $x, 'width' => $width, 'shift' => $run['shift'], 'text' => $run['text'],
                'font' => $run['font'], 'height' => 0.0, 'spaces' => $spaces, 'own' => $run['own']];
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
                    // Chinese and Japanese have no spaces: a justified line also grows after each
                    // of their characters, which then is an item of its own.
                    $parts = $justify && ! $isSpace ? $this->characters($piece->text) : [$piece->text];
                    foreach ($parts as $n => $part) {
                        if ($run !== null && ($run['box'] !== $piece->box || $run['font'] !== $piece->font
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
                            $run = ['box' => $piece->box, 'font' => $piece->font, 'text' => '', 'shift' => $shift, 'own' => 0];
                        }
                        $run['text'] .= $part;
                        $run['own'] += $isSpace ? strlen($part) : 0;
                        if ($justify && ! $isSpace && ($piece !== $final || $n < count($parts) - 1)
                            && preg_match('/'.InlineCollector::WIDE.'\p{M}*$/uD', $part) === 1) {
                            $run['own'] = 1;
                            $flush();
                        }
                    }
                    break;
                case InlinePieceKind::Open:
                    $flush();
                    $shift += $piece->box->style->baselineShift;
                    $this->open[] = ['box' => $piece->box, 'shift' => $shift];
                    $this->extend($piece->box->style, $shift);
                    $active[] = count($areas);
                    $areas[] = ['box' => $piece->box, 'shift' => $shift, 'x' => $x + $piece->before, 'spaces' => $spaces, 'isFirst' => true];
                    $x += $piece->width;
                    break;
                case InlinePieceKind::Close:
                    $flush();
                    $index = array_pop($active);
                    array_pop($this->open);
                    if ($index !== null) {
                        $ends[$index] = [$x + $piece->width - $piece->after, $spaces];
                    }
                    $x += $piece->width;
                    break;
                case InlinePieceKind::Image:
                    $flush();
                    $items[] = ['box' => $piece->box, 'x' => $x + $piece->before, 'width' => $piece->width - $piece->before - $piece->after,
                        'shift' => $this->replaced($piece, $shift, count($items)), 'text' => '', 'font' => null, 'height' => $piece->height,
                        'spaces' => $spaces, 'own' => 0, 'fragment' => $piece instanceof AtomicPiece ? $piece->fragment : null];
                    $x += $piece->width;
                    break;
                case InlinePieceKind::Place:
                    $flush();
                    $items[] = ['box' => $piece->box, 'x' => $x, 'width' => 0.0, 'shift' => $shift, 'text' => '', 'font' => null,
                        'height' => 0.0, 'spaces' => $spaces, 'own' => 0];
                    break;
                case InlinePieceKind::Break:
                    break;
            }
        }
        $flush();
        foreach ($this->align() as $i => $shift) {
            if (isset($items[$i])) {
                $items[$i]['shift'] = $shift;
            }
        }

        $free = $this->lineWidth - $indent - $x;
        $stretch = $this->stretch($justify, $free, $spaces);
        $offset = $this->offset($stretch !== 0.0 ? 0.0 : $free, $indent, $this->style->direction === 'rtl');
        $baseline = $this->above;

        return new Line(
            array_map(static fn (array $item): LineItem => isset($item['fragment'])
                ? new AtomicItem($item['box'], $offset + $item['x'] + $stretch * $item['spaces'], $item['width'], $item['shift'], $item['height'], $item['fragment'])
                : new LineItem(
                    $item['box'],
                    $offset + $item['x'] + $stretch * $item['spaces'],
                    $item['width'] + $stretch * $item['own'],
                    $item['shift'],
                    $item['text'],
                    $item['font'],
                    $item['height'],
                ), $items),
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
     * Makes room for a picture or inline-block and says how far its bottom border edge is above
     * the baseline. One aligned with the top or bottom of the line is placed by align().
     *
     * @param  float  $shift  Of the box it stands in
     * @param  int  $key  Under which align() answers
     */
    private function replaced(InlinePiece $piece, float $shift, int $key): float
    {
        $style = $piece->box->style;
        $drop = $piece instanceof AtomicPiece && $piece->drop !== null ? $piece->drop : -$piece->marginBottom;
        if ($style->verticalAlign === 'baseline') {
            $shift += $style->baselineShift;
            $this->above = max($this->above, $shift - $drop + $piece->height + $piece->marginTop);
            $this->below = max($this->below, $drop + $piece->marginBottom - $shift);

            return $shift - $drop;
        }
        $height = $piece->marginTop + $piece->height + $piece->marginBottom;
        if ($style->verticalAlign === 'top' || $style->verticalAlign === 'bottom') {
            $this->aligned[$key] = [$key, $height, $piece->marginBottom, $style->verticalAlign];

            return $shift + $piece->marginBottom;
        }
        $around = $this->open === [] ? $this->style : $this->open[count($this->open) - 1]['box']->style;
        [$ascent, $descent] = $this->measurer->metrics($around);
        // Where the bottom margin edge stands above the baseline
        $bottom = match ($style->verticalAlign) {
            // Half the x-height, taken as a quarter of the font size, above the baseline
            'middle' => $shift + $around->fontSize / 4 - $height / 2,
            'text-top' => $shift + $ascent - $height,
            default => $shift - $descent,
        };
        $this->above = max($this->above, $bottom + $height);
        $this->below = max($this->below, -$bottom);

        return $bottom + $piece->marginBottom;
    }

    /**
     * Places what is aligned with the top or bottom of the line, which is as high as the rest
     * needs, or as the highest of these (CSS 2.2, 10.8).
     *
     * @return array<int, float> By key: how far the bottom border edge is above the baseline
     */
    private function align(): array
    {
        foreach ($this->aligned as [, $height, , $side]) {
            $more = $height - $this->above - $this->below;
            if ($more > 0) {
                if ($side === 'top') {
                    $this->below += $more;
                } else {
                    $this->above += $more;
                }
            }
        }
        $shifts = [];
        foreach ($this->aligned as [$key, $height, $margin, $side]) {
            $shifts[$key] = ($side === 'top' ? $this->above - $height : -$this->below) + $margin;
        }

        return $shifts;
    }

    /** @param list<InlinePiece> $pieces */
    private function lastText(array $pieces): ?InlinePiece
    {
        for ($i = count($pieces) - 1; $i >= 0; $i--) {
            if ($pieces[$i]->kind === InlinePieceKind::Image || $pieces[$i]->text !== '') {
                return $pieces[$i];
            }
        }

        return null;
    }

    /**
     * A text cut after each of its East Asian wide characters and the marks on it.
     *
     * @return list<string>
     */
    private function characters(string $text): array
    {
        if (preg_match('/'.InlineCollector::WIDE.'/u', $text) !== 1) {
            return [$text];
        }

        return preg_split('/(?<='.InlineCollector::WIDE.')(?!\p{M})/u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [$text];
    }

    /**
     * How much each space of a justified line, and each gap between CJK characters, grows. Words drawn on their own lose what a font
     * kerns across spaces, so a line may be slightly too long, and its spaces then shrink.
     */
    private function stretch(bool $justify, float $free, int $spaces): float
    {
        return $justify && $spaces > 0 && ($free > 0 || $free > -$this->style->fontSize) ? $free / $spaces : 0.0;
    }

    /**
     * Where a line with $free room left starts. The text indent is at the start of the line, and
     * a line that is too long sticks out at its end.
     */
    private function offset(float $free, float $indent, bool $rtl): float
    {
        $align = $this->style->textAlign;
        $side = match ($align) {
            'center', '-webkit-center' => 'center',
            'left', '-webkit-left' => 'left',
            'right', '-webkit-right' => 'right',
            'end' => $rtl ? 'left' : 'right',
            default => $rtl ? 'right' : 'left',
        };
        $from = $this->lineLeft + ($rtl ? 0.0 : $indent);

        return $from + match ($side) {
            'right' => $rtl ? $free : max(0.0, $free),
            'center' => $rtl && $free < 0 ? $free : max(0.0, $free / 2),
            default => $rtl ? min(0.0, $free) : 0.0,
        };
    }

    /**
     * A line with right-to-left content: its runs are put in visual order (rule L2), and an
     * inline element whose content no longer stays together gets a box for each part.
     *
     * @param  list<InlinePiece>  $pieces
     * @param  int  $base  Level of the paragraph
     */
    private function reordered(array $pieces, float $indent, bool $justify, int $base): Line
    {
        // Trailing white space goes to the level of the paragraph (rule L1).
        for ($i = count($pieces) - 1; $i >= 0; $i--) {
            $kind = $pieces[$i]->kind;
            if ($kind === InlinePieceKind::Image || ($kind === InlinePieceKind::Text && $pieces[$i]->text !== '')) {
                break;
            }
            if ($kind === InlinePieceKind::Space) {
                $pieces[$i]->level = $base;
            }
        }

        [$runs, $elements] = $this->visualRuns($pieces, $justify, $base);
        $levels = [];
        $x = 0.0;
        $spaces = 0;
        foreach ($runs as $run) {
            $levels[] = $run->level;
            $x += $run->width;
            $spaces += $run->spaces;
        }
        /** @var list<VisualRun> $ordered */
        $ordered = array_map(static fn (int $i): VisualRun => $runs[$i], Bidi::order($levels));
        // An element may be in several places now. Count them, to know the first and the last.
        $previous = [];
        foreach ($ordered as $run) {
            foreach ($run->chain as $depth => $element) {
                if (($previous[$depth] ?? null) !== $element) {
                    $element->parts++;
                }
            }
            $previous = $run->chain;
        }
        foreach ($elements as $element) {
            $x += ($element->start->width ?? 0.0) + ($element->end->width ?? 0.0);
        }
        $shifts = $this->align();
        $free = $this->lineWidth - $indent - $x;
        $stretch = $this->stretch($justify, $free, $spaces);
        $x = $this->offset($stretch !== 0.0 ? 0.0 : $free, $indent, ($base & 1) === 1);
        $baseline = $this->above;

        $items = [];
        /** @var list<array{VisualElement, float, float, bool, bool}> $areas element, left, right, left edge, right edge */
        $areas = [];
        /** @var list<int> $current Areas of the elements around the position, outermost first */
        $current = [];
        $previous = [];
        foreach ([...$ordered, null] as $run) {
            Budget::check();
            $next = $run === null ? [] : $run->chain;
            for ($common = 0; isset($previous[$common], $next[$common]) && $previous[$common] === $next[$common]; $common++);
            for ($depth = count($previous) - 1; $depth >= $common; $depth--) {
                $element = $previous[$depth];
                $area = (int) array_pop($current);
                $side = $element->placed === $element->parts ? $element->side(true) : null;
                $areas[$area] = [$element, $areas[$area][1], $x + ($side[1] ?? 0.0), $areas[$area][3], $side !== null];
                $x += ($side[0] ?? 0.0) + ($side[1] ?? 0.0);
            }
            for ($depth = $common, $deepest = count($next); $depth < $deepest; $depth++) {
                $element = $next[$depth];
                $side = ++$element->placed === 1 ? $element->side(false) : null;
                $x += $side[0] ?? 0.0;
                $current[] = count($areas);
                $areas[] = [$element, $x, $x, $side !== null, false];
                $x += $side[1] ?? 0.0;
            }
            $previous = $next;
            if ($run === null) {
                break;
            }
            $width = $run->width + $stretch * $run->spaces;
            $image = $run->image;
            if ($image !== null) {
                $shift = $run->aligned === null ? $run->shift : $shifts[$run->aligned] ?? $run->shift;
                $items[] = $image instanceof AtomicPiece && $image->fragment !== null
                    ? new AtomicItem($run->box, $x + $image->before, $width - $image->before - $image->after, $shift, $image->height, $image->fragment)
                    : new LineItem($run->box, $x + $image->before, $width - $image->before - $image->after, $shift, '', null, $image->height);
            } elseif ($run->box->kind === BoxKind::Positioned) {
                // Its direction says which of its edges stands here.
                $items[] = new LineItem($run->box, $x, 0.0, $run->shift, rtl: ($run->level & 1) === 1);
            } elseif ($run->font !== null) {
                $items[] = new LineItem($run->box, $x, $width, $run->shift, $run->text, $run->font, 0.0, ($run->level & 1) === 1);
            }
            $x += $width;
        }

        $boxes = [];
        foreach ($areas as [$element, $from, $to, $left, $right]) {
            $rtl = $element->box->style->direction === 'rtl';
            $boxes[] = $this->area(
                $element->box,
                $from,
                $to - $from,
                $baseline - $element->shift,
                $rtl ? $right : $left,
                $rtl ? $left : $right,
                $left,
                $right,
                $element->parts > 1,
            );
        }

        return new Line($items, $boxes, $this->above + $this->below, $baseline);
    }

    /**
     * The content of a line in logical order, and the inline elements on it. Also finds the
     * height of the line and which elements stay open for the next one.
     *
     * @param  list<InlinePiece>  $pieces
     * @return array{list<VisualRun>, list<VisualElement>}
     */
    private function visualRuns(array $pieces, bool $justify, int $base): array
    {
        $elements = [];
        /** @var list<VisualElement> $chain */
        $chain = [];
        foreach ($this->open as ['box' => $box, 'shift' => $shift]) {
            $this->extend($box->style, $shift);
            $elements[] = $chain[] = new VisualElement($box, $shift);
        }

        $runs = [];
        $run = null;
        $add = function (VisualRun $new) use (&$runs): void {
            $runs[] = $new;
            foreach ($new->chain as $element) {
                $element->used = true;
            }
        };
        $flush = function () use (&$run, $add): void {
            /** @var VisualRun|null $run */
            if ($run !== null && $run->font !== null) {
                $run->width = $this->measurer->width($run->text, $run->font, $run->box->style);
                $add($run);
            }
            $run = null;
        };
        foreach ($pieces as $piece) {
            Budget::check();
            $last = $chain === [] ? null : $chain[count($chain) - 1];
            $shift = $last->shift ?? 0.0;
            $level = $piece->level ?? $base;
            switch ($piece->kind) {
                case InlinePieceKind::Text:
                case InlinePieceKind::Space:
                    if ($piece->text === '' || $piece->font === null) {
                        break;
                    }
                    $isSpace = $piece->kind === InlinePieceKind::Space;
                    // A justified line grows its spaces on the right of a run. From right to left the
                    // space after a word is drawn on its left, so there it is a run of its own.
                    if ($run !== null && ($run->box !== $piece->box || $run->font !== $piece->font || $run->level !== $level
                        || ($justify && ($isSpace ? $run->spaces === 0 && ($level & 1) === 1 : $run->spaces > 0)))) {
                        $flush();
                    }
                    if ($run === null) {
                        $this->extend($piece->box->style, $shift);
                        $run = new VisualRun($piece->box, $chain, $level, $shift, $piece->font);
                    }
                    $run->text .= $piece->text;
                    $run->spaces += $isSpace ? strlen($piece->text) : 0;
                    break;
                case InlinePieceKind::Open:
                    $flush();
                    $shift += $piece->box->style->baselineShift;
                    $this->open[] = ['box' => $piece->box, 'shift' => $shift];
                    $this->extend($piece->box->style, $shift);
                    $elements[] = $chain[] = new VisualElement($piece->box, $shift, $piece);
                    break;
                case InlinePieceKind::Close:
                    $flush();
                    if ($last !== null) {
                        // Content, if only of no width, keeps the element's edges in place.
                        if (! $last->used) {
                            $add(new VisualRun($last->box, $chain, $level));
                        }
                        $last->end = $piece;
                        array_pop($chain);
                        array_pop($this->open);
                    }
                    break;
                case InlinePieceKind::Image:
                    $flush();
                    $at = count($this->aligned);
                    $image = new VisualRun($piece->box, $chain, $level, $this->replaced($piece, $shift, $at), image: $piece);
                    $image->width = $piece->width;
                    $image->aligned = count($this->aligned) > $at ? $at : null;
                    $add($image);
                    break;
                case InlinePieceKind::Place:
                    $flush();
                    $add(new VisualRun($piece->box, $chain, $level, $shift));
                    break;
                case InlinePieceKind::Break:
                    break;
            }
        }
        $flush();
        // Elements that go on to the next line without content on this one.
        $last = $chain === [] ? null : $chain[count($chain) - 1];
        if ($last !== null && ! $last->used) {
            $add(new VisualRun($last->box, $chain, $base));
        }

        return [$runs, $elements];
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

    private function area(
        Box $box,
        float $x,
        float $width,
        float $baseline,
        bool $isFirst,
        bool $isLast,
        ?bool $leftEdge = null,
        ?bool $rightEdge = null,
        bool $split = false,
    ): InlineBoxArea {
        $style = $box->style;
        [$ascent, $descent] = $this->measurer->metrics($style);
        $top = $style->borderTopWidth + $style->paddingTop->resolve($this->width);
        $bottom = $style->borderBottomWidth + $style->paddingBottom->resolve($this->width);

        return new InlineBoxArea($box, $x, $baseline - $ascent - $top, $width, $top + $ascent + $descent + $bottom, $isFirst, $isLast, $leftEdge, $rightEdge, $split);
    }
}
