<?php

declare(strict_types=1);

namespace Papyrus\Tests\EndToEnd;

use Papyrus\Papyrus;
use Papyrus\PdfResult;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** ::first-letter and drop caps, read back from the PDF. */
final class DropCapsTest extends TestCase
{
    private const string PAGE = '<style>@page { size: 400px 300px; margin: 50px } body { margin: 0; font-size: 12px; line-height: 20px }
        h1, h2, p, ul, li { margin: 0; padding: 0; font-size: 12px; line-height: 20px }
        .cap::first-letter { float: left; font-size: 48px; line-height: 40px; margin-right: 4px }</style>';

    private const string IMAGE = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

    private const string TEXT = 'Morning came slowly to the harbour town and the boats that had waited all night for the tide began to stir on their ropes while a baker opened her shutters and two gulls argued.';

    protected function setUp(): void
    {
        if (! PdfInspector::has('pdftotext')) {
            self::markTestSkipped('pdftotext is not installed');
        }
    }

    #[Test]
    public function lines_stand_beside_the_cap_and_then_below_it(): void
    {
        $result = self::render('<p class="cap">'.self::TEXT.'</p>');

        $words = PdfInspector::pages($result->bytes())[0]['words'];
        // The word is whole, with the letter that is drawn large.
        self::assertSame('Morning', $words[0]['text']);
        $starts = self::lineStarts($words);
        // Two lines of 20px beside a cap of 40px, then from the margin again (37.5pt).
        self::assertGreaterThan(60.0, $starts[0]);
        self::assertSame($starts[0], $starts[1]);
        self::assertSame(37.5, $starts[2]);
        self::assertStringContainsString(' 36 Tf', PdfInspector::contents($result->bytes())[0]['content']);
        self::assertSame([], $result->warnings());
    }

    /** @return iterable<string, array{string, string}> HTML and the text read from it */
    public static function words(): iterable
    {
        yield 'a quotation mark' => ['<p class="cap">“Come in,” she said.</p>', '“Come in,” she said.'];
        yield 'a word of one letter' => ['<p class="cap">A dog sat.</p>', 'A dog sat.'];
        yield 'nested inline elements' => ['<p class="cap"><em><strong>Deep</strong></em> inside</p>', 'Deep inside'];
        yield 'punctuation in another element' => ['<p class="cap">“<em>Why</em> not?”</p>', '“Why not?”'];
        yield 'the letter in its own element' => ['<p class="cap"><b>S</b>plit word</p>', 'Split word'];
        yield 'text before the element' => ['<style>.q::before { content: "“" }</style><p class="cap q">Quoted</p>', '“Quoted'];
        yield 'white space before' => ["<p class=\"cap\">\n   Spaced out</p>", 'Spaced out'];
        yield 'Bangla' => ['<p class="cap">ছোট নদী</p>', 'ছোট নদী'];
        yield 'a whole Hindi word' => ['<p class="cap">स्त्री और</p>', 'स्त्री और'];
        yield 'raised, not floated' => ['<style>p::first-letter { font-size: 40px }</style><p>“Very” big</p>', '“Very” big'];
        yield 'a list item' => ['<ul><li class="cap">Listed words</li></ul>', 'Listed words'];
        yield 'a table cell' => ['<table><tr><td class="cap">Celled words</td></tr></table>', 'Celled words'];
        yield 'capitals' => ['<style>.u::first-letter { text-transform: uppercase }</style><p class="cap u">small start</p>', 'Small start'];
    }

    #[Test]
    #[DataProvider('words')]
    public function the_text_reads_whole_and_in_order(string $html, string $text): void
    {
        self::assertSame($text, implode(' ', self::text(self::render($html))));
    }

    /** @return iterable<string, array{string, string}> */
    public static function joined(): iterable
    {
        yield 'Arabic' => ['ar', 'محمد يقرأ كتابا'];
        yield 'Arabic, lam and alef' => ['ar', 'لازم أن نقرأ'];
        yield 'Arabic, lam and alef as a word' => ['ar', 'لا تخف'];
        yield 'Persian' => ['fa', 'بهار آمد و باغ'];
        yield 'Persian in quotation marks' => ['fa', '«سلام» گفت'];
        yield 'Urdu' => ['ur', 'کتاب ہمارا دوست'];
        yield 'Urdu, a letter with madda' => ['ur', 'آپ کہاں ہیں'];
    }

    #[Test]
    #[DataProvider('joined')]
    public function joined_scripts_read_whole(string $language, string $text): void
    {
        $result = self::render("<style>.cap::first-letter { float: right }</style><p class=\"cap\" dir=\"rtl\" lang=\"$language\">$text</p>");

        // Readers of the PDF add direction marks around the text.
        $read = preg_replace('/[\x{200D}\x{200E}\x{200F}\x{202A}-\x{202E}\x{FDD0}]/u', '', self::read($result));
        self::assertSame($text, (string) $read);
        self::assertSame([], $result->warnings());
    }

    /** @return iterable<string, array{string, string}> */
    public static function spaces(): iterable
    {
        yield 'a number from ::before' => ['<style>.c { counter-increment: k } .c::before { content: counter(k) ". " }</style><p class="cap c">First</p>', '1. First'];
        yield 'a space that ends the element of the letter' => ['<p class="cap"><b>A </b>tree</p>', 'A tree'];
        yield 'a space in an element of its own' => ['<p class="cap"><b>A</b><i> </i>tree</p>', 'A tree'];
    }

    #[Test]
    #[DataProvider('spaces')]
    public function a_space_after_the_letter_in_another_element_is_kept(string $html, string $text): void
    {
        self::assertSame($text, self::read(self::render($html)));
    }

    /**
     * PDFium reads the glyph where ActualText is empty, and MuPDF takes the first glyph of a span
     * for its first character. A line end and a blank glyph answer both.
     */
    #[Test]
    public function the_large_letter_reads_as_a_line_end_and_the_word_starts_with_a_blank(): void
    {
        foreach (['<p class="cap">Morning</p>', '<p class="cap" style="letter-spacing: 1px">Morning</p>'] as $html) {
            $content = PdfInspector::contents(self::render($html)->bytes())[0]['content'];

            self::assertStringContainsStringIgnoringCase('/ActualText <FEFF000A>', $content);
            self::assertStringNotContainsStringIgnoringCase('/ActualText <FEFF>', $content);
            // "Mo": the span of the first cluster begins with the blank glyph, not with "o".
            self::assertMatchesRegularExpression('/ActualText <FEFF004D006F>>> BDC\s+(?:BT[^<\[]*)?\[?<0003/i', $content);
        }
    }

    /** @return iterable<string, array{string, string}> */
    public static function directions(): iterable
    {
        yield 'a number in right-to-left text' => ['<p class="cap" dir="rtl">שלום 2024 עולם</p>', 'עולם 2024 שלום'];
        yield 'a Latin word first in right-to-left text' => ['<p class="cap" dir="rtl">Test שלום</p>', 'שלום Test'];
        yield 'an Arabic word first in left-to-right text' => ['<p class="cap">محمد reads books</p>', 'محمد reads books'];
    }

    #[Test]
    #[DataProvider('directions')]
    public function the_letter_is_read_with_the_word_it_began_in_either_direction(string $html, string $raw): void
    {
        $words = implode(' ', array_column(PdfInspector::pages(self::render($html)->bytes())[0]['words'], 'text'));
        // With positions, poppler gives a right-to-left word from left to right.
        $words = implode(' ', array_map(
            static fn (string $word): string => preg_match('/[\x{0590}-\x{06FF}]/u', $word) === 1 ? implode('', array_reverse(mb_str_split($word))) : $word,
            explode(' ', (string) preg_replace('/[\x{200E}\x{200F}\x{202A}-\x{202E}]/u', '', $words)),
        ));

        $expected = explode(' ', $raw);
        $actual = explode(' ', $words);
        sort($expected);
        sort($actual);
        self::assertSame($expected, $actual);
    }

    #[Test]
    public function from_right_to_left_the_letter_is_read_from_a_span_that_has_width(): void
    {
        // PDFium skips a span without width, and one blank glyph alone has none.
        foreach (['שלום עולם' => 1, '“שלום” אמר' => 2] as $text => $characters) {
            $content = PdfInspector::contents(self::render("<p class=\"cap\" dir=\"rtl\">$text</p>")->bytes())[0]['content'];
            preg_match_all('/ActualText <FEFF(?:05E9|201C)>>> BDC\s+\[([^\]]*)\] TJ/i', $content, $spans);

            self::assertCount($characters, $spans[1], $text);
            foreach ($spans[1] as $span) {
                self::assertSame(2, preg_match_all('/<[0-9A-F]{4}>/i', $span), $text);
            }
        }
    }

    #[Test]
    public function the_character_that_stands_for_a_joiner_cannot_come_from_the_document(): void
    {
        $result = self::render("<p>a\u{FDD0}b</p>");

        self::assertStringContainsString("\u{FFFD}", implode('', self::text($result)));
    }

    #[Test]
    public function a_paragraph_is_split_below_its_cap(): void
    {
        $result = self::render('<p>'.str_repeat('x<br>', 7).'</p><p class="cap">'.self::TEXT.' '.self::TEXT.'</p>');

        $pages = self::text($result);
        self::assertStringContainsString('Morning', $pages[0]);
        self::assertStringContainsString('argued.', $pages[1]);
    }

    #[Test]
    public function a_running_element_has_its_first_letter_and_every_page_reads_it(): void
    {
        $result = self::render('<style>.head { position: running(head) } @page { @top-left { content: element(head) } }
            p.more { break-before: page }</style><p class="head cap">Heading</p><p>a</p><p class="more">b</p><p class="more">c</p>');

        $contents = PdfInspector::contents($result->bytes());
        foreach ($contents as $page) {
            self::assertStringContainsString(' 36 Tf', $page['content']);
        }
        self::assertSame(['a Heading', 'b Heading', 'c Heading'], self::text($result));
    }

    /** @return iterable<string, array{string}> */
    public static function pageNumbersFirst(): iterable
    {
        $css = '<style>.n::before { content: target-counter("#end", page) }</style>';
        yield 'in the text' => [$css.'<p class="cap"><span class="n"></span> chapter</p><p id="end">end</p>'];
        yield 'in a running element' => [$css.'<style>.head { position: running(head) } @page { @top-left { content: element(head) } }</style>
            <p class="head cap"><span class="n"></span> chapter</p><p id="end">end</p>'];
    }

    #[Test]
    #[DataProvider('pageNumbersFirst')]
    public function a_page_number_at_the_start_leaves_no_first_letter(string $html): void
    {
        self::assertStringNotContainsString(' 36 Tf', PdfInspector::contents(self::render($html)->bytes())[0]['content']);
    }

    /** @return iterable<string, array{string}> Text drawn by the font, and text drawn glyph by glyph */
    public static function spaced(): iterable
    {
        yield 'Latin' => ['Morning light'];
        yield 'Bangla' => ['ছোট নদী'];
    }

    #[Test]
    #[DataProvider('spaced')]
    public function letter_spacing_is_the_same_after_a_letter_that_is_read_with_the_word(string $text): void
    {
        $edges = static fn (string $color): array => array_column(PdfInspector::pages(self::render(
            "<style>.cap::first-letter { color: $color }</style><p class=\"cap\" style=\"letter-spacing: 3px\">$text</p>",
        )->bytes())[0]['words'], 'x1');

        // A transparent letter is not drawn, so the word after it is written as any other.
        $plain = $edges('transparent');
        $split = $edges('black');
        self::assertEqualsWithDelta(end($plain), end($split), 0.01);
    }

    #[Test]
    public function text_drawn_glyph_by_glyph_is_read_the_same_way(): void
    {
        $content = PdfInspector::contents(self::render('<p class="cap">ছোট নদী</p>')->bytes())[0]['content'];

        self::assertStringContainsStringIgnoringCase('/ActualText <FEFF000A>', $content);
        self::assertStringNotContainsStringIgnoringCase('/ActualText <FEFF>', $content);
        // The letter and the next syllable, on a blank glyph and then the syllable's own.
        self::assertMatchesRegularExpression('/ActualText <FEFF099B09CB099F>>> BDC\s+\[<[0-9A-F]{8}>\] TJ/i', $content);
    }

    #[Test]
    public function every_repeated_header_has_its_first_letter_and_reads_it(): void
    {
        $rows = str_repeat('<tr><td>row</td></tr>', 20);
        $result = self::render("<table><thead><tr><th class=\"cap\">Heading</th></tr></thead>$rows</table>");

        $pages = self::text($result);
        self::assertGreaterThan(1, count($pages));
        foreach (PdfInspector::contents($result->bytes()) as $number => $page) {
            self::assertStringContainsString(' 36 Tf', $page['content']);
            self::assertStringStartsWith('Heading row', $pages[$number]);
        }
    }

    #[Test]
    public function only_a_letter_that_shows_and_a_word_that_shows_are_read_together(): void
    {
        foreach (['.cap::first-letter { color: transparent }', '.cap { color: transparent } .cap::first-letter { color: red }',
            '.cap { visibility: hidden }', '.cap::first-letter { font-size: 0 }'] as $css) {
            $content = PdfInspector::contents(self::render("<style>$css</style><p class=\"cap\">Word</p>")->bytes())[0]['content'];

            self::assertStringNotContainsStringIgnoringCase('FEFF000A', $content, $css);
            self::assertStringNotContainsStringIgnoringCase('FEFF0057006F', $content, $css);
        }
    }

    #[Test]
    public function a_letter_over_two_elements_keeps_its_sides_outside_from_right_to_left(): void
    {
        $result = self::render('<style>p::first-letter { padding: 0 15px }</style><p dir="rtl"><b>"</b>שלום</p>');

        // With padding between them, the quotation mark and the letter would be two words.
        self::assertContains('ש"', array_column(PdfInspector::pages($result->bytes())[0]['words'], 'text'));
    }

    /** @return iterable<string, array{string, string, string}> a heading, its language and its first letter */
    public static function headings(): iterable
    {
        yield 'initials' => ['A.B. Smith', 'en', 'A'];
        yield 'a comma' => ['A, b', 'en', 'A'];
        yield 'punctuation before stays' => ['“Why”', 'en', '“W'];
        yield 'a whole syllable' => ['ছোট নদী', 'bn', 'ছো'];
        yield 'Dutch' => ['IJsland', 'nl', 'IJ'];
        yield 'punctuation only' => ['...', 'en', ''];
    }

    #[Test]
    #[DataProvider('headings')]
    public function strings_and_target_text_take_the_whole_first_letter(string $heading, string $language, string $letter): void
    {
        $result = self::render("<style>h2 { string-set: a content(first-letter) }
            @page { @top-left { content: '[' string(a) ']' } } a::after { content: '[' target-text(attr(href url), first-letter) ']' }</style>
            <h2 id=\"t\" lang=\"$language\">$heading</h2><a href=\"#t\"></a>");

        // The heading, the target's letter after the link, and the string in the margin box.
        self::assertSame(["$heading [$letter] [$letter]"], self::text($result));
    }

    #[Test]
    public function bookmarks_strings_and_contents_keep_the_word(): void
    {
        $result = self::render('<style>h2::first-letter { float: left; font-size: 30px } h2 { string-set: title content(text) }
            @page { @top-left { content: string(title) } } a::after { content: target-text(attr(href url)) }
            a::first-letter { color: red } p::first-letter { float: left; font-size: 30px }</style>
            <p><a href="#one">See </a></p><h2 id="one">Chapter</h2>');

        self::assertSame(['Chapter'], PdfInspector::outline($result->bytes()));
        self::assertSame(['See Chapter Chapter Chapter'], self::text($result));
    }

    /** @return iterable<string, array{string}> */
    public static function withoutOne(): iterable
    {
        yield 'a picture first' => ['<p class="cap"><img src="'.self::IMAGE.'" width="5" height="5">Text</p>'];
        yield 'a line break first' => ['<p class="cap"><br>Text</p>'];
        yield 'punctuation only' => ['<p class="cap">...</p><p>Text</p>'];
        yield 'an empty paragraph' => ['<p class="cap"></p><p>Text</p>'];
        yield 'a table' => ['<div class="cap"><table><tr><td>Text</td></tr></table></div>'];
        yield 'an inline element' => ['<p><span class="cap">Text</span></p>'];
    }

    #[Test]
    #[DataProvider('withoutOne')]
    public function some_boxes_have_no_first_letter(string $html): void
    {
        self::assertStringNotContainsString(' 36 Tf', PdfInspector::contents(self::render($html)->bytes())[0]['content']);
    }

    #[Test]
    public function a_block_child_gives_the_letter_and_the_inner_rule_wins(): void
    {
        $result = self::render('<style>div::first-letter { font-size: 20px } p::first-letter { font-size: 30px }</style>
            <div><p>Inner</p></div>');
        $content = PdfInspector::contents($result->bytes())[0]['content'];

        self::assertStringContainsString(' 22.5 Tf', $content);
        self::assertStringNotContainsString(' 15 Tf', $content);
    }

    #[Test]
    public function other_properties_give_a_warning(): void
    {
        $result = self::render('<style>p::first-letter { color: red; position: relative; text-align: right; width: 4px }</style><p>Text</p>');

        self::assertEqualsCanonicalizing([
            'Ignored unsupported CSS property "position"',
            '"text-align" does not apply to ::first-letter',
            '"width" does not apply to ::first-letter',
        ], $result->warnings());
    }

    #[Test]
    public function the_cap_and_the_lines_beside_it_stay_on_one_page(): void
    {
        // Every number of lines before the paragraph, so that the page ends at every place in it.
        for ($lines = 0; $lines <= 12; $lines++) {
            $result = self::render('<style>p { orphans: 1; widows: 1 }</style><p>'.str_repeat('x<br>', $lines).'</p><p class="cap">'.self::TEXT.'</p>');
            foreach (PdfInspector::contents($result->bytes()) as $number => $page) {
                $hasCap = str_contains($page['content'], ' 36 Tf');
                $words = array_column(PdfInspector::pages($result->bytes())[$number]['words'], 'text');
                self::assertSame($hasCap, in_array('Morning', $words, true), "$lines lines before, page $number");
                if ($hasCap) {
                    $starts = self::lineStarts(array_values(array_filter(
                        PdfInspector::pages($result->bytes())[$number]['words'],
                        static fn (array $word): bool => $word['text'] !== 'x',
                    )));
                    self::assertGreaterThan(1, count($starts), "$lines lines before");
                    self::assertSame($starts[0], $starts[1], "$lines lines before");
                }
            }
        }
    }

    #[Test]
    public function text_after_a_short_paragraph_goes_beside_the_cap(): void
    {
        $words = PdfInspector::pages(self::render('<p class="cap">Hi.</p><p>Next one.</p>')->bytes())[0]['words'];

        self::assertSame(['Hi.', 'Next', 'one.'], array_column($words, 'text'));
        self::assertGreaterThan(37.5, $words[1]['x0']);
    }

    #[Test]
    public function a_page_lower_than_the_cap_still_gets_all_the_text(): void
    {
        $result = Papyrus::html('<style>@page { size: 200px 20px; margin: 0 } p::first-letter { float: left; font-size: 60px }</style>'
            .str_repeat('<p>Some words.</p>', 20))->render();

        self::assertSame(20, substr_count(implode(' ', self::text($result)), 'Some'));
    }

    #[Test]
    public function too_much_searching_ends_with_a_warning(): void
    {
        $result = Papyrus::html('<style>div::first-letter { color: red }</style>'.str_repeat('<div>', 150)
            .str_repeat('<span></span>', 20_000).'end'.str_repeat('</div>', 150))->render();

        self::assertContains('Left out ::first-letter in places: it was looked for too often (Limits::$maxElements)', $result->warnings());
        self::assertSame(['end'], self::text($result));
    }

    /** The text as a reader copies it, which pdftotext gives without -raw */
    private static function read(PdfResult $result): string
    {
        $file = sys_get_temp_dir().'/papyrus-'.bin2hex(random_bytes(8)).'.pdf';
        file_put_contents($file, $result->bytes());
        $text = (string) shell_exec('pdftotext '.escapeshellarg($file).' -');
        unlink($file);

        return trim($text, " \n\f");
    }

    private static function render(string $html): PdfResult
    {
        return Papyrus::html(self::PAGE.$html)->render();
    }

    /** @return list<string> the text of each page */
    private static function text(PdfResult $result): array
    {
        return array_map(
            static fn (array $page): string => implode(' ', array_column($page['words'], 'text')),
            PdfInspector::pages($result->bytes()),
        );
    }

    /**
     * @param  list<array{text: string, x0: float, y0: float, x1: float, y1: float}>  $words
     * @return list<float> Where each line starts, in points, from the top down
     */
    private static function lineStarts(array $words): array
    {
        $lines = [];
        foreach ($words as $word) {
            $middle = (int) round(($word['y0'] + $word['y1']) / 2);
            $lines[$middle] = min($lines[$middle] ?? INF, round($word['x0'], 1));
        }
        ksort($lines);

        return array_values($lines);
    }
}
