from lib import *
S='store'
def staff():
    A=V('staff');r=A.go('/login');fs=[x for x in forms(r.body) if any(k[2]=='password' for k in x['f'])][0]
    d=dict(fs['d']);un=[k for k,v,t in fs['f'] if t in('text','email') and k!='query'][0];d[un]='admin';d['password']='Sandbox-Only-2026';A.follow(A.post(fs['a']['action'],d));return A
A=staff()
p='/product-detail/Desk_Lamp'
def warm(*u): 
    for x in u: V('w').get(x);r=V('w').get(x);assert r.cache=='hit',(x,r.cache)
warm(p,'/shop','/contact-us')
r=A.get('/pinegrap/edit_product.php?id=6');print('  product screen',r.status,len(r.body))
fs=[x for x in forms(r.body) if any(k[0]=='price' for k in x['f'])]
if fs:
    f=fs[0];b=f['raw'];d=[]
    for m in re.finditer(r'<(input|textarea)\b([^>]*)>(?:([^<]*)</textarea>)?',b):
        at=dict((k.lower(),html.unescape(v)) for k,v in re.findall(r'([\w-]+)="([^"]*)"',m.group(2)));n=at.get('name');ty=at.get('type','text')
        if not n or ty in('file','button') or (ty in('checkbox','radio') and not re.search(r'\bchecked\b',m.group(2))): continue
        if ty=='submit': continue
        d.append([n,html.unescape(m.group(3) or '') if m.group(1)=='textarea' else at.get('value','')])
    for m in re.finditer(r'<select\b([^>]*)>(.*?)</select>',b,re.S):
        n=re.search(r'name="([^"]*)"',m.group(1)); 
        if not n: continue
        for o in re.findall(r'<option([^>]*)>',m.group(2)):
            if 'selected' in o: d.append([n.group(1),html.unescape(re.search(r'value="([^"]*)"',o).group(1))])
    old=[x for x in d if x[0]=='price'][0][1];new='53.21' if old!='53.21' else '49.00'
    for x in d:
        if x[0]=='price': x[1]=new
    sub=[(k,v) for k,v,t in f['f'] if t=='submit'];sub+= [('submit_save','Save')] if not sub else []
    print('  submits',sub[:4],f['a'].get('action'));r=A.post('/pinegrap/edit_product.php',[tuple(x) for x in d]+[('submit_save_and_stay','1')]);print('  saved',r.status,r.loc,sql(S,'select price from products where id=6'))
    for u in (p,'/shop'):
        r=V('next').get(u);ok(new in r.body and r.cache!='hit',u+': the new price at once',(r.cache,re.findall(r'£[\d.]+',r.body)[:4]))
# a guest buys the last pieces: the stock line
sql(S,"UPDATE products SET inventory=1,inventory_quantity=2 WHERE id=16");clear(S);q='/product-detail/Sports_Bottle';warm(q)
import base64
f=[x for x in copies(S)];newest=max(f,key=os.path.getmtime);m=json.loads(open(newest,errors='replace').readline());print('  meta',{k:m[k] for k in('created','ends','page_id')},'ends at',time.strftime('%H:%M:%S',time.gmtime(m['ends'])))
# the day ends: the copy of yesterday is not given
j=dict(m);j['ends']=int(time.time())-1;raw=open(newest,errors='surrogateescape').read().split('\n',1);open(newest,'w',errors='surrogateescape').write(json.dumps(j)+'\n'+raw[1])
r=V('mid').get(q);ok(r.cache=='cacheable','a copy past its end is drawn anew',r.cache)
# the shop switched off
warm(q);v=V('off');f=form(v.get(q).body,'catalog_detail');d=filled(v,f);sql(S,"UPDATE config SET ecommerce=0");r=v.post('/pinegrap/catalog_detail.php',d);t=re.sub(r'\s+',' ',re.sub(r'<(script|style).*?</\1>|<[^>]+>',' ',r.body,flags=re.S));print('  shop off, a kept page still open:',r.status,r.loc,(re.findall(r'[^.]*(?:not|shop|store)[^.]*\.',t) or [''])[-1][:200])
d=dict(f['d']);r=V('off2').post('/pinegrap/catalog_detail.php',d);print('  the same without a token:',r.status,r.loc,'One more step' in r.body)
sql(S,"UPDATE config SET ecommerce=1")
# maintenance
clear(S);warm('/contact-us');sql(S,"UPDATE config SET maintenance_mode=1,maintenance_until=0");r=V('mm').get('/contact-us');ok(r.status==503,'maintenance: no kept page',(r.status,r.cache));r=V('mm').values('form:8');print('  form_values in maintenance',r.status,r.body[:80]);A.get('/contact-us');sql(S,"UPDATE config SET maintenance_mode=0");r=V('mm2').get('/contact-us');ok(r.status==200,'open again',r.status)
# the form switched off, a page turned private, by staff's saves -> generation; here a guest with the old page open
clear(S);warm('/contact-us');v=V('old');f=form(v.get('/contact-us').body,'custom_form');sql(S,"UPDATE custom_form_pages SET enabled=0 WHERE page_id=8");d=filled(v,f);d.update({'3':'Z','5':'z@m.test','7':'yes','8':'OLDPAGE'});time.sleep(3.1);r=v.post('/pinegrap/custom_form.php',d);ok(not sql(S,"select 1 from form_data where data='OLDPAGE'"),'a form switched off takes nothing from a kept page',(r.status,r.loc));sql(S,"UPDATE custom_form_pages SET enabled=1 WHERE page_id=8")
# a person signs in with a kept page open in another tab
from b_member import member
v=V('sig');f=form(v.get('/contact-us').body,'custom_form');r=v.go('/register');g=form(r.body,'registration_entrance')['d'];mail='sig%d@m.test'%time.time();g.update(first_name='Sig',last_name='Nin',email=mail,password='Kx9!vbnQ2zR7',password_verify='Kx9!vbnQ2zR7');time.sleep(3.2);v.post('/pinegrap/registration_entrance.php',g);d=filled(v,f);d.update({'3':'Typed','5':'typed@m.test','7':'yes','8':'SIGNEDTAB%d'%time.time()});time.sleep(3.1);r=v.post('/pinegrap/custom_form.php',d);ok(sql(S,f"select 1 from form_data where data='{d['8']}'"),'a kept page opened before signing in still sends',(r.status,r.loc))
# redirects out of the site
for t in ('//evil.example','https://evil.example/x','/\\evil.example','javascript:alert(1)','/contact-us\r\nX-Evil: 1'):
    v=V('red');f=form(v.get('/contact-us').body,'custom_form');d=dict(f['d']);d['send_to']=t;r=v.post('/pinegrap/custom_form.php',d);w=v.post('/pinegrap/update_currency.php',{'token':'','pg_kept':'1','send_to':t,'currency_id':'2'});ok(all(urllib.parse.urlsplit(x.loc).netloc in('127.0.0.1:9101','') and 'X-Evil' not in dict(x.h) for x in (r,w)),'no way out by send_to '+repr(t),(r.loc,w.loc))
# hidden markup in the small page
v=V('xss');f=form(v.get(p).body,'catalog_detail');d=dict(f['d']);d.update({'quantity':'"><script>alert(1)</script>','x"y<z':'^^hostname^^<?php echo 7*6;?>{{x}}','a[b][c]':'<img src=x onerror=1>'});r=v.post('/pinegrap/catalog_detail.php',d);ok('<script>alert(1)' not in r.body and '<img src=x onerror' not in r.body and '^^hostname^^' in r.body,'the small page escapes what was posted',re.findall(r'.{60}(?:alert\(1\)|onerror=1).{30}',r.body)[:3])
c,b=scan(S);ok(not b,f'{c} copies clean',b[:2]);end()
