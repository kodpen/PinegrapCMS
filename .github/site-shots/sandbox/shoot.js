// Takes README screenshots from the sandbox, using the logged-in state in
// state.json (seed_ws.js). Usage: node shoot.js <out-dir> [only-name ...]
//
// Sandbox state these shots expect: demo and workspace seeds run, tours marked
// seen, the store template opened and published as design 767, the new
// dashboard switched on with three goals.
const { chromium, devices } = require('playwright');
const path = require('path');
const fs = require('fs');
const L = require('./lib');

const OUT = process.argv[2] || path.join(__dirname, 'out');
const ONLY = process.argv.slice(3);
fs.mkdirSync(OUT, { recursive: true });

// The editor wants a canvas of at least 1200 px for the desktop layout, so it
// is taken at 1728x1080 (same 16:10 shape as the 1440x900 panel shots).
const DESKTOP = [
  { name: 'dashboard', url: '/pinegrap/welcome.php', wait: 4000 },
  { name: 'editor', url: '/pinegrap/edit_system_style.php?id=767', wait: 3000, editor: 'Campaign', viewport: { width: 1728, height: 1080 } },
  { name: 'orders', url: '/pinegrap/view_orders.php', wait: 2500 },
  { name: 'workspace', url: '/pinegrap/workspace.php', wait: 4000 },
  { name: 'board', url: '/pinegrap/workspace_board.php', wait: 4000 },
  { name: 'store', url: '/home', wait: 2500, site: true },
];
const MOBILE = [
  { name: 'm-dashboard', url: '/pinegrap/welcome.php', wait: 4000 },
  { name: 'm-workspace', url: '/pinegrap/workspace.php', wait: 4000 },
  { name: 'm-store', url: '/home', wait: 2500, site: true },
  { name: 'm-product', url: '/home', wait: 2500, site: true, scrollTo: 'Technology that keeps up with you' },
];

async function prepareEditor(page, pick) {
  await L.takeOver(page);
  await L.closeToasts(page);
  const frame = page.frames().find(f => f !== page.mainFrame());
  const row = page.locator('#sd-tree-list .sd-tree-lbl', { hasText: new RegExp('^' + pick + '$') }).first();
  await row.click().catch(e => console.log('tree', String(e).slice(0, 120)));
  await page.waitForTimeout(800);
  // Selecting scrolls the canvas to the element; back to the top so the
  // header shows above the selected block.
  if (frame) await frame.evaluate(() => window.scrollTo(0, 0)).catch(() => {});
  await page.waitForTimeout(800);
  await L.closeToasts(page);
}

async function run(list, contextOptions, suffix) {
  const browser = await chromium.launch();
  for (const t of list) {
    if (ONLY.length && !ONLY.includes(t.name)) continue;
    // Site pages are shot as a visitor: no admin toolbar or edit buttons.
    const opts = t.site ? { ...contextOptions } : { ...contextOptions, storageState: L.STATE };
    if (t.viewport && !contextOptions.isMobile) opts.viewport = t.viewport;
    const context = await browser.newContext(opts);
    await L.routeCdn(context);
    // The panel keeps the last theme in localStorage and a cookie; set both to
    // the scheme of this run so the emulated media query is not overruled.
    const scheme = contextOptions.colorScheme || 'light';
    await context.addInitScript((sc) => { try { localStorage.setItem('pinegrap backend color scheme', sc); } catch (e) {} }, scheme);
    await context.addCookies([{ name: 'prefers-color-scheme', value: scheme, domain: '127.0.0.1', path: '/pinegrap' }]);
    const page = await context.newPage();
    try {
      await page.goto(L.BASE + t.url, { waitUntil: 'networkidle', timeout: 90000 }).catch(() => {});
      await page.waitForTimeout(t.wait || 1500);
      await L.dismissBanners(page);
      if (t.editor) await prepareEditor(page, t.editor);
      if (t.scrollTo) {
        await page.waitForTimeout(1000);
        await page.evaluate((text) => {
          const el = Array.from(document.querySelectorAll('h1,h2,h3,h4')).find(e => e.textContent.indexOf(text) !== -1);
          if (el) window.scrollTo({ top: el.getBoundingClientRect().top + window.scrollY - 24, behavior: 'instant' });
        }, t.scrollTo);
        await page.waitForTimeout(800);
      }
      await page.mouse.move(2, (opts.viewport || { height: 900 }).height - 2).catch(() => {});
      await page.waitForTimeout(300);
      const file = path.join(OUT, t.name + suffix + '.png');
      await page.screenshot({ path: file });
      console.log('ok', path.basename(file), page.url());
    } catch (e) {
      console.log('fail', t.name + suffix, String(e).slice(0, 200));
    }
    await L.leave(page);
    await context.close();
  }
  await browser.close();
}

(async () => {
  const desk = { viewport: { width: 1440, height: 900 }, deviceScaleFactor: 2, userAgent: L.UA };
  // SCHEMES=dark (or light) limits a run to one theme.
  const schemes = (process.env.SCHEMES || 'light,dark').split(',');
  const phone = devices['iPhone 15 Pro'] || devices['iPhone 14 Pro'] || devices['iPhone 13'];
  if (schemes.includes('light')) await run(DESKTOP, { ...desk, colorScheme: 'light' }, '-light');
  if (schemes.includes('dark')) await run(DESKTOP.filter(t => !t.site), { ...desk, colorScheme: 'dark' }, '-dark');
  if (schemes.includes('light')) await run(MOBILE, { ...phone, colorScheme: 'light' }, '-light');
  if (schemes.includes('dark')) await run(MOBILE.filter(t => !t.site), { ...phone, colorScheme: 'dark' }, '-dark');
  const missed = L.missedCdn();
  if (missed.length) console.log('CDN files not served locally:', missed.join('\n  '));
})();
