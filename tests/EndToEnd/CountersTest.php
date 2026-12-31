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

    /** @return iterable<string, array{string}> */
    public static function selfContainedToc(): iterable
    {
        yield 'self-closing' => ['<p>intro</p><toc/><h1>One</h1><p>text</p>'];
        yield 'unclosed' => ['<p>intro</p><toc><h1>One</h1><p>text</p>'];
    }

    #[Test]
    #[DataProvider('selfContainedToc')]
    public function a_toc_element_that_swallows_what_follows_loses_nothing(string $body): void
    {
        $result = self::document('', $body)->tableOfContents()->render();

        self::assertSame(['intro One 1 One text'], self::text($result));
    }

    /** @return iterable<string, array{string, int}> */
    public static function trailingMarks(): iterable
    {
        yield 'running element' => ['<p style="break-after:page">a</p><div class="r">R</div>', 1];
        yield 'string' => ['<p style="break-after:page">a</p><span class="s"></span>', 1];
        yield 'running element with an id' => ['<p style="break-after:page">a</p><div class="r" id="h">R</div>', 1];
        yield 'after a table, before a wrapped break' => [
            '<div><table style="break-after:page"><tr><td>a</td></tr></table><div class="r">R</div></div>'
            .'<section><div style="break-before:page"><p>b</p></div></section>', 2,
        ];
    }

    #[Test]
    #[DataProvider('trailingMarks')]
    public function marks_beside_a_forced_break_make_no_empty_page(string $body, int $pages): void
    {
        $result = self::render('.r { position: running(h) } .s { string-set: s "X" } @page { @top-center { content: string(s) } }', $body);

        self::assertSame($pages, $result->pageCount());
        self::assertSame([], $result->warnings());
    }

    #[Test]
    public function marks_at_the_end_of_the_document_count_for_its_last_page(): void
    {
        $result = self::render(
            '.s { string-set: s "X" } @page { @top-center { content: "[" string(s, last) "]" } }',
            '<p style="break-after:page">a</p><p style="break-after:page">b</p><span class="s"></span>',
        );

        self::assertSame(['a []', 'b [X]'], self::text($result));
    }

    #[Test]
    public function the_list_item_counter_agrees_with_the_markers(): void
    {
        $css = 'li::before { content: counter(list-item) "/" counters(list-item, ".") "=" }';
        $result = self::render($css, '<ol start="3"><li>a<ol reversed><li>b</li><li>c</li></ol></li><li value="9">d</li><li>e</li></ol>'
            .'<ul><li>f</li></ul>');

        self::assertSame([], $result->warnings());
        $text = self::text($result)[0];
        foreach (['3/3=a', '2/3.2=b', '1/3.1=c', '9/9=d', '10/10=e', '1/1=f'] as $expected) {
            self::assertStringContainsString($expected, $text);
        }
        // The markers show the same numbers.
        self::assertMatchesRegularExpression('~3/3=a 3\\. 2/3\\.2=b 2\\. 1/3\\.1=c 1\\. 9/9=d 9\\. 10/10=e 10\\.~', $text);
    }

    #[Test]
    public function counters_take_the_styles_of_right_to_left_scripts(): void
    {
        $css = 'h1 { counter-increment: c 15 } h1::before { content: counter(c, arabic-indic) " " counter(c, persian) " " counter(c, hebrew) " " }';
        $result = self::render($css, '<h1>x</h1>');

        self::assertSame([], $result->warnings());
        $text = self::text($result)[0];
        self::assertStringContainsString("\u{0661}\u{0665}", $text);
        self::assertStringContainsString("\u{06F1}\u{06F5}", $text);
        self::assertMatchesRegularExpression('/טו|וט/u', $text);
    }

    /** @return iterable<string, array{string, string}> */
    public static function alignments(): iterable
    {
        yield 'centred' => ['body { text-align: center }', '<div class="r">Left</div>'];
        yield 'right' => ['body { text-align: right }', '<div class="r">Left</div>'];
        yield 'right to left' => ['', '<div dir="rtl"><div class="r">Left</div></div>'];
        yield 'blocks inside' => ['body { text-align: center }', '<div class="r"><p>Left</p><p>L</p></div>'];
    }

    #[Test]
    #[DataProvider('alignments')]
    public function an_aligned_running_element_takes_only_its_own_width(string $css, string $body): void
    {
        $page = '.r { position: running(h) } @page { @top-left { content: element(h) } @top-right { content: "Right hand title" } }';
        $result = self::render("$css $page", $body.'<p>x</p>');

        // The title keeps to one line: there is room for both.
        $lines = array_column(PdfInspector::pages($result->bytes())[0]['words'], 'y0', 'text');
        self::assertEqualsWithDelta($lines['Right'], $lines['title'], 0.1);
    }

    /** @return iterable<string, array{string, string}> */
    public static function namedAnchors(): iterable
    {
        yield 'the id of the heading' => ['<a name="intro"></a><h1 id="intro">Introduction</h1><h1>Two</h1>', 'Introduction 2 Two 2'];
        yield 'a generated id' => ['<p><a name="papyrus-toc-1">anchor</a></p><h1>Introduction</h1><h1>Two</h1>', 'Introduction 2 Two 2'];
    }

    /** @param non-empty-string $rows */
    #[Test]
    #[DataProvider('namedAnchors')]
    public function a_named_anchor_does_not_take_the_row_of_a_heading(string $body, string $rows): void
    {
        $result = self::document('', $body)->tableOfContents()->render();

        self::assertSame([], $result->warnings());
        self::assertStringStartsWith($rows, self::text($result)[0]);
    }

    /** @return iterable<string, array{string, list<string>}> */
    public static function runningIds(): iterable
    {
        yield 'in a table' => ['<table><tr><td>a</td></tr><tr><td><div class="r" id="x">R</div></td></tr></table>', ['x']];
        yield 'between rows' => ['<table><tr><td>a</td></tr><tr class="r" id="x"><td>R</td></tr></table>', ['x']];
        yield 'two at the end' => ['<p>a</p><div class="r" id="x">R</div><div class="r" id="y">S</div>', ['x', 'y']];
        yield 'nothing but them' => ['<div class="r" id="x">R</div>', ['x']];
        yield 'one inside another element' => ['<div class="r"><p id="x">R</p><p id="y">S</p></div><p>a</p>', ['x', 'y']];
    }

    #[Test]
    public function a_string_leaves_out_page_counters_with_a_warning(): void
    {
        $result = self::render('p { string-set: s "p" counter(page) "q" } @page { @top-center { content: string(s) } }', '<p>text</p>');

        self::assertSame(['text pq'], self::text($result));
        self::assertStringContainsString('counter(page) works in page margin boxes only', implode("\n", $result->warnings()));
    }

    #[Test]
    public function percentage_heights_work_inside_running_elements(): void
    {
        $css = '.r { position: running(h); height: 40px } @page { margin: 80px; @top-left { content: element(h) } }';
        $image = static fn (string $height): string => '<img style="display:block;height:'.$height.'" src="data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=">';
        // With a date of their own, two files are never alike.
        $created = new \DateTimeImmutable('2026-01-01T00:00:00Z');
        $bytes = static fn (string $height): string => self::document($css, '<div class="r">'.$image($height).'</div><p>x</p>')->created($created)->render()->bytes();

        self::assertSame($bytes('20px'), $bytes('50%'));
        self::assertNotSame($bytes('20px'), $bytes('auto'));
    }

    #[Test]
    public function the_contents_find_headings_in_boxes_of_percentage_heights(): void
    {
        $page = static fn (string $title): string => '<div style="height:900px;break-after:page"><p>top</p><div style="height:100%"><h1>'.$title.'</h1></div><p>foot</p></div>';
        $result = Papyrus::html($page('One').$page('Two'))->tableOfContents(1)->render();
        $words = array_column(PdfInspector::pages($result->bytes())[0]['words'], 'text');

        self::assertSame(3, $result->pageCount());
        self::assertSame(['One', '2', 'Two', '3'], array_values(array_filter($words, static fn (string $word): bool => trim($word, '. ') !== '')));
    }

    /** @param list<string> $ids */
    #[Test]
    #[DataProvider('runningIds')]
    public function links_to_the_ids_of_running_elements_work(string $body, array $ids): void
    {
        $links = implode('', array_map(static fn (string $id): string => "<a href=\"#$id\">to $id</a> ", $ids));
        $result = self::render('.r { position: running(h) }', "<p>$links</p>$body");

        self::assertSame([], $result->warnings());
        self::assertSame($ids, PdfInspector::links($result->bytes())['targets']);
    }

    #[Test]
    public function target_text_of_a_running_element_is_its_own_text(): void
    {
        $result = self::render(
            '.r { position: running(h) } a::after { content: "[" target-text(attr(href)) "]" }',
            '<p><a href="#x"></a></p><div class="r" id="x">Running</div><p>Following</p>',
        );

        self::assertStringContainsString('[Running]', self::text($result)[0]);
    }

    #[Test]
    public function a_running_heading_has_its_own_title_in_the_contents(): void
    {
        $result = self::document('h1 { position: running(h) }', '<h1>Running</h1><p>Following</p>')->tableOfContents()->render();

        self::assertSame([], $result->warnings());
        self::assertStringStartsWith('Running 2', self::text($result)[0]);
    }

    /** @return iterable<string, array{string}> */
    public static function tablesWithColumns(): iterable
    {
        yield 'column' => ['<div style="display:table">%s<div style="display:table-column"></div>'
            .'<div style="display:table-row"><div style="display:table-cell">c</div></div></div>'];
        yield 'column group' => ['<div style="display:table">%s<div style="display:table-column-group"></div>'
            .'<div style="display:table-row"><div style="display:table-cell">c</div></div></div>'];
        yield 'inside a column group' => ['<div style="display:table"><div style="display:table-column-group">%s'
            .'<div style="display:table-column"></div></div><div style="display:table-row"><div style="display:table-cell">c</div></div></div>'];
        yield 'alone in a row group' => ['<table><tbody>%s</tbody><tbody><tr><td>c</td></tr></tbody></table>'];
        yield 'alone in the table' => ['<table>%s</table><p>c</p>'];
        yield 'before a caption' => ['<table>%s<caption>c</caption><tr><td>d</td></tr></table>'];
    }

    #[Test]
    #[DataProvider('tablesWithColumns')]
    public function a_running_element_beside_empty_table_parts_is_not_lost(string $table): void
    {
        $result = self::render(
            '.r { position: running(h) } @page { @top-center { content: element(h) } }',
            sprintf($table, str_starts_with($table, '<table') ? '<tr class="r"><td>Head</td></tr>' : '<div class="r">Head</div>'),
        );

        self::assertStringContainsString('Head', self::text($result)[0]);
    }

    #[Test]
    public function a_document_cannot_pose_as_the_table_of_contents(): void
    {
        $body = '<p data-papyrus-toc="x">kept</p><p data-papyrus-toc="">also</p><h1 data-papyrus-id="y" id="h">t</h1><a href="#h">go</a>';
        $result = self::render('', $body);

        self::assertSame([], $result->warnings());
        self::assertSame('kept also t go', self::text($result)[0]);
        self::assertSame(['h'], PdfInspector::links($result->bytes())['targets']);
    }

    /** @return iterable<string, array{string}> */
    public static function hiddenHeadings(): iterable
    {
        yield 'hidden attribute' => ['<h1 id="x" hidden>Secret draft</h1>'];
        yield 'display none' => ['<h1 id="x" style="display:none">Secret draft</h1>'];
        yield 'closed details' => ['<details><summary>s</summary><h1 id="x">Secret draft</h1></details>'];
    }

    #[Test]
    #[DataProvider('hiddenHeadings')]
    public function a_hidden_heading_gets_no_row_when_its_id_is_used_again(string $heading): void
    {
        $css = 'a.ref::after { content: target-text(attr(href)) }';
        $body = $heading.'<p id="x">A long paragraph.</p><h1>Real</h1><a class="ref" href="#x">see </a>';
        $result = self::document($css, $body)->tableOfContents()->render();

        self::assertSame([], $result->warnings());
        $pages = self::text($result);
        self::assertStringStartsWith('Real 2', $pages[0]);
        self::assertStringNotContainsString('paragraph', $pages[0]);
        // The author's own reference still reaches the paragraph.
        self::assertStringContainsString('see A long paragraph.', $pages[1]);
    }

    /** @return iterable<string, array{string}> */
    public static function blankIds(): iterable
    {
        yield 'trailing space' => ['intro '];
        yield 'leading space' => [' intro'];
        yield 'tab and newline' => ["\tintro\n"];
    }

    #[Test]
    #[DataProvider('blankIds')]
    public function a_heading_with_blanks_around_its_id_has_a_row(string $id): void
    {
        $result = self::document('', "<h1 id=\"$id\">Introduction</h1>")->tableOfContents()->render();

        self::assertSame([], $result->warnings());
        self::assertStringStartsWith('Introduction 2', self::text($result)[0]);
        self::assertCount(2, PdfInspector::links($result->bytes())['targets']);
    }

    /** @return iterable<string, array{string}> */
    public static function placelessEnds(): iterable
    {
        yield 'empty row group' => ['<table><tr><td>c</td></tr><tbody></tbody></table>'];
        yield 'only a column group' => ['<table><colgroup></colgroup></table>'];
        yield 'in the last cell, before an empty row group' => ['<table><tr><td>c<div class="r" id="y">S</div></td></tr><tbody></tbody></table>'];
    }

    #[Test]
    #[DataProvider('placelessEnds')]
    public function the_id_of_a_running_element_at_the_end_is_not_lost(string $before): void
    {
        $result = self::render('.r { position: running(h) }', '<a href="#x">go</a>'.$before.'<div class="r" id="x">R</div>');

        self::assertSame([], $result->warnings());
        self::assertSame(['x'], PdfInspector::links($result->bytes())['targets']);
    }

    #[Test]
    public function css_cannot_change_the_list_item_counter(): void
    {
        $result = self::render('ol { counter-reset: list-item 7 } li::after { content: counter(list-item) }', '<ol><li>a</li></ol>');

        self::assertStringContainsString('a1', self::text($result)[0]);
        self::assertStringContainsString('"list-item" counter follows the list markers', implode("\n", $result->warnings()));
    }

    #[Test]
    public function headings_without_a_box_or_text_get_no_row(): void
    {
        $body = '<toc></toc><details><summary>s</summary><h1>Closed</h1></details><h1></h1><h1><span style="display:none">x</span></h1><h1>Open</h1>';
        $result = self::document('', $body)->tableOfContents()->render();

        self::assertSame([], $result->warnings());
        self::assertStringStartsWith('Open 1 s', self::text($result)[0]);
        self::assertSame(['papyrus-toc-4', 'papyrus-toc-4'], PdfInspector::links($result->bytes())['targets']);
    }

    #[Test]
    public function contents_that_lose_every_row_add_no_page(): void
    {
        $result = self::document('', '<h1></h1><p>a</p>')->tableOfContents()->render();

        self::assertSame(1, $result->pageCount());
        self::assertSame([], $result->warnings());
    }

    #[Test]
    public function a_heading_with_a_duplicate_id_keeps_it_for_the_stylesheet(): void
    {
        $result = self::document('h1#d { text-transform: uppercase }', '<p id="d">x</p><h1 id="d">two</h1>')->tableOfContents()->render();

        self::assertStringEndsWith('x TWO', implode(' ', self::text($result)));
    }

    /** @return iterable<string, array{string}> */
    public static function runningInTables(): iterable
    {
        yield 'row' => ['<table><tr><td>a</td></tr>%s<tr><td>b</td></tr></table>', '<tr class="r"><td>R</td></tr>'];
        yield 'last row' => ['<table><tr><td>a</td></tr>%s</table>', '<tr class="r"><td>R</td></tr>'];
        yield 'css table' => ['<div style="display:table;border-spacing:0 10px">%s<div style="display:table-row">'
            .'<div style="display:table-cell">c</div></div></div>', '<div class="r">R</div>'];
    }

    #[Test]
    #[DataProvider('runningInTables')]
    public function a_running_element_in_a_table_leaves_no_row(string $table, string $running): void
    {
        $css = '.r { position: running(h) } table { border-spacing: 0 10px }';
        $with = self::render($css, sprintf($table, $running).'<p>after</p>');
        $without = self::render($css, sprintf($table, '').'<p>after</p>');

        self::assertSame(PdfInspector::contents($without->bytes()), PdfInspector::contents($with->bytes()));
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
