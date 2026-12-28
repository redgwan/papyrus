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
| `Asset` | The only code that reads files or `data:` URLs for a document | `Paint\Image`, `Diagnostics` |
| `Layout` | Box tree, fragments, page breaking | `Style`, `Text`, `Paint\Image` |
| `Paint` | Commands and the painter that produces them | `Layout`, `Style`, `Text` |
| `Paged` | `@page`, margin boxes, the page loop | `Layout`, `Paint`, `Css` |
| `Pdf` | Backend over the PDF engine, font checks | `Paint`, `Text` |

## Page breaking

Layout runs one page at a time. A parent passes `Constraints`: the width, the height left on the page, and whether anything precedes the child. The child returns a `Fragment` holding what fitted, in one of three states:

- **Complete:** `breakToken` is null.
- **Split:** `breakToken` says where to resume. Passing it back continues on the next page. A split fragment fills the height it was offered.
- **Did not fit:** `moveToNextPage` is true. The parent discards the fragment and breaks before the box.

Rules every layout mode must keep:

1. **Progress.** When `atPageTop` is true, a box must place something, even if it overflows. `moveToNextPage` is then forbidden. This is what prevents endless loops.
2. **Boxes are read-only.** All state lives in fragments and tokens, so a box can be laid out again for measuring or a second pass.
3. **Lines do not depend on pages.** `InlineLayout::lines()` is a function of the block and its width; tokens store a line index.
4. **Backgrounds and borders are sliced** at a break: top edges appear on the first fragment only, bottom edges on the last.

## Errors

Ignored or unsupported input adds a message to `Diagnostics\Warnings` and rendering continues. Only a document that cannot be produced, or that exceeds `Limits`, throws `PapyrusException`.
