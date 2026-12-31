# 0025 Footnotes

- Status: Accepted and built. Where the code differs from the text below, [As built](#as-built) says so
- Date: 2026-12-29
- Review: [30 December 2026](../review/reports/2026-12-30-floats-and-footnotes.md). No decision changed; cases 45 to 47 were added

## Context

A footnote stands at the bottom of the page that holds its reference. So a page that is being filled gets smaller with every reference on it: a line with a call may fit, and fit no longer once its note is placed. Take the line away, and the note goes too, and the line would fit again.

Words used here: the **call** is the small number in the text, the **note** is the text at the bottom, the **marker** is the number in front of it, the **area** is the box at the bottom that holds the notes, and the **flow** is everything else.

What must stay ([architecture.md](../architecture.md#page-breaking)): one page at a time, boxes are read-only, every page makes progress. ADR [0012](0012-table-layout.md) lets cells stop at different places on a page, and [0019](0019-floats.md) will let floats do the same. Limits: 128 MB and 30 seconds on slow shared hosting.

Sources: CSS Generated Content for Paged Media 3 (GCPM), chapter "Footnotes", read as the editor's draft in the `w3c/csswg-drafts` repository on 29 December 2026. It gives no method: "We need an algorithm for laying out footnotes" is one of its open issues.

### What was measured

A throwaway page loop, outside the repository, on top of the real `BlockLayout`, `TableLayout` and `LineBuilder`. One signature was changed (see [Changes to contracts](#5-changes-to-contracts)). Random documents had paragraphs, headings kept with the next block, nested blocks with `avoid`, padding and forced breaks, and tables with repeated headers and footers, rowspans, nested tables and captions. Calls stood anywhere in them, at worst in every second word. Notes had 1 to 120 words, some with `avoid`, several paragraphs or a table. Pages were 1 to 1,000 px high, with and without `max-height`, under all three policies.

| Question | Result |
|---|---|
| 13,156 runs, 428,269 pages, 136,869 notes | every word of flow and notes printed once, no note before its call, no endless loop, no flow over notes on an ordinary page |
| Same runs: notes that begin on a later page than their call | only on *forced* pages, where the rules below find no other way ([Progress](#progress)) |
| How often that happens on pages of 400 px and more | none of 24,570 notes in paragraphs; 462 of 22,133 where tables were mixed in, 454 of them with a call in every second or sixth word |
| Against trying all heights in small steps, notes kept whole: 8,022 pages of plain paragraphs, 20 to 400 px high, whose first layout did not fit | never less text on the page than the best possible, and no page given up that had a solution |
| The same with dense tables, 923 pages 400 px high | as much text as the best height on 82%. On 161 pages less text, by 28% on average; 3 pages given up that had a solution |
| The same with dense tables, 2,394 pages 15 to 200 px high | less text on 107 pages; 31 given up that had a solution |
| Pages that need at most three layouts | 99.9% for paragraphs, 94% with dense tables, 400 px and more |
| The obvious loop, "take the notes' height off the page and lay out again until nothing changes", on the same 8,022 pages | goes round in circles on 18%, leaves no room for the flow on 48%, ends on 34% |
| Numbers that begin again on each page: how many more layouts of the document until they are right, 1,959 documents | one in 98.4%, two in 1.3%, never in 7 documents |

Time and memory with the bundled fonts, on a shared four-core machine, PHP 8.5 without JIT. "Layout" leaves out painting; "peak" is without PDF output.

| Shape | Layout | Peak |
|---|---|---|
| 36,000 words, no notes: 43 pages | 0.22 s; the whole render takes 0.66 s | 8 MB |
| The same with 5 notes per page: 50 pages | 0.31 s; **second layouts take 0.01 s of it**, as lines are kept | 10 MB |
| The same with 15 notes per page: 67 pages | 0.40 s | 12 MB |
| Table of 2,000 rows by 4, without notes: 87 pages, and with 5 notes per page: 96 pages | 0.82 s and 0.86 s | 20 and 22 MB |
| 5,000 calls in one line without spaces | 0.7 s | 60 MB |
| 20,000 empty notes | 1.7 s | 111 MB |
| One note of 400,000 words, 278 pages | 3.4 s | 30 MB |
| A note of 100,000 words, then a table cell of 100,000 words | 2.9 s | 20 MB |
| 1,500 notes on pages 20 px high, 4,500 pages | 2.3 s | 14 MB |
| 40 nested tables with a note at each level | 0.1 s | 14 MB |

In tables the best height is harder to find, because lines move when the height changes: a split row loses its vertical alignment, and a header stops repeating.

**Not tested:** floats, which are not built; the order of notes on a page; margins between notes; `position` and flex, which do not exist yet; painting and links.

WeasyPrint 70.0 (BSD) was used as a measuring tool with ten small documents. It prints the note of a repeated table header once, on the first page, as we will. It never split a note: one that did not fit went to the next page whole, away from its call. Of a note higher than the page, only 99 of 200 words could be extracted from its PDF. Chromium has no footnotes.

## Decision

### 1. The flow does not know about notes

**The page loop lays out the flow, looks at which calls stand on the page, and lays it out again with less height if their notes do not fit.** Block, line and table layout get a height and use it, as today.

This works because everything on a page above a certain y stays (in split table rows, nearly so), and everything below goes on, whether it is a paragraph, a split row, a nested table or a float. A single height is therefore enough for flows that run side by side. Where the calls are is **read from the finished fragment**, never predicted. So a heading that moves with its paragraph, a box with `avoid`, a line given back for `widows` or a float that waits for the next page takes its notes along, without a rule for each.

### 2. Filling a page

`H` is the height of the page's content area, `h` the height given to the flow. `M` is the area's `max-height`.

1. **Notes left over** from earlier pages come first in the area, as far as `M` allows. The rest of the page is the first `h`.
2. **Lay out the flow** with `h`. Walk its fragments and collect the calls whose notes have not begun, each with the bottom of its line. If the line ends its block, the block's bottom padding and border count too.
3. **Do the notes fit under what was placed?** They do if all are whole, or if all but the last are whole and the last can be split. If so, the page is done.
4. **If not, choose a smaller `h`.** Go through the calls from top to bottom and add up the notes, until those of a call do not fit under its line:
   - *Its note can be split here:* the flow ends with that line, and the note gets the rest of the page.
   - *Otherwise* the line moves on. `h` becomes the smaller of two heights: just less than the bottom of that line, and what the notes before it leave free.
5. **Lay out again** and check as in step 3. At most three layouts go this way.
6. **If the third does not fit either,** halve the interval between the smallest height that failed and the largest that worked, until it is less than `H / 16`, with at most eight layouts in all. The best one that worked is used. This is needed for a call in a repeated table footer, which stands at the bottom whatever the height is, and for cells whose lines move when the row is split elsewhere.

Every layout of a page starts from the same token and the same boxes. Only the accepted one counts; nothing has to be undone.

**When a note is split.** Notes obey `orphans`, `widows` and `break-inside` like any block. With the usual 2 and 2, a note of up to three lines is never split. Once a note is split, the flow ends at its call, or at `H - M` if the call stands above that: more text would only push more of the note away. Only the last note on a page can be split, so notes stay in order.

**Order of concessions,** when not everything can be had:

| Kept longest | Given up |
|---|---|
| 1. No text lost or printed twice; the document ends | never |
| 2. A note begins on the page of its call | on forced pages only: its first line has no room there although the call stands on the first line, or in the first row that must be placed |
| 3. `max-height` of the area | for 2, and on pages that hold only notes |
| 4. `orphans`, `widows`, `avoid` in the flow and in notes | for 1 and 2, only at the top of the page, as today |
| 5. Notes in one piece | when a note does not fit whole under its call and may be split |

#### Pages that begin with notes left over

- Text without calls goes on above them.
- A line with a call waits until the notes before it are done.
- If the flow can place nothing, because the first line has a call that must wait or because its first content is higher than what is left, the page holds only notes, and these may use all of it. GCPM allows that: the maximum counts "unless the page contains only footnotes".
- After such a page, the flow is tried again only when the notes leave **more** room than the last time it was refused. Otherwise a long note would lay out a large cell in vain on each of its pages.
- After the end of the flow, pages go on until the last note is done.

#### Progress

- *A page with notes left over* prints at least one line or slice of the first of them, with `atPageTop` set. The flow may place nothing.
- *A page without* lays out the flow at the top of the page, where today's rule makes it place something. If no height leaves room for its notes, the page is **forced**: the flow ends at the first line with a call, the notes take what is left, with `orphans` and `max-height` given up, and those that cannot begin wait for the next page, with a warning.
- *No growth:* a note joins the list of open notes when its call is printed on an accepted page, once. A set of begun notes sees to that, not the fragment. So what remains of flow and notes shrinks on every page.
- *Nothing lost or doubled:* a note is in exactly one state: its call is not printed yet, it is in the list of open notes with an optional token, or it is finished.
- *Within a page:* at most eight layouts, and one more for a forced page.

### 3. Where a call can stand

| Place | What happens |
|---|---|
| Table cell, split row, rowspan | Calls above the break bring their notes; the others wait with the rest of their cell. A row that may not be split moves whole, with its notes |
| Repeated header or footer | The call is printed on every page, the note once, on the first page that shows the call. A repeated copy is no new reference, and its link leads to the note |
| Table footer | Its notes stand on the first page of the table but have later numbers, as numbers follow the document |
| Float ([0019](0019-floats.md)) | As in the flow. The walk must include `Fragment::$floats`, and floats and text share the same `h`. A float that waits keeps its notes with it |
| Heading, `break-after: avoid` | Moves with the block below, its own notes too |
| Box with `break-inside: avoid` | Moves whole if its text and notes together do not fit. If they do not fit on an empty page, the box is split: 2 comes before 4 |
| List item, caption | Nothing special |
| Page header and footer templates, `content` of margin boxes | Warning; the note's text is printed in place |
| Note inside a note | Warning; the inner note is printed in place, in the outer one |
| A call without visible content, alone in its block | Has no line. The block stands in for it, as `LostAnchors` does for link targets |
| `display: none` | No call, no note, no number |

### 4. The area

`@footnote` inside `@page` styles one box at the bottom of the content area: its margin edge touches the bottom of the page area. Header, footer and margin boxes are outside and do not change.

- **Properties:** margin, border, padding, background, `max-height`. A percentage of `max-height` refers to `H`. `:first`, `:left` and `:right` work as they do for `@page`. The area's width must be the same on all pages, as notes run over pages with their lines kept; other horizontal margins give a warning and the common ones are used, as for page margins today.
- **Default:** a thin rule across the area, a small gap above and below it, and `max-height: 75%`. GCPM lets the user agent choose a maximum, since pages of notes only are "undesirable".
- **Notes are blocks**, stacked in document order. Each is a formatting context of its own, so margins of neighbours do not collapse and floats stay inside. Heights can therefore be added up, and each note is measured once.
- **Inheritance** comes from the element's parent in the document, not from `@footnote`.
- **`footnote-display`:** `block` is supported. `compact` leaves the choice to us, and we choose `block`. `inline` gives a warning and is laid out as `block`. Notes that share lines have no heights that add up; the area would be laid out again for each call that is tried.
- **`footnote-policy`:** with `auto`, the rules above. With `line`, a note is never split at its call; the line moves on instead. With `block`, step 4 uses the top of the paragraph instead of the bottom of the line, if the paragraph began on this page. At the top of a page, both give way. GCPM calls this a forced break; ours drops the margin at the top of the next page, as unforced breaks do.
- **Painting:** the area after the flow, so a high image never covers it. A page with notes only still gets the page's background, so the page loop passes an empty root fragment.

### 5. Changes to contracts

| Type | Change |
|---|---|
| `Box` | none |
| `BreakToken`, `Constraints`, `Fragment` | none |
| `BlockLayout::layoutRoot()` | gets the page's height separately from the room left. Tables compare rows and headers with the *page* (0012), which has not shrunk. Tests showed no loss without this, but rows would be split by another rule on pages with notes |
| `BlockLayout::layoutCell()` | lays out a note; `layoutIndependent()` once 0019 is built |
| new `Layout\Footnotes` | a `WeakMap` from the call's inline box to the note's block box, with policy and place in the document. `BoxBuilder` fills it, `PageSetup` carries it, null without footnotes |
| new `Paged\FootnotePages` | the loop of chapter 2, the list of open notes and the set of begun ones. `PageRenderer::pages()` uses it only if there are footnotes |
| new `Paged\FootnoteArea` | measures and places notes, carries their tokens |

The call is an ordinary inline box, and `LineComposer` records an area for each inline box on a line, also an empty one. That is how the walk finds it. **A document without footnotes** pays one null test per document in the page loop and one test of `float` per element.

0019 fits without change: it needs `$floats` and `$position` in tokens, this needs nothing there. Its rule that a dropped fragment ends its context's page also stays true, as each layout of a page starts with a new `BlockLayout` and new `FloatArea`s.

### 6. Boxes, numbers and links

`float: footnote` turns the element into a block and takes it out of the flow. `BoxBuilder` puts an inline box for `::footnote-call` in its place and one for `::footnote-marker` at the start of the note's first paragraph, so that a note with `<p>` inside does not begin with a line that holds only its number.

- **No break before a call:** in Latin text there is none already, but Chinese and Japanese allow one before a digit. A WORD JOINER before the call prevents it; `LineBreakOpportunities` knows it.
- **The `footnote` counter** counts through the document, in document order. `content` of both pseudo-elements accepts `counter(footnote)` with any list style we support; `symbols()` comes with the last package. The author can change both. The number of a note is fixed when boxes are built, so no layout depends on it.
- **`@page { counter-reset: footnote }`** makes the width of a call depend on its page, and the page on the width. The document is laid out with the numbers of the pass before, until they agree, three times at most. If they never agree, the last numbers are used, with a warning; call and marker always match, as both read the same map. This is the same loop that `target-counter()` needs (task 5.1) and must be the same code.
- **Page count:** the counting pass runs the same loop, so `counter(pages)` includes pages of notes. `target-counter()` to a target in a note gives the page where that target is printed.
- **Links:** the call links to its note, and the marker back to the call. Both use `Box::$id` and `$link` with names that `BoxBuilder` checks against the ids of the document. A continued note is linked on its first page. Inside `<a>`, the call's own link wins.
- **Reading order:** text is written as flow, then notes, then margin boxes, so copied text has the notes at the end of their page. Tagged PDF, once it exists, needs a `Note` element with an id for each note, next to the `Reference` of its call. The map has both.

### 7. Limits

- **`Limits::$maxFootnotes = 10,000`.** A note makes six boxes, about 3 KB, against 0.9 KB for a plain element with text. 100,000 notes, which `$maxElements` allows, would take 285 MB. Above the limit: a `PapyrusException`.
- **Layouts per page:** nine at most, so the worst case is nine times the time of the same flow without notes. Lines are kept between them; cells are laid out again.
- **Many open notes:** kept as a list with an offset, so that a page does not copy those that wait. Adding up stops at the first note that does not fit, and heights are kept as one number per note.
- **Very long notes:** measured once as a whole, then resumed by token like any block. Their lines leave memory with `LineCache`. `$maxPages` counts pages of notes.
- All loops over calls and notes call `Budget::check()`.

### CSS to publish

| Input | Support |
|---|---|
| `float: footnote` | yes, on any element but the root, table parts and `<body>`; those give a warning |
| `::footnote-call`, `::footnote-marker` | inline properties and `content`; other `display` values give a warning |
| `@footnote` | margin, border, padding, background, `max-height`; others give a warning |
| `footnote-policy` | `auto`, `line`, `block` |
| `footnote-display` | `block`, `compact`; `inline` as `block`, with a warning |
| `counter-reset: footnote` in `@page` | yes, in the last package |
| `@footnote { float: bottom }` | accepted, as it is what we do anyway |
| Notes at the end of the document, beside the text or per column | no |

## As built

Floats and restarting page numbers were merged between the design and the code. The method of chapter 2 is unchanged. These parts differ:

| Design | Code | Why |
|---|---|---|
| `Layout\Footnotes`, a `WeakMap` from call to note, in `PageSetup` | `BoxNotes::$footnote` on the call's box holds a `Layout\Footnote`; the root's `PageNeeds` lists all notes | `BoxNotes` came with floats. It survives copies of a box, which a `WeakMap` does not, and costs nothing for boxes without notes |
| A WORD JOINER before the call | `WordSplitter` allows no break before the inline box of a call | The bundled fonts drew it as a wide gap, and it would be in copied text |
| No more than three passes for numbers per page | Five, the limit that `target-counter()` has | It is the same loop |
| The search ends when the first call stays on a page too low for it | It goes on halving, within the same eight layouts | A split row or a float may give up its call at a lower height only. In 450 random documents the notes that begin late without need went from 10 to 6 |
| At most one more layout for a forced page | Up to three | A lower page may move the first call up |
| The note's text in a header, a running element or a nested note is printed in place | Likewise, as inline text after a space | The note is not part of the word before it |
| `layoutCell()` or `layoutIndependent()` lays out a note | `BlockLayout::layoutFootnote()` | Tables in a note need the height of the page |

Not in the design:

- A split note is as high as its lines, not as the room it had, so its last line is at the bottom of the page.
- On a page where the area's margins, borders and padding take more than half, they are left out, with a warning.
- A block that is split before its first line does not count its calls yet (`LostAnchors::of()` with `$isExact`). Without this, a note could stand on the page before its call.
- `symbols()` works wherever a counter style does. A symbol repeated more than 60 times for one number gives a decimal.
- `target-counter(#id, footnote)` to a footnote gives the document's count, also when the numbers start again on each page.
- Inside a note, page breaks, `string-set` and `position: running()` are ignored with a warning.

Memory: a short note takes about 12 KB up to the finished PDF, not 3 KB: 4.6 KB of boxes, and the rest mostly links and their targets. With 128 MB a document of 10,000 notes ends in a `PapyrusException`.

## Alternatives

| Option | Cost |
|---|---|
| Take room for notes line by line inside layout, with a shared account | One layout per page instead of two or three. But every layout mode must know about notes, now and later. In a split row, the second cell's notes take room that the first cell has already used, so rows and floats need a second layout anyway, at every level of nesting. Layout would no longer be free of shared state. The gain is 3% of layout time for the text above and 7% for the table |
| Lay out again until nothing changes | Does not end on 18% of the pages tried, and finds no room on 48% |
| Halve the interval from the start | Ends as well, but takes about seven layouts (calculated) for every full page with notes |
| Always move a note that does not fit to the next page | One layout more, but separates call and note on ordinary pages, against the "done when" of task 5.2 |
| Never split notes | A note higher than a page would be lost or run off it. With `break-inside: avoid`, authors can have it otherwise |
| Repeat a header's note on every page | Useful for "¹ net of VAT", but prints text several times and takes room on each page. Can be added as an option later |
| Give each page the text that fits best over the whole document, as TeX does within a page | Would need several pages at once, against [0004](0004-page-breaking-during-layout.md) |
| A field on `Box` for the note | 16 bytes for each box of every document |
| `inline` notes now | Heights no longer add up; the area is laid out for each candidate. Rare in the reports and invoices Papyrus is for |

## Consequences

- Pages with notes are laid out two or three times. The page loop is the only place that knows, and later layout modes support footnotes without extra work.
- In paragraphs, a page is as full as whole notes allow. In tables it may hold less than possible: all cells of a row stop at the height of the one with the call, and a better height is not looked for once one works. More layouts per page would buy more text.
- On pages of a few lines, or with more notes in one row than the page can hold, notes begin on a later page, with a warning. Rarely, in dense tables, this happens although another height would have worked.
- HTML has a trap we cannot fix: a block element such as `<div class="footnote">` inside `<p>` ends the paragraph. The documentation must show `<span>`.
- Whoever adds a list of fragments beside `children`, as 0019 does, must add it to the walk that finds calls. A test must fail if this is forgotten.
- We would reconsider if a layout mode appears in which content above a given height cannot be separated from content below it, such as balanced columns.

## Test plan

**Named cases**, each a unit test with exact positions:

*One page:* 1. one note, area at the bottom; 2. three notes in order; 3. two calls in one line; 4. area with margin, border, padding, background; 5. no notes, no rule; 6. a call after a Chinese character at the end of a line; 7. marker in a note with `<p>`; 8. styled call and marker; 9. a call with `content: none`, also alone in its block; 10. note with a table, a list and an image.

*Breaks:* 11. last line fits without its note, not with it; 12. the same with a note that can be split; 13. a note of three lines is not split, of four lines is; 14. a note over three pages, with text above it; 15. the same, with a call in the first line after the break; 16. a note higher than the page at the top of the page; 17. more notes in one line than the page holds; 18. notes left at the end of the document; 19. `max-height` with a long note and with many short ones; 20. `orphans` and `widows` in the flow that pull a call back; 21. a heading kept with a paragraph whose first line has a call, and a heading with a call; 22. `avoid` around text whose notes do not fit, and never fit; 23. a forced break right after a call; 24. `footnote-policy` `line` and `block`, in the middle and at the top of a page; 25. an image higher than what a continued note leaves.

*Tables and floats:* 26. calls in two cells of one row; 27. in a split row, on both sides of the break; 28. in a cell with `rowspan`; 29. in a repeated header; 30. in a repeated footer, with a note of 1 and of 10 lines; 31. in a nested table; 32. a header that no longer repeats because the notes leave too little room; 33. in a float beside text; 34. in a float that moves on (33 and 34 with 0019).

*Around the page:* 35. page count with a page of notes only; 36. header, footer and margin boxes unchanged; 37. background on a page of notes only; 38. `:first` with another `max-height`; 39. `target-counter()` to a target in a note; 40. links both ways, from a repeated header, and from a call inside `<a>`; 41. order of extracted text; 42. numbers per page, and a document in which they never settle; 43. each unsupported place in chapter 3 gives its warning and prints the text; 44. PDF/A with notes.

*From the review:* 45. calls in tables with collapsed borders and with each vertical alignment; 46. fixed documents for the pages of dense tables where the search gives up although a height exists, compared with trying every height; 47. a call in a float that splits, on its first and on a later page, in a float dropped by `break-inside: avoid`, and in one followed by `clear`, each also in a cell under a repeated header.

**Generated documents:** `FootnoteFuzzTest`, built like the experiment, on pages from 1 px high. Checks: every word once, no note before its call, a late note only on a forced page, notes in order, no flow over notes unless forced, the document ends. Three deliberate faults were tried in the experiment: counting some calls again, forgetting waiting notes, and accepting pages without room. The checks found all three; the third only after a check for late notes was added, which must therefore stay. For small documents, a second test tries every height and compares.

**Unchanged output:** all PDFs of the test suite and the benchmarks stay byte-identical.

**Speed and memory**, in `composer bench`:

| Shape | Limit |
|---|---|
| Present benchmarks | no measurable change |
| 50 pages of text with 5 notes each | at most 1.25 times the same words without notes, under 128 MB |
| 2,000 table rows with 5 notes per page | at most 1.25 times the same |
| 10,000 notes; 5,000 calls in one line; a note of 400,000 words; a long note before a huge cell; 40 nested tables with notes; nested tables in floats with many notes; pages 20 px high | done, or a Papyrus exception, within 30 s and 128 MB |

## Work packages

Built in this order on one branch, `task/footnotes`. Until package 4 is merged, `float: footnote` keeps its warning. `composer test` and `composer analyse` pass after each. Floats (task 2.3) are not needed first; whichever comes second adds cases 33 and 34.

| # | Package | Done when |
|---|---|---|
| 1 | CSS: `float: footnote`, the two pseudo-elements, `@footnote`, `footnote-policy`, `footnote-display`, default styles. Boxes, `Footnotes` map, document-wide numbers. Behind a switch | Cases 6 to 9 as box trees; documents without footnotes byte-identical |
| 2 | `FootnoteArea`: measure, stack, split, resume. Page height separate in `layoutRoot()` | Cases 1 to 5 and 10 with a fixed list of notes; table tests unchanged |
| 3 | `FootnotePages`: chapter 2, walk, open notes, forced pages | Cases 11 to 32; `FootnoteFuzzTest` with 5,000 documents; comparison with every height |
| 4 | `PageRenderer`: painting, page count, pages of notes only, links, limit, warnings | Cases 35 to 41, 43 and 44; hostile shapes in `composer bench`; then the switch goes |
| 5 | Numbers per page and `symbols()`, on the passes of task 5.1 | Case 42 |
| 6 | Visual references, `css-support.md`, `architecture.md`, a documented example | Pages looked at as images; every row of "CSS to publish" has a test |

## Questions for the reviewer

1. Is there content for which one height for the whole page is not enough: where a call below the limit is printed although it could move, or one above it disappears? Think of rowspans, floats, collapsed borders and vertical alignment.
2. Does the document always end, and is no note forgotten, if the flow is refused on a page and tried again later with another height? The flow's token does not change in between.
3. Is it right that a note is split rather than its line moved, when both are possible under `auto`? GCPM leaves it open. Moving looks better for notes of four to six lines, and leaves a larger gap.
4. Should the note of a repeated table header stand on every page that shows the call?
5. Is a forced page, where a note begins later than its call, better than a page that overflows? GCPM allows the first for `auto` only.
6. Is it worth looking for a better height on pages with tables, at two to five more layouts each? 17% of the pages tried would gain, all with far more calls than usual documents.
7. Can a hostile document use the up to nine layouts per page to pass the time limit in a way that the same document without notes would not?
