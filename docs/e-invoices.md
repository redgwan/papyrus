# PDF/A, attachments and e-invoices

## PDF/A

```php
use Papyrus\Papyrus;
use Papyrus\PdfA;

Papyrus::html($html)->pdfA(PdfA::A2b)->render()->save('archive.pdf');
```

| Level | Attachments | Meaning |
|---|---|---|
| `A2b` (default) | no | Looks the same in the long run |
| `A2u` | no | The same, and all text has Unicode values |
| `A3b`, `A3u` | yes | As above, with files attached |

PDF/A-1 and level A (tagged PDF) are not offered.

The file has XMP metadata that agrees with the title, author and other properties, an sRGB output intent, embedded fonts and no encryption. Pass `created()` to get the same bytes from the same input.

Where PDF/A cannot hold what the document asks for, you get an exception or a warning, never a file that only claims to conform:

| Case | Result |
|---|---|
| A character that no font has (PDF/A forbids the missing-glyph box) | exception; add a font with `font()` |
| Attachments or an invoice with `A2b` or `A2u` | exception |
| A title, author, subject or keyword list of more than about 8,000 bytes, an `id` of more than 32,767 bytes | exception |
| A link address of more than 32,767 bytes | the link is left out, with a warning |
| A CMYK JPEG | the image is left out, with a warning; convert it to RGB |
| `letterhead()`, or `prepend()` or `append()` of an existing PDF | exception; its pages cannot be checked. Watermarks and appended documents work |
| A MIME type with `!`, `#`, `$`, `&` or `^` | exception |

Papyrus does not check its own output when it renders. It is tested with [veraPDF](https://verapdf.org/), and you should validate the files that matter to you, above all with your own fonts: a damaged font, or one whose licence forbids embedding, is not detected. To run the veraPDF test here: `tools/install-verapdf.sh <folder>`, then set `PAPYRUS_VERAPDF=<folder>/verapdf`.

## Attachments

```php
use Papyrus\AfRelationship;
use Papyrus\Attachment;

Papyrus::html($html)
    ->attach(new Attachment('hours.csv', $csv, 'text/csv', 'Hours worked', AfRelationship::Supplement))
    ->render();
```

This works for normal PDFs and for PDF/A-3. The name is a plain file name without folders or invisible characters. Give attachments to the document you call `render()` on, not to one you append. Together, attachments may hold 16 MiB (`Limits::$maxAttachmentBytes`), and a document may have 100 (`Limits::$maxAttachments`). Each is dated `modified`, or else like the document.

## Factur-X / ZUGFeRD

A Factur-X (ZUGFeRD) invoice is a PDF/A-3 file that carries the invoice as UN/CEFACT Cross Industry Invoice XML. **You make the XML.** Papyrus does not derive it from the HTML, and does not compare the two: what the pages say and what the XML says must agree.

```php
use Papyrus\EInvoice\FacturXProfile;

Papyrus::html($html)
    ->facturX($xml, FacturXProfile::En16931)
    ->created($invoiceDate)
    ->render()
    ->save('invoice.pdf');
```

The result is PDF/A-3b, or `A3u` if you call `pdfA(PdfA::A3u)`.

| Profile | File name in the PDF | Relationship |
|---|---|---|
| `Minimum`, `BasicWl` | `factur-x.xml` | `Data` |
| `Basic`, `En16931`, `Extended` | `factur-x.xml` | `Alternative` |
| `XRechnung` | `xrechnung.xml` | `Alternative` |

No other attachment of an invoice may be named `factur-x.xml` or `xrechnung.xml`. The XRechnung Extension is not supported.

For France, `Basic`, `En16931` and `Extended` also allow `Source` and `Data`, as the third argument of `facturX()`. Germany requires `Alternative`, and does not accept `Minimum` or `BasicWl` as an e-invoice.

Papyrus checks that the XML is well-formed, in UTF-8, without a document type declaration, a `CrossIndustryInvoice`, and that its guideline identifier (BT-24) matches the profile. It does **not** check the XSD schema or the business rules. Use a validator for that, such as [Mustang](https://www.mustangproject.org/) (Apache 2.0).

`examples/e-invoice/` has an invented invoice, and a script that embeds its XML in any HTML:

```
php examples/e-invoice/make.php invoice.html invoice.xml "EN 16931" invoice.pdf
```

Written for Factur-X 1.10 / ZUGFeRD 2.6 (published December 2026).
