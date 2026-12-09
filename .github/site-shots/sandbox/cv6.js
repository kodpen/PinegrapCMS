const { chromium } = require('playwright'); const L = require('./lib'); const path = require('path');
const [,, sc0, scale, mode] = process.argv; const sc = sc0 || 'dark';
(async () => {
  const b = await chromium.launch(); const c = await b.newContext({ viewport: { width: 1480, height: +(process.env.H || 860) }, deviceScaleFactor: +(scale || 1), userAgent: L.UA, colorScheme: sc, storageState: L.STATE, timezoneId: 'America/New_York', locale: 'en-US' });
  await L.routeCdn(c);
  await c.addInitScript((s) => { try { localStorage.setItem('pinegrap backend color scheme', s); } catch (e) {} }, sc);
  await c.addCookies([{ name: 'softwaremenustatus', value: 'expanded', domain: '127.0.0.1', path: '/' }, { name: 'prefers-color-scheme', value: sc, domain: '127.0.0.1', path: '/pinegrap' }]);
  const p = await c.newPage(); p.on('pageerror', e => console.log('pageerror', String(e).slice(0, 150)));
  p.on('response', r => { if (r.url().includes('image_editor_api') && r.request().method() === 'POST') r.text().then(t => console.log('API', r.status(), t.slice(0, 200))).catch(() => {}); });
  await p.goto(L.BASE + '/pinegrap/view_folders.php?folder=1#pg-image-edit=webinar-banner.png', { waitUntil: 'networkidle' }).catch(() => {}); await p.waitForTimeout(6000);
  await L.dismissBanners(p);
  if (mode === 'full') { await p.getByRole('button', { name: 'Full screen' }).filter({ visible: true }).first().click(); await p.waitForTimeout(1500); }
  const lb = p.locator('.pgie-langbtn');
  console.log('lang button', await lb.count(), await lb.first().isVisible().catch(() => false));
  await lb.first().click(); await p.waitForTimeout(3000);
  if (mode === 'draw' || process.env.DRAW) {
    await p.getByRole('button', { name: 'Draw all' }).filter({ visible: true }).first().click().catch(e => console.log('no draw all', String(e).slice(0, 100)));
    await p.waitForTimeout(25000);
  }
  console.log(await p.evaluate(() => (document.querySelector('.pgie-langbox') || {}).innerText || 'no box'));
  await p.mouse.move(5, 5);
  await p.screenshot({ path: path.join(__dirname, 'out4', 'cv6-' + sc + (mode ? '-' + mode : '') + '.png') });
  await b.close();
})();
