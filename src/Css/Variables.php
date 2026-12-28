<?php

declare(strict_types=1);

namespace Papyrus\Css;

use Papyrus\Diagnostics\Warnings;

/**
 * var() substitution for one element. Expansion is capped, so input that doubles itself
 * at every step fails instead of exhausting memory.
 */
final class Variables
{
    private const int MAX_TOKENS = 4096;

    private const int MAX_TOTAL_TOKENS = 65536;

    private const int MAX_DEPTH = 64;

    /** @var array<string, list<Token>|null> null is invalid */
    private array $resolved = [];

    /** @var list<string> */
    private array $stack = [];

    /** @var array<string, true> */
    private array $cyclic = [];

    private int $total = 0;

    private int $fallbacks = 0;

    /**
     * @param  array<string, list<Token>>  $declared  this element's own custom properties, unresolved
     * @param  array<string, list<Token>>  $inherited  the parent's computed ones
     */
    public function __construct(private readonly array $declared, private readonly array $inherited, private readonly Warnings $warnings)
    {
    }

    /** @return array<string, list<Token>> the element's computed custom properties */
    public function all(): array
    {
        $result = $this->inherited;
        foreach (array_keys($this->declared) as $name) {
            $value = $this->lookup($name);
            if ($value === null) {
                unset($result[$name]);
            } else {
                $result[$name] = $value;
            }
        }

        return $result;
    }

    /**
     * @param  list<Token>  $tokens
     * @return list<Token>|null null when the value is invalid at computed-value time
     */
    public function substitute(array $tokens): ?array
    {
        return $this->range($tokens, 0, count($tokens));
    }

    /**
     * Substitutes within [$i, $end). Indices rather than slices, so that nesting copies nothing.
     *
     * @param  list<Token>  $tokens
     * @return list<Token>|null
     */
    private function range(array $tokens, int $i, int $end): ?array
    {
        $result = [];
        for (; $i < $end; $i++) {
            $token = $tokens[$i];
            if ($token->type !== 'function' || $token->value !== 'var') {
                $result[] = $token;

                continue;
            }
            $depth = 1;
            for ($close = $i + 1; $close < $end; $close++) {
                $depth += match ($tokens[$close]->type) {
                    '(', 'function' => 1, ')' => -1, default => 0,
                };
                if ($depth === 0) {
                    break;
                }
            }
            $value = $this->reference($tokens, $i + 1, $close);
            if ($value === null || count($result) + count($value) > self::MAX_TOKENS) {
                if ($value !== null) {
                    $this->warnings->add('Ignored a var() value that expands too far');
                }

                return null;
            }
            // Spaces around it, so that values do not merge with their neighbours.
            array_push($result, new Token('ws', ' '), ...$value);
            $result[] = new Token('ws', ' ');
            $i = $close;
        }

        return Parser::trim($result);
    }

    /**
     * Resolves what is between "var(" and ")", that is [$i, $end).
     *
     * @param  list<Token>  $tokens
     * @return list<Token>|null
     */
    private function reference(array $tokens, int $i, int $end): ?array
    {
        $skip = static function () use ($tokens, &$i, $end): ?Token {
            while ($i < $end && $tokens[$i]->type === 'ws') {
                $i++;
            }

            return $i < $end ? $tokens[$i++] : null;
        };
        $name = $skip();
        if ($name?->type !== 'ident' || ! str_starts_with($name->value, '--')) {
            return null;
        }
        $comma = $skip();
        if ($comma !== null && $comma->type !== ',') {
            return null;
        }
        $value = $this->lookup($name->value);
        if ($value !== null || $comma === null) {
            return $value;
        }
        if ($this->fallbacks >= self::MAX_DEPTH) {
            $this->warnings->add('Ignored var() fallbacks that are nested too deeply');

            return null;
        }
        $this->fallbacks++;
        $value = $this->range($tokens, $i, $end);
        $this->fallbacks--;

        return $value;
    }

    /** @return list<Token>|null */
    private function lookup(string $name): ?array
    {
        if (! isset($this->declared[$name])) {
            return $this->inherited[$name] ?? null;
        }
        if (array_key_exists($name, $this->resolved)) {
            return $this->resolved[$name];
        }
        $start = array_search($name, $this->stack, true);
        if ($start !== false) {
            // Every property on the cycle is invalid, whatever its fallbacks say.
            foreach (array_slice($this->stack, $start) as $member) {
                $this->cyclic[$member] = true;
            }

            return null;
        }
        if (count($this->stack) >= self::MAX_DEPTH) {
            $this->warnings->add('Ignored a var() chain that is nested too deeply');

            return null;
        }
        $this->stack[] = $name;
        $value = match (Values::keyword($this->declared[$name])) {
            'initial' => null,
            'inherit', 'unset', 'revert', 'revert-layer' => $this->inherited[$name] ?? null,
            default => $this->substitute($this->declared[$name]),
        };
        array_pop($this->stack);
        if (isset($this->cyclic[$name])) {
            $value = null;
        }
        $this->total += count($value ?? []);
        if ($this->total > self::MAX_TOTAL_TOKENS) {
            $this->warnings->add('Ignored a var() value that expands too far');
            $value = null;
        }

        return $this->resolved[$name] = $value;
    }
}
