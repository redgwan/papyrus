<?php

declare(strict_types=1);

namespace Papyrus\Css;

/** Selector helpers. Matching itself is done by PHP's DOM extension. */
final class Selector
{
    private const int MAX_DEPTH = 32;

    /** Higher, because expanding nested rules adds levels of ":is()". */
    private const int MAX_SPECIFICITY_DEPTH = 256;

    private const array LEGACY_PSEUDO_ELEMENTS = ['before', 'after', 'first-line', 'first-letter'];

    private const array PSEUDO_CLASSES = [
        'active', 'any-link', 'autofill', 'blank', 'checked', 'current', 'default', 'defined', 'disabled', 'empty',
        'enabled', 'first', 'first-child', 'first-of-type', 'focus', 'focus-visible', 'focus-within', 'fullscreen',
        'future', 'host', 'hover', 'in-range', 'indeterminate', 'invalid', 'last-child', 'last-of-type', 'left',
        'link', 'local-link', 'modal', 'only-child', 'only-of-type', 'optional', 'out-of-range', 'past', 'paused',
        'picture-in-picture', 'placeholder-shown', 'playing', 'popover-open', 'read-only', 'read-write',
        'required', 'right', 'root', 'scope', 'target', 'target-within', 'user-invalid', 'user-valid', 'valid',
        'visited',
    ];

    private const array PSEUDO_ELEMENTS = [
        'backdrop', 'cue', 'details-content', 'file-selector-button', 'footnote-call', 'footnote-marker',
        'grammar-error', 'marker', 'placeholder', 'selection', 'spelling-error', 'target-text',
    ];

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
            if ($double || in_array($name, self::LEGACY_PSEUDO_ELEMENTS, true)) {
                $rest = array_slice($tokens, 0, $n - ($double ? 3 : 2));
                // "::before" and "a ::before" belong to any element there.
                if ($rest === [] || in_array($rest[count($rest) - 1]->type, ['ws', '>', '+', '~'], true)) {
                    $rest[] = new Token('*', '*');
                }

                return [$rest, $name];
            }
        }

        return [$tokens, ''];
    }

    /** @param list<Token> $tokens */
    public static function hasPseudoElement(array $tokens): bool
    {
        foreach ($tokens as $i => $token) {
            if ($token->type !== ':') {
                continue;
            }
            $next = $tokens[$i + 1] ?? null;
            if ($next?->type === ':' || ($next?->type === 'ident' && in_array(strtolower($next->value), self::LEGACY_PSEUDO_ELEMENTS, true))) {
                return true;
            }
        }

        return false;
    }

    /**
     * Checks the syntax of one complex selector, so that a broken rule is dropped as a whole.
     *
     * @param  list<Token>  $tokens
     * @param  bool  $relative  Whether it may start with a combinator
     */
    public static function isValid(array $tokens, bool $relative = false): bool
    {
        $depth = 0;
        foreach ($tokens as $token) {
            if (in_array($token->type, ['(', 'function', '['], true) && ++$depth > self::MAX_DEPTH) {
                return false;
            }
            if ($token->type === ')' || $token->type === ']') {
                $depth--;
            }
        }

        return self::complex($tokens, $relative, true);
    }

    /** @param list<Token> $tokens */
    private static function complex(array $tokens, bool $relative, bool $pseudoElements): bool
    {
        $count = count($tokens);
        $i = 0;
        $parts = 0; // simple selectors in the current compound
        $compounds = 0;
        $combinator = false;
        $element = false;
        while ($i < $count) {
            $type = $tokens[$i]->type;
            if ($type === 'ws' || $type === '>' || $type === '+' || $type === '~') {
                if ($type !== 'ws') {
                    if ($combinator || ($compounds === 0 && ! $relative)) {
                        return false;
                    }
                    $combinator = true;
                }
                if ($element) {
                    return false;
                }
                $parts = 0;
                $i++;

                continue;
            }
            $next = $tokens[$i + 1] ?? null;
            if ($element && $type !== ':') {
                return false;
            }
            if ($type === 'ident' || $type === '*' || $type === '|') {
                if ($parts > 0) {
                    return false;
                }
                // Only the "any" and "no" namespaces exist without @namespace.
                if ($type === '|' || ($type === '*' && $next?->type === '|')) {
                    $i += $type === '*' ? 1 : 0;
                    $name = $tokens[$i + 1] ?? null;
                    if ($name?->type !== 'ident' && $name?->type !== '*') {
                        return false;
                    }
                    $i++;
                }
                $i++;
            } elseif ($type === '&') {
                $i++;
            } elseif ($type === 'hash') {
                if (preg_match('/^#(?:--|-?(?:[a-zA-Z_\x80-\xff]|\\\\))/', $tokens[$i]->raw) !== 1) {
                    return false;
                }
                $i++;
            } elseif ($type === '.') {
                if ($next?->type !== 'ident') {
                    return false;
                }
                $i += 2;
            } elseif ($type === '[') {
                $close = self::closing($tokens, $i);
                if ($close === null || ! self::attribute(array_slice($tokens, $i + 1, $close - $i - 1))) {
                    return false;
                }
                $i = $close + 1;
            } elseif ($type === ':') {
                $double = $next?->type === ':';
                $i += $double ? 2 : 1;
                $name = $tokens[$i] ?? null;
                if ($name?->type === 'ident') {
                    $value = strtolower($name->value);
                    if ($double || in_array($value, self::LEGACY_PSEUDO_ELEMENTS, true)) {
                        $known = in_array($value, self::PSEUDO_ELEMENTS, true)
                            || in_array($value, self::LEGACY_PSEUDO_ELEMENTS, true)
                            || str_starts_with($value, '-webkit-');
                        if (! $pseudoElements || $element || ! $known) {
                            return false;
                        }
                        $element = true;
                    } elseif (! in_array($value, self::PSEUDO_CLASSES, true)) {
                        return false;
                    }
                    $i++;
                } elseif ($name?->type === 'function' && ! $double) {
                    $close = self::closing($tokens, $i);
                    if ($close === null || ! self::functional($name->value, Parser::trim(array_slice($tokens, $i + 1, $close - $i - 1)))) {
                        return false;
                    }
                    $i = $close + 1;
                } else {
                    return false;
                }
            } else {
                return false;
            }
            if ($parts++ === 0) {
                $compounds++;
                $combinator = false;
            }
        }

        return $compounds > 0 && ! $combinator;
    }

    /** @param list<Token> $arguments */
    private static function functional(string $name, array $arguments): bool
    {
        if ($arguments === []) {
            return false;
        }
        switch ($name) {
            case 'is':
            case 'where':
                return true; // forgiving selector lists
            case 'not':
            case 'has':
                return array_all(self::split($arguments), static fn (array $s): bool => self::complex($s, $name === 'has', false));
            case 'nth-child':
            case 'nth-last-child':
            case 'nth-of-type':
            case 'nth-last-of-type':
                $of = array_find_key($arguments, static fn (Token $t): bool => $t->isIdent('of'));
                if ($of !== null) {
                    $list = Parser::trim(array_slice($arguments, $of + 1));
                    if (str_ends_with($name, 'of-type') || ! array_all(self::split($list), static fn (array $s): bool => self::complex($s, false, false))) {
                        return false;
                    }
                    $arguments = array_slice($arguments, 0, $of);
                }

                return preg_match('/^(?:odd|even|[+-]?\d+|[+-]?\d*n(?: ?[+-] ?\d+)?)$/iD', Tokenizer::serialize($arguments)) === 1;
            default:
                return in_array($name, ['lang', 'dir', 'host', 'host-context', 'state'], true);
        }
    }

    /** @param list<Token> $tokens Contents of "[...]" */
    private static function attribute(array $tokens): bool
    {
        $text = implode('', array_map(static fn (Token $t): string => match ($t->type) {
            'ident' => 'i', 'string' => 's', 'ws' => ' ', '=', '~', '^', '$', '*', '|' => $t->type, default => '?',
        }, $tokens));

        return preg_match('/^ ?(?:\*?\|)?i ?(?:[~|^$*]?= ?[is] ?(?:i ?)?)?$/D', $text) === 1;
    }

    /** @param list<Token> $tokens */
    private static function closing(array $tokens, int $open): ?int
    {
        $depth = 0;
        for ($i = $open, $count = count($tokens); $i < $count; $i++) {
            $depth += match ($tokens[$i]->type) {
                '(', 'function', '[' => 1, ')', ']' => -1, default => 0,
            };
            if ($depth === 0) {
                return $i;
            }
        }

        return null;
    }

    /**
     * @param  list<Token>  $tokens
     * @return array{int, int, int}
     */
    public static function specificity(array $tokens): array
    {
        return self::weigh($tokens, 0, count($tokens), 0);
    }

    /**
     * Specificity of the tokens from $i up to $end. Works on indices, so deep nesting copies nothing.
     *
     * @param  list<Token>  $tokens
     * @return array{int, int, int}
     */
    private static function weigh(array $tokens, int $i, int $end, int $level): array
    {
        $result = [0, 0, 0];
        for (; $i < $end; $i++) {
            $token = $tokens[$i];
            if ($token->type === 'hash') {
                $result[0]++;
            } elseif ($token->type === '[') {
                $result[1]++;
                while ($i < $end && $tokens[$i]->type !== ']') {
                    $i++;
                }
            } elseif ($token->type === '.') {
                $result[1]++;
                $i++;
            } elseif ($token->type === ':') {
                $i = self::pseudo($tokens, $i, $result, $level);
            } elseif ($token->type === 'ident') {
                $result[2]++;
            }
        }

        return $result;
    }

    /**
     * Adds the weight of the pseudo-class or pseudo-element whose ":" is at $i.
     *
     * @param  list<Token>  $tokens
     * @param  array{int, int, int}  $result
     * @return int index of its last token
     */
    private static function pseudo(array $tokens, int $i, array &$result, int $level): int
    {
        $next = $tokens[$i + 1] ?? null;
        if ($next?->type === ':') {
            $result[2]++;
            $name = $tokens[$i + 2] ?? null;

            return $name?->type === 'function' ? self::closing($tokens, $i + 2) ?? count($tokens) : $i + 2;
        }
        if ($next?->type !== 'function') {
            $legacy = $next?->type === 'ident' && in_array(strtolower($next->value), self::LEGACY_PSEUDO_ELEMENTS, true);
            $result[$legacy ? 2 : 1]++;

            return $i + 1;
        }
        $close = self::closing($tokens, $i + 1) ?? count($tokens);
        if ($next->value === 'where') {
            return $close;
        }
        $start = $i + 2;
        if (str_starts_with($next->value, 'nth-')) {
            $result[1]++;
            while ($start < $close && ! $tokens[$start]->isIdent('of')) {
                $start++;
            }
            $start++;
        } elseif (! in_array($next->value, ['is', 'not', 'has'], true)) {
            $result[1]++;

            return $close;
        }
        if ($level >= self::MAX_SPECIFICITY_DEPTH) {
            return $close;
        }
        $best = [0, 0, 0];
        $depth = 0;
        for ($j = $from = $start; $j <= $close && $from < $close; $j++) {
            if ($j === $close || ($depth === 0 && $tokens[$j]->type === ',')) {
                $best = max($best, self::weigh($tokens, $from, $j, $level + 1));
                $from = $j + 1;

                continue;
            }
            $depth += match ($tokens[$j]->type) {
                '(', 'function', '[' => 1, ')', ']' => -1, default => 0,
            };
        }
        $result = [$result[0] + $best[0], $result[1] + $best[1], $result[2] + $best[2]];

        return $close;
    }
}
