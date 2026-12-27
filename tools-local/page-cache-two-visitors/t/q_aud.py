from lib import *
S='market';P=9102
raw=subprocess.run(['mysql','-N','-B','-r','pg_t_market','-e',"select tree_json from shared_components where name = 'Marketplace Footer'"],capture_output=True,text=True).stdout.rstrip('\n')
def put(tok,val):
    op='eq'
    t=json.loads(raw)
    if tok: t['children'].insert(0,{"type":"semantic","_id":"aud1","children":[],"props":{"tag":"p","text":"AUDMARK","_bindings":{"show_if":tok},"_bindParams":{"show_if":{"op":op,"value":val}}}})
    s=json.dumps(t,ensure_ascii=False).replace('\\','\\\\').replace("'","''")
    subprocess.run(['mysql','pg_t_market'],input=f"UPDATE shared_components SET tree_json='{s}',tree_hash=MD5(RAND()) WHERE name='Marketplace Footer';UPDATE config SET page_cache_generation=page_cache_generation+1",text=True)
now=int(time.time())
def pair(tok,val,match,other):
    for first in (0,1):
        put(tok,val);a=match();b=other();res=[]
        for v,want in ((a,1),(b,0)) if not first else ((b,0),(a,1)): 
            for _ in range(2): r=v.get('/contact-us');res.append((v.name,'AUDMARK' in r.body,r.cache,want))
        ok(all(x[1]==bool(x[3]) for x in res),f'{tok}={val} order {first}',res)
        if not first: print('    ',res)
def ret():
    v=V('returning',P);v.jar.update({'pg_consent':'1.a1.m1','pg_ret':f'{now-9*86400}.{now-5*86400}.{now-5*86400+60}'});return v
def newv():
    v=V('new',P);v.jar['pg_consent']='1.a1.m1';return v
pair('__audience_returning','1',ret,newv)
def utm():
    v=V('utm',P);v.jar['pg_consent']='1.a1.m1';v.get('/about?utm_source=SRCQ&utm_campaign=CMPQ');return v
pair('__audience_utm_source','SRCQ',utm,newv);pair('__audience_utm_campaign','CMPQ',utm,newv)
pair('__audience_device','phone',lambda:V('phone',P,ua=PHONE),newv)
from b_member import member
C,_,_=member('aud%d@m.test'%now,'Audfirst','Audlast',P)
r=C.get('/contact-us');print('   member prefill:',form(r.body,'custom_form')['d'].get('34'),form(r.body,'custom_form')['d'].get('36'),re.findall(r'data-pg-values="[^"]*"',r.body));clear(S);C.get('/contact-us');r=V('after',P).get('/contact-us');ok('Audfirst' not in r.body and not foreign(V('b',P),r),'prefilled fields of a member stay with them')
put('','');end()
