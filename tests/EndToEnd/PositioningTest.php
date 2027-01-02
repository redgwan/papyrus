<?php

declare(strict_types=1);

namespace Papyrus\Tests\EndToEnd;

use Papyrus\Limits;
use Papyrus\Papyrus;
use Papyrus\PapyrusException;
use Papyrus\PdfResult;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * position and inline-block, with places read back from the PDF. The page area is 300 × 200px at
 * 50px from the corner; places below are in CSS pixels of the page area, whole lines 20px high.
 */
final class PositioningTest extends TestCase
{
    private const string PAGE = '<style>@page { size: 400px 300px; margin: 50px } body { margin: 0; font-size: 10px; line-height: 20px }
        p { margin: 0 } td { padding: 0 } table { border-spacing: 0 }</style>';

    protected function setUp(): void
    {
        if (! PdfInspector::has('pdftotext')) {
            self::markTestSkipped('pdftotext is not installed');
        }
    }

    /** @return iterable<string, array{string, array<string, array{int, int, int}>}> page, left and line of words */
    public static function places(): iterable
    {
        $block = static fn (string $inside): string => '<div style="position:relative;width:200px;height:100px;margin-left:40px">'.$inside.'</div>';
        yield 'top and left' => [$block('<div style="position:absolute;top:40px;left:30px">A</div>'), ['A' => [1, 70, 40]]];
        yield 'bottom and right' => [$block('<div style="position:absolute;bottom:0;right:0;width:50px">A</div>'), ['A' => [1, 190, 80]]];
        yield 'percentages' => [$block('<div style="position:absolute;top:40%;left:10%">A</div>'), ['A' => [1, 60, 40]]];
        yield 'auto margins centre' => [$block('<div style="position:absolute;inset:0;margin:auto;width:60px;height:20px">A</div>'), ['A' => [1, 110, 40]]];
        yield 'static position' => [$block('a<br><div style="position:absolute">A</div>'), ['A' => [1, 40, 20]]];
        yield 'the page without a positioned ancestor' => ['<p>a</p><div style="position:absolute;bottom:0;left:100px">A</div>', ['A' => [1, 100, 180]]];
        yield 'relative block' => ['<p style="position:relative;top:20px;left:50px">A</p><p>B</p>', ['A' => [1, 50, 20], 'B' => [1, 0, 20]]];
        yield 'relative inline' => ['<p><span style="position:relative;top:40px;left:100px">A</span></p>', ['A' => [1, 100, 40]]];
        yield 'relative row' => ['<table><tr style="position:relative;top:40px;left:100px"><td>A</td></tr></table>', ['A' => [1, 100, 40]]];
        yield 'absolute in a cell' => ['<table><tr><td style="position:relative;width:200px;height:60px">a<div style="position:absolute;bottom:0;left:50px">A</div></td></tr></table>', ['A' => [1, 50, 40]]];
        yield 'on the second page' => ['<div style="position:absolute;top:220px;left:10px">A</div><p>a</p>', ['A' => [2, 10, 20]]];
        yield 'with a containing block over two pages' => [
            str_repeat('<p>a</p>', 8).'<div style="position:relative">'.str_repeat('<p>b</p>', 4).'<div style="position:absolute;bottom:0;left:100px">A</div></div>',
            ['A' => [2, 100, 20]],
        ];
        yield 'a table row does not contain' => ['<table style="margin-left:40px"><tr style="position:relative"><td style="height:60px">a<div style="position:absolute;top:100px;left:0">A</div></td></tr></table>', ['A' => [1, 0, 100]]];
        yield 'an inline-block' => ['<p>a <span style="display:inline-block;width:100px;margin-left:10px">A</span> B</p>', ['A' => [1, 18, 0], 'B' => [1, 120, 0]]];
        yield 'inline-blocks that wrap' => ['<div><span style="display:inline-block;width:200px">A</span> <span style="display:inline-block;width:200px">B</span></div>', ['A' => [1, 0, 0], 'B' => [1, 0, 20]]];
        yield 'an inline-block on the next page' => [str_repeat('<p>a</p>', 9).'<p><span style="display:inline-block">A<br>C</span></p>', ['A' => [2, 0, 0], 'C' => [2, 0, 20]]];
        yield 'an inline-table' => ['<p>a <span style="display:inline-table"><span style="display:table-row"><span style="display:table-cell">A</span></span></span></p>', ['A' => [1, 8, 0]]];
        yield 'an inline-table, with the baseline of its first row' => [
            '<p><span style="display:inline-block;width:20px">a</span><span style="display:inline-table"><span style="display:table-row"><span style="display:table-cell">A</span></span>'
                .'<span style="display:table-row"><span style="display:table-cell;height:80px">B</span></span></span></p>',
            ['a' => [1, 0, 0], 'A' => [1, 20, 0]],
        ];
    }

    /** @param array<string, array{int, int, int}> $expected */
    #[Test]
    #[DataProvider('places')]
    public function words_stand_where_the_style_puts_them(string $html, array $expected): void
    {
        $result = self::render($html);
        $found = self::found($result);

        self::assertSame([], $result->warnings());
        foreach ($expected as $word => [$page, $left, $top]) {
            self::assertArrayHasKey($word, $found);
            [[$foundPage, $x, $y]] = $found[$word];
            // A line of 10px text in 20px has about 3px above the glyphs, which depends on the font.
            self::assertSame($page, $foundPage, "page of $word");
            self::assertEqualsWithDelta($left, $x, 6.0, "left of $word");
            self::assertEqualsWithDelta($top, $y, 6.0, "top of $word");
        }
    }

    #[Test]
    public function a_fixed_box_is_on_every_page(): void
    {
        $found = self::found(self::render(str_repeat('<p>a</p>', 25).'<div style="position:fixed;bottom:0;right:0">F</div>'));

        self::assertSame([1, 2, 3], array_column($found['F'], 0));
    }

    #[Test]
    public function a_box_far_down_adds_pages_but_not_without_end(): void
    {
        $pages = static fn (PdfResult $result): int => count(PdfInspector::pages($result->bytes()));

        self::assertSame(3, $pages(self::render('<div style="position:absolute;top:450px">A</div>')));
        $far = self::render('<p>a</p><div style="position:absolute;top:90000px">A</div>');
        self::assertSame(1, $pages($far));
        self::assertSame(['Left out a positioned box that is more than 50 pages down'], $far->warnings());
    }

    #[Test]
    public function a_stretched_box_with_no_room_for_its_first_line_starts_on_the_next_page(): void
    {
        $html = str_repeat('<p>a</p>', 9).'<p style="height:15px"></p><div style="position:relative">'
            .'<div style="position:absolute;top:0;bottom:0;left:100px">X</div><p style="height:4px"></p>'.str_repeat('<p>a</p>', 12).'</div>';
        $found = self::found(self::render($html));

        self::assertSame([2], array_column($found['X'] ?? [], 0));
    }

    #[Test]
    public function a_positioned_box_splits_like_any_block(): void
    {
        $result = self::render('<div style="position:absolute;top:160px;left:100px">A<br>B<br>C<br>D</div>');
        $found = self::found($result);

        self::assertSame([1, 1, 2, 2], [$found['A'][0][0], $found['B'][0][0], $found['C'][0][0], $found['D'][0][0]]);
    }

    /** @return iterable<string, array{string, string}> CSS for two boxes, the order they are painted in */
    public static function orders(): iterable
    {
        yield 'positioned over the flow' => ['#a { position: relative }', 'BA'];
        yield 'by z-index' => ['#a { position: relative; z-index: 2 } #b { position: relative; z-index: 1 }', 'BA'];
        yield 'a negative one under the flow' => ['#b { position: relative; z-index: -1 }', 'BA'];
        yield 'in the order of the document among equals' => ['#a, #b { position: relative }', 'AB'];
        yield 'a box with opacity keeps its z-index inside' => ['#a { opacity: 0.9 } #a p { position: relative; z-index: 9 } #b { position: relative; z-index: 1 }', 'AB'];
        yield 'so does a transformed box' => ['#a { transform: translate(0, 0) } #a p { position: relative; z-index: 9 } #b { position: relative; z-index: 1 }', 'AB'];
        yield 'a z-index of auto does not' => ['#a { position: relative } #a p { position: relative; z-index: 9 } #b { position: relative; z-index: 1 }', 'BA'];
    }

    #[Test]
    #[DataProvider('orders')]
    public function boxes_are_painted_in_the_order_of_z_index(string $css, string $order): void
    {
        $result = self::render('<style>'.$css.'</style><div id="a"><p style="margin:0">A</p></div><div id="b">B</div>');
        $words = array_column(PdfInspector::pages($result->bytes())[0]['words'], 'text');

        self::assertSame($order, implode('', $words));
    }

    #[Test]
    public function z_index_does_not_leave_its_stacking_context(): void
    {
        $result = self::render('<div style="position:relative;z-index:1"><div style="position:relative;z-index:9">A</div></div><div style="position:relative;z-index:2">B</div>');

        self::assertSame(['A', 'B'], array_column(PdfInspector::pages($result->bytes())[0]['words'], 'text'));
    }

    #[Test]
    public function headers_and_margin_boxes_position_their_own_content(): void
    {
        $result = self::render('<style>@page { @top-left { content: element(head) } } .h { position: running(head) }</style>'
            .'<div class="h"><div style="position:relative;width:200px;height:40px">a<div style="position:absolute;right:0;bottom:0">H</div></div></div><p>1</p><p style="break-before:page">2</p>');

        self::assertCount(2, self::found($result)['H']);
    }

    #[Test]
    public function what_a_fixed_box_shows_counts_once(): void
    {
        $result = self::render('<h1 style="position:fixed;bottom:0;font-size:10px;margin:0">Seen</h1><p>a</p><p style="break-before:page">b</p>');

        self::assertCount(2, self::found($result)['Seen']);
        self::assertSame(['Seen'], PdfInspector::outline($result->bytes()));
    }

    #[Test]
    public function a_header_without_a_positioned_ancestor_positions_in_its_own_band(): void
    {
        $result = self::render('<style>@page { @top-center { content: element(head) } } .h { position: running(head) }</style>'
            .'<div class="h">a<div style="position:absolute;top:0;left:0">H</div></div><p>b</p>');

        // The band is the top margin, 50px above the page area.
        self::assertLessThan(0.0, self::found($result)['H'][0][2]);
    }

    #[Test]
    public function links_and_bookmarks_of_positioned_boxes_lead_to_their_page(): void
    {
        $result = self::render('<p><a href="#t">go</a></p><div style="position:absolute;top:450px"><h2 id="t">Target</h2></div>');

        self::assertSame([], $result->warnings());
        self::assertSame(['Target'], PdfInspector::outline($result->bytes()));
    }

    #[Test]
    public function an_inline_block_higher_than_a_page_is_laid_out_as_a_block(): void
    {
        $result = self::render('<p>a <span style="display:inline-block">'.str_repeat('b<br>', 15).'</span> C</p>');
        $found = self::found($result);

        self::assertSame(['An inline-block that is higher than a page was laid out as a block'], $result->warnings());
        self::assertCount(15, $found['b']);
        self::assertSame(2, $found['C'][0][0]);
    }

    #[Test]
    public function one_inside_an_inline_element_is_reported(): void
    {
        $result = self::render('<p><b><span style="display:inline-block">'.str_repeat('b<br>', 15).'</span></b></p>');

        self::assertSame(['An inline-block that is higher than a page, inside an inline element, runs off the page'], $result->warnings());
    }

    #[Test]
    public function a_page_counter_change_in_a_fixed_box_counts_once(): void
    {
        $result = self::render('<style>@page { @bottom-center { content: counter(page) } }</style><p>a</p>'
            .'<div style="position:fixed;top:0;right:0;counter-reset:page 10">F</div><p style="break-before:page">b</p>');
        $words = array_map(static fn (array $page): array => array_column($page['words'], 'text'), PdfInspector::pages($result->bytes()));

        self::assertContains('10', $words[0]);
        self::assertContains('11', $words[1]);
    }

    #[Test]
    public function sticky_stays_where_it_is_with_a_warning(): void
    {
        $result = self::render('<p style="position:sticky;top:50px">A</p>');

        self::assertLessThan(10, self::found($result)['A'][0][2]);
        self::assertCount(1, $result->warnings());
        self::assertStringContainsString('sticky', $result->warnings()[0]);
    }

    #[Test]
    public function too_many_positioned_boxes_are_left_out(): void
    {
        $result = Papyrus::html(self::PAGE.str_repeat('<div style="position:absolute">A</div>', 5).str_repeat('<div style="position:fixed;left:90px">F</div>', 5))
            ->limits(new Limits(maxPositioned: 3, maxFixed: 2))->render();

        self::assertSame(['Left out positioned boxes: too many (Limits::$maxPositioned, $maxFixed)'], $result->warnings());
    }

    /** @return iterable<string, array{string}> */
    public static function hostile(): iterable
    {
        yield 'huge offsets' => ['<div style="position:absolute;top:999999999px;left:-999999999px">x</div><div style="position:relative;top:999999999px">y</div><div style="position:absolute;bottom:999999999px;right:999999999px">z</div>'];
        yield 'huge sizes' => ['<div style="position:absolute;width:999999999px;height:999999999px;border:1px solid">x</div><span style="display:inline-block;width:999999999px;height:999999999px">y</span>'];
        yield 'percentages of each other' => [str_repeat('<div style="position:absolute;height:300%;top:100%;width:300%">x', 60)];
        yield 'many boxes far down' => [str_repeat('<div style="position:absolute;top:9000px">x</div>', 3000)];
        yield 'nested inline-blocks' => [str_repeat('<span style="display:inline-block;width:90%;margin-left:-5px">x ', 90)];
        yield 'negative everything' => ['<span style="display:inline-block;margin:-500px">x</span><div style="position:absolute;margin:-500px;width:-3px">y</div>'];
    }

    #[Test]
    #[DataProvider('hostile')]
    public function hostile_input_gives_a_pdf_or_an_exception_of_ours(string $html): void
    {
        try {
            self::assertStringStartsWith('%PDF', self::render($html)->bytes());
        } catch (PapyrusException $exception) {
            self::assertStringContainsString('Limits::', $exception->getMessage());
        }
    }

    private static function render(string $html): PdfResult
    {
        return Papyrus::html('<!DOCTYPE html>'.self::PAGE.$html)->render();
    }

    /** @return array<string, list<array{int, float, float}>> page, left and top in pixels of the page area, by word */
    private static function found(PdfResult $result): array
    {
        $found = [];
        foreach (PdfInspector::pages($result->bytes()) as $page => ['words' => $words]) {
            foreach ($words as $word) {
                $found[$word['text']][] = [$page + 1, $word['x0'] / 0.75 - 50, $word['y0'] / 0.75 - 50];
            }
        }

        return $found;
    }
}
