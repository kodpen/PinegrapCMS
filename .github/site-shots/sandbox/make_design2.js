// Opens the designer in add mode from a design template and saves it, so the
// sandbox has a real designer site for the editor screenshot.
// Usage: node make_design.js <template-id> [look] [palette]
const { chromium } = require('playwright');
const path = require('path');

const BASE = 'http://127.0.0.1:8000';
const TPL = process.argv[2] || 'pinegrap-store';
const LOOK = process.argv[3];
const PALETTE = process.argv[4];

(async () => {
  const browser = await chromium.launch();
  const context = await browser.newContext({
    viewport: { width: 1440, height: 900 },
    storageState: path.join(__dirname, 'state.json'),
  });
  const page = await context.newPage();
  await page.addInitScript(()=>{document.addEventListener('DOMContentLoaded',()=>{const st=document.createElement('style');st.textContent='.pg-tour-veil,.pg-tour,[class*=pg-tour]{display:none!important;pointer-events:none!important}';document.head.appendChild(st);});});
  page.on('pageerror', e => console.log('pageerror', String(e).slice(0, 200)));
  let url = BASE + '/pinegrap/add_system_style.php?start=template&template=' + encodeURIComponent(TPL);
  if (LOOK !== undefined) url += '&look=' + encodeURIComponent(LOOK);
  if (PALETTE !== undefined) url += '&palette=' + encodeURIComponent(PALETTE);
  await page.goto(url, { waitUntil: 'domcontentloaded', timeout: 60000 });
  console.log('opened', page.url());

  // The editor asks for the template's pages behind a curtain; wait until the
  // page tabs exist and no curtain is shown.
  for (let i = 0; i < 90; i++) {
    const state = await page.evaluate(() => {
      const curtain = document.querySelector('.sd-preparing, #sd-preparing, [data-sd-preparing]');
      const tabs = document.querySelectorAll('.sd-page-tab, [data-page-tab], #sd-page-tabs [data-id]').length;
      return { curtain: !!(curtain && curtain.offsetParent !== null), tabs };
    }).catch(() => ({ curtain: true, tabs: 0 }));
    if (i % 5 === 0) console.log('wait', i, JSON.stringify(state));
    if (!state.curtain && i > 6) break;
    await page.waitForTimeout(1000);
  }
  await page.screenshot({ path: path.join(__dirname, 'out', '_tpl_before_save.png') });

  const save = await page.$('#sd-ajax-save');
  console.log('save button', !!save);
  if (save) {
    await page.evaluate(()=>document.querySelector('#sd-ajax-save').click());
    for (let i = 0; i < 60; i++) {
      await page.waitForTimeout(1000);
      if (/edit_system_style\.php/.test(page.url())) break;
    }
  }
  await page.waitForTimeout(3000);
  console.log('after save', page.url());
  await page.screenshot({ path: path.join(__dirname, 'out', '_tpl_after_save.png') });
  await context.storageState({ path: path.join(__dirname, 'state.json') });
  await browser.close();
})();
