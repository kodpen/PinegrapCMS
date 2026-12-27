from lib import *
S='store'
for h in ({'Sec-Fetch-Site':'cross-site','Origin':'http://evil.example'},{'Sec-Fetch-Site':None,'Origin':'http://evil.example'},{'Sec-Fetch-Site':None,'Origin':None},{'Sec-Fetch-Site':None,'Origin':'null'},{'Sec-Fetch-Site':'same-site'}):
  for u,d in (('catalog_detail.php',{'product_id':'2','quantity':'1','current_url':'/x','next_page_id':'4'}),('custom_form.php',{'page_id':'8','send_to':'/contact-us','8':'EVILTEXT'}),('stock_notify.php',{'product_id':'17','email_address':'EVILTEXT@x.test','send_to':'/product-detail/Hiking_Compass'}),('update_currency.php',{'currency_id':'2','send_to':'/shop'})):
    for ex in ({'token':'','pg_kept':'1'},{'token':''},{'pg_kept':'1'}):
        v=V('vic');v.values('cart');r=v.post('/pinegrap/'+u,{**d,**ex},headers=h);n=v.get('/contact-us');c=v.get('/product-detail/Hiking_Compass')
        bad='One more step' in r.body or 'One more step' in n.body+c.body or 'EVILTEXT' in n.body+c.body or r.status in(302,303) or n.cache=='bypass'
        if bad: ok(False,f'{u} {h} {ex}',(r.status,r.loc,n.cache))
        else: ok(True,'') if False else None
ok(True,'cross-site posts of an empty token: refused, nothing kept in the session')
# same origin but pieces missing
for ex in ({'token':''},{'token':'','pg_kept':'2'},{'token':'x','pg_kept':'1'},{'token':['','']and'','pg_kept':''}):
    v=V('s');r=v.post('/pinegrap/custom_form.php',{'page_id':'8','send_to':'/contact-us','8':'t',**ex});ok(r.status not in(302,303),'same origin, '+str(ex)+' refused',(r.status,r.loc))
v=V('s');r=v.post('/pinegrap/custom_form.php?token=abc',{'page_id':'8','send_to':'/contact-us','token':'','pg_kept':'1'});ok(r.status not in(302,303),'a token in the address too: refused')
# a password or a card in the kept post is not handed back
v=V('pw');r=v.follow(v.post('/pinegrap/custom_form.php',{'page_id':'8','send_to':'/contact-us','token':'','pg_kept':'1','8':'KEEPME','password':'SECRETPW1','card_number':'4111111111111111'}));ok('KEEPME' in r.body and 'SECRETPW1' not in r.body and '41111111' not in r.body,'no password or card comes back',r.status)
end()
