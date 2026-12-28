/**
 * Pinegrap - Enterprise Website Platform
 *
 * A QR code reader: a picture's pixels in, the text out. Pure: no camera, no
 * DOM, no request; the caller brings the pixels (a video frame or an image
 * drawn on a canvas) and does what it likes with the text.
 *
 *   var found = PgQrRead.read(pixels, width, height);
 *
 * What goes in
 *   pixels         Either four bytes a pixel, red, green, blue, alpha (the
 *                  `data` of a canvas's getImageData(); what is transparent
 *                  counts as white), or one byte a pixel, 0 black to 255
 *                  white. The length says which. Rows from the top, no
 *                  padding. The array is only read, never written.
 *   width, height  Whole pixels.
 *
 * What comes out
 *   null           Not read: no code in the picture, a code too damaged for
 *                  its error correction, a kind left out (below), or pixels
 *                  that do not match the size. The call never throws and
 *                  never gives a doubtful text.
 *   { text,        The text, never empty.
 *     version,     1 to 40.
 *     level,       'L', 'M', 'Q' or 'H'.
 *     mask,        0 to 7.
 *     mirrored,    true when the picture shows the code as in a mirror.
 *     inverted,    true for a light code on a dark ground.
 *     corners }    The code's four outer corners in the picture's pixels,
 *                  [{ x, y }, ...]: top left, top right, bottom right, bottom
 *                  left of the code itself, however it is turned.
 *
 * What it reads: versions 1 to 40 at every level, turned any way, mirrored, seen from the side,
 * under uneven light. Numeric, alphanumeric and byte text; bytes are UTF-8,
 * or ISO 8859-1 where the code itself says so.
 *
 * What is left out and gives null: Micro QR, Kanji mode,
 * other character sets, bytes that are not valid UTF-8, one part of a text
 * spread over several codes, GS1 (FNC1) codes. One code a picture: of
 * several, the first that is read.
 *
 * The call is synchronous and works on the whole picture; a side longer than
 * 1,400 pixels is read reduced first.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */
(function (root) {
    'use strict';

    var MAX_VERSION = 40;
    var MAX_SIDE = 1400;
    var MAX_PIXELS = 16000000;
    // How many marks, and how many threes of them, are looked at.
    var MAX_MARKS = 16;
    var MAX_TRIPLES = 10;

    // By version, for the levels L, M, Q, H: correction codewords in each
    // block, and the number of blocks.
    var BLOCKS = [
        null,
        [[7, 1], [10, 1], [13, 1], [17, 1]],
        [[10, 1], [16, 1], [22, 1], [28, 1]],
        [[15, 1], [26, 1], [18, 2], [22, 2]],
        [[20, 1], [18, 2], [26, 2], [16, 4]],
        [[26, 1], [24, 2], [18, 4], [22, 4]],
        [[18, 2], [16, 4], [24, 4], [28, 4]],
        [[20, 2], [18, 4], [18, 6], [26, 5]],
        [[24, 2], [22, 4], [22, 6], [26, 6]],
        [[30, 2], [22, 5], [20, 8], [24, 8]],
        [[18, 4], [26, 5], [24, 8], [28, 8]],
        [[20, 4], [30, 5], [28, 8], [24, 11]],
        [[24, 4], [22, 8], [26, 10], [28, 11]],
        [[26, 4], [22, 9], [24, 12], [22, 16]],
        [[30, 4], [24, 9], [20, 16], [24, 16]],
        [[22, 6], [24, 10], [30, 12], [24, 18]],
        [[24, 6], [28, 10], [24, 17], [30, 16]],
        [[28, 6], [28, 11], [28, 16], [28, 19]],
        [[30, 6], [26, 13], [28, 18], [28, 21]],
        [[28, 7], [26, 14], [26, 21], [26, 25]],
        [[28, 8], [26, 16], [30, 20], [28, 25]],
        [[28, 8], [26, 17], [28, 23], [30, 25]],
        [[28, 9], [28, 17], [30, 23], [24, 34]],
        [[30, 9], [28, 18], [30, 25], [30, 30]],
        [[30, 10], [28, 20], [30, 27], [30, 32]],
        [[26, 12], [28, 21], [30, 29], [30, 35]],
        [[28, 12], [28, 23], [28, 34], [30, 37]],
        [[30, 12], [28, 25], [30, 34], [30, 40]],
        [[30, 13], [28, 26], [30, 35], [30, 42]],
        [[30, 14], [28, 28], [30, 38], [30, 45]],
        [[30, 15], [28, 29], [30, 40], [30, 48]],
        [[30, 16], [28, 31], [30, 43], [30, 51]],
        [[30, 17], [28, 33], [30, 45], [30, 54]],
        [[30, 18], [28, 35], [30, 48], [30, 57]],
        [[30, 19], [28, 37], [30, 51], [30, 60]],
        [[30, 19], [28, 38], [30, 53], [30, 63]],
        [[30, 20], [28, 40], [30, 56], [30, 66]],
        [[30, 21], [28, 43], [30, 59], [30, 70]],
        [[30, 22], [28, 45], [30, 62], [30, 74]],
        [[30, 24], [28, 47], [30, 65], [30, 77]],
        [[30, 25], [28, 49], [30, 68], [30, 81]]
    ];
    var LEVELS = ['L', 'M', 'Q', 'H'];
    // The two level bits of the format information, as an index of LEVELS.
    var FORMAT_LEVEL = [1, 0, 3, 2];
    var ALPHANUMERIC = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ $%*+-./:';

    /* ---- Arithmetic in the field of 256 elements ---- */

    var EXP = new Uint8Array(512);
    var LOG = new Uint8Array(256);

    (function () {
        var value = 1;

        for (var i = 0; i < 255; i++) {
            EXP[i] = value;
            EXP[i + 255] = value;
            LOG[value] = i;
            value = (value << 1) ^ ((value & 128) ? 0x11d : 0);
        }
    }());

    function times(a, b) {
        return (a && b) ? EXP[LOG[a] + LOG[b]] : 0;
    }

    // The block's syndromes, or null when all are zero (nothing is wrong).
    function syndromes(block, count) {
        var out = new Uint8Array(count);
        var wrong = false;

        for (var i = 0; i < count; i++) {
            var sum = 0;

            for (var j = 0; j < block.length; j++) {
                sum = (sum ? EXP[LOG[sum] + i] : 0) ^ block[j];
            }

            out[i] = sum;
            wrong = wrong || (sum !== 0);
        }

        return wrong ? out : null;
    }

    // Corrects a block in place (Reed-Solomon, `count` correction codewords,
    // at most `most` wrong codewords). false: it cannot be corrected.
    function correct(block, count, most) {
        var synd = syndromes(block, count);

        if (!synd) {
            return true;
        }

        // Berlekamp-Massey: the shortest register that makes the syndromes.
        var locator = new Uint8Array(count + 1);
        var before = new Uint8Array(count + 1);
        var length = 0;
        var shift = 1;
        var last = 1;
        var i, j, n;

        locator[0] = 1;
        before[0] = 1;

        for (n = 0; n < count; n++) {
            var gap = synd[n];

            for (i = 1; i <= length; i++) {
                gap ^= times(locator[i], synd[n - i]);
            }

            if (!gap) {
                shift++;
                continue;
            }

            var kept = locator.slice(0);
            var factor = EXP[LOG[gap] + 255 - LOG[last]];

            for (i = shift; i <= count; i++) {
                locator[i] ^= times(factor, before[i - shift]);
            }

            if ((2 * length) <= n) {
                length = n + 1 - length;
                before = kept;
                last = gap;
                shift = 1;
            } else {
                shift++;
            }
        }

        if (length > most) {
            return false;
        }

        // The error evaluator, for the size of each error.
        var evaluator = new Uint8Array(length);

        for (i = 0; i < length; i++) {
            for (j = 0; j <= i; j++) {
                evaluator[i] ^= times(locator[j], synd[i - j]);
            }
        }

        var found = 0;

        for (var place = 0; place < block.length; place++) {
            // The place counted from the end is the power of its locator.
            var power = block.length - 1 - place;
            var inverse = (255 - power) % 255;
            var value = 0;
            var slope = 0;
            var size = 0;

            for (i = 0; i <= length; i++) {
                var term = locator[i] ? EXP[(LOG[locator[i]] + (inverse * i)) % 255] : 0;

                value ^= term;
                slope ^= (i & 1) ? term : 0;
            }

            if (value) {
                continue;
            }

            if (!slope) {
                return false;
            }

            for (i = 0; i < length; i++) {
                size ^= evaluator[i] ? EXP[(LOG[evaluator[i]] + (inverse * i)) % 255] : 0;
            }

            // `slope` is the locator's odd part, which is its derivative
            // multiplied by the inverse; the two powers cancel out.
            block[place] ^= size ? EXP[LOG[size] + 255 - LOG[slope]] : 0;
            found++;
        }

        // Read again: what is not a whole codeword now is not accepted.
        return (found === length) && !syndromes(block, count);
    }

    /* ---- The layout of a version ---- */

    var layouts = [];

    // The middles of the alignment marks on one side.
    function alignmentPlaces(version) {
        if (version < 2) {
            return [];
        }

        // Evenly spread from the far end by an even step; what is left over
        // lies between the first two.
        var count = Math.floor(version / 7) + 2;
        var step = (version === 32) ? 26 : (Math.ceil(((4 * version) + 4) / ((2 * count) - 2)) * 2);
        var places = [6];

        for (var i = count - 2; i >= 0; i--) {
            places.push((4 * version) + 10 - (i * step));
        }

        return places;
    }

    // Which modules carry no data, and the alignment marks, nearest the top
    // left corner first.
    function layout(version) {
        if (layouts[version]) {
            return layouts[version];
        }

        var size = 17 + (4 * version);
        var fixed = new Uint8Array(size * size);
        var marks = [];
        var places = alignmentPlaces(version);

        function fill(left, top, width, height) {
            for (var y = top; y < (top + height); y++) {
                for (var x = left; x < (left + width); x++) {
                    fixed[(y * size) + x] = 1;
                }
            }
        }

        fill(0, 0, 9, 9);
        fill(size - 8, 0, 8, 9);
        fill(0, size - 8, 9, 8);
        fill(0, 6, size, 1);
        fill(6, 0, 1, size);

        if (version >= 7) {
            fill(size - 11, 0, 3, 6);
            fill(0, size - 11, 6, 3);
        }

        places.forEach(function (y) {
            places.forEach(function (x) {
                if (((x === 6) && (y === 6)) || ((x + y) === (size - 1) && ((x === 6) || (y === 6)))) {
                    return;
                }

                fill(x - 2, y - 2, 5, 5);
                marks.push({ x: x + 0.5, y: y + 0.5 });
            });
        });

        marks.sort(function (a, b) {
            return (a.x + a.y) - (b.x + b.y);
        });

        layouts[version] = { size: size, fixed: fixed, marks: marks };

        return layouts[version];
    }

    function masked(mask, x, y) {
        switch (mask) {
            case 0: return ((x + y) % 2) === 0;
            case 1: return (y % 2) === 0;
            case 2: return (x % 3) === 0;
            case 3: return ((x + y) % 3) === 0;
            case 4: return ((Math.floor(y / 2) + Math.floor(x / 3)) % 2) === 0;
            case 5: return (((x * y) % 2) + ((x * y) % 3)) === 0;
            case 6: return ((((x * y) % 2) + ((x * y) % 3)) % 2) === 0;
            default: return ((((x + y) % 2) + ((x * y) % 3)) % 2) === 0;
        }
    }

    /* ---- From modules to text ---- */

    var formats = null;

    // The 32 valid format words: five bits and ten correction bits.
    function formatWords() {
        if (!formats) {
            formats = [];

            for (var i = 0; i < 32; i++) {
                var rest = i << 10;

                for (var bit = 14; bit >= 10; bit--) {
                    if (rest & (1 << bit)) {
                        rest ^= 0x537 << (bit - 10);
                    }
                }

                formats.push(((i << 10) | rest) ^ 0x5412);
            }
        }

        return formats;
    }

    function bitCount(value) {
        var count = 0;

        while (value) {
            value &= value - 1;
            count++;
        }

        return count;
    }

    // The format as its two copies tell it: one or two { level, mask }, the
    // surer first; none when both are more than three bits from any.
    function readFormats(size, dark) {
        var first = 0;
        var second = 0;
        var i;

        for (i = 0; i < 15; i++) {
            // Bit i of the copy around the top left mark.
            var one = (i < 6) ? dark(8, i)
                : ((i < 8) ? dark(8, i + 1) : ((i === 8) ? dark(7, 8) : dark(14 - i, 8)));
            // Bit i of the copy shared by the two other marks.
            var two = (i < 8) ? dark(size - 1 - i, 8) : dark(8, size - 15 + i);

            first |= one << i;
            second |= two << i;
        }

        var out = [];

        [first, second].forEach(function (word) {
            var best = null;

            formatWords().forEach(function (valid, index) {
                var off = bitCount(valid ^ word);

                if ((off <= 3) && (!best || (off < best.off))) {
                    best = { off: off, index: index, level: FORMAT_LEVEL[index >> 3], mask: index & 7 };
                }
            });

            if (best && !(out.length && (out[0].index === best.index))) {
                out.push(best);
            }
        });

        return out.sort(function (a, b) {
            return a.off - b.off;
        });
    }

    // The data codewords in their order, corrected; null when a block does
    // not pass the correction.
    function readCodewords(version, format, dark) {
        var plan = layout(version);
        var size = plan.size;
        var words = [];
        var word = 0;
        var bits = 0;
        var x, y, i, j;

        for (var right = size - 1, up = true; right > 0; right -= 2, up = !up) {
            if (right === 6) {
                right--;
            }

            for (var step = 0; step < size; step++) {
                y = up ? (size - 1 - step) : step;

                for (x = right; x > (right - 2); x--) {
                    if (plan.fixed[(y * size) + x]) {
                        continue;
                    }

                    word = (word << 1) | (dark(x, y) ^ (masked(format.mask, x, y) ? 1 : 0));

                    if (++bits === 8) {
                        words.push(word);
                        word = 0;
                        bits = 0;
                    }
                }
            }
        }

        var extra = BLOCKS[version][format.level][0];
        var count = BLOCKS[version][format.level][1];
        // The first blocks are one codeword shorter when it does not divide.
        var shorter = Math.floor(words.length / count) - extra;
        var shortBlocks = count - (words.length % count);
        var blocks = [];
        var at = 0;

        for (i = 0; i < count; i++) {
            blocks.push([]);
        }

        for (j = 0; j <= shorter; j++) {
            for (i = (j < shorter) ? 0 : shortBlocks; i < count; i++) {
                blocks[i].push(words[at++]);
            }
        }

        for (j = 0; j < extra; j++) {
            for (i = 0; i < count; i++) {
                blocks[i].push(words[at++]);
            }
        }

        // The smallest codes keep some of their correction to tell a wrong
        // reading from a right one, as the standard asks.
        var most = extra >> 1;

        if (((version === 1) && (format.level < 2)) || ((version === 2) && (format.level === 0))) {
            most--;
        }

        var data = [];

        for (i = 0; i < count; i++) {
            if (!correct(blocks[i], extra, most)) {
                return null;
            }

            data = data.concat(blocks[i].slice(0, blocks[i].length - extra));
        }

        return data;
    }

    // The text of a run of bytes; null when they are not valid UTF-8.
    function bytesText(bytes, latin) {
        var out = '';

        for (var i = 0; i < bytes.length; i++) {
            out += latin ? String.fromCharCode(bytes[i]) : ((bytes[i] < 16) ? '%0' : '%') + bytes[i].toString(16);
        }

        if (latin) {
            return out;
        }

        try {
            return decodeURIComponent(out);
        } catch (e) {
            return null;
        }
    }

    // The text in the data codewords; null for what is left out.
    function readText(data, version) {
        var total = data.length * 8;
        var at = 0;
        var text = '';
        var bytes = [];
        var latin = false;
        // The bits of a run's length grow with the version, in three classes.
        var wide = (version >= 27) ? 2 : ((version >= 10) ? 1 : 0);

        function left() {
            return total - at;
        }

        function take(count) {
            var value = 0;

            while (count--) {
                value = (value << 1) | ((data[at >> 3] >> (7 - (at & 7))) & 1);
                at++;
            }

            return value;
        }

        // Bytes of neighbouring segments are one run: a letter of several
        // bytes may be cut between two of them.
        function flush() {
            var part = bytesText(bytes, latin);

            bytes = [];

            if (part === null) {
                return false;
            }

            text += part;

            return true;
        }

        while (left() >= 4) {
            var mode = take(4);
            var count, value, digits;

            if (mode === 0) {
                break;
            }

            if (mode === 7) {
                if ((left() < 8) || !flush()) {
                    return null;
                }

                value = take(8);

                // 1 and 3: ISO 8859-1; 26: UTF-8. A number of two or three
                // bytes begins with a set bit and is none of them.
                if ((value !== 1) && (value !== 3) && (value !== 26)) {
                    return null;
                }

                latin = (value !== 26);
                continue;
            }

            if ((mode !== 1) && (mode !== 2) && (mode !== 4)) {
                return null;
            }

            var countBits = (mode === 1) ? (10 + (wide * 2)) : ((mode === 2) ? (9 + (wide * 2)) : (wide ? 16 : 8));

            if (left() < countBits) {
                return null;
            }

            count = take(countBits);

            if (mode === 4) {
                if (left() < (count * 8)) {
                    return null;
                }

                while (count--) {
                    bytes.push(take(8));
                }
            } else if (mode === 1) {
                while (count > 0) {
                    digits = Math.min(3, count);

                    if (left() < ((digits * 3) + 1)) {
                        return null;
                    }

                    value = String(take((digits * 3) + 1));

                    if (value.length > digits) {
                        return null;
                    }

                    value = ('00' + value).slice(-digits);

                    for (var d = 0; d < digits; d++) {
                        bytes.push(value.charCodeAt(d));
                    }

                    count -= digits;
                }
            } else {
                while (count > 0) {
                    digits = Math.min(2, count);

                    if (left() < ((digits * 5) + 1)) {
                        return null;
                    }

                    value = take((digits * 5) + 1);

                    if (value >= ((digits === 2) ? 2025 : 45)) {
                        return null;
                    }

                    if (digits === 2) {
                        bytes.push(ALPHANUMERIC.charCodeAt(Math.floor(value / 45)));
                    }

                    bytes.push(ALPHANUMERIC.charCodeAt(value % 45));
                    count -= digits;
                }
            }
        }

        if (!flush()) {
            return null;
        }

        // A byte order mark says how to read the text, it is not part of it.
        text = text.replace(/^\uFEFF/, '');

        return (text === '') ? null : text;
    }

    // Reads a grid of modules (1 dark, 0 light), as drawn and as in a mirror.
    function readModules(modules, version) {
        var size = layout(version).size;

        for (var turn = 0; turn < 2; turn++) {
            var dark = turn
                ? function (x, y) { return modules[(x * size) + y]; }
                : function (x, y) { return modules[(y * size) + x]; };
            var tries = readFormats(size, dark);

            for (var i = 0; i < tries.length; i++) {
                var data = readCodewords(version, tries[i], dark);

                if (data) {
                    var text = readText(data, version);

                    // The correction passed: another way of reading the same
                    // modules would only be a worse one.
                    return {
                        text: text,
                        version: version,
                        level: LEVELS[tries[i].level],
                        mask: tries[i].mask,
                        mirrored: (turn === 1)
                    };
                }
            }
        }

        return null;
    }

    /* ---- The picture ---- */

    // Grey levels, reduced by a whole factor (the mean of each square).
    // Places in a picture are measured from its edge: the middle of the
    // first pixel is 0.5.
    function greyPicture(pixels, width, height, factor) {
        var coloured = (pixels.length === (width * height * 4));
        var w = Math.floor(width / factor);
        var h = Math.floor(height / factor);
        var grey = new Uint8Array(w * h);
        var area = factor * factor;
        var at = 0;

        for (var y = 0; y < h; y++) {
            for (var x = 0; x < w; x++) {
                var sum = 0;

                for (var dy = 0; dy < factor; dy++) {
                    var from = (((y * factor) + dy) * width) + (x * factor);

                    for (var dx = 0; dx < factor; dx++, from++) {
                        if (coloured) {
                            var i = from * 4;
                            var level = ((pixels[i] * 77) + (pixels[i + 1] * 150) + (pixels[i + 2] * 29)) >> 8;
                            var alpha = pixels[i + 3];

                            sum += (alpha === 255) ? level : (255 + (((level - 255) * alpha) / 255));
                        } else {
                            sum += pixels[from];
                        }
                    }
                }

                grey[at++] = (area === 1) ? sum : (sum / area);
            }
        }

        return { grey: grey, width: w, height: h };
    }

    // The grey level at any place, between the four pixels around it.
    function levelAt(picture, x, y) {
        var w = picture.width;
        var right = w - 1;
        var bottom = picture.height - 1;

        x -= 0.5;
        y -= 0.5;
        x = (x > 0) ? ((x < right) ? x : right) : 0;
        y = (y > 0) ? ((y < bottom) ? y : bottom) : 0;

        var left = x | 0;
        var top = y | 0;
        var fx = x - left;
        var fy = y - top;
        var at = (top * w) + left;
        var across = (left < right) ? 1 : 0;
        var down = (top < bottom) ? w : 0;
        var grey = picture.grey;

        return ((grey[at] * (1 - fx)) + (grey[at + across] * fx)) * (1 - fy)
            + ((grey[at + down] * (1 - fx)) + (grey[at + down + across] * fx)) * fy;
    }

    // Sums of everything above and to the left, for quick means.
    function sumTable(picture) {
        var w = picture.width;
        var h = picture.height;
        var grey = picture.grey;
        var sums = new Uint32Array((w + 1) * (h + 1));
        var at = 0;

        for (var y = 0; y < h; y++) {
            var row = 0;
            var to = ((y + 1) * (w + 1)) + 1;

            for (var x = 0; x < w; x++, to++) {
                row += grey[at++];
                sums[to] = sums[to - w - 1] + row;
            }
        }

        return sums;
    }

    // DARK for each pixel darker than the mean of the square around it, LIGHT
    // for each one lighter, so a shadow over a part of the picture does not
    // matter. A pixel close to the mean is 0: the grain of an even wall is
    // nothing.
    var DARK = 1;
    var LIGHT = 2;

    function inkPixels(picture, sums, radius) {
        var w = picture.width;
        var h = picture.height;
        var grey = picture.grey;
        var out = new Uint8Array(w * h);
        var at = 0;

        for (var y = 0; y < h; y++) {
            var first = Math.max(0, y - radius);
            var end = Math.min(h, y + radius + 1);
            var top = first * (w + 1);
            var bottom = end * (w + 1);
            var rows = end - first;

            for (var x = 0; x < w; x++, at++) {
                var left = (x > radius) ? (x - radius) : 0;
                var right = ((x + radius + 1) < w) ? (x + radius + 1) : w;
                var sum = (sums[bottom + right] - sums[bottom + left]) - (sums[top + right] - sums[top + left]);
                var count = rows * (right - left);
                var off = sum - (grey[at] * count);
                // Two levels and a fiftieth of the mean.
                var margin = (2 * count) + (sum * 0.02);

                out[at] = (off > margin) ? DARK : ((off < -margin) ? LIGHT : 0);
            }
        }

        return out;
    }

    /* ---- The corner marks ---- */

    // Five runs as a line through a corner mark cuts them: 1 1 3 1 1.
    function markRuns(a, b, c, d, e) {
        var unit = (a + b + c + d + e) / 7;
        var slack = (unit * 0.55) + 0.3;

        return (Math.abs(a - unit) < slack) && (Math.abs(b - unit) < slack)
            && (Math.abs(c - (3 * unit)) < (slack * 2))
            && (Math.abs(d - unit) < slack) && (Math.abs(e - unit) < slack);
    }

    // The mark along a line of pixels through (x, y): how far its middle is
    // from there and its length; null when the line cuts no mark.
    function crossMark(ink, colour, start, step, back, ahead, most) {
        var runs = [0, 0, 0, 0, 0];
        var i, run, want;

        for (i = 0, run = 2, want = true; i <= back; i++) {
            if ((ink[start - (i * step)] === colour) !== want) {
                if (run === 0) {
                    break;
                }

                run--;
                want = !want;
            }

            if (++runs[run] > most) {
                return null;
            }
        }

        if (run > 0) {
            return null;
        }

        var before = runs[2];

        for (i = 1, run = 2, want = true; i <= ahead; i++) {
            if ((ink[start + (i * step)] === colour) !== want) {
                if (run === 4) {
                    break;
                }

                run++;
                want = !want;
            }

            if (++runs[run] > (most * 2)) {
                return null;
            }
        }

        if ((run < 4) || !markRuns(runs[0], runs[1], runs[2], runs[3], runs[4])) {
            return null;
        }

        return {
            // From the edge of the starting pixel to the middle of the mark.
            middle: 1 - before + (runs[2] / 2),
            length: runs[0] + runs[1] + runs[2] + runs[3] + runs[4]
        };
    }

    // The corner marks of one colour, those seen on the most lines first.
    function findMarks(ink, colour, w, h) {
        var list = [];

        function check(x, y, length) {
            var column = x | 0;
            var down = crossMark(ink, colour, (y * w) + column, w, y, h - 1 - y, length);

            if (!down || (down.length > (length * 2.5)) || ((down.length * 2.5) < length)) {
                return;
            }

            var middleY = y + down.middle;
            var row = middleY | 0;
            var across = crossMark(ink, colour, (row * w) + column, 1, column, w - 1 - column, length);

            if (!across) {
                return;
            }

            var middleX = column + across.middle;
            var unit = (across.length + down.length) / 14;

            for (var i = 0; i < list.length; i++) {
                var mark = list[i];

                if ((Math.abs(mark.x - middleX) < (unit * 1.5)) && (Math.abs(mark.y - middleY) < (unit * 1.5))
                    && (mark.unit < (unit * 1.7)) && (unit < (mark.unit * 1.7))) {
                    mark.x = ((mark.x * mark.seen) + middleX) / (mark.seen + 1);
                    mark.y = ((mark.y * mark.seen) + middleY) / (mark.seen + 1);
                    mark.unit = ((mark.unit * mark.seen) + unit) / (mark.seen + 1);
                    mark.seen++;

                    return;
                }
            }

            // A picture full of grain makes no endless list: what was seen
            // once and lies behind the line by now was chance.
            if (list.length >= 150) {
                list = list.filter(function (old) {
                    return (old.seen > 1) || (old.y > (y - (old.unit * 4)));
                });
            }

            if (list.length < 400) {
                list.push({ x: middleX, y: middleY, unit: unit, seen: 1 });
            }
        }

        for (var y = 1; y < h; y += 2) {
            var from = y * w;
            var a = 0, b = 0, c = 0, d = 0;
            var start = 0;
            var inked = (ink[from] === colour);

            for (var x = 1; x <= w; x++) {
                if ((x < w) && ((ink[from + x] === colour) === inked)) {
                    continue;
                }

                var e = x - start;

                if (inked && a && markRuns(a, b, c, d, e)) {
                    check(x - e - d - (c / 2), y, a + b + c + d + e);
                }

                a = b;
                b = c;
                c = d;
                d = e;
                start = x;
                inked = !inked;
            }
        }

        // Seen on as many lines as its size gives: a true mark whatever its
        // size, a chance one on a line or two.
        list.sort(function (p, q) {
            return (q.seen / Math.sqrt(q.unit)) - (p.seen / Math.sqrt(p.unit));
        });

        return list.slice(0, MAX_MARKS);
    }

    // The three edges a line from a mark's middle crosses (its core, its
    // light ring, its dark ring), as shares of the way to (toX, toY), where
    // the outer edge is expected; null when they do not lie as in a mark.
    function markEdges(picture, mark, toX, toY, sign, middle) {
        var dx = toX - mark.x;
        var dy = toY - mark.y;
        var steps = Math.max(12, Math.min(60, Math.ceil(Math.sqrt((dx * dx) + (dy * dy)) * 2)));
        var out = [];
        var before = 0;

        for (var i = 1; i <= (steps * 1.4); i++) {
            var share = i / steps;
            var side = sign * (levelAt(picture, mark.x + (dx * share), mark.y + (dy * share)) - middle);

            // Inside the core and the dark ring the level is on the near
            // side of the middle, between them on the other.
            var crossed = (out.length === 1) ? (side < 0) : (side >= 0);

            if (crossed && (i > 1)) {
                var span = side - before;

                out.push((i - ((span !== 0) ? (side / span) : 0)) / steps);

                if (out.length === 3) {
                    return out;
                }
            }

            before = side;
        }

        return null;
    }

    // How long a module is at a mark in the direction of a place, measured
    // from the outer edge on one side to that on the other.
    function unitTowards(picture, mark, toX, toY, sign) {
        var dx = toX - mark.x;
        var dy = toY - mark.y;
        var far = Math.sqrt((dx * dx) + (dy * dy));
        var reach = mark.unit * 4.6;
        var ahead, behind;

        dx *= reach / far;
        dy *= reach / far;
        ahead = markEdges(picture, mark, mark.x + dx, mark.y + dy, sign, mark.middle);
        behind = markEdges(picture, mark, mark.x - dx, mark.y - dy, sign, mark.middle);

        return (ahead && behind) ? (((ahead[2] + behind[2]) * reach) / 7) : 0;
    }

    // The grey level that parts dark from light at a mark: the middle between
    // its light ring and its dark ring. Both are one module wide, so a blur
    // greys them alike, while the core stays dark.
    function markLevels(picture, mark, sign) {
        var core = levelAt(picture, mark.x, mark.y);
        var light = 0;
        var dark = 0;

        for (var i = 0; i < 16; i++) {
            var angle = (i * Math.PI) / 8;
            var brightest = core;
            var darkest = null;

            for (var far = 1.2; far <= 4.4; far += 0.2) {
                var level = levelAt(picture, mark.x + (Math.cos(angle) * far * mark.unit),
                    mark.y + (Math.sin(angle) * far * mark.unit));

                if ((far < 3) && ((sign * (level - brightest)) > 0)) {
                    brightest = level;
                    darkest = null;
                } else if ((darkest === null) || ((sign * (level - darkest)) < 0)) {
                    darkest = level;
                }
            }

            light += brightest / 16;
            dark += ((darkest === null) ? core : darkest) / 16;
        }

        mark.middle = (light + dark) / 2;
        mark.contrast = Math.abs(light - core);
    }

    // Threes of marks that can be the corners of one code, the likeliest
    // first: { corner, right, down, size }, `right` clockwise from `down`
    // around the corner, `size` the modules on a side as they are measured.
    function findTriples(picture, marks, sign) {
        var units = [];
        var out = [];
        var count, i, j, k;

        marks.forEach(function (mark) {
            markLevels(picture, mark, sign);
        });
        marks = marks.filter(function (mark) {
            return mark.contrast >= 8;
        });
        count = marks.length;

        // Modules between two marks' middles. Seen from the side, the module
        // is longer at one end; the way between is right with the geometric
        // mean of the two.
        function between(p, q) {
            var key = (Math.min(p, q) * count) + Math.max(p, q);

            if (units[key] === undefined) {
                var a = marks[p];
                var b = marks[q];
                var one = unitTowards(picture, a, b.x, b.y, sign);
                var two = one && unitTowards(picture, b, a.x, a.y, sign);

                units[key] = (one && two && (one < (two * 2.5)) && (two < (one * 2.5)))
                    ? (Math.sqrt(((a.x - b.x) * (a.x - b.x)) + ((a.y - b.y) * (a.y - b.y))) / Math.sqrt(one * two))
                    : 0;
            }

            return units[key];
        }

        for (i = 0; i < count; i++) {
            for (j = 0; j < count; j++) {
                for (k = j + 1; k < count; k++) {
                    if ((i === j) || (i === k)) {
                        continue;
                    }

                    var one = between(i, j);
                    var two = between(i, k);

                    if (!one || !two || (Math.min(one, two) < 11) || (Math.max(one, two) > ((4 * MAX_VERSION) + 16))) {
                        continue;
                    }

                    var ax = marks[j].x - marks[i].x;
                    var ay = marks[j].y - marks[i].y;
                    var bx = marks[k].x - marks[i].x;
                    var by = marks[k].y - marks[i].y;
                    var turn = (ax * by) - (ay * bx);
                    var spread = Math.sqrt(((ax * ax) + (ay * ay)) * ((bx * bx) + (by * by)));
                    var uneven = Math.abs(Math.log(one / two));
                    var slant = Math.abs((ax * bx) + (ay * by)) / spread;

                    if ((uneven > 0.35) || (slant > 0.8)) {
                        continue;
                    }

                    out.push({
                        corner: marks[i],
                        right: (turn > 0) ? marks[j] : marks[k],
                        down: (turn > 0) ? marks[k] : marks[j],
                        size: ((one + two) / 2) + 7,
                        fault: (uneven * 3) + slant
                    });
                }
            }
        }

        out.sort(function (a, b) {
            return a.fault - b.fault;
        });

        return out.slice(0, MAX_TRIPLES);
    }

    /* ---- The grid ---- */

    // Solves a square system in place (rows of coefficients and the value);
    // null when it has no single answer.
    function solve(rows) {
        var count = rows.length;
        var i, j, k;

        for (i = 0; i < count; i++) {
            var best = i;

            for (j = i + 1; j < count; j++) {
                if (Math.abs(rows[j][i]) > Math.abs(rows[best][i])) {
                    best = j;
                }
            }

            if (Math.abs(rows[best][i]) < 1e-12) {
                return null;
            }

            var swap = rows[i];

            rows[i] = rows[best];
            rows[best] = swap;

            for (j = i + 1; j < count; j++) {
                var factor = rows[j][i] / rows[i][i];

                for (k = i; k <= count; k++) {
                    rows[j][k] -= factor * rows[i][k];
                }
            }
        }

        var out = [];

        for (i = count - 1; i >= 0; i--) {
            var value = rows[i][count];

            for (j = i + 1; j < count; j++) {
                value -= rows[i][j] * out[j];
            }

            out[i] = value / rows[i][i];
        }

        return out;
    }

    // The perspective that takes picture places to module places, from edges:
    // each edge is a place known to lie on one line of the grid, { x, y,
    // down (false: a column line, true: a row line), line, weight }. Such an
    // edge is one linear equation of the eight numbers, so all of them
    // together are fitted at once; those far off are left out and the rest
    // fitted again. Gives the way back, from modules to the picture.
    function fitGrid(edges, triple, size) {
        var originX = triple.corner.x;
        var originY = triple.corner.y;
        var scale = 1 / Math.max(Math.abs(triple.right.x - originX) + Math.abs(triple.right.y - originY),
            Math.abs(triple.down.x - originX) + Math.abs(triple.down.y - originY));
        var found = null;

        for (var round = 0; round < 3; round++) {
            var rows = [];
            var used = 0;
            var i, j, k;

            for (i = 0; i < 8; i++) {
                rows.push([0, 0, 0, 0, 0, 0, 0, 0, 0]);
            }

            for (var n = 0; n < edges.length; n++) {
                var edge = edges[n];
                var x = (edge.x - originX) * scale;
                var y = (edge.y - originY) * scale;
                var line = edge.line / size;
                var weight = edge.weight;

                if (found) {
                    var depth = (found[6] * x) + (found[7] * y) + 1;
                    var at = edge.down ? 3 : 0;
                    var off = (((found[at] * x) + (found[at + 1] * y) + found[at + 2]) / depth) - line;

                    if ((depth <= 0) || (Math.abs(off * size) > ((round === 1) ? 1 : 0.5))) {
                        continue;
                    }

                    weight /= depth * depth;
                }

                used++;

                var shift = edge.down ? 3 : 0;
                var where = [shift, shift + 1, shift + 2, 6, 7, 8];
                var values = [x, y, 1, -line * x, -line * y, line];

                for (j = 0; j < 5; j++) {
                    for (k = 0; k < 6; k++) {
                        rows[where[j]][where[k]] += weight * values[j] * values[k];
                    }
                }
            }

            found = (used >= 24) ? solve(rows) : null;

            if (!found) {
                return null;
            }
        }

        // The inverse of the three by three matrix, moved back to pixels.
        var a = found[0], b = found[1], c = found[2];
        var d = found[3], e = found[4], f = found[5];
        var g = found[6], h = found[7];
        var m = [
            e - (f * h), (c * h) - b, (b * f) - (c * e),
            (f * g) - d, a - (c * g), (c * d) - (a * f),
            (d * h) - (e * g), (b * g) - (a * h), (a * e) - (b * d)
        ];

        for (i = 0; i < 3; i++) {
            m[i] = (m[i] / scale) + (originX * m[6 + i]);
            m[3 + i] = (m[3 + i] / scale) + (originY * m[6 + i]);
        }

        // Module places are whole modules, not shares of a side.
        for (i = 0; i < 9; i += 3) {
            m[i] /= size;
            m[i + 1] /= size;
        }

        // The whole code lies in front of the eye.
        var near = [m[8], (m[6] * size) + m[8], (m[7] * size) + m[8], ((m[6] + m[7]) * size) + m[8]];
        var sign = (near[0] < 0) ? -1 : 1;

        for (i = 0; i < 4; i++) {
            if ((near[i] * sign) <= 0) {
                return null;
            }
        }

        return m;
    }

    function gridPlace(grid, u, v) {
        var depth = (grid[6] * u) + (grid[7] * v) + grid[8];

        return {
            x: ((grid[0] * u) + (grid[1] * v) + grid[2]) / depth,
            y: ((grid[3] * u) + (grid[4] * v) + grid[5]) / depth
        };
    }

    // The edges of one corner mark whose first module is (left, top): five
    // lines to each side, each crossing three lines of the grid.
    function markLines(picture, mark, sign, axisX, axisY, left, top, edges) {
        for (var side = 0; side < 4; side++) {
            var down = (side > 1);
            var way = (side & 1) ? 1 : -1;

            for (var part = -2; part <= 2; part++) {
                var u = down ? (part * 1.2) : (way * 3.5);
                var v = down ? (way * 3.5) : (part * 1.2);
                var dx = (axisX.x * u) + (axisY.x * v);
                var dy = (axisX.y * u) + (axisY.y * v);
                var found = markEdges(picture, mark, mark.x + dx, mark.y + dy, sign, mark.middle);

                if (!found || (found[0] < 0.2) || (found[0] > 0.65) || (found[1] < 0.5) || (found[1] > 0.95) || (found[2] < 0.75)) {
                    continue;
                }

                for (var i = 0; i < 3; i++) {
                    edges.push({
                        x: mark.x + (dx * found[i]),
                        y: mark.y + (dy * found[i]),
                        down: down,
                        line: (down ? top : left) + 3.5 + (way * (1.5 + i)),
                        weight: 1
                    });
                }
            }
        }
    }

    // Looks for an alignment mark around the place the grid gives it: its
    // place in modules, or null. Dark core, light ring, dark ring.
    function findAlignment(picture, grid, sign, place, reach, contrast) {
        var best = { score: -1e9, u: 0, v: 0 };

        function look(u, v) {
            var dark = 0;
            var light = 0;

            for (var j = -2; j <= 2; j++) {
                for (var i = -2; i <= 2; i++) {
                    var at = gridPlace(grid, u + i, v + j);
                    var level = sign * levelAt(picture, at.x, at.y);
                    var ring = Math.max(Math.abs(i), Math.abs(j));

                    if (ring === 1) {
                        light += level / 8;
                    } else {
                        // The core counts as much as a quarter of the ring.
                        dark += level * (ring ? 0.05 : 0.2);
                    }
                }
            }

            if ((light - dark) > best.score) {
                best = { score: light - dark, u: u, v: v };
            }
        }

        var du, dv;

        for (dv = -reach; dv <= reach; dv += 0.5) {
            for (du = -reach; du <= reach; du += 0.5) {
                look(place.x + du, place.y + dv);
            }
        }

        var rough = best;

        for (dv = -0.4; dv <= 0.41; dv += 0.2) {
            for (du = -0.4; du <= 0.41; du += 0.2) {
                look(rough.u + du, rough.v + dv);
            }
        }

        return (best.score > (contrast * 0.45)) ? best : null;
    }

    // The level of every module, dark ones low whatever the code's colours:
    // the mean of a few places in the module's middle.
    function moduleLevels(picture, grid, size, sign) {
        var out = new Float32Array(size * size);

        for (var y = 0; y < size; y++) {
            for (var x = 0; x < size; x++) {
                var sum = 0;

                for (var i = 0; i < 5; i++) {
                    var u = x + 0.5 + ((i === 1) ? 0.2 : ((i === 2) ? -0.2 : 0));
                    var v = y + 0.5 + ((i === 3) ? 0.2 : ((i === 4) ? -0.2 : 0));
                    var depth = (grid[6] * u) + (grid[7] * v) + grid[8];

                    sum += levelAt(picture, ((grid[0] * u) + (grid[1] * v) + grid[2]) / depth,
                        ((grid[3] * u) + (grid[4] * v) + grid[5]) / depth);
                }

                out[(y * size) + x] = (sign * sum) / 5;
            }
        }

        return out;
    }

    // Levels with each module drawn away from its four neighbours, which
    // takes back what a blur mixed into it.
    function sharpened(levels, size, strength) {
        var out = new Float32Array(levels.length);

        for (var y = 0; y < size; y++) {
            for (var x = 0; x < size; x++) {
                var at = (y * size) + x;
                var here = levels[at];
                var around = ((x > 0) ? levels[at - 1] : here) + ((x < (size - 1)) ? levels[at + 1] : here)
                    + ((y > 0) ? levels[at - size] : here) + ((y < (size - 1)) ? levels[at + size] : here);

                out[at] = here + ((here - (around / 4)) * strength);
            }
        }

        return out;
    }

    // Dark or light, each module against the middle of the levels around it.
    function modulesFrom(levels, size) {
        var out = new Uint8Array(size * size);

        for (var y = 0; y < size; y++) {
            for (var x = 0; x < size; x++) {
                var sum = 0;
                var count = 0;
                var i, j;
                var top = Math.max(0, y - 4);
                var bottom = Math.min(size - 1, y + 4);
                var left = Math.max(0, x - 4);
                var right = Math.min(size - 1, x + 4);

                for (j = top; j <= bottom; j++) {
                    for (i = left; i <= right; i++) {
                        sum += levels[(j * size) + i];
                        count++;
                    }
                }

                // The middle between the mean of the darker and the mean of
                // the lighter ones: more dark than light around it, as in a
                // corner mark, does not move it.
                var mean = sum / count;
                var low = 0;
                var lows = 0;

                for (j = top; j <= bottom; j++) {
                    for (i = left; i <= right; i++) {
                        if (levels[(j * size) + i] < mean) {
                            low += levels[(j * size) + i];
                            lows++;
                        }
                    }
                }

                var middle = (lows && (lows < count)) ? (((low / lows) + ((sum - low) / (count - lows))) / 2) : mean;

                out[(y * size) + x] = (levels[(y * size) + x] < middle) ? 1 : 0;
            }
        }

        return out;
    }

    // The share of the two timing lines that alternate as they must.
    function timingShare(picture, grid, size, sign) {
        var right = 0;
        var total = 0;

        for (var line = 0; line < 2; line++) {
            var before = 0;

            for (var i = 7; i <= (size - 8); i++) {
                var at = line ? gridPlace(grid, 6.5, i + 0.5) : gridPlace(grid, i + 0.5, 6.5);
                var level = sign * levelAt(picture, at.x, at.y);

                if (i > 7) {
                    // An even place is dark: darker than the one before it.
                    total++;
                    right += ((i % 2) ? (level > before) : (level < before)) ? 1 : 0;
                }

                before = level;
            }
        }

        return right / total;
    }

    function readTriple(picture, triple, sign) {
        var marks = [triple.corner, triple.right, triple.down];
        var contrast = (marks[0].contrast + marks[1].contrast + marks[2].contrast) / 3;
        var guess = Math.round((triple.size - 17) / 4);
        var order = (((triple.size - 17) / 4) > guess) ? [0, 1, -1] : [0, -1, 1];
        var fits = [];

        // The directions of the grid at each mark, with the module as long
        // as it is there.
        function axis(mark, from, to) {
            var dx = to.x - from.x;
            var dy = to.y - from.y;
            var far = Math.sqrt((dx * dx) + (dy * dy));
            var unit = unitTowards(picture, mark, mark.x + dx, mark.y + dy, sign) || mark.unit;

            return { x: (dx / far) * unit, y: (dy / far) * unit };
        }

        var axes = marks.map(function (mark) {
            return [axis(mark, triple.corner, triple.right), axis(mark, triple.corner, triple.down)];
        });

        order.forEach(function (step) {
            var version = guess + step;

            if ((version < 1) || (version > MAX_VERSION)) {
                return;
            }

            var size = 17 + (4 * version);
            var edges = [];

            markLines(picture, marks[0], sign, axes[0][0], axes[0][1], 0, 0, edges);
            markLines(picture, marks[1], sign, axes[1][0], axes[1][1], size - 7, 0, edges);
            markLines(picture, marks[2], sign, axes[2][0], axes[2][1], 0, size - 7, edges);

            var fit = { version: version, size: size, edges: edges, grid: fitGrid(edges, triple, size) };

            if (!fit.grid) {
                return;
            }

            fit.share = timingShare(picture, fit.grid, size, sign);

            // On a long side seen at a slant the corner marks alone may miss
            // by a module half way; two alignment marks stand there.
            if ((fit.share < 0.9) && (version >= 7)) {
                var better = aligned(picture, triple, sign, fit, layout(version).marks.filter(function (place) {
                    return (place.x < 7) || (place.y < 7);
                }), contrast);

                better.share = timingShare(picture, better.grid, size, sign);
                fit = (better.share > fit.share) ? better : fit;
            }

            if (fit.share >= 0.7) {
                fits.push(fit);
            }
        });

        // The sort of old engines may turn equal ones around: the nearer
        // version stays first by its place.
        fits.forEach(function (fit, index) {
            fit.share -= index / 1000;
        });
        fits.sort(function (a, b) {
            return b.share - a.share;
        });

        for (var i = 0; i < fits.length; i++) {
            var found = readFit(picture, triple, sign, fits[i], contrast);

            if (found) {
                return found;
            }
        }

        return null;
    }

    // The fit with its grid pulled right by the alignment marks at these
    // places: each one that is found before the next, farther one is looked
    // for.
    function aligned(picture, triple, sign, fit, places, contrast) {
        var edges = fit.edges;
        var grid = fit.grid;

        places.forEach(function (place) {
            var seen = findAlignment(picture, grid, sign, place, 2, contrast);

            if (!seen) {
                return;
            }

            var at = gridPlace(grid, seen.u, seen.v);
            var more = edges.concat([
                { x: at.x, y: at.y, down: false, line: place.x, weight: 12 },
                { x: at.x, y: at.y, down: true, line: place.y, weight: 12 }
            ]);
            var better = fitGrid(more, triple, fit.size);

            if (better) {
                grid = better;
                edges = more;
            }
        });

        return { version: fit.version, size: fit.size, edges: edges, grid: grid };
    }

    function readFit(picture, triple, sign, fit, contrast) {
        var better = aligned(picture, triple, sign, fit, layout(fit.version).marks, contrast);
        var grids = (better.grid !== fit.grid) ? [better.grid, fit.grid] : [fit.grid];

        for (var i = 0; i < grids.length; i++) {
            var levels = moduleLevels(picture, grids[i], fit.size, sign);

            for (var strength = 0; strength < 3; strength++) {
                var found = readModules(modulesFrom(strength ? sharpened(levels, fit.size, strength) : levels, fit.size),
                    fit.version);

                if (found) {
                    found.grid = grids[i];
                    found.size = fit.size;

                    return found;
                }
            }
        }

        return null;
    }

    /* ---- The whole picture ---- */

    // One look at the picture: marks found with a square of this radius
    // around each pixel as the measure of dark and light. A code whose text is
    // left out (null) is given only when no other one is read.
    function look(picture, sums, radius) {
        var ink = inkPixels(picture, sums, radius);
        var without = null;

        // Dark on light first, then light on dark.
        for (var sign = 1; sign >= -1; sign -= 2) {
            var marks = findMarks(ink, (sign > 0) ? DARK : LIGHT, picture.width, picture.height);
            var triples = (marks.length >= 3) ? findTriples(picture, marks, sign) : [];

            for (var i = 0; i < triples.length; i++) {
                var found = readTriple(picture, triples[i], sign);

                if (found) {
                    found.inverted = (sign < 0);

                    if (found.text !== null) {
                        return found;
                    }

                    without = without || found;
                }
            }
        }

        return without;
    }

    function answer(found, factor) {
        var size = found.size;
        var corners = [[0, 0], [size, 0], [size, size], [0, size]].map(function (corner) {
            var at = gridPlace(found.grid, corner[0], corner[1]);

            return { x: at.x * factor, y: at.y * factor };
        });

        // In a mirror the grid was laid with its two sides exchanged.
        if (found.mirrored) {
            corners = [corners[0], corners[3], corners[2], corners[1]];
        }

        return {
            text: found.text,
            version: found.version,
            level: found.level,
            mask: found.mask,
            mirrored: found.mirrored,
            inverted: found.inverted,
            corners: corners
        };
    }

    function read(pixels, width, height) {
        var area = width * height;

        if (!pixels || !(width >= 21) || !(height >= 21) || (Math.floor(width) !== width) || (Math.floor(height) !== height)
            || ((pixels.length !== area) && (pixels.length !== (area * 4)))) {
            return null;
        }

        var side = Math.max(width, height);
        var first = Math.ceil(side / MAX_SIDE);
        // Reduced to half, grain and a screen's own dots go; a large picture
        // is also read finer than at first.
        var factors = [first, first * 2];

        if ((first > 1) && ((area / ((first - 1) * (first - 1))) <= MAX_PIXELS)) {
            factors.push(first - 1);
        }

        var picture = null;

        for (var i = 0; i < factors.length; i++) {
            picture = (i === 1) ? greyPicture(picture.grey, picture.width, picture.height, 2)
                : greyPicture(pixels, width, height, factors[i]);
            var small = Math.min(picture.width, picture.height);

            if (small < 21) {
                continue;
            }

            var sums = sumTable(picture);
            // A wide square holds a code that fills the picture, a narrow
            // one a small code under a hard shadow.
            var radii = (i === 0) ? [small >> 3, small >> 5] : [small >> 4];

            for (var j = 0; j < radii.length; j++) {
                var found = look(picture, sums, Math.max(6, radii[j]));

                if (found) {
                    // A code that passed the correction but holds a kind of
                    // text left out: not read.
                    return (found.text === null) ? null : answer(found, factors[i]);
                }
            }
        }

        return null;
    }

    var api = { read: read, MAX_VERSION: MAX_VERSION };

    root.PgQrRead = api;

    if ((typeof module === 'object') && module && module.exports) {
        module.exports = api;
    }
}(typeof window !== 'undefined' ? window : this));
