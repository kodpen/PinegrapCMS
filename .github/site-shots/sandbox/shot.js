const { chromium } = require('playwright'); const L = require('./lib'); const path = require('path');
// node shot.js <url> <name> <scheme> [js] [w] [h] [scale]
const [,, url, name, scheme, js, w, h, scale] = process.argv;
(async () => {
  const sc = scheme || 'dark';
  const b = await chromium.launch(); const c = await b.newContext({ viewport: { width: +(w||1480), height: +(h||1000) }, deviceScaleFactor: +(scale||2), userAgent: L.UA, colorScheme: sc, storageState: L.STATE, timezoneId: 'America/New_York', locale: 'en-US' });
  await L.routeCdn(c);
  await c.addInitScript((s) => { try { localStorage.setItem('pinegrap backend color scheme', s); } catch (e) {} }, sc);
  await c.addCookies([{ name: 'softwaremenustatus', value: 'expanded', domain: '127.0.0.1', path: '/' }, { name: 'prefers-color-scheme', value: sc, domain: '127.0.0.1', path: '/pinegrap' }]);
  const p = await c.newPage(); p.on('pageerror', e => console.log('pageerror', String(e).slice(0, 150)));
  await p.goto(L.BASE + url, { waitUntil: 'networkidle' }).catch(() => {}); await p.waitForTimeout(2500);
  await L.dismissBanners(p); await L.closeToasts(p);
  if (js) { const r = await p.evaluate(js).catch(e => 'ERR ' + e); console.log('js:', typeof r === 'string' ? r.slice(0, 2000) : JSON.stringify(r).slice(0, 2000)); await p.waitForTimeout(1500); }
  await p.mouse.move(5, 995);
  await p.screenshot({ path: path.join(__dirname, 'out3', name + '.png') });
  await b.close();
})();
