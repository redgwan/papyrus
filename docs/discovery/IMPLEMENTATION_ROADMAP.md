# Implementation roadmap

From a library that can't be installed yet to one that people and coding agents can find and trust. Order matters more than dates, so there are none. The engine's own tasks stay in [tasks.md](../tasks.md).

| Phase | Goal | Starts when |
|---|---|---|
| **P0** | Essential foundations: a safe first release | Now |
| **P1** | Documentation and website | The API of 0.1 is settled; the site opens after the release |
| **P2** | AI integration | The release is on Packagist |
| **P3** | Ecosystem growth | P0 to P2 are done and real users exist |

Priority: **A** blocks the phase, **B** belongs to it, **C** can wait.

## P0: essential foundations

| # | Work | Priority | Depends on | Done when |
|---|---|---|---|---|
| 0.1 | Finish the hardening round | A | - | A separate security review passes, and its tests are in CI |
| 0.2 | Merge positioning | A | - | Reviewed; small documents compared with Chromium; documents without it unchanged |
| 0.3 | Decide which classes are public | A | - | A list in the documentation, and a check in CI that fails when it changes |
| 0.4 | `SECURITY.md`, private reporting, alerts on GitHub | A | Owner switches them on | A test report arrives privately; `CONTRIBUTING.md` points there |
| 0.5 | `CHANGELOG.md` and version rules | A | 0.3 | 0.1 is described, with known limits |
| 0.6 | Correct the README and the mPDF guide | A | 0.1, 0.2 | Every example runs in CI; each comparison has a version and a source |
| 0.7 | Complete `composer.json`: homepage, support, suggestions, keywords | B | - | `composer validate --strict` passes |
| 0.8 | Check the release on PHP 8.4, 8.5 and 8.6 and on one real cPanel host | A | 0.1, 0.2 | A fresh installation makes all samples on each |
| 0.9 | Code to `main`, tag, Packagist, GitHub description and topics | A | All above, and the owner's yes | `composer require redgwan/papyrus` works in an empty folder |
| 0.10 | Release steps written down and partly automatic | B | 0.9 | The second release follows the list without a question |

**0.9 can't be taken back:** a name on Packagist and the contents of a published version are fixed.

## P1: documentation and website

| # | Work | Priority | Depends on | Done when |
|---|---|---|---|---|
| 1.1 | Getting started, installation, shared hosting | A | 0.3 | Three outside developers succeed without help |
| 1.2 | "Use this instead" for flexbox, grid and other missing CSS | A | - | Each ignored feature in the CSS list has an answer |
| 1.3 | API reference made from the code | A | 0.3 | Built in CI; every public method has a description |
| 1.4 | Examples that run as tests | A | - | No code in the documentation that CI doesn't run |
| 1.5 | Laravel and plain PHP pages; then Symfony | A / B | 0.9 | Each was tried in a new application |
| 1.6 | Guides: invoice, moving from mPDF; then certificate, book, e-invoice | A / B | 1.1 | Each ends with a PDF that the reader can compare |
| 1.7 | Starlight site with the brand, both themes and search | A | 1.1 to 1.4 | [Acceptance list](WEBSITE_SPECIFICATION.md#acceptance-before-launch) |
| 1.8 | DNS, hosting, upload from GitHub | A | Owner | A build can be put online and taken back |
| 1.9 | Comparison pages for mPDF and Dompdf; then Typst and LaTeX | B / C | 1.7 | Test files published, versions and dates shown |
| 1.10 | Sitemap, descriptions, previews, Search Console | B | 1.7 | The fifteen main pages are indexed |

## P2: AI integration

| # | Work | Priority | Depends on | Done when |
|---|---|---|---|---|
| 2.1 | `AGENTS.md`, and `CLAUDE.md` that includes it | A | - | An agent runs the right checks for a small change without further help |
| 2.2 | The `papyrus-pdf` skill | A | 0.9, 1.2, 1.3 | The specification's validator passes; all examples run |
| 2.3 | Evaluation with ten tasks | A | 2.2 | Better results with the skill than without it |
| 2.4 | Plugin marketplace file | B | 2.2 | Installs in Claude Code and Codex |
| 2.5 | Laravel Boost guideline and skill | B | 2.2 | Boost offers them in a new application |
| 2.6 | `llms.txt`, `.md` copies of pages | B | 1.7 | Made by the build |
| 2.7 | Context7 entry | C | 0.9 | Shows the released documentation |
| 2.8 | `/ai-agents` page | B | 2.2 | One tested command for each agent |

An MCP server is not planned; the [strategy](AI_AGENT_STRATEGY.md#should-papyrus-have-an-mcp-server) says why.

## P3: ecosystem growth

| # | Work | Priority | Depends on | Done when |
|---|---|---|---|---|
| 3.1 | Method to send the PDF to a browser | A | 0.3 | The Laravel, Symfony and plain PHP pages use it |
| 3.2 | Package for Laravel | B | 1.5, and requests from users | Settings, a facade and a download answer, tested on supported versions |
| 3.3 | Codes for warnings, kinds of exceptions | B | 0.3 | Programs can filter them; old code still works |
| 3.4 | Markdown method | B | [Tasks](../tasks.md) | Documented and tested |
| 3.5 | Guide for people leaving TCPDF | B | 1.7 | Online well before 31 December 2027 |
| 3.6 | Readers for Hindi, Urdu, Arabic and South Indian scripts | A | - | The language table shows who checked what |
| 3.7 | Public extension points: files, cache, own elements | C | 1.0 | One real use for each before it is published |
| 3.8 | Public speed page with files to repeat it | C | 1.7 | Somebody else gets similar results |
| 3.9 | A second maintainer | A | - | Two people can publish a release |

## What could change this order

- **The security review finds something large.** Then everything waits, and the site too.
- **Nobody installs 0.1.** Then guides and comparisons come before new features.
- **The first questions are all about flexbox.** Then flexbox moves before packages for frameworks.

## Decisions for the owner

| Decision | Needed for |
|---|---|
| Publish 0.1 to `main` and Packagist | 0.9 |
| Who receives security reports | 0.4 |
| Hosting, DNS and upload key for the subdomain | 1.8 |
| English only, or Bangla too, at launch | 1.7 |
| Whether these planning documents stay public | Now |
