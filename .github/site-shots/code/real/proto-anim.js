const { chromium } = require('playwright');
(async () => {
  const b = await chromium.launch(); const p = await b.newPage({ viewport: { width: 1440, height: 900 } });
  await p.goto('file://' + require('path').resolve('c-light.html')); await p.waitForTimeout(500);
  await p.locator('.nx-langshow').scrollIntoViewIfNeeded();
  for (const t of [1, 3.5, 6, 8.3, 10.7, 12.6]) {
    const r = await p.evaluate(async (t) => { document.getAnimations().forEach(a => { if (a.animationName && a.animationName.startsWith('nx-ls')) { a.pause(); a.currentTime = t * 1000; } }); await new Promise(r => setTimeout(r, 50));
      const imgs = [...document.querySelectorAll('.nx-ls-stage img')].map(i => (+getComputedStyle(i).opacity).toFixed(2)); const chips = [...document.querySelectorAll('.nx-ls-chips li')].map(l => getComputedStyle(l).color === 'rgb(255, 255, 255)' ? 'ON' : '-'); return imgs.join(' ') + ' | ' + chips.join(' '); }, t);
    console.log(t, r);
  }
  await b.close();
})();
