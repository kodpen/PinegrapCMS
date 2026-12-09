const { chromium } = require('playwright');
const path = require('path');
const UA = 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/142.0.0.0 Safari/537.36';
(async () => {
  const browser = await chromium.launch();
  const context = await browser.newContext({ viewport: { width: 1440, height: 900 }, userAgent: UA, storageState: path.join(__dirname, 'state.json') });
  const page = await context.newPage();
  await page.goto('http://127.0.0.1:8000/pinegrap/welcome.php', { waitUntil: 'networkidle', timeout: 90000 }).catch(() => {});
  const res = await page.evaluate(async () => {
    const goals = [
      { name: 'December revenue', metric: 'revenue', target: 40000, span: 'month' },
      { name: 'Orders this month', metric: 'orders', target: 120, span: 'month' },
      { name: 'Visits this week', metric: 'visits', target: 2500, span: 'week' },
    ];
    const r = await fetch('api.php', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ action: 'dashboard_personal_save', token: window.software_token, part: 'goals', value: goals }) });
    return await r.text();
  });
  console.log(res.slice(0, 400));
  await browser.close();
})();
