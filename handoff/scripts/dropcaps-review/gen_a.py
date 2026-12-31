import os,json
R=os.environ['R']
L='The quick brown fox jumps over the lazy dog and runs on'
C='<style>@page{size:400px 300px;margin:30px}p{margin:0 0 6px}.c::first-letter{float:left;font-size:48px;line-height:40px;margin-right:4px}.r::first-letter{float:right}.b::first-letter{font-size:32px}</style>'
def p(t,k='c',a=''): return f'<p class="{k}"{a}>{t}</p>'
ar=' lang=ar dir=rtl'
c={
'latin':(p('Morning came slowly to town'),'Morning came slowly to town'),
'bn1':(p('ছোট নদীর ধারে'),'ছোট নদীর ধারে'),'bn2':(p('কুকুর ডাকে রাতে'),'কুকুর ডাকে রাতে'),'bn3':(p('স্টিমার এল ঘাটে'),'স্টিমার এল ঘাটে'),'bn4':(p('ক্ষমা চাই আমি'),'ক্ষমা চাই আমি'),
'bn5':(p('কৌশল দেখো'),'কৌশল দেখো'),
'hi':(p('स्त्री और पुरुष'),'स्त्री और पुरुष'),'hi2':(p('किताब पढ़ो'),'किताब पढ़ो'),
'ta':(p('கொடி பறக்கிறது'),'கொடி பறக்கிறது'),
'ar':(p('محمد يقرأ كتابا','c r',ar),'محمد يقرأ كتابا'),'arraised':(p('محمد يقرأ كتابا','b',ar),'محمد يقرأ كتابا'),
'fa':(p('پنجره باز است','c r',ar),'پنجره باز است'),'faq':(p('«سلام» گفت او','c r',ar),'«سلام» گفت او'),'ur':(p('کتاب ہمارا دوست','c r',ar),'کتاب ہمارا دوست'),
'ar1':(p('لا تخف يا صديقي','c r',ar),'لا تخف يا صديقي'),'arw':(p('و قال الرجل','c r',ar),'و قال الرجل'),'arlink':(p('<a href="https://x.org/">محمد</a> يقرأ','c r',ar),'محمد يقرأ'),
'he':(p('שלום עולם טוב','c r',ar),'שלום עולם טוב'),'hepunct':(p('„שלום” עולם','c r',ar),'„שלום” עולם'),
'arlatin':(p('محمد Test يقرأ كتابا','c r',ar),'محمد Test يقرأ كتابا'),'rtllatin':(p('Test محمد','c r',ar),'Test محمد'),'ltrarab':(p('محمد reads books'),'محمد reads books'),
'ltrnum':(p('123 items'),'123 items'),'rtlnum':(p('123 محمد كتاب','c r',ar),'123 محمد كتاب'),
'punct':(p('A, then B'),'A, then B'),'punct2':(p('I’m here'),'I’m here'),'dash':(p('O—what now'),'O—what now'),'hy':(p('X-ray machine'),'X-ray machine'),'paren':(p('A(b) c'),'A(b) c'),
'one':(p('A tree stood here'),'A tree stood here'),'oneonly':(p('A')+'<p style="clear:both">Next</p>','A Next'),'onenb':(p('A&nbsp;tree stood'),'A tree stood'),'oneel':(p('A <b>tree</b> stood'),'A tree stood'),'oneel2':(p('<b>A</b> tree stood'),'A tree stood'),'oneel3':(p('<b>A </b>tree stood'),'A tree stood'),
'onebr':(p('A<br>tree stood'),'A tree stood'),
'quote':(p('“Come in,” she said'),'“Come in,” she said'),'fr':(p('« Oui » dit-il'),'« Oui » dit-il'),
'bold':(p('T<b>he quick</b> fox'),'The quick fox'),'font':(p('T<span style="font-family:monospace">he quick</span> fox'),'The quick fox'),'mixfont':(p('Tছোট fox'),'Tছোট fox'),
'link':(p('<a href="https://x.org/">Linked text</a> more'),'Linked text more'),'link2':(p('L<a href="https://x.org/">inked text</a> more'),'Linked text more'),
'split':('<style>.w{width:90px;overflow-wrap:anywhere}</style>'+p('Incomprehensibility ends','c w'),None),'shy':('<style>.w{width:110px}</style>'+p('In&shy;com&shy;pre&shy;hen&shy;si&shy;bil&shy;ity','c w'),None),
'narrow':('<style>.w{width:45px}</style>'+p('Wide words go','c w'),'Wide words go'),
'lig':(p('Office ffi first'),'Office ffi first'),'lig2':(p('Afficher tout'),'Afficher tout'),
'raised':(p('Very big','b'),'Very big'),'small':('<style>p::first-letter{font-size:6px}</style><p>Very big','Very big'),
'upper':('<style>.c::first-letter{text-transform:uppercase}</style>'+p('small start'),'Small start'),'upall':('<style>.c{text-transform:uppercase}</style>'+p('small start'),'SMALL START'),
'ss':('<style>.c::first-letter{text-transform:uppercase}</style>'+p('ßtraße'),None),
'cj':(p('春眠不觉晓处处'),'春眠不觉晓处处'),'th':(p('เด็กไทย'),'เด็กไทย'),
'comb':(p('E\u0301tude noire'),'Étude noire'),'emoji':(p('❤ love'),'❤ love'),
'hidden':(p('T<span style="visibility:hidden">h</span>e cat'),'Te cat'),'hidrest':(p('T<span style="visibility:hidden">he</span> cat'),'T cat'),
'std':('<style>*{font-family:Helvetica}</style>'+p('Tomorrow AVA'),'Tomorrow AVA'),
'times':('<style>*{font-family:Times}</style>'+p('“Tomorrow” AVA'),'“Tomorrow” AVA'),
}
o={}
for k,(h,t) in c.items(): open(f'{R}/a/{k}.html','w').write('<!DOCTYPE html><meta charset=utf-8>'+C+h); o[k]=t
json.dump(o,open(f'{R}/a/_exp.json','w'))
