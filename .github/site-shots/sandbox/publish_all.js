// Publishes every page of the design (the template's pages leave Drafts).
const { chromium } = require('playwright');
const path = require('path');
const L = require('./lib');
(async () => {
  const browser = await chromium.launch();
  const context = await browser.newContext({ viewport: { width: 1728, height: 1080 }, userAgent: L.UA, storageState: L.STATE });
  await L.routeCdn(context);
  const page = await context.newPage();
  page.on('dialog', d => { console.log('dialog', d.message().slice(0, 200)); d.accept().catch(() => {}); });
  await page.goto(L.BASE + '/pinegrap/edit_system_style.php?id=767', { waitUntil: 'networkidle', timeout: 90000 }).catch(() => {});
  await page.waitForTimeout(3000);
  await L.takeOver(page);
  await page.click('#sd-publish-more');
  await page.waitForTimeout(600);
  await page.getByText('Publish every page of the design').click();
  for (let i = 0; i < 60; i++) {
    await page.waitForTimeout(1000);
    // A confirmation dialog of the editor's own, if any.
    const btn = await page.$('.dialog.show .btn.theme-primary, .modal.show .btn-primary, .dialog.show .btn.theme-success');
    if (btn && await btn.isVisible().catch(() => false)) { console.log('confirm', (await btn.innerText()).slice(0, 60)); await btn.click().catch(() => {}); }
    const toast = await page.evaluate(() => Array.from(document.querySelectorAll('.sd-toast, .toast, .pg-toast')).map(t => t.innerText.replace(/\s+/g, ' ').slice(0, 160)).join(' | ')).catch(() => '');
    if (toast) console.log(i, toast);
    const drafts = await page.evaluate(() => document.querySelectorAll('.sd-tab-draft, .sd-draft-chip').length).catch(() => -1);
    if (i > 5 && drafts === 0) break;
  }
  await page.screenshot({ path: path.join(__dirname, 'out', '_after_publish.png') });
  await L.leave(page);
  await browser.close();
})();
