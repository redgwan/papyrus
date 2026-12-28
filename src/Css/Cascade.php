<?php

declare(strict_types=1);

namespace Papyrus\Css;

use Dom\Element;
use Dom\HTMLDocument;
use Papyrus\Diagnostics\Warnings;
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

    /**
     * Elements with the same declarations under the same parent style share one result.
     *
     * @var \WeakMap<ComputedStyle, array<string, ComputedStyle>>
     */
    private \WeakMap $cache;

    /** @var array<string, CompiledRule> style="" attributes by their text */
    private array $inline = [];

    public function __construct(
        private readonly HTMLDocument $document,
        StyleSheet $userAgent,
        StyleSheet $author,
        private readonly Warnings $warnings,
        float $viewportWidth,
        float $viewportHeight,
    ) {
        $this->compiler = new Compiler($warnings);
        $this->builder = new StyleBuilder($this->compiler, $warnings, $viewportWidth, $viewportHeight);
        $this->parser = new Parser($warnings);
        $this->ruleSet = new RuleSet($document, $this->compiler, $warnings);
        $this->ruleSet->add($userAgent, RuleSet::USER_AGENT);
        $this->ruleSet->add($author, RuleSet::AUTHOR);
        $this->cache = new \WeakMap();
    }

    public function style(Element $element, ?ComputedStyle $parent): ComputedStyle
    {
        $root = $element === $this->document->documentElement;
        $attribute = $element->getAttribute('style') ?? '';
        $key = ($root ? '^' : '').$this->ruleSet->signature($element, '').'|'.$attribute;
        if ($parent !== null && isset($this->cache[$parent][$key])) {
            return $this->cache[$parent][$key];
        }

        $inline = null;
        if ($attribute !== '') {
            $inline = $this->inline[$attribute] ??= $this->compiler->rule($this->parser->parseInline($attribute), RuleSet::AUTHOR);
        }
        [$winners, $userAgent] = $this->winners($this->ruleSet->rules($element, ''), $inline);
        $style = $this->builder->build($winners, $userAgent, $parent, $root);
        if ($parent !== null) {
            $entries = $this->cache[$parent] ?? [];
            $entries[$key] = $style;
            $this->cache[$parent] = $entries;
        }

        return $style;
    }

    /**
     * @param  string  $which  before or after
     * @return array{style: ComputedStyle, content: string}|null null when no box is generated
     */
    public function pseudo(Element $element, string $which, ComputedStyle $parent): ?array
    {
        [$winners, $userAgent] = $this->winners($this->ruleSet->rules($element, $which), null);
        if (! isset($winners['content'])) {
            return null;
        }
        $style = $this->builder->build($winners, $userAgent, $parent, false);
        $variables = new Variables([], $style->custom, $this->warnings);
        $context = new PropertyContext(new ValueContext(), $this->warnings);
        [$keyword, $parts] = $this->builder->resolve('content', $winners, $userAgent, $variables, $context);
        if ($keyword !== 'value' || $parts === null || $style->display === 'none') {
            return null;
        }
        $content = '';
        foreach ($parts as [$type, $text]) {
            $content .= $type === 'attr' ? ($element->getAttribute($text) ?? '') : $text;
        }

        return ['style' => $style, 'content' => $content];
    }

    /**
     * For page margin boxes, which have no element.
     *
     * @param  list<Declaration>  $declarations
     */
    public function compute(array $declarations, ComputedStyle $parent): ComputedStyle
    {
        $rule = $this->compiler->rule($declarations, RuleSet::AUTHOR);

        return $this->builder->build(array_replace($rule->normal, $rule->important), [], $parent, false);
    }

    /**
     * Merges declarations from weakest to strongest.
     *
     * @param  list<array{CompiledRule, int}>  $rules  with their specificity
     * @return array{array<string, Entry>, array<string, Entry>} all winners, and user-agent winners
     */
    private function winners(array $rules, ?CompiledRule $inline): array
    {
        $normal = [];
        $important = [];
        foreach ($rules as [$rule, $specificity]) {
            if ($rule->normal !== []) {
                $normal[$rule->normalKey | ($specificity << 20)] = $rule;
            }
            if ($rule->important !== []) {
                $important[$rule->importantKey | ($specificity << 20)] = $rule;
            }
        }
        ksort($normal);
        ksort($important);

        $winners = [];
        $userAgent = [];
        foreach ($normal as $rule) {
            $winners = array_replace($winners, $rule->normal);
            if ($rule->origin === RuleSet::USER_AGENT) {
                $userAgent = array_replace($userAgent, $rule->normal);
            }
        }
        if ($inline !== null) {
            $winners = array_replace($winners, $inline->normal);
        }
        // Important author declarations, then the style attribute's, then the user agent's.
        $late = $inline === null ? [] : $inline->important;
        foreach ($important as $rule) {
            if ($rule->origin === RuleSet::USER_AGENT) {
                $winners = array_replace($winners, $late);
                $late = [];
                $userAgent = array_replace($userAgent, $rule->important);
            }
            $winners = array_replace($winners, $rule->important);
        }

        return [array_replace($winners, $late), $userAgent];
    }
}
