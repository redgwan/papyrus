<?php

declare(strict_types=1);

namespace Papyrus\Css;

/**
 * Rewrites a selector into a form that PHP 8.4's DOM matches correctly:
 *
 * - A compound that starts with a functional pseudo-class gets an explicit "*". Without it
 *   ":is(div) b" and ":has(ul) b" silently miss elements that are not direct children.
 * - States that cannot occur on paper, some of which PHP rejects, become ":not(*)".
 */
final class DomSelector
{
    private const array NEVER_MATCHING = [
        'visited', 'focus-visible', 'focus-within', 'fullscreen', 'target', 'target-within', 'autofill', 'modal',
        'playing', 'paused', 'popover-open', 'picture-in-picture', 'current', 'past', 'future', 'user-valid',
        'user-invalid', 'local-link',
    ];

    private const array PLAIN_PSEUDO_CLASSES = [
        'first-child', 'last-child', 'only-child', 'first-of-type', 'last-of-type', 'only-of-type', 'empty', 'root',
    ];

    /**
     * False for ":nth-child(An+B of S)" where PHP miscounts: compounds, lists and combinators
     * in S give wrong elements. A single simple selector, or ":not()" of one, is reliable.
     *
     * @param  list<Token>  $tokens
     */
    public static function supports(array $tokens): bool
    {
        foreach ($tokens as $i => $token) {
            if ($token->type !== 'function' || ($token->value !== 'nth-child' && $token->value !== 'nth-last-child')) {
                continue;
            }
            $depth = 0;
            $of = null;
            for ($j = $i + 1; $j < count($tokens); $j++) {
                if ($depth === 0 && ($tokens[$j]->type === ')' || $tokens[$j]->isIdent('of'))) {
                    $of = $tokens[$j]->type === ')' ? null : $j;
                    break;
                }
                $depth += match ($tokens[$j]->type) {
                    '(', 'function' => 1, ')' => -1, default => 0,
                };
            }
            if ($of === null) {
                continue;
            }
            for ($end = $of + 1, $depth = 0; $end < count($tokens) && ($depth > 0 || $tokens[$end]->type !== ')'); $end++) {
                $depth += match ($tokens[$end]->type) {
                    '(', 'function' => 1, ')' => -1, default => 0,
                };
            }
            if (! self::isSimple(Parser::trim(array_slice($tokens, $of + 1, $end - $of - 1)), true)) {
                return false;
            }
        }

        return true;
    }

    /** @param list<Token> $tokens */
    private static function isSimple(array $tokens, bool $negatable): bool
    {
        $first = $tokens[0] ?? null;
        $last = $tokens === [] ? null : $tokens[count($tokens) - 1];
        $second = $tokens[1] ?? null;
        $two = count($tokens) === 2;

        return match ($first?->type) {
            'ident', '*', 'hash' => count($tokens) === 1,
            '.' => $two && $second?->type === 'ident',
            // One pair of brackets around the whole of it.
            '[' => $last?->type === ']' && count(array_filter($tokens, static fn (Token $t): bool => $t->type === '[')) === 1,
            ':' => ($two && $second?->type === 'ident' && in_array(strtolower($second->value), self::PLAIN_PSEUDO_CLASSES, true))
                || ($negatable && $second?->type === 'function' && $second->value === 'not' && $last?->type === ')'
                    && self::isSimple(Parser::trim(array_slice($tokens, 2, -1)), false)),
            default => false,
        };
    }

    /** @param list<Token> $tokens one complex selector, without a pseudo-element */
    public static function from(array $tokens): string
    {
        $result = '';
        $previous = null;
        $count = count($tokens);
        for ($i = 0; $i < $count; $i++) {
            $token = $tokens[$i];
            $next = $tokens[$i + 1] ?? null;
            $never = $next?->type === 'ident' && $previous !== ':'
                && in_array(strtolower($next->value), self::NEVER_MATCHING, true);
            if ($token->type === ':' && ($never || $next?->type === 'function')
                && in_array($previous, [null, 'ws', '>', '+', '~', ',', '(', 'function'], true)) {
                $result .= '*';
            }
            $result .= $token->raw;
            $previous = $token->type;
            if ($token->type === ':' && $never) {
                $result .= 'not(*)';
                $previous = ')';
                $i++;
            }
        }

        return trim($result);
    }
}
