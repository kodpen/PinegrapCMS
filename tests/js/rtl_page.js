#!/usr/bin/env node
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Browser test of pg_rtl.css, run by hand, not by CI: only a browser lays a
 * line out. On a page read from right to left the software's English texts
 * read from their first word to their full stop, Arabic ones stay as they
 * are, both at the page's right edge, and sideways icons are mirrored once.
 * Without the stylesheet (--without) the English cases fail.
 *
 * Needs Node and Playwright with its Chromium (require('playwright')).
 *
 * Usage:  node tests/js/rtl_page.js [--without]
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

const css = process.argv.includes('--without') ? '' : fs.readFileSync(path.join(__dirname, '..', '..', 'pinegrap', 'assets', 'css', 'pg_rtl.css'), 'utf8');

// Markup of one element, and whether its first letter stands left of its
// last sign (a text read from left to right) or right of it.
const TEXTS = [
    ['<p class="text-muted">Fields marked with * are required.</p>', 'ltr'],
    ['<label>First Name *</label>', 'ltr'],
    ['<label>الاسم الأول *</label>', 'rtl'],
    ['<p class="text-muted">Total: 5.00 AED.</p>', 'ltr'],
    ['<div class="alert">Your cart is empty.</div>', 'ltr'],
    ['<div class="alert">سلتك فارغة.</div>', 'rtl'],
    ['<button>Send (2)</button>', 'ltr'],
    ['<div class="form-text">Sent to iPhone أحمد.</div>', 'ltr'],
    ['<p>.iPhone متوفر الآن</p>', 'rtl'],
];

const ICONS = [
    ['<i class="bi bi-arrow-right"></i>', -1],
    ['<i class="bi bi-play-fill"></i>', 0],
    ['<i class="bi bi-arrow-right pg-no-flip-rtl"></i>', 1],
    ['<span class="pg-no-flip-rtl"><i class="bi bi-arrow-right"></i></span>', 1],
    ['<i class="bi bi-arrow-right pg-flip-rtl"></i>', 1],
    ['<span dir="ltr"><i class="bi bi-arrow-right"></i></span>', 1],
];

(async () => {
    const browser = await playwright.chromium.launch();
    const page = await browser.newPage({ viewport: { width: 600, height: 900 } });

    await page.setContent('<!DOCTYPE html><html lang="ar" dir="rtl"><head><style>' + css
        + ' .bi::before { content: "x"; display: inline-block; }</style></head><body>'
        + TEXTS.concat(ICONS).map((row) => '<div class="case">' + row[0] + '</div>').join('') + '</body></html>');

    const got = await page.evaluate(() => Array.from(document.querySelectorAll('.case'), (box) => {
        const icon = box.querySelector('.bi');

        if (icon) {
            const turn = getComputedStyle(icon, '::before').transform;
            return { turn: turn === 'none' ? 0 : parseFloat(turn.slice(7)) };
        }

        const text = box.firstChild.firstChild;
        const left = (at) => { const r = document.createRange(); r.setStart(text, at); r.setEnd(text, at + 1); return r.getBoundingClientRect().left; };
        const all = document.createRange();
        all.selectNodeContents(box.firstChild);

        return { way: left(0) < left(text.data.length - 1) ? 'ltr' : 'rtl', gap: Math.round(box.getBoundingClientRect().right - all.getBoundingClientRect().right) };
    }));
    let failed = 0;

    TEXTS.concat(ICONS).forEach((row, i) => {
        const ok = i < TEXTS.length ? (got[i].way === row[1] && got[i].gap < 20) : got[i].turn === row[1];

        if (!ok) {
            failed++;
        }

        console.log((ok ? 'ok    ' : 'FAIL  ') + row[0] + (ok ? '' : ' ' + JSON.stringify(got[i])));
    });
    await browser.close();
    process.exit(failed ? 1 : 0);
})().catch((e) => { console.error(e); process.exit(2); });
