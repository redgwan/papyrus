<?php

declare(strict_types=1);

namespace Papyrus\Tests\EndToEnd;

use Papyrus\Document;
use Papyrus\Limits;
use Papyrus\Papyrus;
use Papyrus\PapyrusException;
use Papyrus\PdfResult;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** Footnotes together with the rest: contents, bookmarks, headers, links, page parts. Read back from the PDF. */
final class FootnotesTest extends TestCase
{
    private const string PAGE = '<style>@page { size: 400px 300px; margin: 50px } body { margin: 0; font-size: 12px; line-height: 20px }
        h1, h2, p { margin: 0; font-size: 12px; line-height: 20px } .f { float: footnote; font-size: 10px; line-height: 12px }</style>';

    protected function setUp(): void
    {
        if (! PdfInspector::has('pdftotext')) {
            self::markTestSkipped('pdftotext is not installed');
        }
    }

    #[Test]
    public function a_note_stands_at_the_bottom_of_its_page_and_after_the_text(): void
    {
        $result = self::html('<p>one<span class=f>first note</span> two</p><p>three<span class=f>second</span></p><p style="break-before:page">next<span class=f>third</span></p>')->render();

        self::assertSame(['one 1 two three 2 1. first note 2. second', 'next 3 3. third'], self::text($result));
        $words = PdfInspector::pages($result->bytes())[0]['words'];
        $last = $words[count($words) - 1];
        // The content area ends 250px or 187.5pt from the top, and a line is 9pt high.
        self::assertGreaterThan(178.0, $last['y1']);
        self::assertLessThan(189.5, $last['y1']);
        self::assertSame([], $result->warnings());
    }

    #[Test]
    public function calls_and_notes_link_to_each_other(): void
    {
        $bytes = self::html('<p>one<span class=f>a</span> <a href="https://example.org/">site<span class=f id=mine>b</span></a></p><p id="footnote-1">taken</p>')->render()->bytes();

        $links = PdfInspector::links($bytes);
        self::assertSame(['https://example.org/'], array_values(array_unique($links['uris'])));
        self::assertCount(4, array_unique($links['targets']));
        $names = PdfInspector::destinations($bytes);
        foreach ($links['targets'] as $target) {
            self::assertContains($target, $names);
        }
        // The note keeps its own id, and the ids that are made up avoid those of the document.
        self::assertStringContainsString('mine', implode(' ', $links['targets']));
        self::assertSame(1, count(array_filter($names, static fn (string $name): bool => preg_match('/footnote-1$/', $name) === 1)));
    }

    #[Test]
    public function headings_keep_their_notes_out_of_contents_bookmarks_and_running_headers(): void
    {
        $result = self::html('<style>@page { @top-center { content: string(t) " / " string(u) } } h1 { string-set: t content(), u content(text) } a::after { content: target-text(attr(href)) }</style>'
            .'<p><a href="#c">see </a></p><h1 id=c>Chapter<span class=f>hidden</span> one</h1>')->tableOfContents()->render();

        self::assertSame(['Chapter one'], PdfInspector::outline($result->bytes()));
        $text = implode(' ', self::text($result));
        self::assertSame(1, substr_count($text, 'hidden'), $text);
        self::assertStringContainsString('Chapter one / Chapter one', $text);
        self::assertStringContainsString('see Chapter one', $text);
        self::assertSame(1, substr_count($text, 'Chapter 1 one'), $text);
    }

    #[Test]
    public function the_note_of_a_repeated_table_header_is_printed_once(): void
    {
        $result = self::html('<table><thead><tr><th>Net<span class=f>without tax</span></th></tr></thead>'.str_repeat('<tr><td>row</td></tr>', 25).'</table>')->render();

        $pages = self::text($result);
        self::assertGreaterThan(2, count($pages));
        foreach ($pages as $page) {
            self::assertStringStartsWith('Net 1 ', $page);
        }
        self::assertSame(1, substr_count(implode(' ', $pages), 'without tax'));
        self::assertStringEndsWith('without tax', $pages[0]);
        self::assertGreaterThan(2, count(PdfInspector::links($result->bytes())['targets']), 'every copy links to the note');
    }

    #[Test]
    public function numbers_can_start_again_on_each_page_and_in_each_chapter(): void
    {
        $notes = '<p>a<span class=f>x</span> b<span class=f>y</span></p>';
        $body = $notes.'<h1 style="break-before:page">B</h1>'.$notes;

        self::assertSame(['a 1 b 2 1. x 2. y', 'B a 3 b 4 3. x 4. y'], self::text(self::html($body)->render()));
        self::assertSame(['a 1 b 2 1. x 2. y', 'B a 1 b 2 1. x 2. y'], self::text(self::html('<style>@page { counter-reset: footnote }</style>'.$body)->render()));
        self::assertSame(['a 1 b 2 1. x 2. y', 'B a 1 b 2 1. x 2. y'], self::text(self::html('<style>h1 { counter-reset: footnote }</style>'.$body)->render()));
    }

    #[Test]
    public function numbers_can_be_bangla(): void
    {
        $result = self::html('<style>::footnote-call { content: counter(footnote, bengali) } ::footnote-marker { content: counter(footnote, bengali-consonants) ") " }</style>'
            .'<p>নদী<span class=f>জল</span> বই<span class=f>পাতা</span></p>')->render();

        self::assertSame(['নদী ১ বই ২ ক) জল খ) পাতা'], self::text($result));
    }

    #[Test]
    public function numbers_per_page_that_never_settle_end_with_a_warning(): void
    {
        // The second call is wide, so it goes to the next page, where it is the first and narrow, and fits before the break again.
        $css = '<style>@page { size: 200px 44px; margin: 0; counter-reset: footnote; @footnote { margin: 0; border: 0; padding: 0 } }
            ::footnote-call { content: counter(footnote, symbols(fixed "i" "WWWWWWWWWWWWWWW")); font-size: 12px }</style>';
        $result = self::html($css.'<p style="orphans:1;widows:1">aa<span class=f>x</span> bb<span class=f>y</span></p>')->render();

        $text = implode(' ', self::text($result));
        self::assertSame(1, substr_count($text, 'x'), $text);
        self::assertSame(1, substr_count($text, 'y'), $text);
        self::assertSame(['Footnote numbers that start again on each page did not settle after 5 layout passes; some may be wrong'], $result->warnings());
    }

    #[Test]
    public function pages_of_notes_only_have_their_header_and_count(): void
    {
        $result = self::html('<style>@page { background: #def; @top-left { content: "head" } @bottom-left { content: counter(page) " of " counter(pages) } }</style>'
            .'<p>a<span class=f>'.implode('<br>', range(1, 60)).'</span></p>')->render();

        $pages = self::text($result);
        $count = count($pages);
        self::assertGreaterThan(3, $count);
        foreach ($pages as $i => $page) {
            self::assertStringContainsString('head', $page);
            self::assertStringContainsString(($i + 1)." of $count", $page);
            self::assertStringContainsString('0.8667 0.9333 1 rg', PdfInspector::contents($result->bytes())[$i]['content']);
        }
    }

    #[Test]
    public function notes_go_with_restarted_pages_mirrored_margins_and_added_documents(): void
    {
        $added = Papyrus::html('<p>added<span style="float:footnote">other</span></p>');
        $result = self::html('<style>@page :left { margin-left: 80px; margin-right: 20px } @page { @bottom-left { content: counter(page) } } h1 { break-before: page; counter-reset: page 1 }</style>'
            .'<p>front<span class=f>x</span></p><h1>main<span class=f>y</span></h1>')->prepend($added)->append($added)->render();

        self::assertSame(['added 1 1. other', 'front 1 1. x 1', 'main 2 2. y 1', 'added 1 1. other'], self::text($result));
        self::assertSame('', PdfInspector::has('qpdf') ? PdfInspector::check($result->bytes()) : '');
        $links = PdfInspector::links($result->bytes())['targets'];
        self::assertCount(8, array_unique($links));
    }

    #[Test]
    public function headers_and_footers_print_the_note_in_place(): void
    {
        $result = self::html('<p>a</p>')->header('<div>head<span style="float:footnote">note</span></div>')->render();

        self::assertStringContainsString('head note', implode(' ', self::text($result)));
        self::assertStringContainsString('Footnotes work in the text of the document only', implode("\n", $result->warnings()));
    }

    #[Test]
    public function too_many_notes_are_refused(): void
    {
        $this->expectException(PapyrusException::class);
        $this->expectExceptionMessage('more than 2 footnotes');

        self::html(str_repeat('<p>a<span class=f>x</span></p>', 3))->limits(new Limits(maxFootnotes: 2))->render();
    }

    private static function html(string $html): Document
    {
        return Papyrus::html(self::PAGE.$html);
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
