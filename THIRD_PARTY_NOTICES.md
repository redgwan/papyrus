# Third-party notices

## php-pdf 1.30.2

Parts of it are in `src/Pdf/Engine/`, the QR, Code 128 and EAN-13 encoders in `src/Barcode/` started
from it, and the parser, filters and cross-reference reading in `src/Import/` are adapted from its PDF
reader, all changed. <https://github.com/dskripchenko/php-pdf>

```
MIT License

Copyright (c) 2026 Denis Skripchenko

Permission is hereby granted, free of charge, to any person obtaining a copy
of this software and associated documentation files (the "Software"), to deal
in the Software without restriction, including without limitation the rights
to use, copy, modify, merge, publish, distribute, sublicense, and/or sell
copies of the Software, and to permit persons to whom the Software is
furnished to do so, subject to the following conditions:

The above copyright notice and this permission notice shall be included in all
copies or substantial portions of the Software.

THE SOFTWARE IS PROVIDED "AS IS", WITHOUT WARRANTY OF ANY KIND, EXPRESS OR
IMPLIED, INCLUDING BUT NOT LIMITED TO THE WARRANTIES OF MERCHANTABILITY,
FITNESS FOR A PARTICULAR PURPOSE AND NONINFRINGEMENT. IN NO EVENT SHALL THE
AUTHORS OR COPYRIGHT HOLDERS BE LIABLE FOR ANY CLAIM, DAMAGES OR OTHER
LIABILITY, WHETHER IN AN ACTION OF CONTRACT, TORT OR OTHERWISE, ARISING FROM,
OUT OF OR IN CONNECTION WITH THE SOFTWARE OR THE USE OR OTHER DEALINGS IN THE
SOFTWARE.
```

## Ready-made Counter Styles (W3C)

The symbols of the counter styles in `src/Style/CounterLetters.php` that carry the names of the W3C
note "Ready-made Counter Styles" (<https://www.w3.org/TR/predefined-counter-styles/>, source
<https://github.com/w3c/predefined-counter-styles>) or of CSS Counter Styles Level 3 are copied from
that note, changed only in form: written as PHP tables. This software includes material copied from
or derived from those documents. Copyright © 2014-2026 World Wide Web Consortium. They are used under
the W3C Software and Document License:

```
This work is being provided by the copyright holders under the following license.

License
By obtaining and/or copying this work, you (the licensee) agree that you have read, understood, and will comply with the following terms and conditions.

Permission to copy, modify, and distribute this work, with or without modification, for any purpose and without fee or royalty is hereby granted, provided that you include the following on ALL copies of the work or portions thereof, including modifications:

     • The full text of this NOTICE in a location viewable to users of the redistributed or derivative work.
     • Any pre-existing intellectual property disclaimers, notices, or terms and conditions. If none exist, the W3C Software and Document Short Notice should be included.
     • Notice of any changes or modifications, through a copyright statement on the new code or document such as "This software or document includes material copied from or derived from [title and URI of the W3C document]. Copyright (c) [YEAR] W3C® (MIT, ERCIM, Keio, Beihang)."

Disclaimers
THIS WORK IS PROVIDED "AS IS," AND COPYRIGHT HOLDERS MAKE NO REPRESENTATIONS OR WARRANTIES, EXPRESS OR IMPLIED, INCLUDING BUT NOT LIMITED TO, WARRANTIES OF MERCHANTABILITY OR FITNESS FOR ANY PARTICULAR PURPOSE OR THAT THE USE OF THE SOFTWARE OR DOCUMENT WILL NOT INFRINGE ANY THIRD PARTY PATENTS, COPYRIGHTS, TRADEMARKS OR OTHER RIGHTS.

COPYRIGHT HOLDERS WILL NOT BE LIABLE FOR ANY DIRECT, INDIRECT, SPECIAL OR CONSEQUENTIAL DAMAGES ARISING OUT OF ANY USE OF THE SOFTWARE OR DOCUMENT.

The name and trademarks of copyright holders may NOT be used in advertising or publicity pertaining to the work without specific, written prior permission. Title to copyright in this work will at all times remain with copyright holders.
```

## web-platform-tests

`tests/Wpt/web-platform-tests/` holds unchanged copies of some tests of
[web-platform-tests](https://github.com/web-platform-tests/wpt) and the files they use, at the commit
in its `COMMIT` file. They are used under the 3-Clause BSD License; the full text is in
`tests/Wpt/web-platform-tests/LICENSE.md`. Copyright © web-platform-tests contributors.
`fonts/Ahem.ttf`, the only font copied, states that it is in the public domain, or else under CC0 1.0.
The SVG files state that their copyright is dedicated to the public domain (CC0 1.0). The other
pictures name no licence of their own and are under that of the tests. Fonts of web-platform-tests
under other licences, or none, are not copied. These directories are not part of the archives that
Composer installs.

## Noto fonts

The fonts in `resources/fonts/` are under the SIL Open Font License 1.1; see
`resources/fonts/OFL.txt`.

`tests/fixtures/shaping/` has reduced copies of the regular Noto Serif Gujarati, Gurmukhi,
Kannada, Malayalam, Oriya, Tamil and Telugu fonts, under the same licence. Copyright 2022 The
Noto Project Authors (<https://github.com/notofonts>).

`tests/fixtures/cjk/` has reduced copies of Noto Sans CJK (© 2014-2021 Adobe,
<http://www.adobe.com/>, with Reserved Font Name 'Source') and Inter (Copyright 2016 The Inter
Project Authors, <https://github.com/rsms/inter>), under the same licence.

## Unicode data

`src/Text/Clusters.php`, `src/Text/LineBreakTable.php`, `src/Text/Bidi/BidiData.php` and `src/Text/Shaping/IndicTable.php` hold tables generated from the Unicode Character Database 18.0.0 (East Asian widths: 17.0.0), `tests/fixtures/GraphemeBreakTest.txt` and `tests/fixtures/LineBreakTest.txt` are copies of two of its files, and the files in `tests/fixtures/bidi/` are samples of two others. Most words in `tests/fixtures/shaping/*.txt.gz` come from the Unicode Common Locale Data Repository 48, and the choice of letters in the rows of `src/Style/CounterLetters.php` that the W3C note does not define follows its index characters. They are used under the license below. The bundled fonts have their own license in `resources/fonts/OFL.txt`.

```
UNICODE LICENSE V3

COPYRIGHT AND PERMISSION NOTICE

Copyright © 1991-2026 Unicode, Inc.

NOTICE TO USER: Carefully read the following legal agreement. BY
DOWNLOADING, INSTALLING, COPYING OR OTHERWISE USING DATA FILES, AND/OR
SOFTWARE, YOU UNEQUIVOCALLY ACCEPT, AND AGREE TO BE BOUND BY, ALL OF THE
TERMS AND CONDITIONS OF THIS AGREEMENT. IF YOU DO NOT AGREE, DO NOT
DOWNLOAD, INSTALL, COPY, DISTRIBUTE OR USE THE DATA FILES OR SOFTWARE.

Permission is hereby granted, free of charge, to any person obtaining a
copy of data files and any associated documentation (the "Data Files") or
software and any associated documentation (the "Software") to deal in the
Data Files or Software without restriction, including without limitation
the rights to use, copy, modify, merge, publish, distribute, and/or sell
copies of the Data Files or Software, and to permit persons to whom the
Data Files or Software are furnished to do so, provided that either (a)
this copyright and permission notice appear with all copies of the Data
Files or Software, or (b) this copyright and permission notice appear in
associated Documentation.

THE DATA FILES AND SOFTWARE ARE PROVIDED "AS IS", WITHOUT WARRANTY OF ANY
KIND, EXPRESS OR IMPLIED, INCLUDING BUT NOT LIMITED TO THE WARRANTIES OF
MERCHANTABILITY, FITNESS FOR A PARTICULAR PURPOSE AND NONINFRINGEMENT OF
THIRD PARTY RIGHTS.

IN NO EVENT SHALL THE COPYRIGHT HOLDER OR HOLDERS INCLUDED IN THIS NOTICE
BE LIABLE FOR ANY CLAIM, OR ANY SPECIAL INDIRECT OR CONSEQUENTIAL DAMAGES,
OR ANY DAMAGES WHATSOEVER RESULTING FROM LOSS OF USE, DATA OR PROFITS,
WHETHER IN AN ACTION OF CONTRACT, NEGLIGENCE OR OTHER TORTIOUS ACTION,
ARISING OUT OF OR IN CONNECTION WITH THE USE OR PERFORMANCE OF THE DATA
FILES OR SOFTWARE.

Except as contained in this notice, the name of a copyright holder shall
not be used in advertising or otherwise to promote the sale, use or other
dealings in these Data Files or Software without prior written
authorization of the copyright holder.
```

## HarfBuzz

Parts of the text shaping code in `src/Text/Shaping/` are ported from [HarfBuzz](https://github.com/harfbuzz/harfbuzz):

| File | Ported from |
| --- | --- |
| `IndicSyllables.php`, `IndicScript.php` | `hb-ot-shaper-indic-machine.rl`, `hb-ot-shaper-indic.cc`, `hb-ot-shaper-vowel-constraints.cc` |
| `IndicTable.php` (through `tools/indic-table.php`) | `gen-indic-table.py`, `hb-ot-shaper-indic.cc` |
| `IndicShaper.php` | `hb-ot-shaper-indic.cc`, `hb-ot-shaper-syllabic.cc`, `hb-ot-shaper-vowel-constraints.cc`, `hb-ot-shape-normalize.cc` |
| `ShapePlan.php` | `hb-ot-shape.cc`, `hb-ot-map.cc`, the feature list of `hb-ot-shaper-indic.cc` |
| `LookupApplier.php` | `hb-ot-layout-gsubgpos.hh` |
| `Substitution.php` | `OT/Layout/GSUB/` |
| `Positioning.php` | `OT/Layout/GPOS/` |
| `Buffer.php`, `Glyph.php` | `hb-buffer.cc`, `hb-ot-layout.hh` |
| `LanguageData.php` (generated), `LanguageTags.php` | `hb-ot-tag-table.hh`, `hb-ot-tag.cc` |
| `ArabicJoining.php` | `hb-ot-shaper-arabic.cc` |
| `Normalizer.php` | `hb-ot-shape-normalize.cc`, `hb-ot-shaper-arabic.cc`, `hb-ot-shaper-hebrew.cc` |

HarfBuzz is licensed under the "Old MIT" license:

```
Copyright © 2010-2022  Google, Inc.
Copyright © 2015-2020  Ebrahim Byagowi
Copyright © 2019,2020  Facebook, Inc.
Copyright © 2012,2015  Mozilla Foundation
Copyright © 2011  Codethink Limited
Copyright © 2008,2010  Nokia Corporation and/or its subsidiary(-ies)
Copyright © 2009  Keith Stribley
Copyright © 2011  Martin Hosken and SIL International
Copyright © 2007  Chris Wilson
Copyright © 2005,2006,2020,2021,2022,2023  Behdad Esfahbod
Copyright © 2004,2007,2008,2009,2010,2013,2021,2022,2023  Red Hat, Inc.
Copyright © 1998-2005  David Turner and Werner Lemberg
Copyright © 2016  Igalia S.L.
Copyright © 2022  Matthias Clasen
Copyright © 2018,2021  Khaled Hosny
Copyright © 2018,2019,2020  Adobe, Inc
Copyright © 2013-2015  Alexei Podtelezhnikov

For full copyright notices consult the individual files in the package.


Permission is hereby granted, without written agreement and without
license or royalty fees, to use, copy, modify, and distribute this
software and its documentation for any purpose, provided that the
above copyright notice and the following two paragraphs appear in
all copies of this software.

IN NO EVENT SHALL THE COPYRIGHT HOLDER BE LIABLE TO ANY PARTY FOR
DIRECT, INDIRECT, SPECIAL, INCIDENTAL, OR CONSEQUENTIAL DAMAGES
ARISING OUT OF THE USE OF THIS SOFTWARE AND ITS DOCUMENTATION, EVEN
IF THE COPYRIGHT HOLDER HAS BEEN ADVISED OF THE POSSIBILITY OF SUCH
DAMAGE.

THE COPYRIGHT HOLDER SPECIFICALLY DISCLAIMS ANY WARRANTIES, INCLUDING,
BUT NOT LIMITED TO, THE IMPLIED WARRANTIES OF MERCHANTABILITY AND
FITNESS FOR A PARTICULAR PURPOSE.  THE SOFTWARE PROVIDED HEREUNDER IS
ON AN "AS IS" BASIS, AND THE COPYRIGHT HOLDER HAS NO OBLIGATION TO
PROVIDE MAINTENANCE, SUPPORT, UPDATES, ENHANCEMENTS, OR MODIFICATIONS.
```
