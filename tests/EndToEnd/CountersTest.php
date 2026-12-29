<?php

declare(strict_types=1);

namespace Papyrus\Tests\EndToEnd;

use Papyrus\Document;
use Papyrus\Papyrus;
use Papyrus\PapyrusException;
use Papyrus\PdfResult;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** Counters, references to other pages, the table of contents and running headers, read back from the PDF. */
final class CountersTest extends TestCase
{
    private const string PAGE = '@page { size: 400px 300px; margin: 50px } body { margin: 0; font-size: 12px; line-height: 20px }'
        .' h1, h2, p { margin: 0; font-size: 12px; line-height: 20px } ';

    protected function setUp(): void
    {
        if (! PdfInspector::has('pdftotext')) {
            self::markTestSkipped('pdftotext is not installed');
        }
    }

    #[Test]
    public function counters_follow_the_scopes_of_css_lists(): void
    {
        $css = 'div { counter-reset: s } p { counter-increment: s } p::before { content: counters(s, ".") "/" counter(s, upper-roman) " " }'
            .' .set { counter-set: s 40 } .big { counter-increment: s 99999999999 }';
        $text = self::text(self::render($css, '<div><p>a</p><div><p>b</p><p>c</p></div><p>d</p><p class="set">e</p>'
            .'<p style="display:none">no</p><p>f</p><p class="big">g</p></div>'));

        self::assertSame(['1/I a 1.1/I b 1.2/II c 1.3/III d 1.40/XL e 1.41/XLI f 1.2147483647/2147483647 g'], $text);
    }

    #[Test]
    public function a_counter_reset_by_a_sibling_reaches_the_following_siblings(): void
    {
        $css = 'h1 { counter-reset: s; counter-increment: c } h1::before { content: counter(c) " " }'
            .' h2 { counter-increment: s } h2::before { content: counter(c) "." counter(s) " " }';
        $text = self::text(self::render($css, '<h1>a</h1><h2>b</h2><h2>c</h2><h1>d</h1><h2>e</h2>'));

        self::assertSame(['1 a 1.1 b 1.2 c 2 d 2.1 e'], $text);
    }

    #[Test]
    public function targets_show_counters_text_and_page_numbers_of_later_pages(): void
    {
        $css = 'h1 { counter-increment: c; break-before: page } h1::before { content: counter(c) ". " }'
            .' a::after { content: " [" target-counter(attr(href), page) "|" target-counter(attr(href url), c) "]" }'
            .' a.x::after { content: " [" target-counter(attr(href), page, lower-roman) "|" target-counter(attr(href), c, upper-alpha)'
            .' "|" target-text(attr(href)) "|" target-text(attr(href), before) "|" target-text(attr(href), first-letter) "]" }';
        $result = self::render($css, '<p><a class="x" href="#two">see</a></p><h1>One</h1><h1 id="two">Two <em>words</em></h1>');

        self::assertSame([], $result->warnings());
        self::assertSame('see [iii|B|Two words|2. |T]', self::text($result)[0]);
        self::assertSame(['two'], PdfInspector::links($result->bytes())['targets']);
    }

    #[Test]
    public function a_missing_or_outside_target_shows_nothing_and_warns(): void
    {
        $result = self::render('a::after { content: "[" target-counter(attr(href), page) "]" }', '<a href="#no">a</a> <a href="https://example.com/#x">b</a>');

        self::assertSame(['a[] b[]'], self::text($result));
        self::assertStringContainsString('not found: #no', implode("\n", $result->warnings()));
        self::assertStringContainsString('only for addresses inside the document', implode("\n", $result->warnings()));
    }

    #[Test]
    public function references_that_point_at_each_other_end(): void
    {
        $result = self::render(
            'a::after { content: "(" target-text(attr(href), after) target-counter(attr(href), page) ")" }',
            '<a id="a" href="#b">a</a> <a id="b" href="#a">b</a> <a id="c" href="#c">c</a>',
        );

        self::assertSame(1, $result->pageCount());
        self::assertSame([], $result->warnings());
    }

    #[Test]
    public function page_numbers_that_cannot_settle_end_with_a_warning(): void
    {
        // On page 9 the number is "ix" and fits the line; that moves the target to page 8, "viii", which does not.
        $body = '<div style="width: 55px"><a href="#t">aaaaa </a></div>'.str_repeat('<div>x</div>', 38).'<div id="t">T</div>';
        $result = Papyrus::html('<style>@page { size: 200px 100px; margin: 0 } body { margin: 0; font: 10px/20px monospace; orphans: 1; widows: 1 }'
            .' a::after { content: target-counter(attr(href), page, lower-roman) }</style>'.$body)->render();

        self::assertStringContainsString('did not settle after 5 layout passes', implode("\n", $result->warnings()));
    }

    #[Test]
    public function every_entry_of_a_table_of_contents_longer_than_a_page_names_the_page_of_its_heading(): void
    {
        $body = '';
        for ($i = 1; $i <= 30; $i++) {
            $body .= "<h1 style=\"break-before: page\">Chapter$i</h1><p>body</p><h2 id=\"s$i\">Section$i</h2>".str_repeat('<p>body</p>', $i % 3 * 6).'<h3>deep</h3>';
        }
        $result = self::document('', $body)->tableOfContents(2)->render();
        $pages = self::text($result);

        self::assertSame([], $result->warnings());
        $contents = 0;
        while (! str_starts_with($pages[$contents], 'Chapter1 body')) {
            $contents++;
        }
        self::assertGreaterThan(3, $contents);
        preg_match_all('/(Chapter|Section)(\d+) (\d+)/', implode(' ', array_slice($pages, 0, $contents)), $entries, PREG_SET_ORDER);
        self::assertCount(60, $entries);
        foreach ($entries as [, $kind, $number, $page]) {
            self::assertMatchesRegularExpression("/\\b$kind$number\\b/", $pages[(int) $page - 1]);
        }
        self::assertStringNotContainsString('deep', implode(' ', array_slice($pages, 0, $contents)));
        self::assertCount(120, PdfInspector::links($result->bytes())['targets']);
    }

    #[Test]
    public function a_table_of_contents_stands_in_the_toc_element_and_leaves_out_what_is_not_shown(): void
    {
        $result = self::document(
            'h1::before { content: "A " } .papyrus-toc-title a { text-transform: uppercase }',
            '<p>intro</p><toc></toc><h1>Shown</h1><h1 hidden>Hidden</h1><h1 data-toc="none">Skipped</h1>'
            .'<div style="display:none"><h1>Inside</h1></div><h1 id="d">Dup</h1><h1 id="d">Again</h1>',
        )->tableOfContents(1)->render();

        self::assertStringStartsWith('intro A SHOWN 1 A DUP 1 A AGAIN 1 A Shown', self::text($result)[0]);
        self::assertSame([], $result->warnings());
    }

    #[Test]
    public function without_headings_a_table_of_contents_changes_nothing(): void
    {
        $date = new \DateTimeImmutable('2025-01-01T00:00:00Z');
        $plain = self::document('', '<p>x</p>')->created($date)->render();
        $with = self::document('', '<p>x</p>')->created($date)->tableOfContents()->render();

        self::assertSame($plain->bytes(), $with->bytes());
    }

    #[Test]
    public function the_depth_of_a_table_of_contents_is_checked(): void
    {
        $this->expectException(PapyrusException::class);

        Papyrus::html('<h1>x</h1>')->tableOfContents(7);
    }

    /** @return iterable<string, array{string, list<string>}> */
    public static function keywords(): iterable
    {
        // Page 1 has no heading; page 2 starts with One; Two starts in the middle of page 3, page 4 has none.
        yield 'first' => ['first', ['-', 'One', 'Two', 'Two']];
        yield 'start' => ['start', ['-', 'One', 'One', 'Two']];
        yield 'last' => ['last', ['-', 'One', 'Two', 'Two']];
        yield 'first-except' => ['first-except', ['-', '', '', 'Two']];
    }

    /** @param list<string> $expected */
    #[Test]
    #[DataProvider('keywords')]
    public function string_shows_the_heading_that_belongs_to_each_page(string $keyword, array $expected): void
    {
        $css = "@page { @top-center { content: '<' string(t, $keyword) '>' } } h1 { string-set: t content() }";
        $body = '<p style="break-after: page">cover</p><h1>One</h1>'.str_repeat('<p>a</p>', 14).'<h1>Two</h1>'.str_repeat('<p>b</p>', 14);
        $pages = self::text(self::render($css, $body));
        $headers = array_map(static fn (string $page): string => preg_match('/<(.*?)>/', $page, $m) === 1 ? ($m[1] ?: '') : '?', $pages);

        self::assertSame(array_map(static fn (string $title): string => $title === '-' ? '' : $title, $expected), $headers);
    }

    #[Test]
    public function a_string_is_made_of_text_attributes_counters_and_the_element(): void
    {
        $css = 'h1 { counter-increment: c; string-set: t "[" counter(c) " " attr(data-k) " " content() " " content(before) " " content(first-letter) "]", u "U" }'
            .' h1::before { content: "§" } @page { @top-center { content: string(t) string(u) string(none) } }';

        self::assertSame('§Big title [1 key Big title § B]U', self::text(self::render($css, "<h1 data-k=\"key\">Big\n title</h1>"))[0]);
    }

    #[Test]
    public function table_rows_can_be_targets_and_set_strings(): void
    {
        $css = 'tr.m { string-set: s attr(id) } a::after { content: "="target-counter(attr(href), page) }'
            .' @page { @top-center { content: "["string(s, last)"]" } }';
        $rows = str_repeat('<tr><td>x</td></tr>', 12);
        $result = self::render($css, "<a href=\"#row\">r</a><table>$rows<tr class=\"m\" id=\"row\"><td>y</td></tr></table>");

        $pages = self::text($result);
        self::assertStringContainsString('r=2', $pages[0]);
        self::assertStringContainsString('[row]', $pages[1]);
    }

    #[Test]
    public function running_elements_leave_the_flow_and_show_in_margin_boxes_from_their_page_on(): void
    {
        $css = '.r { position: running(head) } @page { @top-left { content: element(head) } }';
        $result = self::render($css, '<div class="r">Alpha <b>one</b></div><h1 style="break-before: page">A</h1><p>body</p>'
            .'<div style="break-before: page"><div class="r">Beta</div>B</div><p style="break-before: page">C</p>');

        self::assertSame([], $result->warnings());
        self::assertSame(['A body Alpha one', 'B Beta', 'C Beta'], self::text($result));
    }

    #[Test]
    public function headers_cannot_ask_for_page_numbers_of_targets(): void
    {
        $result = self::document('', '<p>x</p>')
            ->css('a::after { content: target-counter(attr(href), page) }')->header('<p id="h"><a href="#h">h</a></p>')->render();

        self::assertStringContainsString('Headers and footers cannot use', implode("\n", $result->warnings()));
    }

    #[Test]
    public function other_position_values_are_still_reported(): void
    {
        $result = self::render('p { position: absolute } div { position: static }', '<p>x</p>');

        self::assertSame(['Ignored unsupported CSS property "position"'], $result->warnings());
    }

    private static function document(string $css, string $body): Document
    {
        return Papyrus::html('<!DOCTYPE html><style>'.self::PAGE.$css.'</style><body>'.$body);
    }

    private static function render(string $css, string $body): PdfResult
    {
        return self::document($css, $body)->render();
    }

    /** @return list<string> the words of each page, in the order painted */
    private static function text(PdfResult $result): array
    {
        return array_map(
            static fn (array $page): string => implode(' ', array_column($page['words'], 'text')),
            PdfInspector::pages($result->bytes()),
        );
    }
}
