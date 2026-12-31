import os
R=os.environ['R']
F='\ufdd0'
c={
'typed':f'<p>ab{F}cd</p>','numeric':'<p>ab&#xFDD0;cd</p>','start':f'<p>{F}abcd</p>','end':f'<p>abcd{F}</p>','only':f'<p>{F}</p><p>x</p>',
'content':'<style>p::before{content:"a\\fdd0 b"}</style><p>x</p>','attr':f'<style>p::before{{content:attr(t)}}</style><p t="a{F}b">x</p>',
'stringset':f'<style>@page{{@top-left{{content:string(t)}}}}h1{{string-set:t content(text)}}</style><h1>Ti{F}tle</h1>',
'arab':f'<p dir=rtl>مح{F}مد و م{F} د</p>','deva':f'<p>क्{F}ष</p>',
'manyspaces':f'<p>{F}{F}{F} a {F} b {F}</p>','letter':f'<style>p::first-letter{{color:red}}</style><p>{F}abc</p><p>a{F}bc</p>',
'fix_link':f'<p><a href="https://x.org/{F}">l{F}k</a></p>','emoji':f'<p>👩{F}🚀 fi{F}fl A{F}V</p>','font2':f'<p>a{F}ছোট {F}ম</p>',
'title':f'<title>T{F}t</title><h1 id=a>Ti{F}tle</h1><a href="#a">x</a>',
}
for k,v in c.items(): open(f'{R}/s/{k}.html','w').write('<!DOCTYPE html><meta charset=utf-8>'+v)
