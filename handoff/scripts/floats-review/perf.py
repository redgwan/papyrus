import subprocess,os,resource,statistics as s,sys,json
R=os.environ['R'];W=os.environ['W'];d={}
def run(D,a):
    b=resource.getrusage(resource.RUSAGE_CHILDREN);o=subprocess.run(['php','-d','memory_limit=128M',D+'/tests/Performance/'+a[0],a[1]],capture_output=True,text=True).stdout
    e=resource.getrusage(resource.RUSAGE_CHILDREN);return e.ru_utime-b.ru_utime,json.loads(o)['megabytes']
for i in range(int(sys.argv[1])):
    for a in (('render.php','60'),('table.php','1500')):
        for v,D in (('base',R+'/base'),('new',W)) if i%2 else (('new',W),('base',R+'/base')): d.setdefault((a[0],v),[]).append(run(D,a))
for t in('render.php','table.php'):
    b=[x[0] for x in d[t,'base']];n=[x[0] for x in d[t,'new']]
    print(t,'cpu base med %.3f min %.3f new med %.3f min %.3f; median of paired ratio %.3f, ratio of medians %.3f, of mins %.3f; MB'%(s.median(b),min(b),s.median(n),min(n),s.median(y/x for x,y in zip(b,n)),s.median(n)/s.median(b),min(n)/min(b)),d[t,'base'][0][1],d[t,'new'][0][1])
