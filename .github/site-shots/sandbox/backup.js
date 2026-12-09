const { chromium } = require('playwright');
const path = require('path');
const UA = 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/142.0.0.0 Safari/537.36';
(async () => {
  const browser = await chromium.launch();
  const context = await browser.newContext({ viewport: { width: 1440, height: 900 }, userAgent: UA, storageState: path.join(__dirname, 'state.json') });
  const page = await context.newPage();
  await page.goto('http://127.0.0.1:8000/pinegrap/backups.php', { waitUntil: 'networkidle', timeout: 90000 }).catch(() => {});
  console.log('url', page.url());
  await page.fill('#backup_folder_name', 'before-launch').catch(e => console.log('fill', String(e).slice(0, 100)));
  await page.click('#backup').catch(e => console.log('click', String(e).slice(0, 100)));
  for (let i = 0; i < 120; i++) {
    await page.waitForTimeout(1000);
    const log = await page.evaluate(() => { const l = document.querySelector('.logbox'); return l ? l.innerText.slice(-200) : ''; }).catch(() => '');
    if (i % 10 === 0) console.log(i, JSON.stringify(log));
    if (/complete|finished|tamam|done|success/i.test(log)) { console.log('done', log); break; }
  }
  await page.waitForTimeout(2000);
  await page.screenshot({ path: path.join(__dirname, 'out', '_probe_backup.png') });
  await browser.close();
})();
