import pymupdf,sys,os,glob,re
R=os.environ['R']
def red(f):
    o='';al=''
    for p in pymupdf.open(f):
        for b in p.get_text('rawdict',flags=pymupdf.TEXT_IGNORE_ACTUALTEXT)['blocks']:
            for l in b.get('lines',[]):
                for s in l['spans']:
                    t=''.join(c['c'] for c in s['chars']); al+=t
                    if s['color']==0xff0000: o+=t+'|'
    n=lambda s:sorted(re.sub(r'[\s\u200b\u00ad\u2060\u200e\u200f|\u00a0]','',s))
    return ''.join(n(o)),o
d={}
bad=0;tot=0
for f in sorted(glob.glob(R+'/z/*.html'),key=lambda x:int(os.path.basename(x)[:-5])):
    k=os.path.basename(f)[:-5]
    try:a=red(f'{R}/z/{k}.pdf');b=red(f'{R}/z/{k}.chr.pdf')
    except Exception as e: print(k,e);continue
    tot+=1
    if a[0]!=b[0]: bad+=1;print(k,'PAP',ascii(a[1]) if 0 else a[1],' CHR',b[1],'  ',open(f).read().split('</style>')[1][:330].replace('\n','\\n'))
print(bad,'of',tot)
