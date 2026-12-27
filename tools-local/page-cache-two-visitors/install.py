import sys,re,json,subprocess,time,urllib.request,urllib.parse,http.cookiejar
import os
S=os.environ.get('PGTV_WORK','/tmp/pgtv')
name,port,design=sys.argv[1:4]
d=json.load(open(S+'/out/starters.json'));card=[c for c in d['cards'] if c['id']==design][0]
base=f'http://127.0.0.1:{port}'
op=urllib.request.build_opener(urllib.request.ProxyHandler({}),urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
for _ in range(40):
    try: page=op.open(base+'/pinegrap/install/',timeout=60).read().decode(); break
    except Exception as e: time.sleep(.5)
tok=re.search(r'name="token" value="([^"]+)"',page).group(1)
f=dict(token=tok,submit=1,restore_id='',install_type='install',install_from_folder='english_default',db_host='localhost',db_username='pinegrap',db_password='sandbox',db_database='pg_t_'+name.replace('-','_'),admin_username='admin',admin_password='Sandbox-Only-2026',admin_confirm_password='Sandbox-Only-2026',admin_email_address='admin@example.test',admin_confirm_email_address='admin@example.test',default_software_language='en',software_update_check='false',send_email='false',design_template=design,site_purpose=card['purpose'],design_look=card['look'],design_palette=card['palette'],site_name='Sandbox '+design,install_country='GB')
if design not in('standard',): f['design_template_starters']=json.dumps({k:d['t'][k] for k in card['kinds']})
t0=time.time();r=''
for i in range(200):
    r=op.open(base+'/pinegrap/install/',urllib.parse.urlencode(f).encode(),timeout=900).read().decode()
    m=re.search(r'pg_install_stream_continue\("([a-f0-9]{16})"\)',r)
    if not m: break
    f['restore_id']=m.group(1)
open(f'{S}/out/inst-{name}.html','w').write(r)
m=re.search(r'data-key=(?:"|\\")([a-f0-9]{32})',r)
a='-'
if m: a=op.open(base+'/pinegrap/install/index.php?install_action=design_template',urllib.parse.urlencode({'key':m.group(1)}).encode(),timeout=900).read().decode()
print(name,port,round(time.time()-t0),'steps',i+1,a[:400],flush=True)
