import json,os,subprocess,glob,re,sys
sys.path.insert(0,os.environ['R']+'/v/lib/python3.11/site-packages')
R=os.environ['R'];e=json.load(open(R+'/a3/_exp.json'))
def n(s): return re.sub(r'\s+',' ',re.sub('[\u200d-\u200f\u202a-\u202e]','',s)).strip()
fs=[f'{R}/a3/{k}.pdf' for k in e]
def spl(cmd):
    return subprocess.run(cmd,capture_output=True,text=True).stdout.split('@@@@')
js=subprocess.run(['node',R+'/js/txt2.mjs',*fs],capture_output=True,text=True).stdout.split('@@@@')
mu=subprocess.run([R+'/v/bin/python',R+'/mu2.py',*fs],capture_output=True,text=True).stdout.split('@@@@')
for i,(k,t) in enumerate(e.items()):
    r={m or 'plain':n(subprocess.run(['pdftotext',*([m] if m else []),fs[i],'-'],capture_output=True,text=True).stdout) for m in ['','-layout','-raw']}
    r['mupdf']=n(mu[i]);r['pdfjs']=n(js[i])
    bad={a:b for a,b in r.items() if b!=t}
    if bad: print(k,'want',t,'\n    ','\n     '.join(f'{a}: {b}' for a,b in bad.items()))
