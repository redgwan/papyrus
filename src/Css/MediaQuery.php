<?php

declare(strict_types=1);

namespace Papyrus\Css;

use Papyrus\Budget;
use Papyrus\Diagnostics\Warnings;

/**
 * Evaluates Media Queries 4 for printed pages. Unknown features and broken syntax give
 * "unknown" (null here), which stays so through "not" and counts as false at the end.
 */
final class MediaQuery
{
    private const int MAX_DEPTH = 32;

    private const array PIXELS = [
        'px' => 1.0, 'in' => 96.0, 'cm' => 96 / 2.54, 'mm' => 96 / 25.4, 'q' => 96 / 101.6, 'pt' => 96 / 72,
        'pc' => 16.0, 'em' => 16.0, 'rem' => 16.0,
    ];

    private const array DPI = ['dpi' => 1.0, 'dpcm' => 2.54, 'dppx' => 96.0, 'x' => 96.0];

    /** Feature => its value in print, then every value it may be compared with */
    private const array DISCRETE = [
        'prefers-color-scheme' => ['light', 'light', 'dark'],
        'prefers-reduced-motion' => ['reduce', 'reduce', 'no-preference'],
        'hover' => ['none', 'none', 'hover'],
        'pointer' => ['none', 'none', 'coarse', 'fine'],
        'orientation' => ['', 'portrait', 'landscape'],
    ];

    /** @param list<Token> $prelude */
    public static function matches(array $prelude, Warnings $warnings, MediaContext $context = new MediaContext()): bool
    {
        if (Parser::trim($prelude) === []) {
            return true;
        }
        Budget::needItems(count($prelude));
        $result = false;
        foreach (Selector::split($prelude) as $query) {
            $value = self::query(self::significant($query), $context);
            if ($value === null) {
                $warnings->add('Ignored unsupported media query "'.mb_strcut(Tokenizer::serialize($query), 0, 60, 'UTF-8').'"');
            }
            $result = $result || $value === true;
        }

        return $result;
    }

    /**
     * @param  list<Token>  $tokens
     * @return list<Token> without whitespace
     */
    private static function significant(array $tokens): array
    {
        return array_values(array_filter($tokens, static fn (Token $t): bool => $t->type !== 'ws'));
    }

    /** @param list<Token> $tokens */
    private static function query(array $tokens, MediaContext $context): ?bool
    {
        $first = $tokens[0] ?? null;
        if ($first === null) {
            return null;
        }
        $modifier = $first->isIdent('not') || $first->isIdent('only') ? strtolower($first->value) : '';
        $type = $tokens[$modifier === '' ? 0 : 1] ?? null;
        if ($type?->type !== 'ident') {
            // A condition without a media type; only "not" may lead it.
            return $modifier === 'only' ? null : self::condition($tokens, $context, 0, true);
        }
        $name = strtolower($type->value);
        if (in_array($name, ['not', 'only', 'and', 'or', 'layer'], true)) {
            return null;
        }
        $result = $name === 'print' || $name === 'all';
        $rest = array_slice($tokens, $modifier === '' ? 1 : 2);
        if ($rest !== []) {
            if (! $rest[0]->isIdent('and')) {
                return null;
            }
            $condition = self::condition(array_slice($rest, 1), $context, 0, false);
            $result = $result === false || $condition === false ? false : ($condition === null ? null : true);
        }

        return $modifier === 'not' && $result !== null ? ! $result : $result;
    }

    /** @param list<Token> $tokens */
    private static function condition(array $tokens, MediaContext $context, int $depth, bool $allowOr): ?bool
    {
        if (($tokens[0] ?? null)?->isIdent('not') === true) {
            [$value, $next] = self::inParens($tokens, 1, $context, $depth);

            return $next === count($tokens) && $value !== null ? ! $value : null;
        }
        [$result, $i] = self::inParens($tokens, 0, $context, $depth);
        $joiner = null;
        while ($i !== null && $i < count($tokens)) {
            $word = strtolower($tokens[$i]->value);
            $joiner ??= $word;
            if ($tokens[$i]->type !== 'ident' || $word !== $joiner || ($word !== 'and' && ! ($word === 'or' && $allowOr))) {
                return null;
            }
            [$value, $i] = self::inParens($tokens, $i + 1, $context, $depth);
            if ($word === 'and') {
                $result = $result === false || $value === false ? false : ($result === null || $value === null ? null : true);
            } else {
                $result = $result === true || $value === true ? true : ($result === null || $value === null ? null : false);
            }
        }

        return $i === null ? null : $result;
    }

    /**
     * @param  list<Token>  $tokens
     * @return array{bool|null, int|null} value, and the next index (null if there is no group here)
     */
    private static function inParens(array $tokens, int $i, MediaContext $context, int $depth): array
    {
        $open = $tokens[$i] ?? null;
        if ($open?->type !== '(' && $open?->type !== 'function') {
            return [null, null];
        }
        $level = 0;
        for ($j = $i, $count = count($tokens); $j < $count; $j++) {
            $level += match ($tokens[$j]->type) {
                '(', 'function' => 1, ')' => -1, default => 0,
            };
            if ($level === 0) {
                break;
            }
        }
        $inside = array_slice($tokens, $i + 1, $j - $i - 1);
        $next = min($j + 1, $count);
        if ($open->type === 'function' || $inside === [] || $depth >= self::MAX_DEPTH) {
            return [null, $next];
        }
        $nested = $inside[0]->type === '(' || $inside[0]->isIdent('not');

        return [$nested ? self::condition($inside, $context, $depth + 1, true) : self::feature($inside, $context), $next];
    }

    /** @param non-empty-list<Token> $tokens */
    private static function feature(array $tokens, MediaContext $context): ?bool
    {
        // Split at ":" or at comparison operators.
        $parts = [[]];
        $operators = [];
        for ($i = 0, $count = count($tokens); $i < $count; $i++) {
            $type = $tokens[$i]->type;
            if ($type !== ':' && $type !== '<' && $type !== '>' && $type !== '=') {
                $parts[count($parts) - 1][] = $tokens[$i];

                continue;
            }
            if (($type === '<' || $type === '>') && ($tokens[$i + 1] ?? null)?->type === '=') {
                $type .= '=';
                $i++;
            }
            $operators[] = $type;
            $parts[] = [];
        }
        if ($operators === []) {
            return count($tokens) === 1 ? self::boolean(strtolower($tokens[0]->value), $context) : null;
        }
        if ($operators === [':']) {
            if (count($parts[0]) !== 1) {
                return null;
            }
            $name = strtolower($parts[0][0]->value);
            $operator = '=';
            if (str_starts_with($name, 'min-') || str_starts_with($name, 'max-')) {
                $operator = str_starts_with($name, 'min-') ? '>=' : '<=';
                $name = substr($name, 4);
                if (isset(self::DISCRETE[$name])) {
                    return null;
                }
            }

            return self::compare($name, $operator, $parts[1], $context);
        }
        if (in_array(':', $operators, true) || count($operators) > 2) {
            return null;
        }
        $flip = ['<' => '>', '<=' => '>=', '>' => '<', '>=' => '<=', '=' => '='];
        $isName = static fn (array $p): bool => count($p) === 1 && $p[0]->type === 'ident';
        if (count($operators) === 1) {
            [$left, $right] = [$parts[0], $parts[1]];

            return match (true) {
                $isName($left) => self::range($left[0], $operators[0], $right, $context),
                $isName($right) => self::range($right[0], $flip[$operators[0]], $left, $context),
                default => null,
            };
        }
        // "a < name < b": both operators point the same way.
        if ($operators[0][0] !== $operators[1][0] || $operators[0] === '=' || ! $isName($parts[1])) {
            return null;
        }
        $low = self::range($parts[1][0], $flip[$operators[0]], $parts[0], $context);
        $high = self::range($parts[1][0], $operators[1], $parts[2], $context);

        return $low === null || $high === null ? null : $low && $high;
    }

    /** @param list<Token> $value */
    private static function range(Token $name, string $operator, array $value, MediaContext $context): ?bool
    {
        $feature = strtolower($name->value);

        return isset(self::DISCRETE[$feature]) ? null : self::compare($feature, $operator, $value, $context);
    }

    private static function boolean(string $name, MediaContext $context): ?bool
    {
        if (isset(self::DISCRETE[$name])) {
            return ! in_array(self::DISCRETE[$name][0], ['none', 'no-preference'], true);
        }
        $actual = self::actual($name, $context);

        return $actual === null ? null : $actual !== 0.0;
    }

    private static function actual(string $name, MediaContext $context): ?float
    {
        return match ($name) {
            'width' => $context->width,
            'height' => $context->height,
            'aspect-ratio' => $context->width / max($context->height, 1e-6),
            'resolution' => 300.0,
            'color' => 8.0,
            'monochrome' => 0.0,
            default => null,
        };
    }

    /** @param list<Token> $value */
    private static function compare(string $name, string $operator, array $value, MediaContext $context): ?bool
    {
        $first = $value[0] ?? null;
        if ($first === null) {
            return null;
        }
        if (isset(self::DISCRETE[$name])) {
            [$current] = self::DISCRETE[$name];
            if ($name === 'orientation') {
                $current = $context->height >= $context->width ? 'portrait' : 'landscape';
            }
            $wanted = strtolower($first->value);

            return count($value) === 1 && $first->type === 'ident' && in_array($wanted, array_slice(self::DISCRETE[$name], 1), true)
                ? $wanted === $current
                : null;
        }
        $actual = self::actual($name, $context);
        $number = $first->type === 'number' ? $first->number : null;
        $wanted = match (true) {
            $name === 'aspect-ratio' => count($value) === 1 ? $number : (
                count($value) === 3 && $value[1]->raw === '/' && $value[2]->type === 'number' && $value[2]->number > 0 && $number !== null
                    ? $number / $value[2]->number
                    : null
            ),
            count($value) !== 1 => null,
            $name === 'width', $name === 'height' => self::dimension($first, self::PIXELS) ?? ($number === 0.0 ? 0.0 : null),
            $name === 'resolution' => self::dimension($first, self::DPI),
            default => $number,
        };
        if ($actual === null || $wanted === null) {
            return null;
        }
        $difference = abs($actual - $wanted) < 0.001 ? 0 : $actual <=> $wanted;

        return match ($operator) {
            '<' => $difference < 0,
            '<=' => $difference <= 0,
            '>' => $difference > 0,
            '>=' => $difference >= 0,
            default => $difference === 0,
        };
    }

    /** @param array<string, float> $units */
    private static function dimension(Token $token, array $units): ?float
    {
        return $token->type === 'dimension' && isset($units[$token->value]) ? $token->number * $units[$token->value] : null;
    }
}
