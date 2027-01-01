import json,re,glob,csv,io,sys
from lib import *
p=json.load(open('pending.json'))
def loc(o): return re.sub(r'href="(?:https://www\.pinegrap\.com)?/(pages|files)(?=["#?])',r'href="/tr/\1',o)
out={}
for f in sorted(glob.glob('tr_*.txt')):
    for ln in open(f):
        ln=ln.rstrip('\n')
        if not ln.strip(): continue
        n,t=ln.split('|',1);h,fmt,src=p[int(n)-1]
        o=unview(t,src,fmt)
        assert '<BAD>' not in o,n
        if fmt!='text': o=loc(o)
        out[h]=o
rows=list(out.items());print(len(rows),sum('/tr/pages' in t or '/tr/files' in t for h,t in rows))
import os
for i in range(0,len(rows),400):
    b=io.StringIO();w=csv.writer(b,delimiter=';',lineterminator='\n');w.writerow(['hash','translation']);w.writerows(rows[i:i+400])
    open('imp_%d.csv'%(i//400),'w').write(b.getvalue())
