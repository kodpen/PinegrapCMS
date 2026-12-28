#!/usr/bin/env node
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Browser test of the rage and dead clicks (assets/js/pg_clicks.src.js), run
 * by hand, not by CI: only a real mouse selects text as it clicks. Each case
 * opens a page of its own, clicks, drags or taps, leaves the page and reads
 * what the script would have sent. The page is served from memory; no site
 * and no database is needed.
 *
 * Needs Node and Playwright with its Chromium (require('playwright')).
 *
 * Usage:  node tests/js/page_trouble_clicks.js [script]
 *         script: the file to try, else pg_clicks.src.js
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

const script = fs.readFileSync(process.argv[2] || path.join(__dirname, '..', '..', 'pinegrap', 'assets', 'js', 'pg_clicks.src.js'), 'utf8');
const HOST = 'http://clicks.test';
const PICTURE = '<svg xmlns="http://www.w3.org/2000/svg" width="200" height="60"><rect width="200" height="60" fill="teal"/></svg>';
const PAGE = '<!doctype html><meta name="viewport" content="width=device-width"><title>Clicks</title>'
    + '<style>body{font:20px sans-serif}.pointer{cursor:pointer}.line{text-decoration:underline}</style><main>'
    + '<h2 id="heading">Our services today</h2>'
    + '<h2 id="heading-pointer" class="pointer">Prices this year</h2>'
    + '<h2 id="heading-line" class="line"><span id="inner">Delivery and returns</span></h2>'
    + '<p id="text">We bring the order to your door.</p>'
    + '<p id="text-pointer" class="pointer">Read the whole story</p>'
    + '<p id="text-line" class="line">See every branch</p>'
    + '<img id="picture" src="/van.svg" alt="Our van" width="200" height="60">'
    + '<p><button id="button" type="button">English</button></p></main>'
    + '<script>window.software={statistics_not_refused:function(){return true;}};window.sent=[];'
    + 'navigator.sendBeacon=function(u,d){window.sent.push(d.get("ct"));return true;};</script>'
    + '<script src="/pg_clicks.js" data-u="/page_view.php" data-p="7" data-s="s" data-w="1"></script>';

// Clicks as a hand makes them: the button goes down and up, the count of
// clicks in a row goes with it, and `pace` is the time between two.
async function clicks(page, id, count, pace = 150) {
    const box = await page.locator('#' + id).boundingBox();

    for (let i = 1; i <= count; i++) {
        await page.mouse.move(box.x + 30, box.y + box.height / 2);
        await page.mouse.down({ clickCount: i });
        await page.mouse.up({ clickCount: i });

        if (i < count) {
            await page.waitForTimeout(pace);
        }
    }
}

async function drag(page, id, clickCount = 1) {
    const box = await page.locator('#' + id).boundingBox();

    await page.mouse.move(box.x + 5, box.y + box.height / 2);
    await page.mouse.down({ clickCount });
    await page.mouse.move(box.x + 120, box.y + box.height / 2, { steps: 5 });
    await page.mouse.up({ clickCount });
}

const select = (page, id) => page.evaluate((name) => window.getSelection().selectAllChildren(document.getElementById(name)), id);

async function taps(page, id, count) {
    for (let i = 0; i < count; i++) {
        await page.locator('#' + id).tap();
        await page.waitForTimeout(100);
    }
}

// What is done, and what is counted for it: kind, colon, role.
const CASES = [
    ['a heading, one click', (p) => clicks(p, 'heading', 1), 'dead:title'],
    ['a heading, two clicks', (p) => clicks(p, 'heading', 2), 'dead:title'],
    ['a heading, three clicks', (p) => clicks(p, 'heading', 3), 'dead:title'],
    ['a heading, five clicks', (p) => clicks(p, 'heading', 5), 'dead:title'],
    ['a heading, five clicks over more than a second', (p) => clicks(p, 'heading', 5, 300), 'dead:title'],
    ['a heading with a pointer, three clicks', (p) => clicks(p, 'heading-pointer', 3), 'rage:title dead:title'],
    ['a heading with a pointer, two clicks', (p) => clicks(p, 'heading-pointer', 2), 'dead:title'],
    ['an underlined heading, three clicks on a part of it', (p) => clicks(p, 'inner', 3), 'rage:title dead:title'],
    ['a plain text, one click', (p) => clicks(p, 'text', 1), 'dead:text'],
    ['a plain text, two clicks', (p) => clicks(p, 'text', 2), 'dead:text'],
    ['a plain text, three clicks', (p) => clicks(p, 'text', 3), 'dead:text'],
    ['a text with a pointer, three clicks', (p) => clicks(p, 'text-pointer', 3), 'rage:text dead:text'],
    ['an underlined text, three clicks', (p) => clicks(p, 'text-line', 3), 'rage:text dead:text'],
    ['a text with a pointer, three clicks twice', async (p) => {
        await clicks(p, 'text-pointer', 3);
        await p.waitForTimeout(1200);
        await clicks(p, 'text-pointer', 3);
    }, 'rage:text dead:text'],
    ['a heading, dragged over', (p) => drag(p, 'heading'), ''],
    ['a text with a pointer, dragged over', (p) => drag(p, 'text-pointer'), ''],
    ['a heading, one click and then dragged over', async (p) => {
        await clicks(p, 'heading', 1);
        await p.waitForTimeout(600);
        await drag(p, 'heading');
    }, ''],
    ['a heading, a second press dragged over more words', async (p) => {
        await clicks(p, 'heading', 1);
        await p.waitForTimeout(100);
        await drag(p, 'heading', 2);
    }, ''],
    ['a heading, one click and then all selected with the keyboard', async (p) => {
        await clicks(p, 'heading', 1);
        await p.keyboard.press('Control+A');
    }, ''],
    ['a text selected before, one click on a heading', async (p) => {
        await select(p, 'text');
        await clicks(p, 'heading', 1);
    }, ''],
    ['a text selected before, three clicks on a text with a pointer', async (p) => {
        await select(p, 'text');
        await clicks(p, 'text-pointer', 3);
    }, ''],
    ['a word selected by two clicks, a calm click on another heading later', async (p) => {
        await clicks(p, 'text', 2);
        await p.waitForTimeout(1200);
        await clicks(p, 'heading', 1);
    }, 'dead:text'],
    ['a picture, three clicks', (p) => clicks(p, 'picture', 3), 'rage:image dead:image'],
    ['a button, three clicks', (p) => clicks(p, 'button', 3), 'rage:button'],
    ['a button, one click', (p) => clicks(p, 'button', 1), ''],
    ['phone: a heading, one tap', (p) => taps(p, 'heading', 1), 'dead:title', true],
    ['phone: a heading, three taps', (p) => taps(p, 'heading', 3), 'rage:title dead:title', true],
    ['phone: a plain text, three taps', (p) => taps(p, 'text', 3), 'rage:text dead:text', true],
    ['phone: a text selected before, one tap on a heading', async (p) => {
        await select(p, 'text');
        await taps(p, 'heading', 1);
    }, 'dead:title', true],
];

async function run(browser, [what, act, expected, phone]) {
    const context = await browser.newContext(phone ? { viewport: { width: 390, height: 800 }, hasTouch: true, isMobile: true } : {});

    await context.route('**/*', (route) => {
        const url = new URL(route.request().url());
        const body = { '/': ['text/html', PAGE], '/pg_clicks.js': ['text/javascript', script], '/van.svg': ['image/svg+xml', PICTURE] }[url.pathname];

        return body ? route.fulfill({ contentType: body[0] + '; charset=utf-8', body: body[1] }) : route.fulfill({ status: 404, body: '' });
    });

    const page = await context.newPage();

    await page.goto(HOST + '/', { waitUntil: 'load' });
    await act(page);
    await page.waitForTimeout(1200);

    const part = await page.evaluate(() => {
        window.dispatchEvent(new Event('pagehide'));

        return JSON.parse(window.sent[0] || '{}');
    });

    await context.close();

    const counted = [['r', 'rage'], ['x', 'dead']].flatMap(([list, kind]) => (part[list] || []).map((row) => kind + ':' + row[1])).join(' ');

    return [(counted === expected), what, counted, expected];
}

(async () => {
    const browser = await playwright.chromium.launch();
    const results = [];

    // A few at a time: the script measures in milliseconds.
    for (let i = 0; i < CASES.length; i += 4) {
        results.push(...await Promise.all(CASES.slice(i, i + 4).map((one) => run(browser, one))));
    }

    await browser.close();
    results.forEach(([ok, what, counted, expected]) => {
        console.log((ok ? 'ok    ' : 'FAIL  ') + what + ': ' + (counted || 'nothing') + (ok ? '' : ', expected ' + (expected || 'nothing')));
    });
    process.exit(results.every(([ok]) => ok) ? 0 : 1);
})().catch((e) => {
    console.error(e);
    process.exit(2);
});
