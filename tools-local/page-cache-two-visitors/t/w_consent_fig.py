from lib import *
from concurrent.futures import ThreadPoolExecutor
ck=sys_ck=__import__('sys').argv[1]
def one(n):
    port=int(open(f'{W}/sites/{n}/port').read());m=V('m',port);b=m.get('/sitemap.xml').body
    P=[]
    for x in re.findall(r'<loc>\s*https?://[^/<]+([^<]*?)\s*</loc>',b):
        x=html.unescape(x) or '/'
        if x not in P: P.append(x)
    v=V('c',port);v.jar['pg_consent']=ck;k=0
    for p in P: k+=v.get(p).cache in('cacheable','hit','stale')
    k2=sum(v.get(p).cache in('hit','stale') for p in P)
    return len(P),k,k2
with ThreadPoolExecutor(6) as e: r=list(e.map(one,sorted(os.listdir(W+'/sites'))))
print(ck,len(r),'sites',*[sum(x[i] for x in r) for i in range(3)])
