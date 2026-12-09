const { chromium } = require('playwright'); const L = require('./lib'); const path = require('path');
(async () => {
  const b = await chromium.launch(); const c = await b.newContext({ viewport: { width: 1480, height: 900 }, userAgent: L.UA, storageState: L.STATE, colorScheme: 'dark' });
  await L.routeCdn(c);
  const p = await c.newPage(); p.on('pageerror', e => console.log('pageerror', String(e).slice(0, 150)));
  await p.goto(L.BASE + '/pinegrap/view_folders.php', { waitUntil: 'networkidle' }).catch(() => {}); await p.waitForTimeout(2500);
  await L.dismissBanners(p);
  await p.locator('button', { hasText: /^New$/ }).filter({ visible: true }).first().click(); await p.waitForTimeout(1000);
  const items = await p.evaluate(() => [...document.querySelectorAll('[role=menuitem], .dropdown-item, .pg-menu-item, li button')].filter(e => e.offsetParent).map(e => (e.innerText || '').trim().replace(/\s+/g, ' ')).filter(Boolean));
  console.log(items.join(' | '));
  await p.getByText('New Image', { exact: true }).filter({ visible: true }).first().click(); await p.waitForTimeout(4000);
  const t = await p.evaluate(() => [...document.querySelectorAll('button, h2, h3, [role=tab]')].filter(e => e.offsetParent).map(e => (e.innerText || e.getAttribute('aria-label') || '').trim().replace(/\s+/g, ' ')).filter(Boolean).slice(0, 120));
  console.log('AFTER:', t.join(' | '));
  await p.screenshot({ path: path.join(__dirname, 'out4', 'cv2.png') });
  await b.close();
})();
