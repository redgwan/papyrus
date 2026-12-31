<?php

declare(strict_types=1);

namespace Papyrus\Tests\EndToEnd;

use Papyrus\Document;
use Papyrus\PageNumbering;
use Papyrus\Papyrus;
use Papyrus\PdfResult;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** Named pages, blank pages and pages of different size, read back from the PDF. */
final class NamedPagesTest extends TestCase
{
    /** Pages of 200 by 200 with margins of 20; those named wide are 400 wide. */
    private const string CSS = '@page { size: 200px 200px; margin: 20px } @page wide { size: 400px 200px }
        body, p, h1 { margin: 0; font-size: 10px; line-height: 20px; font-weight: normal } .w { page: wide } .n { page: narrow }';

    protected function setUp(): void
    {
        if (! PdfInspector::has('pdftotext')) {
            self::markTestSkipped('pdftotext is not installed');
        }
    }

    /** @return iterable<string, array{string, list<string>}> body, and the pages: w for wide, then the words */
    public static function names(): iterable
    {
        yield 'one after another' => ['<p>a<p class=w>b<p class=w>c<p>d', ['a', 'w b c', 'd']];
        yield 'on the first page' => ['<p class=w>a<p>b', ['w a', 'b']];
        yield 'on the body' => ['<style>body { page: wide }</style><p>a<p class=n>b', ['w a', 'b']];
        yield 'of the parent' => ['<div class=w><p>a</p><p>b</p></div><p>c', ['w a b', 'c']];
        yield 'another one inside' => ['<div class=w><p>a</p><p class=n>b</p><p>c</p></div>', ['w a', 'b', 'w c']];
        yield 'deep inside' => ['<div><div><p>a</p><div><div><p class=w>b</p></div></div></div></div><p>c', ['a', 'w b', 'c']];
        yield 'the first child' => ['<p>a</p><div class=n><p class=w>b</p><p>c</p></div>', ['a', 'w b', 'c']];
        yield 'the last child' => ['<div><p>a</p><p class=w>b</p></div><p class=w>c</p>', ['a', 'w b c']];
        yield 'page: auto' => ['<div class=w><p style="page:auto">a</p></div>', ['w a']];
        yield 'names have cases' => ['<p style="page:Wide">a<p class=w>b', ['a', 'w b']];
        yield 'with a break of its own' => ['<p>a<p class=w style="break-before:page">b', ['a', 'w b']];
        yield 'against break-inside and break-after: avoid' => ['<div style="break-inside:avoid"><p style="break-after:avoid">a</p><p class=w>b</p></div>', ['a', 'w b']];
        yield 'over several pages' => ['<p>a</p><div class=w>'.str_repeat('<p>b</p>', 10).'</div>', ['a', 'w b b b b b b b b', 'w b b']];
        yield 'a table' => ['<p>a<table class=w><tr><td>b<td>c</table><p>d', ['a', 'w b c', 'd']];
        yield 'a table with a caption' => ['<p>a<table class=w><caption>t</caption><tr><td>b<td>c</table><p>d', ['a', 'w t b c', 'd']];
        yield 'a row' => ['<table><thead><tr><th>h<tbody><tr><td>a<tr class=w><td>b<tr><td>c</table>', ['h a', 'w h b', 'h c']];
        yield 'row groups' => ['<table><tbody class=w><tr><td>a<tr><td>b<tbody><tr><td>c</table>', ['w a b', 'c']];
        yield 'inline text' => ['<p>a <b class=w>b</b> c', ['a b c']];
        yield 'an inline-start float' => ['<p>a<div class=w style="float:left">b</div><p>c', ['b a c']];
        yield 'list items' => ['<ul style="list-style:none;padding:0"><li>a<li class=w>b</ul>', ['a', 'w b']];
        yield 'an image' => ['<p>a</p><img class=w style="display:block;width:10px;height:10px" src="data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg=="><p>b', ['a', 'w ', 'b']];
        yield 'a percentage height' => ['<p>a</p><div class=w style="height:100%">b</div><p>c', ['a', 'w b', 'c']];
        yield 'a name no rule is about' => ['<p>a<p style="page:other">b', ['a', 'b']];
    }

    /** @param list<string> $pages */
    #[Test]
    #[DataProvider('names')]
    public function a_page_ends_where_the_name_changes(string $body, array $pages): void
    {
        self::assertSame($pages, self::pages(self::render($body)));
    }

    /** @return iterable<string, array{string, list<string>}> */
    public static function sides(): iterable
    {
        yield 'right after one page' => ['<p>a<p style="break-before:right">b', ['a', 'BLANK', 'b']];
        yield 'left after one page' => ['<p>a<p style="break-before:left">b', ['a', 'b']];
        yield 'recto and verso' => ['<p>a<p style="break-before:recto">b<p style="break-before:verso">c<p style="break-before:verso">d', ['a', 'BLANK', 'b', 'c', 'BLANK', 'd']];
        yield 'break-after' => ['<p style="break-after:right">a<p>b', ['a', 'BLANK', 'b']];
        yield 'the old name' => ['<p style="page-break-after:right">a<p style="page-break-before:left">b', ['a', 'b']];
        yield 'before wins over after' => ['<p style="break-after:left">a<p style="break-before:right">b', ['a', 'BLANK', 'b']];
        yield 'the innermost wins before' => ['<p>a<div style="break-before:left"><div style="break-before:right">b</div></div>', ['a', 'BLANK', 'b']];
        yield 'the outermost wins after' => ['<div style="break-after:right"><div style="break-after:left">a</div></div><p>b', ['a', 'BLANK', 'b']];
        yield 'page asks for no side' => ['<p style="break-after:right">a<p style="break-before:page">b', ['a', 'BLANK', 'b']];
        yield 'the first page may be a left one' => ['<p style="break-before:left">a<p style="break-before:right">b', ['a', 'b']];
        yield 'nothing after the last' => ['<p>a<p style="break-after:right">b', ['a b']];
        yield 'a row' => ['<table><tr><td>a<tr style="break-before:right"><td>b</table>', ['a', 'BLANK', 'b']];
        yield 'after a row' => ['<table><tr style="break-after:right"><td>a<tr><td>b</table>', ['a', 'BLANK', 'b']];
        yield 'a row group' => ['<table><tbody><tr><td>a<tbody style="break-before:right"><tr><td>b</table>', ['a', 'BLANK', 'b']];
        yield 'inherited' => ['<div style="break-before:right"><p>a</p><p style="break-before:inherit">b</p></div>', ['a', 'BLANK', 'b']];
        yield 'the blank page has the name of the next' => ['<p>a<p class=w style="break-before:right">b', ['a', 'w BLANK', 'w b']];
        yield 'with a forced break inside a float' => ['<p>a</p><div style="float:left"><p>f</p><p style="break-before:right">g</p></div><p>b', ['f a b', 'g']];
    }

    /** @param list<string> $pages */
    #[Test]
    #[DataProvider('sides')]
    public function a_break_to_a_side_may_leave_a_page_blank(string $body, array $pages): void
    {
        self::assertSame($pages, self::pages(self::render('<style>@page :blank { @top-left { content: "BLANK" } }</style>'.$body)));
    }

    #[Test]
    public function margins_and_margin_boxes_go_by_name_side_and_blankness(): void
    {
        $result = self::render('<style>
            @page { @bottom-left { content: counter(page) } } @page :left { margin-left: 10px; margin-right: 50px } @page :right { margin-left: 50px; margin-right: 10px }
            @page :blank { @bottom-left { content: none } @top-left { content: "blank" } } @page title { margin: 60px; @bottom-left { content: none } }
            @page wide:right { @top-left { content: "right" } } @page wide { @top-left { content: "wide" } }</style>
            <h1 style="page:title">T</h1><p>a</p><p class=w>b</p><div class=w>'.str_repeat('<p>c</p>', 8).'</div><p style="break-before:right">d<p>e');

        $pages = PdfInspector::pages($result->bytes());
        self::assertSame(['T', 'a 2', 'w b c c c c c c c right 3', 'w c wide 4', 'd e 5'], self::pages($result));
        self::assertSame([45.0, 7.5, 37.5, 7.5, 37.5], array_map(static fn (array $page): float => round($page['words'][0]['x0'], 1), $pages));
        self::assertSame(45.0, floor($pages[0]['words'][0]['y0'] / 5) * 5);
        self::assertSame([], $result->warnings());
    }

    /** Chapters, of which the first page is unlike the others though the text goes on from it. */
    #[Test]
    public function the_first_page_of_every_chapter_can_be_told_apart(): void
    {
        $chapter = static fn (string $title): string => "<div class=c><p>$title</p>".str_repeat('<p>x</p>', 5).'<p class=w>table</p><p>y</p><p style="break-before:page">z</p></div>';
        $result = self::render('<style>.c { page: c; break-before: right } @page c { @top-left { content: "later" } } @page c:blank { @top-left { content: "blank" } }
            @page :nth(1 of c) { margin-top: 100px; @top-left { content: "OPENING" } } @page :nth(3 of c) { @top-left { content: "third" } }</style>'.$chapter('A').$chapter('B'));

        $pages = ['OPENING', 'x x later', 'w table', 'y third', 'z later'];
        self::assertSame(['A x x x '.$pages[0], ...array_slice($pages, 1), 'blank', 'B x x x '.$pages[0], ...array_slice($pages, 1)], self::pages($result));
    }

    #[Test]
    public function a_small_book_has_a_page_of_every_kind(): void
    {
        $result = Papyrus::file(__DIR__.'/../Visual/documents/bangla-book.html')->render();
        $pages = PdfInspector::pages($result->bytes());

        self::assertSame([], $result->warnings());
        self::assertCount(11, $pages);
        $isWide = static fn (array $page): bool => $page['width'] > $page['height'];
        self::assertSame([8], array_keys(array_filter($pages, $isWide)), 'The table lies on its side');
        $last = static fn (int $page): string => $pages[$page]['words'] === [] ? '' : $pages[$page]['words'][count($pages[$page]['words']) - 1]['text'];
        self::assertSame(['১', '২', '৩', '৪', '৫'], array_map($last, range(6, 10)));
        self::assertSame(['হয়েছে', 'হয়েছে', 'হয়েছে'], array_map(static fn (string $text): string => \Normalizer::normalize($text) ?: '', array_map($last, [1, 3, 5])));
        // 17mm at the spine, 11mm at the outer edge.
        $left = static fn (int $page): float => min([INF, ...array_column($pages[$page]['words'], 'x0')]);
        self::assertEqualsWithDelta(17 * 72 / 25.4, $left(6), 1.0);
        self::assertEqualsWithDelta(11 * 72 / 25.4, $left(7), 1.0);
    }

    #[Test]
    public function headers_and_footers_fit_every_page(): void
    {
        $result = Papyrus::html('<style>'.self::CSS.' @page tiny { size: 200px 60px; margin: 20px }</style><p>a<p class=w>b<p style="page:tiny">c')
            ->header('<p style="text-align:right">H{page}</p>')->footer('<p>some words that need two lines on a narrow page {pages}</p>')->render();

        $pages = PdfInspector::pages($result->bytes());
        self::assertSame(['a H1 some words that need two lines on a narrow page 3', 'w b H2 some words that need two lines on a narrow page 3', 'c'], self::pages($result));
        $right = static fn (int $page): float => round(max([0.0, ...array_column($pages[$page]['words'], 'x1')]));
        self::assertEqualsWithDelta(135, $right(0), 1.0);
        self::assertEqualsWithDelta(285, $right(1), 1.0);
        self::assertSame(['Left out the header and footer on pages where they leave no room for content'], $result->warnings());
    }

    #[Test]
    public function a_page_can_be_turned(): void
    {
        $result = self::render('<style>@page wide { page-orientation: rotate-left }</style><p>a<p class=w>b');

        preg_match_all('~/Rotate (\d+)~', $result->bytes(), $matches);
        self::assertSame(['270'], $matches[1]);
        self::assertSame([], $result->warnings());
    }

    #[Test]
    public function numbers_strings_and_contents_reach_over_blank_pages(): void
    {
        $css = '<style>h1 { break-before: right; string-set: t content() } @page { @top-left { content: string(t) } @bottom-left { content: counter(page) } } @page :blank { @bottom-left { content: "-" } }
            .toc a::after { content: " " target-counter(attr(href), page) }</style>';
        $body = '<p class=toc><a href=#x>x</a> <a href=#y>y</a><h1 id=x class=c>X</h1><h1 id=y class=w>Y</h1>';

        self::assertSame(['x 3 y 5 1', '-', 'X X 3', 'w X -', 'w Y Y 5'], self::pages(self::render($css.$body)));
        self::assertSame(['x 1 y 3 1', '-', 'X X 1', 'w X -', 'w Y Y 3'], self::pages(self::render($css.'<style>.c { counter-reset: page 1 }</style>'.$body)));
        self::assertSame(
            ['x 1 y 3 1', '-', 'X X 1', 'w X -', 'w Y Y 3'],
            self::pages(self::document($css.$body)->pageNumbering(PageNumbering::frontAndChapters('.toc', '.c'))->render()),
        );
    }

    #[Test]
    public function watermarks_and_joined_documents_keep_every_size(): void
    {
        $result = self::document('<p>a<p class=w>b')->watermark('DRAFT')->prepend(self::document('<p class=w>before'))->append(self::document('<p>x<p style="break-before:right">after'))->render();

        self::assertSame(['w before D R A F T', 'a D R A F T', 'w b D R A F T', 'x D R A F T', 'D R A F T', 'after D R A F T'], self::pages($result));
        self::assertSame('', PdfInspector::has('qpdf') ? PdfInspector::check($result->bytes()) : '');
    }

    #[Test]
    public function only_what_stands_in_the_flow_of_the_page_chooses_one(): void
    {
        foreach (['<table><tr><td><p class=w>a</table>', '<table><thead class=w><tr><th>a<tbody><tr><td>b</table>', '<div style="float:left"><p class=w>a</div>'] as $body) {
            $result = self::render($body);
            self::assertSame(1, $result->pageCount());
            self::assertStringContainsString('Ignored "page" in a table cell', implode($result->warnings()));
        }
    }

    private static function document(string $body): Document
    {
        return Papyrus::html('<style>'.self::CSS.'</style>'.$body);
    }

    private static function render(string $body): PdfResult
    {
        return self::document($body)->render();
    }

    /** @return list<string> the words of each page, after a w for a wide one */
    private static function pages(PdfResult $result): array
    {
        return array_map(
            static fn (array $page): string => ($page['width'] > 200 ? 'w ' : '').implode(' ', array_column($page['words'], 'text')),
            PdfInspector::pages($result->bytes()),
        );
    }
}
