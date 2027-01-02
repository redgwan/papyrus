# 0012 Table layout and tables across pages

- Status: Proposed, built
- Date: 2026-12-28
- Review: first external review, 3 January 2027. The project owner decided on 28 December 2026 not to wait for it, so work has started and may change with the findings

## Context

Invoices and reports are the reason for release 0.1, and both need tables. Today a table prints as plain blocks. Three things make tables different from everything built so far:

1. **Column widths depend on every row.** The first page cannot be drawn before all cells are measured.
2. **A row's cells run side by side**, and each may stop at a different place at the end of a page. A `BreakToken` holds one child and one inner token, so it cannot say that.
3. **Headers and footers repeat**, so the space for rows is only known once both are laid out.

Limits: 128 MB, and the speed of slow shared hosting. The rules in [architecture.md](../architecture.md#page-breaking) stay: progress on every page, read-only boxes, one page at a time.

Sources: CSS 2.2 chapter 17 and the CSS Tables 3 draft, sections on missing elements, column widths and fragmentation.

## Decision

**Boxes.** `BoxBuilder` creates table, row group, row and cell boxes and adds the anonymous ones the specification requires. The caption stays outside the grid. A `TableGrid`, built once per table box, maps cells to columns and rows, spans included. Spans are capped, as HTML caps them: 1,000 columns and 65,534 rows.

**Column widths** are computed once per table and available width, then kept for all pages:

- `table-layout: fixed` uses the first row and `<col>` only, and measures nothing.
- `auto` measures the narrowest and widest content of each cell and shares out the width as the draft describes. Measuring adds up the pieces that the line builder makes from a cell's text, without building lines, and folds each cell into its column at once. Only cells that span columns are kept until the end.

Three rules go beyond the draft. A percentage makes an automatic table wide enough for it, as browsers do. If the table is still too wide for the page, the cells are measured again with words broken where `overflow-wrap` allows it, and columns shrink only as far as needed. If even that does not fit, there is a warning.

**Rows across pages** follow the draft:

- A row stays whole when its height is at most half of both the page's height and width, and no cell in it spans into a later row. It moves to the next page if it does not fit.
- Any other row may be split. Each cell stops and resumes on its own.
- `break-inside: avoid` on a row or row group moves it to the next page if it does not fit, even if it is higher than a page; there it is split. This follows blocks and Chromium. It does not move if only rows tied to it stand above it on the page, or if it contains a forced break.
- Header and footer groups repeat when each is at most a quarter of the page height and has `break-inside: avoid`. Our default stylesheet sets that, so they repeat unless the document says otherwise. The repeated footer sits directly under the last row on the page.
- On a page where header, footer and edges would take more than half of the space, or leave too little for the next row to begin, neither repeats. The draft compares with the page only, but a nested table may have much less than a page, and would then never get past its header.
- Specified heights are minimums for a row. A table's own `height` counts only when the whole table is on one page.

**Contract change.** `BreakToken` stays as it is. A `TableBreakToken` extends it with the row to resume at, and one entry per cell that is still open, rowspans included: its own token, or that it is done. Only `TableLayout` reads it. Block layout passes it through unchanged.

**Row heights.** Height missing for a spanning cell is shared among the rows it covers, shorter spans first, in proportion to the heights they have. Rows with a set height take part only if there are no others, as in Chromium; the draft names no such preference, but calls its text on spans wrong. Empty rows leave the height to the last one. Rows on earlier pages are already printed, so content that a cell still has after a break goes to its last row, and a height set for a spanning cell is not carried over the break. A table's own `height` goes to the rows between header and footer, as in Chromium; the header and footer take it only if there are no other rows. Among those rows it is shared as the draft says: "auto-height rows receive their reference size plus some increment which is equal to the height missing to amount to the specified table height divided by the amount of such rows", and all rows do so if each has a set height. Chromium shares it in proportion to the rows' heights instead.

**Rowspans.** A break may fall inside a rowspan: the cell is then split like a tall row's cell.

**`border-collapse`.** Conflicts are settled once per grid edge, by the rules of CSS 2.2. The table paints collapsed borders once, not each cell. At a page break between rows, the edge gets the border it has anyway; where a row itself is cut, no line is drawn. Between a repeated header or footer and a row that is not its neighbour, the stronger of the two borders is drawn, with room for it.

**Where it lives.** A new `TableLayout` beside `BlockLayout`, behind the same interface: constraints in, fragment out. Cells use `BlockLayout` for their content, so nested tables need nothing special.

**Limits.** `Limits::$maxTableSlots` caps rows times columns, summed over all tables, whose grids stay in memory. Columns that only one span covers are kept, and counted, as one. A table counts as at least ten rows, because a column costs memory of its own. A header that is too high to repeat is laid out once, not on every page. Widths of nested tables are cached per box, and a resumed cell is laid out once per page, so nesting does not multiply the work.

## Alternatives

| Option | Why not |
|---|---|
| Lay out the whole table, then cut it into pages | Against [0004](0004-page-breaking-during-layout.md); loses lines, and headers change what fits |
| Take column widths from the first rows only | Later rows would overflow without warning. Users can choose `table-layout: fixed` to get this |
| Replace `BreakToken` by a tree with any number of children now | Flex and grid may need it too, but designing for them before they exist is guesswork. The subclass can be generalised in Phase 3 |
| Turn rows into blocks with floated cells | Cannot align heights, spans or collapsed borders |

## Consequences

- All cells of an automatic table are measured before the first page appears. The goal was 5,000 rows of 6 cells within 128 MB and 30 seconds; `composer bench` checks it. Measured on a shared four-core machine: 122 pages, 92 MB, and 10 to 25 seconds depending on what else runs.
- Text is laid out twice, once to measure and once to place.
- A top border, padding or spacing that leaves no room for the first line fills the page, and the text begins at the top of the next one: what is left of the edge ends with the page, as margins do. The number of a list item stays with its first line.
- On pages with room for only a few lines, content that cannot be split may run past the page, for example the borders of a nested table. Text is never lost.
- Block layout gains one new kind of child, and must reject a table token it did not create.
- Differences from browsers are possible where the draft leaves the choice open. `css-support.md` will list them.

## Questions for the reviewer

What building it showed is in italics.

1. Is one token per cell in a subclass sound, or will flex and grid (Phase 3) force a redesign that is cheaper to do now?
2. Do the rules above always make progress? Look for a table that never ends: a header and footer near the quarter limit, a rowspan over the break, a nested table in a split cell. *`TableFuzzTest` lays out generated tables on pages from 1 pixel high. It found one way to loop forever, a finished row crossed by a rowspan on a page with no room, which is fixed.*
3. Is caching measured widths per box enough to keep deeply nested automatic tables from growing exponentially? *It takes one more rule: splitting a row must not lay out its resumed cells twice. With 40 levels, 334 small pages take about a second.*
