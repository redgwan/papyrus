<?php

declare(strict_types=1);

namespace Papyrus\Svg;

use Dom\Element;
use Papyrus\Budget;
use Papyrus\Css\DomSelector;
use Papyrus\Css\Selector;
use Papyrus\Css\StyleSheet;
use Papyrus\Css\Tokenizer;
use Papyrus\Diagnostics\Warnings;

/**
 * The style rules that say something about SVG, sorted by what their selectors ask of the last
 * element, so that each element is tried against few of them. Elements of the HTML document are
 * matched by PHP's DOM; those of an SVG file by types, classes, ids and combinators only.
 *
 * @internal
 */
final class SheetRules
{
    /** The properties that SVG reads */
    public const array PROPERTIES = [
        'fill', 'stroke', 'fill-rule', 'clip-rule', 'stroke-width', 'stroke-linecap', 'stroke-linejoin',
        'stroke-miterlimit', 'stroke-dasharray', 'stroke-dashoffset', 'opacity', 'fill-opacity', 'stroke-opacity',
        'color', 'display', 'visibility', 'transform', 'transform-origin', 'font-family', 'font-size', 'font-weight',
        'font-style', 'text-anchor', 'direction', 'dominant-baseline', 'clip-path', 'stop-color', 'stop-opacity',
        'filter', 'mask', 'marker', 'marker-start', 'marker-mid', 'marker-end',
    ];

    private const string COMPOUND = '(?:\*|[A-Za-z_][\w-]*+)?+(?:[.#][A-Za-z_\x80-\xFF-][\w\x80-\xFF-]*+)*+';

    /** Rules and elements tried against one another in one document */
    private int $matches = 0;

    /**
     * @var array<string, list<array{string, list<array{string, string, string|null, list<string>}>|null, int, array<string, string>, array<string, string>}>>
     *      By "#id", ".class", type or "*": selector for the DOM, the same as compounds, specificity,
     *      declarations, important ones
     */
    private array $buckets = [];

    private int $rules = 0;

    public function __construct(private readonly Warnings $warnings, private readonly int $maxMatches)
    {
    }

    /** @param bool $dom Whether the elements to match are those of an HTML document */
    public function add(StyleSheet $sheet, bool $dom): void
    {
        foreach ($sheet->rules as $rule) {
            Budget::check();
            $normal = $important = [];
            foreach ($rule->declarations as $declaration) {
                if (! in_array($declaration->name, self::PROPERTIES, true)) {
                    continue;
                }
                if ($declaration->hasVar) {
                    $this->warnings->add('SVG: var() is not supported in SVG styles');

                    continue;
                }
                $value = Tokenizer::serialize($declaration->value);
                if ($declaration->important) {
                    $important[$declaration->name] = $value;
                } else {
                    $normal[$declaration->name] = $value;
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
                if ($dom) {
                    $query = DomSelector::from($base);
                    if (! DomSelector::supports($base)) {
                        continue;
                    }
                } elseif ($compounds === null) {
                    $this->warnings->add('SVG: only type, class and id selectors are read from <style> in an SVG file');

                    continue;
                } else {
                    $query = '';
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
                $this->buckets[$key][] = [$query, $compounds, $specificity * 100_000 + $this->rules, $normal, $important];
            }
            $this->rules = min($this->rules + 1, 99_999);
        }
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
        if (isset($node->attributes['id'])) {
            $keys[] = '#'.$node->attributes['id'];
        }
        foreach (array_slice(self::classes($node), 0, 32) as $class) {
            $keys[] = ".$class";
        }
        $found = [];
        foreach ($keys as $key) {
            foreach ($this->buckets[$key] ?? [] as $rule) {
                Budget::check();
                if (++$this->matches > $this->maxMatches) {
                    throw new SvgRefused('its style rules match too often (Limits::$maxSelectorMatches)');
                }
                if ($element !== null) {
                    try {
                        $matched = $element->matches($rule[0]);
                    } catch (\DOMException) {
                        $matched = false;
                    }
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

    /** @return list<string> */
    private static function classes(Node $node): array
    {
        return preg_split('~\s++~', $node->attributes['class'] ?? '', -1, PREG_SPLIT_NO_EMPTY) ?: [];
    }

    /**
     * @param  list<array{string, string, string|null, list<string>}>  $compounds
     * @param  list<Node>  $ancestors
     */
    private function matches(array $compounds, Node $node, array $ancestors): bool
    {
        $last = array_pop($compounds);
        if ($last === null || ! self::fits($last, $node)) {
            return false;
        }
        $combinator = $last[0];
        $at = count($ancestors) - 1;
        // The nearest ancestor that fits is taken, which is right but for rare uses of ">".
        while ($compounds !== []) {
            $compound = array_pop($compounds);
            while ($at >= 0 && $combinator === ' ' && ! self::fits($compound, $ancestors[$at])) {
                $at--;
            }
            if ($at < 0 || ! self::fits($compound, $ancestors[$at])) {
                return false;
            }
            $at--;
            $combinator = $compound[0];
        }

        return true;
    }

    /** @param array{string, string, string|null, list<string>} $compound */
    private static function fits(array $compound, Node $node): bool
    {
        [, $type, $id, $classes] = $compound;

        return ($type === '' || $type === '*' || $type === $node->name)
            && ($id === null || ($node->attributes['id'] ?? null) === $id)
            && ($classes === [] || array_diff($classes, self::classes($node)) === []);
    }
}
