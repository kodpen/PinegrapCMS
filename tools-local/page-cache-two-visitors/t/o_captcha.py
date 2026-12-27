from lib import *
import sys
S='market';P=9102
sql(S,"UPDATE config SET captcha=1,page_cache_generation=page_cache_generation+1")
A=V('A',P);r=A.get('/contact-us');print('  built-in question on:',r.cache,re.findall(r'data-pg-values="[^"]*"',r.body),'pg_kept' in r.body)
f=form(r.body,'custom_form');print('  ',[x[:2] for x in f['f'] if 'captcha' in x[0]])
B=V('B',P);b=B.get('/contact-us');fb=form(b.body,'custom_form');ok(b.cache=='bypass' and fb['d']['captcha_validation']!=f['d']['captcha_validation'],'the page with a question is drawn for each')
A.marks.add(f['d']['captcha_validation']);B.marks.add(fb['d']['captcha_validation'])
for p in ('/','/faq','/product-detail/Woven_Pouch','/about','/shop/Pantry'): 
    x=A.get(p);y=B.get(p);print('  ',p,x.cache,y.cache,'question' if 'captcha_validation' in x.body else '-');ok(not foreign(B,y) ,p,foreign(B,y))
def ans(t):
    m=re.search(r'(\d+)\s*([+\-×x*])\s*(\d+)',t);return m
q=re.search(r'captcha.*?</div>',f['raw'],re.S);t=re.sub('<[^>]+>',' ',f['raw']);m=ans(t);print('   question:',m and m.group(0))
def fillc(d,m): 
    d.update({'34':'Cap','36':'cap@m.test','38':'x','39':m});return d
opt=[x for x in re.findall(r'<option value="([^"]+)"',f['raw'])]
if m:
    v=int(m.group(1))+int(m.group(3)) if m.group(2)=='+' else int(m.group(1))-int(m.group(3))
    time.sleep(3.2);d=fillc(dict(f['d']),'CAPOK');d['38']=opt[0];d['captcha_submitted_answer']='999';r=A.post('/pinegrap/custom_form.php',d);y=A.follow(r);ok('CAPOK' in y.body and not sql(S,"select 1 from form_data where data='CAPOK'"),'a wrong answer is refused, text kept',(r.loc,));f2=form(y.body,'custom_form');m=ans(re.sub('<[^>]+>',' ',f2['raw']));v=int(m.group(1))+int(m.group(3)) if m.group(2)=='+' else int(m.group(1))-int(m.group(3))
    print('  B after A was refused:',V('B2',P).get('/contact-us').cache);time.sleep(3.2);d=fillc(dict(f2['d']),'CAPOK');d['38']=opt[0];d['captcha_submitted_answer']=str(v);r=A.post('/pinegrap/custom_form.php',d);ok(len(sql(S,"select 1 from form_data where data='CAPOK'"))>0,'a right answer is taken',(r.status,r.loc))
c,bd=scan(S);ok(not bd,f'{c} copies, no question in them',bd[:2])
sql(S,"UPDATE config SET captcha=0,page_cache_generation=page_cache_generation+1");end()
