# 0019 Floats

- Status: Proposed; built on `task/floats`, see [As built](#as-built)
- Date: 2026-12-29
- Review: the project owner decided on 30 December 2026 not to wait for the external review of 3 January 2027, so work may start and may change with later findings

## Context

Floats put an image beside text and set letterheads and simple columns. Today `float` and `clear` are dropped with a warning. The first review named the cause: [one line width per paragraph](../review/reports/2026-12-29-first-review.md).

- `Constraints` has one width. `LineBuilder` breaks a whole paragraph at it, and `BlockLayout::linesOf()` and `LineCache` keep the result.
- A `BreakToken` finds its place in a paragraph by line number, which means nothing once the widths change.
- A float is a *parallel flow*: "a forced break inside the float will not affect the content outside the float" (CSS Fragmentation 3, 2.1). A token with one child cannot say that both go on.

The rules in [architecture.md](../architecture.md#page-breaking) stay: one page at a time, boxes are read-only, every page makes progress. Limits: 128 MB and 30 seconds on slow shared hosting.

Sources: CSS 2.2 sections 8.3.1, 9.4.1, 9.5, 10.3.5 and 10.6.7, and CSS Fragmentation 3. Chromium was used as a measuring tool only.

### What was measured

With throwaway code outside the repository, on a shared four-core machine, PHP 8.4 without JIT, and Chromium 159.

| Question | Result |
|---|---|
| Breaking one line at a time, at the same width, against `LineBuilder` | 1.2 to 2.2% slower for 12 to 20,000 words. Lines identical in five cases: plain, inline boxes, justified, short, long |
| The same, starting again from a stored position at **every** line | 7 to 13% slower. Text, line ends and number of inline boxes identical |
| Memory of a paragraph ready for breaking, 200,000 words (1.4 MB) | 2.2 MB. All its 14,527 lines take 10.1 MB |
| 3,443 random floats, some in narrower containers: our placement against Chromium | same position for all |
| 100,000 floats in one area, five hostile shapes | 0.13 to 0.24 s and at most 23 MB. A plain list takes 1.0 to 2.0 s for only 5,000 |
| Model of the page rules below, 20,000 random documents, page heights 1 to 200 px, 1.16 million pages | every word and float line placed once, no endless loop |
| 300 documents of that model against Chromium's PDF | all 48,492 words on the same page at the same place |

The model has one formatting context, equal line heights, and orphans and widows of 1. It has no margins, nested blocks or breaks inside words. Those were tried in Chromium with about 60 small documents, but not built. Float widths were chosen so that no line fits by a hair: before that, 142 of 150 documents were equal, and the four differences looked at came from Chromium's rounding.

## Decision

### 1. Data

**Where floats live in the box tree.** A new `BoxKind::Float` is an inline-level holder with the floated box as its only child. A run of floats between blocks goes into an anonymous block without lines. CSS says the same: the float "is positioned as if it had an otherwise empty anonymous block parent taking part in the flow" (9.5.1, rule 4). So floats are met in one place only, inline content, and margins collapse through the anonymous block as they do through any empty one. `break-after: avoid` looks through it. `BoxBuilder` marks every box that contains a float, so a document without floats pays for one test per block.

**`FloatArea`** holds the exclusions of one formatting context on one page. It is mutable and never outlives the page.

```php
find(float $y, float $width, float $left, float $right): array   // first place with room: y, left, right
occupy(Side $side, float $x, float $y, float $width, float $height): void
band(float $y, float $height, float $left, float $right): Band   // left, right, and the y where it changes
bottom(Clear $sides): float
```

Rule 5 of 9.5.1 forbids a float's top above that of an earlier float. Below the last float's top, the free space on each side therefore only grows. Two things follow:

- Each side is a stack of steps, plus a closed list for lines above the last float. Adding a float takes constant time on average, looking up a line logarithmic time.
- **A float's place depends on its width and top only, not on its height.** So we find the place, lay the float out once with the exact room there, then record its height.

**Coordinates** are relative to the context's box on this page: y = 0 is the top of its fragment. Nothing is carried over in page coordinates. `Constraints` gains `?FloatSpace $floats`: the area, and the origin of the child's content box in it. Null means no floats are possible, and the code takes today's path.

**A new context** starts at the root, floats, table wrappers, cells, captions, `overflow` other than `visible`, `display: flow-root`, and header and footer templates. Flex items, grid items, `inline-block` and absolutely positioned boxes join them later. `layoutCell()` becomes `layoutIndependent()` and serves all of these. Such a box grows to contain its floats (10.6.7). An ordinary block does not.

### 2. Lines

`InlineLayout` keeps `lines()` and gains a stepper:

```php
lines(Box $block, float $width, ?InlinePosition $from = null): array
steps(Box $block, float $width, ?InlinePosition $from = null): LineSteps   // next(Band $band): Line
```

`InlinePosition` is a small immutable value for the start of a line: the piece, the byte in it, the open inline boxes and the splitter's flags. Pieces and break marks are prepared once per paragraph and kept as long as `LineCache` keeps lines. They are never changed, only the words cut from them are.

- **Ordinary paragraphs** keep `lines()`, its cache and line numbers in tokens. The path is chosen by two tests: does the block hold a float, and does one reach below its top?
- **Beside floats,** `placeLines()` asks for one line at a time. Below the last float, and with none ahead in the paragraph, the rest is broken by `lines()` from the current position and cached under box, width and position.
- **One algorithm.** `lines()` becomes a loop over the stepper, so both paths break alike. If that costs more than 3% in `composer bench`, the present loop stays, and a test compares the two.
- **Alignment.** `LineComposer` takes the width per line and adds the band's left edge to every x. Painting does not change. Percentages still refer to the block's width.
- **Justified text** stretches to the band.
- **Right-to-left text:** levels are resolved for the whole paragraph before breaking, so they belong to the prepared pieces. Kerning across a space looks only at words on the same line, so starting at a line start needs nothing more. This was read in `task/rtl`, not run. `TextMeasurer`'s last Indic letter, which picks the font of a danda, joins the position.
- **Line height.** A line is broken for the band at the strut's height. If it turns out taller and the band over its real height is narrower, it is broken again. After three tries it gets the narrowest band from there down.
- **A word that does not fit** moves the line down to where the band changes, "until either some content fits or there are no more floats present" (9.5). A word that `overflow-wrap` or `word-break` may break is broken beside the float, as in Chromium. Without floats left, it runs over as today.

### 3. Placement

- **Rules 1 to 9** of 9.5.1 are `find()`, starting at the line's top or the last float's top, whichever is lower. A float wider than its container goes where no other float reaches into the container, and sticks out.
- **In a line:** a float before any content goes at the line's top. One in the middle goes there too if it fits beside the words so far, trailing space not counted, and the line moves over. Otherwise it goes below the line, and so do the floats after it. A float gives no chance to break a word. A float that is placed stays when its line is broken again.
- **Width:** `min(max(preferred minimum width, available width), preferred width)` (10.3.5). The two preferred widths are those of table cells, so `contentWidths()` moves from `TableModels` to a class of its own, with a cache per box so that nesting does not multiply the work. If the minimum is wider than the container, words are broken as in tables. Floats side by side add up, and add to the text of their own paragraph; a following block does not add to them. Chromium does the same. A floated image takes its size from the image rules, with percentages of the container.
- **Margins** of a float never collapse. **Negative margins** are supported, as `margin-right: -200px` for columns is common: the exclusion is the outer box, and an outer size below zero counts as zero.
- **`clear`** is resolved before the box is laid out. If the box's top border edge would be above the floats' bottom, it moves there, and its margin no longer collapses with its parent's. Today `edgeMargins()` collects the margins of first children in advance. That walk now stops at a cleared child if a float of that side came earlier in the walk, or if the collapsed position is above the floats. Four Chromium cases agree. After an empty cleared box, margins do not reach through the parent's bottom edge (8.3.1), so the usual clearfix works. `clear` on a float adds a lowest top.
- **Boxes with their own context beside a float** (tables, block images, `overflow: hidden`) must not overlap it (9.5). With a set width they go to the first place where it fits. With an automatic width they take the band if their narrowest content fits, else they go below. The band is the narrowest from there down, so their height does not matter. Chromium also squeezes boxes into bands too narrow for their content; we do not.

### 4. Pages

**What the tokens carry.** `BreakToken` gains two optional fields, null in documents without floats:

- `?InlinePosition $position`: where the paragraph goes on. `child` then counts lines from there.
- `list<OpenFloat>|null $floats`, only on a context's own box: floats still to be placed or continued, in document order. An `OpenFloat` holds the box, the left and right edge of its container, and its own token, or null if it has not begun. Containers have the same width on every page, as pages do.

A finished paragraph or block is never opened again for its float. The context's box may be done with its flow and still return a token.

**Fragments** get a list `floats`, painted after block backgrounds and before text (CSS 2.2, appendix E). Open floats travel in the fragment that met them, and each parent adds its children's lists. If a fragment is dropped, because its block moves on or a line is given back for `widows`, its floats and open floats go with it. The `FloatArea` needs no undo, as a dropped fragment always ends its context's page.

**Rules**, all measured in Chromium unless noted:

1. A page starts with the open floats in order, at y = 0, by the normal placement. The flow goes on beside them.
2. A float that does not fit is split where its content allows a break, with its own orphans and widows. An image or `break-inside: avoid` moves to the next page whole.
3. After a float has moved, every later float waits too: "the order of floats is preserved across all fragments" (Fragmentation 5.1). A *split* float holds nobody back.
4. Text goes on beside or without the moved float to the end of the page.
5. `clear` past a moved or split float moves the box to the next page, below that float's end.
6. A float taller than a page starts at a page top if it cannot be split. `avoid` gives way there. An image runs off the page as one in the flow does, with a warning; Chromium cuts it into slices instead.
7. The page may cut a float's bottom margin (Fragmentation 5.2). Chromium counts it instead. A moved float keeps its top margin, as in Chromium.
8. A block with `break-inside: avoid` moves if a float in it is left open.
9. Forced breaks inside a float act on the float only. `break-before` and `break-after` on the float itself give a warning. The specification says they should work; Chromium ignores them.

**Orphans and widows.** The lines left after a break are not known, as the next page has other bands. We break up to `widows` more lines at the full width and count those. Narrower lines are never fewer, so the count is safe; at worst a few lines more than needed move on, fewer than `widows`.

**Progress.** "At the top of the page" now means: nothing precedes the box, and no float has been placed in its context on this page.

- *A page with open floats.* The first one is at y = 0 with nothing before it, so it must place a line or a slice. The flow may place nothing on such a page.
- *A resumed box without room.* Under a float as wide as the page, a paragraph or block that goes on from the page before may place nothing. This is new: today a resumed box is always at the top. It must hand back its own token unchanged, and its parents must keep it. Today `breakBefore()` makes a fresh token for the child, which would print text twice.
- *A page without.* The flow starts at the top, where today's rule applies. If a float comes first there, it is at y = 0 itself.
- *No growth.* An entry is added to the open floats only when the flow passes its anchor, which happens once. The unplaced content of flow and floats therefore shrinks on every page. Edges that fill a page on their own are used up as today.
- *Nothing lost or doubled.* Each float is in exactly one state: its anchor is still ahead, it is in a kept fragment, or it is in the token. No shared state remembers it.

Work is bounded as well. On each page, a context lays out at most one float in vain: the first that does not fit.

### 5. Limits

- `Limits::$maxElements` (100,000) already bounds the floats. `n` floats and `m` lines cost about `(n + m) log n`. No new limit is needed. `find()`, `band()` and the loop over open floats call `Budget::check()`.
- Many waiting floats: a page stops at the first that does not fit and copies the rest of the list. That is 1.6 MB for 100,000, and only on hostile input.
- An `InlinePosition` is kept for the lines beside floats on the current page only.
- Floats nested in tables in floats are the case to watch: a cell is laid out up to twice, once to measure. The table's existing rules cover it, and a test with 40 levels must confirm that.

### 6. CSS to publish

| Input | Support |
|---|---|
| `float: left`, `right`, `none`, `inline-start`, `inline-end` | yes, on any element but the root; `display` becomes block or table (CSS 2.2, 9.7) |
| `clear: left`, `right`, `both`, `none`, `inline-start`, `inline-end` | yes, on blocks, tables and floats; also `<br clear>` and `clear` on `br` |
| `display: flow-root` | yes |
| `overflow: hidden`, `auto`, `scroll`, `clip` | contains floats and keeps beside them; a warning says that nothing is cut off, if the box has a width, height or maximum height too. `clip` alone starts no context |
| `<img align="left">`, `<table align="left">` and `right` | becomes a float |
| `break-inside`, `orphans`, `widows` in floats | yes |
| `break-before`, `break-after` on a float | warning, ignored |
| `shape-outside`, `float: footnote`, `top`, `bottom`, `page` | warning, ignored |
| floats in `content` of page margin boxes | cannot occur; header and footer templates support floats |

**Room for later work.** `position: absolute` needs the same holder for its static position. `inline-block` is an inline piece with a laid-out fragment, using the shrink-to-fit width and `layoutIndependent()`. Flex and grid items are independent contexts and ignore `float`. Their containers go beside floats as tables do. None of them reads `FloatArea`, and each may add its own token, as tables did.

## Alternatives

| Option | Cost |
|---|---|
| Break the whole paragraph again for each page, with a callback for the widths | Smaller change, but quadratic: 20,000 words over 24 pages would take about 1.6 s instead of 0.14 s (calculated). The callback must also know floats of later pages |
| Keep line numbers and store all widths used so far | Token grows with the document, and resuming costs the same breaking again |
| Always step, without a cache | A paragraph over many pages would lose the exact count of its lines, and output would change |
| Immutable float area, passed through and returned | Easy undo, but copies the list for each float and touches every signature. Undo is not needed |
| A tree of tokens that reopens finished blocks for their floats | Closer to the specification's wording. Every block then needs a state "done, but". The list on the context gave the same pages as Chromium in 300 documents |
| Floats as blocks among blocks, and separately in lines | Two code paths for one rule, and margins would need a special case |
| Move every float that does not fit | Simple, but a column longer than the rest of the page would leave a large gap, and columns made with floats would fail |
| Images only, or no text beside floats | Not enough for letterheads and columns, and still needs line widths by position |

## Consequences

- Rule 3 of the architecture changes to: "Lines do not depend on pages, except beside floats. A token there stores a position in the text."
- `BlockLayout` has 647 lines. Line placement moves to a class of its own, `LinePlacement`, before floats are added.
- Positions could differ from browsers by a line where a width fits by less than 1/64 px.
- Known differences: rules 6 and 7, and narrow bands beside boxes with their own context.
- `task/rtl` must be merged first, and task 2.9 (faster tables) must not change `LineBuilder` at the same time.
- We would reconsider if the byte-identical path cannot be kept, or if `BreakToken` needs a third field for floats.

## As built

Dated 2026-12-30. The decisions above hold unless this section says otherwise.

### The three questions

1. **One list per context is enough for layout, but not for painting.** No document was found in which a finished block must be opened again: its background ends with the block, `clear` asks the context, and a block with `avoid` moves as a whole. But a float that moves on leaves its ancestors behind, and with them their `opacity`, `transform` and `mix-blend-mode`. An open float therefore carries those styles, and the next page wraps it in boxes that have them.
2. **The progress argument holds in cells and in floats too,** with one addition. A box that has begun may return `moveToNextPage` when a float from the page before leaves it no room. Every parent hands its token back unchanged, up to the context, whose page then holds only floats. A context that is not at the top of its page and placed nothing moves on itself.
3. **Dropping a fragment always ends the page for its context.** The places are:

| Place | Why no undo of the area is needed |
|---|---|
| `BlockLayout::breakBefore()`, with chains of `avoid` | all parents break as well, up to the context |
| Lines given back for `orphans` and `widows` | the block ends with a break or moves on |
| A context whose flow finds no room beside old floats | its page ends there with the old token |
| A line broken again for less room | its floats keep their place, nothing is dropped |
| A float that does not fit | it was laid out in a context of its own, before the outer area knew of it |
| Shrink-to-fit widths | only words are measured |
| A table or `flow-root` box beside a float | its place is found by width, before it is laid out |
| `TableLayout::backUp()`, and a cell laid out twice | every layout of a cell makes a new context |

   The list of open floats does need cutting back: each place cuts it to the length it had. A float's place depends on its top and width only, negative margins included.

### Changes to the design

- **One mutable list of open floats** on the context, instead of lists that travel in fragments.
- **`BreakToken` has one new field, `resume`,** instead of two: position, width, open floats, and whether the flow is done.
- **`contentWidths()` stays** in `TableModels`, with a cache for floats.
- **`lines()` keeps its own loop,** as a loop over the stepper was slower. A test compares the two.
- **`FloatArea::find()` returns a `Band`.**
- **A float that begins a line stays when the line moves on.** Text after it goes to the next page without it, as in Chromium. The design did not say so.
- **At the top of a page, with only floats beside it,** a box, paragraph or float gives up `avoid` and `orphans`, as it does alone there: the next page has no more room.
- **A box with its own context that goes below a float** leaves the collapsing margins of its parent, as with `clear`.
- **`<br clear>` at the end of a block** makes the block longer, on the next page if the float moved there.
- **Rule 6:** an image that runs off the page gives no warning, as it gives none in the flow.
- **`hr` has `overflow: hidden`** in the default styles, which holds for any `display` an author gives it, so rules get shorter beside floats, as in browsers.
- **Margins no longer collapse through** `overflow: hidden` and the like, as CSS 2.2 says. This changes documents without floats too.
- **`<table align="left">`** and `right` float, as in browsers; `center` still sets the side margins. `hspace` and `vspace` of an image are margins.
- **A list marker** moves away from floats that were there before its item began. A float of the item itself stands between marker and text, as in Chromium. So the block layout measures the distance (`Fragment::$intrusion`) from the floats it counted at the start of the item, not from the room of the line.
- **An empty box that clears** keeps its bottom margin below itself; only its top margin is used up by the way down.
- **Floats waiting for a box** (in margins and beside a new context) are kept as their sides and summed widths, so nested blocks with thousands of empty floats need no more time than their number.
- **Widows beside floats** are counted at the full width once. Giving back more lines made the count worse.

### Compared with Chromium

`tools/compare-floats.php` prints random documents with both and compares the page and place of every word. Equal documents, by what they may hold beside blocks, nested floats and floats inside lines:

| Also | One page | Pages of 150 px | Pages of 80 px |
|---|---|---|---|
| nothing | 200 of 200 | 200 of 200 | 200 of 200 |
| `clear` | 199 | 200 | 199 |
| margins | 200 | 172 | 156 |
| `avoid` | 200 | 191 | 182 |
| `orphans`, `widows` | 200 | 185 | 176 |
| tables, with floats in cells | 180 | 123 | 116 |
| margins, also negative, `clear`, borders, lists | 185 | not measured | not measured |
| the same without negative margins, right to left | 191 | not measured | not measured |

With everything at once, 256 of 300 documents without forced breaks were equal on one page (90 % of the words), and about 80 of 200 on pages of 150 px. So the goal of 95 % is met without tables on one page, except with negative margins, and across pages only for plain floats and `clear`. Not every document was looked at, only the smallest of each group.

The differences looked at fall into these classes:

- **The bottom margin of a float at the page end** (rule 7). Without such margins 98 and 97 of 100 were equal on pages of 80 and 60 px, instead of 77 on pages of 80.
- **Bottom edges.** We keep room for the bottom border and padding of a box with its last line, and so for floats in it.
- **Short table rows** move to the next page whole, as ADR 0012 says, and widths of nested tables with a percentage in fixed layout differ. Also with no floats.
- **Set heights** whose content runs over them.
- **`avoid`, `orphans` and `widows`:** which break is taken when several rules cannot all be kept.
- **A box with its own context beside a float:** Chromium squeezes it into any room, even none, and looks only at the floats beside its real height. Its percentages refer to the container; ours to the room.
- **Floats and boxes of width 0,** which Chromium does not count as obstacles.
- **Margins around an empty box with `clear`** that has nothing to clear.
- **Shrink-to-fit** of a float that holds floats and a box with its own context: Chromium adds the widths, we take the greater.
- **A forced break** after nothing but floats, which Chromium ignores.

### Measured

| Shape | Result |
|---|---|
| `render.php 60`, `table.php 1500` against the code before | +0.1 % and +1.7 % (median of nine) |
| 400 paragraphs with a float each, against the same without | 1.26 times |
| A paragraph of 200,000 words with 350 floats | 1.15 times |
| 23 hostile shapes at 128 MB | a PDF or a `PapyrusException`, at most 2.5 s and 119 MB |
| Random documents, 5,000 layouts on pages of 1 to 24 px and 170 to 470 px, 10,000 of 25 to 160 px | every word once, all end |

100,000 floats need more than 128 MB for their boxes and end in an exception; 20,000 work.

### Not built

`shape-outside`, `float: footnote`, forced breaks at a float, and `max-width` in percent of the container for a table beside a float.

## Test plan

**Named cases**, each a unit test with exact positions:

1. text beside and below a left float; 2. the same on the right; 3. floats on both sides; 4. floats that wrap into a second row; 5. a shorter float after a taller one; 6. a float too wide for its container; 7. a float in the middle of a line, with and without room; 8. a float inside a word; 9. a long word beside a float, and the same with `overflow-wrap`; 10. a tall line that reaches a wider float; 11. justified and centred lines; 12. right-to-left text with floats on both sides; 13. `text-indent` and a list marker beside a float; 14. shrink-to-fit with one, two and nested floats; 15. an image with a percentage width; 16. negative right margin for two columns, negative top margin; 17. a float between two collapsing margins; 18. `clear` with a margin smaller and larger than the float; 19. a cleared first child; 20. clearfix with an empty box, with `::after`, and with `overflow: hidden`; 21. a table, a block image and a `flow-root` beside a float, and below when too wide; 22. the background of a block with a float that sticks out.

**Across pages:** 23. a text float split, with orphans; 24. an image that moves while text goes on; 25. a later, smaller float that waits; 26. two columns of different length; 27. `clear` after a moved float; 28. a float taller than a page, as text, as image, and with `avoid`; 29. a document that ends in a float; 30. a forced break in the flow beside a float, and inside a float; 31. a line given back for `widows` with a float in it; 32. a block with `avoid` around a float; 33. a heading kept with a paragraph that begins with a float; 34. floats in a split table cell, and in a repeated header; 35. a float in a header template; 36. a paragraph over three pages with a float at each page top; 37. a paragraph, a nested block and a table that go on after a page filled by a float.

**Generated documents:** `FloatFuzzTest`, like `TableFuzzTest`: floats, nested blocks, margins, `clear`, `avoid`, tables in floats and floats in cells, on pages from 1 px high. Every word is printed exactly once, pages end, no text overlaps a float's margin box, and every float obeys the nine rules, checked by a slow direct test.

**Chromium:** a script in `tools/`, not part of CI, prints the same generated documents and compares page and position of every word. Goal: 95% of the documents equal, and every other one explained in a list. No Chromium code or output enters the package.

**Unchanged output:** all PDFs of the test suite and both benchmarks stay byte-identical.

**Speed and memory**, in `composer bench`:

| Shape | Limit |
|---|---|
| The two present benchmarks | at most 3% slower, best of five runs |
| 50 pages of text with 8 floats each | at most 1.25 times the same text without floats, under 128 MB |
| One paragraph of 200,000 words with a float on each page | at most 1.25 times the same without |
| 100,000 floats of 1 by 1 px; 40 levels of floats and tables in turn | done, or a Papyrus exception, within 30 s and 128 MB |

## Work packages

Built in this order, on one branch, `task/floats`. Until package 6 is merged, `float` keeps its warning. `composer test` and `composer analyse` pass after each.

| # | Package | Done when |
|---|---|---|
| 1 | Move line placement to `LinePlacement`. `InlinePosition` and the line stepper, words broken inside included | All output byte-identical; benchmarks at most 3% slower; restarting at every line gives the same lines, for Indic and right-to-left text too |
| 2 | `FloatArea` on its own | Agrees with the slow direct test on 10,000 random sets; 100,000 floats of each hostile shape under 1 s |
| 3 | `contentWidths()` in its own class with a cache, shrink-to-fit, `layoutIndependent()` | Table tests unchanged; cases 14 and 15 |
| 4 | CSS properties, `BoxKind::Float`, anonymous blocks, painting order. Behind a switch | Box tree tests; documents without floats byte-identical |
| 5 | Floats, `clear` and margins on one page | Cases 1 to 20 and 22 |
| 6 | Floats across pages: open floats, positions, orphans and widows | Cases 23 to 33, 36 and 37; `FloatFuzzTest` without tables, 5,000 documents; then the switch goes |
| 7 | Tables, images and other contexts beside floats; floats in cells, headers and templates; `overflow` | Cases 21, 34 and 35; generated documents with tables |
| 8 | Chromium comparison, visual references, benchmarks, `css-support.md`, architecture rule 3 | Goals of the test plan met; differences listed |

## Questions for the reviewer

1. Is one list of open floats on the formatting context enough, or is there a document where a finished block must be opened again on the next page? Look at floats in nested blocks with backgrounds, `break-inside: avoid` and `clear`.
2. Does the progress argument hold for a context that is itself not at the top of its page, or has less room on every page than its first float needs: a cell under a repeated header, a float in a float?
3. Is it right that a dropped fragment always ends its context's page, so that `FloatArea` needs no undo? And is a float's place really independent of its height, with negative margins included?
