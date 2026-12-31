<?php

declare(strict_types=1);

namespace Papyrus\Css;

use Papyrus\Budget;
use Papyrus\Diagnostics\Warnings;
use Papyrus\Limits;

/** Parses stylesheets, including nesting, @media, @layer, @page and @font-face. */
final class Parser
{
    private const array MARGIN_BOXES = [
        'top-left-corner', 'top-left', 'top-center', 'top-right', 'top-right-corner',
        'right-top', 'right-middle', 'right-bottom',
        'bottom-right-corner', 'bottom-right', 'bottom-center', 'bottom-left', 'bottom-left-corner',
        'left-bottom', 'left-middle', 'left-top',
    ];

    private const int MAX_SELECTOR_BYTES = 16_384;

    private const int MAX_EXPANDED_BYTES = 4_194_304;

    private const int MAX_LAYERS = 1000;

    private const int MAX_LAYER_BYTES = 1024;

    private const int MAX_PRELUDE_TOKENS = 10_000;

    /** Memory for a token in the four lists made on the way from the stylesheet to a value */
    private const int COPY_BYTES = 64;

    private int $anonymousLayers = 0;

    private int $expandedBytes = 0;

    /** Of the stylesheet being parsed */
    private string $directory = '';

    /** Whether the stylesheet is a file, whose text warnings must not quote */
    private bool $linked = false;

    /** @var array{string, string|null}|null The last parent selector and what "&" means for it */
    private ?array $lastParent = null;

    /** @var list<Token> */
    private array $tokens = [];

    /** @var array<int, int> Index of each opening bracket => index of its closer, or the token count */
    private array $ends = [];

    /** @var array<int, true> Closing brackets that close nothing */
    private array $strays = [];

    public function __construct(
        private readonly Warnings $warnings,
        private readonly Limits $limits = new Limits(),
        private readonly MediaContext $media = new MediaContext(),
    ) {
    }

    /** @param string $directory Where relative URLs in this sheet are looked up */
    public function parse(string $css, StyleSheet $sheet, string $directory = '', bool $linked = false): void
    {
        $this->linked = $linked;
        $this->expandedBytes = 0;
        $this->directory = $directory;
        $this->load($css);
        $this->rules(0, count($this->tokens), $sheet, null, $directory, 0);
        $this->tokens = $this->ends = $this->strays = [];
    }

    /** @return list<Declaration> */
    public function parseInline(string $css): array
    {
        $this->linked = false;
        $this->directory = '';
        $this->load($css);
        $declarations = [];
        foreach ($this->contents(0, count($this->tokens)) as $item) {
            if ($item instanceof Declaration) {
                $declarations[] = $item;
            } else {
                $this->malformed($item[0]);
            }
        }

        return $declarations;
    }

    private function load(string $css): void
    {
        $this->tokens = $this->ends = $this->strays = [];
        $open = [];
        $closers = [];
        $this->tokens = Tokenizer::tokenize($css, $this->limits->maxCssTokens);
        for ($i = 0, $count = count($this->tokens); $i < $count; $i++) {
            $token = $this->tokens[$i];
            $closer = match ($token->type) {
                '(', 'function' => ')',
                '[' => ']',
                '{' => '}',
                default => null,
            };
            if ($closer !== null) {
                $open[] = $i;
                $closers[] = $closer;
            } elseif ($token->type === ')' || $token->type === ']' || $token->type === '}') {
                if ($open !== [] && $closers[count($closers) - 1] === $token->type) {
                    $this->ends[$open[count($open) - 1]] = $i;
                    array_pop($open);
                    array_pop($closers);
                } else {
                    $this->strays[$i] = true;
                }
            }
        }
        foreach ($open as $i) {
            $this->ends[$i] = $count;
        }
    }

    /** A list of rules outside any style rule. Depth 0 is the top of the sheet. */
    private function rules(int $i, int $end, StyleSheet $sheet, ?string $layer, string $directory, int $depth): void
    {
        while ($i < $end) {
            Budget::check();
            $type = $this->tokens[$i]->type;
            if ($type === 'ws' || ($depth === 0 && ($type === 'cdo' || $type === 'cdc')) || ($depth > 0 && $type === ';')) {
                $i++;

                continue;
            }
            // At the top of a sheet ";" does not end a qualified rule.
            $stop = $this->findEnd($i, $end, $depth > 0 || $type === 'at');
            [$rule, $i] = $this->rule($i, $stop, $end);
            $this->addRule($rule, $sheet, null, $layer, $directory, $depth);
        }
    }

    /**
     * The contents of a block: declarations and nested rules, in source order.
     *
     * @return \Generator<int, Declaration|array{list<Token>, int|null, int}>
     */
    private function contents(int $i, int $end): \Generator
    {
        while ($i < $end) {
            Budget::check();
            $token = $this->tokens[$i];
            if ($token->type === 'ws' || $token->type === ';') {
                $i++;

                continue;
            }
            $custom = $token->type === 'ident' && str_starts_with($token->value, '--');
            $stop = $this->findEnd($i, $end, true, ! $custom);
            if ($token->type === 'at' || ($this->tokens[$stop] ?? null)?->type === '{' && $stop < $end) {
                [$rule, $i] = $this->rule($i, $stop, $end);
                yield $rule;

                continue;
            }
            $declaration = $this->declaration($i, $stop);
            if ($declaration !== null) {
                yield $declaration;
            }
            $i = $stop + 1;
        }
    }

    /**
     * Reads one rule whose prelude runs from $i to $stop.
     *
     * @return array{array{list<Token>, int|null, int}, int} [prelude, body start, body end], next index
     */
    private function rule(int $i, int $stop, int $end): array
    {
        if ($stop - $i > 100) {
            Budget::need(self::COPY_BYTES * ($stop - $i));
        }
        $prelude = self::trim(array_slice($this->tokens, $i, $stop - $i));
        if ($stop >= $end || $this->tokens[$stop]->type !== '{') {
            return [[$prelude, null, 0], $stop + 1];
        }
        $close = min($this->ends[$stop], $end);

        return [[$prelude, $stop + 1, $close], $close + 1];
    }

    /** Index of the next top-level "{" or (optionally) ";", or $end. */
    private function findEnd(int $i, int $end, bool $stopAtSemicolon, bool $stopAtBrace = true): int
    {
        for (; $i < $end; $i++) {
            $type = $this->tokens[$i]->type;
            if (($type === ';' && $stopAtSemicolon) || ($type === '{' && $stopAtBrace)) {
                return $i;
            }
            $i = $this->ends[$i] ?? $i;
        }

        return $end;
    }

    /**
     * @param  array{list<Token>, int|null, int}  $rule
     * @param  string|null  $parent  Selector of the enclosing style rule
     */
    private function addRule(array $rule, StyleSheet $sheet, ?string $parent, ?string $layer, string $directory, int $depth): void
    {
        [$prelude, $start, $end] = $rule;
        $first = $prelude[0] ?? null;
        if (count($prelude) > self::MAX_PRELUDE_TOKENS) {
            $this->warnings->add('Ignored rule: its selector or prelude is too long');

            return;
        }
        if ($first?->type === 'at') {
            $this->atRule($first->value, self::trim(array_slice($prelude, 1)), $start, $end, $sheet, $parent, $layer, $directory, $depth);

            return;
        }
        if ($start === null || $first === null) {
            $this->malformed($prelude);

            return;
        }
        if ($depth >= $this->limits->maxDepth) {
            $this->warnings->add('Ignored CSS nested too deeply');

            return;
        }
        $selector = $this->selector($prelude, $parent);
        if ($selector !== null) {
            $this->styleBody($selector, $start, $end, $sheet, $layer, $directory, $depth + 1);
        }
    }

    /** @param list<Token> $prelude */
    private function selector(array $prelude, ?string $parent): ?string
    {
        $list = Selector::split($prelude);
        foreach ($list as $selector) {
            if (! Selector::isValid($selector, $parent !== null)) {
                $this->warnings->add('Ignored rule with invalid or unsupported selector'.$this->quote($prelude));

                return null;
            }
        }
        $usable = [];
        foreach ($list as $selector) {
            [$tokens, $unsupported] = Selector::forMatching($selector);
            if ($unsupported) {
                $this->warnings->add('Ignored unsupported selector'.$this->quote($selector));
            }
            if ($tokens !== null) {
                $usable[] = $tokens;
            }
        }
        if ($usable === []) {
            return null;
        }
        $hasAmpersand = array_any($usable, static fn (array $s): bool => array_any($s, static fn (Token $t): bool => $t->type === '&'));
        if ($parent === null && ! $hasAmpersand) {
            return implode(', ', array_map(Tokenizer::serialize(...), $usable));
        }

        $matching = $parent === null ? ':where(:root)' : $this->matching($parent);
        if ($matching === null) {
            $this->warnings->add('Ignored rule nested in a pseudo-element:'.$this->quote($prelude));

            return null;
        }

        $result = [];
        $bytes = 0;
        foreach ($usable as $selector) {
            $amps = count(array_filter($selector, static fn (Token $t): bool => $t->type === '&'));
            $relative = in_array($selector[0]->type, ['>', '+', '~'], true);
            $prefix = $parent !== null && ($amps === 0 || $relative);
            // Checked before building, because repeated "&" grows exponentially with depth.
            $bytes += strlen($matching) * ($amps + ($prefix ? 1 : 0)) + strlen(Tokenizer::serialize($selector));
            if ($bytes > self::MAX_SELECTOR_BYTES || $this->expandedBytes + $bytes > self::MAX_EXPANDED_BYTES) {
                $this->warnings->add('Ignored nested rule: its expanded selector is too long');

                return null;
            }
            $text = implode('', array_map(static fn (Token $t): string => $t->type === '&' ? $matching : $t->raw, $selector));
            $result[] = $prefix ? "$matching $text" : $text;
        }
        $this->expandedBytes += $bytes;

        return implode(', ', $result);
    }

    /** "&" cannot stand for a pseudo-element, so those parts of the parent are left out. */
    private function matching(string $parent): ?string
    {
        if ($this->lastParent === null || $this->lastParent[0] !== $parent) {
            $parents = [];
            foreach (Selector::split(Tokenizer::tokenize($parent)) as $tokens) {
                if (! Selector::hasPseudoElement($tokens)) {
                    $parents[] = Tokenizer::serialize($tokens);
                }
            }
            $this->lastParent = [$parent, $parents === [] ? null : ':is('.implode(', ', $parents).')'];
        }

        return $this->lastParent[1];
    }

    private function styleBody(string $selector, int $start, int $end, StyleSheet $sheet, ?string $layer, string $directory, int $depth): void
    {
        $declarations = [];
        foreach ($this->contents($start, $end) as $item) {
            if ($item instanceof Declaration) {
                $declarations[] = $item;

                continue;
            }
            // Declarations after a nested rule must stay after it in the cascade.
            if ($declarations !== []) {
                $sheet->rules[] = new StyleRule($selector, $declarations, $layer);
                $declarations = [];
            }
            $this->addRule($item, $sheet, $selector, $layer, $directory, $depth);
        }
        if ($declarations !== []) {
            $sheet->rules[] = new StyleRule($selector, $declarations, $layer);
        }
    }

    /** @param list<Token> $prelude */
    private function atRule(string $name, array $prelude, ?int $start, int $end, StyleSheet $sheet, ?string $parent, ?string $layer, string $directory, int $depth): void
    {
        if ($depth >= $this->limits->maxDepth) {
            $this->warnings->add('Ignored CSS nested too deeply');

            return;
        }
        if ($parent !== null && ($name === 'font-face' || $name === 'page')) {
            $this->warnings->add("Ignored @$name inside a style rule");

            return;
        }
        switch ($name) {
            case 'charset':
                return;
            case 'media':
                if ($start === null) {
                    $this->warnings->add('Ignored @media without a block');
                } elseif (MediaQuery::matches($prelude, $this->warnings, $this->media)) {
                    $this->groupBody($start, $end, $sheet, $parent, $layer, $directory, $depth + 1);
                }

                return;
            case 'layer':
                $this->layer($prelude, $start, $end, $sheet, $parent, $layer, $directory, $depth);

                return;
            case 'font-face':
                if ($start === null || $prelude !== []) {
                    $this->warnings->add('Ignored malformed @font-face');

                    return;
                }
                $declarations = [];
                foreach ($this->contents($start, $end) as $item) {
                    if ($item instanceof Declaration) {
                        $declarations[] = $item;
                    } else {
                        $this->warnings->add('Ignored rule inside @font-face');
                    }
                }
                $sheet->fontFaces[] = ['declarations' => $declarations, 'directory' => $directory];

                return;
            case 'page':
                if ($start === null) {
                    $this->warnings->add('Ignored @page without a block');
                } else {
                    $this->page(strtolower(Tokenizer::serialize($prelude)), $start, $end, $sheet);
                }

                return;
            default:
                $this->warnings->add("Ignored unsupported at-rule @$name");
        }
    }

    /** @param list<Token> $prelude */
    private function layer(array $prelude, ?int $start, int $end, StyleSheet $sheet, ?string $parent, ?string $layer, string $directory, int $depth): void
    {
        $names = [];
        foreach ($prelude === [] ? [] : Selector::split($prelude) as $tokens) {
            $name = Tokenizer::serialize($tokens);
            foreach ($tokens as $i => $token) {
                $expected = $i % 2 === 0 ? 'ident' : '.';
                if ($token->type !== $expected || in_array(strtolower($token->value), ['initial', 'inherit', 'unset', 'revert', 'revert-layer'], true)) {
                    $name = '';
                }
            }
            if (count($tokens) % 2 === 0) {
                $name = '';
            }
            $names[] = $name;
        }
        $invalid = ($start === null && $parent !== null)
            || in_array('', $names, true)
            || ($start === null ? $names === [] : count($names) > 1);
        if ($invalid) {
            $this->warnings->add('Ignored malformed @layer'.$this->quote($prelude));

            return;
        }
        // "#" cannot appear in an author's layer name, so anonymous layers never collide.
        $names = $names === [] ? ['#'.++$this->anonymousLayers] : $names;
        $prefix = $layer === null ? '' : $layer.'.';
        $first = null;
        foreach ($names as $name) {
            if (strlen($prefix.$name) > self::MAX_LAYER_BYTES) {
                $this->warnings->add('Ignored @layer: its name is too long');

                return;
            }
            $path = '';
            foreach (explode('.', $prefix.$name) as $part) {
                $path = $path === '' ? $part : "$path.$part";
                $known = array_search($path, $sheet->layers, true);
                if ($known !== false) {
                    // Reuse the stored string, so that rules do not each hold a copy.
                    $path = $sheet->layers[$known];

                    continue;
                }
                // Bounded, so that the lookup above and the dotted paths stay cheap.
                if (count($sheet->layers) >= self::MAX_LAYERS) {
                    $this->warnings->add('Ignored @layer: too many layers');

                    return;
                }
                $sheet->layers[] = $path;
            }
            $first ??= $path;
        }
        if ($start !== null) {
            $this->groupBody($start, $end, $sheet, $parent, $first, $directory, $depth + 1);
        }
    }

    private function groupBody(int $start, int $end, StyleSheet $sheet, ?string $parent, ?string $layer, string $directory, int $depth): void
    {
        if ($parent === null) {
            $this->rules($start, $end, $sheet, $layer, $directory, $depth);
        } else {
            $this->styleBody($parent, $start, $end, $sheet, $layer, $directory, $depth);
        }
    }

    private function page(string $selector, int $start, int $end, StyleSheet $sheet): void
    {
        if (! in_array($selector, ['', ':first', ':left', ':right'], true)) {
            $this->warnings->add("Ignored unsupported page selector \"@page $selector\"");

            return;
        }
        $declarations = [];
        $boxes = [];
        foreach ($this->contents($start, $end) as $item) {
            if ($item instanceof Declaration) {
                $declarations[] = $item;

                continue;
            }
            [$prelude, $boxStart, $boxEnd] = $item;
            $name = ($prelude[0] ?? null)?->type === 'at' ? $prelude[0]->value : '';
            if ($boxStart === null || $name === '') {
                $this->malformed($prelude);
            } elseif (in_array($name, self::MARGIN_BOXES, true)) {
                $boxes[$name] ??= [];
                foreach ($this->contents($boxStart, $boxEnd) as $declaration) {
                    if ($declaration instanceof Declaration) {
                        $boxes[$name][] = $declaration;
                    } else {
                        $this->warnings->add("Ignored rule inside @$name");
                    }
                }
            } else {
                $this->warnings->add("Ignored unknown rule \"@$name\" in @page");
            }
        }
        $sheet->pages[] = new PageRule(ltrim($selector, ':'), $declarations, $boxes);
    }

    private function declaration(int $start, int $end): ?Declaration
    {
        if ($end - $start > 100) {
            Budget::need(self::COPY_BYTES * ($end - $start));
        }
        $tokens = array_slice($this->tokens, $start, $end - $start);
        $name = $tokens[0];
        $colon = 1;
        while (($tokens[$colon] ?? null)?->type === 'ws') {
            $colon++;
        }
        $bad = $name->type !== 'ident' || ($tokens[$colon] ?? null)?->type !== ':';
        foreach ($tokens as $i => $token) {
            $bad = $bad || $token->type === 'bad-string' || $token->type === 'bad-url' || isset($this->strays[$start + $i]);
        }
        $value = $bad ? [] : self::trim(array_slice($tokens, $colon + 1));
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
        $custom = str_starts_with($name->value, '--');
        if ($bad || ($value === [] && ! $custom)) {
            // In a file, only the name of a property that has its ":" is quoted.
            $quoted = $this->linked && $name->type === 'ident' && ($tokens[$colon] ?? null)?->type === ':' ? [$name] : $tokens;
            $this->warnings->add('Ignored malformed declaration'.$this->quote($quoted, $quoted !== $tokens));

            return null;
        }

        return new Declaration($custom ? $name->value : strtolower($name->value), $this->located($value), $important);
    }

    /**
     * Notes on each URL where its stylesheet is, so that it still resolves from there after
     * var() has carried it elsewhere.
     *
     * @param  list<Token>  $value
     * @return list<Token>
     */
    private function located(array $value): array
    {
        if ($this->directory === '') {
            return $value;
        }
        $inUrl = false;
        foreach ($value as $i => $token) {
            if ($token->type === 'url' || ($inUrl && $token->type === 'string')) {
                $value[$i] = new Token($token->type, $token->raw, $token->value, directory: $this->directory);
            }
            $inUrl = ($token->type === 'function' && $token->value === 'url') || ($inUrl && $token->type === 'ws');
        }

        return $value;
    }

    /** @param list<Token> $tokens */
    private function malformed(array $tokens): void
    {
        $this->warnings->add('Ignored malformed CSS near'.$this->quote($tokens));
    }

    /** @param list<Token> $tokens */
    private function quote(array $tokens, bool $safe = false): string
    {
        return $this->linked && ! $safe
            ? ' (in a linked stylesheet)'
            : ' "'.mb_strcut(Tokenizer::serialize(array_slice($tokens, 0, 30)), 0, 60, 'UTF-8').'"';
    }

    /**
     * @param  list<Token>  $tokens
     * @return list<Token>
     */
    public static function trim(array $tokens): array
    {
        $start = 0;
        $end = count($tokens);
        while ($start < $end && $tokens[$start]->type === 'ws') {
            $start++;
        }
        while ($end > $start && $tokens[$end - 1]->type === 'ws') {
            $end--;
        }

        if ($start === 0 && $end === count($tokens)) {
            return $tokens;
        }
        if ($end - $start > 1000) {
            Budget::need(16 * ($end - $start));
        }

        return array_slice($tokens, $start, $end - $start);
    }
}
