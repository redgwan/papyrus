# Review: first look, and table layout

- Date: 2026-12-29
- Reviewer: ChatGPT
- Commit: `1c3ca3cb7e1e5ba173cba90e6e898ac0800a170f`
- Scope: the review prompt only. The reviewer could not open the repository, so **this is not a review of the source and no sign-off** for architecture, security or licences.
- Checks: tests, static analysis, benchmark and dependencies passed (from the prompt)
- Outcome: no findings in the code; 2 follow-ups: 1 confirmed, 1 partly

## Architecture review findings

None found, from the decisions and the list of changed files. The source was not read.

## Security findings

None found, from commit summaries and check results. The reviewer states that this is no sign-off.

## Licensing and dependency findings

None found, from the package list and one excerpt: the mention of mPDF in `src/Pdf/Engine/Font/Ttf/TtfSubsetter.php:27`. It is a remark about how PDF viewers treat checksums, not code.

## Performance concerns

| ID | Finding | Where | Verdict and evidence | Fixed in |
|---|---|---|---|---|
| P-1 | No proof that a single render stays within 128 MB for shapes other than the benchmark's; the reported 182.90 MB is a whole test run | `tests/Performance/SpeedTest.php:25` | **Partly.** The benchmark does run a fresh process with `memory_limit=128M`, but only for 50 and 200 pages of text. The 182.90 MB is the whole test run, which may use 512 MB (`phpunit.xml.dist:15`); the prompt did not say so | Prompt: with this report. More shapes: task 2.8 |

## Test coverage gaps

| ID | Finding | Where | Verdict and evidence | Fixed in |
|---|---|---|---|---|
| T1 | No run of table layout in a fresh process with 128 MB is shown | `tests/Performance/SpeedTest.php` | **Confirmed** for this commit, which has no table layout yet. The branch that adds it also adds such a run: 5,000 rows of 6 cells | With the merge of tables |

## Prioritized remediation recommendations

| Priority | Finding | Action | Effort | Needs | Status |
|---|---|---|---|---|---|
| P2 | Source unavailable to the reviewer | The prompt now holds the design documents in full, and a second file holds the source with line numbers | S | – | Done with this report |
| P2 | P-1 | Task 2.8: measure many shapes of document in fresh processes. A PHP crash or lost content is a P1 with its own test. No timing limits in the normal CI | M | Tables | Planned |

## Answers to the questions

The reviewer left the first open and named probes for the second. These answers come from reading the source.

1. **Questions of ADR 0012.**
   - *One token per cell in a subclass:* sound for tables. The base token holds one child and one inner token (`src/Layout/BreakToken.php:18`), and only the layout that made a special token reads it, so flex and grid can add their own kind in the same way. If three kinds turn out alike, they can be merged then.
   - *Progress:* the generated tables of the table branch found one endless loop, which is fixed there. An independent review of that branch looks for more.
   - *Nested automatic tables:* 40 levels take about a second there.
2. **The contract most likely to block later work** is the single line width, not the page breaking.
   - *A float beside a paragraph does not fit today.* `Constraints` has one width (`src/Layout/Constraints.php:19`), and `BlockLayout::linesOf()` builds all lines of a paragraph for it and caches them (`src/Layout/BlockLayout.php:461`). Beside a float, the width depends on the position of the line. A resumed paragraph also finds its place by the number of the line, which holds only while the lines stay the same. This needs an ADR before task 2.3.
   - *A flex line and grid tracks* fit as layout classes of their own, as tables do: constraints in, fragment out. They need the smallest and largest content width of a box, which the table branch adds. `Fragment` places children at any x and y, so it is no obstacle. The single vertical cursor (`src/Layout/BlockLayout.php:205`) belongs to block layout only.
3. **Input that could use up 128 MB:** the reviewer verified none. See P-1.

## Not reviewed

The source, tests, design documents, notices and font licences, and the comparison with the earlier commit. The next review gets them as files.
