const { chromium } = require('playwright'); const L = require('./lib');
(async () => {
  const b = await chromium.launch();
  const c = await b.newContext({ viewport: { width: 1900, height: 1100 }, deviceScaleFactor: 2, userAgent: L.UA, colorScheme: process.argv[2], storageState: L.STATE, locale: 'en-US' });
  await L.routeCdn(c);
  await c.addInitScript((s) => { try { localStorage.setItem('pinegrap backend color scheme', s); } catch (e) {} }, process.argv[2]);
  await c.addCookies([{ name: 'prefers-color-scheme', value: process.argv[2], domain: '127.0.0.1', path: '/pinegrap' }]);
  const p = await c.newPage();
  await p.goto(L.BASE + '/pinegrap/edit_system_style.php?id=767', { waitUntil: 'domcontentloaded' });
  await p.waitForTimeout(8000);
  await L.takeOver(p);
  const y=p.getByRole('button',{name:'Yes, take it over'}); if(await y.isVisible().catch(()=>false)){await y.click(); await p.waitForTimeout(2500);}
  for(const t of ['Skip','Finish']){const bt=p.getByRole('button',{name:t,exact:true}); if(await bt.first().isVisible().catch(()=>false)){await bt.first().click(); await p.waitForTimeout(800);}}
  await p.getByRole('button',{name:'Prototype'}).first().click(); await p.waitForTimeout(15000);
  await p.locator('button[aria-label="Share prototype"]:visible').first().click(); await p.waitForTimeout(2000);
  await p.evaluate(()=>document.querySelector('.sd-proto-legend-close')?.click()); await p.mouse.move(10,1090); await p.waitForTimeout(800); await p.screenshot({ path: __dirname + '/final/share-'+process.argv[2]+'.png' }); await L.leave(p); await b.close(); return;
  const vals = await p.evaluate(()=>[...document.querySelectorAll('input,textarea,a')].map(i=>i.value||i.href).filter(v=>v&&/prototype/.test(v)));
  console.log(JSON.stringify(vals));
  await p.screenshot({ path: __dirname + '/out2/s3.png' });
  await L.leave(p); await b.close();
})();
