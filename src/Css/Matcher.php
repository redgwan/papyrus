<?php

declare(strict_types=1);

namespace Papyrus\Css;

use Dom\Element;
use Dom\HTMLDocument;
use Dom\NodeList;
use Dom\XPath;
use Papyrus\Budget;

/**
 * Finds the elements that a selector matches.
 *
 * PHP's DOM tries every combination of ancestors and siblings, and cannot be interrupted. It is
 * therefore asked only for what is cheap by its form:
 *
 * - chains of types, classes, ids, attributes and simple pseudo-classes, if the elements, their
 *   ancestors and siblings, and the length of their attributes allow at most QUICK steps;
 * - one compound of at most MAX_PARTS of these, also inside :is(), :where() and :not(). That is
 *   one pass over the document for each of them.
 *
 * Both take about a second at the very most. Everything else is matched here, one such compound
 * at a time, in time that grows only with the document and the selector.
 */
final class Matcher
{
    /** Steps of about five nanoseconds that one call of the DOM may take */
    private const float QUICK = 2e8;

    private const int MAX_PARTS = 20;

    /** Longest value that is looked for inside attributes */
    private const int MAX_VALUE = 1000;

    /** Attributes of one element that a step below allows for */
    private const int ATTRIBUTES = 20;

    /** Memory for one element in the lists below, and in the sets made of them for one compound */
    private const int ELEMENT_BYTES = 300;

    private const int SET_BYTES = 100;

    /** The same in a list that the DOM gives */
    private const int RESULT_BYTES = 170;

    /** Elements in all sets that are kept */
    private const int MAX_CACHED = 100_000;

    private const array COMBINATORS = ['ws', '>', '+', '~'];

    /** Pseudo-classes that need to know the siblings of the same type: [from the start, from the end] */
    private const array OF_TYPE = ['first-of-type' => [true, false], 'last-of-type' => [false, true], 'only-of-type' => [true, true]];

    /** Pseudo-classes that need only the element; ":first-child" steps over text, ":disabled" looks for a fieldset */
    private const array AT_ONCE = ['root', 'link', 'any-link', 'hover', 'focus', 'active', 'visited'];

    private int $count;

    /** Most ancestors of an element, and most children of one, text and comments included */
    private int $depth = 0;

    private int $siblings = 0;

    /** Most text nodes and comments of one element */
    private int $gap = 0;

    /** Steps to test one simple selector on one element */
    private float $test = 0.0;

    private bool $measured = false;

    /** @var list<Element> all elements in document order, once they are needed */
    private array $elements = [];

    /** @var array<int, int> object id => place in $elements */
    private array $places = [];

    /** @var list<int> place of the parent, or -1 */
    private array $parents = [];

    /** @var list<int> place of the previous sibling, or -1 */
    private array $previous = [];

    /** @var array<string, array<int, int>> place => position among its siblings, by how they are counted */
    private array $positions = [];

    /** @var array<string, array<int, true>> what compounds match, by their text */
    private array $sets = [];

    private int $cached = 0;

    /** @param float $quick  Steps that are left to the DOM */
    public function __construct(private readonly HTMLDocument $document, private readonly float $quick = self::QUICK)
    {
        // Does not make a list of them.
        $count = (new XPath($document))->evaluate('count(//*)');
        $this->count = is_float($count) ? (int) $count : 0;
    }

    /**
     * @param  list<Token>  $tokens  one complex selector without a pseudo-element
     * @param  string|null  $query  The same as DomSelector gives it, if it is at hand
     * @return NodeList<Element>|array<int, Element>|null null if it looks for too long a text
     *
     * @throws \DOMException if the DOM does not know the selector
     */
    public function find(array $tokens, ?string $query = null): NodeList|array|null
    {
        // Most are one type, class or id.
        $isShort = ! isset($tokens[2]) && isset($tokens[0]) && $tokens[0]->type !== ':';
        if ($isShort ? $this->quick > 0 : $this->isQuick($tokens)) {
            if ($this->count > 100) {
                Budget::need($this->count * self::RESULT_BYTES);
            }

            return $this->document->querySelectorAll($query ?? DomSelector::from($tokens));
        }
        $this->list();
        $places = $this->chain($tokens);

        return $places === null ? null : array_intersect_key($this->elements, $places);
    }

    /**
     * @param  list<list<Token>>  $selectors
     * @return array<int, Element> what any of them matches, in document order
     */
    public function findAny(array $selectors): array
    {
        $this->list();
        $places = [];
        foreach ($selectors as $selector) {
            $places += $this->chain($selector) ?? [];
            Budget::check();
        }

        return array_intersect_key($this->elements, $places);
    }

    /**
     * Whether the selector has one of the two forms above.
     *
     * @param  list<Token>  $tokens
     */
    private function isQuick(array $tokens): bool
    {
        $parts = 0;
        $combinators = ['ws' => 0, '>' => 0, '+' => 0, '~' => 0];
        $combinator = null;
        $functions = false;
        $walks = false;
        $start = true; // of the selector, or of a selector inside a function
        for ($i = 0, $count = count($tokens); $i < $count; $i++) {
            $type = $tokens[$i]->type;
            if (isset($combinators[$type])) {
                $combinator = $type === 'ws' ? $combinator ?? 'ws' : $type;

                continue;
            }
            if ($type === ',' || $type === ')') {
                $combinator = null;
                $start = $type === ',';

                continue;
            }
            if ($combinator !== null && ! $start) {
                $combinators[$combinator]++;
            }
            $combinator = null;
            $start = false;
            $parts++;
            if ($type === '[') {
                for ($value = 0; isset($tokens[$i]) && $tokens[$i]->type !== ']'; $i++) {
                    $value += strlen($tokens[$i]->value);
                }
                if ($value > 100) {
                    return false;
                }
            } elseif ($type === '.') {
                $i++;
            } elseif ($type === ':') {
                $token = $tokens[++$i] ?? null;
                $name = strtolower($token->value ?? '');
                if ($token?->type === 'function' && in_array($name, ['is', 'where', 'not'], true)) {
                    $functions = true;
                    $start = true;
                } elseif ($token?->type !== 'ident' || $name === 'empty' || isset(self::OF_TYPE[$name])) {
                    return false;
                }
                $walks = $walks || ! in_array($name, self::AT_ONCE, true);
            }
        }
        if (array_sum($combinators) === 0) {
            return $this->quick > 0 && $parts <= self::MAX_PARTS;
        }

        return ! $functions && $this->steps($parts, $combinators, $walks) <= $this->quick;
    }

    /**
     * The most that a chain can take: each part is tested on each element, for each way to choose
     * the ancestors and siblings before it.
     *
     * @param  array{ws: int, '>': int, '+': int, '~': int}  $combinators
     * @param  bool  $walks  Whether a pseudo-class looks at the siblings or ancestors
     */
    private function steps(int $parts, array $combinators, bool $walks): float
    {
        $this->measure();
        // Text and comments between two siblings are stepped over.
        $ways = max(1, $this->siblings) ** $combinators['~'] * (1 + $this->gap) ** $combinators['+'];
        for ($i = 0; $i < $combinators['ws']; $i++) {
            $ways *= max(1, ($this->depth - $i) / ($i + 1));
        }

        return $this->count * $parts * $ways * ($this->test + ($walks ? $this->siblings + $this->depth : 0));
    }

    private function measure(): void
    {
        if ($this->measured) {
            return;
        }
        $this->measured = true;
        // How long attributes are is asked rather than read, as reading copies them.
        $path = new XPath($this->document);
        $this->test = INF;
        foreach ([100, 1000] as $length) {
            if ($path->evaluate('boolean(//@*[string-length() > '.$length.'])') === false) {
                // Each attribute is compared by its name, and one value is read.
                $this->test = 1 + self::ATTRIBUTES + $length / 4;
                break;
            }
        }
        if ($path->evaluate('boolean(//*[count(@*) > '.self::ATTRIBUTES.'])') !== false) {
            $this->test = INF;
        }
        $level = 0;
        $element = $this->document->documentElement;
        while ($element !== null) {
            $next = $element->firstElementChild;
            if ($next !== null) {
                $nodes = $element->childNodes->length;
                $this->siblings = max($this->siblings, $nodes);
                $this->gap = max($this->gap, $nodes - $element->childElementCount);
                $this->depth = max($this->depth, ++$level);
                $element = $next;

                continue;
            }
            while (($next = $element->nextElementSibling) === null) {
                $element = $element->parentElement;
                if ($element === null || --$level < 0) {
                    return;
                }
            }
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
        // The last one first, as often nothing matches it.
        $last = count($compounds) - 1;
        $ends = $this->compound($compounds[$last]);
        if ($ends === null || $ends === []) {
            return $ends;
        }
        $found = [];
        foreach ($compounds as $i => $compound) {
            $matching = $i === $last ? $ends : $this->compound($compound);
            if ($matching === null) {
                return null;
            }
            $found = $i === 0 ? $matching : $this->after($matching, $found, $combinators[$i]);
            if ($found === []) {
                break;
            }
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
        $text = Tokenizer::serialize($tokens);
        if (isset($this->sets[$text])) {
            return $this->sets[$text];
        }
        Budget::need($this->count * self::SET_BYTES);
        $native = [];
        $parts = 0;
        $found = null;
        $seen = [];
        foreach (self::simple($tokens) as [$name, $arguments, $own]) {
            // Saying it again changes nothing.
            $same = Tokenizer::serialize($own);
            if (isset($seen[$same])) {
                continue;
            }
            $seen[$same] = true;
            if ($name === 'has' || str_starts_with($name, 'nth-') || isset(self::OF_TYPE[$name])
                || (in_array($name, ['is', 'where', 'not'], true) && ! $this->isPlain($arguments))) {
                $matching = $this->special($name, $arguments);
                if ($matching === null) {
                    return null;
                }
                $found = $found === null ? $matching : array_intersect_key($found, $matching);

                continue;
            }
            if ($own[0]->type === '[' && ! self::isShort($own)) {
                return null;
            }
            array_push($native, ...$own);
            $parts += 1 + count($arguments);
            if ($parts >= self::MAX_PARTS) {
                $found = $this->query($native, $found);
                $native = [];
                $parts = 0;
            }
        }
        if ($native !== [] || $found === null) {
            $found = $this->query($native, $found);
        }
        if ($this->cached + count($found) > self::MAX_CACHED) {
            $this->sets = [];
            $this->cached = 0;
        }
        if (count($found) <= self::MAX_CACHED) {
            // One more for the text, so that empty sets are bounded as well.
            $this->cached += count($found) + 1;
            $this->sets[$text] = $found;
        }

        return $found;
    }

    /**
     * Asks the DOM, which takes one pass over the document for each simple selector.
     *
     * @param  list<Token>  $tokens
     * @param  array<int, true>|null  $among
     * @return array<int, true>
     */
    private function query(array $tokens, ?array $among): array
    {
        Budget::check();
        Budget::need($this->count * self::RESULT_BYTES);
        $found = [];
        foreach ($this->document->querySelectorAll($tokens === [] ? '*' : DomSelector::from($tokens)) as $element) {
            $place = $this->places[spl_object_id($element)];
            if ($among === null || isset($among[$place])) {
                $found[$place] = true;
            }
        }

        return $found;
    }

    /**
     * A pseudo-class that the DOM would need too long for.
     *
     * @param  list<Token>  $arguments
     * @return array<int, true>|null
     */
    private function special(string $name, array $arguments): ?array
    {
        if (isset(self::OF_TYPE[$name])) {
            [$first, $last] = self::OF_TYPE[$name];
            $found = $this->nth($this->positions(true, ! $first), 0, 1);

            return $first && $last ? array_intersect_key($found, $this->nth($this->positions(true, true), 0, 1)) : $found;
        }
        if (str_starts_with($name, 'nth-')) {
            $of = array_find_key($arguments, static fn (Token $t): bool => $t->isIdent('of'));
            $among = $of === null ? null : $this->chain(Parser::trim(array_slice($arguments, $of + 1)));
            if ($of !== null && $among === null) {
                return null;
            }
            [$step, $offset] = self::formula(Tokenizer::serialize(array_slice($arguments, 0, $of)));

            return $this->nth($this->positions(str_ends_with($name, 'of-type'), str_contains($name, 'last'), $among), $step, $offset);
        }
        $any = [];
        foreach (Selector::split($arguments) as $selector) {
            $matching = $name === 'has' ? $this->having($selector) : $this->chain($selector);
            if ($matching === null) {
                return null;
            }
            $any += $matching;
        }

        return $name === 'not' ? array_fill_keys(array_keys(array_diff_key($this->elements, $any)), true) : $any;
    }

    /**
     * The position of each element among its siblings, from 1.
     *
     * @param  array<int, true>|null  $among  The elements that count, if not all
     * @return array<int, int>
     */
    private function positions(bool $sameType, bool $fromEnd, ?array $among = null): array
    {
        $key = ($sameType ? 'type' : 'child').($fromEnd ? ' last' : '');
        if ($among === null && isset($this->positions[$key])) {
            return $this->positions[$key];
        }
        $counts = [];
        $result = $among === null ? array_fill(0, $this->count, 0) : array_fill_keys(array_keys($among), 0);
        for ($i = 0; $i < $this->count; $i++) {
            $place = $fromEnd ? $this->count - 1 - $i : $i;
            if ($among !== null && ! isset($among[$place])) {
                continue;
            }
            $siblings = $this->parents[$place].($sameType ? $this->elements[$place]->nodeName : '');
            $result[$place] = $counts[$siblings] = ($counts[$siblings] ?? 0) + 1;
        }

        return $among === null ? $this->positions[$key] = $result : $result;
    }

    /**
     * @param  array<int, int>  $positions
     * @return array<int, true> the places whose position is $offset, or that and a multiple of $step
     */
    private function nth(array $positions, int $step, int $offset): array
    {
        $found = [];
        foreach ($positions as $place => $position) {
            $rest = $position - $offset;
            if ($step === 0 ? $rest === 0 : $rest % $step === 0 && $rest / $step >= 0) {
                $found[$place] = true;
            }
        }

        return $found;
    }

    /** @return array{int, int} step and offset of "2n+1" */
    private static function formula(string $text): array
    {
        $text = strtolower(str_replace(' ', '', $text));
        if ($text === 'odd' || $text === 'even') {
            return [2, $text === 'odd' ? 1 : 0];
        }
        // More than there can be elements is as good as more than that.
        $number = static fn (string $digits): int => max(-1_000_000_000, min(1_000_000_000, (int) $digits));
        [$step, $offset] = str_contains($text, 'n') ? explode('n', $text, 2) : ['0', $text];

        return [$number(in_array($step, ['', '+', '-'], true) ? $step.'1' : $step), $number($offset)];
    }

    /**
     * Whether one pass of the DOM can match these selectors inside a function.
     *
     * @param  list<Token>  $arguments
     */
    private function isPlain(array $arguments): bool
    {
        if (count($arguments) > self::MAX_PARTS) {
            return false;
        }
        foreach (Selector::split($arguments) as $selector) {
            foreach ($selector as $token) {
                if (in_array($token->type, ['function', '[', ...self::COMBINATORS], true) || ($token->type === 'ident' && isset(self::OF_TYPE[strtolower($token->value)]))) {
                    return false;
                }
            }
        }

        return true;
    }

    /** @param list<Token> $tokens an attribute selector */
    private static function isShort(array $tokens): bool
    {
        $length = 0;
        foreach ($tokens as $token) {
            $length += strlen($token->value);
        }

        return $length <= self::MAX_VALUE;
    }

    /**
     * Those of the given elements that a combinator leads to from any of $from.
     *
     * @param  array<int, true>  $elements
     * @param  array<int, true>  $from
     * @return array<int, true>
     */
    private function after(array $elements, array $from, string $combinator): array
    {
        $origins = $combinator === 'ws' || $combinator === '>' ? $this->parents : $this->previous;
        $far = $combinator === 'ws' || $combinator === '~';
        $known = [];
        $result = [];
        foreach ($elements as $place => $true) {
            $passed = [];
            $at = $origins[$place];
            // Goes no further than an element for which the answer is known.
            while ($far && $at >= 0 && ! isset($from[$at]) && ! isset($known[$at])) {
                $passed[] = $at;
                $at = $origins[$at];
            }
            $reached = isset($from[$at]) || ($known[$at] ?? false);
            foreach ($passed as $at) {
                $known[$at] = $reached;
            }
            if ($reached) {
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
        if ($to === []) {
            return [];
        }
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
            } elseif ($open > $start && $tokens[$start]->type === ':' && isset(self::OF_TYPE[strtolower($tokens[$open]->value ?? '')])) {
                $name = strtolower($tokens[$open]->value);
            }
            $result[] = [
                $name,
                $name === '' || isset(self::OF_TYPE[$name]) ? [] : Parser::trim(array_slice($tokens, $open + 1, $i - $open - 1)),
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
