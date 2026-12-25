/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs assets/js/pg_qr_scan.js without a browser for tests/qr_scan_test.php:
 * a clock that moves only when the scenario waits, a camera that is given,
 * refused or taken as the scenario says, and frames drawn from the module
 * rows of the test's own codes, read by the real assets/js/pg_qr_read.js.
 *
 *   node qr_scan.js <assets/js folder> <codes.json> <scenario file>
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */
'use strict';

const fs = require('fs');
const path = require('path');

const folder = process.argv[2];
const matrices = JSON.parse(fs.readFileSync(process.argv[3], 'utf8'));

let now = 1000000;
let timers = [];
let timerId = 0;

function later(fn, ms) {
    timers.push({ id: ++timerId, at: now + (ms || 0), fn: fn });

    return timerId;
}

function drop(id) {
    timers = timers.filter(function (timer) { return timer.id !== id; });
}

async function settle() {
    for (let i = 0; i < 3; i++) {
        await new Promise(function (resolve) { setImmediate(resolve); });
    }
}

async function wait(ms) {
    const until = now + ms;

    await settle();

    for (;;) {
        const due = timers.filter(function (timer) { return timer.at <= until; }).sort(function (a, b) { return (a.at - b.at) || (a.id - b.id); })[0];

        if (!due) {
            break;
        }

        now = Math.max(now, due.at);
        drop(due.id);
        due.fn();
        await settle();
    }

    now = Math.max(now, until);
}

function heard(target) {
    const all = {};

    target.addEventListener = function (name, fn) { (all[name] = all[name] || []).push(fn); };
    target.fire = function (name, event) { (all[name] || []).forEach(function (fn) { fn(event || {}); }); };

    return target;
}

const classes = new Set(['d-none']);
const log = { found: [], states: [], several: [], asked: [], open: 0, frames: 0, loads: [], sizes: [], running: 0, most: 0 };
const video = {
    videoWidth: 1280, videoHeight: 720, readyState: 4, srcObject: null,
    classList: { add: function (name) { classes.add(name); }, remove: function (name) { classes.delete(name); }, contains: function (name) { return classes.has(name); } },
    play: function () { return Promise.resolve(); }
};
// The codes in the camera's picture: { code, x, y, size }, in its pixels.
let picture = [];
let cost = 0;
let loadFails = false;
let camera = function () { return true; };
let tracks = [];

// The video's cut drawn on a canvas, a grey level a pixel put in four bytes.
function draw(target, sx, sy, sw, sh, width, height) {
    target.pixels = new Uint8ClampedArray(width * height * 4).fill(255);

    for (let y = 0; y < height; y++) {
        for (let x = 0; x < width; x++) {
            const px = sx + (x + 0.5) * sw / width;
            const py = sy + (y + 0.5) * sh / height;
            let level = 225;

            picture.forEach(function (one) {
                const rows = matrices[one.code];
                const module = one.size / rows.length;
                const column = Math.floor((px - one.x) / module);
                const row = Math.floor((py - one.y) / module);

                if ((row >= 0) && (column >= 0) && (row < rows.length) && (column < rows.length) && rows[row][column]) {
                    level = 30;
                }
            });

            target.pixels.fill(level, (y * width + x) * 4, (y * width + x) * 4 + 3);
        }
    }
}

const pageDocument = heard({
    hidden: false,
    currentScript: { getAttribute: function (name) { return (name === 'data-reader') ? '/assets/js/pg_qr_read.js?v=1' : null; } },
    head: {
        appendChild: function (script) {
            log.loads.push(script.src);
            later(function () {
                if (loadFails) {
                    script.onerror();

                    return;
                }

                new Function('window', fs.readFileSync(path.join(folder, 'pg_qr_read.js'), 'utf8')).call(pageWindow, pageWindow);

                const read = pageWindow.PgQrRead.read;

                // A read takes the time the scenario says.
                pageWindow.PgQrRead = { read: function (pixels, width, height) { now += cost; log.sizes.push(width + 'x' + height); return read(pixels, width, height); } };
                script.onload();
            }, 50);
        }
    },
    createElement: function (tag) {
        if (tag !== 'canvas') {
            return {};
        }

        const canvas = { width: 0, height: 0 };

        canvas.getContext = function () {
            return {
                drawImage: function (from, sx, sy, sw, sh, dx, dy, dw, dh) { log.frames++; draw(canvas, sx, sy, sw, sh, dw, dh); },
                getImageData: function () { return { data: canvas.pixels }; }
            };
        };

        return canvas;
    }
});
const pageNavigator = {
    mediaDevices: {
        getUserMedia: function (asked) {
            log.asked.push(asked);

            return Promise.resolve(camera()).then(function (given) {
                if (given !== true) {
                    throw Object.assign(new Error('camera'), { name: given });
                }

                log.open++;

                let live = true;
                const track = heard({ stop: function () { if (live) { live = false; log.open--; } } });

                tracks = [track];

                return { getTracks: function () { return [track]; } };
            });
        }
    }
};
const pageWindow = heard({
    isSecureContext: true,
    setTimeout: later,
    clearTimeout: drop,
    document: pageDocument,
    navigator: pageNavigator
});

const scan = {
    wait: wait,
    log: log,
    video: video,
    window: pageWindow,
    navigator: pageNavigator,
    see: function (list) { picture = list; },
    // One code, large, in the middle of a 1280x720 picture.
    show: function (code) { picture = code ? [{ code: code, x: 460, y: 180, size: 360 }] : []; },
    camera: function (fn) { camera = fn; },
    slow: function (ms) { cost = ms; },
    reader: function (loads) { loadFails = !loads; },
    hide: function (off) { pageDocument.hidden = off; pageDocument.fire('visibilitychange'); },
    end: function () { log.open--; tracks[0].stop = function () {}; tracks[0].fire('ended'); },
    now: function () { return now; },
    // The browser's own reader, answering what the scenario says.
    detector: function (formats, detect) {
        pageWindow.BarcodeDetector = class {
            static getSupportedFormats() { return Promise.resolve(formats); }
            detect() { return detect(); }
        };
    },
    on: function (options) {
        return pageWindow.PgQrScan.on(video, Object.assign({
            found: function (code) { log.found.push(code); },
            state: function (state, reason) { log.states.push(reason ? state + ':' + reason : state); }
        }, options || {}));
    }
};

new Function('window', 'document', 'navigator', 'Date', fs.readFileSync(path.join(folder, 'pg_qr_scan.js'), 'utf8'))(
    pageWindow, pageDocument, pageNavigator, { now: function () { return now; } });

(new (Object.getPrototypeOf(async function () {}).constructor)('scan', fs.readFileSync(process.argv[4], 'utf8')))(scan).then(function (result) {
    console.log(JSON.stringify(result));
}, function (error) {
    console.log(error.stack);
    process.exit(1);
});
