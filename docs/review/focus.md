# Floats and tables, as they are built now

Floats were reviewed as a design on 30 December 2026 (see "Earlier findings") and have been built since. The layout of tables was changed for speed and for nested tables in the same days. Nobody outside the project has read this code. The designs are `docs/adr/0012-table-layout.md` and `docs/adr/0019-floats.md`, in full below. Footnotes, named pages and positioned boxes will build on it, so a fault found now is cheap to fix.

The most serious fault would be text that is lost, printed twice, or a document that never ends. Please look for a *concrete document* that shows a fault: HTML, CSS and a page height, worked through step by step in the code. One such document is worth more than any general remark. If you find none, name the hardest ones you tried and what the code did with them.

Questions:

1. Is text ever lost or printed twice when a page ends beside a float? Follow the break tokens through `BlockLayout`, `FloatContext` and `LinesBesideFloats` for: a float that is split, a float moved to the next page, `clear` after either, nested blocks with backgrounds, and `break-inside: avoid`. Finding A2 of the last review asked whether a fragment that is dropped always ends its page: does the code keep that rule everywhere?
2. Does every page make progress with tables: a row higher than a page, a cell with a split float, `rowspan` over a page end, a repeated header that fills most of the page, a table in a cell of a table? Is a repeated header or footer ever missing or printed once too often?
3. Which step in these files grows faster than the document does, in time or memory? Name the document that shows it.

Files:

- `src/Layout/BlockLayout.php`
- `src/Layout/FloatContext.php`
- `src/Layout/FloatArea.php`
- `src/Layout/FloatPlacement.php`
- `src/Layout/FloatRoom.php`
- `src/Layout/FloatEdge.php`
- `src/Layout/LinesBesideFloats.php`
- `src/Layout/Floats.php`
- `src/Layout/FloatSpace.php`
- `src/Layout/OpenFloat.php`
- `src/Layout/WaitingFloats.php`
- `src/Layout/Resume.php`
- `src/Layout/PageNeeds.php`
- `src/Layout/LinePlacement.php`
- `src/Layout/LineComposer.php`
- `src/Layout/LineSteps.php`
- `src/Layout/LineBuilder.php`
- `src/Layout/TableLayout.php`
- `src/Layout/TableBreakToken.php`
- `src/Layout/OpenCell.php`
- `src/Layout/TableModels.php`
- `src/Layout/TableColumns.php`
- `src/Layout/TableGrid.php`
- `src/Layout/TablePart.php`
- `src/Layout/TableShape.php`
- `src/Layout/TableBorders.php`
- `src/Layout/Box.php`
- `src/Layout/BoxSizes.php`
- `src/Layout/BoxNotes.php`
- `src/Layout/Fragment.php`
- `src/Layout/BreakToken.php`
- `src/Layout/Constraints.php`
- `src/Layout/InlineCollector.php`
- `src/Html/TableFixup.php`
- `src/Paged/PageRenderer.php`
- `src/Budget.php`
- `src/Limits.php`
- `tests/Unit/Layout/FloatFuzzTest.php`
- `tests/Unit/Layout/TableFuzzTest.php`
