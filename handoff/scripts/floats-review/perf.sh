. /tmp/claude-0/s/258799677505/scratchpad/floats-review/env.sh; cd $R
for i in 1 2 3 4 5 6 7 8 9 10 11; do for t in "render.php 60" "table.php 1500"; do for v in base new; do D=$W; [ $v = base ] && D=$R/base
echo "$t|$v|$(php -d memory_limit=128M $D/tests/Performance/$t | python3 -c 'import json,sys;d=json.load(sys.stdin);print(d["seconds"],d["megabytes"])')"; done; done; done > perf.txt
python3 - <<'P'
import statistics as s,collections
d=collections.defaultdict(list)
for l in open('perf.txt'):
    t,v,x=l.strip().split('|');d[t,v].append(tuple(map(float,x.split())))
for t in sorted({k[0] for k in d}):
    b=d[t,'base'];n=d[t,'new'];r=[y[0]/x[0] for x,y in zip(b,n)]
    print(t,'base med %.3f min %.3f %.0fMB | new med %.3f min %.3f %.0fMB | median ratio %.3f min ratio %.3f'%(s.median(x[0] for x in b),min(b)[0],b[0][1],s.median(x[0] for x in n),min(n)[0],n[0][1],s.median(r),min(n)[0]/min(b)[0]))
P
