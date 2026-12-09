const { chromium } = require('playwright'); const L = require('./lib'); const path = require('path');
const [,, mode, sc0] = process.argv; const sc = sc0 || 'dark';
(async () => {
  const b = await chromium.launch(); const c = await b.newContext({ viewport: { width: 1480, height: 1000 }, deviceScaleFactor: mode === 'final' ? 2 : 1, userAgent: L.UA, colorScheme: sc, storageState: L.STATE, timezoneId: 'America/New_York', locale: 'en-US' });
  await L.routeCdn(c);
  await c.addInitScript((s) => { try { localStorage.setItem('pinegrap backend color scheme', s); } catch (e) {} }, sc);
  await c.addCookies([{ name: 'softwaremenustatus', value: 'expanded', domain: '127.0.0.1', path: '/' }, { name: 'prefers-color-scheme', value: sc, domain: '127.0.0.1', path: '/pinegrap' }]);
  const p = await c.newPage();
  await p.goto(L.BASE + '/pinegrap/api_settings.php', { waitUntil: 'networkidle' }).catch(() => {}); await p.waitForTimeout(2000);
  await L.dismissBanners(p);
  await p.getByRole('button', { name: 'New Application' }).click(); await p.waitForTimeout(1500);
  await p.getByRole('button', { name: /Continue/ }).click(); await p.waitForTimeout(1500);
  const vis = async () => p.evaluate(() => [...document.querySelectorAll('input,select,textarea,button')].filter(e => e.offsetParent && e.closest('.offcanvas, .modal, [role=dialog], .pg-drawer')).map(e => e.tagName + '#' + (e.id||'') + '[' + (e.name||'') + ']=' + (e.type === 'checkbox' ? e.checked : (e.value || e.textContent || '').trim().replace(/\s+/g,' ').slice(0, 40))).slice(0, 50).join(' | '));
  console.log('STEP2', await vis());
  await p.screenshot({ path: path.join(__dirname, 'out3', 'api-step2.png') });
  if (mode === 'create' || mode === 'final') {
    await p.getByPlaceholder('For example: marketplace sync').fill('Claude'); await p.waitForTimeout(300);
    await p.getByPlaceholder('What is it used for?').fill('Claude connects with each person\'s own sign-in').catch(()=>{});
    await p.getByRole('button', { name: 'All read', exact: true }).click().catch(()=>{}); await p.waitForTimeout(600);
    const btn = p.getByRole('button', { name: /Create|Continue|Save/ }).last(); await btn.click(); await p.waitForTimeout(2500);
    console.log('STEP3', await vis());
    await p.screenshot({ path: path.join(__dirname, 'out3', mode === 'final' ? 'feat-ai-' + sc + '.png' : 'api-step3.png') });
  }
  await b.close();
})();
