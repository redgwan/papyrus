import random,os,sys,json
R=os.environ['R'];rnd=random.Random(int(sys.argv[1]));N=int(sys.argv[2])
IMG='<img width=5 height=5 src="data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==">'
T=['Abc','“Def”','„Ghi“','«Jkl»','« Mno »','‚Pq‘','‹Rs›','1st','42','$5','(tu)','[Vw]','"xy"',"'Za","’tis",'...','…','—','-','¿Que?','¡Ay!','É','E\u0301t','“ ‘Nest’ ”','A.','B, c','C” d','&amp;x','*','/a','#1','%','@me','_u','a’b','\u00a0Nb','“\u00a0Nb','שלום','„שלום”','A)','A]b','A(b','A-','A—b','¶ P','§ 4','+1','=','€9','©','•','½','²','¹a','!','?','A !','A\u202f!','A\u2009”','·a','†a','\u00ada','\u200ba','\u2060a','A\u0301\u0302”']
WS=['','',' ','\n','  \n ','\t','&nbsp;','\u2003','&#8203;']
IN=['b','i','span','a','em','code','sup','q','u','small']
def inl(d):
    r=rnd.random()
    if d<=0 or r<.5: return rnd.choice(WS)+rnd.choice(T)
    if r<.55: return rnd.choice(WS)
    if r<.60: return '<!-- c -->'
    if r<.63: return '<br>'
    if r<.655: return IMG
    if r<.70: return '<span></span>'
    if r<.73: return '<span style="display:none">H</span>'
    if r<.745: return '<span style="visibility:hidden">H</span>'
    if r<.76: return '<span class=ib>IbX</span>'
    if r<.775: return '<span style="float:left">F</span>'
    if r<.79: return '<span style="position:absolute">Q</span>' if False else '<wbr>'
    if r<.83: return '<span class=bf>'+inl(d-1)+'</span>'
    if r<.85: return '<span class=be>'+inl(d-1)+'</span>'
    t=rnd.choice(IN); return f'<{t}>'+''.join(inl(d-1) for _ in range(rnd.randint(0,3)))+f'</{t}>'
def blk(d):
    r=rnd.random(); i=lambda: ''.join(inl(3) for _ in range(rnd.randint(0,4)))
    c=rnd.choice(['t','t','t','','t bf','t be','t pw','t pl','t bm'])
    if d>0 and r<.3: return f'<div class="{c}">{rnd.choice(["",rnd.choice(WS),i()])}'+''.join(blk(d-1) for _ in range(rnd.randint(1,2)))+'</div>'
    if d>0 and r<.38: return f'<ul class="{c}"><li class="{rnd.choice(["t",""])}">{i()}</li></ul>'
    if d>0 and r<.46: return f'<table class="{rnd.choice(["t",""])}"><tr class="{rnd.choice(["t",""])}"><td class="{rnd.choice(["t",""])}">{i()}<td>{i()}</table>'
    if r<.5: return f'<h2 class="{c}">{i()}</h2>'
    if r<.54: return f'<div class="{c}" style="display:flow-root">{i()}</div>'
    if r<.58: return f'<div class="{c}"><div style="float:left" class="{rnd.choice(["t",""])}">{i()}</div>{i()}</div>'
    if r<.62: return f'<pre class="{c}">{i()}</pre>'
    return f'<p class="{c}">{i()}</p>'
CSS='<style>@page{size:600px 800px;margin:20px}*{font-family:"Noto Sans","Noto Sans Hebrew";font-size:14px}a{color:#000;text-decoration:none}h2{font-weight:400}.ib{display:inline-block}.bf::before{content:"“b"}.be::before{content:""}.bm::before{content:counter(x)}.pw{white-space:pre-wrap}.pl{white-space:pre-line}.t::first-letter{color:rgb(255,0,0)}</style>'
FF=''.join(f'@font-face{{font-family:"{n}";src:url(file://{os.environ["W"]}/resources/fonts/{f}-Regular.ttf)}}' for n,f in [('Noto Sans','NotoSans'),('Noto Sans Hebrew','NotoSansHebrew')])
for k in range(N):
    b=blk(2); b=b if rnd.random()<.88 else f'<div dir=rtl>{b}</div>'
    open(f'{R}/z/{k}.html','w').write('<!DOCTYPE html><meta charset=utf-8>'+CSS+b)
    open(f'{R}/z/{k}.c.htm','w').write('<!DOCTYPE html><meta charset=utf-8><style>'+FF+'</style>'+CSS+b)
