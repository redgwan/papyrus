<?php

declare(strict_types=1);

namespace Papyrus\Tests\EndToEnd;

use Papyrus\Document;
use Papyrus\Papyrus;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Pairs of documents that web standards require to look the same: a feature and its
 * long-hand equivalent, as in the reference tests of web-platform-tests.
 */
final class EquivalenceTest extends TestCase
{
    private const string BASE = 'body { margin: 0; font-size: 16px } ';

    /**
     * CSS and body of one document, then of the other.
     *
     * @return iterable<string, array{string, string, string, string}>
     */
    public static function pairs(): iterable
    {
        $box = '<div>One two</div><div>Three</div>';
        $text = '<p>The quick brown fox jumps over the lazy dog, again and again, until the line has to wrap because it is too long for the page.</p>';
        $same = static fn (string $a, string $b, string $body = '<div>One two</div><div>Three</div>'): array => [$a, $body, $b, $body];

        yield 'margin shorthand' => $same('div { margin: 4px 8px 12px 16px }', 'div { margin-top: 4px; margin-right: 8px; margin-bottom: 12px; margin-left: 16px }');
        yield 'padding with two values' => $same('div { padding: 6px 10px; background-color: #eee }', 'div { padding-top: 6px; padding-bottom: 6px; padding-left: 10px; padding-right: 10px; background-color: #eee }');
        yield 'border shorthand' => $same('div { border: 3px dashed #c00 }', 'div { border-width: 3px; border-style: dashed; border-color: #c00 }');
        yield 'border side' => $same('div { border-left: thick solid }', 'div { border-left-width: 5px; border-left-style: solid; border-left-color: currentcolor }');
        yield 'background shorthand' => $same('div { background: #fc0 }', 'div { background-color: #fc0 }');
        yield 'font shorthand' => $same('div { font: italic bold 20px/30px serif }', 'div { font-style: italic; font-weight: 700; font-size: 20px; line-height: 30px; font-family: serif }');
        yield 'em' => $same('div { font-size: 20px; margin-left: 2em; padding-top: .5em }', 'div { font-size: 20px; margin-left: 40px; padding-top: 10px }');
        yield 'rem' => $same('html { font-size: 20px } div { margin-left: 2rem }', 'html { font-size: 20px } div { margin-left: 40px }');
        yield 'absolute units' => $same(
            'div { margin-left: 1in; margin-top: 12pt; padding-left: 2pc; padding-right: 2.54cm; border-top: 25.4mm solid red }',
            'div { margin-left: 96px; margin-top: 16px; padding-left: 32px; padding-right: 96px; border-top: 96px solid red }',
        );
        yield 'calc' => $same('div { margin-left: calc(2 * (10px + 5px)); width: calc(100% - 40px); background: red }', 'div { margin-left: 30px; width: calc(100% - 20px - 20px); background: red }');
        yield 'min, max and clamp' => $same('div { width: min(300px, 200px); margin-left: max(10px, 20px); height: clamp(5px, 50px, 30px); background: red }', 'div { width: 200px; margin-left: 20px; height: 30px; background: red }');
        yield 'custom property' => $same(':root { --a: 24px; --b: var(--a) } div { margin-left: var(--b) }', 'div { margin-left: 24px }');
        yield 'custom property fallback' => $same('div { color: var(--none, #090) }', 'div { color: #090 }');
        yield 'nesting' => $same('section { & div { color: red } > div:last-child { margin-left: 9px } }', 'section div { color: red } section > div:last-child { margin-left: 9px }', '<section><div>One</div><div>Two</div></section>');
        yield 'layer order' => $same('@layer a, b; @layer b { div { color: green } } @layer a { div { color: red } }', 'div { color: green }');
        yield 'unlayered beats layered' => $same('div { color: green } @layer x { div.c { color: red } }', 'div { color: green }', '<div class="c">One</div>');
        yield 'is' => $same(':is(h2, p) { margin-left: 11px }', 'h2, p { margin-left: 11px }', '<h2>Head</h2><p>Text</p><div>Else</div>');
        yield 'where has no specificity' => $same('div { color: green } :where(div.c#d) { color: red }', 'div { color: green }', '<div class="c" id="d">One</div>');
        yield 'has' => ['div:has(> em) { margin-left: 13px }', '<div><em>a</em></div><div>b</div>', '.x { margin-left: 13px }', '<div class="x"><em>a</em></div><div>b</div>'];
        yield 'not' => ['div:not(.x) { color: red }', '<div class="x">a</div><div>b</div>', '.y { color: red }', '<div>a</div><div class="y">b</div>'];
        yield 'nth-child' => ['div:nth-child(odd) { background: #ddd }', '<div>a</div><div>b</div><div>c</div>', '.o { background: #ddd }', '<div class="o">a</div><div>b</div><div class="o">c</div>'];
        yield 'important' => $same('div { color: green !important } div.c { color: red }', 'div { color: green }', '<div class="c">One</div>');
        yield 'inherit and initial' => $same('section { color: red; margin-left: 20px } div { margin-left: inherit } div + div { color: initial }', 'section { color: red; margin-left: 20px } div { margin-left: 20px } div + div { color: black }', '<section><div>One</div><div>Two</div></section>');
        yield 'colour notations' => $same('div { color: red; background: rgb(0 0 255); border: 2px solid hsl(120 100% 50%) }', 'div { color: #ff0000; background: #00f; border: 2px solid lime }');
        yield 'oklab black' => $same('div { background: oklab(0 0 0); color: oklch(100% 0 0) }', 'div { background: black; color: white }');
        yield 'line-height' => $same('div { font-size: 20px; line-height: 1.5 }', 'div { font-size: 20px; line-height: 30px }');
        yield 'percentage font size' => $same('div { font-size: 150% }', 'div { font-size: 24px }');
        yield 'text-transform' => ['div { text-transform: uppercase }', '<div>straße ok</div>', '', '<div>STRASSE OK</div>'];
        yield 'display none' => ['.x { display: none }', '<div>a</div><div class="x">gone</div><div>b</div>', '', '<div>a</div><div>b</div>'];
        yield 'hidden attribute' => ['', '<div>a</div><div hidden>gone</div><div>b</div>', '', '<div>a</div><div>b</div>'];
        yield 'line breaks and blocks' => ['', '<div>one<br>two</div>', '', '<div><div>one</div><div>two</div></div>'];
        yield 'preserved newline' => ['div { white-space: pre-line }', "<div>one\ntwo</div>", '', '<div>one<br>two</div>'];
        yield 'collapsed white space' => ['', "<div>  one \n\t two  </div>", '', '<div>one two</div>'];
        yield 'generated content' => ['div::before { content: "Note: " }', '<div>text</div>', '', '<div><span>Note: </span>text</div>'];
        yield 'b and i' => ['', '<div><b>a</b> <i>b</i></div>', '.b { font-weight: bold } .i { font-style: italic }', '<div><span class="b">a</span> <span class="i">b</span></div>'];
        yield 'heading defaults' => ['', '<h2>Title</h2><p>x</p>', '.h { font-size: 24px; font-weight: bold; margin: .83em 0 }', '<h2 class="h">Title</h2><p>x</p>'];
        yield 'list type attribute' => ['', '<ol type="a"><li>x</li><li>y</li></ol>', 'ol { list-style-type: lower-alpha }', '<ol><li>x</li><li>y</li></ol>'];
        yield 'list start' => ['', '<ol start="3"><li>x</li><li>y</li></ol>', '', '<ol><li value="3">x</li><li>y</li></ol>'];
        yield 'presentational align' => ['', '<p align="right">x</p>', 'p { text-align: right }', '<p>x</p>'];
        yield 'media print' => $same('@media print { div { color: red } } @media screen { div { margin: 9px } }', 'div { color: red }');
        yield 'border-box' => $same('div { box-sizing: border-box; width: 200px; padding: 10px; border: 5px solid; background: #ccc }', 'div { width: 170px; padding: 10px; border: 5px solid; background: #ccc }');
        yield 'percentage width' => $same('div { width: 50%; background: red }', 'div { width: 250px; background: red }');
        yield 'auto margins' => $same('div { width: 100px; margin: 0 auto; background: red }', 'div { width: 100px; margin-left: 200px; background: red }');
        yield 'collapsing margins' => $same('div { margin: 30px 0 20px }', 'div { margin: 0 0 30px } div:first-child { margin-top: 30px } div:last-child { margin-bottom: 20px }');
        yield 'legacy page break' => $same('div + div { page-break-before: always }', 'div + div { break-before: page }');
        yield 'left and right pages break as any page does' => $same('div + div { break-before: right }', 'div + div { break-before: page }');
        yield 'break after and before' => $same('div:first-child { break-after: page }', 'div + div { break-before: page }');
        yield '@page margin longhands' => $same('@page { margin: 10px 20px 30px 40px }', '@page { margin-top: 10px; margin-right: 20px; margin-bottom: 30px; margin-left: 40px }');
        yield '@page size' => $same('@page { size: 300px 400px }', '@page { size: 225pt 300pt }', $text);
        yield 'margin box strings' => $same('@page { @top-center { content: "Page " counter(page) " of " counter(pages) } }', '@page { @top-center { content: "Page 1 of 1" } }');
        yield 'wrapped text' => ['p { margin: 0 80px 0 0 }', $text, 'p { margin: 0; width: 420px }', $text];
    }

    #[DataProvider('pairs')]
    public function testBothDocumentsGiveTheSamePages(string $css, string $body, string $otherCss, string $otherBody): void
    {
        $one = self::render($css, $body);
        $two = self::render($otherCss, $otherBody);

        self::assertSame(self::boxes($one), self::boxes($two));
        if (PdfInspector::has('pdftotext')) {
            $words = PdfInspector::pages($one);
            self::assertNotSame([], $words[0]['words']);
            self::assertEquals($words, PdfInspector::pages($two));
        }
    }

    public function testPageMarginsFromTheApiAndFromCssAreTheSame(): void
    {
        $api = self::document('', '<div>x</div>')->page(['500px', '700px'], ['10px', '20px', '30px', '40px']);
        $css = self::document('@page { size: 500px 700px; margin: 10px 20px 30px 40px }', '<div>x</div>');

        self::assertSame(self::boxes($api->render()->bytes()), self::boxes($css->render()->bytes()));
    }

    public function testTheComparisonSeesSmallDifferences(): void
    {
        $body = '<div>One</div>';

        self::assertNotSame(self::boxes(self::render('div { margin-left: 1px }', $body)), self::boxes(self::render('', $body)));
        self::assertNotSame(self::boxes(self::render('div { background: #fefefe }', $body)), self::boxes(self::render('', $body)));
    }

    private static function document(string $css, string $body): Document
    {
        return Papyrus::html('<!DOCTYPE html><style>'.self::BASE.$css.'</style><body>'.$body)
            ->page(['500px', '700px'], '0')
            ->created(new \DateTimeImmutable('2025-01-01T00:00:00Z'));
    }

    private static function render(string $css, string $body): string
    {
        $result = self::document($css, $body)->render();
        self::assertSame([], $result->warnings());

        return $result->bytes();
    }

    /** @return list<array{box: string, content: string}> */
    private static function boxes(string $pdf): array
    {
        $pages = PdfInspector::contents($pdf);
        self::assertNotSame('', $pages[0]['content']);

        return $pages;
    }
}
