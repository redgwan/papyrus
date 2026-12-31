<?php

declare(strict_types=1);

namespace Papyrus\Tests\Unit\Paged;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

/** The named cases of docs/adr/0025-footnotes.md. Their numbers are those of its test plan. */
final class FootnotesTest extends FootnoteTestCase
{
    /**
     * @param  list<string>  $expected  the lines of each page, each with its top
     * @param  list<string>  $warnings
     */
    #[Test]
    #[DataProvider('documents')]
    public function notes_stand_at_the_bottom_of_the_page_of_their_call(string $html, int $height, array $expected, int $width = 200, array $warnings = []): void
    {
        $pages = array_map(static fn (array $lines): string => implode(' | ', $lines), $this->pages($html, $height, $width));

        self::assertSame($expected, $pages);
        self::assertSame($warnings, $this->warnings->all());
    }

    /** @return iterable<string, array{0: string, 1: int, 2: list<string>, 3?: int, 4?: list<string>}> HTML, page height, pages, width, warnings */
    public static function documents(): iterable
    {
        yield '1 one' => ['<p>aaaa<span class=f>note</span> bbb</p>', 100, ['0 aaaa1 bbb | 90 1. note']];
        yield '2 three in order' => ['<p>a<span class=f>x</span></p><p>b<span class=f>y</span></p><p>c<span class=f>z</span></p>', 100, ['0 a1 | 10 b2 | 20 c3 | 70 1. x | 80 2. y | 90 3. z']];
        yield '3 two in one line' => ['<p>a<span class=f>x</span> b<span class=f>y</span></p>', 100, ['0 a1 b2 | 80 1. x | 90 2. y']];
        yield '4 styled area' => ['<style>@page{@footnote{margin:3px 10px 4px;border:2px solid;padding:5px 6px 7px;background:red}}</style><p>a<span class=f>x</span></p>', 100, ['0 a1 | 77 1. x']];
        yield '5 no notes' => ['<p>a</p>', 100, ['0 a']];
        yield '6 cjk' => ['<p>漢字漢字漢字<span class=f>x</span>漢</p>', 100, ['0 漢字漢字漢 | 10 字1漢 | 90 1. x'], 60];
        yield '6b cjk space' => ['<p>漢字漢字漢 <span class=f>x</span>漢</p>', 100, ['0 漢字漢字 | 10 漢 1漢 | 90 1. x'], 60];
        yield '7 p in note' => ['<div>a<span class=f><p>x</p><p>y</p></span></div>', 100, ['0 a1 | 80 1. x | 90 y']];
        yield '8 styled' => ['<style>::footnote-call{content:\'(\' counter(footnote,upper-roman) \')\'} ::footnote-marker{content:counter(footnote,bengali) \' \'}</style><p>a<span class=f>x</span></p>', 100, ['0 a(I) | 90 ১ x']];
        yield '9 none' => ['<style>::footnote-call{content:none}</style><p>a<span class=f>x</span> b</p><p><span class=f>y</span></p>', 100, ['0 a b | 80 1. x | 90 2. y']];
        yield '10 a list first' => ['<div>a<span class=f><ul style="padding-left:20px"><li>l<li>m</ul></span></div>', 100, ['0 a1 | 70 1. | 80 l | 90 m']];
        yield '10 table list' => ['<div>a<span class=f><table><tr><td>t<td>u</table><ul style="padding-left:20px"><li>l</ul></span></div>', 100, ['0 a1 | 70 1. | 80 tu | 90 l']];
        yield '11 last line only without' => ['<p>a</p><p>b</p><p>c</p><p>d<span class=f>x</span></p>', 50, ['0 a | 10 b | 20 c', '0 d1 | 40 1. x']];
        yield '12 a note that can be split' => ['<p>a</p><p>b</p><p>c</p><p>d<span class=f>x<br>y<br>z</span></p>', 60, ['0 a | 10 b | 20 c | 30 d1 | 50 1. x', '40 y | 50 z']];
        yield '13 three lines' => ['<style>.f{orphans:2;widows:2}</style><p>a</p><p>b</p><p>c<span class=f>x<br>y<br>z</span></p><p>d</p>', 60, ['0 a | 10 b', '0 c1 | 10 d | 30 1. x | 40 y | 50 z']];
        yield '13b four lines' => ['<style>.f{orphans:2;widows:2}</style><p>a</p><p>b</p><p>c<span class=f>x<br>y<br>z<br>w</span></p><p>d</p>', 60, ['0 a | 10 b | 20 c1 | 40 1. x | 50 y', '0 d | 40 z | 50 w']];
        yield '14 over three pages' => ['<p>a<span class=f>1<br>2<br>3<br>4<br>5<br>6<br>7<br>8<br>9<br>10</span></p><p>b</p><p>c</p><p>d</p><p>e</p><p>f</p>', 60, ['0 a1 | 20 1. 1 | 30 2 | 40 3 | 50 4', '0 b | 20 5 | 30 6 | 40 7 | 50 8', '0 c | 10 d | 20 e | 40 9 | 50 10', '0 f']];
        yield '15 next call waits' => ['<p>a<span class=f>1<br>2<br>3<br>4<br>5<br>6<br>7<br>8<br>9<br>10</span></p><p>b<span class=f>x</span></p><p>c</p>', 60, ['0 a1 | 20 1. 1 | 30 2 | 40 3 | 50 4', '10 5 | 20 6 | 30 7 | 40 8 | 50 9', '0 b2 | 10 c | 40 10 | 50 2. x']];
        yield '15 text goes on beside the note' => ['<p>a<span class=f>1<br>2<br>3<br>4<br>5<br>6<br>7<br>8<br>9<br>10</span></p><p>b</p><p>c<span class=f>x</span></p><p>d</p>', 60, ['0 a1 | 20 1. 1 | 30 2 | 40 3 | 50 4', '0 b | 20 5 | 30 6 | 40 7 | 50 8', '0 c2 | 10 d | 30 9 | 40 10 | 50 2. x']];
        yield '16 higher than page at top' => ['<p>a<span class=f>1<br>2<br>3<br>4<br>5<br>6<br>7<br>8</span></p><p>b</p>', 40, ['0 a1 | 10 b | 30 1. 1', '10 2 | 20 3 | 30 4', '10 5 | 20 6 | 30 7', '30 8']];
        yield '17 more notes than room' => ['<p>a<span class=f>1</span> b<span class=f>2</span> c<span class=f>3</span> d<span class=f>4</span> e<span class=f>5</span></p><p>b</p>', 50, ['0 a1 b2 c3 d4 e5 | 20 1. 1 | 30 2. 2 | 40 3. 3', '0 b | 30 4. 4 | 40 5. 5'], 200, ['A footnote begins on the page after its call, as there was no room for it']];
        yield '18 left at the end' => ['<p>a<span class=f>1<br>2<br>3<br>4<br>5<br>6<br>7<br>8<br>9</span></p>', 50, ['0 a1 | 20 1. 1 | 30 2 | 40 3', '10 4 | 20 5 | 30 6 | 40 7', '30 8 | 40 9']];
        yield '19 max-height' => ['<style>@page{@footnote{max-height:25%}}</style><p>a<span class=f>1<br>2<br>3<br>4<br>5<br>6</span></p><p>b</p><p>c</p><p>d</p><p>e</p><p>f</p><p>g</p><p>h</p><p>i</p>', 80, ['0 a1 | 10 b | 20 c | 30 d | 40 e | 60 1. 1 | 70 2', '0 f | 10 g | 20 h | 30 i | 60 3 | 70 4', '60 5 | 70 6']];
        yield '19b many' => ['<style>@page{@footnote{max-height:25%}}</style><p>a<span class=f>1</span></p><p>b<span class=f>2</span></p><p>c<span class=f>3</span></p><p>d<span class=f>4</span></p><p>e<span class=f>5</span></p><p>f</p>', 80, ['0 a1 | 10 b2 | 60 1. 1 | 70 2. 2', '0 c3 | 10 d4 | 60 3. 3 | 70 4. 4', '0 e5 | 10 f | 70 5. 5']];
        yield '20 widows pull a call back' => ['<style>p{widows:2;orphans:2}</style><p>a<br>b<br>c<br>d<span class=f>x</span><br>e</p>', 60, ['0 a | 10 b | 20 c', '0 d1 | 10 e | 50 1. x']];
        yield '21 heading' => ['<p>a</p><p>b</p><h1>H<span class=f>h</span></h1><p>c<span class=f>x</span></p><p>d</p>', 60, ['0 a | 10 b', '0 H1 | 10 c2 | 20 d | 40 1. h | 50 2. x']];
        yield '22 avoid' => ['<p>a</p><div style="break-inside:avoid"><p>b</p><p>c</p><p>d<span class=f>x</span></p></div>', 60, ['0 a | 10 b | 20 c | 30 d1 | 50 1. x']];
        yield '22b avoid never' => ['<p>a</p><div style="break-inside:avoid"><p>b</p><p>c</p><p>d</p><p>e</p><p>f<span class=f>x</span></p></div>', 60, ['0 a', '0 b | 10 c | 20 d | 30 e', '0 f1 | 50 1. x']];
        yield '23 forced break' => ['<p>a<span class=f>x</span></p><p style="break-before:page">b</p>', 60, ['0 a1 | 50 1. x', '0 b']];
        yield '24 line' => ['<style>.f{footnote-policy:line}</style><p>a<br>b<br>c<span class=f>x<br>y<br>z</span></p>', 60, ['0 a | 10 b', '0 c1 | 30 1. x | 40 y | 50 z']];
        yield '24b block' => ['<style>.f{footnote-policy:block}</style><p>a</p><p>b<br>c<span class=f>x<br>y<br>z</span></p>', 60, ['0 a', '0 b | 10 c1 | 30 1. x | 40 y | 50 z']];
        yield '24c line top' => ['<style>.f{footnote-policy:line}</style><p>a<span class=f>x<br>y<br>z</span></p>', 40, ['0 a1 | 20 1. x | 30 y', '30 z']];
        yield '24d block top' => ['<style>.f{footnote-policy:block}</style><p>b<br>c<span class=f>x<br>y<br>z<br>w</span></p>', 60, ['0 b | 10 c1 | 30 1. x | 40 y | 50 z', '50 w']];
        yield '25 image' => ['<p>a<span class=f>1<br>2<br>3<br>4<br>5<br>6<br>7<br>8<br>9</span></p><div style="height:45px;break-inside:avoid">i</div><p>b</p>', 60, ['0 a1 | 20 1. 1 | 30 2 | 40 3 | 50 4', '10 5 | 20 6 | 30 7 | 40 8 | 50 9', '0 i | 45 b']];
        yield '26 two cells' => ['<table><tr><td>a<span class=f>x</span><td>b<span class=f>y</span></table><p>c</p><p>d</p><p>e</p>', 60, ['0 a1b2 | 10 c | 20 d | 40 1. x | 50 2. y', '0 e']];
        yield '27 split row' => ['<table><tr><td>a<br>b<br>c<br>d<br>e<span class=f>x</span><td>f<span class=f>y</span><br>g</table>', 60, ['0 a | 10 b | 20 c | 30 d | 0 f2 | 10 g | 50 2. y', '0 e1 | 50 1. x']];
        yield '28 rowspan' => ['<table><tr><td rowspan=2>a<br>b<br>c<br>d<span class=f>x</span><td>e<span class=f>y</span><tr><td>f<br>g</table>', 60, ['0 a e2 | 50 2. y', '0 b | 10 c | 20 d1 | 0 f | 10 g | 50 1. x']];
        yield '29 header' => ['<table><thead><tr><td>H<span class=f>h</span></thead><tr><td>a<tr><td>b<tr><td>c<tr><td>d<tr><td>e<span class=f>x</span></table>', 60, ['0 H1 | 10 a | 20 b | 30 c | 50 1. h', '0 H1 | 10 d | 20 e2 | 50 2. x']];
        yield '30 a footer with a long note' => ['<table><tfoot><tr><td>F<span class=f>1<br>2<br>3<br>4<br>5<br>6<br>7<br>8<br>9<br>10</span></tfoot><tr><td>a<tr><td>b<tr><td>c<tr><td>d<tr><td>e<tr><td>f<tr><td>g<tr><td>h</table>', 80, ['0 a | 10 b | 20 c | 30 d | 40 F1 | 70 1. 1', '10 2 | 20 3 | 30 4 | 40 5 | 50 6 | 60 7 | 70 8', '0 e | 10 f | 20 g | 30 h | 40 F1 | 60 9 | 70 10']];
        yield '30 footer' => ['<table><tfoot><tr><td>F<span class=f>n</span></tfoot><tr><td>a<tr><td>b<tr><td>c<tr><td>d<tr><td>e</table>', 60, ['0 a | 10 b | 20 F1 | 50 1. n', '0 c | 10 d | 20 e | 30 F1']];
        yield '31 nested' => ['<table><tr><td>a<td><table><tr><td>b<span class=f>x</span><tr><td>c<tr><td>d<tr><td>e<span class=f>y</span></table></table>', 60, ['0 ab1 | 10 c | 20 d | 50 1. x', '0 e2 | 50 2. y']];
        yield '32 header' => ['<table><thead><tr><td>H<br>I</thead><tr><td>a<tr><td>b<span class=f>1<br>2<br>3<br>4<br>5<br>6<br>7<br>8<br>9<br>10<br>11</span><tr><td>c<tr><td>d<tr><td>e</table>', 90, ['0 H | 10 I | 20 a | 30 b1 | 40 c | 50 d | 60 e | 80 1. 1', '10 2 | 20 3 | 30 4 | 40 5 | 50 6 | 60 7 | 70 8 | 80 9', '70 10 | 80 11']];
        yield '33 float' => ['<div style="float:left;width:50px">f<br>g<span class=f>x</span></div><p>a</p><p>b</p><p>c</p>', 80, ['0 f | 10 g1 | 0 a | 10 b | 20 c | 70 1. x']];
        yield '34 a float that moves on' => ['<p>a</p><p>b</p><p>c</p><div style="float:left;width:50px;break-inside:avoid">f<br>g<span class=f>x</span></div><p>d</p><p>e</p>', 60, ['0 a | 10 b | 20 c | 30 d', '0 f | 10 g1 | 0 e | 50 1. x']];
        yield '35 a page of notes only counts' => ['<style>@page{@bottom-left{content:counter(page) "/" counter(pages);font-size:10px;line-height:10px} margin-bottom:10px}</style><p>a<span class=f>1<br>2<br>3<br>4<br>5</span></p>', 40, ['0 a1 | 20 1. 1 | 30 1/3', '10 2 | 20 3 | 30 2/3', '10 4 | 20 5 | 30 3/3']];
        yield '38 another max-height on the first page' => ['<style>@page :first{@footnote{max-height:20px}}</style><p>a<span class=f>1<br>2<br>3<br>4<br>5<br>6<br>7</span></p>', 80, ['0 a1 | 60 1. 1 | 70 2', '30 3 | 40 4 | 50 5 | 60 6 | 70 7']];
        yield '39 the page of a target in a note' => ['<style>i{font-style:normal} i::after{content:target-counter(attr(data-t),page)}</style><p><i data-t="#t">see </i>a<span class=f>1<br>2<br>3<br><b id=t>4</b><br>5</span></p>', 40, ['0 see 2a1 | 20 1. 1 | 30 2', '10 3 | 20 4 | 30 5']];
        yield '42 numbers per page' => ['<style>@page { counter-reset: footnote }</style><p>a<span class=f>x</span></p><p>b<span class=f>y</span></p><p>c<span class=f>z</span></p><p>d<span class=f>w</span></p>', 60, ['0 a1 | 10 b2 | 40 1. x | 50 2. y', '0 c1 | 10 d2 | 40 1. z | 50 2. w']];
        yield '43 ::before note' => ['<style>.g::before{content:"q";float:footnote}</style><p class=g>a</p>', 100, ['0 qa'], 200, ['Footnotes work in the text of the document only: in a header, a footer, a running element or a ::before or ::after, their text is printed in place']];
        yield '43 body' => ['<body class=f><p>x</p>', 100, ['0 x'], 200, ['Ignored "float: footnote" on the body']];
        yield '43 forced' => ['<div>a<span class=f>x<p style="break-before:page;string-set:s content()">y</p></span></div>', 100, ['0 a1 | 80 1. x | 90 y'], 200, ['Ignored a page break in a footnote', 'Ignored "string-set" and "position: running()" in a footnote']];
        yield '43 inline' => ['<p>a<span class=f style="footnote-display:inline">x</span></p>', 100, ['0 a1 | 90 1. x'], 200, ['"footnote-display: inline" is not supported: each footnote stands on a line of its own']];
        yield '43 inner decl' => ['<style>@page{@footnote{color:red;width:3px;float:bottom}}</style><p>a<span class=f>x</span></p>', 100, ['0 a1 | 90 1. x'], 200, ['Ignored unsupported @footnote property "color"', 'Ignored unsupported @footnote property "width"']];
        yield '43 nested' => ['<p>a<span class=f>x<span class=f>in</span> y</span></p>', 100, ['0 a1 | 90 1. x in y'], 200, ['A footnote inside a footnote is printed in the text of the outer one']];
        yield '43 none' => ['<p>a<span class=f style="display:none">x</span>b<span class=f>y</span></p>', 100, ['0 ab1 | 90 1. y']];
        yield '43 running' => ['<style>.r{position:running(r)} @page{margin-top:20px;@top-left{content:element(r)}}</style><p class=r>R<span class=f>n</span></p><p>a</p>', 100, ['20 a | 5 R n'], 200, ['Footnotes work in the text of the document only: in a header, a footer, a running element or a ::before or ::after, their text is printed in place']];
        yield '43 table part' => ['<table><tr><td class=f>x</table>', 100, ['0 x'], 200, ['Ignored "float: footnote" on the root element or a part of a table']];
        yield '43 width' => ['<style>@page :left{@footnote{padding-left:20px}}</style><p>a<span class=f>x</span></p><p style="break-before:page">b<span class=f>y</span></p>', 60, ['0 a1 | 50 1. x', '0 b2 | 50 2. y'], 200, ['@footnote must give the notes the same width on every page; its left and right margins, borders and padding were kept as on other pages']];
        yield '45 baseline' => ['<table><tr><td>a<br>b<br>c<br>d<td style="vertical-align:baseline;font-size:20px;line-height:20px">m<span class=f style="font-size:10px;line-height:10px">x</span></table><p>p<span class=f>y</span></p>', 60, ['0 a | 10 b | 20 c | 30 d | 0 m | 8 1 | 50 1. x', '0 p2 | 50 2. y']];
        yield '45 bottom' => ['<table><tr><td>a<br>b<br>c<br>d<td style="vertical-align:bottom">m<span class=f>x</span></table><p>p<span class=f>y</span></p>', 60, ['0 a | 10 b | 20 c | 30 dm1 | 50 1. x', '0 p2 | 50 2. y']];
        yield '45 collapsed' => ['<table style="border-collapse:collapse"><tr><td style="border:2px solid">a<span class=f>x</span><tr><td style="border:2px solid">b<span class=f>y</span><tr><td style="border:2px solid">c<span class=f>z</span></table>', 60, ['2 a1 | 14 b2 | 40 1. x | 50 2. y', '2 c3 | 50 3. z']];
        yield '45 middle' => ['<table><tr><td>a<br>b<br>c<td style="vertical-align:middle">m<span class=f>x</span></table><p>p<span class=f>y</span></p>', 60, ['0 a | 10 b | 20 c | 10 m1 | 50 1. x', '0 p2 | 50 2. y']];
        yield '47 cell clear' => ['<table><thead><tr><td>H</thead><tr><td><div style="float:left;width:50px">f<br>g<span class=f>x</span></div><p style="clear:both">p</p><p>q<span class=f>y</span></p></table>', 60, ['10 f | 20 g1 | 0 H | 30 p | 50 1. x', '0 H | 10 q2 | 50 2. y']];
        yield '47 cell float avoid' => ['<table><thead><tr><td>H</thead><tr><td>a<br>b<br>c<div style="float:left;width:50px;break-inside:avoid">f<span class=f>x</span><br>g</div><br>p</table>', 60, ['0 H | 10 a | 20 b | 30 c', '10 f1 | 20 g | 0 H | 10 p | 50 1. x']];
        yield '47 cell float first' => ['<table><thead><tr><td>H</thead><tr><td><div style="float:left;width:50px">a<span class=f>x</span><br>b<br>c<br>d<br>e</div>p</table>', 60, ['10 a1 | 20 b | 30 c | 0 H | 10 p | 50 1. x', '10 d | 20 e | 0 H']];
        yield '47 cell float splits' => ['<table><thead><tr><td>H</thead><tr><td><div style="float:left;width:50px">a<br>b<br>c<br>d<br>e<br>f<span class=f>x</span><br>g</div>p</table>', 60, ['10 a | 20 b | 30 c | 40 d | 50 e | 0 H | 10 p', '10 f1 | 20 g | 0 H | 50 1. x']];
        yield '47 clear' => ['<div style="float:left;width:50px">f<br>g<span class=f>x</span></div><p style="clear:both">p</p><p>q<span class=f>y</span></p>', 60, ['0 f | 10 g1 | 20 p | 50 1. x', '0 q2 | 50 2. y']];
        yield '47 float avoid' => ['<p>a</p><p>b</p><p>c</p><div style="float:left;width:50px;break-inside:avoid">f<span class=f>x</span><br>g</div><p>p</p>', 60, ['0 a | 10 b | 20 c | 30 p', '0 f1 | 10 g | 50 1. x']];
        yield '47 float splits first' => ['<div style="float:left;width:50px">a<span class=f>x</span><br>b<br>c<br>d<br>e<br>f</div><p>p</p>', 60, ['0 a1 | 10 b | 20 c | 30 d | 0 p | 50 1. x', '0 e | 10 f']];
        yield '47 float splits later' => ['<div style="float:left;width:50px">a<br>b<br>c<br>d<br>e<br>f<span class=f>x</span><br>g</div><p>p</p><p>q</p>', 60, ['0 a | 10 b | 20 c | 30 d | 40 e | 0 p | 10 q', '0 f1 | 10 g | 50 1. x']];
        yield 'a float in a note' => ['<p>a<span class=f><i style="float:left">F</i>x</span></p>', 100, ['0 a1 | 90 F1. x']];
        yield 'an image as a note' => ['<p>a<img class=f style="width:10px;height:30px" src="data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII="></p>', 100, ['0 a1 | 90 1.']];
        yield 'numbers per chapter' => ['<style>h1{counter-reset:footnote}</style><h1>A</h1><p>a<span class=f>x</span>b<span class=f>y</span></p><h1>B</h1><p>c<span class=f>z</span></p>', 100, ['0 A | 10 a1b2 | 20 B | 30 c1 | 70 1. x | 80 2. y | 90 1. z']];
        yield 'right to left' => ['<p dir=rtl>אב<span class=f>גד</span> הו</p>', 100, ['0 הו1אב | 90 גד. 1'], 100];
        yield 'symbols' => ['<style>::footnote-call{content:counter(footnote,symbols("*" "+"))} ::footnote-marker{content:counter(footnote,symbols(cyclic "*" "+")) " "}</style><p>a<span class=f>x</span>b<span class=f>y</span>c<span class=f>z</span></p>', 100, ['0 a*b+c** | 70 * x | 80 + y | 90 * z']];
    }
}
