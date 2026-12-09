const { chromium } = require('playwright'); const L = require('./lib'); const path = require('path');
(async () => {
  const b = await chromium.launch(); const c = await b.newContext({ viewport: { width: 1480, height: 900 }, userAgent: L.UA, storageState: L.STATE });
  await L.routeCdn(c);
  const p = await c.newPage(); p.on('pageerror', e => console.log('pageerror', String(e).slice(0, 150)));
  for (const code of ['de', 'es', 'fr', 'tr']) {
    await p.goto(L.BASE + '/pinegrap/settings_languages.php', { waitUntil: 'networkidle' }).catch(() => {}); await p.waitForTimeout(1500);
    await L.dismissBanners(p);
    const sel = p.locator('#translation_add_language');
    const opts = await sel.evaluate(s => [...s.options].map(o => o.value + '=' + o.text).slice(0, 12).join(', '));
    if (!(await sel.evaluate((s, c) => [...s.options].some(o => o.value === c), code))) { console.log('no option', code, opts); continue; }
    await sel.selectOption(code);
    await p.locator('button', { hasText: 'Add a language' }).first().click();
    await p.waitForLoadState('networkidle').catch(() => {}); await p.waitForTimeout(1500);
    console.log(code, 'done', p.url());
  }
  await p.screenshot({ path: path.join(__dirname, 'out4', 'lang1.png') });
  await b.close();
})();
