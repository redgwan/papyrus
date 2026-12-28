<?php

declare(strict_types=1);

namespace Papyrus\Paged;

use Papyrus\Css\Content;
use Papyrus\Css\Declaration;
use Papyrus\Css\InvalidValue;
use Papyrus\Css\Token;
use Papyrus\Css\Tokenizer;
use Papyrus\Css\Values;
use Papyrus\Css\Variables;
use Papyrus\Diagnostics\Warnings;
use Papyrus\Layout\Box;
use Papyrus\Layout\BoxKind;
use Papyrus\Layout\InlineLayout;
use Papyrus\Paint\Page;
use Papyrus\Style\ComputedStyle;
use Papyrus\Style\Length;

/**
 * The sixteen margin boxes of CSS Paged Media 3. Each is an ordinary box tree, laid out in
 * the rectangle it is given in the page margins.
 *
 * The three boxes of a side share it as in section 5.3 of the specification, simplified:
 * a centre box is centred, sized from its content against twice the larger side box, and the
 * side boxes each get half of the rest. Without one, the two side boxes divide the whole side
 * in proportion to their content. An explicit width (height on the left and right) is used
 * as it is. min- and max- sizes do not take part in the distribution.
 *
 * @phpstan-type Spec array{style: ComputedStyle, content: list<list<Token>>, align: float}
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

    /** @var \WeakMap<PageStyle, array<string, Spec>> */
    private \WeakMap $specs;

    public function __construct(
        private readonly Styler $styler,
        private readonly InlineLayout $inline,
        private readonly Stamp $stamp,
        private readonly ComputedStyle $rootStyle,
        private readonly Warnings $warnings,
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

    public function paint(PageStyle $style, int $number, int $total, Page $page): void
    {
        $counter = static fn (string $name, string $format): string => CounterFormat::format(
            match ($name) {
                'page' => $number, 'pages' => $total, default => 0,
            },
            $format,
        );
        $boxes = [];
        foreach ($this->specs($style) as $name => $spec) {
            $text = $this->content($spec, $counter);
            if ($text !== null) {
                $boxes[$name] = [$spec, $text];
            }
        }
        if ($boxes === []) {
            return;
        }

        [$top, $right, $bottom, $left] = [$style->marginTop, $style->marginRight, $style->marginBottom, $style->marginLeft];
        $across = $style->width - $left - $right;
        $down = $style->height - $top - $bottom;
        $farX = $style->width - $right;
        $farY = $style->height - $bottom;
        foreach ([
            'top-left-corner' => [0.0, 0.0, $left, $top], 'top-right-corner' => [$farX, 0.0, $right, $top],
            'bottom-left-corner' => [0.0, $farY, $left, $bottom], 'bottom-right-corner' => [$farX, $farY, $right, $bottom],
        ] as $name => [$x, $y, $width, $height]) {
            if (isset($boxes[$name])) {
                $this->draw($boxes[$name], $page, $x, $y, $width, $height);
            }
        }
        foreach ([['top', 0.0, $top], ['bottom', $farY, $bottom]] as [$side, $y, $height]) {
            $group = [$boxes["$side-left"] ?? null, $boxes["$side-center"] ?? null, $boxes["$side-right"] ?? null];
            foreach ($this->share($group, $across, fn (array $box): array => $this->widths($box, $across)) as $i => [$start, $size]) {
                if ($group[$i] !== null) {
                    $this->draw($group[$i], $page, $left + $start, $y, $size, $height);
                }
            }
        }
        foreach ([['left', 0.0, $left], ['right', $farX, $right]] as [$side, $x, $width]) {
            $group = [$boxes["$side-top"] ?? null, $boxes["$side-middle"] ?? null, $boxes["$side-bottom"] ?? null];
            foreach ($this->share($group, $down, fn (array $box): array => $this->heights($box, $width, $down)) as $i => [$start, $size]) {
                if ($group[$i] !== null) {
                    $this->draw($group[$i], $page, $x, $top + $start, $width, $size);
                }
            }
        }
    }

    /** @return array<string, Spec> */
    private function specs(PageStyle $page): array
    {
        if (isset($this->specs[$page])) {
            return $this->specs[$page];
        }
        $context = $this->styler->compute($page->context, $this->rootStyle);
        $specs = [];
        foreach (self::DEFAULTS as $name => [$textAlign, $verticalAlign]) {
            $declarations = $page->marginBoxes[$name] ?? [];
            $content = [];
            $align = [];
            $rest = [self::declaration('text-align', $textAlign)];
            foreach ($declarations as $declaration) {
                if ($declaration->name === 'content') {
                    $content[] = $declaration;
                } elseif ($declaration->name === 'vertical-align') {
                    $align[] = $declaration;
                } else {
                    $rest[] = $declaration;
                }
            }
            if ($content === []) {
                continue;
            }
            $style = self::with($this->styler->compute($rest, $context), ['display' => 'block']);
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
     */
    private function content(array $spec, \Closure $counter): ?string
    {
        foreach ($spec['content'] as $value) {
            try {
                return Content::evaluate($value, $this->warnings, $counter);
            } catch (InvalidValue) {
                $this->warnings->add('Ignored invalid margin box content: '.mb_strimwidth(Tokenizer::serialize($value), 0, 60, '...', 'UTF-8'));
            }
        }

        return null;
    }

    /**
     * @param  array{Spec, string}  $box
     * @return array{float, float, float|null} min-content, max-content and explicit width, with margins
     */
    private function widths(array $box, float $across): array
    {
        [$spec, $text] = $box;
        $style = $spec['style'];
        $margins = ($style->marginLeft?->resolve($across) ?? 0.0) + ($style->marginRight?->resolve($across) ?? 0.0);
        $edges = $style->borderLeftWidth + $style->borderRightWidth
            + $style->paddingLeft->resolve($across) + $style->paddingRight->resolve($across);
        if ($style->width !== null) {
            $width = $style->width->resolve($across) + $margins + ($style->borderBox ? 0.0 : $edges);

            return [$width, $width, $width];
        }
        $block = $this->box(self::with($style, ['textAlign' => 'left']), $text);
        $extent = function (float $width) use ($block): float {
            $widest = 0.0;
            foreach ($block->children === [] ? [] : $this->inline->lines($block, $width) as $line) {
                foreach ($line->items as $item) {
                    $widest = max($widest, $item->x + $item->width);
                }
            }

            return $widest;
        };
        // Rounded up a little, so that the text does not wrap in a box of exactly its own width.
        $extra = $margins + $edges + 0.02;

        return [$extent(0.0) + $extra, $extent(1e7) + $extra, null];
    }

    /**
     * @param  array{Spec, string}  $box
     * @return array{float, float, float|null}
     */
    private function heights(array $box, float $width, float $down): array
    {
        [$spec, $text] = $box;
        $style = $spec['style'];
        if ($style->height !== null) {
            $edges = $style->borderTopWidth + $style->borderBottomWidth
                + $style->paddingTop->resolve($width) + $style->paddingBottom->resolve($width);
            $height = $style->height->resolve($down) + ($style->borderBox ? 0.0 : $edges)
                + ($style->marginTop?->resolve($width) ?? 0.0) + ($style->marginBottom?->resolve($width) ?? 0.0);

            return [$height, $height, $height];
        }
        $natural = $this->stamp->layout($this->box($style, $text), $width)->height;

        return [$natural, $natural, null];
    }

    /**
     * @param  array{array{Spec, string}|null, array{Spec, string}|null, array{Spec, string}|null}  $group  start, centre, end
     * @param  \Closure(array{Spec, string}): array{float, float, float|null}  $measure
     * @return array<int, array{float, float}> offset and size along the side
     */
    private function share(array $group, float $length, \Closure $measure): array
    {
        [$start, $centre, $end] = array_map(static fn (?array $box): ?array => $box === null ? null : $measure($box), $group);
        if ($centre !== null) {
            $sides = [2 * max($start[0] ?? 0.0, $end[0] ?? 0.0), 2 * max($start[1] ?? 0.0, $end[1] ?? 0.0)];
            $middle = $centre[2] ?? ($sides[1] > 0 ? self::flex([$centre, $sides], $length)[0] : $length);
            $middle = max(0.0, min($length, $middle));
            $rest = ($length - $middle) / 2;
            $first = $start[2] ?? $rest;
            $last = $end[2] ?? $rest;

            return [[0.0, $first], [($length - $middle) / 2, $middle], [$length - $last, $last]];
        }
        if ($start !== null && $end !== null) {
            [$first, $last] = self::flex([$start, $end], $length);
            if ($start[2] !== null || $end[2] !== null) {
                $first = $start[2] ?? max(0.0, $length - (float) $end[2]);
                $last = $end[2] ?? max(0.0, $length - $first);
            }
        } else {
            $first = $start === null ? 0.0 : $start[2] ?? $length;
            $last = $end === null ? 0.0 : $end[2] ?? $length;
        }

        return [0 => [0.0, $first], 2 => [$length - $last, $last]];
    }

    /**
     * Two boxes with min- and max-content sizes share a length (CSS Paged Media 3, 5.3).
     *
     * @param  array{array<int, float|null>, array<int, float|null>}  $items
     * @return array{float, float}
     */
    private static function flex(array $items, float $length): array
    {
        [[0 => $minA, 1 => $maxA], [0 => $minB, 1 => $maxB]] = $items;
        $min = $minA + $minB;
        $max = $maxA + $maxB;
        if ($max <= $length) {
            $a = $max > 0 ? $maxA + ($length - $max) * $maxA / $max : $length / 2;
        } elseif ($min <= $length) {
            $a = $minA + ($length - $min) * ($maxA - $minA) / ($max - $min);
        } else {
            $a = $length * $minA / $min;
        }

        return [(float) $a, $length - (float) $a];
    }

    /** @param array{Spec, string} $box */
    private function draw(array $box, Page $page, float $x, float $y, float $width, float $height): void
    {
        [$spec, $text] = $box;
        $style = $spec['style'];
        if ($width <= 0 || $height <= 0) {
            return;
        }
        // The rectangle sets the width, so the box's own has done its part.
        $free = ['width' => null, 'height' => null, 'minHeight' => new Length(0), 'maxHeight' => null,
            'minWidth' => new Length(0), 'maxWidth' => null];
        if ($style->height !== null) {
            $edges = $style->borderTopWidth + $style->borderBottomWidth
                + $style->paddingTop->resolve($width) + $style->paddingBottom->resolve($width);
            $target = $style->height->resolve($height) + ($style->borderBox ? 0.0 : $edges);
        } else {
            $target = $height - ($style->marginTop?->resolve($width) ?? 0.0) - ($style->marginBottom?->resolve($width) ?? 0.0);
        }
        $natural = $this->stamp->layout($this->box(self::with($style, $free), $text), $width)->children[0]->height;
        $shift = max(0.0, ($target - $natural) * $spec['align']);
        $final = self::with($style, [
            ...$free,
            'height' => new Length(max(0.0, $target)),
            'borderBox' => true,
            'paddingTop' => new Length($style->paddingTop->resolve($width) + $shift),
        ]);
        $this->stamp->paint($this->stamp->layout($this->box($final, $text), $width), $page, $x, $y);
    }

    private function box(ComputedStyle $style, string $text): Box
    {
        $box = new Box(BoxKind::Block, $style);
        if ($text !== '') {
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
            ? (new Variables([], $style->custom, $this->warnings))->substitute($declaration->value)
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
