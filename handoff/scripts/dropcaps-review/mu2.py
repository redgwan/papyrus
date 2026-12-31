import pymupdf as fitz,sys
for f in sys.argv[1:]:
    d=fitz.open(f); print("\f".join(p.get_text() for p in d)+"@@@@")
