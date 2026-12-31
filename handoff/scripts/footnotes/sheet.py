import sys,glob
from PIL import Image
fs=sorted(glob.glob(sys.argv[1]+'-*.png'))[:15]; ims=[Image.open(f).convert('RGB') for f in fs]
w,h=ims[0].size; n=min(5,len(ims)); r=(len(ims)+n-1)//n
o=Image.new('RGB',(n*(w+4),r*(h+4)),'red')
for i,m in enumerate(ims): o.paste(m,((i%n)*(w+4),(i//n)*(h+4)))
o.save(sys.argv[1]+'_sheet.png')
