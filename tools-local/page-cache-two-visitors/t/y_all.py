# every copy of the 57 sites: no filled value field; and two unlike first visitors make the same bytes
from lib import *
from concurrent.futures import ThreadPoolExecutor
import collections;skip=[]
bad=[];n=0;tok=collections.Counter()
for s in sorted(os.listdir(W+'/sites')):
    for f in copies(s):
        b=open(f,errors='replace').read();n+=1
        if re.search(r'name="(token|pg_form_issued|pg_form_drawing|captcha_validation|captcha_correct_answer)" value="[^"]+"|software_token = "[^"]|Set-Cookie:|pgFormDrawing',b): bad.append((s,f[-50:],re.search(r'name="(?:token|pg_form_issued|pg_form_drawing|captcha_validation)" value="[^"]+"|software_token = "[^"]|Set-Cookie:|pgFormDrawing',b).group(0)[:80]))
        for h in re.findall(r'(?<![0-9a-f])[0-9a-f]{64}(?![0-9a-f])',b): tok[h]+=1
print(n,'copies');ok(not bad,'no filled value in any copy',bad[:4])
def two(s):
    port=int(open(f'{W}/sites/{s}/port').read());a=V('one',port);b=V('two',port,ua=PHONE,lang='tr-TR,tr;q=0.9')
    P=[html.unescape(x) or '/' for x in re.findall(r'<loc>\s*https?://[^/<]+([^<]*?)\s*</loc>',a.get('/sitemap.xml').body)]
    P=list(dict.fromkeys(P));P=P[::max(1,len(P)//9)]
    b.jar['pg_consent']='1.a1.m1';out=[]
    clear(s);x={p:norm(a.get(p,headers={'Referer':'https://REFONE.example/?q=REFONE'}).body) for p in P};clear(s)
    b.values('cart');
    b.get(P[0]);clear(s)
    for p in P:
        yr=b.get(p,headers={'Referer':'https://t.example/REFTWO'});y=norm(yr.body)
        if yr.cache=="bypass": skip.append((s,p));continue
        if y!=x[p]:
            i=len(os.path.commonprefix([x[p],y]));out.append((s,p,x[p][max(0,i-70):i+50],y[max(0,i-20):i+50]))
    return len(P),out
with ThreadPoolExecutor(6) as e: r=list(e.map(two,sorted(os.listdir(W+'/sites'))))
d=[o for _,l in r for o in l];print(sum(x for x,_ in r),'pages drawn twice for unlike visitors,',len(d),'differ')
print(len(skip),"always drawn",collections.Counter(p.split("?")[0] for _,p in skip).most_common(6))
for o in d[:30]: print("   ",str(o)[:330])
end()
