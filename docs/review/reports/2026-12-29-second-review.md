# Review: layout source, and table layout

- Date: 2026-12-29, recorded on 2026-12-30
- Reviewer: ChatGPT
- Commit: `b04a4e846142c1fe640e5738ce99ba58a9018fc5`, before table layout was merged
- Scope: 47 source files and the prompt. The reviewer ran nothing. The HTML loader, selectors, asset loader, most of the PDF engine and `TableLayout` were not in the files.
- Checks: tests, static analysis, benchmark and dependencies passed (from the prompt)
- Outcome: 4 findings: 2 confirmed, 1 partly, 1 withheld until fixed

The verdicts are for the code of 30 December, commit `f36bb2d`.

## Architecture review findings

| ID | Finding | Where | Verdict and evidence | Fixed in |
|---|---|---|---|---|
| A1 | `TableBreakToken` cannot extend `BreakToken`, which is `final`, and block layout would replace it by a plain token | `src/Layout/BreakToken.php`, `src/Layout/BlockLayout.php` | **Partly.** `final` was there in the reviewed commit and had to go. The second half is not so: block layout makes a new token for *itself* and keeps the child's token unchanged as its `inner`. `TableLayoutTest` checks that the very same token object comes out of nested blocks | `379f626`, `d129d9e` |
| A2 | `Constraints`, `Fragment` and `BreakToken` cannot express floats, or flex and grid items that break side by side | `src/Layout/Constraints.php`, `src/Layout/BreakToken.php` | **Confirmed**, and known from the first review. [ADR 0019](../../adr/0019-floats.md) decides it for floats much as recommended: a list of exclusions that belongs to one page, asked by the line builder. Flex and grid get their own tokens, as tables did | Task 2.3; Phase 3 |

## Security findings

None found by the reviewer, who did not see the code that reads documents and files, and gives no sign-off for it.

## Licensing and dependency findings

None found, from the dependency report. Notices and font licences were not in the files.

## Performance concerns

| ID | Finding | Where | Verdict and evidence | Fixed in |
|---|---|---|---|---|
| P-1 | 1 finding withheld until fixed | | | |

## Test coverage gaps

| ID | Finding | Where | Verdict and evidence | Fixed in |
|---|---|---|---|---|
| T1 | No tests aimed at resuming after a page break | `src/Layout/BreakToken.php` | **Confirmed** for the reviewed commit. Since then `TableLayoutTest` follows a token through nested blocks, and `TableFuzzTest` checks in random documents that every word is placed once. The rest belongs to P-1 | `d129d9e` |

## Prioritized remediation recommendations

| Priority | Finding | Action | Effort | Needs | Status |
|---|---|---|---|---|---|
| P1 | A1 | Tokens of tables | M | – | Done |
| P1 | P-1 | Withheld | S | – | In work |
| P2 | A2 | Floats | L | – | In work |
| P2 | T1 | Tests for resuming | S | – | Done, but for P-1 |

## Answers to the questions

1. **Questions of ADR 0012.** One token per cell is sound. Rules for the size of rows do not prove progress; the layout must place something on every page. `TableLayout` does so, and the random documents check it. The cost of nested tables has to be measured: 40 levels take about a second.
2. **A float, a flex line and grid tracks:** see A2.
3. **Input that could use up 128 MB:** see P-1.

## Not reviewed

ADR 0019 (floats) and ADR 0025 (footnotes), which are newer than the reviewed commit; `TableLayout`; the code that reads untrusted documents.
