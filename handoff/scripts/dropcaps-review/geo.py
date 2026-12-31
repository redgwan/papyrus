import pymupdf,os,glob
from collections import Counter
R=os.environ['R'];F=pymupdf.TEXT_IGNORE_ACTUALTEXT
def rd(f):
    o=[]
    for n,p in enumerate(pymupdf.open(f)):
        for b in p.get_text('rawdict',flags=F)['blocks']:
            for l in b.get('lines',[]):
                for s in l['spans']:
                    for c in s['chars']:
                        if c['c'].strip(): o.append((n,c['c'],round(c['origin'][0]),round(c['origin'][1])))
    return o
n=0;pg=0
for i in range(len(glob.glob(R+'/l/*a.html'))):
    a,b=rd(f'{R}/l/{i}a.pdf'),rd(f'{R}/l/{i}b.pdf')
    ca,cb=Counter(x[1] for x in a),Counter(x[1] for x in b)
    if ca!=cb: print(i,'chars',dict(ca-cb),dict(cb-ca),a[-1][0]+1,b[-1][0]+1)
    if os.environ.get('BIG'):
        A,B=Counter(a),Counter(b)
        if A!=B: n+=1;print(i,'geo',list((A-B))[:3],list((B-A))[:3])
    elif a[-1][0]!=b[-1][0]: pg+=1
print('geo diffs',n,'page count diffs',pg)
