<?php

declare(strict_types=1);

namespace Papyrus\Css;

use Papyrus\Style\BorderStyle;
use Papyrus\Style\Color;
use Papyrus\Style\CounterLetters;
use Papyrus\Style\Length;

/**
 * The supported longhands: the ComputedStyle field each one sets, and how its value is computed.
 * StyleBuilder joins the fields of "position", "float", "clear" and "overflow" into one.
 */
final class Properties
{
    /** @var array<string, array{string, bool}> longhand => [field, inherited] */
    public const array FIELDS = [
        'display' => ['display', false],
        'counter-reset' => ['counterReset', false],
        'counter-increment' => ['counterIncrement', false],
        'counter-set' => ['counterSet', false],
        'string-set' => ['stringSet', false],
        'position' => ['running', false],
        'float' => ['float', false],
        'initial-letter' => ['initialLetter', false],
        'clear' => ['clear', false],
        'overflow-x' => ['overflowX', false],
        'overflow-y' => ['overflowY', false],
        'margin-top' => ['marginTop', false],
        'margin-right' => ['marginRight', false],
        'margin-bottom' => ['marginBottom', false],
        'margin-left' => ['marginLeft', false],
        'padding-top' => ['paddingTop', false],
        'padding-right' => ['paddingRight', false],
        'padding-bottom' => ['paddingBottom', false],
        'padding-left' => ['paddingLeft', false],
        'border-top-width' => ['borderTopWidth', false],
        'border-right-width' => ['borderRightWidth', false],
        'border-bottom-width' => ['borderBottomWidth', false],
        'border-left-width' => ['borderLeftWidth', false],
        'border-top-style' => ['borderTopStyle', false],
        'border-right-style' => ['borderRightStyle', false],
        'border-bottom-style' => ['borderBottomStyle', false],
        'border-left-style' => ['borderLeftStyle', false],
        'border-top-color' => ['borderTopColor', false],
        'border-right-color' => ['borderRightColor', false],
        'border-bottom-color' => ['borderBottomColor', false],
        'border-left-color' => ['borderLeftColor', false],
        'width' => ['width', false],
        'height' => ['height', false],
        'min-width' => ['minWidth', false],
        'min-height' => ['minHeight', false],
        'max-width' => ['maxWidth', false],
        'max-height' => ['maxHeight', false],
        'box-sizing' => ['borderBox', false],
        'border-top-left-radius' => ['borderTopLeftRadius', false],
        'border-top-right-radius' => ['borderTopRightRadius', false],
        'border-bottom-right-radius' => ['borderBottomRightRadius', false],
        'border-bottom-left-radius' => ['borderBottomLeftRadius', false],
        'opacity' => ['opacity', false],
        'mix-blend-mode' => ['blendMode', false],
        'box-shadow' => ['boxShadow', false],
        'transform' => ['transform', false],
        'transform-origin' => ['transformOrigin', false],
        'color' => ['color', true],
        'background-color' => ['backgroundColor', false],
        'background-image' => ['backgroundImage', false],
        'background-position' => ['backgroundPosition', false],
        'background-size' => ['backgroundSize', false],
        'background-repeat' => ['backgroundRepeat', false],
        'background-attachment' => ['backgroundAttachment', false],
        'background-origin' => ['backgroundOrigin', false],
        'background-clip' => ['backgroundClip', false],
        // Both longhands share one field, see StyleBuilder::apply()
        'object-fit' => ['objectFit', false],
        'object-position' => ['objectFit', false],
        'font-family' => ['fontFamily', true],
        'font-size' => ['fontSize', true],
        'font-weight' => ['fontWeight', true],
        'font-style' => ['italic', true],
        'line-height' => ['lineHeight', true],
        'vertical-align' => ['baselineShift', false],
        'text-align' => ['textAlign', true],
        'text-indent' => ['textIndent', true],
        'text-decoration-line' => ['textDecoration', false],
        'text-transform' => ['textTransform', true],
        'white-space' => ['whiteSpace', true],
        'overflow-wrap' => ['breakWords', true],
        'word-break' => ['wordBreak', true],
        'line-break' => ['lineBreak', true],
        'letter-spacing' => ['letterSpacing', true],
        'list-style-type' => ['listStyleType', true],
        'visibility' => ['visible', true],
        'break-before' => ['breakBefore', false],
        'break-after' => ['breakAfter', false],
        'break-inside' => ['breakInside', false],
        'orphans' => ['orphans', true],
        'widows' => ['widows', true],
        'direction' => ['direction', true],
        'unicode-bidi' => ['unicodeBidi', false],
        // Set from the lang attribute, which is what picks a font's forms for a language.
        '-x-lang' => ['language', true],
        'table-layout' => ['tableFixed', false],
        'border-collapse' => ['borderCollapse', true],
        'border-spacing' => ['borderSpacing', true],
        'caption-side' => ['captionSide', true],
        'empty-cells' => ['emptyCells', true],
    ];

    /** Logical properties => the physical one they stand for, when text runs left to right and right to left */
    public const array LOGICAL = [
        'margin-inline-start' => ['margin-left', 'margin-right'],
        'margin-inline-end' => ['margin-right', 'margin-left'],
        'padding-inline-start' => ['padding-left', 'padding-right'],
        'padding-inline-end' => ['padding-right', 'padding-left'],
        'border-inline-start-width' => ['border-left-width', 'border-right-width'],
        'border-inline-start-style' => ['border-left-style', 'border-right-style'],
        'border-inline-start-color' => ['border-left-color', 'border-right-color'],
        'border-inline-end-width' => ['border-right-width', 'border-left-width'],
        'border-inline-end-style' => ['border-right-style', 'border-left-style'],
        'border-inline-end-color' => ['border-right-color', 'border-left-color'],
    ];

    /**
     * The logical names and the physical sides they can stand for. Which of two declarations is
     * the stronger can be asked only once the direction is known, so the cascade keeps these in
     * the order it applied them.
     */
    public const array SIDED = self::LOGICAL + [
        'margin-left' => true, 'margin-right' => true, 'padding-left' => true, 'padding-right' => true,
        'border-left-width' => true, 'border-right-width' => true, 'border-left-style' => true,
        'border-right-style' => true, 'border-left-color' => true, 'border-right-color' => true,
    ];

    private const array FONT_SIZES = [
        'xx-small' => 9.0, 'x-small' => 10.0, 'small' => 13.0, 'medium' => 16.0,
        'large' => 18.0, 'x-large' => 24.0, 'xx-large' => 32.0, 'xxx-large' => 48.0,
    ];

    private const array TABLE_PARTS = [
        'table', 'table-row', 'table-cell', 'table-caption', 'table-row-group', 'table-header-group',
        'table-footer-group', 'table-column', 'table-column-group',
    ];

    private const array BLEND_MODES = [
        'normal', 'multiply', 'screen', 'overlay', 'darken', 'lighten', 'color-dodge', 'color-burn',
        'hard-light', 'soft-light', 'difference', 'exclusion', 'hue', 'saturation', 'color', 'luminosity',
    ];

    public const array LIST_TYPES = [
        'none', 'disc', 'circle', 'square', 'decimal', 'decimal-leading-zero', 'lower-alpha', 'upper-alpha',
        'lower-latin', 'upper-latin', 'lower-roman', 'upper-roman', 'lower-greek', 'bengali',
        'arabic-indic', 'persian', 'hebrew',
        'devanagari', 'gurmukhi', 'gujarati', 'oriya', 'tamil', 'telugu', 'kannada', 'malayalam',
    ];

    /** Counters or strings that one declaration may name, and parts that one string may have */
    private const int MAX_NAMES = 100;

    /** Whether a list style or counter() can write in this style */
    public static function isListStyle(string $name): bool
    {
        return in_array($name, self::LIST_TYPES, true) || CounterLetters::has($name);
    }

    /** @return list<string> every longhand that "all" resets, which leaves the direction alone */
    public static function names(): array
    {
        return array_keys(array_diff_key(self::FIELDS, ['direction' => true, 'unicode-bidi' => true, '-x-lang' => true]));
    }

    public static function has(string $name): bool
    {
        return isset(self::FIELDS[$name]) || isset(self::LOGICAL[$name]) || $name === 'content';
    }

    /**
     * The computed value of one longhand. line-height gives a float factor, a Length in px or
     * null for normal,
     * content a list of parts or null, everything else the ComputedStyle field value.
     * currentcolor resolves to $context->currentColor.
     *
     * @param  list<Token>  $value  without var() or CSS-wide keywords
     */
    public static function compute(string $name, array $value, PropertyContext $context): mixed
    {
        if ($name === 'content') {
            return Content::parse($value, $context->warnings);
        }
        if ($name === 'font-family') {
            return self::fontFamily($value);
        }
        if ($name === 'text-decoration-line') {
            return self::decoration($value);
        }
        if (str_starts_with($name, 'background-') && $name !== 'background-color') {
            return BackgroundValues::compute($name, $value, $context);
        }
        if ($name === 'transform') {
            return TransformValues::parse($value, $context);
        }
        if ($name === 'transform-origin') {
            return TransformValues::origin($value, $context->values);
        }
        if ($name === 'object-fit') {
            return ObjectValues::fit($value);
        }
        if ($name === 'object-position') {
            return ObjectValues::position($value, $context->values);
        }
        if ($name === 'box-shadow') {
            return ShadowValues::parse($value, $context);
        }
        if (str_starts_with($name, 'counter-')) {
            if ($name === 'counter-increment') {
                return self::counters($value, 1);
            }
            // Unlike in CSS, pages start at 1: a missing number almost always means "start again".
            $counters = self::counters($value, 0, ['page' => 1]);
            if (self::isUnnumbered($value, 'page')) {
                $context->warnings->add("\"$name: page\" has no number; Papyrus starts at 1, other tools may start at 0. Write \"$name: page 1\"");
            }

            return $counters;
        }
        if ($name === 'string-set') {
            return self::strings($value, $context);
        }
        if ($name === 'position') {
            return self::position($value);
        }
        $parts = Values::components($value);
        if (str_ends_with($name, '-radius')) {
            return self::radius($parts, $context->values);
        }
        if ($name === 'border-spacing') {
            return self::spacing($parts, $context->values);
        }
        if ($name === 'initial-letter') {
            return self::initialLetter($parts, $context->values);
        }
        if (count($parts) !== 1) {
            throw new InvalidValue();
        }
        $part = $parts[0];
        $keyword = Values::keyword($part);
        $values = $context->values;

        // Which side a logical property is does not change what values it takes.
        $name = self::LOGICAL[$name][0] ?? $name;

        return match ($name) {
            'direction' => self::oneOf($keyword, ['ltr', 'rtl']),
            '-x-lang' => self::language($part[0]),
            'unicode-bidi' => self::oneOf($keyword, ['normal', 'embed', 'isolate', 'bidi-override', 'isolate-override', 'plaintext']),
            'display' => self::display($keyword, $context),
            'float' => self::oneOf($keyword, ['none', 'left', 'right', 'inline-start', 'inline-end']),
            'clear' => self::oneOf($keyword, ['none', 'left', 'right', 'both', 'inline-start', 'inline-end']),
            // "overlay" is an old name of "auto".
            'overflow-x', 'overflow-y' => $keyword === 'overlay' ? 'auto' : self::oneOf($keyword, ['visible', 'hidden', 'scroll', 'auto', 'clip']),
            'mix-blend-mode' => self::oneOf($keyword, self::BLEND_MODES),
            'opacity' => max(0.0, min(1.0, $part[0]->type === 'percentage' && count($part) === 1
                ? Calc::finite($part[0]->number) / 100
                : Values::number($part, $values))),
            'margin-top', 'margin-right', 'margin-bottom', 'margin-left' => $keyword === 'auto' ? null : Values::length($part, $values),
            'padding-top', 'padding-right', 'padding-bottom', 'padding-left' => Values::length($part, $values, true, false),
            'border-top-width', 'border-right-width', 'border-bottom-width', 'border-left-width' => match ($keyword) {
                'thin' => 1.0, 'medium' => 3.0, 'thick' => 5.0,
                default => Values::length($part, $values, false, false)->px,
            },
            'border-top-style', 'border-right-style', 'border-bottom-style', 'border-left-style' => BorderStyle::tryFrom($keyword ?? '') ?? throw new InvalidValue(),
            'border-top-color', 'border-right-color', 'border-bottom-color', 'border-left-color',
            'color', 'background-color' => Values::color($part, $context->currentColor),
            'width', 'height' => $keyword === 'auto' ? null : Values::length($part, $values, true, false),
            'min-width', 'min-height' => $keyword === 'auto' ? new Length(0) : Values::length($part, $values, true, false),
            'max-width', 'max-height' => $keyword === 'none' ? null : Values::length($part, $values, true, false),
            'box-sizing' => match ($keyword) {
                'border-box' => true, 'content-box' => false, default => throw new InvalidValue(),
            },
            'font-size' => self::fontSize($part, $keyword, $context),
            'font-weight' => self::fontWeight($part, $keyword, $context),
            'font-style' => self::fontStyle($part),
            'line-height' => self::lineHeight($part, $keyword, $values),
            'vertical-align' => self::verticalAlign($part, $keyword, $context),
            'text-align' => match ($keyword) {
                // The -webkit- ones also place child blocks, as <center> and the align attribute do.
                // -internal-center is for th: centred unless a parent sets an alignment.
                'left', 'right', 'start', 'end', 'center', 'justify', '-webkit-left', '-webkit-right', '-webkit-center', '-internal-center' => $keyword,
                default => throw new InvalidValue(),
            },
            'text-indent' => Values::length($part, $values),
            'text-transform' => self::oneOf($keyword, ['none', 'uppercase', 'lowercase', 'capitalize']),
            'white-space' => self::oneOf($keyword, ['normal', 'nowrap', 'pre', 'pre-wrap', 'pre-line']),
            'overflow-wrap' => self::oneOf($keyword, ['normal', 'break-word', 'anywhere']) !== 'normal',
            'word-break' => self::oneOf($keyword, ['normal', 'keep-all', 'break-all', 'break-word']),
            'line-break' => self::oneOf($keyword, ['auto', 'loose', 'normal', 'strict', 'anywhere']),
            'letter-spacing' => $keyword === 'normal' ? 0.0 : Values::length($part, $values, false)->px,
            'list-style-type' => $keyword !== null && self::isListStyle($keyword) ? $keyword : throw new InvalidValue(),
            'visibility' => self::visibility($keyword, $context),
            'break-before', 'break-after' => match ($keyword) {
                'auto', 'column', 'avoid-column' => 'auto',
                'avoid', 'avoid-page' => 'avoid',
                'page', 'always', 'all', 'left', 'right', 'recto', 'verso' => 'page',
                default => throw new InvalidValue(),
            },
            'break-inside' => match ($keyword) {
                'auto', 'avoid-column' => 'auto',
                'avoid', 'avoid-page' => 'avoid',
                default => throw new InvalidValue(),
            },
            'table-layout' => self::oneOf($keyword, ['auto', 'fixed']) === 'fixed',
            'border-collapse' => self::oneOf($keyword, ['separate', 'collapse']) === 'collapse',
            'caption-side' => self::oneOf($keyword, ['top', 'bottom']),
            'empty-cells' => self::oneOf($keyword, ['show', 'hide']) === 'show',
            'orphans', 'widows' => self::positiveInteger($part, $values),
            default => throw new InvalidValue(),
        };
    }

    /**
     * The horizontal and vertical radius of one corner.
     *
     * @param  list<non-empty-list<Token>>  $parts
     * @return array{Length, Length}
     */
    private static function radius(array $parts, ValueContext $values): array
    {
        if ($parts === [] || count($parts) > 2) {
            throw new InvalidValue();
        }
        $radii = array_map(static fn (array $part): Length => Values::length($part, $values, true, false), $parts);

        return [$radii[0], $radii[1] ?? $radii[0]];
    }

    /**
     * Names, each with an optional whole number.
     *
     * @param  list<Token>  $value
     * @param  array<string, int>  $defaults  for names that start elsewhere than the others
     * @return list<array{string, int}>
     */
    private static function counters(array $value, int $default, array $defaults = []): array
    {
        if (Values::keyword($value) === 'none') {
            return [];
        }
        $result = [];
        $numbered = true;
        foreach (Values::components($value) ?: throw new InvalidValue() as $part) {
            $token = count($part) === 1 ? $part[0] : throw new InvalidValue();
            if ($token->type === 'number' && ! $numbered && preg_match('/^[+-]?\d+$/D', $token->raw) === 1) {
                // At least 32 bits, as CSS Lists asks; larger numbers stop at the ends.
                $name = $result[count($result) - 1][0];
                array_pop($result);
                $result[] = [$name, (int) max(-2147483648.0, min(2147483647.0, $token->number))];
                $numbered = true;
            } elseif ($token->type === 'ident' && strtolower($token->value) !== 'none' && count($result) < self::MAX_NAMES) {
                $result[] = [$token->value, $defaults[$token->value] ?? $default];
                $numbered = false;
            } else {
                throw new InvalidValue();
            }
        }

        return $result;
    }

    /** @param list<Token> $value of a counter property, already found valid */
    private static function isUnnumbered(array $value, string $counter): bool
    {
        $parts = Values::components($value);
        foreach ($parts as $i => $part) {
            if ($part[0]->type === 'ident' && $part[0]->value === $counter && ($parts[$i + 1][0]->type ?? null) !== 'number') {
                return true;
            }
        }

        return false;
    }

    /**
     * "name content-list", more than once if wanted.
     *
     * @param  list<Token>  $value
     * @return list<array{string, list<mixed>}>
     */
    private static function strings(array $value, PropertyContext $context): array
    {
        if (Values::keyword($value) === 'none') {
            return [];
        }
        $result = [];
        $name = null;
        $content = [];
        foreach ([...Values::components($value), [new Token(',', ',')]] as $part) {
            if ($part[0]->type === ',') {
                if ($name === null || $content === [] || count($result) >= self::MAX_NAMES) {
                    throw new InvalidValue();
                }
                $parts = array_merge(...array_map(
                    static fn (array $item): array => Content::parse($item, $context->warnings, true) ?? [],
                    $content,
                ));
                // Every part costs time at every element, also one that adds no text.
                $result[] = count($parts) <= self::MAX_NAMES ? [$name, $parts] : throw new InvalidValue();
                [$name, $content] = [null, []];
            } elseif ($name === null) {
                $name = count($part) === 1 && $part[0]->type === 'ident' ? $part[0]->value : throw new InvalidValue();
            } else {
                $content[] = $part;
            }
        }

        return $result;
    }

    /**
     * "static", or "running(name)", which takes the element out of the flow for element().
     *
     * @param  list<Token>  $value
     */
    private static function position(array $value): ?string
    {
        if (Values::keyword($value) === 'static') {
            return null;
        }
        $words = array_values(array_filter($value, static fn (Token $token): bool => $token->type !== 'ws'));
        $running = count($words) === 3 && $words[0]->type === 'function' && $words[0]->value === 'running'
            && $words[1]->type === 'ident' && $words[2]->type === ')';

        return $running ? $words[1]->value : throw new InvalidValue();
    }

    /** A string holding a language tag, or nothing where the language is not known. */
    /** A language tag, or nothing. A stylesheet can write this too, and the tag is kept in cache keys. */
    private static function language(Token $token): string
    {
        return $token->type === 'string' && preg_match('/^(?:[a-z0-9]{1,8}(?:-[a-z0-9]{1,8}){0,4})?$/iD', $token->value) === 1
            ? strtolower($token->value)
            : throw new InvalidValue();
    }

    /**
     * "normal", or a height of one line or more with the line to stand on: a whole number, "drop"
     * or "raise" (CSS Inline 3, 7). Without one the letter sinks as deep as it is high.
     *
     * @param  list<list<Token>>  $parts
     * @return array{float, int}|null
     */
    private static function initialLetter(array $parts, ValueContext $context): ?array
    {
        if (count($parts) === 1 && Values::keyword($parts[0]) === 'normal') {
            return null;
        }
        $size = $sink = null;
        foreach ($parts as $part) {
            $keyword = Values::keyword($part);
            if ($sink === null && ($keyword === 'drop' || $keyword === 'raise')) {
                $sink = $keyword === 'raise' ? 1 : 0;
            } elseif ($size === null && count($part) === 1 && $part[0]->type === 'number') {
                $size = Values::number($part, $context);
            } elseif ($sink === null && $size !== null && count($part) === 1 && $part[0]->type === 'number') {
                $number = Values::number($part, $context);
                $sink = $number >= 1 && floor($number) === $number ? (int) min(100.0, $number) : throw new InvalidValue();
            } else {
                throw new InvalidValue();
            }
        }
        if ($size === null || $size < 1) {
            throw new InvalidValue();
        }
        $size = min(100.0, $size);

        return [$size, $sink === null || $sink === 0 ? (int) $size : $sink];
    }

    /** @param list<string> $allowed */
    private static function oneOf(?string $keyword, array $allowed): string
    {
        return $keyword !== null && in_array($keyword, $allowed, true) ? $keyword : throw new InvalidValue();
    }

    private static function display(?string $keyword, PropertyContext $context): string
    {
        if (in_array($keyword, ['block', 'inline', 'list-item', 'flow-root', 'none', ...self::TABLE_PARTS], true)) {
            return $keyword;
        }
        $used = match (true) {
            $keyword === 'inline-table' => 'table',
            in_array($keyword, ['inline-block', 'inline-flex', 'inline-grid', 'contents'], true) => 'inline',
            in_array($keyword, ['flex', 'grid'], true) => 'block',
            default => throw new InvalidValue(),
        };
        $context->warnings->add("Unsupported display value \"$keyword\"; treated as $used");

        return $used;
    }

    /** @param non-empty-list<Token> $part */
    private static function fontSize(array $part, ?string $keyword, PropertyContext $context): float
    {
        $parent = $context->parentFontSize;
        if ($keyword !== null) {
            return match ($keyword) {
                'smaller' => $parent / 1.2,
                'larger' => $parent * 1.2,
                default => self::FONT_SIZES[$keyword] ?? throw new InvalidValue(),
            };
        }

        return max(0.0, Values::length($part, $context->values, true, false)->resolve($parent));
    }

    /** @param non-empty-list<Token> $part */
    private static function fontWeight(array $part, ?string $keyword, PropertyContext $context): int
    {
        $parent = $context->parentWeight;
        if ($keyword !== null) {
            return match ($keyword) {
                'normal' => 400,
                'bold' => 700,
                'bolder' => $parent < 350 ? 400 : ($parent < 550 ? 700 : max($parent, 900)),
                'lighter' => $parent < 100 ? $parent : ($parent < 550 ? 100 : ($parent < 750 ? 400 : 700)),
                default => throw new InvalidValue(),
            };
        }
        $weight = Values::number($part, $context->values, false);

        return $weight >= 1 && $weight <= 1000 ? (int) round($weight) : throw new InvalidValue();
    }

    /** @param non-empty-list<Token> $part */
    private static function fontStyle(array $part): bool
    {
        return match (Values::keyword($part)) {
            'normal' => false,
            'italic', 'oblique' => true,
            default => throw new InvalidValue(),
        };
    }

    /** @param non-empty-list<Token> $part */
    private static function lineHeight(array $part, ?string $keyword, ValueContext $values): float|Length|null
    {
        if ($keyword === 'normal') {
            return null;
        }
        $first = $part[0];
        if ($first->type === 'number' || ($first->type === 'function' && Calc::evaluate($part, $values)[2])) {
            return Values::number($part, $values, false);
        }

        return new Length(max(0.0, Values::length($part, $values, true, false)->resolve($values->fontSize)));
    }

    /**
     * Baseline shift relative to the parent, positive is up, or a keyword that StyleBuilder deals with.
     *
     * @param  non-empty-list<Token>  $part
     */
    private static function verticalAlign(array $part, ?string $keyword, PropertyContext $context): float|string
    {
        if (in_array($keyword, ['top', 'middle', 'bottom', 'text-top', 'text-bottom'], true)) {
            return $keyword;
        }

        return match ($keyword) {
            'baseline' => 0.0,
            'sub' => -0.2 * $context->parentFontSize,
            'super' => 0.33 * $context->parentFontSize,
            default => Values::length($part, $context->values)->resolve($context->lineHeight),
        };
    }

    private static function visibility(?string $keyword, PropertyContext $context): bool
    {
        if ($keyword === 'collapse') {
            $context->warnings->add('Unsupported value "collapse" for "visibility"; treated as hidden');
        }

        return self::oneOf($keyword, ['visible', 'hidden', 'collapse']) === 'visible';
    }

    /**
     * @param  list<non-empty-list<Token>>  $parts
     * @return array{float, float}
     */
    private static function spacing(array $parts, ValueContext $values): array
    {
        if ($parts === [] || count($parts) > 2) {
            throw new InvalidValue();
        }
        $across = Values::length($parts[0], $values, false, false)->px;

        return [$across, isset($parts[1]) ? Values::length($parts[1], $values, false, false)->px : $across];
    }

    /** @param non-empty-list<Token> $part */
    private static function positiveInteger(array $part, ValueContext $values): int
    {
        $number = Values::number($part, $values);

        return $number >= 1 && $number === floor($number) ? (int) $number : throw new InvalidValue();
    }

    /**
     * @param  list<Token>  $value
     * @return list<string>
     */
    private static function fontFamily(array $value): array
    {
        $families = [];
        foreach (Selector::split($value) as $family) {
            if (count($family) === 1 && $family[0]->type === 'string') {
                $families[] = mb_strtolower($family[0]->value, 'UTF-8');

                continue;
            }
            $words = [];
            foreach ($family as $token) {
                if ($token->type === 'ident') {
                    $words[] = $token->value;
                } elseif ($token->type !== 'ws') {
                    throw new InvalidValue();
                }
            }
            if ($words === []) {
                throw new InvalidValue();
            }
            $families[] = mb_strtolower(implode(' ', $words), 'UTF-8');
        }

        return $families;
    }

    /**
     * @param  list<Token>  $value
     * @return list<string>
     */
    private static function decoration(array $value): array
    {
        if (Values::keyword($value) === 'none') {
            return [];
        }
        $lines = [];
        foreach (Values::components($value) as $part) {
            $line = self::oneOf(Values::keyword($part), ['underline', 'overline', 'line-through', 'blink']);
            if ($line !== 'blink') {
                $lines[] = $line;
            }
        }

        return $value === [] ? throw new InvalidValue() : $lines;
    }
}
