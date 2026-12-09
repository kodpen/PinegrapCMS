const { chromium } = require('playwright'); const L = require('./lib'); const path = require('path');
(async () => {
  const b = await chromium.launch(); const c = await b.newContext({ viewport: { width: 1480, height: 1000 }, deviceScaleFactor: 1, userAgent: L.UA, colorScheme: 'dark', storageState: L.STATE, timezoneId: 'America/New_York' });
  await L.routeCdn(c);
  await c.addInitScript(() => { try { localStorage.setItem('pinegrap backend color scheme', 'dark'); } catch (e) {} });
  const p = await c.newPage();
  await p.goto(L.BASE + '/pinegrap/workspace_flows.php?flow=1', { waitUntil: 'networkidle' }).catch(() => {}); await p.waitForTimeout(2500);
  await L.dismissBanners(p);
  await p.getByRole('button', { name: 'Fit to the screen' }).click(); await p.waitForTimeout(800);
  const head = p.locator('.wsf-node-head', { hasText: /Complete with an assistant/i }).first();
  await head.click(); await p.waitForTimeout(1500);
  await p.fill('#wsf-f1', 'Check the text before it goes live'); await p.waitForTimeout(400);
  await p.selectOption('#wsf-f2', 'claude'); await p.waitForTimeout(800);
  const ta = p.locator('.wsf-side-panel textarea').first();
  if (await ta.count()) { await ta.fill('[ ] Every link on the page opens\n[ ] Product names match the catalog\n[ ] No price is missing'); }
  await p.waitForTimeout(3000);
  console.log(await p.evaluate(() => [...document.querySelectorAll('button')].filter(x => x.offsetParent && /problem/i.test(x.textContent)).map(x => x.textContent.trim()).join('|')));
  const pb = p.locator('button', { hasText: /Problems/ }).first();
  if (await pb.count()) { await pb.click(); await p.waitForTimeout(800); console.log(await p.evaluate(() => [...document.querySelectorAll('.wsf-problem-text')].map(e => e.textContent.trim()).join(' || '))); }
  await p.screenshot({ path: path.join(__dirname, 'out3', 'flow-fill.png') });
  await b.close();
})();
