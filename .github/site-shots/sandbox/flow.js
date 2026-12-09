const { chromium } = require('playwright'); const L = require('./lib'); const path = require('path');
const [,, step, arg, scheme] = process.argv;
(async () => {
  const sc = scheme || 'dark';
  const b = await chromium.launch(); const c = await b.newContext({ viewport: { width: 1480, height: 1000 }, deviceScaleFactor: 2, userAgent: L.UA, colorScheme: sc, storageState: L.STATE });
  await L.routeCdn(c);
  await c.addInitScript((s) => { try { localStorage.setItem('pinegrap backend color scheme', s); } catch (e) {} }, sc);
  await c.addCookies([{ name: 'softwaremenustatus', value: 'expanded', domain: '127.0.0.1', path: '/' }, { name: 'prefers-color-scheme', value: sc, domain: '127.0.0.1', path: '/pinegrap' }]);
  const p = await c.newPage(); p.on('pageerror', e => console.log('pageerror', String(e).slice(0, 150)));
  await p.goto(L.BASE + (step === 'open' ? arg : '/pinegrap/workspace_flows.php'), { waitUntil: 'networkidle' }).catch(() => {}); await p.waitForTimeout(3000);
  if (step === 'new') {
    await p.getByText('New flow', { exact: true }).first().click(); await p.waitForTimeout(2500);
    console.log(await p.evaluate(() => [...document.querySelectorAll('button,a,[role=button],[data-key]')].filter(x => x.offsetParent && x.getBoundingClientRect().width > 0).map(x => (x.getAttribute('data-key') || '') + '|' + x.textContent.trim().replace(/\s+/g, ' ').slice(0, 70)).filter(t => t.length > 3).slice(0, 80).join('\n')));
    await p.screenshot({ path: path.join(__dirname, 'out2', 'f-new.png') });
  }
  if (step === 'pick') {
    await p.getByText('New flow', { exact: true }).first().click(); await p.waitForTimeout(2500);
    await p.getByText(arg, { exact: false }).first().click(); await p.waitForTimeout(3000);
    for (const t of ['Use this flow', 'Use', 'Create', 'Make the flow', 'Start']) { const el = p.getByRole('button', { name: t, exact: true }); if (await el.count()) { await el.first().click().catch(() => {}); await p.waitForTimeout(3000); break; } }
    console.log('url', p.url());
    await p.screenshot({ path: path.join(__dirname, 'out2', 'f-pick.png') });
  }
  if (step === 'open') { await p.screenshot({ path: path.join(__dirname, 'out2', 'f-open-' + sc + '.png') }); console.log('url', p.url()); }
  await b.close();
})();
