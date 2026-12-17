/**
 * Pinegrap - Enterprise Website Platform
 *
 * Measures the Page Design Studio's Prototype view on the designs
 * tools/prototype_speed/fill.php makes on a sandbox (tools/setup_sandbox.sh):
 * for each it opens the design in the editor, opens the view and waits for
 * the pictures near the view, zooms in with the bar's Zoom In until
 * pictures are alive (above 15 %, below which every frame is a sketch),
 * then pans for five seconds (the wheel) and zooms for five seconds
 * (Ctrl+wheel), the way the view's own handlers are driven. Changes
 * nothing: the design is never saved.
 *
 * Per design it prints, and writes to <out>/results.json:
 *   open     the view's first frame drawn and the pictures near it loaded
 *            (ms from the Prototype switch's click), and the opening zoom
 *   live     the zoom the view was moved at, the Zoom In clicks it took,
 *            and the pictures near it loaded (ms from the first click)
 *   pan/zoom the frames painted while moving: count, median, 95th
 *            percentile and longest (ms), frames longer than 50 ms, and the
 *            long tasks
 *   pictures alive (frames in the document) and loaded, after each part
 *   memory   JS heap of the editor, documents in the tab, and the whole
 *            browser's resident memory (MB)
 *   where    main-thread time of each part by kind: script, style,
 *            layout, paint (paint, pre-paint, layer updates, image
 *            decodes), parse, other (ms), from a Chromium trace
 *
 * Usage:  node tools/prototype_speed/measure.js --out=<dir> [--base=http://127.0.0.1:8000]
 *         [--sizes=20,50,100] [--seconds=5] [--user=admin] [--password=sandbox-admin]
 *         The designs are found by name ("Prototype speed <size>"); run
 *         fill.php first. The output folder must be outside the repository.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

'use strict';

const { chromium } = require('playwright');
const { execFileSync } = require('child_process');
const fs = require('fs');
const path = require('path');

const ROOT = path.resolve(__dirname, '..', '..');

function options() {
    const out = { base: 'http://127.0.0.1:8000', sizes: [20, 50, 100], seconds: 5, user: 'admin', password: 'sandbox-admin', out: '' };
    for (const arg of process.argv.slice(2)) {
        const m = /^--([a-z]+)=(.*)$/.exec(arg);
        if (!m) continue;
        if (m[1] === 'sizes') out.sizes = m[2].split(',').map(Number).filter(n => n > 1);
        else if (m[1] === 'seconds') out.seconds = Math.max(1, Number(m[2]) || 5);
        else out[m[1]] = m[2];
    }
    if (!out.out) throw new Error('--out=<dir> is required');
    out.out = path.resolve(out.out);
    if (out.out === ROOT || out.out.startsWith(ROOT + path.sep)) throw new Error('--out must be outside the repository');
    return out;
}

// The design ids by size, from the fill script (it finds what is there).
function designs(sizes) {
    const output = execFileSync('php', [path.join(__dirname, 'fill.php')].concat(sizes.map(String)), { encoding: 'utf8' });
    const lines = output.trim().split('\n');
    return JSON.parse(lines[lines.length - 1]);
}

async function signIn(page, o) {
    await page.goto(o.base + '/pinegrap/', { waitUntil: 'domcontentloaded' });
    await page.fill('input[name="email"]', o.user);
    await page.fill('input[name="password"]', o.password);
    await Promise.all([page.waitForNavigation({ waitUntil: 'domcontentloaded' }), page.click('input[type="submit"]')]);
    if (await page.$('input[name="password"]')) throw new Error('Sign-in failed for ' + o.user);
}

// In every document before its scripts: the frame recorder, the long-task
// observer and the pictures' load times, read back by the steps below.
// The guided tours' automatic start is made a no-op (as in
// tools/screenshots/shoot.js): a tour's veil would take the clicks.
const RECORDER = `(() => {
    if (window.top !== window) return;
    let engine;
    Object.defineProperty(window, 'PgTour', {
        configurable: true,
        get() { return engine; },
        set(value) { if (value && typeof value === 'object') value.autoStart = function () {}; engine = value; }
    });
    const M = window.__pvs = { frames: [], on: false, longs: [], picsLoaded: 0, firstBox: 0, clicked: 0 };
    const tick = (t) => { if (M.on) M.frames.push(t); requestAnimationFrame(tick); };
    requestAnimationFrame(tick);
    try {
        new PerformanceObserver((list) => { for (const e of list.getEntries()) if (M.on) M.longs.push(e.duration); })
            .observe({ type: 'longtask', buffered: false });
    } catch (e) {}
    const watch = () => {
        new MutationObserver((records) => {
            for (const r of records) for (const n of r.addedNodes) {
                if (n.nodeType !== 1) continue;
                if (!M.firstBox && M.clicked && (n.matches('[data-pic]') || n.querySelector('[data-pic]'))) M.firstBox = performance.now();
                if (n.matches('iframe.sd-proto-pic-page')) n.addEventListener('load', () => { M.picsLoaded++; M.lastPic = performance.now(); }, { once: true });
            }
        }).observe(document.documentElement, { childList: true, subtree: true });
    };
    if (document.documentElement) watch(); else document.addEventListener('DOMContentLoaded', watch);
})();`;

function stats(frames, longs) {
    const gaps = [];
    for (let i = 1; i < frames.length; i++) gaps.push(frames[i] - frames[i - 1]);
    gaps.sort((a, b) => a - b);
    const at = (q) => gaps.length ? gaps[Math.min(gaps.length - 1, Math.floor(q * gaps.length))] : 0;
    const r = (n) => Math.round(n * 10) / 10;
    return {
        frames: frames.length,
        median: r(at(0.5)),
        p95: r(at(0.95)),
        longest: r(gaps.length ? gaps[gaps.length - 1] : 0),
        over50: gaps.filter(g => g > 50).length,
        longTasks: longs.length,
        longTaskMax: r(longs.length ? Math.max.apply(null, longs) : 0)
    };
}

// Main-thread time by kind from a trace: each event's own time (its
// length less its children's) goes to its kind; a name with no kind takes
// its parent's, a task's own time is "other".
const KINDS = [
    ['script', /^(EvaluateScript|FunctionCall|TimerFire|EventDispatch|FireAnimationFrame|FireIdleCallback|RunMicrotasks|v8\.|V8\.|XHRReadyStateChange|XHRLoad|MinorGC|MajorGC|CompileScript|CompileCode|ProfileCall|ResourceReceivedData)/],
    ['style', /^(UpdateLayoutTree|RecalculateStyles|ParseAuthorStyleSheet|InvalidateLayout|StyleInvalidator)/],
    ['layout', /^(Layout|IntersectionObserverController::computeIntersections|ComputeIntersections|UpdateLayout)$/],
    ['paint', /^(Paint|PrePaint|PaintImage|Layerize|UpdateLayer|UpdateLayerTree|CompositeLayers|Commit|Decode Image|ImageDecodeTask|Decode LazyPixelRef|PaintSetup|RasterTask)$/],
    ['parse', /^(ParseHTML|ParseHTMLFragment)$/]
];

function kindOf(name) {
    for (const [kind, re] of KINDS) if (re.test(name)) return kind;
    return '';
}

function where(traceBuffer) {
    const data = JSON.parse(traceBuffer.toString('utf8'));
    const events = Array.isArray(data) ? data : data.traceEvents;
    const main = new Set();
    for (const e of events) if (e.ph === 'M' && e.name === 'thread_name' && e.args && e.args.name === 'CrRendererMain') main.add(e.pid + ':' + e.tid);
    // B/E pairs become complete events.
    const byThread = new Map();
    const open = new Map();
    for (const e of events) {
        const key = e.pid + ':' + e.tid;
        if (!main.has(key)) continue;
        let list = byThread.get(key);
        if (!list) byThread.set(key, list = []);
        if (e.ph === 'X' && typeof e.dur === 'number') list.push({ name: e.name, ts: e.ts, end: e.ts + e.dur });
        else if (e.ph === 'B') { if (!open.has(key)) open.set(key, []); open.get(key).push(e); }
        else if (e.ph === 'E' && open.has(key) && open.get(key).length) { const b = open.get(key).pop(); list.push({ name: b.name, ts: b.ts, end: e.ts }); }
    }
    const total = { script: 0, style: 0, layout: 0, paint: 0, parse: 0, other: 0 };
    for (const list of byThread.values()) {
        list.sort((a, b) => (a.ts - b.ts) || (b.end - a.end));
        const stack = [];
        const close = (until) => {
            while (stack.length && stack[stack.length - 1].end <= until) {
                const done = stack.pop();
                total[done.kind] += Math.max(0, (done.end - done.ts) - done.inner);
            }
        };
        for (const ev of list) {
            close(ev.ts);
            const parent = stack[stack.length - 1];
            // Only what lies inside its parent is its child.
            if (parent && ev.end > parent.end) ev.end = parent.end;
            if (parent) parent.inner += ev.end - ev.ts;
            ev.kind = kindOf(ev.name) || (parent ? parent.kind : 'other');
            ev.inner = 0;
            stack.push(ev);
        }
        close(Infinity);
    }
    const out = {};
    for (const k of Object.keys(total)) out[k] = Math.round(total[k] / 1000);
    return out;
}

// The whole browser's resident memory: its process and every child.
function browserRssMb(pid) {
    try {
        const rows = execFileSync('ps', ['-eo', 'pid=,ppid=,rss='], { encoding: 'utf8' }).trim().split('\n').map(l => l.trim().split(/\s+/).map(Number));
        const kids = new Map();
        for (const [p, pp] of rows) { if (!kids.has(pp)) kids.set(pp, []); kids.get(pp).push(p); }
        const rss = new Map(rows.map(([p, , r]) => [p, r]));
        let sum = 0;
        const stack = [pid];
        while (stack.length) { const p = stack.pop(); sum += rss.get(p) || 0; for (const c of kids.get(p) || []) stack.push(c); }
        return Math.round(sum / 1024);
    } catch (e) {
        return null;
    }
}

async function memory(page, cdp, pid) {
    const heap = await cdp.send('Runtime.getHeapUsage');
    const dom = await cdp.send('Memory.getDOMCounters');
    return { jsHeapMb: Math.round(heap.usedSize / 1048576), documents: dom.documents, nodes: dom.nodes, browserRssMb: browserRssMb(pid) };
}

async function pictures(page) {
    return page.evaluate(() => ({
        frames: document.querySelectorAll('#sd-proto [data-pic]').length,
        alive: document.querySelectorAll('#sd-proto iframe.sd-proto-pic-page').length,
        loaded: window.__pvs.picsLoaded
    }));
}

// Waits until no picture has loaded for `quiet` ms (or `max` ms passed).
async function settle(page, quiet, max) {
    const start = Date.now();
    let last = -1;
    let since = Date.now();
    while (Date.now() - start < max) {
        const n = await page.evaluate(() => window.__pvs.picsLoaded);
        if (n !== last) { last = n; since = Date.now(); }
        else if (Date.now() - since >= quiet) return;
        await page.waitForTimeout(100);
    }
}

// The map's zoom in percent, as its bar shows it ("36%").
async function zoomPct(page) {
    return page.evaluate(() => {
        const label = document.querySelector('.sd-bp-pmap .sd-vb-zoom');
        return label ? parseInt(label.textContent.replace(/[^0-9]/g, ''), 10) || 0 : 0;
    });
}

// Below 15 % no picture lives (PGProtoHotspots.picAlive()): the bar's
// Zoom In (found by its icon: its label is in the panel's language) is
// clicked until the zoom is above it and a picture is alive, so the pan
// and the zoom move among live pictures.
async function liven(page) {
    const start = await page.evaluate(() => performance.now());
    let clicks = 0;
    while (clicks < 20) {
        if ((await zoomPct(page)) > 15 && (await pictures(page)).alive > 0) break;
        await page.click('.sd-bp-pmap button:has(.bi-plus-lg)');
        clicks++;
        await page.waitForTimeout(500);
    }
    await settle(page, 1500, 30000);
    const last = await page.evaluate(() => window.__pvs.lastPic || 0);
    return { zoomPct: await zoomPct(page), zoomInClicks: clicks, picturesNearLoadedMs: clicks && last > start ? Math.round(last - start) : 0 };
}

const TRACE_CATEGORIES = ['devtools.timeline', 'disabled-by-default-devtools.timeline', 'v8.execute', 'blink.user_timing', 'loading'];

async function traced(browser, page, fn) {
    await browser.startTracing(page, { categories: TRACE_CATEGORIES });
    await fn();
    return where(await browser.stopTracing());
}

// Wheel events at about 60 a second for `seconds`, as a trackpad sends.
async function gesture(page, seconds, zoom) {
    const box = await page.locator('#sd-proto .pgc-viewport').boundingBox();
    await page.mouse.move(box.x + box.width / 2, box.y + box.height / 2);
    if (zoom) await page.keyboard.down('Control');
    await page.evaluate(() => { window.__pvs.frames = []; window.__pvs.longs = []; window.__pvs.on = true; });
    const end = Date.now() + seconds * 1000;
    let i = 0;
    while (Date.now() < end) {
        const t = Date.now();
        // Pan: a slow circle, so the view passes over new pages and back.
        // Zoom: in for a second, out for a second.
        const a = (i / 60) * Math.PI;
        if (zoom) await page.mouse.wheel(0, (Math.floor(i / 60) % 2 ? 1 : -1) * 6);
        else await page.mouse.wheel(Math.round(Math.cos(a) * 24), Math.round(Math.sin(a) * 24));
        i++;
        const left = 16 - (Date.now() - t);
        if (left > 0) await page.waitForTimeout(left);
    }
    const rec = await page.evaluate(() => { window.__pvs.on = false; return { frames: window.__pvs.frames, longs: window.__pvs.longs }; });
    if (zoom) await page.keyboard.up('Control');
    return Object.assign(stats(rec.frames, rec.longs), { wheelEvents: i });
}

async function measure(browser, o, size, styleId) {
    const context = await browser.newContext({ viewport: { width: 1440, height: 900 } });
    await context.addInitScript(RECORDER);
    const page = await context.newPage();
    const errors = [];
    page.on('pageerror', e => errors.push(String(e.message || e)));
    await signIn(page, o);
    await page.goto(o.base + '/pinegrap/edit_system_style.php?id=' + styleId, { waitUntil: 'load' });
    await page.waitForSelector('#sd-vb-proto', { state: 'visible', timeout: 60000 });
    await page.waitForTimeout(1500);
    const cdp = await context.newCDPSession(page);
    const pid = browser.__pid;
    const result = { size, styleId, before: await memory(page, cdp, pid) };

    let firstBox = 0;
    let picsAt = 0;
    result.where = {};
    result.where.open = await traced(browser, page, async () => {
        await page.evaluate(() => { window.__pvs.clicked = performance.now(); });
        await page.click('#sd-vb-proto');
        await page.waitForSelector('#sd-proto [data-pic]', { timeout: 60000 });
        await settle(page, 1500, 30000);
        const t = await page.evaluate(() => ({ c: window.__pvs.clicked, f: window.__pvs.firstBox, l: window.__pvs.lastPic || 0 }));
        firstBox = t.f - t.c;
        picsAt = t.l ? t.l - t.c : 0;
    });
    result.open = { firstDrawnMs: Math.round(firstBox), picturesNearLoadedMs: Math.round(picsAt), zoomPct: await zoomPct(page) };
    result.afterOpen = Object.assign(await pictures(page), await memory(page, cdp, pid));

    result.live = await liven(page);
    result.afterLive = Object.assign(await pictures(page), await memory(page, cdp, pid));

    let pan = null;
    result.where.pan = await traced(browser, page, async () => { pan = await gesture(page, o.seconds, false); });
    result.pan = pan;
    await settle(page, 1000, 15000);
    result.afterPan = Object.assign(await pictures(page), await memory(page, cdp, pid));

    let zoom = null;
    result.where.zoom = await traced(browser, page, async () => { zoom = await gesture(page, o.seconds, true); });
    result.zoom = zoom;
    await settle(page, 1000, 15000);
    result.afterZoom = Object.assign(await pictures(page), await memory(page, cdp, pid));
    result.errors = errors;

    await context.close();
    return result;
}

(async () => {
    const o = options();
    fs.mkdirSync(o.out, { recursive: true });
    const ids = designs(o.sizes);
    const browser = await chromium.launch({ args: ['--enable-precise-memory-info'] });
    // Playwright gives no pid for a launched browser: the newest chrome
    // process whose parent is this node process.
    try {
        const rows = execFileSync('ps', ['-eo', 'pid=,ppid=,comm='], { encoding: 'utf8' }).trim().split('\n').map(l => l.trim().split(/\s+/));
        const mine = rows.filter(r => Number(r[1]) === process.pid && /chrom/i.test(r[2]));
        browser.__pid = mine.length ? Number(mine[mine.length - 1][0]) : 0;
    } catch (e) {
        browser.__pid = 0;
    }
    const results = [];
    try {
        for (const size of o.sizes) {
            const r = await measure(browser, o, size, ids[size]);
            results.push(r);
            console.log(JSON.stringify(r));
        }
    } finally {
        await browser.close();
    }
    fs.writeFileSync(path.join(o.out, 'results.json'), JSON.stringify({ when: new Date().toISOString(), seconds: o.seconds, results }, null, 2));
    console.log('Written: ' + path.join(o.out, 'results.json'));
})().catch((e) => {
    console.error(e && e.stack ? e.stack : String(e));
    process.exit(1);
});
