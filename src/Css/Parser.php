<?php

declare(strict_types=1);

namespace Papyrus\Css;

use Papyrus\Diagnostics\Warnings;

/** Parses stylesheets, including nesting, @media, @layer, @page and @font-face. */
final class Parser
{
    private const array MARGIN_BOXES = [
        'top-left', 'top-center', 'top-right', 'bottom-left', 'bottom-center', 'bottom-right',
    ];

    private const array OTHER_MARGIN_BOXES = [
        'top-left-corner', 'top-right-corner', 'bottom-left-corner', 'bottom-right-corner', 'left-top',
        'left-middle', 'left-bottom', 'right-top', 'right-middle', 'right-bottom',
    ];

    private int $anonymousLayers = 0;

    public function __construct(private readonly Warnings $warnings)
    {
    }

    /** @param string $directory Where relative font URLs in this sheet are looked up */
    public function parse(string $css, StyleSheet $sheet, string $directory = ''): void
    {
        $this->rules(Tokenizer::tokenize($css), $sheet, null, null, $directory);
    }

    /** @return list<Declaration> */
    public function parseInline(string $css): array
    {
        return $this->block(Tokenizer::tokenize($css))[0];
    }

    /** @param list<Token> $tokens */
    private function rules(array $tokens, StyleSheet $sheet, ?string $parent, ?string $layer, string $directory): void
    {
        $i = 0;
        $count = count($tokens);
        while ($i < $count) {
            if (in_array($tokens[$i]->type, ['ws', ';', '}'], true)) {
                $i++;

                continue;
            }
            [$prelude, $body, $i] = $this->rule($tokens, $i);
            $this->addRule($prelude, $body, $sheet, $parent, $layer, $directory);
        }
    }

    /**
     * @param  list<Token>  $prelude
     * @param  list<Token>|null  $body
     */
    private function addRule(array $prelude, ?array $body, StyleSheet $sheet, ?string $parent, ?string $layer, string $directory): void
    {
        $first = $prelude[0] ?? null;
        if ($first === null) {
            return;
        }
        if ($first->type === 'at') {
            $this->atRule($first->value, array_slice($prelude, 1), $body, $sheet, $parent, $layer, $directory);

            return;
        }
        if ($body === null) {
            $this->warnings->add('Ignored malformed CSS near "'.substr(Tokenizer::serialize($prelude), 0, 60).'"');

            return;
        }
        $selector = $parent === null
            ? Tokenizer::serialize($prelude)
            : implode(', ', array_map(static fn (array $s): string => self::nest($s, $parent), Selector::split($prelude)));
        $this->styleBody($selector, $body, $sheet, $layer, $directory);
    }

    /** @param list<Token> $body */
    private function styleBody(string $selector, array $body, StyleSheet $sheet, ?string $layer, string $directory): void
    {
        [$declarations, $nested] = $this->block($body);
        if ($declarations !== []) {
            $sheet->rules[] = new StyleRule($selector, $declarations, $layer);
        }
        foreach ($nested as [$prelude, $nestedBody]) {
            $this->addRule($prelude, $nestedBody, $sheet, $selector, $layer, $directory);
        }
    }

    /**
     * @param  list<Token>  $prelude
     * @param  list<Token>|null  $body
     */
    private function atRule(string $name, array $prelude, ?array $body, StyleSheet $sheet, ?string $parent, ?string $layer, string $directory): void
    {
        $text = Tokenizer::serialize($prelude);
        switch ($name) {
            case 'charset':
                return;
            case 'media':
                if ($body !== null && MediaQuery::matches($prelude, $this->warnings)) {
                    $this->groupBody($body, $sheet, $parent, $layer, $directory);
                }

                return;
            case 'layer':
                $prefix = $layer === null ? '' : $layer.'.';
                $names = $text === '' ? ['anonymous-'.++$this->anonymousLayers] : array_map(trim(...), explode(',', $text));
                foreach ($names as $layerName) {
                    if (! in_array($prefix.$layerName, $sheet->layers, true)) {
                        $sheet->layers[] = $prefix.$layerName;
                    }
                }
                if ($body !== null) {
                    $this->groupBody($body, $sheet, $parent, $prefix.$names[0], $directory);
                }

                return;
            case 'font-face':
                $sheet->fontFaces[] = ['declarations' => $this->block($body ?? [])[0], 'directory' => $directory];

                return;
            case 'page':
                $this->page(strtolower($text), $body ?? [], $sheet);

                return;
            default:
                $this->warnings->add("Ignored unsupported at-rule @$name");
        }
    }

    /** @param list<Token> $body */
    private function groupBody(array $body, StyleSheet $sheet, ?string $parent, ?string $layer, string $directory): void
    {
        if ($parent === null) {
            $this->rules($body, $sheet, null, $layer, $directory);
        } else {
            $this->styleBody($parent, $body, $sheet, $layer, $directory);
        }
    }

    /** @param list<Token> $body */
    private function page(string $selector, array $body, StyleSheet $sheet): void
    {
        $pseudo = ltrim($selector, ':');
        if (! in_array($pseudo, ['', 'first', 'left', 'right'], true)) {
            $this->warnings->add("Ignored unsupported page selector \"@page $selector\"");

            return;
        }
        [$declarations, $nested] = $this->block($body);
        $boxes = [];
        foreach ($nested as [$prelude, $boxBody]) {
            $name = $prelude[0]->type === 'at' ? $prelude[0]->value : '';
            if (in_array($name, self::MARGIN_BOXES, true)) {
                $boxes[$name] = $this->block($boxBody ?? [])[0];
            } else {
                $known = in_array($name, self::OTHER_MARGIN_BOXES, true) ? 'unsupported margin box' : 'unknown rule';
                $this->warnings->add("Ignored $known \"@$name\" in @page");
            }
        }
        $sheet->pages[] = new PageRule($pseudo, $declarations, $boxes);
    }

    /**
     * Splits a block into declarations and nested rules.
     *
     * @param  list<Token>  $tokens
     * @return array{list<Declaration>, list<array{non-empty-list<Token>, list<Token>|null}>}
     */
    private function block(array $tokens): array
    {
        $declarations = [];
        $nested = [];
        $i = 0;
        $count = count($tokens);
        while ($i < $count) {
            $token = $tokens[$i];
            if (in_array($token->type, ['ws', ';', '}'], true)) {
                $i++;

                continue;
            }
            $end = $this->findEnd($tokens, $i);
            $custom = $token->type === 'ident' && str_starts_with($token->value, '--');
            if ($token->type === 'at' || (! $custom && $end < $count && $tokens[$end]->type === '{')) {
                [$prelude, $body, $i] = $this->rule($tokens, $i);
                if ($prelude !== []) {
                    $nested[] = [$prelude, $body];
                }

                continue;
            }
            if ($custom) {
                $end = $this->findEnd($tokens, $i, false);
            }
            $declaration = $this->declaration(array_slice($tokens, $i, $end - $i));
            if ($declaration !== null) {
                $declarations[] = $declaration;
            }
            $i = $end + 1;
        }

        return [$declarations, $nested];
    }

    /** @param list<Token> $tokens */
    private function declaration(array $tokens): ?Declaration
    {
        $name = $tokens[0] ?? null;
        $colon = 1;
        while (($tokens[$colon] ?? null)?->type === 'ws') {
            $colon++;
        }
        if ($name?->type !== 'ident' || ($tokens[$colon] ?? null)?->type !== ':') {
            $this->warnings->add('Ignored malformed declaration "'.substr(Tokenizer::serialize($tokens), 0, 60).'"');

            return null;
        }
        $value = self::trim(array_slice($tokens, $colon + 1));
        $important = false;
        $last = count($value) - 1;
        if ($last >= 1 && $value[$last]->isIdent('important')) {
            $bang = $last - 1;
            while ($bang > 0 && $value[$bang]->type === 'ws') {
                $bang--;
            }
            if ($value[$bang]->type === '!') {
                $important = true;
                $value = self::trim(array_slice($value, 0, $bang));
            }
        }
        $property = str_starts_with($name->value, '--') ? $name->value : strtolower($name->value);

        return new Declaration($property, $value, $important);
    }

    /**
     * Reads one rule starting at $i.
     *
     * @param  list<Token>  $tokens
     * @return array{list<Token>, list<Token>|null, int} prelude, body, next index
     */
    private function rule(array $tokens, int $i): array
    {
        $end = $this->findEnd($tokens, $i);
        $prelude = self::trim(array_slice($tokens, $i, $end - $i));
        if (($tokens[$end] ?? null)?->type !== '{') {
            return [$prelude, null, $end + 1];
        }
        $depth = 0;
        $count = count($tokens);
        for ($j = $end; $j < $count; $j++) {
            $depth += match ($tokens[$j]->type) {
                '{' => 1, '}' => -1, default => 0,
            };
            if ($depth === 0) {
                break;
            }
        }

        return [$prelude, array_slice($tokens, $end + 1, $j - $end - 1), $j + 1];
    }

    /**
     * Index of the next top-level ";", "}" or (optionally) "{".
     *
     * @param  list<Token>  $tokens
     */
    private function findEnd(array $tokens, int $i, bool $stopAtBrace = true): int
    {
        $depth = 0;
        $count = count($tokens);
        for (; $i < $count; $i++) {
            $type = $tokens[$i]->type;
            if ($depth === 0 && ($type === ';' || $type === '}' || ($type === '{' && $stopAtBrace))) {
                return $i;
            }
            if ($type === '(' || $type === '[' || $type === 'function' || $type === '{') {
                $depth++;
            } elseif ($type === ')' || $type === ']' || $type === '}') {
                $depth = max(0, $depth - 1);
            }
        }

        return $count;
    }

    /** @param list<Token> $selector */
    private static function nest(array $selector, string $parent): string
    {
        $hasAmpersand = array_any($selector, static fn (Token $t): bool => $t->type === '&');
        if (! $hasAmpersand) {
            return ":is($parent) ".Tokenizer::serialize($selector);
        }

        return trim(implode('', array_map(static fn (Token $t): string => $t->type === '&' ? ":is($parent)" : $t->raw, $selector)));
    }

    /**
     * @param  list<Token>  $tokens
     * @return list<Token>
     */
    public static function trim(array $tokens): array
    {
        while ($tokens !== [] && $tokens[0]->type === 'ws') {
            array_shift($tokens);
        }
        while ($tokens !== [] && $tokens[count($tokens) - 1]->type === 'ws') {
            array_pop($tokens);
        }

        return $tokens;
    }
}
