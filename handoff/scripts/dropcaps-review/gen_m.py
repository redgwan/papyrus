import os
R=os.environ['R']
F='.c::first-letter{float:left;font-size:30px;line-height:30px}'
L=' '.join(['lorem']*150)
c={
'running':f'@page{{size:400px 300px;margin:60px;@top-left{{content:element(h)}}@bottom-left{{content:element(f)}}}}.r{{position:running(h)}}.g{{position:running(f)}}|<div class="r c">Header text</div><div class=g><p class=c>Footer words</p></div><p>{L}</p>',
'running2':f'@page{{size:400px 300px;margin:60px;@top-left{{content:element(h)}}@top-right{{content:element(h)}}}}.r{{position:running(h)}}|<div class="r c">Header text</div><p>{L}</p>',
'runcount':f'@page{{size:400px 300px;margin:60px;@top-left{{content:element(h)}}}}.r{{position:running(h)}}.n::after{{content:counter(page)}}.m::before{{content:counter(page)}}|<div class="r"><p class="c n">Page </p></div><p>{L}</p>',
'runcountfirst':f'@page{{size:400px 300px;margin:60px;@top-left{{content:element(h)}}}}.r{{position:running(h)}}.m::before{{content:counter(page)}}|<div class="r"><p class="c m"> of many</p></div><p>{L}</p>',
'marginfl':'@page{size:400px 300px;margin:60px;@top-left{content:"Hello";}}|<p class=c>Abc</p>',
'thead':f'@page{{size:400px 200px;margin:20px}}|<table><thead><tr><th class=c>Header cell</thead>'+'<tr><td>row row'*20+'</table>',
'tfoot':f'@page{{size:400px 200px;margin:20px}}|<table><tfoot><tr><td class=c>Footer cell</tfoot>'+'<tr><td>row row'*20+'</table>',
'counterafter':'.c::before{content:counter(k) ". ";counter-increment:k}|<p class=c>First words</p><p class=c>Second words</p>',
'target':'a::after{content:target-text(attr(href url))" "target-text(attr(href url),first-letter)" "target-counter(attr(href url),page)}h2{string-set:s content(first-letter)}@page{@top-left{content:string(s)}}|<p><a href="#x">See </a></p><p><a class=c style="display:block" href="#x"></a></p><h2 class=c id=x>ছোট নদী</h2>',
'targetfirst':'.t::before{content:target-text(attr(href url))}|<p class=c><a class=t href="#x">!</a></p><h2 id=x>Title</h2>',
'pagefirst':'.t::before{content:target-counter(attr(href url),page)}|<p class=c><a class=t href="#x"> pages</a></p><h2 id=x>Title</h2>',
'leader':'.t::after{content:leader(".") target-counter(attr(href url),page)}|<p class=c><a class=t href="#x">Title</a></p><h2 id=x>Title</h2>',
'justify':f'p{{text-align:justify;width:200px}}|<p class=c>Morning {L[:200]}</p>','center':f'p{{text-align:center}}|<p class=c>Morning {L[:300]}</p>','right':f'p{{text-align:right}}|<p class=c>Morning {L[:300]}</p>','indent':f'p{{text-indent:30px}}|<p class=c>Morning {L[:300]}</p>',
'deco':'p{text-decoration:underline}|<p class=c>Morning came</p>','wsw':'td{white-space:nowrap}|<table><tr><td class=c>Morning came<td>next</table>',
'hyph':'p{width:60px;hyphens:auto}|<p class=c lang=en>Extraordinary representation</p>',
}
for k,v in c.items():
    s,h=v.split('|',1)
    open(f'{R}/m/{k}.html','w').write(f'<!DOCTYPE html><meta charset=utf-8><style>{s}{F}</style>{h}')
    open(f'{R}/m/{k}0.html','w').write(f'<!DOCTYPE html><meta charset=utf-8><style>{s}</style>{h}')
