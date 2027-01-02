# PDF engine

Copied from [dskripchenko/php-pdf](https://github.com/dskripchenko/php-pdf) 1.30.2, MIT,
Copyright (c) 2026 Denis Skripchenko. The licence is in `LICENSE` beside this file and in
`THIRD_PARTY_NOTICES.md`.

The namespace `Dskripchenko\PhpPdf` became `Papyrus\Pdf\Engine`, and the files of its `Pdf`
folder sit at the top. Kept: the document writer, pages and content streams, TrueType and
CFF fonts with subsetting, images, patterns, tagged PDF, PDF/A, attachments, and the text
shapers that drawing strings still uses.

Left out: layout, HTML, CSS, SVG, maths, charts, barcodes, forms, markup annotations,
signatures, encryption, PDF/X, layers, page transitions, scripts and launch links, the
14 standard fonts, and reading or merging existing PDFs. Reading PDFs is in `src/Import`.

Changed since the copy: glyph runs (`Page::showGlyphs()`), the default producer name, limits in
bytes on the font caches that outlive a document and a limit on remembered kerning pairs, a
subset that keeps only the tables a reader of the PDF needs, forms that pages share
(`FormXObject`, `Page::placeForm()`), a memory check before the file is put together, shadings for
the `sh` operator, blend modes and soft masks in graphics states, transparency groups
(`Page::beginGroup()`) and saved scopes and captures in `ContentStream`.
