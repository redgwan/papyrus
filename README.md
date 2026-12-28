<p align="center">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset="docs/images/logo-dark.svg">
    <img src="docs/images/logo.svg" alt="Papyrus logo: a stack of document pages" height="140">
  </picture>
</p>

<h1 align="center">Papyrus</h1>

<p align="center">HTML and CSS to PDF in pure PHP. MIT licensed.</p>

> **In development.** There is no release yet, and the API may change.

Papyrus is being built as an MIT-licensed alternative to mPDF. It is written for shared hosting: no browser, no server process and no binaries, only Composer.

## Requirements

- PHP 8.4 or later
- The `dom`, `mbstring` and `zlib` extensions; `gd` is optional

## Usage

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

`Papyrus::file()` reads an HTML file instead. The page setters, `css()`, `header()` and `font()` are on the returned `Document`; fonts also come from `@font-face` rules that point at TrueType or OpenType files, while WOFF and WOFF2 are not supported yet.

## CSS support

Papyrus targets a documented set of print CSS, not everything a browser supports. It reports the CSS it ignores as warnings.

## Documentation

- [Plan](docs/plan.md)
- [Tasks and progress](docs/tasks.md)
- [Architecture](docs/architecture.md)

## License

[MIT](LICENSE). Bundled Noto fonts are under the [SIL Open Font License](resources/fonts/OFL.txt). The PDF engine is a changed copy of php-pdf, also MIT; see [the notices](THIRD_PARTY_NOTICES.md).
