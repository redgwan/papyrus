<?php

declare(strict_types=1);

namespace Papyrus\Paged;

use Papyrus\Css\Compiler;
use Papyrus\Css\Declaration;
use Papyrus\Css\RuleSet;
use Papyrus\Css\StyleBuilder;
use Papyrus\Css\VariableBudget;
use Papyrus\Css\Variables;
use Papyrus\Css\Token;
use Papyrus\Diagnostics\Warnings;
use Papyrus\Limits;
use Papyrus\Style\ComputedStyle;

/** Computes styles for the page context and margin boxes, which have no element. */
final class Styler
{
    private readonly Compiler $compiler;

    private readonly StyleBuilder $builder;

    public function __construct(float $rootFontSize, float $width, float $height, Warnings $warnings, Limits $limits)
    {
        $this->compiler = new Compiler($warnings);
        $this->builder = new StyleBuilder($this->compiler, $warnings, $width, $height, new VariableBudget($limits->maxVariableCost));
        // Building a root once teaches the builder what "rem" means.
        $size = new Declaration('font-size', [new Token('dimension', $rootFontSize.'px', 'px', $rootFontSize)], false);
        $this->build([$size], new ComputedStyle(), true);
    }

    /** @param list<Declaration> $declarations weakest first */
    public function compute(array $declarations, ComputedStyle $parent): ComputedStyle
    {
        return $this->build($declarations, $parent, false);
    }

    public function variables(ComputedStyle $style): Variables
    {
        return $this->builder->variables($style);
    }

    /** @param list<Declaration> $declarations */
    private function build(array $declarations, ComputedStyle $parent, bool $root): ComputedStyle
    {
        $rule = $this->compiler->rule($declarations, RuleSet::AUTHOR);

        return $this->builder->build(array_replace($rule->normal, $rule->important), [], $root ? null : $parent, $root);
    }
}
