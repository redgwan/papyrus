import os,sys
F="<p style='margin:0'>%s</p>"
base="<style>@page{size:300px 200px;margin:20px} @page a{size:400px 200px} @page b{size:200px 300px} body{margin:0;font:16px/20px monospace} p{margin:0}</style>"
q={
'01right':"<p>one</p><p style='break-before:right'>two</p><p style='break-before:right'>three</p>",
'02blank':"<style>@page :blank{size:500px 200px;@top-left{content:'BLK'}}@page :left{@top-right{content:'L'}}@page :right{@top-right{content:'R'}}</style><p>one</p><p style='break-before:right'>two</p>",
'03firstleft':"<style>@page :left{@top-right{content:'L'}}@page :right{@top-right{content:'R'}}@page :first{@top-left{content:'F'}}</style><p style='break-before:left'>one</p><p style='break-before:page'>two</p>",
'04name':"<p>one</p><p style='page:a'>two</p><p style='page:a'>three</p><p>four</p>",
'05nest':"<div style='page:a'><p>one</p><div style='page:b'><p>two</p></div><p>three</p><p style='page:auto'>four</p></div><p>five</p>",
'06rows':"<table><tr><td>one<tr style='page:a'><td>two<tr><td>three</table><table><tbody><tr><td>x<tbody style='page:b'><tr><td>y</table>",
'07cell':"<p>zero</p><table><tr><td><p>one</p><p style='page:a'>two</p><p>three</p><td>k</table><p>four</p>",
'08float':"<p>zero</p><div style='float:left'><p>one</p><p style='page:a'>two</p></div><p>four</p>",
'09anchor':"<p>zero</p><section style='break-before:page'><a id=x></a><div style='page:a'>one</div></section>",
'10empty':"<p>zero</p><div style='page:a'></div><p>one</p>",
'11vw':"<style>@page c{size:600px 200px;margin:0}</style><div style='page:c'>cover</div><div style='width:50vw;background:#ccc'>half</div>",
'12vwfirst':"<style>@page :first{size:600px 200px;margin:0}</style><div style='width:50vw;background:#ccc'>half</div>",
'13caption':"<p>one</p><table style='page:a'><caption>cap</caption><tr><td>two</table><p>x</p>",
'14inline':"<p>one</p><p>aa <span style='page:a'>two</span></p><p>x</p>",
'15bodypage':"<style>body{page:a}</style><p>one</p>",
'16split':"<style>body{font:16px/20px monospace}@page :left{margin:20px 20px 20px 120px}</style><p>"+' '.join('w%d'%i for i in range(200))+"</p>",
'17table':"<style>@page :left{margin:20px 20px 20px 120px}td{border:1px solid}</style><table>"+''.join("<tr><td>r%d<td>some text here %d"%(i,i) for i in range(20))+"</table>",
'18rtl':"<html dir=rtl><style>@page :left{@top-right{content:'L'}}@page :right{@top-right{content:'R'}}</style><p>one</p><p style='break-before:page'>two</p>",
'19flex':"<p>zero</p><div style='display:flex;flex-direction:column'><p>one</p><p style='page:a'>two</p></div>",
'20abs':"<p>zero</p><div style='position:absolute;page:a'>abs</div><p>one</p>",
'21orient':"<style>@page a{page-orientation:rotate-left}</style><p>one</p><p style='page:a'>two</p>",
'22sidebreak':"<style>@page :blank{@top-left{content:'BLK'}}@page a:blank{@top-left{content:'ABLK'}}@page :left{@bottom-left{content:'L'}}@page :right{@bottom-left{content:'R'}}</style><div style='page:a'>one</div><div style='page:b;break-before:right'>two</div>",
'23spec':"<style>@page a:left{@top-left{content:'aleft'}}@page a{@top-left{content:'a'}}@page :first{@top-left{content:'first'}}@page a, b{@top-right{content:'ab'}}@page a:first{@bottom-left{content:'af'}}</style><div style='page:a'>one</div><div style='page:b'>two</div><div style='page:a'>three</div>",
'24after':"<p style='break-after:left'>one</p><p style='break-before:right'>two</p>",
'25margins':"<style>@page a{margin:500px}</style><p>one</p><p style='page:a'>two</p>",
'26tiny':"<style>@page a{size:1px 1px;margin:0}</style><p>one</p><p style='page:a'>two</p>",
'27case':"<style>@page A{size:600px 200px}</style><p>one</p><p style='page:A'>two</p>",
'28avoid':"<h1 style='break-after:avoid'>h</h1><p style='page:a'>two</p>",
'29inh':"<style>@page a{margin:20px 20px 20px 200px}</style><p>one</p><div style='page:a;width:50%;background:#ccc'>two</div>",
}
for k,v in q.items():
    open('q/%s.html'%k,'w').write('<!DOCTYPE html>'+(v[:14] if v.startswith('<html') else '')+base+(v[14:] if v.startswith('<html') else v))
