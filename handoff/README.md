# Handover, 31 December 2026

This branch keeps what the next lead of the project needs. It is not meant to be merged. The project itself is on `claude/festive-hawking-1vtch9` (the working branch).

## State of the work

Working branch: `27b3569`. All tests passed locally on the code of its last merge (4,184 passed, 1 skipped; the browser tests give 362 pass, 27 fail, 566 unsupported; phpstan shows 13 known errors). Only `docs/tasks.md` changed after that. Look at GitHub's own tests for `27b3569` before you go on.

No agent is running. Each branch below stopped in the middle of its work and starts from the working branch.

| Branch | Task | State | Next step |
|---|---|---|---|
| `claude/task-hardening` | 8.1 Hostile input | Nearly done | Finish the last open points, merge the working branch in, all tests, security review by a separate agent, merge. SVG, user guides, signed PDFs and release 0.1 wait for it |
| `claude/task-positioning` | 2.4 `position`, `inline-block` | Built, with docs and visual tests; no final report | Merge the working branch in, all tests, comparison with Chromium, then a separate review. Release 0.1 waits for it |
| `claude/task-drop-caps` | 5.8 Drop caps | Reviewed at `ef4b511`; the fixes and `initial-letter` are committed after that | Docs for `initial-letter` (first example, also in Bangla; the float way second), all tests, then the reviewer's second look |
| `claude/task-footnotes` | 5.2, ADR 0025 | Mostly built; the last thing was measuring speed on `table.php` | Finish measuring, all tests, separate review |
| `claude/task-named-pages` | 5.7, ADR 0028 | Mostly built; the last thing was the browser test list | All tests, separate review |
| `claude/task-svg` | 8.2, ADR 0026 | Built. The security review passed at `d9c3ac3`; `27913bd` has small fixes after it | Waits for hardening. Then merge the working branch in, a look at the last changes, all tests, merge |
| `claude/task-small-fixes` | `<hr>`, faster floats, missing tests | Last commit is unfinished, full tests not run | All tests, compare documents without `<hr>`, short review, merge |
| `claude/old-rtl`, `claude/old-wpt` | Old states | Replaced by what is on the working branch | Nothing. Kept only as a backup |

### Notes for merging

- Drop caps and positioning: `BoxBuilder.php` and `BoxNotes.php` conflict in text, keep both sides. `FirstLetters::walk` must treat `BoxKind::Positioned` like `Float`. The test `other_properties_give_a_warning` then expects `"position" does not apply to ::first-letter`.
- Footnotes and named pages both change how a page is filled. Merge one, then bring the working branch into the other and review the result.
- ADR numbers: 0025 footnotes, 0026 SVG, 0027 positioning, 0028 named pages.

### Drop caps: what the review asked for

1. Copied text in PDFium gave `MMorning`, in MuPDF `orning`. Check with poppler, PDFium and MuPDF.
2. Right to left with a number or a Latin word in the first line: the letter went to the wrong word.
3. U+FDD0 in the input vanished.
4. A no-break space, `&emsp;`, U+3000 or `&shy;` before the letter prevented it.
5. A space at the end of the letter's own text box was lost.
6. Tests for: the keep-together limit, running elements, text not known yet, repeated headers, letter-spacing after the letter, right-to-left sides, hidden text, `MAX_UNITS`.
7. `content(first-letter)` and `target-text(…, first-letter)` take the whole letter, without the punctuation after it.

Commits `815149f`, `de51c8c`, `9135967`, `07739de` and `20aedc8` answer these. They are not reviewed.

## Order of work

First release 0.1, then version 1.0. There is no version 1.1: everything planned goes into 1.0. `docs/tasks.md` describes each task. O stands for Opus, S for Sonnet, H for Haiku.

1. **For release 0.1:** hardening, positioning, then the release check (PHP 8.4, 8.5 and 8.6, installation from scratch, licences, release notes, README, a review prompt for ChatGPT, a short report with a recommendation).
2. **Books:** drop caps, footnotes, named pages, hyphenation (5.14), Markdown (5.18, after footnotes).
3. **Layout:** flexbox and grid after positioning (3.1 to 3.4), SVG after hardening (8.2), user guides after SVG (8.3).
4. **Press:** bleed and crop marks after named pages (5.10), then imposition (5.11), the colour engine (5.17) and more for the press (5.25).
5. **The rest:** tagged PDFs after flexbox, grid and footnotes (5.15), signed PDFs after hardening (5.19), passwords (5.20), parts only for screen or print (5.21), running totals (5.22), receipts (5.23), warnings with file and line (5.24), maths after positioning (5.16), speed after flexbox and grid (8.5).
6. **Final project check** (8.4) after the last piece, then prepare version 1.0.

A package for Laravel follows after 1.0 in its own repository.

At most about six agents at a time: the machine has four cores.

## Decisions of the owner

- The lead merges a task into the working branch when its separate review passes, without asking each time.
- The lead asks when: a feature must be dropped, existing documents would clearly look different, something costs money or needs an account or certificate, a review keeps failing with a real choice, the speed goal cannot be reached, or anything should go to `main` or be published.
- **Only the owner approves a merge to `main` and publishing.** No pull request unless the owner asks; draft pull request 1 exists.
- Page numbers: four ways to choose from, plus none for title and contents. Done.
- Bangla letters for lists: both the short and the long row; the W3C style named `bangla` is left out because it confuses. Words for chapters in Bangla are approved. Other languages are invited from contributors.
- Drop caps in joined scripts (Arabic, Persian, Urdu, Pashto, Sindhi, Kurdish, Uyghur) work if asked for; the docs advise against them and show the whole first word enlarged or coloured. In Bangla the whole letter is enlarged. `initial-letter` is approved.
- HTML without a doctype stays in standards mode (`444fa80` was undone for this).
- Papyrus does not compete with Typst's own language; it stays with HTML, CSS and PHP, and Markdown.
- Speed goal: half the time of today for a Bangla book of 24,000 words (about 4 seconds), with identical output.
- Still open, can wait until 0.1 is ready: releases in steps (0.1, 0.2 books, 0.3 layout, 0.4 press, 0.5 the rest, 1.0), or only 0.1 and then 1.0.

For the release notes of 0.1: `<center>` and `align` now work as in browsers. Text in tables inside `<center>` starts at the left; `table { text-align: center }` centres it. `position`, `inline-block` and floats change documents that already used them.

## Only the owner can do

Approve `main`, publish on GitHub and Packagist, give an account for a speed test on cPanel hosting, test with a screen reader, print and fold a booklet, turn on "Private vulnerability reporting" on GitHub.

## Rules

- The repository is public. An unfixed security problem never goes into a commit, file, issue or pull request; tell the owner in chat only.
- Never open, download or copy the source of mPDF. No code from GPL, LGPL or AGPL projects. From other products only general ideas.
- No text from the owner's books, not even in tests. Rebuild a fault with made-up text.
- One agent builds, another one reviews. Findings go back to the builder and are checked again. All tests run before a merge.
- Documents that do not use a new feature stay byte-identical and at most 3 % slower. `Box` and `ComputedStyle` do not grow. `tests/Performance/table.php` with 5000 and 6000 rows at 128 MB needs 96 and 110 MB now.
- Hostile input ends in a PDF, a warning or a `PapyrusException` within 128 MB (ADR 0010).
- No test is skipped or switched off to get green. No force-push.
- Agents work in their own worktrees, commit often and do not push. Never use a bare `git stash`: it is shared by all worktrees.
- When agents stop at a usage limit: restart them after it resets, and tell the owner.
- The owner wants short updates in plain English with a small status table.

## Environment

PHP 8.4 or later with `gd`, `mbstring`, `dom` and `intl` as in CI (`.github/workflows`), Composer, Node with Playwright and Chromium for comparisons, poppler for reading PDFs, veraPDF for PDF/A (`PAPYRUS_VERAPDF` names its program; without it those tests are skipped).

`handoff/scripts/full.sh <folder>` runs all tests in four parallel parts; `S` names the folder for its logs. `ident.php <folder>` prints a fingerprint of each sample document, for the check that nothing changed. The other folders hold the comparison and random-test scripts of each task. They contain absolute paths of the old machine, so change these first. The scripts for hostile input are not here: ask the owner, or build them again from `tools/fuzz.php` on the hardening branch.
