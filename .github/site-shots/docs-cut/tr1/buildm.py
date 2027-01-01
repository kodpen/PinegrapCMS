import json,re,glob,csv,io
from lib import *
p=json.load(open('machine.json'))
def loc(o): return re.sub(r'href="(?:https://www\.pinegrap\.com)?/(pages|files)(?=["#?])',r'href="/tr/\1',o)
out={};same=0
for f in sorted(glob.glob('mx_*.txt')):
    for ln in open(f):
        ln=ln.rstrip('\n')
        if not ln.strip(): continue
        n,t=ln.split('|',1);h,fmt,src,old=p[int(n)-1]
        o=unview(t,src,fmt)
        if '<BAD>' in o: print('BAD',n); continue
        if fmt!='text': o=loc(o)
        if o==old: same+=1
        assert h not in out,n
        out[h]=o
# untouched rows that still need the address change
n=0
for h,fmt,src,old in p:
    if h not in out and fmt!='text' and loc(old)!=old: out[h]=loc(old);n+=1
rows=list(out.items());print(len(rows),'same',same,'hrefonly',n)
for i in range(0,len(rows),400):
    b=io.StringIO();w=csv.writer(b,delimiter=';',lineterminator='\n');w.writerow(['hash','translation']);w.writerows(rows[i:i+400])
    open('mimp_%d.csv'%(i//400),'w').write(b.getvalue())
