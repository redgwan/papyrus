"""Writes what HarfBuzz makes of text in a stated language, for LanguageFixtureTest.

Needs uharfbuzz. Run from anywhere: python3 tests/fixtures/shaping/rtl/languages.py

Each line of languages.txt.gz is a font file, a language, the text and the glyphs, tab apart,
the glyphs written as generate.py does.
"""

import gzip
import itertools
import unicodedata
from pathlib import Path

import uharfbuzz as hb

HERE = Path(__file__).resolve().parent
FONTS = HERE.parents[3] / "resources" / "fonts"

# The languages each font has a language system for, then some it has none for.
ARABIC_SCRIPT = {
    "NotoNaskhArabic": ["fa", "ks", "ku", "rhg", "sd", "ur", "ur-PK", "ar", "en"],
    "NotoNastaliqUrdu": ["ar", "fa", "ks", "sd", "ur", "ug", "en"],
}


def shape(font, text, language):
    offsets = [0, *itertools.accumulate(len(c.encode()) for c in text)]
    buffer = hb.Buffer()
    buffer.add_codepoints([ord(c) for c in text])
    buffer.guess_segment_properties()
    buffer.language = language
    # Numbers alone run from left to right, as a browser hands them over.
    if not any(unicodedata.category(c).startswith("L") for c in text):
        buffer.direction = "ltr"
    hb.shape(font, buffer)
    return " ".join(f"{i.codepoint},{offsets[i.cluster]},{p.x_advance},{p.x_offset},{p.y_offset}"
                    for i, p in zip(buffer.glyph_infos, buffer.glyph_positions))


def words(path, step):
    return path.read_text("utf-8").split()[::step]


def main():
    digits = ["".join(chr(c) for c in range(start, start + 10)) for start in (0x660, 0x6F0)]
    arabic = digits + ["\u06f4\u06f6\u06f7", "\u06f4", "\u0664\u0666\u0667", "\u06f1\u06f2\u066b\u06f5", "\u0635\u0641\u062d\u06c1 \u06f4\u06f6\u06f7",
                       "\u06c1\u06c1\u06d4", "\u0627\u0644\u0644\u0647", "\u06a9\u06be\u0627\u0646\u0627\u06d4", "\u0645\u06cc\u0645\u060c \u0633\u061f"]
    for name in ["arabic", "urdu", "persian"]:
        arabic += words(HERE / f"{name}.txt", 4)
    # The words of the Bengali fixtures, and what only Assamese writes.
    bengali = words(HERE.parent / "words.txt", 3) + ["\u09f0\u09be\u09f1", "\u0995\u09cd\u09f0", "\u09f0\u09cd\u0995", "\u09f1\u09be\u0995", "\u09e6\u09e7\u09ea"]
    jobs = [(family, language, arabic) for family, languages in ARABIC_SCRIPT.items() for language in languages]
    jobs += [(family, language, bengali) for family in ["NotoSansBengali", "NotoSerifBengali"] for language in ["bn", "as"]]
    lines = []
    for family, language, texts in jobs:
        for style in ["Regular", "Bold"]:
            font = hb.Font(hb.Face(hb.Blob.from_file_path(str(FONTS / f"{family}-{style}.ttf"))))
            lines += [f"{family}-{style}\t{language}\t{text}\t{shape(font, text, language)}\n" for text in dict.fromkeys(texts)]
    (HERE / "languages.txt.gz").write_bytes(gzip.compress("".join(lines).encode(), 9, mtime=0))
    print(len(lines), "texts, HarfBuzz", hb.version_string())


if __name__ == "__main__":
    main()
