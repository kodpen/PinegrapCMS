/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs PgQrScan.picture() (assets/js/pg_qr_scan.js) without a browser for
 * tests/qr_picture_test.php: pictures drawn from the test's own codes
 * (qr_read_picture.js), a canvas that really scales, cuts and lays what is
 * transparent over its ground, and the real assets/js/pg_qr_read.js.
 *
 *   node qr_picture.js <assets/js folder> <codes.json> <scenario file>
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */
'use strict';

const fs = require('fs');
const path = require('path');
const drawing = require('./qr_read_picture.js');

const folder = process.argv[2];
const matrices = JSON.parse(fs.readFileSync(process.argv[3], 'utf8'));
const log = { loads: 0, reads: [], canvases: 0, largest: 0, revoked: 0 };
let loadFails = false;
// What a file holds, by the address made for it.
const files = {};

function named(name) {
    return Object.assign(new Error(name), { name: name });
}

// The mean of the source's pixels under each of the canvas's. A cut
// (sx, sy, sw, sh) counts the file's pixels, whatever size the element says,
// as Chromium does.
function paint(canvas, from, sx, sy, sw, sh, dx, dy, dw, dh) {
    if (from.broken || !from.data) {
        throw named('InvalidStateError');
    }

    canvas.tainted = canvas.tainted || !!from.foreign;

    for (let y = Math.max(0, -dy); y < Math.min(dh, canvas.height - dy); y++) {
        const top = Math.min(from.h - 1, Math.floor(sy + (y * sh / dh)));
        const bottom = Math.min(from.h, Math.max(top + 1, Math.floor(sy + ((y + 1) * sh / dh))));

        for (let x = Math.max(0, -dx); x < Math.min(dw, canvas.width - dx); x++) {
            const left = Math.min(from.w - 1, Math.floor(sx + (x * sw / dw)));
            const right = Math.min(from.w, Math.max(left + 1, Math.floor(sx + ((x + 1) * sw / dw))));
            const at = (((dy + y) * canvas.width) + dx + x) * 4;
            let level = 0;
            let cover = 0;

            for (let v = top; v < bottom; v++) {
                for (let u = left; u < right; u++) {
                    const place = ((v * from.w) + u) * 4;

                    level += from.data[place] * from.data[place + 3] / 255;
                    cover += from.data[place + 3] / 255;
                }
            }

            const count = (bottom - top) * (right - left);

            canvas.data[at] = canvas.data[at + 1] = canvas.data[at + 2] = (level / count) + (canvas.data[at] * (1 - (cover / count)));
            canvas.data[at + 3] = 255;
        }
    }
}

function newCanvas() {
    const canvas = { width: 0, height: 0, tainted: false };

    log.canvases++;
    canvas.getContext = function () {
        canvas.data = new Uint8ClampedArray(canvas.width * canvas.height * 4);
        log.largest = Math.max(log.largest, canvas.width, canvas.height);

        return {
            fillRect: function () { canvas.data.fill(255); },
            drawImage: function (from, a, b, c, d, dx, dy, dw, dh) {
                if (dw === undefined) {
                    paint(canvas, from, 0, 0, from.w, from.h, a, b, c, d);
                } else {
                    paint(canvas, from, a, b, c, d, dx, dy, dw, dh);
                }
            },
            getImageData: function () {
                if (canvas.tainted) {
                    throw named('SecurityError');
                }

                return { data: canvas.data };
            }
        };
    };

    return canvas;
}

const pageDocument = {
    currentScript: { getAttribute: function (name) { return (name === 'data-reader') ? '/assets/js/pg_qr_read.js?v=1' : null; } },
    head: {
        appendChild: function (script) {
            log.loads++;
            setImmediate(function () {
                if (loadFails) {
                    script.onerror();

                    return;
                }

                new Function('window', fs.readFileSync(path.join(folder, 'pg_qr_read.js'), 'utf8')).call(pageWindow, pageWindow);

                const read = pageWindow.PgQrRead.read;

                pageWindow.PgQrRead = { read: function (pixels, width, height) { log.reads.push(width + 'x' + height); return read(pixels, width, height); } };
                script.onload();
            });
        }
    },
    createElement: function (tag) { return (tag === 'canvas') ? newCanvas() : {}; }
};
const pageWindow = {
    setTimeout: setTimeout,
    clearTimeout: clearTimeout,
    document: pageDocument,
    URL: {
        createObjectURL: function (blob) { const url = 'blob:' + Object.keys(files).length; files[url] = blob.holds; return url; },
        revokeObjectURL: function () { log.revoked++; }
    },
    Image: function () { return element(null, false); }
};

// An image element: loaded with `holds`, or loading until arrive(). dense: so
// many of the file's pixels to one of the element's (srcset "2x").
function element(holds, complete) {
    const heard = { load: [], error: [] };
    const image = { naturalWidth: 0, naturalHeight: 0, complete: !!complete, loading: 'auto' };

    image.arrive = function (what) {
        Object.assign(image, what || {}, { complete: true, naturalWidth: what ? what.w / (what.dense || 1) : 0, naturalHeight: what ? what.h / (what.dense || 1) : 0 });
        heard[what ? 'load' : 'error'].slice().forEach(function (fn) { fn(); });
    };
    image.addEventListener = function (name, fn) { heard[name].push(fn); };
    image.removeEventListener = function (name, fn) { heard[name] = heard[name].filter(function (one) { return one !== fn; }); };
    Object.defineProperty(image, 'src', { set: function (url) { image.complete = false; setImmediate(function () { image.arrive(files[url]); }); } });

    if (complete) {
        image.arrive(holds);
    }

    return image;
}

const scan = {
    log: log,
    turned: drawing.turned,
    reader: function (loads) { loadFails = !loads; },
    // A picture of a code; options as in qr_read_picture.js. clear: the
    // light modules and the ground are transparent.
    draw: function (text, width, height, quad, options) {
        const set = Object.assign({ width: width, height: height, quad: quad, coloured: true }, options || {});
        const data = drawing.draw(text ? matrices[text] : [[0]], set);

        if (set.clear) {
            for (let i = 0; i < data.length; i += 4) {
                data[i + 3] = 255 - data[i];
                data[i] = data[i + 1] = data[i + 2] = 0;
            }
        }

        return { w: width, h: height, data: data };
    },
    // The picture laid at (x, y) of a larger one, white or transparent as
    // its own ground is.
    within: function (holds, width, height, x, y) {
        const data = new Uint8ClampedArray(width * height * 4).fill(holds.data[3] ? 255 : 0);

        for (let row = 0; row < holds.h; row++) {
            data.set(holds.data.subarray(row * holds.w * 4, (row + 1) * holds.w * 4), (((y + row) * width) + x) * 4);
        }

        return { w: width, h: height, data: data };
    },
    image: function (holds) { return element(holds, true); },
    loading: function () { return element(null, false); },
    canvas: function (holds) { return Object.assign({ width: holds.w, height: holds.h, getContext: function () {} }, holds); },
    file: function (holds) { return { size: 1, type: 'image/png', slice: function () {}, holds: holds }; },
    // [text or null, why, corners in whole pixels]
    ask: function (source) {
        let why = '';

        return pageWindow.PgQrScan.picture(source, function (reason) { why += reason; }).then(function (found) {
            return [found ? found.text : null, why, found ? found.corners.map(function (corner) { return [Math.round(corner.x), Math.round(corner.y)]; }) : null];
        });
    }
};

new Function('window', 'document', 'navigator', fs.readFileSync(path.join(folder, 'pg_qr_scan.js'), 'utf8'))(pageWindow, pageDocument, {});

(new (Object.getPrototypeOf(async function () {}).constructor)('scan', fs.readFileSync(process.argv[4], 'utf8')))(scan).then(function (result) {
    console.log(JSON.stringify(result));
}, function (error) {
    console.log(error.stack);
    process.exit(1);
});
