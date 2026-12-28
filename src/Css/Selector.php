<?php

declare(strict_types=1);

namespace Papyrus\Css;

/** Selector helpers. Matching itself is done by PHP's DOM extension. */
final class Selector
{
    /**
     * Splits on top-level commas.
     *
     * @param  list<Token>  $tokens
     * @return non-empty-list<list<Token>>
     */
    public static function split(array $tokens): array
    {
        $parts = [[]];
        $depth = 0;
        foreach ($tokens as $token) {
            if ($token->type === ',' && $depth === 0) {
                $parts[] = [];

                continue;
            }
            if (in_array($token->type, ['(', 'function', '['], true)) {
                $depth++;
            } elseif ($token->type === ')' || $token->type === ']') {
                $depth--;
            }
            $parts[array_key_last($parts)][] = $token;
        }

        return array_map(Parser::trim(...), $parts);
    }

    /**
     * Separates a trailing ::before or ::after.
     *
     * @param  list<Token>  $tokens
     * @return array{list<Token>, string} selector without the pseudo-element, and its name or ''
     */
    public static function pseudoElement(array $tokens): array
    {
        $n = count($tokens);
        if ($n >= 2 && $tokens[$n - 1]->type === 'ident' && $tokens[$n - 2]->type === ':') {
            $name = strtolower($tokens[$n - 1]->value);
            $double = $n >= 3 && $tokens[$n - 3]->type === ':';
            if ($double || in_array($name, ['before', 'after', 'first-line', 'first-letter'], true)) {
                return [array_slice($tokens, 0, $n - ($double ? 3 : 2)), $name];
            }
        }

        return [$tokens, ''];
    }

    /**
     * @param  list<Token>  $tokens
     * @return array{int, int, int}
     */
    public static function specificity(array $tokens): array
    {
        $result = [0, 0, 0];
        $count = count($tokens);
        for ($i = 0; $i < $count; $i++) {
            $token = $tokens[$i];
            if ($token->type === 'hash') {
                $result[0]++;
            } elseif ($token->type === '[') {
                $result[1]++;
                while ($i < $count && $tokens[$i]->type !== ']') {
                    $i++;
                }
            } elseif ($token->type === '.') {
                $result[1]++;
                $i++;
            } elseif ($token->type === ':') {
                $i = self::pseudo($tokens, $i, $result);
            } elseif ($token->type === 'ident') {
                $result[2]++;
            }
        }

        return $result;
    }

    /**
     * @param  list<Token>  $tokens
     * @param  array{int, int, int}  $result
     */
    private static function pseudo(array $tokens, int $i, array &$result): int
    {
        $next = $tokens[$i + 1] ?? null;
        if ($next?->type === ':') {
            $result[2]++;

            return $i + 2;
        }
        if ($next?->type !== 'function') {
            $result[1]++;

            return $i + 1;
        }
        $depth = 1;
        for ($j = $i + 2; $j < count($tokens) && $depth > 0; $j++) {
            $depth += match ($tokens[$j]->type) {
                '(', 'function' => 1, ')' => -1, default => 0,
            };
        }
        $arguments = array_slice($tokens, $i + 2, $j - $i - 3);
        if ($next->value === 'where') {
            return $j - 1;
        }
        if (str_starts_with($next->value, 'nth-')) {
            $result[1]++;
            $of = array_find_key($arguments, static fn (Token $t): bool => $t->isIdent('of'));
            $arguments = $of === null ? [] : array_slice($arguments, $of + 1);
        } elseif (! in_array($next->value, ['is', 'not', 'has'], true)) {
            $result[1]++;

            return $j - 1;
        }
        $best = [0, 0, 0];
        foreach (self::split($arguments) as $selector) {
            $best = max($best, self::specificity($selector));
        }
        $result = [$result[0] + $best[0], $result[1] + $best[1], $result[2] + $best[2]];

        return $j - 1;
    }
}
