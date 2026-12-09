const { chromium } = require('playwright'); const L = require('./lib'); const fs=require('fs');
const URL=process.argv[2]; const sc=process.argv[3]||'dark'; const name=process.argv[4]||'g1';
const IMG='/root/sb/PinegrapCMS/pinegrap/includes/design_templates/pinegrap-store/'; const imgs=fs.readdirSync(IMG).filter(f=>f.endsWith('.jpg')); let n=0;
(async () => {
  const b = await chromium.launch();
  const c = await b.newContext({ viewport: { width: +(process.env.WW||1480), height: +(process.env.H||860) }, deviceScaleFactor:+(process.env.S||1), userAgent: L.UA, colorScheme: sc, locale: 'en-US' });
  await L.routeCdn(c);
  await c.route(/^https:\/\/(picsum\.photos|fastly\.picsum\.photos|placehold\.co)\//, r => r.fulfill({ path: IMG + imgs[(n++) % imgs.length], contentType: 'image/jpeg' }));
  const p = await c.newPage();
  p.on('pageerror', e => console.log('pageerror', String(e).slice(0, 160)));
  await p.goto(URL, { waitUntil: 'domcontentloaded' }); await p.waitForTimeout(5000);
  await L.dismissBanners(p);
  if (process.env.STEPS){ await eval('(async()=>{'+process.env.STEPS+'})()'); }
  if (process.env.JS) console.log(await p.evaluate(process.env.JS));
  await p.screenshot({ path: __dirname + '/out2/'+name+'.png' });
  console.log(await p.evaluate(()=>document.body.innerText.slice(0,800)));
  await b.close();
})();
