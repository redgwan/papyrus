<?php

declare(strict_types=1);

namespace Papyrus\Css;

use Dom\Element;
use Dom\HTMLDocument;
use Papyrus\Budget;
use Papyrus\Diagnostics\Warnings;
use Papyrus\Limits;
use Papyrus\PapyrusException;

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

    /** @var array<string, int|false> "pseudo|query" => group; false is a selector PHP rejects */
    private array $groups = [];

    /** @var array<int, list<array{int, int}>> group => [rule, specificity] pairs */
    private array $members = [];

    /** @var array<string, array<int, int>> pseudo-element => element id => set number */
    private array $setOf = [];

    /** @var array<int, string> set number => packed group numbers, shared by all elements with them */
    private array $sets = [];

    /** @var array<int, int> set number => how many element entries point at it */
    private array $users = [];

    private int $lastSet = 0;

    /** @var array<int, Element> Held so that PHP keeps handing out the same objects, and ids stay unique */
    private array $elements = [];

    private int $matches = 0;

    private ?Matcher $matcher;

    public function __construct(
        HTMLDocument $document,
        private readonly Compiler $compiler,
        private readonly Warnings $warnings,
        private readonly Limits $limits,
    ) {
        $this->matcher = new Matcher($document);
    }

    public function add(StyleSheet $sheet, int $origin): void
    {
        $ranks = self::layerRanks($sheet);
        foreach ($sheet->rules as $rule) {
            Budget::check();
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
            foreach ($selectors as [$group, $pseudo, $specificity]) {
                if ($group === null) {
                    $this->universal[$pseudo][$index] = max($specificity, $this->universal[$pseudo][$index] ?? 0);
                } else {
                    $this->members[$group][] = [$index, $specificity];
                }
            }
        }
    }

    /** Frees what is only needed to match. No stylesheet can be added after it. */
    public function finish(): void
    {
        $this->matcher = null;
        $this->groups = [];
    }

    /** Identifies which non-universal rules apply; 0 for none. */
    public function signature(Element $element, string $pseudo): int
    {
        $id = spl_object_id($element);

        return ($this->elements[$id] ?? null) === $element ? $this->setOf[$pseudo][$id] ?? 0 : 0;
    }

    public function hasUniversal(string $pseudo): bool
    {
        return isset($this->universal[$pseudo]);
    }

    /** @return list<array{CompiledRule, int}> rules with their specificity, in no particular order */
    public function rules(int $signature, string $pseudo): array
    {
        $found = $this->universal[$pseudo] ?? [];
        foreach ($signature === 0 ? [] : (array) unpack('N*', $this->sets[$signature]) as $group) {
            foreach ($this->members[(int) $group] ?? [] as [$rule, $specificity]) {
                $found[$rule] = max($specificity, $found[$rule] ?? 0);
            }
        }
        $result = [];
        foreach ($found as $rule => $specificity) {
            $result[] = [$this->rules[$rule], $specificity];
        }

        return $result;
    }

    /**
     * Runs each new selector of a list. One that PHP cannot match is skipped on its own.
     *
     * @return list<array{int|null, string, int}> group (null for every element), pseudo-element, specificity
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
            $group = $query === '*' ? null : (DomSelector::supports($base) ? $this->group($base, $query, $pseudo) : false);
            if ($group === false) {
                $text = mb_strimwidth(Tokenizer::serialize($part), 0, 80, '...', 'UTF-8');
                $this->warnings->add("Ignored unsupported selector \"$text\"");

                continue;
            }
            [$a, $b, $c] = Selector::specificity($base);
            $c += $pseudo === '' ? 0 : 1;
            $result[] = [$group, $pseudo, (min($a, 1023) << 20) | (min($b, 1023) << 10) | min($c, 1023)];
        }

        return $result;
    }

    /**
     * Runs a selector the first time it is seen. Only the matching elements are kept, as group numbers.
     *
     * @param  list<Token>  $tokens
     */
    private function group(array $tokens, string $query, string $pseudo): int|false
    {
        Budget::check();
        $key = "$pseudo|$query";
        if (isset($this->groups[$key])) {
            return $this->groups[$key];
        }
        try {
            $elements = $this->matcher?->find($tokens, $query);
        } catch (\DOMException) {
            $elements = null;
        }
        if ($elements === null) {
            return $this->groups[$key] = false;
        }
        $count = count($elements);
        if ($count === 0) {
            return $this->groups[$key] = count($this->groups);
        }
        $this->matches += $count;
        if ($this->matches > $this->limits->maxSelectorMatches) {
            throw new PapyrusException("The stylesheets match elements more than {$this->limits->maxSelectorMatches} times");
        }
        Budget::needItems($count);
        $group = count($this->groups);
        $packed = pack('N', $group);
        // Elements that shared a set move to one new set together.
        $moved = [];
        foreach ($elements as $element) {
            $id = spl_object_id($element);
            $this->elements[$id] = $element;
            $old = $this->setOf[$pseudo][$id] ?? 0;
            if (! isset($moved[$old])) {
                $moved[$old] = ++$this->lastSet;
                $this->sets[$this->lastSet] = ($this->sets[$old] ?? '').$packed;
                $this->users[$this->lastSet] = 0;
            }
            $this->setOf[$pseudo][$id] = $moved[$old];
            $this->users[$moved[$old]]++;
            if ($old !== 0) {
                $this->users[$old]--;
            }
        }
        foreach (array_keys($moved) as $old) {
            if ($old !== 0 && $this->users[$old] === 0) {
                unset($this->sets[$old], $this->users[$old]);
            }
        }

        return $this->groups[$key] = $group;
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
