"""Makes LookupTypes.ttf, a font of empty glyphs whose lookups cover what the Bangla fonts do not
use, and writes what HarfBuzz makes of random text in it. Needs fonttools and uharfbuzz."""

import gzip
import random
import unicodedata
from pathlib import Path

import uharfbuzz as hb
from fontTools.feaLib.builder import addOpenTypeFeaturesFromString
from fontTools.fontBuilder import FontBuilder
from fontTools.ttLib.tables._g_l_y_f import Glyph

HERE = Path(__file__).resolve().parent
LETTERS = "abcdefghijklmnopqrstuvwxyz"
MARKS = {"acute": 0x301, "grave": 0x300, "dot": 0x323, "ring": 0x30A}
EXTRA = ["f_i", "f_f_i", "a_b", "x.alt", "x.alt2", "y.rev", "z.end", "q.one", "q.two", "m.ctx", "n.ctx", "f_dot"]

FEATURES = """
languagesystem DFLT dflt;
languagesystem latn dflt;
@marks = [acute grave dot ring];
table GDEF {
  GlyphClassDef [a b c d e f g h i j k l m n o p q r s t u v w x y z x.alt x.alt2 y.rev z.end q.one q.two m.ctx n.ctx],
    [f_i f_f_i a_b], [acute grave dot ring], ;
} GDEF;

lookup toAlt { sub m by m.ctx; } toAlt;
lookup toCtx { sub n by n.ctx; } toCtx;
lookup grow { sub q by q.one q.two; } grow;
lookup viaB { sub [c d o p r s t u] by [b b n v x z m l]; } viaB;
lookup join { sub f dot by f_dot; } join;

feature ccmp { lookup growing useExtension { sub q by q.one q.two; sub w by a b a; } growing; } ccmp;
feature rlig { lookup joining { lookupflag IgnoreMarks; sub f i by f_i; sub f f i by f_f_i; sub a b by a_b; } joining; } rlig;
feature liga { lookup marked { lookupflag UseMarkFilteringSet [dot]; sub c d by a; } marked;
               lookup attached { lookupflag MarkAttachmentType [acute grave]; sub c e by b; } attached; } liga;
feature calt {
  lookup alternates { sub x from [x.alt x.alt2]; } alternates;
  lookup backwards { rsub [y y.rev] y' [y z] by y.rev; } backwards;
  lookup context { sub m' lookup toAlt n' lookup toCtx; } context;
  lookup chain { sub [k l] m' lookup toAlt [k l]; ignore sub o n' o; sub o n' lookup toCtx; } chain;
  lookup byGlyph { sub a c' lookup viaB d' e; sub a c' lookup viaB d' c; sub a c' d' lookup viaB d; sub a a c' lookup viaB; } byGlyph;
  lookup byClass { sub [o p] [t u]' lookup viaB [r s]'; sub [o p] [t u]' lookup viaB [t u]' [r s]; sub [r s] [t u]' lookup viaB;
    sub [t u] [o p]' [t u]' lookup viaB; sub [t u] [o p]' lookup viaB [r s]' lookup viaB; } byClass;
  lookup nested { sub g' h' lookup grow g'; sub f' lookup join dot' g; } nested;
} calt;

feature kern {
  lookup pairs { pos a v -50; pos v <10 20 -30 0> a <5 0 7 0>; enum pos [s t] [o p] -20; } pairs;
  lookup classes { pos [k l] [o p r] -33; pos [r s] [a o] 12; } classes;
  lookup single useExtension { pos u <5 -10 15 0>; } single;
} kern;
feature dist { lookup shift { pos p <0 40 0 0>; } shift;
               lookup spaced { pos j' lookup shift p' lookup shift j'; pos i' j' 25 k; } spaced; } dist;
feature curs { lookup joined { lookupflag IgnoreMarks; pos cursive g <anchor 10 100> <anchor 480 160>;
  pos cursive h <anchor 20 -50> <anchor 500 30>; pos cursive z <anchor 0 0> <anchor NULL>; } joined; } curs;
markClass [acute grave] <anchor 100 500> @TOP;
markClass [ring] <anchor 120 480> @TOP;
markClass [dot] <anchor 90 -10> @BOTTOM;
feature mark {
  lookup base { pos base [a b c d e q.one q.two g h] <anchor 250 600> mark @TOP <anchor 240 -20> mark @BOTTOM; } base;
  lookup ligature { pos ligature f_i <anchor 150 700> mark @TOP <anchor 160 -5> mark @BOTTOM
      ligComponent <anchor 400 650> mark @TOP <anchor NULL> mark @BOTTOM;
    pos ligature f_f_i <anchor 110 700> mark @TOP <anchor 112 -5> mark @BOTTOM
      ligComponent <anchor 330 650> mark @TOP <anchor 332 -6> mark @BOTTOM
      ligComponent <anchor 550 660> mark @TOP <anchor 552 -7> mark @BOTTOM; } ligature;
} mark;
feature mkmk { lookup marks { lookupflag MarkAttachmentType [acute grave]; pos mark [acute grave ring] <anchor 105 800> mark @TOP; } marks; } mkmk;
"""


def contexts():
    """Enough rules that fontTools stores them by glyph and by class instead of one by one."""
    rng = random.Random(5)
    classes = ["[o p]", "[t u]", "[r s]"]
    for feature, action in [("calt", "sub"), ("dist", "pos")]:
        for name, items in [("Classes", classes), ("Glyphs", ["o", "p", "r", "t"])]:
            for chained in [False, True]:
                rules = dict.fromkeys(tuple(rng.choices(items, k=rng.randint(2, 4))) for _ in range(30))
                lines = []
                for rule in rules:
                    lookup = "viaB" if action == "sub" else "shift"
                    start = rng.randint(0, len(rule) - 1) if chained else 0
                    end = rng.randint(start + 1, len(rule)) if chained else len(rule)
                    at = rng.randrange(start, end)
                    parts = [g + ("'" if start <= i < end else "") + (f" lookup {lookup}" if i == at else "") for i, g in enumerate(rule)]
                    lines.append(f"{action} {' '.join(parts)};")
                label = f"{action}{name}{'Chained' if chained else ''}"
                yield f"feature {feature} {{ lookup {label} {{ {' '.join(lines)} }} {label}; }} {feature};\n"


def build(path):
    names = [".notdef", "space", *LETTERS, *MARKS, *EXTRA]
    builder = FontBuilder(1000, isTTF=True)
    builder.setupGlyphOrder(names)
    builder.setupCharacterMap({0x20: "space", **{ord(c): c for c in LETTERS}, **{code: name for name, code in MARKS.items()}})
    builder.setupGlyf({name: Glyph() for name in names})
    builder.setupHorizontalMetrics({name: (400 + 7 * i, 0) for i, name in enumerate(names)})
    builder.setupHorizontalHeader(ascent=800, descent=-200)
    builder.setupPost(keepGlyphNames=False)
    builder.updateHead(created=0, modified=0)
    builder.font.recalcTimestamp = False
    addOpenTypeFeaturesFromString(builder.font, FEATURES + "".join(contexts()))
    builder.save(path)


def main():
    path = HERE / "LookupTypes.ttf"
    build(path)
    font = hb.Font(hb.Face(hb.Blob.from_file_path(str(path))))
    rng = random.Random(2)
    groups = ["fi" + "\u0301\u0323", "ab\u0301\u0323", "acde", "oprstu", "cde\u0323\u0301\u030a", "xyyz", "mnklo", "gqhf\u0323", "avstop", "ghz\u0301",
              "jpik", "wab\u0300", LETTERS + "\u0301\u0323\u030a  "]
    texts = dict.fromkeys(unicodedata.normalize("NFD", "a" + "".join(rng.choices(rng.choice(groups), k=rng.randint(1, 9)))) for _ in range(4000))
    lines = []
    for text in texts:
        buffer = hb.Buffer()
        buffer.add_utf8(text.encode())
        buffer.direction, buffer.script, buffer.language = "ltr", "Latn", "und"
        hb.shape(font, buffer)
        glyphs = (f"{i.codepoint},{i.cluster},{p.x_advance},{p.x_offset},{p.y_offset}" for i, p in zip(buffer.glyph_infos, buffer.glyph_positions))
        lines.append(f"{text}\t{' '.join(glyphs)}\n")
    (HERE / "LookupTypes.txt.gz").write_bytes(gzip.compress("".join(lines).encode(), 9, mtime=0))
    print(len(lines), "texts, HarfBuzz", hb.version_string())


if __name__ == "__main__":
    main()
