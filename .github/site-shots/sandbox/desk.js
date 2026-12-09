// Phone shots of the sandbox panel at the full iPhone 15 Pro screen (393x852, 3x).
const { chromium, devices } = require('playwright');
const path = require('path');
const L = require('./lib');
const OUT = path.join(__dirname, 'out2');
const [,, url, name, scheme, mode] = process.argv;
(async () => {
  
  const browser = await chromium.launch();
  const context = await browser.newContext({ viewport: { width: +(process.env.VW||1440), height: +(process.env.VH||900) }, deviceScaleFactor: 2, userAgent: L.UA, colorScheme: scheme, storageState: L.STATE });
  await L.routeCdn(context);
  await context.addInitScript((sc) => { try { localStorage.setItem('pinegrap backend color scheme', sc); } catch (e) {} }, scheme);
  await context.addCookies([{ name: 'softwaremenustatus', value: 'expanded', domain: '127.0.0.1', path: '/' }, { name: 'prefers-color-scheme', value: scheme, domain: '127.0.0.1', path: '/pinegrap' }]);
  const page = await context.newPage();
  await page.goto(L.BASE + url, { waitUntil: 'networkidle', timeout: 90000 }).catch(() => {});
  await page.waitForTimeout(4000);
  await L.dismissBanners(page);
  if (mode === 'probe') {
    const info = await page.evaluate(() => {
      const out = [];
      document.querySelectorAll('main *, #content *, body > div *').forEach(el => {
        const r = el.getBoundingClientRect();
        if (r.height > 30 && r.width > 300 && el.children.length && (el.id || el.className) && out.length < 80) {
          const t = (el.innerText || '').trim().split('\n')[0].slice(0, 40);
          out.push(Math.round(r.top + scrollY) + 'px h' + Math.round(r.height) + ' ' + el.tagName + (el.id ? '#' + el.id : '') + '.' + String(el.className).split(' ').slice(0, 3).join('.') + ' | ' + t);
        }
      });
      return out.join('\n');
    });
    console.log(info);
    await page.screenshot({ path: path.join(OUT, name + '-full.png'), fullPage: true, scale: 'css' });
  }
  if (mode !== 'probe') {
    const scrollY = parseInt(process.argv[6] || '0', 10);
    await page.evaluate((y) => {
      const hide = (el) => { if (el) el.style.setProperty('display', 'none', 'important'); };
      hide(document.querySelector('#pg_dash_switch_row'));
      document.querySelectorAll('section.card').forEach(c => { const h = c.querySelector('h2,h3,.card-title'); if (h && /Set up your site/.test(h.textContent)) hide(c); });
      document.querySelectorAll('.toast, .toast-container').forEach(hide);
      window.scrollTo(0, y); if (window.__pre) window.__pre();
    }, scrollY);
    if (process.env.PRE) { await page.evaluate(process.env.PRE).catch(e => console.log('pre', String(e).slice(0, 200))); await page.waitForTimeout(1500); }
    await page.waitForTimeout(2500);
    await page.mouse.move(2, +(process.env.VH||900) - 2).catch(() => {});
    await page.screenshot({ path: path.join(OUT, name + '.png') });
    console.log('ok', name);
  }
  await browser.close();
})();
