<?php

declare(strict_types=1);

namespace Papyrus\Tests\EndToEnd;

use Papyrus\Document;
use Papyrus\Limits;
use Papyrus\PageNumbering;
use Papyrus\Papyrus;
use Papyrus\PapyrusException;
use Papyrus\PdfResult;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** Floats together with the rest: images, headers, contents, links, effects. Read back from the PDF. */
final class FloatsTest extends TestCase
{
    private const string PAGE = '<style>@page { size: 400px 300px; margin: 50px } body { margin: 0; font-size: 12px; line-height: 20px }
        h1, h2, p { margin: 0; font-size: 12px; line-height: 20px }</style>';

    private const string IMAGE = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

    protected function setUp(): void
    {
        if (! PdfInspector::has('pdftotext')) {
            self::markTestSkipped('pdftotext is not installed');
        }
    }

    #[Test]
    public function an_image_is_as_wide_as_a_part_of_its_container(): void
    {
        $result = self::render('<p><img style="float:left;width:50%;height:30px" src="'.self::IMAGE.'">beside<br>beside<br>below</p>');

        // 300px of content, so the image is 150px or 112.5pt wide.
        self::assertSame([['beside', 150.0], ['beside', 150.0], ['below', 37.5]], array_map(
            static fn (array $word): array => [$word['text'], round($word['x0'], 1)],
            PdfInspector::pages($result->bytes())[0]['words'],
        ));
        self::assertStringContainsString('112.5 0 0 22.5', PdfInspector::contents($result->bytes())[0]['content']);
        self::assertSame([], $result->warnings());
    }

    #[Test]
    public function an_image_that_does_not_fit_goes_to_the_next_page_and_text_fills_this_one(): void
    {
        $result = self::render('<p>'.str_repeat('a<br>', 7).'<img style="float:left;width:50px;height:80px" src="'.self::IMAGE.'">b<br>b<br>b<br>c</p>');

        self::assertSame(['a a a a a a a b b', 'b c'], self::text($result));
        $contents = PdfInspector::contents($result->bytes());
        self::assertStringNotContainsString('37.5 0 0 60', $contents[0]['content']);
        self::assertStringContainsString('37.5 0 0 60', $contents[1]['content']);
    }

    /** @return iterable<string, array{string, list<string>, int}> HTML around IMG, the words of each page, the page with the image */
    public static function tallImages(): iterable
    {
        yield 'at the top of a page' => ['<p>IMG a b</p><p>c</p>', ['a b c'], 0];
        yield 'after other text' => ['<p>x</p><p>IMG a b</p><p>c</p>', ['x a b c', ''], 1];
        yield 'in a box to be kept together' => ['<p>x</p><div style="break-inside:avoid"><p>IMG a b</p></div><p>c</p>', ['x', 'a b c'], 1];
        yield 'before a clear' => ['<p>x</p><p>IMG a b</p><p style="clear:both">c</p>', ['x a b', '', 'c'], 1];
        yield 'in a cell' => ['<table><tr><td>IMG a</table><p>c</p>', ['a', 'c'], 0];
        yield 'in a float' => ['<p>x</p><div style="float:left">IMG a</div><p style="clear:both">c</p>', ['a x', '', 'c'], 1];
        yield 'in a context of its own' => ['<div style="display:flow-root;background:red">IMG</div><p>c</p>', ['', 'c'], 0];
    }

    /** @param list<string> $words */
    #[Test]
    #[DataProvider('tallImages')]
    public function an_image_taller_than_every_page_is_drawn_once(string $html, array $words, int $page): void
    {
        $image = '<img style="float:left;width:50px;height:500px" src="'.self::IMAGE.'">';
        $result = self::render(str_replace('IMG', $image, $html));

        self::assertSame($words, self::text($result));
        $drawn = array_map(static fn (array $c): int => substr_count($c['content'], '37.5 0 0 375 '), PdfInspector::contents($result->bytes()));
        self::assertSame([$page => 1], array_filter($drawn));
        if (str_contains($html, 'background')) {
            // The background is as high as the image: 500px are 375pt.
            self::assertStringContainsString('225 375 re', PdfInspector::contents($result->bytes())[$page]['content']);
        }
    }

    #[Test]
    public function floats_stand_in_headers_and_margin_boxes_of_every_page(): void
    {
        $result = Papyrus::html(self::PAGE.'<style>@page { @bottom-left { content: element(foot) } @bottom-right { content: "R" } }
            .foot { position: running(foot) }</style><div class="foot"><b style="float:left">left</b><b style="float:right">right</b></div><p>1</p><p style="break-before:page">2</p>')
            ->header('<div><b style="float:right">page {page}</b>title</div>')
            ->render();

        self::assertSame(2, $result->pageCount());
        foreach (self::text($result) as $page => $text) {
            $words = explode(' ', $text);
            sort($words);
            $number = (string) ($page + 1);
            self::assertSame([$number, $number, 'R', 'left', 'page', 'right', 'title'], $words);
        }
    }

    #[Test]
    public function counters_links_and_references_reach_into_floats(): void
    {
        $css = '.fig { float: right; counter-increment: fig } .fig::before { content: "F" counter(fig) " " }
            .toc a::after { content: " " target-counter(attr(href), page) } .see::after { content: " " target-counter(attr(href), fig) }';
        $result = self::render("<style>$css</style><p class=toc><a href=#f>figure</a></p><p style=\"break-before:page\">text</p>"
            .'<div class=fig>one</div><div class=fig id=f>two <a href="https://example.com/">out</a></div><p><a class=see href=#f>see</a></p>');

        self::assertSame(['figure 2', 'F1 one F2 two out text see 2'], self::text($result));
        self::assertSame(['uris' => ['https://example.com/'], 'targets' => ['f', 'f']], PdfInspector::links($result->bytes()));
        self::assertSame(['f'], PdfInspector::destinations($result->bytes()));
    }

    #[Test]
    public function a_page_break_at_a_float_is_ignored_with_a_warning(): void
    {
        $result = self::render('<p>a</p><div style="float:left;break-before:page">b</div><p>c</p>');

        self::assertSame(1, $result->pageCount());
        self::assertSame(['Ignored a page break before or after a float'], $result->warnings());
    }

    /** The float has left its ancestor behind, but is drawn as one with it still. */
    #[Test]
    public function effects_of_an_ancestor_go_with_a_float_to_the_next_page(): void
    {
        $body = static fn (string $style): string => "<div style=\"$style\"><p>".str_repeat('a<br>', 8).'</p><div style="float:left;width:50px">F1<br>F2<br>F3<br>F4</div></div><p>b<br>b<br>b<br>b</p>';
        $plain = PdfInspector::contents(self::render($body(''))->bytes());
        $pale = PdfInspector::contents(self::render($body('opacity:0.5'))->bytes());
        $turned = PdfInspector::contents(self::render($body('transform:rotate(90deg)'))->bytes());

        self::assertCount(2, $plain);
        foreach ([0, 1] as $page) {
            self::assertStringNotContainsString(' gs', $plain[$page]['content']);
            self::assertStringContainsString(' gs', $pale[$page]['content']);
            self::assertDoesNotMatchRegularExpression('/^0 -?1 -?1 0 .* cm$/m', $plain[$page]['content']);
            self::assertMatchesRegularExpression('/^-?0 -?1 -?1 -?0 .* cm$/m', $turned[$page]['content']);
        }
    }

    /** @return iterable<string, array{string, list<string>}> HTML, and the words of each page with its number */
    public static function pageCounts(): iterable
    {
        $lines = '<p>a<br>b<br>c<br>d<br>e<br>f<br>g<br>h</p>';
        $on = '<b style="float:left;width:30px;height:80px;break-inside:avoid;counter-increment:page 10">F</b>';
        $in = '<b style="float:left;width:30px;height:80px;break-inside:avoid"><i style="counter-increment:page 10">F</i></b>';
        $rest = '<p>i<br>j<br>k<br>l</p>';
        foreach (['on' => $on, 'in' => $in] as $where => $float) {
            yield "$where a float that stays" => [$float.$lines.$rest, ['F a b c d e f g h i j [11]', 'k l [12]']];
            yield "$where a float that moves on" => [$lines.$float.$rest, ['a b c d e f g h i j [1]', 'F k l [12]']];
            yield "$where a float in text that moves on" => [$lines."<p>i<br>$float j<br>k<br>l</p>", ['a b c d e f g h i j [1]', 'F k l [12]']];
            yield "$where a float in a block to be kept together" => [
                $lines.'<div style="break-inside:avoid">'.$float.$rest.'</div>', ['a b c d e f g h [1]', 'F i j k l [12]'],
            ];
            yield "$where a float in a paragraph with orphans" => [$lines.'<p style="orphans:3">'.$float.'i<br>j<br>k</p>', ['a b c d e f g h [1]', 'F i j k [12]']];
            yield "$where a float in a cell" => [
                $lines.'<table><tr><td>'.$float.'x</td><td><div style="break-inside:avoid">i<br>j<br>k</div></td></tr></table>',
                ['a b c d e f g h [1]', 'F x i j k [12]'],
            ];
        }
        yield 'a float in pieces' => [
            $lines.'<b style="float:left;width:30px;counter-increment:page 10">1<br>2<br>3<br>4</b>'.$rest, ['1 2 a b c d e f g h i j [11]', '3 4 k l [12]'],
        ];
        yield 'a reset on a float' => [$lines.str_replace('counter-increment:page 10', 'counter-reset:page 40', $on).$rest.'<p style="break-before:page">z</p>', ['a b c d e f g h i j [1]', 'F k l [40]', 'z [41]']];
        yield 'a reset in a float' => [$lines.str_replace('counter-increment:page 10', 'counter-reset:page 40', $in).$rest.'<p style="break-before:page">z</p>', ['a b c d e f g h i j [1]', 'F k l [40]', 'z [41]']];
        yield 'the later in the document wins' => ['<p style="counter-reset:page 60">a<b style="float:right;counter-reset:page 40">F</b></p>', ['F a [40]']];
    }

    /** @param list<string> $expected */
    #[Test]
    #[DataProvider('pageCounts')]
    public function page_numbers_count_a_float_once_where_it_lands(string $html, array $expected): void
    {
        self::assertSame($expected, self::text(self::numbered($html)->render()));
    }

    #[Test]
    public function a_part_of_a_book_may_start_at_a_float_or_in_one(): void
    {
        $lines = '<p>a<br>b<br>c<br>d<br>e<br>f<br>g<br>h</p>';
        foreach (['<b class="part" style="float:left;width:30px;height:80px;break-inside:avoid">F</b>', '<b style="float:left;width:30px;height:80px;break-inside:avoid"><i class="part">F</i></b>'] as $float) {
            $result = self::numbered($lines.$float.'<p>i<br>j<br>k<br>l</p><p style="break-before:page">z</p>')
                ->pageNumbering(PageNumbering::fromChapterOne('.part', before: 'lower-roman'))->render();

            self::assertSame(['a b c d e f g h i j [i]', 'F k l [1]', 'z [2]'], self::text($result));
            self::assertSame([], $result->warnings());
        }
    }

    /** @return iterable<string, array{string, list<string>}> a list, and where its marker and its text begin, in pixels */
    public static function markers(): iterable
    {
        $float = static fn (string $side, int $width = 60): string => "<b style=\"float:$side;width:{$width}px;height:20px\"></b>";
        yield 'without floats' => ['<ol><li>a</li></ol>', ['a 40', '1. 23.9']];
        yield 'own float' => ['<ol><li>'.$float('left').'a</li></ol>', ['a 100', '1. 23.9']];
        yield 'own float above a paragraph' => ['<ol><li><div>'.$float('left').'</div><p>a</p></li></ol>', ['a 100', '1. 23.9']];
        yield 'float before the list' => [$float('left').'<ol><li>a</li></ol>', ['a 60', '1. 43.9']];
        yield 'float before the list, and an own one' => [$float('left').'<ol><li>'.$float('left', 10).'a</li></ol>', ['a 70', '1. 43.9']];
        yield 'right to left, own float' => ['<ol dir="rtl"><li>'.$float('right').'a</li></ol>', ['a 193.3', '.1 266']];
        yield 'right to left, float before the list' => [$float('right').'<ol dir="rtl"><li>a</li></ol>', ['a 233.3', '.1 246']];
        yield 'empty item beside a float' => [$float('left').'<ol><li></li></ol>', ['1. 43.9']];
    }

    /** @param list<string> $expected */
    #[Test]
    #[DataProvider('markers')]
    public function a_marker_moves_only_for_floats_from_outside_its_item(string $html, array $expected): void
    {
        $result = self::render('<style>ol { margin: 0; padding: 0 40px }</style>'.$html);

        self::assertSame($expected, array_map(
            static fn (array $word): string => $word['text'].' '.round($word['x0'] / 0.75 - 50, 1),
            PdfInspector::pages($result->bytes())[0]['words'],
        ));
    }

    /** @return iterable<string, array{string}> */
    public static function hostile(): iterable
    {
        yield 'many small ones' => ['<style>i { float: left }</style>'.str_repeat('a <i>b</i>', 20000)];
        yield 'many of width 0' => ['<style>i { float: left; width: 0; height: 900px }</style>'.str_repeat('<i></i>', 20000).'<p>a</p>'];
        yield 'one in another' => [str_repeat('<div style="float:left;margin:1px">a ', 190)];
        yield 'floats and tables in turn' => [str_repeat('<div style="float:left"><table><tr><td>a', 36)];
        yield 'higher than all pages' => [str_repeat('<div style="float:left;height:99999999px">a</div>', 3)];
        yield 'high ones that overlap' => [str_repeat('<div style="float:left;margin-top:-99999px;height:100000px;width:10px">a</div>b ', 3000)];
        yield 'negative margins on all sides' => [str_repeat('<div style="float:left;margin:-999999px;width:10px">a</div>b ', 5000)];
        yield 'stairs' => [implode('', array_map(static fn (int $i): string => "<div style=\"float:left;width:1px;height:{$i}px\"></div>a ", range(1, 2000)))];
        yield 'all to be kept together' => [str_repeat('<div style="break-inside:avoid;break-after:avoid"><div style="float:left;break-inside:avoid;height:90%">a<br>b</div>c</div>', 2000)];
        yield 'more padding than page' => ['<style>@page { size: 20mm; margin: 5mm }</style>'.str_repeat('<div style="float:left;padding:30mm">a</div>b ', 100)];
    }

    #[Test]
    #[DataProvider('hostile')]
    public function hostile_floats_end_in_time(string $html): void
    {
        $start = hrtime(true);
        try {
            $pages = Papyrus::html($html)->limits(new Limits(maxSeconds: 30))->render()->pageCount();
            self::assertGreaterThan(0, $pages);
        } catch (PapyrusException $e) {
            self::assertStringNotContainsString('seconds', $e->getMessage());
        }
        self::assertLessThan(30, (hrtime(true) - $start) / 1e9);
    }

    private static function numbered(string $html): Document
    {
        return Papyrus::html(self::PAGE.'<style>@page { @bottom-center { content: "[" counter(page) "]" } } td { padding: 0 } b, i { font: inherit }</style>'.$html);
    }

    private static function render(string $html): PdfResult
    {
        return Papyrus::html(self::PAGE.$html)->render();
    }

    /** @return list<string> the words of each page */
    private static function text(PdfResult $result): array
    {
        return array_map(
            static fn (array $page): string => implode(' ', array_column($page['words'], 'text')),
            PdfInspector::pages($result->bytes()),
        );
    }
}
