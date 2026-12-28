"""Writes what HarfBuzz makes of Bangla text, for ShaperFixtureTest to compare with.

Needs uharfbuzz (pip install uharfbuzz). Run from anywhere: python3 tests/fixtures/shaping/generate.py

Each NAME.txt.gz has a line per text: the text, a tab, and "glyph,cluster,advance,x,y" per
glyph, where cluster is a byte offset. The texts are those of words.txt and sentences.txt,
combinations of letters and signs, and random characters.
"""

import gzip
import itertools
import random
import re
import unicodedata
from pathlib import Path

import uharfbuzz as hb

HERE = Path(__file__).resolve().parent
FONTS = HERE.parents[2] / "resources" / "fonts"
NAMES = ["NotoSansBengali-Regular", "NotoSansBengali-Bold", "NotoSerifBengali-Regular", "NotoSerifBengali-Bold"]

HALANT, REPH, ZWNJ, ZWJ = "\u09cd", "\u09b0\u09cd", "\u200c", "\u200d"
CONSONANTS = [chr(c) for c in [*range(0x995, 0x9A9), *range(0x9AA, 0x9B1), 0x9B2, *range(0x9B6, 0x9BA), 0x9DC, 0x9DD, 0x9DF, 0x9F0, 0x9F1]]
SIGNS = [chr(c) for c in [0x9BE, 0x9BF, 0x9C0, 0x9C1, 0x9C2, 0x9C3, 0x9C4, 0x9C7, 0x9C8, 0x9CB, 0x9CC, 0x9D7, 0x9E2, 0x9E3]]
FORMS = ["%s", REPH + "%s", "%s" + HALANT + "\u09af", "%s" + HALANT + "\u09b0", REPH + "%s" + HALANT + "\u09af", "%s" + HALANT + "\u09ac",
         "%s" + HALANT, "%s" + HALANT + ZWNJ, "%s" + HALANT + ZWJ]


def combinations():
    for consonant, form, sign in itertools.product(CONSONANTS, FORMS, ["", *SIGNS]):
        yield form % consonant + sign
    for first, second in itertools.product(CONSONANTS, repeat=2):
        for sign in ["", "\u09bf", "\u09c1"]:
            yield first + HALANT + second + sign


def nonsense():
    rng = random.Random(1)
    for _ in range(1500):
        yield HALANT.join(rng.choices(CONSONANTS, k=3)) + rng.choice(["", *SIGNS])
    alphabet = [chr(c) for c in range(0x980, 0xA00)] + [HALANT] * 25 + CONSONANTS + SIGNS + [ZWNJ, ZWJ] * 5 + list("\u09b0\u09bc\u0964 A1-.\u25cc") * 2
    for _ in range(2500):
        text = "".join(rng.choices(alphabet, k=rng.randint(1, 12)))
        # HarfBuzz before 15.2 does not look past a joiner for vowels that need a dotted circle.
        if not re.search("[\u0985\u098b\u098c][\u200c\u200d]+[\u09be\u09c3\u09e2]", text):
            yield text


def script(character):
    if "\u0980" <= character <= "\u09ff":
        return "Beng"
    if unicodedata.category(character)[0] != "L":
        return None
    name = unicodedata.name(character, "")
    return next((tag for prefix, tag in [("LATIN", "Latn"), ("GREEK", "Grek"), ("CYRILLIC", "Cyrl")] if name.startswith(prefix)), "Zyyy")


def runs(text):
    start, current = 0, None
    for i, character in enumerate(text):
        found = script(character)
        if found and current and found != current:
            yield current, start, i
            start = i
        current = found or current
    yield current or "Zyyy", start, len(text)


def shape(font, text):
    offsets = [0, *itertools.accumulate(len(c.encode()) for c in text)]
    glyphs = []
    for tag, start, end in runs(text):
        buffer = hb.Buffer()
        buffer.add_codepoints([ord(c) for c in text], start, end - start)
        buffer.direction, buffer.script, buffer.language = "ltr", tag, "und"
        hb.shape(font, buffer)
        for info, position in zip(buffer.glyph_infos, buffer.glyph_positions):
            glyphs.append(f"{info.codepoint},{offsets[info.cluster]},{position.x_advance},{position.x_offset},{position.y_offset}")
    return " ".join(glyphs)


def main():
    texts = [line for name in ["words.txt", "sentences.txt"] for line in (HERE / name).read_text("utf-8").splitlines()]
    texts += [*combinations(), *nonsense()]
    for name in NAMES:
        font = hb.Font(hb.Face(hb.Blob.from_file_path(str(FONTS / f"{name}.ttf"))))
        lines = "".join(f"{text}\t{shape(font, text)}\n" for text in dict.fromkeys(texts))
        (HERE / f"{name}.txt.gz").write_bytes(gzip.compress(lines.encode(), 9, mtime=0))
        print(name, len(lines.splitlines()), "texts, HarfBuzz", hb.version_string())


if __name__ == "__main__":
    main()
