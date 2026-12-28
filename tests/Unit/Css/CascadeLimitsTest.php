<?php

declare(strict_types=1);

namespace Papyrus\Tests\Unit\Css;

use Dom\Element;
use Dom\HTMLDocument;
use Papyrus\Css\Cascade;
use Papyrus\Css\DomSelector;
use Papyrus\Css\Parser;
use Papyrus\Css\RuleSet;
use Papyrus\Css\StyleSheet;
use Papyrus\Css\Tokenizer;
use Papyrus\Css\VariableBudget;
use Papyrus\Css\VariableScope;
use Papyrus\Diagnostics\Warnings;
use Papyrus\Limits;
use Papyrus\PapyrusException;
use Papyrus\Style\ComputedStyle;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

#[CoversClass(Cascade::class)]
#[CoversClass(RuleSet::class)]
#[CoversClass(VariableScope::class)]
#[CoversClass(VariableBudget::class)]
#[CoversClass(DomSelector::class)]
final class CascadeLimitsTest extends CascadeTestCase
{
    private function limited(string $body, string $css, Limits $limits): void
    {
        $this->warnings = new Warnings();
        $this->document = HTMLDocument::createFromString("<!DOCTYPE html><html><body>$body</body></html>", LIBXML_NOERROR, 'UTF-8');
        $sheet = new StyleSheet();
        new Parser($this->warnings)->parse($css, $sheet);
        $this->cascade = new Cascade($this->document, new StyleSheet(), $sheet, $this->warnings, 600, 800, $limits);
    }

    /** @return list<ComputedStyle> the styles of all <p> */
    private function paragraphs(): array
    {
        $body = $this->style('body');
        $styles = [];
        foreach ($this->document->querySelectorAll('p') as $p) {
            self::assertInstanceOf(Element::class, $p);
            $styles[] = $this->cascade->style($p, $body);
        }

        return $styles;
    }

    private static function seconds(): float
    {
        $usage = getrusage() ?: [];

        return ($usage['ru_utime.tv_sec'] ?? 0) + ($usage['ru_utime.tv_usec'] ?? 0) / 1e6;
    }

    private static function distinct(int $count): string
    {
        $body = '';
        for ($i = 0; $i < $count; $i++) {
            $body .= "<p style=\"--i: $i; text-indent: {$i}px\">x</p>";
        }

        return $body;
    }

    #[Test]
    public function manyDistinctSiblingsStayFast(): void
    {
        $this->load(self::distinct(20_000));
        // Processor time, which other work on the machine does not change much
        $start = self::seconds();

        self::assertCount(20_000, $this->paragraphs());
        // Copying the cache on every insert took about 7 s here.
        self::assertLessThan(4.0, self::seconds() - $start);
    }

    #[Test]
    public function manyRulesMatchingEveryElementShareOneList(): void
    {
        $css = '';
        for ($i = 0; $i < 200; $i++) {
            $css .= "p:not(.c$i) { orphans: 3 } body p { widows: 4 }";
        }
        $before = memory_get_usage();
        $this->load(str_repeat('<p>x</p>', 5000), $css);

        self::assertLessThan(20_000_000, memory_get_usage() - $before);
        self::assertSame([3, 4], [$this->paragraphs()[0]->orphans, $this->paragraphs()[0]->widows]);
    }

    #[Test]
    public function partlySharedMatchListsStayApart(): void
    {
        $this->load(
            '<p class="a b">1</p><p class="a">2</p><p class="b">3</p><p>4</p>',
            'p { widows: 3 } .a { orphans: 5 } .b { text-indent: 1px }',
        );
        $styles = $this->paragraphs();

        self::assertSame([5, 5, 2, 2], array_column(array_map(get_object_vars(...), $styles), 'orphans'));
        self::assertSame([1.0, 0.0, 1.0, 0.0], array_map(static fn (ComputedStyle $s): float => $s->textIndent->px, $styles));
    }

    #[Test]
    public function tooManyMatchesThrow(): void
    {
        $this->expectException(PapyrusException::class);

        $this->limited(str_repeat('<p>x</p>', 100), 'p { orphans: 3 } body p { orphans: 3 }', new Limits(maxSelectorMatches: 150));
    }

    #[Test]
    public function inheritedVariablesAreNotCopiedPerElement(): void
    {
        $css = ':root {';
        for ($i = 0; $i < 1000; $i++) {
            $css .= "--v$i: {$i}px;";
        }
        $this->load(self::distinct(5000), "$css } p { --x: 1px; margin-left: var(--v7); padding-left: var(--i) }");
        $before = memory_get_usage();
        $styles = $this->paragraphs();

        self::assertLessThan(40_000_000, memory_get_usage() - $before);
        self::assertSame(7.0, $styles[4999]->marginLeft?->px);
        self::assertSame(['--x', '--i'], array_keys($styles[0]->custom));
    }

    #[Test]
    public function copiesOfABigVariableAreShared(): void
    {
        $css = ':root { --a: '.str_repeat('a ', 1000).'} p {';
        for ($i = 0; $i < 16; $i++) {
            $css .= "--b$i: var(--a);";
        }
        $this->load(self::distinct(300), "$css }");
        $before = memory_get_usage();
        $this->paragraphs();

        self::assertLessThan(10_000_000, memory_get_usage() - $before);
    }

    #[Test]
    public function variableExpansionOverTheDocumentIsCapped(): void
    {
        $css = ':root { --a: '.str_repeat('a ', 1000).'} p {';
        for ($i = 0; $i < 16; $i++) {
            $css .= "--b$i: var(--a) x;";
        }
        $this->load(self::distinct(300), "$css }");
        $this->expectException(PapyrusException::class);

        $this->paragraphs();
    }

    #[Test]
    public function changesDeepInTheTreeStayVisible(): void
    {
        $css = 'div { --a: 1px } section { --a: initial; --b: 2px }';
        for ($i = 0; $i < 40; $i++) {
            $css .= "body { --v$i: 3px }";
        }
        $this->load('<div><section><p>x</p></section></div>', "$css p { text-indent: var(--a, var(--b)); margin-left: var(--v30) }");
        $style = $this->style('p');

        self::assertSame([2.0, 3.0], [$style->textIndent->px, $style->marginLeft?->px]);
    }

    #[Test]
    public function revertLayerIsRefusedRatherThanUnset(): void
    {
        $this->load('<p>x</p>', '@layer a { p { text-indent: 5px } } p { text-indent: 6px; text-indent: revert-layer; --x: revert-layer }');

        self::assertSame(6.0, $this->style('p')->textIndent->px);
        self::assertSame(
            ['Ignored unsupported value "revert-layer" for "text-indent"', 'Ignored unsupported value "revert-layer" for "--x"'],
            $this->warnings->all(),
        );
    }

    #[Test]
    public function overflowWrapAndWordBreakInheritApart(): void
    {
        $this->load('<div><p><b>x</b></p></div>', 'div { overflow-wrap: anywhere } p { word-break: normal } b { overflow-wrap: normal }');

        self::assertTrue($this->style('p')->breakWords);
        self::assertFalse($this->style('b')->breakWords);
    }

    #[Test]
    public function hugeSizesStayFinite(): void
    {
        $this->load(str_repeat('<div>', 40).'<p>x</p>', 'div { font-size: 99999999999%; line-height: 500 } p { margin-left: 1em }');
        $style = $this->style('p');

        self::assertSame(1e6, $style->fontSize);
        self::assertSame(1e6, $style->lineHeight);
        self::assertTrue(is_finite($style->marginLeft->px ?? 0.0));
    }

    /** @return iterable<array{string, bool}> */
    public static function nthOf(): iterable
    {
        foreach (['.a', 'li', '#i', '[data-k="x y"]', ':first-child', ':not(.a)', '*'] as $simple) {
            yield $simple => [$simple, true];
        }
        foreach (['li.a', '.a.b', '.a, ul', 'ul > .a', 'div .a', '.b + .a', ':not(.a.b)', 'li:not(.a)', ':is(.a)', ':not(:not(.a))', '[a][b]'] as $complex) {
            yield $complex => [$complex, false];
        }
    }

    #[Test]
    #[DataProvider('nthOf')]
    public function onlySimpleNthChildListsAreAccepted(string $of, bool $supported): void
    {
        self::assertSame($supported, DomSelector::supports(Tokenizer::tokenize("p:is(:nth-child(2n + 1 of $of)) a")));
    }

    #[Test]
    public function anUnreliableNthChildDropsTheSelectorWithAWarning(): void
    {
        $this->load('<p class="a">x</p>', 'p:nth-child(1 of p.a) { orphans: 7 }');

        self::assertSame(2, $this->style('p')->orphans);
        self::assertSame(['Ignored unsupported selector "p:nth-child(1 of p.a)"'], $this->warnings->all());
    }

    #[Test]
    public function tablesWarnOnlyWhenUsed(): void
    {
        $agent = (string) file_get_contents(__DIR__.'/../../../resources/ua.css');
        $this->load('<p>x</p>', '', $agent);
        $this->style('p');
        self::assertSame([], $this->warnings->all());

        $this->load('<table><tbody><tr><td>x</td></tr></tbody></table><p>y</p>', 'p { display: table-cell }', $agent);
        $this->style('td');
        $this->style('p');
        self::assertSame(['Tables are laid out as blocks for now'], $this->warnings->all());
    }
}
