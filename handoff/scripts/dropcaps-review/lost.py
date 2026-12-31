import pymupdf,os,glob,re
from collections import Counter
R=os.environ['R']
F=pymupdf.TEXT_IGNORE_ACTUALTEXT
bad=0
for i in range(len(glob.glob(R+'/l/*a.html'))):
    r=[]
    ex=[]
    for s in 'ab':
        try:d=pymupdf.open(f'{R}/l/{i}{s}.pdf')
        except Exception as e: print(i,s,e);r=None;break
        c=Counter();out=0
        for p in d:
            for b in p.get_text('rawdict',flags=F)['blocks']:
                for l in b.get('lines',[]):
                    for sp in l['spans']:
                        for ch in sp['chars']:
                            if ch['c'].strip(): c[ch['c']]+=1
                            if ch['origin'][1]>p.rect.height+.5 or ch['origin'][1]<-1: out+=1
        r.append(c);ex.append((len(d),out))
    if r and (r[0]!=r[1]): print(i,'diff',{k:r[0][k]-r[1][k] for k in set(r[0])|set(r[1]) if r[0][k]!=r[1][k]},ex);bad+=1
    elif ex[0][1]>ex[1][1]: print(i,'outside',ex)
print('bad',bad)
