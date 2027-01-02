# Competitive analysis

Papyrus beside Typst, LaTeX and the PDF tools that PHP developers use. Written on 2 January 2027 for Papyrus at commit `823fd8f`, which has no release yet.

**How we know.** Each claim rests on one of three things: a test that we ran ([below](#our-tests)), the tool's own documentation (linked under [Sources](#sources)), or, where it says so, a judgement. "Not verified" means that we found no statement and ran no test; it does not mean "no". We never read the source of mPDF; we ran it and read its manual.

## Summary

- **Closest relatives:** mPDF, Dompdf and TCPDF. They take HTML inside PHP, as Papyrus does.
- **Different kind:** Typst and LaTeX. They are languages for documents, with programs that compile them. They are ahead in maths, bibliographies, footnotes and fine typography. Papyrus does not replace them for academic publishing.
- **Where Papyrus stands out today:** very long tables, joined letters with ordinary fonts, books through CSS, e-invoices, low memory use and the licence.
- **Where it is behind today:** no release, little real-world use, no flexbox, positioning, footnotes, hyphenation, SVG, maths, tagged PDF or CMYK.

## The tools

| Tool | Version | Licence | You write | It needs |
|---|---|---|---|---|
| Papyrus | no release | MIT | HTML, CSS | PHP 8.4 |
| mPDF | 8.4.0, 30 Dec 2026 | GPL-2.0 | HTML, CSS | PHP 5.6 or later, `gd` |
| Dompdf | 3.1.6, 20 Jul 2026 | LGPL-2.1 | HTML, CSS | PHP 7.1 or later |
| TCPDF | 7.1.5, 29 Dec 2026 | LGPL-3.0 | PHP calls, some HTML | PHP 8.3, fonts built at installation |
| Typst | 0.15 | Apache-2.0 | Typst markup | Its program, or a PHP extension |
| LaTeX | 1 Nov 2026 | LPPL; packages vary | LaTeX markup | A TeX distribution |

**TCPDF ends on 31 December 2027**, by its own README. Its successor is tc-lib-pdf, which TCPDF 7 already uses inside.

Three more, in short:

- **FPDF** 1.9 (MIT): a small library of drawing calls. No HTML.
- **wkhtmltopdf:** its repository was archived on 2 January 2023, and its own site warns against rendering untrusted HTML. Not for new projects.
- **Headless Chromium**, through Browsershot, chrome-php or Gotenberg: the most complete CSS for screens, with flexbox, grid and JavaScript. It needs a browser on the server or a separate service, which ordinary shared hosting rarely allows.

## Capabilities

| Mark | Class |
|---|---|
| **N** | Native support |
| **I** | Supported through integration, such as a template engine or another program |
| **P** | Partial support |
| **C** | Requires custom development |
| **U** | Unsupported |
| **-** | Not applicable |
| **?** | Not verified |

LaTeX packages that come with a normal TeX distribution count as native. Otherwise almost every LaTeX row would say "integration", which would mislead.

| # | Capability | Papyrus | mPDF | Dompdf | TCPDF | Typst | LaTeX |
|---|---|---|---|---|---|---|---|
| 1 | Document structure | N | N | N | P | N | N |
| 2 | Page geometry | P | N | P | N | N | N |
| 3 | Typography and fonts | P | P | P | P | N | N |
| 4 | Unicode | N | N | N | N | N | N |
| 5 | Shaping of complex scripts | P | P | U | P | N | N |
| 6 | Tables | N | P | P | N | N | P |
| 7 | Maths | C | I | ? | ? | N | N |
| 8 | Images and vector graphics | P | N | P | N | N | N |
| 9 | Headers and footers | N | N | P | N | N | N |
| 10 | Page numbering | N | N | P | N | N | N |
| 11 | Cross-references | N | P | P | P | N | N |
| 12 | Table of contents | N | N | ? | N | N | N |
| 13 | Footnotes and endnotes | U ¹ | ? | ? | ? | N | N |
| 14 | Bibliography | C | C | C | C | N | N |
| 15 | Templates | I | I | I | I | N | N |
| 16 | Reusable components | I | I | I | I | N | N |
| 17 | Conditional content | I | I | I | I | N | N |
| 18 | Dynamic data | I | I | I | I | N | P |
| 19 | Control of page breaks | P | P | P | N | N | N |
| 20 | Documents of many parts | P | P | P | P | N | N |
| 21 | Metadata and output formats | P | P | P | N | N | N |
| 22 | Extensibility | U | P | P | P | N | N |
| 23 | Use from a program | N | N | N | N | P | P |
| 24 | Performance | [measured](#speed-and-memory) | | | | | |
| 25 | PHP integration | N | N | N | N | I | I |

¹ Endnotes can be written as a list with links.

### Notes on the marks

- **2:** Papyrus has one page size and one text width for a whole document. Dompdf applies only margins to left and right pages.
- **3:** Papyrus lacks hyphenation and OpenType feature settings. mPDF hyphenates, but documents no protection against widows and orphans. Dompdf's documentation does not mention hyphenation. TCPDF needs fonts converted in a build step.
- **5:** see the [tests](#our-tests). Papyrus handles Arabic and the scripts of India and Bangladesh, but not Thai, Lao, Khmer, Myanmar and Sinhala. mPDF's manual describes those. TCPDF's successor says that its text methods "do not shape text", apart from Arabic joining.
- **6:** mPDF made a very high row smaller to fit the page. In Dompdf a row must fit on one page. LaTeX's `longtable` breaks only between rows.
- **7, 14:** in Papyrus, other software must make the HTML or picture first. We did not try this.
- **8:** Papyrus reads PNG and JPEG only.
- **11:** in mPDF, Dompdf and TCPDF, links work; a page number after a reference is not documented. In Papyrus `target-counter()` prints it.
- **15 to 18:** in PHP this is the work of Blade, Twig or plain PHP, for all four libraries alike.
- **19:** Papyrus can't yet start a chapter on a right-hand page.
- **21:** Papyrus has PDF/A-2 and 3 and Factur-X, but no tagged PDF and no CMYK. Typst writes tagged PDF by default and PDF/A-1 to 4, but documents no PDF/X. LaTeX tags on request. TCPDF's engine documents PDF/A, PDF/X, PDF/UA and Factur-X.
- **22:** Papyrus offers no public extension points yet.

### How Papyrus could close each gap

| Capability | Today | Way forward |
|---|---|---|
| Page kinds, right-hand starts | Partial | Own work; being built |
| Footnotes | Unsupported | Own work; being built |
| Thai, Lao, Khmer, Myanmar, Sinhala | Unsupported | Own shaping rules and, for line breaks, word lists with suitable licences |
| Hyphenation | Unsupported | Own code with TeX patterns whose licences allow it, or an MIT library such as `org_heigl/hyphenator` |
| SVG | Unsupported | Own work; a basic version is being built |
| Maths | Custom | Own layout of MathML, or pictures from a library such as `phactorial/phactorial` (MIT, new) once SVG works |
| Bibliography | Custom | `seboettg/citeproc-php` (MIT) makes the HTML; we would only describe how |
| Templates, components, data | Through PHP | Guides for Blade and Twig |
| Charts | Unsupported | SVG from a chart library, after SVG works |
| Tagged PDF | Unsupported | Own work, large; HTML already has the structure it needs |
| CMYK, PDF/X | Unsupported | Own work |
| Markdown | Through a library | Works today with `league/commonmark` 2.13, tested with headings, lists, tables, a quote and code. A method of its own is planned |

Except for `league/commonmark`, the libraries are candidates only and were not tested, and the core of Papyrus stays free of packages.

## Our tests

Run on 2 January 2027, with Noto fonts unless the notes say otherwise: mPDF 8.4.0, Dompdf 3.1.6, TCPDF 7.1.5, Typst 0.15.2 (its Python package), Chrome 159. LaTeX came from TeX Live 2023 (XeTeX 0.999995, LuaHBTeX 1.17) and is **older than the current release**; newer packages may do better.

| Test | Papyrus | mPDF | Dompdf | TCPDF | Typst | LaTeX | Chrome |
|---|---|---|---|---|---|---|---|
| Table header repeated on each page | Yes | Yes | Yes | Yes | Yes | Yes | Yes |
| One table row with 1,500 words | All kept, on several pages | All kept, print made small to fit one page | **476 kept** | All kept | All kept | **432 kept** (`longtable`) | All kept |
| Bangla letters joined | Yes | Yes | **No** | **No** | Yes | Yes | Yes |
| Hindi letters joined | Yes | Yes, with its own font | **No** | **No** | Yes | Yes | Yes |
| Arabic letters joined | Yes | Yes, with its own font | **No** | Yes | Yes | Yes | Yes |
| Page number after a reference, by CSS | Yes | No | No | No | own way | own way | No |
| Flexbox and grid | No, warns | No | No | No | own grid | - | Yes |
| `position: absolute` | No, warns | Limited | Yes | Partly | own way | own way | Yes |

- **How we judged letters:** by looking at one line of text for each script. That shows whether letters join, not whether every word of a language is right.
- **TCPDF and fonts:** we tested Arabic with DejaVu Sans and Noto Naskh, Hindi with FreeSerif. With DejaVu one word was missing; with Noto Naskh the line was right.
- **TCPDF and positions:** it counts `top` from where the element stands in the text, and ignored it for the first element.
- **mPDF and fonts:** it stopped with an error for Noto Sans Devanagari and Noto Naskh Arabic, because it does not support one of their font tables. Its own fonts worked.
- **LaTeX:** LuaLaTeX needs the `HarfBuzz` renderer for these scripts. In our short file it set the number in the Arabic line backwards, since we loaded no package for right-to-left text.
- **How lost words were counted:** numbered words, read back from the PDF.

## Speed and memory

Four documents with the same text and the same Noto font, A4, 11 pt. Each tool ran five times as a fresh process, and we took the best run.

**Processor time in seconds; less is better**

| Tool | Invoice, 1 page | Text, 27,000 words | Table, 1,000 rows, 6 columns | Bangla, 18,000 words |
|---|---:|---:|---:|---:|
| **Papyrus** | 0.29 | 1.2 | 1.7 | 1.2 |
| mPDF | 0.36 | 1.4 | 3.3 | 6.7 |
| Dompdf | 0.31 | 1.9 | 11.0 | 1.6 ¹ |
| TCPDF | 0.38 | 0.94 | 4.4 | 0.92 ¹ |
| Typst | 0.07 | 0.29 | 0.63 | 0.37 |
| XeLaTeX | 0.46 | 0.87 | 0.72 | 0.68 |
| LuaLaTeX | 0.90 | 2.6 | 2.4 | 1.9 |
| Chrome | 0.33 | 0.57 | 1.3 | 0.65 |

¹ Without joining the letters, so the result is wrong and the time can't be compared.

**Highest memory use in MB**

| Tool | Invoice | Text | Table | Bangla |
|---|---:|---:|---:|---:|
| **Papyrus** | 42 | 47 | 75 | 46 |
| mPDF | 48 | 47 | 98 | 50 |
| Dompdf | 47 | 52 | 357 | 46 |
| TCPDF | 52 | 57 | 113 | 56 |
| Typst | 60 | 94 | 160 | 82 |
| XeLaTeX | 187 | 189 | 191 | 186 |
| LuaLaTeX | 143 | 184 | 166 | 160 |
| Chrome ² | 97 | 101 | 136 | 101 |

² The largest single process only. Chrome starts several, so it really uses more.

**What the numbers say**

- **Typst is the fastest everywhere**, 2.7 to 4.3 times as fast as Papyrus. It is a compiled program, and Papyrus is plain PHP. We started Typst through Python, so its own program would do a little better still.
- **Among the four PHP libraries**, Papyrus was the fastest on the long table and on correct Bangla. TCPDF was faster on plain text. For the invoice all four are about equal.
- **Papyrus used the least memory**, or as little as the best, in all four documents. That matters where the host allows 128 MB.

**How far to trust them**

- The machine was busy with other work. Runs of the same document differed by up to 85%, so differences below about a third mean little. The order on the long table and on Bangla was far clearer than that.
- Processor time includes starting the program and, for PHP, compiling its source, because the command line has no opcode cache. On a web server with a cache, all four PHP libraries are faster.
- The tools do not break lines and pages alike: the text took 54 or 55 pages, but 82 in Dompdf; the table took 29 to 49 pages.
- Machine: 4 virtual cores, Intel Xeon 2.8 GHz, PHP 8.4.23. Versions as in [our tests](#our-tests).
- No pictures, effects or very large files were measured.

## Feature parity is not architectural parity

Two tools can both "have a table of contents" and still be built for different work.

| | Papyrus, mPDF, Dompdf | Typst | LaTeX |
|---|---|---|---|
| Language | HTML and CSS, known to web developers | Own markup with a complete programming language | Own markup, extended by macros |
| Who decides the layout | CSS rules, box by box | Set and show rules, functions | Document classes and packages |
| References and numbers | CSS counters; Papyrus reads page numbers after a first pass | The document can ask about itself until the result settles | Several runs with helper files |
| Line breaking | Line by line | [Whole paragraphs, when text is justified](https://typst.app/docs/reference/model/par) | Whole paragraphs |
| Logic and data | In PHP, outside the document | Inside the document | Macros, Lua |
| Errors | The PDF is usually still made. Papyrus lists what it ignored; Dompdf did not in our test | Compilation stops | Compilation stops or goes on |
| Where it runs | Inside the PHP request | Separate program | Separate program |

What follows:

- **Papyrus will not reach Typst or LaTeX by adding features one after another.** Better line breaking, maths and a document that can query itself are matters of design.
- **The reverse holds too.** A PHP application with HTML templates gains little from rewriting them in another language, and shared hosting usually can't run the programs.

## Use cases

"Fits" describes Papyrus today; the last column is what we would honestly recommend.

| Use | Papyrus today | Recommendation now |
|---|---|---|
| Business reports | Fits, without flexbox and SVG charts | Papyrus after its release, or mPDF |
| Financial statements | Fits: long tables and repeated headers | Papyrus after its release |
| Invoices | Fits; Factur-X built in | Papyrus after its release; Dompdf for simple ones |
| Academic papers | Does not fit | LaTeX or Typst |
| Technical documentation | Partly: references and contents, but no footnotes or index | Typst; Papyrus if the source is HTML |
| Books | Partly: contents, running titles, page numbers; no footnotes, hyphenation or press marks | Typst or LaTeX; Papyrus for simple text books from HTML |
| Certificates | Fits: full-page background, joined scripts | Papyrus after its release |
| Legal documents | Partly: numbering and PDF/A, but no footnotes or signatures | mPDF or a word processor; Papyrus later |
| Forms to fill in | Does not fit | TCPDF's successor, or a form tool |
| Complex reports with many page kinds | Partly: one page size and width | Chromium or Typst |
| Maths documents | Does not fit | LaTeX or Typst |
| Bangla, Hindi, Arabic and mixed text | Fits, but not for Thai, Khmer and similar scripts | Papyrus after its release; mPDF with its own fonts; Typst |

## Positioning

| Choice | Verdict |
|---|---|
| PHP PDF library | True, but says nothing about what is special |
| **Document composition engine** | **Closest to the truth: it composes pages from HTML and CSS** |
| PHP-native typesetting engine | Not yet. It raises the expectation of hyphenation, footnotes and maths |
| Programmable publishing framework | Not true. There are no extension points and no workflow around the engine |

**Recommended sentence:** "Papyrus is a PHP library that composes documents from HTML and CSS: long tables, books, and Bangla, Hindi and Arabic text, as PDF, without a browser."

Move to "typesetting engine" when footnotes, hyphenation, OpenType features and paragraph-wide line breaking work.

### Different today

1. Rows higher than a page continue on the next page, at normal size. TCPDF does this too; mPDF and Dompdf do not.
2. Bangla, Hindi and Arabic join with the Noto fonts that come with it, in plain PHP.
3. Running titles, page references and contents use the CSS that the standards describe.
4. Factur-X and XRechnung in PDF/A-3 are one call.
5. Ignored CSS is reported.
6. MIT licence and no run-time packages. Among the HTML libraries above, it is the only one with an MIT licence.

### Possible later, not to be claimed now

Flexbox and grid, footnotes, SVG, tagged PDF from HTML structure, CMYK, maths, parity with browsers.

## Limits of this comparison

- Papyrus is made by the authors of this report. Others should repeat the tests.
- Small test files. They show single abilities, not the quality of a finished document.
- No PDF reader other than poppler was used, and no check of accessibility.
- Conformance with PDF/A was not tested for the other tools.
- mPDF's years of use find faults that no test list finds. Papyrus lacks that experience.

## Opportunities

1. **TCPDF users** must move by the end of 2027. A guide for them costs little.
2. **Projects that can't accept the GPL** can choose Dompdf or TCPDF (LGPL) today; Papyrus adds one under the MIT licence.
3. **South Asian and Arabic documents** on shared hosting.
4. **E-invoices**, as European rules spread. Check each country's dates before writing about them.
5. **Books from web content**, when footnotes and page kinds are merged.

## Before publishing any of this on a website

- Ask for corrections from the other projects, or at least link to their documentation.
- Keep version and date beside each claim, and repeat the tests twice a year.
- Publish the test files with the results.
- Name the cases in which another tool is the better choice.

## Sources

Read on 2 January 2027.

- **mPDF:** [changelog 8.4.0](https://raw.githubusercontent.com/mpdf/mpdf/v8.4.0/CHANGELOG.md), [limitations](https://mpdf.github.io/about-mpdf/limitations.html), [page breaks](https://mpdf.github.io/paging/page-breaks.html), [tables](https://mpdf.github.io/tables/tables.html), [hyphenation](https://mpdf.github.io/what-else-can-i-do/hyphenation.html), [formulas](https://mpdf.github.io/what-else-can-i-do/math-formulae-with-mathjax.html), [PDF/A](https://mpdf.github.io/reference/mpdf-variables/pdfaversion.html), [OpenType](https://mpdf.github.io/fonts-languages/opentype-layout-otl.html)
- **Dompdf:** [README](https://raw.githubusercontent.com/dompdf/dompdf/v3.1.6/README.md), [CSS](https://github.com/dompdf/dompdf/wiki/CSSCompatibility), [PDF/A](https://github.com/dompdf/dompdf/wiki/PDFA-Support)
- **TCPDF:** [README 7.1.5](https://raw.githubusercontent.com/tecnickcom/TCPDF/7.1.5/README.md), [tc-lib-pdf](https://raw.githubusercontent.com/tecnickcom/tc-lib-pdf/8.95.4/README.md), [HTML and CSS](https://tcpdf.org/docs/html-css/), [shaped text](https://raw.githubusercontent.com/tecnickcom/tc-lib-pdf/8.95.4/doc/SHAPED_TEXT.md)
- **FPDF:** [site](https://www.fpdf.org), [changelog](http://www.fpdf.org/en/changelog.php)
- **wkhtmltopdf:** [repository](https://github.com/wkhtmltopdf/wkhtmltopdf), [status](https://wkhtmltopdf.org/status.html)
- **Chromium:** [page margins](https://developer.chrome.com/blog/print-margins), [Browsershot](https://raw.githubusercontent.com/spatie/browsershot/main/README.md), [Gotenberg](https://gotenberg.dev/docs/pdf/remediate)
- **Typst:** [PDF export](https://typst.app/docs/reference/pdf/), [tables](https://typst.app/docs/reference/model/table/), [footnotes](https://typst.app/docs/reference/model/footnote/), [bibliography](https://typst.app/docs/reference/model/bibliography/), [0.15 changes](https://typst.app/docs/changelog/0.15.0/), [PHP extension](https://github.com/carthage-software/ext-typst)
- **LaTeX:** [news](https://www.latex-project.org/news/), [reference manual](https://tug.org/texinfohtml/latex2e.html), [longtable](https://mirrors.ctan.org/macros/latex/required/tools/longtable.pdf), [tagging](https://latex3.github.io/tagging-project/documentation/usage-instructions), [babel](https://mirrors.ctan.org/macros/latex/required/babel/base/babel.pdf), [biblatex](https://ctan.org/pkg/biblatex)
- **Packages:** [hyphenator](https://packagist.org/packages/org_heigl/hyphenator), [phactorial](https://packagist.org/packages/phactorial/phactorial), [citeproc-php](https://packagist.org/packages/seboettg/citeproc-php), [commonmark](https://packagist.org/packages/league/commonmark)
