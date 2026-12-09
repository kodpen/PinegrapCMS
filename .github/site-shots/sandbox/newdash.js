const { chromium } = require('playwright');
const path = require('path');
(async () => {
  const browser = await chromium.launch();
  const context = await browser.newContext({ viewport: { width: 1440, height: 900 }, userAgent: require('./lib').UA, storageState: path.join(__dirname, 'state.json') });
  const page = await context.newPage();
  await page.goto('http://127.0.0.1:8000/pinegrap/welcome.php', { waitUntil: 'networkidle', timeout: 90000 }).catch(() => {});
  const on = await page.$eval('#pg_dash_switch', b => b.checked).catch(() => null);
  console.log('switch was', on);
  if (on === false) {
    await Promise.all([page.waitForNavigation({ timeout: 30000 }).catch(() => {}), page.click('label[for=pg_dash_switch]')]);
    await page.waitForLoadState('networkidle').catch(() => {});
  }
  await page.waitForTimeout(3000);
  console.log('switch now', await page.$eval('#pg_dash_switch', b => b.checked).catch(() => null));
  await page.screenshot({ path: path.join(__dirname, 'out', '_probe_newdash.png') });
  await page.screenshot({ path: path.join(__dirname, 'out', '_probe_newdash_full.png'), fullPage: true });
  await context.storageState({ path: path.join(__dirname, 'state.json') });
  await browser.close();
})();
