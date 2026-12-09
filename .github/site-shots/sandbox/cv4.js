const { chromium } = require('playwright'); const L = require('./lib'); const path = require('path');
(async () => {
  const b = await chromium.launch(); const c = await b.newContext({ viewport: { width: 1480, height: 900 }, userAgent: L.UA, storageState: L.STATE, colorScheme: 'dark' });
  await L.routeCdn(c);
  await c.addInitScript(() => { try { localStorage.setItem('pinegrap backend color scheme', 'dark'); } catch (e) {} });
  const p = await c.newPage(); p.on('pageerror', e => console.log('pageerror', String(e).slice(0, 150)));
  await p.goto(L.BASE + '/pinegrap/view_folders.php', { waitUntil: 'networkidle' }).catch(() => {}); await p.waitForTimeout(2500);
  await L.dismissBanners(p);
  await p.locator('button', { hasText: /^New$/ }).filter({ visible: true }).first().click(); await p.waitForTimeout(800);
  await p.getByText('New Image', { exact: true }).filter({ visible: true }).first().click(); await p.waitForTimeout(1200);
  await p.locator('input:focus').fill('probe-' + Date.now());
  await p.getByRole('button', { name: 'Create' }).filter({ visible: true }).first().click(); await p.waitForTimeout(6000);
  await p.getByText('Start from a design', { exact: true }).filter({ visible: true }).first().click(); await p.waitForTimeout(2500);
  const t = await p.evaluate(() => [...document.querySelectorAll('.pgie-root button, [class*=pgie] button')].filter(e => e.offsetParent).map(e => (e.innerText || e.getAttribute('aria-label') || e.title || '').trim().replace(/\s+/g, ' ')).filter(Boolean).slice(0, 150));
  console.log(t.join(' | '));
  await p.screenshot({ path: path.join(__dirname, 'out4', 'cv3.png') });
    await b.close();
})();
