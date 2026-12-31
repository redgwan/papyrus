<?php

declare(strict_types=1);

namespace Papyrus\Tests\EndToEnd;

use Papyrus\Papyrus;
use Papyrus\PdfResult;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Backs the tables of docs/css-support.md: what changes the page, and what is reported. */
final class CssSupportTest extends TestCase
{
    private const string PAGE = '@page { size: 300px 400px; margin: 10px } body { margin: 0; font-size: 16px } ';

    private const string BODY = '<section><div class="t" id="t" data-k="ab cd">Alpha beta <span>gamma</span> delta epsilon zeta eta theta iota kappa lambda mu</div>'
        .'<div>after</div></section>';

    /** @return iterable<string, array{0: string, 1: string, 2?: string}> CSS before, CSS added, body */
    public static function supported(): iterable
    {
        $on = static fn (string $declarations, string $before = ''): array => [$before, ".t { $declarations }"];

        // Box model
        foreach (['display: none', 'display: list-item', 'margin: 9px', 'margin-top: 9px', 'margin-right: 99px',
            'margin-bottom: 9px', 'margin-left: 9px', 'padding: 9px', 'padding-top: 9px', 'padding-right: 99px',
            'padding-bottom: 9px', 'padding-left: 9px'] as $declaration) {
            yield $declaration => $on($declaration);
        }
        foreach (['border: 2px solid red', 'border-top: 2px solid', 'border-right: 2px solid', 'border-bottom: 2px solid',
            'border-left: 2px solid'] as $declaration) {
            yield $declaration => $on($declaration);
        }
        foreach (['dashed', 'dotted', 'double'] as $style) {
            yield "border-style: $style" => $on("border-style: $style", '.t { border: 6px solid red }');
        }
        yield 'border-width: thick' => $on('border-width: thick', '.t { border: 1px solid }');
        yield 'border-width: thin' => $on('border-width: thin', '.t { border: 9px solid }');
        yield 'border-width: medium' => $on('border-width: medium', '.t { border: 9px solid }');
        yield 'border-style: none' => $on('border-style: none', '.t { border: 9px solid }');
        yield 'border-color' => $on('border-color: blue', '.t { border: 2px solid red }');
        foreach (['width: 100px', 'height: 200px', 'min-height: 200px'] as $declaration) {
            yield $declaration => $on($declaration, '.t { background-color: #ccc }');
        }
        yield 'min-width' => $on('min-width: 200px', '.t { background-color: #ccc; width: 50px }');
        yield 'max-width' => $on('max-width: 100px', '.t { background-color: #ccc }');
        yield 'max-height' => $on('max-height: 10px', '.t { background-color: #ccc; height: 200px }');
        yield 'box-sizing' => $on('box-sizing: border-box', '.t { background-color: #ccc; width: 100px; padding: 10px }');

        yield 'counter()' => $on('counter-reset: n 4', '.t::before { content: counter(n) }');
        yield 'counters()' => $on('counter-increment: n', '.t::before { content: counters(n, ".") }');
        yield 'counter-set' => $on('counter-set: n 7', '.t::before { content: counter(n) }');
        yield 'position: running()' => $on('position: running(r)');
        yield 'position: relative' => $on('position: relative; top: 4px');
        yield 'position: absolute' => $on('position: absolute; left: 40px');
        yield 'position: fixed' => $on('position: fixed; bottom: 0');
        yield 'display: inline-block' => $on('display: inline-block; width: 50px');
        yield 'display: inline-table' => $on('display: inline-table; width: 50px');

        yield 'display: inline' => $on('display: inline', '.t { background-color: #ccc }');

        // Text
        foreach (['color: red', 'background-color: yellow', 'background: yellow', 'font-family: serif', 'font-family: monospace',
            'font-size: 20px', 'font-size: large', 'font-size: smaller', 'font-weight: bold', 'font-weight: 700', 'font-style: italic',
            'font: italic 700 20px/2 serif', 'line-height: 2', 'line-height: 30px', 'text-align: right', 'text-align: end',
            'text-align: center', 'text-align: justify', 'text-indent: 20px', 'text-decoration: underline',
            'text-decoration: line-through', 'text-decoration-line: overline', 'text-transform: uppercase',
            'text-transform: capitalize', 'letter-spacing: 2px', 'white-space: nowrap', 'visibility: hidden'] as $declaration) {
            yield $declaration => $on($declaration);
        }
        foreach (['xx-small', 'x-small', 'small', 'x-large', 'xx-large', 'xxx-large', 'larger'] as $size) {
            yield "font-size: $size" => $on("font-size: $size");
        }
        yield 'font-size: medium' => $on('font-size: medium', 'section { font-size: 30px }');
        yield 'font-weight: bolder' => $on('font-weight: bolder');
        yield 'font-weight: lighter' => $on('font-weight: lighter', 'section { font-weight: bold }');
        yield 'font-weight: normal' => $on('font-weight: normal', 'section { font-weight: bold }');
        yield 'text-transform: lowercase' => ['', '.t { text-transform: lowercase }', '<p class="t">ABC</p>'];
        yield 'text-align: left' => $on('text-align: left', 'section { text-align: right }');
        yield 'text-align: start' => $on('text-align: start', 'section { text-align: right }');
        yield 'direction: rtl' => $on('direction: rtl');
        yield 'unicode-bidi: bidi-override' => $on('unicode-bidi: bidi-override', '.t { direction: rtl }');
        yield 'unicode-bidi: plaintext' => $on('unicode-bidi: plaintext', '.t { direction: rtl }');
        yield 'margin-inline-start' => $on('margin-inline-start: 30px');
        yield 'margin-inline-end' => $on('margin-inline-end: 90%');
        yield 'padding-inline-start' => $on('padding-inline-start: 30px');
        yield 'padding-inline-end' => $on('padding-inline-end: 90%');
        foreach (['margin-inline: 30px', 'padding-inline: 30px', 'margin-block: 30px', 'margin-block-start: 30px',
            'margin-block-end: 30px', 'padding-block: 30px', 'padding-block-start: 30px', 'padding-block-end: 30px',
            'border-inline: 2px solid', 'border-inline-start: 2px solid', 'border-inline-end: 2px solid',
            'border-block: 2px solid', 'border-block-start: 2px solid', 'border-block-end: 2px solid'] as $declaration) {
            yield $declaration => $on($declaration);
        }
        foreach (['inline-start', 'inline-end', 'block-start', 'block-end', 'inline', 'block'] as $side) {
            yield "border-$side-width" => $on("border-$side-width: 8px", '.t { border: 1px solid }');
            yield "border-$side-style" => $on("border-$side-style: none", '.t { border: 6px solid }');
            yield "border-$side-color" => $on("border-$side-color: blue", '.t { border: 6px solid red }');
        }
        foreach (['pre', 'pre-wrap', 'pre-line'] as $value) {
            yield "white-space: $value" => ['', ".t { white-space: $value }", "<p class=\"t\">a    b\n    c</p>"];
        }
        foreach (['overflow-wrap: break-word', 'overflow-wrap: anywhere', 'word-wrap: break-word', 'word-break: break-all'] as $declaration) {
            yield $declaration => ['', ".t { $declaration }", '<p class="t">'.str_repeat('abcdefgh', 12).'</p>'];
        }
        foreach (['float: left', 'float: right', 'float: inline-end'] as $declaration) {
            yield $declaration => ['', ".t { $declaration }", '<p class="t">a</p><p>b</p>'];
        }
        yield 'clear: both' => ['p { float: left }', '.t { clear: both }', '<p>a</p><div class="t">b</div>'];
        yield 'clear: left' => ['p { float: left }', '.t { clear: left }', '<p>a</p><div class="t">b</div>'];
        yield 'display: flow-root' => ['p { float: left; margin: 0 }', '.t { display: flow-root }', '<div class="t"><p>a</p></div><p>b</p>'];
        // Tables
        $table = '<table class="t"><caption>c</caption><tr><td>a</td><td>b<br>b<br>b</td><td></td></tr><tr><td colspan="2">cc cc cc</td><td>d</td></tr></table>';
        $lines = 'td { border: 1px solid }';
        foreach (['border-collapse: collapse', 'border-spacing: 9px', 'border-spacing: 0 9px', 'empty-cells: hide', 'width: 150px',
            'table-layout: fixed; width: 150px', 'height: 300px', 'min-width: 150px'] as $declaration) {
            yield "table { $declaration }" => [$lines, "table { $declaration }", $table];
        }
        yield 'caption-side: bottom' => [$lines, 'caption { caption-side: bottom }', $table];
        foreach (['top', 'bottom'] as $value) {
            yield "td { vertical-align: $value }" => [$lines, "td { vertical-align: $value }", $table];
        }
        yield 'td { width }' => [$lines, 'td { width: 90px }', $table];
        yield 'tr { height }' => [$lines, 'tr { height: 90px }', $table];
        yield 'tr { background }' => [$lines, 'tr { background: red }', $table];
        foreach (['table', 'table-cell'] as $value) {
            yield "display: $value" => ['.t { border: 1px solid }', ".t { display: $value }", '<div class="t">a</div>'];
        }
        yield 'vertical-align: sub' => ['', 'span { vertical-align: sub }'];
        yield 'vertical-align: super' => ['', 'span { vertical-align: super }'];
        yield 'vertical-align: length' => ['', 'span { vertical-align: 4px }'];
        yield 'all' => ['.t { color: red }', '.t { all: unset }'];

        // Lists
        foreach (['none', 'circle', 'square', 'decimal', 'decimal-leading-zero', 'lower-alpha', 'upper-alpha', 'lower-latin',
            'upper-latin', 'lower-roman', 'upper-roman', 'lower-greek', 'arabic-indic', 'persian', 'hebrew'] as $type) {
            yield "list-style-type: $type" => ['', "li { list-style-type: $type }", '<ul><li>a</li><li>b</li></ul>'];
        }
        yield 'list-style' => ['', 'ul { list-style: square outside }', '<ul><li>a</li></ul>'];

        // Breaks
        $three = '<p>a</p><p class="t">b</p><p>c</p>';
        foreach (['break-before: page', 'break-after: page', 'break-before: left', 'page-break-before: always', 'page-break-after: always'] as $declaration) {
            yield $declaration => ['', ".t { $declaration }", $three];
        }
        // Nine lines of 20px fit on a page.
        $small = '@page { size: 300px 200px } p { margin: 0; line-height: 20px } ';
        $paragraphs = static fn (int ...$lines): string => implode('', array_map(
            static fn (int $count): string => '<p>'.str_repeat('x<br>', $count - 1).'x</p>',
            $lines,
        ));
        yield 'break-inside: avoid' => [$small, 'p + p { break-inside: avoid }', $paragraphs(6, 6)];
        yield 'page-break-inside: avoid' => [$small, 'p + p { page-break-inside: avoid }', $paragraphs(6, 6)];
        yield 'orphans' => [$small, 'p + p { orphans: 4 }', $paragraphs(6, 6)];
        yield 'widows' => [$small, 'p + p { widows: 4 }', $paragraphs(6, 6)];
        yield 'break-after: avoid' => [$small, 'p:nth-child(2) { break-after: avoid }', $paragraphs(6, 3, 3)];

        // Values
        foreach (['50px', '50pt', '5pc', '1in', '2cm', '20mm', '80q', '5em', '5rem', '8ex', '8ch', '20vw', '20vh', '20vmin',
            '20vmax', '50%', 'calc(50% - 10px)', 'min(90px, 120px)', 'max(90px, 120px)', 'clamp(10px, 90px, 120px)'] as $length) {
            yield "length: $length" => $on("width: $length", '.t { background-color: #ccc }');
        }
        foreach (['rebeccapurple', '#f00', '#ff000080', 'rgb(200 0 0)', 'rgba(200, 0, 0, .5)', 'hsl(0 100% 40%)', 'hwb(0 0% 20%)',
            'lab(50% 60 40)', 'lch(50% 70 30)', 'oklab(60% 0.2 0.1)', 'oklch(60% 0.2 30)', 'transparent'] as $color) {
            yield "colour: $color" => $on("color: $color");
        }
        yield 'currentcolor' => $on('background-color: currentcolor', '.t { color: red }');
        yield 'var()' => $on('color: var(--c, red)');
        foreach (['inherit', 'initial', 'unset', 'revert'] as $keyword) {
            yield $keyword => [
                'section { color: green } .t { color: red }',
                ".t { color: $keyword }",
            ];
        }

        // Selectors
        foreach (['*', 'div', '.t', '#t', '[data-k]', '[data-k="ab cd"]', '[data-k~="cd"]', '[data-k^="ab"]', '[data-k$="cd"]',
            '[data-k*="b c"]', '[id|="t"]', 'section div', 'section > .t', '.t + div', '.t ~ div', 'span, .none', ':root',
            'div:first-child', 'div:last-child', 'span:only-child', 'div:first-of-type', 'div:last-of-type', 'span:only-of-type',
            'div:nth-child(2)', 'div:nth-last-child(2)', 'div:nth-of-type(2)', 'div:nth-last-of-type(2)', 'div:not(.t)',
            ':is(.t)', ':where(.t)', 'section:has(span)'] as $selector) {
            yield "selector $selector" => ['', "$selector { color: red }"];
        }
        yield 'selector :empty' => ['', 'i:empty { display: block; height: 9px; background: red }', '<i></i>x'];
        yield 'selector :link' => ['', ':link { color: red }', '<a href="https://example.com">a</a>'];
        yield 'selector :any-link' => ['', ':any-link { color: red }', '<a href="https://example.com">a</a>'];
        yield '::before' => ['', '.t::before { content: "> " }'];
        yield '::after' => ['', '.t::after { content: " <" }'];
        yield 'content: attr()' => ['', '.t::after { content: attr(data-k) }'];
        yield 'content: quotes' => ['', '.t::after { content: open-quote close-quote }'];

        // At-rules
        yield '@media print' => ['', '@media print { .t { color: red } }'];
        yield '@media width' => ['', '@media (min-width: 100px) { .t { color: red } }'];
        yield '@layer' => ['', '@layer a { .t { color: red } }'];
        yield 'nesting' => ['', 'section { & .t { color: red } }'];
        yield '@page size' => ['', '@page { size: 250px 300px }'];
        yield '@page size keyword' => ['', '@page { size: A5 landscape }'];
        yield '@page margin' => ['', '@page { margin: 30px }'];
        yield '@page :first' => ['', '@page :first { margin-top: 30px }'];
        yield '@page :left' => ['', '@page :left { margin: 10px 5px 10px 15px }', '<p>a</p><p style="break-before: page">b</p>'];
        yield '@page :right' => ['', '@page :right { margin: 10px 5px 10px 15px }'];
        foreach (['top-left-corner', 'top-left', 'top-center', 'top-right', 'top-right-corner', 'bottom-left-corner',
            'bottom-left', 'bottom-center', 'bottom-right', 'bottom-right-corner', 'left-top', 'left-middle', 'left-bottom',
            'right-top', 'right-middle', 'right-bottom'] as $name) {
            yield "@$name" => ['@page { margin: 40px } ', "@page { @$name { content: \"m\" } }"];
        }
        yield 'counter styles' => ['@page { margin: 40px } ', '@page { @top-center { content: counter(page, upper-roman) "/" counter(pages) } }'];
    }

    #[DataProvider('supported')]
    public function testIsSupported(string $before, string $added, string $body = self::BODY): void
    {
        $without = self::render($before, $body);
        $with = self::render("$before $added", $body);

        self::assertSame([], $with->warnings());
        self::assertNotSame(PdfInspector::contents($without->bytes()), PdfInspector::contents($with->bytes()));
    }

    /** @return iterable<string, array{string, string}> two bodies that must differ */
    public static function html(): iterable
    {
        foreach (['address', 'article', 'aside', 'blockquote', 'center', 'dd', 'details', 'div', 'dl', 'dt', 'fieldset',
            'figcaption', 'figure', 'footer', 'form', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'header', 'hgroup', 'main', 'menu',
            'nav', 'ol', 'p', 'pre', 'search', 'section', 'summary', 'ul', 'li'] as $name) {
            yield "<$name>" => ['a b c', "a <$name>b</$name> c"];
        }
        foreach (['b', 'strong', 'i', 'em', 'cite', 'var', 'dfn', 'u', 'ins', 's', 'del', 'strike', 'small', 'big', 'sub',
            'sup', 'mark', 'code', 'kbd', 'samp'] as $name) {
            yield "<$name>" => ['a b c', "a <$name>b</$name> c"];
        }
        yield '<a href>' => ['a', '<a href="https://example.com">a</a>'];
        yield '<hr>' => ['a', 'a<hr>'];
        yield '<br>' => ['a b', 'a<br>b'];
        yield '<wbr>' => [str_repeat('abcde', 12), str_repeat('abcde<wbr>', 12)];
        yield 'open <dialog>' => ['<dialog>a</dialog>', '<dialog open>a</dialog>'];
        yield 'closed <details>' => ['<details open><summary>a</summary>b</details>', '<details><summary>a</summary>b</details>'];
        yield 'hidden' => ['<p>a</p>', '<p hidden>a</p>'];
        yield 'style attribute' => ['<p>a</p>', '<p style="color: red">a</p>'];
        yield 'align attribute' => ['<p>a</p>', '<p align="right">a</p>'];
        yield 'dir attribute' => ['<p>a</p>', '<p dir="rtl">a</p>'];
        yield 'bdi' => ['<p>אבג 3: x</p>', '<p><bdi>אבג</bdi> 3: x</p>'];
        yield 'bdo' => ['<p>abc</p>', '<p><bdo dir="rtl">abc</bdo></p>'];
        yield 'bgcolor attribute' => ['<div>a</div>', '<div bgcolor="#ff0000">a</div>'];
        yield '<font>' => ['a', '<font color="red" size="5" face="serif">a</font>'];
        yield 'ol start' => ['<ol><li>a</li></ol>', '<ol start="4"><li>a</li></ol>'];
        yield 'ol reversed' => ['<ol><li>a</li><li>b</li></ol>', '<ol reversed><li>a</li><li>b</li></ol>'];
        yield 'ol type' => ['<ol><li>a</li></ol>', '<ol type="i"><li>a</li></ol>'];
        yield 'li value' => ['<ol><li>a</li></ol>', '<ol><li value="7">a</li></ol>'];
        $png = 'data:image/png;base64,'.base64_encode((string) file_get_contents(Fixtures::DIRECTORY.'/chart.png'));
        yield '<img> PNG' => ['a', "a <img src=\"$png\">"];
        yield 'img width and height' => ["<img src=\"$png\">", "<img src=\"$png\" width=\"50\" height=\"20\">"];
    }

    #[DataProvider('html')]
    public function testHtmlIsSupported(string $plain, string $marked): void
    {
        $with = self::render('', $marked);

        self::assertSame([], $with->warnings());
        self::assertNotSame(PdfInspector::contents(self::render('', $plain)->bytes()), PdfInspector::contents($with->bytes()));
    }

    public function testAlignPlacesBlockImages(): void
    {
        $image = '<img style="display:block;width:100px;height:40px" src="data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==">';
        $places = [];
        foreach (['<div align="left">', '<center>', '<div align="right">', '<div style="text-align:right">'] as $tag) {
            $bytes = Papyrus::html('<style>@page { size: 400px 300px; margin: 50px }</style>'.$tag.$image)->render()->bytes();
            preg_match('/\b75 0 0 30 (\S+) /', PdfInspector::contents($bytes)[0]['content'], $match);
            $places[] = (float) ($match[1] ?? -1);
        }

        self::assertSame([37.5, 112.5, 187.5, 37.5], $places);
    }

    /** @return iterable<string, array{0: string, 1: string, 2?: string}> CSS, part of the warning, body */
    public static function reported(): iterable
    {
        foreach (['text-shadow: none', 'word-spacing: 2px', 'font-variant: small-caps', 'hyphens: auto', 'tab-size: 4',
            'column-count: 2', 'flex-direction: column', 'gap: 4px', 'quotes: none',
            'text-overflow: ellipsis'] as $declaration) {
            $name = strstr($declaration, ':', true);
            yield $declaration => [".t { $declaration }", "Ignored unsupported CSS property \"$name\""];
        }
        foreach (['inline-flex', 'inline-grid', 'contents', 'flex', 'grid'] as $value) {
            yield "display: $value" => [".t { display: $value }", "Unsupported display value \"$value\""];
        }
        yield 'position: sticky' => ['.t { position: sticky; top: 0 }', 'position: sticky'];
        yield 'visibility: collapse' => ['.t { visibility: collapse }', 'treated as hidden'];
        yield 'table wider than the page' => ['', 'A table is wider than the space it has', '<table><tr><td>'.str_repeat('long', 60).'</table>'];
        foreach (['top', 'middle', 'bottom', 'text-top', 'text-bottom'] as $value) {
            yield "vertical-align: $value" => ["span { vertical-align: $value }", 'for "vertical-align"'];
        }
        yield 'overflow: hidden' => ['.t { overflow: hidden; height: 5px }', '"overflow" cuts nothing off'];
        yield 'revert-layer' => ['.t { color: revert-layer }', 'unsupported value "revert-layer"'];
        yield 'size on one side' => ['@page :left { size: A4 }', 'Ignored "size" in @page :left'];
        yield 'mixed min()' => ['.t { width: min(50%, 100px) }', 'mixing lengths and percentages'];
        yield 'color-mix()' => ['.t { color: color-mix(in srgb, red, blue) }', 'unsupported colour function'];
        yield 'counter(page) in ::before' => ['.t::before { content: counter(page) }', 'counter(page) works in page margin boxes only'];
        yield 'string() in ::before' => ['.t::before { content: string(x) }', 'Ignored unsupported function string()'];
        foreach (['first-line', 'first-letter', 'marker'] as $pseudo) {
            yield "::$pseudo" => [".t::$pseudo { color: red }", "Ignored unsupported pseudo-element \"::$pseudo\""];
        }
        foreach (['supports (display: block) {}', 'keyframes k {}', 'container (width > 1px) {}', 'import "x.css";'] as $rule) {
            $name = strtok($rule, ' ');
            yield "@$name" => ["@$rule", "Ignored unsupported at-rule @$name"];
        }
        yield '@page :blank' => ['@page :blank { margin: 0 }', 'Ignored unsupported page selector'];
        yield '@page marks' => ['@page { marks: crop }', 'Ignored unsupported @page property "marks"'];
        yield '@page bleed' => ['@page { bleed: 3mm }', 'Ignored unsupported @page property "bleed"'];
        foreach (['iframe', 'video', 'audio', 'canvas', 'object', 'textarea', 'button', 'progress', 'meter', 'select', 'svg', 'math'] as $name) {
            yield "<$name>" => ['', "Unsupported element <$name>", "<$name></$name>"];
        }
        foreach (['input', 'embed'] as $name) {
            yield "<$name>" => ['', "Unsupported element <$name>", "<$name>"];
        }
        yield 'GIF image' => ['', 'GIF images are not supported', '<img src="data:image/gif;base64,R0lGODlhAQABAAAAACw=">'];
        yield 'remote image' => ['', 'file access is disabled', '<img src="https://example.com/a.png">'];
        yield 'relative link' => ['', 'no base URL was given', '<a href="page.html">a</a>'];
    }

    #[DataProvider('reported')]
    public function testIsIgnoredWithAWarning(string $css, string $warning, string $body = self::BODY): void
    {
        self::assertStringContainsString($warning, implode("\n", self::render($css, $body)->warnings()));
    }

    /** Properties that only matter on a screen are left out without a word. */
    public function testScreenOnlyPropertiesAreSilent(): void
    {
        $result = self::render('.t { cursor: pointer; transition: none; animation: none; outline: 1px solid; user-select: none;'
            .' pointer-events: none; scroll-behavior: smooth; will-change: transform; -webkit-anything: 1 }', self::BODY);

        self::assertSame([], $result->warnings());
    }

    public function testRulesForAUserOrAScreenNeverMatchAndAreNotReported(): void
    {
        $plain = self::render('', self::BODY);
        $result = self::render('.t:hover, .t:focus { color: red } @media screen { .t { color: red } } ::selection { color: red }', self::BODY);

        self::assertSame([], $result->warnings());
        self::assertSame(PdfInspector::contents($plain->bytes()), PdfInspector::contents($result->bytes()));
    }

    private static function render(string $css, string $body): PdfResult
    {
        return Papyrus::html('<!DOCTYPE html><style>'.self::PAGE.$css.'</style><body>'.$body)
            ->created(new \DateTimeImmutable('2025-01-01T00:00:00Z'))
            ->render();
    }
}
