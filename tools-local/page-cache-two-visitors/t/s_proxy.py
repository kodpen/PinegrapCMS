from lib import *
from b_member import member
S='store';W2=W+'/ng/cache'
subprocess.run(f'rm -rf {W2}/*',shell=True);clear(S)
def N(n,**k): return V(n,9601,host='127.0.0.1:9101',**k)
def st(r): return (r.cache,r.head('X-Proxy'),len([1 for k,_ in r.h if k.lower()=='set-cookie']))
P=['/','/contact-us','/product-detail/Smart_Watch','/shop/Electronics','/newsletter']
A,B=N('A'),N('B')
for p in P: a=A.get(p);b=B.get(p);print('  ',p,st(a),st(b));ok(not foreign(B,b),'B clean '+p)
r=A.values('form:8,cart');r2=B.values('form:8,cart');ok(r.j['token']!=r2.j['token'],'two values through the proxy, '+str(st(r)))
f=form(A.get('/product-detail/Smart_Watch').body,'catalog_detail');r=A.follow(A.post('/pinegrap/catalog_detail.php',filled(A,f)));ok('Smart Watch' in r.body and 'pg_nc' in A.jar,'A: cart through the proxy')
f=form(A.get('/contact-us').body,'custom_form');d=filled(A,f);d.update({'3':'PXfirst','5':'bad PXmail','7':'n','8':'PXmessage'});A.marks|={'PXfirst','bad PXmail','PXmessage'};time.sleep(3.1);x=A.follow(A.post('/pinegrap/custom_form.php',d));ok('PXmessage' in x.body,'A: refused form shown with the text');print('  ',st(x))
C=N('C');r=C.go('/register');g=form(r.body,'registration_entrance')['d'];mail='px%d@m.test'%time.time();g.update(first_name='Pxmember',last_name='Pxlast',email=mail,password='Kx9!vbnQ2zR7',password_verify='Kx9!vbnQ2zR7');time.sleep(3.2);C.follow(C.post('/pinegrap/registration_entrance.php',g));C.marks|={'Pxmember','Pxlast',mail}
subprocess.run(f'rm -rf {W2}/*',shell=True)
subprocess.run([ 'nginx','-c',W+'/ng/nginx.conf','-s','reload']);time.sleep(.5)
for order in ([A,C,B],[C,B,A],[B,A,C]):
    clear(S)
    for p in P+['/cart','/my-account','/favourites']:
        for v in order: r=v.get(p);z=foreign(v,r);(z and ok(False,f'{v.name} {p}',z))
ok(True,'three orders through the proxy');marks={m for v in V.allv for m in v.marks if len(m)>5};bad=[]
fs=[os.path.join(a,x) for a,_,c in os.walk(W2) for x in c]
for q in fs:
    b=open(q,errors='replace').read()
    bad+=[(b[b.find('KEY'):][:80],m[:30]) for m in marks if m in b]
    if '"forms":{' in b or 'form_values.php\n' in b[:900]: bad.append((q,'values kept'))
ok(not bad,f'{len(fs)} files of the proxy, no mark',bad[:3]);end()
