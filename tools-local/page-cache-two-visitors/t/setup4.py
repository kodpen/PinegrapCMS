from lib import *
raw=subprocess.run(['mysql','-N','-B','-r','pg_t_market','-e',"select tree_json from shared_components where name='Marketplace Footer'"],capture_output=True,text=True).stdout.rstrip('\n')
t=json.loads(raw)
if 'cons_test' not in raw:
    h='<div id="cons_test"></div><script>window.dataLayer=window.dataLayer||[];window.__def=JSON.stringify([].map.call(dataLayer,function(a){return [].slice.call(a)}));window.__an=0;window.__mk=0;</script><script type="text/plain" data-pg-consent="analytics">window.__an++</script><script type="text/plain" data-pg-consent="marketing">window.__mk++</script><iframe src="https://www.youtube.com/embed/abcdefghijk" width="300" height="200"></iframe>'
    t['children'].append({"type":"content","_id":"ct1","children":[],"props":{"contentType":"custom_html","html":h}})
    s=json.dumps(t,ensure_ascii=False).replace('\\','\\\\').replace("'","''")
    r=subprocess.run(['mysql','pg_t_market'],input=f"UPDATE shared_components SET tree_json='{s}',tree_hash=MD5(RAND()) WHERE name='Marketplace Footer';UPDATE config SET page_cache_generation=page_cache_generation+1",text=True,capture_output=True);print(r.stderr)
v=V('x',9102);r=v.get('/faq');print(r.cache,'cons_test' in r.body,re.findall(r'<script data-pg-consent-mode>.*?</script>',r.body)[0][:900]);print(re.findall(r'<iframe[^>]*>',r.body))
