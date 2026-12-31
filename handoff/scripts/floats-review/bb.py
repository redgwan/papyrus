import sys,subprocess,io,json
from PIL import Image
im=Image.open(io.BytesIO(subprocess.run(['pdftoppm','-r','96','-png','-singlefile','-aa','no','-aaVector','no',sys.argv[1]],capture_output=True).stdout)).convert('RGB');o={}
import numpy as np
a=np.array(im)
for n,c in (('imR',(255,0,0)),('imB',(0,0,255)),('imG',(0,200,0))):
    m=(a==np.array(c)).all(2);
    if m.any(): y,x=np.where(m);o[n]='1:%d,%d'%(x.min()-300,y.min())
print(json.dumps(o))
