import os,subprocess,sys
R=os.environ['R']
def pdf(name,c):
    objs=[b'<</Type/Catalog/Pages 2 0 R>>',b'<</Type/Pages/Kids[3 0 R]/Count 1>>',b'<</Type/Page/Parent 2 0 R/MediaBox[0 0 300 200]/Contents 4 0 R/Resources<</Font<</F 5 0 R>>>>>>',b'<</Length %d>>stream\n%s\nendstream'%(len(c),c.encode('latin1')),b'<</Type/Font/Subtype/Type1/BaseFont/Helvetica/Encoding/WinAnsiEncoding>>']
    o=b'%PDF-1.7\n';x=[]
    for i,b in enumerate(objs): x.append(len(o));o+=b'%d 0 obj'%(i+1)+b+b'endobj\n'
    s=len(o);o+=b'xref\n0 6\n0000000000 65535 f \n'+b''.join(b'%010d 00000 n \n'%a for a in x)+b'trailer<</Size 6/Root 1 0 R>>\nstartxref\n%d\n%%%%EOF'%s
    open(f'{R}/h/{name}.pdf','wb').write(o)
def T(t,x,y,s): return f'BT /F {s} Tf 1 0 0 1 {x} {y} Tm ({t}) Tj ET\n'
def A(t,b): return f'/Span<</ActualText<FEFF{t.encode("utf-16-be").hex()}>>>BDC\n{b}EMC\n'
rest=T('came slowly',90,150,12)+T('to the town on',44,135,12)+T('the sea and more',10,120,12)
M=lambda w=36:T('M',10,137,36)
V={
'0plain':M()+T('orning',44,150,12)+rest,
'1now':A('',M())+A('Mo',T('o',44,150,12))+T('rning',50.7,150,12)+rest,
'2pad':A('',M())+A('M',T(' ',44,150,12))+T('orning',44,150,12)+rest,
'2pad0':A('',M())+A('M',T(' ',44,150,.1))+T('orning',44,150,12)+rest,
'3both':A('Mo',M()+T('o',44,150,12))+T('rning',50.7,150,12)+rest,
'4word':A('Morning',M()+T('orning',44,150,12))+rest,
'5zw':A('\u200b',M())+A('Mo',T('o',44,150,12))+T('rning',50.7,150,12)+rest,
'6zwpad':A('\u200b',M())+A('Morning',T('orning',44,150,12))+rest,
'7word1':A('',M())+A('Morning',T('orning',44,150,12))+rest,
'8capnone':M()+A('orning',T('orning',44,150,12))+rest,
}
for k,v in V.items(): pdf(k,v)
fs=[f'{R}/h/{k}.pdf' for k in V]
import pypdfium2 as P, pymupdf
from pypdf import PdfReader
js=subprocess.run(['node',R+'/js/txt2.mjs',*fs],capture_output=True,text=True).stdout.split('@@@@')
for i,f in enumerate(fs):
    print(os.path.basename(f))
    for m in ['','-layout','-raw']: print('   poppler',m,repr(subprocess.run(['pdftotext',*([m] if m else []),f,'-'],capture_output=True,text=True).stdout))
    tp=P.PdfDocument(f)[0].get_textpage()
    print('   pdfium',repr(tp.get_text_range()), 'find Morning:', bool(tp.search('Morning').get_next()),'came',bool(tp.search('Morning came').get_next())); print('   mupdf',repr(pymupdf.open(f)[0].get_text()), pymupdf.open(f)[0].search_for('Morning'));print('   pdfjs',repr(js[i].strip()));print('   pypdf',repr(PdfReader(f).pages[0].extract_text()))
