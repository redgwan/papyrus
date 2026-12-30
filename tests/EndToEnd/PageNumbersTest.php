<?php

declare(strict_types=1);

namespace Papyrus\Tests\EndToEnd;

use Papyrus\Document;
use Papyrus\Limits;
use Papyrus\Papyrus;
use Papyrus\Pdf\Engine\Document as Engine;
use Papyrus\PdfSource;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** Page numbers that start again, read back from the PDF. */
final class PageNumbersTest extends TestCase
{
    /** Twelve lines of 20px fit on a page; the number of each page stands in brackets at its foot. */
    private const string CSS = '@page { size: 300px 320px; margin: 40px; @bottom-center { content: "[" counter(page) "]" } }'
        .' body { margin: 0; font-size: 12px; line-height: 20px } p, h1, div { margin: 0 } h1 { font-size: 12px }'
        .' table { border-spacing: 0 } td { padding: 0 } .hundred { counter-reset: page 100 }';

    protected function setUp(): void
    {
        if (! PdfInspector::has('pdftotext')) {
            self::markTestSkipped('pdftotext is not installed');
        }
    }

    #[Test]
    public function a_book_has_roman_front_pages_and_starts_again_at_chapter_one(): void
    {
        $css = '@page { @bottom-center { content: counter(page, lower-roman) } } @page :first { @bottom-center { content: none } }'
            .' .toc a::after { content: " " target-counter(attr(href), page, bengali) }'
            .' .main { counter-reset: page 1; break-before: page } p.next { break-before: page }';
        $html = '<h1>Cover</h1><div class="toc" style="break-before: page"><a href="#one">One</a><br><a href="#two">Two</a></div>'
            .'<div class="main"><h1 id="one">First</h1><p class="next">more</p><h1 id="two" class="next" style="break-before: page">Second</h1></div>';
        $result = self::document($css, $html)->render();

        self::assertSame([], $result->warnings());
        // The numbers of the main part stay roman here, as its pages have the same margin boxes.
        self::assertSame(['Cover', 'One ১ Two ৩ ii', 'First i', 'more ii', 'Second iii'], self::pages($result->bytes()));
        self::assertSame(
            '0 << /S /D /St 1 >> 1 << /S /r /St 2 >> 2 << /S /r /St 1 >>',
            self::labels($result->bytes()),
        );
    }

    #[Test]
    public function chapter_one_starts_at_one_in_bangla_digits_and_the_contents_say_so(): void
    {
        $css = '@page { @bottom-center { content: counter(page, bengali) } } .main { counter-reset: page 1; break-before: page }'
            .' .papyrus-toc-page a::before { content: target-counter(attr(href), page, bengali) }';
        $result = self::document($css, '<p>Preface</p><div class="main"><h1>First</h1><h1 style="break-before: page">Second</h1></div>')
            ->tableOfContents(1)->render();
        $pages = self::pages($result->bytes());

        self::assertSame([], $result->warnings());
        self::assertCount(4, $pages);
        self::assertMatchesRegularExpression('/First.*১ Second.*২/u', $pages[0]);
        self::assertSame(['First ১', 'Second ২'], array_slice($pages, 2));
    }

    /** @return iterable<string, array{string, list<string>}> */
    public static function placements(): iterable
    {
        $lines = static fn (int $count, string $text = 'x'): string => str_repeat("<p>$text</p>", $count);
        $rows = static fn (int $count): string => str_repeat('<tr><td>r</td></tr>', $count);
        $x = static fn (int $count): string => implode(' ', array_fill(0, $count, 'x'));
        $r = static fn (int $count): string => implode(' ', array_fill(0, $count, 'r'));

        yield 'the page shows it wherever the element stands on it' => [
            '<p>a</p><p class="hundred">b</p><p style="break-before: page">c</p>', ['a b [100]', 'c [101]']];
        yield 'the last of two resets wins' => [
            '<p style="counter-reset: page 5">a</p><p style="counter-set: page 9">b</p><p style="break-before: page">c</p>', ['a b [9]', 'c [10]']];
        yield 'the last in the document, not the deepest' => [
            '<div style="counter-reset: page 5"><p style="counter-reset: page 9">a</p></div>', ['a [9]']];
        yield 'a forced break on the element' => [
            '<p>a</p><p class="hundred" style="break-before: page">b</p>', ['a [1]', 'b [100]']];
        yield 'a forced break on its first child' => [
            '<p>a</p><div class="hundred"><h1 style="break-before: page">b</h1></div>', ['a [1]', 'b [100]']];
        yield 'an increment' => [
            '<p>a</p><p style="break-before: page; counter-increment: page 10">b</p><p style="break-before: page">c</p>',
            ['a [1]', 'b [12]', 'c [13]']];
        yield 'a block that moves to stay whole' => [
            $lines(8).'<div class="hundred" style="break-inside: avoid">'.$lines(5).'</div>', [$x(8).' [1]', $x(5).' [100]']];
        yield 'a paragraph that moves for its orphans' => [
            $lines(11).'<p class="hundred">a<br>b<br>c<br>d</p>', [$x(11).' [1]', 'a b c d [100]']];
        yield 'a block that starts and goes on' => [
            $lines(10).'<div class="hundred">'.$lines(5).'</div>', [$x(12).' [100]', $x(3).' [101]']];
        yield 'a table row that moves' => [
            $lines(10).'<table><tr><td>q</td></tr><tr class="hundred"><td>a<br>b<br>c</td></tr></table>', [$x(10).' q [1]', 'a b c [100]']];
        yield 'a block in a cell that moves' => [
            $lines(11).'<table><tr><td><div class="hundred">a<br>b<br>c</div></td></tr></table>', [$x(11).' [1]', 'a b c [100]']];
        yield 'a repeated header counts once' => [
            '<table><thead class="hundred"><tr><td>h</td></tr></thead><tbody>'.$rows(14).'</tbody></table>',
            ['h '.$r(11).' [100]', 'h '.$r(3).' [101]']];
        yield 'a repeated footer counts where the table ends' => [
            '<table><tbody>'.$rows(14).'</tbody><tfoot class="hundred"><tr><td>f</td></tr></tfoot></table>',
            [$r(11).' f [1]', $r(3).' f [100]']];
        yield 'the last in the document, although a row is read before the cells above it' => [
            '<table><tr><td style="counter-reset: page 5">a</td></tr><tr style="counter-reset: page 9"><td>b</td></tr></table>', ['a b [9]']];
        yield 'a line break that ends a full page' => [
            '<p style="orphans: 1; widows: 1">'.str_repeat('x<br>', 11).'x<br class="hundred">y</p>', [$x(12).' [100]', 'y [101]']];
        yield 'margins that had to be replaced keep the counter' => [
            '<style>@page :first { margin-left: 90px; counter-reset: page 7 }</style><p>a</p>', ['a [7]']];
        yield 'a column' => ['<table><col class="hundred"><tr><td>a</td></tr></table>', ['a [100]']];
        yield 'a list item' => [
            '<ul style="list-style: none; margin: 0; padding: 0"><li>a</li><li class="hundred" style="break-before: page">b</li></ul>',
            ['a [1]', 'b [100]']];
        yield 'an empty element' => ['<p>a</p><p style="break-before: page">b<span class="hundred"></span></p>', ['a [1]', 'b [100]']];
        yield 'a line break' => ['<p>a</p><div style="break-before: page"><br class="hundred">b</div>', ['a [1]', 'b [100]']];
        yield 'a pseudo-element' => [
            '<style>.p::before { content: "p"; display: block; break-before: page; counter-reset: page 40 }</style><p>a</p><div class="p">z</div>',
            ['a [1]', 'p z [40]']];
        yield 'zero and below, counted on' => [
            '<p style="counter-reset: page -1">a</p><p style="break-before: page">b</p><p style="break-before: page">c</p>',
            ['a [-1]', 'b [0]', 'c [1]']];
        yield 'numbers that stop at the end of the range' => [
            '<p style="counter-reset: page 99999999999999999999">a</p><p style="break-before: page">b</p>', ['a [2147483647]', 'b [2147483647]']];
        yield '@page :first' => [
            '<style>@page :first { counter-reset: page 5 }</style><p>a</p><p style="break-before: page">b</p>', ['a [5]', 'b [6]']];
        yield '@page increments, with variables' => [
            '<style>@page { --step: 2; counter-increment: page var(--step) }</style><p>a</p><p style="break-before: page">b</p>', ['a [2]', 'b [4]']];
        yield ':left still means the second page' => [
            '<style>@page :left { @top-center { content: "L" } }</style><p class="hundred">a</p><p style="break-before: page">b</p>',
            ['a [100]', 'b L [101]']];
    }

    /** @param list<string> $expected */
    #[Test]
    #[DataProvider('placements')]
    public function the_number_belongs_to_the_page_the_element_lands_on(string $html, array $expected): void
    {
        $result = self::document('', $html)->render();

        // Only the case that asks for unequal margins is warned about.
        self::assertSame([], array_values(array_filter($result->warnings(), static fn (string $w): bool => ! str_contains($w, 'same content width'))));
        self::assertSame($expected, self::pages($result->bytes()));
    }

    /** @return iterable<string, array{string, int, string|null}> */
    public static function resets(): iterable
    {
        yield 'on an element' => ['<p style="counter-reset: page">a</p>', 1, 'counter-reset'];
        yield 'set on an element' => ['<p style="counter-set: page">a</p>', 1, 'counter-set'];
        yield 'among other counters' => ['<p style="counter-reset: page chapter 2">a</p>', 1, 'counter-reset'];
        yield 'on @page' => ['<style>@page { counter-reset: page }</style>a', 1, 'counter-reset'];
        yield 'on a pseudo-element' => ['<style>p::before { content: ""; counter-reset: page }</style><p>a</p>', 1, 'counter-reset'];
        yield 'zero written out' => ['<p style="counter-reset: page 0">a</p>', 0, null];
        yield 'zero set' => ['<p style="counter-set: page 0">a</p>', 0, null];
    }

    #[Test]
    #[DataProvider('resets')]
    public function a_page_reset_without_a_number_starts_at_one_and_says_so(string $html, int $number, ?string $property): void
    {
        // Not on the first page, where 1 would show without any reset.
        $result = self::document('', '<p>x</p><div style="break-before: page">'.$html.'</div>')->render();

        if (! str_contains($html, '@page')) {
            self::assertSame(['x [1]', "a [$number]"], self::pages($result->bytes()));
        }
        self::assertSame(
            $property === null ? [] : ["\"$property: page\" has no number; Papyrus starts at 1, other tools may start at 0. Write \"$property: page 1\""],
            $result->warnings(),
        );
    }

    #[Test]
    public function other_counters_without_a_number_still_start_at_zero(): void
    {
        $result = self::document('p { counter-reset: chapter } p::before { content: counter(chapter) " " }', '<p>a</p>')->render();

        self::assertSame(['0 a [1]'], self::pages($result->bytes()));
        self::assertSame([], $result->warnings());
    }

    /** @return iterable<string, array{string, list<int>}> the CSS of the pattern, and the number of each of the six pages */
    public static function patterns(): iterable
    {
        yield 'cover, front pages and chapters counted apart' => ['.title-page, .chapter-one { counter-reset: page 1 }', [1, 1, 2, 1, 2, 3]];
        yield 'the same without numbers' => ['.title-page, .chapter-one { counter-reset: page }', [1, 1, 2, 1, 2, 3]];
        yield 'chapter one alone starts again' => ['.chapter-one { counter-reset: page 1 }', [1, 2, 3, 1, 2, 3]];
        yield 'no reset' => ['', [1, 2, 3, 4, 5, 6]];
    }

    /** @param list<int> $numbers */
    #[Test]
    #[DataProvider('patterns')]
    public function the_usual_patterns_of_a_book(string $css, array $numbers): void
    {
        $html = '<div>Cover</div><div class="title-page">Title</div>'
            .'<div class="contents">Contents <a href="#one">one</a></div>'
            .'<div class="chapter-one" id="one">One</div><div>more</div><div>end</div>';
        $result = self::document($css.' div { break-before: page } a::after { content: " " target-counter(attr(href), page) }', $html)->render();

        [$cover, $title, $contents, $one, $two, $three] = $numbers;
        self::assertSame([
            "Cover [$cover]", "Title [$title]", "Contents one $one [$contents]",
            "One [$one]", "more [$two]", "end [$three]",
        ], self::pages($result->bytes()));
    }

    #[Test]
    public function labels_are_written_only_when_the_numbers_start_again(): void
    {
        $same = self::document('', '<p style="counter-reset: page 1">a</p><p style="break-before: page">b</p>')->render()->bytes();
        $plain = self::document('', '<p>a</p><p style="break-before: page">b</p>')->render()->bytes();
        $other = self::document('', '<p>a</p><p class="hundred" style="break-before: page">b</p>')->render()->bytes();

        self::assertStringNotContainsString('/PageLabels', $same);
        self::assertStringNotContainsString('/PageLabels', $plain);
        self::assertSame('0 << /S /D /St 1 >> 1 << /S /D /St 100 >>', self::labels($other));
        self::assertSame('', PdfInspector::check($other));
    }

    #[Test]
    public function a_label_given_as_text_reads_as_the_number_in_decimal_digits(): void
    {
        $result = self::document('@page { @bottom-center { content: counter(page, bengali) } }', '<p style="counter-reset: page -5">a</p>')->render();

        self::assertSame(['-5'], self::textLabels($result->bytes()));
    }

    #[Test]
    public function a_label_beyond_ascii_is_written_as_a_text_string(): void
    {
        $document = Engine::new();
        $document->addPage();
        $document->setPageLabels([['startPage' => 0, 'prefix' => 'ক-১ (ii)']]);

        self::assertSame(['ক-১ (ii)'], self::textLabels($document->toBytes()));
    }

    #[Test]
    public function headers_and_footers_show_the_same_number(): void
    {
        $result = self::document('', '<p class="hundred">a</p><p style="break-before: page">b</p>')
            ->header('<div>H {page}/{pages}</div>')->footer('<div>F {page}</div>')->render();

        self::assertSame(['a [100] H 100/2 F 100', 'b [101] H 101/2 F 101'], self::pages($result->bytes()));
    }

    /** @return iterable<string, array{string, string}> a header too narrow for wide numbers, and a body */
    public static function wideNumbers(): iterable
    {
        $lines = static fn (int $count): string => str_repeat('<p>x</p>', $count);

        yield 'the page number alone' => ['{page} {page} {page}', '<p style="counter-reset: page 2147483647">a</p>'.$lines(30)];
        yield 'with the page count' => ['{page} {page} {page} {pages}', '<p style="counter-reset: page 2147483647">a</p>'.$lines(30)];
        // The first layout hides the wide number behind a later reset on its page; the taller header moves that one on.
        yield 'a wider number in the second layout' => [
            '{page} {page} {page}',
            '<p style="counter-reset: page 100000">a</p>'.$lines(9)
                .'<p style="counter-reset: page 2147483647">x</p><p style="counter-reset: page 100000">x</p>'.$lines(10),
        ];
    }

    #[Test]
    #[DataProvider('wideNumbers')]
    public function a_header_has_room_for_the_numbers_it_shows(string $header, string $body): void
    {
        $result = self::document('', $body)
            ->header('<div style="width: 100px; font-size: 12px; line-height: 30px">'.$header.'</div>')->render();

        foreach (PdfInspector::pages($result->bytes()) as $page) {
            $numbers = array_filter($page['words'], static fn (array $word): bool => ctype_digit($word['text']));
            $text = array_filter($page['words'], static fn (array $word): bool => ctype_alpha($word['text']));
            self::assertNotEmpty($numbers);
            self::assertNotEmpty($text);
            self::assertLessThanOrEqual(min(array_column($text, 'y0')), max(array_column($numbers, 'y1')));
        }
    }

    #[Test]
    public function each_appended_document_keeps_its_own_numbers_in_the_labels(): void
    {
        $result = self::document('', '<p>a</p>')
            ->append(self::document('', '<p style="counter-reset: page 30">b</p>'))
            ->append(self::document('', '<p>c</p><p style="break-before: page">d</p>'))
            ->watermark('DRAFT', pages: '2')->render();

        self::assertSame('0 << /S /D /St 1 >> 1 << /S /D /St 30 >> 2 << /S /D /St 1 >>', self::labels($result->bytes()));
        self::assertSame('', PdfInspector::check($result->bytes()));
    }

    #[Test]
    public function imported_pages_and_a_letterhead_go_with_labels(): void
    {
        $paper = PdfSource::bytes(Papyrus::html('<p>paper</p>')->render()->bytes());
        $result = self::document('', '<p class="hundred">a</p>')->letterhead($paper)->append($paper)->render();

        self::assertSame('0 << /S /D /St 100 >> 1 << /S /D /St 2 >>', self::labels($result->bytes()));
        self::assertSame('', PdfInspector::check($result->bytes()));
    }

    /** @return iterable<string, array{string, string}> */
    public static function refused(): iterable
    {
        yield 'pages' => ['<p style="counter-reset: pages 3">a</p>', 'The "pages" counter'];
        yield 'another counter on @page' => ['<style>@page { counter-reset: chapter }</style>a', 'the counter "page" only'];
        yield 'a margin box' => ['<style>@page { @top-center { counter-increment: page; content: "t" } }</style>a', 'Ignored "counter-increment" in @top-center'];
        yield 'inside a running element' => [
            '<style>.r { position: running(r) } .r b { counter-reset: page 9 }</style><div class="r"><b>R</b></div>a', 'inside a running element'];
    }

    #[Test]
    #[DataProvider('refused')]
    public function what_is_not_supported_is_reported(string $html, string $warning): void
    {
        self::assertStringContainsString($warning, implode("\n", self::document('', $html)->render()->warnings()));
    }

    #[Test]
    public function a_running_element_changes_the_page_where_it_stood(): void
    {
        $css = '.r { position: running(r); counter-reset: page 3 } @page { @top-center { content: element(r) } }';
        $result = self::document($css, '<div class="r">R</div><p>a</p>')->render();

        self::assertSame(['a R [3]'], self::pages($result->bytes()));
    }

    #[Test]
    public function too_many_changes_are_cut_off(): void
    {
        $result = self::document('p { counter-increment: page }', str_repeat('<p></p>', 20).'a')
            ->limits(new Limits(maxStringSets: 5))->render();

        self::assertSame(['a [6]'], self::pages($result->bytes()));
        self::assertStringContainsString('too many (Limits::$maxStringSets)', implode("\n", $result->warnings()));
    }

    #[Test]
    public function a_flood_of_huge_changes_stays_within_the_limits_and_the_range(): void
    {
        $result = self::document('i { counter-increment: page 2147483647 }', str_repeat('<i></i>', 60_000).'<p>a</p>')->render();

        self::assertSame(['a [2147483647]'], self::pages($result->bytes()));
        self::assertStringContainsString('too many (Limits::$maxStringSets)', implode("\n", $result->warnings()));
    }

    private static function document(string $css, string $body): Document
    {
        return Papyrus::html('<style>'.self::CSS.' '.$css.'</style>'.$body)->created(new \DateTimeImmutable('2026-12-15T00:00:00Z'));
    }

    /** @return list<string> the text of each page on one line */
    private static function pages(string $pdf): array
    {
        return array_map(
            static fn (array $page): string => implode(' ', array_column($page['words'], 'text')),
            PdfInspector::pages($pdf),
        );
    }

    /** @return list<string> the /P entries of the page labels, decoded as PDF text strings */
    private static function textLabels(string $pdf): array
    {
        preg_match_all('~/P (?:<([0-9A-F]*)>|\(((?:\\\\.|[^\\\\)])*)\))~', self::labels($pdf), $matches, PREG_SET_ORDER);

        return array_map(static function (array $match): string {
            $hex = $match[1] ?? '';
            if ($hex === '') {
                // A literal string is read as PDFDocEncoding, so only ASCII means what it says.
                self::assertMatchesRegularExpression('/^[\x20-\x7E]*$/', $match[2] ?? '');

                return stripslashes($match[2] ?? '');
            }
            $bytes = (string) hex2bin($hex);
            self::assertStringStartsWith("\xFE\xFF", $bytes);

            return mb_convert_encoding(substr($bytes, 2), 'UTF-8', 'UTF-16BE');
        }, $matches);
    }

    private static function labels(string $pdf): string
    {
        return preg_match('~/PageLabels << /Nums \[(.*?)\] >>~', $pdf, $match) === 1 ? $match[1] : '';
    }
}
