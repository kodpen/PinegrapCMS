from lib import *
from b_member import member
S='store'
P=['/','/shop','/shop/Electronics','/product-detail/Smart_Watch','/product-detail/Desk_Lamp','/contact-us','/product-detail/Hiking_Compass']
def look(vs,tag):
    n=0
    for p in P:
        for v in vs:
            r=v.get(p);n+=1;z=foreign(v,r)
            if z or r.status!=200: ok(False,f'{tag} {p} {v.name}',(r.status,r.cache,z))
    c,b=scan(S);ok(not b,f'{tag}: {n} answers, {c} copies',b[:3])
Z=V('Z');clear(S);z={p:norm(Z.get(p).body) for p in P}
def after(v,tag):
    clear(S);[v.get(p) for p in P];N=V('N');df=[p for p in P if norm(N.get(p).body)!=z[p]];ok(not df,tag+': the next first visitor gets the clean page',df)
# currency chosen from a kept page
U=V('usd');r=U.get('/product-detail/Smart_Watch');f=form(r.body,'update_currency');d=filled(U,f);d['currency_id']='2'
x=U.post('/pinegrap/update_currency.php',d);y=U.follow(x);pr=re.findall(r'(?:US)?\$ ?[\d.,]+',y.body);ok('272.63' in y.body or pr,'currency changed',(x.status,x.loc,y.cache,pr[:3]));U.marks|={'272.63'}
after(U,'after a dollar visitor');look([U,V('B')],'dollar first');clear(S);look([V('B'),U],'pound first')
ok('272.63' in U.get('/product-detail/Smart_Watch').body,'dollar visitor still sees dollars')
# without a script
W1=V('noscript');f=form(W1.get('/product-detail/Smart_Watch').body,'update_currency');d=dict(f['d']);d['currency_id']='2'
x=W1.post('/pinegrap/update_currency.php',d);y=W1.follow(x);print('  no-script currency:',x.status,x.loc,y.cache,re.findall(r'One more step[^<]*',y.body));ok('One more step' in y.body,'no script: told to choose again');f=form(y.body,'update_currency');d=dict(f['d']);d['currency_id']='2';y=W1.follow(W1.post('/pinegrap/update_currency.php',d));ok('272.63' in y.body,'no script: second press works')
# offer code
O=V('offer');O.get('/?o=SAVE20');after(O,'after an offer code');look([O,V('B')],'offer first')
# ERP price of member
mail='erpc%d@member.test'%int(time.time());C,_,_=member(mail,'Erpfirstmark','Erplastmark')
cid=sql(S,f"SELECT user_contact,user_id FROM user WHERE user_email='{mail}'")[0];sql(S,f"DELETE FROM erp_accounts;DELETE FROM erp_account_prices;INSERT INTO erp_accounts (id,kind,title,contact_id,status,discount_rate) VALUES (1,'customer','ERPTITLEMARK',{cid[0]},'active',0);INSERT INTO erp_account_prices (account_id,product_id,price) VALUES (1,2,12345)")
r=C.get('/product-detail/Smart_Watch');ok('123.45' in r.body,'C sees the agreed price',(re.findall(r'£[\d.,]+',r.body)[:5],r.cache));C.marks|={'123.45','ERPTITLEMARK'}
after(C,'after a member with own prices');clear(S);look([C,V('B')],'member first');clear(S);look([V('B'),C],'member second');ok('123.45' in C.get('/product-detail/Smart_Watch').body,'C still sees own price')
# C logs out in the browser: what comes next
C2=C.go('/logout');r=C.get('/product-detail/Smart_Watch');print('  after logout:',C2.status,r.cache,'123.45' in r.body,list(C.jar))
# wishlist
H=V('heart');r=H.get('/product-detail/Desk_Lamp');print('  wishlist markup',re.findall(r'<[^>]*wish[^>]*>',r.body)[:3])
r=H.post('/pinegrap/wishlist.php',{'action':'toggle','product_id':'6','token':H.values('cart').j['token']});print('  wish',r.status,r.body[:200],list(H.jar));H.marks|=set(H.jar.values())
after(H,'after a visitor with a wish list');r=H.get('/favourites');print('  fav',r.cache,'Desk Lamp' in r.body)
# staff
ST=V('staff');r=ST.get('/pinegrap/');fs=[(f['a'].get('action'),f['f']) for f in forms(r.body)];print('  staff sign-in',r.status,r.loc,[(a,[x[0] for x in b]) for a,b in fs][:3])
end()
