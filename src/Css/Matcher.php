<?php

declare(strict_types=1);

namespace Papyrus\Css;

use Dom\Element;
use Dom\HTMLDocument;
use Dom\NodeList;
use Papyrus\Budget;

/**
 * Finds the elements that a selector matches. PHP's DOM tries every combination of ancestors and
 * siblings, and cannot be interrupted. A selector for which that could take long is matched one
 * compound at a time instead, in time that grows only with the document and the selector.
 */
final class Matcher
{
    /** Steps of a few nanoseconds that the DOM may need for one selector; about a second */
    private const float QUICK = 2e8;

    /** The same for one compound that nothing else can match; fits one :nth-child() on 100,000 siblings */
    private const float MAX = 5e9;

    private const float SECONDS_PER_STEP = 5e-9;

    /** Memory for one element in the lists below */
    private const int ELEMENT_BYTES = 300;

    private const array COMBINATORS = ['ws', '>', '+', '~'];

    private int $count;

    /** Most ancestors and most siblings of an element, at first the most there can be */
    private int $depth;

    private int $siblings;

    /** Pairs of siblings, which is what counting positions costs */
    private float $pairs;

    private bool $measured = false;

    private ?int $attributeBytes = null;

    /** @var list<Element> all elements in document order, once they are needed */
    private array $elements = [];

    /** @var array<int, int> object id => place in $elements */
    private array $places = [];

    /** @var list<int> place of the parent, or -1 */
    private array $parents = [];

    /** @var list<int> place of the previous sibling, or -1 */
    private array $previous = [];

    /** @param float $quick  Steps that are left to the DOM */
    public function __construct(private readonly HTMLDocument $document, private readonly float $quick = self::QUICK)
    {
        $this->count = $document->querySelectorAll('*')->length;
        $this->depth = $this->siblings = $this->count;
        $this->pairs = $this->count ** 2 / 2;
    }

    /**
     * @param  list<Token>  $tokens  one complex selector without a pseudo-element
     * @return NodeList<Element>|array<int, Element>|null null if it would take too long
     *
     * @throws \DOMException if the DOM does not know the selector
     */
    public function find(array $tokens): NodeList|array|null
    {
        if ($this->isQuick($tokens)) {
            return $this->document->querySelectorAll(DomSelector::from($tokens));
        }
        $this->list();
        $places = $this->chain($tokens);

        return $places === null ? null : array_intersect_key($this->elements, $places);
    }

    /** @param list<Token> $tokens */
    private function isQuick(array $tokens): bool
    {
        if ($this->attributeCost($tokens) > $this->quick) {
            return false;
        }
        if ($this->count * $this->steps($tokens) <= $this->quick) {
            return true;
        }
        $this->measure();

        return $this->count * $this->steps($tokens) <= $this->quick;
    }

    /**
     * Upper estimate of what the DOM does to test one element.
     *
     * @param  list<Token>  $tokens
     */
    private function steps(array $tokens): float
    {
        [$compounds, $combinators] = self::split($tokens);
        $steps = 0.0;
        $ways = 1.0;
        $up = 0;
        $back = 0;
        for ($i = count($compounds) - 1; $i >= 0; $i--) {
            $cost = 0.0;
            foreach (self::simple($compounds[$i]) as [$name, $arguments]) {
                $cost += 4;
                if (str_starts_with($name, 'nth-')) {
                    $cost += $this->pairs / max(1, $this->count) * (1 + count($arguments));
                } elseif ($arguments !== []) {
                    foreach (Selector::split($arguments) as $selector) {
                        $first = $selector[0]->type ?? '';
                        $cost += $this->steps($selector)
                            * ($name === 'has' ? ($first === '+' || $first === '~' ? $this->siblings : $this->depth) : 1);
                    }
                }
            }
            $steps += $ways * $cost;
            // The nth ancestor or sibling is chosen among fewer each time.
            if ($combinators[$i] === 'ws') {
                $ways *= max(1, ($this->depth - $up) / ++$up);
                $back = 0;
            } elseif ($combinators[$i] === '~') {
                $ways *= max(1, ($this->siblings - $back) / ++$back);
            } elseif ($combinators[$i] === '>') {
                $back = 0;
            }
        }

        return $steps;
    }

    /**
     * What reading the attributes costs: long values, or very many tests of them.
     *
     * @param  list<Token>  $tokens
     */
    private function attributeCost(array $tokens): float
    {
        $tests = 0;
        $bytes = 0;
        foreach ($tokens as $i => $token) {
            if ($token->type === '.') {
                $tests++;
            } elseif ($token->type === '[') {
                $tests++;
                for ($j = $i + 1; isset($tokens[$j]) && $tokens[$j]->type !== ']'; $j++) {
                    $bytes += strlen($tokens[$j]->value);
                }
            }
        }
        if ($tests <= 20 && $bytes <= 1000) {
            return 0.0;
        }

        return ($tests + $bytes / 100) * $this->attributeBytes();
    }

    private function attributeBytes(): int
    {
        if ($this->attributeBytes === null) {
            $this->attributeBytes = 0;
            foreach ($this->document->querySelectorAll('*') as $element) {
                foreach ($element->getAttributeNames() as $name) {
                    $this->attributeBytes += strlen($element->getAttribute($name) ?? '');
                }
                Budget::check();
            }
        }

        return $this->attributeBytes;
    }

    /** Finds out how deep and wide the document really is. */
    private function measure(): void
    {
        if ($this->measured) {
            return;
        }
        $this->measured = true;
        $this->depth = $this->siblings = 0;
        $this->pairs = 0.0;
        $counts = [1];
        $level = 0;
        $element = $this->document->documentElement;
        while ($element !== null) {
            $next = $element->firstElementChild;
            if ($next !== null) {
                $counts[++$level] = 1;
                $this->depth = max($this->depth, $level);
                $element = $next;

                continue;
            }
            while (($next = $element->nextElementSibling) === null) {
                $this->siblings = max($this->siblings, $counts[$level]);
                $this->pairs += $counts[$level] ** 2 / 2;
                $element = $element->parentElement;
                if ($element === null || --$level < 0) {
                    return;
                }
            }
            $counts[$level]++;
            $element = $next;
        }
    }

    private function list(): void
    {
        if ($this->elements !== []) {
            return;
        }
        Budget::need($this->count * self::ELEMENT_BYTES);
        foreach ($this->document->querySelectorAll('*') as $place => $element) {
            $this->elements[] = $element;
            $this->places[spl_object_id($element)] = $place;
            $parent = $element->parentElement;
            $previous = $element->previousElementSibling;
            $this->parents[] = $parent === null ? -1 : $this->places[spl_object_id($parent)];
            $this->previous[] = $previous === null ? -1 : $this->places[spl_object_id($previous)];
        }
    }

    /**
     * @param  list<Token>  $tokens
     * @return array<int, true>|null places of the elements that match
     */
    private function chain(array $tokens): ?array
    {
        [$compounds, $combinators] = self::split($tokens);
        $found = null;
        foreach ($compounds as $i => $compound) {
            $matching = $this->compound($compound);
            if ($matching === null) {
                return null;
            }
            $found = $found === null ? $matching : array_intersect_key($matching, $this->after($found, $combinators[$i]));
        }

        return $found;
    }

    /**
     * The elements for which ":has()" of a selector is true, found from its end to its start.
     *
     * @param  list<Token>  $tokens
     * @return array<int, true>|null
     */
    private function having(array $tokens): ?array
    {
        [$compounds, $combinators] = self::split($tokens);
        $found = null;
        for ($i = count($compounds) - 1; $i >= 0; $i--) {
            $matching = $this->compound($compounds[$i]);
            if ($matching === null) {
                return null;
            }
            $found = $this->before($found === null ? $matching : array_intersect_key($matching, $found), $combinators[$i]);
        }

        return $found;
    }

    /**
     * @param  list<Token>  $tokens
     * @return array<int, true>|null
     */
    private function compound(array $tokens): ?array
    {
        Budget::check();
        $native = [];
        $lists = [];
        foreach (self::simple($tokens) as [$name, $arguments, $own]) {
            $nested = $name === 'has' || (in_array($name, ['is', 'where', 'not'], true)
                && array_any($arguments, static fn (Token $t): bool => in_array($t->type, self::COMBINATORS, true) || $t->value === 'has'));
            if ($nested) {
                $lists[] = [$name, $arguments];
            } else {
                array_push($native, ...$own);
            }
        }
        $steps = $this->count * $this->steps($native) + $this->attributeCost($native);
        if ($steps > self::MAX) {
            return null;
        }
        Budget::needTime($steps * self::SECONDS_PER_STEP);
        $found = [];
        foreach ($this->document->querySelectorAll($native === [] ? '*' : DomSelector::from($native)) as $element) {
            $found[$this->places[spl_object_id($element)]] = true;
        }
        foreach ($lists as [$name, $arguments]) {
            $any = [];
            foreach (Selector::split($arguments) as $selector) {
                $matching = $name === 'has' ? $this->having($selector) : $this->chain($selector);
                if ($matching === null) {
                    return null;
                }
                $any += $matching;
            }
            $found = $name === 'not' ? array_diff_key($found, $any) : array_intersect_key($found, $any);
        }

        return $found;
    }

    /**
     * The elements that a combinator leads to from any of those given.
     *
     * @param  array<int, true>  $from
     * @return array<int, true>
     */
    private function after(array $from, string $combinator): array
    {
        $far = $combinator === 'ws' || $combinator === '~';
        $result = [];
        foreach ($combinator === 'ws' || $combinator === '>' ? $this->parents : $this->previous as $place => $origin) {
            if (isset($from[$origin]) || ($far && isset($result[$origin]))) {
                $result[$place] = true;
            }
        }

        return $result;
    }

    /**
     * The elements from which a combinator leads to any of those given.
     *
     * @param  array<int, true>  $to
     * @return array<int, true>
     */
    private function before(array $to, string $combinator): array
    {
        $far = $combinator === 'ws' || $combinator === '~';
        $origins = $combinator === 'ws' || $combinator === '>' ? $this->parents : $this->previous;
        $result = [];
        for ($place = $this->count - 1; $place >= 0; $place--) {
            if ($origins[$place] >= 0 && (isset($to[$place]) || ($far && isset($result[$place])))) {
                $result[$origins[$place]] = true;
            }
        }

        return $result;
    }

    /**
     * Splits a selector at its combinators.
     *
     * @param  list<Token>  $tokens
     * @return array{list<list<Token>>, list<string>} compounds, and the combinator before each
     */
    private static function split(array $tokens): array
    {
        $compounds = [];
        $compound = [];
        $combinators = [];
        $combinator = 'ws';
        $new = true;
        $depth = 0;
        foreach ($tokens as $token) {
            if ($depth === 0 && in_array($token->type, self::COMBINATORS, true)) {
                $combinator = $new && $token->type === 'ws' ? $combinator : $token->type;
                $new = true;

                continue;
            }
            if ($new && $compound !== []) {
                $compounds[] = $compound;
                $compound = [];
            }
            if ($new) {
                $combinators[] = $combinator;
                $new = false;
            }
            $compound[] = $token;
            $depth += self::nesting($token);
        }
        if ($compound !== []) {
            $compounds[] = $compound;
        }

        return [$compounds, $combinators];
    }

    /**
     * Splits a compound into its simple selectors.
     *
     * @param  list<Token>  $tokens
     * @return list<array{string, list<Token>, list<Token>}> name and arguments of a function, and all tokens
     */
    private static function simple(array $tokens): array
    {
        $result = [];
        for ($i = 0, $count = count($tokens); $i < $count; $i++) {
            $start = $i;
            $name = '';
            if ($tokens[$i]->type === '.' || $tokens[$i]->type === ':') {
                $i++;
            }
            $open = $i;
            for ($depth = 0; $i < $count && ($depth += self::nesting($tokens[$i])) > 0; $i++);
            if (($tokens[$open] ?? null)?->type === 'function') {
                $name = strtolower($tokens[$open]->value);
            }
            $result[] = [
                $name,
                $name === '' ? [] : Parser::trim(array_slice($tokens, $open + 1, $i - $open - 1)),
                array_slice($tokens, $start, $i - $start + 1),
            ];
        }

        return $result;
    }

    private static function nesting(Token $token): int
    {
        return match ($token->type) {
            '(', 'function', '[' => 1,
            ')', ']' => -1,
            default => 0,
        };
    }
}
