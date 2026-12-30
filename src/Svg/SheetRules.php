<?php

declare(strict_types=1);

namespace Papyrus\Svg;

use Dom\Element;
use Dom\HTMLDocument;
use Papyrus\Budget;
use Papyrus\Css\Declaration;
use Papyrus\Css\DomSelector;
use Papyrus\Css\InvalidValue;
use Papyrus\Css\Matcher;
use Papyrus\Css\Selector;
use Papyrus\Css\Shorthands;
use Papyrus\Css\StyleSheet;
use Papyrus\Css\Token;
use Papyrus\Css\Tokenizer;
use Papyrus\Diagnostics\Warnings;

/**
 * The style rules that say something about SVG, sorted by what their selectors ask of the last
 * element, so that each element is tried against few of them. Elements of the HTML document are
 * matched by the Matcher that the page's own styles use; those of an SVG file by types, classes,
 * ids and combinators only.
 *
 * @internal
 */
final class SheetRules
{
    /** The properties that SVG reads, as attributes too */
    public const array PROPERTIES = [
        'fill', 'stroke', 'fill-rule', 'clip-rule', 'stroke-width', 'stroke-linecap', 'stroke-linejoin',
        'stroke-miterlimit', 'stroke-dasharray', 'stroke-dashoffset', 'opacity', 'fill-opacity', 'stroke-opacity',
        'color', 'display', 'visibility', 'transform', 'transform-origin', 'font-family', 'font-size', 'font-weight',
        'font-style', 'text-anchor', 'direction', 'dominant-baseline', 'clip-path', 'stop-color', 'stop-opacity',
        'filter', 'mask', 'marker', 'marker-start', 'marker-mid', 'marker-end',
        'letter-spacing', 'word-spacing', 'text-decoration', 'vector-effect', 'paint-order', 'overflow', 'baseline-shift',
        'alignment-baseline', 'writing-mode', 'font-variant', 'font-stretch', 'text-transform', 'text-decoration-line',
        'mix-blend-mode', 'isolation',
    ];

    /** Geometry that CSS can set too, which is not read from there */
    public const array GEOMETRY = ['x', 'y', 'width', 'height', 'cx', 'cy', 'r', 'rx', 'ry', 'd'];

    /** Classes of one element that selectors are tried against */
    private const int MAX_CLASSES = 1000;

    /** Tokens of a font shorthand */
    private const int MAX_FONT = 1000;

    /** A class="" longer than this is read once and kept */
    private const int LONG = 200;

    /** @var \WeakMap<Node, array<string, true>> */
    private \WeakMap $classes;

    private const string COMPOUND = '(?:\*|[A-Za-z_][\w-]*+)?+(?:[.#][A-Za-z_\x80-\xFF-][\w\x80-\xFF-]*+)*+';

    /**
     * @var array<string, list<array{int, list<array{string, string, string|null, list<string>}>|null, int, array<string, string>, array<string, string>}>>
     *      By "#id", ".class", type or "*": number of the selector for the document, the same as
     *      compounds, specificity, declarations, important ones
     */
    private array $buckets = [];

    private int $rules = 0;

    private ?Matcher $matcher = null;

    private ?HTMLDocument $document = null;

    /** @var array<string, int> */
    private array $numbers = [];

    /** @var array<int, list<Token>> selectors for the elements of the document, by number */
    private array $selectors = [];

    /** @var array<int, array<int, Element>> number of a selector => the elements it matches, by object id */
    private array $found = [];

    /** @param \Closure(int=): void $tried Counts rules tried on elements, over the whole document */
    public function __construct(private readonly Warnings $warnings, private readonly \Closure $tried)
    {
        $this->classes = new \WeakMap();
    }

    /** @param HTMLDocument|null $document The one whose elements are to match, null for an SVG file */
    public function add(StyleSheet $sheet, ?HTMLDocument $document = null): void
    {
        $this->document = $document;
        foreach ($sheet->rules as $rule) {
            Budget::check();
            $normal = $important = [];
            foreach ($rule->declarations as $declaration) {
                foreach (self::read($declaration, $this->warnings) as $property => $value) {
                    if ($declaration->important) {
                        $important[$property] = $value;
                    } else {
                        $normal[$property] = $value;
                    }
                }
            }
            if ($normal === [] && $important === []) {
                continue;
            }
            foreach (Selector::split(Tokenizer::tokenize($rule->selector)) as $part) {
                Budget::check();
                [$base, $pseudo] = Selector::pseudoElement($part);
                if ($pseudo !== '') {
                    continue;
                }
                $text = trim(Tokenizer::serialize($base));
                $compounds = self::compounds($text);
                $number = 0;
                if ($document !== null) {
                    if (! DomSelector::supports($base)) {
                        continue;
                    }
                    // The same selector is found once however often it is written.
                    $number = $this->numbers[$text] ??= count($this->numbers);
                    $this->selectors[$number] = $base;
                } elseif ($compounds === null) {
                    $this->warnings->add('SVG: only type, class and id selectors are read from <style> in an SVG file');

                    continue;
                }
                $last = $compounds === null ? null : $compounds[count($compounds) - 1];
                $key = match (true) {
                    $last === null => '*',
                    $last[2] !== null => '#'.$last[2],
                    $last[3] !== [] => '.'.$last[3][0],
                    $last[1] !== '' && $last[1] !== '*' => strtolower($last[1]),
                    default => '*',
                };
                [$a, $b, $c] = Selector::specificity($base);
                $specificity = (min($a, 1023) << 20) | (min($b, 1023) << 10) | min($c, 1023);
                $this->buckets[$key][] = [$number, $compounds, $specificity * 100_000 + $this->rules, $normal, $important];
            }
            $this->rules = min($this->rules + 1, 99_999);
        }
    }

    /**
     * What one declaration of a style sheet or style="" says to SVG, the font shorthand as its parts.
     *
     * @return array<string, string> By property
     */
    public static function read(Declaration $declaration, Warnings $warnings): array
    {
        $name = $declaration->name;
        if ($name !== 'font' && ! in_array($name, self::PROPERTIES, true) && ! in_array($name, self::GEOMETRY, true)) {
            return [];
        }
        if ($declaration->hasVar) {
            $warnings->add('SVG: var() is not supported in SVG styles');

            return [];
        }
        if ($name !== 'font') {
            return [$name => Tokenizer::serialize($declaration->value)];
        }
        // Reading the shorthand copies what is left of it many times.
        if (count($declaration->value) > self::MAX_FONT) {
            $warnings->add('SVG: ignored invalid value for "font"');

            return [];
        }
        $read = ['font-style', 'font-weight', 'font-size', 'font-family'];
        $keyword = strtolower(trim(Tokenizer::serialize($declaration->value)));
        if (in_array($keyword, ['inherit', 'initial', 'unset', 'revert'], true)) {
            return array_fill_keys($read, $keyword);
        }
        try {
            $parts = Shorthands::expand('font', $declaration->value, $warnings);
        } catch (InvalidValue) {
            $warnings->add('SVG: ignored invalid value for "font"');

            return [];
        }
        $found = [];
        foreach ($read as $property) {
            if (isset($parts[$property])) {
                $found[$property] = Tokenizer::serialize($parts[$property]);
            }
        }

        return $found;
    }

    public function isEmpty(): bool
    {
        return $this->buckets === [];
    }

    /**
     * Puts what the rules say on the node.
     *
     * @param  list<Node>  $ancestors  Outermost first; only for elements of an SVG file
     */
    public function apply(Node $node, ?Element $element, array $ancestors = []): void
    {
        if ($this->buckets === []) {
            return;
        }
        $keys = ['*', strtolower($node->name)];
        // No selector names an id or a class of this length, so none is copied to look.
        if (isset($node->attributes['id']) && strlen($node->attributes['id']) <= 500) {
            $keys[] = '#'.$node->attributes['id'];
        }
        foreach ($this->classes($node) as $class => $_) {
            if (strlen((string) $class) <= 500 && isset($this->buckets[".$class"])) {
                $keys[] = ".$class";
            }
        }
        $found = [];
        foreach ($keys as $key) {
            foreach ($this->buckets[$key] ?? [] as $rule) {
                Budget::check();
                ($this->tried)();
                if ($element !== null) {
                    $matched = isset($this->matched($rule[0])[spl_object_id($element)]);
                } else {
                    $matched = $this->matches($rule[1] ?? [], $node, $ancestors);
                }
                if ($matched) {
                    $found[$rule[2]] = [$rule[3], $rule[4]];
                }
            }
        }
        ksort($found);
        foreach ($found as [$normal, $important]) {
            $node->sheet = array_replace($node->sheet, $normal);
            $node->important = array_replace($node->important, $important);
        }
    }

    /**
     * The elements of the document that a selector matches, found once for all of them: PHP's DOM
     * cannot be interrupted while it tries one element.
     *
     * @return array<int, Element> by object id; holding them keeps the ids theirs
     */
    private function matched(int $number): array
    {
        if (isset($this->found[$number]) || $this->document === null) {
            return $this->found[$number] ?? [];
        }
        Budget::check();
        $this->matcher ??= new Matcher($this->document);
        try {
            $elements = $this->matcher->find($this->selectors[$number]);
        } catch (\DOMException) {
            $elements = [];
        }
        if ($elements === null) {
            $this->warnings->add('SVG: a selector that would take too long to match was ignored');
        }
        $found = [];
        foreach ($elements ?? [] as $element) {
            // Only those of SVG are ever asked for.
            if ($element->namespaceURI === 'http://www.w3.org/2000/svg') {
                Budget::check();
                $found[spl_object_id($element)] = $element;
            }
        }

        $this->found[$number] = $found;
        // What is held counts too.
        ($this->tried)(count($found));

        return $found;
    }

    /** @return list<array{string, string, string|null, list<string>}>|null combinator, type, id, classes */
    private static function compounds(string $selector): ?array
    {
        if (strlen($selector) > 500) {
            return null;
        }
        $parts = preg_split('~[ \t\r\n\f]*+(>)[ \t\r\n\f]*+|[ \t\r\n\f]++~', $selector, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) ?: [];
        $compounds = [];
        $combinator = ' ';
        foreach ($parts as $part) {
            if ($part === '>') {
                $combinator = '>';

                continue;
            }
            if (preg_match('~^'.self::COMPOUND.'$~D', $part) !== 1) {
                return null;
            }
            $type = substr($part, 0, strcspn($part, '.#'));
            preg_match_all('~#([^.#]++)~', $part, $ids);
            preg_match_all('~\.([^.#]++)~', $part, $classes);
            $compounds[] = [$combinator, $type, $ids[1][0] ?? null, $classes[1]];
            $combinator = ' ';
        }

        return $compounds === [] || count($compounds) > 8 ? null : $compounds;
    }

    /**
     * The classes of an element, read one at a time: splitting a long value would take many times
     * its size.
     *
     * @return array<string, true>
     */
    private function classes(Node $node): array
    {
        $value = $node->attributes['class'] ?? '';
        if (strlen($value) > self::LONG && isset($this->classes[$node])) {
            return $this->classes[$node];
        }
        $classes = [];
        for ($offset = 0; preg_match('~\G\s*+(\S++)~', $value, $match, 0, $offset) === 1; $offset += strlen($match[0])) {
            Budget::check();
            $classes[$match[1]] = true;
            if (count($classes) >= self::MAX_CLASSES) {
                $this->warnings->add('SVG: only the first '.self::MAX_CLASSES.' classes of an element are matched');

                break;
            }
        }
        if (strlen($value) > self::LONG) {
            $this->classes[$node] = $classes;
        }

        return $classes;
    }

    /**
     * @param  list<array{string, string, string|null, list<string>}>  $compounds
     * @param  list<Node>  $ancestors
     */
    private function matches(array $compounds, Node $node, array $ancestors): bool
    {
        $last = array_pop($compounds);
        if ($last === null || ! $this->fits($last, $node)) {
            return false;
        }
        $combinator = $last[0];
        $at = count($ancestors) - 1;
        // The nearest ancestor that fits is taken, which is right but for rare uses of ">".
        while ($compounds !== []) {
            $compound = array_pop($compounds);
            while ($at >= 0 && $combinator === ' ' && ! $this->fits($compound, $ancestors[$at])) {
                $at--;
            }
            if ($at < 0 || ! $this->fits($compound, $ancestors[$at])) {
                return false;
            }
            $at--;
            $combinator = $compound[0];
        }

        return true;
    }

    /** @param array{string, string, string|null, list<string>} $compound */
    private function fits(array $compound, Node $node): bool
    {
        [, $type, $id, $classes] = $compound;

        return ($type === '' || $type === '*' || $type === $node->name)
            && ($id === null || ($node->attributes['id'] ?? null) === $id)
            && ($classes === [] || $this->has($node, $classes));
    }

    /** @param list<string> $classes */
    private function has(Node $node, array $classes): bool
    {
        $own = $this->classes($node);

        return array_all($classes, static fn (string $class): bool => isset($own[$class]));
    }
}
