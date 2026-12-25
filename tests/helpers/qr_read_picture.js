/**
 * Pinegrap - Enterprise Website Platform
 *
 * Pictures of QR codes for tests/qr_read_test.php, drawn in Node as a camera
 * would see them: turned, seen from the side, blurred, under uneven light,
 * with grain. The code's modules come from the caller as rows of 0 and 1.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */
'use strict';

// The same chances in every run.
function chances(seed) {
    var state = seed >>> 0;

    return function () {
        state = (state + 0x6D2B79F5) >>> 0;

        var t = Math.imul(state ^ (state >>> 15), state | 1);

        t ^= t + Math.imul(t ^ (t >>> 7), t | 61);

        return ((t ^ (t >>> 14)) >>> 0) / 4294967296;
    };
}

// The perspective from the picture to the unit square whose corners lie at
// `quad` (top left, top right, bottom right, bottom left).
function fromQuad(quad) {
    var p = quad;
    var dx1 = p[1][0] - p[2][0], dx2 = p[3][0] - p[2][0], sx = p[0][0] - p[1][0] + p[2][0] - p[3][0];
    var dy1 = p[1][1] - p[2][1], dy2 = p[3][1] - p[2][1], sy = p[0][1] - p[1][1] + p[2][1] - p[3][1];
    var det = (dx1 * dy2) - (dx2 * dy1);
    var g = ((sx * dy2) - (dx2 * sy)) / det;
    var h = ((dx1 * sy) - (sx * dy1)) / det;
    var a = p[1][0] - p[0][0] + (g * p[1][0]), b = p[3][0] - p[0][0] + (h * p[3][0]), c = p[0][0];
    var d = p[1][1] - p[0][1] + (g * p[1][1]), e = p[3][1] - p[0][1] + (h * p[3][1]), f = p[0][1];

    return [e - (f * h), (c * h) - b, (b * f) - (c * e), (f * g) - d, a - (c * g), (c * d) - (a * f),
        (d * h) - (e * g), (b * g) - (a * h), (a * e) - (b * d)];
}

// The corners of a square of `side` pixels around (x, y), turned.
function turned(x, y, side, degrees, mirror) {
    var angle = (degrees * Math.PI) / 180;
    var half = side / 2;

    return [[-half, -half], [half, -half], [half, half], [-half, half]].map(function (corner) {
        var u = mirror ? -corner[0] : corner[0];

        return [x + (u * Math.cos(angle)) - (corner[1] * Math.sin(angle)),
            y + (u * Math.sin(angle)) + (corner[1] * Math.cos(angle))];
    });
}

function blurred(from, w, h, sigma) {
    var radius = Math.ceil(sigma * 2.5);
    var kernel = [];
    var total = 0;
    var i;

    for (i = -radius; i <= radius; i++) {
        kernel.push(Math.exp(-(i * i) / (2 * sigma * sigma)));
        total += kernel[kernel.length - 1];
    }

    [[1, w], [w, h]].forEach(function (pass, down) {
        var out = new Float32Array(w * h);

        for (var y = 0; y < h; y++) {
            for (var x = 0; x < w; x++) {
                var sum = 0;

                for (var k = -radius; k <= radius; k++) {
                    var at = Math.max(0, Math.min((down ? h : w) - 1, (down ? y : x) + k));

                    sum += kernel[k + radius] * (down ? from[(at * w) + x] : from[(y * w) + at]);
                }

                out[(y * w) + x] = sum / total;
            }
        }

        from = out;
    });

    return from;
}

// options: width, height, quad, dark and light levels, ground (the level
// around the code's own quiet zone), quiet (modules), blur (pixels), light
// (`light_at`: x, y as shares -> factor), grain (levels), random, coloured (four
// bytes a pixel), fine (samples along a pixel's side, 2).
function draw(rows, options) {
    var w = options.width;
    var h = options.height;
    var size = rows.length;
    var back = fromQuad(options.quad);
    var dark = (options.dark === undefined) ? 20 : options.dark;
    var light = (options.light === undefined) ? 235 : options.light;
    var ground = (options.ground === undefined) ? light : options.ground;
    var quiet = (options.quiet === undefined) ? 4 : options.quiet;
    var fine = options.fine || 2;
    var levels = new Float32Array(w * h);
    var x, y, i;

    // Nothing but ground lies farther out than this.
    var places = options.quad.map(function (corner, index) {
        var far = options.quad[(index + 2) % 4];

        return [corner[0] + ((corner[0] - far[0]) * 0.6),
            corner[1] + ((corner[1] - far[1]) * 0.6)];
    });
    var span = [0, 1].map(function (axis) {
        var values = places.map(function (place) { return place[axis]; });

        return [Math.min.apply(null, values), Math.max.apply(null, values)];
    });

    for (y = 0; y < h; y++) {
        for (x = 0; x < w; x++) {
            var sum = 0;

            if ((x < span[0][0]) || (x > span[0][1]) || (y < span[1][0]) || (y > span[1][1])) {
                levels[(y * w) + x] = ground;
                continue;
            }

            for (i = 0; i < (fine * fine); i++) {
                var px = x + (((i % fine) + 0.5) / fine);
                var py = y + ((Math.floor(i / fine) + 0.5) / fine);
                var depth = (back[6] * px) + (back[7] * py) + back[8];
                var u = Math.floor((((back[0] * px) + (back[1] * py) + back[2]) / depth) * size);
                var v = Math.floor((((back[3] * px) + (back[4] * py) + back[5]) / depth) * size);

                if ((u >= 0) && (v >= 0) && (u < size) && (v < size)) {
                    sum += rows[v][u] ? dark : light;
                } else {
                    sum += ((u >= -quiet) && (v >= -quiet) && (u < (size + quiet)) && (v < (size + quiet))) ? light : ground;
                }
            }

            levels[(y * w) + x] = sum / (fine * fine);
        }
    }

    if (options.blur) {
        levels = blurred(levels, w, h, options.blur);
    }

    var grey = new Uint8ClampedArray(w * h);

    for (i = 0; i < grey.length; i++) {
        var level = levels[i];

        if (options.light_at) {
            level *= options.light_at((i % w) / w, Math.floor(i / w) / h);
        }

        if (options.grain) {
            level += (options.random() + options.random() - 1) * options.grain;
        }

        grey[i] = level;
    }

    return options.coloured ? coloured(grey) : grey;
}

function coloured(grey) {
    var out = new Uint8ClampedArray(grey.length * 4);

    for (var i = 0; i < grey.length; i++) {
        out[i * 4] = out[(i * 4) + 1] = out[(i * 4) + 2] = grey[i];
        out[(i * 4) + 3] = 255;
    }

    return out;
}

module.exports = { chances: chances, turned: turned, draw: draw, coloured: coloured };
