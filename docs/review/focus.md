# The designs of floats and footnotes, before they are finished

This request is about two designs: ADR 0019 (floats) and ADR 0025 (footnotes). Nobody outside the project has reviewed them. Building floats has just started and footnotes follow, so a wrong decision is still cheap to change. Neither is in the source yet: `src/` shows the code they build on, and the designs are [docs/adr/0019-floats.md](../adr/0019-floats.md) and [docs/adr/0025-footnotes.md](../adr/0025-footnotes.md), also in full below. The comparison link above covers only this request; other changes since the last review are not in scope.

The most serious fault would be text that is lost, printed twice, or a document that never ends. Please look for a *concrete document* that breaks a design: HTML, CSS and a page height, worked through step by step with the rules of the ADR. One such document is worth more than any general remark. If you find none, name the hardest ones you tried and what the rules did with them.

Questions:

1. ADR 0019, question 1: is one list of open floats on the formatting context enough, or must a finished block ever be opened again on the next page? Try floats in nested blocks with backgrounds, `break-inside: avoid` and `clear`.
2. ADR 0019, question 2: does every page make progress when the context is not at the top of its page, or has less room on every page than its first float needs? Try a cell under a repeated header, and a float in a float.
3. ADR 0019, question 3: does a dropped fragment always end its context's page, so that `FloatArea` needs no undo? Is a float's place independent of its height, with negative margins too?
4. Do the existing rules of `BlockLayout` still hold beside floats: orphans and widows, `break-after: avoid`, forced breaks, percentage heights, and the empty end of a box with a set height?
5. ADR 0025, questions 1 and 2: is one height for the whole page enough? Does the document always end with every note printed, if the flow is refused on a page and tried again with another height?
6. ADR 0025, questions 3 to 5: are the choices right for a reader of the document, compared with CSS GCPM and what print formatters do?
7. Do the two designs fit together? Take a float that holds a footnote call, on a page that is laid out several times: is a note ever lost, doubled or numbered wrongly?
8. What can a hostile document cost: many floats, floats in floats, many notes, up to nine layouts for each page? Name the step that would grow faster than the document does.

Files:

- `src/Layout/*.php`
- `src/Paged/PageRenderer.php`
- `src/Paged/LineCache.php`
- `src/Paged/PageMarks.php`
- `src/Html/BoxBuilder.php`
- `src/Html/PercentageHeights.php`
- `src/Html/LooseMarks.php`
- `src/Budget.php`
- `src/Limits.php`
- `tests/Unit/Layout/TableFuzzTest.php`
