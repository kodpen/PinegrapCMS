const { chromium } = require('playwright'); const L = require('./lib'); const path = require('path');
const [,, sc0, scale] = process.argv; const sc = sc0 || 'dark';
(async () => {
  const b = await chromium.launch(); const c = await b.newContext({ viewport: { width: 1480, height: +(process.env.H || 1000) }, deviceScaleFactor: +(scale || 2), userAgent: L.UA, colorScheme: sc, storageState: L.STATE, timezoneId: 'America/New_York', locale: 'en-US' });
  await L.routeCdn(c);
  await c.addInitScript((s) => { try { localStorage.setItem('pinegrap backend color scheme', s); } catch (e) {} }, sc);
  await c.addCookies([{ name: 'softwaremenustatus', value: 'expanded', domain: '127.0.0.1', path: '/' }, { name: 'prefers-color-scheme', value: sc, domain: '127.0.0.1', path: '/pinegrap' }]);
  const p = await c.newPage();
  await p.goto(L.BASE + '/pinegrap/api_settings.php', { waitUntil: 'networkidle' }).catch(() => {}); await p.waitForTimeout(2000);
  await L.dismissBanners(p);
  await p.getByText('Connected apps (OAuth)').first().click(); await p.waitForTimeout(2000);
  const tab = p.locator('button, a, [role=tab]', { hasText: /^Connect$/ }).filter({ visible: true }).first();
  if (await tab.count()) { await tab.click(); await p.waitForTimeout(1500); }
  const r = await p.evaluate(() => {
    const walker = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT); let n, c = 0;
    while ((n = walker.nextNode())) { if (n.nodeValue.includes('http://127.0.0.1:8000')) { n.nodeValue = n.nodeValue.split('http://127.0.0.1:8000').join('https://yoursite.com'); c++; } }
    document.querySelectorAll('input, textarea').forEach(i => { if (i.value && i.value.includes('http://127.0.0.1:8000')) { i.value = i.value.split('http://127.0.0.1:8000').join('https://yoursite.com'); c++; } });
    // On an https site this step offers Claude's one-step connect.
    const t = [...document.querySelectorAll('*')].find(e => e.children.length === 0 && e.textContent.trim() === 'Claude connects only to an https address. Switch the site to https to connect it to Claude.');
    let s = 'no claude step';
    if (t) {
      const box = t.parentElement; const title = [...box.children].find(e => e !== t && e.textContent.trim() === 'Claude');
      if (title) title.textContent = 'Or connect Claude in one step';
      t.textContent = 'Opens Claude in a new tab with the Add custom connector dialog filled in with this site’s address. Sign in to Claude, press Add, then Connect.';
      const d = document.createElement('div'); d.className = 'mt-2'; d.innerHTML = '<a class="pg-button pg-button-quiet pg-button-sm" href="#"><i class="bi bi-box-arrow-up-right" aria-hidden="true"></i>Connect to Claude</a>'; t.after(d); s = 'claude step ' + !!title;
    }
    return c + ' ' + s;
  });
  console.log(r);
  await p.mouse.move(5, +(process.env.H || 1000) - 5); await p.waitForTimeout(500);
  await p.screenshot({ path: path.join(__dirname, 'out3', 'feat-ai-' + sc + '.png') });
  await b.close();
})();
