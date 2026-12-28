<?php

declare(strict_types=1);

namespace Papyrus\Css;

use Dom\Element;
use Dom\HTMLDocument;
use Papyrus\Diagnostics\Warnings;

/**
 * Both stylesheets compiled and matched against the document. Each selector is run once
 * over the whole document; elements are never tested against every selector.
 */
final class RuleSet
{
    public const int USER_AGENT = 0;

    public const int AUTHOR = 1;

    /** Valid pseudo-elements that never exist in print, so they are dropped without a word. */
    private const array SCREEN_ELEMENTS = ['selection', 'placeholder', 'backdrop', 'file-selector-button'];

    /** @var list<CompiledRule> */
    private array $rules = [];

    /** @var array<string, array<int, int>> pseudo-element => rule => specificity, matching every element */
    private array $universal = [];

    /** @var array<string, array<int, string>> pseudo-element => element id => "rule:specificity;" list */
    private array $matched = [];

    /** @var array<int, Element> Held so that PHP keeps handing out the same objects, and ids stay unique */
    private array $elements = [];

    /** @var array<string, list<Element>|false> false is a selector PHP rejects */
    private array $queries = [];

    public function __construct(private readonly HTMLDocument $document, private readonly Compiler $compiler, private readonly Warnings $warnings)
    {
    }

    public function add(StyleSheet $sheet, int $origin): void
    {
        $ranks = self::layerRanks($sheet);
        foreach ($sheet->rules as $rule) {
            $selectors = $this->selectors($rule->selector);
            if ($selectors === []) {
                continue;
            }
            $index = count($this->rules);
            $this->rules[] = $this->compiler->rule(
                $rule->declarations,
                $origin,
                $rule->layer === null ? count($ranks) : $ranks[$rule->layer],
                count($ranks),
                $index,
            );
            $this->record($index, $selectors);
        }
    }

    /**
     * The "rule:specificity;" list identifying which non-universal rules apply.
     */
    public function signature(Element $element, string $pseudo): string
    {
        $id = spl_object_id($element);

        return ($this->elements[$id] ?? null) === $element ? $this->matched[$pseudo][$id] ?? '' : '';
    }

    /** @return list<array{CompiledRule, int}> rules with their specificity, in no particular order */
    public function rules(Element $element, string $pseudo): array
    {
        $found = $this->universal[$pseudo] ?? [];
        foreach (explode(';', $this->signature($element, $pseudo), -1) as $entry) {
            [$rule, $specificity] = explode(':', $entry);
            $found[(int) $rule] = max((int) $specificity, $found[(int) $rule] ?? 0);
        }
        $result = [];
        foreach ($found as $rule => $specificity) {
            $result[] = [$this->rules[$rule], $specificity];
        }

        return $result;
    }

    /**
     * @param  list<array{string, string, int}>  $selectors  query, pseudo-element, specificity
     */
    private function record(int $rule, array $selectors): void
    {
        $hits = [];
        foreach ($selectors as [$query, $pseudo, $specificity]) {
            if ($query === '*') {
                $this->universal[$pseudo][$rule] = max($specificity, $this->universal[$pseudo][$rule] ?? 0);

                continue;
            }
            foreach ($this->queries[$query] ?: [] as $element) {
                $id = spl_object_id($element);
                $this->elements[$id] = $element;
                $hits[$pseudo][$id] = max($specificity, $hits[$pseudo][$id] ?? 0);
            }
        }
        foreach ($hits as $pseudo => $elements) {
            foreach ($elements as $id => $specificity) {
                $this->matched[$pseudo][$id] = ($this->matched[$pseudo][$id] ?? '')."$rule:$specificity;";
            }
        }
    }

    /**
     * Runs each new selector of a list. One that PHP cannot match is skipped on its own.
     *
     * @return list<array{string, string, int}> query, pseudo-element, specificity
     */
    private function selectors(string $list): array
    {
        $result = [];
        foreach (Selector::split(Tokenizer::tokenize($list)) as $part) {
            [$base, $pseudo] = Selector::pseudoElement($part);
            if (! in_array($pseudo, ['', 'before', 'after'], true)) {
                if (! in_array($pseudo, self::SCREEN_ELEMENTS, true) && ! str_starts_with($pseudo, '-')) {
                    $this->warnings->add("Ignored unsupported pseudo-element \"::$pseudo\"");
                }

                continue;
            }
            $query = DomSelector::from($base);
            if ($query !== '*' && ! $this->query($query)) {
                $text = mb_strimwidth(Tokenizer::serialize($part), 0, 80, '...', 'UTF-8');
                $this->warnings->add("Ignored unsupported selector \"$text\"");

                continue;
            }
            [$a, $b, $c] = Selector::specificity($base);
            $c += $pseudo === '' ? 0 : 1;
            $result[] = [$query, $pseudo, (min($a, 1023) << 20) | (min($b, 1023) << 10) | min($c, 1023)];
        }

        return $result;
    }

    private function query(string $selector): bool
    {
        if (! isset($this->queries[$selector])) {
            try {
                $this->queries[$selector] = iterator_to_array($this->document->querySelectorAll($selector), false);
            } catch (\DOMException) {
                $this->queries[$selector] = false;
            }
        }

        return $this->queries[$selector] !== false;
    }

    /**
     * Ranks layers from weakest to strongest; a layer's own rules beat those of its sublayers.
     *
     * @return array<string, int>
     */
    private static function layerRanks(StyleSheet $sheet): array
    {
        // The parser registers every layer, parents included.
        $position = array_flip($sheet->layers);
        $keys = [];
        foreach ($sheet->layers as $name) {
            $path = '';
            $key = [];
            foreach (explode('.', $name) as $segment) {
                $path .= ($path === '' ? '' : '.').$segment;
                $key[] = $position[$path] ?? PHP_INT_MAX;
            }
            $keys[$name] = [...$key, PHP_INT_MAX];
        }
        uasort($keys, static function (array $a, array $b): int {
            foreach ($a as $i => $value) {
                if ($value !== ($b[$i] ?? null)) {
                    return $value <=> ($b[$i] ?? -1);
                }
            }

            return 0;
        });

        return array_flip(array_keys($keys));
    }
}
