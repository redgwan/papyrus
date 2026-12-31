<div align="center">

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="docs/images/logo-dark.svg">
  <img src="docs/images/logo.svg" alt="Papyrus logo: a stack of document pages" height="140">
</picture>

# Papyrus

**HTML and CSS to PDF in pure PHP**

No browser, no server process, no binaries. Made for shared hosting.

<br>

[![License: MIT](https://img.shields.io/badge/License-MIT-blue.svg)](LICENSE)
![PHP 8.4+](https://img.shields.io/badge/PHP-8.4%2B-777BB4.svg)
![Pure PHP](https://img.shields.io/badge/Engine-Pure%20PHP-green.svg)
![Status: in development](https://img.shields.io/badge/Status-In%20development-orange.svg)

<br>

<img src="docs/images/icons/rocket.svg" alt="" width="16" height="16"> [Quick start](#quick-start) · <img src="docs/images/icons/layout-grid.svg" alt="" width="16" height="16"> [At a glance](#at-a-glance) · <img src="docs/images/icons/palette.svg" alt="" width="16" height="16"> [CSS support](#css-support) · <img src="docs/images/icons/scale.svg" alt="" width="16" height="16"> [Comparison](#comparison) · <img src="docs/images/icons/map.svg" alt="" width="16" height="16"> [Roadmap](#roadmap) · <img src="docs/images/icons/book-open.svg" alt="" width="16" height="16"> [Documentation](#documentation) · <img src="docs/images/icons/scale.svg" alt="" width="16" height="16"> [License](#license)

<br>

<img src="docs/images/divider.svg" alt="" width="480" height="24">

</div>

## About

<img src="docs/images/icons/feather.svg" alt="" width="18" height="18"> Papyrus turns HTML and CSS into PDF files, entirely inside PHP. It has two purposes:

- **Online PDF generation:** websites and web apps in PHP that make invoices, certificates, letters and reports while the visitor waits.
- **Web publishing:** ebooks and printed books, written and designed online and turned into finished PDFs.

What makes it suitable for both:

- **Runs almost anywhere:** plain PHP with three common extensions, installed with Composer.
- **Modern CSS:** variables, nesting, layers, `calc()` and `:has()`, with flexbox and grid on the roadmap.
- **Built for print:** page breaks are part of the layout, along with page rules, headers, footers and page numbers.
- **Ready for books:** chapters, running headers and a table of contents with page numbers. See [Books](#books).
- **Predictable:** it never uses the server's own fonts, and with a fixed date the same input gives the same file.
- **Built with safety in mind:** limited file access, no network requests, and caps on pages, elements and image size. Until the first release, use it only with HTML you trust: the security review is still going on.
- **Honest:** it warns you about CSS it can't handle instead of dropping it silently.
- **Free to use:** MIT licensed, for private and commercial projects.

> **In development.** There is no release yet, and the API may change.

## At a glance

| <img src="docs/images/icons/layout-grid.svg" alt="" width="20" height="20"> | Feature | What works today |
| :---: | --- | --- |
| <img src="docs/images/icons/file-text.svg" alt="" width="20" height="20"> | Pages | Page sizes, margins, `@page` rules, page breaks |
| <img src="docs/images/icons/scroll-text.svg" alt="" width="20" height="20"> | Headers and footers | HTML on every page, with `{page}` and `{pages}` |
| <img src="docs/images/icons/book-open.svg" alt="" width="20" height="20"> | Books | Chapters on new pages, table of contents with page numbers, chapter titles in the header, covers that fill the page |
| <img src="docs/images/icons/list-checks.svg" alt="" width="20" height="20"> | Tables | Spans, collapsed borders, headers repeated on every page, rows split across pages |
| <img src="docs/images/icons/palette.svg" alt="" width="20" height="20"> | Modern CSS | Variables, `calc()`, nesting, `@layer`, `:is()`, `:has()`, `oklch()` |
| <img src="docs/images/icons/languages.svg" alt="" width="20" height="20"> | Scripts | Latin, Greek, Cyrillic, Arabic, Hebrew, Urdu, Persian, Bangla, Hindi, Marathi, Nepali, Gujarati, Gurmukhi, Kannada, Malayalam, Odia, Tamil and Telugu; Chinese, Japanese and Korean with a font you add |
| <img src="docs/images/icons/type.svg" alt="" width="20" height="20"> | Fonts | Noto Sans, Serif and Mono included; add your own with `font()` or `@font-face` |
| <img src="docs/images/icons/image.svg" alt="" width="20" height="20"> | Images | PNG and JPEG, with text beside them (`float`), fitted to their frame (`object-fit`), or as backgrounds that fill the page. Phone photos stand upright |
| <img src="docs/images/icons/palette.svg" alt="" width="20" height="20"> | Effects | Rounded corners, gradients, shadows, transforms, opacity and blend modes |
| <img src="docs/images/icons/list-checks.svg" alt="" width="20" height="20"> | Barcodes | QR, Code 128 and EAN-13, as vectors |
| <img src="docs/images/icons/file-stack.svg" alt="" width="20" height="20"> | Existing PDFs | Letterhead, watermarks, and adding pages before or after |
| <img src="docs/images/icons/badge-check.svg" alt="" width="20" height="20"> | Archiving and e-invoices | PDF/A-2 and 3, attachments, Factur-X / ZUGFeRD and XRechnung |
| <img src="docs/images/icons/link.svg" alt="" width="20" height="20"> | Navigation | Links, anchors, and bookmarks from headings |
| <img src="docs/images/icons/shield-check.svg" alt="" width="20" height="20"> | Safety | HTML can load files only from the folder you allow, never from the network |
| <img src="docs/images/icons/triangle-alert.svg" alt="" width="20" height="20"> | Clear warnings | Tells you which CSS it ignored |

## Requirements

- PHP 8.4 or later
- The `dom`, `mbstring` and `zlib` extensions; `gd` is optional

## Quick start

```php
<?php

require 'vendor/autoload.php';

use Papyrus\Papyrus;

$result = Papyrus::html('<h1>Invoice 1042</h1><p>Thank you for your order.</p>')
    ->page('A4', '20mm')
    ->footer('<p>Page {page} of {pages}</p>')
    ->title('Invoice 1042')
    ->render();

$result->save('invoice.pdf');
echo $result->pageCount(), " page(s)\n";
```

`Papyrus::file()` reads an HTML file instead. The page setters, `css()`, `header()` and `font()` are on the returned `Document`. Fonts can be TrueType or OpenType files; WOFF and WOFF2 are not supported yet.

### Letterhead, watermark and merging

```php
Papyrus::html('<h1>Offer</h1><p>Our terms are attached.</p>')
    ->page('A4', ['45mm', '20mm', '30mm', '20mm'])
    ->letterhead('letterhead.pdf')
    ->append('terms.pdf', '1-3')
    ->watermark('DRAFT')
    ->render()
    ->save('offer.pdf');
```

The letterhead lies beneath your own pages, and the watermark covers every page, added ones included.

### PDF/A and e-invoices

```php
use Papyrus\EInvoice\FacturXProfile;

Papyrus::file('invoice.html')
    ->facturX(file_get_contents('factur-x.xml'), FacturXProfile::En16931)
    ->render()
    ->save('invoice.pdf');
```

You supply the invoice XML, and Papyrus embeds it in a PDF/A-3 file. More in [docs/e-invoices.md](docs/e-invoices.md).

### Books

A book is one HTML document. The style sheet makes its pages:

```css
@page {
  size: 140mm 210mm; margin: 22mm 18mm 20mm;
  @top-center { content: string(chapter, first-except) }  /* not on the page where a chapter starts */
  @bottom-center { content: counter(page) }               /* counter(page, bengali) for ১, ২, ৩ */
}
@page :first { background: url(cover.png) center / 100% 100% }

section { break-before: page }
section h1 { string-set: chapter content() }
.contents a::after { content: target-counter(attr(href), page) }  /* page number of the chapter */
```

```php
Papyrus::file('book.html')->render()->save('book.pdf');
```

The [sample book](examples/book.html) has a cover, a title page, contents and three chapters. Headings become bookmarks, and links in the contents work.

For a printed book, give the binding side a wider margin. Right-hand pages are the odd ones:

```css
@page :right { margin-left: 22mm; margin-right: 12mm }
@page :left { margin-left: 12mm; margin-right: 22mm }
```

Left and right margins together must be the same on every page; otherwise Papyrus keeps the general ones and warns.

**Page numbers for front pages and chapters.** Roman numbers for the title and the contents, then 1, 2, 3 from the first chapter:

```php
use Papyrus\PageNumbering;

$document->pageNumbering(PageNumbering::frontAndChapters('.front', '.chapter', frontFormat: 'lower-roman'));
```

Other choices: start again at chapter one (`fromChapterOne`), number only the chapters (`chaptersOnly`), or one count for the whole book (`continuous`). Numbers can use the digits or letters of many scripts, such as ১, ২ or ক, খ. Plain CSS works too: `counter-reset: page 1`.

**Numbered headings in the language of the book.** This writes "Chapter 1" above each title, or "অধ্যায় ১" in a Bangla book:

```php
use Papyrus\BookWord;

$document->numberHeadings('.chapter > h1', BookWord::Chapter)
    ->numberHeadings('.appendix > h1', BookWord::Appendix);
```

Your own words work too: `numberHeadings('h1', 'Lesson {n}')`. The [table of languages](docs/languages-table.md) shows the words, and which of them a reader has checked. Corrections and new languages are welcome: see [how to add a language](docs/languages.md).

- **From an EPUB:** Papyrus does not open `.epub` files, but their chapters are XHTML. Unzip the file, join the chapters and add a style sheet like the one above.
- **Size:** a novel of 24,000 Bangla words, 109 pages, took about 6 seconds and 39 MB of memory on our test machine.
- **Still to come:** footnotes, drop caps, pages of different kinds in one book, chapters that always start on a right-hand page, and bleed with crop marks for the press.
- **Colours are RGB for now:** CMYK and PDF/X are planned. Until then, ask your printer whether they accept RGB files.

## Samples

| <img src="docs/images/icons/file-text.svg" alt="" width="20" height="20"> | Document | Source |
| :---: | --- | --- |
| <img src="docs/images/icons/book-open.svg" alt="" width="20" height="20"> | [Book](examples/book.pdf), a short story with cover, contents and running headers | [HTML](examples/book.html) |
| <img src="docs/images/icons/badge-check.svg" alt="" width="20" height="20"> | [Bangla certificate](examples/bangla-certificate.pdf) with a full-page background | [HTML](examples/bangla-certificate.html) |
| <img src="docs/images/icons/scroll-text.svg" alt="" width="20" height="20"> | [Bangla notice](examples/bangla-notice.pdf) on letterhead, two pages | [HTML](examples/bangla-notice.html) |
| <img src="docs/images/icons/languages.svg" alt="" width="20" height="20"> | [Hindi notice](examples/hindi-notice.pdf) with numerals and a verse | [HTML](examples/hindi-notice.html) |
| <img src="docs/images/icons/badge-check.svg" alt="" width="20" height="20"> | E-invoice with embedded XML | [HTML, XML and script](examples/e-invoice) |
| <img src="docs/images/icons/file-text.svg" alt="" width="20" height="20"> | [Invoice](examples/invoice.pdf), two pages with a repeated table header | [HTML](examples/invoice.html) |
| <img src="docs/images/icons/file-stack.svg" alt="" width="20" height="20"> | [Report](examples/report.pdf) with a title page, a long table and a figure | [HTML](examples/report.html) |

`php examples/render.php` makes them again, except for the e-invoice.

## CSS support

<img src="docs/images/icons/palette.svg" alt="" width="18" height="18"> Papyrus targets a documented set of print CSS, not everything a browser supports. It reports the CSS it ignores as warnings. See the [list of supported CSS](docs/css-support.md), each entry backed by a test.

## Comparison

Papyrus is closest to mPDF and Dompdf: HTML and CSS in, PDF out, inside PHP. Typst and LaTeX are typesetting systems with their own languages, and Papyrus does not try to replace those languages.

| | Papyrus | mPDF | Dompdf | Typst | LaTeX |
| --- | --- | --- | --- | --- | --- |
| You write | HTML and CSS | HTML and CSS | HTML and CSS | Typst markup | LaTeX markup |
| Runs as | PHP library | PHP library | PHP library | Separate program | Separate program |
| Needs | PHP 8.4+ | PHP 5.6+ | PHP 7.1+ | Its binary | A TeX installation |
| License | MIT | GPL-2.0 | LGPL-2.1 | Apache-2.0 | LPPL, packages vary |
| Maturity | **No release yet** | Many years in use | Many years in use | In use, version 0.x | Decades in use |
| Flexbox and grid | Planned | No | No | Own grid | Own packages |
| CSS variables and `calc()` | Yes | Not in its manual | Yes | - | - |
| Bangla, Hindi and Arabic letter joining | Yes | Yes | No | Yes | Yes, with XeLaTeX or LuaLaTeX |
| Contents with page numbers | Yes, in CSS | Yes, own tags | No | Yes | Yes |
| Chapter title in the page header | Yes, in CSS | Yes, own tags | Not in CSS | Yes | Yes |
| Table row split across pages | Yes | No, it shrinks the table | No | Yes | Limited |
| Footnotes | Planned | Not in its manual | No | Yes | Yes |
| Hyphenation | Planned | Yes | No | Yes | Yes |
| PDF/A | 2 and 3 | 1b and 3 | First version | Yes, all parts | Yes |
| Tagged for screen readers | Planned | Not in its manual | No | Yes, by default | Yes, still growing |
| Factur-X / ZUGFeRD | Built in | By hand | No | By hand | By hand |
| CMYK, PDF/X | Planned | Yes | - | CMYK colors | With packages |
| Maths | Planned (MathML) | No | No | Very strong | Very strong |

A dash means that it does not apply or that we have not checked it.

**Which one to choose**

- **Papyrus:** you know HTML and CSS, need modern CSS, books or Asian scripts in plain PHP, and can wait for the first release.
- **mPDF:** you need a proven PHP library today, or CMYK for the press, and its license suits your project.
- **Dompdf:** you need simple documents today, on an older PHP version.
- **Typst:** you can run a program on your server and want fast typesetting with its own language.
- **LaTeX:** you write scientific work or need its thousands of packages.

There are more tools, such as [WeasyPrint](https://weasyprint.org) in Python and [Fagus](https://github.com/nforst/fagus), which brings its own compiled program to PHP.

<sub>As of December 2026, for mPDF 8.3, Dompdf 3.1 and Typst 0.15, from their own documentation and issue trackers: mPDF [features](https://mpdf.github.io/about-mpdf/features.html), [CSS](https://mpdf.github.io/css-stylesheets/supported-css.html) and [PDF/X](https://mpdf.github.io/what-else-can-i-do/pdf-x-1a-compliance.html); Dompdf [README](https://github.com/dompdf/dompdf#limitations-known-issues), [3.1 release notes](https://github.com/dompdf/dompdf/releases/tag/v3.1.0) and [letter joining](https://github.com/dompdf/dompdf/issues/2619); Typst [PDF export](https://typst.app/docs/reference/pdf/); LaTeX [tagging project](https://latex3.github.io/tagging-project/). Some rows about Dompdf and mPDF also follow the [Fagus comparison](https://github.com/nforst/fagus#compared-with-other-renderers). Something wrong or out of date? Please [open an issue](https://github.com/redgwan/papyrus/issues).</sub>

## Roadmap

| <img src="docs/images/icons/map.svg" alt="" width="20" height="20"> | Phase | Status |
| :---: | --- | --- |
| <img src="docs/images/icons/file-text.svg" alt="" width="20" height="20"> | Basic documents | Almost done |
| <img src="docs/images/icons/list-checks.svg" alt="" width="20" height="20"> | Tables | Done |
| <img src="docs/images/icons/layout-grid.svg" alt="" width="20" height="20"> | Floats: text beside pictures and boxes | Done |
| <img src="docs/images/icons/layout-grid.svg" alt="" width="20" height="20"> | Positioning (first release) | In progress |
| <img src="docs/images/icons/layout-grid.svg" alt="" width="20" height="20"> | Flexbox and grid | Planned |
| <img src="docs/images/icons/type.svg" alt="" width="20" height="20"> | Hindi and other Indic scripts | Done |
| <img src="docs/images/icons/type.svg" alt="" width="20" height="20"> | Arabic, Hebrew and Urdu | Done |
| <img src="docs/images/icons/type.svg" alt="" width="20" height="20"> | Chinese, Japanese and Korean, with fonts you add | Done |
| <img src="docs/images/icons/file-stack.svg" alt="" width="20" height="20"> | Letterhead, watermarks, merging PDFs | Done |
| <img src="docs/images/icons/scroll-text.svg" alt="" width="20" height="20"> | Table of contents and running headers | Done |
| <img src="docs/images/icons/scroll-text.svg" alt="" width="20" height="20"> | Footnotes | Planned |
| <img src="docs/images/icons/book-open.svg" alt="" width="20" height="20"> | Books: page types, drop caps, bleed and crop marks | In progress |
| <img src="docs/images/icons/palette.svg" alt="" width="20" height="20"> | Rounded corners, gradients, shadows, transforms, opacity and blend modes | Done |
| <img src="docs/images/icons/image.svg" alt="" width="20" height="20"> | SVG images | In progress |
| <img src="docs/images/icons/list-checks.svg" alt="" width="20" height="20"> | Barcodes: QR, Code 128, EAN-13 | Done |
| <img src="docs/images/icons/badge-check.svg" alt="" width="20" height="20"> | PDF/A and e-invoices | Done |
| <img src="docs/images/icons/puzzle.svg" alt="" width="20" height="20"> | [Adapter](docs/migrating-from-mpdf.md) for moving existing projects over | Done |
| <img src="docs/images/icons/type.svg" alt="" width="20" height="20"> | Hyphenation | Planned |
| <img src="docs/images/icons/badge-check.svg" alt="" width="20" height="20"> | Tagged PDFs for screen readers | Planned |
| <img src="docs/images/icons/palette.svg" alt="" width="20" height="20"> | CMYK colours and PDF/X for the press | Planned |
| <img src="docs/images/icons/type.svg" alt="" width="20" height="20"> | Maths and science formulas | Planned |
| <img src="docs/images/icons/file-text.svg" alt="" width="20" height="20"> | Markdown as input | Planned |
| <img src="docs/images/icons/shield-check.svg" alt="" width="20" height="20"> | Signed and password-protected PDFs | Planned |
| <img src="docs/images/icons/list-checks.svg" alt="" width="20" height="20"> | Running totals on long invoices, receipts as long as their content | Planned |
| <img src="docs/images/icons/book-open.svg" alt="" width="20" height="20"> | Imposition: booklets, folded sections, cards and labels | Planned |

## Documentation

- <img src="docs/images/icons/palette.svg" alt="" width="16" height="16"> [Supported CSS](docs/css-support.md) and the [table of all properties](docs/css-table.md)
- <img src="docs/images/icons/puzzle.svg" alt="" width="16" height="16"> [Moving from mPDF](docs/migrating-from-mpdf.md)
- <img src="docs/images/icons/map.svg" alt="" width="16" height="16"> [Plan](docs/plan.md)
- <img src="docs/images/icons/list-checks.svg" alt="" width="16" height="16"> [Tasks and progress](docs/tasks.md)
- <img src="docs/images/icons/code.svg" alt="" width="16" height="16"> [Architecture](docs/architecture.md) and [decisions](docs/adr/README.md)
- <img src="docs/images/icons/shield-check.svg" alt="" width="16" height="16"> [Review process](docs/review/README.md)

## Contributing

<img src="docs/images/icons/languages.svg" alt="" width="18" height="18"> **Do you read one of these languages, or miss yours?** Help us check or add its letters, numbers and book words such as "Chapter" and "Appendix". You don't need to know PHP: [CONTRIBUTING.md](CONTRIBUTING.md) explains how, and there is a [form](https://github.com/redgwan/papyrus/issues/new?template=language.yml) for it.

## License

<img src="docs/images/icons/scale.svg" alt="" width="18" height="18"> [MIT](LICENSE). The bundled Noto fonts are under the [SIL Open Font License](resources/fonts/OFL.txt). Icons are from [Lucide](https://lucide.dev) under the [ISC and MIT licenses](docs/images/icons/LICENSE). Other code and data from open-source projects is listed in the [third-party notices](THIRD_PARTY_NOTICES.md).
