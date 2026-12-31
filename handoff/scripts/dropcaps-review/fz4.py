import random,os,sys
R=os.environ['R'];rnd=random.Random(int(sys.argv[1]));N=int(sys.argv[2])
W='alpha beta gamma delta epsilon zeta eta theta iota kappa lambda mu nu xi omicron'.split()
def tx(): return ' '.join(rnd.choice(W) for _ in range(rnd.choice([1,3,8,20,50])))
def cp(c,x):
    # marks the first letter; replaced later
    if 't' not in c.split(): return x
    if x.startswith('<b>x</b>'): return '<b>[[x]]</b>'+x[8:]
    n=2 if x[0]=='“' else 1
    return '[['+x[:n]+']]'+x[n:]
def P(d):
    r=rnd.random();c=rnd.choice(['t','t','t','','t clr','t av','t own'])
    if r<.55 or d<=0: return f'<p class="{c}">{cp(c,rnd.choice(["","“","<b>x</b>",""])+tx())}</p>'
    if r<.65: return f'<div class=fl style="float:{rnd.choice(["left","right"])};width:{rnd.choice([40,80])}px;height:{rnd.choice([20,60,150])}px">f{rnd.choice(W)}</div>'
    if r<.72: return f'<{rnd.choice(["ul","ol"])}>'+''.join(f'<li class="{c}">{cp(c,tx())}</li>' for _ in range(3))+'</ul>'
    if r<.80: return '<table><thead><tr><th class=t>[[H]]ead cell text</thead>'+''.join(f'<tr><td class="{c}">{cp(c,tx())}<td class=t>{cp("t",tx())}' for _ in range(3))+'</table>'
    if r<.9: return f'<div class="{c.replace("t","",1) if c[:1]=="t" else c}">'+P(d-1)+P(d-1)+'</div>'
    if r<.95: return f'<h2 class="{c}">{cp(c,tx()[:30])}</h2>'
    return f'<div style="display:flow-root" class="z">{P(d-1)}</div>'
for k in range(N):
    fs=rnd.choice([30,48,60,90,150]);lh=rnd.choice(['0.8','1','normal','20px','150px'])
    sty=f'float:{rnd.choice(["left","left","left","right","none"])};font-size:{fs}px;line-height:{lh};margin:{rnd.choice(["0","0 4px 0 0","6px","-4px 5px 0 0","0 0 20px"])};padding:{rnd.choice(["0","3px"])};{rnd.choice(["","border:2px solid"])}'
    css=f'@page{{size:{rnd.choice([200,300])}px {rnd.choice([120,200,300])}px;margin:{rnd.choice([10,20])}px;}}body{{margin:0;font-size:12px;line-height:18px}}p,h2,ul,ol{{margin:0 0 {rnd.choice([0,8])}px;orphans:{rnd.choice([1,2,4])};widows:{rnd.choice([1,2,4])}}}h2{{break-after:avoid}}.clr{{clear:both}}.av{{break-inside:avoid}}.own{{margin-left:20px}}td,th{{vertical-align:{rnd.choice(["top","middle","baseline"])};break-inside:{rnd.choice(["auto","avoid"])};padding:2px}}'
    h=''.join(P(2) for _ in range(rnd.randint(2,8)))
    BIG=os.environ.get('BIG')
    if BIG: css=css.replace('px;margin','px;margin').replace(css[:css.index('}')+1],'@page{size:300px 6000px;margin:20px}')
    for s in 'ab':
        x=h.replace('[[','').replace(']]','') if s=='a' else h.replace('[[','<span class=q>').replace(']]','</span>')
        open(f'{R}/l/{k}{s}.html','w').write(f'<!DOCTYPE html><meta charset=utf-8><style>{css}{".t::first-letter" if s=="a" else ".q"}{{{sty}}}</style>{x}')
