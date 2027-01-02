# 0027 Positioning and inline-block

- Status: Proposed
- Date: 2026-12-31
- Review: not yet reviewed externally

## Context

Release 0.1 needs `position` and `inline-block`. Layout runs one page at a time ([0004](0004-page-breaking-during-layout.md)), so a positioned box cannot wait for a finished document. Layouts may be tried and thrown away, so nothing outside the fragments may record what was seen.

## Decision

### Positioning is a pass over the finished page

Normal flow lays out a page as if positioned boxes were not there. An `absolute` or `fixed` box leaves a placeholder of no size where it stood (`BoxKind::Positioned`), as floats do. `Layout\Positioner` then walks the finished fragments of the page: it shifts `relative` boxes, reads the static position of each placeholder, finds its containing block, lays the box out and adds its fragment to the fragment that holds the placeholder. A discarded layout therefore leaves nothing behind. What waits for a later page lives in the positioner, which is new for every run over the pages.

A positioned fragment is kept in `Fragment::$floats`: everything that walks a page (marks, ids, page counters, running strings) then meets it once. The painter tells it from a float by its style. A document without positioning skips the pass.

`position`, the four offsets and `z-index` live in `Style\Placement`, so `ComputedStyle` and `Box` do not grow.

### Containing blocks

- `absolute`: the padding box of the nearest ancestor that is positioned or has a `transform`. For an inline element, the rectangle from the start of its first part to the end of its last part on the page. Without one, the page area of the page where the box stands. Browsers use the first page's area instead.
- `fixed`: the page area of every page, or a transformed ancestor, where it behaves as `absolute`.
- Headers, footers, margin boxes and running elements: without a positioned ancestor, their own band or rectangle.
- Table rows, row groups and columns can be shifted with `relative` (rows and groups), but do not contain.

Size and place follow CSS 2.2, 10.3.7 and 10.6.4, with shrink-to-fit width, the static position and the rules for replaced elements and both directions.

### Page breaks

The containing block is seen as one tall box: its height so far plus the part on this page.

1. A box whose top is known (`top`, or the static position) goes on the page where that top lies, further down if it must.
2. A box whose top depends on the height of its containing block (`bottom` without `top`, percentages) waits for the block's last page. A block with a height in pixels needs no waiting. If the top then lies on an earlier page, the box starts at the top of the last page.
3. A box with `top` and `bottom` (or `height: 100%`) in a block that goes on fills each page and ends where the block ends.
4. A box that reaches past the bottom of its page is split like any block: whole lines and rows move on.
5. A box below the end of the document adds pages. One more than 50 pages further down is left out with a warning.
6. A fixed box is laid out again on every page and is never split. What it shows counts once, and so does a change of the `page` counter in it. One with neither `top` nor `bottom` stands, on pages before its own, at the top of the page area.

Browsers lay out all pages first, so they can place a `bottom` box on an earlier page of a split block. We cannot.

`sticky` is treated as `relative` without offsets, with a warning.

### Painting order

CSS 2.2 appendix E. A stacking context is a positioned box with `z-index` other than `auto`, a fixed box, and a box with `opacity`, `transform` or `mix-blend-mode`. Inside one: its background, negative `z-index`, the normal flow (blocks, floats, lines), then positioned boxes with `auto` or 0 in document order, then positive ones. A box with `z-index: auto` is painted as a whole, but its positioned descendants take part in the context around it. A `z-index` never carries across pages or out of a header.

Relative inline elements move but keep their place in the painting order of their line.

### Inline-block

The box is an atomic item on a line, like a picture (`BoxKind::Atomic`). Its width is shrink-to-fit and it is laid out without page breaks when the lines are built. Its baseline is that of its last line, or its bottom margin edge without lines or with `overflow` other than `visible`. `inline-table` is such a box around a table, with the baseline of its first row. `vertical-align` also takes `top`, `middle`, `bottom`, `text-top` and `text-bottom` on it.

A line never splits, so an inline-block never does. One higher than the page area of the page where its block begins is laid out as an ordinary block between the lines around it, with a warning. This is done for those that are children of the block; one inside an inline element runs off the page, with a warning.

### Limits

Positioned boxes are counted against `Limits::$maxPositioned`; those above it are left out. Fixed boxes cost their layout on every page, so there may be at most `Limits::$maxFixed` of them. Loops call `Budget::check()`. Inline-blocks inside one another are laid out once per width.

## Not supported

- `sticky` offsets.
- Positioned table rows, row groups and columns as containing blocks; `absolute` cells.
- Stacking relative inline elements by `z-index`.
- `vertical-align: top`, `middle` and `bottom` on text and pictures (as before).

`Document::watermark()` and letterheads are stamped on the PDF page and have nothing to do with `position: fixed`.

## Measured against Chromium

`tools/compare-positioning.php` prints 178 small cases with both and compares the place of every word, within a pixel. 172 are equal. The six others:

- A relative box shifted out to the side of the page is not found in Chromium's PDF.
- The static position of a box beside a float, in a block with nothing else, ignores the float.
- Rows of an absolute table stand two pixels lower on a further page: we keep the `border-spacing` above them.
- An absolute box whose first line moves to the next page keeps its first margin there.
- A relative block shifted past the bottom of the page: Chromium moves it on, we draw it off the page.
- An absolute box at the bottom of a cell that is split: the two split the row differently.

A second measurement compares the backgrounds of boxes in 737 documents, within 0.6px, with the positions a Chromium window gives: 716 are equal. The others differ in `vertical-align: middle`, `sub` and `super` (18 documents, all from how the font metrics are approximated), the painting order of relative inline elements and rows, and the cases listed in `docs/css-support.md`.

## Consequences

- Documents that already used `position` or `inline-block` look different: the property was ignored with a warning, and `inline-block` was treated as `inline`.
- Flex and grid can use the atomic item and the positioner.
- Another pass over each page, only where a document positions something.
