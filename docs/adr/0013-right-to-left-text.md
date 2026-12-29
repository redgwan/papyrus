# 0013 Right-to-left text

- Status: Proposed
- Date: 2026-12-29
- Review: not yet done; the code was written before this record

## Context

Arabic, Urdu, Persian and Hebrew need two things the engine lacked: the order of mixed text (Unicode Annex #9) and glyphs chosen and placed by the font's OpenType rules. The bidirectional class in `src/Pdf/Engine/Text/BidiAlgorithm.php`, copied from php-pdf, has no rule N0 for bracket pairs and only part of the character classes, and its Arabic shaper uses presentation forms.

## Decision

**Order.** `src/Text/Bidi` implements Annex #9 from the specification, with tables generated from the Unicode 18.0.0 data by `tools/generate-bidi-data.php`. It passes both conformance files in full (91,707 and 770,241 cases; `tools/bidi-conformance.php` runs them, samples run in the test suite).

**Layout.** Levels are resolved once per paragraph, before line breaking (`Layout/BidiParagraphs`), which cuts text pieces where the level changes. Lines are broken on logical order as before; `LineComposer` then reorders each line (rules L1 and L2). An inline element whose content comes apart gets one box per part; its left and right borders follow its own direction. A block without right-to-left characters, controls or `direction: rtl` takes the old path, so its output does not change.

**Shaping.** The shaper of ADR 0007 gained Arabic joining, mark reordering and composition as HarfBuzz does them, right-to-left positioning and cursive attachment (for Nastaliq). Its output equals HarfBuzz 15's for word lists of over 200 words in each of the four languages, with and without vowel marks. New lookups stay within the existing limits; the step budget per glyph grows with the number of the font's lookups, up to 1,024, because Nastaliq needs it.

**Copying.** Glyph clusters that do not map one to one carry `ActualText` in logical order.

**Logical properties.** `margin-inline-*` and `padding-inline-*` exist so that the default stylesheet indents lists on the right side.

**Fonts.** Noto Naskh Arabic, Noto Sans Hebrew and Noto Nastaliq Urdu, regular and bold, are bundled (SIL OFL, from notofonts.github.io; about 1.1 MB together).

## Alternatives

| Option | Why not |
|---|---|
| Keep php-pdf's bidirectional class | Fails the conformance files by design: rules and data are missing |
| Reorder whole paragraphs before line breaking | Wrong wherever a right-to-left run wraps |
| Arabic presentation forms | No Nastaliq, no mark placement, wrong copied text |
| Leave Nastaliq to the user | Regular and bold are about 250 KB each, under the 600 KB the task set |

## Consequences

- Letters do not join across element boundaries (a coloured letter inside a word) or where `overflow-wrap` cuts a word, as each run is shaped alone. Browsers do join there. Fixing it means giving the shaper the text around a run.
- Text without vowel marks is copied in logical order by poppler. Where a mark and its letter share an `ActualText` span, poppler turns the span's characters round and puts the mark first. The span holds the right order, as the PDF format asks.
- The order of rules between a logical property and its physical counterpart is not kept.
- Page margin boxes keep their physical alignment. Tables, when they come, must mirror their columns.
- Matching HarfBuzz and the conformance files does not replace a reader of these languages judging the pages.
