import json,sys,glob
from lib import *
m=json.load(open('machine.json'));fx={}
lo,hi=int(sys.argv[1]),int(sys.argv[2])
for f in sorted(glob.glob('mx_*.txt')):
    for ln in open(f):
        if '|' in ln: n,t=ln.rstrip('\n').split('|',1);fx[int(n)]=t
k=0
for i in range(lo,hi+1):
    h,f,s,t=m[i-1]
    o=unview(fx[i],s,f) if i in fx else t
    e=check(o,s,f)
    if s==o and re.search('[a-z]{4}',s): e.append('SAME')
    if re.search(r'Workspace|Artifact Canvas|widget|[Jj]eton|token\b|Dashboard|yapay zeka\b|Pinegrap Docs',re.sub(r'<code>.*?</code>|<[^>]*>','',o)) : e.append('TERM')
    if e: k+=1;print(i,'FIX' if i in fx else 'mac',' ; '.join(e))
print('range',lo,hi,'fixed',sum(lo<=x<=hi for x in fx),'flagged',k)
