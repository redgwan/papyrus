import os
R=os.environ['R']
FF=''.join(f'@font-face{{font-family:"{n}";src:url(file://{os.environ["W"]}/resources/fonts/{f}-Regular.ttf)}}' for n,f in [('Noto Sans','NotoSans')])
B='@page{size:600px 400px;margin:20px}*{font-family:"Noto Sans"}html{font-size:16px}'
c={
'spec1':('#a::first-letter{color:#f00}p::first-letter{color:#00f;font-size:30px}p.x::first-letter{color:#0f0}','<p id=a class=x>Abc def</p>'),
'order':('p::first-letter{color:#f00}p::first-letter{color:#00f}','<p>Abc def</p>'),
'important':('p::first-letter{color:#f00!important}#a::first-letter{color:#00f}','<p id=a>Abc</p>'),
'em':('p{font-size:20px}p::first-letter{font-size:2em;}','<p>Abc</p>'),
'rem':('p{font-size:20px}p::first-letter{font-size:2rem}','<p>Abc</p>'),
'pct':('p{font-size:20px}p::first-letter{font-size:150%}','<p>Abc</p>'),
'emspan':('p{font-size:20px}b{font-size:10px;font-weight:400}p::first-letter{font-size:2em;}','<p><b>Abc</b> def</p>'),
'inh':('p{color:#00f}p::first-letter{font-size:30px;color:inherit}b{color:#0f0;font-weight:400}','<p><b>Abc</b> def</p>'),
'initial':('p{color:#00f}p::first-letter{font-size:30px;color:initial}','<p>Abc def</p>'),
'unset':('p{color:#00f}p::first-letter{color:#f00;color:unset;font-size:20px}','<p>Abc def</p>'),
'star':('*::first-letter{color:#f00}','<div>Abc <p>Def <b>ghi</b></p><ul><li>Jkl</ul><table><tr><td>Mno</table></div>'),
'bare':('::first-letter{color:#f00}','<div>Abc <p>Def <b>ghi</b></p><ul><li>Jkl</ul><table><tr><td>Mno</table></div>'),
'single':('p:first-letter{color:#f00}','<p>Abc</p>'),'upper':('p::FIRST-LETTER{color:#f00}','<p>Abc</p>'),
'nest':('div::first-letter{color:#f00;font-size:30px}p::first-letter{color:#00f}','<div><p>Abc</p></div>'),
'nest2':('div::first-letter{color:#f00;font-size:2em}p{font-size:20px}','<div><p>Abc</p></div>'),
'var':('p{--c:#f00}p::first-letter{--d:24px;color:var(--c);font-size:var(--d)}','<p>Abc</p>'),
'varcase':('p::first-letter{color:var(--no,#f00)}','<p>Abc</p>'),
'firstchild':('p:first-of-type::first-letter{color:#f00}h2+p::first-letter{font-size:30px}','<h2>T</h2><p>Abc</p><p>Def</p>'),
'is':(':is(p,li)::first-letter{color:#f00}','<p>Abc</p>'),'nestcss':('p{&::first-letter{color:#f00}}','<p>Abc</p>'),
'media':('@media print{p::first-letter{color:#f00}}@media screen{p::first-letter{color:#00f}}','<p>Abc</p>'),
'layer':('@layer a{p::first-letter{color:#f00}}p::first-letter{color:#00f}','<p>Abc</p>'),
'visinherit':('p{color:#00f}a{color:#0f0}p::first-letter{font-size:30px}','<p><a href="#">Abc</a> d</p>'),
'beforestyle':('p::before{content:"X";color:#0f0}p::first-letter{color:#f00}','<p>Abc</p>'),
'beforefs':('p::before{content:"“";font-size:10px;color:#0f0}p::first-letter{font-size:200%}','<p>Abc</p>'),
'inline':('span::first-letter{color:#f00}','<p>x <span>Abc</span></p>'),'ib':('span{display:inline-block}span::first-letter{color:#f00}','<p>x <span>Abc</span></p>'),
'flex':('.f{display:flex}.f::first-letter{color:#f00}.f div::first-letter{color:#00f}','<div class=f><div>Abc</div><div>Def</div></div>'),
'spanfloat':('span{float:left}span::first-letter{color:#f00}','<p><span>Abc</span>def</p>'),
'dt':('dt::first-letter,dd::first-letter,th::first-letter,caption::first-letter,figcaption::first-letter,blockquote::first-letter{color:#f00}','<dl><dt>Abc<dd>Def</dl><table><caption>Cap</caption><tr><th>Head</table><figure><figcaption>Fig</figcaption></figure><blockquote><p>Quo</p></blockquote>'),
'summary':('details::first-letter,summary::first-letter{color:#f00}','<details open><summary>Sum</summary>text</details>'),
'body':('body::first-letter{color:#f00}','Abc def'),'html':('html::first-letter{color:#f00}','Abc def'),
'fontsh':('p::first-letter{font:italic 30px/1 "Noto Sans";color:#f00}','<p>Abc</p>'),
'tt':('p{text-transform:uppercase}p::first-letter{text-transform:none;color:#f00}','<p>abc</p>'),
'cap':('p{text-transform:capitalize}p::first-letter{color:#f00}','<p>abc def</p>'),
'cap2':('p::first-letter{color:#f00}p{text-transform:capitalize}','<p>’abc def</p>'),
'capfl':('p::first-letter{text-transform:lowercase;color:#f00}p{text-transform:capitalize}','<p>abc def</p>'),
'sizezero':('p::first-letter{font-size:0;color:#f00}','<p>Abc</p>'),
}
for k,(s,h) in c.items():
    open(f'{R}/q/{k}.html','w').write(f'<!DOCTYPE html><meta charset=utf-8><style>{B}{s}</style>{h}')
    open(f'{R}/q/{k}.c.htm','w').write(f'<!DOCTYPE html><meta charset=utf-8><style>{FF}{B}{s}</style>{h}')
