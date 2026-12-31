<?php

declare(strict_types=1);

namespace Papyrus\Css;

use Dom\Element;
use Dom\HTMLDocument;
use Papyrus\Budget;
use Papyrus\Diagnostics\Warnings;
use Papyrus\Limits;
use Papyrus\Style\ComputedStyle;

/**
 * Applies the user-agent and author stylesheets to a document, following CSS Cascade 5.
 * The document must not change once this is built.
 *
 * @phpstan-import-type Entry from CompiledRule
 */
final class Cascade
{
    private readonly RuleSet $ruleSet;

    private readonly Compiler $compiler;

    private readonly StyleBuilder $builder;

    private readonly Parser $parser;

    /** Bytes of ::before and ::after text so far */
    private int $generated = 0;

    /** Bounds the memory held by the two caches of compiled input. */
    private const int MAX_MERGED = 100_000;

    private const int MAX_INLINE = 1000;

    /**
     * Elements with the same declarations under the same parent style share one result.
     * An object per parent, so that adding to it copies nothing.
     *
     * @var \WeakMap<ComputedStyle, \ArrayObject<string, ComputedStyle>>
     */
    private \WeakMap $cache;

    /** @var array<string, CompiledRule> style="" attributes and hints by their text */
    private array $inline = [];

    /**
     * The stylesheet rules of a match set already in cascade order.
     *
     * @var array<string, array{array<string, Entry>, array<string, Entry>, array<string, Entry>, array<string, Entry>, array<string, Entry>}>
     */
    private array $merged = [];

    private int $mergedSize = 0;

    public function __construct(
        private readonly HTMLDocument $document,
        StyleSheet $userAgent,
        StyleSheet $author,
        private readonly Warnings $warnings,
        float $viewportWidth,
        float $viewportHeight,
        private readonly Limits $limits = new Limits(),
    ) {
        $this->compiler = new Compiler($warnings);
        $this->builder = new StyleBuilder($this->compiler, $warnings, $viewportWidth, $viewportHeight, new VariableBudget($limits->maxVariableCost));
        $this->parser = new Parser($warnings);
        $this->ruleSet = new RuleSet($document, $this->compiler, $warnings, $limits);
        $this->ruleSet->add($userAgent, RuleSet::USER_AGENT);
        $this->ruleSet->add($author, RuleSet::AUTHOR);
        $this->cache = new \WeakMap();
        $this->letters = new \WeakMap();
    }

    /**
     * @param  string  $hints  declarations from presentational attributes: they count as author
     *                         rules of zero specificity that come before all others
     */
    public function style(Element $element, ?ComputedStyle $parent, string $hints = ''): ComputedStyle
    {
        Budget::check();
        $root = $element === $this->document->documentElement;
        $attribute = $element->getAttribute('style') ?? '';
        $signature = $this->ruleSet->signature($element, '');
        // "display: table" on another element is no such table.
        $isTable = $element->localName === 'table';
        $key = ($root ? '^' : '').($isTable ? 't' : '').$signature.'|'.strlen($hints).':'.$hints.$attribute;
        $siblings = null;
        if ($parent !== null) {
            $siblings = $this->cache[$parent] ??= new \ArrayObject();
            if (isset($siblings[$key])) {
                return $siblings[$key];
            }
        }

        [$winners, $userAgent] = $this->winners(
            $signature,
            '',
            $attribute === '' ? null : $this->declarations($attribute),
            $hints === '' ? null : $this->declarations($hints),
        );
        if ($element->localName === 'body' && $element->parentElement === $this->document->documentElement && ! $parent?->placement?->isContext) {
            // The body's goes to the page, and the body starts no context (CSS Overflow 3, 3.3).
            unset($winners['overflow-x'], $winners['overflow-y']);
        }
        $style = $this->builder->build($winners, $userAgent, $parent, $root, $isTable);
        if ($siblings !== null) {
            $siblings[$key] = $style;
        }

        return $style;
    }

    /** The compiled form of the text of a style attribute. */
    private function declarations(string $text): CompiledRule
    {
        $rule = $this->inline[$text] ?? null;
        if ($rule === null) {
            if (count($this->inline) >= self::MAX_INLINE) {
                $this->inline = [];
            }
            $rule = $this->inline[$text] = $this->compiler->rule($this->parser->parseInline($text), RuleSet::AUTHOR);
        }

        return $rule;
    }

    /** Properties that apply to ::first-letter (CSS Pseudo-Elements 4, 2.3); prefixes end in "-" */
    private const string FIRST_LETTER = '/^(?:--|float$|initial-letter$|color$|opacity$|font-|line-height$|letter-spacing$|text-transform$|text-decoration-|vertical-align$|margin-|padding-|border-(?!collapse$|spacing$)|background-|box-shadow$|-x-lang$)/';

    /**
     * Like $cache, for ::first-letter; false stands for no style.
     *
     * @var \WeakMap<ComputedStyle, \ArrayObject<int, ComputedStyle|false>>
     */
    private \WeakMap $letters;

    public function hasFirstLetter(Element $element): bool
    {
        return $this->ruleSet->hasUniversal('first-letter') || $this->ruleSet->signature($element, 'first-letter') !== 0;
    }

    /** The style of the first letter in text of this style; null when nothing is declared for it. */
    public function firstLetter(Element $element, ComputedStyle $parent): ?ComputedStyle
    {
        $signature = $this->ruleSet->signature($element, 'first-letter');
        $known = $this->letters[$parent] ??= new \ArrayObject();
        if (isset($known[$signature])) {
            return $known[$signature] ?: null;
        }
        [$winners, $userAgent] = $this->winners($signature, 'first-letter', null, null);
        foreach (array_keys($winners) as $name) {
            if (preg_match(self::FIRST_LETTER, $name) !== 1) {
                $this->warnings->add("\"$name\" does not apply to ::first-letter");
                unset($winners[$name], $userAgent[$name]);
            }
        }

        $style = $winners === [] ? null : $this->builder->build($winners, $userAgent, $parent, false);
        $known[$signature] = $style ?? false;

        return $style;
    }

    /**
     * @param  string  $which  before or after
     * @param  GeneratedContext|null  $generated  Without one, functions other than attr() give no text
     * @return array{style: ComputedStyle, content: string|list<string|object>}|null null when no box is
     *                                generated; the content is a list when parts of it are not known yet
     */
    public function pseudo(Element $element, string $which, ComputedStyle $parent, ?GeneratedContext $generated = null): ?array
    {
        $signature = $this->ruleSet->signature($element, $which);
        if ($signature === 0 && ! $this->ruleSet->hasUniversal($which)) {
            return null;
        }
        [$winners, $userAgent] = $this->winners($signature, $which, null, null);
        if (! isset($winners['content'])) {
            return null;
        }
        $style = $this->builder->build($winners, $userAgent, $parent, false);
        $context = new PropertyContext(new ValueContext(), $this->warnings);
        [$keyword, $parts] = $this->builder->resolve('content', $winners, $userAgent, $this->builder->variables($style), $context);
        if ($keyword !== 'value' || $parts === null || $style->display === 'none') {
            return null;
        }
        $generated?->begin($style);
        $content = [];
        $text = '';
        $used = 0;
        $room = $this->limits->maxGeneratedContent - $this->generated;
        foreach ($parts as $part) {
            Budget::check();
            $piece = match ($part[0]) {
                'string' => $part[1],
                'attr' => $element->getAttribute($part[1]) ?? '',
                default => $generated?->generate($part, $element) ?? '',
            };
            // Text that is not known yet is charged a few bytes, which bounds how many there are.
            $size = is_string($piece) ? strlen($piece) : 8;
            if ($used + $size > $room) {
                $text .= is_string($piece) ? mb_strcut($piece, 0, max(0, $room - $used), 'UTF-8') : '';
                $used = max($used, $room);
                $this->warnings->add('Cut ::before and ::after text that is too long (Limits::$maxGeneratedContent)');
                break;
            }
            $used += $size;
            if (is_string($piece)) {
                $text .= $piece;

                continue;
            }
            array_push($content, ...($text === '' ? [$piece] : [$text, $piece]));
            $text = '';
        }
        $this->generated += $used;
        if ($content !== [] && $text !== '') {
            $content[] = $text;
        }

        return ['style' => $style, 'content' => $content === [] ? $text : $content];
    }

    /**
     * For page margin boxes, which have no element.
     *
     * @param  list<Declaration>  $declarations
     */
    public function compute(array $declarations, ComputedStyle $parent): ComputedStyle
    {
        $rule = $this->compiler->rule($declarations, RuleSet::AUTHOR);

        return $this->builder->build(self::over($rule->normal, $rule->important), [], $parent, false);
    }

    /**
     * Cascade order: normal user agent, hints, normal author, style attribute, important author,
     * important style attribute, important user agent.
     *
     * @return array{array<string, Entry>, array<string, Entry>} all winners, and user-agent winners
     */
    private function winners(int $signature, string $pseudo, ?CompiledRule $inline, ?CompiledRule $hints): array
    {
        [$normal, $important, $agentNormal, $agentImportant, $authorNormal] = $this->merged["$pseudo$signature"] ?? $this->merge($signature, $pseudo);
        if ($hints !== null) {
            $normal = self::over(self::over($normal, $hints->normal), $authorNormal);
        }

        return [
            self::over(self::over(self::over(self::over($normal, $inline->normal ?? []), $important), $inline->important ?? []), $agentImportant),
            self::over($agentNormal, $agentImportant),
        ];
    }

    /**
     * The declarations of $over put on those of $under. Sided properties move to the end, as
     * array_replace() alone would leave each where its name first stood.
     *
     * @param  array<string, Entry>  $under
     * @param  array<string, Entry>  $over
     * @return array<string, Entry>
     */
    private static function over(array $under, array $over): array
    {
        $moved = array_intersect_key($over, Properties::SIDED);

        return array_replace($moved === [] ? $under : array_diff_key($under, $moved), $over);
    }

    /**
     * Merges the stylesheet declarations of one match set, from weakest to strongest.
     *
     * @return array{array<string, Entry>, array<string, Entry>, array<string, Entry>, array<string, Entry>, array<string, Entry>}
     *             normal, important author, normal user agent, important user agent, normal author
     */
    private function merge(int $signature, string $pseudo): array
    {
        $normal = [];
        $important = [];
        foreach ($this->ruleSet->rules($signature, $pseudo) as [$rule, $specificity]) {
            if ($rule->normal !== []) {
                $normal[$rule->normalKey | ($specificity << 20)] = $rule;
            }
            if ($rule->important !== []) {
                $important[$rule->importantKey | ($specificity << 20)] = $rule;
            }
        }
        ksort($normal);
        ksort($important);

        $result = [[], [], [], [], []];
        foreach ($normal as $rule) {
            $result[0] = self::over($result[0], $rule->normal);
            $at = $rule->origin === RuleSet::USER_AGENT ? 2 : 4;
            $result[$at] = self::over($result[$at], $rule->normal);
        }
        foreach ($important as $rule) {
            $at = $rule->origin === RuleSet::USER_AGENT ? 3 : 1;
            $result[$at] = self::over($result[$at], $rule->important);
        }

        $size = 1 + count($result[0]) + count($result[1]) + count($result[2]) + count($result[3]) + count($result[4]);
        if ($this->mergedSize + $size > self::MAX_MERGED) {
            $this->merged = [];
            $this->mergedSize = 0;
        }
        $this->mergedSize += $size;

        return $this->merged["$pseudo$signature"] = $result;
    }
}
