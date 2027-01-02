# Moving from mPDF

`Papyrus\Compat\Mpdf` takes the common mPDF calls, so that much existing code runs after changing its `use` lines. It is written from mPDF's public user documentation and shares no code with mPDF. It is not a full replacement: whatever it does not support throws a `Papyrus\PapyrusException` that names the call, and where possible what to use instead.

**Pages will not break in the same places.** Papyrus has its own layout engine and fonts. Line lengths, table column widths and page breaks differ, so check the output of every template.

## A first change

```php
use Papyrus\Compat\Mpdf;          // was: use Mpdf\Mpdf;
use Papyrus\Compat\Destination;   // was: use Mpdf\Output\Destination;
use Papyrus\Compat\HTMLParserMode; // was: use Mpdf\HTMLParserMode;

$mpdf = new Mpdf();
$mpdf->WriteHTML('<h1>Invoice 1042</h1>');
$mpdf->Output('invoice.pdf', Destination::FILE);
```

PHP 8.4 or later is required. Catch `Papyrus\PapyrusException` where the code caught `\Mpdf\MpdfException`.

## Files and images

mPDF reads relative paths from the working directory and fetches URLs. Papyrus reads **no files** unless you name a folder, reads only inside it, and never uses the network. Give the folder as the second argument:

```php
$mpdf = new Mpdf([], __DIR__.'/templates');
$mpdf->WriteHTML('<img src="logo.png">');   // templates/logo.png
```

`SetBasePath()` is not supported.

A third argument takes `Papyrus\Limits`, for documents beyond the default caps on pages, size and time:

```php
use Papyrus\Limits;

$mpdf = new Mpdf([], null, new Limits(maxSeconds: 30));
```

## Constructor

```php
$mpdf = new Mpdf([
    'mode' => 'utf-8',
    'format' => 'A4-L',        // or [210, 297] in millimetres, with 'orientation' => 'L'
    'margin_left' => 15,       // millimetres
    'margin_right' => 15,
    'margin_top' => 16,
    'margin_bottom' => 16,
    'margin_header' => 9,      // from the top edge of the page to the header
    'margin_footer' => 9,      // from the footer to the bottom edge
    'default_font' => 'serif',
    'default_font_size' => 11, // points
    'tempDir' => '/tmp',       // accepted and has no effect: Papyrus writes no temporary files to render
]);
```

The values shown are the defaults, except `format` (`A4`), `default_font` (`sans-serif`) and `tempDir`.

- Formats: A3, A4, A5, B4, B5, Letter, Legal and Ledger, each with `-L` for landscape or `-P` for portrait, or `[width, height]`.
- As in mPDF, `'orientation' => 'L'` applies when no `format` is given and when it is `[width, height]`. Beside a named format of your own it throws (mPDF ignores it there): write `A4-L`. `'P'` beside a `-L` format is ignored with a warning.
- Fonts: Noto Sans, Serif and Mono are included. Names such as `dejavusans` or `freeserif` are unknown and give a warning. Declare your own fonts with `@font-face` in CSS, with the files under the folder given above.
- `autoScriptToLang` and `autoLangToFont` are not needed: remove them.
- Any other key throws, and so does the positional form `new mPDF('utf-8', 'A4')`.

## WriteHTML

```php
use Papyrus\Compat\HTMLParserMode;

$mpdf->WriteHTML('p { color: #333 }', HTMLParserMode::HEADER_CSS);  // or 1
$mpdf->WriteHTML('<p>Body only</p>', HTMLParserMode::HTML_BODY);    // or 2
$mpdf->WriteHTML('<html><head><style>h1 { color: navy }</style></head><body><h1>All of it</h1></body></html>');
```

- Calls are joined into one document. CSS applies to all of it, headers and footers included, wherever it was written.
- With `HEADER_CSS`, a string containing `<style>` or `<link>` elements contributes only those; any other string is taken as CSS.
- `HTML_BODY` works like the default mode. The arguments `$init` and `$close` are accepted: a document may be written in pieces.
- Errors in the HTML show when the document is rendered, that is, in `Output()`.
- A page cannot be broken, by `<pagebreak>` or `AddPage()`, inside an open table: close it first, or use CSS `break-before: page` on a row.
- A comment, `<style>` or tag left open by one call throws at the next, as it would swallow it.
- As in mPDF, what stands in `<!--mpdf … mpdf-->` is read as HTML. There must be white space or a tag on both sides, between the markers and what they hold; any other comment stays a comment.
- The attributes `autosize`, `rotate` and `repeat_header` of mPDF on a `<table>` (and `rotate` on an `<img>`) are ignored with a warning. Header rows in `<thead>` repeat by themselves.
- `<pagebreak>` without attributes starts a new page. Other mPDF tags, such as `<htmlpageheader>`, `<sethtmlpageheader>`, `<tocpagebreak>`, `<columns>` and `<watermarktext>`, throw.
- `{PAGENO}`, `{nb}` and `{DATE …}` are replaced only in headers and footers. In the body they stay as text, with an entry in `warnings()`.
- Barcodes are written `<barcode type="qr" value="…"></barcode>` ([CSS support](css-support.md)). The attribute `code` throws, as do more than 64 KiB of attributes on one barcode; other attributes of mPDF, such as `size` and `disableborder`, are ignored with a warning. As in mPDF, `<barcode … />` works too; what stands between `<barcode>` and `</barcode>` is shown after the barcode. `{colsum}` in the body stays as text.

## AddPage

```php
$mpdf->AddPage();
$mpdf->AddPage('P');  // only the orientation that the document already has
```

As in mPDF, `AddPage()` before anything is written adds no blank page. All pages have one size and margins: the other arguments must be empty. Use CSS `@page` rules for margins (`:first`, `:left`, `:right`), and `Papyrus\Document::append()` for pages of another size.

## Headers and footers

The text form is `left|center|right`, or one string, which stands at the right:

```php
$mpdf->SetHeader('Acme Ltd|Invoice|{DATE j-m-Y}');
$mpdf->SetFooter('{PAGENO} / {nb}');
```

HTML headers and footers:

```php
$mpdf->SetHTMLHeader('<div style="text-align: right">Invoice 1042</div>');
$mpdf->SetHTMLFooter('<div style="text-align: center">Page {PAGENO} of {nbpg}</div>');
```

- A text header or footer has no `|` or exactly two; any other number throws. Write a `|` that comes from data as `&#124;`, for example with `str_replace('|', '&#124;', $name)`.
- In the text form, HTML character references such as `&copy;` and `&amp;` stand for their characters; tags stay text. mPDF's documentation does not say how it reads them. What references spell is never a placeholder: `&#123;nb}` prints as `{nb}`. A `{DATE …}` format is taken as written.
- `null`, `''` and `[]` remove a header or footer.
- `null` is accepted, as an empty string, by `WriteHTML()`, `SetTitle()`, `SetAuthor()`, `SetSubject()`, `SetKeywords()` and for the side of a header or footer.
- `{PAGENO}` is the page number, `{nb}` and `{nbpg}` the number of pages, and `{DATE format}` today in the format of PHP's `date()`. A format has at most 64 bytes.
- `{PAGENO}` follows the CSS `page` counter, which your CSS can now change: `counter-reset: page 1` starts it again, and `counter-increment: page` on an element adds to it. `counter-reset: page` without a number starts at 1, with a warning. See [Page numbers](css-support.md#page-numbers).
- A text header or footer has at most 64 KiB, an HTML one 8 MiB. mPDF tags throw there too.
- **Set them before the first `WriteHTML()` of body content.** Every page gets the same header and footer, so a later change throws. A header must also come before `AddPage()`, or pass `true` as `$write`.
- Images and stylesheets follow the same folder rule as the body.
- The sides `O`, `BLANK` and none are accepted. `E`, arrays and named headers (`SetHTMLHeaderByName()`, `@page` `odd-header-name`) are not.
- A header taller than the top margin pushes the content down on every page; it never overlaps it.
- The text form is small, bold, italic and ruled off with a line. Its exact look differs from mPDF, and its three parts are each a third wide.
- With a header or footer, set the top and bottom margins in the constructor, not in `@page`: the header and footer are placed by the constructor's values.
- The literal texts `{page}` and `{pages}` are also replaced by the numbers.

## Title, author and other metadata

```php
$mpdf->SetTitle('Invoice 1042');
$mpdf->SetAuthor('Acme Ltd');
$mpdf->SetSubject('March');
$mpdf->SetKeywords('invoice, acme');
```

These win over `<title>` and `<meta>` in the HTML. `SetCreator()` is not supported.

## Watermarks

```php
$mpdf->SetWatermarkText('DRAFT', 0.1);
$mpdf->showWatermarkText = true;

$mpdf->SetWatermarkImage(__DIR__.'/stamp.png', 0.2, 'P');  // PNG or JPEG
$mpdf->showWatermarkImage = true;
```

- As in mPDF, nothing is drawn unless the `show…` property is true.
- Watermarks cover every page. `watermarkTextAlpha`, `watermarkImageAlpha` (both 0.2), `watermarkAngle` (45), `watermark_font` and `watermarkImgBehind` can be set.
- The opacity is above 0 (faint) and at most 1 (solid). One given to `SetWatermark…()` is put in `watermarkTextAlpha` or `watermarkImageAlpha`, so the one set last counts; without one, the property stays as it is.
- `\Mpdf\WatermarkText` and `\Mpdf\WatermarkImage` objects are not supported.
- The size is `'D'`, the image's pixels at 96 per inch, or `'P'`, fitted to the page. The position is always the middle of the page.
- The image must be a local file. A relative path starts from the working directory, not from the folder given to the constructor.

## Output

```php
$mpdf->Output();                                   // shows "doc.pdf" in the browser
$mpdf->Output('invoice.pdf', Destination::INLINE);        // "I"
$mpdf->Output('invoice.pdf', Destination::DOWNLOAD);      // "D": asks to save
$mpdf->Output(__DIR__.'/invoice.pdf', Destination::FILE); // "F": writes a file
$bytes = $mpdf->Output('', Destination::STRING_RETURN);   // "S"
```

- As mPDF documents, without a destination the file goes to the browser, even if a name is given. Say `'F'` to save. `null` stands for an empty name or destination.
- `F` writes local paths only: no `phar://`, `php://`, other stream wrappers or network shares.
- `I` and `D` send the headers and the file. They throw if the response has already started. On the command line they print the PDF.
- File names with control characters throw.
- At most 48 MiB of HTML and CSS can be written, and at most as many page breaks as `Limits::$maxPages`.

## Untrusted input

HTML passed to `WriteHTML()` may come from strangers: it is limited in size and reads files only as described above. These values must not come from strangers, because the code that passes them decides what they reach:

- `SetWatermarkImage()` reads any local PNG or JPEG, whatever folder the constructor was given.
- `Output()` with `F` writes wherever the name points, replacing a file that is there.
- The folder given to the constructor.

Exception messages and warnings may contain full paths and parts of the input. Log them; do not show them to end users.

## Warnings and page count

Two methods that mPDF does not have:

```php
foreach ($mpdf->warnings() as $warning) {   // CSS and content that was ignored
    error_log($warning);
}
echo $mpdf->pageCount();
```

Check the warnings while moving a template: CSS that works in mPDF, such as `float` or `position`, may not be [supported yet](css-support.md). mPDF's own CSS extensions are ignored with a warning.

## Not supported

| mPDF | Instead |
|---|---|
| `SetImportUse()`, `SetSourceFile()`, `ImportPage()`, `UseTemplate()`, `SetDocTemplate()` | `Papyrus\Document::letterhead()`, `prepend()`, `append()` |
| `WriteCell()`, `Image()`, `WriteHTMLCell()` | HTML and CSS |
| `WriteFixedPosHTML()`, `SetColumns()` | not yet available |
| `Bookmark()` | headings become bookmarks |
| `SetProtection()` | not available |
| Tables of contents, index, forms, annotations | not yet available |
| `SetDisplayMode()`, `SetCompression()`, debugging properties | remove them |

For new code use [`Papyrus\Papyrus`](../README.md#quick-start), which has letterheads, merging, PDF/A and e-invoices that the adapter does not offer.
