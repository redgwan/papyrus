<?php

declare(strict_types=1);

namespace Papyrus\Tests\Integration;

use Papyrus\Document;
use Papyrus\Limits;
use Papyrus\Papyrus;
use Papyrus\PapyrusException;
use Papyrus\PdfResult;
use Papyrus\PdfSource;
use Papyrus\Tests\EndToEnd\PdfInspector;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Merge, letterhead and watermark, read back from the finished file. Fixtures: see generate.py. */
final class ImportTest extends TestCase
{
    private const string FIXTURES = __DIR__.'/../fixtures/import/';

    /** @return iterable<string, array{string, list<string>}> */
    public static function inputs(): iterable
    {
        $three = ['Fixture page 1', 'Fixture page 2', 'Fixture page 3'];
        yield 'classic table' => ['classic.pdf', $three];
        yield 'object streams' => ['compressed.pdf', $three];
        yield 'linearized' => ['linearized.pdf', $three];
        yield 'hybrid' => ['hybrid.pdf', ['Hybrid file']];
        yield 'incremental update' => ['incremental.pdf', ['New revision']];
        yield 'inherited attributes' => ['inherited.pdf', ['Turned 0', 'Turned 90', 'Turned 180', 'Turned 270']];
        yield 'filters' => ['filters.pdf', ['Ascii85 and flate Hexadecimal Lempel Ziv Welch Run length Wrong length']];
    }

    /** @param list<string> $text of each page */
    #[DataProvider('inputs')]
    public function testEveryKindOfFileIsMergedWithItsText(string $fixture, array $text): void
    {
        $result = $this->document()->append(self::FIXTURES.$fixture)->render();

        self::assertSame(count($text) + 1, $result->pageCount());
        self::assertSound($result);
        self::assertSame(['Rendered', ...$text], self::text($result));
    }

    public function testActiveContentIsNeverCopiedAndIsReported(): void
    {
        $result = $this->document()->append(self::FIXTURES.'classic.pdf')->render();
        $objects = implode("\n", array_column(PdfInspector::objects($result->bytes()), 'dict'));

        foreach (['/JavaScript', '/JS', '/Launch', 'evil', '/EmbeddedFile', '/Filespec', '/AcroForm', '/Widget', '/OpenAction', '/AA ', '/Outlines'] as $banned) {
            self::assertStringNotContainsString($banned, $objects);
        }
        self::assertStringNotContainsString('secret attachment', $result->bytes());
        $warnings = implode("\n", $result->warnings());
        foreach (['form fields', 'scripts and actions', 'attached files', 'bookmarks', 'links other than'] as $dropped) {
            self::assertStringContainsString($dropped, $warnings);
        }
    }

    public function testWebLinksAndLinksWithinTheFileStillWork(): void
    {
        $result = $this->document()->append(self::FIXTURES.'classic.pdf')->render();
        $links = PdfInspector::links($result->bytes());

        self::assertSame(['https://example.org/a%20b'], $links['uris']);
        self::assertCount(2, $links['targets']);
        self::assertCount(2, array_intersect($links['targets'], PdfInspector::destinations($result->bytes())));
    }

    public function testALinkToAPageThatWasNotTakenIsDropped(): void
    {
        $result = $this->document()->append(self::FIXTURES.'classic.pdf', '1')->render();

        self::assertSame([], PdfInspector::links($result->bytes())['targets']);
        self::assertStringContainsString('page that was not taken', implode("\n", $result->warnings()));
    }

    public function testPagesAreTakenBeforeBetweenAndAfterDocumentsInTheOrderAsked(): void
    {
        $second = Papyrus::html('<p>Second</p>')->append(self::FIXTURES.'hybrid.pdf');
        $result = Papyrus::html('<p>Rendered</p>')
            ->prepend(self::FIXTURES.'classic.pdf', '3,1')
            ->append(self::FIXTURES.'classic.pdf', '2')
            ->append($second)
            ->append(PdfSource::bytes((string) file_get_contents(self::FIXTURES.'incremental.pdf')))
            ->render();

        self::assertSame(
            ['Fixture page 3', 'Fixture page 1', 'Rendered', 'Fixture page 2', 'Second', 'Hybrid file', 'New revision'],
            self::text($result),
        );
        self::assertSound($result);
    }

    public function testEachDocumentKeepsItsOwnAnchors(): void
    {
        $html = '<p><a href="#here">go</a></p><p id="here">there <a href="#top">up</a></p>';
        $result = Papyrus::html($html)->append(Papyrus::html($html))->render();
        $targets = PdfInspector::links($result->bytes())['targets'];

        self::assertCount(4, array_unique($targets));
        self::assertSame([], array_diff($targets, PdfInspector::destinations($result->bytes())));
        self::assertSame([], $result->warnings());
    }

    public function testALetterheadIsStoredOnceHoweverManyPagesUseIt(): void
    {
        $html = str_repeat('<p style="break-after: page">Body</p>', 204).'<p>Body</p>';
        $plain = Papyrus::html($html)->render();
        $result = Papyrus::html($html)->letterhead(self::FIXTURES.'letterhead.pdf')->render();

        self::assertSame(205, $result->pageCount());
        self::assertSame(1, substr_count($result->bytes(), '/Subtype /Form'));
        // One reference for each page, and the form and its font once.
        self::assertLessThan(strlen($plain->bytes()) + 205 * 120 + 2000, strlen($result->bytes()));
        self::assertSame(array_fill(0, 205, 'ACME first letterhead Body'), self::text($result));
        self::assertSound($result);
    }

    public function testAFileGivenToSeveralDocumentsIsStoredOnce(): void
    {
        $letterhead = self::FIXTURES.'letterhead.pdf';
        $result = Papyrus::html('<p>One</p>')->letterhead($letterhead)
            ->append(Papyrus::html('<p>Two</p>')->letterhead($letterhead))
            ->append($letterhead, '1')
            ->render();

        self::assertSame(1, substr_count($result->bytes(), '/Subtype /Form'));
    }

    public function testTheFirstPageCanHaveItsOwnLetterheadBeneathTheContent(): void
    {
        $result = Papyrus::html('<p style="break-after: page">One</p><p style="break-after: page">Two</p><p>Three</p>')
            ->letterhead(self::FIXTURES.'letterhead.pdf', 1, restPage: 2)
            ->render();

        self::assertSame(['ACME first letterhead One', 'ACME following page Two', 'ACME following page Three'], self::text($result));
        foreach (PdfInspector::contents($result->bytes()) as ['content' => $content]) {
            self::assertMatchesRegularExpression('~^q\n[^\n]+ cm\n/Fm0 Do\nQ\n~', $content);
        }
    }

    public function testALetterheadOfAnotherSizeIsScaledWithAWarning(): void
    {
        $result = $this->document()->page('A5')->letterhead(self::FIXTURES.'letterhead.pdf')->render();

        self::assertCount(1, $result->warnings());
        self::assertStringContainsString('scaled', $result->warnings()[0]);
    }

    public function testWatermarksGoOnTheChosenPagesOfTheWholeFile(): void
    {
        $result = $this->document()
            ->append(self::FIXTURES.'classic.pdf')
            ->watermark('DRAFT', pages: '2-3', angle: 0.0)
            ->watermark('COPY', behind: true, pages: [4], angle: 0.0)
            ->render();

        $marked = array_map(
            static fn (string $text): string => implode(',', array_filter(['DRAFT', 'COPY'], static fn (string $mark): bool => str_contains($text, $mark))),
            self::text($result),
        );
        self::assertSame(['', 'DRAFT', 'DRAFT', 'COPY'], $marked);
        self::assertStringContainsString('/ca 0.15', $result->bytes());
        self::assertSound($result);
    }

    public function testAWatermarkOfAnAppendedDocumentStaysOnItsPages(): void
    {
        $result = $this->document()->append(Papyrus::html('<p>Annex</p>')->watermark('ANNEX', angle: 0.0))->render();

        [$first, $second] = self::text($result);
        self::assertSame('Rendered', $first);
        self::assertStringContainsString('ANNEX', $second);
    }

    public function testAnImageWatermarkIsStoredOnce(): void
    {
        $image = imagecreatetruecolor(20, 10);
        $file = sys_get_temp_dir().'/papyrus-mark-'.bin2hex(random_bytes(6)).'.png';
        imagepng($image, $file);
        try {
            $result = Papyrus::html('<p style="break-after: page">a</p><p>b</p>')->watermarkImage($file, opacity: 0.5, width: '100px')->render();
        } finally {
            unlink($file);
        }

        self::assertSame(1, substr_count($result->bytes(), '/Subtype /Image'));
        self::assertSame(1, substr_count($result->bytes(), '/Subtype /Form'));
        self::assertSound($result);
    }

    public function testTheSameInputGivesTheSameFile(): void
    {
        $make = fn (): string => $this->document()->created(new \DateTimeImmutable('2026-01-01'))
            ->letterhead(self::FIXTURES.'letterhead.pdf')->watermark('DRAFT')->append(self::FIXTURES.'compressed.pdf')->render()->bytes();

        self::assertSame($make(), $make());
    }

    /** @return iterable<string, array{string}> where the resources of the one page or form that is taken are */
    public static function sharing(): iterable
    {
        yield 'a page' => ['page'];
        yield 'a letterhead' => ['letterhead'];
    }

    /** Both pages of the file share one dictionary; only the first is asked for. */
    #[DataProvider('sharing')]
    public function testNothingOfAPageThatWasNotTakenIsCopied(string $use): void
    {
        if (! PdfInspector::has('qpdf')) {
            self::markTestSkipped('qpdf is not installed');
        }
        $file = PdfSource::bytes(self::sharedResources());
        $result = $use === 'page'
            ? $this->document()->append($file, '1')->render()
            : $this->document()->letterhead($file)->render();
        $unpacked = implode("\n", array_map(
            static fn (array $object): string => $object['dict']."\n".$object['stream'],
            PdfInspector::objects($result->bytes()),
        ));

        self::assertSame('', PdfInspector::check($result->bytes()));
        self::assertStringNotContainsString('SECRET', $unpacked);
        self::assertSame(1, preg_match_all('/Helvetica/', $unpacked));
        self::assertStringNotContainsString('Courier', $unpacked);
        foreach (['PAGE-IMAGE', 'FORM-IMAGE', 'PATTERN-IMAGE', 'GLYPH-IMAGE', 'MASK-IMAGE', 'OLD-FORM-IMAGE'] as $drawn) {
            self::assertStringContainsString($drawn, $unpacked);
        }
    }

    /**
     * Page 1 draws an image itself, through a form, a pattern, a Type 3 font, a soft mask and
     * a form without resources of its own; page 2 draws the SECRET images, and Courier.
     */
    private static function sharedResources(): string
    {
        $stream = static fn (string $entries, string $data): string => "<< $entries /Length ".strlen($data)." >>\nstream\n$data\nendstream";
        $image = static fn (string $word): string => $stream(
            '/Type /XObject /Subtype /Image /Width '.strlen($word).' /Height 1 /ColorSpace /DeviceGray /BitsPerComponent 8 /Filter /FlateDecode',
            (string) gzcompress($word),
        );
        $form = '/Type /XObject /Subtype /Form /BBox [0 0 9 9]';
        $objects = [
            1 => '<< /Type /Catalog /Pages 2 0 R >>',
            2 => '<< /Type /Pages /Kids [3 0 R 5 0 R] /Count 2 /MediaBox [0 0 200 200] /Resources 7 0 R >>',
            3 => '<< /Type /Page /Parent 2 0 R /Contents 4 0 R >>',
            4 => $stream('', '/A Do /Fm Do /Pattern cs /P scn /T3 12 Tf (a) Tj /F1 9 Tf (b) Tj /GS gs /Old Do'),
            5 => '<< /Type /Page /Parent 2 0 R /Contents 6 0 R >>',
            6 => $stream('', '/S1 Do /F2 9 Tf (c) Tj /S2 Do'),
            7 => '<< /XObject << /A 8 0 R /Fm 9 0 R /S1 10 0 R /FmImage 11 0 R /PatternImage 12 0 R /GlyphImage 13 0 R'
                .' /MaskImage 14 0 R /S2 15 0 R /Old 16 0 R /OldImage 17 0 R >>'
                .' /Pattern << /P 18 0 R >> /Font << /T3 19 0 R /F1 21 0 R /F2 22 0 R >> /ExtGState << /GS 23 0 R >> >>',
            8 => $image('PAGE-IMAGE'),
            9 => $stream("$form /Resources 7 0 R", '/FmImage Do'),
            10 => $image('SECRET-ONE'),
            11 => $image('FORM-IMAGE'),
            12 => $image('PATTERN-IMAGE'),
            13 => $image('GLYPH-IMAGE'),
            14 => $image('MASK-IMAGE'),
            15 => $image('SECRET-TWO'),
            16 => $stream($form, '/OldImage Do'),
            17 => $image('OLD-FORM-IMAGE'),
            18 => $stream('/PatternType 1 /PaintType 1 /TilingType 1 /BBox [0 0 9 9] /XStep 9 /YStep 9 /Resources 7 0 R', '/PatternImage Do'),
            19 => '<< /Type /Font /Subtype /Type3 /FontBBox [0 0 9 9] /FontMatrix [0.1 0 0 0.1 0 0] /FirstChar 97 /LastChar 97'
                .' /Widths [9] /Encoding << /Differences [97 /a] >> /CharProcs << /a 20 0 R >> /Resources 7 0 R >>',
            20 => $stream('', '9 0 d0 /GlyphImage Do'),
            21 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
            22 => '<< /Type /Font /Subtype /Type1 /BaseFont /Courier >>',
            23 => '<< /Type /ExtGState /SMask << /S /Alpha /G 24 0 R >> >>',
            24 => $stream("$form /Group << /S /Transparency >> /Resources 7 0 R", '/MaskImage Do'),
        ];
        $pdf = "%PDF-1.7\n";
        $table = '';
        foreach ($objects as $body) {
            $table .= sprintf("%010d 00000 n \n", strlen($pdf));
            $pdf .= (substr_count($table, "\n"))." 0 obj\n$body\nendobj\n";
        }
        $at = strlen($pdf);

        return $pdf."xref\n0 25\n0000000000 65535 f \n".$table."trailer\n<< /Size 25 /Root 1 0 R >>\nstartxref\n$at\n%%EOF\n";
    }

    public function testAFontSharedByImportedPagesIsStoredOnce(): void
    {
        // Page by page, so that the font is met again each time.
        $result = $this->document()
            ->append(self::FIXTURES.'classic.pdf', '1')
            ->append(self::FIXTURES.'classic.pdf', '2')
            ->append(self::FIXTURES.'classic.pdf', '3')
            ->render();

        self::assertSame(1, substr_count($result->bytes(), '/BaseFont /Helvetica'));
    }

    public function testFilesAndDocumentsBeforeThisOneKeepTheOrderOfTheCalls(): void
    {
        $result = $this->document()
            ->prepend(self::FIXTURES.'classic.pdf', '2')
            ->prepend(Papyrus::html('<p>Cover</p>'))
            ->prepend(self::FIXTURES.'hybrid.pdf')
            ->prepend(Papyrus::html('<p>Contents</p>')->append(self::FIXTURES.'classic.pdf', '1'))
            ->render();

        self::assertSame(['Fixture page 2', 'Cover', 'Hybrid file', 'Contents', 'Fixture page 1', 'Rendered'], self::text($result));
        self::assertSound($result);
    }

    /** @return iterable<string, array{\Closure(Document): mixed, string}> */
    public static function mistakes(): iterable
    {
        $pdf = self::FIXTURES.'classic.pdf';
        yield 'missing file' => [static fn (Document $d) => $d->append('/nowhere/secret/x.pdf'), 'x.pdf'];
        yield 'stream wrapper' => [static fn (Document $d) => $d->append('phar://'.$pdf), 'cannot be read'];
        yield 'UNC path' => [static fn (Document $d) => $d->append('\\\\server\\share\\x.pdf'), 'cannot be read'];
        yield 'UNC path with slashes' => [static fn (Document $d) => $d->letterhead('/'.$pdf), 'cannot be read'];
        yield 'image on a share' => [static fn (Document $d) => $d->watermarkImage('/'.__FILE__), 'cannot be read'];
        yield 'page 0' => [static fn (Document $d) => $d->letterhead($pdf, 0), 'start at 1'];
        yield 'page past the end' => [static fn (Document $d) => $d->append($pdf, '2-9')->render(), 'page 9'];
        yield 'letterhead page past the end' => [static fn (Document $d) => $d->letterhead($pdf, 4)->render(), 'no page 4'];
        yield 'backwards range' => [static fn (Document $d) => $d->append($pdf, '3-1'), 'backwards'];
        yield 'not a range' => [static fn (Document $d) => $d->append($pdf, 'all'), 'page selection'];
        yield 'empty watermark' => [static fn (Document $d) => $d->watermark(" \n"), 'characters'];
        yield 'opacity' => [static fn (Document $d) => $d->watermark('x', opacity: 0.0), 'opacity'];
        yield 'colour' => [static fn (Document $d) => $d->watermark('x', color: 'red'), 'colour'];
        yield 'not an image' => [static fn (Document $d) => $d->watermarkImage($pdf)->render(), 'PNG or JPEG'];
        yield 'encrypted' => [static fn (Document $d) => $d->append(self::FIXTURES.'encrypted.pdf')->render(), 'encrypted'];
        yield 'itself' => [static fn (Document $d) => $d->append($d)->render(), 'circle'];
        yield 'too many pages' => [static fn (Document $d) => $d->limits(new Limits(maxPages: 3))->append($pdf)->render(), 'maxPages'];
        yield 'too many bytes' => [static fn (Document $d) => $d->limits(new Limits(maxImportBytes: 100))->append($pdf)->render(), 'maxImportBytes'];
    }

    /** @param \Closure(Document): mixed $use */
    #[DataProvider('mistakes')]
    public function testAMistakeIsReportedWithoutLocalPaths(\Closure $use, string $message): void
    {
        try {
            $use($this->document());
            self::fail('No exception');
        } catch (PapyrusException $error) {
            self::assertStringContainsString($message, $error->getMessage());
            self::assertStringNotContainsString(dirname(__DIR__), $error->getMessage());
            self::assertStringNotContainsString('/nowhere', $error->getMessage());
        }
    }

    private function document(): Document
    {
        return Papyrus::html('<p>Rendered</p>');
    }

    private static function assertSound(PdfResult $result): void
    {
        if (PdfInspector::has('qpdf')) {
            self::assertSame('', PdfInspector::check($result->bytes()));
        }
    }

    /** @return list<string> the words of each page */
    private static function text(PdfResult $result): array
    {
        if (! PdfInspector::has('pdftotext')) {
            self::markTestSkipped('pdftotext is not installed');
        }

        return array_map(
            static fn (array $page): string => implode(' ', array_column($page['words'], 'text')),
            PdfInspector::pages($result->bytes()),
        );
    }
}
