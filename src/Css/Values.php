<?php

declare(strict_types=1);

namespace Papyrus\Css;

use Papyrus\Budget;
use Papyrus\Style\Color;
use Papyrus\Style\Length;

/** Turns token lists into typed values. Every parser throws InvalidValue on bad input. */
final class Values
{
    /**
     * Splits at top-level whitespace; commas and slashes are components of their own.
     * A function and its arguments stay together.
     *
     * @param  list<Token>  $tokens
     * @return list<non-empty-list<Token>>
     */
    public static function components(array $tokens): array
    {
        if (count($tokens) > 100) {
            Budget::needItems(count($tokens));
        }
        $result = [];
        $current = [];
        $depth = 0;
        foreach ($tokens as $token) {
            if ($depth === 0 && ($token->type === 'ws' || $token->type === ',' || $token->type === '/')) {
                if ($current !== []) {
                    $result[] = $current;
                    $current = [];
                }
                if ($token->type !== 'ws') {
                    $result[] = [$token];
                }

                continue;
            }
            if ($token->type === 'function' || $token->type === '(') {
                $depth++;
            } elseif ($token->type === ')') {
                $depth--;
            }
            $current[] = $token;
        }
        if ($current !== []) {
            $result[] = $current;
        }

        return $result;
    }

    /**
     * The lowercase name when the value is a single identifier.
     *
     * @param  list<Token>  $tokens
     */
    public static function keyword(array $tokens): ?string
    {
        return count($tokens) === 1 && $tokens[0]->type === 'ident' ? strtolower($tokens[0]->value) : null;
    }

    /**
     * A length or, if allowed, a percentage. A negative literal is rejected where not allowed;
     * a negative calc() result is clamped to zero.
     *
     * @param  list<Token>  $tokens  one component
     */
    public static function length(array $tokens, ValueContext $context, bool $percent = true, bool $negative = true): Length
    {
        $first = $tokens[0] ?? throw new InvalidValue();
        if ($first->type === 'function') {
            [$value, $share, $isNumber, $hasPercent] = Calc::evaluate($tokens, $context);
            if ($isNumber || ($hasPercent && ! $percent)) {
                throw new InvalidValue();
            }
            if (! $negative) {
                // Only a result of one kind has a known sign before layout.
                $value = $share === 0.0 ? max(0.0, $value) : $value;
                $share = $value === 0.0 ? max(0.0, $share) : $share;
            }

            return new Length($value, $share);
        }
        if (count($tokens) !== 1) {
            throw new InvalidValue();
        }
        if (! $negative && $first->number < 0) {
            throw new InvalidValue();
        }

        return match ($first->type) {
            'dimension' => new Length(Calc::finite($first->number * Calc::unit($first->value, $context))),
            'percentage' => $percent ? new Length(0, Calc::finite($first->number)) : throw new InvalidValue(),
            'number' => $first->number === 0.0 ? new Length(0) : throw new InvalidValue(),
            default => throw new InvalidValue(),
        };
    }

    /** @param list<Token> $tokens one component */
    public static function number(array $tokens, ValueContext $context, bool $negative = true): float
    {
        $first = $tokens[0] ?? throw new InvalidValue();
        if ($first->type === 'function') {
            [$value, , $isNumber] = Calc::evaluate($tokens, $context);

            return $isNumber ? ($negative ? $value : max(0.0, $value)) : throw new InvalidValue();
        }
        if (count($tokens) !== 1 || $first->type !== 'number' || (! $negative && $first->number < 0)) {
            throw new InvalidValue();
        }

        return Calc::finite($first->number);
    }

    /** @param list<Token> $tokens one component */
    public static function color(array $tokens, Color $current = new Color(0, 0, 0)): Color
    {
        return ColorValues::parse($tokens, $current);
    }
}
