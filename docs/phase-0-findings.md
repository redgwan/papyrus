# Phase 0 findings: php-pdf 1.30.2

Tested 28 Dec 2026. The performance run and selector tests used PHP 8.4.23, the rest PHP 8.3.6.

| Check | Result |
|---|---|
| Licence | MIT. A keyword search of the source found no sign of copied GPL/LGPL code; this is not a full audit |
| Layering | The PDF layer does not depend on its layout or HTML code, only on two page-size enums |
| PDF/A-3b | Passes veraPDF 1.30.4 with embedded fonts and transparency |
| PDF/A-3b with an attachment | **Fails** veraPDF 6.8-3 and 6.8-4. No `AFRelationship` is written. Factur-X needs this |
| CJK, TrueType font | Subsetted: 57 KB for 5 pages |
| CJK, CFF font (Noto Sans CJK) | **Not subsetted**: 13 MB file, 89 MB memory |
| PDF import | 16 of 16 files import. 14 render identically; the other two contain a form and a signature |
| Speed of PDF writing only | 50 pages: 196 ms, 19 MB. 200 pages: 779 ms, 28 MB |
| PHP 8.4 selectors | `:is :where :not :has :nth-*` work. `:lang()` and `:scope` are rejected |
| Real cPanel account | **Not tested**; needs an account |

Shaping, compared glyph for glyph with HarfBuzz 15.0.0 on a small word list:

| Script | Match | | Script | Match |
|---|---|---|---|---|
| Bangla | 3 of 12 | | Hebrew | 2 of 2 |
| Hindi | 2 of 10 | | Latin | 3 of 3 |
| Tamil | 0 of 2 | | Greek | 1 of 1 |
| Arabic | 5 of 7 | | Cyrillic | 1 of 1 |
| Urdu (Nastaliq) | 0 of 4 | | | |

## Conclusion

Use php-pdf as the PDF layer and write our own text shaper. Three gaps need changes inside php-pdf itself: it cannot draw glyphs chosen by an outside shaper (`PdfFont` is final and takes text only), it cannot write PDF/A-3 attachments correctly, and it does not subset CFF fonts. None of them block Phases 1 to 3.
