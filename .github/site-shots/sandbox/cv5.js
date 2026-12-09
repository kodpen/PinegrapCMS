const { chromium } = require('playwright'); const L = require('./lib'); const path = require('path');
(async () => {
  const b = await chromium.launch(); const c = await b.newContext({ viewport: { width: 1480, height: 900 }, userAgent: L.UA, storageState: L.STATE, colorScheme: 'dark' });
  await L.routeCdn(c);
  await c.addInitScript(() => { try { localStorage.setItem('pinegrap backend color scheme', 'dark'); } catch (e) {} });
  const p = await c.newPage(); p.on('pageerror', e => console.log('pageerror', String(e).slice(0, 150)));
  p.on('response', r => { if (r.url().includes('image_editor_api')) r.text().then(t => console.log('API', r.status(), t.slice(0, 160))).catch(() => {}); });
  await p.goto(L.BASE + '/pinegrap/view_folders.php', { waitUntil: 'networkidle' }).catch(() => {}); await p.waitForTimeout(2500);
  await L.dismissBanners(p);
  await p.locator('button', { hasText: /^New$/ }).filter({ visible: true }).first().click(); await p.waitForTimeout(800);
  await p.getByText('New Image', { exact: true }).filter({ visible: true }).first().click(); await p.waitForTimeout(1200);
  await p.locator('input:focus').fill('webinar-banner');
  await p.getByRole('button', { name: 'Create' }).filter({ visible: true }).first().click(); await p.waitForTimeout(6000);
  await p.getByText('Start from a design', { exact: true }).filter({ visible: true }).first().click(); await p.waitForTimeout(2500);
  await p.getByText('Webinar banner', { exact: true }).filter({ visible: true }).first().click(); await p.waitForTimeout(2500);
  await p.screenshot({ path: path.join(__dirname, 'out4', 'cv5a.png') });
  const create = p.getByRole('button', { name: 'Create' }).filter({ visible: true });
  if (await create.count()) { await create.first().click(); await p.waitForTimeout(3000); }
  await p.screenshot({ path: path.join(__dirname, 'out4', 'cv5b.png') });
  await p.getByRole('button', { name: 'Save', exact: true }).filter({ visible: true }).first().click(); await p.waitForTimeout(6000);
  await p.screenshot({ path: path.join(__dirname, 'out4', 'cv5c.png') });
  await b.close();
})();
