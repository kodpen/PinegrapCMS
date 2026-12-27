from lib import *
v=V('A',9701);r=v.go('/shop1/');print(r.status,r.cache,len(r.body),re.findall(r'data-url="[^"]*"|data-pg-values="[^"]*"',r.body)[:5])
u=[x for x in re.findall(r'href="(/shop1/[^"#?]*)"',r.body) if 'pinegrap/' not in x];u=list(dict.fromkeys(u))[:12];print(u)
def pick(a):
    for p in u+['/shop1/product-detail/'+x[0] for x in sql('bikeshop',"select address_name from products where enabled=1 limit 5")]:
        r=V('B',9701).get(p);f=form(r.body,a)
        if r.status==200 and f and f['d'].get('pg_kept'): return p,r,f
    return None,None,None
p,r,f=pick('catalog_detail');print(p,r and r.cache,f and f['a'])
if f:
    c=V('C',9701);d=filled.__call__ if 0 else None
    k=f['a']['data-pg-values'];j=c.post('/shop1/pinegrap/form_values.php',{'forms':k});print(j.status,j.body[:60]);d=dict(f['d']);d['token']=json.loads(j.body)['token'];x=c.follow(c.post('/shop1/pinegrap/catalog_detail.php',d));ok(x.status==200 and '/cart' in c.last,'subfolder: Add to Cart',(x.status,c.last))
    n=V('N',9701);x=n.post('/shop1/pinegrap/catalog_detail.php',f['d']);ok('One more step' in x.body,'subfolder: small page',x.status)
p,r,f=pick('custom_form');print(p,r and r.cache,f and f['a'].get('data-pg-values'))
if f: n=V('N',9701);x=n.follow(n.post('/shop1/pinegrap/custom_form.php',f['d']));ok('One more step' in x.body and n.last.startswith('/shop1/'),'subfolder: site form without script',(x.status,n.last))
# a second install at the root of the same host name: its session is another
end()
