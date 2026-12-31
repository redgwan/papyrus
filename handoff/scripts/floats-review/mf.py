import subprocess,os,re
R=os.environ['R'];src=open(R+'/mut.py').read();ns={};exec(src[src.index('M=['):src.index('a,b=')],ns);M=ns['M']
def run(o):
    e=dict(os.environ,L=R+'/fix',OUTF=R+'/'+o)
    out=subprocess.run(['timeout','100','php','ft.php','60000','220'],cwd=R,env=e,capture_output=True,text=True).stdout
    return open(R+'/'+o).read().split(),[l[:130] for l in out.splitlines() if re.search('WORD|EXC|CRASH|OVERLAP|ONFLOAT|ORDER|MANY',l)]
b,bb=run('m0');print('base bad',len(bb),flush=True)
for i in (7,9,20,30,42,43,44,1,14):
    f,o,n=M[i];p=R+'/fix/src/Layout/'+f;s=open(p).read()
    try:
        open(p,'w').write(s.replace(o,n,1));m,mb=run('m1')
    finally: open(p,'w').write(s)
    print(i,o[:50].replace('\n',' '),'| docs differing',sum(x!=y for x,y in zip(b,m))+abs(len(b)-len(m)),'| newly bad',len([x for x in mb if x not in bb]),(mb+[''])[0][:110],flush=True)
