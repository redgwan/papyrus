<?php

declare(strict_types=1);

namespace Papyrus\Tests\EndToEnd;

use Papyrus\Attachment;
use Papyrus\EInvoice\FacturXProfile;
use Papyrus\Papyrus;
use Papyrus\PapyrusException;
use Papyrus\Pdf\Engine\Font\Ttf\TtfFile;
use Papyrus\Pdf\Engine\PdfFont;
use Papyrus\PdfA;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Inputs that once gave a file that claimed more than it kept. */
final class PdfAReviewTest extends TestCase
{
    private const string FONT = __DIR__.'/../../resources/fonts/NotoSans-Regular.ttf';

    /** @return iterable<string, array{string}> */
    public static function typesVeraPdfRefuses(): iterable
    {
        foreach (['!', '#', '$', '&', '^'] as $character) {
            yield $character => ["application/x{$character}y"];
        }
    }

    #[DataProvider('typesVeraPdfRefuses')]
    public function testMimeTypeThatPdfARefuses(string $type): void
    {
        $file = new Attachment('a', 'b', $type);
        // A normal PDF can hold it.
        self::assertNotSame('', Papyrus::html('x')->attach($file)->render()->bytes());

        $this->expectException(PapyrusException::class);
        $this->expectExceptionMessage('PDF/A does not allow the MIME type');
        Papyrus::html('x')->pdfA(PdfA::A3b)->attach($file)->render();
    }

    public function testJpegWithOtherThanEightBitsIsLeftOut(): void
    {
        foreach ([false, true] as $archival) {
            $document = Papyrus::html('<img src="data:image/jpeg;base64,'.ArchiveSamples::DEEP_JPEG.'" alt="scan">');
            $result = ($archival ? $document->pdfA() : $document)->render();

            self::assertStringNotContainsString('/DCTDecode', $result->bytes());
            self::assertStringContainsString('8 bits', implode(' ', $result->warnings()));
        }
    }

    public function testFontNameOutsideAsciiIsReplaced(): void
    {
        $font = TtfFile::fromFile(self::FONT);
        (new \ReflectionProperty($font, 'postScriptName'))->setValue($font, "Schrift-\u{DC}\x9A");

        $writer = new \Papyrus\Pdf\Engine\Writer();
        $pdfFont = new PdfFont($font);
        $pdfFont->encodeText('a');
        $pdfFont->registerWith($writer, false);
        $writer->setRoot($writer->addObject('<< /Type /Catalog >>'));

        preg_match_all('~/(?:BaseFont|FontName) /(\S+)~', $writer->toBytes(), $names);
        self::assertNotEmpty($names[1]);
        foreach ($names[1] as $name) {
            self::assertMatchesRegularExpression('~^[A-Z]{6}\+Schrift--$~D', $name);
        }
    }

    public function testInvoiceFileNamesAreReserved(): void
    {
        foreach (['factur-x.xml', 'xrechnung.xml', 'XRechnung.XML', 'Factur-X.xml'] as $name) {
            try {
                ArchiveSamples::invoice()->attach(new Attachment($name, '<a/>'))->render();
                self::fail("A second invoice file named $name was accepted");
            } catch (PapyrusException $error) {
                self::assertStringContainsString('reserved for the invoice', $error->getMessage());
            }
        }
        // Without an invoice the names are ordinary.
        self::assertNotSame('', Papyrus::html('x')->attach(new Attachment('factur-x.xml', '<a/>'))->render()->bytes());
    }

    /** @return iterable<string, array{string}> */
    public static function invisibleInNames(): iterable
    {
        foreach ([0x061C, 0x180E, 0x200B, 0x2028, 0x2029, 0x2060, 0x2064, 0xFEFF] as $code) {
            yield sprintf('U+%04X', $code) => ['a'.mb_chr($code, 'UTF-8').'b.txt'];
        }
    }

    #[DataProvider('invisibleInNames')]
    public function testInvisibleCharactersInNamesAreRefused(string $name): void
    {
        $this->expectException(PapyrusException::class);
        new Attachment($name, '');
    }

    public function testJoinersStayAllowedInNames(): void
    {
        // Bangla and Persian spelling need them.
        self::assertSame("র\u{200D}্য\u{200C}.txt", (new Attachment("র\u{200D}্য\u{200C}.txt", ''))->name);
    }

    public function testYearsThatPdfCannotWriteAreRefused(): void
    {
        $year12000 = (new \DateTimeImmutable('2026-01-01T00:00:00Z'))->setDate(12000, 1, 1);
        foreach ([
            static fn () => Papyrus::html('x')->created($year12000),
            static fn () => Papyrus::html('x')->created(new \DateTimeImmutable('9999-12-31T23:00:00-05:00')),
            static fn () => new Attachment('a', '', modified: $year12000),
        ] as $call) {
            try {
                $call();
                self::fail('A year outside 1 to 9999 was taken');
            } catch (PapyrusException $error) {
                self::assertStringContainsString('year', $error->getMessage());
            }
        }
    }

    public function testToUnicodeIsReplacedOnlyForPdfA(): void
    {
        // U+FEFF has a glyph in the bundled font, and PDF/A forbids it as a Unicode value.
        $html = "<p>a\u{FEFF}b</p>";
        $map = static function (string $pdf): string {
            preg_match_all('~<< /Length \d+ >>\nstream\n(/CIDInit.*?)\nendstream~s', $pdf, $maps);

            return implode('', $maps[1]);
        };

        self::assertStringContainsString('<FEFF>', $map(Papyrus::html($html)->render()->bytes()));
        self::assertStringNotContainsString('<FEFF>', $map(Papyrus::html($html)->pdfA(PdfA::A2u)->render()->bytes()));
    }

    public function testXRechnungVersionAndExtension(): void
    {
        $xml = ArchiveSamples::invoiceXml('urn:cen.eu:en16931:2017#compliant#urn:xeinkauf.de:kosit:xrechnung_3.0');
        $pdf = Papyrus::html('x')->facturX($xml, FacturXProfile::XRechnung)->render()->bytes();
        self::assertStringContainsString('<fx:Version>1.0</fx:Version>', $pdf);

        $extension = ArchiveSamples::invoiceXml('urn:cen.eu:en16931:2017#compliant#urn:xeinkauf.de:kosit:xrechnung_3.0#conformant#urn:xeinkauf.de:kosit:extension:xrechnung_3.0');
        $this->expectException(PapyrusException::class);
        $this->expectExceptionMessage('XRechnung Extension is not supported');
        Papyrus::html('x')->facturX($extension, FacturXProfile::XRechnung)->render();
    }
}
