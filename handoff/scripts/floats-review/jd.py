import json,sys
def rd(f):
    L=open(f).read().split('\n');o={}
    for i,l in enumerate(L):
        if l[:4]=='same':o[l[6:]]=None
        if l[:4]=='DIFF':
            a=json.loads(L[i+1].split('ours ')[1]);b=json.loads(L[i+2].split('chr  ')[1]);o[l[6:]]={k:(a.get(k,'-')[2:],b.get(k,'-')[2:]) for k in sorted({*a,*b}) if a.get(k)!=b.get(k) and not(a.get(k) and b.get(k) and all(abs(int(x)-int(y))<=1 for x,y in zip(a[k][2:].split(','),b[k][2:].split(','))))} or None
    return o
o,n=rd(sys.argv[1]),rd(sys.argv[2])
print('cases',len(n),'same old',sum(not v for v in o.values()),'same new',sum(not v for v in n.values()),'worse',[k for k in n if n[k] and not o.get(k)])
for k in n:
    if n[k]: print(k,len(n[k]),str(n[k])[:230],'(old same as new)' if o.get(k)==n[k] else '')
