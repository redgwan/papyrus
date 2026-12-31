<?php

declare(strict_types=1);

namespace Papyrus\Tests\Unit\Css;

use Papyrus\Css\Declaration;
use Papyrus\Css\MediaContext;
use Papyrus\Css\Parser;
use Papyrus\Css\PageRule;
use Papyrus\Css\Selector;
use Papyrus\Css\StyleRule;
use Papyrus\Css\StyleSheet;
use Papyrus\Css\Tokenizer;
use Papyrus\Diagnostics\Warnings;
use Papyrus\Limits;
use Papyrus\PapyrusException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ParserTest extends TestCase
{
    private Warnings $warnings;

    protected function setUp(): void
    {
        $this->warnings = new Warnings();
    }

    public function testDeclarations(): void
    {
        $declarations = $this->inline('COLOR: Red ! Important; margin:0 auto!/**/important;--X: { a: b; c: d }; width: var(--X)');

        self::assertSame(
            ['color: Red !', 'margin: 0 auto !', '--X: { a: b; c: d }', 'width: var(--X)'],
            self::text($declarations),
        );
        self::assertTrue($declarations[3]->hasVar);
        self::assertSame([], $this->warnings->all());
    }

    public function testEmptyCustomPropertyIsKept(): void
    {
        self::assertSame(['--a: '], self::text($this->inline('--a:;')));
    }

    /** @return iterable<string, array{string}> */
    public static function malformed(): iterable
    {
        yield 'no colon' => ['color red'];
        yield 'no name' => [': red'];
        yield 'bad name' => ['*zoom: 1'];
        yield 'no value' => ['color:'];
        yield 'only important' => ['color: !important'];
        yield 'bad url' => ['a: url(x y)'];
        yield 'stray closer' => ['a: b)'];
        yield 'stray brace' => ['a: b}'];
        yield 'nested rule in style attribute' => ['a { b: c }'];
    }

    #[DataProvider('malformed')]
    public function testMalformedDeclarationDoesNotLoseTheNextOne(string $bad): void
    {
        $separator = str_contains($bad, '{') ? '' : ';';

        self::assertSame(['top: 0'], self::text($this->inline($bad.$separator.' top: 0')));
        self::assertNotSame([], $this->warnings->all());
    }

    public function testBadStringDropsOnlyItsDeclaration(): void
    {
        self::assertSame(['a: 1', 'b: 2'], self::text($this->inline("a: 1; content: 'x\n; b: 2")));
    }

    public function testMissingSemicolon(): void
    {
        $sheet = $this->parse('a { x: 1; color: red margin: 0; y: 2 }');
        self::assertSame(['x: 1', 'color: red margin: 0', 'y: 2'], self::text($sheet->rules[0]->declarations));

        // Per Syntax 3 the run up to the block is one bad rule; what follows survives.
        $sheet = $this->parse('a { color: red .b { x: 1 } top: 0 }');
        self::assertSame([['a', ['top: 0']]], self::rules($sheet));
        self::assertNotSame([], $this->warnings->all());
    }

    public function testNesting(): void
    {
        $sheet = $this->parse('.a, #b { x: 1; & c { x: 2 } d { x: 3 } > e { x: 4 } .f & { x: 5 } &.g, + h { x: 6 } > & i { x: 7 } }');
        $is = ':is(.a, #b)';

        self::assertSame([
            '.a, #b', "$is c", "$is d", "$is > e", ".f $is", "$is.g, $is + h", "$is > $is i",
        ], array_column($sheet->rules, 'selector'));
        self::assertSame([], $this->warnings->all());
    }

    public function testDeeperNesting(): void
    {
        $sheet = $this->parse('a { b { c { x: 1 } } }');

        self::assertSame([':is(:is(a) b) c'], array_column($sheet->rules, 'selector'));
    }

    public function testPseudoClassSelectorIsNotMistakenForADeclaration(): void
    {
        $sheet = $this->parse('p { a:hover { x: 1 } }');

        self::assertSame([':is(p) a:hover'], array_column($sheet->rules, 'selector'));
    }

    public function testDeclarationsAfterNestedRulesStayInOrder(): void
    {
        $sheet = $this->parse('a { c: 1; @media print { c: 2 } c: 3; & b { c: 4 } c: 5 }');

        self::assertSame(
            [['a', ['c: 1']], ['a', ['c: 2']], ['a', ['c: 3']], [':is(a) b', ['c: 4']], ['a', ['c: 5']]],
            self::rules($sheet),
        );
    }

    public function testGroupRulesInsideAStyleRule(): void
    {
        $sheet = $this->parse('a { @media print { x: 1; b { x: 2 } } @layer l { x: 3 } @media screen { x: 4 } }');

        self::assertSame([['a', ['x: 1']], [':is(a) b', ['x: 2']], ['a', ['x: 3']]], self::rules($sheet));
        self::assertSame('l', $sheet->rules[2]->layer);
    }

    public function testPseudoElementsInAParentList(): void
    {
        $sheet = $this->parse('a, a::before, p:after { x: 1; & b { x: 2 } @media print { x: 3 } }');
        self::assertSame(['a, a::before, p:after', ':is(a) b', 'a, a::before, p:after'], array_column($sheet->rules, 'selector'));

        $sheet = $this->parse('a::before { & b { x: 2 } }');
        self::assertSame([], $sheet->rules);
        self::assertNotSame([], $this->warnings->all());
    }

    public function testTopLevelAmpersandMeansRoot(): void
    {
        self::assertSame([':where(:root) a'], array_column($this->parse('& a { x: 1 }')->rules, 'selector'));
    }

    /** @return iterable<string, array{string}> */
    public static function invalidSelectors(): iterable
    {
        foreach ([
            'a, ', ', a', 'a,,b', 'a..b', 'a >', '> a', 'a > > b', '#123', 'a b)', 'a(b)', 'a % b', 'a:foo',
            'a::nope', 'a::before b', 'a:not()', 'a:not(::before)', 'a:nth-child(x)', '[a=]', '[=b]', 'a/**/b',
            'svg|a', ':is(a)div', '&div', 'color: red',
        ] as $selector) {
            yield $selector => [$selector];
        }
    }

    #[DataProvider('invalidSelectors')]
    public function testInvalidSelectorDropsTheWholeRule(string $selector): void
    {
        $sheet = $this->parse("ok, $selector { x: 1; b { x: 2 } } z { x: 3 }");

        self::assertSame(['z'], array_column($sheet->rules, 'selector'));
        self::assertNotSame([], $this->warnings->all());
    }

    public function testValidSelectors(): void
    {
        $selectors = [
            '*', '*|a', 'a.b#c[d]', '[a|="x" i]', 'a ~ b + c > d', 'a:hover', 'a:focus-visible', '::marker',
            'p::first-line', 'input::-webkit-input-placeholder', 'a:not(.b, c d)', 'a:has(> p)',
            ':is(a, %)', 'li:nth-child( 2n + 1 of .x)', 'li:nth-of-type(-n+3)', '.\\31 0', '.a/**/.b',
        ];
        $sheet = $this->parse(implode('', array_map(static fn (string $s): string => "$s{x:1}", $selectors)));

        self::assertCount(count($selectors), $sheet->rules);
        self::assertSame([], $this->warnings->all());
    }

    public function testLayers(): void
    {
        $sheet = $this->parse('@layer b, a; @layer a { x { c: 1 } @layer d.e { y { c: 2 } } } @layer { z { c: 3 } } @layer { w { c: 4 } } @layer b { v { c: 5 } }');

        self::assertSame(['b', 'a', 'a.d', 'a.d.e', '#1', '#2'], $sheet->layers);
        self::assertSame(['a', 'a.d.e', '#1', '#2', 'b'], array_column($sheet->rules, 'layer'));
        self::assertSame([], $this->warnings->all());
    }

    public function testMalformedLayers(): void
    {
        $sheet = $this->parse('@layer a, b { x { c: 1 } } @layer; @layer a b; @layer a . b; @layer initial; @layer a,; y { c: 1 }');

        self::assertSame([], $sheet->layers);
        self::assertSame(['y'], array_column($sheet->rules, 'selector'));
        self::assertCount(6, $this->warnings->all());
    }

    /** @return iterable<string, array{string, bool}> */
    public static function media(): iterable
    {
        yield 'empty' => ['', true];
        yield 'print' => ['PRINT', true];
        yield 'all' => ['all', true];
        yield 'screen' => ['screen', false];
        yield 'only print' => ['only print', true];
        yield 'only screen' => ['only screen', false];
        yield 'not print' => ['not print', false];
        yield 'not screen' => ['not screen', true];
        yield 'not all' => ['not all', false];
        yield 'list' => ['screen, print', true];
        yield 'list without print' => ['screen, speech', false];
        yield 'feature' => ['print and (min-width: 1px)', true];
        yield 'feature in a list' => ['(orientation: portrait), print', true];
        yield 'bare not' => ['not', false];
        yield 'garbage' => ['not a b', false];
    }

    #[DataProvider('media')]
    public function testMedia(string $query, bool $matches): void
    {
        self::assertCount($matches ? 1 : 0, $this->parse("@media $query { a { x: 1 } }")->rules);
    }

    /** @return iterable<string, array{string, bool}> */
    public static function features(): iterable
    {
        foreach ([
            '(width: 210mm)' => true, '(min-width: 800px)' => false, '(max-width: 800px)' => true,
            '(min-width: 49em)' => true, '(min-width: 50rem)' => false, '(height > 1000px)' => true,
            '(700px < width <= 800px)' => true, '(800px >= width)' => true, '(900px < width < 1000px)' => false,
            '(orientation: portrait)' => true, '(orientation: landscape)' => false, '(aspect-ratio < 1/1)' => true,
            '(min-aspect-ratio: 1)' => false, '(resolution: 300dpi)' => true, '(min-resolution: 2dppx)' => true,
            '(color)' => true, '(monochrome)' => false, '(min-color: 8)' => true, '(hover)' => false,
            '(hover: none)' => true, '(pointer: none)' => true, '(prefers-color-scheme: light)' => true,
            '(prefers-color-scheme: dark)' => false, '(prefers-reduced-motion: reduce)' => true,
            'not (color)' => false, 'not all and (monochrome)' => true, '(color) and (width)' => true,
            '(monochrome) or (color)' => true, '((color) and (not (monochrome)))' => true,
            '(unknown: 1)' => false, 'not (unknown)' => false, 'not print and (unknown)' => false,
            '(min-orientation: portrait)' => false, '(width: 5)' => false, '(color) and (width) or (hover)' => false,
            'print and (color) or (color)' => false, 'foo(1)' => false, ')' => false,
        ] as $query => $expected) {
            yield $query => [(string) $query, $expected];
        }
    }

    #[DataProvider('features')]
    public function testMediaFeatures(string $query, bool $matches): void
    {
        self::assertCount($matches ? 1 : 0, $this->parse("@media $query { a { x: 1 } }")->rules);
    }

    public function testStrayParenthesisDoesNotHideLaterQueries(): void
    {
        self::assertCount(1, $this->parse('@media ), print { a { x: 1 } }')->rules);
    }

    public function testMediaContext(): void
    {
        $sheet = new StyleSheet();
        $parser = new Parser($this->warnings, media: new MediaContext(1000, 500));
        $parser->parse('@media (orientation: landscape) and (width: 1000px) { a { x: 1 } }', $sheet);

        self::assertCount(1, $sheet->rules);
    }

    /** @return iterable<string, array{string, string}> */
    public static function rewritten(): iterable
    {
        yield 'never in print' => ['h1, a:visited', 'h1, a:hover'];
        yield 'negated state' => ['a:not(:focus-visible)', 'a:not(:hover)'];
        yield 'links' => ['a:link, :any-link', 'a:link, :any-link'];
        yield 'state of a pseudo-element' => ['h1, a::before:hover', 'h1'];
        yield 'invalid argument of :is' => [':is(%)', ':not(*)'];
        yield 'some invalid arguments' => ['a:where(%, .b, ::before)', 'a:where(.b)'];
        yield 'any namespace' => ['[*|href]', '[href]'];
        yield 'spaced formula' => ['li:nth-child( 2n + 1 of :visited )', 'li:nth-child(2n+1 of :hover)'];
        yield 'escaped space' => ['.a\ ', '.a\ '];
    }

    #[DataProvider('rewritten')]
    public function testSelectorsAreRewrittenForTheDom(string $selector, string $expected): void
    {
        $sheet = $this->parse("$selector{x:1}");

        self::assertSame([$expected], array_column($sheet->rules, 'selector'));
        self::assertSame([], $this->warnings->all());
        \Dom\HTMLDocument::createEmpty()->querySelectorAll(Tokenizer::serialize(
            Selector::pseudoElement(Tokenizer::tokenize($expected))[0],
        ));
    }

    public function testUnsupportedSelectorsDropOnlyTheirItem(): void
    {
        $sheet = $this->parse('h1, :lang(en), a:dir(rtl), :scope, b:valid, i:is(:lang(fr), .x), p:not(:lang(de)) { x: 1 } :lang(en) { y { x: 2 } }');

        self::assertSame(['h1, i:is(.x)'], array_column($sheet->rules, 'selector'));
        self::assertCount(6, $this->warnings->all()); // ":lang(en)" is reported once
    }

    public function testEscapedSpaceSurvivesNesting(): void
    {
        self::assertSame([':is(.a\\ ) b'], array_column($this->parse('.a\\ { & b { x: 1 } }')->rules, 'selector'));
    }

    public function testLayerStatementInsideAStyleRuleIsIgnored(): void
    {
        $sheet = $this->parse('a { @layer x; }');

        self::assertSame([], $sheet->layers);
        self::assertCount(1, $this->warnings->all());
    }

    public function testLongLayerPathIsIgnored(): void
    {
        $sheet = $this->parse('@layer '.str_repeat('L', 200_000).'{'.str_repeat('@layer l{a{x:1}}', 1000).'}');

        self::assertSame([], $sheet->layers);
        self::assertSame(['Ignored @layer: its name is too long'], $this->warnings->all());
    }

    public function testLongEscapedIdentifier(): void
    {
        $declarations = $this->inline('a: '.str_repeat('\\a', 300_000));

        self::assertSame(600_000, strlen($declarations[0]->value[0]->raw));
    }

    public function testTokenLimit(): void
    {
        $this->expectException(PapyrusException::class);
        (new Parser($this->warnings, new Limits(maxCssTokens: 10)))->parse('a { x: 1 } b { x: 2 }', new StyleSheet());
    }

    /** @return iterable<string, array{string}> */
    public static function dense(): iterable
    {
        foreach (['{', '(', 'a,', 'a{', ':is(', 'a{b:1}', '--a:{{{', '@font-face{}'] as $unit) {
            yield $unit => [$unit];
        }
    }

    #[DataProvider('dense')]
    public function testDenseInputStopsAtTheTokenLimit(string $unit): void
    {
        $this->expectException(PapyrusException::class);
        $this->parse(str_repeat($unit, intdiv(1 << 21, strlen($unit))));
    }

    public function testFontFaceKeepsItsDirectory(): void
    {
        $sheet = new StyleSheet();
        (new Parser($this->warnings))->parse('@media print { @font-face { font-family: X; src: url(x.ttf) } }', $sheet, '/fonts');

        self::assertSame('/fonts', $sheet->fontFaces[0]['directory']);
        self::assertSame(['font-family: X', 'src: url(x.ttf)'], self::text($sheet->fontFaces[0]['declarations']));
        self::assertSame([], $this->warnings->all());
    }

    public function testPageRules(): void
    {
        $sheet = $this->parse('@page { margin: 1cm; @top-center { content: "a" } size: A4 } @page :first {} @page :LEFT {} @page :right { @bottom-right { content: "b" } }');

        self::assertSame(['', 'first', 'left', 'right'], array_column($sheet->pages, 'pseudo'));
        self::assertSame(['margin: 1cm', 'size: A4'], self::text($sheet->pages[0]->declarations));
        self::assertSame(['content: "a"'], self::text($sheet->pages[0]->marginBoxes['top-center']));
        self::assertArrayHasKey('bottom-right', $sheet->pages[3]->marginBoxes);
        self::assertSame([], $this->warnings->all());
    }

    public function testPageSelectors(): void
    {
        $sheet = $this->parse('@page Cover:FIRST:left, :blank {} @page a:nth(2n + 1), a:nth(even) { margin: 0 } @page :nth( -n+3 ), :nth(4), :NTH(-3n), :nth(+n-99999999999999999999) {} @page :nth(1 of Ab), Ab:nth(2n OF Ab ):left {}');

        self::assertSame([
            ['Cover', 'first:left'], ['', 'blank'], ['a', 'nth(2n+1)'], ['a', 'nth(2n+0)'],
            ['', 'nth(-1n+3)'], ['', 'nth(0n+4)'], ['', 'nth(-3n+0)'], ['', 'nth(1n-1000000)'],
            ['Ab', 'nth(0n+1 of)'], ['Ab', 'nth(2n+0 of):left'],
        ], array_map(static fn (PageRule $rule): array => [$rule->name, $rule->pseudo], $sheet->pages));
        self::assertSame(['margin: 0'], self::text($sheet->pages[3]->declarations));
        self::assertSame([], $this->warnings->all());
    }

    public function testWhichPagesARuleIsAbout(): void
    {
        $numbers = static fn (string $pseudo): array => array_values(array_filter(range(1, 9), static fn (int $n): bool => (new PageRule($pseudo, [], []))->matches('', $n, $n % 2 === 0, $n === 4)));

        self::assertSame(range(1, 9), $numbers(''));
        self::assertSame([1], $numbers('first'));
        self::assertSame([], $numbers('first:left'));
        self::assertSame([4], $numbers('blank:left'));
        self::assertSame([1, 2, 3], $numbers('nth(-1n+3)'));
        self::assertSame([2, 5, 8], $numbers('nth(3n+2)'));
        self::assertSame([7], $numbers('nth(0n+7)'));
        self::assertSame([], $numbers('nth(-3n+0)'));
        self::assertSame([5, 7, 9], $numbers('right:nth(1n+4)'));
        self::assertTrue((new PageRule('', [], [], 'Aa'))->matches('Aa', 1, false, false));
        self::assertFalse((new PageRule('', [], [], 'Aa'))->matches('aa', 1, false, false));
        self::assertSame([1, 2, 1], (new PageRule('first:left:blank', [], [], 'a'))->specificity());
    }

    public function testAllMarginBoxesAreKept(): void
    {
        $sheet = $this->parse('@page { @left-top { content: "a" } @bottom-right-corner { content: "b" } }');

        self::assertSame(['left-top', 'bottom-right-corner'], array_keys($sheet->pages[0]->marginBoxes));
        self::assertSame([], $this->warnings->all());
    }

    public function testUnsupportedPageContent(): void
    {
        $sheet = $this->parse('@page first second {} @page :frist {} @page a, :left:x {} @page a, {} @page a :left {} @page b:nth(1 of a) {} @page :nth(1 of) {} @page { @nope {} a {} }');

        self::assertCount(1, $sheet->pages);
        self::assertSame([], $sheet->pages[0]->marginBoxes);
        self::assertSame([
            'Ignored unsupported page selector "@page first second"',
            'Ignored unsupported page selector "@page :frist"',
            'Ignored unsupported page selector "@page a, :left:x"',
            'Ignored unsupported page selector "@page a,"',
            'Ignored unsupported page selector "@page a :left"',
            'Ignored unsupported page selector "@page b:nth(1 of a)"',
            'Ignored unsupported page selector "@page :nth(1 of)"',
            'Ignored unknown rule "@nope" in @page',
            'Ignored malformed CSS near "a"',
        ], $this->warnings->all());
    }

    /** @return iterable<string, array{string}> */
    public static function ignored(): iterable
    {
        yield 'import' => ['@import "a.css";'];
        yield 'unknown statement' => ['@foo;'];
        yield 'unknown block' => ['@supports (a: b) { q { x: 1 } }'];
        yield 'media without block' => ['@media print;'];
        yield 'font-face without block' => ['@font-face;'];
        yield 'page without block' => ['@page;'];
        yield 'page inside a rule' => ['q { @page { margin: 0 } }'];
        yield 'rule without block' => ['q {} r'];
    }

    #[DataProvider('ignored')]
    public function testIgnoredCssIsReported(string $css): void
    {
        $sheet = $this->parse($css);

        self::assertSame([], $sheet->rules);
        self::assertSame([], $sheet->fontFaces);
        self::assertSame([], $sheet->pages);
        self::assertCount(1, $this->warnings->all());
    }

    public function testTopLevelRecovery(): void
    {
        // At the top level ";" and "}" belong to the next rule's prelude.
        $sheet = $this->parse('color: red; a { x: 1 } } b { x: 2 } c { x: 3 } d { y: 4; x: (} ) }');

        self::assertSame(['c', 'd'], array_column($sheet->rules, 'selector'));
    }

    public function testUnclosedBlockIsClosedAtTheEnd(): void
    {
        self::assertSame([['a', ['x: 1']]], self::rules($this->parse('@media print { a { x: 1')));
    }

    public function testHtmlCommentTokensAreIgnored(): void
    {
        $sheet = $this->parse("<!--\na { x: 1 }\n-->\nb { x: 2 }\n-->");

        self::assertSame(['a', 'b'], array_column($sheet->rules, 'selector'));
        self::assertSame([], $this->warnings->all());
    }

    /** @return iterable<string, array{string}> */
    public static function hostile(): iterable
    {
        yield 'parens' => [str_repeat('(', 100_000)];
        yield 'braces' => [str_repeat('{', 100_000)];
        yield 'nested rules' => [str_repeat('a{', 100_000)];
        yield 'nested rules with declarations' => [str_repeat('a{x:y;', 50_000)];
        yield 'nested media' => [str_repeat('@media print{', 30_000)];
        yield 'nested layers' => [str_repeat('@layer a{', 30_000)];
        yield 'nested :is' => [str_repeat(':is(', 100_000).'{x:y}'];
        yield 'exponential ampersands' => [str_repeat('& &{x:y;', 100)];
        yield 'long parent, many children' => [str_repeat('.abcdefgh,', 1500).'z{'.str_repeat('b{x:y}', 30_000).'}'];
        yield 'many layers' => [implode('', array_map(static fn (int $i): string => "@layer l$i;", range(1, 30_000)))];
        yield 'long layer path' => ['@layer '.str_repeat('a.', 20_000).'a;'];
        yield 'blocks without semicolons' => ['a{'.str_repeat('a:x{} ', 50_000).'}'];
    }

    #[DataProvider('hostile')]
    public function testHostileInputFailsCleanly(string $css): void
    {
        $start = microtime(true);
        $this->parse($css);

        self::assertLessThan(5.0, microtime(true) - $start);
        self::assertNotSame([], $this->warnings->all());
    }

    public function testDepthLimitIsConfigurable(): void
    {
        $sheet = new StyleSheet();
        (new Parser($this->warnings, new Limits(maxDepth: 2)))->parse('a { x:1; b { x:2; c { x:3 } } }', $sheet);

        self::assertCount(2, $sheet->rules);
        self::assertSame(['Ignored CSS nested too deeply'], $this->warnings->all());
    }

    public function testLargeSheetParsesInLinearTime(): void
    {
        $start = microtime(true);
        $sheet = $this->parse(str_repeat(".a > b:hover, c[d='e'] { color: red; margin: 0 auto }\n", 10_000));
        $this->parse(str_repeat(' /**/', 100_000).'a{b:'.str_repeat('/**/ ', 100_000).'c}');

        self::assertCount(10_000, $sheet->rules);
        self::assertLessThan(5.0, microtime(true) - $start);
    }

    private function parse(string $css): StyleSheet
    {
        $sheet = new StyleSheet();
        (new Parser($this->warnings))->parse($css, $sheet);

        return $sheet;
    }

    /** @return list<Declaration> */
    private function inline(string $css): array
    {
        return (new Parser($this->warnings))->parseInline($css);
    }

    /**
     * @param  list<Declaration>  $declarations
     * @return list<string>
     */
    private static function text(array $declarations): array
    {
        return array_map(
            static fn (Declaration $d): string => $d->name.': '.Tokenizer::serialize($d->value).($d->important ? ' !' : ''),
            $declarations,
        );
    }

    /** @return list<array{string, list<string>}> */
    private static function rules(StyleSheet $sheet): array
    {
        return array_map(static fn (StyleRule $r): array => [$r->selector, self::text($r->declarations)], $sheet->rules);
    }
}
