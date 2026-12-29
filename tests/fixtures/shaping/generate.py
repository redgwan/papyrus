"""Writes what HarfBuzz makes of text in Indic scripts, Arabic and Hebrew, for ShaperFixtureTest to compare with.

Needs uharfbuzz and fonttools (pip install uharfbuzz fonttools). Run from anywhere:

    python3 tests/fixtures/shaping/generate.py --data DIR            the fixtures in the repository
    python3 tests/fixtures/shaping/generate.py --data DIR --full OUT many more texts, for tools/compare-shaping.php

Each NAME.txt.gz has a line per text: the text, a tab, and "glyph,cluster,advance,x,y" per
glyph, where cluster is a byte offset. The texts are words, combinations of letters and signs,
and random characters. The Bangla words are those of words.txt and sentences.txt. Those in other
scripts come from the names, units and emoji keywords in the Unicode Common Locale Data
Repository (Unicode License v3), which are downloaded to DIR if they are not there.
So are the Noto fonts for scripts that no bundled font has; the repository only holds the tables
that shaping needs, in NAME.font.gz, and a font with the letters of the sentences below, in
NAME-sample.ttf.
"""

import argparse
import io
import gzip
import itertools
import random
import re
import unicodedata
import urllib.request
from pathlib import Path

import uharfbuzz as hb
from fontTools.subset import Options, Subsetter
from fontTools.ttLib import TTFont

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

NOTO = "https://raw.githubusercontent.com/notofonts/notofonts.github.io/main/fonts/{}/hinted/ttf/{}.ttf"

# First character of the block, languages, letters outside the usual range, fonts, and older sentences.
SCRIPTS = {
    "Deva": (0x900, ["hi", "mr", "ne", "sa"], range(0x958, 0x960),
             ["NotoSansDevanagari-Regular", "NotoSansDevanagari-Bold", "NotoSerifDevanagari-Regular", "NotoSerifDevanagari-Bold"],
             ["अ॒ग्निमी॑ळे पु॒रोहि॑तं य॒ज्ञस्य॑ दे॒वमृ॒त्विज॑म् ।", "धर्मक्षेत्रे कुरुक्षेत्रे समवेता युयुत्सवः । मामकाः पाण्डवाश्चैव किमकुर्वत सञ्जय ॥ १ ॥",
              "दर्‍या गोऱ्हा तऱ्हा वाऱ्यावर", "सर्वे मानवाः स्वतन्त्राः समुत्पन्नाः", "मूल्य: ₹ 1,250.00 (२०% छूट), VAT", "a हिन्दी b कि c"]),
    "Guru": (0xa00, ["pa"], [0xa59, 0xa5a, 0xa5b, 0xa5c, 0xa5e], ["NotoSerifGurmukhi-Regular", "NotoSansGurmukhi-Regular"],
             ["ਸਤਿ ਸ੍ਰੀ ਅਕਾਲ। ਪੰਜਾਬੀ ੧੨੩", "ਪੰਜਾਬੀ हिन्दी ਗੁਰਮੁਖੀ"]),
    "Gujr": (0xa80, ["gu"], [0xaf9], ["NotoSerifGujarati-Regular", "NotoSansGujarati-Regular"], ["શ્રી ગુજરાતી: ₹ ૧,૨૫૦", "ક્ષત્રિય (જ્ઞાન)"]),
    "Orya": (0xb00, ["or"], [0xb5c, 0xb5d, 0xb5f, 0xb71], ["NotoSerifOriya-Regular", "NotoSansOriya-Regular"], ["ଓଡ଼ିଶା ରାଜ୍ୟ। ୧୨୩", "ସ୍ତ୍ରୀ (ଶକ୍ତି)"]),
    "Taml": (0xb80, ["ta"], [], ["NotoSerifTamil-Regular", "NotoSansTamil-Regular"], ["தமிழ் மொழி: ௧௨௩", "ஸ்ரீ ஶ்ரீ க்ஷ கொ கோ கௌ"]),
    "Telu": (0xc00, ["te"], [0xc58, 0xc59, 0xc5a], ["NotoSerifTelugu-Regular", "NotoSansTelugu-Regular"], ["తెలుగు రాష్ట్రం: ౧౨౩", "స్త్రీ (శక్తి)"]),
    "Knda": (0xc80, ["kn"], [0xcdd, 0xcde], ["NotoSerifKannada-Regular", "NotoSansKannada-Regular"], ["ಕನ್ನಡ ರಾಷ್ಟ್ರ: ೧೨೩", "ಸ್ತ್ರೀ (ಶಕ್ತಿ)"]),
    "Mlym": (0xd00, ["ml"], range(0xd7a, 0xd80), ["NotoSerifMalayalam-Regular", "NotoSansMalayalam-Regular"], ["മലയാളം കേരളം: ൧൨൩", "എന്റെ സ്ത്രീ (ശക്തി)"]),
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
    endings = ["", *signs, *bindus, signs[0] + bindus[0], signs[1] + bindus[:2][-1]]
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


# Right-to-left scripts: languages, HarfBuzz script, fonts, letters, marks and sentences
RTL = {
    "Arab": (["ar"], "Arab", ["NotoSansArabic-Regular", "NotoSansArabic-Bold", "NotoNaskhArabic-Regular", "NotoNaskhArabic-Bold"],
             "\u0621\u0622\u0623\u0624\u0625\u0626\u0627\u0628\u0629\u062a\u062b\u062c\u062d\u062e\u062f\u0630\u0631\u0632\u0633\u0634\u0635\u0636\u0637\u0638\u0639\u063a\u0641\u0642\u0643\u0644\u0645\u0646\u0647\u0648\u0649\u064a",
             "\u064b\u064c\u064d\u064e\u064f\u0650\u0651\u0652\u0653\u0654\u0655\u0670",
             ["بِسْمِ ٱللَّٰهِ ٱلرَّحْمَٰنِ ٱلرَّحِيمِ", "اللغة العربية جميلة، أليس كذلك؟", "السعر: ١٬٢٥٠٫٥٠ ر.س (٢٠٪)",
              "لا إله إلا الله؛ الأولى والآخرة", "مـــرحـــبـــا", "ﻻ ﷲ"]),
    "Urdu": (["ur"], "Arab", ["NotoNastaliqUrdu-Regular", "NotoNastaliqUrdu-Bold", "NotoNaskhArabic-Regular"],
             "\u0627\u0628\u067e\u062a\u0679\u062b\u062c\u0686\u062d\u062e\u062f\u0688\u0630\u0631\u0691\u0632\u0698\u0633\u0634\u0635\u0636\u0637\u0638\u0639\u063a\u0641\u0642\u06a9\u06af\u0644\u0645\u0646\u06ba\u0648\u06c1\u06be\u0621\u06cc\u06d2",
             "\u064e\u064f\u0650\u0651\u0652\u0654\u0670",
             ["تمام انسان آزاد اور حقوق و عزت کے اعتبار سے برابر پیدا ہوئے ہیں۔", "اردو زبان میں خوش آمدید", "قیمت: ۱٬۲۵۰ روپے (۲۰٪)",
              "پاکستان، ہندوستان اور بنگلہ دیش", "کیا آپ ٹھیک ہیں؟"]),
    "Hebr": (["he"], "Hebr", ["NotoSansHebrew-Regular", "NotoSansHebrew-Bold", "NotoSerifHebrew-Regular", "NotoSerifHebrew-Bold"],
             "".join(chr(c) for c in range(0x5d0, 0x5eb)),
             "".join(chr(c) for c in [*range(0x5b0, 0x5bd), 0x5bd, 0x5bf, 0x5c1, 0x5c2, 0x5c7]),
             ["בְּרֵאשִׁית בָּרָא אֱלֹהִים אֵת הַשָּׁמַיִם וְאֵת הָאָרֶץ", "שָׁלוֹם עוֹלָם! מה נשמע?", "המחיר: 1,250 ₪ (20%)",
              "וַיֹּ֥אמֶר אֱלֹהִ֖ים יְהִ֣י אֹ֑ור וַֽיְהִי־אֹֽור׃", "צה״ל ו־ג׳ירפה"]),
}


def rtl_words(language, cldr):
    found = {}
    for file in CLDR_FILES:
        path = Path(cldr) / f"{language}-{file.split('/')[-1]}"
        if not path.exists():
            urllib.request.urlretrieve(CLDR + file.format(language), path)
        pattern = "[\u0591-\u05f4]+" if language == "he" else "[\u0620-\u065f\u066e-\u06d3\u06d5\u200c\u200d]+"
        for word in re.findall(pattern, path.read_text("utf-8")):
            found[word] = True
    return sorted(found)


def rtl_texts(tag, cldr, full):
    languages, _, _, letters, marks, sentences = RTL[tag]
    for language in languages:
        found = rtl_words(language, cldr)
        yield from found if full else spread(found, 900)
    yield from sentences
    for sentence in sentences:
        yield from sentence.split()
    pairs = list(itertools.product(letters, letters))
    for first, second in pairs if full else spread(pairs, 700):
        yield first + second
        yield second + first + second
    turn = itertools.cycle(marks)
    for letter in letters:
        for mark in marks if full else [next(turn), next(turn), next(turn)]:
            yield letter + mark
            yield letter + mark + letter
            yield letters[1] + letter + mark
        # Two marks in either order, which shaping sorts.
        first, second = next(turn), next(turn)
        yield letter + first + second
        yield letter + second + first + letters[2]
        yield letter + ZWNJ + letter
        yield letter + ZWJ
        yield ZWJ + letter
        yield letter + letter + ZWJ
    if tag != "Hebr":
        lam, alef, tatweel = "\u0644", "\u0627", "\u0640"
        for a in ["\u0627", "\u0622", "\u0623", "\u0625", "\u0671"]:
            for mark in ["", *marks]:
                yield lam + mark + a
                yield "\u0628" + lam + a + mark
                yield lam + a + "\u0654"
        yield from ["\u0627\u0653", "\u0648\u0654", "\u064a\u0654\u0628", "\u0627\u064e\u0654", tatweel * 3, "\u0628" + tatweel + "\u0628"]
        yield from ["\u0660\u0661\u0662\u0663\u0664\u0665\u0666\u0667\u0668\u0669", "\u06f0\u06f1\u06f2\u06f3\u06f4\u06f5\u06f6\u06f7\u06f8\u06f9"]
    rng = random.Random(1)
    alphabet = list(letters) * 3 + list(marks) + [ZWNJ, ZWJ, " ", " ", ".", "(", ")", "1"] + (["\u0640", "\u060c"] if tag != "Hebr" else ["\u05be"])
    for _ in range(20000 if full else 500):
        yield "".join(rng.choices(alphabet, k=rng.randint(1, 12)))


def shape_rtl(font, text, tag):
    offsets = [0, *itertools.accumulate(len(c.encode()) for c in text)]
    buffer = hb.Buffer()
    buffer.add_codepoints([ord(c) for c in text])
    # Text without letters reads from left to right, as numbers do.
    buffer.direction = "rtl" if any(unicodedata.category(c)[0] == "L" for c in text) else "ltr"
    buffer.script, buffer.language = RTL[tag][1], "und"
    hb.shape(font, buffer)
    return " ".join(f"{i.codepoint},{offsets[i.cluster]},{p.x_advance},{p.x_offset},{p.y_offset}"
                    for i, p in zip(buffer.glyph_infos, buffer.glyph_positions))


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


def load(name, data):
    path = FONTS / f"{name}.ttf"
    if not path.exists():
        path = Path(data) / f"{name}.ttf"
    if not path.exists():
        urllib.request.urlretrieve(NOTO.format(name.split("-")[0], name), path)
    return path.read_bytes()


def without_outlines(font):
    small = TTFont(io.BytesIO(font), recalcTimestamp=False)
    for table in set(small.keys()) - {"GlyphOrder", "head", "hhea", "hmtx", "maxp", "cmap", "GDEF", "GSUB", "GPOS", "name"}:
        del small[table]
    out = io.BytesIO()
    small.save(out)
    return out.getvalue()


def sample(font, text):
    small = TTFont(io.BytesIO(font), recalcTimestamp=False)
    subsetter = Subsetter(Options(layout_features=["*"], hinting=False, notdef_outline=True))
    subsetter.populate(text=text)
    subsetter.subset(small)
    out = io.BytesIO()
    small.save(out)
    return out.getvalue()


def write(directory, name, font, texts, shaped=shape):
    font = hb.Font(hb.Face(hb.Blob(font)))
    lines = "".join(f"{text}\t{shaped(font, text)}\n" for text in dict.fromkeys(texts))
    (directory / f"{name}.txt.gz").write_bytes(gzip.compress(lines.encode(), 9, mtime=0))
    print(name, len(lines.splitlines()), "texts, HarfBuzz", hb.version_string())


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument("--only", help="a script, such as Deva or Arab")
    parser.add_argument("--data", required=True)
    parser.add_argument("--full")
    options = parser.parse_args()
    directory = Path(options.full or HERE)
    if not options.full and not options.only:
        texts = [line for name in ["words.txt", "sentences.txt"] for line in (HERE / name).read_text("utf-8").splitlines()]
        texts += [*combinations(), *nonsense()]
        for name in NAMES:
            write(directory, name, (FONTS / f"{name}.ttf").read_bytes(), texts)
    for tag, (_, _, names, *_) in RTL.items():
        if options.only not in (None, tag):
            continue
        texts = list(rtl_texts(tag, options.data, options.full))
        for name in names:
            # Urdu in Naskh is a fixture of its own.
            out = f"{name}-Urdu" if tag == "Urdu" and "Naskh" in name else name
            # HarfBuzz 15.0 sets the upper of two marks into the lower one where the lower one hangs
            # on a third; 8.3 stacks them, as the font's anchors say and as this shaper does.
            stacked = re.compile("[\\u0652\\u0654\\u0670]{2}")
            wanted = [t for t in texts if not (out.endswith("-Urdu") and stacked.search(t))]
            write(directory, out, load(name, options.data), wanted, lambda f, t: shape_rtl(f, t, tag))
    for tag, (*_, names, sentences) in SCRIPTS.items():
        if options.only not in (None, tag):
            continue
        texts = list(indic_texts(tag, options.data, options.full))
        bundled = (FONTS / f"{names[0]}.ttf").exists()
        for i, name in enumerate(names if options.full or bundled else names[:1]):
            font = load(name, options.data)
            if not options.full and not bundled:
                (directory / f"{name}.font.gz").write_bytes(gzip.compress(without_outlines(font), 9, mtime=0))
                (directory / f"{name}-sample.ttf").write_bytes(sample(font, "".join(sentences)))
            write(directory, name, font, texts)
            if i == 0 and tag.lower() in hb.Face(font).get_table_script_tags("GSUB"):
                # Without the newer script tag, the font is used by the older specification.
                old = re.sub(b"(dev|gur|gjr|ory|tml|tel|knd|mlm)2", rb"\1!", font)
                write(directory, f"{name}-old", old, texts if options.full else texts[::3])


if __name__ == "__main__":
    main()
