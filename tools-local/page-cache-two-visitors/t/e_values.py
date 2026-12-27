from lib import *
port=9102;S='market';U='/pinegrap/form_values.php'
def st(r): return r.status,r.body[:120]
H=f'127.0.0.1:{port}'
v=V('v',port);r=v.values('form:33');ok(r.status==200 and len(r.j['token'])==64,'plain call',st(r));print('  headers',[(k,x) for k,x in r.h if k.lower() in('cache-control','pragma','expires','vary','set-cookie','content-type','x-robots-tag','access-control-allow-origin','x-pinegrap-cache')]);print('  ',r.body)
for name,k,h in [('GET',None,{}),('cross-site',1,{'Sec-Fetch-Site':'cross-site','Origin':'http://evil.example'}),('same-site',1,{'Sec-Fetch-Site':'same-site'}),('none',1,{'Sec-Fetch-Site':'none'}),('no headers',1,{'Sec-Fetch-Site':None,'Origin':None}),('null origin',1,{'Sec-Fetch-Site':None,'Origin':'null'}),('origin other port',1,{'Sec-Fetch-Site':None,'Origin':'http://127.0.0.1:9101'}),('origin localhost',1,{'Sec-Fetch-Site':None,'Origin':f'http://localhost:{port}'}),('origin suffix',1,{'Sec-Fetch-Site':None,'Origin':f'http://{H}.evil.example'}),('origin userinfo',1,{'Sec-Fetch-Site':None,'Origin':f'http://{H}@evil.example'}),('bad sfs with good origin',1,{'Sec-Fetch-Site':'cross-site','Origin':'http://'+H})]:
    x=V('q',port);r=x.get(U,headers=h) if k is None else x.post(U,{'forms':'cart'},headers=h);ok(r.status in(403,405) and 'token' not in r.body and 'Set-Cookie' not in dict(r.h),f'{name} refused, no session',(st(r),r.h))
x=V('q',port);r=x.post(U,{'forms':'cart'},headers={'Sec-Fetch-Site':None,'Origin':'http://'+H});ok(r.status==200,'old browser: Origin alone',st(r))
for m in ('PUT','DELETE','HEAD','OPTIONS','PATCH'):
    r=V('q',port).req(m,U,[('forms','cart')]);print('  ',m,st(r))
r=V('q',port).post(U,{'forms':'cart'},headers={'X-HTTP-Method-Override':'GET'});print('   override',r.status)
bad=['','carts','form','form:','form:0','form:-1','form:01','form:99999999999','form:33 ','form:33\n','cart:1','CART','form:33;DROP','<script>','form:33,','a'*100000,','.join(['cart']*100),','.join(f'form:{i}' for i in range(1,12)),',,,']
for b in bad:
    r=V('q',port).post(U,{'forms':b});ok(r.status in(400,403) and '"token"' not in r.body,'refused: '+repr(b[:40]),st(r))
r=V('q',port).post(U,{'forms[]':'cart'});ok(r.status==400,'an array',st(r))
r=V('q',port).post(U,{'forms':','.join(f'form:{i}' for i in range(1,11))});ok(r.status==200,'ten',st(r))
r=V('q',port).post(U,{});ok(r.status==400,'nothing',st(r))
# pages not to be seen: form of a private page, non-existent, page without a form
adm=sql(S,"SELECT page_id,page_name,folder_access_control_type FROM page JOIN folder ON folder_id=page_folder WHERE page_id IN (17,18,22,33,34,56,57,1)")
print(adm)
for i in (17,56,57,1,99999): r=V('q',port).values(f'form:{i}');print('  form:%d'%i,r.status,r.body[:260])
# query string reach
r=V('q',port).post(U+'?token=abc&forms=cart',{});print('  forms in the query',st(r))
r=V('q',port).post(U,{'forms':'cart'},headers={'Content-Type':'application/json'});print('  json',st(r))
# a stranger's token used by another
a,b=V('a',port),V('b',port);ta=a.values('cart').j['token'];tb=b.values('cart').j['token'];ok(ta!=tb,'two visitors, two tokens')
g=a.values('cart').j['token'];ok(g==ta,'the same visitor, the same token')
pd=form(V('p',port).get('/product-detail/Woven_Pouch').body,'catalog_detail');d=dict(pd['d']);d['token']=ta
r=b.post('/pinegrap/catalog_detail.php',d);ok('/cart' not in r.loc and r.status!=302,"A's token from B refused",(r.status,r.loc,re.sub(r'\s+',' ',re.sub('<[^>]+>','',r.body))[-300:]))
print('   B after',re.sub(r'\s+',' ',re.sub(r'<(script|style).*?</\1>|<[^>]+>',' ',r.body,flags=re.S))[-300:])
f=form(V('p',port).get('/contact-us').body,'custom_form',0);d=dict(f['d']);d.update(token=ta)
r=b.post('/pinegrap/custom_form.php',d);ok(r.status==200 or r.status>=400,"A's token on the site form from B",(r.status,r.loc))
# fixation: does the call take a chosen session id?
z=V('z',port);z.jar['PHPSESSID']='attackerchosen1234567890abcdef00';r=z.values('cart');print('  chosen session id ->',z.jar,r.status)
end()
