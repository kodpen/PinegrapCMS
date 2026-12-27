const {chromium}=require('playwright');const fs=require('fs');
(async()=>{const b=await chromium.launch();const c=await b.newContext();
await c.route('**/*',r=>r.request().url().startsWith('http://127.0.0.1:')?r.continue():r.abort());
const p=await c.newPage();await p.goto('http://127.0.0.1:9000/pinegrap/install/',{waitUntil:'load'});
const html=await p.content();const scripts=JSON.parse(html.match(/var scripts = (\[.*?\]);/)[1]);
const r=await p.evaluate(async(scripts)=>{
 const cards=[...document.querySelectorAll('.pg-design[data-design]')].map(e=>({id:e.dataset.design,kinds:JSON.parse(e.dataset.kinds||'[]'),look:e.dataset.look||'',palette:e.dataset.palette||'',purpose:e.dataset.purpose||''}));
 const map=await (await fetch(location.pathname+'?install_action=designer_i18n&language=en')).json();window.sdDesign={i18n:map&&typeof map==='object'?map:{}};
 for(const s of scripts)await new Promise((ok,no)=>{const e=document.createElement('script');e.src=s;e.onload=ok;e.onerror=no;document.head.appendChild(e)});
 const kinds=[...new Set(cards.flatMap(c=>c.kinds))],t={};for(const k of kinds)t[k]=StyleDesigner.starterTree(k);return {cards,t}},scripts);
fs.writeFileSync('out/starters.json',JSON.stringify(r));console.log(r.cards.length,Object.keys(r.t).length,r.cards.map(c=>c.id).join(' '));await b.close()})().catch(e=>{console.error(e);process.exit(1)});
