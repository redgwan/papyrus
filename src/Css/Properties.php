<?php

declare(strict_types=1);

namespace Papyrus\Css;

use Papyrus\Style\BorderStyle;
use Papyrus\Style\Color;
use Papyrus\Style\Length;

/** The supported longhands: the ComputedStyle field each one sets, and how its value is computed. */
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
        'color' => ['color', true],
        'background-color' => ['backgroundColor', false],
        'background-image' => ['backgroundImage', false],
        'background-position' => ['backgroundPosition', false],
        'background-size' => ['backgroundSize', false],
        'background-repeat' => ['backgroundRepeat', false],
        'background-attachment' => ['backgroundAttachment', false],
        'background-origin' => ['backgroundOrigin', false],
        'background-clip' => ['backgroundClip', false],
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
        'word-break' => ['breakWords', true],
        'letter-spacing' => ['letterSpacing', true],
        'list-style-type' => ['listStyleType', true],
        'visibility' => ['visible', true],
        'break-before' => ['breakBefore', false],
        'break-after' => ['breakAfter', false],
        'break-inside' => ['breakInside', false],
        'orphans' => ['orphans', true],
        'widows' => ['widows', true],
        'table-layout' => ['tableFixed', false],
        'border-collapse' => ['borderCollapse', true],
        'border-spacing' => ['borderSpacing', true],
        'caption-side' => ['captionSide', true],
        'empty-cells' => ['emptyCells', true],
    ];

    private const array FONT_SIZES = [
        'xx-small' => 9.0, 'x-small' => 10.0, 'small' => 13.0, 'medium' => 16.0,
        'large' => 18.0, 'x-large' => 24.0, 'xx-large' => 32.0, 'xxx-large' => 48.0,
    ];

    private const array TABLE_PARTS = [
        'table', 'table-row', 'table-cell', 'table-caption', 'table-row-group', 'table-header-group',
        'table-footer-group', 'table-column', 'table-column-group',
    ];

    private const array LIST_TYPES = [
        'none', 'disc', 'circle', 'square', 'decimal', 'decimal-leading-zero', 'lower-alpha', 'upper-alpha',
        'lower-latin', 'upper-latin', 'lower-roman', 'upper-roman', 'lower-greek', 'bengali',
        'devanagari', 'gurmukhi', 'gujarati', 'oriya', 'tamil', 'telugu', 'kannada', 'malayalam',
    ];

    /** Counters or strings that one declaration may name, and parts that one string may have */
    private const int MAX_NAMES = 100;

    /** @return list<string> every longhand that "all" resets */
    public static function names(): array
    {
        return array_keys(self::FIELDS);
    }

    public static function has(string $name): bool
    {
        return isset(self::FIELDS[$name]) || $name === 'content';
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
        if (str_starts_with($name, 'counter-')) {
            return self::counters($value, $name === 'counter-increment' ? 1 : 0);
        }
        if ($name === 'string-set') {
            return self::strings($value, $context);
        }
        if ($name === 'position') {
            return self::position($value);
        }
        $parts = Values::components($value);
        if ($name === 'border-spacing') {
            return self::spacing($parts, $context->values);
        }
        if (count($parts) !== 1) {
            throw new InvalidValue();
        }
        $part = $parts[0];
        $keyword = Values::keyword($part);
        $values = $context->values;

        return match ($name) {
            'display' => self::display($keyword, $context),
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
                'right', 'end' => 'right',
                // -webkit-center also centres child blocks, as <center> and align=center do.
                // -internal-center is for th: centred unless a parent sets an alignment.
                'start', 'left', 'center', 'justify', '-webkit-center', '-internal-center' => $keyword,
                default => throw new InvalidValue(),
            },
            'text-indent' => Values::length($part, $values),
            'text-transform' => self::oneOf($keyword, ['none', 'uppercase', 'lowercase', 'capitalize']),
            'white-space' => self::oneOf($keyword, ['normal', 'nowrap', 'pre', 'pre-wrap', 'pre-line']),
            'overflow-wrap' => self::oneOf($keyword, ['normal', 'break-word', 'anywhere']) !== 'normal',
            'word-break' => in_array(self::oneOf($keyword, ['normal', 'keep-all', 'break-all', 'break-word']), ['break-all', 'break-word'], true),
            'letter-spacing' => $keyword === 'normal' ? 0.0 : Values::length($part, $values, false)->px,
            'list-style-type' => self::oneOf($keyword, self::LIST_TYPES),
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
     * Names, each with an optional whole number.
     *
     * @param  list<Token>  $value
     * @return list<array{string, int}>
     */
    private static function counters(array $value, int $default): array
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
                $result[] = [$token->value, $default];
                $numbered = false;
            } else {
                throw new InvalidValue();
            }
        }

        return $result;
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

    /** @param list<string> $allowed */
    private static function oneOf(?string $keyword, array $allowed): string
    {
        return $keyword !== null && in_array($keyword, $allowed, true) ? $keyword : throw new InvalidValue();
    }

    private static function display(?string $keyword, PropertyContext $context): string
    {
        if (in_array($keyword, ['block', 'inline', 'list-item', 'none', ...self::TABLE_PARTS], true)) {
            return $keyword;
        }
        $used = match (true) {
            $keyword === 'inline-table' => 'table',
            in_array($keyword, ['inline-block', 'inline-flex', 'inline-grid', 'contents'], true) => 'inline',
            in_array($keyword, ['flow-root', 'flex', 'grid'], true) => 'block',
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
