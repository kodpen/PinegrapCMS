const { chromium } = require('playwright'); const L = require('./lib'); const path = require('path');
// node probe.js <url> <out-name> [scheme] [js-to-run-before-shot]
const [,, url, name, scheme, js, w, h] = process.argv;
(async () => {
  const sc = scheme || 'dark';
  const b = await chromium.launch(); const c = await b.newContext({ viewport: { width: +(w||1480), height: +(h||1000) }, deviceScaleFactor: 1, userAgent: L.UA, colorScheme: sc, storageState: L.STATE, timezoneId: 'America/New_York' });
  await L.routeCdn(c);
  await c.addInitScript((s) => { try { localStorage.setItem('pinegrap backend color scheme', s); } catch (e) {} }, sc);
  await c.addCookies([{ name: 'softwaremenustatus', value: 'expanded', domain: '127.0.0.1', path: '/' }, { name: 'prefers-color-scheme', value: sc, domain: '127.0.0.1', path: '/pinegrap' }]);
  const p = await c.newPage(); p.on('pageerror', e => console.log('pageerror', String(e).slice(0, 150)));
  await p.goto(L.BASE + url, { waitUntil: 'networkidle' }).catch(() => {}); await p.waitForTimeout(2500);
  await L.dismissBanners(p);
  if (js) { const r = await p.evaluate(js).catch(e => 'ERR ' + e); console.log('js:', typeof r === 'string' ? r.slice(0, 3000) : JSON.stringify(r).slice(0, 3000)); await p.waitForTimeout(2500); }
  console.log('url', p.url(), 'title', await p.title());
  console.log(await p.evaluate(() => [...document.querySelectorAll('button,a,[role=button]')].filter(x => x.offsetParent && x.getBoundingClientRect().width > 0).map(x => x.textContent.trim().replace(/\s+/g, ' ').slice(0, 60)).filter(t => t.length > 2).slice(0, 60).join(' | ')));
  await p.screenshot({ path: path.join(__dirname, 'out3', name + '.png') });
  await b.close();
})();
