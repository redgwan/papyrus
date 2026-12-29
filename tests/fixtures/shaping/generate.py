"""Writes what HarfBuzz makes of text in Indic scripts, for ShaperFixtureTest to compare with.

Needs uharfbuzz (pip install uharfbuzz). Run from anywhere:

    python3 tests/fixtures/shaping/generate.py --cldr DIR            the fixtures in the repository
    python3 tests/fixtures/shaping/generate.py --cldr DIR --full OUT many more texts, for tools/compare-shaping.php

Each NAME.txt.gz has a line per text: the text, a tab, and "glyph,cluster,advance,x,y" per
glyph, where cluster is a byte offset. The texts are words, combinations of letters and signs,
and random characters. The Bangla words are those of words.txt and sentences.txt. Those in other
scripts come from the names, units and emoji keywords in the Unicode Common Locale Data
Repository (Unicode License v3), which are downloaded to DIR if they are not there.
"""

import argparse
import gzip
import itertools
import random
import re
import unicodedata
import urllib.request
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


CLDR = "https://raw.githubusercontent.com/unicode-org/cldr-json/48.0.0/cldr-json/"
CLDR_FILES = ["cldr-annotations-full/annotations/{}/annotations.json", "cldr-localenames-full/main/{}/languages.json",
              "cldr-localenames-full/main/{}/territories.json", "cldr-units-full/main/{}/units.json"]

# First character of the block, languages, letters outside the usual range, fonts, and older sentences.
SCRIPTS = {
    "Deva": (0x900, ["hi", "mr", "ne", "sa"], range(0x958, 0x960),
             ["NotoSansDevanagari-Regular", "NotoSansDevanagari-Bold", "NotoSerifDevanagari-Regular", "NotoSerifDevanagari-Bold"],
             ["अ॒ग्निमी॑ळे पु॒रोहि॑तं य॒ज्ञस्य॑ दे॒वमृ॒त्विज॑म् ।", "धर्मक्षेत्रे कुरुक्षेत्रे समवेता युयुत्सवः । मामकाः पाण्डवाश्चैव किमकुर्वत सञ्जय ॥ १ ॥",
              "दर्‍या गोऱ्हा तऱ्हा वाऱ्यावर", "सर्वे मानवाः स्वतन्त्राः समुत्पन्नाः", "मूल्य: ₹ 1,250.00 (२०% छूट), VAT", "a हिन्दी b कि c"]),
}


def words(languages, block, cldr):
    found = {}
    for language in languages:
        for file in CLDR_FILES:
            path = Path(cldr) / f"{language}-{file.split('/')[-1]}"
            if not path.exists():
                urllib.request.urlretrieve(CLDR + file.format(language), path)
            letters = f"{chr(block)}-{chr(block + 0x7f)}"
            for word in re.findall(f"[{letters}][{letters}\u200c\u200d]*", path.read_text("utf-8")):
                found.setdefault(language, {})[word] = True
    return {language: sorted(found[language]) for language in languages}


def spread(items, count):
    """Some of the items, evenly taken from all of them."""
    return [items[i * len(items) // count] for i in range(count)] if len(items) > count else items


def indic_texts(tag, cldr, full):
    block, languages, more, _, sentences = SCRIPTS[tag]
    assigned = lambda offsets, kinds: [chr(block + o) for o in offsets if unicodedata.category(chr(block + o)) in kinds]
    nukta, halant, ra, ya, ka = (chr(block + o) for o in (0x3c, 0x4d, 0x30, 0x2f, 0x15))
    consonants = assigned(range(0x15, 0x3a), ["Lo"]) + [chr(c) for c in more]
    signs = assigned([*range(0x3a, 0x3c), *range(0x3e, 0x4d), *range(0x4e, 0x50), *range(0x55, 0x58), 0x62, 0x63], ["Mn", "Mc"])
    bindus = assigned(range(0, 4), ["Mn", "Mc"])
    vowels = assigned([*range(4, 0x15), 0x60, 0x61], ["Lo"])
    has_nukta = unicodedata.category(nukta) == "Mn"
    forms = ["%s", ra + halant + "%s", "%s" + halant + ra, "%s" + halant + ya, ra + halant + "%s" + halant + ra, ra + halant + "%s" + halant + ya,
             "%s" + halant, "%s" + halant + ZWNJ, "%s" + halant + ZWJ, "%s" + halant + ZWNJ + ka, "%s" + halant + ZWJ + ka, "%s" + ZWJ + halant + ka,
             "%s" + ZWNJ + halant + ka, ra + halant + ZWJ + "%s", ra + ZWJ + halant + "%s", ra + halant + ZWNJ + "%s",
             ka + halant + "%s" + halant + ra, "%s" + halant + ka + halant + ka]
    if has_nukta:
        forms += ["%s" + nukta, "%s" + nukta + halant + ka, ka + halant + "%s" + nukta, ra + nukta + halant + "%s", "%s" + halant + nukta]

    for language, found in words(languages, block, cldr).items():
        yield from found if full else spread(found, 1100 if language == "hi" else 300)
    yield from sentences
    endings = ["", *signs, *bindus, signs[0] + bindus[0], signs[1] + bindus[1]]
    turn = itertools.cycle(endings)
    for consonant in consonants:
        for form in forms:
            for ending in endings if full or form == "%s" else [next(turn), next(turn)]:
                yield form % consonant + ending
    for form, ending in itertools.product(forms, endings):
        yield form % ka + ending
    for first, second in itertools.product(consonants, repeat=2):
        for ending in endings if full else [next(turn)]:
            yield first + halant + second + ending
    for vowel, ending in itertools.product(vowels, [*endings, halant, halant + ka]):
        yield vowel + ending
        if full:
            yield ra + halant + vowel + ending

    rng = random.Random(1)
    for _ in range(30000 if full else 300):
        yield halant.join(rng.choices(consonants, k=3)) + rng.choice(endings)
    alphabet = [chr(c) for c in range(block, block + 0x80)] + [halant] * 25 + consonants + signs + [ZWNJ, ZWJ] * 5 + [ra] * 5
    alphabet += list(".\u0964 A1-.\u25cc") * 2 + [nukta] * 3 * has_nukta + [chr(c) for c in range(0x1cd0, 0x1cfb)] * (tag == "Deva")
    for _ in range(60000 if full else 1200):
        text = "".join(rng.choices(alphabet, k=rng.randint(1, 12)))
        # Vedic signs alone have no script.
        if any(script(c) for c in text):
            yield text


def script(character):
    if "\u0951" <= character <= "\u0954" or character in "\u0964\u0965" or "\u1cd0" <= character <= "\u1cff":
        return None
    for tag, (block, *_) in [*SCRIPTS.items(), ("Beng", (0x980,))]:
        if block <= ord(character) < block + 0x80:
            return tag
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


def write(directory, name, font, texts):
    font = hb.Font(hb.Face(hb.Blob(font)))
    lines = "".join(f"{text}\t{shape(font, text)}\n" for text in dict.fromkeys(texts))
    (directory / f"{name}.txt.gz").write_bytes(gzip.compress(lines.encode(), 9, mtime=0))
    print(name, len(lines.splitlines()), "texts, HarfBuzz", hb.version_string())


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument("--cldr", required=True)
    parser.add_argument("--full")
    options = parser.parse_args()
    directory = Path(options.full or HERE)
    if not options.full:
        texts = [line for name in ["words.txt", "sentences.txt"] for line in (HERE / name).read_text("utf-8").splitlines()]
        texts += [*combinations(), *nonsense()]
        for name in NAMES:
            write(directory, name, (FONTS / f"{name}.ttf").read_bytes(), texts)
    for tag, (*_, names, _) in SCRIPTS.items():
        texts = list(indic_texts(tag, options.cldr, options.full))
        for i, name in enumerate(names):
            font = (FONTS / f"{name}.ttf").read_bytes()
            write(directory, name, font, texts)
            if i == 0:
                # Without the newer script tag, the font is used by the older specification.
                write(directory, f"{name}-old", font.replace(b"dev2", b"dev!"), texts if options.full else texts[::3])


if __name__ == "__main__":
    main()
