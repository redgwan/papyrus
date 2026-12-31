<?php

declare(strict_types=1);

namespace Papyrus\Paged;

use Papyrus\Budget;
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
use Papyrus\Style\Side;

/**
 * Cascades @page rules: a name beats :first, :blank and :nth(), which beat :left and :right, which
 * beat rules without any (CSS Paged Media 3, "Cascading in the page context"). The first page is
 * a right page unless its content asks for a left one.
 */
final class PageStyles
{
    private const array SIZES = [
        'a3' => [297.0, 420.0], 'a4' => [210.0, 297.0], 'a5' => [148.0, 210.0], 'b4' => [250.0, 353.0],
        'b5' => [176.0, 250.0], 'letter' => [215.9, 279.4], 'legal' => [215.9, 355.6], 'ledger' => [279.4, 431.8],
    ];

    /** The largest page a PDF can have, in CSS pixels */
    private const float MAX_SIZE = 19200.0;

    /** Kinds of pages kept, beyond those without a name */
    private const int MAX_KINDS = 200;

    private const array SIDES = ['top', 'right', 'bottom', 'left'];

    private const array COUNTERS = ['counter-reset', 'counter-increment', 'counter-set'];

    private const string CONTEXT_PROPERTIES = '/^(?:--|color$|font|line-height$|letter-spacing$|text-|white-space$|visibility$'
        .'|background(?:-(?:color|image|position|size|repeat|attachment|origin|clip))?$|overflow-wrap$|line-break$|word-|orphans$|widows$)/';

    /** @var array{PageStyle, PageStyle, PageStyle} first, other left, other right: those without a name */
    private array $plain;

    /** @var array<string, PageStyle> by name and kind, the last one used at the end */
    private array $kinds = [];

    /** @var array<int, array{string, bool, int}> by page: its name, whether it is blank, and its place since the name began */
    private array $places = [];

    private bool $startsLeft = false;

    private readonly bool $hasSpecial;

    private readonly bool $counts;

    /** @var array<string, true> the names that some rule is about */
    private readonly array $names;

    /** @var list<float> Content widths so far, so that mirrored margins give exactly the same one */
    private array $widths = [];

    /** @var array{float, float} of a page to which only rules for all pages apply */
    private array $size;

    /** Computes the page context and margin boxes, which inherit its custom properties */
    public readonly Styler $styler;

    public function __construct(private readonly PageSetup $setup, private readonly Warnings $warnings)
    {
        $special = array_filter($setup->pageRules, static fn (PageRule $rule): bool => $rule->isSpecial());
        $this->hasSpecial = $special !== [];
        $this->counts = array_any($special, static fn (PageRule $rule): bool => $rule->counts());
        $this->names = array_fill_keys(array_map(static fn (PageRule $rule): string => '='.$rule->name, $special), true);
        $this->size = $this->size();
        $this->styler = $this->stylerFor(...$this->size);
        $this->resolvePlain();
    }

    /** Begins a run over the pages. The first is a right page, unless its content must stand on a left one. */
    public function begin(?Side $first): void
    {
        $this->places = [];
        if ($this->startsLeft !== ($first === Side::Left)) {
            $this->startsLeft = ! $this->startsLeft;
            $this->kinds = [];
            $this->resolvePlain();
        }
    }

    /**
     * Says what page a number belongs to, before anyone asks for it.
     *
     * @param  int  $place  Among the pages since the name began, counted from 1; 0 for blank ones
     */
    public function assign(int $number, string $name, bool $isBlank, int $place = 0): void
    {
        if ($this->hasSpecial && ($isBlank || $name !== '')) {
            $this->places[$number] = [$name, $isBlank, $place];
        }
    }

    public function side(int $number): Side
    {
        return ($number % 2 === 0) === $this->startsLeft ? Side::Right : Side::Left;
    }

    /** @param int $number Counting from 1 */
    public function page(int $number): PageStyle
    {
        if (! $this->counts && ! isset($this->places[$number])) {
            return $this->plain[$number === 1 ? 0 : ($this->side($number) === Side::Left ? 1 : 2)];
        }
        [$name, $isBlank, $place] = $this->places[$number] ?? ['', false, 0];
        $isLeft = $this->side($number) === Side::Left;
        $key = ($number === 1 ? 'f' : '').($isBlank ? 'b' : '').($isLeft ? 'l' : 'r').(isset($this->names['='.$name]) ? '='.$name : '');
        if ($this->counts) {
            // Pages that the same of these rules are about are alike.
            foreach ($this->setup->pageRules as $i => $rule) {
                $key = ($rule->counts() && $rule->matches($name, $number, $isLeft, $isBlank, $place) ? "$i," : '').$key;
            }
        }
        $style = $this->kinds[$key] ?? null;
        unset($this->kinds[$key]);
        if ($style === null) {
            Budget::check();
            $style = $this->resolve($name, $number, $isLeft, $isBlank, $place);
            if (count($this->kinds) >= self::MAX_KINDS) {
                array_shift($this->kinds);
            }
        }

        return $this->kinds[$key] = $style;
    }

    /**
     * The first page, a left and a right one, as they are without a name.
     *
     * @return array{PageStyle, PageStyle, PageStyle}
     */
    public function plain(): array
    {
        return $this->plain;
    }

    private function resolvePlain(): void
    {
        $this->plain = [
            $this->resolve('', 1, $this->startsLeft, false),
            $this->resolve('', $this->startsLeft ? 3 : 2, true, false),
            $this->resolve('', $this->startsLeft ? 2 : 3, false, false),
        ];
    }

    /** Whether any rule numbers pages otherwise than one by one. */
    public function numbersPages(): bool
    {
        return array_any($this->plain, static fn (PageStyle $page): bool => $page->counterSet !== null || $page->counterStep !== 1)
            || array_any($this->setup->pageRules, static fn (PageRule $rule): bool => $rule->isSpecial() && array_any($rule->declarations, self::isCounter(...)));
    }

    /** Whether a rule about special pages may show counter(pages). It is not looked into closely: a wrong yes costs time only. */
    public function mayShowPageCount(): bool
    {
        foreach ($this->setup->pageRules as $rule) {
            foreach ($rule->isSpecial() ? $rule->marginBoxes : [] as $declarations) {
                foreach ($declarations as $declaration) {
                    if ($declaration->name === 'content' && ($declaration->hasVar || array_any($declaration->value, static fn (Token $token): bool => $token->isIdent('pages')))) {
                        return true;
                    }
                }
            }
        }

        return false;
    }

    /** The width of the content on the first page without a name, which vw refers to. */
    public function contentWidth(): float
    {
        return $this->plain[0]->contentWidth();
    }

    /** @return array{float, float} */
    private function size(): array
    {
        $declarations = [];
        $context = [];
        foreach ($this->setup->pageRules as $rule) {
            if ($rule->pseudo === '' && $rule->name === '') {
                array_push($context, ...$this->context($rule));
            }
            foreach ($rule->declarations as $declaration) {
                if (in_array($declaration->name, ['marks', 'bleed'], true)) {
                    $this->warnings->add("Ignored unsupported @page property \"{$declaration->name}\"");
                } elseif ($declaration->name === 'size') {
                    if ($rule->pseudo === '' && $rule->name === '') {
                        $declarations[] = $declaration;
                    }
                }
            }
        }
        $styler = $this->stylerFor($this->setup->width, $this->setup->height);

        return $this->sizeFrom($declarations, $styler, $styler->compute($context, $this->setup->rootStyle));
    }

    /**
     * @param  list<Declaration>  $declarations  weakest first
     * @return array{float, float}
     */
    private function sizeFrom(array $declarations, Styler $styler, ComputedStyle $style): array
    {
        $size = [$this->setup->width, $this->setup->height];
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

    private function resolve(string $name, int $number, bool $isLeft, bool $isBlank, int $place = 0): PageStyle
    {
        $rules = array_values(array_filter($this->setup->pageRules, static fn (PageRule $rule): bool => $rule->matches($name, $number, $isLeft, $isBlank, $place)));
        // Stable, so that later rules win among equals.
        usort($rules, static fn (PageRule $a, PageRule $b): int => $a->specificity() <=> $b->specificity());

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

        [$width, $height] = $this->size;
        $isSize = static fn (Declaration $declaration): bool => $declaration->name === 'size';
        if (array_any($rules, static fn (PageRule $rule): bool => ($rule->name !== '' || $rule->pseudo !== '') && array_any($rule->declarations, $isSize))) {
            $sizes = array_merge(...array_map(static fn (PageRule $rule): array => array_values(array_filter($rule->declarations, $isSize)), $rules));
            [$width, $height] = $this->sizeFrom($sizes, $this->styler, $style);
        }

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
        [$set, $step] = $this->counters($counters === [] ? [] : [...$context, ...$counters]);

        return new PageStyle($width, $height, $top, $right, $bottom, $left, $style, $boxes, $set, $step, $this->width($width - $left - $right), $this->rotation($rules, $style));
    }

    private function width(float $width): float
    {
        foreach ($this->widths as $known) {
            if (abs($known - $width) < 0.01) {
                return $known;
            }
        }
        if (count($this->widths) < self::MAX_KINDS) {
            $this->widths[] = $width;
        }

        return $width;
    }

    /**
     * page-orientation: how far a finished page is turned.
     *
     * @param  list<PageRule>  $rules  weakest first
     * @return int degrees to the right
     */
    private function rotation(array $rules, ComputedStyle $style): int
    {
        $result = [0, 0];
        foreach ($rules as $rule) {
            foreach ($rule->declarations as $declaration) {
                if ($declaration->name !== 'page-orientation') {
                    continue;
                }
                try {
                    $result[(int) $declaration->important] = match (Values::keyword($this->value($declaration, $this->styler, $style))) {
                        'upright' => 360, 'rotate-left' => 270, 'rotate-right' => 90, default => throw new InvalidValue(),
                    };
                } catch (InvalidValue) {
                    $this->invalid($declaration);
                }
            }
        }

        return ($result[1] !== 0 ? $result[1] : $result[0]) % 360;
    }

    /**
     * counter-reset, -increment and -set of the page context.
     *
     * @param  list<Declaration>  $declarations  weakest first
     * @return array{int|null, int} the number the page shows, or else what it adds to the one before
     */
    private function counters(array $declarations): array
    {
        if ($declarations === []) {
            return [null, 1];
        }
        $style = $this->styler->compute($declarations, $this->setup->rootStyle);
        foreach ([...$style->counterReset, ...$style->counterIncrement, ...$style->counterSet] as [$name]) {
            if ($name !== 'page') {
                $this->warnings->add("@page knows the counter \"page\" only, not \"$name\"");
            }
        }
        [$reset, $increment, $set] = PageCounter::change($style) ?? [null, null, null];
        $set ??= $reset === null ? null : PageCounter::add($reset, $increment ?? 0);

        return [$set, $increment ?? 1];
    }

    /** @return list<Declaration> those of a rule that style the page context */
    private function context(PageRule $rule): array
    {
        $context = [];
        foreach ($rule->declarations as $declaration) {
            if (preg_match(self::CONTEXT_PROPERTIES, $declaration->name) === 1) {
                $context[] = $declaration;
            } elseif (! self::isMargin($declaration) && ! self::isCounter($declaration) && ! in_array($declaration->name, ['size', 'marks', 'bleed', 'page-orientation'], true)) {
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
