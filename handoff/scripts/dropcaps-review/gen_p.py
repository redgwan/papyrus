import os
R=os.environ['R']
C='<style>.c::first-letter{float:left;font-size:40px;line-height:40px;color:#f00}'
c={'abs':'</style><p class=c><span style="position:absolute;right:0">Q</span>Morning came</p>','fixed':'</style><p class=c><span style="position:fixed;right:0">Q</span>Morning came</p>','absdiv':'</style><div class=c><div style="position:absolute;right:0">Qx</div><p>Morning came</p></div>',
'abscap':'</style><p style="position:absolute;top:50px" class=c>Morning came</p>','relcap':'</style><p style="position:relative;left:20px" class=c>Morning came</p>','relspan':'</style><p class=c><span style="position:relative;top:5px">Morning</span> came</p>',
'ib':'</style><p>x <span class=c style="display:inline-block;width:100px">Morning came soon</span></p>','ibfirst':'</style><p class=c><span style="display:inline-block">Ib</span> Morning</p>','fl':'.c::first-letter{position:relative;top:3px}</style><p class=c>Morning came</p>','flabs':'.c::first-letter{position:absolute;top:3px}</style><p class=c>Morning came</p>',
'ibin':'</style><div class=c><p style="display:inline-block">Morning came</p></div>'}
for k,h in c.items():open(f'{R}/p/{k}.html','w').write('<!DOCTYPE html><meta charset=utf-8>'+C+h);open(f'{R}/p/{k}.c.htm','w').write('<!DOCTYPE html><meta charset=utf-8>'+C+h)
