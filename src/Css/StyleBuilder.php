<?php

declare(strict_types=1);

namespace Papyrus\Css;

use Papyrus\Budget;
use Papyrus\Diagnostics\Warnings;
use Papyrus\Style\BorderStyle;
use Papyrus\Style\Color;
use Papyrus\Style\ComputedStyle;
use Papyrus\Style\Decoration;
use Papyrus\Style\Length;

/**
 * Computes a ComputedStyle from the winning longhand entries of one element.
 *
 * @phpstan-import-type Entry from CompiledRule
 */
final class StyleBuilder
{
    private const array SIDES = ['Top', 'Right', 'Bottom', 'Left'];

    /** @var array<string, mixed> */
    private readonly array $initial;

    /** @var array<string, mixed> */
    private readonly array $inheritedInitial;

    /**
     * What a ComputedStyle cannot carry: the line-height factor (false for a fixed length).
     *
     * @var \WeakMap<ComputedStyle, float|false>
     */
    private \WeakMap $factors;

    /** Keeps font sizes and what is multiplied from them finite. */
    private const float MAX_LENGTH = 1e6;

    /**
     * Custom properties in full; ComputedStyle::$custom only shows part of a large set.
     *
     * @var \WeakMap<ComputedStyle, VariableScope>
     */
    private \WeakMap $scopes;

    /**
     * The inherited overflow-wrap, which shares a field with what word-break adds to it.
     *
     * @var \WeakMap<ComputedStyle, bool>
     */
    private \WeakMap $wrapping;

    private float $rootFontSize = 16.0;

    public function __construct(
        private readonly Compiler $compiler,
        private readonly Warnings $warnings,
        private readonly float $viewportWidth,
        private readonly float $viewportHeight,
        private readonly VariableBudget $budget,
    ) {
        $initial = get_object_vars(new ComputedStyle());
        foreach (self::SIDES as $side) {
            $initial["border{$side}Width"] = 3.0;
        }
        $this->initial = $initial;
        $inherited = [];
        foreach (Properties::FIELDS as [$field, $isInherited]) {
            if ($isInherited) {
                $inherited[$field] = true;
            }
        }
        $this->inheritedInitial = $inherited;
        $this->factors = new \WeakMap();
        $this->scopes = new \WeakMap();
        $this->wrapping = new \WeakMap();
    }

    /**
     * @param  array<string, Entry>  $winners
     * @param  array<string, Entry>  $userAgent  winners among user-agent declarations, for "revert"
     */
    public function build(array $winners, array $userAgent, ?ComputedStyle $parent, bool $root): ComputedStyle
    {
        // Several lists of the custom properties
        Budget::needItems(count($winners));
        $declared = [];
        foreach ($winners as $name => $entry) {
            if (str_starts_with($name, '--')) {
                $declared[$name] = Values::keyword($entry[0]) === 'revert' ? ($userAgent[$name][0] ?? $entry[0]) : $entry[0];
            }
        }
        $scope = $parent === null ? new VariableScope() : $this->scope($parent);
        $variables = new Variables($declared, $scope, $this->warnings, $this->budget);
        $custom = $parent->custom ?? [];
        if ($declared !== []) {
            $own = $scope->with($variables->all(), $this->budget);
            if ($own !== $scope) {
                $scope = $own;
                $custom = $scope->visible($this->budget);
            }
        }

        $from = $parent === null ? $this->initial : get_object_vars($parent);
        $fields = $this->initial;
        foreach (array_keys($this->inheritedInitial) as $field) {
            $fields[$field] = $from[$field];
        }
        // Decorations reach descendants whether or not they declare their own.
        $fields['textDecoration'] = $from['textDecoration'];
        $fields['custom'] = $custom;
        $parentFontSize = $parent->fontSize ?? 16.0;
        $rem = $root ? 16.0 : $this->rootFontSize;
        $context = new PropertyContext(
            new ValueContext($parentFontSize, $rem, $this->viewportWidth, $this->viewportHeight),
            $this->warnings,
            $parentFontSize,
            $parent->fontWeight ?? 400,
            $parent->color ?? new Color(0, 0, 0),
        );

        $factor = $parent === null ? null : $this->factor($parent);
        $this->apply('font-size', $fields, $from, $winners, $userAgent, $variables, $context);
        $fontSize = $fields['fontSize'] = min(self::MAX_LENGTH, $fields['fontSize']);
        if ($root) {
            $this->rootFontSize = $rem = $fontSize;
        }
        $context->values = new ValueContext($fontSize, $rem, $this->viewportWidth, $this->viewportHeight);
        $this->apply('color', $fields, $from, $winners, $userAgent, $variables, $context);
        $context->currentColor = $fields['color'];
        foreach (self::SIDES as $side) {
            $fields["border{$side}Color"] = $context->currentColor;
        }

        $lineHeight = $this->resolve('line-height', $winners, $userAgent, $variables, $context);
        if (is_float($lineHeight[1])) {
            $factor = $lineHeight[1];
        } elseif ($lineHeight[1] instanceof Length) {
            $factor = false;
            $fields['lineHeight'] = $lineHeight[1]->px;
        } elseif ($lineHeight[0] === 'value' || $lineHeight[0] === 'initial') {
            $factor = null;
        }
        if ($factor === null) {
            $fields['lineHeight'] = null;
        } else {
            $fields['lineHeight'] = min(self::MAX_LENGTH, $factor === false ? $fields['lineHeight'] : $factor * $fontSize);
        }
        // Percentages of a normal line height cannot wait for the font, so they take a typical one.
        $context->lineHeight = $fields['lineHeight'] ?? min(self::MAX_LENGTH, 1.2 * $fontSize);

        $this->apply('direction', $fields, $from, $winners, $userAgent, $variables, $context);
        // Each by itself: "revert" looks a side up among the default declarations whatever
        // the author wrote there.
        $winners = self::physical($winners, $fields['direction'] === 'rtl');
        $userAgent = self::physical($userAgent, $fields['direction'] === 'rtl');
        unset($winners['font-size'], $winners['color'], $winners['line-height'], $winners['content'], $winners['direction']);
        // overflow-wrap; word-break, which also breaks overlong words, inherits apart from it.
        $wrapping = $parent === null ? false : $this->wrapping[$parent] ?? $parent->breakWords;
        foreach ($winners as $name => $entry) {
            if (isset(Properties::FIELDS[$name]) && $name !== 'overflow-wrap') {
                $this->apply($name, $fields, $from, $winners, $userAgent, $variables, $context);
            }
        }
        $fields['breakWords'] = $wrapping;
        $this->apply('overflow-wrap', $fields, ['breakWords' => $wrapping] + $from, $winners, $userAgent, $variables, $context);
        $wrapping = $fields['breakWords'] === true;
        $fields['breakWords'] = $wrapping || $fields['wordBreak'] === 'break-all' || $fields['wordBreak'] === 'break-word';
        if ($fields['textAlign'] === '-internal-center') {
            $fields['textAlign'] = $from['textAlign'] === 'start' ? 'center' : $from['textAlign'];
        }
        if ($fields['verticalAlign'] !== 'baseline' && $fields['display'] === 'inline') {
            $this->warnings->add("Ignored unsupported value \"{$fields['verticalAlign']}\" for \"vertical-align\"");
            $fields['verticalAlign'] = 'baseline';
        }

        foreach (self::SIDES as $side) {
            if (in_array($fields["border{$side}Style"], [BorderStyle::None, BorderStyle::Hidden], true)) {
                $fields["border{$side}Width"] = 0.0;
            }
        }
        if ($root && $fields['display'] !== 'none' && $fields['display'] !== 'list-item') {
            $fields['display'] = 'block';
        }
        $style = new ComputedStyle(...$fields);
        if ($factor !== null) {
            $this->factors[$style] = $factor;
        }
        $this->scopes[$style] = $scope;
        $this->wrapping[$style] = $wrapping;

        return $style;
    }

    /**
     * Puts logical properties in place of the physical ones they stand for. Of a logical and a
     * physical declaration for one side, the one the cascade applied later is the stronger.
     *
     * @param  array<string, Entry>  $winners  in the order applied, as far as sided names go
     * @return array<string, Entry>
     */
    private static function physical(array $winners, bool $rtl): array
    {
        $order = null;
        foreach (Properties::LOGICAL as $logical => [$ltr, $other]) {
            $entry = $winners[$logical] ?? null;
            if ($entry === null) {
                continue;
            }
            $order ??= array_flip(array_keys($winners));
            $name = $rtl ? $other : $ltr;
            if (! isset($winners[$name]) || $order[$logical] > $order[$name]) {
                // A value with var() is expanded later: from its own name, or from a shorthand,
                // which then has to be asked for the logical longhand.
                $winners[$name] = [$entry[0], match ($entry[1]) {
                    null => null,
                    $logical => $name,
                    default => "$entry[1] $logical",
                }];
            }
            unset($winners[$logical]);
        }

        return $winners;
    }

    /** var() lookups as seen by an element with this style. */
    public function variables(ComputedStyle $style): Variables
    {
        return new Variables([], $this->scope($style), $this->warnings, $this->budget);
    }

    private function scope(ComputedStyle $style): VariableScope
    {
        return $this->scopes[$style] ?? new VariableScope($style->custom);
    }

    /** The line-height factor, false when the line height is a length, or null when it is normal. */
    private function factor(ComputedStyle $style): float|false|null
    {
        if ($style->lineHeight === null) {
            return null;
        }
        if (isset($this->factors[$style])) {
            return $this->factors[$style];
        }

        return abs($style->lineHeight - 1.2 * $style->fontSize) < 1e-6 ? 1.2 : false;
    }

    /**
     * @param  array<string, mixed>  $fields
     * @param  array<string, mixed>  $from  the parent's fields
     * @param  array<string, Entry>  $winners
     * @param  array<string, Entry>  $userAgent
     */
    private function apply(string $name, array &$fields, array $from, array $winners, array $userAgent, Variables $variables, PropertyContext $context): void
    {
        [$keyword, $value] = $this->resolve($name, $winners, $userAgent, $variables, $context);
        if ($keyword === null) {
            return;
        }
        [$field, $inherited] = Properties::FIELDS[$name];
        if ($name === 'text-decoration-line') {
            // The inherited lines stay; the element adds its own, in its own colour and size.
            foreach ($keyword === 'value' ? array_unique($value) : [] as $line) {
                $fields[$field][] = new Decoration($line, $fields['color'], $fields['fontSize']);
            }
        } elseif ($name === 'object-fit' || $name === 'object-position') {
            // Both longhands share one field, which is null for the initial values: the style does not grow.
            $index = $name === 'object-fit' ? 0 : 1;
            $pair = $fields[$field] ?? ['fill', null];
            $pair[$index] = match ($keyword) {
                'value' => $value,
                'inherit' => ($from[$field] ?? ['fill', null])[$index],
                default => $index === 0 ? 'fill' : null,
            };
            $fields[$field] = $pair === ['fill', null] ? null : $pair;
        } elseif ($name === 'vertical-align') {
            // Lengths shift inline boxes and keywords align table cells, so they are kept apart.
            $source = $keyword === 'inherit' ? $from : $this->initial;
            $fields['baselineShift'] = $keyword !== 'value' ? $source['baselineShift'] : (is_float($value) ? $value : 0.0);
            $fields['verticalAlign'] = $keyword !== 'value' ? $source['verticalAlign'] : (is_string($value) ? $value : 'baseline');
        } elseif ($keyword === 'value') {
            $fields[$field] = $value;
        } else {
            $inherit = $keyword === 'inherit' || ($keyword === 'unset' && $inherited);
            $fields[$field] = $inherit ? $from[$field] : $this->initial[$field];
            if (str_ends_with($name, '-color') && str_starts_with($name, 'border-') && ! $inherit) {
                $fields[$field] = $context->currentColor;
            }
        }
    }

    /**
     * What the cascade says about a longhand: [null, null] for nothing, ['value', computed],
     * or a CSS-wide keyword.
     *
     * @param  array<string, Entry>  $winners
     * @param  array<string, Entry>  $userAgent
     * @return array{'value'|'inherit'|'initial'|'unset'|null, mixed}
     */
    public function resolve(string $name, array $winners, array $userAgent, Variables $variables, PropertyContext $context): array
    {
        $entry = $winners[$name] ?? null;
        if ($entry === null) {
            return [null, null];
        }
        [$value, $source] = $entry;
        // The longhand to take from a shorthand is this one, unless a logical one stood here.
        $longhand = $name;
        if ($source !== null && str_contains($source, ' ')) {
            [$source, $longhand] = explode(' ', $source, 2);
        }
        if ($source !== null) {
            $substituted = $variables->substitute($value);
            if ($substituted === null) {
                $this->compiler->invalid($source, $value);

                return ['unset', null];
            }
            $value = $substituted;
        }
        if (count($value) > 100) {
            Budget::need(count($value) * Compiler::TOKEN_BYTES);
        }
        try {
            if ($source !== null && $source !== $name && ! Compiler::isKeyword(Values::keyword($value))) {
                $value = Shorthands::expand($source, $value, $this->warnings)[$longhand] ?? throw new InvalidValue();
            }
            $keyword = Values::keyword($value);
            if ($keyword === 'revert-layer') {
                // Only var() gets this far; the literal keyword is refused by the compiler.
                $this->warnings->add("Unsupported value \"revert-layer\" for \"$name\"; treated as revert");
                $keyword = 'revert';
            }
            if ($keyword === 'revert') {
                $fallback = $userAgent[$name] ?? null;

                return $fallback === null || $fallback === $entry
                    ? ['unset', null]
                    : $this->resolve($name, $userAgent, [], $variables, $context);
            }
            if ($keyword === 'inherit' || $keyword === 'initial' || $keyword === 'unset') {
                return [$keyword, null];
            }

            return ['value', Properties::compute($name, $value, $context)];
        } catch (InvalidValue $e) {
            $this->compiler->invalid($source ?? $name, $value, $e->getMessage());

            return ['unset', null];
        }
    }
}
