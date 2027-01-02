# Discovery report

What Papyrus is today, what is good, what is missing, and what to do before it is announced. Based on the code of the working branch at commit `823fd8f` on 2 January 2027, and on a fresh Composer installation of it. Statements in the README were checked against the code, not copied.

Companion documents: [features](FEATURE_MATRIX.md), [competition](COMPETITIVE_ANALYSIS.md), [website](WEBSITE_SPECIFICATION.md), [AI agents](AI_AGENT_STRATEGY.md), [roadmap](IMPLEMENTATION_ROADMAP.md).

## Summary

Papyrus is a PHP library that turns HTML and CSS into PDF files without a browser or any other program. Its engine is further along than its packaging. Long tables, books, Bangla, Hindi and Arabic text, PDF/A and e-invoices work. But nobody can install it in the normal way: there is no release, no entry on Packagist, and the main branch on GitHub has no code.

**The first job is therefore not the website. It is a first release that can be installed, with a finished security review.**

## Architecture as built

```
HTML → DOM → cascade → box tree → layout, page by page → drawing commands → PDF
```

| Stage | What happens | Main classes |
|---|---|---|
| Input | The markup is checked for size and nesting, then read by PHP 8.4's HTML5 parser | `Document`, `Html\MarkupGuard`, `Html\HtmlLoader` |
| CSS | Own tokenizer, parser and cascade with layers, nesting and variables. Selectors run on PHP's DOM, or on own code | `Css\Parser`, `Css\Cascade`, `Css\Selector` |
| Boxes | Elements and their styles become a tree of boxes that is never changed afterwards | `Html\BoxBuilder`, `Style\ComputedStyle` |
| Text | Own shaping for Arabic and Indic scripts, mixed directions, line breaking by the Unicode rules | `Text\Shaping\Shaper`, `Text\Bidi\Bidi` |
| Layout | One page at a time. A box receives the room that is left, and returns what fitted and a token that says where to go on | `Layout\BlockLayout`, `TableLayout`, `BreakToken`, `Fragment` |
| Pages | Page rules, margin boxes, running titles, page numbers | `Paged\PageRenderer`, `Paged\MarginBoxes` |
| Painting | Boxes become a list of commands in CSS pixels | `Paint\Painter`, `Paint\Command` |
| PDF | Only this part knows the PDF format. It rests on an own copy of the MIT-licensed php-pdf | `Pdf\PhpPdfBackend`, `Pdf\Engine` |
| Import | Reads pages of existing PDFs for letterheads and merging | `Import\Composer`, `PdfSource` |

Decisions are recorded in [21 ADRs](../adr/README.md), and the working of the whole in [architecture.md](../architecture.md).

**Size:** about 58,000 lines in `src`, of which about 15,200 are the copied PDF engine. The package takes 14 MB when installed; 8.4 MB of that are fonts.

## Strengths

| Strength | Evidence |
|---|---|
| Page breaks are part of the layout, not a later cut | A table row with 1,500 words, higher than a page, keeps every word. Two of the other tools lost text in the [same test](COMPETITIVE_ANALYSIS.md#our-tests) |
| Asian scripts without a program or service | Joined letters for Bangla, Hindi and Arabic in plain PHP |
| Honest about limits | Most CSS that is not supported gives a warning. In our test, Dompdf ignored flexbox without one |
| No packages needed at run time | Only `dom`, `mbstring` and `zlib` |
| Same input, same file | With a fixed date, the bytes are equal. Useful for tests and archives |
| Clear layers | PDF knowledge stays in one folder; layout keeps no hidden state |
| Testing | More than 4,200 tests, browser comparisons, part of the Web Platform Tests, veraPDF, three PHP versions |
| Licence | MIT. mPDF is GPL-2.0, Dompdf LGPL-2.1, TCPDF LGPL-3.0 |

## Technical debt

| Item | Why it matters | Suggestion |
|---|---|---|
| Large classes: `Pdf/Engine/Document.php` (2,010 lines), `Html/BoxBuilder.php` (1,334), `Layout/TableLayout.php` (902), `Layout/BlockLayout.php` (899) | Several branches change them at once, and merges conflict | Split `BoxBuilder` after the open branches are merged, not before |
| Copied PDF engine | Its authors' corrections do not arrive by themselves; 57 known messages of the static analysis are accepted | Check the original project at each release, and reduce the list |
| Time of development | The code is days old, not years. Few people have used it | A public beta with real documents before 1.0 |
| Warnings are plain text | A program cannot sort or filter them | Add a code, and the place in the source where known |
| One exception class | A caller cannot tell "too large" from "broken font" | Subclasses, without changing the base class |

## Performance and scale

- Measured results stand in the [speed comparison](COMPETITIVE_ANALYSIS.md#speed-and-memory).
- Layout goes page by page, but the whole document, its styles and the finished PDF stay in memory. Very large documents therefore need memory in proportion to their size.
- There is no cache between two runs: fonts and style sheets are read each time.
- A render has a time limit, 120 seconds by default. Large documents belong in a queue, not in a page request.
- There is no parallel work inside one document. Many documents at once work in separate PHP processes.

## Security

Details of open problems never belong in this public document. In general terms:

- **Good:** files only from a folder that the caller names, no network, no scripts, no server fonts, limits on size, time and memory.
- **Under way:** a hardening round and a separate security review, both before the first release.
- **Until then:** use it only with HTML you trust. The README says so.
- **Missing:** `SECURITY.md`, private reporting on GitHub, a statement about which versions receive fixes, and automatic alerts on GitHub.
- **Instruction to correct:** `CONTRIBUTING.md` asks people to open a public issue that says they found a problem. Private reporting on GitHub replaces that.

If fonts can be loaded from the web one day, that must be a choice of the developer, with a fixed list of hosts and a local copy. The documents that promise "no network" must then change too.

## The public API

| Point | Finding |
|---|---|
| Shape | `Papyrus::html()` or `file()`, settings on `Document`, `render()`, then `PdfResult`. Small and easy to remember |
| Consistency | Settings return the document. Page parts accept HTML. Sizes accept CSS lengths |
| What is public? | Not written down. Classes in the top `Papyrus` namespace are for users (`PageNumbering`, `BookWord`, `Limits`, `Attachment`, `PdfSource`), but some hold members marked `@internal` |
| Showing a PDF in the browser | No helper in the main API; the mPDF adapter has one. Every web project needs it |
| Names | `facturX()` and `pdfA()` follow the standards. `letterhead()` and `numberHeadings()` say what they do |

**Before 1.0:** write down which classes are public, and check in CI that they don't change by accident.

### Missing abstractions and extension points

No interface is offered to users. `PdfBackend`, `FontProvider`, `ImageSource` and `InlineLayout` are internal. That is right before 1.0, because a public interface can't be changed freely. Candidates for later, in this order:

1. **Source of files:** pictures and fonts from a storage service, without giving up the folder rule.
2. **Cache:** prepared fonts and style sheets between two runs.
3. **Own elements:** as `<barcode>` works today.
4. **Listener for warnings and progress**, for logs and queues.

## Repository

| Item | State |
|---|---|
| Release, tag, Packagist | None. The name `redgwan/papyrus` is free on Packagist |
| `main` branch | README, licence and pictures only, so the README's links to documentation and examples don't work there. Its README is older than the working branch |
| GitHub description, topics, homepage | Empty |
| README, licence, third-party notices, contributing guide, language form | Present |
| `CHANGELOG`, `SECURITY.md`, code of conduct, `AGENTS.md` | Missing |
| Continuous checks | Tests on PHP 8.4, 8.5 and 8.6, Web Platform Tests, speed, static analysis at level 8, licences, veraPDF |
| Automatic release, generated API documentation | Missing |
| Contributors | Development so far has been by the project's own team and tools, in one week |

### Composer

- Installing from a copy of the branch works, and the first README example makes a PDF.
- `composer.json` lacks `homepage`, `support` and `suggest` for `gd`.
- Keywords cover pdf, html, css, print, invoice and mpdf. Useful additions: `html-to-pdf`, `pdf-generator`, `pdf-a`, `factur-x`, `zugferd`, `bangla`, `arabic`, `typesetting`.
- Packagist [no longer lets a published version change](https://blog.packagist.com/immutable-versions-on-packagist/). A faulty tag needs a new version number.
- **Version rules to publish:** 0.x may change the API in a minor version, with a note in the changelog. From 1.0, semantic versioning. Changes to the look of a PDF are listed for every release, because users compare documents.
- **PHP 8.4 as minimum** closes out older servers. It can't be lowered, since the HTML parser belongs to PHP 8.4. Say it at the top of every page.

## Developer experience

| Step | Today | Wanted |
|---|---|---|
| Install | Not possible from Packagist | One command |
| Check the server | Composer reports missing extensions | The same, plus a page for cPanel |
| First PDF | One README example, works | The same, plus what to do if something fails |
| Pictures don't show | A warning, if the developer looks | Say it in the first guide: name the folder, read the warnings |
| Send to the browser | Write the headers yourself | A method, or a documented snippet |
| Laravel | Nothing | A page first, a small package later |
| Find a CSS property | A long, exact table in the repository | The same with search |

## Gaps in the documentation

1. No list of the public classes and methods.
2. No guide for Laravel or Symfony.
3. No page on shared hosting, although that is the main promise.
4. No explanation of the limits: which exist, and when to raise them.
5. "Use this instead" for flexbox and grid is missing. It will be the most common question.
6. The mPDF guide says in one place that `float` may not work yet. It does.
7. The README compares with mPDF 8.3; 8.4.0 came out on 30 December 2026. Its Dompdf entry on PDF/A should say PDF/A-3b, and its LaTeX entry on split rows could say that `longtable` breaks only between rows.

### Gaps for AI agents

No `AGENTS.md`, no skill, no `llms.txt`, no API list, and no package that could be found. See the [strategy](AI_AGENT_STRATEGY.md).

## Technical risks

| Risk | Likelihood | Effect | Answer |
|---|---|---|---|
| A hostile document exhausts a server | Medium | High | Hardening and review before release; limits; clear advice |
| Users expect full browser CSS | High | Medium | Say "no flexbox" early; warnings; then build flexbox |
| Few servers have PHP 8.4 | Medium | Medium, falling with time | State it clearly |
| A script looks wrong, and nobody in the team can read it | Medium | High for those users | Readers for each language; until then mark as "not checked" |
| Dependence on one owner | High | High | Contributing guide, written decisions, more maintainers |
| Output changes between versions | Medium | Medium | Comparison pictures in CI, notes in the changelog |
| Claims about competitors grow old | High | Low | Dates and versions on every comparison |

## Website requirements that follow

- It can't open before the first release, since the install command would fail.
- It needs the "instead of flexbox" page, a shared-hosting page and an API list at launch.
- Its content must come from the repository, or it will drift.
- Details: [website specification](WEBSITE_SPECIFICATION.md).

## Final assessment

**1. What Papyrus is.** A PHP library that composes documents from HTML and CSS and writes them as PDF. It is not a browser, not a document language, and not yet a typesetting engine: hyphenation, footnotes and maths are missing.

**2. What is technically distinctive.** Page breaks inside the layout, shaping of Bangla, Hindi and Arabic in plain PHP, paged media for books through CSS, e-invoices built in, no packages and no programs, and the MIT licence. Each exists somewhere else; no other PHP library we looked at has all of them.

**3. What must improve before a public launch.** The security review, a tagged release on Packagist, the code on `main`, `SECURITY.md` and a changelog, a list of the public API, correct comparison rows, and the page on what to use instead of flexbox.

**4. How it can compete.** With mPDF and Dompdf: by licence, modern CSS, scripts and long tables. With TCPDF: by offering its users a place to go before 31 December 2027. With Typst and LaTeX: not on their ground. Papyrus serves PHP applications whose authors know HTML. See the [analysis](COMPETITIVE_ANALYSIS.md).

**5. How AI agents discover and adopt it.** Through Packagist and GitHub, then one skill that states the limits first. See the [strategy](AI_AGENT_STRATEGY.md).

**6. Recommended architecture for papyrus.redgwan.com.** Static files made with Astro Starlight from the Markdown of a tagged release, uploaded by GitHub Actions to the existing hosting. Search in the browser, no server code.

**7. Priorities.** First the release (P0), then documentation and website (P1), then agent files (P2), then packages for frameworks and wider growth (P3). See the [roadmap](IMPLEMENTATION_ROADMAP.md).

## Open questions

1. Which readers can check Hindi, Urdu, Arabic and the scripts of South India?
2. Should Thai, Khmer and similar scripts get a warning now, and support later? Today they come out wrong in silence.
3. How do the PDFs behave in Acrobat, Apple Preview and screen readers? Not tested here.
4. Is there a test with a real cPanel host? All measurements come from a development machine.
5. Who maintains Papyrus besides the owner?
