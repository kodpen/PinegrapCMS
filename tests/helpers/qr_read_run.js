/**
 * Pinegrap - Enterprise Website Platform
 *
 * The parts of tests/qr_read_test.php that run in Node: draws pictures of
 * the codes it is given (qr_read_picture.js), reads them with
 * assets/js/pg_qr_read.js and prints what went wrong as JSON.
 *
 *   node qr_read_run.js <part> <codes file>
 *
 * The codes file is a list of { text, version, level, mask, name, rows };
 * a text of null is a code the reader must not read.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */
'use strict';

var path = require('path');
var reader = require(path.join(__dirname, '../../pinegrap/assets/js/pg_qr_read.js'));
var picture = require('./qr_read_picture.js');
var codes = JSON.parse(require('fs').readFileSync(process.argv[3], 'utf8'));
var random = picture.chances(20261224);
var out = { faults: [], pictures: 0, read: 0 };

function name(code) {
    return code.name || (code.version + '-' + code.level);
}

// Reads one picture and notes what is not as it must be.
function check(label, code, options, more) {
    var found = reader.read(picture.draw(options.rows || code.rows, options), options.width, options.height);

    out.pictures++;

    if (code.text === null) {
        if (found) {
            out.faults.push(label + ' ' + name(code) + ': read as ' + JSON.stringify(found.text));
        }

        return found;
    }

    if (!found) {
        out.faults.push(label + ' ' + name(code) + ': not read');
    } else if (found.text !== code.text) {
        out.faults.push(label + ' ' + name(code) + ': wrong text ' + JSON.stringify(found.text));
    } else if ((found.version !== code.version) || (found.level !== code.level)
        || ((code.mask !== undefined) && (found.mask !== code.mask))
        || (found.mirrored !== !!(more && more.mirrored)) || (found.inverted !== !!(more && more.inverted))) {
        out.faults.push(label + ' ' + name(code) + ': ' + JSON.stringify(found));
    } else {
        out.read++;
    }

    return found;
}

// A code in the middle of a 640 x 480 picture.
function middle(code, unit, degrees, more) {
    var options = {
        width: 640,
        height: 480,
        random: random,
        quad: picture.turned(320 + (random() * 7), 240 + (random() * 7), code.rows.length * unit, degrees)
    };

    Object.keys(more || {}).forEach(function (key) {
        options[key] = more[key];
    });

    return options;
}

function copy(rows) {
    return rows.map(function (row) {
        return row.slice();
    });
}

var parts = {
    // Every code upright and turned, another angle for each.
    every: function () {
        codes.forEach(function (code, index) {
            check('upright', code, middle(code, 3, 0));
            check('turned', code, middle(code, 4, 11 + (index * 67)));
        });
    },

    // The same in a picture that holds the large ones, every other one upright.
    large: function () {
        codes.forEach(function (code, index) {
            var degrees = (index % 2) ? (11 + (index * 67)) : 0;

            check('at ' + degrees + ' degrees', code, {
                width: 1050,
                height: 1050,
                random: random,
                blur: 1,
                quad: picture.turned(525 + (random() * 7), 525 + (random() * 7), code.rows.length * 4, degrees)
            });
        });
    },

    // What a hand and a room do to the picture.
    hard: function () {
        codes.forEach(function (code) {
            var side = code.rows.length;
            var half = side * 2.6;
            var x = 320;
            var y = 240;

            check('mirrored', code, middle(code, 4, 0, { quad: picture.turned(x, y, side * 4, 20, true) }), { mirrored: true });
            check('light on dark', code, middle(code, 4, 25, { dark: 230, light: 20 }), { inverted: true });
            check('skewed', code, middle(code, 5, 0, {
                quad: [[x - (half * 0.5), y - (half * 0.8)], [x + (half * 1.1), y - (half * 0.8)],
                    [x + (half * 0.5), y + (half * 0.8)], [x - (half * 1.1), y + (half * 0.8)]]
            }));
            check('from the side', code, middle(code, 5, 0, {
                quad: [[x - (half * 0.7), y - (half * 0.75)], [x + (half * 0.75), y - (half * 0.65)],
                    [x + half, y + (half * 0.85)], [x - (half * 0.95), y + (half * 0.7)]]
            }));
            check('blurred', code, middle(code, 5, 9, { blur: 2.4 }));
            check('dim', code, middle(code, 5, 9, { dark: 8, light: 40, grain: 5 }));
            check('pale', code, middle(code, 5, 9, { dark: 120, light: 150, grain: 8 }));
            check('overexposed', code, middle(code, 5, 9, { dark: 200, light: 255, grain: 6 }));
            check('grainy', code, middle(code, 5, 9, { dark: 60, light: 190, grain: 60 }));
            check('light from one corner', code, middle(code, 5, 9, {
                light_at: function (u, v) { return 0.2 + (0.8 * u * v); }
            }));
            check('a shadow across', code, middle(code, 5, 9, {
                light_at: function (u, v) { return Math.max(0.35, Math.min(1, ((u + (v * 0.3) - 0.6) * 16) + 0.7)); }
            }));
            check('a narrow margin on a dark table', code, middle(code, 5, 9, { quiet: 1, ground: 30 }));
        });
    },

    // The corner without a mark is gone, and a mark has a scratch.
    spoiled: function () {
        codes.forEach(function (code) {
            var side = code.rows.length;
            var gone = Math.floor(side * 0.28);
            var rows = copy(code.rows);
            var x, y;

            for (y = side - gone; y < side; y++) {
                for (x = side - gone; x < side; x++) {
                    rows[y][x] = 1;
                }
            }

            check('a corner gone', code, middle(code, 5, 12, { rows: rows }));

            rows = copy(code.rows);

            for (x = 0; x < 9; x++) {
                rows[1][x] = 0;
            }

            check('a scratch over a mark', code, middle(code, 5, 12, { rows: rows }));
        });
    },

    makers: function () {
        codes.forEach(function (code) {
            check('', code, middle(code, 5, 11));
        });
    },

    // The first code with each of the others beside it, on either side.
    beside: function () {
        codes.slice(1).forEach(function (other) {
            [[180, 460], [460, 180]].forEach(function (places) {
                var one = picture.draw(codes[0].rows, { width: 640, height: 480, quad: picture.turned(places[0], 240, 180, 2) });
                var two = picture.draw(other.rows, { width: 640, height: 480, quad: picture.turned(places[1], 240, 200, -1) });
                var found = reader.read(one.map(function (level, i) { return Math.min(level, two[i]); }), 640, 480);

                out.pictures++;

                if (found && (found.text === codes[0].text)) {
                    out.read++;
                } else {
                    out.faults.push('beside ' + name(other) + ': ' + (found ? found.text : 'not read'));
                }
            });
        });
    },

    // Frames as a phone's camera gives them, and how long each takes.
    frames: function () {
        out.ms = {};

        [[640, 480], [1280, 720]].forEach(function (size) {
            codes.forEach(function (code) {
                var options = {
                    width: size[0],
                    height: size[1],
                    quad: picture.turned(size[0] * 0.55, size[1] / 2, size[1] * 0.6, 14),
                    blur: 1.2,
                    grain: 20,
                    random: random,
                    coloured: true
                };
                var frame = picture.draw(code.rows, options);
                var times = [];

                check('frame', code, options);

                for (var i = 0; i < 5; i++) {
                    var start = process.hrtime();

                    reader.read(frame, size[0], size[1]);

                    var took = process.hrtime(start);

                    times.push((took[0] * 1000) + (took[1] / 1e6));
                }

                times.sort(function (a, b) {
                    return a - b;
                });
                out.ms[size.join('x') + ' ' + name(code)] = Math.round(times[2]);
            });
        });
    },

    // Damage around what the correction can bear, marks with chance between
    // them, noise and shapes: a text is the code's own or none.
    damaged: function () {
        for (var n = 0; n < 1200; n++) {
            var code = codes[Math.floor(random() * codes.length)];
            var side = code.rows.length;
            var rows = copy(code.rows);
            var kind = n % 4;
            var x, y;

            if (kind === 0) {
                var share = random() * 0.3;

                rows.forEach(function (row) {
                    for (x = 0; x < side; x++) {
                        row[x] ^= (random() < share) ? 1 : 0;
                    }
                });
            } else if (kind === 1) {
                var part = Math.floor(side * (0.1 + (random() * 0.4)));
                var left = Math.floor(random() * (side - part));
                var top = Math.floor(random() * (side - part));

                for (y = top; y < (top + part); y++) {
                    for (x = left; x < (left + part); x++) {
                        rows[y][x] = (random() < 0.5) ? 1 : 0;
                    }
                }
            } else if (kind === 2) {
                for (y = 0; y < side; y++) {
                    for (x = 0; x < side; x++) {
                        if (!(((x < 9) && (y < 9)) || ((x >= (side - 8)) && (y < 9)) || ((x < 9) && (y >= (side - 8)))
                            || (x === 6) || (y === 6))) {
                            rows[y][x] = (random() < 0.5) ? 1 : 0;
                        }
                    }
                }
            }

            var found = reader.read(picture.draw(rows, {
                width: 150,
                height: 150,
                quad: picture.turned(75, 75, 118, random() * 360, random() < 0.3),
                blur: (kind === 3) ? (random() * 3) : 0,
                grain: random() * 70,
                random: random,
                fine: 2
            }), 150, 150);

            out.pictures++;

            if (found) {
                out.read++;

                if (found.text !== code.text) {
                    out.faults.push('damaged ' + name(code) + ': wrong text ' + JSON.stringify(found.text));
                }
            }
        }
    },

    // Pictures without a code.
    empty: function () {
        for (var n = 0; n < 400; n++) {
            var w = 160;
            var h = 120;
            var pixels = new Uint8ClampedArray(w * h);
            var kind = n % 4;

            pixels.forEach(function (level, i) {
                var x = i % w;
                var y = Math.floor(i / w);

                pixels[i] = (kind === 0) ? (random() * 256)
                    : ((kind === 1) ? n : ((kind === 2) ? (((Math.floor(x / (1 + (n % 9))) + Math.floor(y / (1 + (n % 7)))) % 2) * 255) : 200));
            });

            // Boxes over each other, as letters and furniture are.
            for (var i = 0; (kind === 3) && (i < 120); i++) {
                var left = Math.floor(random() * w);
                var top = Math.floor(random() * h);
                var right = Math.min(w, left + 1 + (random() * 40));
                var bottom = Math.min(h, top + 1 + (random() * 30));
                var level = random() * 256;

                for (var y = top; y < bottom; y++) {
                    for (var x = left; x < right; x++) {
                        pixels[(y * w) + x] = level;
                    }
                }
            }

            out.pictures++;

            if (reader.read(pixels, w, h) !== null) {
                out.faults.push('a text in picture ' + n);
            }
        }
    },

    contract: function () {
        var code = codes[0];
        var quad = [[60, 50], [260, 70], [240, 270], [40, 250]];
        var options = { width: 320, height: 300, quad: quad };
        var grey = picture.draw(code.rows, options);
        var coloured = picture.coloured(grey);
        var before = Buffer.from(coloured).toString('base64');
        var found = reader.read(coloured, 320, 300);
        var i;

        function same(label, a, b) {
            out.pictures++;

            if (JSON.stringify(a) !== JSON.stringify(b)) {
                out.faults.push(label + ': ' + JSON.stringify(b));
            }
        }

        out.keys = found && Object.keys(found);
        same('grey and coloured', found, reader.read(grey, 320, 300));
        same('a plain list', found, reader.read(Array.prototype.slice.call(grey), 320, 300));
        same('the pixels are not written', before, Buffer.from(coloured).toString('base64'));

        found.corners.forEach(function (corner, index) {
            if ((Math.abs(corner.x - quad[index][0]) > 2) || (Math.abs(corner.y - quad[index][1]) > 2)) {
                out.faults.push('corner ' + index + ': ' + JSON.stringify(corner));
            }
        });

        // The corners are the code's own, in a mirror too.
        var mirror = picture.turned(160, 150, 200, 0, true);

        found = reader.read(picture.draw(code.rows, { width: 320, height: 300, quad: mirror }), 320, 300);
        found.corners.forEach(function (corner, index) {
            if ((Math.abs(corner.x - mirror[index][0]) > 2) || (Math.abs(corner.y - mirror[index][1]) > 2)) {
                out.faults.push('mirrored corner ' + index + ': ' + JSON.stringify(corner));
            }
        });

        // A code drawn on nothing: black, and transparent between.
        var clear = new Uint8ClampedArray(coloured.length);

        for (i = 0; i < grey.length; i++) {
            clear[(i * 4) + 3] = 255 - grey[i];
        }

        same('a transparent ground', code.text, (reader.read(clear, 320, 300) || {}).text);

        // A photo larger than what is read at once.
        check('a large picture', code, { width: 3000, height: 2000, quad: picture.turned(1900, 900, 400, 33), fine: 1 });

        [[null, 100, 100], [undefined, 1, 1], [[], 0, 0], [grey, 300, 300], [grey, 320.5, 300], [grey, -320, -300],
            [grey, NaN, 300], [grey, '320', undefined], [new Uint8Array(400), 20, 20], ['text', 2, 2]].forEach(function (wrong, index) {
            same('wrong call ' + index, null, reader.read(wrong[0], wrong[1], wrong[2]));
        });
    }
};

parts[process.argv[2]]();
console.log(JSON.stringify(out));
