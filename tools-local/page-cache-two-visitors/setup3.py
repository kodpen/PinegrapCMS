import sys,json;sys.path.insert(0,'t')
from lib import *
def run(s,q):
    r=subprocess.run(['mysql','pg_t_'+s],input=q,text=True,capture_output=True)
    if r.returncode: print(r.stderr)
# steps in "apply to sell"
rows=sql('market',"select id from shared_components where tree_json like '%lead_time%'");i=rows[0][0]
raw=subprocess.run(['mysql','-N','-B','-r','pg_t_market','-e',f'select tree_json from shared_components where id={i}'],capture_output=True,text=True).stdout.rstrip('\n')
t=json.loads(raw)
def names(n): return re.findall(r'"name", "value": "([a-z_]+)"',json.dumps(n))
def find(n):
    # the deepest node whose children together hold every control
    for c in n.get('children',[]):
        if len(set(names(c)))>=8: return find(c)
    return n
g=find(t);print(g['type'],[(c['type'],names(c)) for c in g['children']])
if 'form_step' not in raw and len(sys.argv)>1:
    br=lambda k:{"type":"semantic","_id":"stp_%d"%k,"children":[],"props":{"tag":"div","text":"Part %d"%k,"customName":"Step","_bindings":{"section":"form_step"}}}
    out=[]
    for k,c in enumerate(g['children']):
        if k and names(c): out.append(br(k))
        out.append(c)
    g['children']=out
    s=json.dumps(t,ensure_ascii=False).replace('\\','\\\\').replace("'","''")
    run('market',f"UPDATE shared_components SET tree_json='{s}',tree_hash=MD5(RAND()) WHERE id={i};UPDATE config SET page_cache_generation=page_cache_generation+1")
run('store',"UPDATE custom_form_pages SET quiz=1,quiz_pass_percentage=50 WHERE page_id=8;UPDATE form_fields SET quiz_question=1,quiz_answer='yes' WHERE id=7;UPDATE config SET page_cache_generation=page_cache_generation+1")
