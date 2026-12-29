<?php

declare(strict_types=1);

namespace Papyrus\Tests\Integration;

use Papyrus\Document;
use Papyrus\Papyrus;
use Papyrus\PdfResult;
use Papyrus\Tests\EndToEnd\PdfInspector;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** CJK text, CFF fonts and font collections from HTML to PDF. */
final class CjkFontTest extends TestCase
{
    private const string TEXT = '中文排版很好，测试“引号”。日本語の組版ー直骨 한국어 조판 ABC 123';

    private static function font(string $file): string
    {
        return dirname(__DIR__).'/fixtures/cjk/'.$file;
    }

    private static function render(Document $document): PdfResult
    {
        return $document->created(new \DateTimeImmutable('2026-01-01T00:00:00Z'))->render();
    }

    private static function text(PdfResult $result): string
    {
        if (!PdfInspector::has('pdftotext')) {
            self::markTestSkipped('pdftotext is not installed');
        }

        return implode(' ', array_column(PdfInspector::pages($result->bytes())[0]['words'], 'text'));
    }

    /** @return string The compressed font program */
    private static function fontFile(PdfResult $result): string
    {
        foreach (PdfInspector::objects($result->bytes()) as ['dict' => $dict, 'stream' => $stream]) {
            if (str_contains($dict, '/CIDFontType0C')) {
                return (string) $stream;
            }
        }
        self::fail('no CFF font in the file');
    }

    /** @return iterable<string, array{string, int|string}> */
    public static function faces(): iterable
    {
        yield 'single font' => ['NotoSansCJKsc-sample.otf', 0];
        yield 'face number' => ['NotoSansCJK-sample.ttc', 1];
        yield 'face name' => ['NotoSansCJK-sample.ttc', 'NotoSansCJKsc-Regular'];
    }

    #[DataProvider('faces')]
    public function testTextIsCopiedExactlyFromASubsettedFont(string $file, int|string $face): void
    {
        $result = self::render((new Document('<p style="font-family:cjk">'.self::TEXT.'</p>'))->font('cjk', self::font($file), 400, false, $face));

        self::assertSame([], $result->warnings());
        self::assertStringContainsString('+NotoSansCJKsc-Regular-Identity-H', $result->bytes());
        self::assertSame(self::TEXT, self::text($result));
        self::assertLessThan(filesize(self::font('NotoSansCJKsc-sample.otf')), strlen(self::fontFile($result)));
        if (PdfInspector::has('qpdf')) {
            self::assertSame('', PdfInspector::check($result->bytes()));
        }
    }

    public function testNameKeyedFontsAreSubsettedToo(): void
    {
        $result = self::render((new Document('<p style="font-family:inter">AVATAR 123</p>'))->font('inter', self::font('Inter-sample.otf')));

        self::assertSame([], $result->warnings());
        self::assertStringContainsString('+Inter-Regular-Identity-H', $result->bytes());
        self::assertSame('AVATAR 123', self::text($result));
    }

    /** @return iterable<string, array{string, string}> */
    public static function sources(): iterable
    {
        yield 'first face' => ['url(f.ttc) format("collection")', 'NotoSansCJKjp'];
        yield 'number' => ['url("f.ttc#1")', 'NotoSansCJKsc'];
        yield 'name' => ['url("f.ttc#NotoSansCJKsc-Regular") format("opentype")', 'NotoSansCJKsc'];
        yield 'data URL' => ['url("data:font/collection;base64,DATA#1")', 'NotoSansCJKsc'];
        yield 'fragment of a single font' => ['url("f.otf#whatever")', 'NotoSansCJKsc'];
    }

    #[DataProvider('sources')]
    public function testFontFacePicksTheFaceByFragment(string $source, string $name): void
    {
        $source = str_replace('DATA', base64_encode((string) file_get_contents(self::font('NotoSansCJK-sample.ttc'))), $source);
        $base = sys_get_temp_dir().'/papyrus-cjk-'.bin2hex(random_bytes(4));
        mkdir($base);
        copy(self::font('NotoSansCJK-sample.ttc'), "$base/f.ttc");
        copy(self::font('NotoSansCJKsc-sample.otf'), "$base/f.otf");
        try {
            $result = self::render(Papyrus::html("<style>@font-face{font-family:cjk;src:$source}</style><p style='font-family:cjk'>中文</p>", $base));
        } finally {
            array_map(unlink(...), glob("$base/*") ?: []);
            rmdir($base);
        }

        self::assertSame([], $result->warnings());
        self::assertStringContainsString("+$name-Regular", $result->bytes());
    }

    /** @return iterable<string, array{string, list<string>}> */
    public static function wrapping(): iterable
    {
        yield 'between any two ideographs' => ['', ['中文，排版', '很好']];
        yield 'keep-all, inherited' => ['word-break:keep-all', ['中文，', '排版很好']];
        yield 'anywhere' => ['line-break:anywhere', ['中文，排版', '很好']];
        yield 'small kana stay' => ['text:しっ', ['中文，排', 'しっ']];
        yield 'small kana may start a line' => ['line-break:normal;text:しっ', ['中文，排し', 'っ']];
    }

    /** @param list<string> $lines */
    #[DataProvider('wrapping')]
    public function testLineBreakAndWordBreakAreApplied(string $css, array $lines): void
    {
        [$css, $text] = explode('text:', $css) + [1 => null];
        $text = $text === null ? '中文，排版很好' : '中文，排'.$text;
        $result = self::render(
            (new Document("<div style='$css'><p style='font:16px cjk;width:5.2em'>$text</p></div>"))
                ->font('cjk', self::font('NotoSansCJKsc-sample.otf')),
        );

        self::assertSame(implode(' ', $lines), self::text($result));
    }

    public function testAFaceThatIsNotThereGivesAWarning(): void
    {
        $result = self::render((new Document('<p style="font-family:cjk">A</p>'))->font('cjk', self::font('NotoSansCJK-sample.ttc'), 400, false, 7));

        self::assertStringContainsString('the collection has no face 7', implode("\n", $result->warnings()));
        self::assertSame(1, $result->pageCount());
    }

    public function testAFaceOfASingleFontGivesAWarning(): void
    {
        $result = self::render((new Document('<p style="font-family:cjk">A</p>'))->font('cjk', self::font('NotoSansCJKsc-sample.otf'), 400, false, 'x'));

        self::assertStringContainsString('not a font collection', implode("\n", $result->warnings()));
    }

    public function testCjkTextWithoutACjkFontGivesAWarning(): void
    {
        $result = self::render(Papyrus::html('<p>中かな한</p>'));

        self::assertSame(
            ['No font has a glyph for U+4E2D', 'No font has a glyph for U+304B', 'No font has a glyph for U+306A', 'No font has a glyph for U+D55C'],
            $result->warnings(),
        );
    }

    public function testSourceLineEndBetweenWideCharactersIsNoSpace(): void
    {
        $text = static function (string $html): string {
            $pdf = (new Document($html))->render()->bytes();

            return (string) preg_replace('/\/(CreationDate|ID)[^\n]*/', '', $pdf);
        };

        self::assertSame($text('<p>中文</p>'), $text("<p>中  \n  文</p>"));
        self::assertSame($text('<p>中 a</p>'), $text("<p>中\na</p>"));
        self::assertSame($text('<p>한 글</p>'), $text("<p>한\n글</p>"));
    }

    public function testALongRunOfSpacesLosesNoText(): void
    {
        $spaces = str_repeat(' ', 1_200_000);
        $result = self::render((new Document("<p style=\"font-family:cjk\">IMPORTANT 中\n{$spaces}x</p>"))->font('cjk', self::font('NotoSansCJKsc-sample.otf')));

        self::assertSame('IMPORTANT 中 x', self::text($result));
    }
}
