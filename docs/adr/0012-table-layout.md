# 0012 Table layout and tables across pages

- Status: Proposed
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
- `auto` measures the narrowest and widest content of each cell and shares out the width as the draft describes. Measuring uses the existing line builder and keeps two numbers per cell, not its lines.

**Rows across pages** follow the draft:

- A row stays whole when its height is at most half of both the page's height and width, and no cell in it spans into a later row. It moves to the next page if it does not fit.
- Any other row may be split. Each cell stops and resumes on its own.
- `break-inside: avoid` keeps any row whole that fits on an empty page.
- Header and footer groups repeat when each is at most a quarter of the page height and has `break-inside: avoid`. Our default stylesheet sets that, so they repeat unless the document says otherwise. The repeated footer sits directly under the last row on the page.

**Contract change.** `BreakToken` stays as it is. A `TableBreakToken` extends it with the row to resume at, one inner token per cell that is still open, and the rowspans that reach over the break. Only `TableLayout` reads it. Block layout passes it through unchanged.

**Rowspans.** Height missing for a spanning cell goes to the last row it covers. A break may fall inside a rowspan: the cell is then split like a tall row's cell.

**`border-collapse`.** Conflicts are settled once per grid edge, by the rules of CSS 2.2. The table paints collapsed borders once, not each cell. At a page break, the cut edge gets the border the row edge has anyway.

**Where it lives.** A new `TableLayout` beside `BlockLayout`, behind the same interface: constraints in, fragment out. Cells use `BlockLayout` for their content, so nested tables need nothing special.

**Limits.** Rows, columns and grid slots count against `Limits`. Nested automatic tables measure their content again at each level, so measured widths are cached per box.

## Alternatives

| Option | Why not |
|---|---|
| Lay out the whole table, then cut it into pages | Against [0004](0004-page-breaking-during-layout.md); loses lines, and headers change what fits |
| Take column widths from the first rows only | Later rows would overflow without warning. Users can choose `table-layout: fixed` to get this |
| Replace `BreakToken` by a tree with any number of children now | Flex and grid may need it too, but designing for them before they exist is guesswork. The subclass can be generalised in Phase 3 |
| Turn rows into blocks with floated cells | Cannot align heights, spans or collapsed borders |

## Consequences

- All cells of an automatic table are measured before the first page appears. Goal, to be measured before merging: 5,000 rows of 6 cells within 128 MB and 30 seconds, on the CI machine.
- Text is laid out twice, once to measure and once to place.
- Block layout gains one new kind of child, and must reject a table token it did not create.
- Differences from browsers are possible where the draft leaves the choice open. `css-support.md` will list them.

## Questions for the reviewer

1. Is one token per cell in a subclass sound, or will flex and grid (Phase 3) force a redesign that is cheaper to do now?
2. Do the rules above always make progress? Look for a table that never ends: a header and footer near the quarter limit, a rowspan over the break, a nested table in a split cell.
3. Is caching measured widths per box enough to keep deeply nested automatic tables from growing exponentially?
