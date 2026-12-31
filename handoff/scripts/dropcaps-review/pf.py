import pypdfium2 as P,sys,os,fitz
from pdfminer.high_level import extract_text
from pypdf import PdfReader
for f in sys.argv[1:]:
    d=P.PdfDocument(f); s=' '.join(d[i].get_textpage().get_text_range() for i in range(len(d)))
    print(os.path.basename(f),'| pdfium:',repr(s)); 
    if len(sys.argv)<9: print('  mupdf',repr(' '.join(p.get_text() for p in fitz.open(f))),'\n  pdfminer',repr(extract_text(f)),'\n  pypdf',repr(' '.join(p.extract_text() for p in PdfReader(f).pages)))
