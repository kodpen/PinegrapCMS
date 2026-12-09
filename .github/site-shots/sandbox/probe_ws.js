const { chromium } = require('playwright'); const L = require('./lib');
(async () => {
  const b = await chromium.launch(); const c = await b.newContext({ viewport: { width: 1480, height: 1000 }, userAgent: L.UA, storageState: L.STATE });
  await L.routeCdn(c); const p = await c.newPage();
  await p.goto(L.BASE + '/pinegrap/workspace.php', { waitUntil: 'networkidle' }).catch(() => {}); await p.waitForTimeout(3000);
  console.log(await p.evaluate(() => {
    const m = [...document.querySelectorAll('*')].filter(e => /Photo shoot schedule|Which day for the photo shoot/.test(e.textContent) && e.children.length < 40 && e.getBoundingClientRect().height < 900 && e.getBoundingClientRect().height > 40).slice(0, 4);
    return m.map(e => e.tagName + ' ' + [...e.attributes].map(a => a.name + '=' + a.value.slice(0, 40)).join(' ')).join('\n');
  }));
  await p.goto(L.BASE + '/pinegrap/workspace_board.php', { waitUntil: 'networkidle' }).catch(() => {}); await p.waitForTimeout(3000);
  console.log(await p.evaluate(() => [...document.querySelectorAll('button,a')].filter(x => x.offsetParent && x.getBoundingClientRect().top < 120).map(x => (x.getAttribute('aria-label') || '') + '|' + (x.title || '') + '|' + x.textContent.trim().slice(0, 20) + '|' + x.className.slice(0, 40)).join('\n')));
  await b.close();
})();
