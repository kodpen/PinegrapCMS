import sys,json;sys.path.insert(0,'t')
from lib import *
import subprocess
def run(q): 
    r=subprocess.run(['mysql','pg_t_store'],input=q,text=True,capture_output=True); 
    if r.returncode: print(r.stderr)
sel={"type":"semantic","_id":"cur_sel_1","children":[],"props":{"tag":"select","cssClass":"form-select curpick","_attrs":[{"name":"name","value":"currency_id"},{"name":"aria-label","value":"Currency"}]}}
btn={"type":"semantic","_id":"cur_btn_1","children":[],"props":{"tag":"button","text":"Change currency","cssClass":"btn","_attrs":[{"name":"type","value":"submit"},{"name":"name","value":"currency_update"}]}}
for i in (8,9):
    raw=subprocess.run(['mysql','-N','-B','-r','pg_t_store','-e',f'select tree_json from shared_components where id={i}'],capture_output=True,text=True).stdout.rstrip('\n')
    if 'cur_sel_1' in raw: continue
    t=json.loads(raw); 
    if t['children'][0]['type'] in('container',): t['children'][0]['children'][:0]=[sel,btn]
    else: t['children'][:0]=[sel,btn]
    s=json.dumps(t,ensure_ascii=False).replace('\\','\\\\').replace("'","''")
    run(f"UPDATE shared_components SET tree_json='{s}',tree_hash=MD5(RAND()) WHERE id={i};")
run("""UPDATE config SET erp_enabled=1, erp_storefront_account_prices=1;
DELETE FROM offers; DELETE FROM offer_rules; DELETE FROM offer_actions; DELETE FROM offers_offer_actions_xref; DELETE FROM offer_rules_products_xref;
INSERT INTO offer_rules (id,name) VALUES (1,'any'),(2,'any2');
INSERT INTO offer_actions (id,name,type,discount_product_product_id,discount_product_percentage) VALUES (1,'p2','discount product',2,20),(2,'p6','discount product',6,50);
INSERT INTO offers (id,code,description,require_code,status,start_date,end_date,offer_rule_id) VALUES (1,'SAVE20','Code offer','1','enabled','2026-01-01','2030-01-01',1),(2,'OPENOFFER','Open offer',0,'enabled','2030-01-01','2030-02-01',2);
INSERT INTO offers_offer_actions_xref (offer_id,offer_action_id) VALUES (1,1),(2,2);
UPDATE config SET page_cache_generation=page_cache_generation+1;""")
v=V('x')
for p in('/product-detail/Smart_Watch','/shop'):
    r=v.get(p);print(r.status,r.cache,re.findall(r'<form id="pg-cur[^>]*>.*?</form>|<select[^>]*currency_id.*?</select>',r.body,re.S))
r=v.get('/product-detail/Smart_Watch?o=SAVE20');print(r.cache,re.findall(r'\$[\d.,]+|£[\d.,]+',r.body)[:8],v.jar);r=v.get('/product-detail/Smart_Watch');print(r.cache,re.findall(r'£[\d.,]+',r.body)[:8])
