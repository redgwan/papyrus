<?php

declare(strict_types=1);

namespace Papyrus\Tests\Unit\Css;

use Papyrus\Css\Cascade;
use Papyrus\Css\Compiler;
use Papyrus\Css\RuleSet;
use Papyrus\Style\Color;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

#[CoversClass(Cascade::class)]
#[CoversClass(RuleSet::class)]
#[CoversClass(Compiler::class)]
final class CascadeTest extends CascadeTestCase
{
    /** @return iterable<string, array{string, string, float}> CSS, user-agent CSS, expected text indent */
    public static function order(): iterable
    {
        yield 'later wins' => ['p { text-indent: 1px } p { text-indent: 2px }', '', 2];
        yield 'specificity' => ['p.a { text-indent: 1px } p { text-indent: 2px }', '', 1];
        yield 'id' => ['#i { text-indent: 1px } p.a.a.a { text-indent: 2px }', '', 1];
        yield 'best of list' => ['div, #i { text-indent: 1px } p.a { text-indent: 2px }', '', 1];
        yield 'where is zero' => [':where(#i) { text-indent: 1px } p { text-indent: 2px }', '', 2];
        yield 'author over ua' => ['p { text-indent: 1px }', '#i { text-indent: 2px }', 1];
        yield 'important' => ['p { text-indent: 1px !important } #i { text-indent: 2px }', '', 1];
        yield 'ua important wins' => ['#i { text-indent: 1px !important }', 'p { text-indent: 2px !important }', 2];
        yield 'inline' => ['#i.a { text-indent: 1px }', '', 9];
        yield 'important beats inline' => ['p { text-indent: 1px !important }', '', 1];
        yield 'unlayered wins' => ['p { text-indent: 1px } @layer x { #i { text-indent: 2px } }', '', 1];
        yield 'later layer' => ['@layer a, b; @layer b { p { text-indent: 1px } } @layer a { #i { text-indent: 2px } }', '', 1];
        yield 'important reverses layers' => ['@layer a { p { text-indent: 1px !important } } @layer b { p { text-indent: 2px !important } } p { text-indent: 3px !important }', '', 1];
        yield 'own rules beat sublayers' => ['@layer a { p { text-indent: 1px } @layer s { #i { text-indent: 2px } } }', '', 1];
        yield 'sublayer stays below later layer' => ['@layer a { @layer s {} } @layer b { p { text-indent: 1px } } @layer a.s { #i { text-indent: 2px } }', '', 1];
        yield 'nesting' => ['div { & p { text-indent: 1px } } p { text-indent: 2px }', '', 1];
        yield 'invalid value falls back' => ['p { text-indent: 1px; text-indent: nope }', '', 1];
        yield 'declarations after a nested rule' => ['p { text-indent: 1px; body & { text-indent: 2px } text-indent: 3px }', '', 2];
        yield 'anonymous layers' => ['@layer { #i { text-indent: 2px } } @layer { p { text-indent: 1px } }', '', 1];
        yield 'invalid shorthand falls back' => ['p { margin: 1px; text-indent: 1px } #i { margin: 2px bad; text-indent: 2 }', '', 1];
    }

    #[Test]
    #[DataProvider('order')]
    public function itOrdersDeclarations(string $css, string $agent, float $expected): void
    {
        $inline = $css === '#i.a { text-indent: 1px }' || str_starts_with($css, 'p { text-indent: 1px !important }') && ! str_contains($css, '#i');
        $this->load('<div><p id="i" class="a"'.($inline ? ' style="text-indent: 9px"' : '').'>x</p></div>', $css, $agent);

        self::assertSame($expected, $this->style('p')->textIndent->px);
    }

    #[Test]
    public function inlineImportantBeatsAuthorImportant(): void
    {
        $this->load('<p style="text-indent: 9px !important">x</p>', 'p { text-indent: 1px !important }');

        self::assertSame(9.0, $this->style('p')->textIndent->px);
    }

    #[Test]
    public function anInvalidSelectorDropsTheWholeRule(): void
    {
        $this->load('<p>x</p>', 'p, !! { text-indent: 1px } p::bogus, p { text-indent: 2px }');

        self::assertSame(0.0, $this->style('p')->textIndent->px);
        self::assertCount(2, $this->warnings->all());
        self::assertStringContainsString('selector', $this->warnings->all()[0]);
    }

    #[Test]
    public function aSelectorPhpCannotMatchIsSkippedOnItsOwn(): void
    {
        $this->load('<p>x</p>', 'p:lang(en), p { text-indent: 1px } li::marker, p { orphans: 5 }');
        $style = $this->style('p');

        self::assertSame(1.0, $style->textIndent->px);
        self::assertSame(5, $style->orphans);
        self::assertSame(
            ['Ignored unsupported selector "p:lang(en)"', 'Ignored unsupported pseudo-element "::marker"'],
            $this->warnings->all(),
        );
    }

    #[Test]
    public function screenOnlySelectorsAreSilentAndNeverMatch(): void
    {
        $this->load(
            '<p><a href="#">x</a></p>',
            'a:visited, a:focus-visible, ::selection, a { text-indent: 1px } p a:not(:visited) { orphans: 5 }
             a:visited { orphans: 9 } :focus-within a { widows: 9 } p, a:visited { & a { widows: 4 } }',
        );
        $style = $this->style('a');

        self::assertSame([1.0, 5, 4], [$style->textIndent->px, $style->orphans, $style->widows]);
        self::assertSame([], $this->warnings->all());
    }

    /** @return iterable<array{string}> selectors PHP gets wrong unless rewritten */
    public static function leadingFunctionalSelectors(): iterable
    {
        foreach ([':is(div) b', ':where(.x, ul) b', 'html :is(div) b', ':is(div).x b', ':is(:is(section) div) b', ':has(> p) b',
            ':is(section p) b', 'body > :is(div) p > b'] as $selector) {
            yield $selector => [$selector];
        }
    }

    #[Test]
    #[DataProvider('leadingFunctionalSelectors')]
    public function functionalPseudoClassesReachDescendants(string $selector): void
    {
        $this->load('<div class="x"><section><div><p><b>x</b></p></div></section></div>', "$selector { orphans: 7 }");

        self::assertSame(7, $this->style('b')->orphans);
    }

    #[Test]
    public function nestedRulesReachDescendants(): void
    {
        $this->load('<div><section><p>x</p></section></div>', 'div { p { orphans: 7 } }');

        self::assertSame(7, $this->style('p')->orphans);
    }

    #[Test]
    public function keywordsResolve(): void
    {
        $this->load(
            '<div><p>x</p></div>',
            'div { color: red; margin-left: 5px; text-indent: 4px }
             p { margin-left: inherit; color: initial; text-indent: unset; padding-left: revert; font-weight: revert }',
            'p { padding-left: 7px; font-weight: bold }',
        );
        $style = $this->style('p');

        self::assertSame(5.0, $style->marginLeft?->px);
        self::assertEquals(new Color(0, 0, 0), $style->color);
        self::assertSame(4.0, $style->textIndent->px);
        self::assertSame(7.0, $style->paddingLeft->px);
        self::assertSame(700, $style->fontWeight);
    }

    #[Test]
    public function allResetsEveryProperty(): void
    {
        $this->load('<div><p>x</p></div>', 'div { color: red } p { color: blue; padding: 2px; --a: 1; all: unset }');
        $style = $this->style('p');

        self::assertEquals(new Color(1, 0, 0), $style->color);
        self::assertSame(0.0, $style->paddingTop->px);
        self::assertSame('inline', $style->display);
        self::assertArrayHasKey('--a', $style->custom);
    }

    #[Test]
    public function customPropertiesInheritAndFallBack(): void
    {
        $this->load(
            '<div><p>x</p></div>',
            'div { --a: 3px; --pair: var(--a) var(--missing, 7px) }
             p { padding: var(--pair); text-indent: var(--nope, var(--a)); margin-top: var(--nope, ) }',
        );
        $style = $this->style('p');

        self::assertSame(3.0, $style->paddingTop->px);
        self::assertSame(7.0, $style->paddingRight->px);
        self::assertSame(3.0, $style->textIndent->px);
    }

    #[Test]
    public function invalidAtComputedValueTimeActsAsUnset(): void
    {
        $this->load(
            '<div><p>x</p></div>',
            'div { color: red } p { color: blue; color: var(--nope); margin: 4px; margin: var(--bad); --bad: oops }',
        );
        $style = $this->style('p');

        self::assertEquals(new Color(1, 0, 0), $style->color);
        self::assertSame(0.0, $style->marginTop?->px);
        self::assertNotEmpty($this->warnings->all());
    }

    #[Test]
    public function cyclesAreInvalid(): void
    {
        $this->load(
            '<p>x</p>',
            'p { --a: var(--b, 1px); --b: var(--a, 2px); --self: var(--self); --c: var(--a, 5px); text-indent: var(--c) }',
        );
        $style = $this->style('p');

        self::assertSame(['--c'], array_keys($style->custom));
        self::assertSame(5.0, $style->textIndent->px);
    }

    #[Test]
    public function billionLaughsFailsSafely(): void
    {
        $css = '--a0: x x x x x x x x x x;';
        for ($i = 1; $i <= 30; $i++) {
            $css .= "--a$i: ".str_repeat('var(--a'.($i - 1).') ', 10).';';
        }
        $this->load('<p>x</p>', "p { $css color: var(--a30) }");
        $before = memory_get_usage();
        $style = $this->style('p');

        self::assertArrayNotHasKey('--a30', $style->custom);
        self::assertLessThan(20_000_000, memory_get_usage() - $before);
        self::assertNotEmpty($this->warnings->all());
    }

    #[Test]
    public function aLongVarChainFailsSafely(): void
    {
        $css = '';
        for ($i = 0; $i < 5000; $i++) {
            $css .= "--a$i: var(--a".($i + 1).');';
        }
        $this->load('<p>x</p>', "p { $css text-indent: var(--a0, 1px) }");

        self::assertSame(1.0, $this->style('p')->textIndent->px);
    }

    #[Test]
    public function deeplyNestedFallbacksFailSafely(): void
    {
        $value = str_repeat('var(--no, ', 20_000).'1px'.str_repeat(')', 20_000);
        $this->load('<p>x</p>', "p { text-indent: $value }");

        self::assertSame(0.0, $this->style('p')->textIndent->px);
        self::assertNotEmpty($this->warnings->all());
    }

    #[Test]
    public function warningsAreReportedOnce(): void
    {
        $this->load(
            '<p>x</p><p>y</p>',
            'p { word-spacing: 1px; cursor: pointer; transition: all 1s; -webkit-box-shadow: none; scroll-margin: 1px; width: soon }
             div { word-spacing: 2px; width: soon }',
        );
        $this->style('p');

        self::assertSame(
            ['Ignored unsupported CSS property "word-spacing"', 'Ignored invalid value for "width": soon'],
            $this->warnings->all(),
        );
    }

    #[Test]
    public function longInvalidValuesAreTruncated(): void
    {
        $this->load('<p>x</p>', 'p { width: '.str_repeat('z', 500).' }');

        self::assertLessThan(120, strlen($this->warnings->all()[0]));
    }

    #[Test]
    public function identicalElementsShareOneStyle(): void
    {
        $this->load('<ul><li>1</li><li>2</li><li style="color: red">3</li><li class="a">4</li></ul>', 'li { color: blue } .a { color: red }');
        $ul = $this->style('ul');
        $styles = [];
        foreach ($this->document->querySelectorAll('li') as $li) {
            self::assertInstanceOf(\Dom\Element::class, $li);
            $styles[] = $this->cascade->style($li, $ul);
        }

        self::assertSame($styles[0], $styles[1]);
        self::assertNotSame($styles[0], $styles[2]);
        self::assertNotSame($styles[0], $styles[3]);
    }

    #[Test]
    public function computeAppliesDeclarationsToAMarginBox(): void
    {
        $this->load('<p>x</p>', '@page { @top-center { content: "x"; font-size: 2em; text-align: center } }');
        $parent = $this->style('p');
        $declarations = new \Papyrus\Css\Parser($this->warnings)->parseInline('content: "x"; font-size: 2em; text-align: center; color: red !important; color: blue');
        $style = $this->cascade->compute($declarations, $parent);

        self::assertSame(32.0, $style->fontSize);
        self::assertSame('center', $style->textAlign);
        self::assertEquals(new Color(1, 0, 0), $style->color);
        self::assertSame([], $this->warnings->all());
    }

    #[Test]
    public function theBundledUserAgentSheetIsClean(): void
    {
        $this->load(
            '<h1>a</h1><ul><li>b<ul><li>c</li></ul></li></ul><pre>d</pre><a href="#">e</a><sub>f</sub><hr><mark>g</mark>',
            '',
            (string) file_get_contents(__DIR__.'/../../../resources/ua.css'),
        );
        foreach ($this->document->querySelectorAll('*') as $element) {
            self::assertInstanceOf(\Dom\Element::class, $element);
            $this->style($element->localName);
        }

        self::assertSame([], $this->warnings->all());
        self::assertSame(32.0, $this->style('h1')->fontSize);
        self::assertSame('none', $this->style('head')->display);
        self::assertSame('circle', $this->style('ul ul')->listStyleType);
        self::assertSame(0.0, $this->style('ul ul')->marginTop?->px);
        self::assertSame(16.0, $this->style('ul')->marginTop?->px);
    }
}
