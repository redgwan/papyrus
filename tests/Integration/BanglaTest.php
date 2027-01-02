<?php

declare(strict_types=1);

namespace Papyrus\Tests\Integration;

use Papyrus\Document;
use Papyrus\Papyrus;
use Papyrus\Pdf\PhpPdfFont;
use Papyrus\PdfResult;
use Papyrus\Tests\EndToEnd\PdfInspector;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** Bangla from HTML to PDF; the glyphs themselves are compared with HarfBuzz in the shaping tests. */
final class BanglaTest extends TestCase
{
    private const string WORDS = 'স্ত্রী ক্ষ্ম কর্ম রাষ্ট্র শ্রদ্ধা বিদ্যালয় কৌতূহল হো কি';

    private static function render(string $body, string $css = ''): PdfResult
    {
        return (new Document("<style>@page{size:A4;margin:20mm} body{margin:0} $css</style>$body"))
            ->created(new \DateTimeImmutable('2026-01-01T00:00:00Z'))->render();
    }

    /** @return list<array{text: string, x0: float, y0: float, x1: float, y1: float}> */
    private static function words(PdfResult $result): array
    {
        if (!PdfInspector::has('pdftotext')) {
            self::markTestSkipped('pdftotext is not installed');
        }

        return PdfInspector::pages($result->bytes())[0]['words'];
    }

    /** @return iterable<string, array{string}> */
    public static function styles(): iterable
    {
        yield 'sans' => ['font-family:sans-serif'];
        yield 'serif' => ['font-family:serif'];
        yield 'bold' => ['font-weight:bold'];
        yield 'another family first' => ['font-family:"Noto Sans Mono"'];
        yield 'letter spacing' => ['letter-spacing:1px'];
        yield 'justified' => ['text-align:justify;width:120px'];
    }

    #[Test]
    #[DataProvider('styles')]
    public function copiedTextEqualsTheSourceWithoutAnySetup(string $css): void
    {
        $result = self::render('<p>'.self::WORDS.'</p>', "p{{$css}}");

        self::assertSame([], $result->warnings());
        self::assertSame(self::WORDS, implode(' ', array_column(self::words($result), 'text')));
    }

    #[Test]
    public function textIsDrawnAsWideAsItWasMeasured(): void
    {
        $font = PhpPdfFont::load(dirname(__DIR__, 2).'/resources/fonts/NotoSansBengali-Regular.ttf');
        $words = self::words(self::render('<p>'.self::WORDS.'</p>', 'p{font-size:40px}'));

        foreach ($words as $word) {
            // The file is in points.
            self::assertEqualsWithDelta($font->width($word['text'], 30), $word['x1'] - $word['x0'], 0.1, $word['text']);
        }
    }

    #[Test]
    public function letterSpacingFollowsWholeSyllables(): void
    {
        $font = PhpPdfFont::load(dirname(__DIR__, 2).'/resources/fonts/NotoSansBengali-Regular.ttf');

        self::assertSame(1, $font->letters('স্ত্রী'));
        self::assertSame(2, $font->letters('কর্ম'));
        self::assertSame(3, $font->letters('abc'));
    }

    /** @return iterable<string, array{string, string}> */
    public static function splitSyllables(): iterable
    {
        yield 'comment before a vowel sign' => ['ক<!--x-->ি', 'কি'];
        yield 'comment before a prefix sign' => ['আম<!--x-->ে', 'আমে'];
        yield 'two spans' => ['<span>ক</span><span>ি</span>', '<span>কি</span>'];
        yield 'nested spans' => ['ক<span><span>্ষ</span></span><span>্ম</span>', 'ক্ষ্ম'];
        yield 'two-part vowel' => ['ক<span style="color:red">ো</span>', 'কো'];
        yield 'conjunct in bold' => ['ক<b>্ষ</b>', 'ক্ষ'];
        yield 'reph' => ['র্<span style="color:red">ক</span>', 'র্ক'];
        yield 'accent' => ["e<i>\u{301}</i>", "e\u{301}"];
    }

    #[Test]
    #[DataProvider('splitSyllables')]
    public function aSyllableIsNotTornByTheMarkupInsideIt(string $split, string $whole): void
    {
        $content = static fn (string $body): array => PdfInspector::contents(self::render("<p>$body</p>")->bytes());

        self::assertSame($content($whole), $content($split));
    }

    #[Test]
    public function paddingInsideASyllableKeepsItsPartsApart(): void
    {
        $words = self::words(self::render('<p>ক<span style="padding-left:50px">ি</span></p>'));

        self::assertCount(2, $words);
    }

    #[Test]
    public function aNarrowBoxNeverSplitsASyllable(): void
    {
        $words = self::words(self::render('<p>রাষ্ট্রক্ষ্মস্ত্রী</p>', 'p{width:1px;overflow-wrap:anywhere}'));

        self::assertSame(['রা', 'ষ্ট্র', 'ক্ষ্ম', 'স্ত্রী'], array_column($words, 'text'));
    }

    #[Test]
    public function listsAndPagesCountInBangla(): void
    {
        $css = '@page{@bottom-center{content:counter(page,bengali)}} ol{list-style-type:bengali}';
        $words = array_column(self::words(self::render('<ol start="9"><li>ক<li>খ</ol>', $css)), 'text');

        self::assertEqualsCanonicalizing(['৯.', 'ক', '১০.', 'খ', '১'], $words);
    }

    #[Test]
    public function theExamplesRenderCleanly(): void
    {
        foreach (['certificate' => 1, 'notice' => 2] as $name => $pages) {
            $result = Papyrus::file(dirname(__DIR__, 2)."/examples/bangla-$name.html")->render();
            self::assertSame([], $result->warnings());
            self::assertSame($pages, $result->pageCount());
            if (PdfInspector::has('qpdf')) {
                self::assertSame('', PdfInspector::check($result->bytes()));
            }
        }
    }
}
