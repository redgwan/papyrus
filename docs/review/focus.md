# Tables, and reading untrusted HTML

The implementation of ADR 0012, and the code that reads HTML, styles and images from outside. Earlier reviews saw the layout before tables existed, and never the loader.

Questions:

1. Is `TableLayout` sound where the ADR is most at risk: repeated headers and footers, a `rowspan` over a page break, and a nested table inside a split cell? Name an input that would lose, repeat or endlessly move content.
2. Can a hostile document make Papyrus read a file, open an address or address an object that the caller did not allow, through `HtmlLoader`, `MarkupGuard` or `AssetLoader`?
3. Which input could still end in a PHP fatal error at `memory_limit=128M`, although `Budget` and `Limits` are checked? Look for loops that grow an array without a check.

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
