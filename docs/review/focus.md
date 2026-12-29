# The designs of floats and footnotes, tables, and reading untrusted HTML

ADR 0019 (floats) and ADR 0025 (footnotes) are designs that nobody has built yet, so a wrong decision is still cheap to change. ADR 0012 is built. Also in scope is the code that reads HTML, styles and images from outside. Earlier reviews saw the layout before tables existed, and never the loader.

Questions:

1. The three questions at the end of ADR 0019. Name a document that would print text twice, lose it, or never end.
2. Is `TableLayout` sound where the ADR is most at risk: repeated headers and footers, a `rowspan` over a page break, and a nested table inside a split cell? Name an input that would lose, repeat or endlessly move content.
3. Can a hostile document make Papyrus read a file, open an address or address an object that the caller did not allow, through `HtmlLoader`, `MarkupGuard` or `AssetLoader`?
4. Questions 1, 2 and 6 at the end of ADR 0025, and whether 0019 and 0025 fit together: does a float with a footnote call, on a page laid out several times, ever lose text or never end?
5. Which input could still end in a PHP fatal error at `memory_limit=128M`, although `Budget` and `Limits` are checked? Look for loops that grow an array without a check.

Files:

- `src/Layout/*.php`
- `src/Html/HtmlLoader.php`
- `src/Html/LoadedDocument.php`
- `src/Html/MarkupGuard.php`
- `src/Asset/*.php`
- `src/Text/LineBreakOpportunities.php`
- `src/Paged/PageRenderer.php`
- `src/Budget.php`
- `src/Limits.php`
- `src/Document.php`
