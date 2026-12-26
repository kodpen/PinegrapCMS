#!/usr/bin/env node
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Browser test of the keyboard focus in the Page Design Studio's Publish
 * window, run by hand, not by CI: only a browser takes the focus away with
 * the element that had it. The window's script (assets/js/
 * pg_designer_publish.js) runs as it is, on a <dialog> with the parts it
 * needs, with the focus keeper cut out of style_designer.src.js; the pages'
 * checks and the save are answered by the test.
 *
 * Needs Node and Playwright with its Chromium (require('playwright')).
 *
 * Usage:  node tests/js/designer_publish_focus.js
 * Exit:   0 when every case passed, 1 when one failed, 2 when it could not run.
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

const ASSETS = path.join(__dirname, '..', '..', 'pinegrap', 'assets', 'js');
const studio = fs.readFileSync(path.join(ASSETS, 'style_designer.src.js'), 'utf8').replace(/\r\n/g, '\n');
const publish = fs.readFileSync(path.join(ASSETS, 'pg_designer_publish.js'), 'utf8');
let failed = 0;

// One function of the editor; without it the window runs as if unwatched.
function cut(name) {
    const from = studio.indexOf('\n    function ' + name + '(');

    return from < 0 ? '\nfunction ' + name + '() {}\n' : studio.slice(from, studio.indexOf('\n    }\n', from) + 7);
}

const PAGE = '<!DOCTYPE html><html><head><style>.d-none { display: none !important; }</style></head><body><button id="opener">Publish</button>'
    + '<dialog id="sdPublishSheet"><button data-sdp-act="back" data-sdp-sug class="d-none">Back</button><button data-bs-dismiss="dialog" id="close">Close</button>'
    + '<div data-sdp-list></div><div data-sdp-result class="d-none"></div>'
    + '<div class="sd-publish-foot"><button data-sdp-act="publish"><span data-sdp-publish-label></span></button><button data-sdp-act="done" class="d-none">Done</button></div></dialog></body></html>';

// Opens the window for three changed pages, their checks waiting.
function start() {
    window.checks = {};
    window.report = null;
    window.pgUI = { dialog: { show: (d) => { if (!d.open) d.showModal(); }, hide: (d) => { d.close(); return Promise.resolve(); } } };
    const row = (key) => ({ key: key, name: key, state: 'live', changed: true, compare: true });
    const sheet = document.getElementById('sdPublishSheet');

    // `reopen`: "Back to Publish" from that page.
    window.openSheet = (reopen) => {
        window._pgPublishFocusKeep(sheet);
        window.PgDesignerPublish.open({
            reopen: reopen,
            rows: () => [row('a'), row('b'), row('c')],
            check: (keys, done) => keys.forEach((k) => { window.checks[k] = (sum) => done(k, sum); }),
            findings: () => (reopen ? document.createElement('p') : null),
            compare: () => {},
            publish: (keys, hold, report) => { window.report = report; }
        });
    };
    // Where the focus is: the row and the control, or the control alone.
    window.where = () => {
        const n = document.activeElement;
        const at = n.closest('[data-key]');
        const what = n.getAttribute('data-sdp-act') || (n.hasAttribute('data-sdp-reason') ? 'reason' : (n.classList.contains('sd-publish-cmp') ? 'compare' : (n.type === 'checkbox' ? 'box' : (n.id || n.tagName.toLowerCase()))));

        return (at ? at.getAttribute('data-key') + ' ' : '') + what;
    };
    document.getElementById('opener').focus();
    window.openSheet();
}

const settle = (page) => page.evaluate(() => new Promise((r) => requestAnimationFrame(() => setTimeout(r, 20))));
const focus = (page, sel) => page.locator(sel).focus();
const answer = async (page, key, state, blocks) => {
    await page.evaluate(([k, s, b]) => window.checks[k]({ state: s, block: s === 'block' ? 1 : 0, warn: 0, good: 0, items: [], blocks: b }), [key, state, blocks || (state === 'block' ? ['title'] : [])]);
    await settle(page);
};
// "Publish anyway" on b with a reason, c unticked by hand, then "Show me"
// and "Back to Publish"; b's check answers `state` with `blocks`.
const comeBack = async (page, state, blocks) => {
    for (const key of ['a', 'b', 'c']) await answer(page, key, key === 'b' ? 'block' : 'ok', key === 'b' ? ['title', 'link'] : []);
    await page.locator('[data-key="b"] .sd-publish-btn-ghost').last().click();
    await page.keyboard.type('Known');
    await page.locator('[data-key="c"] input').click();
    await page.evaluate(() => { document.getElementById('sdPublishSheet').close(); window.openSheet('b'); });
    for (const key of ['a', 'b', 'c']) if (await page.evaluate((k) => !!window.checks[k], key)) await answer(page, key, key === 'b' ? state : 'ok', key === 'b' ? blocks : []);
    // The pick view, where the boxes are.
    await page.locator('[data-sdp-act="back"]').click();
    await settle(page);
};
// The boxes ticked, and the reason's text or "-" without its field.
const picked = (page) => page.evaluate(() => {
    const why = document.querySelector('[data-sdp-reason="b"]');

    return [...document.querySelectorAll('[data-key]')].filter((r) => r.querySelector('input').checked).map((r) => r.getAttribute('data-key')).join('') + ' ' + (why ? why.value : '-');
});

const CASES = {
    'the box stays focused while the checks answer': async (page, at) => {
        await focus(page, '[data-key="b"] input');
        for (const key of ['a', 'b', 'c']) {
            await answer(page, key, 'ok');
            await at('b box');
        }
    },
    'Compare stays focused': async (page, at) => {
        await focus(page, '[data-key="c"] .sd-publish-cmp');
        await answer(page, 'a', 'ok');
        await at('c compare');
    },
    'a box the check switches off gives the focus to its row': async (page, at) => {
        await focus(page, '[data-key="b"] input');
        await answer(page, 'b', 'block');
        const key = await page.evaluate(() => { const n = document.activeElement.closest('[data-key]'); return n ? n.getAttribute('data-key') : window.where(); });
        await at('b', key);
    },
    'a reason being typed keeps its caret': async (page, at) => {
        await answer(page, 'b', 'block');
        await page.locator('[data-key="b"] .sd-publish-btn-ghost').last().press('Enter');
        await at('reason');
        await page.keyboard.type('wrong');
        await page.keyboard.press('ArrowLeft');
        await answer(page, 'a', 'ok');
        await page.keyboard.type('X');
        await at('wronXg', await page.evaluate(() => document.activeElement.value));
    },
    'Close and a control outside the rows are left alone': async (page, at) => {
        await focus(page, '#close');
        await answer(page, 'a', 'ok');
        await at('close');
    },
    'Select all': async (page, at) => {
        for (const key of ['a', 'b', 'c']) await answer(page, key, 'ok');
        await focus(page, '[data-sdp-act="all"]');
        await page.keyboard.press('Enter');
        await settle(page);
        await at('all');
    },
    'a save that did not run gives Publish back': async (page, at) => {
        for (const key of ['a', 'b', 'c']) await answer(page, key, 'ok');
        await focus(page, '[data-sdp-act="publish"]');
        await page.keyboard.press('Enter');
        await settle(page);
        await page.evaluate(() => window.report(null));
        await settle(page);
        await at('publish');
    },
    'the result puts the focus on Done': async (page, at) => {
        for (const key of ['a', 'b', 'c']) await answer(page, key, 'ok');
        await focus(page, '[data-sdp-act="publish"]');
        await page.keyboard.press('Enter');
        await settle(page);
        await page.evaluate(() => {
            window.seen = [];
            document.addEventListener('focusin', () => window.seen.push(window.where()));
            window.report({ pages: [] });
        });
        await settle(page);
        // Straight there, not by way of Close.
        await at('done', await page.evaluate(() => window.seen.join(', ')));
    },
    'a closed window takes no focus': async (page, at) => {
        await focus(page, '[data-key="b"] input');
        await page.keyboard.press('Escape');
        await answer(page, 'a', 'ok');
        await at('opener');
    },
    'opened again it starts afresh': async (page, at) => {
        await focus(page, '[data-key="c"] input');
        await page.keyboard.press('Escape');
        await page.evaluate(() => window.openSheet());
        await settle(page);
        const before = await page.evaluate(() => window.where());
        await answer(page, 'a', 'ok');
        await at(before);
    },
    'back with the same blocks: ticks, Publish anyway and its reason': async (page, at) => {
        await comeBack(page, 'block', ['title', 'link']);
        await at('ab Known', await picked(page));
        // "Back" of the suggestions puts the focus on the page's row.
        await at('b', await page.evaluate(() => document.activeElement.closest('[data-key]')?.getAttribute('data-key') || window.where()));
    },
    'back with fewer blocks: the same': async (page, at) => {
        await comeBack(page, 'block', ['link']);
        await at('ab Known', await picked(page));
    },
    'back with a new block: not published anyway, the reason waits in its box': async (page, at) => {
        await comeBack(page, 'block', ['title', 'picture']);
        await at('a -', await picked(page));
        await page.locator('[data-key="b"] .sd-publish-btn-ghost').last().click();
        await at('ab Known', await picked(page));
    },
    'back with no block: ticked, no reason asked': async (page, at) => {
        await comeBack(page, 'ready', []);
        await at('ab -', await picked(page));
    },
    'the reason typed on while the page is checked again is kept': async (page, at) => {
        for (const key of ['a', 'b', 'c']) await answer(page, key, key === 'b' ? 'block' : 'ok');
        await page.locator('[data-key="b"] .sd-publish-btn-ghost').last().click();
        await page.keyboard.type('Known');
        await page.evaluate(() => { document.getElementById('sdPublishSheet').close(); window.openSheet('b'); });
        await page.locator('[data-sdp-act="back"]').click();
        await focus(page, '[data-sdp-reason="b"]');
        await page.keyboard.press('End');
        await page.keyboard.type(' gap');
        await answer(page, 'b', 'block');
        await at('abc Known gap', await picked(page));
    },
    'the Publish button starts fresh after that': async (page, at) => {
        await comeBack(page, 'ready', []);
        await page.evaluate(() => { document.getElementById('sdPublishSheet').close(); window.openSheet(); });
        for (const key of ['a', 'b', 'c']) await answer(page, key, key === 'b' ? 'block' : 'ok');
        await at('ac -', await picked(page));
    }
};

(async () => {
    const browser = await playwright.chromium.launch();

    for (const name of Object.keys(CASES)) {
        const page = await browser.newPage();

        try {
            await page.setContent(PAGE);
            await page.addScriptTag({ content: publish + ['_pgPublishFocusMark', '_pgPublishFocusFind', '_pgPublishFocusKeep'].map(cut).join('') });
            await page.evaluate(start);
            await settle(page);
            await CASES[name](page, async (wanted, got) => {
                const now = got || await page.evaluate(() => window.where());

                if (now !== wanted) throw new Error('the focus is on "' + now + '", expected "' + wanted + '"');
            });
            console.log('PASS  ' + name);
        } catch (e) {
            failed++;
            console.log('FAIL  ' + name + '\n      ' + e.message);
        }
        await page.close();
    }

    await browser.close();
    process.exit(failed ? 1 : 0);
})();
