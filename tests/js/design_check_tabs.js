#!/usr/bin/env node
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Browser proofs of the tabs the design check tries
 * (assets/js/designer_ai_check.js), run by hand, not by CI: which tabs show
 * nothing is seen only in a browser, with Bootstrap's own script and the
 * page's. A page with tabs of every kind is given to the runner as the
 * Studio gives it one.
 *
 * Needs Node and Playwright with its Chromium (require('playwright')).
 *
 * Usage:  node tests/js/design_check_tabs.js
 * Exit:   0 when every proof passed, 1 when one failed, 2 when it could not run.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

'use strict';

const fs = require('fs');
const path = require('path');

let playwright;

try {
    playwright = require('playwright');
} catch (e) {
    console.error('Playwright is not installed: ' + e.message);
    process.exit(2);
}

const root = path.join(__dirname, '..', '..', 'pinegrap');
const bootstrap = fs.readFileSync(path.join(root, 'assets/lib/bootstrap-5.3.8/js/bootstrap.bundle.min.js'), 'utf8').replace(/<\/script/gi, '<\\/script');
const css = '.tab-content>.tab-pane{display:none}.tab-content>.active{display:block}.dropdown-menu{display:none}.dropdown-menu.show{display:block}';

// label => what the check has to say of it: true it works, false it shows
// nothing, undefined it is not tried or not judged.
const pages = [
    ['dead tabs', '<ul class="nav nav-tabs" role="tablist">'
        + '<li><button type="button" class="nav-link active" role="tab" data-bs-toggle="tab">First</button></li>'
        + '<li><button type="button" class="nav-link" role="tab" data-bs-toggle="tab">No target</button></li>'
        + '<li><button type="button" class="nav-link" role="tab" data-bs-toggle="tab" data-bs-target="#gone">Gone pane</button></li>'
        + '<li><button type="button" class="nav-link" role="tab">Role alone</button></li>'
        + '<li><button type="button" class="nav-link">Button alone</button></li>'
        + '<li><a class="nav-link" href="#">Link alone</a></li>'
        + '<li><button type="button" class="nav-link" disabled>Switched off</button></li></ul>'
        + '<div class="nav nav-pills"><a class="nav-link">Pill alone</a></div>'
        + '<div id="clock">0</div><script>setInterval(function(){document.getElementById("clock").textContent=Date.now();},50)</script>',
    { First: undefined, 'No target': false, 'Gone pane': false, 'Role alone': false, 'Button alone': false, 'Link alone': false, 'Switched off': undefined, 'Pill alone': false }],
    ['working tabs', '<ul class="nav nav-tabs" role="tablist">'
        + '<li><button type="button" class="nav-link active" role="tab" data-bs-toggle="tab" data-bs-target="#a">One</button></li>'
        + '<li><a class="nav-link" role="tab" data-bs-toggle="tab" href="#b">Two</a></li></ul>'
        + '<div class="tab-content"><div class="tab-pane active" id="a">a</div><div class="tab-pane" id="b">b</div></div>',
    { One: true, Two: true }],
    ['a menu', '<ul class="nav nav-pills"><li><a class="nav-link active" href="/about">About</a></li><li><a class="nav-link" href="#prices">Prices</a></li>'
        + '<li class="dropdown"><a class="nav-link" href="#" data-bs-toggle="dropdown">More</a><div class="dropdown-menu"><a class="dropdown-item" href="/x">X</a></div></li></ul><h2 id="prices">Prices</h2>',
    { About: undefined, Prices: undefined, More: true }],
    ['the page\'s own script', '<div role="tablist"><button type="button" role="tab" aria-selected="true" class="own">Day</button><button type="button" role="tab" aria-controls="w" class="own">Week</button><button type="button" role="tab" class="own">Month</button></div>'
        + '<div id="w" hidden>week</div><p id="shown">day</p>'
        + '<script>document.querySelectorAll(".own").forEach(function(b){b.addEventListener("click",function(){document.getElementById("shown").textContent=b.textContent;document.getElementById("w").hidden=b.textContent!=="Week";});});</script>',
    { Day: true, Week: true, Month: true }],
    ['a Bootstrap tab the page listens to', '<ul class="nav nav-tabs"><li><button type="button" class="nav-link" data-bs-toggle="tab">Listened</button></li></ul><p id="said"></p>'
        + '<script>document.querySelector("[data-bs-toggle]").addEventListener("shown.bs.tab",function(){document.getElementById("said").textContent="x";});</script>',
    { Listened: true }]
];

(async () => {
    const browser = await playwright.chromium.launch();
    let failed = 0;

    for (const [name, body, wanted] of pages) {
        const page = await browser.newPage();

        await page.goto('about:blank');
        await page.addScriptTag({ content: fs.readFileSync(path.join(root, 'assets/js/designer_ai_check.js'), 'utf8') });

        const html = '<!DOCTYPE html><html><head><style>' + css + '</style></head><body>' + body + '<script>' + bootstrap + '</script></body></html>';
        const out = await page.evaluate((h) => window.PgAiCheck.run({ html: h }), html);
        const told = {};

        await page.close();
        out.tries.forEach((t) => { told[t.label] = t.ok; });

        for (const label of Object.keys(wanted)) {
            const ok = out.drawn && told[label] === wanted[label];

            failed += ok ? 0 : 1;
            console.log((ok ? '  PASS  ' : '  FAIL  ') + name + ': ' + label + (ok ? '' : ' (told ' + told[label] + ', wanted ' + wanted[label] + ')'));
        }
    }

    await browser.close();
    process.exit(failed ? 1 : 0);
})().catch((e) => {
    console.error(e);
    process.exit(2);
});
