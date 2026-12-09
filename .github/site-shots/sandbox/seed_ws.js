// Logs in to the sandbox panel and runs the Workspace seed (English panel).
const { chromium } = require('playwright');

const BASE = 'http://127.0.0.1:8000';

(async () => {
  const browser = await chromium.launch();
  const context = await browser.newContext({ viewport: { width: 1440, height: 900 } });
  const page = await context.newPage();
  await page.goto(BASE + '/pinegrap/', { waitUntil: 'domcontentloaded' });
  await page.fill('#email_address', 'admin');
  await page.fill('#password', 'sandbox-admin');
  await Promise.all([
    page.waitForNavigation({ waitUntil: 'domcontentloaded' }),
    page.click('input[type=submit]'),
  ]);
  console.log('after login:', page.url());
  const res = await page.goto(BASE + '/pinegrap/_seed_workspace.php?lang=en&seed=1', { waitUntil: 'domcontentloaded', timeout: 280000 });
  const text = await page.evaluate(() => document.body.innerText);
  console.log('seed status', res.status());
  console.log(text.split('\n').slice(-40).join('\n'));
  await context.storageState({ path: __dirname + '/state.json' });
  await browser.close();
})();
