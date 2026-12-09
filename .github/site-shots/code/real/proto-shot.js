const { chromium } = require('playwright');
(async () => {
  const [,, file, out, w, sel] = process.argv;
  const b = await chromium.launch();
  const p = await b.newPage({ viewport: { width: +w, height: 1000 }, deviceScaleFactor: 1 });
  await p.goto('file://' + require('path').resolve(file)); await p.waitForTimeout(800);
  const el = p.locator(sel).first(); await el.scrollIntoViewIfNeeded(); await p.evaluate(() => window.scrollBy(0, 200)); await p.waitForTimeout(800);
  await el.screenshot({ path: out });
  console.log(await p.evaluate(() => document.documentElement.scrollWidth + ' ' + innerWidth));
  await b.close();
})();
