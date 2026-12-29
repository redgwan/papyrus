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

    /** @return iterable<string, array{\Closure(Document): mixed, string}> */
    public static function mistakes(): iterable
    {
        $pdf = self::FIXTURES.'classic.pdf';
        yield 'missing file' => [static fn (Document $d) => $d->append('/nowhere/secret/x.pdf'), 'x.pdf'];
        yield 'stream wrapper' => [static fn (Document $d) => $d->append('phar://'.$pdf), 'cannot be read'];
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
