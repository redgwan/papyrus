import pymupdf,os,glob
R=os.environ['R'];F=pymupdf.TEXT_IGNORE_ACTUALTEXT
from collections import defaultdict
res=defaultdict(list)
for f in glob.glob(R+'/k/*.pdf'):
    k,n=os.path.basename(f)[:-4].split('-')
    d=pymupdf.open(f)
    for i,p in enumerate(d):
        L=[];cap=[]
        for b in p.get_text('rawdict',flags=F)['blocks']:
            for l in b.get('lines',[]):
                for s in l['spans']:
                    t=''.join(c['c'] for c in s['chars']).strip()
                    if not t or t=='x': continue
                    (cap if s['size']>40 else L).append((round(s['origin'][1]),t))
        for y,t in cap:
            # cap box: baseline about 45*.75 below top; line boxes 15pt; three lines beside
            beside=len({yy for yy,_ in L if y-40<yy<=y+3})
            more=i+1<len(d)
            if beside<3 and more: res[k].append((int(n),i,beside))
for k in res: print(k,sorted(res[k]))
