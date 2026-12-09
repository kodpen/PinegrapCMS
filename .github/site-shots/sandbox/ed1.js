// Page Design Studio shot: node ed1.js <dark|light> <scale> <name> [proto]
const { chromium } = require('playwright'); const L = require('./lib'); const fs=require('fs');
const [,, sc, scale, name, mode] = process.argv;
const IMG='/root/sb/PinegrapCMS/pinegrap/includes/design_templates/pinegrap-store/';
const imgs=fs.readdirSync(IMG).filter(f=>f.endsWith('.jpg'));
(async () => {
  const b = await chromium.launch();
  const c = await b.newContext({ viewport: { width: +(process.env.WW||1480), height: +(process.env.H||860) }, deviceScaleFactor: +(scale||1), userAgent: L.UA, colorScheme: sc, storageState: L.STATE, timezoneId: 'America/New_York', locale: 'en-US' });
  await L.routeCdn(c);
  let n=0;
  await c.route(/^https:\/\/(picsum\.photos|fastly\.picsum\.photos|placehold\.co)\//, r => r.fulfill({ path: IMG + imgs[(n++) % imgs.length], contentType: 'image/jpeg' }));
  await c.addInitScript(()=>{document.addEventListener('DOMContentLoaded',()=>{const st=document.createElement('style');st.textContent='.pg-tour-veil,.pg-tour-pop,.pg-tour-card{display:none!important}';document.head.appendChild(st);});});
  await c.addInitScript((s) => { try { localStorage.setItem('pinegrap backend color scheme', s); } catch (e) {} }, sc);
  await c.addCookies([{ name: 'prefers-color-scheme', value: sc, domain: '127.0.0.1', path: '/pinegrap' }]);
  const p = await c.newPage();
  p.on('pageerror', e => console.log('pageerror', String(e).slice(0, 160)));
  await p.goto(L.BASE + '/pinegrap/edit_system_style.php?id=767', { waitUntil: 'domcontentloaded', timeout: 60000 });
  await p.waitForTimeout(8000);
  await L.takeOver(p); for(const t of ['Yes, take it over']){const bt=p.getByRole('button',{name:t}); if(await bt.isVisible().catch(()=>false)){await bt.click(); await p.waitForTimeout(2500);}} await L.dismissBanners(p); await L.closeToasts(p);
  for(const t of ['Skip','Finish']){const bt=p.getByRole('button',{name:t,exact:true}); if(await bt.first().isVisible().catch(()=>false)){await bt.first().click(); await p.waitForTimeout(800);}}
  {const g=p.getByRole('button',{name:'Got it',exact:true}); if(await g.first().isVisible().catch(()=>false)){await g.first().click(); await p.waitForTimeout(500);}}
  if (process.env.PROTO){await p.getByRole('button',{name:'Prototype'}).first().click().catch(e=>console.log('noproto',String(e).slice(0,100))); await p.waitForTimeout(+(process.env.PW||12000));}
  if (process.env.CLICKS){for(const pt of process.env.CLICKS.split(';')){const [x,y]=pt.split(',').map(Number); await p.mouse.click(x,y); await p.waitForTimeout(1200);} await p.waitForTimeout(6000);}
  if (process.env.CLICK){const [x,y]=process.env.CLICK.split(',').map(Number); await p.mouse.click(x,y); await p.waitForTimeout(1500);}
  if (process.env.JS) { console.log(await p.evaluate(process.env.JS)); }
  await p.waitForTimeout(+(process.env.W||1500));
  await L.closeToasts(p);
  {const g=p.getByRole('button',{name:'Got it',exact:true}); if(await g.first().isVisible().catch(()=>false)){await g.first().click(); await p.waitForTimeout(500);}}
  await p.mouse.move(5,995); await p.waitForTimeout(400);
  await p.screenshot({ path: __dirname + '/out2/' + name + '.png' });
  await L.leave(p); await b.close();
})();
