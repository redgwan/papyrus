<?php

declare(strict_types=1);

namespace Papyrus\Tests\Integration;

use Papyrus\Papyrus;
use Papyrus\PdfResult;
use Papyrus\Tests\EndToEnd\PdfInspector;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** ::first-letter from HTML to PDF: which glyphs are drawn, and where. */
final class FirstLetterTest extends TestCase
{
    private const string RED = '<style>p::first-letter { color: red }</style>';

    /** @return iterable<string, array{string}> A word of a joined script */
    public static function cursive(): iterable
    {
        yield 'Arabic' => ['محمد'];
        yield 'Arabic, after a letter that does not join' => ['دخل'];
        yield 'Arabic, lam and alef' => ['لازم'];
        yield 'Arabic with vowel marks' => ['مَرْحَبًا'];
        yield 'Persian' => ['پنجره'];
        yield 'Urdu' => ['کتاب'];
        yield 'Pashto' => ['ښوونځی'];
        yield 'Sindhi' => ['ٻارڙا'];
        yield 'Kurdish' => ['گوند'];
        yield 'Uyghur' => ['مەكتەپ'];
    }

    #[Test]
    #[DataProvider('cursive')]
    public function every_letter_keeps_the_form_it_has_in_the_word(string $word): void
    {
        $whole = self::render("<p dir=\"rtl\">$word</p>");
        $split = self::render(self::RED."<p dir=\"rtl\">$word</p>");

        self::assertStringContainsString('1 0 0 rg', self::content($split));
        self::assertSame([], array_values(array_diff(self::glyphs($whole), self::glyphs($split))));
    }

    #[Test]
    #[DataProvider('cursive')]
    public function the_forms_stay_in_a_left_to_right_paragraph(string $word): void
    {
        $whole = self::render("<p>$word and more</p>");
        foreach ([self::RED, '<style>p::first-letter { float: left; color: red }</style>'] as $style) {
            $split = self::render("$style<p>$word and more</p>");

            self::assertSame([], array_values(array_diff(self::glyphs($whole), self::glyphs($split))), $style);
        }
    }

    #[Test]
    public function without_the_form_of_the_word_the_glyphs_would_differ(): void
    {
        $whole = self::glyphs(self::render('<p dir="rtl">محمد</p>'));
        $apart = self::glyphs(self::render('<p dir="rtl">م<span style="color:red">حمد</span></p>'));

        self::assertNotSame([], array_diff($whole, $apart));
    }

    /** @return iterable<string, array{string, string}> A paragraph and the text of its first letter */
    public static function letters(): iterable
    {
        yield 'Bangla' => ['ছোট', 'ছো'];
        yield 'Bangla conjunct' => ['স্টিমার', 'স্টি'];
        yield 'Hindi' => ['क्षेत्र', 'क्षे'];
    }

    #[Test]
    #[DataProvider('letters')]
    public function an_indic_syllable_is_drawn_whole(string $word, string $letter): void
    {
        $split = self::glyphs(self::render(self::RED."<p>$word</p>"));
        $alone = self::glyphs(self::render("<p>$letter</p>"));

        self::assertSame([], array_values(array_diff($alone, $split)));
    }

    #[Test]
    public function a_drop_cap_stands_at_the_start_side_with_the_text_beside_it(): void
    {
        if (! PdfInspector::has('pdftotext')) {
            self::markTestSkipped('pdftotext is not installed');
        }
        $css = '<style>@page { size: 400px 300px; margin: 50px } body { margin: 0; font-size: 12px; line-height: 20px } p { margin: 0 }
            p::first-letter { float: left; font-size: 40px; line-height: 40px; width: 90px; margin: 0 7px 0 3px; padding: 0 5px }
            [dir=rtl]::first-letter { float: right }</style>';
        $plain = PdfInspector::pages(self::render("$css<p>iiii</p>")->bytes())[0]['words'][0];
        $result = self::render("$css<p>Hxxx yyy</p><p style=\"clear:both\" dir=\"rtl\">שלום</p>");

        $words = PdfInspector::pages($result->bytes())[0]['words'];
        self::assertSame(['Hxxx', 'yyy', 'םולש'], array_map(static fn (array $w): string => $w['text'], $words));
        // The content box begins at 37.5pt and ends at 262.5pt: margin and padding of the cap lie between.
        self::assertGreaterThan(37.5 + 0.75 * 20, $words[0]['x0']);
        self::assertEqualsWithDelta($plain['y0'], $words[0]['y0'], 0.1);
        self::assertLessThan(262.5 - 0.75 * 15, $words[2]['x1']);
    }

    #[Test]
    public function a_first_letter_of_a_link_stays_a_link(): void
    {
        $result = self::render('<style>p::first-letter { float: left; font-size: 40px }</style><p><a href="https://example.org/">Linked text</a></p>');

        self::assertSame(['https://example.org/', 'https://example.org/'], PdfInspector::links($result->bytes())['uris']);
    }

    private static function render(string $html): PdfResult
    {
        return Papyrus::html($html)->render();
    }

    private static function content(PdfResult $result): string
    {
        return implode('', array_column(PdfInspector::contents($result->bytes()), 'content'));
    }

    /** @return list<string> The glyphs shown, without the space glyph that stands for a joiner */
    private static function glyphs(PdfResult $result): array
    {
        preg_match_all('/<([0-9A-F]{4,})>[^\n]*?/', (string) preg_replace('/ActualText <[0-9a-fA-F]*>/', '', self::content($result)), $strings);
        $glyphs = [];
        foreach ($strings[1] as $string) {
            array_push($glyphs, ...str_split($string, 4));
        }

        return array_values(array_unique($glyphs));
    }
}
