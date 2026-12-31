<?php

declare(strict_types=1);

namespace Papyrus\Paged;

use Papyrus\Css\Content;
use Papyrus\Css\Declaration;
use Papyrus\Css\InvalidValue;
use Papyrus\Css\RunningElement;
use Papyrus\Css\Token;
use Papyrus\Css\Tokenizer;
use Papyrus\Css\Values;
use Papyrus\Budget;
use Papyrus\Diagnostics\Warnings;
use Papyrus\Layout\Box;
use Papyrus\Layout\BoxKind;
use Papyrus\Layout\BoxNotes;
use Papyrus\Layout\Floats;
use Papyrus\Layout\Fragment;
use Papyrus\Layout\InlineLayout;
use Papyrus\Limits;
use Papyrus\Paint\Page;
use Papyrus\Style\ComputedStyle;
use Papyrus\Style\CounterFormat;
use Papyrus\Style\Length;

/**
 * The sixteen margin boxes of CSS Paged Media 3. Each is an ordinary box tree, laid out in
 * the rectangle it is given in the page margins.
 *
 * Sizes follow section 5.3: the three boxes of a side share its length by their content,
 * with the centre one kept centred; in the other direction, and in the corners, a box fills
 * the margin unless it has a size, and then auto margins take up the rest. Without them the
 * box stays next to the page area.
 *
 * @phpstan-type Spec array{style: ComputedStyle, content: list<list<Token>>, align: float}
 * @phpstan-type Dimension array{float|null, float|null, float, float|null, float, float|null}
 * @phpstan-type Item array{float, float, float|null}
 */
final class MarginBoxes
{
    /** name => [text-align, vertical-align] as in the specification's table */
    private const array DEFAULTS = [
        'top-left-corner' => ['right', 'middle'], 'top-left' => ['left', 'middle'], 'top-center' => ['center', 'middle'],
        'top-right' => ['right', 'middle'], 'top-right-corner' => ['left', 'middle'],
        'bottom-left-corner' => ['right', 'middle'], 'bottom-left' => ['left', 'middle'], 'bottom-center' => ['center', 'middle'],
        'bottom-right' => ['right', 'middle'], 'bottom-right-corner' => ['left', 'middle'],
        'left-top' => ['center', 'top'], 'left-middle' => ['center', 'middle'], 'left-bottom' => ['center', 'bottom'],
        'right-top' => ['center', 'top'], 'right-middle' => ['center', 'middle'], 'right-bottom' => ['center', 'bottom'],
    ];

    private const array ALIGN = ['top' => 0.0, 'middle' => 0.5, 'bottom' => 1.0];

    /** Layouts kept, of which a page needs at most two for each margin box */
    private const int MAX_MEMO = 400;

    /** @var \WeakMap<PageStyle, array<string, Spec>> */
    private \WeakMap $specs;

    /** @var array<string, array{list<mixed>, mixed}> The last result for each box, and what it came from */
    private array $memo = [];

    public function __construct(
        private readonly Styler $styler,
        private readonly InlineLayout $inline,
        private readonly Stamp $stamp,
        private readonly Warnings $warnings,
        private readonly Limits $limits = new Limits(),
    ) {
        $this->specs = new \WeakMap;
    }

    /** Whether any box of this kind of page shows counter(pages). */
    public function usesPageCount(PageStyle $style): bool
    {
        $used = false;
        foreach ($this->specs($style) as $spec) {
            $this->content($spec, static function (string $name) use (&$used): string {
                $used = $used || $name === 'pages';

                return '';
            });
        }

        return $used;
    }

    /** @return string|null The list style in which a box shows the page number, if one does */
    public function paint(PageStyle $style, int $number, int $total, Page $page, ?PageMarks $marks = null): ?string
    {
        Budget::check();
        $shown = null;
        $counter = function (string $name, string $format) use ($number, $total, $marks, &$shown): string {
            if ($name !== 'page' && $name !== 'pages') {
                $this->warnings->add("Margin boxes know the counters \"page\" and \"pages\" only, not \"$name\"; use string-set");
            }

            if ($name === 'page' && $format === '') {
                $format = $marks?->format() ?? '';
            }
            $shown ??= $name === 'page' && $format !== 'none' ? $format : null;

            return CounterFormat::format(match ($name) {
                'page' => $number, 'pages' => $total, default => 0,
            }, $format);
        };
        $string = static function (string $name, string $keyword) use ($marks): string {
            $value = $marks?->value('string', $name, $keyword);

            return is_string($value) ? $value : '';
        };
        $boxes = [];
        foreach ($this->specs($style) as $name => $spec) {
            $text = $this->content($spec, $counter, $string);
            if ($text instanceof RunningElement) {
                $element = $marks?->value('running', $text->name, $text->keyword);
                $text = $element instanceof Box ? $element : null;
            }
            if ($text !== null) {
                $boxes[$name] = [$spec, $text];
            }
        }
        if ($boxes === []) {
            return $shown;
        }

        [$top, $right, $bottom, $left] = [$style->marginTop, $style->marginRight, $style->marginBottom, $style->marginLeft];
        $across = $style->width - $left - $right;
        $down = $style->height - $top - $bottom;
        $farX = $style->width - $right;
        $farY = $style->height - $bottom;
        foreach ([
            'top-left-corner' => [0.0, 0.0, $left, $top, true, true],
            'top-right-corner' => [$farX, 0.0, $right, $top, false, true],
            'bottom-left-corner' => [0.0, $farY, $left, $bottom, true, false],
            'bottom-right-corner' => [$farX, $farY, $right, $bottom, false, false],
        ] as $name => [$x, $y, $width, $height, $isLeft, $isTop]) {
            if (isset($boxes[$name])) {
                [$spec, $text] = $boxes[$name];
                [$dx, $w] = self::fixed(self::dimension($spec['style'], true, $width), $width, $isLeft);
                [$dy, $h] = self::fixed(self::dimension($spec['style'], false, $height), $height, $isTop);
                $this->draw($name, $spec, $text, $page, $x + $dx, $y + $dy, $w, $h, $width, $height);
            }
        }
        foreach ([['top', 0.0, $top, true], ['bottom', $farY, $bottom, false]] as [$side, $y, $height, $isTop]) {
            $group = [$boxes["$side-left"] ?? null, $boxes["$side-center"] ?? null, $boxes["$side-right"] ?? null];
            $dimensions = $items = [];
            foreach ($group as $i => $box) {
                if ($box !== null) {
                    $dimensions[$i] = self::dimension($box[0]['style'], true, $across);
                    $items[$i] = $this->memo(
                        self::slot("$side$i width", $box[0]),
                        [$box[0]['style'], $box[1], $across, $height],
                        fn (): array => $this->widths($box[0], $box[1], $dimensions[$i], $across, $height),
                    );
                }
            }
            foreach (self::along($items, $dimensions, $across) as $i => [$start, $w]) {
                [$spec, $text] = $group[$i] ?? throw new \LogicException();
                [$dy, $h] = self::fixed(self::dimension($spec['style'], false, $height), $height, $isTop);
                $this->draw("$side$i", $spec, $text, $page, $left + $start, $y + $dy, $w, $h, $across, $height);
            }
        }
        foreach ([['left', 0.0, $left, true], ['right', $farX, $right, false]] as [$side, $x, $width, $isLeft]) {
            $group = [$boxes["$side-top"] ?? null, $boxes["$side-middle"] ?? null, $boxes["$side-bottom"] ?? null];
            $dimensions = $items = $horizontal = [];
            foreach ($group as $i => $box) {
                if ($box !== null) {
                    $horizontal[$i] = self::fixed(self::dimension($box[0]['style'], true, $width), $width, $isLeft);
                    $dimensions[$i] = self::dimension($box[0]['style'], false, $down);
                    $items[$i] = $this->memo(
                        self::slot("$side$i height", $box[0]),
                        [$box[0]['style'], $box[1], $horizontal[$i][1], $width, $down],
                        fn (): array => $this->heights($box[0], $box[1], $dimensions[$i], $horizontal[$i][1], $width, $down),
                    );
                }
            }
            foreach (self::along($items, $dimensions, $down) as $i => [$start, $h]) {
                [$spec, $text] = $group[$i] ?? throw new \LogicException();
                [$dx, $w] = $horizontal[$i] ?? throw new \LogicException();
                $this->draw("$side$i", $spec, $text, $page, $x + $dx, $top + $start, $w, $h, $width, $down);
            }
        }

        return $shown;
    }

    /** @return array<string, Spec> */
    private function specs(PageStyle $page): array
    {
        if (isset($this->specs[$page])) {
            return $this->specs[$page];
        }
        $specs = [];
        foreach (self::DEFAULTS as $name => [$textAlign, $verticalAlign]) {
            $declarations = $page->marginBoxes[$name] ?? [];
            $content = [];
            $align = [];
            $rest = [self::declaration('text-align', $textAlign)];
            foreach ($declarations as $declaration) {
                if ($declaration->name === 'content') {
                    $content[] = $declaration;
                } elseif (str_starts_with($declaration->name, 'counter-')) {
                    $this->warnings->add("Ignored \"{$declaration->name}\" in @$name: change the \"page\" counter on @page or an element");
                } elseif ($declaration->name === 'vertical-align') {
                    $align[] = $declaration;
                } else {
                    $rest[] = $declaration;
                }
            }
            if ($content === []) {
                continue;
            }
            $style = self::with($this->styler->compute($rest, $page->style), ['display' => 'block']);
            $vertical = self::ALIGN[$verticalAlign];
            foreach (self::strongestFirst($align) as $declaration) {
                $keyword = Values::keyword($this->substitute($declaration, $style) ?? []);
                if (isset(self::ALIGN[$keyword ?? ''])) {
                    $vertical = self::ALIGN[$keyword];
                    break;
                }
                $this->warnings->add("Ignored unsupported \"vertical-align\" in @$name");
            }
            $values = [];
            foreach (self::strongestFirst($content) as $declaration) {
                $value = $this->substitute($declaration, $style);
                if ($value !== null) {
                    $values[] = $value;
                }
            }
            $specs[$name] = ['style' => $style, 'content' => $values, 'align' => $vertical];
        }
        $this->specs[$page] = $specs;

        return $specs;
    }

    /**
     * The first valid value wins.
     *
     * @param  Spec  $spec
     * @param  \Closure(string, string): string  $counter
     * @param  (\Closure(string, string): string)|null  $string
     */
    private function content(array $spec, \Closure $counter, ?\Closure $string = null): string|RunningElement|null
    {
        foreach ($spec['content'] as $value) {
            try {
                $text = Content::evaluate($value, $this->warnings, $counter, $string, $this->limits->maxMarginContent);
                if (is_string($text) && strlen($text) > $this->limits->maxMarginContent) {
                    $this->warnings->add('Cut margin box text that is too long (Limits::$maxMarginContent)');
                    $text = mb_strcut($text, 0, max(0, $this->limits->maxMarginContent), 'UTF-8');
                }

                return $text;
            } catch (InvalidValue) {
                $this->warnings->add('Ignored invalid margin box content: '.mb_strimwidth(Tokenizer::serialize($value), 0, 60, '...', 'UTF-8'));
            }
        }

        return null;
    }

    /**
     * One direction of a box, with percentages of the containing block resolved: the start and
     * end margins (null is auto), borders and padding, and the border-box size, minimum and maximum.
     *
     * @return Dimension
     */
    private static function dimension(ComputedStyle $style, bool $horizontal, float $base): array
    {
        [$first, $last, $size, $min, $max] = $horizontal
            ? [$style->marginLeft, $style->marginRight, $style->width, $style->minWidth, $style->maxWidth]
            : [$style->marginTop, $style->marginBottom, $style->height, $style->minHeight, $style->maxHeight];
        $edges = $horizontal
            ? $style->borderLeftWidth + $style->borderRightWidth + $style->paddingLeft->resolve($base) + $style->paddingRight->resolve($base)
            : $style->borderTopWidth + $style->borderBottomWidth + $style->paddingTop->resolve($base) + $style->paddingBottom->resolve($base);
        $outer = static fn (?Length $length): ?float => $length === null ? null
            : ($style->borderBox ? max($edges, $length->resolve($base)) : $edges + $length->resolve($base));

        return [$first?->resolve($base), $last?->resolve($base), $edges, $outer($size), (float) $outer($min), $outer($max)];
    }

    /**
     * Where a box sits across a page margin, or in either direction of a corner (section 5.3.3).
     *
     * @param  Dimension  $dimension
     * @param  bool  $areaAfter  The page area follows the margin, as at the top and the left
     * @return array{float, float} offset and size of the border box
     */
    private static function fixed(array $dimension, float $length, bool $areaAfter): array
    {
        [$first, $last, $edges, $size, $min, $max] = $dimension;
        $solve = static function (?float $size) use ($first, $last, $edges, $length, $areaAfter): array {
            if ($size === null) {
                return [$first ?? 0.0, max($edges, $length - ($first ?? 0.0) - ($last ?? 0.0))];
            }
            [$a, $b] = [$first, $last];
            if ($size + ($a ?? 0.0) + ($b ?? 0.0) > $length) {
                [$a, $b] = [$a ?? 0.0, $b ?? 0.0];
            }
            // Over-constrained: the margin away from the page area gives way.
            if ($a !== null && $b !== null) {
                [$a, $b] = $areaAfter ? [null, $b] : [$a, null];
            }

            return [$a ?? ($b === null ? ($length - $size) / 2 : $length - $size - $b), $size];
        };
        $result = $solve($size);
        if ($max !== null && $result[1] > $max) {
            $result = $solve($max);
        }

        return $result[1] < $min ? $solve($min) : $result;
    }

    /**
     * The boxes of one side along its length (section 5.3.2).
     *
     * @param  array<int, Item>  $items  by position: 0 start, 1 centre, 2 end
     * @param  array<int, Dimension>  $dimensions
     * @return array<int, array{float, float}> offset and size of each border box
     */
    private static function along(array $items, array $dimensions, float $length): array
    {
        $sizes = self::share($items, $length);
        foreach ([[5, 1], [4, -1]] as [$limit, $sign]) {
            $changed = false;
            foreach ($dimensions as $i => $dimension) {
                if ($dimension[$limit] === null) {
                    continue;
                }
                $outer = $dimension[$limit] + ($dimension[0] ?? 0.0) + ($dimension[1] ?? 0.0);
                if (($sizes[$i] - $outer) * $sign > 0.001) {
                    $items[$i] = [$outer, $outer, $outer];
                    $changed = true;
                }
            }
            $sizes = $changed ? self::share($items, $length) : $sizes;
        }
        $result = [];
        foreach ($dimensions as $i => [$first, $last]) {
            $start = [0.0, ($length - $sizes[$i]) / 2, $length - $sizes[$i]][$i];
            $result[$i] = [$start + ($first ?? 0.0), $sizes[$i] - ($first ?? 0.0) - ($last ?? 0.0)];
        }

        return $result;
    }

    /**
     * @param  array<int, Item>  $items
     * @return array<int, float> outer sizes
     */
    private static function share(array $items, float $length): array
    {
        $none = [0.0, 0.0, 0.0];
        $start = $items[0] ?? $none;
        $end = $items[2] ?? $none;
        if (! isset($items[1])) {
            [$first, $last] = self::pair($start, $end, $length);

            return array_intersect_key([0 => $first, 2 => $last], $items);
        }
        // The centre box against an imaginary one, twice the larger of the sides.
        $sides = array_intersect_key($items, [0 => true, 2 => true]);
        $fixed = array_all($sides, static fn (array $item): bool => $item[2] !== null);
        $both = [
            2 * max($start[0], $end[0]),
            2 * max($start[1], $end[1]),
            $fixed ? 2 * (float) max($start[2] ?? 0.0, $end[2] ?? 0.0) : null,
        ];
        $centre = self::pair($items[1], $both, $length)[0];
        $rest = max(0.0, ($length - $centre) / 2);

        return array_intersect_key([0 => $start[2] ?? $rest, 1 => $centre, 2 => $end[2] ?? $rest], $items);
    }

    /**
     * Two boxes share a length in proportion to their content.
     *
     * @param  Item  $a
     * @param  Item  $b
     * @return array{float, float}
     */
    private static function pair(array $a, array $b, float $length): array
    {
        [$minA, $maxA, $fixedA] = $a;
        [$minB, $maxB, $fixedB] = $b;
        if ($fixedA !== null || $fixedB !== null) {
            $first = $fixedA ?? max(0.0, $length - (float) $fixedB);

            return [$first, $fixedB ?? max(0.0, $length - $first)];
        }
        $min = $minA + $minB;
        $max = $maxA + $maxB;
        if ($max <= $length) {
            $first = $max > 0 ? $maxA + ($length - $max) * $maxA / $max : $length / 2;
        } elseif ($min <= $length) {
            $first = $minA + ($length - $min) * ($maxA - $minA) / ($max - $min);
        } else {
            $first = $length * $minA / $min;
        }

        return [$first, $length - $first];
    }

    /**
     * @param  Spec  $spec
     * @param  Dimension  $dimension
     * @return Item
     */
    private function widths(array $spec, string|Box $text, array $dimension, float $across, float $margin): array
    {
        [$first, $last, $edges, $size] = $dimension;
        $margins = ($first ?? 0.0) + ($last ?? 0.0);
        if ($size !== null) {
            return [$size + $margins, $size + $margins, $size + $margins];
        }
        $block = $this->box(self::with($this->inner($spec['style'], $across, $margin), ['textAlign' => 'left']), $text);
        $extent = fn (bool $narrow): float => $this->extent($block, $narrow, $across);
        // Rounded up a little, so that the text does not wrap in a box of exactly its own width.
        $extra = $margins + $edges + 0.02;

        return [$extent(true) + $extra, $extent(false) + $extra, null];
    }

    /**
     * How wide the content of a block is, as narrow or as wide as it can be: its widest line,
     * or for the blocks of a running element the widest of them. A table takes all there is.
     * Laid out lines are not measured, as their alignment moves them away from the edge.
     */
    private function extent(Box $block, bool $narrow, float $across): float
    {
        Budget::check();
        if ($block->children !== [] && $block->hasInlineChildren()) {
            $widest = $this->inline->widths($block, true)[$narrow ? 0 : 1];
            foreach ($block->notes->floats ?? false ? Floats::in($block) : [] as $float) {
                $width = $this->extents([$float], $narrow, $across);
                // At their widest, floats stand beside the text.
                $widest = $narrow ? max($widest, $width) : $widest + $width;
            }

            return $widest;
        }

        return $this->extents($block->children, $narrow, $across);
    }

    /** @param list<Box> $blocks */
    private function extents(array $blocks, bool $narrow, float $across): float
    {
        $widest = 0.0;
        foreach ($blocks as $child) {
            $style = $child->style;
            if (str_starts_with($style->display, 'table')) {
                return $across;
            }
            $edges = ($style->marginLeft?->resolve($across) ?? 0.0) + ($style->marginRight?->resolve($across) ?? 0.0)
                + $style->borderLeftWidth + $style->borderRightWidth
                + $style->paddingLeft->resolve($across) + $style->paddingRight->resolve($across);
            $widest = max($widest, $edges + ($style->width?->resolve($across) ?? $this->extent($child, $narrow, $across)));
        }

        return $widest;
    }

    /**
     * @param  Spec  $spec
     * @param  Dimension  $dimension
     * @return Item
     */
    private function heights(array $spec, string|Box $text, array $dimension, float $width, float $margin, float $down): array
    {
        [$first, $last, , $size] = $dimension;
        $margins = ($first ?? 0.0) + ($last ?? 0.0);
        $height = $size ?? $this->natural($this->inner($spec['style'], $margin, $down), $text, $width);

        return [$height + $margins, $height + $margins, $size === null ? null : $height + $margins];
    }

    /**
     * The style without what has been applied from outside: margins and sizes. Padding is
     * resolved against the containing block.
     */
    private function inner(ComputedStyle $style, float $across, float $down): ComputedStyle
    {
        return self::with($style, [
            'marginTop' => new Length(0), 'marginRight' => new Length(0), 'marginBottom' => new Length(0), 'marginLeft' => new Length(0),
            'paddingTop' => new Length($style->paddingTop->resolve($down)),
            'paddingRight' => new Length($style->paddingRight->resolve($across)),
            'paddingBottom' => new Length($style->paddingBottom->resolve($down)),
            'paddingLeft' => new Length($style->paddingLeft->resolve($across)),
            'width' => null, 'height' => null, 'minWidth' => new Length(0), 'minHeight' => new Length(0),
            'maxWidth' => null, 'maxHeight' => null,
        ]);
    }

    private function natural(ComputedStyle $style, string|Box $text, float $width): float
    {
        return $this->stamp->layout($this->box($style, $text), $width)->children[0]->height;
    }

    /**
     * Draws a box in its border box. $across and $down are the size of the containing block.
     *
     * @param  Spec  $spec
     */
    private function draw(string $name, array $spec, string|Box $text, Page $page, float $x, float $y, float $width, float $height, float $across, float $down): void
    {
        if ($width <= 0 || $height <= 0) {
            return;
        }
        $fragment = $this->memo(
            self::slot("$name draw", $spec),
            [$spec['style'], $text, $width, $height, $across, $down],
            fn (): Fragment => $this->layout($spec, $text, $width, $height, $across, $down),
        );
        $this->stamp->paint($fragment, $page, $x, $y);
    }

    /** @param Spec $spec */
    private function layout(array $spec, string|Box $text, float $width, float $height, float $across, float $down): Fragment
    {
        $style = $this->inner($spec['style'], $across, $down);
        $shift = max(0.0, ($height - $this->natural($style, $text, $width)) * $spec['align']);
        $style = self::with($style, [
            'height' => new Length($height),
            'borderBox' => true,
            'paddingTop' => new Length($style->paddingTop->px + $shift),
        ]);

        return $this->stamp->layout($this->box($style, $text), $width);
    }

    /**
     * Left and right pages have their own styles, so each has its own memory.
     *
     * @param  Spec  $spec
     */
    private static function slot(string $name, array $spec): string
    {
        return $name.' '.spl_object_id($spec['style']);
    }

    /**
     * Margin boxes mostly stay the same from page to page, so they are laid out again
     * only when what they depend on changes.
     *
     * @template T
     *
     * @param  list<mixed>  $from
     * @param  \Closure(): T  $make
     * @return T
     */
    private function memo(string $key, array $from, \Closure $make): mixed
    {
        if (($this->memo[$key][0] ?? null) !== $from) {
            if (count($this->memo) >= self::MAX_MEMO) {
                // Only pages with very many names come here.
                $this->memo = [];
            }
            $this->memo[$key] = [$from, $make()];
        }

        return $this->memo[$key][1];
    }

    /** @param string|Box $text A running element stands for itself */
    private function box(ComputedStyle $style, string|Box $text): Box
    {
        $box = new Box(BoxKind::Block, $style);
        if ($text instanceof Box) {
            $box->children = [$text];
            $box->notes = BoxNotes::around($text);
        } elseif ($text !== '') {
            $child = new Box(BoxKind::Text, $this->styler->compute([], $style));
            $child->text = $text;
            $box->children = [$child];
        }

        return $box;
    }

    /** @return list<Token>|null */
    private function substitute(Declaration $declaration, ComputedStyle $style): ?array
    {
        return $declaration->hasVar
            ? $this->styler->variables($style)->substitute($declaration->value)
            : $declaration->value;
    }

    /**
     * @param  list<Declaration>  $declarations  weakest first
     * @return list<Declaration>
     */
    private static function strongestFirst(array $declarations): array
    {
        $result = array_reverse($declarations);
        usort($result, static fn (Declaration $a, Declaration $b): int => $b->important <=> $a->important);

        return $result;
    }

    private static function declaration(string $name, string $keyword): Declaration
    {
        return new Declaration($name, [new Token('ident', $keyword, $keyword)], false);
    }

    /** @param array<string, mixed> $changes */
    private static function with(ComputedStyle $style, array $changes): ComputedStyle
    {
        return new ComputedStyle(...array_replace(get_object_vars($style), $changes));
    }
}
