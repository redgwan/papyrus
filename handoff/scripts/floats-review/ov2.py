import sys,re,json
for f in sys.argv[1:]:
    # overlap of words cannot be seen from places alone: count x-difference
    n=0;L=open(f).read().split('\n')
    for i,l in enumerate(L):
        if l.startswith('DIFF'):
            a=json.loads(L[i+1].split('ours ')[1]);b=json.loads(L[i+2].split('chr  ')[1]);k=[z for z in a if a[z].split(':')[1].split(',')[0]!=b.get(z,'0:0,0').split(':')[1].split(',')[0]]
            m=max([abs(int(a[z].split(':')[1].split(',')[0])-int(b[z].split(':')[1].split(',')[0])) for z in k if z in b] or [0]);print(l,'x differs',len(k),'of',len(a),'max',m)
