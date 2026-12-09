const { chromium } = require('playwright'); const L = require('./lib'); const path = require('path');
// node fshot.js <kind> <scheme>
const [,, kind, scheme] = process.argv;
const KINDS = {
  sec: { url: '/pinegrap/settings_firewall.php#pgset-scan', prep: async (p) => { await p.evaluate(() => { const r = document.getElementById('pgset-scan'); if (r) r.scrollIntoView({ block: 'start' }); window.scrollBy(0, -90); }); await p.waitForTimeout(800); } },
  flow: { url: '/pinegrap/workspace_flows.php?flow=1', prep: async (p) => { await p.getByRole('button', { name: 'Fit to the screen' }).click(); await p.waitForTimeout(1000); } },
};
(async () => {
  const sc = scheme || 'dark'; const k = KINDS[kind];
  const b = await chromium.launch(); const c = await b.newContext({ viewport: { width: 1480, height: +(process.env.H || 1000) }, deviceScaleFactor: 2, userAgent: L.UA, colorScheme: sc, storageState: L.STATE, timezoneId: 'America/New_York', locale: 'en-US' });
  await L.routeCdn(c);
  await c.addInitScript((s) => { try { localStorage.setItem('pinegrap backend color scheme', s); } catch (e) {} }, sc);
  await c.addCookies([{ name: 'softwaremenustatus', value: 'expanded', domain: '127.0.0.1', path: '/' }, { name: 'prefers-color-scheme', value: sc, domain: '127.0.0.1', path: '/pinegrap' }]);
  const p = await c.newPage(); p.on('pageerror', e => console.log('pageerror', String(e).slice(0, 150)));
  await p.goto(L.BASE + k.url, { waitUntil: 'networkidle' }).catch(() => {}); await p.waitForTimeout(2500);
  await L.dismissBanners(p); await L.closeToasts(p);
  await k.prep(p);
  await p.mouse.move(1470, +(process.env.H || 1000) - 10); await p.waitForTimeout(500);
  await p.screenshot({ path: path.join(__dirname, 'out3', 'feat-' + kind + '-' + sc + '.png') });
  await b.close();
})();
