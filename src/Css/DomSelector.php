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
