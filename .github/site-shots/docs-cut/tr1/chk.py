import json,sys,re,glob
from lib import *
p=json.load(open('pending.json'));seen={};bad=0
fs=sys.argv[1:] or sorted(glob.glob('tr_*.txt'))
for f in fs:
    for ln in open(f):
        ln=ln.rstrip('\n')
        if not ln.strip(): continue
        n,t=ln.split('|',1);n=int(n)
        h,fmt,src=p[n-1]
        o=unview(t,src,fmt);e=check(o,src,fmt);seen[n]=o
        if e: bad+=1;print(n,' ; '.join(e))
print('rows',len(seen),'flagged',bad)
if seen:
    a,b=min(seen),max(seen);print('missing',[i for i in range(a,b+1) if i not in seen])
