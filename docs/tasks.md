# Task breakdown

Models: **H** = Haiku, **S** = Sonnet, **O** = Opus 5.6. Fable is not used.

## In progress

The lead session hands out the tasks and merges; builders and reviewers are separate agents, each in its own worktree.

| Task | Branch | State on 2027-01-02 |
|---|---|---|
| 4.3, 4.4 | merged | Done |
| 2.8, 2.9 | merged | Done |
| 5.1, 5.3 | merged | Done |
| Hardening against hostile HTML | `claude/task-hardening` | Nearly done; finish open points, merge working branch in, all tests, security review, merge. Release 0.1 waits for it |
| 4.1, 4.6 | merged | Done |
| 7.1, 7.2 | merged | Done |
| 8.1 Gradients and effects | merged | Done |
| 8.2 Basic SVG | `claude/task-svg` | Built; security review passed at `d9c3ac3`, small fixes after it. Waits for hardening |
| 2.5, 2.6 | merged | Done |
| Layout bugs found by the browser tests | merged | Done |
| 2.7 | merged | Done |
| 5.9 | merged | Done |
| 5.27 | merged | Done |
| 5.12, 5.13 | merged | Done. Only the Bangla letters and words are checked by a reader |
| 5.6 | merged | Done, with a setting for front pages and chapters |
| 2.10 | merged | Done, with the layout bugs above |
| 5.2 Footnotes | `claude/task-footnotes` | Mostly built; finish measuring speed, all tests, review |
| 5.7 Named pages | `claude/task-named-pages` | Mostly built; finish the browser test list, all tests, review |
| 2.3 Floats | merged | Done, ADR 0019 |
| 2.4 Positioning and `inline-block` | `claude/task-positioning` | Built, with docs and visual tests; merge working branch, all tests, comparison, review. Release 0.1 waits for it |
| 5.8 Drop caps, with `initial-letter` | `claude/task-drop-caps` | Reviewed at `ef4b511`; fixes and `initial-letter` committed after that. Needs docs, all tests, second review |
| Small fixes (`<hr>`, captions, faster floats, missing tests) | merged | Done |
| Nested tables with a set width, `align` and `<center>` | merged | Done |

## How each task runs

1. A builder works in its own session and branch, under the rules in [parallel-work.md](parallel-work.md).
2. A different agent reviews the change against the acceptance criteria. Sonnet reviews by default; Opus reviews tasks built by Opus.
3. Tasks marked **sec** get a separate security and privacy review (Sonnet).
4. The orchestrator merges into the working branch and runs all tests. The user approves merges into the main branch.
5. Escalation: Haiku to Sonnet, or Sonnet to Opus, only after one failed fix attempt or a design problem.
6. Significant decisions get an [ADR](adr/README.md). Major architectural changes also get an [independent review](review/README.md) by ChatGPT **before** implementation. Its findings are checked against the source before anything changes.

## Phase 1: basic documents

| ID | Task | Needs | Model | Why this model | Done when |
|---|---|---|---|---|---|
| 1.1 | Layout contracts: fragments, break tokens, display list, font and backend interfaces | - | O | Every later phase builds on it | Interfaces and `docs/architecture.md` exist; static analysis passes |
| 1.2 | Finish and test the drafted CSS parser | - | S | Edge cases, but the spec is clear | Tests cover nesting, layers, `@page`, malformed CSS and specificity |
| 1.3 | Named-colour table | - | H | Data entry from the CSS spec | All 148 names present; spot-check test passes |
| 1.4 | Values, `calc()`, `var()`, shorthands, cascade | 1.1, 1.2, 1.3 | S | Large but fully specified | Computed-style tests pass; invalid or unknown CSS gives a warning |
| 1.5 | Fonts, text measuring, fallback, php-pdf backend | 1.1 | S | Standard adapter work | Measured width matches PDF text width; no system fonts are read |
| 1.6 | Asset loader and limits (**sec**) | 1.1 | S | Small, security-sensitive | Traversal, symlink, `phar://` and oversize tests fail safely |
| 1.7 | Block layout: margin collapsing and page breaks | 1.4 | O | Hardest logic in the phase | Break, orphan, widow and forced-break tests pass; no input loops forever |
| 1.8 | Inline layout and line breaking | 1.4, 1.5 | S | Known algorithms | Wrapping, whitespace, alignment and mixed-font tests pass |
| 1.9 | Painting: backgrounds, borders, lists, images, links, bookmarks (**sec**) | 1.6, 1.7, 1.8 | S | Standard feature work | Display-list tests pass; unsafe link schemes are rejected |
| 1.10 | `@page`, headers, footers, page numbers | 1.7, 1.8 | S | Moderate, builds on 1.7 | "Page X of Y" is right on every page |
| 1.11 | Public API | 1.9, 1.10 | H | Thin wrapper with a fixed signature | README example runs |
| 1.12 | PHPUnit, PHPStan and GitHub Actions setup | - | H | Boilerplate | CI runs on PHP 8.4, 8.5 and 8.6 |
| 1.13 | End-to-end tests and speed budget | 1.11, 1.12 | S | Needs judgement about coverage | Text extraction matches; 50 pages stay under 128 MB and 30 s |

## Phase 2: tables, floats, positioning (release 0.1)

| ID | Task | Needs | Model | Why this model | Done when |
|---|---|---|---|---|---|
| 2.1 | Table column sizing, spans, `border-collapse` | 1.13 | S | Well-documented algorithm | Width and border-conflict tests pass |
| 2.2 | Tables across pages: repeated headers, split rows, rowspans | 2.1 | O | Interacts with every breaking rule | Long and nested tables lose no rows |
| 2.3 | Floats and `clear` | 1.13 | O | Changes block, inline and breaking logic together | [ADR 0019](adr/0019-floats.md) is reviewed and its work packages are done. Text wraps beside and below floats, across pages |
| 2.4 | Positioning and `inline-block` | 2.3 | S | Contained feature | Position tests pass |
| 2.5 | Browser-test runner (web-platform-tests) | 1.13 | S | Tooling with some design | Runs a chosen list and reports a pass rate |
| 2.6 | Generated CSS support table | 2.5 | H | Formats existing results | Table regenerates from test output |
| 2.7 | Sample invoice and report templates | 2.2 | H | Simple HTML | Both render without warnings |
| 2.8 | Memory and time for many shapes of document | 2.2 | S | A measuring script with judgement about the results | Each shape ends in a complete PDF or a Papyrus exception within 128 MB; results are in `docs/testing.md` |
| 2.9 | Faster large tables | 2.2 | O | Needs profiling across layout and text | The benchmark's 5,000 rows with wrapped text take under 8 s on the machine where they took 15 s; output stays the same |
| 2.10 | Fixed table layout: percentages against border spacing, 4 px off Chromium | 2.1 | H | One rule in `TableColumns` | A cell after a percentage column starts where Chromium puts it |

## Phase 3: flex and grid

| ID | Task | Needs | Model | Why this model | Done when |
|---|---|---|---|---|---|
| 3.1 | Flex on a single page | 2.4, 2.5 | S | The spec gives the algorithm step by step | Chosen flex tests pass |
| 3.2 | Grid on a single page | 2.4, 2.5 | S | Same as 3.1 | Chosen grid tests pass, including areas |
| 3.3 | Flex and grid across pages | 3.1, 3.2, 2.2 | O | The spec leaves room for judgement | No lost or overlapping content over many pages |
| 3.4 | Select and list flex/grid tests | 2.5 | H | Mechanical filtering | List excludes tests that need JavaScript |

## Phase 4: world scripts

| ID | Task | Needs | Model | Why this model | Done when |
|---|---|---|---|---|---|
| 4.1 | Draw outside-shaped glyphs; subset CFF fonts | Decision A | S | Contained change in known files | Copied text is correct; a CJK page is under 200 KB |
| 4.2 | OpenType substitution and positioning engine (**sec**, parses font files) | 1.5 | O | Complex binary format; all scripts rely on it | Matches HarfBuzz on feature tests |
| 4.3 | Right-to-left text and mixed direction | 1.8 | S | Unicode supplies the algorithm and tests | Unicode bidi test file passes |
| 4.4 | Arabic, Urdu, Hebrew | 4.1, 4.2, 4.3 | S | Rules are well documented | Word lists match HarfBuzz |
| 4.5 | Bangla, Hindi and other Indic | 4.1, 4.2 | O | Hardest shaping rules, subtle errors | Word lists match HarfBuzz; a fluent reader approves |
| 4.6 | CJK line breaking and font collections | 4.1 | S | Table-driven rules | Line-break tests pass |
| 4.7 | HarfBuzz comparison script and word lists | - | H | Extends the Phase 0 script | At least 200 words per script in CI |
| 4.8 | A warning for text in Thai, Lao, Khmer, Burmese and Sinhala, for the first release candidate | 4.2 | H | One check on the script of a text | Each of the five scripts gives one plain warning per document; other documents pay nothing |
| 4.9 | Shaping of Thai, Lao, Khmer, Burmese and Sinhala, each with a font under a free licence. **Required for 1.0** | 4.2, 4.7 | O | Khmer and Burmese reorder letters by their own rules | Word lists match HarfBuzz; a fluent reader of each script is sought |
| 4.10 | Line breaks between words in Thai, Lao, Khmer and Burmese, which are written without spaces. **Required for 1.0** | 4.9 | O | Needs word lists with a suitable licence, small and fast enough for shared hosting | Breaks agree with an independent tool on a sample text; the 128 MB limit holds |

## Phase 5: document features

| ID | Task | Needs | Model | Why this model | Done when |
|---|---|---|---|---|---|
| 5.1 | Counters, `target-counter()`, table of contents | 1.13 | S | Two-pass approach already decided | Page numbers are right even when the TOC grows |
| 5.2 | Footnotes | 2.2 | O | Notes change where the page ends | Every note sits on its reference's page or continues |
| 5.3 | Running headers and `string-set` | 5.1 | S | Builds on margin boxes | Chapter title is right on each page |
| 5.4 | Barcodes: QR, Code 128, EAN-13 | 1.9 | H | Wraps existing encoders | An independent decoder reads each one |
| 5.5 | Merge, letterhead, watermark (**sec**, reads outside PDFs) | 1.11 | S | Uses the import tested in Phase 0 | Hostile PDFs fail cleanly |
| 5.6 | Page numbers that start again: `counter-reset`, `counter-set` and `counter-increment` of `page` | 5.1 | S | One value carried through the page loop | Front pages and chapters count on their own; contents, links and margin boxes show the same numbers; other uses give a warning |
| 5.7 | Named pages: the `page` property, `@page name`, `@page :blank`, and breaks to a left or right page | 2.3, 5.6 | O | Changes the width and margins between pages; needs an ADR | A picture page to the paper's edge, a title page without header and a chapter that starts on a right-hand page work in one document |
| 5.8 | Drop caps: `::first-letter`, with `float` or `initial-letter` | 2.3 | S | Contained once floats exist | Right letter in Latin, Bangla and Arabic, joined letters kept whole |
| 5.9 | `object-fit` and `object-position` for images | 1.9 | H | One calculation | Matches Chromium for all values |
| 5.10 | Pages for the press: `bleed` and `marks` in `@page`, with the PDF's trim and bleed boxes | 5.7 | S | The page grows around an unchanged layout | Backgrounds reach the bleed edge, crop marks stand outside it, the boxes are right, the text does not move |
| 5.11 | Imposition (**sec**, reads outside PDFs): stapled booklets, and perfect-bound sections with 2, 4, 8 or 16 pages a side; creep, binding gutter, marks, right-bound books | 5.5, 5.10 | O | Page order, rotation and creep are easy to get wrong; needs an ADR | A test that folds the sheets reads pages 1, 2, 3 and so on for every scheme; hostile PDFs fail cleanly |
| 5.12 | Letters of every supported script as counter styles, such as অ, আ and ক, খ, for lists, headings and page numbers | 5.1 | S | Tables of letters in the existing counter code | Each script has its letters in the usual order, from a named source; a reader has checked them |
| 5.13 | Words for the parts of a book in every supported language (chapter, part, appendix, annex, figure, table and others), and a setting that numbers headings with them | 5.12 | S | A table of words and the existing counters | "অধ্যায় ১", "পরিশিষ্ট ক" and "第1章" come from one setting each; a reader has checked the words |
| 5.14 | Hyphenation: `hyphens` (`auto`, `manual`, `none`) by `lang`, soft hyphens, limits for short words, a list of own exceptions | 2.3 | O | Touches line breaking; the licence of each language's patterns must allow MIT use | Known words of each language break where a dictionary says; copied text has no extra hyphens; documents without it are unchanged |
| 5.15 | Tagged PDFs for screen readers: headings, paragraphs, lists, tables with header cells, links, picture descriptions (`alt`), notes, language and reading order | 3.3, 5.2 | O | Every painted item must know its element, also across pages; needs an ADR | veraPDF passes PDF/UA-1 and PDF/A-2a; a blind or low-vision reader or a screen reader test confirms the order |
| 5.16 | Maths and science: MathML Core as browsers show it, with a bundled maths font under a free licence; `$...$` in LaTeX notation as a second step | 2.4 | O | Its own small layout engine (fractions, roots, stretched brackets, matrices); needs an ADR | Chosen web-platform-tests for MathML pass; formulas in text, tables and across pages match a browser closely; unknown commands warn |
| 5.17 | Colour engine: RGB to CMYK for text, lines, gradients and pictures through the printer's ICC profile, with a free default profile; pure black text; `device-cmyk()`; PDF/X-4 | 5.10 | O | Colour maths and a strict standard; needs an ADR | Colours match a reference colour engine within a small tolerance; black text uses black ink only; an independent checker accepts the PDF/X-4 files |
| 5.18 | Markdown as input: `Papyrus::markdown()`, with tables, footnotes, heading ids and raw HTML allowed only on request; a plain default style sheet for books and reports | 5.2 | S | An existing parser does the reading; the licence and dependency check comes first | The CommonMark examples give the HTML the specification says; a whole book from Markdown files has contents, chapters and notes; hostile Markdown ends cleanly |
| 5.19 | Signed PDFs (**sec**): a digital signature with the caller's certificate, visible or invisible, as PAdES; optional time stamp through a function the caller gives; `openssl` needed only for this | 5.5 | O | Cryptography and byte-exact files; needs an ADR | Independent checkers accept the signature, also in PDF/A files; one changed byte makes it invalid; keys and passwords never reach a file, log or message |
| 5.20 | Password-protected PDFs (**sec**): AES-256, a password to open, another for the owner, permissions; refused together with PDF/A | 5.19 | O | Cryptography | Other programs open the files with the right password only; no password in a log or message |
| 5.21 | Parts that show only on screen or only in print, as PDF layers | 5.5 | S | A known PDF feature, not allowed everywhere in PDF/A | Viewers and printers follow it; PDF/A levels that forbid it give a clear error |
| 5.22 | Running totals where a table breaks: rows shown only at a page break, with the value carried on | 5.3, 3.3 | O | Changes repeated headers and footers | "Carried forward" and "brought forward" are right on every page of a long invoice |
| 5.23 | Receipts: a page as long as its content | 5.7 | S | One extra rule for the page height | A receipt of any length is one page with the right height |
| 5.24 | Warnings that name the line and the file of the CSS or HTML | 1.3 | S | Positions carried through the parser without growing the boxes | Every CSS warning has its line; memory and speed stay within 3 % |
| 5.25 | More for the press: cards and labels, several jobs on one sheet, colour bars, cutter marks; rotate, resize, crop, mirror and shift finished pages (**sec**, reads outside PDFs) | 5.11 | S | Builds on the imposition | Places and sizes measured in the PDF are right; hostile PDFs fail cleanly |
| 5.27 | Photos as they come: turn JPEG pictures by their EXIF orientation, as browsers do, and show CMYK JPEG pictures from different programs in the right colours | 5.9 | S | Two known faults in reading pictures | Phone photos stand upright; CMYK pictures with and without the Adobe marker look as in a browser |

These come from the wishes of the user; some follow ideas of [Fagus](https://github.com/nforst/fagus).

## Phase 6: archives and e-invoices

| ID | Task | Needs | Model | Why this model | Done when |
|---|---|---|---|---|---|
| 6.1 | PDF/A-3b with attachments | Decision A | S | The failing rules are known | veraPDF passes with an attachment |
| 6.2 | Factur-X / ZUGFeRD | 6.1 | S | Published standard | An independent invoice validator accepts it |
| 6.3 | veraPDF in CI | 1.12 | H | Setup already worked in Phase 0 | CI fails on a broken file |

## Phases 7 and 8: migration and 1.0

| ID | Task | Needs | Model | Why this model | Done when |
|---|---|---|---|---|---|
| 7.1 | mPDF adapter (**sec**, licence check) | 5.5 | S | Maps calls; no mPDF code may be used | Listed calls work; others throw a clear error |
| 7.2 | Migration guide | 7.1 | H | Documents finished behaviour | Every listed call has an example |
| 8.1 | Gradients, radius, shadows, transforms, blend modes | 1.9 | S | Independent visual features | Reference images match |
| 8.2 | Basic SVG (**sec**) | 8.1 | S | Contained subset | Samples match; no outside files load |
| 8.3 | User documentation | 7.1, 8.2 | H | Describes finished features | Every code sample runs |
| 8.5 | Speed: measure where the time goes, first in joined scripts such as Bangla, and halve it where possible | 3.3 | O | Must not change any output | The Bangla book of 24,000 words takes half the time of December 2026; output byte-identical |
| 8.4 | Whole-project review and 1.0 sign-off | all | O | Judges the system as a whole | All checks pass; user approves release |
| 8.6 | The six documents in `docs/discovery/` written again from the finished code: feature matrix, report, comparison, website, agent files, roadmap. Until then they stay as they were on 2 January 2027 | 8.4 | S | Needs checking against code and other tools | A second agent finds no wrong statement |

## Decisions and inputs from the user

- **A (decided):** keep our own MIT copy of php-pdf's PDF layer, with its notice, and make the changes there.
- **B:** a real cPanel account for the speed test.
- **C (Phase 4):** a fluent reader for Hindi, Arabic and Urdu. Bangla: the project owner checked the certificate and a sheet of difficult words on 30 December 2026 and found them correct.
