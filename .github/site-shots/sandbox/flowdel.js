const { chromium } = require('playwright'); const L = require('./lib'); const path = require('path');
(async () => {
  const b = await chromium.launch(); const c = await b.newContext({ viewport: { width: 1480, height: 1000 }, deviceScaleFactor: 1, userAgent: L.UA, colorScheme: 'dark', storageState: L.STATE, timezoneId: 'America/New_York' });
  await L.routeCdn(c);
  const p = await c.newPage();
  await p.goto(L.BASE + '/pinegrap/workspace_flows.php?flow=1', { waitUntil: 'networkidle' }).catch(() => {}); await p.waitForTimeout(2500);
  await L.dismissBanners(p);
  await p.getByRole('button', { name: 'Fit to the screen' }).click(); await p.waitForTimeout(800);
  const head = p.locator('.wsf-node-head', { hasText: /Complete with an assistant/i }).first();
  console.log('boxes', await p.locator('.wsf-node-head', { hasText: /Complete with an assistant/i }).count());
  await head.click(); await p.waitForTimeout(1200);
  await p.keyboard.press('Delete'); await p.waitForTimeout(1500);
  const confirm = p.locator('button', { hasText: /^(Delete|Remove)( the box)?$/ });
  if (await confirm.count()) { await confirm.first().click().catch(() => {}); await p.waitForTimeout(1500); }
  await p.waitForTimeout(2500);
  console.log('left', await p.locator('.wsf-node-head', { hasText: /Complete with an assistant/i }).count());
  console.log(await p.evaluate(() => [...document.querySelectorAll('button,span')].filter(x => x.offsetParent && /problem|saved/i.test(x.textContent) && x.textContent.length < 40).map(x => x.textContent.trim()).join('|')));
  await p.screenshot({ path: path.join(__dirname, 'out3', 'flow-del.png') });
  await b.close();
})();
