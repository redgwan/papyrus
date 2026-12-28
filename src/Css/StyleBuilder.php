<?php

declare(strict_types=1);

namespace Papyrus\Css;

use Papyrus\Diagnostics\Warnings;
use Papyrus\Style\BorderStyle;
use Papyrus\Style\Color;
use Papyrus\Style\ComputedStyle;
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

    private float $rootFontSize = 16.0;

    public function __construct(
        private readonly Compiler $compiler,
        private readonly Warnings $warnings,
        private readonly float $viewportWidth,
        private readonly float $viewportHeight,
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
    }

    /**
     * @param  array<string, Entry>  $winners
     * @param  array<string, Entry>  $userAgent  winners among user-agent declarations, for "revert"
     */
    public function build(array $winners, array $userAgent, ?ComputedStyle $parent, bool $root): ComputedStyle
    {
        $declared = [];
        foreach ($winners as $name => $entry) {
            if (str_starts_with($name, '--')) {
                $declared[$name] = Values::keyword($entry[0]) === 'revert' ? ($userAgent[$name][0] ?? $entry[0]) : $entry[0];
            }
        }
        $inheritedCustom = $parent->custom ?? [];
        $variables = new Variables($declared, $inheritedCustom, $this->warnings);
        $custom = $declared === [] ? $inheritedCustom : $variables->all();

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

        $factor = $parent === null ? 1.2 : $this->factor($parent);
        $this->apply('font-size', $fields, $from, $winners, $userAgent, $variables, $context);
        $fontSize = $fields['fontSize'];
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
        } elseif ($lineHeight[0] === 'initial') {
            $factor = 1.2;
        }
        if ($factor !== false) {
            $fields['lineHeight'] = $factor * $fontSize;
        }
        $context->lineHeight = $fields['lineHeight'];

        unset($winners['font-size'], $winners['color'], $winners['line-height'], $winners['content']);
        $breakWords = null;
        foreach ($winners as $name => $entry) {
            if (! isset(Properties::FIELDS[$name])) {
                continue;
            }
            if ($name === 'overflow-wrap' || $name === 'word-break') {
                $this->apply($name, $fields, $from, $winners, $userAgent, $variables, $context);
                $breakWords = ($breakWords ?? false) || $fields['breakWords'];

                continue;
            }
            $this->apply($name, $fields, $from, $winners, $userAgent, $variables, $context);
        }
        $fields['breakWords'] = $breakWords ?? $fields['breakWords'];

        foreach (self::SIDES as $side) {
            if (in_array($fields["border{$side}Style"], [BorderStyle::None, BorderStyle::Hidden], true)) {
                $fields["border{$side}Width"] = 0.0;
            }
        }
        if ($root && $fields['display'] !== 'none' && $fields['display'] !== 'list-item') {
            $fields['display'] = 'block';
        }
        $style = new ComputedStyle(...$fields);
        $this->factors[$style] = $factor;

        return $style;
    }

    /** The line-height factor, or false when the line height is a length. */
    private function factor(ComputedStyle $style): float|false
    {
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
            $lines = match ($keyword) {
                'value' => $value,
                'inherit' => explode(' ', $from[$field]),
                default => [],
            };
            $all = array_filter([...explode(' ', $from[$field]), ...$lines]);
            $fields[$field] = implode(' ', array_unique($all));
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
        if ($source !== null) {
            $substituted = $variables->substitute($value);
            if ($substituted === null) {
                $this->compiler->invalid($source, $value);

                return ['unset', null];
            }
            $value = $substituted;
        }
        try {
            if ($source !== null && $source !== $name && ! Compiler::isKeyword(Values::keyword($value))) {
                $value = Shorthands::expand($source, $value, $this->warnings)[$name] ?? throw new InvalidValue();
            }
            $keyword = Values::keyword($value);
            if ($keyword === 'revert' || $keyword === 'revert-layer') {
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
