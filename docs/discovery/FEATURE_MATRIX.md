# Feature matrix

State of the code on 2 January 2027, at commit `823fd8f` of the working branch. There is no release yet.

| State | Meaning |
|---|---|
| **Implemented** | Works, and the tests cover it |
| **Partial** | Works with a limit that users will meet; the limit is named |
| **Planned** | Not in this code. "Being built" means that a branch exists |
| **Unsupported** | Not in this code, and not on the task list |
| **To verify** | We could not establish it from the code or by running it |

The reference for CSS is [css-support.md](../css-support.md); this page does not repeat its details. Most input that Papyrus ignores is listed in `PdfResult::warnings()`; exceptions are named below.

## Input and API

| Feature | State | Source | Notes |
|---|---|---|---|
| HTML string or file to PDF | Implemented | `src/Papyrus.php`, `src/Document.php` | HTML is read by PHP 8.4's own HTML5 parser |
| Result as bytes or file, page count, warnings | Implemented | `src/PdfResult.php` | `save()` replaces the file in one step. Nothing sends the PDF to a browser for you, except in the mPDF adapter |
| Errors | Implemented | `src/PapyrusException.php` | One exception class with a message; no codes or subclasses |
| Warnings | Partial | `src/Diagnostics/Warnings.php` | Plain text, without line number, file or code |
| Limits on time, pages, elements and more | Implemented | `src/Limits.php`, `src/Budget.php` | More than 40 settings |
| mPDF adapter | Partial | `src/Compat/Mpdf.php` | The common calls; others throw an exception that names them. See [the guide](../migrating-from-mpdf.md) |
| Command line tool | Unsupported | - | |
| Laravel, Symfony, WordPress packages | Unsupported | - | The library itself can be used in any of them |
| Markdown as input | Planned | - | Task 5.18. Works today through `league/commonmark`, which makes the HTML |
| JavaScript in the document | Unsupported | `src/Html/HtmlLoader.php` | By design. Scripts are left out without a warning |

## Page layout

| Feature | State | Source | Notes |
|---|---|---|---|
| Blocks, margins, borders, sizes | Implemented | `src/Layout/BlockLayout.php` | |
| Page breaks, `orphans`, `widows`, `break-*` | Implemented | `src/Layout/BlockLayout.php`, `src/Layout/BreakToken.php` | Breaks are decided during layout |
| Breaks to a left or right page | Planned | - | Treated as `page` today, without a warning. Being built with named pages |
| Floats and `clear` | Implemented | `src/Layout/FloatContext.php`, `src/Layout/LinesBesideFloats.php` | Also across pages |
| Tables: spans, collapsed borders, repeated headers, rows split over pages | Implemented | `src/Layout/TableLayout.php`, `src/Layout/TableColumns.php` | A table wider than the page is cut off, with a warning |
| `position`, `z-index`, `inline-block` | Planned | - | Being built, meant for 0.1 |
| Flexbox | Planned | - | Phase 3. Laid out as a block today, with a warning |
| Grid | Planned | - | As flexbox |
| Multi-column text (`columns`) | Unsupported | - | Ignored with a warning |
| Lists and counters | Implemented | `src/Html/Counters.php`, `src/Style/CounterFormat.php` | |

## Paged media and books

| Feature | State | Source | Notes |
|---|---|---|---|
| `@page` with `size`, `margin`, `:first`, `:left`, `:right` | Partial | `src/Paged/PageStyles.php`, `src/Css/PageRule.php` | All pages have one size and one content width |
| Headers and footers | Implemented | `src/Paged/MarginBoxes.php`, `src/Document.php` | `header()` and `footer()`, or the sixteen margin boxes |
| Running chapter titles | Implemented | `src/Css/RunningElement.php`, `src/Paged/PageMarks.php` | `string-set`, `position: running()` |
| Page numbers, restarts, several formats | Implemented | `src/PageNumbering.php`, `src/Paged/PageNumbers.php` | |
| Cross-references to page, number or text | Implemented | `src/Html/References.php` | `target-counter()`, `target-text()` |
| Table of contents | Implemented | `src/Html/TableOfContents.php` | `tableOfContents()` or your own HTML. No dot leaders (`leader()`) |
| Numbered headings with words in 32 languages | Implemented | `src/Html/HeadingLabels.php`, `src/BookWord.php` | Only the Bangla words are checked by a reader |
| Footnotes | Planned | - | Being built. Endnotes can be written as an ordinary list with links |
| Drop caps | Planned | - | Being built. A floated `span` works today |
| Named pages (`@page name`) | Planned | - | Being built |
| Bleed, crop marks, imposition | Planned | - | Tasks 5.10 and 5.11 |
| Index, bibliography | Unsupported | - | Not on the task list. HTML made elsewhere can be laid out |

## CSS

| Feature | State | Source | Notes |
|---|---|---|---|
| Cascade, `@layer`, nesting, `!important` | Implemented | `src/Css/Cascade.php`, `src/Css/Parser.php` | |
| Selectors with `:is()`, `:where()`, `:not()`, `:has()`, `:nth-child()` | Implemented | `src/Css/Selector.php`, `src/Css/DomSelector.php` | |
| Variables, `calc()`, `min()`, `max()`, `clamp()` | Partial | `src/Css/Variables.php`, `src/Css/Calc.php` | `min()`, `max()` and `clamp()` cannot mix lengths and percentages |
| Colours with `oklch()`, `lab()`, `hwb()` | Implemented | `src/Css/ColorValues.php` | No `color-mix()` |
| `@media` | Implemented | `src/Css/MediaQuery.php` | `print` and size features |
| `@import`, `@supports`, `@container` | Unsupported | - | The rule is dropped with a warning |
| `::before`, `::after` with generated content | Implemented | `src/Css/Content.php` | No `::first-line`, `::first-letter` or `::marker` |
| Rounded corners, shadows, gradients | Implemented | `src/Paint/Shadows.php`, `src/Paint/Gradients.php` | No conic gradients |
| `opacity`, `transform`, `mix-blend-mode` | Partial | `src/Paint/Layers.php` | On boxes, tables, cells and images; not on inline text, where they are passed over without a warning. 2D only |
| `font-variant`, `font-feature-settings`, `word-spacing`, `text-shadow` | Unsupported | - | Ignored with a warning |

## Text and languages

| Feature | State | Source | Notes |
|---|---|---|---|
| TrueType and OpenType fonts, only the used glyphs written | Implemented | `src/Text/FontRegistry.php`, `src/Pdf/PhpPdfFont.php` | By `font()` or `@font-face`; never the server's own fonts |
| WOFF and WOFF2 | Planned | `src/Pdf/FontGuard.php` | Being built |
| Fonts by link from Google Fonts and cdnfonts.com | Planned | `src/Asset/AssetLoader.php` | Today, download the `.ttf` file |
| Variable fonts | Partial | `src/Pdf/PhpPdfFont.php` | Only the default style is drawn; use a separate file for each weight. Those with CFF2 outlines are refused |
| Latin, Greek, Cyrillic | Implemented | `src/Text/Shaping/Shaper.php` | Fonts included |
| Arabic, Persian, Urdu (also Nastaliq), Hebrew, mixed directions | Implemented | `src/Text/Shaping/ArabicJoining.php`, `src/Text/Bidi/Bidi.php` | Fonts included. Letters do not join across an element's edge |
| Bangla, Hindi, Marathi, Nepali | Implemented | `src/Text/Shaping/IndicShaper.php` | Fonts included. Bangla was checked by a fluent reader, the others were not |
| Gujarati, Gurmukhi, Kannada, Malayalam, Odia, Tamil, Telugu | Implemented | `src/Text/Shaping/IndicScript.php` | You add the font. Not checked by a reader |
| Chinese, Japanese, Korean | Implemented | `src/Text/UnicodeLineBreaker.php`, `src/Pdf/FontCollection.php` | You add the font |
| Thai, Lao, Khmer, Myanmar, Sinhala | Unsupported | `src/Text/LineBreakOpportunities.php` | With your own font, letters are drawn but not joined or placed correctly, and Thai lines do not wrap. **No warning** |
| Emoji | Unsupported | - | No font included; colour fonts are not drawn |
| Hyphenation (`hyphens`) | Planned | - | Task 5.14 |
| Vertical writing | Unsupported | - | |

## Pictures and graphics

| Feature | State | Source | Notes |
|---|---|---|---|
| PNG and JPEG, `object-fit`, EXIF orientation | Implemented | `src/Asset/AssetLoader.php`, `src/Asset/Exif.php`, `src/Paint/ObjectFit.php` | |
| GIF, WebP, AVIF | Unsupported | `src/Asset/AssetLoader.php` | The `alt` text is shown, with a warning |
| SVG | Planned | - | A basic version is built on a branch |
| Background images | Implemented | `src/Paint/BackgroundPainter.php` | Also over the whole page |
| QR, Code 128, EAN-13 as vectors | Implemented | `src/Barcode/Barcodes.php`, `src/Paint/BarcodePainter.php` | The `<barcode>` element |
| Formulas (MathML, LaTeX notation) | Planned | - | Task 5.16 |
| Charts, drawing commands | Unsupported | - | A chart can be given as a PNG |

## The PDF file

| Feature | State | Source | Notes |
|---|---|---|---|
| Title, author, subject, keywords, language, date | Implemented | `src/Pdf/Metadata.php` | |
| Links, anchors, bookmarks | Implemented | `src/Paint/Link.php`, `src/Paint/Bookmark.php` | Headings become bookmarks |
| Same input, same bytes | Implemented | `src/Document.php` | If `created()` sets the date |
| PDF/A-2b, 2u, 3b, 3u | Implemented | `src/PdfA.php`, `src/Pdf/Archive.php` | Checked with veraPDF in CI. Not together with imported PDF pages |
| Attachments | Implemented | `src/Attachment.php` | |
| Factur-X / ZUGFeRD, XRechnung | Implemented | `src/EInvoice/FacturX.php` | You supply the XML |
| Letterhead, adding pages of other PDFs | Implemented | `src/Import/Composer.php`, `src/PdfSource.php` | Bookmarks of the other PDF are not copied |
| Watermarks with text or picture | Implemented | `src/Import/WatermarkSpec.php` | |
| Tagged PDF, PDF/UA, PDF/A level A | Planned | - | Task 5.15 |
| CMYK colours, PDF/X | Planned | - | Task 5.17. CMYK photos stay CMYK |
| Passwords, signatures | Planned | - | Tasks 5.19 and 5.20 |
| Forms that can be filled in | Unsupported | - | `input` and `select` are not shown |

## Safety

| Feature | State | Source | Notes |
|---|---|---|---|
| Files only from the folder you allow, nothing from the network | Implemented | `src/Asset/AssetLoader.php` | |
| Caps on hostile input | Partial | `src/Limits.php`, `src/Html/MarkupGuard.php` | A hardening round and a security review are under way. Until the release, use Papyrus only with HTML you trust |
