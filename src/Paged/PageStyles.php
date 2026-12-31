<?php

declare(strict_types=1);

namespace Papyrus\Paged;

use Papyrus\Css\Declaration;
use Papyrus\Css\InvalidValue;
use Papyrus\Css\PageRule;
use Papyrus\Css\Token;
use Papyrus\Css\Tokenizer;
use Papyrus\Css\ValueContext;
use Papyrus\Css\Values;
use Papyrus\Diagnostics\Warnings;
use Papyrus\Style\ComputedStyle;
use Papyrus\Style\PageCounter;

/**
 * Cascades @page rules: :first beats :left and :right, which beat rules without a pseudo-class.
 * The first page is a right page. The content width is the same on every page, because lines
 * are broken once per width; margins that would change it are replaced.
 */
final class PageStyles
{
    private const array SIZES = [
        'a3' => [297.0, 420.0], 'a4' => [210.0, 297.0], 'a5' => [148.0, 210.0], 'b4' => [250.0, 353.0],
        'b5' => [176.0, 250.0], 'letter' => [215.9, 279.4], 'legal' => [215.9, 355.6], 'ledger' => [279.4, 431.8],
    ];

    /** The largest page a PDF can have, in CSS pixels */
    private const float MAX_SIZE = 19200.0;

    private const array SPECIFICITY = ['' => 0, 'left' => 1, 'right' => 1, 'first' => 2];

    private const array SIDES = ['top', 'right', 'bottom', 'left'];

    private const array COUNTERS = ['counter-reset', 'counter-increment', 'counter-set'];

    private const string CONTEXT_PROPERTIES = '/^(?:--|color$|font|line-height$|letter-spacing$|text-|white-space$|visibility$'
        .'|background(?:-(?:color|image|position|size|repeat|attachment|origin|clip))?$|overflow-wrap$|line-break$|word-|orphans$|widows$)/';

    /** @var array{PageStyle, PageStyle, PageStyle} first, other left, other right */
    private array $pages;

    /** Computes the page context and margin boxes, which inherit its custom properties */
    public readonly Styler $styler;

    public function __construct(private readonly PageSetup $setup, private readonly Warnings $warnings)
    {
        [$width, $height] = $this->size();
        $this->styler = $this->stylerFor($width, $height);
        $base = $this->resolve([''], $width, $height);
        $first = $this->resolve(['', 'right', 'first'], $width, $height);
        $left = $this->resolve(['', 'left'], $width, $height);
        $right = $this->resolve(['', 'right'], $width, $height);

        // Left and right pages that agree with each other set the width; otherwise the common rules do.
        $sum = self::same($left, $right) ? $left->marginLeft + $left->marginRight : $base->marginLeft + $base->marginRight;
        $keeps = static fn (PageStyle $page): bool => abs($page->marginLeft + $page->marginRight - $sum) < 0.01;
        $fix = function (PageStyle $page, PageStyle $side) use ($keeps, $base): PageStyle {
            if ($keeps($page)) {
                return $page;
            }
            $this->warnings->add('@page margins must give every page the same content width; left and right margins were kept');
            $from = $keeps($side) ? $side : $base;

            return new PageStyle(
                $page->width, $page->height, $page->marginTop, $from->marginRight, $page->marginBottom, $from->marginLeft,
                $page->style, $page->marginBoxes, $page->counterSet, $page->counterStep, $page->footnotesFrom,
            );
        };
        $left = $fix($left, $base);
        $right = $fix($right, $base);
        $this->pages = [$fix($first, $right), $left, $right];
    }

    /** @param int $number Counting from 1 */
    public function page(int $number): PageStyle
    {
        return $this->pages[$number === 1 ? 0 : ($number % 2 === 0 ? 1 : 2)];
    }

    /** Whether any rule numbers pages otherwise than one by one. */
    public function numbersPages(): bool
    {
        return array_any($this->pages, static fn (PageStyle $page): bool => $page->counterSet !== null || $page->counterStep !== 1);
    }

    /** Whether footnotes are numbered anew on some pages. */
    public function numbersFootnotes(): bool
    {
        return array_any($this->pages, static fn (PageStyle $page): bool => $page->footnotesFrom !== null);
    }

    public function contentWidth(): float
    {
        return $this->pages[0]->contentWidth();
    }

    private static function same(PageStyle $a, PageStyle $b): bool
    {
        return abs($a->marginLeft + $a->marginRight - $b->marginLeft - $b->marginRight) < 0.01;
    }

    /** @return array{float, float} */
    private function size(): array
    {
        $size = [$this->setup->width, $this->setup->height];
        $declarations = [];
        $context = [];
        foreach ($this->setup->pageRules as $rule) {
            if ($rule->pseudo === '') {
                array_push($context, ...$this->context($rule));
            }
            foreach ($rule->declarations as $declaration) {
                if (in_array($declaration->name, ['marks', 'bleed'], true)) {
                    $this->warnings->add("Ignored unsupported @page property \"{$declaration->name}\"");
                } elseif ($declaration->name === 'size') {
                    if ($rule->pseudo === '') {
                        $declarations[] = $declaration;
                    } else {
                        $this->warnings->add("Ignored \"size\" in @page :{$rule->pseudo}; all pages have one size");
                    }
                }
            }
        }
        $styler = $this->stylerFor($size[0], $size[1]);
        $style = $styler->compute($context, $this->setup->rootStyle);
        // Important declarations last, so that they win.
        usort($declarations, static fn (Declaration $a, Declaration $b): int => $a->important <=> $b->important);
        foreach ($declarations as $declaration) {
            try {
                $size = $this->parseSize($this->value($declaration, $styler, $style), $style);
            } catch (InvalidValue) {
                $this->invalid($declaration);
            }
        }

        return $size;
    }

    /**
     * @param  list<Token>  $value
     * @return array{float, float}
     */
    private function parseSize(array $value, ComputedStyle $style): array
    {
        $name = $orientation = null;
        $lengths = [];
        $parts = Values::components($value);
        foreach ($parts as $part) {
            $keyword = Values::keyword($part);
            if (isset(self::SIZES[$keyword ?? '']) && $name === null) {
                $name = $keyword;
            } elseif (($keyword === 'portrait' || $keyword === 'landscape') && $orientation === null) {
                $orientation = $keyword;
            } elseif ($keyword === 'auto' && count($parts) === 1) {
                return [$this->setup->width, $this->setup->height];
            } else {
                $length = Values::length($part, $this->units($style), false, false)->px;
                $lengths[] = $length > 0 && $length <= self::MAX_SIZE ? $length : throw new InvalidValue();
            }
        }
        if ($parts === [] || count($lengths) > 2 || ($lengths !== [] && ($name !== null || $orientation !== null))) {
            throw new InvalidValue();
        }
        if ($lengths !== []) {
            return [$lengths[0], $lengths[1] ?? $lengths[0]];
        }
        [$width, $height] = $name === null
            ? [$this->setup->width, $this->setup->height]
            : [self::SIZES[$name][0] * 96 / 25.4, self::SIZES[$name][1] * 96 / 25.4];
        $orientation ??= $name === null ? null : 'portrait';

        return match ($orientation) {
            'portrait' => [min($width, $height), max($width, $height)],
            'landscape' => [max($width, $height), min($width, $height)],
            default => [$width, $height],
        };
    }

    /** @param list<string> $pseudos */
    private function resolve(array $pseudos, float $width, float $height): PageStyle
    {
        $rules = array_values(array_filter($this->setup->pageRules, static fn (PageRule $rule): bool => in_array($rule->pseudo, $pseudos, true)));
        // Stable, so that later rules win among equals.
        usort($rules, static fn (PageRule $a, PageRule $b): int => self::SPECIFICITY[$a->pseudo] <=> self::SPECIFICITY[$b->pseudo]);

        $context = [];
        $boxes = [];
        $counters = [];
        foreach ($rules as $rule) {
            array_push($context, ...$this->context($rule));
            array_push($counters, ...array_values(array_filter($rule->declarations, self::isCounter(...))));
            foreach ($rule->marginBoxes as $name => $declarations) {
                $boxes[$name] = [...($boxes[$name] ?? []), ...$declarations];
            }
        }
        $style = $this->styler->compute($context, $this->setup->rootStyle);

        $margins = [
            'top' => $this->setup->marginTop, 'right' => $this->setup->marginRight,
            'bottom' => $this->setup->marginBottom, 'left' => $this->setup->marginLeft,
        ];
        $important = [];
        foreach ($rules as $rule) {
            foreach ($rule->declarations as $declaration) {
                if (self::isMargin($declaration)) {
                    $set = $this->margins($declaration, $style, $width, $height);
                    $margins = array_replace($margins, $set);
                    if ($declaration->important) {
                        $important = array_replace($important, $set);
                    }
                }
            }
        }
        $margins = array_replace($margins, $important);

        [$left, $right] = $this->fitting($margins['left'], $margins['right'], $this->setup->marginLeft, $this->setup->marginRight, $width);
        [$top, $bottom] = $this->fitting($margins['top'], $margins['bottom'], $this->setup->marginTop, $this->setup->marginBottom, $height);

        // With the rest of the context, which may define the variables they use.
        [$set, $step, $footnotes] = $this->counters($counters === [] ? [] : [...$context, ...$counters]);

        return new PageStyle($width, $height, $top, $right, $bottom, $left, $style, $boxes, $set, $step, $footnotes);
    }

    /**
     * counter-reset, -increment and -set of the page context.
     *
     * @param  list<Declaration>  $declarations  weakest first
     * @return array{int|null, int, int|null} the number the page shows, or else what it adds to the one
     *                                        before; and from where its footnotes count, if that starts again
     */
    private function counters(array $declarations): array
    {
        if ($declarations === []) {
            return [null, 1, null];
        }
        $style = $this->styler->compute($declarations, $this->setup->rootStyle);
        $footnotes = null;
        foreach ([$style->counterReset, $style->counterIncrement, $style->counterSet] as $which => $changes) {
            foreach ($changes as [$name, $value]) {
                if ($name === 'footnote' && $which !== 1) {
                    $footnotes = $value;
                } elseif ($name !== 'page') {
                    $this->warnings->add("@page knows the counter \"page\", and \"footnote\" in \"counter-reset\", but not \"$name\"");
                }
            }
        }
        [$reset, $increment, $set] = PageCounter::change($style) ?? [null, null, null];
        $set ??= $reset === null ? null : PageCounter::add($reset, $increment ?? 0);

        return [$set, $increment ?? 1, $footnotes];
    }

    /** @return list<Declaration> those of a rule that style the page context */
    private function context(PageRule $rule): array
    {
        $context = [];
        foreach ($rule->declarations as $declaration) {
            if (preg_match(self::CONTEXT_PROPERTIES, $declaration->name) === 1) {
                $context[] = $declaration;
            } elseif (! self::isMargin($declaration) && ! self::isCounter($declaration) && ! in_array($declaration->name, ['size', 'marks', 'bleed'], true)) {
                $this->warnings->add("Ignored unsupported @page property \"{$declaration->name}\"");
            }
        }

        return $context;
    }

    private static function isCounter(Declaration $declaration): bool
    {
        return in_array($declaration->name, self::COUNTERS, true);
    }

    private static function isMargin(Declaration $declaration): bool
    {
        return $declaration->name === 'margin' || str_starts_with($declaration->name, 'margin-');
    }

    /** @return array{float, float} Margins that leave room for content */
    private function fitting(float $a, float $b, float $defaultA, float $defaultB, float $size): array
    {
        if ($a + $b <= $size - 1) {
            return [$a, $b];
        }
        $this->warnings->add('Ignored page margins that leave no room for content');

        return $defaultA + $defaultB <= $size - 1 ? [$defaultA, $defaultB] : [0.0, 0.0];
    }

    /** @return array<string, float> by side; empty when the declaration is invalid */
    private function margins(Declaration $declaration, ComputedStyle $style, float $width, float $height): array
    {
        try {
            $parts = Values::components($this->value($declaration, $this->styler, $style));
            if ($declaration->name === 'margin') {
                $count = count($parts);
                if ($count < 1 || $count > 4) {
                    throw new InvalidValue();
                }
                $sides = [
                    'top' => $parts[0], 'right' => $parts[1] ?? $parts[0],
                    'bottom' => $parts[2] ?? $parts[0], 'left' => $parts[3] ?? $parts[1] ?? $parts[0],
                ];
            } else {
                $side = substr($declaration->name, 7);
                if (! in_array($side, self::SIDES, true) || count($parts) !== 1) {
                    throw new InvalidValue();
                }
                $sides = [$side => $parts[0]];
            }
            $result = [];
            foreach ($sides as $side => $part) {
                if (Values::keyword($part) !== 'auto') {
                    $base = $side === 'left' || $side === 'right' ? $width : $height;
                    $result[$side] = max(0.0, Values::length($part, $this->units($style), true, false)->resolve($base));
                }
            }

            return $result;
        } catch (InvalidValue) {
            $this->invalid($declaration);

            return [];
        }
    }

    /** @return list<Token> */
    private function value(Declaration $declaration, Styler $styler, ComputedStyle $style): array
    {
        if (! $declaration->hasVar) {
            return $declaration->value;
        }

        return $styler->variables($style)->substitute($declaration->value) ?? throw new InvalidValue();
    }

    /** "em" is the font size of the page context. */
    private function units(ComputedStyle $style): ValueContext
    {
        return new ValueContext($style->fontSize, $this->setup->rootStyle->fontSize, $this->setup->width, $this->setup->height);
    }

    private function stylerFor(float $pageWidth, float $pageHeight): Styler
    {
        // Viewport units refer to the page less the default margins.
        $across = $pageWidth - $this->setup->marginLeft - $this->setup->marginRight;
        $down = $pageHeight - $this->setup->marginTop - $this->setup->marginBottom;

        return new Styler($this->setup->rootStyle->fontSize, max(0.0, $across), max(0.0, $down), $this->warnings, $this->setup->limits);
    }

    private function invalid(Declaration $declaration): void
    {
        $this->warnings->add("Ignored invalid value for @page \"{$declaration->name}\": ".mb_strimwidth(Tokenizer::serialize($declaration->value), 0, 60, '...', 'UTF-8'));
    }
}
