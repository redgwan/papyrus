def pdf(content,path):
    objs=[b"<</Type/Catalog/Pages 2 0 R>>",b"<</Type/Pages/Kids[3 0 R]/Count 1>>",
    b"<</Type/Page/Parent 2 0 R/MediaBox[0 0 400 300]/Contents 4 0 R/Resources<</Font<</F 5 0 R>>>>>>",
    b"<</Length %d>>stream\n%s\nendstream"%(len(content),content),b"<</Type/Font/Subtype/Type1/BaseFont/Helvetica>>"]
    out=b"%PDF-1.7\n";off=[]
    for i,o in enumerate(objs):
        off.append(len(out));out+=b"%d 0 obj\n%s\nendobj\n"%(i+1,o)
    x=len(out);out+=b"xref\n0 %d\n0000000000 65535 f \n"%(len(objs)+1)
    for o in off: out+=b"%010d 00000 n \n"%o
    out+=b"trailer<</Size %d/Root 1 0 R>>\nstartxref\n%d\n%%%%EOF"%(len(objs)+1,x)
    open(path,'wb').write(out)
line=b"BT /F 12 Tf 60 240 Td (brown dogs sleep) Tj ET BT /F 12 Tf 60 225 Td (second line of the text) Tj ET BT /F 12 Tf 30 210 Td (third line of the text here) Tj ET"
cap=b"BT /F 45 Tf 30 222 Td (T) Tj ET"
first=b"BT /F 12 Tf 60 255 Td (he quick fox) Tj ET"
pdf(cap+first+line,'a.pdf')
pdf(b"/Span<</ActualText()>>BDC "+cap+b" EMC /Span<</ActualText(The quick fox)>>BDC "+first+b" EMC "+line,'b.pdf')
pdf(b"/Span<</ActualText()>>BDC "+cap+b" EMC /Span<</ActualText(The)>>BDC BT /F 12 Tf 60 255 Td (he) Tj ET EMC BT /F 12 Tf 76 255 Td ( quick fox) Tj ET "+line,'c.pdf')
pdf(b"/Span<</ActualText(The)>>BDC "+cap+b" BT /F 12 Tf 60 255 Td (he) Tj ET EMC BT /F 12 Tf 76 255 Td ( quick fox) Tj ET "+line,'d.pdf')
pdf(first+line+b" /Span<</ActualText()>>BDC "+cap+b" EMC",'e.pdf')
