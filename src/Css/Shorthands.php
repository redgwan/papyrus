<?php

declare(strict_types=1);

namespace Papyrus\Css;

use Papyrus\Diagnostics\Warnings;

/** Expands shorthands (and legacy aliases) into longhand values. */
final class Shorthands
{
    private const array SIDES = ['top', 'right', 'bottom', 'left'];

    private const array WIDE = ['inherit', 'initial', 'unset', 'revert', 'revert-layer'];

    private const array LINE_STYLES = [
        'none', 'hidden', 'solid', 'dashed', 'dotted', 'double', 'groove', 'ridge', 'inset', 'outset',
    ];

    private const array STRETCH = [
        'ultra-condensed', 'extra-condensed', 'condensed', 'semi-condensed',
        'semi-expanded', 'expanded', 'extra-expanded', 'ultra-expanded',
    ];

    private const array BACKGROUND_KEYWORDS = [
        'none', 'repeat', 'repeat-x', 'repeat-y', 'no-repeat', 'space', 'round', 'scroll', 'fixed', 'local',
        'left', 'right', 'top', 'bottom', 'center', 'cover', 'contain', 'auto', 'border-box', 'padding-box',
        'content-box', 'text',
    ];

    /**
     * @return list<string>|null the longhands a shorthand or alias sets, or null for anything else
     */
    public static function longhands(string $name): ?array
    {
        return match ($name) {
            'margin', 'padding' => self::sides("$name-", ''),
            'border-width', 'border-style', 'border-color' => self::sides('border-', substr($name, 6)),
            'border-top', 'border-right', 'border-bottom', 'border-left' => ["$name-width", "$name-style", "$name-color"],
            'border' => [...self::sides('border-', '-width'), ...self::sides('border-', '-style'), ...self::sides('border-', '-color')],
            'background' => ['background-color'],
            'font' => ['font-style', 'font-weight', 'font-size', 'line-height', 'font-family'],
            'list-style' => ['list-style-type'],
            'text-decoration' => ['text-decoration-line'],
            'page-break-before' => ['break-before'],
            'page-break-after' => ['break-after'],
            'page-break-inside' => ['break-inside'],
            'word-wrap' => ['overflow-wrap'],
            'all' => Properties::names(),
            default => null,
        };
    }

    /**
     * @param  list<Token>  $value
     * @return array<string, list<Token>> one entry per longhand
     */
    public static function expand(string $name, array $value, Warnings $warnings): array
    {
        $longhands = self::longhands($name) ?? throw new InvalidValue();
        $parts = Values::components($value);
        if ($parts === []) {
            throw new InvalidValue();
        }
        if (in_array(Values::keyword($value), self::WIDE, true)) {
            return array_fill_keys($longhands, $value);
        }

        return match ($name) {
            'margin', 'padding', 'border-width', 'border-style', 'border-color' => self::box($longhands, $parts),
            'border', 'border-top', 'border-right', 'border-bottom', 'border-left' => self::border($longhands, $parts),
            'background' => self::background($value, $warnings),
            'font' => self::font($value, $warnings),
            'list-style' => self::listStyle($parts, $warnings),
            'text-decoration' => self::textDecoration($parts, $warnings),
            'page-break-before', 'page-break-after' => [$longhands[0] => self::pageBreak($value, ['auto', 'always', 'avoid', 'left', 'right'])],
            'page-break-inside' => [$longhands[0] => self::pageBreak($value, ['auto', 'avoid'])],
            'word-wrap' => [$longhands[0] => $value],
            default => throw new InvalidValue(),
        };
    }

    /** @return list<string> */
    private static function sides(string $prefix, string $suffix): array
    {
        return array_map(static fn (string $side): string => $prefix.$side.$suffix, self::SIDES);
    }

    /** @return list<Token> */
    private static function ident(string $name): array
    {
        return [new Token('ident', $name, $name)];
    }

    /**
     * One to four values in top, right, bottom, left order.
     *
     * @param  list<string>  $longhands
     * @param  list<non-empty-list<Token>>  $parts
     * @return array<string, list<Token>>
     */
    private static function box(array $longhands, array $parts): array
    {
        if (count($parts) > 4) {
            throw new InvalidValue();
        }
        $top = $parts[0];
        $right = $parts[1] ?? $top;

        return array_combine($longhands, [$top, $right, $parts[2] ?? $top, $parts[3] ?? $right]);
    }

    /**
     * Width, style and colour in any order.
     *
     * @param  list<string>  $longhands
     * @param  list<non-empty-list<Token>>  $parts
     * @return array<string, list<Token>>
     */
    private static function border(array $longhands, array $parts): array
    {
        $found = [];
        foreach ($parts as $part) {
            $keyword = Values::keyword($part);
            $kind = match (true) {
                in_array($keyword, self::LINE_STYLES, true) => 'style',
                self::isWidth($part) => 'width',
                self::isColor($part) => 'color',
                default => throw new InvalidValue(),
            };
            if (isset($found[$kind])) {
                throw new InvalidValue();
            }
            $found[$kind] = $part;
        }
        $result = [];
        foreach ($longhands as $longhand) {
            $result[$longhand] = $found[substr($longhand, (int) strrpos($longhand, '-') + 1)] ?? self::ident('initial');
        }

        return $result;
    }

    /** @param non-empty-list<Token> $part */
    private static function isWidth(array $part): bool
    {
        if (in_array(Values::keyword($part), ['thin', 'medium', 'thick'], true)) {
            return true;
        }
        try {
            Values::length($part, new ValueContext(), false, false);

            return true;
        } catch (InvalidValue) {
            return false;
        }
    }

    /** @param non-empty-list<Token> $part */
    private static function isColor(array $part): bool
    {
        try {
            Values::color($part);

            return true;
        } catch (InvalidValue) {
            return false;
        }
    }

    /**
     * @param  list<Token>  $value
     * @return array<string, list<Token>>
     */
    private static function background(array $value, Warnings $warnings): array
    {
        $layers = Selector::split($value);
        $color = null;
        $ignored = count($layers) > 1;
        foreach ($layers as $i => $layer) {
            foreach (Values::components($layer) as $part) {
                if (self::isColor($part)) {
                    // Only the last layer may carry a colour.
                    if ($color !== null || $i !== count($layers) - 1) {
                        throw new InvalidValue();
                    }
                    $color = $part;

                    continue;
                }
                $first = $part[0];
                $known = in_array(Values::keyword($part), self::BACKGROUND_KEYWORDS, true)
                    || in_array($first->type, ['url', 'number', 'percentage', 'dimension', '/'], true)
                    || ($first->type === 'function' && preg_match('/gradient$|^(?:url|image|image-set|calc)$/', $first->value) === 1);
                if (! $known) {
                    throw new InvalidValue();
                }
                $ignored = $ignored || Values::keyword($part) !== 'none';
            }
        }
        if ($ignored) {
            $warnings->add('Only the colour of the "background" shorthand is supported');
        }

        return ['background-color' => $color ?? self::ident('transparent')];
    }

    /**
     * [style || variant || weight || stretch]? size[/line-height] family
     *
     * @param  list<Token>  $value
     * @return array<string, list<Token>>
     */
    private static function font(array $value, Warnings $warnings): array
    {
        $result = [
            'font-style' => self::ident('normal'),
            'font-weight' => self::ident('normal'),
            'line-height' => self::ident('normal'),
        ];
        $i = 0;
        $count = count($value);
        $next = static function () use ($value, &$i, $count): ?array {
            while ($i < $count && $value[$i]->type === 'ws') {
                $i++;
            }
            if ($i >= $count) {
                return null;
            }
            $start = $i;
            $depth = 0;
            do {
                $depth += match ($value[$i]->type) {
                    'function', '(' => 1, ')' => -1, default => 0,
                };
                $single = in_array($value[$i]->type, ['/', ','], true);
                $i++;
            } while (! $single && $i < $count && ($depth > 0 || ! in_array($value[$i]->type, ['ws', '/', ','], true)));

            return array_slice($value, $start, $i - $start);
        };
        while (true) {
            $part = $next() ?? throw new InvalidValue();
            $keyword = Values::keyword($part);
            if ($keyword === 'normal') {
                continue;
            }
            if ($keyword === 'italic' || $keyword === 'oblique') {
                $result['font-style'] = $part;
            } elseif (in_array($keyword, ['bold', 'bolder', 'lighter'], true) || $part[0]->type === 'number' && $part[0]->number >= 1) {
                $result['font-weight'] = $part;
            } elseif ($keyword === 'small-caps') {
                $warnings->add('Ignored unsupported "small-caps" in "font"');
            } elseif (in_array($keyword, self::STRETCH, true)) {
                $warnings->add('Ignored unsupported font stretch in "font"');
            } else {
                break;
            }
        }
        $result['font-size'] = $part;
        $mark = $i;
        $after = $next();
        if ($after !== null && $after[0]->type === '/') {
            $result['line-height'] = $next() ?? throw new InvalidValue();
        } else {
            $i = $mark;
        }
        $family = Parser::trim(array_slice($value, $i));
        if ($family === []) {
            throw new InvalidValue();
        }
        $result['font-family'] = $family;

        return $result;
    }

    /**
     * @param  list<non-empty-list<Token>>  $parts
     * @return array<string, list<Token>>
     */
    private static function listStyle(array $parts, Warnings $warnings): array
    {
        $type = null;
        $none = false;
        foreach ($parts as $part) {
            $keyword = Values::keyword($part);
            if ($keyword === 'outside') {
                continue;
            }
            if ($keyword === 'none') {
                $none = true;
            } elseif ($keyword === 'inside' || $part[0]->type === 'url' || ($part[0]->type === 'function' && $part[0]->value === 'url')) {
                $warnings->add('Ignored unsupported list position or image in "list-style"');
            } elseif ($type === null && ($keyword !== null || $part[0]->type === 'string')) {
                $type = $part;
            } else {
                throw new InvalidValue();
            }
        }

        return ['list-style-type' => $type ?? self::ident($none ? 'none' : 'disc')];
    }

    /**
     * @param  list<non-empty-list<Token>>  $parts
     * @return array<string, list<Token>>
     */
    private static function textDecoration(array $parts, Warnings $warnings): array
    {
        $lines = [];
        foreach ($parts as $part) {
            $keyword = Values::keyword($part);
            if (in_array($keyword, ['none', 'underline', 'overline', 'line-through'], true)) {
                $lines = [...$lines, ...($lines === [] ? [] : [new Token('ws', ' ')]), ...$part];
            } elseif (in_array($keyword, ['wavy', 'dashed', 'dotted', 'double'], true)) {
                $warnings->add('Ignored unsupported style in "text-decoration"');
            } elseif (in_array($keyword, ['solid', 'currentcolor', 'auto', 'from-font', 'blink'], true)) {
                continue;
            } elseif (self::isColor($part) || self::isWidth($part) || $part[0]->type === 'percentage') {
                $warnings->add('Ignored unsupported colour or thickness in "text-decoration"');
            } else {
                throw new InvalidValue();
            }
        }

        return ['text-decoration-line' => $lines === [] ? self::ident('none') : $lines];
    }

    /**
     * @param  list<Token>  $value
     * @param  list<string>  $allowed
     * @return list<Token>
     */
    private static function pageBreak(array $value, array $allowed): array
    {
        $keyword = Values::keyword($value);
        if (! in_array($keyword, $allowed, true)) {
            throw new InvalidValue();
        }

        return $keyword === 'always' ? self::ident('page') : $value;
    }
}
