#!/bin/bash
# lab.sh url… : the screen's text without the options of its pick lists (first three options shown)
cd "$(dirname "$0")"
python3 - "$@" <<'P' > lab.json
import sys,json
js="""(()=>{const m=document.querySelector('main')||document.body;const c=m.cloneNode(true);c.querySelectorAll('select').forEach(s=>{const o=[...s.options].map(o=>o.textContent.trim());const t=document.createElement('p');t.textContent='{'+o.slice(0,12).join('; ')+(o.length>12?'; …'+o.length:'')+'}';s.replaceWith(t)});c.querySelectorAll('script,style,template,.visually-hidden').forEach(e=>e.remove());const out=[];const w=document.createTreeWalker(c,NodeFilter.SHOW_TEXT);let n;while(n=w.nextNode()){const t=n.textContent.trim().replace(/\\s+/g,' ');if(t&&!/^[a-z_]+$/.test(t))out.push(t)}c.querySelectorAll('button[aria-label],a[aria-label]').forEach(b=>{if(!b.textContent.trim())out.push('['+b.getAttribute('aria-label')+']')});return '#### '+document.title+' :: '+out.join(' | ')})()"""
st=[]
for u in sys.argv[1:]:
    st+= [{"go":u},{"wait":500},{"eval":js}]
print(json.dumps({"steps":st}))
P
timeout 100 node scr.js lab.json
