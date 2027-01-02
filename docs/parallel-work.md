# Working in parallel

Several Claude sessions build Papyrus at the same time, each in its own container and on its own branch. One lead session assigns the tasks in [tasks.md](tasks.md), reviews and merges. These rules keep the branches easy to merge.

## Before you start

1. Read `docs/architecture.md`, `docs/adr/`, `docs/css-support.md`, `docs/testing.md` and your row in `docs/tasks.md`.
2. Set up: `apt-get install -y poppler-utils qpdf` if they are missing, then `composer install`. PHP 8.4 or later is required. If the container's PHP lacks an extension that only a development tool asks for, use `composer install --ignore-platform-req=ext-<name>`.
3. Run the checks once before changing anything, so that you know the starting state.

## While you work

- Stay within your task. Put new code in new classes, and keep changes to shared files small: other sessions change them too.
- Do not edit `README.md`, `docs/tasks.md`, `docs/plan.md`, `composer.json` or existing ADRs unless your task says so. In `docs/css-support.md` change only the rows of your feature.
- Never copy code from GPL, LGPL or AGPL projects: mPDF, dompdf, TCPDF, ivopdf and others. Permissively licensed code may be ported with its notice in `THIRD_PARTY_NOTICES.md`.
- Add no runtime dependency. If one seems necessary, report it with its licence, maintenance, PHP versions and transitive dependencies.
- Record a significant decision in an ADR with the number given in your task.
- PHP extensions: only `dom`, `mbstring` and `zlib`; `gd` is optional. No binaries, no FFI, no system fonts, no network access while rendering. The output is the same every time.
- All lengths are CSS pixels. Only `src/Pdf` knows points.
- Unsupported CSS gives a warning, never silently wrong output.
- Hostile input must end in an exception or a warning within 128 MB. Long loops call `Budget::check()`; new kinds of input get a limit in `Limits`.
- Do not use `\X` or `\p{Greek}`-style script classes in patterns, because their meaning depends on the PCRE version. Use `src/Text/Clusters.php`, `\p{sc:...}` or explicit ranges.
- Generated tables come from a script in `tools/`, with the source and its licence named.
- Comments are short and say why, not what.

## Before you hand over

- `composer test`, `composer analyse`, `composer deps` and `composer bench` pass. Run them in parallel; they are independent.
- Look at rendered pages as images (`pdftoppm -r 100 -png`) and compare them with what the CSS asks for.
- Existing visual references change only if the task changes the appearance on purpose. Explain each one.
- Push to your own branch. Do not open a pull request, and do not merge or push to any other branch. The lead does that after a review by another session.
- The repository is public. Do not describe an unfixed security problem in a commit, file or issue; report it to the lead only.

Then report to the lead session: the branch and commit, what works, what does not, numbers you measured, decisions a reviewer should look at, and changes needed in shared files. Report what you verified and what you did not.
