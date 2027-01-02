<?php

declare(strict_types=1);

namespace Papyrus\Css;

/**
 * calc(), min(), max() and clamp(). A term is [value, percent, is a plain number, has a percentage];
 * for lengths the value is in px.
 *
 * @phpstan-type Term array{float, float, bool, bool}
 */
final class Calc
{
    private const int MAX_DEPTH = 32;

    private int $position = 0;

    private int $depth = 0;

    /** @param list<Token> $tokens */
    private function __construct(private readonly array $tokens, private readonly ValueContext $context)
    {
    }

    /**
     * @param  list<Token>  $tokens  a whole function, name to closing parenthesis
     * @return Term
     */
    public static function evaluate(array $tokens, ValueContext $context): array
    {
        $calc = new self($tokens, $context);
        $result = $calc->value();
        if ($calc->position !== count($tokens)) {
            throw new InvalidValue();
        }
        self::finite($result[0]);
        self::finite($result[1]);

        return $result;
    }

    /** Size of a length unit in px. */
    public static function unit(string $unit, ValueContext $context): float
    {
        return match ($unit) {
            'px' => 1.0,
            'pt' => 96 / 72,
            'pc' => 16.0,
            'in' => 96.0,
            'cm' => 96 / 2.54,
            'mm' => 96 / 25.4,
            'q' => 96 / 101.6,
            'em' => $context->fontSize,
            'rem' => $context->rootFontSize,
            'ex', 'ch' => $context->fontSize / 2,
            'vw' => $context->viewportWidth / 100,
            'vh' => $context->viewportHeight / 100,
            'vmin' => min($context->viewportWidth, $context->viewportHeight) / 100,
            'vmax' => max($context->viewportWidth, $context->viewportHeight) / 100,
            default => throw new InvalidValue("unknown unit \"$unit\""),
        };
    }

    public static function finite(float $value): float
    {
        return is_finite($value) && abs($value) < 1e12 ? $value : throw new InvalidValue('number out of range');
    }

    /** @return Term */
    private function value(): array
    {
        $token = $this->tokens[$this->position++] ?? throw new InvalidValue();

        return match ($token->type) {
            'number' => [$token->number, 0.0, true, false],
            'dimension' => [$token->number * self::unit($token->value, $this->context), 0.0, false, false],
            'percentage' => [0.0, $token->number, false, true],
            '(' => $this->arguments('calc')[0],
            'function' => $this->call($token->value),
            default => throw new InvalidValue(),
        };
    }

    /** @return Term */
    private function call(string $name): array
    {
        if (! in_array($name, ['calc', 'min', 'max', 'clamp'], true)) {
            throw new InvalidValue("unsupported function $name()");
        }
        $arguments = $this->arguments($name);
        if ($name === 'calc') {
            return $arguments[0];
        }
        $numbers = $arguments[0][2];
        $percent = $arguments[0][3];
        foreach ($arguments as [$value, $share, $isNumber, $hasPercent]) {
            if ($isNumber !== $numbers) {
                throw new InvalidValue();
            }
            if ($hasPercent !== $percent || ($hasPercent && $value !== 0.0)) {
                throw new InvalidValue("$name() mixing lengths and percentages is unsupported");
            }
        }
        $values = array_column($arguments, $percent ? 1 : 0);
        $result = match ($name) {
            'min' => min($values),
            'max' => max($values),
            default => count($values) === 3 ? max($values[0], min($values[1], $values[2])) : throw new InvalidValue(),
        };

        return $percent ? [0.0, (float) $result, false, true] : [(float) $result, 0.0, $numbers, false];
    }

    /** @return non-empty-list<Term> */
    private function arguments(string $name): array
    {
        if (++$this->depth > self::MAX_DEPTH) {
            throw new InvalidValue('expression nested too deeply');
        }
        $arguments = [];
        do {
            $this->skipSpace();
            $arguments[] = $this->sum();
            $next = $this->tokens[$this->position++] ?? null;
        } while ($next?->type === ',' && $name !== 'calc');
        if ($next !== null && $next->type !== ')') {
            throw new InvalidValue();
        }
        $this->depth--;

        return $arguments;
    }

    /** @return Term */
    private function sum(): array
    {
        $left = $this->product();
        while (true) {
            $spaced = $this->skipSpace();
            $operator = ($this->tokens[$this->position] ?? null)?->type;
            if ($operator !== '+' && $operator !== '-') {
                return $left;
            }
            $this->position++;
            // "+" and "-" need whitespace on both sides.
            if (! $spaced || ! $this->skipSpace()) {
                throw new InvalidValue();
            }
            $right = $this->product();
            if ($left[2] !== $right[2]) {
                throw new InvalidValue();
            }
            $sign = $operator === '+' ? 1 : -1;
            $left = [$left[0] + $sign * $right[0], $left[1] + $sign * $right[1], $left[2], $left[3] || $right[3]];
        }
    }

    /** @return Term */
    private function product(): array
    {
        $left = $this->value();
        while (true) {
            $start = $this->position;
            $this->skipSpace();
            $operator = ($this->tokens[$this->position] ?? null)?->type;
            if ($operator !== '*' && $operator !== '/') {
                $this->position = $start;

                return $left;
            }
            $this->position++;
            $this->skipSpace();
            $right = $this->value();
            if ($operator === '*' && $left[2]) {
                [$left, $right] = [$right, $left];
            }
            if (! $right[2] || ($operator === '/' && $right[0] === 0.0)) {
                throw new InvalidValue();
            }
            $factor = $operator === '*' ? $right[0] : 1 / $right[0];
            $left = [$left[0] * $factor, $left[1] * $factor, $left[2], $left[3]];
        }
    }

    private function skipSpace(): bool
    {
        $found = false;
        while (($this->tokens[$this->position] ?? null)?->type === 'ws') {
            $this->position++;
            $found = true;
        }

        return $found;
    }
}
