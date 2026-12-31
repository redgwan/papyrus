# Architecture

```
HTML -> DOM -> cascade -> box tree -> layout (per page) -> commands (per page) -> PDF backend
```

All sizes are CSS pixels (1px = 0.75pt), with y growing downwards. Only `src/Pdf` knows about points or the PDF engine in `src/Pdf/Engine`, our copy of php-pdf's PDF layer.

| Namespace | Owns | May use |
|---|---|---|
| `Css` | Tokens, rules, cascade | `Style`, `Diagnostics` |
| `Style` | Computed values (`ComputedStyle`, `Length`, `Color`) | - |
| `Text` | `Font`, `FontProvider` interfaces and font selection | `Diagnostics` |
| `Asset` | The only code that reads files or `data:` URLs for a document | `Paint\Image`, `Paint\ImageSource`, `Diagnostics` |
| `Layout` | Box tree, fragments, page breaking | `Style`, `Text`, `Paint\Image` |
| `Paint` | Commands and the painter that produces them | `Layout`, `Style`, `Text` |
| `Paged` | `@page`, margin boxes, the page loop | `Layout`, `Paint`, `Css` |
| `Import` | Reading existing PDFs and placing their pages ([ADR 0015](adr/0015-pdf-import.md)) | `Pdf`, `Asset`, `Text`, `Paint` |
| `Pdf` | Backend over the PDF engine, font checks | `Paint`, `Text` |

## Page breaking

Layout runs one page at a time. A parent passes `Constraints`: the width, the height left on the page, and whether anything precedes the child. The child returns a `Fragment` holding what fitted, in one of three states:

- **Complete:** `breakToken` is null.
- **Split:** `breakToken` says where to resume. Passing it back continues on the next page. A split fragment fills the height it was offered, except a table, which ends under its last row. Tables use their own `TableBreakToken`, see [0012](adr/0012-table-layout.md).
- **Did not fit:** `moveToNextPage` is true. The parent discards the fragment and breaks before the box.

Rules every layout mode must keep:

1. **Progress.** When `atPageTop` is true, a box must place something, even if it overflows. `moveToNextPage` is then forbidden. This is what prevents endless loops.
2. **Boxes are read-only.** All state lives in fragments and tokens, so a box can be laid out again for measuring or a second pass.
3. **Lines do not depend on pages, except beside floats.** `InlineLayout::lines()` is a function of the block and its width; tokens store a line index. Beside floats `LinesBesideFloats` breaks one line at a time, each for the room at its height, and the token stores a position in the text.
4. **Backgrounds and borders are sliced** at a break: top edges appear on the first fragment only, bottom edges on the last.

### Floats

[0019](adr/0019-floats.md) has the reasons. A `BoxKind::Float` in inline content holds the floating box. `BoxNotes::$floats` marks every box with one inside; without that mark, layout takes the same path as before.

- **Context.** A box that contains its floats makes a `FloatContext` for this page: a `FloatArea` with the places taken, and the list of floats that go on. `Constraints::$floats` tells boxes inside where they are in it. It is never kept for another page.
- **Fragments.** Floats that have a place are in `Fragment::$floats` of the block whose text holds them, relative to its corner. Those left from the page before are in `$floats` of the context's own box, inside holder boxes that carry the effects of the ancestors they left. A walk over `children` and `floats` of every fragment meets each float of a page once.
- **Tokens.** `BreakToken::$resume` holds a position in the text, the floats that go on, or the width a box had beside a float. If a float from the page before leaves no room, a box returns `moveToNextPage` though it had begun, and its parents hand its token back unchanged.
- **Dropped fragments.** Taking a fragment back always ends the page for its context, so only the list of open floats is cut back, never the area. Whoever lays out a box on trial must do it in a context of its own.

### Footnotes

[0025](adr/0025-footnotes.md) has the reasons. `BoxBuilder` leaves an inline box for the call in the text; its `BoxNotes::$footnote` holds the note, a block that is in no other tree. Layout of the text knows nothing about notes.

- **Page loop.** With footnotes, `FootnotePages` makes each page. It lays out the text, finds the calls with `FootnoteCalls`, and lays out again with less height until the notes fit: at most eight times, and up to three more for a page that has to begin with a call it has no room for. Only the page that is accepted changes its state.
- **Finding calls.** `FootnoteCalls` walks the finished fragments. Whoever adds a list of fragments beside `children` and `floats` must add it there, or notes are lost; `FootnoteFuzzTest` finds that.
- **Page height.** `layoutRoot()` gets the height of the page apart from the room for the text, because tables compare rows and headers with the page.
- **Numbers per page.** `FootnoteNumbers` corrects them after each layout pass, in the same loop as `target-counter()`.

## Visual effects

The display list has pairs of commands that nest: `BeginClip`, `BeginTransform` and `BeginGroup` with their ends ([0022](adr/0022-scopes-in-the-display-list.md)). Commands inside keep the coordinates the box has without the effect, so layout never sees a transform.

- **Layers.** A box with `opacity`, `transform` or `mix-blend-mode` is painted on its own with all it contains, after the rest of the layer around it (`Paint\Painter`, `Paint\Layers`).
- **Split boxes.** Each part is a box of its own: corners and shadows are missing at cut edges, and a transform or group applies to each part.
- **Tables.** Collapsed borders ignore `border-radius`, and their cells take no layers or shadows.
- **Shadows** are vectors. A blur is a stack of nested shapes, so that it needs no extension.

## Background images

`Paint\BackgroundPainter` loads images through `ImageSource` (implemented by `AssetLoader`, so its limits apply) while painting. One `TileImage` command holds a whole grid and its clip rectangle, and the PDF stores each image once. A relative URL starts from the folder of the stylesheet that names it: the parser notes that folder on the URL token, so it survives `var()`.

Choices specific to paged media:

- **Root and body** backgrounds cover every page, margins included, and are positioned and sized against the whole page, so `body { background: url(x.jpg) center / cover no-repeat }` fills each page. `background-origin` and `background-clip` do not apply there. `@page` backgrounds do the same, underneath. The backgrounds of a header's or footer's own `html` and `body` elements are never painted, so that a letterhead set with `Document::css()` is not repeated inside them; elements within paint theirs as usual.
- **A block split across pages** treats the part on each page as its own box: the image is positioned and sized against that part, without the cut border and padding. The whole height is not known while pages are laid out one at a time.
- **An inline box split across lines** takes size and position from its first part; later parts carry the tiling on.
- **Too many tiles** (`Limits::$maxBackgroundTiles`, `$maxTotalBackgroundTiles`): the image is stretched along the repeating sides, with a warning.

`linear-gradient()`, `radial-gradient()` and their repeating forms are drawn as PDF shadings (`FillGradient`), with a soft mask when the alpha changes. A gradient has no size of its own, so its tile is the positioning area unless `background-size` says otherwise. Radial ellipses are circles under a stretched matrix, and a repeating gradient is written out, up to `Limits::$maxGradientStops`. Colours of different alpha are graded premultiplied by adding stops. Equal gradients of equal size share their PDF objects.

Conic gradients, `image-set()`, `background-attachment` other than `scroll`, and `space` and `round` are not supported; each warns.

## Errors

Ignored or unsupported input adds a message to `Diagnostics\Warnings` and rendering continues. Only a document that cannot be produced, or that exceeds `Limits`, throws `PapyrusException`.

### Time and memory

Hostile HTML must end in a finished render or a `PapyrusException`, never in a fatal error.

- `Limits::$maxSeconds` is the time for one render, 120 by default: room for thousands of pages on a slow host. Change it with `Document::limits(new Limits(maxSeconds: 30))`; 0 means no limit. PHP's `max_execution_time` still applies and cannot be caught, so keep it above `maxSeconds`.
- Long loops call `Budget::check()`, which tests the clock and also throws when less than a tenth of `memory_limit` (at least 8 MB) is left. A new loop over document content needs the call too.
- A single native call, such as parsing the HTML or running one selector, cannot be interrupted.
- Text longer than 4 KB with no place to cut it into items is measured and drawn in chunks, split between grapheme clusters.
