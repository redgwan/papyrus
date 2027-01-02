# Website specification

For https://papyrus.redgwan.com, to be built later. On 2 January 2027 the address had no DNS entry. The parent site, https://redgwan.com, is served by LiteSpeed.

## Objectives

| # | Objective | Measured by |
|---|---|---|
| 1 | A PHP developer has a first PDF within five minutes | Test with three people who don't know Papyrus |
| 2 | A visitor knows within a minute whether Papyrus fits | Limits stand on the features page, not only in the details |
| 3 | The documentation is complete and true | Every example runs in CI; the CSS list comes from the repository |
| 4 | Search engines and agents find it | Indexed pages, installs, questions answered without an issue |

**Audiences, in this order:** PHP developers on shared hosting; teams that move from mPDF or Dompdf; people who publish books or documents in Bangla, Hindi or Arabic; coding agents; contributors.

## Pages

The brief's list, refined. "Launch" pages are needed on the first day.

| Path | Content | When |
|---|---|---|
| `/` | What it is, the install command, one example with its PDF, samples, limits, links | Launch |
| `/features` | Works, partly works, planned; from the feature matrix | Launch |
| `/getting-started` | From an empty folder to a PDF, including errors people meet | Launch |
| `/installation` | Requirements, Composer, cPanel, check of extensions, updates | Launch |
| `/documentation/…` | See below | Launch |
| `/api-reference` | Public classes and methods only, made from the code | Launch |
| `/examples` | HTML, PHP and PDF side by side | Launch |
| `/integrations/laravel`, `/symfony`, `/standalone-php` | How to return a PDF from a controller, where to keep fonts, queues | Laravel and plain PHP at launch |
| `/guides` | Invoice, certificate, book, e-invoice, moving from mPDF | Two at launch |
| `/comparisons/mpdf`, `/dompdf`, `/typst`, `/latex` | Fair, dated, with sources and the test method | mPDF and Dompdf at launch |
| `/ai-agents` | The skill, how to install it per agent | After the skill exists |
| `/llms.txt`, `/llms-full.txt` | Generated | After launch (P2) |
| `/changelog`, `/roadmap`, `/contributing` | Made from the files in the repository | Launch |
| `/security` | How to report a problem, and what is safe to render. **Added to the brief's list** | Launch |
| `/404` | Search and the five most used pages | Launch |

`/getting-started` and `/installation` stay separate: the first is a short path, the second a reference.

### Documentation sections

| Section | Pages |
|---|---|
| Basics | Files and folders, pages and margins, headers and footers, warnings, errors and limits |
| CSS | Supported CSS, page breaks, tables, floats, colours and effects, "use this instead" for what is missing |
| Text | Fonts, languages, right-to-left text |
| Paged media | Page numbers, running titles, contents, cross-references, books |
| PDF features | Metadata, letterhead and merging, watermarks, PDF/A, attachments, e-invoices, barcodes |
| Operation | Speed and memory, shared hosting, untrusted HTML |

**Existing files that become pages:** `css-support.md`, `migrating-from-mpdf.md`, `e-invoices.md`, `languages.md`, `languages-table.md`. **Files that stay in the repository only:** architecture, decisions, tasks, testing, review.

### Requirements for each page

- One question per page, answered in the first paragraph.
- Each example can be copied and run as it stands.
- The state of a feature is shown where it is described: works, partly works, planned.
- "Edit this page" links to the source on GitHub.
- No claim without a test or a source. Comparisons carry a date and versions.

## Technology

**Recommendation: [Astro Starlight](https://starlight.astro.build/), built to static files.**

| | Starlight 0.43 | VitePress 1.6 | Docusaurus 3.10 |
|---|---|---|---|
| Runs as static files | Yes | Yes | Yes |
| Search without a service | [Built in](https://starlight.astro.build/guides/site-search/) | [Built in, switched on by a setting](https://vitepress.dev/reference/default-theme-search) | [Not built in](https://docusaurus.io/docs/search) |
| PHP colouring | Yes | Yes | [Must be switched on](https://docusaurus.io/docs/markdown-features/code-blocks) |
| Translations | Built in, with right-to-left | Built in | Built in |
| Old versions of the documentation | Plugin, early | Not found | [Built in](https://docusaurus.io/docs/versioning) |
| `llms.txt` | Plugin | Plugin | Plugin |

Versions as of 2 January 2027. Reasons for Starlight: search without a service, little JavaScript, a good fit for static hosting, and translations, which matter for a library known for its scripts. Its weak point is old versions; see below.

Starlight is still below version 1.0. Since pages are plain Markdown, moving later costs days, not weeks.

**Where the source lives.** A separate repository for the website is recommended. It reads the Markdown files of a tagged release of Papyrus. The Composer package then stays small, and a change of design needs no release.

## Look and feel

The model is a mature open-source tool, such as the documentation of a programming language. It is not a product page.

- **Brand as it exists:** the logo, its blue `#01225E`, the icon blue `#4C7BD9`, the Lucide icons and the divider in `docs/images`. The parent site uses `#122560`, close enough to match. Nothing else is invented; missing pieces, such as a favicon in several sizes, are made from the logo and shown to the owner first.
- **Type:** one family for text and one for code. The pages with Bangla, Hindi and Arabic samples load fonts for those scripts.
- **First screen:** one sentence, the install command with a copy button, the GitHub link, and a real page made by Papyrus.
- **Not wanted:** gradients as decoration, floating shapes, invented numbers, logos of companies, testimonials, "AI-powered".
- **Real output:** every picture of a PDF is made by Papyrus from a source that the visitor can open.
- **Light and dark**, following the system, with a switch.
- **Phones:** the menu, code and wide tables must work at 360 px.

## Accessibility

Target: WCAG 2.2, level AA.

- Everything works with the keyboard, with visible focus and a skip link.
- Contrast of 4.5:1 for text, in code colouring too, in both themes.
- Samples in other languages carry `lang` and `dir`.
- Pictures of PDF pages have a text that says what they show. The sample PDFs are not tagged yet, so the HTML source is always offered beside them.
- Motion is off when the system asks for that.
- Checked with an automatic tool on each build and by hand with a screen reader before launch.

## Search engines

| Item | Decision |
|---|---|
| Sitemap and robots | `sitemap-index.xml`, and a `robots.txt` that names that file. On the parent site, `robots.txt` names a `sitemap.xml` that answers 404 |
| Canonical address | Each page names itself. Old versions name the newest |
| Titles and descriptions | Written by hand for the 15 most important pages |
| Preview pictures | One template with the page title and the logo |
| Structured data | `BreadcrumbList`, and `Article` for guides. Google's [software result](https://developers.google.com/search/docs/appearance/structured-data/software-app) needs real reviews, so it is left out |
| Speed | Less than 100 KB of JavaScript on a documentation page, search excluded |

**What people probably search for.** These are assumptions; check them in Search Console after launch.

| Search | Page |
|---|---|
| html to pdf php, php pdf library | `/` |
| mpdf alternative, mpdf license | `/comparisons/mpdf` |
| dompdf alternative, dompdf table page break | `/comparisons/dompdf` |
| laravel html to pdf without node | `/integrations/laravel` |
| bangla pdf php, hindi pdf php, arabic pdf php | `/documentation/text/languages`, one guide each |
| php factur-x, zugferd php, pdf/a php | `/documentation/pdf/e-invoices` |
| repeat table header on every page pdf | `/documentation/css/tables` |
| tcpdf end of life | A dated article. [TCPDF's README](https://github.com/tecnickcom/TCPDF) gives 31 December 2027 |

**Outside the site:** Packagist's page is often the first hit for a PHP package, so its description, keywords and homepage matter as much as the site. Then GitHub topics, answers to existing questions where Papyrus really helps, and lists of PHP packages.

## Search on the site

Pagefind, which Starlight includes, runs in the browser and sends nothing to a service. Method names such as `facturX` and CSS properties such as `break-inside` must be found exactly. Test twenty searches before launch.

## Versions

- **Before 1.0:** one version, the newest release, with "since 0.2" where it helps.
- **From 1.0:** if 1.x and 2.x exist side by side, build the older one into `/v1/` as a frozen copy. No plugin is needed.
- Features that are only on the development branch never appear on the site without a label.

## Hosting

- **Static files** on the existing hosting, in the folder of the new subdomain. No Node and no database on the server.
- **Build and upload** by GitHub Actions after a release of Papyrus or a change of the website. The upload key is stored as a GitHub secret.
- **HTTPS** by the host's certificate. Long cache time for files with a hash in the name, short for HTML.
- **Headers:** a content security policy without outside sources, `nosniff`, and `text/markdown; charset=utf-8` for `.md` files. Test on the real server.
- **Counting visitors:** the server's own log, or nothing. If a service is used, it should need no cookie banner.
- **Going back:** the last three builds are kept, so the previous one can be restored at once.

## Acceptance before launch

1. Papyrus can be installed with the command on the first page.
2. All examples run against that release.
3. No broken links, no spelling errors found by the checker, AA contrast.
4. Every statement about features equals the feature matrix for that release.
5. Three outside developers have followed "Getting started" without help.

## Open questions for the owner

1. Is the hosting of `redgwan.com` the place for the subdomain, and may GitHub Actions upload to it?
2. English only at launch, or Bangla too?
3. Should the site link to other work on `redgwan.com`, and how visibly?
4. Who answers security reports, and at which address?
