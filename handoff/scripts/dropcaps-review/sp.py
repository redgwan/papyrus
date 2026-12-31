import pymupdf,sys,os,glob
D=sys.argv[1]
def sp(f):
    o=[]
    for p in pymupdf.open(f):
        for b in p.get_text('rawdict',flags=pymupdf.TEXT_IGNORE_ACTUALTEXT)['blocks']:
            for l in b.get('lines',[]):
                for s in l['spans']:
                    t=''.join(c['c'] for c in s['chars']).strip()
                    k=(round(s['size'],1),'%06x'%s['color'])
                    if not t: continue
                    if o and o[-1][1]==k: o[-1]=(o[-1][0]+t,k)
                    else: o.append((t,k))
    return o
for f in sorted(glob.glob(D+'/*.html')):
    b=f[:-5]
    x=sp(b+'.pdf');y=sp(b+'.chr.pdf')
    if x!=y: print(os.path.basename(b),'\n   PAP',x,'\n   CHR',y)
