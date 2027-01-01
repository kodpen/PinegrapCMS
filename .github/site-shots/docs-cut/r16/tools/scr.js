// node scr.js '<json {path, steps:[...]}>'
const path=require('path');const S=path.join(__dirname,'sb/tools/screenshots');
const {chromium}=require('playwright');const {signIn}=require(S+'/sign_in.js');const fs=require('fs');
(async()=>{const job=JSON.parse(fs.readFileSync(process.argv[2],'utf8'));const b=await chromium.launch();const st=__dirname+'/state.json';
const c=await b.newContext({viewport:{width:job.w||1440,height:job.h||1000},storageState:(!job.fresh&&fs.existsSync(st))?st:undefined});
await c.addInitScript(()=>{const d=Object.getOwnPropertyDescriptor(window,'PgTour');let v;Object.defineProperty(window,'PgTour',{get(){return v},set(x){v=x;try{v.autoStart=()=>{}}catch(e){}},configurable:true})});
const p=await c.newPage();p.setDefaultTimeout(8000);
const base='http://127.0.0.1:8000';
if(job.fresh||!fs.existsSync(st)){await signIn(p,base);await c.storageState({path:st})}
const dump=(sel)=>p.evaluate((sel)=>{const vis=n=>n.getClientRects().length&&getComputedStyle(n).visibility!=='hidden';const R=[...document.querySelectorAll(sel)].filter(vis);const out=[];for(const r of R){const seen=new Set();r.querySelectorAll('h1,h2,h3,h4,h5,h6,legend,label,button,a,th,summary,input,select,textarea,[role=tab],[role=menuitem],[contenteditable=true],small.form-text,.form-text,option').forEach(n=>{if(!vis(n)&&n.tagName!=='OPTION')return;let s=(n.getAttribute('aria-label')||n.title||(n.tagName==='INPUT'||n.tagName==='TEXTAREA'?(n.placeholder||n.value||''):n.innerText||n.textContent)||'').replace(/\s+/g,' ').trim();if(!s)return;const k=n.tagName.toLowerCase()+': '+s.slice(0,160);if(seen.has(k))return;seen.add(k);out.push(k)})}return out},sel);
const o=[];const mark=()=>p.evaluate(()=>{document.querySelectorAll('body *').forEach(n=>{if(n.getClientRects().length)n.__v=1;else n.__v=0})});const fresh=()=>p.evaluate(()=>{const t=[];document.querySelectorAll('body *').forEach(n=>{if(n.getClientRects().length&&!n.__v&&!(n.parentElement&&n.parentElement.getClientRects().length&&!n.parentElement.__v))t.push(n)});return t.map(n=>{const a=[...n.querySelectorAll('input,textarea,select,[aria-label]')].map(x=>x.getAttribute('aria-label')||x.placeholder||x.title).filter(Boolean);return n.innerText.replace(/\s*\n\s*/g,' | ').slice(0,1500)+(a.length?' {'+[...new Set(a)].join('; ').slice(0,700)+'}':'')}).filter(x=>x.trim())});
for(const s of job.steps){try{
 if(s.go){await p.goto(base+'/pinegrap/'+s.go,{waitUntil:'load'});await p.waitForTimeout(s.wait||1200);if(/index\.php|sign/.test(p.url())&&!/page_designer/.test(p.url()))o.push('URL '+p.url())}
 if(s.fresh)await mark();
 if(s.btn){let L=(s.within?p.locator(s.within).locator('visible=true').last():p).getByRole(s.role||'button',{name:s.btn,exact:!!s.exact}).locator('visible=true').first();await L.click();await p.waitForTimeout(s.wait||800)}
 if(s.click){await p.locator(s.click).locator('visible=true').first().click();await p.waitForTimeout(s.wait||700)}
 if(s.rclick){await p.locator(s.rclick).locator('visible=true').first().click({button:'right'});await p.waitForTimeout(600)}
 if(s.hover){await p.locator(s.hover).locator('visible=true').first().hover();await p.waitForTimeout(500)}
 if(s.key){await p.keyboard.press(s.key);await p.waitForTimeout(400)}
 if(s.type){await p.keyboard.type(s.type);await p.waitForTimeout(s.wait||900)}
 if(s.fill){await p.locator(s.fill[0]).first().fill(s.fill[1]);await p.waitForTimeout(300)}
 if(s.fresh){o.push('## new: '+(s.name||s.btn||s.click||s.rclick));o.push(...(await fresh()))}
 if(s.eval){o.push('EVAL '+JSON.stringify(await p.evaluate(s.eval)))}
 if(s.dump){o.push('## '+(s.name||s.dump));o.push(...(await dump(s.dump)))}
 if(s.text){const t=await p.locator(s.text).first().innerText();o.push('## text '+s.text);o.push(t.replace(/\n{2,}/g,'\n').slice(0,s.max||3000))}
 if(s.shot){await p.screenshot({path:__dirname+'/'+s.shot+'.png',fullPage:!!s.full})}
}catch(e){o.push('ERR '+JSON.stringify(s)+' '+String(e.message).split('\n')[0])}}
console.log(o.join('\n'));await b.close()})().catch(e=>{console.error(e);process.exit(1)});
