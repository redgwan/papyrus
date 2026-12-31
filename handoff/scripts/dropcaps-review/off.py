import pdfminer.high_level as h,sys
from pdfminer.layout import LTChar,LAParams
def w(o,p,b,out):
    for x in (o if hasattr(o,'__iter__') else []):
        if isinstance(x,LTChar):
            if x.get_text().strip() and (x.y0<b[1]-8 or x.x0>b[2] or x.x0<-3): out.append((p,x.get_text(),round(x.x0),round(b[3]-x.y0),round(x.size)))
        else: w(x,p,b,out)
for f in sys.argv[1:]:
    out=[]
    for i,p in enumerate(h.extract_pages(f,laparams=None)): w(p,i,p.bbox,out)
    print(f[-8:],p.bbox,len(out),out[:12])
