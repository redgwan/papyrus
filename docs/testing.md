# Testing

| Kind | Where | What it checks | Run it |
|---|---|---|---|
| Unit | `tests/Unit`, `tests/Integration` | Single classes and the joins between them | `vendor/bin/phpunit --testsuite unit,integration` |
| End-to-end | `tests/EndToEnd` | Whole documents: text, links, bookmarks, page count, sound PDF | `vendor/bin/phpunit --testsuite end-to-end` |
| Visual | `tests/Visual` | What the pages look like | `composer visual` |
| Web-platform-tests | `tests/Wpt` | A sample of the browsers' own tests, against the outcomes listed ([ADR 0020](adr/0020-web-platform-tests.md)) | `vendor/bin/phpunit --testsuite wpt` |
| Benchmark | `tests/Performance` | Time and memory budgets | `composer bench` |
| Static analysis | `phpstan.neon.dist` | Types and dead or impossible code | `composer analyse` |

`composer test` runs everything except the benchmark. Some end-to-end tests need `poppler-utils`, `qpdf` or `zbar-tools` (the barcode decoder) and are skipped without them.

## Web-platform-tests

`tests/Wpt/tests.txt` says what each chosen test gives today. The suite fails on any difference. After
a change that is meant to alter outcomes, run `php tools/wpt.php --update`, which also writes
[wpt-results.md](wpt-results.md), and check that no test stopped passing. `php tools/wpt.php --details`
says why the others do not pass. They need `pdftoppm`; `tools/wpt-import.php` says how to renew the
copies from a new commit.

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
