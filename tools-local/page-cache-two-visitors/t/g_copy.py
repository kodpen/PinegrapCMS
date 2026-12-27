from lib import *
S='store';P=['/','/shop','/contact-us','/product-detail/Smart_Watch','/product-detail/Desk_Lamp']
Z=V('Z');clear(S);z={p:norm(Z.get(p).body) for p in P}
def clean(tag,pp=P):
    N=V('N');df=[(p,r.status,r.cache) for p in pp for r in [N.get(p)] if norm(r.body)!=z[p]];ok(not df,tag+': the next first visitor gets the clean page',df)
# staff with the edit bar
A=V('staff');r=A.go('/login');f=form(r.body,'');fs=[x for x in forms(r.body) if any(k[0]=='password' for k in x['f'])][0]
d=dict(fs['d']);un=[k for k,v,t in fs['f'] if t in('text','email') and k not in('query',)];d[un[0]]='admin';d['password']='Sandbox-Only-2026';r=A.post(fs['a']['action'],d);r=A.follow(r);r=A.get('/contact-us');bar='toolbar' in r.body or 'software_toolbar' in r.body;ok(bar and 'reason=' in r.cache,'staff signed in, edit bar drawn',(r.status,r.cache,list(A.jar)));print('  staff header',r.cache)
clear(S);[A.get(p) for p in P];[A.get(p+'?edit=yes') for p in P];clean('after staff')
c,b=scan(S);ok(not b,'no staff mark',b[:3])
# HTTP then "HTTPS" behind a proxy
clear(S);X=V('ssl');rr=[X.get(p,headers={'X-Forwarded-Proto':'https'}) for p in P];print('  https first:',[r.cache for r in rr],'http:// in it',sum('http://127' in r.body for r in rr),'https://127',sum('https://127' in r.body for r in rr));clean('after https')
r=V('ssl2').get('/contact-us',headers={'X-Forwarded-Proto':'https'});print('  https second',r.cache)
v=V('ssl3');r=v.post('/pinegrap/form_values.php',{'forms':'cart'},headers={'X-Forwarded-Proto':'https','Sec-Fetch-Site':None,'Origin':'https://127.0.0.1:9101'});ok(r.status==200,'values over https, old browser',(r.status,r.body[:80]));print('  ',r.head('Set-Cookie'))
# another name of the site
clear(S);X=V('dom',host='localhost:9101');rr=[X.get(p) for p in P];print('  other host first:',[(r.status,r.cache) for r in rr]);clean('after another host name');n,b=scan(S,['localhost:9101']);ok(not b,'other host name in no copy',b[:2])
r=X.get('/product-detail/Smart_Watch');f=form(r.body,'catalog_detail');print('  form on the other host: token',f['d'].get('token')[:8],'kept' if 'pg_kept' in f['d'] else 'drawn');d=filled(X,f);r=X.post('/pinegrap/catalog_detail.php',d);print('  add there ->',r.status,r.loc);r=X.go(r.loc) if r.loc else r;ok('Smart Watch' in r.body,'Add to Cart on the second host',(r.status,r.cache))
clear(S);X=V('evil',host='evil.example');rr=[X.get(p) for p in P];clean('after a made-up host');n,b=scan(S,['evil.example']);ok(not b,'made-up host in no copy',b[:2])
X=V('xfh');clear(S);[X.get(p,headers={'X-Forwarded-Host':'evil.example','X-Original-URL':'/evil','X-Rewrite-URL':'/evil','X-Forwarded-For':'6.6.6.6'}) for p in P];clean('after X-Forwarded-Host');n,b=scan(S,['evil.example','/evil']);ok(not b,'forwarded host in no copy',b[:2])
# POST answered by drawing, HEAD first, address variants
clear(S);X=V('post');[X.post(p,{'token':'x','3':'POSTMARKQ'}) for p in P];X.marks.add('POSTMARKQ');clean('after a POST to the page')
clear(S);X=V('head');[X.req('HEAD',p) for p in P];clean('after HEAD')
clear(S);X=V('var');[X.get(p) for p in ('/CONTACT-US','/contact-us/','/Shop','/shop/','/product-detail/smart_watch','/product-detail/Smart_Watch/','//contact-us','/contact-us//','/contact-us?','/index.php')];clean('after other spellings')
clear(S);X=V('hash');[X.get(p,headers={'Accept-Encoding':'br','Accept':'text/markdown','Save-Data':'on','Sec-Purpose':'prefetch','X-Requested-With':'XMLHttpRequest','Sec-CH-UA-Mobile':'?1','DNT':'1','Sec-GPC':'1'}) for p in P];clean('after odd request headers')
X=V('oldcookies');clear(S)
for n,vv in {'softwaremenustatus':'MARKZZ1','prefers-color-scheme':'dark','pg_language':'tr','software[device_type]':'mobile','software[tracking_code]':'MARKZZTRK','software[affiliate_code]':'MARKZZAFF','lsid':'MARKZZLSID','pg_lead':'0123456789abcdef0123456789abcdef','pg_ret':'1.1.1','pg_kb_votes':'1.2.3','software[remember_me]':'true','pg_exp':'1.1','software[view_page_mode]':'edit','pg_wishlist':'MARKZZWISH0123456789abcdef'}.items():
    X.jar={n:vv};[X.get(p) for p in P];N=V('N');df=[p for p in P if norm(N.get(p).body)!=z[p]];ok(not df,'after a visitor with cookie '+n,df);clear(S)
end()
