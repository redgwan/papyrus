# 0028 Named pages and pages of different width

- Status: Proposed
- Date: 2026-12-31
- Review: not yet

## Context

A book has a cover without margins, a title page without a header, chapters that open on a right page, blank pages before them, a landscape table, and margins that are wider at the spine. CSS Paged Media 3 has all of this: the `page` property, `@page name`, `:blank`, and `break-before: right`. Bleed, imposition and the colour engine wait for it.

Until now every page had the same content width; `PageStyles` replaced margins that would change it, with a warning. Three things in layout relied on that:

1. The token of a paragraph counts lines. At another width line 12 is another line, so words get lost or stand twice.
2. `OpenFloat` keeps the edges of its container, so a right float falls off a narrower page.
3. A cell is split like a paragraph, and the heights of cells that did not fit are kept for later pages.

Chromium 159 knows `page` and `@page name`, but adds no blank pages: `break-before: right` breaks like `page`, and rules with `:blank` are dropped. So it is the measure for names and widths, and the specification for sides.

## Decision

### Names

**A change of name is a forced break, made while the box tree is built.** After the tree is whole, one walk over it resolves `auto` to the name of the nearest ancestor, passes the names of first and last children up, and compares them between siblings (CSS Page 3, "Using named pages"). Where they differ, the second box gets a style with `break-before: page`. Layout, `avoid`, tables and percentage heights then treat it as any other forced break, and none of them needs to know names. The walk runs only if some element has the property.

**The name of a page is read from the token.** Names change only at forced breaks. So the name stays, unless the root's break token is a forced one; then a walk down the token finds the box that begins the page. Nothing is stored per box: `page` and the side of a break are in `Placement`, which few elements have.

- `page` counts on block-level boxes, tables, table rows and row groups. In floats, in table cells, in running elements and in `thead` and `tfoot` it is ignored, with a warning in the first two. Chromium honours it in cells; there one cell would decide the paper of its neighbours.
- `vw` and `vh` are those of the first page without a name. The name of the first page is known only once the boxes exist, and a cover without margins should not make everything else larger.

### Sides and blank pages

- `break-before` and `break-after` with `left`, `right`, `recto` or `verso` break like `page`, and the page loop adds one blank page if the next is on the wrong side. Of several values at one break the last in the flow wins (CSS Fragmentation 3, 5.2). In cells and floats they act as `page`.
- A blank page has the name of the page that follows it. The specification does not say; so `@page chapter:blank` can be written, and a blank page before a chapter has the paper of the chapter. It matches `:left` or `:right` too, counts in the page number, shows running headers and strings as they stand, and has the background of the root.
- **The first page is a right page**, unless its first box asks for `left` or `verso`: then it is a left page, without a blank one before it (CSS Page 3, "Page Progression").
- We keep page 1 on the right in documents that run from right to left, where the specification and Chromium have it on the left. It has been so since `:left` exists here, and changing it would change documents. `recto` is therefore `right` and `verso` is `left` everywhere. A reviewer should decide whether to change that before release 1.0.

### Rules and specificity

`PageStyles` picks the rules for a page by name, `:first`, `:blank`, side and place, sorts them by (name, `:first`/`:blank`/`:nth()`, side) and computes the page from them. `size` works in every rule. Pages that match the same rules share one result; the last 200 are kept. `:nth(An+B)` counts the pages of the document. `:nth(An+B of name)` (CSS Generated Content for Paged Media 3) counts the pages since a box that sets the name began, so `@page :nth(1 of chapter)` is the opening page of every chapter while its text flows on; `chapter:first` is only the first page of the document. Blank pages do not count, and pages of another name in between do not start the count again. `page-orientation` turns the finished page with the PDF's `/Rotate`.

`PageStyles::page($number)` stays the one place to ask: the page loop tells it the name and kind of each page before anyone asks, so page marks, margin boxes, backgrounds and later footnotes need no change.

### Layout on pages of different width

**A token says at which width it was made.** `Resume::$inside` is the content width of the box that made it. Whoever takes up a token compares; if the width is the same, all goes the old way.

- **Text.** At another width the line number becomes a position in the text: the lines before it are broken once more at the old width, and from there on breaking goes line by line, as it does beside floats, with the position in each later token. So the lines before a break are broken twice at most, however often the width changes.
- **Floats** that go on get their container's edges anew: the path of blocks from the formatting context to the float is walked with the new width. Percentages, borders and set widths come out as if the float had begun there. A box that had been fitted beside a float is fitted again.
- **Tables** compute their columns for each width, from the same measured cells. So the columns of one table differ between a portrait and a landscape page, as in Chromium. Repeated headers are laid out per page already. The heights of cells that did not fit are kept with their width.
- **Orphans and widows** are counted at the width of the page that ends. The rest may take fewer lines on a wider page. Knowing better would need the next page before this one is done.
- HTML headers and footers are laid out at each page's width, and take the room they need there.

Repeating a layout from the same token still gives the same page, at any height, which footnotes need.

### What changes for existing documents

None of this is reached without the new CSS, with two exceptions, which are what the task asks for:

- `@page` rules whose left and right margins give pages different widths were ignored with a warning, and now count. So does `size` in `@page :first`, `:left` and `:right`.
- `break-before: right` and its relatives broke like `page`, and may now add a blank page.

## Alternatives

| Option | Why not |
|---|---|
| Names on `Box` or `ComputedStyle` | Eight or sixteen bytes for each of 100,000 boxes, for a feature few documents use |
| Compare names during layout | Every block layout pays for it, and tables, `avoid` and percentage heights each need the rule again |
| Tokens always hold a position | The usual paragraph is broken once and its lines are counted. Finding positions costs time in every document |
| Lay out the whole document once per width and join the parts | Words at the joins would not match |
| One set of column widths for a whole table, from its narrowest page | Safe, but a table that runs from a portrait onto a landscape page would never use the room |
| Edges of an open float kept as distances from both sides of the page | Wrong for percentages and set widths |
| A blank page takes the name of the page before | Defensible; but the blank page belongs to the chapter's demand, and pages of a chapter usually share a paper size |

## Consequences

- Margins can differ per side and per name, so a gutter is ordinary CSS.
- The page loop yields pages without content, and the numbers of pages and of layouts no longer agree. Whoever fills pages in another way, such as footnotes ([0025](0025-footnotes.md)), has to ask for the page's style first and lay out at its width. A blank page never takes notes.
- A document with thousands of names and rules costs time per page, not memory. The page limit and the clock end it.
- Changing the side of page 1 for right-to-left books is one line in `PageStyles`.

## Questions for the reviewer

1. Is the name of a blank page right?
2. Should names inside table cells work, as in Chromium?
3. Is there a token that keeps something from a page's width and is not named above?

## As built

**Compared with Chromium 159**: `tools/compare-pages.php` prints 64 cases with both and compares page sizes and the place of every word. 52 are the same, among them all kinds of nesting, rows, row groups, specificity, and text, lists, floats and tables over pages of different width. The other 12:

| Case | Papyrus | Chromium |
|---|---|---|
| `break-before: right`; `:blank` | adds a blank page | breaks as at `page` |
| `break-before: left` on the first box | page 1 is a left page | page 1 stays a right page |
| Page 1 of a document from right to left | right | left |
| `page` on a table cell, or inside one | ignored, with a warning | chooses the page of the row; splits the cell |
| A name inside a float | ignored, with a warning | breaks the float, but the page has no name |
| `@page a, b` | both | the rule is dropped |
| Margins larger than the page | ignored, with a warning | the whole page becomes Letter |
| `page-orientation` | page box as laid out, and `/Rotate` | page box already turned |
| `widows: 3` before a narrower page | lines counted at the width of the page that ends | at the width of the next page |
| A page of 30 pixels | as asked | one pixel larger, text two pixels higher |

**Things the design did not foresee**

- `:nth(1 of name)` was added: with `page` alone, a chapter opening could look different only if its text ended with the page.
- `LineCache` keeps the text of a block for two widths, and takes over its line breaks for a third. Else a long paragraph over left and right pages of different width was searched for breaks again on every page.
- Mirrored margins may give widths that differ in the last bit. `PageStyles` hands out the width it had before when the difference is below 0.01 pixels, or every page would count as another width.
