from lib import *
S='store'
sql(S,"INSERT IGNORE INTO site_languages (code,label,enabled,prefix,index_policy) VALUES ('tr','Türkçe',1,'tr','all'),('de','Deutsch',1,'de','all')")
sql(S,"UPDATE config SET translation_prefixes='de=de,tr=tr'");clear(S);A=V('A');r=A.get('/tr/contact-us');print(r.status,r.cache,re.findall(r'<html[^>]*>',r.body),re.findall(r'<label[^>]*>[^<]*',r.body)[:3])
B=V('B');b=B.get('/tr/contact-us');print(b.cache);e=B.get('/contact-us');print(e.cache,re.findall(r'<html[^>]*>',e.body))
f=form(b.body,'custom_form');print({k:f['d'][k] for k in ('send_to','token','page_id')})
d=dict(f['d']);d.update({'3':'Bir','5':'x@m.test','7':'yes','8':'TRTEXT'})
r=B.post('/pinegrap/custom_form.php',d);y=B.follow(r);t=re.sub(r'\s+',' ',re.sub(r'<(script|style).*?</\1>|<[^>]+>',' ',y.body,flags=re.S));print(r.loc,re.findall(r'(?:Bir adım daha|One more step)[^<.]*',t));ok('/tr/contact-us' in r.loc and 'Bir adım daha' in t and 'TRTEXT' in y.body,'Turkish page, no script: told in Turkish, text kept',(r.loc,t[:300]))
p=B.get('/tr/product-detail/Smart_Watch');V('z').get('/tr/product-detail/Smart_Watch');C=V('C');p=C.get('/tr/product-detail/Smart_Watch');print(p.cache);f=form(p.body,'catalog_detail');r=C.post('/pinegrap/catalog_detail.php',dict(f['d']));t=re.sub(r'\s+',' ',re.sub(r'<(script|style).*?</\1>|<[^>]+>',' ',r.body,flags=re.S));i=t.find('dım daha');print('  small page:',re.findall(r'<html[^>]*>',r.body),re.findall(r'<h1[^>]*>([^<]*)',r.body),re.findall(r'<dt>([^<]*)',r.body),r.head('Cache-Control'),r.head('X-Robots-Tag'));ok('Bir adım daha' in r.body,'small page in Turkish')
g=forms(r.body);g=[x for x in g if 'catalog_detail' in x['a']['action']][0];r=C.post('/pinegrap/catalog_detail.php',g['d']);print('  ->',r.loc)
d=filled(D:=V('D'),form(D.get('/tr/contact-us').body,'custom_form'));d.update({'3':'Bir','5':'yanlis','7':'yes','8':'TR2TEXT'});time.sleep(3.1);r=D.post('/pinegrap/custom_form.php',d);y=D.follow(r);ok('/tr/' in r.loc and 'TR2TEXT' in y.body,'refused in Turkish',(r.loc,));print(re.findall(r'(?:geçerli|valid)[^<]*',y.body)[:2])
for p in ('/contact-us','/tr/contact-us','/de/contact-us','/de/product-detail/Smart_Watch','/tr/shop'):
    x=V('q');x.jar['pg_language']='de';a=x.get(p);h=V('r').get(p);print('  ',p,a.cache,h.cache,re.findall(r'<html[^>]*lang="(..)',h.body))
c,b=scan(S);ok(not b,f'{c} copies clean',b[:2])
# language redirect on: / is not kept
sql(S,"UPDATE config SET language_redirect=1,language_redirect_scope='all'");clear(S)
r=V('t',lang='tr-TR,tr').get('/contact-us');print('  tr browser with the redirect on:',r.status,r.loc,r.cache);r=V('e').get('/contact-us');print('  en browser:',r.status,r.cache);r=V('t2',lang='tr-TR,tr').get('/contact-us');ok(r.status==302 or r.status==307,'the redirect still works after an English visitor',(r.status,r.cache))
sql(S,"UPDATE config SET language_redirect=0");clear(S);end()
