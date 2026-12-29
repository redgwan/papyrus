<?php

declare(strict_types=1);

namespace Papyrus\Tests\EndToEnd;

use Papyrus\Attachment;
use Papyrus\EInvoice\FacturXProfile;
use Papyrus\Papyrus;
use Papyrus\PapyrusException;
use Papyrus\PdfA;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** What can be checked without Java; VeraPdfTest checks the standard itself. */
final class PdfATest extends TestCase
{
    public function testDocumentClaimsItsLevelAndHoldsWhatPdfANeeds(): void
    {
        foreach (PdfA::cases() as $level) {
            $pdf = Papyrus::html('<p>x</p>')->pdfA($level)->render()->bytes();

            self::assertStringStartsWith('%PDF-1.7', $pdf);
            self::assertStringContainsString("<pdfaid:part>{$level->part()}</pdfaid:part>", $pdf);
            self::assertStringContainsString("<pdfaid:conformance>{$level->conformance()}</pdfaid:conformance>", $pdf);
            self::assertStringContainsString('/S /GTS_PDFA1', $pdf);
            self::assertMatchesRegularExpression('~/ID \[<[0-9a-f]{32}> <[0-9a-f]{32}>\]~', $pdf);
            self::assertStringNotContainsString('/Encrypt', $pdf);
        }
    }

    public function testNormalDocumentsClaimNothing(): void
    {
        $pdf = Papyrus::html('<p>x</p>')->render()->bytes();

        self::assertStringNotContainsString('pdfaid', $pdf);
        self::assertStringNotContainsString('/OutputIntents', $pdf);
        self::assertStringNotContainsString('/AF ', $pdf);
    }

    public function testXmpAgreesWithTheInfoDictionary(): void
    {
        $pdf = Papyrus::html('<p>x</p>')->pdfA()->title("Bill\r\n<1> & 2")->author('Ann')
            ->subject('Sub')->keywords('k')->created(new \DateTimeImmutable('2026-03-04T05:06:07+06:00'))->render()->bytes();

        self::assertStringContainsString('/Title (Bill <1> & 2)', $pdf);
        self::assertStringContainsString('<rdf:li xml:lang="x-default">Bill &lt;1&gt; &amp; 2</rdf:li>', $pdf);
        self::assertStringContainsString('<rdf:li>Ann</rdf:li>', $pdf);
        self::assertStringContainsString('<pdf:Keywords>k</pdf:Keywords>', $pdf);
        self::assertStringContainsString("/CreationDate (D:20260303230607+00'00')", $pdf);
        self::assertStringContainsString("/ModDate (D:20260303230607+00'00')", $pdf);
        self::assertStringContainsString('<xmp:CreateDate>2026-03-03T23:06:07+00:00</xmp:CreateDate>', $pdf);
    }

    public function testAttachmentsAreAssociatedFilesWithTheirBytes(): void
    {
        foreach ([null, PdfA::A3b] as $level) {
            $document = Papyrus::html('<p>x</p>')->attach(new Attachment('a.txt', 'first', 'text/plain'))
                ->attach(new Attachment('ü.bin', str_repeat("\0z", 500)));
            $pdf = ($level === null ? $document : $document->pdfA($level))->render()->bytes();

            preg_match_all('~/Type /EmbeddedFile .*?>> >>\nstream\n(.*?)\nendstream~s', $pdf, $streams);
            self::assertSame(['first', str_repeat("\0z", 500)], array_map(gzuncompress(...), $streams[1]));
            // One encoding for all keys, so that comparing bytes and comparing text give the same order
            self::assertMatchesRegularExpression('~/Names \[<FEFF0061002E007400780074> \d+ 0 R <FEFF00FC002E00620069006E> \d+ 0 R\]~', $pdf);
            self::assertSame(2, substr_count($pdf, '/AFRelationship /Unspecified'));
            self::assertMatchesRegularExpression('~/AF \[\d+ 0 R \d+ 0 R\]~', $pdf);
            self::assertStringContainsString('/Subtype /text#2Fplain', $pdf);
            self::assertStringContainsString('/UF <FEFF00FC002E00620069006E>', $pdf);
        }
    }

    public function testInvoiceIsAttachedAndDescribed(): void
    {
        $result = ArchiveSamples::invoice()->render();
        $pdf = $result->bytes();

        self::assertSame([], $result->warnings());
        self::assertStringContainsString('<pdfaid:part>3</pdfaid:part>', $pdf);
        self::assertStringContainsString('<fx:DocumentFileName>factur-x.xml</fx:DocumentFileName>', $pdf);
        self::assertStringContainsString('<fx:ConformanceLevel>EN 16931</fx:ConformanceLevel>', $pdf);
        self::assertStringContainsString('<fx:Version>1.0</fx:Version>', $pdf);
        self::assertStringContainsString('<pdfaSchema:prefix>fx</pdfaSchema:prefix>', $pdf);
        self::assertStringContainsString('/AFRelationship /Alternative', $pdf);
        preg_match('~/Type /EmbeddedFile .*?>> >>\nstream\n(.*?)\nendstream~s', $pdf, $stream);
        self::assertSame(ArchiveSamples::invoiceXml(), gzuncompress($stream[1] ?? ''));
    }

    /** The totals that the pages show are those in the XML. */
    public function testExampleInvoiceShowsTheTotalsOfItsXml(): void
    {
        $html = (string) file_get_contents(ArchiveSamples::EXAMPLES.'/e-invoice/invoice.html');
        preg_match_all('~<ram:(?:LineTotalAmount|CalculatedAmount|GrandTotalAmount)>([\d.]+)<~', ArchiveSamples::invoiceXml(), $amounts);

        self::assertNotEmpty($amounts[1]);
        foreach ($amounts[1] as $amount) {
            self::assertStringContainsString("$amount EUR", $html);
        }
    }

    public function testXRechnungHasItsOwnFileName(): void
    {
        $xml = ArchiveSamples::invoiceXml('urn:cen.eu:en16931:2017#compliant#urn:xeinkauf.de:kosit:xrechnung_3.0');
        $pdf = Papyrus::html('x')->facturX($xml, FacturXProfile::XRechnung)->render()->bytes();

        self::assertStringContainsString('<fx:DocumentFileName>xrechnung.xml</fx:DocumentFileName>', $pdf);
        self::assertStringContainsString('<fx:Version>1.0</fx:Version>', $pdf);
        self::assertStringContainsString('/F (xrechnung.xml)', $pdf);
    }

    public function testOutputIsTheSameEveryTime(): void
    {
        foreach (ArchiveSamples::all() as $name => $document) {
            self::assertSame(md5($document->render()->bytes()), md5($document->render()->bytes()), $name);
        }
    }

    public function testSamplesAreSoundAndKeepTheirText(): void
    {
        if (! PdfInspector::has('qpdf') || ! PdfInspector::has('pdftotext')) {
            self::markTestSkipped('qpdf and pdftotext are needed');
        }
        foreach (ArchiveSamples::all() as $name => $document) {
            self::assertSame('', PdfInspector::check($document->render()->bytes()), $name);
        }
        $words = array_column(PdfInspector::pages(ArchiveSamples::invoice()->render()->bytes())[0]['words'], 'text');
        self::assertContains('291.55', $words);
    }

    /** @return iterable<string, array{PdfA}> */
    public static function levels(): iterable
    {
        foreach (PdfA::cases() as $level) {
            yield $level->value => [$level];
        }
    }

    #[DataProvider('levels')]
    public function testCharacterWithoutGlyphIsRefused(PdfA $level): void
    {
        $this->expectException(PapyrusException::class);
        $this->expectExceptionMessage('PDF/A needs a glyph');
        Papyrus::html('<p>ok 漢</p>')->pdfA($level)->render();
    }

    public function testAttachmentsAndInvoicesNeedPartThree(): void
    {
        foreach ([
            Papyrus::html('x')->pdfA(PdfA::A2b)->attach(new Attachment('a', 'b')),
            ArchiveSamples::invoice()->pdfA(PdfA::A2u),
        ] as $document) {
            try {
                $document->render();
                self::fail('PDF/A-2 took an attachment');
            } catch (PapyrusException $error) {
                self::assertStringContainsString('PDF/A-2 cannot hold', $error->getMessage());
            }
        }
    }

    public function testCmykImageIsLeftOutWithAWarning(): void
    {
        $html = '<img src="data:image/jpeg;base64,'.ArchiveSamples::CMYK_JPEG.'" alt="logo">';
        $plain = Papyrus::html($html)->render();
        $archived = Papyrus::html($html)->pdfA()->render();

        self::assertStringContainsString('/DeviceCMYK', $plain->bytes());
        self::assertStringNotContainsString('/DeviceCMYK', $archived->bytes());
        self::assertCount(1, $archived->warnings());
    }

    public function testWhatPdfACannotHoldIsRefusedOrDropped(): void
    {
        $result = Papyrus::html('<a href="http://example.org/'.str_repeat('a', 40000).'">x</a>')->pdfA()->render();
        self::assertStringNotContainsString('/URI', $result->bytes());
        self::assertCount(1, $result->warnings());

        foreach ([
            Papyrus::html('x')->title(str_repeat('a', 20000)),
            Papyrus::html('<p id="'.str_repeat('a', 40000).'">x</p>'),
        ] as $document) {
            try {
                $document->pdfA()->render();
                self::fail('Too long a string was written');
            } catch (PapyrusException $error) {
                self::assertStringContainsString('too long for PDF/A', $error->getMessage());
            }
        }
    }

    public function testPagesOfAnExistingPdfAreRefused(): void
    {
        $file = __DIR__.'/../fixtures/import/letterhead.pdf';
        foreach ([
            Papyrus::html('x')->pdfA()->letterhead($file),
            Papyrus::html('x')->pdfA()->prepend($file),
            Papyrus::html('x')->pdfA()->append($file),
            Papyrus::html('x')->pdfA()->append(Papyrus::html('y')->letterhead($file)),
            Papyrus::html('x')->pdfA()->prepend(Papyrus::html('y')->append($file)),
            ArchiveSamples::invoice()->letterhead($file),
        ] as $document) {
            try {
                $document->render();
                self::fail('An imported page went into a PDF/A file');
            } catch (PapyrusException $error) {
                self::assertStringContainsString('cannot take pages of an existing PDF', $error->getMessage());
            }
        }
    }

    public function testWhatAnAppendedDocumentAsksForIsNotDroppedSilently(): void
    {
        foreach ([
            'attachments or an invoice' => Papyrus::html('x')->pdfA(PdfA::A3b)->append(Papyrus::html('y')->attach(new Attachment('a', 'b'))),
            'attachments or an invoice ' => Papyrus::html('x')->append(ArchiveSamples::invoice()),
            'call pdfA()' => Papyrus::html('x')->prepend(Papyrus::html('y')->pdfA()),
        ] as $message => $document) {
            try {
                $document->render();
                self::fail($message);
            } catch (PapyrusException $error) {
                self::assertStringContainsString(trim($message), $error->getMessage());
            }
        }
    }

}
