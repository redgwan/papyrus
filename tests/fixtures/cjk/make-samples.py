from fontTools.ttLib import TTFont, TTCollection
from fontTools import subset
text = "中文排版很好测试引号日本語の組版直骨，。、（）「」“”ー々っゃ！？…・〜한국어조판ABCabc 123漢字しっ"
def sub(font, out_text):
    o = subset.Options(); o.layout_features=[]; o.name_IDs=['*']; o.name_languages=[0x409]; o.drop_tables+=['GPOS','GSUB','GDEF','BASE','VORG','vhea','vmtx']
    o.notdef_outline=True; o.recalc_timestamp=False
    s = subset.Subsetter(o); s.populate(text=out_text); s.subset(font); return font
src='/usr/share/fonts/opentype/noto/NotoSansCJK-Regular.ttc'
jp = sub(TTFont(src, fontNumber=0, recalcTimestamp=False), text)
sc = sub(TTFont(src, fontNumber=2, recalcTimestamp=False), text)
sc.save('tests/fixtures/cjk/NotoSansCJKsc-sample.otf')
c = TTCollection(); c.fonts = [jp, sc]; c.save('tests/fixtures/cjk/NotoSansCJK-sample.ttc')
inter = sub(TTFont('/usr/share/fonts/opentype/inter/Inter-Regular.otf', recalcTimestamp=False), "AVATAR abcfi 123.,")
inter.save('tests/fixtures/cjk/Inter-sample.otf')
for f in ['NotoSansCJKsc-sample.otf','Inter-sample.otf']:
    t=TTFont('tests/fixtures/cjk/'+f); n=t['name']
    print(f, n.getDebugName(0), '|', n.getDebugName(6), '|', n.getDebugName(13))
