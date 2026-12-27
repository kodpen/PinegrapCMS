from lib import *
from b_member import member
S='store'
P=['/','/shop','/contact-us','/newsletter','/product-detail/Smart_Watch','/product-detail/Sports_Bottle','/product-detail/Hiking_Compass','/shop/Electronics','/shop/Sports_Outdoors','/blog','/shipping-and-returns','/support-center','/product-detail/Store_Gift_Card']
C,_,x=member('cmark%d@member.test'%int(time.time()),'Cfirstmark','Clastmark');ok('Cfirstmark' in x.body or C.jar.get('pg_nc'),'C is signed in',C.jar)
def dirtyvisitor(n):
    A=V(n); m=n+'typed'
    # refused contact form
    f=form(A.get('/contact-us').body,'custom_form.php');d=filled(A,f);d.update({'3':m+'First','4':m+'Last','5':'not-an-email-'+m,'6':m+'ORDER','7':'','8':m+'Message'});A.marks|={m+'First',m+'Last',m+'ORDER',m+'Message','not-an-email-'+m};time.sleep(3.1)
    r=A.post('/pinegrap/custom_form.php',d);x=A.follow(r);ok(m+'Message' in x.body and x.cache.startswith('bypass'),n+': refused form comes back with what was typed',(r.status,r.loc,x.cache,re.sub('<[^>]+>','',x.body)[-500:] if x.status!=200 else ''))
    return A
def everyone(vs,tag):
    n=0
    for p in P:
        for v in vs:
            r=v.get(p);n+=1
            z=foreign(v,r)
            if z or r.status!=200: ok(False,f'{tag} {p} {v.name}',(r.status,r.cache,z))
    c,b=scan(S);ok(not b,f'{tag}: {n} answers, {c} copies, no foreign mark',b[:3])
# 1. A dirty first, B meets the copy after
clear(S);A=dirtyvisitor('AAA');B=V('B');everyone([A,B,C],'A,B,C')
clear(S);everyone([C,A,B],'C,A,B')
clear(S);everyone([B,C,A],'B,C,A')
# cart
f=form(B.get('/product-detail/Smart_Watch').body,'catalog_detail.php');d=filled(B,f);d['quantity']='7';r=B.follow(B.post('/pinegrap/catalog_detail.php',d));ok('Smart Watch' in r.body,'B: 7 in the cart',r.status)
D=V('D');clear(S);everyone([B,D,A,C],'B with a cart first')
import re as _r
base=V('Z');clear(S);z={p:norm(base.get(p).body) for p in P}
# the copy made after each kind of visitor is byte for byte the clean one

def after(v,tag):
    clear(S)
    for p in P: v.get(p)
    n=V('N')
    df=[p for p in P if norm(n.get(p).body)!=z[p]]
    ok(not df,tag+': same bytes as for a first visitor',df);return df
for v in (A,B,C): after(v,'after '+v.name)
# queries first
clear(S);U=V('U')
for p in P:
    for q in ('?utm_source=UTMMARKSRC&utm_medium=UTMMARKMED&utm_campaign=UTMMARKCAMP','?offer=OFFERMARK','?a=AFFMARK','?t=TRACKMARK','?id=IDMARK','?3=PREFILLMARK','?pg_again=1'):
        U.get(p+q)
U.marks|={'UTMMARKSRC','UTMMARKMED','UTMMARKCAMP','OFFERMARK','AFFMARK','TRACKMARK','IDMARK','PREFILLMARK'}
print('U cookies',U.jar.keys(),U.get('/').cache);after(U,'after utm/offer visitor');c,b=scan(S);ok(not b,'no query mark in copies',b[:3])
U2=V('U2');U2.marks|={'REFMARKX','UTMMARKS2'};U2.get('/contact-us?utm_source=UTMMARKS2',headers={'Referer':'http://refmarkx.example/REFMARKX'});after(U2,'after utm only visitor');print('U2',U2.get('/').cache);c,b=scan(S);ok(not b,'no referrer mark',b[:3])
# consent answers, phones, robots, languages
for ck in ('1.a1.m1','1.a1.m0','1.a0.m0','1.a0.m1'):
    v=V('cons'+ck);v.jar['pg_consent']=ck;after(v,'after consent '+ck);print('   ',v.get('/').cache)
v=V('phone',ua=PHONE);after(v,'after a phone');v=V('ja',lang='ja,zh');after(v,'after another browser language')
v=V('bot',ua='Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)');after(v,'after a robot')
v=V('none',cookies=False);after(v,'after a visitor without cookies')
end()
