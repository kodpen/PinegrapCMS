const {chromium}=require('playwright');
(async()=>{const b=await chromium.launch({channel:'chromium',ignoreDefaultArgs:['--disable-back-forward-cache']});
for(const u of ['/product-detail/Desk_Lamp','/shop/Electronics']){const c=await b.newContext({userAgent:'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 Chrome/140.0.0.0 Safari/537.36',viewport:{width:1280,height:900}});c.setDefaultTimeout(6000);const p=await c.newPage();await p.addInitScript(()=>{window.addEventListener('pageshow',e=>{window.__p=e.persisted})});
const badge=()=>p.evaluate(()=>[...document.querySelectorAll('header .badge, .badge.rounded-pill')].filter(x=>x.offsetParent&&/^\d+$/.test(x.textContent.trim())).map(x=>x.textContent.trim()));
const r=await p.goto('http://127.0.0.1:9101'+u);console.log(u,r.headers()['x-pinegrap-cache'],r.headers()['cache-control'],'badge',await badge());
await p.locator(u.includes('shop')?'button[form^="pgAtcForm"]:visible':'form[data-pg-civ-form] button[type=submit]:visible:not([name=currency_update])').first().click();await p.waitForTimeout(1500);console.log('  after Add to Cart',p.url(),'badge',await badge(),'"In your cart"',/in your cart/i.test(await p.evaluate(()=>document.body.innerText)));
await p.goBack({waitUntil:'commit'});await p.waitForTimeout(700);console.log('  after Back persisted',await p.evaluate(()=>window.__p),p.url(),'badge',await badge());
await p.reload();console.log('  after a reload badge',await badge());await c.close()}
await b.close()})();
