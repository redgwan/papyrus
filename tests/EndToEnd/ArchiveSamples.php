<?php

declare(strict_types=1);

namespace Papyrus\Tests\EndToEnd;

use Papyrus\AfRelationship;
use Papyrus\Attachment;
use Papyrus\Document;
use Papyrus\EInvoice\FacturXProfile;
use Papyrus\Papyrus;
use Papyrus\PdfA;

/** The PDF/A documents that the tests make, with and without veraPDF. */
final class ArchiveSamples
{
    public const string EXAMPLES = __DIR__.'/../../examples';

    /** A 2x2 CMYK JPEG */
    public const string CMYK_JPEG = '/9j/7gAOQWRvYmUAZAAAAAAA/9sAQwAQCwwODAoQDg0OEhEQExgoGhgWFhgxIyUdKDozPTw5Mzg3QEhcTkBEV0U3OFBtUVdfYmdoZz5NcXlwZHhcZWdj/8AAFAgAAgACBEMRAE0RAFkRAEsRAP/EAB8AAAEFAQEBAQEBAAAAAAAAAAABAgMEBQYHCAkKC//EALUQAAIBAwMCBAMFBQQEAAABfQECAwAEEQUSITFBBhNRYQcicRQygZGhCCNCscEVUtHwJDNicoIJChYXGBkaJSYnKCkqNDU2Nzg5OkNERUZHSElKU1RVVldYWVpjZGVmZ2hpanN0dXZ3eHl6g4SFhoeIiYqSk5SVlpeYmZqio6Slpqeoqaqys7S1tre4ubrCw8TFxsfIycrS09TV1tfY2drh4uPk5ebn6Onq8fLz9PX29/j5+v/aAA4EQwBNAFkASwAAPwD0CvQK9Ar0Cv/Z';

    public static function invoiceXml(string $guideline = 'urn:cen.eu:en16931:2017'): string
    {
        $xml = (string) file_get_contents(self::EXAMPLES.'/e-invoice/factur-x.xml');

        return str_replace('<ram:ID>urn:cen.eu:en16931:2017</ram:ID>', "<ram:ID>$guideline</ram:ID>", $xml);
    }

    public static function invoice(): Document
    {
        return Papyrus::file(self::EXAMPLES.'/e-invoice/invoice.html')
            ->facturX(self::invoiceXml(), FacturXProfile::En16931)
            ->created(new \DateTimeImmutable('2026-12-15T00:00:00Z'));
    }

    /** @return array<string, Document> Each of them must be a valid PDF/A file of its level */
    public static function all(): array
    {
        $when = new \DateTimeImmutable('2026-12-15T06:30:00+06:00');
        $png = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';
        $text = '<h1 id="top">Archive</h1><p>Text with office ligatures, €, bom&#65279;mark and zero&#8203;width.</p>'
            .'<p><a href="https://example.org/ü">external</a> <a href="#end">internal</a></p>'
            .'<div style="background: rgba(200,0,0,0.3); color: #00f8">half transparent বাংলা লেখা ক্ষ</div>'
            .'<img src="'.$png.'" width="40" height="40"><img src="images/certificate.jpg" width="80">'
            .'<barcode type="qr" value="archive"></barcode><h2 id="end">End</h2>';
        $documents = [];
        foreach (PdfA::cases() as $level) {
            $documents['content-'.$level->value] = Papyrus::html($text, self::EXAMPLES)->pdfA($level)
                ->title("Títle <&>\r\n(two)")->author('A. Üser')->subject('S & s')->keywords('a, b')->language('en');
        }
        $documents['attachments'] = Papyrus::html('<p>Files</p>')->pdfA(PdfA::A3b)
            ->attach(new Attachment('numbers.csv', "a,b\n1,2\n", 'text/csv', 'Numbers ü', AfRelationship::Data))
            ->attach(new Attachment('Zusatz ü (1).bin', "\0\1\2"));
        $documents['invoice'] = self::invoice();
        $documents['watermarked'] = Papyrus::html('<p>body</p>')->pdfA(PdfA::A3b)
            ->watermark('DRAFT')->watermarkImage(self::EXAMPLES.'/images/certificate.jpg', behind: true)
            ->prepend(Papyrus::html('<h1>Cover</h1>'))->append(Papyrus::html('<p>End</p>')->watermark('END'));

        return array_map(static fn (Document $d): Document => $d->created($when), $documents);
    }
}
