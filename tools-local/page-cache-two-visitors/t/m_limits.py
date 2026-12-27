from lib import *
import statistics,threading,random
from concurrent.futures import ThreadPoolExecutor
S='market';P=9102
paths=[urllib.parse.urlsplit(x) for x in re.findall(r'<loc>([^<]*)',V('m',P).get('/sitemap.xml').body)];paths=[u.path+('?'+u.query if u.query else '') for u in paths]
def q(): return int(sql(S,"SHOW GLOBAL STATUS LIKE 'Questions'")[0][1])
def cost(f,n=40):
    a=q();t=[]
    for _ in range(n): s=time.time();f();t.append((time.time()-s)*1000)
    return round(statistics.median(t),1),round((q()-a-2)/n,1)
v0=V('c',P);[V('w',P).get(p) for p in paths]
print('  kept page, first visitor      ms/queries',cost(lambda:V('n',P).get('/contact-us')))
print('  values, a new visitor         ',cost(lambda:V('n',P).values('form:33,cart')))
v0.values('form:33');print('  values, the session is there  ',cost(lambda:v0.values('form:33,cart')))
print('  values, ten forms             ',cost(lambda:v0.values(','.join(f'form:{i}' for i in range(1,11)))))
print('  values refused (origin)       ',cost(lambda:V('n',P).post('/pinegrap/form_values.php',{'forms':'cart'},headers={'Sec-Fetch-Site':'cross-site'})))
X=V('cart',P);f=form(X.get('/product-detail/Woven_Pouch').body,'catalog_detail');X.post('/pinegrap/catalog_detail.php',filled(X,f));print('  the same page drawn (a cart)  ',cost(lambda:X.get('/contact-us')))
print('  product page kept / drawn     ',cost(lambda:V('n',P).get('/product-detail/Woven_Pouch')),cost(lambda:X.get('/product-detail/Woven_Pouch')))
# many first visitors at once on cleared pages, dirty ones among them
for r in range(3):
    clear(S);vs=[V(f'r{r}_{i}',P) for i in range(24)]
    for i,v in enumerate(vs):
        if i%3==0: v.jar=dict(X.jar);v.marks=X.marks
        if i%3==1: v.values('form:33')
    def go(a): v,p=a;return v,p,v.get(p)
    jobs=[(v,p) for p in random.sample(paths,8) for v in vs];random.shuffle(jobs)
    with ThreadPoolExecutor(16) as ex: res=list(ex.map(go,jobs))
    bad=[(v.name,p,z) for v,p,x in res for z in [[y for y in foreign(v,x) if y[1] not in X.marks or v.marks is not X.marks]] if z]
    c,b=scan(S);ok(not bad and not b and all(x.status==200 for _,_,x in res),f'{len(res)} answers at once, {c} copies',(bad[:2],b[:2],{x.status for _,_,x in res}))
# the limit
sql(S,"UPDATE config SET waf_enabled=1,waf_mode='block',waf_trusted_proxies='127.0.0.1';TRUNCATE waf_rate")
T=V('thirty',P);H={'X-Forwarded-For':'51.15.20.30'};st={}
for p in paths[:30]:
    a=T.get(p,headers=H);b=T.values('form:33,cart',headers=H);c=T.post('/pinegrap/page_view.php',{'p':'x','s':'y'},headers=H)
    for n,x in(('page',a),('values',b),('beacon',c)): st[(n,x.status)]=st.get((n,x.status),0)+1
print('  thirty pages, each touched:',st,sql(S,"SELECT * FROM waf_rate")[:6]);ok(st.get(('values',200))==30 and st.get(('page',200))==30,'thirty pages stay under the limits')
H2={'X-Forwarded-For':'51.15.20.31'};U=V('loop',P);codes=[U.post('/pinegrap/form_values.php',{'forms':'cart'},headers=H2) for _ in range(243)]
n=[c.status for c in codes];ok(n[:240]==[200]*240 and n[240:]==[429]*3,'the 241st call is refused',(n.count(200),n[-3:]));print('  429:',codes[-1].h)
r=U.get('/contact-us',headers=H2);ok(r.status==200,'its pages still open');f=form(r.body,'custom_form');d=dict(f['d']);d.update({'34':'ov','36':'ov@m.test','38':'x','39':'ovtext'});r=U.post('/pinegrap/custom_form.php',d,headers=H2);y=U.go(r.loc,headers=H2) if r.loc else r;ok('One more step' in y.body,'its form goes the way without scripts',(r.status,r.loc))
sql(S,"UPDATE config SET waf_trusted_proxies='';TRUNCATE waf_rate")
# is the values' answer ever kept in the copies
ok(not [f for f in copies(S) if b'"forms":{' in open(f,'rb').read()],'no answer of form_values.php on the disk')
end()
