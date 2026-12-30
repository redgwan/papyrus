# Review: the designs of floats and footnotes

- Date: 2026-12-30
- Reviewer: ChatGPT
- Commit: `ec3c57f48a6d70ead3c46f478b01e9607bf9ba24`
- Scope: [ADR 0019](../../adr/0019-floats.md), [ADR 0025](../../adr/0025-footnotes.md) and 45 source files, from the attached files. The reviewer could not open GitHub and ran nothing. Neither feature was in the source.
- Checks: tests, static analysis, benchmark and dependencies passed (CI)
- Outcome: 8 findings: 4 confirmed, 3 partly, 1 unproven. **No document was found that breaks either design, and no decision changes.** The findings become required tests

## Architecture review findings

| ID | Finding | Where | Verdict and evidence | Fixed in |
|---|---|---|---|---|
| A1 | The bounded search for a page height can give up a page of a dense table that had a solution | ADR 0025, 2 | **Confirmed**, from the ADR's own numbers: 3 of 923 pages. Accepted: text only moves on, and nothing is lost. More attempts would cost every document time | Cases 45 and 46 of the test plan |
| A2 | "A dropped fragment ends its context's page" is not shown for every way in which layout backs up | ADR 0019, 4; `src/Layout/BlockLayout.php:400`, `src/Layout/TableLayout.php:342` | **Unproven**; the reviewer has no failing document. Cells are contexts of their own, so a table that backs up drops their floats too. The other places are being checked one by one | Task 2.3 |
| A3 | A resumed block without room must hand back its token unchanged; today `breakBefore()` makes a new one | `src/Layout/BlockLayout.php:422` | **Confirmed**, and already a rule of ADR 0019 ("Progress"). Without floats it cannot happen, as a resumed block is always at the top of its page. A test must follow the token through nested blocks and cells | Task 2.3 |
| A4 | A call in a repeated table header stands on every page, its note on the first only | ADR 0025, 3 | **Confirmed** as a choice. It stays: repeating the note prints text several times. The user documentation must say so | Task 5.2 |
| A5 | One height for the page may not be enough for every split table | ADR 0025, 1 | **Partly.** True for the best height, see A1. Calls are read from the finished fragment only, as recommended, and cases 26 to 32 cover the tables named, except collapsed borders and vertical alignment | Case 45 |

## Security findings

None found in the files read. The new code does not exist yet and gets its own review.

## Licensing and dependency findings

None found.

## Performance concerns

| ID | Finding | Where | Verdict and evidence | Fixed in |
|---|---|---|---|---|
| PERF1 | Up to nine layouts for each page multiply the cost of tables | ADR 0025, 2 and 7 | **Partly.** The factor is bounded and the ADR has a budget for it. Tables in floats with many notes were missing | Test plan of ADR 0025 |

## Test coverage gaps

| ID | Finding | Where | Verdict and evidence | Fixed in |
|---|---|---|---|---|
| T1 | Floats and footnotes were never tested together | Both ADRs | **Partly.** Cases 33 and 34 were planned; a float that splits, one dropped by `avoid`, one with `clear`, and each in a cell were not | Case 47 |
| T2 | The random model for floats had no nested blocks, margins or `avoid` | ADR 0019, "What was measured" | **Confirmed**; the ADR says so itself. The random test of the real code must have them | Task 2.3 |

## Prioritized remediation recommendations

| Priority | Finding | Action | Effort | Needs | Status |
|---|---|---|---|---|---|
| P1 | A2, A3 | Check each way of backing up; follow the token in a test | M | Floats | In work, before the merge of 2.3 |
| P2 | T2 | Random documents with nested blocks, margins, cells and `avoid` | M | Floats | In work |
| P2 | A1, A5, T1, PERF1 | Cases 45 to 47 and one benchmark | M | Footnotes | Planned in 5.2 |
| P3 | A4 | Say it in the user documentation | S | Footnotes | Planned in 5.2 |

## Answers to the questions

1. **One list of open floats:** plausible; no document found that needs more.
2. **Progress:** holds if the rules for "top" and for unchanged tokens are kept at every parent (A3).
3. **No undo:** see A2. Negative margins need tests.
4. **Existing rules beside floats:** to be tested with a float before and after each boundary.
5. **One height, and no note forgotten:** the argument is credible; combined tests are needed.
6. **Choices for the reader of a document:** splitting the last note, one note for a repeated header, and forced pages are defensible.
7. **The designs together:** they fit; see T1.
8. **Cost of hostile documents:** no step found that grows faster than the document.

## Not reviewed

The code of both features, which did not exist, and everything else that changed since the second review.
