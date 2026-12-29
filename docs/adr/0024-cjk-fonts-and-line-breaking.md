# 0024 CFF subsetting, font collections and CJK line breaking

- Status: Proposed
- Date: 2026-12-29
- Review: by the lead session before merging

## Context

A CFF-based OpenType font was embedded whole, which for a CJK font is about 13 MB in every PDF. CJK fonts often come as collections (`.ttc`), which could not be loaded. Lines of CJK text broke by a short list of characters, with neither `line-break` nor `word-break: keep-all`. Font files are untrusted input ([0010](0010-hostile-input.md)).

## Decision

**Subsetting** (`CffSubsetter`). The `CFF ` table is always written as a CID-keyed font whose charset holds the original glyph numbers, also when the source is name-keyed. The content stream, the widths and the ToUnicode map are therefore the same as for a whole font. Unused glyphs are dropped. The charstrings of the used glyphs are walked to find the subroutines they call; the others become empty entries, which keeps the numbering. An index of only empty entries is refused by FreeType, so one `return` stays. If a charstring cannot be followed (arithmetic operators), all subroutines are kept. A font that builds glyphs from other glyphs by name (`seac`) is embedded whole.

**One parser** (`CffFont`, `CffIndex`) reads the table for both `FontGuard` and the subsetter, so the subsetter sees only what the guard accepted. It bounds the size of dictionaries, the number of font dictionaries and subroutines, and every offset. The walk has a limit on its steps and depth.

**Collections** (`FontCollection`). The face asked for is copied out as a font of its own before `FontGuard` sees it, so nothing after that knows about collections. Its size is worked out from the table directory first, and only its ranges are read from a file, so a collection may be larger than memory. Faces may share tables, so a small file can give many large copies: the faces of one document may have 52 MB together (`FontBudget::$faceBytes`). The regular and bold of Noto Serif CJK are 50 MB and peak at 93 MB in a 40-page document. A collection file named in `@font-face` is not read whole: `Limits::$maxFontBytes` (50 MiB) counts the faces named.

**Memory.** The size of a font says little about what it costs: reading takes a second copy, and writing a table that does not compress takes four. `Budget::need()` is asked before each, so a font too large for `memory_limit` ends in a warning or an exception. Subroutines, like glyphs, may have 65,535 bytes.

**Line breaking.** `UnicodeLineBreaker` implements UAX #14 and passes Unicode's `LineBreakTest.txt` 18.0.0 untailored. The tailoring is that of CSS Text 3:

| Value | Difference from UAX #14 |
|---|---|
| `line-break: strict` | small kana do not start a line |
| `auto` | as `strict`, but a line may start with U+301C or U+30A0 |
| `normal` | small kana and those two may start a line |
| `loose` | also iteration marks, centred punctuation and leaders |
| `anywhere` | break between any two clusters |
| `word-break: keep-all` | no break between letters |
| `word-break: break-all` | letters and digits break like ideographs |

Its answer is used only where a CJK character is on one side of the break (or for `anywhere` and `break-all` in a text that has CJK). Elsewhere the earlier simple rule stays, so documents without CJK are byte-identical. The cost is that `break-all` in Latin text still breaks only words too long for their line.

**Data.** `tools/line-break-table.php` generates `LineBreakTable.php` from `LineBreak.txt`, `EastAsianWidth.txt`, `DerivedGeneralCategory.txt` and `emoji-data.txt` (Unicode licence). unicode.org was not reachable when it was generated: the files of 18.0.0 were written out from the npm package `@unicode/unicode-18.0.0`, `EastAsianWidth.txt` is 17.0.0 (npm `ucd-full`), and the test file is the copy in the `icu_segmenter` crate. A maintainer with access should regenerate from unicode.org.

No CJK font is bundled: one is larger than the package may be ([0008](0008-fonts-and-repeatable-output.md)).

## Alternatives

| Option | Why not |
|---|---|
| Keep name-keyed subsets name-keyed | Two writers, and the glyph numbers in the PDF would need a mapping |
| Renumber glyphs | Changes the content stream, widths and ToUnicode for little gain |
| Remove unused subroutines and renumber calls | Rewrites every charstring; empty entries compress to almost nothing |
| ext-intl for line breaking | A new required extension ([0002](0002-php-version-and-extensions.md)), and output would depend on its ICU version |
| UAX #14 for all text | Changes the line breaks of existing documents |

## Consequences

Two A4 pages of Chinese with 480 different characters in Noto Sans CJK are 104 KB instead of about 13 MB, with the text copied exactly. Other OpenType CFF fonts get smaller too, so their PDFs differ from before though they look the same. Faces over the byte budget are reported and replaced. A source line end between two East Asian wide characters is removed within one text, not across an element's edge. A justified line also grows after each East Asian wide character, which is then a text item of its own; lines with right-to-left text grow only at spaces. CFF2 and variation selectors are left open.
