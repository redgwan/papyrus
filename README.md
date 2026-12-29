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

<img src="docs/images/icons/rocket.svg" alt="" width="16" height="16"> [Quick start](#quick-start) · <img src="docs/images/icons/layout-grid.svg" alt="" width="16" height="16"> [At a glance](#at-a-glance) · <img src="docs/images/icons/palette.svg" alt="" width="16" height="16"> [CSS support](#css-support) · <img src="docs/images/icons/map.svg" alt="" width="16" height="16"> [Roadmap](#roadmap) · <img src="docs/images/icons/book-open.svg" alt="" width="16" height="16"> [Documentation](#documentation) · <img src="docs/images/icons/scale.svg" alt="" width="16" height="16"> [License](#license)

<br>

<img src="docs/images/divider.svg" alt="" width="480" height="24">

</div>

## About

<img src="docs/images/icons/feather.svg" alt="" width="18" height="18"> Papyrus turns HTML and CSS into PDF files, entirely inside PHP.

- **Runs almost anywhere:** plain PHP with three common extensions, installed with Composer.
- **Modern CSS:** variables, nesting, layers, `calc()` and `:has()`, with flexbox and grid on the roadmap.
- **Built for print:** page breaks are part of the layout, along with page rules, headers, footers and page numbers.
- **Predictable:** it never uses the server's own fonts, and with a fixed date the same input gives the same file.
- **Safe with untrusted HTML:** limited file access, no network requests, and caps on pages, elements and image size.
- **Honest:** it warns you about CSS it can't handle instead of dropping it silently.
- **Free to use:** MIT licensed, for private and commercial projects.

> **In development.** There is no release yet, and the API may change.

## At a glance

| <img src="docs/images/icons/layout-grid.svg" alt="" width="20" height="20"> | Feature | What works today |
| :---: | --- | --- |
| <img src="docs/images/icons/file-text.svg" alt="" width="20" height="20"> | Pages | Page sizes, margins, `@page` rules, page breaks |
| <img src="docs/images/icons/scroll-text.svg" alt="" width="20" height="20"> | Headers and footers | HTML on every page, with `{page}` and `{pages}` |
| <img src="docs/images/icons/list-checks.svg" alt="" width="20" height="20"> | Tables | Spans, collapsed borders, headers repeated on every page, rows split across pages |
| <img src="docs/images/icons/palette.svg" alt="" width="20" height="20"> | Modern CSS | Variables, `calc()`, nesting, `@layer`, `:is()`, `:has()`, `oklch()` |
| <img src="docs/images/icons/languages.svg" alt="" width="20" height="20"> | Scripts | Latin, Greek, Cyrillic, Arabic, Hebrew, Urdu, Persian, Bangla, Hindi, Marathi, Nepali, Gujarati, Gurmukhi, Kannada, Malayalam, Odia, Tamil and Telugu |
| <img src="docs/images/icons/type.svg" alt="" width="20" height="20"> | Fonts | Noto Sans, Serif and Mono included; add your own with `font()` or `@font-face` |
| <img src="docs/images/icons/image.svg" alt="" width="20" height="20"> | Images | PNG and JPEG, also as backgrounds that fill the page |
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

## Samples

| <img src="docs/images/icons/file-text.svg" alt="" width="20" height="20"> | Document | Source |
| :---: | --- | --- |
| <img src="docs/images/icons/badge-check.svg" alt="" width="20" height="20"> | [Bangla certificate](examples/bangla-certificate.pdf) with a full-page background | [HTML](examples/bangla-certificate.html) |
| <img src="docs/images/icons/scroll-text.svg" alt="" width="20" height="20"> | [Bangla notice](examples/bangla-notice.pdf) on letterhead, two pages | [HTML](examples/bangla-notice.html) |
| <img src="docs/images/icons/languages.svg" alt="" width="20" height="20"> | [Hindi notice](examples/hindi-notice.pdf) with numerals and a verse | [HTML](examples/hindi-notice.html) |
| <img src="docs/images/icons/badge-check.svg" alt="" width="20" height="20"> | E-invoice with embedded XML | [HTML, XML and script](examples/e-invoice) |
| <img src="docs/images/icons/file-text.svg" alt="" width="20" height="20"> | [Invoice](examples/invoice.pdf), two pages with a repeated table header | [HTML](examples/invoice.html) |
| <img src="docs/images/icons/file-stack.svg" alt="" width="20" height="20"> | [Report](examples/report.pdf) with a title page, a long table and a figure | [HTML](examples/report.html) |

`php examples/render.php` makes them again, except for the e-invoice.

## CSS support

<img src="docs/images/icons/palette.svg" alt="" width="18" height="18"> Papyrus targets a documented set of print CSS, not everything a browser supports. It reports the CSS it ignores as warnings. See the [list of supported CSS](docs/css-support.md), each entry backed by a test.

## Roadmap

| <img src="docs/images/icons/map.svg" alt="" width="20" height="20"> | Phase | Status |
| :---: | --- | --- |
| <img src="docs/images/icons/file-text.svg" alt="" width="20" height="20"> | Basic documents | Almost done |
| <img src="docs/images/icons/list-checks.svg" alt="" width="20" height="20"> | Tables | Done |
| <img src="docs/images/icons/layout-grid.svg" alt="" width="20" height="20"> | Floats and positioning (first release) | Next |
| <img src="docs/images/icons/layout-grid.svg" alt="" width="20" height="20"> | Flexbox and grid | Planned |
| <img src="docs/images/icons/type.svg" alt="" width="20" height="20"> | Hindi and other Indic scripts | Done |
| <img src="docs/images/icons/type.svg" alt="" width="20" height="20"> | Arabic, Hebrew and Urdu | Done |
| <img src="docs/images/icons/type.svg" alt="" width="20" height="20"> | Chinese, Japanese and Korean, with fonts you add | Done |
| <img src="docs/images/icons/file-stack.svg" alt="" width="20" height="20"> | Letterhead, watermarks, merging PDFs | Done |
| <img src="docs/images/icons/scroll-text.svg" alt="" width="20" height="20"> | Table of contents and running headers | Done |
| <img src="docs/images/icons/scroll-text.svg" alt="" width="20" height="20"> | Footnotes | Planned |
| <img src="docs/images/icons/palette.svg" alt="" width="20" height="20"> | Rounded corners, gradients, shadows, transforms, opacity and blend modes | Done |
| <img src="docs/images/icons/list-checks.svg" alt="" width="20" height="20"> | Barcodes: QR, Code 128, EAN-13 | Done |
| <img src="docs/images/icons/badge-check.svg" alt="" width="20" height="20"> | PDF/A and e-invoices | Done |
| <img src="docs/images/icons/puzzle.svg" alt="" width="20" height="20"> | [Adapter](docs/migrating-from-mpdf.md) for moving existing projects over | Done |

## Documentation

- <img src="docs/images/icons/map.svg" alt="" width="16" height="16"> [Plan](docs/plan.md)
- <img src="docs/images/icons/list-checks.svg" alt="" width="16" height="16"> [Tasks and progress](docs/tasks.md)
- <img src="docs/images/icons/code.svg" alt="" width="16" height="16"> [Architecture](docs/architecture.md) and [decisions](docs/adr/README.md)
- <img src="docs/images/icons/shield-check.svg" alt="" width="16" height="16"> [Review process](docs/review/README.md)

## License

<img src="docs/images/icons/scale.svg" alt="" width="18" height="18"> [MIT](LICENSE). The bundled Noto fonts are under the [SIL Open Font License](resources/fonts/OFL.txt). Icons are from [Lucide](https://lucide.dev) under the [ISC and MIT licenses](docs/images/icons/LICENSE). Other code and data from open-source projects is listed in the [third-party notices](THIRD_PARTY_NOTICES.md).
