import json,re,sys,glob
p=json.load(open('pending.json'));m=json.load(open('machine.json'));d=json.load(open('revshort.json'))
T={}
for f in glob.glob('tr_*.txt'):
    for ln in open(f):
        if '|' in ln: n,t=ln.rstrip('\n').split('|',1);T[int(n)]=t
q=re.compile(sys.argv[1]);mx=int(sys.argv[2]) if len(sys.argv)>2 else 160
def s(x): return re.sub(r'<[^>]+>','',x)
for n,t in sorted(T.items()):
    if q.search(p[n-1][2]) and len(p[n-1][2])<mx*3: print('P%d'%n,s(p[n-1][2])[:mx],'=>',t[:mx])
for i,r in enumerate(m,1):
    if q.search(r[2]) and len(r[2])<mx*2: print('M%d'%i,s(r[2])[:mx],'=>',s(r[3])[:mx])
for a,b in d:
    if q.search(a) and len(a)<mx: print('R',s(a),'=>',s(b))
