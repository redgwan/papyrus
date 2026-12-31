<?php

declare(strict_types=1);

namespace Papyrus\Tests\EndToEnd;

use Papyrus\AfRelationship;
use Papyrus\Attachment;
use Papyrus\BookWord;
use Papyrus\Document;
use Papyrus\NumberedPart;
use Papyrus\PageNumbering;
use Papyrus\EInvoice\FacturXProfile;
use Papyrus\Papyrus;
use Papyrus\PdfA;

/** The PDF/A documents that the tests make, with and without veraPDF. */
final class ArchiveSamples
{
    public const string EXAMPLES = __DIR__.'/../../examples';

    /** A 2x2 CMYK JPEG */
    public const string CMYK_JPEG = '/9j/7gAOQWRvYmUAZAAAAAAA/9sAQwAQCwwODAoQDg0OEhEQExgoGhgWFhgxIyUdKDozPTw5Mzg3QEhcTkBEV0U3OFBtUVdfYmdoZz5NcXlwZHhcZWdj/8AAFAgAAgACBEMRAE0RAFkRAEsRAP/EAB8AAAEFAQEBAQEBAAAAAAAAAAABAgMEBQYHCAkKC//EALUQAAIBAwMCBAMFBQQEAAABfQECAwAEEQUSITFBBhNRYQcicRQygZGhCCNCscEVUtHwJDNicoIJChYXGBkaJSYnKCkqNDU2Nzg5OkNERUZHSElKU1RVVldYWVpjZGVmZ2hpanN0dXZ3eHl6g4SFhoeIiYqSk5SVlpeYmZqio6Slpqeoqaqys7S1tre4ubrCw8TFxsfIycrS09TV1tfY2drh4uPk5ebn6Onq8fLz9PX29/j5+v/aAA4EQwBNAFkASwAAPwD0CvQK9Ar0Cv/Z';

    /** A JPEG whose header declares 12 bits a sample */
    public const string DEEP_JPEG = '/9j/4AAQSkZJRgABAQAAAQABAAD/2wBDAAgGBgcGBQgHBwcJCQgKDBQNDAsLDBkSEw8UHRofHh0aHBwgJC4nICIsIxwcKDcpLDAxNDQ0Hyc5PTgyPC4zNDL/2wBDAQkJCQwLDBgNDRgyIRwhMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjL/wAARDAACAAIDASIAAhEBAxEB/8QAHwAAAQUBAQEBAQEAAAAAAAAAAAECAwQFBgcICQoL/8QAtRAAAgEDAwIEAwUFBAQAAAF9AQIDAAQRBRIhMUEGE1FhByJxFDKBkaEII0KxwRVS0fAkM2JyggkKFhcYGRolJicoKSo0NTY3ODk6Q0RFRkdISUpTVFVWV1hZWmNkZWZnaGlqc3R1dnd4eXqDhIWGh4iJipKTlJWWl5iZmqKjpKWmp6ipqrKztLW2t7i5usLDxMXGx8jJytLT1NXW19jZ2uHi4+Tl5ufo6erx8vP09fb3+Pn6/8QAHwEAAwEBAQEBAQEBAQAAAAAAAAECAwQFBgcICQoL/8QAtREAAgECBAQDBAcFBAQAAQJ3AAECAxEEBSExBhJBUQdhcRMiMoEIFEKRobHBCSMzUvAVYnLRChYkNOEl8RcYGRomJygpKjU2Nzg5OkNERUZHSElKU1RVVldYWVpjZGVmZ2hpanN0dXZ3eHl6goOEhYaHiImKkpOUlZaXmJmaoqOkpaanqKmqsrO0tba3uLm6wsPExcbHyMnK0tPU1dbX2Nna4uPk5ebn6Onq8vP09fb3+Pn6/9oADAMBAAIRAxEAPwDgqKKK8M/VD//Z';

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
        // Transparency groups, soft masks, blend modes and shadings.
        $documents['effects-2B'] = Papyrus::file(__DIR__.'/../Visual/documents/effects.html')->pdfA(PdfA::A2b);
        // object-fit: pictures clipped in a rounded frame and in a square one, with a background around them.
        $documents['object-fit-2B'] = Papyrus::html('<img src="'.$png.'" style="width:120px;height:60px;object-fit:cover;object-position:left 30%;border-radius:8px">'
            .'<img src="'.$png.'" style="width:80px;height:80px;object-fit:contain;background:#eee;padding:4px">')->pdfA(PdfA::A2b);
        // Turned and mirrored photos, and a CMYK picture, which is left out with a warning.
        $photo = Photos::uri(Photos::jpeg(6));
        $documents['photos-2B'] = Papyrus::html('<img src="'.$photo.'"><img src="'.Photos::uri(Photos::jpeg(5)).'">'
            .'<img src="'.Photos::uri(Photos::png(3)).'"><img src="data:image/jpeg;base64,'.Photos::CMYK_ADOBE.'">'
            .'<div style="height:100px;background:url('.$photo.')"></div>')->pdfA(PdfA::A2b);
        // Positioned boxes over and under translucent ones, fixed on both pages, and inline-blocks.
        $documents['positioning-2B'] = Papyrus::html('<style>@page { size: A6 } .r { position: relative } .a { position: absolute }'
            .' .i { display: inline-block; border: 1px solid; padding: 2px; opacity: .6 }</style>'
            .'<div class="r" style="height:120px"><div class="a" style="inset:10px 30px;background:rgba(0,0,200,.4);z-index:-1"></div>'
            .'<div class="a" style="right:0;bottom:0"><a href="#far">below</a></div>Text over it <span class="i">inline-block</span></div>'
            .'<div style="position:fixed;bottom:0;left:0;mix-blend-mode:multiply">fixed</div>'
            .'<div class="a" style="top:700px"><h2 id="far">Far</h2></div>')->pdfA(PdfA::A2b);
        $documents['right-to-left-2U'] = Papyrus::html('<div dir="rtl" style="text-align:justify"><p lang="ar">مرحبا بالعالم ١٢٣ لا إله، English</p>'
            .'<p lang="ur" style="font-family:\'Noto Nastaliq Urdu\'">تمام قارئین اور طلبہ کو اطلاع دی جاتی ہے ۴۶۷۔</p><p lang="he">שָׁלוֹם עולם</p></div>')
            ->pdfA(PdfA::A2u);
        $documents['letter-counters-2B'] = Papyrus::html('<style>ol { list-style-type: bengali-vowels } h2 { counter-increment: c }'
            .' h2::before { content: counter(c, bengali-consonants) ") " } .ar { list-style-type: arabic-abjad }</style>'
            .'<h2>তালিকা</h2><ol><li>এক<li>দুই</ol><ol class="ar" dir="rtl" start="5"><li>مرحبا</ol>'
            .'<ol style="list-style-type: upper-ukrainian" start="28"><li>так<li>ні</ol>')->pdfA(PdfA::A2b);
        $documents['numbered-headings-2B'] = Papyrus::html('<section><h1>ভূমিকা</h1><p>লেখা</p></section><div class="a"><h1>তথ্য</h1></div>')
            ->numberHeadings('section > h1', BookWord::Chapter)->numberHeadings('.a > h1', BookWord::Appendix, inline: true)
            ->tableOfContents(1)->language('bn')->pdfA(PdfA::A2b);
        $documents['invoice'] = self::invoice();
        // Page labels of every kind: roman, restarted, and a number that only text can give.
        $documents['page-numbers-2B'] = Papyrus::html('<style>@page { @bottom-center { content: counter(page, lower-roman) } }'
            .' div { break-before: page } .main { counter-reset: page 1 } .none { counter-reset: page 0 }</style>'
            .'<p>front</p><div>contents</div><div class="main">one</div><div class="none">back</div>')->pdfA(PdfA::A2b);
        // Roman front pages and Bangla chapters, chosen without CSS.
        $documents['page-numbering-2U'] = Papyrus::html('<style>@page { @bottom-center { content: counter(page) } }'
            .' div { break-before: page }</style><div>cover</div><div class="front">ভূমিকা</div><div class="chapter">অধ্যায়</div>')
            ->pageNumbering(PageNumbering::parts(new NumberedPart('div', 'none'), new NumberedPart('.front', 'lower-roman'), new NumberedPart('.chapter', 'bengali')))
            ->pdfA(PdfA::A2u);
        $documents['watermarked'] = Papyrus::html('<p>body</p>')->pdfA(PdfA::A3b)
            ->watermark('DRAFT')->watermarkImage(self::EXAMPLES.'/images/certificate.jpg', behind: true)
            ->prepend(Papyrus::html('<h1>Cover</h1>'))->append(Papyrus::html('<p>End</p>')->watermark('END'));

        return array_map(static fn (Document $d): Document => $d->created($when), $documents);
    }
}
