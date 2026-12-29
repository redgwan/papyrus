"""Writes what HarfBuzz makes of Arabic, Urdu, Persian and Hebrew text, for RtlShaperFixtureTest.

Needs uharfbuzz (pip install uharfbuzz). Run from anywhere: python3 tests/fixtures/shaping/rtl/generate.py

Each NAME.txt.gz has a line per text: the text, a tab, and "glyph,cluster,advance,x,y" per
glyph, where cluster is a byte offset. The texts are the word lists beside this script, each
word again with vowel marks put on at random, the phrases, letter combinations and random
characters.
"""

import gzip
import itertools
import random
from pathlib import Path

import uharfbuzz as hb

HERE = Path(__file__).resolve().parent
FONTS = HERE.parents[3] / "resources" / "fonts"

FATHATAN, DAMMATAN, KASRATAN, FATHA, DAMMA, KASRA, SHADDA, SUKUN = (chr(c) for c in range(0x64B, 0x653))
ARABIC_MARKS = [FATHA] * 5 + [KASRA] * 4 + [DAMMA] * 3 + [SUKUN] * 2 + [SHADDA, SHADDA + FATHA, FATHA + SHADDA, SHADDA + KASRA, SHADDA + DAMMA,
                FATHATAN, DAMMATAN, KASRATAN, "\u0654", "\u0655", "\u0653", "\u0670", "\u0656", "\u0657", "\u0658"]
HEBREW_MARKS = [chr(c) for c in [*range(0x5B0, 0x5BC), 0x5BB]] * 3 + ["\u05bc", "\u05bc\u05b7", "\u05b7\u05bc", "\u05bc\u05b0", "\u05c1\u05b8", "\u05c2", "\u05bd", "\u05c7"]
ARABIC_LETTERS = [chr(c) for c in [*range(0x621, 0x63B), *range(0x641, 0x64B), 0x67E, 0x686, 0x698, 0x6A9, 0x6AF, 0x6CC, 0x679, 0x688, 0x691, 0x6BA, 0x6BE, 0x6C1, 0x6D2]]
HEBREW_LETTERS = [chr(c) for c in range(0x5D0, 0x5EB)]


def words(*names):
    return [word for name in names for word in (HERE / f"{name}.txt").read_text("utf-8").split()]


def marked(texts, marks, seed):
    rng = random.Random(seed)
    for text in texts:
        yield "".join(c + (rng.choice(marks) if c.isalpha() and rng.random() < 0.7 else "") for c in text)


def arabic_combinations():
    for first, second in itertools.product(ARABIC_LETTERS, repeat=2):
        yield first + second
    for first, second in itertools.product(ARABIC_LETTERS, ["\u0627", "\u0644", "\u0645", "\u06cc", "\u06d2"]):
        yield "\u0644" + first + second
    for letter, mark in itertools.product(ARABIC_LETTERS, sorted(set(ARABIC_MARKS))):
        yield letter + mark
        yield "\u0628" + letter + mark + "\u0628"


def hebrew_combinations():
    for letter, mark in itertools.product(HEBREW_LETTERS + ["\ufb2a", "\ufb31"], sorted(set(HEBREW_MARKS))):
        yield letter + mark
    for first, second in itertools.product(HEBREW_LETTERS, repeat=2):
        yield first + second


def nonsense(letters, marks, extra, count, seed):
    rng = random.Random(seed)
    alphabet = letters * 4 + list(marks) + list(" .()[]-:!\u00ab\u00bb") + extra
    for _ in range(count):
        text = "".join(rng.choices(alphabet, k=rng.randint(1, 12)))
        # A text without any letter has no script of its own.
        if any(c in letters for c in text):
            yield text


def shape(font, text, script):
    offsets = [0, *itertools.accumulate(len(c.encode()) for c in text)]
    buffer = hb.Buffer()
    buffer.add_codepoints([ord(c) for c in text])
    buffer.direction, buffer.script, buffer.language = "rtl", script, "und"
    hb.shape(font, buffer)
    return " ".join(f"{i.codepoint},{offsets[i.cluster]},{p.x_advance},{p.x_offset},{p.y_offset}"
                    for i, p in zip(buffer.glyph_infos, buffer.glyph_positions))


def main():
    arabic = words("arabic", "urdu", "persian", "phrases")
    arabic = [w for w in arabic if not any("\u0590" <= c <= "\u05ff" for c in w)]
    hebrew = words("hebrew") + [w for w in words("phrases") if any("\u0590" <= c <= "\u05ff" for c in w)]
    extra = list("\u060c\u061b\u061f\u06d4\u0660\u0661\u06f4\u06f5\u200c\u200d\u0640\u066a\u0671\u06c0\u06c2\u06d3")
    sets = {
        "NotoNaskhArabic": ("Arab", arabic + list(marked(arabic, ARABIC_MARKS, 1))
                            + list(arabic_combinations()) + list(nonsense(ARABIC_LETTERS, ARABIC_MARKS, extra, 2000, 2))),
        "NotoNastaliqUrdu": ("Arab", arabic + list(marked(arabic, ARABIC_MARKS, 3))
                             + list(nonsense(ARABIC_LETTERS, ARABIC_MARKS, extra, 600, 4))),
        "NotoSansHebrew": ("Hebr", hebrew + list(marked(hebrew, HEBREW_MARKS, 5))
                           + list(hebrew_combinations()) + list(nonsense(HEBREW_LETTERS, HEBREW_MARKS, list("\u05be\u05f3\u05f4\u200d"), 1500, 6))),
    }
    for family, (script, texts) in sets.items():
        for style in ["Regular", "Bold"]:
            font = hb.Font(hb.Face(hb.Blob.from_file_path(str(FONTS / f"{family}-{style}.ttf"))))
            lines = "".join(f"{text}\t{shape(font, text, script)}\n" for text in dict.fromkeys(texts))
            (HERE / f"{family}-{style}.txt.gz").write_bytes(gzip.compress(lines.encode(), 9, mtime=0))
            print(family, style, len(lines.splitlines()), "texts, HarfBuzz", hb.version_string())


if __name__ == "__main__":
    main()
