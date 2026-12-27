// what Back brings back: kept page against the page as drawn (forms off on the second base)
const {ok,launch,visitor,page}=require('./pw.js');
(async()=>{const b=await launch();
for(const [tag,B] of [['kept',process.argv[2]],['drawn',process.argv[3]]].filter(x=>x[1]))for(const block of [true,false]){
 const c=await b.newContext({userAgent:'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 Chrome/140.0.0.0 Safari/537.36'});const p=await c.newPage();
 await p.addInitScript(()=>{window.addEventListener('pageshow',e=>{window.__p=e.persisted})});
 if(block)await c.route('**/*',r=>/127\.0\.0\.1/.test(r.request().url())?r.continue():r.abort());
 for(const [u,s,v] of [['/product-detail/Woven_Pouch','form[data-pg-civ-form] input[name=quantity]','5'],['/contact-us','form.pg-cf-form textarea','typed words']]){
 const r=await p.goto(B+u,{waitUntil:'domcontentloaded'});await p.locator(s).first().fill(v);await p.waitForTimeout(500);await p.goto(B+'/about',{waitUntil:'domcontentloaded'});await p.goBack({waitUntil:'domcontentloaded'});await p.waitForTimeout(700);
 console.log(tag,block?'routed':'free',u,r.headers()['x-pinegrap-cache'],'persisted',await p.evaluate(()=>window.__p),'value now:',await p.locator(s).first().inputValue(),'token',await p.evaluate(()=>{const f=[...document.querySelectorAll('form[data-pg-values],form')].filter(f=>f.querySelector('[name=token]'));return f.map(x=>x.querySelector('[name=token]').value.length).join()}));}
 await c.close();}
await b.close()})();
