import json,re
a=json.load(open('old.json'));b=json.load(open('new.json'))
d=[k for k in a if a[k]!=b[k]]
print(len(a),len(d))
pos=re.compile(r'position\s*:\s*(relative|absolute|fixed|sticky)|inline-block|inline-table|z-index|\binset\b')
other=[k for k in d if not pos.search(open(k,errors='ignore').read())]
print('without the features:',len(other),other[:20])
