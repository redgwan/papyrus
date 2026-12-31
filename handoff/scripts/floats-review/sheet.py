import subprocess,sys,glob,os
from PIL import Image,ImageDraw
def pages(pdf,dpi):
    b=pdf[:-4]; [os.remove(f) for f in glob.glob(b+'-pg*')]
    subprocess.run(['pdftoppm','-r',str(dpi),'-png',pdf,b+'-pg'],check=True)
    return [Image.open(f).convert('RGB') for f in sorted(glob.glob(b+'-pg*'))]
dpi=int(sys.argv[2]); out=sys.argv[1]
rows=[]
for n in sys.argv[3:]:
    o=pages(n+'.ours.pdf',dpi);t=pages(n+'.html.pdf',dpi)
    w=[]
    for i in range(max(len(o),len(t))):
        for s in (o,t): w.append(s[i] if i<len(s) else Image.new('RGB',o[0].size,'grey'))
    rows.append((n,w[:8]))
W=max(sum(i.width+6 for i in w) for _,w in rows);H=sum(max(i.height for i in w)+18 for _,w in rows)
im=Image.new('RGB',(W,H),'black');d=ImageDraw.Draw(im);y=0
for n,w in rows:
    d.text((3,y+2),n+' ours|chrome pairs',fill='yellow');x=0
    for i in w: im.paste(i,(x,y+16));x+=i.width+6
    y+=max(i.height for i in w)+18
im.save(out)
