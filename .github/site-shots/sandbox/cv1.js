const { chromium } = require('playwright'); const L = require('./lib'); const path = require('path');
(async () => {
  const b = await chromium.launch(); const c = await b.newContext({ viewport: { width: 1480, height: 900 }, userAgent: L.UA, storageState: L.STATE, colorScheme: 'dark' });
  await L.routeCdn(c);
  const p = await c.newPage(); p.on('pageerror', e => console.log('pageerror', String(e).slice(0, 150)));
  await p.goto(L.BASE + '/pinegrap/view_folders.php', { waitUntil: 'networkidle' }).catch(() => {}); await p.waitForTimeout(2500);
  await L.dismissBanners(p);
  const btns = await p.evaluate(() => [...document.querySelectorAll('button, a.pg-button, [role=menuitem]')].filter(e => e.offsetParent).map(e => (e.innerText || e.getAttribute('aria-label') || e.title || '').trim().replace(/\s+/g, ' ')).filter(Boolean).slice(0, 80));
  console.log(btns.join(' | '));
  await p.screenshot({ path: path.join(__dirname, 'out4', 'cv1.png') });
  await b.close();
})();
