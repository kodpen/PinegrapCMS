const { chromium } = require('playwright'); const L = require('./lib'); const path = require('path');
(async () => {
  const b = await chromium.launch(); const c = await b.newContext({ viewport: { width: 1480, height: 1000 }, deviceScaleFactor: 1, userAgent: L.UA, colorScheme: 'dark', storageState: L.STATE, timezoneId: 'America/New_York' });
  await L.routeCdn(c);
  const p = await c.newPage();
  await p.goto(L.BASE + '/pinegrap/settings_firewall.php#pgset-scan', { waitUntil: 'networkidle' }).catch(() => {}); await p.waitForTimeout(2500);
  await L.dismissBanners(p);
  await p.click('#pg_scan_now'); 
  for (let i = 0; i < 100; i++) { await p.waitForTimeout(3000); const t = await p.textContent('#pg_scan_run_line').catch(() => ''); const dis = await p.$eval('#pg_scan_now', b => b.disabled).catch(() => true); if (i % 5 === 0) console.log(i, t); if (!dis && /Last scan/i.test(t)) { console.log('done', t); break; } }
  await p.waitForTimeout(1500);
  console.log(await p.evaluate(() => (document.getElementById('pg_scan_list') || {}).innerText.slice(0, 1500)));
  await b.close();
})();
