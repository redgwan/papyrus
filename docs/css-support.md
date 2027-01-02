# CSS support

What works today. Each entry is exercised by `tests/EndToEnd/CssSupportTest.php` or the other tests; what is not listed has not been verified. Ignored input does not stop rendering: it is reported in `PdfResult::warnings()`.

The results of a sample of web-platform-tests are in [wpt-results.md](wpt-results.md).
The values that Papyrus accepts and ignores for each property, generated from tests on Papyrus itself, are in [css-table.md](css-table.md).

## Properties

| Property | Values |
|---|---|
| `display` | `block`, `inline`, `list-item`, `none`, `table`, `table-row`, `table-cell`, `table-caption` and the other `table-*` values, `flow-root`; missing table boxes are added |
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
| `image-orientation` | not supported. Pictures are always turned as their EXIF data says, which is the initial value `from-image`; `none` is ignored with a warning |
| `background-image` | `none`, `url()` to PNG or JPEG, `linear-gradient()`, `radial-gradient()` and their repeating forms (as vectors, up to 100 colour stops); up to 8 layers. On `body`, `html` and `@page` it covers the whole page, margins included, on every page |
| `background-size`, `background-position`, `background-repeat` | all values except `space` and `round` |
| `background-origin`, `background-clip` | `border-box`, `padding-box`, `content-box` |
| `object-fit`, `object-position` | on `img` (PNG and JPEG): `fill`, `contain`, `cover`, `none`, `scale-down`; the position takes the forms of `background-position` with one, two or four values (three are rejected, as in browsers). The picture is fitted to the content box and clipped to it, along the curves of a rounded frame; a square frame is clipped only where the picture sticks out. Padding, border and background stay visible. Neither is inherited. Other values warn |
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
| `text-align` | `left`, `right`, `start` (initial), `end`, `center`, `justify`; `-webkit-left`, `-webkit-right` and `-webkit-center`, which place blocks too, as `align` does (see [HTML](#html)) |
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
| `list-style`, `list-style-type` | `none`, `disc`, `circle`, `square`, `decimal`, `decimal-leading-zero`, `lower-alpha`, `upper-alpha`, `lower-latin`, `upper-latin`, `lower-roman`, `upper-roman`, `lower-greek`, `bengali`, `arabic-indic`, `persian`, `hebrew` (1 to 10999), `devanagari`, `gurmukhi`, `gujarati`, `oriya`, `tamil`, `telugu`, `kannada`, `malayalam`, and the letter styles of [Letters and signs of other scripts](#letters-and-signs-of-other-scripts); the same names in `counter()`, `counters()` and `target-counter()` |
| `content` | strings, `attr()`, quote keywords, `counter()`, `counters()`, `target-counter()`, `target-counters()`, `target-text()`; see [Counters and references](#counters-and-references) |
| `counter-reset`, `counter-increment`, `counter-set` | names with whole numbers; `page` counts pages, see [Page numbers](#page-numbers) |
| `string-set` | strings, `attr()`, `counter()`, `counters()`, `content(text\|before\|after\|first-letter)` |
| `float` | `left`, `right`, `none`, `inline-start`, `inline-end`; see [Floats](#floats) |
| `clear` | `left`, `right`, `both`, `none`, `inline-start`, `inline-end`; on blocks, tables, floats and `br` |
| `overflow` | `visible`; `hidden`, `auto`, `scroll` contain floats and keep the box beside those before it, but cut nothing off; that is warned about when the box also has a `width`, `height` or `max-height` |
| `position` | `static`, `running(name)` |
| `break-before`, `break-after` | `auto`, `avoid`, `page`, `always`; `left`, `right`, `recto`, `verso` and `all` break like `page`; `avoid-page` acts as `avoid`; `column` and `avoid-column` act as `auto`, without a warning, as there are no columns. `page-break-before` and `page-break-after` take only `auto`, `always`, `avoid`, `left` and `right`; other values are ignored with a warning |
| `break-inside` | `auto`, `avoid`; `avoid-page` acts as `avoid` and `avoid-column` as `auto`. `page-break-inside` takes only `auto` and `avoid` |
| `orphans`, `widows` | positive integers |
| `all`, custom properties | `var()` with fallbacks |

All properties accept `inherit`, `initial`, `unset` and `revert`, and `!important`.

## Floats

Any element but the root may float: text, images, tables, and floats in floats, lists, table cells, running elements, headers and footers. `<img align="left">` with `hspace` and `vspace`, `<table align="right">` and `<br clear="all">` work too. Text, tables, rules (`hr`) and boxes with `display: flow-root` stand beside floats or go below them, in both directions of text. Negative margins work, so columns can be made with them.

Across pages:

- A float that does not fit is split between its lines or rows, and what is left stands at the top of the next page. An image, or a float with `break-inside: avoid`, moves there whole; text goes on in the room it leaves, and later floats wait for it.
- A box with `clear` goes below the end of the float, on whichever page that is.

The marker of a list item stays where it is beside a float in that item, and moves over for a float that began before the item.

When you update from a version without floats, three things change in documents that ignored them before:

- `float`, `clear`, `<img align>` and `<table align="left">` or `"right"` now take effect. `float: none` turns one off.
- Margins no longer collapse through a box with `overflow: hidden`, `auto` or `scroll`: the top margin of its first child and the bottom margin of its last stay inside it, as in browsers. So it can be higher than before. `overflow: visible` brings back the old height.
- A rule (`hr`) is shorter beside a float.
- An image higher than a page starts at the top of one and runs off its end.
- The page end may cut the bottom margin of a float.
- `break-before` and `break-after` on a float are ignored (warned). Forced breaks inside a float act on the float alone.

Differences from Chromium: a table or `flow-root` box without a width goes below a float if its narrowest content does not fit beside it. Beside a float its percentages, such as `max-width: 50%`, refer to the room there and not to the container. `shape-outside` and `float: footnote` are not supported.

## Right-to-left scripts

Arabic, Urdu, Persian and Hebrew are shaped with the font's own rules. Noto Naskh Arabic and Noto Sans Hebrew are used where the chosen font has no glyph; Noto Nastaliq Urdu is bundled for `font-family: "Noto Nastaliq Urdu"`. `letter-spacing` does not apply to Arabic letters. Limits of this version: letters do not join across the edge of an element (except around a `::first-letter`) or where `overflow-wrap` cuts a word; a paragraph with right-to-left text holds at most 200,000 characters.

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
| Pseudo-elements | `::before`, `::after`, `::first-letter` (see [First letters and drop caps](#first-letters-and-drop-caps)) |

`:hover`, `:focus`, `::selection` and other screen-only selectors never match and are not reported.

## At-rules

| Rule | Supported |
|---|---|
| `@media` | `print`, `screen` (never matches), size features such as `min-width` |
| `@layer` | yes |
| `@font-face` | TrueType and OpenType files (`.ttf`, `.otf`), and collections (`.ttc`, `.otc`) with the face as a fragment of the URL, by number from 0 or by PostScript name: `url(cjk.ttc#2)`, `url(cjk.ttc#NotoSansCJKsc-Regular)`; see the limits below |
| `@page` | `size`, `margin`, `:first`, `:left`, `:right`, and `counter-reset`, `counter-increment`, `counter-set` for the [page counter](#page-numbers) |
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
| Images | `img` with PNG or JPEG from a `data:` URL or a file under the base directory; `width`, `height`, `object-fit`, `object-position`. See [Photos](#photos) |
| Direction | `dir` (`ltr`, `rtl`, `auto`), `bdi`, `bdo` |
| Language | `lang`, inherited: a font's forms for that language are used in Bangla, Arabic-script, Hebrew and right-to-left text; other Latin, Greek and Cyrillic text is not affected |
| Barcodes | `barcode` with `type` (`qr`, `code128`, `ean13`), `value`, `error` for QR (`L`, `M`, `Q`, `H`, default `M`), `text` to print the value under `code128` and `ean13`, and `alt` for a value that cannot be drawn; sized and coloured with CSS `width`, `height`, `color`; drawn as vectors, a QR code stays square; close it with `</barcode>`, as HTML ignores `/>` |
| Other | `style`, `link rel="stylesheet"` (a `data:` URL or a file named `.css`), `style=""`, `hidden`, `align`, `bgcolor` |

The `align` attribute works as in Chromium. On `div`, `p` and the parts of a table, `left`, `right` and `center` (also written `middle`) align text and place the blocks, images and tables inside; `<center>` does the same. On `h1` to `h6` they align text only. This ends at a `table` inside, whose cells begin at the start again, while the CSS property `text-align` goes on into tables. On a `caption` only `top` and `bottom` count.

HTML is always read in standards mode, also without a doctype. Browsers use an older mode there, in which a `table` does not take over the `text-align` of what is around it. Write `table { text-align: start }` to get that.

## Photos

This holds for `img`, background images and watermarks.

- A JPEG is turned or mirrored by its EXIF orientation, as in browsers. Its width and height are those of the upright picture, also in layout. A PNG is turned by an `eXIf` chunk that stands before its pixels, as in Chromium. Turning does not decode or recompress the picture (a PNG with transparency or interlacing is decoded anyway). EXIF data that cannot be read counts as none.
- The resolution in EXIF data is ignored: one picture pixel is one CSS pixel. Chromium shows a picture whose EXIF data gives, say, 144 dpi and half its pixel size at half the size.
- A CMYK or YCCK JPEG is read as browsers read it, with or without the Adobe marker: the numbers in the file count as Photoshop writes them, 0 for full ink. A CMYK JPEG written with 0 for no ink therefore comes out as a negative, as in a browser. The picture stays CMYK in the PDF, so each viewer and printer turns it into its own colours. These can differ clearly from a browser's, which converts CMYK in a simple way: a pure cyan, for example, is noticeably darker in Poppler than in Chromium.
- A colour profile inside a picture is ignored.
- PDF/A output is RGB, so a CMYK picture is left out, with a warning.

## Tables across pages

- `thead` and `tfoot` repeat on every page if each is at most a quarter of the page high. `break-inside: auto` on them turns this off. The footer stands right under the last row of the page.
- A row up to half a page high moves to the next page as a whole. Higher rows, and rows inside a `rowspan`, are split when they do not fit. `break-inside: avoid` moves a row or row group that does not fit to the next page, even if it is higher than a page and is split there. It stays if only rows tied to it stand above it on the page, or if it contains a forced break.
- `break-before`, `break-after` and `break-inside` work on rows and row groups.
- Links and bookmarks lead to the first copy of a repeated header.

Differences from browsers: a table's `height` is shared equally, not in proportion, among the rows between header and footer that have cells and no set height. The `height` of a row group counts only if the whole group is on one page, and not for a group without rows. Top padding higher than the page ends with the page. Percentage heights of rows and cells count as `auto`. The background image of a row is placed in each cell separately if the cells are not adjacent or one spans several rows. If a table is too wide, words are broken only as far as `overflow-wrap` allows, and then only as much as needed. A table in a cell never gets narrower than its `width` in pixels, within its `min-width` and `max-width`, as in browsers. The attributes `rules` and `frame` have no effect. The tables of a document may have a million rows times columns together (`Limits::$maxTableSlots`).

`direction: rtl` on a table (or `dir="rtl"` on it or around it) puts its first column on the right; widths, spans, borders, repeated headers and captions follow, and of two equal collapsed borders the one further to the start wins. On a row, row group or cell it changes only the text inside. A table stands where the direction of the block around it puts it.

## Letters and signs of other scripts

Each script has its digits (`bengali`, `devanagari` …) and, as Latin has `lower-alpha`, its letters. The letter styles count like CSS `alphabetic`: after the last letter come pairs (কক, কখ …), and zero and negative numbers are decimals. A list marker ends in a full stop, whatever suffix the W3C style has, and takes no other prefix or suffix.

Vowels suit short lists (up to 11 entries in Bangla), consonants long ones and appendices. The usual letter row of a language is its consonants: in Bangla, `bengali-consonants`.

A script has one row of each kind, the one usual in print. The W3C styles that nearly repeat another row are left out on purpose: `bangla` (use `bengali-consonants`), `hindi` (`devanagari-consonants`), `gujarati-alpha` (`gujarati-consonants`), `kannada-alpha` (`kannada-vowels`, `kannada-consonants`), `malayalam-alpha` (`malayalam-consonants`), `odia` (`oriya-consonants`) and `telugu-alpha` (`telugu-consonants`). Such a name is an unknown style: `list-style-type` ignores it with a warning, and `counter()`, `counters()`, `target-counter()` and margin boxes warn and write decimals.

Names that the W3C note [Ready-made Counter Styles](https://www.w3.org/TR/predefined-counter-styles/) or CSS Counter Styles 3 define carry their symbols unchanged. The names ending in `-vowels` and `-consonants`, `arabic-alphabetic` and `upper-greek` are Papyrus's own. "CLDR" is the list of index characters of Unicode CLDR 48 for the language.

Fonts for Latin, Greek, Cyrillic, Bangla, Devanagari, Arabic, Urdu and Hebrew are bundled. The other scripts need a font given with `font()`.

Only the Bangla rows were checked by a reader; the others may hold mistakes. Belarusian, Bulgarian, Macedonian and Serbian rows of the W3C note are not offered.

| Name | Letters | Count | Source and choice |
|---|---|---:|---|
| `bengali-vowels` | অ আ ই … ঔ | 11 | Own; CLDR `bn`. With ঋ; without ৠ ঌ ৡ, and without অং অঃ. Checked by a reader |
| `bengali-consonants` | ক খ গ … হ | 32 | Own; CLDR `bn`, with ঙ and ঞ added. With ণ; without ক্ষ ড় ঢ় য় ৎ ং ঃ ঁ. Checked by a reader |
| `devanagari-vowels` | अ आ इ … औ | 11 | Own; CLDR `hi`. Without ऌ ऍ ऑ अं अः |
| `devanagari-consonants` | क ख ग … ह | 33 | W3C note (its `hindi`); use it for Hindi and Nepali. Without ळ क्ष त्र ज्ञ |
| `marathi` | क ख ग … ळ | 34 | W3C note; with ळ |
| `gujarati-vowels` | અ આ ઇ … ઔ | 11 | Own; CLDR `gu`, without અં અઃ ઍ ઑ |
| `gujarati-consonants` | ક ખ ગ … ળ | 34 | W3C note (its `gujarati-alpha`) |
| `gurmukhi-vowels` | ਅ ਆ ਇ … ਔ | 10 | Own; independent vowels in Unicode chart order |
| `punjabi` | ੳ ਅ ੲ … ੜ | 35 | W3C note; the consonant row as print has it, with the vowel carriers first |
| `kannada-vowels` | ಅ ಆ ಇ … ಔ | 13 | Own; CLDR `kn`, without ೠ ಌ ೡ |
| `kannada-consonants` | ಕ ಖ ಗ … ಳ | 34 | Own; CLDR `kn`, without ಱ ೞ |
| `malayalam-vowels` | അ ആ ഇ … ഔ | 13 | Own; CLDR `ml` |
| `malayalam-consonants` | ക ഖ ഗ … റ | 36 | Own; CLDR `ml`, without chillu letters |
| `oriya-vowels` | ଅ ଆ ଇ … ଔ | 11 | Own; CLDR `or` |
| `oriya-consonants` | କ ଖ ଗ … ହ | 35 | Own; CLDR `or`, without କ୍ଷ; with ୟ ୱ ଳ; without ଡ଼ ଢ଼ |
| `tamil-vowels` | அ ஆ இ … ஔ | 12 | Own; CLDR `ta`, without ஃ |
| `tamil-consonants` | க ங ச … ன | 18 | Own; CLDR `ta`, without the Grantha letters ஜ ஷ ஸ ஹ |
| `telugu-vowels` | అ ఆ ఇ … ఔ | 13 | Own; CLDR `te`, without ౠ |
| `telugu-consonants` | క ఖ గ … ళ | 34 | Own; CLDR `te`, without ఱ |
| `arabic-alphabetic` | ا ب ت … ي | 28 | Own; CLDR `ar`, heh written with a joiner (ه‍) as the W3C styles do |
| `arabic-abjad`, `maghrebi-abjad` | ا ب ج د … | 28 | W3C note |
| `persian-alphabetic`, `persian-abjad` | ا ب پ … / ا ب ج … | 32, 28 | W3C note |
| `urdu-alphabetic`, `urdu-abjad` | ا ب پ … / ا ب ج … | 38, 28 | W3C note |
| `lower-russian`, `upper-russian` | а б в … я | 28 | W3C note; without ё й ъ ы ь |
| `lower-russian-full`, `upper-russian-full` | а б в … я | 33 | W3C note |
| `lower-ukrainian`, `upper-ukrainian` | а б в … я | 28 | W3C note; without ґ ї й щ ь |
| `lower-ukrainian-full`, `upper-ukrainian-full` | а б в … я | 33 | W3C note |
| `upper-greek` | Α Β Γ … Ω | 24 | Own; the capitals of `lower-greek` |
| `hiragana`, `katakana` | あ い う …, ア イ ウ … | 48 | CSS Counter Styles 3 |
| `hiragana-iroha`, `katakana-iroha` | い ろ は …, イ ロ ハ … | 47 | CSS Counter Styles 3 |
| `hangul`, `hangul-consonant` | 가 나 다 …, ㄱ ㄴ ㄷ … | 14 | W3C note |

The abjad, Persian and Urdu styles of the W3C note stop after the last letter and go on in digits; in Papyrus they continue in pairs like every other letter style.

These are signs rather than letters and follow CSS Counter Styles 3 also beyond their range:

| Name | Writes | Range |
|---|---|---|
| `cjk-decimal` | 一 二 三, 二〇二六 | from 0; negative numbers as decimals |
| `cjk-earthly-branch`, `cjk-heavenly-stem` | 子 丑 寅 …, 甲 乙 丙 … | 1 to 12 and 1 to 10, else `cjk-decimal` |
| `japanese-informal`, `japanese-formal`, `korean-hangul-formal`, `korean-hanja-informal`, `korean-hanja-formal` | 十一, 壱拾壱, 일십일 … | -9999 to 9999, else `cjk-decimal` |

## First letters and drop caps

`::first-letter` (or `:first-letter`) styles the first letter of a paragraph, heading, list item, table cell or other block. `initial-letter` makes it a drop cap: you say how many lines high it is, and Papyrus works out the size and place from the fonts.

```css
p.chapter-start::first-letter {
    initial-letter: 3;          /* three lines high */
    margin-right: 6px;
    color: #8a1c1c;
}
```

It works the same in other scripts. In Bangla and Devanagari the headline of the letter is level with the headline of the first line, and the whole letter is enlarged, with its vowel signs:

```html
<style>
    p.chapter-start::first-letter { initial-letter: 3; margin-right: 6px; color: #8a1c1c }
</style>
<p class="chapter-start" lang="bn">ছোট একটি নৌকা ভোরের কুয়াশায় ধীরে ধীরে ঘাট ছেড়ে নদীর মাঝখানে চলে গেল।
মাঝি বৈঠা তুলে আকাশের দিকে তাকাল, দূরে তখনও একটি তারা জ্বলছিল। ওপারের গ্রামে কেউ উনুন ধরিয়েছে,
তার ধোঁয়া সোজা উপরে উঠছে। ঘাটে বসে থাকা ছেলেটি হাত নেড়ে বলল, সন্ধ্যার আগে ফিরে এসো।</p>
```

- `initial-letter: 3` is three lines high and stands on the baseline of the third line. `3 1` (or `3 raise`) is a raised initial on the first line, and `3 2` sinks two lines. The second number is a whole number or `drop`, the same as none.
- The top of the letter is level with the top of the letters in the first line: the capitals in Latin, Greek and Cyrillic, the headline in Bangla, Devanagari and Gurmukhi, and the height of alef in Hebrew and Arabic.
- The letter stands at the start side of the paragraph without `float`. `font-size`, `line-height` and `float` on it have no effect; `font-family`, `font-weight`, colour, margins, padding, border and background do. `em` in its margins means the `font-size` you gave it, not the size it is drawn at.
- Lines go beside it down to the line it stands on, and one more if a part of the letter hangs lower, as the vowel sign of `কু` does.
- A paragraph shorter than the letter does not get higher: the next one runs beside the letter. Put `clear: left` (`right` in right-to-left text) on the paragraphs that must start below it.
- `-webkit-initial-letter` works too. It needs a `::first-letter` rule: on other elements it is ignored with a warning.

The second way, where you want to choose every measure yourself, is to float the letter:

```css
p.chapter-start::first-letter {
    float: left;
    font-size: 4.8em;
    line-height: 0.8;
    padding-right: 0.08em;
}
```

With the default font and `line-height` this letter is three lines high. The right numbers depend on the font and on the line height of the text. A quotation mark makes a drop cap wider than a letter alone. In right-to-left text use `float: right`.

Either way, a drop cap and the lines beside it go to the next page together.

What the first letter is:

- A whole letter as a reader sees it, with its marks: `é`, `ছো`, `স্টি`, `स्त्री`, a flag or a family emoji. Arabic lam with alef counts as one, and so does `IJ` in Dutch.
- Punctuation before and after it belongs to it, such as `“A` or `« O`. A dash or an opening bracket after the letter does not.
- It may be a digit or a sign, and it may come from `::before`, or from an element inside the block. A list marker does not count.
- There is none if a picture or a line break comes first. Inline elements have none.

It takes `initial-letter`, `float`, `color`, `opacity`, the `font` and `letter-spacing`, `line-height`, `text-transform`, `text-decoration`, `vertical-align` (not on a floated letter), margins, padding, borders and backgrounds. Other properties are ignored with a warning.

Copied text, bookmarks, `string-set` and `target-text()` keep the word whole. `content(first-letter)` and `target-text(…, first-letter)` give the same whole letter with the punctuation before it, but without the punctuation after it: `A` of `A.B. Smith`.

### Arabic, Persian, Urdu and other joined scripts

Drop caps are not usual in scripts whose letters join, such as Arabic, Persian, Urdu, Pashto, Sindhi, Kurdish and Uyghur, and we advise against them, most of all with Nastaliq. It works if you ask for it: the first letter and the rest of the word keep the forms they have in the word, although they stand apart. Enlarge or colour the whole first word instead, which keeps it joined:

```html
<p dir="rtl" lang="ar"><span class="opening">كان</span> الجو هادئا في ذلك الصباح.</p>
<style>.opening { font-size: 1.8em; color: #8a1c1c }</style>
```

## Counters and references

- Counters follow CSS Lists 3. The `list-item` counter follows the list markers, with `start`, `reversed` and `value`; CSS cannot reset, increment or set it.
- `counter(page)` and `counter(pages)` work in margin boxes only, and margin boxes know no other counter. To start the page numbers again, see [Page numbers](#page-numbers). To show a chapter number there, put it in a `string-set`.
- `target-counter()` and `target-text()` take `attr(href)` or a `"#id"` address inside the document. `target-counter(…, page)` is the number that `counter(page)` shows on the page where the target starts. The document is laid out again until these numbers stay the same, at most five times; if they never do, a warning says so.
- A target's counters are read after its `::before`. `target-text()` takes `content` (the default), `before`, `after` or `first-letter`.
- `string(name, first|start|last|first-except)` and `element(name, …)` show what was set on the page, or else what was last set before it. `element()` must be the whole `content` of its margin box. An element with `position: running()` leaves the flow and belongs to the page of what follows it.
- `Document::tableOfContents(depth)` lists the headings with links and page numbers, in place of a `<toc>` element or else at the start on pages of its own. Style it with `.papyrus-toc`, `.papyrus-toc-title`, `.papyrus-toc-page` and `.papyrus-toc-level-1` to `-6`; `data-toc="none"` leaves a heading out.
- Headers and footers given to `header()` and `footer()` cannot use `target-counter(…, page)`, `string-set`, running elements or the page counter.

## Page numbers

A book can count its front pages on their own and start at 1 with the first chapter. `Document::pageNumbering()` says so without CSS.

For a cover, a title page, the contents and then three pages of chapters:

| Choice | `->pageNumbering(…)` | Numbers |
|---|---|---|
| a. Cover, front pages and chapters counted apart | `PageNumbering::frontAndChapters('.title-page', '.chapter')` | 1, 1, 2, 1, 2, 3 |
| b. Only chapter one starts again | `PageNumbering::fromChapterOne('.chapter')` | 1, 2, 3, 1, 2, 3 |
| c. Straight through | `PageNumbering::continuous()` | 1, 2, 3, 4, 5, 6 |
| d. No number on title and contents, chapters start at 1 | `PageNumbering::chaptersOnly('.chapter')` | none, none, none, 1, 2, 3 |

With d the cover has no number either, and the table of contents still shows the numbers of the chapters.

Any other layout is made of parts:

```php
// Only the contents page hides its number, and counting goes on: 1, 2, none, 4, 5, 6
->pageNumbering(PageNumbering::parts(
    new NumberedPart('.toc', 'none', null),
    new NumberedPart('.chapter', start: null), // shows numbers again
))

// Roman front pages, Bangla chapters, no number on the cover
->pageNumbering(PageNumbering::parts(
    new NumberedPart('.cover', 'none'),
    new NumberedPart('.title-page', 'lower-roman'),
    new NumberedPart('.chapter', 'bengali'),
))
```

- A part starts on the page where the first element that its selector matches lands. Only the first match counts, so a class that all chapters share works. Of two parts on one page, the later one in the document wins.
- A part starts at 1; `new NumberedPart(…, start: 7)` starts it elsewhere, `start: null` counts on and changes only the format. The setting wins over what the CSS does to the page counter of the same element.
- The format of a part is used wherever the CSS names no style: `counter(page)`, `{page}`, and `target-counter(…, page)`, which takes the format of the page it points to. `counter(page, upper-roman)` stays as written. `counter(pages)` is not affected.
- Formats are the list styles (`decimal`, `lower-roman`, `bengali`, …) and `none`, which prints no number; other text of the margin box stays. `continuous('bengali')` numbers the whole document in one format, and `frontAndChapters()` gives the cover the format of the front pages.
- A selector that matches nothing, or only an element that is not shown, is a warning, and numbering goes on. A selector or format that cannot be used is an exception. At most 100 parts.

The same with CSS:

```css
@page { @bottom-center { content: counter(page) } }
@page :first { @bottom-center { content: none } }
.chapter-one { counter-reset: page 1; break-before: page }
```

The usual patterns, for a cover, a title page, the contents and then three pages of chapters:

| Pattern | CSS | Numbers |
|---|---|---|
| Cover, front pages and chapters counted apart | `.title-page, .chapter-one { counter-reset: page 1 }` | 1, 1, 2, 1, 2, 3; the contents show chapter one on 1 |
| Only chapter one starts again | `.chapter-one { counter-reset: page 1 }` | 1, 2, 3, 1, 2, 3 |
| Straight through | none | 1, 2, 3, 4, 5, 6 |

- `counter-reset: page N` and `counter-set: page N` on an element make the page on which its first box starts show N; the pages after it count on. Write the number. Unlike in CSS, where it means 0, `counter-reset: page` or `counter-set: page` without one starts at 1, with a warning: a missing number almost always means "start again at one". Other counters start at 0, as in CSS. `counter-increment: page N` adds N to the number of that page.
- `html { counter-reset: page N }` shows N on the first page here, but N+1 in Chromium and Antenna House. `counter-set` is the portable way to say which number a page shows.
- The whole page shows the number, also when the element is not first on it. Several changes on one page apply in document order (the order of the HTML, not the place on the page), so the last reset wins.
- The page is the one the element lands on: after `break-before`, `break-inside`, `orphans` and `widows`, and when a table row moves. In a repeated table header it counts once, where the table starts; in a repeated footer where the table ends. A block split over pages counts where it starts. `::before` and `::after` work like elements. An element with `position: running()` counts for the page of what follows it, and so does an empty inline element that stands between blocks; an empty block counts where it stands. Changes inside a running element are ignored with a warning, as is any in a margin box.
- In `@page` rules, `counter-reset` and `counter-set` set the number of every page the rule matches (usually only `:first` makes sense; prefer `counter-set`, see [ADR 0021](adr/0021-counters-and-page-values.md)), and `counter-increment: page N` makes such pages add N instead of 1. An element's change on the same page comes after.
- `counter(page)` in any list style, `target-counter(…, page)` (so also the table of contents) and `{page}` in headers and footers show this number. `counter(pages)` and `{pages}` stay the number of pages of the whole document.
- In CSS alone, a margin box writes the number in the same style on every page its rule matches. For another format from chapter one, use `pageNumbering()`.
- `:first`, `:left` and `:right` go by the place of the page in the document, not by its number. So do the `pages` of watermarks.
- Numbers stay within 32 bits. Zero and negative numbers are written in decimal digits by the roman and alphabetic styles, as are numbers above 3999 by the roman ones.
- Page labels: when a number differs from the place of its page in its own document, or `pageNumbering()` chooses a roman or letter format, the PDF tells viewers which number each page shows. Joining documents with `prepend()` or `append()` alone writes none, although each counts from 1. Roman and letter styles are kept (the part's format with `pageNumbering()`, else taken from the margin box); letters that PDF has no label style for, such as `bengali-consonants` or `upper-russian`, are written out for each page. PDF has no labels in other digits, such as `bengali`, which are labelled 1, 2, 3, and so are pages of a part with `none`. Pages of an imported PDF are labelled with their place in the file.
- Each document given to `append()` or `prepend()` counts its own pages from 1, as before.
- A document may change the page counter and set strings 50,000 times together (`Limits::$maxStringSets`).

## Numbered headings

`Document::numberHeadings()` writes a label such as অধ্যায় ১ above each heading that a selector matches, without CSS:

```php
->numberHeadings('section.chapter > h1', BookWord::Chapter, language: 'bn')   // অধ্যায় ১, অধ্যায় ২
->numberHeadings('.appendix > h1', BookWord::Appendix, language: 'bn')        // পরিশিষ্ট ক, পরিশিষ্ট খ
->numberHeadings('.lesson > h2', 'পাঠ {n}', format: 'bengali', inline: true)  // পাঠ ১ before the title
```

- The words and the usual number formats of each language are in [languages-table.md](languages-table.md). `BookWord::Chapter->in('bn')` and `->numbered(1, 'bn')` give them to PHP code. Only the Bangla words are checked by a reader.
- The language is the `language:` argument, else the `lang` attribute around the element, else `language()` or the document's own. Without any of these a `BookWord` is an exception. A `lang` attribute that Papyrus has no words for gives way to the document's language, with a warning. A pattern of your own never needs a language: without a known one its numbers are decimals. A `language:` argument does not change how the heading is shaped or broken; the `lang` attribute does.
- The label is the element's `::before`, a line of its own unless `inline: true`. Its rules belong to the default stylesheet, so any author rule wins: style it with `.chapter > h1::before { font-size: .6em }`, or all labels with `[data-papyrus-label]::before`. A `content` of your own for that `::before` replaces the label.
- The counter is `papyrus-` and the word (`papyrus-chapter`, `papyrus-appendix`), and `papyrus-heading-1`, `-2` … for your own patterns. Calls with the same word count on together. `counter-reset: papyrus-chapter` starts again; `counter-increment: papyrus-chapter 0` on a heading gives it no new number.
- Bookmarks read "অধ্যায় ১ ভূমিকা", and so does the table of contents. `target-text(attr(href), before)` gives the label and `target-counter(attr(href), papyrus-chapter, bengali)` the number. In `string-set`, `content()` is the title alone and `content(before)` the label: `content(before) " " content()` gives both.
- Sections that start again in each chapter: with headings `h1` and `h2` side by side, `h1 { counter-reset: papyrus-section }`; with a box around each chapter, the same on the box, `.chapter { counter-reset: papyrus-section }`.
- Of two calls that match one element, the later wins. A selector that matches nothing is a warning; an unknown word, format or language and a selector that cannot be used are exceptions. At most 100 calls. As with `pageNumbering()`, do not take selectors from untrusted people.

## Ignored with a warning

| Input | What happens |
|---|---|
| `position` other than `static` and `running()`, `top`, `z-index`, `text-shadow`, `word-spacing`, `font-variant`, `hyphens`, `tab-size`, `column-count`, `flex-direction`, `gap`, `quotes`, `text-overflow` | the declaration is dropped |
| `display: flex`, `grid` | laid out as a block |
| `display: inline-block`, `inline-flex`, `inline-grid`, `contents` | laid out inline |
| `display: inline-table` | laid out as a table on a line of its own |
| Tables wider than the page | laid out as narrow as possible; the rest is cut off |
| `visibility: collapse` | treated as `hidden` |
| `vertical-align: top`, `middle`, `bottom`, `text-top`, `text-bottom` on an inline element, such as `span` | warned, and treated as `baseline`. On a block (`p`, `div`) they are kept and do nothing, as in CSS, without a warning. In a table cell only `top`, `middle` and `bottom` take effect; `text-top`, `text-bottom`, `sub`, `super` and lengths act as `baseline` without a warning |
| `revert-layer` | treated as `revert` |
| `min()`, `max()`, `clamp()` mixing lengths and percentages; `color-mix()`; `counter(page)` outside margin boxes | the value is dropped |
| `::first-line`, `::marker` | the rule is dropped |
| `@supports`, `@container`, `@keyframes`, `@import`, `@page :blank` | the rule is dropped |
| `marks`, `bleed`, `size` on `@page :first`, `:left`, `:right` | the declaration is dropped |
| `svg`, `math`, `iframe`, `embed`, `input`, `select` | not shown |
| `video`, `audio`, `canvas`, `object`, `textarea`, `button`, `progress`, `meter` | only their content is shown |
| GIF and other image formats, remote images | the `alt` text is shown |
| Relative links without `Document::baseUrl()` | the link is dropped |

Screen-only properties (`cursor`, `transition`, `animation`, `outline`, `user-select`, `pointer-events`, `scroll-*`, `will-change`, vendor-prefixed) are dropped without a warning.
