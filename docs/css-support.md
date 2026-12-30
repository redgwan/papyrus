# CSS support

What works today. Each entry is exercised by `tests/EndToEnd/CssSupportTest.php` or the other tests; what is not listed has not been verified. Ignored input does not stop rendering: it is reported in `PdfResult::warnings()`.

The results of a sample of web-platform-tests are in [wpt-results.md](wpt-results.md).
The values that Papyrus accepts and ignores for each property, generated from tests on Papyrus itself, are in [css-table.md](css-table.md).

## Properties

| Property | Values |
|---|---|
| `display` | `block`, `inline`, `list-item`, `none`, `table`, `table-row`, `table-cell`, `table-caption` and the other `table-*` values; missing table boxes are added |
| `margin`, `padding` and their sides | lengths, percentages; `auto` margins centre a box with a width; a top margin on `html` moves the content of the first page down |
| `border` and its sides, `border-width`, `border-style`, `border-color` | widths (`thin`, `medium`, `thick`); `none`, `solid`, `dashed`, `dotted`, `double`, `groove`, `ridge`, `inset`, `outset` (shaded in two tones; in a collapsed table `inset` looks like `ridge` and `outset` like `groove`); `hidden` draws no border and, in a collapsed table, wins over the borders next to it; colours |
| `border-radius` and the four `border-*-radius` | circular and elliptical, lengths and percentages; rounds borders, backgrounds and images. Cut edges of split boxes are square; collapsed table borders ignore it |
| `opacity` | numbers and percentages, on blocks, tables, cells and images; the box and its content are composited as one, up to 10 deep and fewer inside transforms (PDF/A limits how deep a viewer goes). Not on inline elements, table rows or cells with collapsed borders (warned) |
| `box-shadow` | up to 16 shadows, outer and `inset`, with offset, blur, spread and colour; vectors, a blur as nested shapes that fade. Cut edges of split boxes have none; none on cells with collapsed borders (warned), table rows or the page background |
| `transform`, `transform-origin` | `translate`, `scale`, `rotate`, `skew` (with their `X` and `Y` forms) and `matrix`, on blocks, tables, cells and images; 3D functions are refused. Layout and page breaks stay as they were; links and anchors move along. A box split over pages transforms each part about its own box; a flattened one is not shown |
| `mix-blend-mode` | the sixteen modes of PDF, from `multiply` to `luminosity`; on the same boxes as `opacity`. Blank paper is no backdrop to blend with |
| `width`, `height`, `min-*`, `max-*` | lengths, percentages; a percentage height counts only inside a block with a set height, not against the page (`html, body { height: 100% }`) or a table cell, nor with `border-box` and percentage padding. Unlike in CSS, a percentage height of 100 % or more counts as `auto` if content follows the box in the same block; for images, barcodes and boxes with `break-inside: avoid` also if content stands before it. A forced break or a negative margin between the two lifts this. It holds in blocks of any height: in a card 200px high, a body of `height: 100%` above a footer is as high as its content. Heights below 100 % are kept, so a box of 95 % between a header and a footer may still run onto a further page. For a box that fills the page between the two, write `height: calc(100% - 100px)`, with their height in place of 100px |
| `box-sizing` | `content-box`, `border-box` |
| `color`, `background-color` | colours |
| `background-image` | `none`, `url()` to PNG, JPEG or SVG, `linear-gradient()`, `radial-gradient()` and their repeating forms (as vectors, up to 100 colour stops); up to 8 layers. On `body`, `html` and `@page` it covers the whole page, margins included, on every page |
| `background-size`, `background-position`, `background-repeat` | all values except `space` and `round` |
| `background-origin`, `background-clip` | `border-box`, `padding-box`, `content-box` |
| `background-attachment` | `scroll` only; `fixed` and `local` give a warning and act as `scroll` |
| `background` | the shorthand for all of these |
| `font` | style, weight, size, line height and family |
| `font-family` | bundled `serif`, `sans-serif` (default), `monospace`; own fonts through `@font-face` or `Document::font()` |
| `font-size` | lengths, percentages, `xx-small` to `xxx-large`, `smaller`, `larger` |
| `font-weight` | numbers, `normal`, `bold`, `bolder`, `lighter` |
| `font-style` | `normal`, `italic`; `oblique` is drawn as italic. An angle after `oblique` is not supported: the declaration is ignored with a warning, in `font` too |
| `line-height` | `normal` (ascent + descent + line gap of the fonts on the line; percentage `vertical-align` takes it as 1.2 × font size), number, length, percentage |
| `vertical-align` | `baseline`, `sub`, `super`, lengths; in table cells `baseline`, `top`, `middle`, `bottom` |
| `table-layout` | `auto`, `fixed` (needs a `width`) |
| `border-collapse` | `separate`, `collapse`, with the conflict rules of CSS 2.2 |
| `border-spacing` | one or two lengths |
| `caption-side` | `top`, `bottom` |
| `empty-cells` | `show`, `hide` |
| `text-align` | `left`, `right`, `start` (initial), `end`, `center`, `justify` |
| `direction` | `ltr`, `rtl`. Text of either direction is reordered line by line; a list's padding and markers, the edges of inline boxes and narrow blocks move to the side the direction gives. `all` leaves it alone |
| `unicode-bidi` | `normal`, `embed`, `isolate`, `bidi-override`, `isolate-override`, `plaintext` |
| `margin-block`, `padding-block`, `border-block` and their `-start`, `-end`, `-width`, `-style`, `-color` forms | as their physical properties; block start is the top |
| `margin-inline`, `padding-inline`, `border-inline` and their `-start`, `-end`, `-width`, `-style`, `-color` forms | as their physical properties; start is the side the `direction` gives. One of these and its physical side cascade as one property |
| `text-indent`, `letter-spacing` | lengths |
| `text-decoration`, `text-decoration-line` | `underline`, `overline`, `line-through`; `blink` is accepted and acts as `none`, without a warning |
| `text-transform` | `uppercase`, `lowercase`, `capitalize` |
| `white-space` | `normal`, `nowrap`, `pre`, `pre-wrap`, `pre-line` |
| `overflow-wrap`, `word-wrap` | `break-word`, `anywhere` |
| `word-break` | `normal`, `break-all` (next to Chinese, Japanese or Korean text it breaks between any letters; in other text only a word too long for its line is broken), `keep-all` (no break between such letters, so Korean breaks at spaces), `break-word` |
| `line-break` | `auto` (as `strict`, but a line may start with a wave dash), `loose`, `normal`, `strict`, `anywhere` |
| `visibility` | `visible`, `hidden` |
| `list-style`, `list-style-type` | `none`, `disc`, `circle`, `square`, `decimal`, `decimal-leading-zero`, `lower-alpha`, `upper-alpha`, `lower-latin`, `upper-latin`, `lower-roman`, `upper-roman`, `lower-greek`, `bengali`, `arabic-indic`, `persian`, `hebrew` (1 to 10999), `devanagari`, `gurmukhi`, `gujarati`, `oriya`, `tamil`, `telugu`, `kannada`, `malayalam`; the same names in `counter()`, `counters()` and `target-counter()` |
| `content` | strings, `attr()`, quote keywords, `counter()`, `counters()`, `target-counter()`, `target-counters()`, `target-text()`; see [Counters and references](#counters-and-references) |
| `counter-reset`, `counter-increment`, `counter-set` | names with whole numbers |
| `string-set` | strings, `attr()`, `counter()`, `counters()`, `content(text\|before\|after\|first-letter)` |
| `position` | `static`, `running(name)` |
| `break-before`, `break-after` | `auto`, `avoid`, `page`, `always`; `left`, `right`, `recto`, `verso` and `all` break like `page`; `avoid-page` acts as `avoid`; `column` and `avoid-column` act as `auto`, without a warning, as there are no columns. `page-break-before` and `page-break-after` take only `auto`, `always`, `avoid`, `left` and `right`; other values are ignored with a warning |
| `break-inside` | `auto`, `avoid`; `avoid-page` acts as `avoid` and `avoid-column` as `auto`. `page-break-inside` takes only `auto` and `avoid` |
| `orphans`, `widows` | positive integers |
| `all`, custom properties | `var()` with fallbacks |

All properties accept `inherit`, `initial`, `unset` and `revert`, and `!important`.

## Right-to-left scripts

Arabic, Urdu, Persian and Hebrew are shaped with the font's own rules. Noto Naskh Arabic and Noto Sans Hebrew are used where the chosen font has no glyph; Noto Nastaliq Urdu is bundled for `font-family: "Noto Nastaliq Urdu"`. `letter-spacing` does not apply to Arabic letters. Limits of this version: letters do not join across the edge of an element or where `overflow-wrap` cuts a word; a paragraph with right-to-left text holds at most 200,000 characters.

## Values

| Kind | Supported |
|---|---|
| Units | `px`, `pt`, `pc`, `in`, `cm`, `mm`, `q`, `em`, `rem`, `ex` and `ch` (half an em), `vw`, `vh`, `vmin`, `vmax`, `%` |
| Functions | `calc()`, `min()`, `max()`, `clamp()`, `var()` |
| Colours | names, `#rgb`, `#rrggbbaa`, `rgb()`, `rgba()`, `hsl()`, `hwb()`, `lab()`, `lch()`, `oklab()`, `oklch()`, `transparent`, `currentcolor` |

## Selectors

| Kind | Supported |
|---|---|
| Simple | type, `*`, `.class`, `#id`, attribute selectors (`=`, `~=`, `^=`, `$=`, `*=`, `\|=`) |
| Combinators | descendant, `>`, `+`, `~`, lists, CSS nesting with `&` |
| Pseudo-classes | `:root`, `:empty`, `:link`, `:any-link`, `:first-child`, `:last-child`, `:only-child`, `:first-of-type`, `:last-of-type`, `:only-of-type`, `:nth-child()`, `:nth-last-child()`, `:nth-of-type()`, `:nth-last-of-type()`, `:not()`, `:is()`, `:where()`, `:has()` |
| Pseudo-elements | `::before`, `::after` |

`:hover`, `:focus`, `::selection` and other screen-only selectors never match and are not reported.

A selector that counts positions many times among tens of thousands of siblings, or tests very long attributes over and over, is ignored with a warning.

## At-rules

| Rule | Supported |
|---|---|
| `@media` | `print`, `screen` (never matches), size features such as `min-width` |
| `@layer` | yes |
| `@font-face` | TrueType and OpenType files (`.ttf`, `.otf`), and collections (`.ttc`, `.otc`) with the face as a fragment of the URL, by number from 0 or by PostScript name: `url(cjk.ttc#2)`, `url(cjk.ttc#NotoSansCJKsc-Regular)`; see the limits below |
| `@page` | `size`, `margin`, `:first`, `:left`, `:right` |
| Margin boxes | all sixteen, with `counter(page)` and `counter(pages)` in any list style, `string()` and `element()` |

Every page has the same content width, so left and right margins must have the same sum.

## Chinese, Japanese and Korean

No font for these scripts is bundled, as one is larger than the package may be. Supply one with `@font-face` or `Document::font()`, whose last argument chooses the face of a collection; without one, each character that cannot be drawn is reported (`No font has a glyph for U+4E2D`). Only the glyphs used are written to the PDF. Variable fonts with CFF outlines (CFF2) cannot be used.

Lines break by [UAX #14](https://www.unicode.org/reports/tr14/), so punctuation does not start or end a line where it may not (kinsoku). A justified line also widens the gaps between Chinese and Japanese characters. Not supported: that widening on lines with right-to-left text, a line end in the HTML source between two of these characters (Hangul excepted) is removed only within one text, not where an element starts or ends there, which leaves a space, variation sequences do not choose another glyph, punctuation does not hang, and there is no vertical writing.

The limits on fonts from collections, with `memory_limit` at 128 MB:

- The faces used in one document may have 52 MB together, wherever they come from. A face beyond that is reported (`the fonts of this document would take too much memory`) and another font is used.
- Through `@font-face`, `Limits::$maxFontBytes` (50 MiB) applies as well, as with `url(cjk.ttc#2)`: it counts the faces named in a collection file, but all of a `data:` URL, and every other font file whole.
- Noto Sans CJK regular and bold are 33 MB, and Noto Serif CJK regular and bold 50 MB: both pairs load. A third face of Noto CJK does not fit beside the serif pair; beside the sans pair, one face of up to 18 MB would.

A justified line of Chinese or Japanese costs more memory than other text: one paragraph of 300,000 characters needs more than 128 MB and ends in a `PapyrusException`, while 100,000 take 64 MB, and 300,000 in ordinary paragraphs 52 MB.

Korean text breaks between any two syllables, also without styles; `word-break: keep-all` breaks at spaces only, as before.

## HTML

| Kind | Elements and attributes |
|---|---|
| Blocks | `address`, `article`, `aside`, `blockquote`, `center`, `dd`, `details`, `dialog` (when open), `div`, `dl`, `dt`, `fieldset`, `figcaption`, `figure`, `footer`, `form`, `h1`–`h6` (bookmarks), `header`, `hgroup`, `hr`, `main`, `menu`, `nav`, `p`, `pre`, `search`, `section`, `summary` |
| Lists | `ul`, `ol` (`start`, `reversed`, `type`), `li` (`value`) |
| Text | `a` (web, `mailto`, `tel`, `#id` links), `b`, `strong`, `i`, `em`, `cite`, `var`, `dfn`, `u`, `ins`, `s`, `del`, `strike`, `small`, `big`, `sub`, `sup`, `mark`, `code`, `kbd`, `samp`, `br`, `wbr`, `font` |
| Tables | `table` (`border`, `cellpadding`, `cellspacing`, `width`, `height`, `align`, `bgcolor`), `caption`, `colgroup`, `col` (`span`, `width`), `thead`, `tbody`, `tfoot`, `tr`, `td`, `th` (`colspan`, `rowspan`, `width`, `height`, `align`, `valign`, `bgcolor`, `nowrap`) |
| Images | `img` with PNG or JPEG from a `data:` URL or a file under the base directory; `width`, `height` |
| Direction | `dir` (`ltr`, `rtl`, `auto`), `bdi`, `bdo` |
| Language | `lang`, inherited: a font's forms for that language are used in Bangla, Arabic-script, Hebrew and right-to-left text; other Latin, Greek and Cyrillic text is not affected |
| Barcodes | `barcode` with `type` (`qr`, `code128`, `ean13`), `value`, `error` for QR (`L`, `M`, `Q`, `H`, default `M`), `text` to print the value under `code128` and `ean13`, and `alt` for a value that cannot be drawn; sized and coloured with CSS `width`, `height`, `color`; drawn as vectors, a QR code stays square; close it with `</barcode>`, as HTML ignores `/>` |
| Other | `style`, `link rel="stylesheet"` (a `data:` URL or a file named `.css`), `style=""`, `hidden`, `align`, `bgcolor` |

## Tables across pages

- `thead` and `tfoot` repeat on every page if each is at most a quarter of the page high. `break-inside: auto` on them turns this off. The footer stands right under the last row of the page.
- A row up to half a page high moves to the next page as a whole. Higher rows, and rows inside a `rowspan`, are split when they do not fit. `break-inside: avoid` moves a row or row group that does not fit to the next page, even if it is higher than a page and is split there. It stays if only rows tied to it stand above it on the page, or if it contains a forced break.
- `break-before`, `break-after` and `break-inside` work on rows and row groups.
- Links and bookmarks lead to the first copy of a repeated header.

Differences from browsers: a table's `height` is shared equally, not in proportion, among the rows between header and footer that have cells and no set height. The `height` of a row group counts only if the whole group is on one page, and not for a group without rows. Top padding higher than the page ends with the page. Percentage heights of rows and cells count as `auto`. The background image of a row is placed in each cell separately if the cells are not adjacent or one spans several rows. If a table is too wide, words are broken only as far as `overflow-wrap` allows, and then only as much as needed. The attributes `rules` and `frame` have no effect. The tables of a document may have a million rows times columns together (`Limits::$maxTableSlots`).

`direction: rtl` on a table (or `dir="rtl"` on it or around it) puts its first column on the right; widths, spans, borders, repeated headers and captions follow, and of two equal collapsed borders the one further to the start wins. On a row, row group or cell it changes only the text inside. A table stands where the direction of the block around it puts it.

## Counters and references

- Counters follow CSS Lists 3. The `list-item` counter follows the list markers, with `start`, `reversed` and `value`; CSS cannot reset, increment or set it.
- `counter(page)` and `counter(pages)` work in margin boxes only, and margin boxes know no other counter. To show a chapter number there, put it in a `string-set`.
- `target-counter()` and `target-text()` take `attr(href)` or a `"#id"` address inside the document. `target-counter(…, page)` is the number that `counter(page)` shows on the page where the target starts. The document is laid out again until these numbers stay the same, at most five times; if they never do, a warning says so.
- A target's counters are read after its `::before`. `target-text()` takes `content` (the default), `before`, `after` or `first-letter`.
- `string(name, first|start|last|first-except)` and `element(name, …)` show what was set on the page, or else what was last set before it. `element()` must be the whole `content` of its margin box. An element with `position: running()` leaves the flow and belongs to the page of what follows it.
- `Document::tableOfContents(depth)` lists the headings with links and page numbers, in place of a `<toc>` element or else at the start on pages of its own. Style it with `.papyrus-toc`, `.papyrus-toc-title`, `.papyrus-toc-page` and `.papyrus-toc-level-1` to `-6`; `data-toc="none"` leaves a heading out.
- Headers and footers given to `header()` and `footer()` cannot use `target-counter(…, page)`, `string-set` or running elements.

## SVG

`<img>` and `background-image` with an SVG file or `data:` URL, and `<svg>` written in the HTML, are drawn as vectors; their text is real text ([ADR 0026](adr/0026-svg.md)). Each distinct picture is stored once in the PDF. Nothing is loaded from inside an SVG.

| What | Supported |
|---|---|
| Size | `width`, `height`, `viewBox`, `preserveAspectRatio`, CSS `width`, `height` and `max-width`. An `<img>` or `<svg>` with only a `viewBox` fills the width; such a background is made to fit |
| Elements | `svg` (nested too), `g`, `a` (drawn, not clickable), `switch`, `defs`, `use` and `symbol` (same document; inline SVG may refer to another `<svg>` of the page), `title`, `desc`, `path`, `rect`, `circle`, `ellipse`, `line`, `polyline`, `polygon`, `text`, `tspan`, `linearGradient`, `radialGradient`, `clipPath`, `image` (PNG and JPEG `data:` URLs) |
| Text | `x`, `y`, `dx`, `dy` (the first value of each), `text-anchor`, `direction`, `dominant-baseline`, `font` and its family, size, weight and style; filled with one colour; shaped and ordered as in HTML |
| Properties | `fill`, `stroke`, `fill-rule`, `clip-rule`, `clip-path`, `stroke-width`, `-linecap`, `-linejoin`, `-miterlimit`, `-dasharray`, `-dashoffset`, `opacity`, `fill-opacity`, `stroke-opacity`, `stop-color`, `stop-opacity`, `color`, `display`, `visibility`, `transform`, `overflow: visible` on a nested `svg` |
| Styles | attributes, `style=""` and `<style>`, with print as the medium. In an SVG file, selectors of types, classes, ids and `*`, with descendant and `>` combinators. The page's style sheets apply to inline SVG; `color` and the font are inherited from the HTML around it, `fill` and `stroke` set on HTML elements are not. No `var()` |
| Not supported | scripts, animation, filters, masks, patterns, markers, `foreignObject`, `textPath`, external references, `transform-origin`, `vector-effect`, `paint-order`, `letter-spacing`, `word-spacing`, `text-decoration`, `rotate` and `textLength` on text, gradients on text (one of their colours is used), strokes on text, text in clip paths (the clip path is left out), different `clip-rule`s in one clip path, `baseline-shift`, `alignment-baseline`, `writing-mode`, `font-variant`, `font-stretch`, `text-transform`, `mix-blend-mode`, `isolation`, geometry such as `width` or `rx` set in CSS on elements inside, `calc()` and viewport units |

A file with a `width` and a `height` but no `viewBox` is scaled with its box. A picture is drawn once, not again for each box it is shown in: a file without a `viewBox` that lacks either size is not resized to its box, percentages inside it refer to 300 x 150 where a size is missing (warned), and percentage `width` and `height` of its own count as absent. An inline `<svg>` without a `viewBox` is a window on its content, sized by CSS or else its attributes. A `clip-path` on the outer `<svg>` is measured in the units of its `viewBox`, where browsers measure in CSS pixels. A `transform` on the root of a file without `width` and `height` moves in units of the `viewBox`. `systemLanguage` is read as for a reader of English. The focal point of a radial gradient outside its circle is moved just inside it, as SVG 1.1 says, where browsers that follow SVG 2 paint a cone. Gradients with transparent stops in a stroke take the average of their opacity. The limits are `Limits::$maxSvg…` and `$maxTotalSvg…`.

## Ignored with a warning

| Input | What happens |
|---|---|
| `float`, `clear`, `position` other than `static` and `running()`, `top`, `z-index`, `overflow`, `text-shadow`, `word-spacing`, `font-variant`, `hyphens`, `tab-size`, `column-count`, `flex-direction`, `gap`, `quotes`, `text-overflow` | the declaration is dropped |
| `display: flex`, `grid`, `flow-root` | laid out as a block |
| `display: inline-block`, `inline-flex`, `inline-grid`, `contents` | laid out inline |
| `display: inline-table` | laid out as a table on a line of its own |
| Tables wider than the page | laid out as narrow as possible; the rest is cut off |
| `visibility: collapse` | treated as `hidden` |
| `vertical-align: top`, `middle`, `bottom`, `text-top`, `text-bottom` on an inline element, such as `span` | warned, and treated as `baseline`. On a block (`p`, `div`) they are kept and do nothing, as in CSS, without a warning. In a table cell only `top`, `middle` and `bottom` take effect; `text-top`, `text-bottom`, `sub`, `super` and lengths act as `baseline` without a warning |
| `revert-layer` | treated as `revert` |
| `min()`, `max()`, `clamp()` mixing lengths and percentages; `color-mix()`; `counter(page)` outside margin boxes | the value is dropped |
| `::first-line`, `::first-letter`, `::marker` | the rule is dropped |
| `@supports`, `@container`, `@keyframes`, `@import`, `@page :blank` | the rule is dropped |
| `marks`, `bleed`, `size` on `@page :first`, `:left`, `:right` | the declaration is dropped |
| `math`, `iframe`, `embed`, `input`, `select` | not shown |
| Parts of an SVG listed as not supported above | the part is left out, the rest is drawn |
| `video`, `audio`, `canvas`, `object`, `textarea`, `button`, `progress`, `meter` | only their content is shown |
| GIF and other image formats, remote images | the `alt` text is shown |
| Relative links without `Document::baseUrl()` | the link is dropped |

Screen-only properties (`cursor`, `transition`, `animation`, `outline`, `user-select`, `pointer-events`, `scroll-*`, `will-change`, vendor-prefixed) are dropped without a warning.
