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

    private const array BACKGROUND_INITIAL = [
        'background-image' => 'none', 'background-position' => '0% 0%', 'background-size' => 'auto',
        'background-repeat' => 'repeat', 'background-attachment' => 'scroll',
        'background-origin' => 'padding-box', 'background-clip' => 'border-box',
    ];

    /**
     * @return list<string>|null the longhands a shorthand or alias sets, or null for anything else
     */
    public static function longhands(string $name): ?array
    {
        return match ($name) {
            'margin', 'padding' => self::sides("$name-", ''),
            'inset' => ['top', 'right', 'bottom', 'left'],
            'inset-block' => ['inset-block-start', 'inset-block-end'],
            'inset-inline' => ['inset-inline-start', 'inset-inline-end'],
            'border-width', 'border-style', 'border-color' => self::sides('border-', substr($name, 6)),
            'border-radius' => ['border-top-left-radius', 'border-top-right-radius', 'border-bottom-right-radius', 'border-bottom-left-radius'],
            'border-top', 'border-right', 'border-bottom', 'border-left' => ["$name-width", "$name-style", "$name-color"],
            'border' => [...self::sides('border-', '-width'), ...self::sides('border-', '-style'), ...self::sides('border-', '-color')],
            'background' => ['background-color', 'background-image', 'background-position', 'background-size',
                'background-repeat', 'background-attachment', 'background-origin', 'background-clip'],
            'font' => ['font-style', 'font-weight', 'font-size', 'line-height', 'font-family'],
            'list-style' => ['list-style-type'],
            'text-decoration' => ['text-decoration-line'],
            'page-break-before' => ['break-before'],
            'page-break-after' => ['break-after'],
            'page-break-inside' => ['break-inside'],
            'word-wrap' => ['overflow-wrap'],
            'overflow' => ['overflow-x', 'overflow-y'],
            'all' => Properties::names(),
            default => self::logical($name),
        };
    }

    /**
     * The flow-relative names. Text runs across the page, so the block sides are always the
     * top and bottom; which side is the start of a line the element's direction says, so those
     * stay logical until the style is built.
     *
     * @return list<string>|null
     */
    private static function logical(string $name): ?array
    {
        if (preg_match('/^(margin|padding|border)-(block|inline)(-start|-end)?(-width|-style|-color)?$/D', $name, $match) !== 1) {
            return null;
        }
        [, $box, $axis, $side, $part] = $match + [3 => '', 4 => ''];
        // Single margins and paddings of a line are longhands already.
        if (($part !== '' && $box !== 'border') || ($axis === 'inline' && $side !== '' && ($box !== 'border' || $part !== ''))) {
            return null;
        }
        $sides = $side === '' ? ['-start', '-end'] : [$side];
        $sides = $axis === 'block'
            ? array_map(static fn (string $s): string => $s === '-start' ? '-top' : '-bottom', $sides)
            : array_map(static fn (string $s): string => "-inline$s", $sides);
        $parts = $box !== 'border' ? [''] : ($part === '' ? ['-width', '-style', '-color'] : [$part]);
        $longhands = [];
        foreach ($parts as $each) {
            foreach ($sides as $one) {
                $longhands[] = $box.$one.$each;
            }
        }

        return $longhands;
    }

    /**
     * What a flow-relative shorthand or name sets. A border takes one value for both sides; the
     * others take one for each, or one for both.
     *
     * @param  list<string>  $longhands
     * @param  list<non-empty-list<Token>>  $parts
     * @return array<string, list<Token>>
     */
    private static function logicalValues(string $name, array $longhands, array $parts): array
    {
        // border-block, border-inline, and one side of a border
        if (preg_match('/^border-(block|inline)(-start|-end)?$/D', $name) === 1) {
            return self::border($longhands, $parts);
        }
        if (count($parts) > (count($longhands) === 1 ? 1 : 2)) {
            throw new InvalidValue();
        }
        $values = [];
        foreach ($longhands as $i => $longhand) {
            $values[$longhand] = $parts[$i] ?? $parts[0];
        }

        return $values;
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
            'margin', 'padding', 'inset', 'border-width', 'border-style', 'border-color' => self::box($longhands, $parts),
            'inset-block', 'inset-inline' => self::logicalValues($name, $longhands, $parts),
            'border', 'border-top', 'border-right', 'border-bottom', 'border-left' => self::border($longhands, $parts),
            'border-radius' => self::radius($longhands, $parts),
            'background' => self::background($value),
            'font' => self::font($value, $warnings),
            'list-style' => self::listStyle($parts, $warnings),
            'text-decoration' => self::textDecoration($parts, $warnings),
            'page-break-before', 'page-break-after' => [$longhands[0] => self::pageBreak($value, ['auto', 'always', 'avoid', 'left', 'right'])],
            'page-break-inside' => [$longhands[0] => self::pageBreak($value, ['auto', 'avoid'])],
            'word-wrap' => [$longhands[0] => $value],
            default => self::logicalValues($name, $longhands, $parts),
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
     * One to four horizontal radii and, after a slash, one to four vertical ones.
     *
     * @param  list<string>  $longhands  From the top left, clockwise
     * @param  list<non-empty-list<Token>>  $parts
     * @return array<string, list<Token>>
     */
    private static function radius(array $longhands, array $parts): array
    {
        $sides = [[]];
        foreach ($parts as $part) {
            if ($part[0]->type === '/') {
                $sides[] = [];
            } else {
                $sides[count($sides) - 1][] = $part;
            }
        }
        if (count($sides) > 2 || in_array([], $sides, true)) {
            throw new InvalidValue();
        }
        $across = self::box($longhands, $sides[0]);
        $down = isset($sides[1]) ? self::box($longhands, $sides[1]) : $across;
        $result = [];
        foreach ($longhands as $longhand) {
            $result[$longhand] = [...$across[$longhand], new Token('ws', ' '), ...$down[$longhand]];
        }

        return $result;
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
     * Each layer is image || position [/ size] || repeat || attachment || origin clip; the
     * last may also have the colour.
     *
     * @param  list<Token>  $value
     * @return array<string, list<Token>>
     */
    private static function background(array $value): array
    {
        $layers = Selector::split($value);
        $color = null;
        $result = [];
        foreach ($layers as $i => $layer) {
            $found = self::layer(Values::components($layer), $i === count($layers) - 1);
            $color = $found['color'] ?? $color;
            unset($found['color']);
            if ($i > BackgroundValues::MAX_LAYERS) {
                // One layer too many is enough for the warning; the rest are only checked.
                continue;
            }
            foreach (self::BACKGROUND_INITIAL as $name => $initial) {
                $part = $found[$name] ?? array_merge(...array_map(
                    static fn (string $word): array => [new Token('ws', ' '), ...self::word($word)],
                    explode(' ', $initial),
                ));
                $result[$name] ??= [];
                array_push($result[$name], ...($i > 0 ? [new Token(',', ',')] : []), ...Parser::trim($part));
            }
        }

        return ['background-color' => $color ?? self::ident('transparent')] + $result;
    }

    /**
     * @param  list<non-empty-list<Token>>  $parts
     * @return array<string, list<Token>> what this layer sets
     */
    private static function layer(array $parts, bool $last): array
    {
        $found = [];
        $set = static function (string $name, array $tokens) use (&$found): void {
            if (isset($found[$name])) {
                throw new InvalidValue();
            }
            $found[$name] = $tokens;
        };
        // Neighbouring parts that one property takes, joined by spaces.
        $run = static function (int &$i, int $max, \Closure $takes) use ($parts): array {
            $tokens = [];
            for ($n = 0; $n < $max && isset($parts[$i]) && $takes($parts[$i]); $n++, $i++) {
                array_push($tokens, ...($n > 0 ? [new Token('ws', ' ')] : []), ...$parts[$i]);
            }

            return $tokens;
        };
        for ($i = 0; isset($parts[$i]);) {
            $part = $parts[$i];
            $keyword = Values::keyword($part);
            if (BackgroundValues::isImage($part)) {
                $set('background-image', $part);
                $i++;
            } elseif (in_array($keyword, ['repeat-x', 'repeat-y'], true)) {
                $set('background-repeat', $part);
                $i++;
            } elseif (BackgroundValues::isRepeat($part)) {
                $set('background-repeat', $run($i, 2, BackgroundValues::isRepeat(...)));
            } elseif (in_array($keyword, ['scroll', 'fixed', 'local'], true)) {
                $set('background-attachment', $part);
                $i++;
            } elseif (in_array($keyword, BackgroundValues::BOXES, true)) {
                if (isset($found['background-clip'])) {
                    throw new InvalidValue();
                }
                $set(isset($found['background-origin']) ? 'background-clip' : 'background-origin', $part);
                $i++;
                if (isset($found['background-clip'])) {
                    continue;
                }
                if (in_array(Values::keyword($parts[$i] ?? []), BackgroundValues::BOXES, true)) {
                    $set('background-clip', $parts[$i++]);
                }
            } elseif (self::isColor($part)) {
                if (! $last) {
                    throw new InvalidValue();
                }
                $set('color', $part);
                $i++;
            } elseif (BackgroundValues::isPosition($part)) {
                $set('background-position', $run($i, 4, BackgroundValues::isPosition(...)));
                if (($parts[$i][0]->type ?? '') === '/') {
                    $i++;
                    $size = $run($i, 2, BackgroundValues::isSize(...));
                    $set('background-size', $size === [] ? throw new InvalidValue() : $size);
                }
            } else {
                throw new InvalidValue();
            }
        }
        // One box keyword sets both.
        if (isset($found['background-origin'])) {
            $found['background-clip'] ??= $found['background-origin'];
        }

        return array_map(array_values(...), $found);
    }

    /** @return list<Token> */
    private static function word(string $word): array
    {
        return $word === '0%' ? [new Token('percentage', '0%', '%', 0.0)] : self::ident($word);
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
