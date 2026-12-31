<?php

declare(strict_types=1);

namespace Papyrus\Css;

use Papyrus\Diagnostics\Warnings;
use Papyrus\Style\CounterFormat;

/**
 * The "content" property of ::before and ::after, of page margin boxes and, in part, of "string-set".
 *
 * A reference is where a target-*() function points: ['attr', name] or ['string', url].
 *
 * @phpstan-type Reference array{'attr'|'string', string}
 * @phpstan-type Part array{'string'|'attr'|'content', string}|array{'counter', string, string, string|null}|array{'target-counter', Reference, string, string, string|null}|array{'target-text', Reference, string}
 * @phpstan-type Parts list<Part>
 */
final class Content
{
    /** A longer counters() separator is cut: it repeats once for each level. */
    private const int MAX_SEPARATOR = 100;

    /** Bytes of one string in symbols(), which a number may repeat many times */
    private const int MAX_SYMBOL = 100;

    private const array TEXT_PARTS = ['content', 'before', 'after', 'first-letter'];

    private const array PAGE_KEYWORDS = ['first', 'start', 'last', 'first-except'];

    /**
     * @param  list<Token>  $value
     * @param  bool  $setting  In "string-set", where content() reads the element and no quotes or targets exist
     * @return Parts|null null generates no box
     */
    public static function parse(array $value, Warnings $warnings, bool $setting = false): ?array
    {
        if (! $setting && in_array(Values::keyword($value), ['none', 'normal'], true)) {
            return null;
        }
        $parts = [];
        $components = self::components($value);
        if ($components === []) {
            throw new InvalidValue();
        }
        foreach ($components as $component) {
            $first = $component[0];
            $function = $first->type === 'function' ? $first->value : null;
            if ($first->type === 'string') {
                $parts[] = ['string', $first->value];
            } elseif ($function === 'attr') {
                $parts[] = ['attr', self::identifier(self::arguments($component, 1, 1)[0])];
            } elseif ($function === 'counter' || $function === 'counters') {
                $plural = $function === 'counters';
                $arguments = self::arguments($component, $plural ? 2 : 1, $plural ? 3 : 2);
                $parts[] = [
                    'counter',
                    self::identifier($arguments[0]),
                    self::listStyle($arguments[$plural ? 2 : 1] ?? null, self::identifier($arguments[0]), $warnings),
                    $plural ? self::separator($arguments[1]) : null,
                ];
            } elseif ($setting && $function === 'content') {
                $arguments = self::arguments($component, 0, 1);
                $what = $arguments === [] ? 'text' : strtolower(self::identifier($arguments[0]));
                $what = $what === 'text' ? 'content' : $what;
                $parts[] = ['content', in_array($what, self::TEXT_PARTS, true) ? $what : throw new InvalidValue()];
            } elseif (! $setting && ($function === 'target-counter' || $function === 'target-counters')) {
                $plural = $function === 'target-counters';
                $arguments = self::arguments($component, $plural ? 3 : 2, $plural ? 4 : 3);
                $parts[] = [
                    'target-counter',
                    self::reference($arguments[0]),
                    self::identifier($arguments[1]),
                    self::listStyle($arguments[$plural ? 3 : 2] ?? null, self::identifier($arguments[1]), $warnings),
                    $plural ? self::separator($arguments[2]) : null,
                ];
            } elseif (! $setting && $function === 'target-text') {
                $arguments = self::arguments($component, 1, 2);
                $what = isset($arguments[1]) ? strtolower(self::identifier($arguments[1])) : 'content';
                $parts[] = ['target-text', self::reference($arguments[0]), in_array($what, self::TEXT_PARTS, true) ? $what : throw new InvalidValue()];
            } elseif ($function === 'string' || $function === 'element') {
                $warnings->add("Ignored unsupported function $function() in \"content\": it works in page margin boxes only");
            } else {
                $parts[] = ['string', match ($setting ? null : Values::keyword($component)) {
                    'open-quote' => "\u{201C}",
                    'close-quote' => "\u{201D}",
                    'no-open-quote', 'no-close-quote' => '',
                    default => throw new InvalidValue(),
                }];
            }
        }

        return $parts;
    }

    /**
     * The content of a page margin box, where attr() has no element.
     *
     * @param  list<Token>  $value  without var()
     * @param  \Closure(string, string): string  $counter  takes the counter's name and list style
     * @param  (\Closure(string, string): string)|null  $string  takes a name and which value on the page
     * @param  int  $max  Joining stops once the text is longer than this many bytes, which the caller cuts
     * @return string|RunningElement|null null generates no box
     */
    public static function evaluate(array $value, Warnings $warnings, \Closure $counter, ?\Closure $string = null, int $max = PHP_INT_MAX): string|RunningElement|null
    {
        if (in_array(Values::keyword($value), ['none', 'normal'], true)) {
            return null;
        }
        $text = '';
        $components = self::components($value) ?: throw new InvalidValue();
        foreach ($components as $component) {
            // Many string() of a long heading would else outgrow the memory before the text is cut.
            if (strlen($text) > $max) {
                break;
            }
            $function = $component[0]->type === 'function' ? $component[0]->value : null;
            if ($function === 'counter' || $function === 'counters') {
                foreach (self::parse($component, $warnings) ?? [] as $part) {
                    $text .= $part[0] === 'counter' ? $counter($part[1], $part[2]) : '';
                }
            } elseif ($function === 'string' || $function === 'element') {
                $arguments = self::arguments($component, 1, 2);
                $name = self::identifier($arguments[0]);
                $keyword = isset($arguments[1]) ? strtolower(self::identifier($arguments[1])) : 'first';
                if (! in_array($keyword, self::PAGE_KEYWORDS, true)) {
                    throw new InvalidValue();
                }
                if ($function === 'element') {
                    // An element is a box of its own, so nothing can stand beside it.
                    return count($components) === 1 ? new RunningElement($name, $keyword) : throw new InvalidValue();
                }
                $text .= $string === null ? '' : $string($name, $keyword);
            } else {
                foreach (self::parse($component, $warnings) ?? throw new InvalidValue() as $part) {
                    $text .= $part[0] === 'string' ? $part[1] : '';
                }
            }
        }

        return $text;
    }

    /**
     * Each string, name and function on its own: CSS needs no space between them.
     *
     * @param  list<Token>  $value
     * @return list<non-empty-list<Token>>
     */
    private static function components(array $value): array
    {
        $result = [];
        $depth = 0;
        foreach ($value as $token) {
            if ($depth === 0 && $token->type === 'ws') {
                continue;
            }
            if ($depth === 0) {
                $result[] = [$token];
            } else {
                $result[count($result) - 1][] = $token;
            }
            $depth += $token->type === 'function' || $token->type === '(' ? 1 : ($token->type === ')' && $depth > 0 ? -1 : 0);
        }

        return $result;
    }

    /**
     * @param  non-empty-list<Token>  $function  with its closing bracket
     * @return list<list<Token>>
     */
    private static function arguments(array $function, int $min, int $max): array
    {
        $inside = array_slice($function, 1, $function[count($function) - 1]->type === ')' ? -1 : null);
        $arguments = [[]];
        $depth = 0;
        foreach ($inside as $token) {
            if ($depth === 0 && $token->type === ',') {
                $arguments[] = [];

                continue;
            }
            $depth += $token->type === 'function' || $token->type === '(' ? 1 : ($token->type === ')' ? -1 : 0);
            $arguments[count($arguments) - 1][] = $token;
        }
        $arguments = array_map(Parser::trim(...), $arguments);
        if ($arguments === [[]]) {
            $arguments = [];
        }
        if (count($arguments) < $min || count($arguments) > $max) {
            throw new InvalidValue();
        }

        return $arguments;
    }

    /** @param list<Token> $tokens */
    private static function identifier(array $tokens): string
    {
        return count($tokens) === 1 && $tokens[0]->type === 'ident' ? $tokens[0]->value : throw new InvalidValue();
    }

    /**
     * Empty for a page number without a style, which Document::pageNumbering() may give one.
     *
     * @param  list<Token>|null  $tokens
     */
    private static function listStyle(?array $tokens, string $counter, Warnings $warnings): string
    {
        if ($tokens === null) {
            return $counter === 'page' ? '' : 'decimal';
        }
        if ($tokens !== [] && $tokens[0]->type === 'function' && $tokens[0]->value === 'symbols') {
            return self::symbols(self::arguments($tokens, 1, 1)[0]);
        }
        $name = strtolower(self::identifier($tokens));
        if (! Properties::isListStyle($name)) {
            $warnings->add('Unknown counter style "'.mb_strimwidth($name, 0, 40, '...', 'UTF-8').'": numbers are written as decimals');
        }

        return $name;
    }

    /**
     * symbols(): the kind of numbering, if any, then the strings to number with.
     *
     * @param  list<Token>  $tokens  without its name and brackets
     */
    private static function symbols(array $tokens): string
    {
        $system = 'symbolic';
        $symbols = [];
        foreach ($tokens as $i => $token) {
            if ($token->type === 'string') {
                $symbols[] = mb_strcut($token->value, 0, self::MAX_SYMBOL, 'UTF-8');
            } elseif ($i === 0 && $token->type === 'ident' && in_array(strtolower($token->value), CounterFormat::SYMBOL_SYSTEMS, true)) {
                $system = strtolower($token->value);
            } elseif ($token->type !== 'ws') {
                throw new InvalidValue();
            }
        }
        if ($symbols === [] || (count($symbols) < 2 && in_array($system, ['numeric', 'alphabetic'], true))) {
            throw new InvalidValue();
        }

        return CounterFormat::symbols($system, $symbols);
    }

    /** @param list<Token> $tokens */
    private static function separator(array $tokens): string
    {
        return count($tokens) === 1 && $tokens[0]->type === 'string'
            ? mb_strcut($tokens[0]->value, 0, self::MAX_SEPARATOR, 'UTF-8')
            : throw new InvalidValue();
    }

    /**
     * @param  list<Token>  $tokens
     * @return Reference
     */
    private static function reference(array $tokens): array
    {
        $first = $tokens[0] ?? throw new InvalidValue();
        if (count($tokens) === 1 && ($first->type === 'string' || $first->type === 'url')) {
            return ['string', $first->value];
        }
        if ($first->type === 'function' && $first->value === 'attr') {
            // CSS also lets the type be named, as in attr(href url).
            $words = array_values(array_filter(self::arguments($tokens, 1, 1)[0], static fn (Token $token): bool => $token->type !== 'ws'));
            if (count($words) === 2 && $words[1]->type === 'ident' && in_array(strtolower($words[1]->value), ['url', 'string'], true)) {
                array_pop($words);
            }

            return ['attr', self::identifier($words)];
        }
        if ($first->type === 'function' && $first->value === 'url') {
            $inside = self::arguments($tokens, 1, 1)[0];

            return count($inside) === 1 && $inside[0]->type === 'string' ? ['string', $inside[0]->value] : throw new InvalidValue();
        }

        throw new InvalidValue();
    }
}
