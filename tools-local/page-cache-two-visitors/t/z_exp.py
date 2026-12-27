from lib import *
S='market';P=9102;now=int(time.time())
sql(S,f"DELETE FROM experiments;DELETE FROM experiment_variants;INSERT INTO experiments (id,page_id,name,status,goal_kind,started_at) VALUES (1,33,'x','running','form',{now-100});INSERT INTO experiment_variants (experiment_id,draft_page_id,variant_key,weight) VALUES (1,0,'a',50),(1,22,'b',50)");clear(S)
vs=[V('e%d'%i,P) for i in range(14)];seen={}
for rnd in range(3):
    for v in vs:
        r=v.get('/contact-us');k=v.jar.get('pg_exp');fs=[f['a'].get('data-pg-values') for f in forms(r.body) if 'custom_form' in f['a']['action']];seen.setdefault(v.name,set()).add((k,tuple(fs)));z=foreign(v,r);(z and ok(False,'foreign',z))
print({n:s for n,s in list(seen.items())[:5]});ok(all(len(s)==1 for s in seen.values()),'each visitor keeps one variant');c,b=scan(S);ok(not b,'copies clean',b[:2])
print(collections.Counter((list(s)[0]) for s in seen.values()) if (collections:=__import__('collections')) else '')
sql(S,"DELETE FROM experiments;DELETE FROM experiment_variants");clear(S);end()
