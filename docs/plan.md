# Papyrus: MIT-licensed, pure-PHP mPDF alternative

## Context

mPDF is GPL-2.0-only, has no flexbox or grid, and its own site calls it "quite dated" and says better CSS support will "most likely not be implemented". Papyrus replaces it under MIT, runs on cPanel with only Composer, and supports modern CSS. The repo (`redgwan/papyrus`) holds only an MIT `LICENSE` and `README.md`, so this is a new build. The Packagist name `redgwan/papyrus` is free.

### Decisions

| Topic | Decision |
|---|---|
| Engine | Pure PHP. No Chromium, no server, no binaries, no FFI |
| Hosting | Shared hosting (cPanel) |
| PHP | 8.4+, for its built-in HTML5 parser and selector matching |
| Foundation | Test `dskripchenko/php-pdf` (MIT), build on it if it passes |
| API | New API plus a separate mPDF adapter |
| v1 features | Merge, import, watermark; PDF/A and e-invoices; TOC, footnotes, barcodes |
| Scripts | Latin, Greek, Cyrillic, Arabic, Hebrew, Urdu, Bangla, Hindi and other Indic, CJK |

### What this gives up

**It will not reach 100% CSS.** That needs a browser engine. The promise is a published print subset, with a public pass rate and a warning whenever CSS is ignored.

| In v1 | Not planned |
|---|---|
| Block, inline, floats, positioning, tables (including `border-collapse`) | JavaScript |
| Flex; grid with areas, line placement, `minmax()`, auto-fill | Subgrid, masonry |
| Cascade, `var()`, `calc()`, `@layer`, nesting, `@media print` | Animation, transitions, `:hover` |
| `:is()`, `:where()`, `:not()`, `:nth-child()`, `:has()` if PHP's parser supports it | Container queries |
| Colours including `oklch()`, gradients, radius, opacity, 2D transforms, blend modes | `filter`, `backdrop-filter`, 3D transforms |
| `@font-face`, `@page`, margin boxes, counters, break rules, orphans and widows | Vertical writing |
| Running headers, `target-counter()`, `float: footnote` | |
| Printed books: binding margins, bleed and crop marks, imposition for booklets and folded sections | |
| Hyphenation; tagged PDFs for screen readers (PDF/UA, PDF/A level A) | |
| Maths (MathML Core); CMYK with ICC profiles, PDF/X-4 | |
| Basic SVG; blurred shadows when GD is present | Full SVG, SVG filters |

The paged-media row is where Papyrus can beat a browser: Chromium 159 reported no support for CSS footnotes or running headers, and printed nothing for `target-counter()` when tested.

## Foundation: php-pdf

Its README claims fonts with subsetting, PDF/A validated in CI, footnotes, barcodes, PDF import, Arabic and "basic Indic" shaping, and a partial flex and grid. **None of this has been tested by us.** It has about 30k installs, 18 stars and one named author. It lacks `grid-template-areas` and explicit row placement, and approximates text beside floats.

If it passes, use its PDF layer (fonts, output, PDF/A, import, barcodes) and **write our own CSS and layout engine**. Keep it behind an interface and pin its version, so it can be forked or replaced.

## What we take from existing projects

Based on their public docs; their claims are not verified by us.

| Project | Licence | Borrow | Avoid |
|---|---|---|---|
| php-pdf | MIT | The PDF layer itself, if it passes; veraPDF and reference images as CI gates | Its approximate floats and partial grid |
| pagedom | MIT or Apache-2.0 | Page breaking *during* layout; a display list per page; limits on nodes, pages and nesting; repeat-run determinism check | New and barely adopted, so ideas only |
| fulgur | MIT or Apache-2.0 | Two-pass layout for TOC page numbers, in one shared code path | Splitting pages after layout; nested tables that can't break; system fonts, which make output differ by machine |
| WeasyPrint | Confirm in Phase 0 | Separate stages; drawing contains no layout logic | Treating speed as secondary |
| Taffy | MIT | Separate algorithm per display mode; reference for flex and grid | It has no pagination, so its algorithms can't be ported unchanged |
| tinypdf | MIT | Bundled or supplied fonts only; report missing glyphs; keep text extractable via `ToUnicode` and `ActualText` | Needs a compiled helper, so it can't run on cPanel |
| mPDF | GPL-2.0 | Feature list and familiar method names, from public docs only | Any code, fonts or tests |

Papyrus combines what I did not find together in any one of them: **pure PHP, MIT, page breaking built into flex and grid, and Indic shaping checked against HarfBuzz.**

## Architecture

```
HTML -> DOM -> cascade -> box tree -> layout + page breaking -> display list -> PDF backend
```

| Path | Purpose |
|---|---|
| `src/Papyrus.php`, `src/Document.php`, `src/PdfResult.php` | Public API |
| `src/Css/` | Tokenizer, parser, cascade, `var()`/`calc()`, values |
| `src/Layout/` | Block, inline, float, flex, grid, table, positioned |
| `src/Paged/` | `@page`, margin boxes, page breaks, footnotes, counters |
| `src/Text/` | Bidi, line breaking, shaping, font fallback |
| `src/Paint/` | Display list, borders, gradients, images, SVG |
| `src/Pdf/PdfBackend.php`, `PhpPdfBackend.php` | Interface to the PDF layer |
| `src/Invoice/`, `src/Barcode/`, `src/Toc/` | Feature modules |
| `src/Compat/Mpdf.php` | mPDF adapter |
| `src/Diagnostics/` | Ignored CSS, missing glyphs |
| `tests/`, `docs/`, `.github/workflows/ci.yml` | Tests, docs, CI |

Design rules that are expensive to add later:
- **Page breaking is part of layout from day one.** Every layout mode can stop at the page end and resume on the next. Retrofitting this is a known weak spot: the README of one dompdf fork says its flex containers cannot break across pages.
- **Layout produces a display list, not PDF calls.** This makes it testable without reading PDFs.
- **Same input, same PDF:** never search system fonts; dates and file IDs can be fixed.
- **Low memory:** finished pages are written out and released; parsed fonts are cached on disk.
- **Required extensions:** `dom`, `mbstring`, `zlib` only. `gd` is optional; `intl` is never required.

### API sketch

```php
$pdf = Papyrus::html($html, baseDir: __DIR__.'/templates')
    ->page('A4', margin: '20mm')
    ->footer('Page {page} of {pages}')
    ->tableOfContents(depth: 2)
    ->letterhead('letterhead.pdf')
    ->watermark('DRAFT')
    ->eInvoice($xml, Profile::EN16931)
    ->render();
$pdf->save('invoice.pdf');
$pdf->warnings();   // CSS that was ignored
```

## Rules

- **Licence:** ideas may come from any project's public docs. Code may be ported only from permissively licensed projects, with their notices kept in `THIRD_PARTY_NOTICES.md`. Never copy from mPDF (GPL), dompdf and its font/SVG libraries (LGPL), TCPDF/tc-lib (LGPL) or ivopdf (AGPL). Confirm the licence of anything ported and keep its notice.
- **File access:** local files only inside `baseDir`, using resolved paths; reject `..`, symlink escapes and wrappers such as `phar://`.
- **Remote files:** off by default. When enabled, use an allowlist and block private addresses, including after redirects.
- **Limits:** caps on nesting, pages, image size and time, so hostile HTML fails cleanly.

## Phases

Each phase ends with working, tested code.

**0. Prove the foundation (throwaway code).**
1. php-pdf: PDF/A-3b passes veraPDF; import works on varied PDFs; subsetting works on a large CJK font.
2. Its Bangla, Hindi, Arabic and Urdu shaping matches HarfBuzz glyph for glyph on a word list.
3. PHP 8.4's selector matching handles `:is`, `:where`, `:has` and `:nth-child`.
4. A 50-page table document on a real cPanel account: record time and memory, then set targets. Starting goal: under 128 MB and 30 seconds.
5. Read its source for quality, for copied GPL/LGPL code, and to confirm its PDF layer can be used without its layout code (its docs don't say).

*Decision:* pass means use it. Weak shaping only means write our own shaper. PDF layer or licence failure means write our own backend, which roughly doubles the work, so stop and check with the user.

**1. Basic documents.** CSS parser and cascade, block and inline layout, page breaks, `@page`, headers, footers, page numbers, images, links, bookmarks. Latin, Greek, Cyrillic.

**2. Tables, floats, positioning.** Repeated headers, rows split across pages, `border-collapse`. *First useful release (0.1): invoices and reports.*

**3. Flex and grid**, both breaking across pages.

**4. World scripts.** Arabic, Hebrew, Urdu, then CJK, then Bangla, Hindi and other Indic. Hardest phase after layout.

**5. Document features.** TOC, footnotes, running headers, barcodes, merge, letterhead, watermark.

**6. PDF/A and e-invoices.** PDF/A-3b, Factur-X / ZUGFeRD. The caller supplies the XML; Papyrus embeds it and rejects CSS that would break conformance.

**7. mPDF adapter.** `WriteHTML`, `AddPage`, `SetHeader`, `SetFooter`, `SetTitle`, `SetWatermarkText`, `Output` and common options. Anything else throws a clear exception. Page breaks will differ from mPDF; the migration guide says so.

**8. Release 1.0.** Remaining visual effects, docs, published CSS table, Packagist. Thai, Lao, Khmer, Burmese and Sinhala must work by then; the first release candidate may come without them.

**Not in v1:** form filling. A Laravel package follows after 1.0, in a repository of its own.

## Main risks

| Risk | Response |
|---|---|
| Scope: this is a small browser layout engine | Useful release after Phase 2; grid and scripts come later |
| php-pdf has one maintainer | Interface, pinned version, MIT allows a fork |
| Indic shaping is wrong in subtle ways | HarfBuzz comparison plus a fluent reader |
| PHP too slow for long documents | Speed and memory limits enforced in CI from Phase 1 |
| Users expect "100% CSS" | Published table, `warnings()`, no such claim in marketing |

## Verification

- **Unit:** `composer test` for parser, cascade, line breaking and each layout mode, checked against the display list.
- **CSS conformance:** a chosen set of web-platform-tests (BSD-3-Clause). Many compare a page with an equivalent reference page or state expected sizes, so Papyrus can check itself **without a browser**. The pass rate is published.
- **Visual:** render sample documents, convert pages to images, compare with approved references.
- **Text:** `pdftotext` output matches the source, including Bangla and Arabic.
- **Shaping:** compare with HarfBuzz (`hb-shape`, CI only).
- **PDF/A:** veraPDF in CI.
- **Security:** tests for path traversal, private-address fetches and resource limits.
- **End to end:** a sample invoice and a 50-page report on a real cPanel account.
