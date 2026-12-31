import sys,glob,os,subprocess,pypdfium2 as P, pymupdf
for f in sorted(glob.glob(sys.argv[1]+'/*.pdf')):
    n=os.path.basename(f)[:-4]
    pop=subprocess.run(['pdftotext',f,'-'],capture_output=True,text=True).stdout.strip()
    raw=subprocess.run(['pdftotext','-raw',f,'-'],capture_output=True,text=True).stdout.strip()
    pf=P.PdfDocument(f)[0].get_textpage().get_text_range()
    mu=pymupdf.open(f)[0].get_text().strip()
    print(n,'\n   pop ',repr(pop[:60]),'\n   raw ',repr(raw[:60]),'\n   pdfm',repr(pf[:60]),'\n   mu  ',repr(mu[:60]))
