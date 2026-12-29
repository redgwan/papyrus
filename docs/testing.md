# Testing

| Kind | Where | What it checks | Run it |
|---|---|---|---|
| Unit | `tests/Unit`, `tests/Integration` | Single classes and the joins between them | `vendor/bin/phpunit --testsuite unit,integration` |
| End-to-end | `tests/EndToEnd` | Whole documents: text, links, bookmarks, page count, sound PDF | `vendor/bin/phpunit --testsuite end-to-end` |
| Visual | `tests/Visual` | What the pages look like | `composer visual` |
| Web-platform-tests | `tests/Wpt` | A sample of the browsers' own tests, against the outcomes listed ([ADR 0020](adr/0020-web-platform-tests.md)) | `vendor/bin/phpunit --testsuite wpt` |
| Benchmark | `tests/Performance` | Time and memory budgets | `composer bench` |
| Shapes | `tests/Performance/measure-shapes.php` | Many shapes of document within 128 MB, see below | `php tests/Performance/measure-shapes.php` |
| Static analysis | `phpstan.neon.dist` | Types and dead or impossible code | `composer analyse` |

`composer test` runs everything except the benchmark. Some end-to-end tests need `poppler-utils`, `qpdf` or `zbar-tools` (the barcode decoder) and are skipped without them.

## Memory and time for many shapes of document

```bash
php tests/Performance/measure-shapes.php               # every shape, about 3 minutes
php tests/Performance/measure-shapes.php table-5000    # chosen shapes
```

The script renders each shape in a fresh PHP process with `memory_limit=128M`. A shape passes when it ends in a `PapyrusException`, or in a PDF that `qpdf` accepts and in whose text every numbered marker stands exactly once. A PHP fatal error or lost content is a bug of the highest priority. It needs `qpdf` and `pdftotext`, checks no times and is not part of CI. Run it after changes to layout, fonts, images or the PDF writer.

Measured on 2026-12-29 with PHP 8.5.14, without `gd`, on a shared container: compare the times with each other only. A time is that of the render; the peak is that of the whole process.

| Shape | What it is | Outcome | Pages | Time | Peak memory |
|---|---|---|---:|---:|---:|
| `paragraph-1mb` | one paragraph of 1 MB | complete PDF | 163 | 3.0 s | 26 MB |
| `paragraph-4mb` | one paragraph of 4 MB | complete PDF | 651 | 11.8 s | 76 MB |
| `word-1mb` | one word of 1 MB, broken anywhere | complete PDF | 168 | 3.4 s | 24 MB |
| `pre-100k-lines` | one pre of 100,000 lines | exception: The document needs more memory than memory_limit allows. | – | 1.0 s | 117 MB |
| `blocks-30k` | 30,000 short blocks | complete PDF | 509 | 3.7 s | 76 MB |
| `blocks-99k` | 99,000 short blocks | exception: The document needs more memory than memory_limit allows. | – | 1.4 s | 116 MB |
| `empty-99k` | 99,000 empty blocks | exception: The document needs more memory than memory_limit allows. | – | 1.6 s | 122 MB |
| `deep-190` | 190 boxes deep, 3,000 paragraphs inside | complete PDF | 137 | 1.4 s | 20 MB |
| `deep-many` | 400 chains of 190 boxes | exception: The document needs more memory than memory_limit allows. | – | 16.2 s | 119 MB |
| `inline-30k` | 30,000 bordered inline boxes in one paragraph | exception: The document needs more memory than memory_limit allows. | – | 1.3 s | 116 MB |
| `inline-nested` | 180 inline boxes inside one another around long text | complete PDF | 16 | 2.6 s | 84 MB |
| `keep-chain` | 10,000 blocks that each ask to stay with the next | complete PDF | 170 | 0.9 s | 38 MB |
| `keep-inside` | 3,000 paragraphs in one box with break-inside: avoid | complete PDF | 135 | 1.4 s | 18 MB |
| `keep-nested` | 150 nested boxes with break-inside: avoid | complete PDF | 30 | 0.2 s | 16 MB |
| `table-1000` | 1,000 rows of 6 cells | complete PDF | 23 | 0.6 s | 32 MB |
| `table-5000` | 5,000 rows of 6 cells | complete PDF | 114 | 3.0 s | 86 MB |
| `table-10000` | 10,000 rows of 6 cells | exception: The document needs more memory than memory_limit allows. | – | 2.7 s | 116 MB |
| `table-20000` | 20,000 rows of 6 cells | exception: The document has more than 100000 elements, counting reopened formatting tags, and attributes and comments as half each. | – | 0.5 s | 6 MB |
| `table-50000` | 50,000 rows of 1 cell | exception: The document has more than 100000 elements, counting reopened formatting tags, and attributes and comments as half each. | – | 0.5 s | 6 MB |
| `table-50000-raised` | 50,000 rows of 6 cells, limits raised | exception: The document needs more memory than memory_limit allows. | – | 1.6 s | 13 MB |
| `table-wide` | 300 rows of 40 columns | complete PDF (warns: A table is wider than the space it has; part of it may be cut off) | 4 | 1.3 s | 60 MB |
| `table-nested` | 1,000 rows, each with a table inside | complete PDF | 77 | 1.4 s | 62 MB |
| `table-nested-deep` | 30 tables inside one another | complete PDF | 7 | 0.1 s | 20 MB |
| `rowspan-pages` | 50 rowspans of 100 rows, each over two pages | complete PDF | 112 | 0.7 s | 34 MB |
| `rowspan-all` | one cell spanning 3,000 rows, its text as long | complete PDF | 67 | 0.6 s | 32 MB |
| `cell-huge` | one cell holding 10,000 paragraphs | complete PDF | 477 | 8.0 s | 68 MB |
| `cell-text` | one cell holding 1 MB of text | complete PDF | 163 | 5.3 s | 28 MB |
| `styles-inline` | 20,000 elements, each with a style of its own | complete PDF | 302 | 4.3 s | 92 MB |
| `css-rules` | 3,000 rules and 3,000 elements that use them | complete PDF | 51 | 0.9 s | 36 MB |
| `css-huge` | 1.1 MB of CSS, near the token limit | exception: Stylesheet is too large: more than 500000 CSS tokens | – | 0.3 s | 16 MB |
| `css-too-big` | 4 MB of CSS | exception: Stylesheet is too large: more than 500000 CSS tokens | – | 0.4 s | 24 MB |
| `css-variables` | 20,000 elements using var() and calc() | complete PDF | 426 | 4.4 s | 110 MB |
| `list-30k` | ordered list of 30,000 items | complete PDF | 509 | 4.5 s | 76 MB |
| `list-nested` | 90 lists inside one another, 2,000 items deepest | complete PDF | 34 | 0.3 s | 24 MB |
| `headings-links` | 15,000 headings, each with a link to another | complete PDF | 625 | 3.5 s | 114 MB |
| `backgrounds` | 10,000 boxes with borders, radius and background | complete PDF (warns: Ignored unsupported CSS property "border-radius") | 233 | 1.3 s | 44 MB |
| `barcodes` | 2,000 QR codes | complete PDF | 286 | 1.3 s | 30 MB |
| `images-2000` | 2,000 different PNG images | complete PDF | 52 | 0.5 s | 84 MB |
| `image-repeated` | one image shown 30,000 times | complete PDF | 1072 | 5.8 s | 92 MB |
| `images-large` | 40 images of 2000x1500 pixels | exception: The document needs more memory than memory_limit allows. | – | 0.5 s | 98 MB |
| `images-alpha` | 30 transparent images of 800x600 pixels | complete PDF (warns: Cannot load "26.png": image is too slow to embed (over Limits::maxTotalDecodedImageCost); make it smaller or enable the gd extension) | 2 | 1.4 s | 61 MB |
| `fonts-40` | 40 font files in use | complete PDF | 13 | 0.1 s | 12 MB |
| `fonts-200` | 200 font files in use | complete PDF | 63 | 0.5 s | 14 MB |
| `bangla-long` | Bangla, 2,000 paragraphs | complete PDF | 134 | 5.4 s | 54 MB |
| `bangla-paragraph` | Bangla, one paragraph of 1 MB | complete PDF | 58 | 3.1 s | 56 MB |
| `bangla-table` | Bangla, 3,000 rows | complete PDF | 72 | 2.9 s | 44 MB |
| `hindi-long` | Hindi, 2,000 paragraphs | complete PDF | 134 | 6.5 s | 58 MB |
| `hindi-paragraph` | Hindi, one paragraph of 1 MB | complete PDF | 55 | 3.8 s | 66 MB |
| `hindi-table` | Hindi, 3,000 rows | complete PDF | 72 | 3.5 s | 46 MB |
| `pages-counted` | 2,000 pages with header, footer and page counts | complete PDF | 2000 | 6.7 s | 60 MB |
| `pages-5001` | 5,001 forced page breaks | exception: The document needs more than 5000 pages (Limits::$maxPages). | – | 1.8 s | 24 MB |
| `pdfa-long` | PDF/A-2b, 300 pages | complete PDF | 137 | 2.2 s | 20 MB |
| `pdfa-table` | PDF/A-2b, table of 5,000 rows | complete PDF | 114 | 3.1 s | 88 MB |
| `import-append` | appends a PDF of 500 pages twice | complete PDF | 1001 | 0.1 s | 16 MB |
| `import-letterhead` | letterhead and watermark on 1,000 pages | complete PDF | 1000 | 0.3 s | 22 MB |
| `import-documents` | appends 30 rendered documents | complete PDF | 301 | 3.8 s | 40 MB |

What the results say about the size of document that fits in 128 MB:

- About 48,000 short paragraphs, 8,000 to 9,000 table rows of 6 short cells, 30,000 styled blocks, or 20,000 headings with anchors. Above that the render ends in an exception that names `memory_limit`.
- The finished PDF is put together in memory, so large different images count several times: 40 photos of 0.9 MB each do not fit.
- Layout runs with the garbage collector off, so it must leave no reference cycles. A cycle between `BlockLayout` and `TableLayout` once kept every page's layout alive; a unit test guards this.

## Web-platform-tests

`tests/Wpt/tests.txt` says what each chosen test gives today. The suite fails when a test that passed
no longer does, or when a test newly ends in an error; every other change is only printed. CI runs it
once, on PHP 8.4. The list and [wpt-results.md](wpt-results.md) may lag behind after a merge, so
after merges the lead runs `php tools/wpt.php --update`, which writes both and prints every change. It
refuses to write when a pass was lost, unless `--allow-lost` says that this is intended.
`php tools/wpt.php --details` says why the others do not pass. They need `pdftoppm`;
`tools/wpt-import.php` says how to renew the copies from a new commit.

## Visual tests

The sample documents of the end-to-end suite and the files in `examples/` and `tests/Visual/documents/` are drawn with `pdftoppm` and compared with the pictures in `tests/Visual/reference/`. They need `pdftoppm` (poppler-utils) and the PHP `gd` extension. Without them the tests are skipped, except when the `CI` environment variable is set: then they fail.

A failed test writes the new page, the reference and a difference picture to `build/visual/`. In the difference picture, red pixels differ strongly and orange ones weakly. CI keeps the folder as an artifact.

### Updating the references

```bash
composer visual:update
```

Only this command writes references. **Look at every changed picture by eye before committing it, and say in the commit message why it changed.** A reference that nobody looked at tests nothing.

### How pages are compared

Each page is drawn at 300 dpi and averaged down to 75 dpi. Two checks must pass:

- **Shapes.** At most 4 pixels of a page may differ by more than 64 (of 255) in any of red, green or blue.
- **Colours.** A colour that fills areas on one page (inside letters, lines, backgrounds) must also do so on the other, within 2 levels. This catches faint changes that the first check lets through.

The limits come from measurements on the sample documents, made with poppler 24.02:

- Drawing with `-aa no`, `-aaVector no` or `-thinlinemode shape` passes on every page. Without text anti-aliasing a page had up to 4 pixels over the limit, so there is no room to make the check stricter.
- Moving a line of text by 1, 0.75 or 0.5 CSS px fails. A move of 0.25 px passes.
- A Bangla conjunct that does not join, a missing or wrong letter in most cases, a text colour 8 levels off, a missing 1 px border and a missing background image all fail.

### What they miss

- A move of less than about half a CSS pixel.
- A swap between very similar small glyphs: `l` for `i` in 10 pt text passes. Swaps such as `.` for `,` fail only by a pixel. The end-to-end tests check the extracted text.
- One of several identical faint lines or backgrounds going missing, when others of the same colour remain.
- A colour change of 2 levels or less, or a faint change to very small or thin shapes that never fill an area.
- Anything that does not show on the page, such as links, bookmarks and metadata.

`pdftocairo` draws glyphs differently enough to fail these limits, and `-freetype no` cannot draw the embedded fonts at all. The tests are made for `pdftoppm`. If a new poppler or FreeType release makes them fail without any change in Papyrus, check the difference pictures before updating the references.
