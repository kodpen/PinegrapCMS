/**
 * Pinegrap - Enterprise Website Platform
 *
 * Image editor model: window.PgImageEditorModel.
 *
 * The pure part of the image editor (assets/js/pg_image_editor.js): 2D affine
 * matrices in SVG order [a, b, c, d, e, f], the picture's quarter turns and
 * flips, the cover scale of a straightened crop, the view's fit and zoom, the
 * tool list of a call, the document and its undo history, colour, layers, and
 * at the end each tool's own section. Nothing here touches the page, so
 * tests/image_editor_model_test.php runs it under Node.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2026 Erdal Güral. All rights reserved.
 * @license     Proprietary, see license-editors.txt
 */

(function (root) {
    'use strict';

    // ---- matrices ----

    function mul(a, b) {
        return [
            a[0] * b[0] + a[2] * b[1], a[1] * b[0] + a[3] * b[1],
            a[0] * b[2] + a[2] * b[3], a[1] * b[2] + a[3] * b[3],
            a[0] * b[4] + a[2] * b[5] + a[4], a[1] * b[4] + a[3] * b[5] + a[5]
        ];
    }

    function inv(m) {
        var det = (m[0] * m[3] - m[1] * m[2]) || 1e-9;

        return [
            m[3] / det, -m[1] / det, -m[2] / det, m[0] / det,
            (m[2] * m[5] - m[3] * m[4]) / det, (m[1] * m[4] - m[0] * m[5]) / det
        ];
    }

    function apply(m, x, y) {
        return [m[0] * x + m[2] * y + m[4], m[1] * x + m[3] * y + m[5]];
    }

    function translate(x, y) {
        return [1, 0, 0, 1, x, y];
    }

    function scale(x, y) {
        return [x, 0, 0, (y === undefined) ? x : y, 0, 0];
    }

    function rotate(deg) {
        var r = deg * Math.PI / 180, c = Math.cos(r), s = Math.sin(r);

        return [c, s, -s, c, 0, 0];
    }

    function clamp(v, a, b) {
        return Math.max(a, Math.min(b, v));
    }

    // The letters of a width and a height field, from the two translated
    // words: their first letters (W and H), or as many as tell them apart
    // (An and Al of the Spanish Ancho and Altura).
    function sizeLetters(width, height) {
        var a = Array.from(String(width || '')), b = Array.from(String(height || '')), n = 1;

        while ((n < Math.max(a.length, b.length)) && (a.slice(0, n).join('').toLocaleUpperCase() === b.slice(0, n).join('').toLocaleUpperCase())) {
            n++;
        }

        return [a, b].map(function (word) {
            return word.slice(0, 1).join('').toLocaleUpperCase() + word.slice(1, n).join('');
        });
    }

    // ---- picture geometry ----

    // The quarter turn (0, 90, 180 or 270 degrees clockwise) and the flips of
    // a w x h picture. r turns the picture into the rotated space, f flips it
    // there, fr does both; rw x rh is the rotated size. Layers live in this
    // rotated space (after turns and flips, before straightening and
    // cropping), so a text stays upright whatever the picture does.
    function flipRot(w, h, rot, flipX, flipY) {
        rot = ((Math.round(rot / 90) * 90) % 360 + 360) % 360;

        var rw = (rot % 180 === 0) ? w : h, rh = (rot % 180 === 0) ? h : w;
        var r = (rot === 90) ? [0, 1, -1, 0, h, 0]
            : (rot === 180) ? [-1, 0, 0, -1, w, h]
            : (rot === 270) ? [0, -1, 1, 0, 0, w]
            : [1, 0, 0, 1, 0, 0];
        var f = [1, 0, 0, 1, 0, 0];

        if (flipX) {
            f = mul([-1, 0, 0, 1, rw, 0], f);
        }

        if (flipY) {
            f = mul([1, 0, 0, -1, 0, rh], f);
        }

        return { rot: rot, r: r, f: f, fr: mul(f, r), rw: rw, rh: rh };
    }

    // The smallest scale of a picture turned by deg degrees around the centre
    // of the rotated space (rw x rh) that still covers the crop box, so a
    // straightened picture never shows its corners.
    function coverScale(crop, rw, rh, deg) {
        if (!deg) {
            return 1;
        }

        var a = -deg * Math.PI / 180, co = Math.cos(a), si = Math.sin(a), cx = rw / 2, cy = rh / 2, s = 1;
        var corners = [[crop.x, crop.y], [crop.x + crop.w, crop.y], [crop.x, crop.y + crop.h], [crop.x + crop.w, crop.y + crop.h]];

        corners.forEach(function (p) {
            var dx = p[0] - cx, dy = p[1] - cy;
            var qx = dx * co - dy * si, qy = dx * si + dy * co;

            s = Math.max(s, 2 * Math.abs(qx) / rw, 2 * Math.abs(qy) / rh);
        });

        return s;
    }

    // ---- view ----

    // The zoom that fits a w x h box into aw x ah, pad pixels from each edge.
    function fitZoom(w, h, aw, ah, pad) {
        pad = pad || 0;

        return Math.max(0.01, Math.min((aw - 2 * pad) / Math.max(1, w), (ah - 2 * pad) / Math.max(1, h)));
    }

    // A w x h document at zoom k in the middle of a sw x sh stage. A view is
    // { k, x, y }: the zoom and where the document's top-left corner sits.
    function centred(w, h, sw, sh, k) {
        return { k: k, x: (sw - w * k) / 2, y: (sh - h * k) / 2 };
    }

    // The fitted view of a w x h document on a sw x sh stage whose right
    // cover pixels lie under an open panel sheet: centred in the part left
    // uncovered, never zoomed past the picture's own size. A panel that
    // leaves less than 40 % of the stage is not counted.
    function fitView(w, h, sw, sh, cover, pad) {
        var aw = sw - Math.max(0, cover || 0);

        if (aw < sw * 0.4) {
            aw = sw;
        }

        return centred(w, h, aw, sh, Math.min(1, fitZoom(w, h, aw, sh, pad)));
    }

    // Zoom by factor around the stage point (px, py): the document point under
    // the pointer stays under it.
    function zoomAt(view, factor, px, py, min, max) {
        var k = clamp(view.k * factor, min || 0.02, max || 32);
        var f = k / view.k;

        return { k: k, x: px - (px - view.x) * f, y: py - (py - view.y) * f };
    }

    // ---- tools ----

    var PROFILES = {
        photo: ['select', 'photos', 'drawing3d', 'crop', 'artboard', 'adjust', 'draw', 'text', 'redact', 'area', 'sticker', 'frame', 'vector', 'scissors', 'warp', 'puppet', 'builder', 'motion'],
        canvas: ['select', 'photos', 'drawing3d', 'crop', 'adjust', 'artboard', 'draw', 'text', 'sticker', 'vector', 'scissors', 'warp', 'puppet', 'builder', 'frame', 'motion'],
        annotate: ['arrow', 'rect', 'text', 'pen', 'redact'],
        optimise: ['export']
    };

    // Tools a caller may name: the rail's and the marking tools of the mini
    // bar (one draw kind each).
    var TOOLS = ['select', 'photos', 'drawing3d', 'crop', 'adjust', 'draw', 'text', 'redact', 'area', 'sticker', 'frame', 'vector', 'scissors', 'warp', 'puppet', 'builder', 'artboard', 'image', 'export', 'motion',
        'arrow', 'line', 'rect', 'ellipse', 'pen'];

    // The tools of one call: the caller's list (known names, first mention
    // kept) or the profile's. A caller's list and the annotate profile draw the
    // floating mini bar instead of the rail.
    function resolveTools(profile, tools) {
        var list = [];

        if (Object.prototype.toString.call(tools) === '[object Array]') {
            tools.forEach(function (t) {
                if ((TOOLS.indexOf(t) >= 0) && (list.indexOf(t) < 0)) {
                    list.push(t);
                }
            });
        }

        profile = PROFILES.hasOwnProperty(profile) ? profile : 'photo';

        var mini = (list.length > 0) || (profile === 'annotate');

        if (!list.length) {
            list = PROFILES[profile].slice();
        }

        return { profile: profile, list: list, mini: mini };
    }

    // The tool "Choose a picture" (a frame, a start box) opens: Image,
    // whose panel holds Picture from Files, wherever the editor has a side
    // panel, though no rail lists it; the mini bar has none and keeps
    // Image only when the caller named it, else Sticker.
    function pictureTool(tools) {
        return (!tools.mini || (tools.list.indexOf('image') >= 0)) ? 'image' : 'sticker';
    }

    // Rail items that hold several tools, each a mode of the item's switch
    // at the top of its panel, in the switch's order. Photos (free photos
    // and the ways a picture comes in) is the Photo item's first mode on
    // every canvas; 3D is there while the site offers it
    // (pg_image_editor_drawing3d.js).
    var RAIL_GROUPS = {
        photo: ['photos', 'drawing3d', 'crop', 'adjust', 'redact', 'area', 'frame'],
        vectors: ['vector', 'scissors', 'builder', 'warp', 'puppet']
    };

    // The group a tool belongs to, or ''.
    function railGroup(tool) {
        var keys = Object.keys(RAIL_GROUPS);

        for (var i = 0; i < keys.length; i++) {
            if (RAIL_GROUPS[keys[i]].indexOf(tool) >= 0) {
                return keys[i];
            }
        }

        return '';
    }

    // The rail's items for a call's tools, each { id, modes }: a group
    // stands where the first of its tools stands in the list and opens the
    // ones the list has; a group with one of them is that tool's own item.
    function railItems(list) {
        var items = [], seen = {};

        (list || []).forEach(function (tool) {
            var g = railGroup(tool), modes;

            if (!g) {
                items.push({ id: tool, modes: [tool] });
                return;
            }

            if (seen[g]) {
                return;
            }

            seen[g] = true;
            modes = RAIL_GROUPS[g].filter(function (m) { return list.indexOf(m) >= 0; });
            items.push({ id: (modes.length > 1) ? g : modes[0], modes: modes });
        });

        return items;
    }

    // The rail item whose modes hold tool, or null.
    function railItemOf(items, tool) {
        for (var i = 0; i < (items || []).length; i++) {
            if (items[i].modes.indexOf(tool) >= 0) {
                return items[i];
            }
        }

        return null;
    }

    // The mode a group opens the first time on an opened photo where it
    // holds it: Crop; a canvas opens Photos.
    var RAIL_FIRST = { photo: 'crop' };

    // The tool a press on item opens: its mode used last (last: item id to
    // tool), else its first (RAIL_FIRST on an opened photo, photo true,
    // where the item has that mode).
    function railOpen(item, last, photo) {
        var m = last && last[item.id], first = photo ? RAIL_FIRST[item.id] : null;

        if (m && (item.modes.indexOf(m) >= 0)) {
            return m;
        }

        return (first && (item.modes.indexOf(first) >= 0)) ? first : item.modes[0];
    }

    // ---- document ----

    var SIZE_MIN = 16, SIZE_MAX = 8000;

    function clone(v) {
        return JSON.parse(JSON.stringify(v));
    }

    // Whether two documents hold the same data, whatever the order of their
    // keys: a document brought back by Cancel or undo is not a change.
    function sameDocument(a, b) {
        if (a === b) {
            return true;
        }

        if (!a || !b || (typeof a !== 'object') || (typeof b !== 'object') || (Array.isArray(a) !== Array.isArray(b))) {
            return false;
        }

        var ka = Object.keys(a), kb = Object.keys(b);

        if (ka.length !== kb.length) {
            return false;
        }

        for (var i = 0; i < ka.length; i++) {
            if (!Object.prototype.hasOwnProperty.call(b, ka[i]) || !sameDocument(a[ka[i]], b[ka[i]])) {
                return false;
            }
        }

        return true;
    }

    // A new document: a picture (its size comes when it has loaded) or, with
    // blank, an empty artboard. Version 1 of the format; a later step that
    // changes it raises v and reads the older one.
    function newDocument(opts) {
        opts = opts || {};

        var blank = null;

        if (opts.blank) {
            blank = {
                width: Math.round(clamp(Number(opts.blank.width) || 1080, SIZE_MIN, SIZE_MAX)),
                height: Math.round(clamp(Number(opts.blank.height) || 1080, SIZE_MIN, SIZE_MAX)),
                background: (typeof opts.blank.background === 'string') ? opts.blank.background : '#ffffff'
            };
        }

        return {
            v: 1,
            source: blank ? null : { fileId: Number(opts.fileId) || 0, width: 0, height: 0 },
            artboard: blank,
            geometry: { rot: 0, flipX: false, flipY: false, straighten: 0, crop: null, cropShape: 'rect', output: null },
            adjust: {},
            filter: 'none',
            frame: null,
            layers: []
        };
    }

    // The size the document is edited at: the artboard, or the picture after
    // its quarter turn and crop.
    function docSize(doc) {
        if (doc.artboard) {
            return { w: doc.artboard.width, h: doc.artboard.height };
        }

        var g = doc.geometry, src = doc.source || { width: 0, height: 0 };

        if (g.crop) {
            return { w: g.crop.w, h: g.crop.h };
        }

        var fr = flipRot(src.width, src.height, g.rot, false, false);

        return { w: fr.rw, h: fr.rh };
    }

    // ---- undo history ----

    // Snapshots of the document. Changes pushed with the same key one after
    // another (the moves of one slider drag) make a single step.
    function History(limit) {
        this.limit = limit || 100;
        this.past = [];
        this.future = [];
        this.key = null;
    }

    // Whether a change with this key goes into the step before it.
    History.prototype.continues = function (key) {
        return !!key && (key === this.key) && (this.past.length > 0);
    };

    History.prototype.push = function (snapshot, key) {
        if (this.continues(key)) {
            this.future = [];
            return false;
        }

        this.past.push(snapshot);

        if (this.past.length > this.limit) {
            this.past.shift();
        }

        this.future = [];
        this.key = key || null;

        return true;
    };

    History.prototype.undo = function (current) {
        if (!this.past.length) {
            return null;
        }

        this.future.push(current);
        this.key = null;

        return this.past.pop();
    };

    History.prototype.redo = function (current) {
        if (!this.future.length) {
            return null;
        }

        this.past.push(current);
        this.key = null;

        return this.future.pop();
    };

    History.prototype.canUndo = function () {
        return this.past.length > 0;
    };

    History.prototype.canRedo = function () {
        return this.future.length > 0;
    };

    // ---- crop, turns and flips ----

    // Crop ratios (width / height): 0 is free, -1 the picture's own.
    var RATIOS = [['free', 0], ['original', -1], ['1:1', 1], ['4:3', 4 / 3], ['3:2', 3 / 2], ['16:9', 16 / 9], ['4:5', 4 / 5], ['9:16', 9 / 16]];

    // The ratio a caller gives (options.ratio: { value: width / height,
    // label }, the shape a page shows the picture in) as a number; 0 when
    // there is none or it is out of reason.
    function givenRatio(given) {
        var v = (given && (typeof given === 'object')) ? Number(given.value) : Number(given);

        return (isFinite(v) && (v >= 0.05) && (v <= 20)) ? v : 0;
    }

    // The crop panel's ratios: [label, width / height, given]. The caller's
    // ratio marks the list's own entry of that shape, else it is added after
    // the picture's own.
    function cropRatios(given) {
        var v = givenRatio(given), found = false;
        var list = RATIOS.map(function (r) {
            var mine = !!v && (r[1] > 0) && !found && (Math.abs(r[1] - v) / v < 0.005);

            found = found || mine;

            return [r[0], r[1], mine];
        });

        if (v && !found) {
            var label = (given && given.label) ? String(given.label) : (Math.round(v * 100) / 100) + ':1';

            list.splice(2, 0, [label, v, true]);
        }

        return list;
    }

    // Layers whose content a turn or a flip of the picture does not turn:
    // only their place follows it.
    var UPRIGHT = ['text', 'sticker', 'image', 'glyph', 'data'];

    function sourceTurns(doc) {
        var g = doc.geometry, src = doc.source || { width: 0, height: 0 };

        return flipRot(src.width, src.height, g.rot, g.flipX, g.flipY);
    }

    // The crop box in the rotated space; the whole picture without a crop.
    function cropBox(doc) {
        var c = doc.geometry.crop, fr = sourceTurns(doc);

        return c ? { x: c.x, y: c.y, w: c.w, h: c.h } : { x: 0, y: 0, w: fr.rw, h: fr.rh };
    }

    // From the picture's pixels to the rotated space: the quarter turn and
    // flips, then the straightening around the centre, scaled so that crop
    // (the document's own box by default) stays covered.
    function pictureMatrix(doc, crop) {
        var fr = sourceTurns(doc), deg = doc.geometry.straighten || 0;
        var s = coverScale(crop || cropBox(doc), fr.rw, fr.rh, deg);
        var around = mul(translate(fr.rw / 2, fr.rh / 2), mul(rotate(deg), mul(scale(s), translate(-fr.rw / 2, -fr.rh / 2))));

        return mul(around, fr.fr);
    }

    // The largest box of ratio inside rw x rh, centred where box was and
    // kept inside. ratio 0 leaves the box as it is.
    function fitRatio(box, ratio, rw, rh) {
        if (!ratio) {
            return { x: box.x, y: box.y, w: box.w, h: box.h };
        }

        var w = rw, h = rw / ratio;

        if (h > rh) {
            h = rh;
            w = rh * ratio;
        }

        return {
            x: clamp(box.x + box.w / 2 - w / 2, 0, rw - w),
            y: clamp(box.y + box.h / 2 - h / 2, 0, rh - h),
            w: w,
            h: h
        };
    }

    // The box after dragging handle (n, s, e, w or a corner) to the point
    // (px, py), inside rw x rh. With a ratio the opposite corner stays (an
    // edge handle keeps the other axis centred) and the box shrinks rather
    // than leave the picture.
    function resizeCrop(box, handle, px, py, ratio, rw, rh, min) {
        min = min || 16;
        px = clamp(px, 0, rw);
        py = clamp(py, 0, rh);

        var x0 = box.x, y0 = box.y, x1 = box.x + box.w, y1 = box.y + box.h;
        var west = handle.indexOf('w') >= 0, north = handle.indexOf('n') >= 0;

        if (west) {
            x0 = Math.min(px, x1 - min);
        }

        if (handle.indexOf('e') >= 0) {
            x1 = Math.max(px, x0 + min);
        }

        if (north) {
            y0 = Math.min(py, y1 - min);
        }

        if (handle.indexOf('s') >= 0) {
            y1 = Math.max(py, y0 + min);
        }

        if (!ratio) {
            return { x: x0, y: y0, w: x1 - x0, h: y1 - y0 };
        }

        var vertical = (handle === 'n' || handle === 's'), horizontal = (handle === 'e' || handle === 'w');
        var w = x1 - x0, h = y1 - y0;
        var ax = west ? box.x + box.w : box.x, ay = north ? box.y + box.h : box.y;
        var cx = box.x + box.w / 2, cy = box.y + box.h / 2;

        if (vertical) {
            w = h * ratio;
        } else if (horizontal) {
            h = w / ratio;
        } else if (w / h > ratio) {
            h = w / ratio;
        } else {
            w = h * ratio;
        }

        var roomW = vertical ? 2 * Math.min(cx, rw - cx) : (west ? ax : rw - ax);
        var roomH = horizontal ? 2 * Math.min(cy, rh - cy) : (north ? ay : rh - ay);
        var f = Math.min(1, roomW / w, roomH / h);

        w *= f;
        h *= f;

        return {
            x: vertical ? cx - w / 2 : (west ? ax - w : ax),
            y: horizontal ? cy - h / 2 : (north ? ay - h : ay),
            w: w,
            h: h
        };
    }

    function moveCrop(box, dx, dy, rw, rh) {
        return { x: clamp(box.x + dx, 0, rw - box.w), y: clamp(box.y + dy, 0, rh - box.h), w: box.w, h: box.h };
    }

    // A layer's geometry through fn(x, y) -> [x, y]: line ends, point lists,
    // path nodes and boxes; an upright layer keeps its size.
    function mapLayer(layer, fn) {
        var l = clone(layer), p, q;

        if (typeof l.x1 === 'number') {
            p = fn(l.x1, l.y1);
            q = fn(l.x2, l.y2);
            l.x1 = p[0];
            l.y1 = p[1];
            l.x2 = q[0];
            l.y2 = q[1];
        }

        if (Object.prototype.toString.call(l.pts) === '[object Array]') {
            l.pts = l.pts.map(function (pt) { return fn(pt[0], pt[1]); });
        }

        if (Object.prototype.toString.call(l.nodes) === '[object Array]') {
            l.nodes.forEach(function (n) {
                var a = fn(n.x, n.y), i = fn(n.ix, n.iy), o = fn(n.ox, n.oy);

                n.x = a[0];
                n.y = a[1];
                n.ix = i[0];
                n.iy = i[1];
                n.ox = o[0];
                n.oy = o[1];
            });
        }

        if ((typeof l.x === 'number') && (typeof l.w === 'number')) {
            if (UPRIGHT.indexOf(l.type) >= 0) {
                p = fn(l.x + l.w / 2, l.y + l.h / 2);
                l.x = p[0] - l.w / 2;
                l.y = p[1] - l.h / 2;
            } else {
                // Any other box keeps its size around its moved centre and
                // takes the turn into its angle; a mirror also mirrors its
                // drawing (mirror) and turns its angle the other way.
                var o = fn(0, 0), ex = fn(1, 0), ey = fn(0, 1), ax = ex[0] - o[0], ay = ex[1] - o[1];
                var mirrored = (ax * (ey[1] - o[1]) - ay * (ey[0] - o[0])) < 0;
                var turn = (mirrored ? Math.atan2(-ay, -ax) : Math.atan2(ay, ax)) * 180 / Math.PI;
                var rot = Math.round((mirrored ? turn - (l.rot || 0) : turn + (l.rot || 0)) * 1e6) / 1e6;

                rot = ((rot % 360) + 360) % 360;
                rot = (rot > 180) ? rot - 360 : rot;
                p = fn(l.x + l.w / 2, l.y + l.h / 2);
                l.x = p[0] - l.w / 2;
                l.y = p[1] - l.h / 2;

                if (rot || (l.rot !== undefined)) {
                    l.rot = rot;
                }

                if (mirrored) {
                    if (l.mirror) {
                        delete l.mirror;
                    } else {
                        l.mirror = true;
                    }
                }
            }
        }

        return l;
    }

    // A copy of doc in a new orientation (geometry patch: rot, flipX, flipY):
    // the crop box and the layers move with the picture.
    function reorient(doc, patch) {
        var d = clone(doc), before = sourceTurns(doc);

        Object.keys(patch).forEach(function (k) { d.geometry[k] = patch[k]; });

        var after = sourceTurns(d), map = mul(after.fr, inv(before.fr));
        var fn = function (x, y) { return apply(map, x, y); };

        if (d.geometry.crop) {
            var c = d.geometry.crop, p = fn(c.x, c.y), q = fn(c.x + c.w, c.y + c.h);

            d.geometry.crop = { x: Math.min(p[0], q[0]), y: Math.min(p[1], q[1]), w: Math.abs(q[0] - p[0]), h: Math.abs(q[1] - p[1]) };
        }

        if (d.geometry.output && ((before.rot % 180) !== (after.rot % 180))) {
            d.geometry.output = { w: d.geometry.output.h, h: d.geometry.output.w };
        }

        // A picture placed on its canvas turns alone around its middle: the
        // canvas and the layers stay, the redaction areas go with it.
        if (doc.canvas && doc.canvas.picture) {
            var p0 = pictureBox(doc), c1 = cropBox(d), k = d.canvas.picture.k || 1, a0 = placeMatrix(doc);

            d.canvas.picture.x = p0.x + p0.w / 2 - (c1.x + c1.w / 2) * k;
            d.canvas.picture.y = p0.y + p0.h / 2 - (c1.y + c1.h / 2) * k;

            var mv = mul(placeMatrix(d), mul(map, inv(a0)));

            d.layers = d.layers.map(function (l) { return (l.type === 'redact') ? mapLayer(l, function (x, y) { return apply(mv, x, y); }) : l; });
            keepCanvas(doc, d);

            return d;
        }

        d.layers = d.layers.map(function (l) { return mapLayer(l, fn); });

        return d;
    }

    // A quarter turn of what is on screen, clockwise for dir 1: under one
    // flip the picture's own turn goes the other way.
    function turnDocument(doc, dir) {
        var g = doc.geometry, sign = (g.flipX !== g.flipY) ? -1 : 1;

        return reorient(doc, { rot: ((g.rot + 90 * dir * sign) % 360 + 360) % 360 });
    }

    // A mirror of what is on screen: axis 'x' left to right, 'y' top to bottom.
    function flipDocument(doc, axis) {
        var g = doc.geometry;

        return reorient(doc, (axis === 'y') ? { flipY: !g.flipY } : { flipX: !g.flipX });
    }

    // The size the picture is saved at: the output size, else the crop box.
    function outputSize(doc) {
        var o = doc.geometry.output, c = cropBox(doc);

        return o ? { w: o.w, h: o.h } : { w: Math.round(c.w), h: Math.round(c.h) };
    }

    // ---- colour ----

    // The adjustments: whole numbers in [min, max], 0 changes nothing. The
    // first five are the panel's sliders, the rest sit under Details.
    var ADJUST = [
        ['brightness', -100, 100], ['contrast', -100, 100], ['saturation', -100, 100], ['exposure', -100, 100],
        ['temperature', -100, 100], ['gamma', -100, 100], ['vignette', 0, 100], ['sharpen', 0, 100]
    ];

    // The filters are fixed values of the same numbers, added to the
    // sliders' (includes/fn/image_editor.php keeps the same list).
    var FILTERS = {
        none: {},
        mono: { saturation: -100 },
        sepia: { saturation: -100, temperature: 60, contrast: -8, brightness: 4 },
        cool: { temperature: -35, saturation: 8, brightness: 2 },
        warm: { temperature: 35, saturation: 15 },
        fade: { contrast: -28, brightness: 8, saturation: -30 },
        vivid: { contrast: 15, saturation: 45 },
        noir: { saturation: -100, contrast: 50, brightness: -6 },
        chrome: { contrast: 22, saturation: 22, exposure: 6 }
    };
    var FILTER_NAMES = ['none', 'mono', 'sepia', 'cool', 'warm', 'fade', 'vivid', 'noir', 'chrome'];

    // Duotone: the filter of two colours, kept as filter: 'duotone' with
    // duo: [dark, light] ('#rrggbb'). Each pixel's luma (Rec. 709, after the
    // sliders) picks its colour on the line from dark to light:
    // out = dark + luma x (light - dark). Six fixed pairs; with Site colours
    // the first two are made from them (duoReady()).
    var DUO_READY = [
        ['#1e1b4b', '#f9a8d4'], ['#0f172a', '#fde047'], ['#14532d', '#bef264'],
        ['#7f1d1d', '#fdba74'], ['#172554', '#67e8f9'], ['#3b0764', '#fcd34d']
    ];

    // The pair duo as two lower-case '#rrggbb' colours, or null when it is
    // no such pair.
    function duoPair(duo) {
        var out = Array.isArray(duo) && (duo.length === 2) ? duo.map(function (c) { return String(c).toLowerCase(); }) : null;

        return (out && /^#[0-9a-f]{6}$/.test(out[0]) && /^#[0-9a-f]{6}$/.test(out[1])) ? out : null;
    }

    // Colour a moved toward b by k (0-1), as '#rrggbb'.
    function duoMix(a, b, k) {
        var x = parseInt(a.slice(1), 16), y = parseInt(b.slice(1), 16);

        return '#' + [16, 8, 0].map(function (shift) {
            var p = (x >> shift) & 255, q = (y >> shift) & 255;

            return ('0' + Math.round(p + (q - p) * k).toString(16)).slice(-2);
        }).join('');
    }

    // The six ready pairs: with Site colours (M.siteColors() answers or plain
    // '#rrggbb' strings) the first two are the first colour from deep to
    // pale, and the first colour deepened under the second (or the first
    // made pale); the rest are the fixed pairs in order.
    function duoReady(colors) {
        var list = (Array.isArray(colors) ? colors : []).map(function (c) {
            return String((c && (typeof c === 'object')) ? c.color : c).toLowerCase();
        }).filter(function (c) {
            return /^#[0-9a-f]{6}$/.test(c);
        }), a, b;

        if (!list.length) {
            return DUO_READY.map(function (p) { return p.slice(); });
        }

        a = list[0];
        b = list[1] || duoMix(a, '#ffffff', 0.7);

        return [[duoMix(a, '#000000', 0.6), duoMix(a, '#ffffff', 0.75)], [duoMix(a, '#000000', 0.75), b]].concat(DUO_READY.slice(0, 4).map(function (p) { return p.slice(); }));
    }

    // The numbers the colour step of a document uses: its adjustments plus
    // its filter's, each kept in range; a duotone adds its pair as duo.
    function colorValues(doc) {
        var a = doc.adjust || {}, f = FILTERS[doc.filter] || {}, out = {}, duo = (doc.filter === 'duotone') ? duoPair(doc.duo) : null;

        ADJUST.forEach(function (d) {
            out[d[0]] = clamp(Math.round((Number(a[d[0]]) || 0) + (f[d[0]] || 0)), d[1], d[2]);
        });

        if (duo) {
            out.duo = duo;
        }

        return out;
    }

    // An affine colour map as rows R, G, B of [r, g, b, offset]; a after b.
    function affine(a, b) {
        return a.map(function (row) {
            return [0, 1, 2, 3].map(function (c) {
                return row[0] * b[0][c] + row[1] * b[1][c] + row[2] * b[2][c] + ((c === 3) ? row[3] : 0);
            });
        });
    }

    function gains(r, g, b, offset) {
        return [[r, 0, 0, offset], [0, g, 0, offset], [0, 0, b, offset]];
    }

    // The colour step of values v on sRGB values from 0 to 1, in this order:
    // exposure scales, brightness lifts, contrast spreads around the middle,
    // saturation moves from or towards grey (Rec. 709 luma), temperature
    // warms or cools (after saturation, so a grey picture takes a tint: the
    // sepia filter); then gamma. Answers feColorMatrix's 20 numbers (rows
    // R, G, B, A; offsets from 0 to 1) and the gamma exponent, or null when
    // nothing changes. A duotone (v.duo) maps the result's luma onto its
    // two colours before the gamma. The server reads the same numbers
    // (pg_image_edit_color()).
    function colorMatrix(v) {
        var duo = duoPair(v.duo);

        if (!v.exposure && !v.temperature && !v.brightness && !v.contrast && !v.saturation && !v.gamma && !duo) {
            return null;
        }

        var e = Math.pow(2, v.exposure / 100), t = v.temperature / 100, b = 0.25 * v.brightness / 100;
        var c = Math.pow(2, v.contrast / 100), s = 1 + v.saturation / 100, lr = 0.2126, lg = 0.7152, lb = 0.0722;
        var m = gains(e, e, e, 0);

        m = affine(gains(1, 1, 1, b), m);
        m = affine(gains(c, c, c, 0.5 * (1 - c)), m);
        m = affine([
            [lr + (1 - lr) * s, lg - lg * s, lb - lb * s, 0],
            [lr - lr * s, lg + (1 - lg) * s, lb - lb * s, 0],
            [lr - lr * s, lg - lg * s, lb + (1 - lb) * s, 0]
        ], m);
        m = affine(gains(1 + 0.2 * t, 1 + 0.04 * t, 1 - 0.2 * t, 0), m);

        if (duo) {
            m = affine([0, 1, 2].map(function (c) {
                var dark = ((parseInt(duo[0].slice(1), 16) >> (16 - 8 * c)) & 255) / 255;
                var span = ((parseInt(duo[1].slice(1), 16) >> (16 - 8 * c)) & 255) / 255 - dark;

                return [span * lr, span * lg, span * lb, dark];
            }), m);
        }

        var round = function (x) { return Math.round(x * 1e6) / 1e6; };

        return {
            matrix: [m[0][0], m[0][1], m[0][2], 0, m[0][3], m[1][0], m[1][1], m[1][2], 0, m[1][3], m[2][0], m[2][1], m[2][2], 0, m[2][3], 0, 0, 0, 1, 0].map(round),
            gamma: round(Math.pow(2, -v.gamma / 100))
        };
    }

    // The colour step on RGBA bytes (ImageData's), in place: the matrix,
    // cut to 0-255, then gamma through a table. Draws the filter tiles and
    // the colour layer a server without Imagick saves from.
    function applyColor(data, color) {
        var m = color.matrix, lut = [], i, r, g, b;
        var at = function (v) { return lut[(v < 0) ? 0 : ((v > 255) ? 255 : Math.round(v))]; };

        for (i = 0; i < 256; i++) {
            lut[i] = Math.round(255 * Math.pow(i / 255, color.gamma));
        }

        for (i = 0; i < data.length; i += 4) {
            r = data[i];
            g = data[i + 1];
            b = data[i + 2];
            data[i] = at(m[0] * r + m[1] * g + m[2] * b + m[4] * 255);
            data[i + 1] = at(m[5] * r + m[6] * g + m[7] * b + m[9] * 255);
            data[i + 2] = at(m[10] * r + m[11] * g + m[12] * b + m[14] * 255);
        }

        return data;
    }

    // The vignette: black over the picture whose opacity grows from 40 % of
    // the way to the corners (r, 1 at a corner) to 80 % at full strength;
    // [r, opacity] stops for a CSS radial gradient and the server's mask.
    function vignetteStops(value) {
        var a = 0.8 * clamp(value || 0, 0, 100) / 100;

        return a ? [[0.4, 0], [0.7, Math.round(0.3 * a * 1e4) / 1e4], [1, Math.round(a * 1e4) / 1e4]] : null;
    }

    // Sharpening: an unsharp mask over a 3 x 3 binomial blur, as a kernel
    // (row by row, sum 1); null for 0.
    function sharpenKernel(value) {
        var a = 1.5 * clamp(value || 0, 0, 100) / 100;

        if (!a) {
            return null;
        }

        var corner = -a / 16, edge = -a / 8;

        return [corner, edge, corner, edge, 1 + 0.75 * a, edge, corner, edge, corner].map(function (x) { return Math.round(x * 1e6) / 1e6; });
    }

    // ---- layers ----

    // A layer id not yet in the document.
    function newId(doc) {
        var n = doc.layers.length;

        while (doc.layers.some(function (l) { return l.id === 'l' + n; })) {
            n++;
        }

        return 'l' + n;
    }

    // The corners of a box layer, turned by its angle (rot, degrees
    // clockwise) around its centre.
    function corners(l) {
        var m = mul(translate(l.x + l.w / 2, l.y + l.h / 2), mul(rotate(l.rot || 0), translate(-l.w / 2, -l.h / 2)));

        return [[0, 0], [l.w, 0], [l.w, l.h], [0, l.h]].map(function (p) { return apply(m, p[0], p[1]); });
    }

    // The upright box around layers.
    function bounds(list) {
        var xs = [], ys = [];

        list.forEach(function (l) {
            corners(l).forEach(function (p) {
                xs.push(p[0]);
                ys.push(p[1]);
            });
        });

        if (!xs.length) {
            return null;
        }

        var x = Math.min.apply(null, xs), y = Math.min.apply(null, ys);

        return { x: x, y: y, w: Math.max.apply(null, xs) - x, h: Math.max.apply(null, ys) - y };
    }

    // A point in a layer's own frame: 0, 0 its top left before its angle.
    function local(l, x, y) {
        return apply(mul(translate(l.w / 2, l.h / 2), mul(rotate(-(l.rot || 0)), translate(-l.x - l.w / 2, -l.y - l.h / 2))), x, y);
    }

    // The topmost visible, unlocked layer under x, y (slack in document units).
    // A press inside a layer's box hits it unless test(l, p, slack), given
    // the point in the layer's own frame, says no: a line is thinner than
    // its box.
    // A warped or pinned layer is tested on its drawn extent (see
    // drawnExtent()), so a press on a part bent out of the box still hits.
    // picked { ids, reach }: a selected layer (its id in ids) is taken as far
    // as reach instead of slack, so a finger keeps the layer it picked
    // (touchReach()) over a layer under it; a layer above still takes the
    // press where it lies.
    // moment { t, end, still }: the layers and their masks as they stand at t
    // on a timeline of end ms: the press is taken back through each one's
    // move, turn and scale then (restPoint()), and slack and reach are
    // screen lengths there too. still: the types passed over. Without a
    // moment: at rest. slack may be a function of the layer, and negative: a
    // press must then be that far inside the box.
    // test's fourth argument is the press in the document, the layer at rest.
    function hitLayer(doc, x, y, slack, test, picked, moment) {
        for (var i = doc.layers.length - 1; i >= 0; i--) {
            var l = doc.layers[i], q = [x, y], k = 1, p, e, s, st;

            // A clipping mask is not drawn: a press goes to what it shows.
            if (l.hidden || l.locked || clipIsMask(l)) {
                continue;
            }

            if (moment) {
                if (moment.still && (moment.still.indexOf(l.type) >= 0)) {
                    continue;
                }

                st = groupMotionAt(doc.layers, l, moment.t, moment.end);
                q = (st.opacity > 0) ? restPoint(l, st, x, y) : null;
                k = st.scale;

                if (!q) {
                    continue;
                }
            }

            p = local(l, q[0], q[1]);
            e = drawnExtent(l);
            s = (typeof slack === 'function') ? slack(l) : slack;
            s = ((picked && picked.ids && (picked.ids.indexOf(l.id) >= 0)) ? Math.max(s, Number(picked.reach) || 0) : s) / k;

            if ((p[0] >= e[0] - s) && (p[1] >= e[1] - s) && (p[0] <= e[2] + s) && (p[1] <= e[3] + s)
                    && (!test || test(l, p, s, q)) && clipShows(doc.layers, l, x, y, moment)) {
                return l;
            }
        }

        return null;
    }

    // [x0, y0, x1, y1] in the layer's own frame (as local() gives it, the
    // mirror applied): its box, joined for a warped or pinned layer with the
    // extent of the outline it draws, which can reach out of the box.
    function drawnExtent(l) {
        var e = [0, 0, l.w, l.h];

        if (warpOn(l) || puppetOn(l)) {
            warpContours(l).forEach(function (c) {
                c.pts.forEach(function (q) {
                    var u = l.mirror ? l.w - q[0] : q[0];

                    e[0] = Math.min(e[0], u);
                    e[1] = Math.min(e[1], q[1]);
                    e[2] = Math.max(e[2], u);
                    e[3] = Math.max(e[3], q[1]);
                });
            });
        }

        return e;
    }

    // The ids of the visible, unlocked layers whose turned box (its drawn
    // extent when warped or pinned) meets box { x, y, w, h } (a selection
    // box dragged over the stage), bottom to top.
    function layersInBox(doc, box) {
        return doc.layers.filter(function (l) {
            var b = (!l.hidden && !l.locked) ? drawnBounds(l) : null;

            return !!b && (b.x <= box.x + box.w) && (b.x + b.w >= box.x) && (b.y <= box.y + box.h) && (b.y + b.h >= box.y);
        }).map(function (l) { return l.id; });
    }

    // Tools whose own press is Select's: the key changes nothing there.
    var PRESS_OWN = ['select', 'sticker'];

    // Whether a press with tool is Select's press (startDrag()) instead of
    // the tool's own: the left button with Ctrl held (Cmd on a Mac, where
    // Ctrl and a click is the context menu's). state { mac, cropping,
    // typing, placing (a path or a polygon), editing (a path's points),
    // recording }: the tool's own work under way keeps the press.
    function pressSelects(tool, state, e) {
        var s = state || {}, ev = e || {};

        if (!(s.mac ? ev.metaKey : ev.ctrlKey) || (ev.button > 0) || (PRESS_OWN.indexOf(tool) >= 0)) {
            return false;
        }

        return !(s.cropping || s.typing || s.placing || s.editing || s.recording);
    }

    // The upright box around a layer's drawn extent in the rotated space.
    function drawnBounds(l) {
        if (!warpOn(l) && !puppetOn(l)) {
            return bounds([l]);
        }

        var e = drawnExtent(l), m = mul(translate(l.x + l.w / 2, l.y + l.h / 2), mul(rotate(l.rot || 0), translate(-l.w / 2, -l.h / 2)));
        var ps = [[e[0], e[1]], [e[2], e[1]], [e[2], e[3]], [e[0], e[3]]].map(function (p) { return apply(m, p[0], p[1]); });
        var xs = ps.map(function (p) { return p[0]; }), ys = ps.map(function (p) { return p[1]; });
        var x = Math.min.apply(null, xs), y = Math.min.apply(null, ys);

        return { x: x, y: y, w: Math.max.apply(null, xs) - x, h: Math.max.apply(null, ys) - y };
    }

    // Whether x, y lies inside a layer's box by more than margin on every
    // side, in the layer's own turned frame.
    function insideBox(l, x, y, margin) {
        var p = local(l, x, y);

        return (p[0] > margin) && (p[1] > margin) && (p[0] < l.w - margin) && (p[1] < l.h - margin);
    }

    // A box layer resized by dragging handle h (nw, n, ne, e, se, s, sw, w)
    // to x, y: the opposite edge or corner stays where it is in the layer's
    // own turned frame; keep holds the ratio; no side under min.
    function resizeBox(l, h, x, y, keep, min) {
        var p = local(l, x, y), x0 = 0, y0 = 0, x1 = l.w, y1 = l.h;

        if (h.indexOf('w') >= 0) { x0 = Math.min(p[0], l.w - min); }
        if (h.indexOf('e') >= 0) { x1 = Math.max(p[0], min); }
        if (h.indexOf('n') >= 0) { y0 = Math.min(p[1], l.h - min); }
        if (h.indexOf('s') >= 0) { y1 = Math.max(p[1], min); }

        if (keep && (h.length === 2)) {
            var k = Math.max((x1 - x0) / l.w, (y1 - y0) / l.h);

            if (h.indexOf('w') >= 0) { x0 = l.w - l.w * k; } else { x1 = l.w * k; }
            if (h.indexOf('n') >= 0) { y0 = l.h - l.h * k; } else { y1 = l.h * k; }
        }

        // The new box's centre, from the layer's frame back to the document.
        var m = mul(translate(l.x + l.w / 2, l.y + l.h / 2), mul(rotate(l.rot || 0), translate(-l.w / 2, -l.h / 2)));
        var c = apply(m, (x0 + x1) / 2, (y0 + y1) / 2), w = x1 - x0, hh = y1 - y0;

        return { x: c[0] - w / 2, y: c[1] - hh / 2, w: w, h: hh };
    }

    // The angle that turns l's top towards x, y (degrees clockwise, in
    // (-180, 180]); snap gives steps of 15.
    function angleTo(l, x, y, snap) {
        var a = Math.atan2(x - (l.x + l.w / 2), (l.y + l.h / 2) - y) * 180 / Math.PI;

        if (snap) {
            a = Math.round(a / 15) * 15;
        }

        return (a <= -180) ? a + 360 : ((a > 180) ? a - 360 : a);
    }

    // Moves that line boxes up to target: left, center, right, top, middle
    // or bottom.
    function align(boxes, how, target) {
        return boxes.map(function (b) {
            var dx = 0, dy = 0;

            if (how === 'left') { dx = target.x - b.x; }
            if (how === 'center') { dx = target.x + target.w / 2 - (b.x + b.w / 2); }
            if (how === 'right') { dx = target.x + target.w - (b.x + b.w); }
            if (how === 'top') { dy = target.y - b.y; }
            if (how === 'middle') { dy = target.y + target.h / 2 - (b.y + b.h / 2); }
            if (how === 'bottom') { dy = target.y + target.h - (b.y + b.h); }

            return [dx, dy];
        });
    }

    // Moves that space three or more boxes evenly along axis x or y, the
    // first and the last staying.
    function distribute(boxes, axis) {
        var pos = (axis === 'y') ? 'y' : 'x', size = (axis === 'y') ? 'h' : 'w';
        var order = boxes.map(function (b, i) { return i; }).sort(function (a, b) { return boxes[a][pos] - boxes[b][pos]; });
        var first = boxes[order[0]], last = boxes[order[order.length - 1]], total = 0, out = boxes.map(function () { return [0, 0]; });

        order.forEach(function (i) { total += boxes[i][size]; });

        var gap = (last[pos] + last[size] - first[pos] - total) / Math.max(1, boxes.length - 1), at = first[pos];

        order.forEach(function (i) {
            out[i][(pos === 'x') ? 0 : 1] = at - boxes[i][pos];
            at += boxes[i][size] + gap;
        });

        return out;
    }

    // Snapping a moved box: the shortest pull within tol that lines one of
    // its edges or its centre up with a line of xs or ys; the lines it meets
    // are the guides.
    function snapBox(box, xs, ys, tol) {
        var pull = function (mine, lines) {
            var best = null;

            mine.forEach(function (m) {
                lines.forEach(function (line) {
                    var d = line - m;

                    if ((Math.abs(d) <= tol) && ((best === null) || (Math.abs(d) < Math.abs(best)))) {
                        best = d;
                    }
                });
            });

            return best || 0;
        };
        var dx = pull([box.x, box.x + box.w / 2, box.x + box.w], xs), dy = pull([box.y, box.y + box.h / 2, box.y + box.h], ys);
        var near = function (v, lines) { return lines.filter(function (line) { return Math.abs(line - v) < 0.01; }); };

        return {
            dx: dx,
            dy: dy,
            gx: near(box.x + dx, xs).concat(near(box.x + dx + box.w / 2, xs), near(box.x + dx + box.w, xs)),
            gy: near(box.y + dy, ys).concat(near(box.y + dy + box.h / 2, ys), near(box.y + dy + box.h, ys))
        };
    }

    // The layers in a new order: ids moved up or down one place, or to the
    // top or the bottom.
    function reorder(layers, ids, how) {
        var list = layers.slice(), picked = function (l) { return ids.indexOf(l.id) >= 0; };

        if ((how === 'top') || (how === 'bottom')) {
            var moved = list.filter(picked), rest = list.filter(function (l) { return !picked(l); });

            return (how === 'top') ? rest.concat(moved) : moved.concat(rest);
        }

        var step = (how === 'up') ? 1 : -1, i = (step > 0) ? list.length - 2 : 1;

        for (; (i >= 0) && (i < list.length); i -= step) {
            if (picked(list[i]) && !picked(list[i + step])) {
                var swap = list[i];

                list[i] = list[i + step];
                list[i + step] = swap;
            }
        }

        return list;
    }

    // Whether the focused element uses the key itself, so the editor leaves
    // it alone. Enter and Space (key ' '): a button, a link, a text field, a
    // checkbox's Space get pressed; on the stage, a slider or the dialog
    // they stay the editor's (apply the crop, pan). The stepping keys
    // (arrows, Home, End, Page Up, Page Down) belong to a slider or a radio
    // button, which change their value with them, instead of nudging the
    // selected layers.
    // info: { tag, type, role, editable } of the focused element.
    var KEY_ROLES = /^(button|link|menuitem|menuitemradio|menuitemcheckbox|tab|option|checkbox|radio|switch|textbox|combobox)$/;
    var STEP_KEYS = /^(ArrowLeft|ArrowRight|ArrowUp|ArrowDown|Home|End|PageUp|PageDown)$/;

    function ownsKey(info, key) {
        if (info && STEP_KEYS.test(String(key))) {
            return (/^(slider|spinbutton|radio)$/.test(String(info.role || '')))
                || ((String(info.tag || '').toUpperCase() === 'INPUT') && /^(range|radio)$/.test(String(info.type || '').toLowerCase()));
        }

        if (!info || ((key !== 'Enter') && (key !== ' '))) {
            return false;
        }

        var tag = String(info.tag || '').toUpperCase(), type = String(info.type || '').toLowerCase();

        if (info.editable || /^(BUTTON|A|SUMMARY|SELECT|TEXTAREA)$/.test(tag) || KEY_ROLES.test(String(info.role || ''))) {
            return true;
        }

        if (tag !== 'INPUT') {
            return false;
        }

        if (type === 'range') {
            return false;
        }

        if (/^(checkbox|radio)$/.test(type)) {
            return key === ' ';
        }

        return true;
    }

    // Whether letters are typed into the focused element, which then keeps the
    // letter keys, Ctrl+Z and a paste: a text field or an edited text. A
    // slider, a check box, a colour or a button takes none, so there they
    // stay the editor's. A list is no text field: onKey() leaves it its keys.
    // info: { tag, type, editable }.
    var UNTYPED = /^(range|checkbox|radio|button|submit|reset|image|file|color)$/;

    function typesIn(info) {
        var tag = String((info && info.tag) || '').toUpperCase();

        return !!info && (!!info.editable || (tag === 'TEXTAREA')
            || ((tag === 'INPUT') && !UNTYPED.test(String(info.type || '').toLowerCase())));
    }

    // Where the focus goes back after the panel is drawn again: the index in
    // the new panel's focusable controls of the one that had it, or -1 when
    // it is gone (the stage takes the focus then). before and after list
    // the controls as { name, cls }: name is the tag with its label, cls its
    // tag with its classes. The same name at the same occurrence wins (the
    // layer list moved); else the control at the old place with the same
    // tag and classes (a Hide button that now reads Show).
    function focusMatch(before, index, after) {
        var was = before && before[index];

        if (!was || !after) {
            return -1;
        }

        var nth = 0, i;

        for (i = 0; i < index; i++) {
            if (before[i].name === was.name) {
                nth++;
            }
        }

        for (i = 0; i < after.length; i++) {
            if ((after[i].name === was.name) && (nth-- === 0)) {
                return i;
            }
        }

        return (after[index] && (after[index].cls === was.cls)) ? index : -1;
    }

    // The label key of the panel's title: the layers list when it is open;
    // Select names what is selected (the layers' one type, else "Selection")
    // and, with nothing selected, the list (a canvas shows the canvas first);
    // any other tool its own name. types: the selected layers' types.
    function panelTitle(tool, types, artboard, layersOpen) {
        if (layersOpen) {
            return 'layers';
        }

        if (tool !== 'select') {
            return 'tool_' + tool;
        }

        if (!types || !types.length) {
            return artboard ? 'tool_artboard' : 'layers';
        }

        return types.every(function (type) { return type === types[0]; }) ? 'layer_' + types[0] : 'selection';
    }

    // The section of the canvas's documentation page (pg_help_url()'s
    // artifact-canvas) for what the editor shows: the open list or panel
    // first, then the tool; under Select, the selected layers' one type.
    // state: { layersOpen, versionsOpen, types, artboard, motion } where
    // motion is true when a layer moves (Export then saves an animation).
    var HELP_TOOLS = {
        crop: 'photo-crop', adjust: 'photo-adjust', frame: 'photo-frame', redact: 'redact', area: 'select-area',
        text: 'text-and-shapes-text', draw: 'text-and-shapes-draw', arrow: 'text-and-shapes-draw',
        line: 'text-and-shapes-draw', rect: 'text-and-shapes-draw', ellipse: 'text-and-shapes-draw',
        pen: 'text-and-shapes-draw', sticker: 'text-and-shapes-stickers', image: 'text-and-shapes-stickers',
        vector: 'vector-pen', scissors: 'vector', builder: 'vector-combine', warp: 'vector-bend', puppet: 'vector-bend',
        artboard: 'blank-canvas-size', motion: 'animate'
    };
    var HELP_TYPES = {
        text: 'text-and-shapes-text', arrow: 'text-and-shapes-draw', line: 'text-and-shapes-draw',
        rect: 'text-and-shapes-draw', ellipse: 'text-and-shapes-draw', triangle: 'text-and-shapes-draw',
        polygon: 'text-and-shapes-draw', star: 'text-and-shapes-draw', pen: 'text-and-shapes-draw',
        sticker: 'text-and-shapes-stickers', glyph: 'text-and-shapes-stickers', image: 'text-and-shapes-stickers',
        redact: 'redact', path: 'vector'
    };

    function helpAnchor(tool, state) {
        state = state || {};

        if (state.versionsOpen) {
            return 'saving-versions';
        }

        if (state.layersOpen) {
            return 'layers';
        }

        if (tool === 'export') {
            return state.motion ? 'export' : 'saving-export';
        }

        if (HELP_TOOLS.hasOwnProperty(tool)) {
            return HELP_TOOLS[tool];
        }

        var types = state.types || [];

        if (types.length && types.every(function (type) { return type === types[0]; }) && HELP_TYPES.hasOwnProperty(types[0])) {
            return HELP_TYPES[types[0]];
        }

        if (types.length) {
            return 'layers';
        }

        return state.artboard ? 'blank-canvas' : 'opening';
    }

    // ---- the tools' own maths ----
    // Each tool keeps its pure functions in its section here, so the tests
    // reach them under Node (tests/image_editor_<tool>_test.php), and names
    // them in its section's object; the objects join the model's names
    // below. A tool changes only its own section, so tools built side by
    // side do not touch the same lines.

    // -- drawing (pg_image_editor_draw.js) --

    // Every drawn layer is a box (x, y, w, h, rot) with its drawing in the
    // box's own frame, mirrored by mirror, so selecting, moving, resizing,
    // turning and the picture's turns treat it like any box. A line runs
    // along its box's middle from the left end to the right one (the head);
    // a pen stroke keeps its points as parts of the box (trace).
    // Style: color, stroke (width in picture pixels), fill (none, solid,
    // soft), dash (solid, dashed, dotted), radius (rect, bubble), sides
    // (polygon), points and inner (star), heads (end, both) and head (fill,
    // open, dot) of an arrow, smooth (pen, 0-10).

    var DRAW_KINDS = ['arrow', 'line', 'rect', 'ellipse', 'triangle', 'polygon', 'star', 'bubble', 'pen'];
    var LINE_KINDS = ['arrow', 'line'];
    var CLOSED_KINDS = ['rect', 'ellipse', 'triangle', 'polygon', 'star', 'bubble'];

    // Stroke widths in hundredths of the picture's longer side.
    var STROKES = { thin: 0.22, medium: 0.42, thick: 0.85 };

    function rnd(v) {
        return Math.round(v * 100) / 100;
    }

    function strokeFor(preset, w, h) {
        return Math.max(1, Math.round((STROKES[preset] || STROKES.medium) * Math.max(w, h) / 10) / 10);
    }

    // The preset nearest to a width.
    function strokePreset(width, w, h) {
        var best = 'medium', gap = Infinity;

        Object.keys(STROKES).forEach(function (name) {
            var d = Math.abs(strokeFor(name, w, h) - width);

            if (d < gap) {
                gap = d;
                best = name;
            }
        });

        return best;
    }

    // The box a drag from x0, y0 to x1, y1 draws; square keeps the sides
    // equal from the corner the drag started at.
    function shapeBox(x0, y0, x1, y1, square) {
        var dx = x1 - x0, dy = y1 - y0;

        if (square) {
            var side = Math.max(Math.abs(dx), Math.abs(dy));

            dx = (dx < 0) ? -side : side;
            dy = (dy < 0) ? -side : side;
        }

        return { x: Math.min(x0, x0 + dx), y: Math.min(y0, y0 + dy), w: Math.abs(dx), h: Math.abs(dy), rot: 0 };
    }

    // An arrow head's length and width for a line of length len.
    function arrowHead(len, stroke, head) {
        if (head === 'dot') {
            return { l: stroke * 1.6, w: stroke * 3.2 };
        }

        var hl = Math.min(len * 0.6, Math.max(stroke * 3.4, 6));

        return { l: hl, w: hl * 0.62 };
    }

    // How thick a line's box is: its stroke, or its arrow head.
    function lineThickness(kind, len, stroke, head) {
        return (kind === 'arrow') ? Math.max(stroke, arrowHead(len, stroke, head).w) : stroke;
    }

    // The box of a line from a to b ([x, y]); snap turns it to steps of 45
    // degrees around a. style: { kind, stroke, head }.
    function lineBox(a, b, snap, style) {
        var dx = b[0] - a[0], dy = b[1] - a[1], len = Math.hypot(dx, dy), ang = Math.atan2(dy, dx);

        if (snap) {
            ang = Math.round(ang / (Math.PI / 4)) * (Math.PI / 4);
        }

        var deg = Math.round(ang * 180 / Math.PI * 1e6) / 1e6, h = lineThickness(style.kind, len, style.stroke || 1, style.head);
        var cx = a[0] + Math.cos(ang) * len / 2, cy = a[1] + Math.sin(ang) * len / 2;

        return { x: cx - len / 2, y: cy - h / 2, w: len, h: h, rot: (deg === -180) ? 180 : deg };
    }

    // A point of a drawn layer's own drawing (u, v from its box's corner)
    // in the picture's rotated space.
    function drawnPoint(l, u, v) {
        var m = mul(translate(l.x + l.w / 2, l.y + l.h / 2), mul(rotate(l.rot || 0), translate(-l.w / 2, -l.h / 2)));

        return apply(m, l.mirror ? l.w - u : u, v);
    }

    // A point of the rotated space in a drawn layer's drawing.
    function drawnLocal(l, x, y) {
        var p = local(l, x, y);

        return [l.mirror ? l.w - p[0] : p[0], p[1]];
    }

    // A line's start and end (the head's end).
    function lineEnds(l) {
        return [drawnPoint(l, 0, l.h / 2), drawnPoint(l, l.w, l.h / 2)];
    }

    // The corners of a regular polygon (inner 0) or a star (inner: the
    // inner points' share of the radius), the first at the top, stretched to
    // fill a w x h box.
    function regularPoints(w, h, n, inner) {
        var steps = inner ? n * 2 : n, pts = [], i;

        for (i = 0; i < steps; i++) {
            var a = -Math.PI / 2 + i * 2 * Math.PI / steps, r = (inner && (i % 2)) ? inner : 1;

            pts.push([Math.cos(a) * r, Math.sin(a) * r]);
        }

        var xs = pts.map(function (q) { return q[0]; }), ys = pts.map(function (q) { return q[1]; });
        var x0 = Math.min.apply(null, xs), y0 = Math.min.apply(null, ys);
        var sx = w / ((Math.max.apply(null, xs) - x0) || 1), sy = h / ((Math.max.apply(null, ys) - y0) || 1);

        return pts.map(function (q) { return [Math.round((q[0] - x0) * sx * 1e6) / 1e6, Math.round((q[1] - y0) * sy * 1e6) / 1e6]; });
    }

    // The largest corner radius: half the shorter side; a bubble keeps room
    // for its tail.
    function maxRadius(l) {
        return (l.type === 'bubble') ? Math.min(l.w * 0.14, l.h * 0.4) : Math.min(l.w, l.h) / 2;
    }

    function polyD(pts) {
        return pts.map(function (p, i) { return (i ? 'L' : 'M') + rnd(p[0]) + ' ' + rnd(p[1]); }).join('') + 'Z';
    }

    function arcTo(r, x, y) {
        return r ? 'A' + rnd(r) + ' ' + rnd(r) + ' 0 0 1 ' + rnd(x) + ' ' + rnd(y) : '';
    }

    function roundedD(w, h, r) {
        if (!r) {
            return 'M0 0H' + rnd(w) + 'V' + rnd(h) + 'H0Z';
        }

        return 'M' + rnd(r) + ' 0H' + rnd(w - r) + arcTo(r, w, r) + 'V' + rnd(h - r) + arcTo(r, w - r, h)
            + 'H' + rnd(r) + arcTo(r, 0, h - r) + 'V' + rnd(r) + arcTo(r, r, 0) + 'Z';
    }

    function ellipseD(w, h) {
        var rx = Math.max(w / 2, 0.1), ry = Math.max(h / 2, 0.1);

        return 'M0 ' + rnd(ry) + 'A' + rnd(rx) + ' ' + rnd(ry) + ' 0 1 0 ' + rnd(2 * rx) + ' ' + rnd(ry)
            + 'A' + rnd(rx) + ' ' + rnd(ry) + ' 0 1 0 0 ' + rnd(ry) + 'Z';
    }

    // A speech bubble: a rounded body on the upper 80 % and a tail to the
    // lower left.
    function bubbleD(w, h, r) {
        var b = h * 0.8, t2 = Math.max(r, w * 0.16), t1 = Math.max(t2 + w * 0.12, w * 0.34);

        return 'M' + rnd(r) + ' 0H' + rnd(w - r) + arcTo(r, w, r) + 'V' + rnd(b - r) + arcTo(r, w - r, b)
            + 'H' + rnd(t1) + 'L' + rnd(w * 0.1) + ' ' + rnd(h) + 'L' + rnd(t2) + ' ' + rnd(b)
            + 'H' + rnd(r) + arcTo(r, 0, b - r) + 'V' + rnd(r) + arcTo(r, r, 0) + 'Z';
    }

    // Moving averages over a point list, window 2 * amount + 1; the ends stay.
    function smoothTrace(pts, amount) {
        var n = Math.round(clamp(Number(amount) || 0, 0, 10));

        if (!n || (pts.length < 3)) {
            return pts.slice();
        }

        return pts.map(function (p, i) {
            if (!i || (i === pts.length - 1)) {
                return p;
            }

            var k = Math.min(n, i, pts.length - 1 - i), x = 0, y = 0, j;

            for (j = i - k; j <= i + k; j++) {
                x += pts[j][0];
                y += pts[j][1];
            }

            return [x / (2 * k + 1), y / (2 * k + 1)];
        });
    }

    // A pen stroke's points in its box's frame, smoothed.
    function tracePoints(l) {
        return smoothTrace((l.trace || []).map(function (p) { return [p[0] * l.w, p[1] * l.h]; }), l.smooth);
    }

    // A point list as a curve through the middles of its segments.
    function traceD(pts) {
        if (!pts.length) {
            return '';
        }

        if (pts.length < 3) {
            return 'M' + pts.map(function (p) { return rnd(p[0]) + ' ' + rnd(p[1]); }).join('L') + ((pts.length === 1) ? 'h0.01' : '');
        }

        var d = 'M' + rnd(pts[0][0]) + ' ' + rnd(pts[0][1]), i;

        for (i = 1; i < pts.length - 1; i++) {
            d += 'Q' + rnd(pts[i][0]) + ' ' + rnd(pts[i][1]) + ' ' + rnd((pts[i][0] + pts[i + 1][0]) / 2) + ' ' + rnd((pts[i][1] + pts[i + 1][1]) / 2);
        }

        return d + 'L' + rnd(pts[pts.length - 1][0]) + ' ' + rnd(pts[pts.length - 1][1]);
    }

    // A line and its heads along the box's middle.
    function lineParts(l) {
        var w = l.w, y = l.h / 2, s = l.stroke || 1, both = (l.heads === 'both'), head = l.head || 'fill';
        var hd = arrowHead(w, s, head), cut = (head === 'fill') ? hd.l * 0.7 : ((head === 'dot') ? hd.l : 0);
        var tip = function (x, dir) {
            var bx = x - dir * hd.l;

            if (head === 'dot') {
                return 'M' + rnd(bx - dir * hd.l) + ' ' + rnd(y) + 'A' + rnd(hd.l) + ' ' + rnd(hd.l) + ' 0 1 0 ' + rnd(x) + ' ' + rnd(y)
                    + 'A' + rnd(hd.l) + ' ' + rnd(hd.l) + ' 0 1 0 ' + rnd(bx - dir * hd.l) + ' ' + rnd(y) + 'Z';
            }

            return 'M' + rnd(bx) + ' ' + rnd(y - hd.w / 2) + 'L' + rnd(x) + ' ' + rnd(y) + 'L' + rnd(bx) + ' ' + rnd(y + hd.w / 2) + ((head === 'fill') ? 'Z' : '');
        };

        if (l.type !== 'arrow') {
            return { d: 'M0 ' + rnd(y) + 'H' + rnd(w), head: null };
        }

        return {
            d: 'M' + rnd(both ? cut : 0) + ' ' + rnd(y) + 'H' + rnd(w - cut),
            head: { d: tip(w, 1) + (both ? tip(0, -1) : ''), fill: head !== 'open', stroke: (head === 'open') ? s : ((head === 'fill') ? s * 0.6 : 0) }
        };
    }

    // The one path a drawn layer has in its box's frame (0, 0 its corner),
    // for the stage's SVG and the save's canvas alike: d, the head's (an
    // arrow) and whether a fill applies.
    function shapePath(l) {
        var w = l.w, h = l.h, r = clamp(Number(l.radius) || 0, 0, maxRadius(l)), d = '';

        if (warpOn(l) || puppetOn(l)) {
            return warpShape(l);
        }

        if (l.type === 'path') {
            return pathShape(l);
        }

        if (LINE_KINDS.indexOf(l.type) >= 0) {
            var parts = lineParts(l);

            return { d: parts.d, head: parts.head, closed: false };
        }

        if (l.type === 'rect') { d = roundedD(w, h, r); }
        if (l.type === 'ellipse') { d = ellipseD(w, h); }
        if (l.type === 'triangle') { d = polyD([[w / 2, 0], [w, h], [0, h]]); }
        if (l.type === 'polygon') { d = polyD(regularPoints(w, h, clamp(Math.round(l.sides || 6), 3, 12), 0)); }
        if (l.type === 'star') { d = polyD(regularPoints(w, h, clamp(Math.round(l.points || 5), 4, 12), clamp(Number(l.inner) || 0.48, 0.2, 0.8))); }
        if (l.type === 'bubble') { d = bubbleD(w, h, r); }
        if (l.type === 'pen') { d = traceD(tracePoints(l)); }

        return { d: d, head: null, closed: CLOSED_KINDS.indexOf(l.type) >= 0 };
    }

    // The outline as point lists in the box's frame, for hits: curves are
    // walked in short steps.
    function outline(l) {
        var w = l.w, h = l.h, out = [], i, n = 48;

        if (warpOn(l) || puppetOn(l)) {
            return warpOutline(l);
        }

        if (LINE_KINDS.indexOf(l.type) >= 0) {
            return [[[0, h / 2], [w, h / 2]]];
        }

        if (l.type === 'path') {
            return [curvePoints(pathKnots(l), !!l.closed, 16)].concat(subKnots(l).map(function (sub) { return curvePoints(sub.knots, sub.closed, 16); }));
        }

        if (l.type === 'pen') {
            return [tracePoints(l)];
        }

        if (l.type === 'ellipse') {
            for (i = 0; i <= n; i++) {
                out.push([w / 2 + Math.cos(i * 2 * Math.PI / n) * w / 2, h / 2 + Math.sin(i * 2 * Math.PI / n) * h / 2]);
            }

            return [out];
        }

        if (l.type === 'triangle') { out = [[w / 2, 0], [w, h], [0, h]]; }
        if (l.type === 'polygon') { out = regularPoints(w, h, clamp(Math.round(l.sides || 6), 3, 12), 0); }
        if (l.type === 'star') { out = regularPoints(w, h, clamp(Math.round(l.points || 5), 4, 12), clamp(Number(l.inner) || 0.48, 0.2, 0.8)); }
        if (l.type === 'bubble') { out = [[0, 0], [w, 0], [w, h * 0.8], [w * 0.34, h * 0.8], [w * 0.1, h], [w * 0.16, h * 0.8], [0, h * 0.8]]; }
        if (!out.length) { out = [[0, 0], [w, 0], [w, h], [0, h]]; }

        return [out.concat([out[0]])];
    }

    function segmentDistance(p, a, b) {
        var dx = b[0] - a[0], dy = b[1] - a[1], len = dx * dx + dy * dy;
        var t = len ? clamp(((p[0] - a[0]) * dx + (p[1] - a[1]) * dy) / len, 0, 1) : 0;

        return Math.hypot(p[0] - (a[0] + t * dx), p[1] - (a[1] + t * dy));
    }

    function inside(p, pts) {
        var hit = false, i, j;

        for (i = 0, j = pts.length - 1; i < pts.length; j = i++) {
            if (((pts[i][1] > p[1]) !== (pts[j][1] > p[1]))
                    && (p[0] < (pts[j][0] - pts[i][0]) * (p[1] - pts[i][1]) / ((pts[j][1] - pts[i][1]) || 1e-9) + pts[i][0])) {
                hit = !hit;
            }
        }

        return hit;
    }

    // Whether p (in the layer's frame, as hitLayer() gives it) touches the
    // drawing: its outline within half its stroke and slack, or inside it
    // when it is filled.
    function hitShape(l, p, slack) {
        return hitLines(l, outline(l), p, slack);
    }

    // hitShape() on the outline already drawn (lines), so a caller testing
    // many points draws it once.
    function hitLines(l, lines, p, slack) {
        var q = [l.mirror ? l.w - p[0] : p[0], p[1]], reach = (l.stroke || 1) / 2 + slack, i, j;

        // A path with more contours (outlined letters) is inside any of them.
        if ((l.fill === 'solid' || l.fill === 'soft' || l.fill === 'gradient' || l.fill === 'glass') && isClosed(l) && (l.subs ? lines : [lines[0]]).some(function (line) { return inside(q, line); })) {
            return true;
        }

        if ((l.type === 'arrow') && (q[0] >= l.w - arrowHead(l.w, l.stroke || 1, l.head).l - slack)) {
            return true;
        }

        for (i = 0; i < lines.length; i++) {
            if (lines[i].length === 1) {
                if (Math.hypot(q[0] - lines[i][0][0], q[1] - lines[i][0][1]) <= reach) {
                    return true;
                }
            }

            for (j = 1; j < lines[i].length; j++) {
                if (segmentDistance(q, lines[i][j - 1], lines[i][j]) <= reach) {
                    return true;
                }
            }
        }

        return false;
    }

    // A pen stroke's box and trace from points in the rotated space: the
    // box around them, at least a pixel each way.
    function penLayer(pts) {
        var xs = pts.map(function (p) { return p[0]; }), ys = pts.map(function (p) { return p[1]; });
        var x0 = Math.min.apply(null, xs), y0 = Math.min.apply(null, ys), x1 = Math.max.apply(null, xs), y1 = Math.max.apply(null, ys);
        var w = Math.max(1, x1 - x0), h = Math.max(1, y1 - y0);

        x0 = (x0 + x1) / 2 - w / 2;
        y0 = (y0 + y1) / 2 - h / 2;

        return {
            x: x0,
            y: y0,
            w: w,
            h: h,
            rot: 0,
            trace: pts.map(function (p) { return [Math.round((p[0] - x0) / w * 1e4) / 1e4, Math.round((p[1] - y0) / h * 1e4) / 1e4]; })
        };
    }

    // A pen stroke after the eraser passed x, y with radius r (coming from
    // from, a point of the document, so the points it swept over between
    // two moves go too): null when it was not touched, else the pieces left
    // (none when all went), each a new box and trace that keeps the stroke's
    // angle and mirror.
    function eraseTrace(l, x, y, r, from) {
        var c = drawnLocal(l, x, y), c0 = from ? drawnLocal(l, from[0], from[1]) : c, reach = r + (l.stroke || 1) / 2, runs = [], run = [], touched = false;

        (l.trace || []).forEach(function (t) {
            var p = [t[0] * l.w, t[1] * l.h];

            if (segmentDistance(p, c0, c) <= reach) {
                touched = true;

                if (run.length) {
                    runs.push(run);
                }

                run = [];
            } else {
                run.push(p);
            }
        });

        if (run.length) {
            runs.push(run);
        }

        if (!touched) {
            return null;
        }

        return runs.map(function (pts) {
            var piece = penLayer(pts), centre = drawnPoint(l, piece.x + piece.w / 2, piece.y + piece.h / 2);

            return {
                x: centre[0] - piece.w / 2,
                y: centre[1] - piece.h / 2,
                w: piece.w,
                h: piece.h,
                rot: l.rot || 0,
                mirror: !!l.mirror,
                trace: piece.trace
            };
        });
    }

    // -- the eraser on shapes and paths --

    // A drawn shape or a path loses what the eraser passes over as a pen
    // stroke does, but through a mask: the layer keeps its type, style and
    // size. l.erase holds a stroke per drag over the layer, { w, h, r, pts }:
    // the eraser's path in the layer's frame before the mirror, in pixels of
    // the w x h box the layer had then (a later resize stretches the mask
    // with the drawing), r its radius in those pixels.
    var ERASE_POINTS = 4000;

    // Whether the eraser masks l: a drawn shape (a pen stroke it cuts,
    // eraseTrace()) or a path.
    function erasable(l) {
        return !!l && ((l.type === 'path') || ((DRAW_KINDS.indexOf(l.type) >= 0) && (l.type !== 'pen')));
    }

    function eraseValid(s) {
        var num = function (n) { return (typeof n === 'number') && isFinite(n); };

        return !!s && num(s.w) && num(s.h) && num(s.r) && (s.w > 0) && (s.h > 0) && (s.r > 0) && Array.isArray(s.pts) && (s.pts.length > 0)
            && s.pts.every(function (p) { return Array.isArray(p) && (p.length === 2) && num(p[0]) && num(p[1]); });
    }

    // The mask's strokes a drawing may use: none on a layer the eraser does
    // not mask, a broken one left out.
    function eraseStrokes(l) {
        return (erasable(l) && Array.isArray(l.erase)) ? l.erase.filter(eraseValid) : [];
    }

    function eraseOn(l) {
        return eraseStrokes(l).length > 0;
    }

    // Whether an eraser of radius r moving from a to b (points of the
    // document) touches l's drawing as hitShape() tests it, in steps of half
    // the radius. A layer without a warp is passed over when the move stays
    // away from its box.
    function eraseTouches(l, a, b, r) {
        var reach = r + (l.stroke || 1), pa = local(l, a[0], a[1]), pb = local(l, b[0], b[1]), lines, n, i;

        if (!l.warp && !l.puppet && ((Math.max(pa[0], pb[0]) < -reach) || (Math.min(pa[0], pb[0]) > l.w + reach)
                || (Math.max(pa[1], pb[1]) < -reach) || (Math.min(pa[1], pb[1]) > l.h + reach))) {
            return false;
        }

        lines = outline(l);
        n = Math.min(200, Math.max(1, Math.ceil(Math.hypot(b[0] - a[0], b[1] - a[1]) / Math.max(1, r / 2))));

        for (i = 0; i <= n; i++) {
            if (hitLines(l, lines, [pa[0] + (pb[0] - pa[0]) * i / n, pa[1] + (pb[1] - pa[1]) * i / n], r)) {
                return true;
            }
        }

        return false;
    }

    // The point x, y of the document in l's frame before the mirror.
    function eraseLocal(l, x, y) {
        var p = drawnLocal(l, x, y);

        return [Math.round(p[0] * 10) / 10, Math.round(p[1] * 10) / 10];
    }

    // l's mask after an eraser of radius r moved from a to b: b goes onto
    // the stroke at index i (the drag's own) unless it lies within a quarter
    // of the radius of its last point; without one, a new stroke from a to
    // b. Answers { erase, i }, i the stroke the drag goes on with.
    function eraseAdd(l, a, b, r, i) {
        var list = Array.isArray(l.erase) ? l.erase.slice() : [], s = ((i !== null) && (i !== undefined) && eraseValid(list[i])) ? list[i] : null;
        var p = eraseLocal(l, b[0], b[1]), last;

        if (s) {
            last = s.pts[s.pts.length - 1];

            if (Math.hypot(p[0] - last[0], p[1] - last[1]) < s.r / 4) {
                return { erase: list, i: i };
            }

            if (s.pts.length < ERASE_POINTS) {
                list[i] = { w: s.w, h: s.h, r: s.r, pts: s.pts.concat([p]) };

                return { erase: list, i: i };
            }

            list.push({ w: l.w, h: l.h, r: s.r, pts: [last, p] });

            return { erase: list, i: list.length - 1 };
        }

        list.push({ w: l.w, h: l.h, r: Math.round(r * 10) / 10, pts: [eraseLocal(l, a[0], a[1]), p] });

        return { erase: list, i: list.length - 1 };
    }

    // l's mask in a new box of the same angle and mirror (x0, y0, w, h in
    // the old box's frame before the mirror, as refitPath() and warpExpand()
    // fit one): the strokes stay where they were on the document.
    function eraseShift(l, x0, y0, w, h) {
        return eraseStrokes(l).map(function (s) {
            var sx = l.w / s.w, sy = l.h / s.h;

            return {
                w: w,
                h: h,
                r: Math.round(s.r * Math.sqrt(sx * sy) * 10) / 10,
                pts: s.pts.map(function (p) { return [Math.round((p[0] * sx - x0) * 10) / 10, Math.round((p[1] * sy - y0) * 10) / 10]; })
            };
        });
    }

    // Whether a fill applies: a closed kind, or a closed vector path.
    function isClosed(l) {
        return (CLOSED_KINDS.indexOf(l.type) >= 0) || ((l.type === 'path') && !!l.closed);
    }

    // The stroke's dash pattern, or null for a solid line.
    function dashFor(l) {
        var s = l.stroke || 1;

        if (l.dash === 'dashed') {
            return [rnd(s * 2.4), rnd(s * 1.9)];
        }

        return (l.dash === 'dotted') ? [0.01, rnd(s * 2)] : null;
    }

    // The fill of a closed shape: its colour, a tint of it, or none.
    function fillFor(l) {
        var hex = /^#([0-9a-f]{6})$/i.exec(l.color || ''), n = hex ? parseInt(hex[1], 16) : 0;

        if (!isClosed(l) || ((l.fill !== 'solid') && (l.fill !== 'soft'))) {
            return 'none';
        }

        return (l.fill === 'solid') ? (l.color || '#000000') : 'rgba(' + ((n >> 16) & 255) + ', ' + ((n >> 8) & 255) + ', ' + (n & 255) + ', 0.28)';
    }

    var DRAW = {
        DRAW_KINDS: DRAW_KINDS, LINE_KINDS: LINE_KINDS, CLOSED_KINDS: CLOSED_KINDS, STROKES: STROKES, strokeFor: strokeFor,
        strokePreset: strokePreset, shapeBox: shapeBox, arrowHead: arrowHead, lineThickness: lineThickness, lineBox: lineBox,
        drawnPoint: drawnPoint, drawnLocal: drawnLocal, lineEnds: lineEnds, regularPoints: regularPoints, maxRadius: maxRadius,
        smoothTrace: smoothTrace, shapePath: shapePath, outline: outline, hitShape: hitShape, penLayer: penLayer,
        eraseTrace: eraseTrace, dashFor: dashFor, fillFor: fillFor, ERASE_POINTS: ERASE_POINTS, erasable: erasable, eraseStrokes: eraseStrokes,
        eraseOn: eraseOn, eraseTouches: eraseTouches, eraseAdd: eraseAdd, eraseShift: eraseShift
    };

    // -- text (pg_image_editor_text.js) --

    // A text layer: its box (x, y, w, h, rot), text, font (a key of
    // TEXT_FONTS or 'g:' and a site font's family), size (px of the rotated
    // space), weight, italic, align, lineHeight (times the size), spacing,
    // pad, radius, outline and shadow sizes (em: times the size, so a resize
    // scales them with the letters), colour, bg (a colour or ''), outline
    // ({ color, width } or null), shadow ({ color, blur, dx, dy } or null).
    var TEXT_FONTS = {
        sans: 'system-ui, -apple-system, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif',
        serif: 'Georgia, "Times New Roman", Times, serif',
        hand: '"Segoe Print", "Bradley Hand", "Comic Sans MS", "Chalkboard SE", cursive',
        display: 'Impact, Haettenschweiler, "Arial Narrow Bold", "Franklin Gothic Bold", sans-serif',
        mono: 'ui-monospace, Menlo, Consolas, "Liberation Mono", monospace'
    };

    // The system families above that have one weight, and which. Asked for a
    // bold, a browser thickens such a face by itself till its letters touch.
    var TEXT_ONE_WEIGHT = { 'Impact': 400, 'Haettenschweiler': 400, 'Arial Narrow Bold': 400, 'Franklin Gothic Bold': 400 };

    // The server's twin: pg_image_text_weights() (image_text_weights.php).
    var TEXT_WEIGHTS = [300, 400, 500, 600, 700, 800, 900];

    // size 0: the editor picks one from the picture's size.
    function textDefaults() {
        return {
            text: '', font: 'sans', size: 0, weight: 700, italic: false, align: 'left', lineHeight: 1.25, spacing: 0,
            color: '#ffffff', bg: '', pad: 0.3, radius: 0.16, outline: null, shadow: null
        };
    }

    // A site font's family as typed in a style: letters, digits, spaces and
    // a few marks, so it can sit quoted in a font string.
    function textFamilyName(name) {
        var s = String(name || '').replace(/[^A-Za-z0-9 _\-.]/g, '').replace(/\s+/g, ' ').trim();

        return s.slice(0, 60);
    }

    // The CSS family list of a layer's font.
    function textFamily(font) {
        var f = String(font || '');

        if (f.slice(0, 2) === 'g:' && textFamilyName(f.slice(2))) {
            return '"' + textFamilyName(f.slice(2)) + '", ' + TEXT_FONTS.sans;
        }

        return TEXT_FONTS[f] || TEXT_FONTS.sans;
    }

    // The weights a system stack is drawn in: { min, max } when the first
    // of its families this computer has (has(name)) has one weight, null
    // when that family has a bold of its own or none is there.
    function textStackRange(font, has) {
        var names = String(TEXT_FONTS[font] || '').split(',').map(function (n) { return n.replace(/"/g, '').trim(); }), i, w;

        if (!names.some(function (n) { return TEXT_ONE_WEIGHT.hasOwnProperty(n); })) {
            return null;
        }

        for (i = 0; i < names.length; i += 1) {
            if (has(names[i])) {
                w = TEXT_ONE_WEIGHT.hasOwnProperty(names[i]) ? TEXT_ONE_WEIGHT[names[i]] : 0;

                return w ? { min: w, max: w } : null;
            }
        }

        return null;
    }

    // The weights a web font has: { min, max } over its faces (document.fonts:
    // { family, weight, style, status }) in the slant asked, over all when it
    // lacks that slant; null while none is linked. A face that failed to
    // load is not one: the next family draws in its place.
    function textFaceRange(faces, family, italic) {
        var own = [], slant, out = null;

        faces.forEach(function (f) {
            if ((f.status !== 'error') && (String(f.family).replace(/["']/g, '').toLowerCase() === String(family).toLowerCase())) {
                own.push(f);
            }
        });
        slant = own.filter(function (f) { return /^(italic|oblique)/.test(String(f.style || '')) === !!italic; });
        (slant.length ? slant : own).forEach(function (f) {
            // One weight, a variable face's two, or their names.
            String(f.weight || 'normal').split(/\s+/).forEach(function (s) {
                var w = (s === 'normal') ? 400 : ((s === 'bold') ? 700 : Number(s));

                if (w > 0) {
                    out = out ? { min: Math.min(out.min, w), max: Math.max(out.max, w) } : { min: w, max: w };
                }
            });
        });

        return out;
    }

    // What the page knows of a font's weights: function (font, italic) =>
    // { min, max } or null when it cannot tell (pg_image_editor_text.js).
    var textRanger = null;

    function textRangeFrom(fn) {
        textRanger = fn;
    }

    function textRange(l) {
        return textRanger ? textRanger(String(l.font || ''), !!l.italic) : null;
    }

    // The weight a text is drawn and measured in: its own, but the font's
    // heaviest where a browser would make a bold up (600 or more asked of a
    // font whose faces all are lighter). The layer keeps the weight chosen.
    function textWeightDrawn(l) {
        var w = Number(l.weight) || 400, range = (w >= 600) ? textRange(l) : null;

        return (range && (range.max < 600)) ? range.max : w;
    }

    // The canvas font string of a layer (also what document.fonts loads).
    function textFont(l) {
        var w = textWeightDrawn(l);

        return (l.italic ? 'italic ' : '') + w + ' ' + textRound(Math.max(0.5, Number(l.size) || 1)) + 'px ' + textFamily(l.font);
    }

    // The letters of a text a face was not asked for yet, each once, in
    // the text's order: document.fonts.load() loads only the parts of a
    // font (Latin, digits, Cyrillic) the letters it is given need.
    function textFontLetters(asked, text) {
        var seen = {}, out = '';

        Array.from(String(asked || '')).forEach(function (c) {
            seen[c] = true;
        });
        Array.from(String(text || '')).forEach(function (c) {
            if (!seen[c]) {
                seen[c] = true;
                out += c;
            }
        });

        return out;
    }

    function textRound(n) {
        return Math.round(n * 100) / 100;
    }

    // The one line layout the stage and the saved overlay both draw:
    // measure(font, string) is the width of a string, metrics(font, size)
    // the font's { ascent, descent } in px (else 0.8 and 0.2 of the size).
    // Lines break only at a new line. Letter spacing goes after each
    // letter but the last; with it every letter gets its own x
    // (textPlaces()), its pair's kerning kept.
    // Answers the box size (w, h), the padding and, per line, its text, x
    // from the box's left, baseline y and width, and chars [[c, x]] when
    // spaced: one a code point, the first of a letter made of several
    // (an emoji of parts, a letter and its accent) holding the letter whole
    // and the others ''. A curved text (textArc()) gets chars [[c, x, w]] on
    // every line, its letters bent by textCurve() as curve, and the curve's
    // box.
    function textLayout(l, measure, metrics) {
        var size = Math.max(0.5, Number(l.size) || 1), font = textFont(l);
        var lh = size * (Number(l.lineHeight) || 1.25), spacing = (Number(l.spacing) || 0) * size;
        var pad = l.bg ? Math.max(0, Number(l.pad) || 0) * size : 0;
        var m = metrics ? metrics(font, size) : null;
        var asc = (m && m.ascent > 0) ? m.ascent : size * 0.8, desc = (m && m.descent >= 0) ? m.descent : size * 0.2;
        var lines = String(l.text || '').split('\n'), widest = 0, arc = textArc(l.arc), start = 0;
        // A highlighted straight text, or one that appears by word or by
        // letter, measures every character's edges; a typing one the lines
        // with letters written from right to left.
        var marked = !arc && ((Array.isArray(l.marks) && (l.marks.length > 0)) || !!motionSplit(l));

        var out = lines.map(function (text, i) {
            var chars = null, width, stops = null, from = start;

            if ((spacing || arc) && text.length) {
                var places = textTurned(textPlaces(text, font, measure, spacing), text);

                chars = places.map(function (p) {
                    return arc ? [p.c, textRound(p.x), textRound(p.w)] : [p.c, textRound(p.x)];
                });
                width = measure(font, text) + places.filter(function (p) { return p.c; }).length * spacing - spacing;
            } else {
                width = text.length ? measure(font, text) : 0;
            }

            width = Math.max(0, width);
            widest = Math.max(widest, width);
            start += Array.from(text).length + 1;

            if (marked || (!arc && (typeof l.typed === 'number') && textRtlRuns(Array.from(text)).length)) {
                stops = textStops(text, font, measure, spacing, width);
            }

            var line = { text: text, width: width, chars: chars, base: textRound(pad + i * lh + (lh - asc - desc) / 2 + asc) };

            if (stops) {
                line.stops = stops;
                line.start = from;

                if (spacing) {
                    line.gap = spacing;
                }
            }

            return line;
        });

        // An empty text keeps room for the caret.
        var inner = Math.max(widest, size * 0.6);

        out.forEach(function (line) {
            var free = inner - line.width;

            line.x = textRound(pad + ((l.align === 'center') ? free / 2 : ((l.align === 'right') ? free : 0)));
            line.width = textRound(line.width);
        });

        var lay = { w: textRound(inner + 2 * pad), h: textRound(lines.length * lh + 2 * pad), pad: textRound(pad), lineHeight: textRound(lh), size: size, font: font, lines: out };

        if (arc) {
            lay = textCurve(lay, arc);

            // A typing curve keeps the finished curve's box and places.
            if (typeof l.typed === 'number') {
                lay.curve.letters = lay.curve.letters.filter(function (c) { return c.n < Math.max(0, Math.floor(l.typed) || 0); });
            }

            // One unit of a text that appears by word or by letter.
            if (textCutRange(l.cut)) {
                lay.curve.letters = lay.curve.letters.filter(function (c) { return (c.n >= l.cut[0]) && (c.n < l.cut[1]); });
            }

            return lay;
        }

        if (textCutRange(l.cut)) {
            return textCut(lay, l.cut[0], l.cut[1]);
        }

        return (typeof l.typed === 'number') ? textTyped(lay, l.typed, measure, spacing) : lay;
    }

    // Whether cut is a [from, to) range of a text's characters.
    function textCutRange(cut) {
        return Array.isArray(cut) && (cut.length === 2) && isFinite(cut[0]) && isFinite(cut[1]);
    }

    // Where character j of a layout's line begins, from the line's start:
    // its stops when measured, its spaced x, else a share of the width.
    function textStopAt(line, j) {
        var n = Array.from(line.text).length;

        if (line.stops) {
            return line.stops[Math.min(j, line.stops.length - 1)];
        }

        if (line.chars) {
            return (j < line.chars.length) ? line.chars[j][1] : line.width;
        }

        return n ? line.width * j / n : 0;
    }

    // A straight layout with only the characters from to to (a new line
    // counts as one, as the motion counts them) drawn, each where the
    // whole text has it: one unit of a text that appears by word or by
    // letter (motionUnits()). The box (w, h) stays the whole one; back is
    // the background's box round the cut. A line with letters written from
    // right to left keeps its own x and stops (textPart()).
    function textCut(lay, from, to) {
        var start = 0, x0 = Infinity, x1 = -Infinity, i0 = Infinity, i1 = -Infinity;
        var lines = lay.lines.map(function (line, i) {
            var list = Array.from(line.text), a = clamp(from - start, 0, list.length), b = clamp(to - start, 0, list.length), left, cut;

            start += list.length + 1;

            if (b <= a) {
                return { text: '', width: 0, chars: null, base: line.base, x: line.x };
            }

            if (line.stops && textRtlRuns(list).length) {
                cut = textPart(line, a, b);
                x0 = Math.min(x0, cut.x + cut.edges[0]);
                x1 = Math.max(x1, cut.x + cut.edges[1]);
                i0 = Math.min(i0, i);
                i1 = Math.max(i1, i);

                return cut;
            }

            left = textStopAt(line, a);
            cut = { text: list.slice(a, b).join(''), width: textRound(textStopAt(line, b) - left), base: line.base, x: textRound(line.x + left),
                chars: line.chars ? line.chars.slice(a, b).map(function (c) { return [c[0], textRound(c[1] - left)].concat(c.slice(2)); }) : null };

            if (line.stops) {
                cut.stops = line.stops.slice(a, b + 1).map(function (x) { return textRound(x - left); });
                cut.start = line.start + a;
            }

            x0 = Math.min(x0, cut.x);
            x1 = Math.max(x1, cut.x + cut.width);
            i0 = Math.min(i0, i);
            i1 = Math.max(i1, i);

            return cut;
        });
        var back = (x1 > x0) ? { x: textRound(x0 - lay.pad), y: textRound(i0 * lay.lineHeight), w: textRound(x1 - x0 + 2 * lay.pad), h: textRound((i1 - i0 + 1) * lay.lineHeight + 2 * lay.pad) } : { x: 0, y: 0, w: 0, h: 0 };

        return Object.assign({}, lay, { lines: lines, back: back });
    }

    // The characters a to b of a line with letters written from right to
    // left, each where the whole line has it: text the characters, whole
    // the line's own text (its stops are the whole line's), only [a, b],
    // edges the x the part begins and ends at from the line's x, and pieces
    // what is drawn: [{ text, x }], one for each stretch read one way, an
    // Arabic letter at a piece's edge in the shape its neighbour gives it.
    function textPart(line, a, b) {
        var list = Array.from(line.text), spans = textSpans(line, a, b), at = a, pieces = [];
        var piece = function (from, to, rtl) {
            var text = list.slice(from, to).join(''), span = (to > from) ? textSpans(line, from, to) : [];

            if (!span.length) {
                return;
            }

            if (rtl) {
                text = RTL_OPEN + (textJoins(list, from) ? ZWJ : '') + text + (textJoins(list, to) ? ZWJ_AFTER : '') + RTL_CLOSE;
            }

            pieces.push({ text: text, x: textRound(Math.min.apply(null, span.map(function (p) { return p[0]; }))) });
        };

        textRtlRuns(list).forEach(function (run) {
            var end = Math.min(b, run[1]);

            piece(at, Math.min(b, run[0]), false);
            at = Math.max(at, run[0]);
            run[2].forEach(function (n) {
                piece(at, Math.min(end, n[0]), true);
                at = Math.max(at, n[0]);
                piece(at, Math.min(end, n[1]), false);
                at = Math.max(at, n[1]);
            });
            piece(at, end, true);
            at = Math.max(at, run[1]);
        });
        piece(at, b, false);

        return {
            text: list.slice(a, b).join(''), whole: line.text, only: [a, b], pieces: pieces, chars: line.chars ? line.chars.slice(a, b) : null,
            stops: line.stops, start: line.start, gap: line.gap, base: line.base, x: line.x, width: line.width,
            edges: [Math.min.apply(null, spans.map(function (p) { return p[0]; }).concat(line.width)), Math.max.apply(null, spans.map(function (p) { return p[1]; }).concat(0))]
        };
    }

    // The strings a line of a straight layout draws, each with its x from
    // the box's left: the line whole, or its pieces (textPart()).
    function textStrings(line) {
        if (line.pieces) {
            return line.pieces.map(function (p) { return { text: p.text, x: textRound(line.x + p.x) }; });
        }

        return line.text ? [{ text: line.text, x: line.x }] : [];
    }

    // Where character c begins after the text before it: the width up to
    // and with it, less its own, so a pair's kerning moves the pair's second
    // letter, as the browser draws the line whole.
    function textLetterX(before, c, font, measure) {
        return before ? measure(font, before + c) - measure(font, c) : 0;
    }

    // The letters of the Arabic script that join the letter before them
    // alone, those that join none, and those that join both neighbours.
    var JOINS_BACK = /^[\u0622-\u0625\u0627\u0629\u062f-\u0632\u0648\u0671-\u0673\u0675-\u0677\u0688-\u0699\u06c0\u06c3-\u06cb\u06cd\u06cf\u06d2\u06d3\u06d5\u06ee\u06ef]/;
    var JOINS_BOTH = /^[\u0620\u0626\u0628\u062a-\u062e\u0633-\u063f\u0640-\u0647\u0649\u064a\u066e\u066f\u0678-\u0687\u069a-\u06bf\u06c1\u06c2\u06cc\u06ce\u06d0\u06d1\u06fa-\u06fc\u06ff]/;
    // The sign that asks a letter for its joined shape without a neighbour
    // (after a letter with a right-to-left mark: at the end of a string a
    // canvas leaves the bare sign out), and the two that hold a piece written
    // from right to left.
    var ZWJ = '\u200d', ZWJ_AFTER = '\u200d\u200f', RTL_OPEN = '\u2067', RTL_CLOSE = '\u2069';

    // Whether the letter at at in a text (list) joins the one before it,
    // past the points written on that.
    function textJoins(list, at) {
        var before = at - 1, c = list[at] || '';

        while ((before > 0) && /[\u064b-\u065f\u0670]/.test(list[before])) {
            before--;
        }

        return JOINS_BOTH.test(list[before] || '') && (JOINS_BOTH.test(c) || JOINS_BACK.test(c));
    }

    // The code points of a text (list) at which a letter as a person sees
    // it begins: the parts of an emoji, a flag's two signs and a letter with
    // its accents are one letter, and so are an Arabic lam and the alef
    // after it, which are written as one sign. Every code point where the
    // browser cannot tell them (no Intl.Segmenter).
    var letterSegmenter;

    function textLetters(list) {
        var out = [], at = 0, it, r;

        if (letterSegmenter === undefined) {
            letterSegmenter = ((typeof Intl === 'object') && Intl.Segmenter) ? new Intl.Segmenter('en', { granularity: 'grapheme' }) : null;
        }

        if (!letterSegmenter || !list.some(function (c) { return c > '\u02ff'; })) {
            return list.map(function (c, i) { return i; });
        }

        for (it = letterSegmenter.segment(list.join(''))[Symbol.iterator](), r = it.next(); !r.done; r = it.next()) {
            if (!at || (list[out[out.length - 1]] !== '\u0644') || !/^[\u0622\u0623\u0625\u0627]/.test(r.value.segment)) {
                out.push(at);
            }

            at += Array.from(r.value.segment).length;
        }

        return out;
    }

    // Where each code point of a line of text stands, from the line's
    // start: { c, x, w }, c its letter whole (textLetters()), x where that
    // begins (textLetterX(), spacing after each letter) and w its width; a
    // letter's further code points have '', its x's end and no width. An
    // Arabic letter drawn alone keeps the shape it has beside its
    // neighbours. A line is taken as read from its first letter on
    // (textTurned() for where a letter written from right to left is seen).
    function textPlaces(text, font, measure, spacing) {
        var list = Array.from(text), heads = textLetters(list), before = '', out = [];

        heads.forEach(function (from, k) {
            var to = (k + 1 < heads.length) ? heads[k + 1] : list.length, c = list.slice(from, to).join('');
            var joined = textJoins(list, to) ? ZWJ_AFTER : '', x, w;

            c = (textJoins(list, from) ? ZWJ : '') + c + joined;
            w = measure(font, c);
            x = (before ? measure(font, before + list.slice(from, to).join('') + joined) - w : 0) + k * spacing;
            before += list.slice(from, to).join('');
            out.push({ c: c, x: x, w: w });

            for (var i = from + 1; i < to; i++) {
                out.push({ c: '', x: x + w, w: 0 });
            }
        });

        return out;
    }

    // A line's places (textPlaces()) as they are seen: the letters written
    // from right to left (textRtlRuns()) turned end for end inside their
    // stretch, a number in it read from the left as ever, and a bracket
    // there facing the other way.
    function textTurned(places, text) {
        var list = Array.from(text), end = function (at) {
            while (at && !places[at].c) {
                at--;
            }

            return places[at].x + places[at].w;
        };

        textRtlRuns(list).forEach(function (run) {
            var turn = places[run[0]].x + end(run[1] - 1), numbers = run[2].map(function (n) {
                return { from: n[0], to: n[1], by: turn - end(n[1] - 1) - places[n[0]].x };
            });

            places.slice(run[0], run[1]).map(function (p, i) {
                var n = numbers.filter(function (o) { return (run[0] + i >= o.from) && (run[0] + i < o.to); })[0];

                return n ? p.x + n.by : turn - p.x - p.w;
            }).forEach(function (x, i) {
                var p = places[run[0] + i];

                p.x = x;

                if (/^[()[\]{}<>\u00ab\u00bb\u2039\u203a]$/.test(p.c)) {
                    p.c = RTL_OPEN + p.c + RTL_CLOSE;
                }
            });
        });

        return places;
    }

    // The x of each character's edge on a line of text, from the line's
    // start: stops[j] is where character j begins (textPlaces(); a letter's
    // further code points where the letter does), the last one the line's
    // width.
    function textStops(text, font, measure, spacing, width) {
        var at = 0, stops = textPlaces(text, font, measure, spacing).map(function (p) {
            at = p.c ? textRound(p.x) : at;

            return at;
        });

        stops.push(textRound(width));

        return stops;
    }

    // A text's bend in degrees, -360 to 360; 0 (straight) for none.
    function textArc(arc) {
        var a = Number(arc);

        return (isFinite(a) && a) ? clamp(a, -360, 360) : 0;
    }

    // A layout (textLayout(), its chars [[c, x, w]] on every line) bent
    // through arc degrees: the widest line is the arc of a circle, a plus
    // bending upward round a centre below the text, a minus downward round
    // one above it; the next lines lie on circles one line height inside
    // (upward) or outside (downward). Each letter keeps its place along
    // its line's baseline and turns with the circle there. Answers the
    // layout with its box (w, h) the bounds of the letters' cells and
    // curve: { arc, cx, cy, letters: [{ c, x, y, a, w, n }] }: a letter's
    // baseline middle and angle in degrees in the new box, its width, and
    // n its count in the text (a new line counts as one, as typing counts
    // them). null for a straight text.
    function textCurve(lay, arc) {
        arc = textArc(arc);

        if (!arc || !lay) {
            return null;
        }

        var turn = arc * Math.PI / 180, up = arc > 0, inner = Math.max(1, lay.w - 2 * lay.pad), lh = lay.lineHeight;
        var radius = inner / Math.abs(turn), base0 = lay.lines.length ? lay.lines[0].base : 0, cx = inner / 2, cy = up ? base0 + radius : base0 - radius;
        var letters = [], x0 = Infinity, y0 = Infinity, x1 = -Infinity, y1 = -Infinity, n = 0;

        lay.lines.forEach(function (line, i) {
            var r = Math.max(lay.size * 0.25, up ? radius - i * lh : radius + i * lh);
            var top = lay.pad + i * lh - line.base, bottom = top + lh;

            n += i ? 1 : 0;
            (line.chars || []).forEach(function (ch) {
                var w = ch[2] || 0, u = line.x - lay.pad + ch[1] + w / 2 - inner / 2, phi = u / r;
                var x = cx + r * Math.sin(phi), y = up ? cy - r * Math.cos(phi) : cy + r * Math.cos(phi), a = up ? phi : -phi;
                var cos = Math.cos(a), sin = Math.sin(a);

                // A further code point of the letter before it.
                if (!ch[0]) {
                    n++;

                    return;
                }

                [[-w / 2, top], [w / 2, top], [w / 2, bottom], [-w / 2, bottom]].forEach(function (p) {
                    var px = x + p[0] * cos - p[1] * sin, py = y + p[0] * sin + p[1] * cos;

                    x0 = Math.min(x0, px);
                    x1 = Math.max(x1, px);
                    y0 = Math.min(y0, py);
                    y1 = Math.max(y1, py);
                });
                letters.push({ c: ch[0], x: x, y: y, a: a * 180 / Math.PI, w: w, n: n++ });
            });
        });

        // No letter: the straight box keeps room for the caret.
        if (!letters.length) {
            x0 = 0;
            y0 = 0;
            x1 = lay.w;
            y1 = lay.h;
        }

        return Object.assign({}, lay, {
            w: textRound(x1 - x0), h: textRound(y1 - y0),
            curve: {
                arc: arc, cx: textRound(cx - x0), cy: textRound(cy - y0),
                letters: letters.map(function (c) {
                    return { c: c.c, x: textRound(c.x - x0), y: textRound(c.y - y0), a: textRound(c.a), w: textRound(c.w), n: c.n };
                })
            }
        });
    }

    // A typing text with its first n characters shown (a new line counts as
    // one, as the motion counts them): the finished text's layout with each
    // line cut, so every letter sits where the finished, aligned line has
    // it. The box (w, h) stays the finished one, so textFit() places it as
    // the finished text; back is the background's box round the lines
    // typed so far (nothing before the first letter). A letter of several
    // code points comes whole with its first one. The stage and every
    // painter draw a typing text from this one rule.
    function textTyped(lay, n, measure, spacing) {
        var left = Math.max(0, Math.floor(Number(n) || 0)), shown = [], x0 = Infinity, x1 = -Infinity;

        lay.lines.forEach(function (line, i) {
            if ((i > 0) && (left-- <= 0)) {
                return;
            }

            var list = Array.from(line.text), k = Math.min(list.length, Math.max(0, left)), heads = textLetters(list), typed, text, width;

            left -= k;
            typed = heads.filter(function (from) { return from < k; }).length;
            k = k ? ((typed < heads.length) ? heads[typed] : list.length) : 0;
            text = list.slice(0, k).join('');
            width = k ? measure(lay.font, text) + (typed - 1) * (spacing || 0) : 0;

            // The letters written from right to left come at the line's
            // right first, each where the whole line has it.
            if (k && line.stops && textRtlRuns(list).length) {
                text = textPart(line, 0, k);
                x0 = Math.min(x0, line.x + text.edges[0]);
                x1 = Math.max(x1, line.x + text.edges[1]);
                shown.push(text);

                return;
            }

            if (k) {
                x0 = Math.min(x0, line.x);
                x1 = Math.max(x1, line.x + width);
            }

            shown.push(Object.assign({ text: text, width: textRound(Math.max(0, width)), chars: line.chars ? line.chars.slice(0, k) : null, base: line.base, x: line.x },
                line.stops ? { stops: line.stops.slice(0, k + 1), start: line.start } : {}));
        });

        var back = (x1 > x0) ? { x: textRound(x0 - lay.pad), y: 0, w: textRound(x1 - x0 + 2 * lay.pad), h: textRound(shown.length * lay.lineHeight + 2 * lay.pad) } : { x: 0, y: 0, w: 0, h: 0 };

        return Object.assign({}, lay, { lines: shown, back: back });
    }

    // The layer's box for a new layout, kept where it was: the side the
    // text is aligned to stays (the middle for centred text, and for a
    // curved one, even round its middle), the top too.
    function textFit(l, layout) {
        var w0 = Number(l.w) || 0, x = Number(l.x) || 0;

        if (w0 && ((l.align === 'center') || textArc(l.arc))) {
            x += (w0 - layout.w) / 2;
        } else if (w0 && (l.align === 'right')) {
            x += w0 - layout.w;
        }

        return { x: textRound(x), y: Number(l.y) || 0, w: layout.w, h: layout.h };
    }

    // What a text's box measures: before a letter is typed, the hint the
    // typing box shows, so the box holds the whole of it.
    function textShown(l, hint) {
        if (String(l.text || '') !== '') {
            return l;
        }

        var o = clone(l);

        o.text = String(hint || '');
        return o;
    }

    // The x of a text whose fitted box (textFit() with layout) is centred
    // on cx, whatever its alignment.
    function textMiddleX(l, layout, cx) {
        var o = clone(l);

        o.x = 0;
        return textRound(cx - layout.w / 2 - textFit(o, layout).x);
    }

    // A handle of a text's box dragged to box (M.resizeBox()): the letters
    // scale, by the height from a corner or a top or bottom side, by the
    // width from a left or right side; the opposite corner or side stays
    // put in the layer's turned frame. Answers the fields that change.
    function textResize(start, box, h) {
        var w0 = Number(start.w) || 1, h0 = Number(start.h) || 1;
        var k = /^[ew]$/.test(h) ? box.w / w0 : box.h / h0;
        var size = clamp((Number(start.size) || 1) * k, 2, 4000);

        k = size / (Number(start.size) || 1);

        var fx = (h.indexOf('e') >= 0) ? -1 : ((h.indexOf('w') >= 0) ? 1 : 0);
        var fy = (h.indexOf('s') >= 0) ? -1 : ((h.indexOf('n') >= 0) ? 1 : 0);
        var a = (Number(start.rot) || 0) * Math.PI / 180, cos = Math.cos(a), sin = Math.sin(a);
        var turn = function (x, y) { return [x * cos - y * sin, x * sin + y * cos]; };
        var w1 = w0 * k, h1 = h0 * k;
        var o = turn(fx * w0 / 2, fy * h0 / 2), n = turn(fx * w1 / 2, fy * h1 / 2);
        var cx = start.x + w0 / 2 + o[0] - n[0], cy = start.y + h0 / 2 + o[1] - n[1];

        return { x: textRound(cx - w1 / 2), y: textRound(cy - h1 / 2), w: textRound(w1), h: textRound(h1), size: textRound(size) };
    }

    // A text's picture fill: a file from Files by its id, drawn from its
    // address (src) and named in the panel; null for anything else (no id,
    // no address, or pixels kept in the document).
    function textPic(pic) {
        var id = (pic && (typeof pic === 'object')) ? Math.floor(Number(pic.fileId)) : 0, src = (id > 0) ? String(pic.src || '').trim() : '';

        if (!(id > 0) || !src || /^(data|javascript|blob):/i.test(src)) {
            return null;
        }

        return { fileId: id, src: src, name: String(pic.name || '').slice(0, 200) };
    }

    // How a text's letters are filled, in place of its colour: hollow (the
    // outline alone), a gradient (grad, the Fill part's value), a picture
    // cut to the letters (pic, textPic()), else the colour. An unusable
    // gradient or picture falls back to the colour.
    function textFill(l) {
        var grad = gradNorm(l.grad), pic = textPic(l.pic);

        if (l.hollow === true) {
            return { kind: 'hollow' };
        }

        if (grad) {
            return { kind: 'grad', grad: grad };
        }

        if (pic) {
            return { kind: 'pic', pic: pic };
        }

        return { kind: 'color', color: l.color || '#000000' };
    }

    // A picture of pw x ph covering a box { w, h } from its top left,
    // centred, its sides kept in proportion and cut by the box.
    function textPicCover(box, pw, ph) {
        var w = Math.max(0, Number(box.w) || 0), h = Math.max(0, Number(box.h) || 0), k;

        pw = Number(pw) || 0;
        ph = Number(ph) || 0;

        if (!(pw > 0) || !(ph > 0)) {
            return { x: 0, y: 0, w: w, h: h };
        }

        k = Math.max(w / pw, h / ph);

        return { x: textRound((w - pw * k) / 2), y: textRound((h - ph * k) / 2), w: textRound(pw * k), h: textRound(ph * k) };
    }

    // A text's echo and splice: offsets in parts of its size, at most
    // TEXT_EFFECT_REACH from the letters; an echo has 1 to TEXT_ECHO_MAX
    // copies. The ready ones are what the Effects part's tiles set.
    var TEXT_ECHO_MAX = 5, TEXT_EFFECT_REACH = 1;
    var TEXT_EFFECT_READY = { echo: { count: 3, dx: 0.06, dy: 0.06 }, splice: { dx: 0.06, dy: 0.06 } };

    function textOffset(v) {
        return Math.round(clamp(Number(v) || 0, -TEXT_EFFECT_REACH, TEXT_EFFECT_REACH) * 10000) / 10000;
    }

    // An echo as drawn: { count, dx, dy, color } (color '#rrggbb', or ''
    // for copies of the text's own letters); null for none (no object,
    // no offset).
    function textEcho(e) {
        var dx, dy;

        if (!e || (typeof e !== 'object')) {
            return null;
        }

        dx = textOffset(e.dx);
        dy = textOffset(e.dy);

        if (!dx && !dy) {
            return null;
        }

        return { count: clamp(Math.round(Number(e.count) || 1), 1, TEXT_ECHO_MAX), dx: dx, dy: dy, color: hexParse(String(e.color || '')) || '' };
    }

    // A splice as drawn: { dx, dy, color } (color '#rrggbb', or '' for
    // the text's own fill moved); null for none.
    function textSplice(s) {
        var dx, dy;

        if (!s || (typeof s !== 'object')) {
            return null;
        }

        dx = textOffset(s.dx);
        dy = textOffset(s.dy);

        if (!dx && !dy) {
            return null;
        }

        return { dx: dx, dy: dy, color: hexParse(String(s.color || '')) || '' };
    }

    // An echo's copies in the order drawn, the farthest first: copy i of
    // n lies i offsets away and its opacity falls by an equal step,
    // 1 - i / (n + 1), so the last is the faintest.
    function textEchoCopies(echo) {
        var out = [], i;

        for (i = echo ? echo.count : 0; i >= 1; i--) {
            out.push({ dx: textRound(echo.dx * i), dy: textRound(echo.dy * i), alpha: Math.round((1 - i / (echo.count + 1)) * 1000) / 1000 });
        }

        return out;
    }

    // The one effect a text shows, as the Effects part's tile: echo, then
    // splice, then the shadow's kind (none, soft, hard, glow).
    function textEffectKind(l) {
        if (textEcho(l && l.echo)) {
            return 'echo';
        }

        if (textSplice(l && l.splice)) {
            return 'splice';
        }

        return shadowKind(l && l.shadow);
    }

    // A shadow, an outline, an echo or a splice of a layer in px of the
    // rotated space; one effect at a time (textEffectKind()), so an echo
    // or a splice drops the shadow. A hollow or spliced text always has
    // an outline: its own colour, else the text's, and a width of 0
    // drawn as 0.04 em.
    function textEffects(l) {
        var size = Math.max(0.5, Number(l.size) || 1), o = l.outline, s = l.shadow, kind = textEffectKind(l);
        var echo = (kind === 'echo') ? textEcho(l.echo) : null, splice = (kind === 'splice') ? textSplice(l.splice) : null;
        var forced = ((l.hollow === true) || splice) ? { color: (o && o.color) || l.color || '#000000', width: textRound(((o && (Number(o.width) > 0)) ? Number(o.width) : 0.04) * size) } : null;

        return {
            outline: forced || ((o && o.color && (Number(o.width) > 0)) ? { color: o.color, width: textRound(Number(o.width) * size) } : null),
            shadow: (!echo && !splice && s && s.color) ? { color: s.color, blur: textRound(Math.max(0, Number(s.blur) || 0) * size), dx: textRound((Number(s.dx) || 0) * size), dy: textRound((Number(s.dy) || 0) * size) } : null,
            echo: echo ? { count: echo.count, dx: textRound(echo.dx * size), dy: textRound(echo.dy * size), color: echo.color } : null,
            splice: splice ? { dx: textRound(splice.dx * size), dy: textRound(splice.dy * size), color: splice.color } : null,
            radius: l.bg ? textRound(Math.max(0, Number(l.radius) || 0) * size) : 0
        };
    }

    // How far an echo's or a splice's letters lie past the text's own
    // (fx of textEffects()), in px: the room a canvas of the text needs.
    function textEffectReach(fx) {
        var e = fx && fx.echo, s = fx && fx.splice;

        if (e) {
            return Math.max(Math.abs(e.dx), Math.abs(e.dy)) * e.count;
        }

        return s ? Math.max(Math.abs(s.dx), Math.abs(s.dy)) : 0;
    }

    // -- highlight: marks behind a text's characters --

    // A text's marks: ranges of its characters (from, to: counted in
    // characters, a new line one), each a kind and a colour, drawn under
    // the letters of a straight text.
    var TEXT_MARK_KINDS = ['marker', 'brush', 'underline'];
    var TEXT_MARK_COLORS = { marker: '#ffe066', brush: '#ff8fab', underline: '#ff5a5f' };
    var TEXT_MARK_MAX = 200;

    // The marks as drawn: whole numbers, inside a text of n characters
    // (no n: no end), a known kind (else marker) and '#rrggbb' (else the
    // kind's colour); an empty or reversed range goes.
    function textMarks(marks, n) {
        var end = (n === undefined) ? Infinity : Math.max(0, Math.floor(Number(n) || 0));

        if (!Array.isArray(marks)) {
            return [];
        }

        return marks.map(function (m) {
            var from, to, kind, color;

            if (!m || (typeof m !== 'object')) {
                return null;
            }

            from = Math.floor(Number(m.from));
            to = Math.floor(Number(m.to));

            if (!isFinite(from) || !isFinite(to)) {
                return null;
            }

            from = clamp(from, 0, end);
            to = clamp(to, 0, end);
            kind = (TEXT_MARK_KINDS.indexOf(m.kind) >= 0) ? m.kind : 'marker';
            color = String(m.color || '').toLowerCase();

            return (to > from) ? { from: from, to: to, kind: kind, color: /^#[0-9a-f]{6}$/.test(color) ? color : TEXT_MARK_COLORS[kind] } : null;
        }).filter(Boolean).slice(0, TEXT_MARK_MAX);
    }

    // The letters written from right to left (Hebrew, Arabic and their
    // kin), those from left to right, and the digits, which run from left to
    // right inside either.
    var TEXT_RTL = /^[\u05be-\u05f4\u0608-\u065f\u066e-\u06ef\u06fa-\u08ff\u200f\ufb1d-\ufdff\ufe70-\ufefc]|^\ud802|^\ud803|^\ud83a|^\ud83b/;
    var TEXT_LTR = /^[A-Za-z\u00aa\u00b5\u00ba\u00c0-\u00d6\u00d8-\u00f6\u00f8-\u02b8\u0370-\u058f\u0900-\u1fff\u200e\u2c00-\u2dff\u3021-\ud7ff\uf900-\ufb1c\uff21-\uff3a\uff41-\uff5a\uff66-\uffdc]/;
    var TEXT_DIGIT = /^[0-9\u0660-\u0669\u06f0-\u06f9]/;

    // The stretches of a line's characters (list) drawn from right to left,
    // each [from, to, numbers], numbers the stretches inside it that run
    // from left to right. A stretch starts at a letter of such a script and
    // goes on over the spaces, the signs and the digits up to its last
    // letter or digit before a letter written from left to right, with the
    // points on that letter and the bracket that closes one opened in the
    // stretch; the line itself runs from left to right, as the stage and the
    // typing box do.
    function textRtlRuns(list) {
        var runs = [], run = null, open = [];

        list.forEach(function (c, i) {
            var last;

            if (run && (run[1] === i) && /[\u0300-\u036f\u0591-\u05bd]/.test(c)) {
                run[1] = i + 1;
            } else if (run && /[([{]/.test(c)) {
                open.push(i);
            } else if (run && open.length && /[)\]}]/.test(c)) {
                if (run[1] > open.pop()) {
                    run[1] = i + 1;
                }
            } else if (TEXT_DIGIT.test(c)) {
                if (!run) {
                    return;
                }

                last = run[2][run[2].length - 1];

                // One separator between two digits belongs to the number.
                if (last && ((last[1] === i) || ((last[1] === i - 1) && /[.,:\/]/.test(list[i - 1])))) {
                    last[1] = i + 1;
                } else {
                    run[2].push([i, i + 1]);
                }

                run[1] = i + 1;
            } else if (TEXT_RTL.test(c)) {
                if (!run) {
                    run = [i, i, []];
                    open = [];
                    runs.push(run);
                }

                run[1] = i + 1;
            } else if (TEXT_LTR.test(c)) {
                run = null;
            }
        });

        return runs;
    }

    // Where the characters a to b of a line are drawn: [[x0, x1]] from the
    // line's left, one for each piece that stands apart. In a stretch
    // written from right to left the letters turn end for end
    // (textTurned()), and a spaced line's gap after a letter is not its
    // width.
    function textSpans(line, a, b) {
        var stops = line.stops, gap = line.gap || 0, runs = textRtlRuns(Array.from(line.whole || line.text || '')), out = [], at = a;
        var put = function (x0, x1) { if (x1 > x0) { out.push([x0, x1]); } };
        var ends = function (to) { return stops[to] - ((to < stops.length - 1) ? gap : 0); };

        runs.forEach(function (run) {
            var end = Math.min(run[1], stops.length - 1), lo = Math.max(a, run[0]), hi = Math.min(b, end), turn = stops[run[0]] + ends(end);
            var turned = function (from, to) { if (to > from) { put(turn - ends(to), turn - stops[from]); } };

            if (hi <= lo) {
                return;
            }

            if (lo > at) {
                put(stops[at], stops[lo]);
            }

            at = lo;
            run[2].forEach(function (n) {
                var from = Math.max(lo, n[0]), to = Math.min(hi, n[1]), left = turn - ends(Math.min(n[1], end));

                if (to > from) {
                    turned(at, from);
                    put(left + stops[from] - stops[n[0]], left + ends(to) - stops[n[0]]);
                    at = to;
                }
            });
            turned(at, hi);
            at = hi;
        });

        if (b > at) {
            put(stops[at], stops[b]);
        }

        // Pieces that touch are one.
        return out.sort(function (p, q) { return p[0] - q[0]; }).reduce(function (list, p) {
            var last = list[list.length - 1];

            if (last && (p[0] - last[1] < gap + 0.01)) {
                last[1] = Math.max(last[1], p[1]);
            } else {
                list.push(p);
            }

            return list;
        }, []);
    }

    // The rectangles a layout's marks draw, in the box's frame: one per
    // line a range touches, from the first character's left edge to the
    // last one's right (textLayout() measures them as stops); one for each
    // piece where a text of both directions draws the range apart
    // (textSpans()). A marker
    // covers the letters' middle and lower part, a brush the whole line a
    // little past the letters, an underline a band under the baseline.
    // Each: { x, y, w, h, kind, color, seed } (seed for brushPath()). A
    // curved text has none.
    function marksRects(lay, marks) {
        var out = [];

        if (!lay || lay.curve || !Array.isArray(lay.lines)) {
            return out;
        }

        textMarks(marks).forEach(function (m) {
            lay.lines.forEach(function (line, j) {
                if (!line.stops) {
                    return;
                }

                var count = line.stops.length - 1, a = Math.max(0, m.from - line.start), b = Math.min(count, m.to - line.start);

                if (line.only) {
                    a = Math.max(a, line.only[0]);
                    b = Math.min(b, line.only[1]);
                }

                var size = lay.size, reach, top, h;

                if (b <= a) {
                    return;
                }

                if (m.kind === 'underline') {
                    reach = 0;
                    top = line.base + size * 0.1;
                    h = Math.max(1, size * 0.09);
                } else if (m.kind === 'brush') {
                    reach = size * 0.12;
                    top = line.base - size * 0.82;
                    h = size * 1.04;
                } else {
                    reach = size * 0.06;
                    top = line.base - size * 0.55;
                    h = size * 0.72;
                }

                textSpans(line, a, b).forEach(function (p) {
                    out.push({ x: textRound(line.x + p[0] - reach), y: textRound(top), w: textRound(p[1] - p[0] + 2 * reach), h: textRound(h), kind: m.kind, color: m.color, seed: (m.from + 1) * 97 + j + 1 });
                });
            });
        });

        return out;
    }

    // The marks after the text before became after: the common start and
    // end of the two stay, so a range before the edit stays, one after it
    // moves with it, and an edge inside the changed part goes to the end
    // of what was put there. A range left empty goes.
    function marksAfterEdit(before, after, marks) {
        var a = Array.from(String(before || '')), b = Array.from(String(after || '')), p = 0, s = 0, cut, put;

        while ((p < a.length) && (p < b.length) && (a[p] === b[p])) {
            p++;
        }

        while ((s < a.length - p) && (s < b.length - p) && (a[a.length - 1 - s] === b[b.length - 1 - s])) {
            s++;
        }

        cut = a.length - s;
        put = b.length - s;

        return textMarks(marks).map(function (m) {
            var from = (m.from < p) ? m.from : ((m.from >= cut) ? m.from + put - cut : put);
            var to = (m.to <= p) ? m.to : ((m.to >= cut) ? m.to + put - cut : put);

            return Object.assign({}, m, { from: from, to: to });
        }).filter(function (m) { return m.to > m.from; });
    }

    // Highlight pressed on the characters from to to: a range that meets a
    // mark clears every mark it meets; else a new mark of kind and color.
    // The marks answered in their order along the text.
    function marksToggle(marks, from, to, kind, color) {
        var list = textMarks(marks), lo = Math.min(from, to), hi = Math.max(from, to);
        var kept = list.filter(function (m) { return (m.to <= lo) || (m.from >= hi); });

        if ((kept.length === list.length) && (hi > lo)) {
            kept = kept.concat(textMarks([{ from: lo, to: hi, kind: kind, color: color }]));
        }

        return kept.sort(function (x, y) { return x.from - y.from; });
    }

    // The word at the caret (at, in characters) of text: [from, to] of the
    // letters round it, the word before when the caret ends one; null
    // between words.
    function textWordAt(text, at) {
        var list = Array.from(String(text || '')), gap = /[\s.,;:!?"'()\[\]{}<>\u2026\u201c\u201d\u2018\u2019\u00ab\u00bb]/;
        var word = function (i) { return (i >= 0) && (i < list.length) && !gap.test(list[i]); };
        var i = clamp(Math.floor(Number(at) || 0), 0, list.length), from, to;

        if (!word(i)) {
            i -= 1;
        }

        if (!word(i)) {
            return null;
        }

        from = i;
        to = i + 1;

        while (word(from - 1)) {
            from--;
        }

        while (word(to)) {
            to++;
        }

        return [from, to];
    }

    // A place in a text counted in UTF-16 units (a text box's caret)
    // counted in characters, as marks count them.
    function textCharAt(text, unit) {
        return Array.from(String(text || '').slice(0, Math.max(0, Math.floor(Number(unit) || 0)))).length;
    }

    // The other way: a place counted in characters as a text box's caret
    // counts it, never inside a character of two units (an emoji).
    function textUnitAt(text, at) {
        return Array.from(String(text || '')).slice(0, Math.max(0, Math.floor(Number(at) || 0))).join('').length;
    }

    // What a press of Highlight works on with the characters from to to
    // selected (from = to: the caret): { from, to, marked }, marked when
    // they meet a mark, so the press takes it away (marksToggle()). At a
    // caret it is the word there; where that word is bare, the mark the
    // caret is in or at the end of, so a mark just made with the space or
    // the sign after its word is the one met. null with no word.
    function textMarkAt(text, marks, from, to) {
        var list = textMarks(marks), at, range;
        var meets = function (r) { return list.some(function (m) { return (m.to > r[0]) && (m.from < r[1]); }); };

        if (to > from) {
            return { from: from, to: to, marked: meets([from, to]) };
        }

        range = textWordAt(text, from);

        if (!range || !meets(range)) {
            at = list.filter(function (m) { return (m.from < from) && (m.to >= from); })[0];
            range = at ? [at.from, at.to] : range;
        }

        return range ? { from: range[0], to: range[1], marked: meets(range) } : null;
    }

    // A rough brush stroke over rect ({ x, y, w, h }) as an SVG path: its
    // edges wander a little and its ends are torn, from a seeded generator,
    // so the same seed draws the same stroke on the stage and the save.
    function brushPath(rect, seed) {
        var rand = seeded(Math.max(1, Math.floor(Math.abs(Number(seed) || 1)))), x = Number(rect.x) || 0, y = Number(rect.y) || 0;
        var w = Math.max(0, Number(rect.w) || 0), h = Math.max(0, Number(rect.h) || 0), wobble = h * 0.1;
        var steps = Math.max(3, Math.min(24, Math.round(w / Math.max(4, h * 0.6)))), top = [], bottom = [], i;
        var n2 = function (v) { return Math.round(v * 100) / 100; };
        var pt = function (p) { return n2(p[0]) + ' ' + n2(p[1]); };

        for (i = 0; i <= steps; i++) {
            top.push([x + w * i / steps, y + wobble + (rand() - 0.5) * 2 * wobble]);
            bottom.push([x + w * i / steps, y + h - wobble + (rand() - 0.5) * 2 * wobble]);
        }

        var right = [x + w + wobble * (0.5 + rand()), y + h * (0.3 + 0.4 * rand())];
        var left = [x - wobble * (0.5 + rand()), y + h * (0.3 + 0.4 * rand())];

        return 'M' + pt(top[0]) + top.slice(1).map(function (p) { return 'L' + pt(p); }).join('') + 'L' + pt(right) +
            bottom.reverse().map(function (p) { return 'L' + pt(p); }).join('') + 'L' + pt(left) + 'Z';
    }

    var TEXT = {
        TEXT_FONTS: TEXT_FONTS, TEXT_WEIGHTS: TEXT_WEIGHTS, textStackRange: textStackRange, textFaceRange: textFaceRange, textRangeFrom: textRangeFrom,
        textRange: textRange, textWeightDrawn: textWeightDrawn, textDefaults: textDefaults, textFamilyName: textFamilyName,
        textFamily: textFamily, textFont: textFont, textFontLetters: textFontLetters, textLayout: textLayout, textStrings: textStrings, textTyped: textTyped, textFit: textFit, textShown: textShown, textMiddleX: textMiddleX, textResize: textResize,
        textEffects: textEffects, textArc: textArc, textCurve: textCurve, textPic: textPic, textFill: textFill, textPicCover: textPicCover,
        TEXT_ECHO_MAX: TEXT_ECHO_MAX, TEXT_EFFECT_REACH: TEXT_EFFECT_REACH, TEXT_EFFECT_READY: TEXT_EFFECT_READY, textEcho: textEcho, textSplice: textSplice,
        textEchoCopies: textEchoCopies, textEffectKind: textEffectKind, textEffectReach: textEffectReach,
        TEXT_MARK_KINDS: TEXT_MARK_KINDS, TEXT_MARK_COLORS: TEXT_MARK_COLORS, TEXT_MARK_MAX: TEXT_MARK_MAX, textMarks: textMarks, marksRects: marksRects,
        marksAfterEdit: marksAfterEdit, marksToggle: marksToggle, textWordAt: textWordAt, textCharAt: textCharAt, textUnitAt: textUnitAt, textMarkAt: textMarkAt, brushPath: brushPath
    };

    // -- stickers and frames (pg_image_editor_sticker.js) --

    var STICKER = (function () {
        // Two decimals are enough for a path in document pixels.
        function n2(v) {
            return Math.round(v * 100) / 100;
        }

        function pt(x, y) {
            return n2(x) + ' ' + n2(y);
        }

        function rectD(x, y, w, h, r) {
            r = Math.max(0, Math.min(r, w / 2, h / 2));

            if (!r) {
                return 'M' + pt(x, y) + 'H' + n2(x + w) + 'V' + n2(y + h) + 'H' + n2(x) + 'Z';
            }

            return 'M' + pt(x + r, y) + 'H' + n2(x + w - r) + 'A' + n2(r) + ' ' + n2(r) + ' 0 0 1 ' + pt(x + w, y + r)
                + 'V' + n2(y + h - r) + 'A' + n2(r) + ' ' + n2(r) + ' 0 0 1 ' + pt(x + w - r, y + h)
                + 'H' + n2(x + r) + 'A' + n2(r) + ' ' + n2(r) + ' 0 0 1 ' + pt(x, y + h - r)
                + 'V' + n2(y + r) + 'A' + n2(r) + ' ' + n2(r) + ' 0 0 1 ' + pt(x + r, y) + 'Z';
        }

        function ellipseD(cx, cy, rx, ry) {
            return 'M' + pt(cx - rx, cy) + 'A' + n2(rx) + ' ' + n2(ry) + ' 0 1 0 ' + pt(cx + rx, cy)
                + 'A' + n2(rx) + ' ' + n2(ry) + ' 0 1 0 ' + pt(cx - rx, cy) + 'Z';
        }

        // A star of n points between two radii, its first point at angle a0.
        function starD(cx, cy, ro, ri, n, a0) {
            var d = '', i, a, r;

            for (i = 0; i < n * 2; i++) {
                a = a0 + i * Math.PI / n;
                r = (i % 2) ? ri : ro;
                d += (i ? 'L' : 'M') + pt(cx + r * Math.cos(a), cy + r * Math.sin(a));
            }

            return d + 'Z';
        }

        // The built-in stickers, in the panel's order: label is the string
        // key of a translated label, or '' for none; fill and
        // ink are the sticker's and its label's colours; w and h its size in
        // hundredths of the picture's shorter side.
        var STICKERS = [
            { kind: 'burst', label: 'stickerPercent', fill: '#e53935', ink: '#ffffff', w: 16, h: 16 },
            { kind: 'pill', label: 'stickerNew', fill: '#1e88e5', ink: '#ffffff', w: 18, h: 7 },
            { kind: 'tag', label: 'stickerSale', fill: '#fb8c00', ink: '#1a1c1e', w: 22, h: 7.5 },
            { kind: 'stamp', label: 'stickerSold', fill: '#c62828', ink: '#c62828', w: 24, h: 8.5 },
            { kind: 'bubble', label: 'stickerHello', fill: '#ffffff', ink: '#1a1c1e', w: 24, h: 13 },
            { kind: 'check', label: '', fill: '#43a047', ink: '#ffffff', w: 9, h: 9 },
            { kind: 'star', label: '', fill: '#fdd835', ink: '#1a1c1e', w: 10, h: 10 },
            { kind: 'heart', label: '', fill: '#e53935', ink: '#ffffff', w: 10, h: 9 }
        ];

        // A sticker layer's drawing in its own box (before its angle):
        //   d        the filled outline (evenodd: a hole, the tag's eyelet)
        //   hd       a second path: the stamp's inner ring, the check's tick
        //   outline  true: d and hd are stroked in the sticker's colour, not
        //            filled (a stamp)
        //   tick     the stroke width of the check's tick, in hd
        //   lb       the box the label is written in, or null
        function stickerShape(l) {
            var x = l.x, y = l.y, w = l.w, h = l.h, cx = x + w / 2, cy = y + h / 2, m = Math.min(w, h), bh;

            switch (l.kind) {
            case 'burst':
                return { d: starD(cx, cy, m / 2, m / 2 * 0.84, 16, -Math.PI / 2), lb: { x: cx - m / 2, y: cy - m / 2, w: m, h: m } };
            case 'pill':
                return { d: rectD(x, y, w, h, h / 2), lb: { x: x, y: y, w: w, h: h } };
            case 'tag':
                return {
                    d: 'M' + pt(x, cy) + 'L' + pt(x + w * 0.2, y) + 'H' + n2(x + w) + 'V' + n2(y + h) + 'H' + n2(x + w * 0.2) + 'Z'
                        + ellipseD(x + w * 0.16, cy, h * 0.11, h * 0.11),
                    evenodd: true,
                    lb: { x: x + w * 0.24, y: y, w: w * 0.74, h: h }
                };
            case 'stamp':
                return {
                    d: rectD(x + h * 0.03, y + h * 0.03, w - h * 0.06, h - h * 0.06, h * 0.14),
                    hd: rectD(x + h * 0.12, y + h * 0.12, w - h * 0.24, h - h * 0.24, h * 0.08),
                    outline: true,
                    lb: { x: x, y: y, w: w, h: h }
                };
            case 'bubble':
                bh = h * 0.8;

                return {
                    d: rectD(x, y, w, bh, bh * 0.22) + 'M' + pt(x + w * 0.18, y + bh - 1) + 'L' + pt(x + w * 0.12, y + h) + 'L' + pt(x + w * 0.36, y + bh - 1) + 'Z',
                    lb: { x: x, y: y, w: w, h: bh }
                };
            case 'check':
                return {
                    d: ellipseD(cx, cy, w / 2, h / 2),
                    hd: 'M' + pt(x + w * 0.28, y + h * 0.53) + 'L' + pt(x + w * 0.44, y + h * 0.68) + 'L' + pt(x + w * 0.73, y + h * 0.36),
                    tick: m * 0.1,
                    lb: null
                };
            case 'star':
                return { d: starD(cx, cy + m * 0.04, m / 2, m / 2 * 0.45, 5, -Math.PI / 2), lb: null };
            case 'heart':
                return {
                    d: 'M' + pt(cx, y + h * 0.92)
                        + 'C' + pt(x + w * 0.08, y + h * 0.62) + ' ' + pt(x, y + h * 0.22) + ' ' + pt(x + w * 0.27, y + h * 0.1)
                        + 'C' + pt(x + w * 0.42, y + h * 0.05) + ' ' + pt(cx, y + h * 0.18) + ' ' + pt(cx, y + h * 0.3)
                        + 'C' + pt(cx, y + h * 0.18) + ' ' + pt(x + w * 0.58, y + h * 0.05) + ' ' + pt(x + w * 0.73, y + h * 0.1)
                        + 'C' + pt(x + w, y + h * 0.22) + ' ' + pt(x + w * 0.92, y + h * 0.62) + ' ' + pt(cx, y + h * 0.92) + 'Z',
                    lb: null
                };
            default:
                return { d: rectD(x, y, w, h, 0), lb: null };
            }
        }

        // The label's font in its box: em is the font's width of one
        // character in ems (measured by the browser), chars the label's
        // length. The height bounds a short label, the width a long one.
        function stickerFont(kind, lb, em, chars) {
            var len = Math.max(1, chars || 0), per = Math.max(0.2, em || 0.5);

            if (kind === 'bubble') {
                return { weight: 700, size: Math.max(1, Math.min(lb.h * 0.36, (lb.w * 0.86) / (len * per))) };
            }

            var f = (kind === 'burst') ? 0.46 : 0.56, room = (kind === 'burst') ? 0.66 : 0.84;

            return { weight: 400, size: Math.max(1, Math.min(lb.h * f, (lb.w * room) / (len * per))) };
        }

        var FRAMES = ['none', 'line', 'thick', 'polaroid', 'corners'];

        // A frame over the box of the saved picture (the crop box in the
        // rotated space): an even-odd ring filled in the frame's colour, on
        // the picture's own edge, so the saved size stays. width (1-10) sets
        // how wide it is, in parts of the shorter side. band: the ring's
        // width; pads: a polaroid's sides; null for no frame.
        function frameShape(frame, box) {
            if (!frame || !frame.kind || (frame.kind === 'none') || (FRAMES.indexOf(frame.kind) < 0)) {
                return null;
            }

            var x = box.x, y = box.y, w = box.w, h = box.h, m = Math.min(w, h), k = clamp(Number(frame.width) || 4, 1, 10);
            var outer = rectD(x, y, w, h, 0), b, p, ins, len, d, s;

            if (frame.kind === 'line' || frame.kind === 'thick') {
                b = Math.min(m / 4, Math.max(1, m * k * ((frame.kind === 'line') ? 0.002 : 0.008)));

                return { d: outer + rectD(x + b, y + b, w - 2 * b, h - 2 * b, 0), band: b };
            }

            if (frame.kind === 'polaroid') {
                s = m * (0.03 + k * 0.004);
                p = { l: s, r: s, t: s, b: Math.min(h / 3, s * 3.8) };

                return { d: outer + rectD(x + p.l, y + p.t, w - p.l - p.r, h - p.t - p.b, 0), band: s, pads: p };
            }

            // Corners: four L marks inset from the edge.
            ins = m * 0.04;
            len = m * 0.12;
            b = Math.max(1, m * k * 0.0035);
            d = '';
            [[x + ins, y + ins, 1, 1], [x + w - ins, y + ins, -1, 1], [x + w - ins, y + h - ins, -1, -1], [x + ins, y + h - ins, 1, -1]].forEach(function (c) {
                var cx = c[0], cy = c[1], sx = c[2], sy = c[3];

                d += 'M' + pt(cx, cy) + 'H' + n2(cx + sx * len) + 'V' + n2(cy + sy * b) + 'H' + n2(cx + sx * b)
                    + 'V' + n2(cy + sy * len) + 'H' + n2(cx) + 'Z';
            });

            return { d: d, band: b };
        }

        return { STICKERS: STICKERS, stickerShape: stickerShape, stickerFont: stickerFont, FRAMES: FRAMES, frameShape: frameShape };
    }());

    // -- redaction (pg_image_editor_redact.js) --

    var REDACT = {
        REDACT_MODES: ['pixel', 'blur', 'solid'],

        // The block of a pixelation and the radius (sigma) of a blur in the
        // turned picture's units: shares of its longer side
        // (pg_image_edit_redact_sizes() scales them to the output).
        redactSizes: function (strength, spaceMax) {
            return {
                block: Math.max(4, Math.round(strength / 100 * 0.035 * spaceMax)),
                sigma: Math.max(2, strength / 100 * 0.02 * spaceMax)
            };
        },

        // A brush area from the points it passed: the pen's box and trace,
        // with its width.
        brushLayer: function (pts, size) {
            var geo = penLayer(pts);

            geo.shape = 'brush';
            geo.size = size;

            return geo;
        },

        // The brush's points in the turned space, its box turned and mirrored
        // as a pen stroke's is.
        brushPoints: function (l) {
            var m = mul(translate(l.x + l.w / 2, l.y + l.h / 2), mul(rotate(l.rot || 0), translate(-l.w / 2, -l.h / 2)));

            return (l.trace || []).map(function (p) { return apply(m, p[0] * l.w, p[1] * l.h); });
        },

        // How far an area's soft edge reaches past its outline, in the
        // turned space's units: three sigma of a feather's blur (of half
        // the feather), and twice the radius of a subject's soft edge (the
        // guided filter averages twice; matteMask() works in whole pixels,
        // at least one). k is the mask's pixels per unit.
        redactGrow: function (l, k) {
            if (l.shape !== 'area') {
                return 0;
            }

            k = k || 1;

            return (l.feather ? 1.5 * l.feather : 0) + (l.matte ? 2 * Math.max(1, Math.round(l.matte * k)) / k : 0);
        },

        // The output pixels an area covers: its corners (a brush grown by
        // half its width) carried by the crop box to w x h, whole pixels,
        // inside the output; null when it lies outside.
        redactRegion: function (l, box, w, h) {
            var sx = w / box.w, sy = h / box.h, grow = (l.shape === 'brush') ? (l.size || 0) / 2 : REDACT.redactGrow(l, Math.min(sx, sy));
            var pts = (l.shape === 'brush') ? REDACT.brushPoints(l) : corners(l);
            var xs = pts.map(function (p) { return p[0]; }), ys = pts.map(function (p) { return p[1]; });
            var x0 = Math.max(0, Math.floor((Math.min.apply(null, xs) - grow - box.x) * sx));
            var y0 = Math.max(0, Math.floor((Math.min.apply(null, ys) - grow - box.y) * sy));
            var x1 = Math.min(w, Math.ceil((Math.max.apply(null, xs) + grow - box.x) * sx));
            var y1 = Math.min(h, Math.ceil((Math.max.apply(null, ys) + grow - box.y) * sy));

            return ((x1 > x0) && (y1 > y0)) ? { x: x0, y: y0, w: x1 - x0, h: y1 - y0 } : null;
        }
    };

    // -- versions (pg_image_editor_versions.js) --

    var VERSIONS = {
        // A label with its number: 'Version {n}'.
        versionText: function (label, n) {
            return String(label).replace('{n}', String(n));
        },

        // The string key of a version's kind (the server's entry.kind).
        versionKindKey: function (kind) {
            return { original: 'versionOriginal', restored: 'versionRestored', redacted: 'versionRedacted' }[kind] || 'versionSaved';
        },

        // When and by whom: the server leaves user '' for the one asking.
        versionLine: function (entry, you) {
            return entry.when + ' · ' + (entry.user || you);
        },

        // A canvas's saved document (an artboard, no picture) as the editor
        // opens it again, or null when it is none.
        canvasOpenDoc: function (doc) {
            if (!doc || (typeof doc !== 'object') || (doc.v !== 1) || doc.source || !doc.artboard || (typeof doc.artboard !== 'object')
                || !doc.geometry || (typeof doc.geometry !== 'object')) {
                return null;
            }

            var next = clone(doc);

            next.source = null;
            next.artboard.width = boardSide(next.artboard.width);
            next.artboard.height = boardSide(next.artboard.height);
            next.artboard.background = (typeof next.artboard.background === 'string') ? next.artboard.background : '#ffffff';
            next.adjust = (next.adjust && (typeof next.adjust === 'object') && !Array.isArray(next.adjust)) ? next.adjust : {};
            next.layers = Array.isArray(next.layers) ? next.layers : [];
            next.filter = next.filter || 'none';
            next.frame = (next.frame === undefined) ? null : next.frame;

            // Scenes only with the open one among them (sceneList()).
            if (!Array.isArray(next.scenes) || (next.scenes.length < 2) || (sceneIndex(next) < 0)) {
                delete next.scenes;
                delete next.scene;
            }

            return next;
        },

        // The newest save's document as the editor opens it on the version
        // it was drawn on: this file's id, no base (the save request names
        // it), or null when it is no picture's document.
        versionOpenDoc: function (doc, fileId) {
            if (!doc || (typeof doc !== 'object') || (doc.v !== 1) || !doc.source || (typeof doc.source !== 'object') || !doc.geometry || doc.artboard) {
                return null;
            }

            var next = clone(doc);

            delete next.source.base;
            next.source.fileId = Number(fileId) || 0;
            next.adjust = (next.adjust && (typeof next.adjust === 'object') && !Array.isArray(next.adjust)) ? next.adjust : {};
            next.layers = Array.isArray(next.layers) ? next.layers : [];
            next.filter = next.filter || 'none';
            next.frame = (next.frame === undefined) ? null : next.frame;

            return next;
        }
    };

    // -- canvas and artboard (pg_image_editor_artboard.js) --

    // The New image dialog's sizes and the artboard tool's preset chips;
    // custom takes the width and height typed in.
    var BOARD_PRESETS = [['presentation', 1920, 1080], ['square', 1080, 1080], ['portrait', 1080, 1350], ['story', 1080, 1920], ['share', 1200, 630], ['banner', 1920, 600]];

    // The New image dialog's backgrounds.
    var BOARD_BACKGROUNDS = [['#ffffff', 'colorWhite'], ['transparent', 'colorTransparent'], ['#000000', 'colorBlack'], ['#e3f2fd', 'boardLightBlue']];

    function boardSide(v) {
        return Math.round(clamp(Number(v) || 0, SIZE_MIN, SIZE_MAX));
    }

    // The preset of a size, else 'custom'.
    function boardPreset(w, h) {
        for (var i = 0; i < BOARD_PRESETS.length; i++) {
            if ((BOARD_PRESETS[i][1] === w) && (BOARD_PRESETS[i][2] === h)) {
                return BOARD_PRESETS[i][0];
            }
        }

        return 'custom';
    }

    // How a blank canvas starts: the New image dialog's title and chosen
    // size, the canvas's name (label keys) and whether the scene strip opens
    // unfolded. A presentation (the open option) is the 16:9 size under its
    // own title and name; any other blank canvas keeps the size it opened at.
    function blankStart(presentation, w, h) {
        if (presentation) {
            return { title: 'newPresentation', name: 'presentationName', preset: 'presentation', scenesOpen: true };
        }

        return { title: 'newImage', name: 'newImage', preset: boardPreset(w, h), scenesOpen: false };
    }

    // The board of size w, h dragged by handle h (nw, n, ne, e, se, s, sw, w)
    // by dx, dy document units: the new board in the old one's units (x, y
    // its top left). keep holds the ratio, from a corner or an edge (the
    // other side grows around its middle); centre moves the opposite side the
    // other way. No side under SIZE_MIN or over SIZE_MAX.
    function boardDrag(w, h, handle, dx, dy, keep, centre) {
        var sx = 0, sy = 0, f = centre ? 2 : 1;

        if (handle.indexOf('w') >= 0) { sx = -1; }
        if (handle.indexOf('e') >= 0) { sx = 1; }
        if (handle.indexOf('n') >= 0) { sy = -1; }
        if (handle.indexOf('s') >= 0) { sy = 1; }

        var nw = sx ? clamp(w + sx * dx * f, SIZE_MIN, SIZE_MAX) : w, nh = sy ? clamp(h + sy * dy * f, SIZE_MIN, SIZE_MAX) : h;

        if (keep) {
            var k = (sx && sy) ? Math.max(nw / w, nh / h) : (sx ? nw / w : nh / h);

            k = clamp(k, Math.max(SIZE_MIN / w, SIZE_MIN / h), Math.min(SIZE_MAX / w, SIZE_MAX / h));
            nw = w * k;
            nh = h * k;
        }

        // The side that stays: the opposite one; with centre, or for a side
        // the handle does not move (it changes only to keep the ratio), the
        // middle.
        return {
            x: (centre || !sx) ? (w - nw) / 2 : ((sx < 0) ? w - nw : 0),
            y: (centre || !sy) ? (h - nh) / 2 : ((sy < 0) ? h - nh : 0),
            w: nw,
            h: nh
        };
    }

    // A board of size w, h placed on the old one (w0, h0) by an anchor (ax,
    // ay: 0 left or top, 0.5 the middle, 1 right or bottom).
    function boardAnchored(w0, h0, w, h, ax, ay) {
        w = boardSide(w);
        h = boardSide(h);

        return { x: (w0 - w) * ax, y: (h0 - h) * ay, w: w, h: h };
    }

    // The board around layers (the visible ones), in whole pixels; null
    // when there are none.
    function boardAround(layers) {
        var b = bounds(layers.filter(function (l) { return !l.hidden; }));

        if (!b) {
            return null;
        }

        var x = Math.floor(b.x), y = Math.floor(b.y);

        return { x: x, y: y, w: Math.ceil(b.x + b.w) - x, h: Math.ceil(b.y + b.h) - y };
    }

    // doc with its artboard moved to r (in the old board's units): the size
    // in whole pixels and every layer moved the other way, so the artwork
    // stays where it is on the board's old frame.
    function applyBoard(doc, r) {
        var d = clone(doc), dx = Math.round(r.x), dy = Math.round(r.y);

        d.artboard.width = boardSide(r.w);
        d.artboard.height = boardSide(r.h);

        if (dx || dy) {
            d.layers = d.layers.map(function (l) { return mapLayer(l, function (x, y) { return [x - dx, y - dy]; }); });
        }

        return d;
    }

    // -- a picture's canvas --

    // doc.canvas on a picture: { l, t, r, b, background }, how far the
    // canvas reaches past each side of the crop box (below 0 trims it), in
    // the rotated space's units; null when the canvas is the crop box. What
    // the picture does not cover takes the background.
    function canvasBox(doc) {
        var c = pictureBox(doc), m = doc.canvas;

        return m ? { x: c.x - m.l, y: c.y - m.t, w: c.w + m.l + m.r, h: c.h + m.t + m.b } : c;
    }

    // Frames that may lie outside the picture, growing the canvas:
    // [band in parts of the shorter side (per width step, plus a base), left,
    // right, top and bottom in bands] as frameShape() draws them inward.
    var FRAME_OUT = { line: [0.002, 0, 1, 1, 1, 1], thick: [0.008, 0, 1, 1, 1, 1], polaroid: [0.004, 0.03, 1, 1, 1, 3.8] };

    function frameOutward(frame) {
        return !!frame && !!frame.outside && FRAME_OUT.hasOwnProperty(frame.kind);
    }

    // The sides an outward frame adds around box: the grown box is one whose
    // inward frame (frameShape()) has box as its hole. The band is a part c of
    // the grown box's shorter side, so with W = w + (l + r) * band it is
    // c * w / (1 - c * (l + r)) for the width, the same for the height, and
    // the smaller of the two.
    function framePads(frame, box) {
        var f = FRAME_OUT[frame.kind], c = f[1] + f[0] * clamp(Number(frame.width) || 4, 1, 10);
        var band = Math.min(c * box.w / (1 - c * (f[2] + f[3])), c * box.h / (1 - c * (f[4] + f[5])));

        return { l: band * f[2], r: band * f[3], t: band * f[4], b: band * f[5] };
    }

    // The box a save draws, in the rotated space: an artboard's board, else
    // the picture's canvas grown by an outward frame.
    function saveBox(doc) {
        if (doc.artboard) {
            return { x: 0, y: 0, w: doc.artboard.width, h: doc.artboard.height };
        }

        var box = canvasBox(doc), p;

        if (frameOutward(doc.frame)) {
            p = framePads(doc.frame, box);
            box = { x: box.x - p.l, y: box.y - p.t, w: box.w + p.l + p.r, h: box.h + p.t + p.b };
        }

        return box;
    }

    // Where a picture's save lays it: the canvas in whole pixels of the
    // output (w, h), the picture's top left on it (x, y) and the fill; null
    // when the canvas is the picture's own. The server's extend step
    // (pg_image_edit_extend()).
    function saveLayout(doc) {
        if (doc.artboard || (!doc.canvas && !frameOutward(doc.frame))) {
            return null;
        }

        var b = saveBox(doc), c = cropBox(doc), p = pictureBox(doc), out = outputSize(doc), sx = out.w / c.w, sy = out.h / c.h;
        var fill = doc.canvas ? doc.canvas.background : doc.frame.color;
        var r = {
            w: Math.round(clamp(b.w * sx, 1, SIZE_MAX)), h: Math.round(clamp(b.h * sy, 1, SIZE_MAX)),
            x: Math.round((p.x - b.x) * sx), y: Math.round((p.y - b.y) * sy),
            fill: /^#[0-9a-f]{6}$/i.test(fill || '') ? fill : 'transparent'
        };

        // A picture resized on its canvas is laid at that size (pw, ph).
        if (picturePlace(doc).k !== 1) {
            r.pw = Math.round(clamp(p.w * sx, 1, SIZE_MAX));
            r.ph = Math.round(clamp(p.h * sy, 1, SIZE_MAX));
        }

        return r;
    }

    // The crop shape over box as an SVG path: the box, the box with rounded
    // corners (12 % of the shorter side, as the save cuts them) or the
    // ellipse in it. On a canvas that reaches past the picture the shape
    // cuts the picture only: the stage's mat leaves this hole.
    function cropShapePath(box, shape) {
        var x = box.x, y = box.y, w = box.w, h = box.h, rx = w / 2, ry = h / 2, r;

        if (shape === 'circle') {
            return 'M' + x + ' ' + (y + ry) + 'a' + rx + ' ' + ry + ' 0 1 0 ' + w + ' 0a' + rx + ' ' + ry + ' 0 1 0 ' + (-w) + ' 0Z';
        }

        if (shape === 'rounded') {
            r = Math.min(w, h) * 0.12;

            return 'M' + (x + r) + ' ' + y + 'H' + (x + w - r) + 'A' + r + ' ' + r + ' 0 0 1 ' + (x + w) + ' ' + (y + r)
                + 'V' + (y + h - r) + 'A' + r + ' ' + r + ' 0 0 1 ' + (x + w - r) + ' ' + (y + h)
                + 'H' + (x + r) + 'A' + r + ' ' + r + ' 0 0 1 ' + x + ' ' + (y + h - r)
                + 'V' + (y + r) + 'A' + r + ' ' + r + ' 0 0 1 ' + (x + r) + ' ' + y + 'Z';
        }

        return 'M' + x + ' ' + y + 'H' + (x + w) + 'V' + (y + h) + 'H' + x + 'Z';
    }

    // The size a save writes.
    function saveSize(doc) {
        var l = saveLayout(doc);

        return doc.artboard ? { w: doc.artboard.width, h: doc.artboard.height } : (l ? { w: l.w, h: l.h } : outputSize(doc));
    }

    // doc with its picture's canvas moved to r (in the canvas box's units,
    // as boardDrag() gives it): whole units on each side, at least SIZE_MIN
    // and at most SIZE_MAX across. The layers stay: they lie in the rotated
    // space, not on the canvas. A canvas back on the picture with a white
    // background and no place of the picture is none.
    function applyCanvas(doc, r) {
        var d = clone(doc), b = canvasBox(doc);
        var x = b.x + Math.round(r.x), y = b.y + Math.round(r.y), w = boardSide(r.w), h = boardSide(r.h);

        d.canvas = canvasAround(doc, { x: x, y: y, w: w, h: h });

        return d;
    }

    // doc.canvas holding the canvas box b around the picture's place.
    function canvasAround(doc, b) {
        var c = pictureBox(doc), m = { l: c.x - b.x, t: c.y - b.y, r: b.x + b.w - c.x - c.w, b: b.y + b.h - c.y - c.h, background: doc.canvas ? doc.canvas.background : '#ffffff' };

        ['l', 't', 'r', 'b'].forEach(function (k) { m[k] = Math.round(m[k] * 1000) / 1000; });

        if (doc.canvas && doc.canvas.picture) {
            m.picture = clone(doc.canvas.picture);
        }

        return (!m.l && !m.t && !m.r && !m.b && (m.background === '#ffffff') && !m.picture) ? null : m;
    }

    // -- the picture as the bottom layer --

    // doc.canvas.picture = { x, y, k, locked }: the picture on its canvas,
    // the crop box scaled by k and moved by x, y in the rotated space's
    // units (the layers'); without it the picture lies on its crop box.
    // Unlocked (locked false) it is moved, resized and deleted like a layer.
    function picturePlace(doc) {
        var p = doc.canvas && doc.canvas.picture;

        return p ? { x: Number(p.x) || 0, y: Number(p.y) || 0, k: Number(p.k) || 1, locked: p.locked !== false } : { x: 0, y: 0, k: 1, locked: true };
    }

    // From the crop box's space to the canvas: the picture's place.
    function placeMatrix(doc) {
        var p = picturePlace(doc);

        return mul(translate(p.x, p.y), scale(p.k));
    }

    // The picture's box on its canvas, in the layers' units.
    function pictureBox(doc) {
        var c = cropBox(doc), p = picturePlace(doc);

        return { x: c.x * p.k + p.x, y: c.y * p.k + p.y, w: c.w * p.k, h: c.h * p.k };
    }

    // From the picture's pixels to the canvas.
    function placedMatrix(doc) {
        return mul(placeMatrix(doc), pictureMatrix(doc));
    }

    // Whether the picture is unlocked: a photo whose canvas lets it move.
    function pictureFree(doc) {
        return !!doc.source && !doc.artboard && !picturePlace(doc).locked;
    }

    // The canvas of before kept around the picture of doc, in place: after a
    // crop, a turn or a move of a placed picture the canvas stays.
    function keepCanvas(before, doc) {
        if (!doc.canvas || !doc.canvas.picture || doc.artboard || !before.source || sameDocument(pictureBox(before), pictureBox(doc))) {
            return doc;
        }

        doc.canvas = canvasAround(doc, canvasBox(before));

        return doc;
    }

    // doc with its picture unlocked (a canvas made on the picture when it
    // had none) or locked again where it is.
    function lockPicture(doc, locked) {
        var d = clone(doc);

        d.canvas = d.canvas || { l: 0, t: 0, r: 0, b: 0, background: '#ffffff' };
        d.canvas.picture = d.canvas.picture || { x: 0, y: 0, k: 1 };
        d.canvas.picture.locked = !!locked;

        return d;
    }

    // doc with its picture placed on box r (the layers' units, its width
    // sets the scale, the ratio kept): the canvas and the layers stay, the
    // redaction areas, which belong to the picture's pixels, go with it.
    function placePicture(doc, r) {
        var d = clone(doc), c = cropBox(doc), p0 = picturePlace(doc), b = canvasBox(doc);
        var k = clamp(r.w / c.w, 1 / c.w, SIZE_MAX / c.w), w = c.w * k, h = c.h * k;

        // Some of it stays on the canvas, as the save's extend step asks.
        var x = clamp(r.x, b.x + 1 - w, b.x + b.w - 1), y = clamp(r.y, b.y + 1 - h, b.y + b.h - 1);
        var place = { x: Math.round((x - c.x * k) * 1000) / 1000, y: Math.round((y - c.y * k) * 1000) / 1000, k: Math.round(k * 1e6) / 1e6, locked: p0.locked };

        d.canvas = d.canvas || { l: 0, t: 0, r: 0, b: 0, background: '#ffffff' };
        d.canvas.picture = place;

        var mv = mul(placeMatrix(d), inv(placeMatrix(doc))), s = place.k / p0.k;

        d.layers = d.layers.map(function (l) {
            if ((l.type !== 'redact') && !pictureArea(l)) {
                return l;
            }

            var n = mapLayer(l, function (x, y) { return apply(mv, x, y); }), cx = n.x + n.w / 2, cy = n.y + n.h / 2;

            n.w *= s;
            n.h *= s;
            n.x = cx - n.w / 2;
            n.y = cy - n.h / 2;

            ['size', 'feather', 'matte'].forEach(function (f) {
                if (n[f]) {
                    n[f] *= s;
                }
            });

            return n;
        });

        return keepCanvas(doc, d);
    }

    // An erased (see-through) or adjusted area made with Select area is the
    // picture's own, as a redaction area is: it moves, scales and goes with
    // the picture, takes no press on the stage and never moves on its own,
    // so a cut leaves the cut-out and the picture with its hole.
    function pictureArea(l) {
        return !!l && ((l.type === 'erase') || (l.type === 'adjust'));
    }

    // doc without its picture: the canvas with its fill and the layers
    // become an artboard of the canvas's size (in the layers' units), the
    // layers moved onto it; the picture's own (redaction, erased and
    // adjusted areas, adjustments, an outward frame) go with the picture.
    function dropPicture(doc) {
        var d = clone(doc), b = canvasBox(doc), dx = b.x, dy = b.y, bg = doc.canvas ? doc.canvas.background : '#ffffff';

        d.artboard = { width: boardSide(b.w), height: boardSide(b.h), background: (typeof bg === 'string') ? bg : '#ffffff' };
        d.source = null;
        d.canvas = null;
        d.geometry = { rot: 0, flipX: false, flipY: false, straighten: 0, crop: null, cropShape: 'rect', output: null };
        d.adjust = {};
        d.filter = 'none';

        if (d.frame) {
            delete d.frame.outside;
        }

        d.layers = d.layers.filter(function (l) { return (l.type !== 'redact') && !pictureArea(l); }).map(function (l) {
            return mapLayer(l, function (x, y) { return [x - dx, y - dy]; });
        });

        return d;
    }

    // Convert to a layer: the photo's document as an artboard of its canvas
    // (dropPicture()) with src, the picture as the server drew it (crop,
    // turns, colour, erased and adjusted areas and redaction in its pixels),
    // as a picture layer at the bottom where the picture lay, so other
    // layers can go under it. The selection, made on the picture, goes.
    function pictureLayer(doc, src, fileName) {
        var b = canvasBox(doc), p = pictureBox(doc), d = dropPicture(doc);
        var l = { type: 'image', src: src, fileName: fileName, x: p.x - b.x, y: p.y - b.y, w: p.w, h: p.h, rot: 0, opacity: 1 };

        // An id none of the photo's layers had: after an undo the selection
        // kept by id must not land on an area the drawn picture took in.
        l.id = newId({ layers: doc.layers.concat(d.layers) });
        d.layers.unshift(l);
        delete d.selection;

        return d;
    }

    // A canvas in another language: the smallest share of the source's text
    // size a translation is drawn at, for a text up to LANGUAGE_FLOOR_SMALL
    // of the picture's shorter side; from LANGUAGE_FLOOR_LARGE of it a text
    // may shrink to LANGUAGE_FLOOR_MIN, on a straight line between.
    var LANGUAGE_FLOOR = 0.7, LANGUAGE_FLOOR_MIN = 0.5, LANGUAGE_FLOOR_SMALL = 0.04, LANGUAGE_FLOOR_LARGE = 0.08;

    // The floor of a text of size px on a picture whose shorter side is
    // side px, rounded to four places; LANGUAGE_FLOOR without either.
    function languageFloor(size, side) {
        size = Number(size) || 0;
        side = Number(side) || 0;

        if ((size <= 0) || (side <= 0)) {
            return LANGUAGE_FLOOR;
        }

        var t = (size / side - LANGUAGE_FLOOR_SMALL) / (LANGUAGE_FLOOR_LARGE - LANGUAGE_FLOOR_SMALL);

        t = Math.max(0, Math.min(1, t));

        return Math.round((LANGUAGE_FLOOR - (LANGUAGE_FLOOR - LANGUAGE_FLOOR_MIN) * t) * 10000) / 10000;
    }

    // How much a translated text (w1 x h1 at the source's size) shrinks to
    // fit the source's box (w0 x h0): never grown, never under the floor of
    // the source's size on the picture's shorter side (languageFloor());
    // mark when it still does not fit there.
    // With a room (roomW x roomH, languageRoom() less what the layout and
    // the box differ by) the text first grows into it: it shrinks only past
    // the room, never under the old rule's size, as the room holds the box.
    function languageFit(w0, h0, w1, h1, size, side, roomW, roomH) {
        var scale = 1, floor = languageFloor(size, side);

        w0 = Math.max(Number(w0) || 0, Number(roomW) || 0);
        h0 = Math.max(Number(h0) || 0, Number(roomH) || 0);

        if ((w0 > 0) && (w1 > w0)) {
            scale = Math.min(scale, w0 / w1);
        }

        if ((h0 > 0) && (h1 > h0)) {
            scale = Math.min(scale, h0 / h1);
        }

        if (scale < floor - 1e-9) {
            return { scale: floor, mark: true };
        }

        return { scale: Math.round(scale * 10000) / 10000, mark: false };
    }

    // A line of more words than this is not broken (the balanced break
    // measures every run of its pieces), nor one of more pieces than
    // LANGUAGE_WRAP_PIECES (a CJK or Thai line has a piece a character).
    var LANGUAGE_WRAP_WORDS = 40;
    var LANGUAGE_WRAP_PIECES = 80;

    // A code point written without spaces and broken between any two
    // characters: CJK ideographs, kana, Bopomofo, CJK symbols and
    // punctuation, fullwidth forms. Hangul is written with spaces.
    function wrapCjk(c) {
        return ((c >= 0x2E80) && (c <= 0x2FDF)) || ((c >= 0x3000) && (c <= 0x312F))
            || ((c >= 0x31F0) && (c <= 0x9FFF)) || ((c >= 0xF900) && (c <= 0xFAFF))
            || ((c >= 0xFE30) && (c <= 0xFE4F)) || ((c >= 0xFF00) && (c <= 0xFFEF))
            || ((c >= 0x20000) && (c <= 0x3FFFF));
    }

    // Characters a line never starts with (closing marks, small kana,
    // the prolonged sound mark) and never ends with (opening marks).
    var WRAP_NO_START = ')]},.:;!?%\u2019\u201D\u2010\u2013\u2014\u2026\u3001\u3002\u3005\u3009\u300B\u300D\u300F\u3011\u3015\u3017\u3019\u301C\u301F\u303B'
        + '\u3041\u3043\u3045\u3047\u3049\u3063\u3083\u3085\u3087\u308E\u3095\u3096\u309B\u309C\u309D\u309E'
        + '\u30A1\u30A3\u30A5\u30A7\u30A9\u30C3\u30E3\u30E5\u30E7\u30EE\u30F5\u30F6\u30FB\u30FC\u30FD\u30FE'
        + '\uFF01\uFF05\uFF09\uFF0C\uFF0E\uFF1A\uFF1B\uFF1F\uFF3D\uFF5D\uFF5E\uFF60\uFF61\uFF63\uFF64\uFF65';
    var WRAP_NO_END = '([{\u2018\u201C\u3008\u300A\u300C\u300E\u3010\u3014\u3016\u3018\u301D\uFF08\uFF3B\uFF5B\uFF5F\uFF62';

    // Whether a line without spaces may break between the characters a
    // and b: next to a CJK character, or where a Thai word ends (thai: a
    // word boundary of wrapThai() lies between them), and never before a
    // closing mark or after an opening one. Twin of
    // pg_picture_tr_wrap_break().
    function wrapBreak(a, b, thai) {
        if ((WRAP_NO_START.indexOf(b) >= 0) || (WRAP_NO_END.indexOf(a) >= 0)) {
            return false;
        }

        return wrapCjk(a.codePointAt(0)) || wrapCjk(b.codePointAt(0)) || !!thai;
    }

    // Thai is written without spaces between words and broken only where
    // a word ends, which takes a dictionary: the ICU word boundaries
    // (Intl.Segmenter here, IntlBreakIterator on the server). Without one
    // a Thai word is not broken.
    var wrapThaiSegmenter;

    // The character indexes of a word at which a Thai word ends inside it
    // (a set), null for a word without Thai or with no segmenter. Twin of
    // pg_picture_tr_wrap_thai().
    function wrapThai(word, chars) {
        if (!/[\u0E01-\u0E5B]/.test(word)) {
            return null;
        }

        if (wrapThaiSegmenter === undefined) {
            try {
                wrapThaiSegmenter = ((typeof Intl === 'object') && Intl.Segmenter) ? new Intl.Segmenter('th', { granularity: 'word' }) : null;
            } catch (e) {
                wrapThaiSegmenter = null;
            }
        }

        if (!wrapThaiSegmenter) {
            return null;
        }

        var units = {}, at = 0, out = {};

        chars.forEach(function (c, i) {
            units[at] = i;
            at += c.length;
        });

        for (var it = wrapThaiSegmenter.segment(word)[Symbol.iterator](), r = it.next(); !r.done; r = it.next()) {
            if (units.hasOwnProperty(r.value.index)) {
                out[units[r.value.index]] = true;
            }
        }

        return out;
    }

    // The pieces i to j of a line, each after its glue (' ' or '').
    function wrapJoin(w, i, j) {
        var out = w.pieces[i];

        for (var k = i + 1; k < j; k++) {
            out += w.glue[k] + w.pieces[k];
        }

        return out;
    }

    // The balanced breaks of a line's pieces (measure: a string's width):
    // best[k][j] the narrowest widest line of the first j pieces in k
    // lines, from[k][j] where its last line starts. Of two breaks as
    // narrow the later is kept, so the last line is the shorter.
    function wrapTable(w, measure) {
        var n = w.pieces.length, seen = {}, best = [null, []], from = [null, []];
        var seg = function (i, j) {
            var key = i + ':' + j;

            if (!seen.hasOwnProperty(key)) {
                seen[key] = Number(measure(wrapJoin(w, i, j))) || 0;
            }

            return seen[key];
        };

        for (var j = 1; j <= n; j++) {
            best[1][j] = seg(0, j);
            from[1][j] = 0;
        }

        for (var k = 2; k <= n; k++) {
            best[k] = [];
            from[k] = [];

            for (j = k; j <= n; j++) {
                for (var i = k - 1; i < j; i++) {
                    var v = Math.max(best[k - 1][i], seg(i, j));

                    if ((best[k][j] === undefined) || (v <= best[k][j])) {
                        best[k][j] = v;
                        from[k][j] = i;
                    }
                }
            }
        }

        return { n: n, best: best, from: from, w: w };
    }

    // The pieces of a line in k lines, as the table broke them.
    function wrapLines(t, k) {
        var out = [], j = t.n;

        for (; k >= 1; k--) {
            out.unshift(wrapJoin(t.w, t.from[k][j], j));
            j = t.from[k][j];
        }

        return out.join('\n');
    }

    // A line's pieces and the glue before each: its words (at spaces),
    // each cut where wrapBreak() allows (CJK, Thai words); null when it is not
    // broken (one piece, more than LANGUAGE_WRAP_WORDS words or
    // LANGUAGE_WRAP_PIECES pieces). Twin of pg_picture_tr_wrap_words().
    function wrapWords(line) {
        var words = line.split(' ').filter(function (w) { return w !== ''; });
        var out = { pieces: [], glue: [] };

        if (words.length > LANGUAGE_WRAP_WORDS) {
            return null;
        }

        words.forEach(function (word) {
            var chars = Array.from(word), thai = wrapThai(word, chars);

            out.pieces.push(chars[0]);
            out.glue.push(' ');

            for (var i = 1; i < chars.length; i++) {
                if (wrapBreak(chars[i - 1], chars[i], thai && thai[i])) {
                    out.pieces.push(chars[i]);
                    out.glue.push('');
                } else {
                    out.pieces[out.pieces.length - 1] += chars[i];
                }
            }
        });

        out.glue[0] = '';

        return ((out.pieces.length < 2) || (out.pieces.length > LANGUAGE_WRAP_PIECES)) ? null : out;
    }

    // A translated text wrapped to max (measure: a string's width): each
    // of its own lines wider than max is broken between words, and in CJK
    // and Thai between characters (wrapWords()), into the fewest lines
    // that fit, balanced (the narrowest widest line); a piece is never
    // broken, so a piece wider than max sets the width instead.
    // tables: a cache of wrapTable() by line. Twin of
    // pg_picture_tr_language_wrap().
    function languageWrap(text, max, measure, tables) {
        tables = tables || {};

        return String(text).split('\n').map(function (line) {
            var words = wrapWords(line);

            if (!words || ((Number(measure(line)) || 0) <= max + 1e-9)) {
                return line;
            }

            var t = tables.hasOwnProperty('=' + line) ? tables['=' + line] : (tables['=' + line] = wrapTable(words, measure));
            // Every piece on a line of its own: the widest piece.
            var limit = Math.max(max, t.best[t.n][t.n]);

            for (var k = 1; k < t.n; k++) {
                if (t.best[k][t.n] <= limit + 1e-9) {
                    return wrapLines(t, k);
                }
            }

            return wrapLines(t, t.n);
        }).join('\n');
    }

    // The wraps a translated text may be drawn in, the text as it is
    // first: its widest own line balanced in 2, 3 ... lines, each width
    // the whole text wrapped to by languageWrap(); each wrap once. Twin of
    // pg_picture_tr_language_wraps().
    function languageWraps(text, measure) {
        var out = [String(text)], tables = {}, widest = null, width = -1;

        String(text).split('\n').forEach(function (line) {
            var w = Number(measure(line)) || 0;

            if (w > width) {
                width = w;
                widest = line;
            }
        });

        var words = (widest === null) ? null : wrapWords(widest);

        if (!words) {
            return out;
        }

        var t = tables['=' + widest] = wrapTable(words, measure);

        for (var k = 2; k <= t.n; k++) {
            var next = languageWrap(text, t.best[k][t.n], measure, tables);

            if (out.indexOf(next) < 0) {
                out.push(next);
            }
        }

        return out;
    }

    // A layer's box as numbers (x, y, w, h, rot), null without one.
    function roomBox(l) {
        var keys = ['x', 'y', 'w', 'h'], b = { rot: Number(l && l.rot) || 0 };

        for (var i = 0; i < keys.length; i++) {
            var v = l ? l[keys[i]] : null;

            if ((typeof v !== 'number') && ((typeof v !== 'string') || (v.trim() === ''))) {
                return null;
            }

            b[keys[i]] = Number(v);

            if (!isFinite(b[keys[i]])) {
                return null;
            }
        }

        return ((b.w < 0) || (b.h < 0)) ? null : b;
    }

    // A box's corners turned by its angle around its middle, clockwise on
    // the screen from the top left.
    function roomCorners(b) {
        var a = b.rot * Math.PI / 180, cos = Math.cos(a), sin = Math.sin(a), cx = b.x + b.w / 2, cy = b.y + b.h / 2;

        return [[-1, -1], [1, -1], [1, 1], [-1, 1]].map(function (k) {
            var ox = k[0] * b.w / 2, oy = k[1] * b.h / 2;

            return [cx + ox * cos - oy * sin, cy + ox * sin + oy * cos];
        });
    }

    // Whether point p is inside the four corners q (on an edge counts).
    function roomInside(q, p) {
        for (var k = 0; k < 4; k++) {
            var a = q[k], b = q[(k + 1) % 4], dx = b[0] - a[0], dy = b[1] - a[1], len = Math.sqrt(dx * dx + dy * dy);

            if ((len > 0) && ((dx * (p[1] - a[1]) - dy * (p[0] - a[0])) / len < -1e-6)) {
                return false;
            }
        }

        return true;
    }

    // The edges of the four corners q as limits of the room in the text's
    // frame (turn: a point to that frame, cos and sin of its angle): each
    // edge less a margin, the text's own distance to it when it leans on it
    // (nearer than a tenth of the shorter side), else 4% of that side.
    function roomPlanes(q, shorter, mine, turn, cos, sin, out) {
        for (var k = 0; k < 4; k++) {
            var a = q[k], b = q[(k + 1) % 4], dx = b[0] - a[0], dy = b[1] - a[1], len = Math.sqrt(dx * dx + dy * dy);

            if (len <= 0) {
                continue;
            }

            var nx = -dy / len, ny = dx / len, d = Infinity, p = turn(a);

            mine.forEach(function (m) {
                d = Math.min(d, (m[0] - a[0]) * nx + (m[1] - a[1]) * ny);
            });

            out.push({ px: p[0], py: p[1], nx: nx * cos + ny * sin, ny: -nx * sin + ny * cos, m: (d < shorter / 10) ? d : 0.04 * shorter });
        }
    }

    // How far a side of the room may go (axis 0 across, 1 upright; up: the
    // right or the bottom side) inside the limits, its two corners at ends
    // on the other axis.
    function roomLimit(planes, axis, up, ends) {
        var v = up ? Infinity : -Infinity;

        planes.forEach(function (p) {
            var k = axis ? p.ny : p.nx;

            if (up ? (k >= -1e-9) : (k <= 1e-9)) {
                return;
            }

            ends.forEach(function (o) {
                var lim = (axis ? p.py : p.px) + (p.m - (axis ? (o - p.px) * p.nx : (o - p.py) * p.ny)) / k;

                v = up ? Math.min(v, lim) : Math.max(v, lim);
            });
        });

        return v;
    }

    // A side's limit from the layers beside the text on one axis (blocks in
    // the text's frame): a layer in the way less a gap, the smaller of the
    // text's distance to it and half its size; toward another text the
    // middle between the two, less half that gap.
    function roomBlocks(blocks, axis, lo, hi, from, to, gap, room) {
        blocks.forEach(function (b) {
            var s = roomSpan(b.q, axis, lo, hi);

            if (!s || (s.o0 >= hi - 1e-6) || (s.o1 <= lo + 1e-6)) {
                return;
            }

            var g;

            if (s.a0 >= to - 1e-6) {
                g = Math.max(0, Math.min(s.a0 - to, gap));
                room[1] = Math.min(room[1], b.text ? (to + s.a0) / 2 - g / 2 : s.a0 - g);
            } else if (s.a1 <= from + 1e-6) {
                g = Math.max(0, Math.min(from - s.a1, gap));
                room[0] = Math.max(room[0], b.text ? (from + s.a1) / 2 + g / 2 : s.a1 + g);
            }
        });
    }

    // The part of a layer's corners q (in the text's frame) between lo and
    // hi on the other axis: its start and end on this axis (a0, a1) and on
    // the other (o0, o1); null when none of it is there. A turned layer is
    // read by its own edges, not its upright box, so one whose corner box
    // only overlaps the text's box still stops the room.
    function roomSpan(q, axis, lo, hi) {
        var a = axis ? 1 : 0, o = axis ? 0 : 1, pts = q;

        [[lo, 1], [hi, -1]].forEach(function (cut) {
            var out = [];

            pts.forEach(function (p, i) {
                var n = pts[(i + 1) % pts.length], dp = (p[o] - cut[0]) * cut[1], dn = (n[o] - cut[0]) * cut[1];

                if (dp >= 0) {
                    out.push(p);
                }

                if ((dp >= 0) !== (dn >= 0)) {
                    out.push([p[0] + (n[0] - p[0]) * dp / (dp - dn), p[1] + (n[1] - p[1]) * dp / (dp - dn)]);
                }
            });
            pts = out;
        });

        if (!pts.length) {
            return null;
        }

        var as = pts.map(function (p) { return p[a]; }), os = pts.map(function (p) { return p[o]; });

        return { a0: Math.min.apply(null, as), a1: Math.max.apply(null, as), o0: Math.min.apply(null, os), o1: Math.max.apply(null, os) };
    }

    // A translated text's room: the rectangle it may use, in its own frame
    // (x, y, w, h as the layer's box before its angle). It starts as the
    // text's box and goes out, first across then upright, to the first
    // thing in its way: the picture's edge (board: w, h) less a margin, a
    // card under the text that holds it (smaller than the picture) less the
    // same margin, a layer beside it less a gap, the middle toward another
    // text. A hidden layer, one that covers the whole picture under the text
    // and one above that covers the text are not read. Null where it cannot
    // be read (no picture size, no box): the old rule's box stays.
    function languageRoom(doc, id, board) {
        var W = Number(board && board.w) || 0, H = Number(board && board.h) || 0;
        var layers = (doc && Array.isArray(doc.layers)) ? doc.layers : [], at = -1;

        layers.forEach(function (l, i) {
            if ((at < 0) && l && (l.type === 'text') && (String(l.id) === String(id))) {
                at = i;
            }
        });

        var s = (at >= 0) ? roomBox(layers[at]) : null;

        if ((W <= 0) || (H <= 0) || !s || (s.w <= 0) || (s.h <= 0)) {
            return null;
        }

        // Words on a thing of a 3D drawing keep to their place on it.
        var laid = (layers[at].on && api.drawing3dRoom) ? api.drawing3dRoom(layers, layers[at]) : null;

        if (laid) {
            return laid;
        }

        var a = s.rot * Math.PI / 180, cos = Math.cos(a), sin = Math.sin(a), cx = s.x + s.w / 2, cy = s.y + s.h / 2;
        var gap = Math.max(0, Number(layers[at].size) || 0) / 2, mine = roomCorners(s), picture = [[0, 0], [W, 0], [W, H], [0, H]];
        var planes = [], blocks = [];
        var turn = function (p) {
            var dx = p[0] - cx, dy = p[1] - cy;

            return [cx + dx * cos + dy * sin, cy - dx * sin + dy * cos];
        };

        roomPlanes(picture, Math.min(W, H), mine, turn, cos, sin, planes);

        layers.forEach(function (l, i) {
            var b = (i === at) ? null : roomBox(l);

            if (!b || l.hidden || ((l.opacity !== undefined) && (l.opacity !== null) && (Number(l.opacity) <= 0))) {
                return;
            }

            var q = roomCorners(b);

            if (mine.every(function (p) { return roomInside(q, p); })) {
                if ((i < at) && !picture.every(function (p) { return roomInside(q, p); })) {
                    roomPlanes(q, Math.min(b.w, b.h), mine, turn, cos, sin, planes);
                }

                return;
            }

            blocks.push({ q: q.map(turn), text: l.type === 'text' });
        });

        var x0 = s.x, x1 = s.x + s.w, y0 = s.y, y1 = s.y + s.h;
        var across = [roomLimit(planes, 0, false, [y0, y1]), roomLimit(planes, 0, true, [y0, y1])];

        roomBlocks(blocks, 0, y0, y1, x0, x1, gap, across);
        across = [Math.min(across[0], x0), Math.max(across[1], x1)];

        var upright = [roomLimit(planes, 1, false, across), roomLimit(planes, 1, true, across)];

        roomBlocks(blocks, 1, across[0], across[1], y0, y1, gap, upright);
        upright = [Math.min(upright[0], y0), Math.max(upright[1], y1)];

        var r2 = function (n) { return Math.round(n * 100) / 100; };

        return { x: r2(across[0]), y: r2(upright[0]), w: r2(across[1] - across[0]), h: r2(upright[1] - upright[0]) };
    }

    // Where a fitted text (laid out as after; its source laid out as
    // before) is put: as the old rule put it while it stays inside its
    // source's box (the aligned side kept across, textFit(), the middle
    // upright); past it, the same place slid inside its room toward the
    // free side, the room's middle when it is wider than the room, turned
    // around the source's middle. Answers x, y.
    function languagePlace(src, room, before, after) {
        var w0 = Number(src.w) || 0, h0 = Number(src.h) || 0, w = after.w, h = after.h;

        if (!room || ((w <= w0 + 1e-9) && (h <= before.h + 1e-9))) {
            var ix = textFit(src, after).x, iy = (Number(src.y) || 0) + (before.h - h) / 2, ia = (Number(src.rot) || 0) * Math.PI / 180;

            if (!ia) {
                return { x: ix, y: Math.round(iy * 100) / 100 };
            }

            // A turned text: the aligned end moves along its own turned
            // line, around the source's middle, not along the picture's axes.
            var ipx = ix + w / 2 - ((Number(src.x) || 0) + w0 / 2), ipy = iy + h / 2 - ((Number(src.y) || 0) + h0 / 2);

            return {
                x: Math.round(((Number(src.x) || 0) + w0 / 2 + ipx * Math.cos(ia) - ipy * Math.sin(ia) - w / 2) * 100) / 100,
                y: Math.round(((Number(src.y) || 0) + h0 / 2 + ipx * Math.sin(ia) + ipy * Math.cos(ia) - h / 2) * 100) / 100
            };
        }

        var x = Number(src.x) || 0, y = (Number(src.y) || 0) + (h0 - h) / 2, cx = (Number(src.x) || 0) + w0 / 2, cy = (Number(src.y) || 0) + h0 / 2;
        var a = (Number(src.rot) || 0) * Math.PI / 180, cos = Math.cos(a), sin = Math.sin(a);

        x += (src.align === 'center') ? (w0 - w) / 2 : ((src.align === 'right') ? w0 - w : 0);
        x = (w <= room.w) ? Math.min(Math.max(x, room.x), room.x + room.w - w) : room.x + (room.w - w) / 2;
        y = (h <= room.h) ? Math.min(Math.max(y, room.y), room.y + room.h - h) : room.y + (room.h - h) / 2;

        var px = x + w / 2 - cx, py = y + h / 2 - cy;

        return {
            x: Math.round((cx + px * cos - py * sin - w / 2) * 100) / 100,
            y: Math.round((cy + px * sin + py * cos - h / 2) * 100) / 100
        };
    }

    // A translated text layer l (laid out as wide at the source's size)
    // wider than its room (w x h): of its wraps (languageWraps(), measured
    // by layout) the one that needs the least shrink, the fewer lines of
    // two alike; it fits whole at the source's size when one can. Sets
    // l.text and answers its layout.
    function languageWrapped(l, wide, layout, w, h) {
        var copy = function (text) {
            var c = {};

            Object.keys(l).forEach(function (key) {
                c[key] = l[key];
            });
            c.text = text;

            return c;
        };
        var share = function (b) {
            return Math.min(1, w / b.w, h / b.h);
        };
        var text = l.text, best = share(wide);

        languageWraps(l.text, function (s) {
            var b = layout(copy(s));

            return b ? b.w : Infinity;
        }).slice(1).forEach(function (t) {
            var b = layout(copy(t));

            if (b && (share(b) > best + 1e-9)) {
                best = share(b);
                wide = b;
                text = t;
            }
        });

        l.text = text;

        return wide;
    }

    // A language's document (languageDoc()) with each changed text fitted:
    // it grows into its room (languageRoom(), read before any text moves),
    // wider than it is wrapped between words (languageWrapped(), its lines
    // written into the layer's text, so every draw paints them), then
    // shrinks only past it, never under its floor (then the draw is marked,
    // fit 1), and is put by languagePlace(). A text corrected by hand for
    // the language (put.corrected) is put by languageCorrectedPut() instead
    // and marks the draw only past the picture's edge. An animation's
    // document (put.motion) is fitted scene by scene, each in its own
    // layers, its rooms read at rest, a text with size keys fitted at its
    // largest key (languageKeyScale()); its motion is kept. layout: a text
    // layer => its laid out w, h (null: it cannot be; the answer is null);
    // board: the picture's w, h. Changes put.doc. Twin of
    // pg_picture_tr_language_fitted().
    function languageFitted(put, layout, board) {
        var doc = put.doc, mark = false, failed = false;
        var scenes = (put.motion && put.scenes) ? put.scenes : [{ key: null, source: put.source, corrected: put.corrected || {} }];

        scenes.forEach(function (scene) {
            var off = failed ? null : languageFitLayers((scene.key === null) ? doc.layers : doc.scenes[scene.key].layers,
                scene.source, scene.corrected, layout, board, !!put.motion);

            failed = (off === null);
            mark = mark || !!off;
        });

        return failed ? null : { doc: doc, fit: mark ? 1 : 0 };
    }

    // The changed texts of one list of layers fitted (languageFitted()), the
    // rooms read first, in this list alone; motion: an animation's, a text
    // fitted at its largest size key. Answers whether a text is marked,
    // null when one cannot be laid out. Changes the layers. Twin of
    // pg_picture_tr_language_fit_layers().
    function languageFitLayers(layers, source, corrected, layout, board, motion) {
        var mark = false, rooms = {}, failed = false, view = { layers: layers };
        var side = Math.min(Number(board && board.w) || 0, Number(board && board.h) || 0);

        layers.forEach(function (l) {
            if (source[l.id] && !corrected[l.id]) {
                rooms[l.id] = languageRoom(view, l.id, board);
            }
        });

        layers.forEach(function (l) {
            var src = source[l.id];

            if (failed) {
                return;
            }

            if (corrected[l.id]) {
                var off = languageCorrectedPut(l, corrected[l.id], layout, board);

                failed = (off === null);
                // A hidden text is not drawn: its place marks nothing.
                mark = mark || (!!off && !l.hidden);

                return;
            }

            if (!src) {
                return;
            }

            var before = layout(src), wide = layout(l), room = rooms[l.id];

            if (!before || !wide) {
                failed = true;

                return;
            }

            var w0 = Number(src.w) || 0, h0 = Number(src.h) || 0, grow = motion ? languageKeyScale(src) : 1;
            var roomW = room ? before.w + Math.max(w0, room.w / grow) - w0 : 0, roomH = room ? before.h + Math.max(h0, room.h / grow) - h0 : 0;

            if (room && (wide.w > roomW + 1e-9)) {
                wide = languageWrapped(l, wide, layout, roomW, roomH);
            }

            var fit = languageFit(before.w, before.h, wide.w, wide.h, src.size, side, roomW, roomH);

            // On a thing: under its floor rather than past its place.
            if (fit.mark && room && room.tight) {
                fit.scale = Math.floor(Math.min(roomW / wide.w, roomH / wide.h) * 10000) / 10000;
            }

            l.size = Math.round((Number(src.size) || 1) * fit.scale * 100) / 100;

            var after = layout(l);

            if (!after) {
                failed = true;

                return;
            }

            var at = languagePlace(src, room, before, after);

            l.x = at.x;
            l.y = at.y;
            l.w = after.w;
            l.h = after.h;
            mark = mark || fit.mark;
        });

        return failed ? null : mark;
    }

    // The largest size a text reaches by its keys (anim.keys' scale, a
    // number up to 10, as keyList() keeps it), never under its rest size
    // of 1. Twin of pg_picture_tr_language_key_scale().
    function languageKeyScale(l) {
        var keys = (l && l.anim && Array.isArray(l.anim.keys)) ? l.anim.keys : [], most = 1;

        keys.forEach(function (k) {
            if (k && (typeof k === 'object') && (typeof k.scale === 'number') && isFinite(k.scale)) {
                most = Math.max(most, Math.min(10, k.scale));
            }
        });

        return most;
    }

    // A text layer corrected by hand (fix: languageCorrection()) put in
    // place of the fit: its translation at the correction's size, wrapped
    // between words to its width (languageWrap(), measured by layout), from
    // its place; narrower than the width it keeps its alignment inside it,
    // moved along its own turned line. Answers whether the box runs past
    // the picture (board: w, h; half a px of slack, none without a size),
    // null when it cannot be laid out. Twin of
    // pg_picture_tr_language_corrected_put().
    function languageCorrectedPut(l, fix, layout, board) {
        var copy = function (text) {
            var c = {};

            Object.keys(l).forEach(function (key) {
                c[key] = l[key];
            });
            c.text = text;

            return c;
        };

        l.size = fix.size;
        l.text = languageWrap(String(l.text || ''), fix.w, function (s) {
            var b = layout(copy(s));

            return b ? b.w : Infinity;
        });

        var after = layout(l);

        if (!after) {
            return null;
        }

        var w = after.w, h = after.h, free = fix.w - w;
        var d = (l.align === 'center') ? free / 2 : ((l.align === 'right') ? free : 0);
        var a = (Number(l.rot) || 0) * Math.PI / 180, cos = Math.cos(a), sin = Math.sin(a);
        var o = d + w / 2 - fix.w / 2, cx = fix.x + fix.w / 2 + o * cos, cy = fix.y + h / 2 + o * sin;
        l.x = Math.round((cx - w / 2) * 100) / 100;
        l.y = Math.round((cy - h / 2) * 100) / 100;
        l.w = w;
        l.h = h;

        return languagePast({ x: cx - w / 2, y: cy - h / 2, w: w, h: h, rot: l.rot }, board);
    }

    // Whether a layer's turned box runs past the picture (board: w, h) by
    // more than half a px; never without a picture size.
    function languagePast(l, board) {
        var w = Number(l.w) || 0, h = Number(l.h) || 0, cx = (Number(l.x) || 0) + w / 2, cy = (Number(l.y) || 0) + h / 2;
        var a = (Number(l.rot) || 0) * Math.PI / 180, cos = Math.cos(a), sin = Math.sin(a);
        var bw = Number(board && board.w) || 0, bh = Number(board && board.h) || 0;
        var ex = (Math.abs(w * cos) + Math.abs(h * sin)) / 2, ey = (Math.abs(w * sin) + Math.abs(h * cos)) / 2;

        return (bw > 0) && (bh > 0) && ((cx - ex < -0.5) || (cy - ey < -0.5) || (cx + ex > bw + 0.5) || (cy + ey > bh + 0.5));
    }

    // The correction (x, y, w, size) that puts text layer l, laid out w
    // wide at its size, with its box's corner at x, y when its lines wrap
    // to width fw: the inverse of languageCorrectedPut().
    function languageCorrectionAt(l, fw, x, y, w) {
        var free = fw - w, d = (l.align === 'center') ? free / 2 : ((l.align === 'right') ? free : 0);
        var a = (Number(l.rot) || 0) * Math.PI / 180, o = d + w / 2 - fw / 2;

        return { x: x + w / 2 - fw / 2 - o * Math.cos(a), y: y - o * Math.sin(a), w: fw, size: Number(l.size) || 0 };
    }

    // The language view: the document as a language's picture is drawn
    // (languageDoc(), languageFitted()), every layer but a text locked;
    // beside it each text's words before the fit (words) and where the fit
    // alone puts it (auto: x, y, w, h, size, text). Null when it cannot be
    // laid out.
    function languageView(doc, texts, code, layout, board) {
        var put = languageDoc(doc, texts, code), plain = doc ? clone(doc) : null;

        if (!put) {
            return null;
        }

        plain.layers.forEach(function (l) {
            languageCorrect(l, code, null);
        });

        var auto = languageDoc(plain, texts), words = {}, boxes = {};

        put.doc.layers.forEach(function (l) {
            if (l.type === 'text') {
                words[l.id] = String(l.text || '');
            }
        });

        if (!languageFitted(auto, layout, board) || !languageFitted(put, layout, board)) {
            return null;
        }

        auto.doc.layers.forEach(function (l) {
            if (l.type === 'text') {
                boxes[l.id] = { x: l.x, y: l.y, w: l.w, h: l.h, size: l.size, text: l.text };
            }
        });

        put.doc.layers.forEach(function (l) {
            if (l.type !== 'text') {
                l.locked = true;
            }
        });

        return { doc: put.doc, code: code, words: words, auto: boxes };
    }

    // A change in the language view (doc, after; before, as it was) kept
    // to what the view may change: each text's place, size and its
    // correction; any other change is taken back. A text moved or sized
    // gets the correction that keeps it there (its width scaled with the
    // letters), one given a box by a side handle (lvFix) that box; then
    // each text is put again: corrected by languageCorrectedPut(), else
    // where the fit puts it (view.auto). Changes doc.
    function languageViewSettle(before, doc, view, layout, board) {
        var code = view.code, now = {}, moved = function (a, b) {
            return ['x', 'y', 'size'].some(function (key) {
                return Math.abs((Number(a[key]) || 0) - (Number(b[key]) || 0)) > 1e-6;
            });
        };

        doc.layers.forEach(function (l) {
            now[l.id] = l;
        });

        doc.layers = before.layers.map(function (b) {
            var n = now[b.id], l = clone(b);

            if ((b.type !== 'text') || !n || (n.type !== 'text') || !view.words.hasOwnProperty(b.id)) {
                return l;
            }

            var fix = languageCorrection(b, code);

            if (n.lvFix) {
                languageCorrect(l, code, n.lvFix);
            } else if (languageCorrection(n, code) && !moved(n, b)) {
                languageCorrect(l, code, languageCorrection(n, code));
            } else if (!languageCorrection(n, code) && fix && !moved(n, b)) {
                languageCorrect(l, code, null);
            } else if (moved(n, b) && (Number(b.size) > 0)) {
                var fw = (fix ? fix.w : (Number(b.w) || 0)) * (Number(n.size) || 0) / Number(b.size);

                languageCorrect(l, code, languageCorrectionAt(n, fw, Number(n.x) || 0, Number(n.y) || 0, Number(n.w) || 0));
            }

            fix = languageCorrection(l, code);
            l.text = view.words[b.id];

            if (!fix || (languageCorrectedPut(l, fix, layout, board) === null)) {
                var auto = view.auto[b.id] || {};

                ['x', 'y', 'w', 'h', 'size', 'text'].forEach(function (key) {
                    if (auto[key] !== undefined) {
                        l[key] = auto[key];
                    }
                });
            }

            return l;
        });

        return doc;
    }

    // Done in the language view: each text's correction for the language
    // as the view (viewDoc) holds it written into the canvas document doc,
    // or taken off; nothing else of it changes. Answers whether it changed.
    function languageViewCorrections(doc, viewDoc, code) {
        var changed = false, byId = {};

        ((viewDoc && viewDoc.layers) || []).forEach(function (l) {
            byId[l.id] = l;
        });

        ((doc && doc.layers) || []).forEach(function (l) {
            var v = byId[l.id], want = v ? languageCorrection(v, code) : null, have = languageCorrection(l, code);

            if ((l.type !== 'text') || !v || (JSON.stringify(want) === JSON.stringify(have))) {
                return;
            }

            changed = languageCorrect(l, code, want) || changed;
        });

        return changed;
    }

    // A language code as a correction is kept under: letters, then parts
    // of letters and digits after a hyphen or an underscore.
    function languageCode(code) {
        return (typeof code === 'string') && (code.length <= 20) && /^[A-Za-z]{2,3}([-_][A-Za-z0-9]{1,8})*$/.test(code);
    }

    // A correction's numbers and their ranges, in the layer's own space;
    // a layer keeps at most LANGUAGE_CORRECTIONS_MAX languages.
    var LANGUAGE_CORRECTION = { x: [-100000, 100000], y: [-100000, 100000], w: [1, 100000], size: [0.5, 10000] };
    var LANGUAGE_CORRECTIONS_MAX = 100;

    // A box as a correction keeps it ({ x, y, w, size }, each a number in
    // range), else null. Twin of pg_image_edit_correction().
    function languageCorrectionBox(c) {
        if (!c || (typeof c !== 'object') || Array.isArray(c)) {
            return null;
        }

        var out = {}, ok = Object.keys(LANGUAGE_CORRECTION).every(function (key) {
            var v = c[key], r = LANGUAGE_CORRECTION[key];

            out[key] = v;

            return (typeof v === 'number') && isFinite(v) && (v >= r[0]) && (v <= r[1]);
        });

        return ok ? out : null;
    }

    // A text layer's correction by hand for a language (its corrections,
    // by language code: the box's place, its width and the letters' size),
    // null without a well formed one.
    function languageCorrection(l, code) {
        var all = l && (l.type === 'text') ? l.corrections : null;

        if (!all || (typeof all !== 'object') || Array.isArray(all) || !languageCode(code) || !Object.prototype.hasOwnProperty.call(all, code)) {
            return null;
        }

        return languageCorrectionBox(all[code]);
    }

    // Sets a text layer's correction for a language (box: x, y, w, size,
    // rounded to two places), or takes it off (box null); the last one
    // off takes the field. Answers whether the layer changed.
    function languageCorrect(l, code, box) {
        if (!l || (l.type !== 'text') || !languageCode(code)) {
            return false;
        }

        var all = (l.corrections && (typeof l.corrections === 'object') && !Array.isArray(l.corrections)) ? l.corrections : {};

        if (box === null) {
            if (!Object.prototype.hasOwnProperty.call(all, code)) {
                return false;
            }

            delete all[code];

            if (Object.keys(all).length) {
                l.corrections = all;
            } else {
                delete l.corrections;
            }

            return true;
        }

        var fix = languageCorrectionBox(box);

        if (!fix || (!Object.prototype.hasOwnProperty.call(all, code) && (Object.keys(all).length >= LANGUAGE_CORRECTIONS_MAX))) {
            return false;
        }

        Object.keys(fix).forEach(function (key) {
            fix[key] = Math.round(fix[key] * 100) / 100;
        });
        all[code] = fix;
        l.corrections = all;

        return true;
    }

    // How many text layers of a document are corrected for a language.
    // Twin of pg_picture_tr_corrected().
    function languageCorrected(doc, code) {
        return (doc && Array.isArray(doc.layers)) ? doc.layers.filter(function (l) {
            return !!languageCorrection(l, code);
        }).length : 0;
    }

    // A canvas document with a language's words in its layers (texts:
    // [{ id, field, text }], text null where none is translated, which
    // keeps the source's words). Answers the new document, by layer id a
    // copy of each text layer as it was, to fit the new words to, and with
    // the language's code, by layer id each text's correction by hand
    // (languageCorrection()), drawn in place of the fit; null without a
    // document. An animation's document (motion) is read over the scenes
    // it plays (languageScenes()): each scene's words put by their node ids
    // (languageNodeId()), a layer whose word was a repeat given the
    // translation of the same text; scenes lists each scene's source and
    // corrected (key null for doc.layers, else its index in doc.scenes),
    // the open scene's also the answer's own. Twin of
    // pg_picture_tr_language_doc().
    function languageDoc(doc, texts, code, motion) {
        if (!doc || !Array.isArray(doc.layers)) {
            return null;
        }

        var next = clone(doc), byId = {};

        (texts || []).forEach(function (t) {
            if (t && (typeof t.text === 'string') && (t.text !== '')) {
                byId[t.id + '\n' + t.field] = t.text;
            }
        });

        if (!motion) {
            var put = languagePut(next.layers, byId, code);

            return { doc: next, source: put.source, corrected: put.corrected };
        }

        var scenes = languageScenes(next), repeats = {}, answer = { doc: next, source: {}, corrected: {}, motion: true, scenes: [] };
        var layersOf = function (scene) {
            return (scene.key === null) ? next.layers : next.scenes[scene.key].layers;
        };

        // A word met again was kept once, at its first node: its
        // translation is the one of its text.
        scenes.forEach(function (scene) {
            layersOf(scene).forEach(function (l) {
                var word = languageWord(l), key = word ? languageNodeId(scene.id, word.id) + '\n' + word.field : '';

                if (word && byId.hasOwnProperty(key) && !repeats.hasOwnProperty(word.text)) {
                    repeats[word.text] = byId[key];
                }
            });
        });

        scenes.forEach(function (scene) {
            var put = languagePut(layersOf(scene), byId, code, scene.id, repeats);

            if (scene.key === null) {
                answer.source = put.source;
                answer.corrected = put.corrected;
            }

            answer.scenes.push({ id: scene.id, key: scene.key, source: put.source, corrected: put.corrected });
        });

        return answer;
    }

    // A language's words put into one list of layers: by layer id and
    // field, or in an animation's scene (sceneId not undefined) by the node
    // id and, for a word kept at another node, by its text (repeats).
    // Changes the layers; answers source and corrected by layer id. Twin of
    // pg_picture_tr_language_put().
    function languagePut(layers, byId, code, sceneId, repeats) {
        var source = {}, corrected = {}, scene = (sceneId !== undefined) && (sceneId !== null);

        layers.forEach(function (l) {
            var field = (l && (l.type === 'text')) ? 'text' : ((l && (l.type === 'sticker')) ? 'label' : '');
            var id = (l && ((typeof l.id === 'string') || (typeof l.id === 'number') || (typeof l.id === 'boolean'))) ? languageScalar(l.id) : '';
            var fix = ((code === undefined) || (code === null) || (id === '')) ? null : languageCorrection(l, code);

            if (fix) {
                corrected[id] = fix;
            }

            if (!field || (id === '')) {
                return;
            }

            var key = (scene ? languageNodeId(sceneId, id) : id) + '\n' + field;
            var text = byId.hasOwnProperty(key) ? byId[key] : null, word;

            if ((text === null) && scene) {
                word = languageWord(l);
                text = (word && repeats.hasOwnProperty(word.text)) ? repeats[word.text] : null;
            }

            if ((text === null) || (text === l[field])) {
                return;
            }

            if (field === 'text') {
                source[id] = clone(l);
            }

            l[field] = text;
        });

        return { source: source, corrected: corrected };
    }

    // A scalar layer id as PHP's (string) cast writes it.
    function languageScalar(v) {
        return (typeof v === 'boolean') ? (v ? '1' : '') : String(v);
    }

    // The scenes of an animation's document a language's words are put in,
    // in play order: [{ id, key }], key null for doc.layers (the open
    // scene, listed once), else the index in doc.scenes. Scenes count only
    // with two or more and doc.scene among them, as canvasOpenDoc() opens a
    // canvas; else one scene of id ''. Twin of
    // pg_picture_tr_language_scenes().
    function languageScenes(doc) {
        var list = Array.isArray(doc.scenes) ? doc.scenes : [], open = (typeof doc.scene === 'string') ? doc.scene : null, out = [], seen = false;
        var ids = list.filter(function (s) {
            return s && (typeof s === 'object') && (typeof s.id === 'string');
        }).map(function (s) {
            return s.id;
        });

        if ((list.length < 2) || (open === null) || (ids.indexOf(open) < 0)) {
            return [{ id: '', key: null }];
        }

        list.forEach(function (s, i) {
            if (!s || (typeof s !== 'object') || Array.isArray(s) || (typeof s.id !== 'string') || (s.id === '')) {
                return;
            }

            if (s.id === open) {
                if (!seen) {
                    out.push({ id: s.id, key: null });
                }

                seen = true;
            } else if (Array.isArray(s.layers)) {
                out.push({ id: s.id, key: i });
            }
        });

        return out.length ? out : [{ id: '', key: null }];
    }

    // A layer's word as an animation's reader keys it: a shown text or a
    // sticker's label with a string id of at most 64 bytes, its text
    // normalized as a page's plain text is; null for any other layer. Twin
    // of pg_picture_tr_language_word().
    function languageWord(l) {
        var field = (l && (l.type === 'text')) ? 'text' : ((l && (l.type === 'sticker')) ? 'label' : '');

        if (!field || l.hidden || (typeof l.id !== 'string') || (l.id === '') || (utf8Bytes(l.id).length > 64) || (typeof l[field] !== 'string')) {
            return null;
        }

        var text = l[field].replace(/\r\n?/g, '\n').replace(/[ \t\x0B\f]+/g, ' ').replace(/ *\n */g, '\n').replace(/^[ \t\n\r\0\x0B]+|[ \t\n\r\0\x0B]+$/g, '');

        return (text === '') ? null : { id: l.id, field: field, text: text };
    }

    // The node id of a layer's words in an animation: the layer's own id
    // with no scenes; else scene id, a colon and layer id; a pair over 64
    // bytes, or a scene id with a colon, a colon and the sha1 of scene id,
    // a new line and layer id. Twin of pg_picture_tr_anim_node_id().
    function languageNodeId(sceneId, layerId) {
        var scene = String(sceneId), layer = String(layerId), id = scene + ':' + layer;

        if (scene === '') {
            return layer;
        }

        return ((scene.indexOf(':') < 0) && (utf8Bytes(id).length <= 64)) ? id : ':' + sha1Hex(scene + '\n' + layer);
    }

    // A string's UTF-8 bytes.
    function utf8Bytes(s) {
        var out = [];

        Array.from(String(s)).forEach(function (ch) {
            var c = ch.codePointAt(0);

            if (c < 0x80) {
                out.push(c);
            } else if (c < 0x800) {
                out.push(0xc0 | (c >> 6), 0x80 | (c & 63));
            } else if (c < 0x10000) {
                out.push(0xe0 | (c >> 12), 0x80 | ((c >> 6) & 63), 0x80 | (c & 63));
            } else {
                out.push(0xf0 | (c >> 18), 0x80 | ((c >> 12) & 63), 0x80 | ((c >> 6) & 63), 0x80 | (c & 63));
            }
        });

        return out;
    }

    // The SHA-1 of a string's UTF-8 bytes in lower-case hex, as PHP's
    // sha1() writes it (FIPS 180-4).
    function sha1Hex(s) {
        var bytes = utf8Bytes(s), n = bytes.length, words = [], h = [0x67452301, 0xefcdab89, 0x98badcfe, 0x10325476, 0xc3d2e1f0], w = [], i, j;
        var rol = function (x, k) {
            return (x << k) | (x >>> (32 - k));
        };

        bytes.push(0x80);

        while ((bytes.length % 64) !== 56) {
            bytes.push(0);
        }

        // The length in bits as a 64-bit big-endian number.
        bytes.push(0, 0, 0, Math.floor(n / 0x20000000) & 255);
        bytes.push(((n * 8) >>> 24) & 255, ((n * 8) >>> 16) & 255, ((n * 8) >>> 8) & 255, (n * 8) & 255);

        for (i = 0; i < bytes.length; i += 4) {
            words.push(((bytes[i] << 24) | (bytes[i + 1] << 16) | (bytes[i + 2] << 8) | bytes[i + 3]) | 0);
        }

        for (i = 0; i < words.length; i += 16) {
            var a = h[0], b = h[1], c = h[2], d = h[3], e = h[4], f, k, t;

            for (j = 0; j < 80; j++) {
                w[j] = (j < 16) ? words[i + j] : rol(w[j - 3] ^ w[j - 8] ^ w[j - 14] ^ w[j - 16], 1);

                if (j < 20) {
                    f = (b & c) | (~b & d);
                    k = 0x5a827999;
                } else if (j < 40) {
                    f = b ^ c ^ d;
                    k = 0x6ed9eba1;
                } else if (j < 60) {
                    f = (b & c) | (b & d) | (c & d);
                    k = 0x8f1bbcdc;
                } else {
                    f = b ^ c ^ d;
                    k = 0xca62c1d6;
                }

                t = (rol(a, 5) + f + e + k + w[j]) | 0;
                e = d;
                d = c;
                c = rol(b, 30);
                b = a;
                a = t;
            }

            h[0] = (h[0] + a) | 0;
            h[1] = (h[1] + b) | 0;
            h[2] = (h[2] + c) | 0;
            h[3] = (h[3] + d) | 0;
            h[4] = (h[4] + e) | 0;
        }

        return h.map(function (x) {
            return ('00000000' + (x >>> 0).toString(16)).slice(-8);
        }).join('');
    }

    // Whether a language may be drawn: every text translated into it, not
    // right to left (a visitor sees the source picture there).
    function languageDrawable(lang) {
        return !!lang && !lang.rtl && (Number(lang.total) > 0) && (Number(lang.translated) >= Number(lang.total));
    }

    // The languages Draw all draws: translated or out of date, and drawable.
    function languagesToDraw(list) {
        return (list || []).filter(function (lang) {
            return ((lang.state === 'translated') || (lang.state === 'out_of_date')) && languageDrawable(lang);
        }).map(function (lang) {
            return lang.code;
        });
    }

    // A waiting row of the queue (a picture and a language), from its
    // language as read when it is drawn: failed when the language is not
    // listed any more, drawn or look when it was drawn meanwhile (nothing to
    // draw again), skipped when a text is no longer translated, else draw.
    function languageRowPlan(lang) {
        if (!lang) {
            return 'failed';
        }

        if ((lang.state === 'drawn') || (lang.state === 'look')) {
            return lang.state;
        }

        return languageDrawable(lang) ? 'draw' : 'skipped';
    }

    // A row's end from its draw's answer: drawn, look (a text did not fit
    // at the smallest size) or failed.
    function languageRowStatus(r) {
        if (r && (r.status === 'success')) {
            return (r.state === 'look') ? 'look' : 'drawn';
        }

        return 'failed';
    }

    // The languages drawn after a Save: those with a row that waits (queued:
    // waiting or out of date) and may be drawn. A language without a row is
    // shown by no page, so it is not drawn.
    function languagesWaiting(list) {
        return (list || []).filter(function (lang) {
            return !!lang.queued && languageDrawable(lang);
        }).map(function (lang) {
            return lang.code;
        });
    }

    // What a text of the Languages list is called, by its node id: its
    // layer's own name, else its type and its number among the scene's
    // layers of that type (0 where it is the only one). A sticker's label
    // is called by its type alone. { type, name, n }, and in an animation
    // (motion) of several scenes scene, the scene's number in the scene
    // strip, since the names repeat from scene to scene. A still's texts are
    // the open scene's, under their layers' own ids. Pure.
    function languageTextNames(doc, motion) {
        var names = {}, scenes;

        if (!doc || (typeof doc !== 'object')) {
            return names;
        }

        scenes = motion ? languageScenes(doc) : [{ id: '', key: null }];
        scenes.forEach(function (scene) {
            var layers = (scene.key === null) ? doc.layers : doc.scenes[scene.key].layers, seen = {}, count = {};
            var at = (scenes.length < 2) ? 0 : doc.scenes.findIndex(function (s) { return s && (s.id === scene.id); }) + 1;

            layers = (Array.isArray(layers) ? layers : []).filter(function (l) { return l && ((l.type === 'text') || (l.type === 'sticker')); });
            layers.forEach(function (l) { count[l.type] = (count[l.type] || 0) + 1; });
            layers.forEach(function (l) {
                var own = ((l.type === 'text') && (typeof l.name === 'string')) ? l.name.trim() : '';

                seen[l.type] = (seen[l.type] || 0) + 1;
                names[languageNodeId(scene.id, l.id)] = Object.assign({ type: l.type, name: own, n: ((l.type === 'text') && (count[l.type] > 1)) ? seen[l.type] : 0 }, at ? { scene: at } : {});
            });
        });

        return names;
    }

    // The boxes of a language's open row, a box a string in the store's
    // order: a text standing in two layers is one string, so one box, with
    // both nodes. drawn is the translation the box is drawn with, text what
    // it holds, note the message under it ('' for none). Pure.
    function languageTextBoxes(texts) {
        var boxes = [], by = {};

        (texts || []).forEach(function (text) {
            var id = Number(text.string) || 0, words = (typeof text.text === 'string') ? text.text : '';

            if (!id) {
                return;
            }

            if (by[id]) {
                by[id].nodes.push(text.id);
                return;
            }

            by[id] = { string: id, source: String(text.source || ''), nodes: [text.id], drawn: words, text: words, note: '' };
            boxes.push(by[id]);
        });

        return boxes;
    }

    // A box's words as the save compares them: a text area's line ends and
    // the spaces around them are no change.
    function languageTextPlain(text) {
        return String(text || '').replace(/\r\n?/g, '\n').trim();
    }

    // The boxes that differ from what they were drawn with, as the action
    // picture_language_texts takes them. Pure.
    function languageTextsChanged(boxes) {
        return (boxes || []).filter(function (box) {
            return languageTextPlain(box.text) !== languageTextPlain(box.drawn);
        }).map(function (box) {
            return { string: box.string, text: box.text, drawn: box.drawn };
        });
    }

    // The save's results put into the boxes, and how many there are of
    // each. A saved, removed or unchanged text is drawn with the stored
    // words; one changed elsewhere shows the newer words and is marked; a
    // refused one keeps what was typed, with its message. Pure.
    function languageTextsTaken(boxes, results) {
        var count = { saved: 0, removed: 0, unchanged: 0, changed_elsewhere: 0, refused: 0 }, by = {};

        (results || []).forEach(function (r) { by[Number(r.string)] = r; });

        return { boxes: (boxes || []).map(function (box) {
            var r = by[box.string], out = Object.assign({}, box, { note: '', elsewhere: false, refused: false });

            if (!r || !Object.prototype.hasOwnProperty.call(count, r.result)) {
                return out;
            }

            count[r.result]++;

            if (r.result === 'refused') {
                out.note = String(r.message || '');
                out.refused = true;
                return out;
            }

            out.elsewhere = (r.result === 'changed_elsewhere');
            out.drawn = out.text = String(r.text || '');

            return out;
        }), count: count };
    }

    // An open row's boxes over a language's texts read again (the picture was
    // saved, a language drawn): the texts there are now, in their order. A
    // box with typed words keeps them, what it was drawn with and its
    // message; one of a text that is gone goes. Pure.
    function languageTextsFresh(boxes, texts) {
        var by = {};

        (boxes || []).forEach(function (box) { by[box.string] = box; });

        return languageTextBoxes(texts).map(function (box) {
            var old = by[box.string];

            if (!old || (!languageTextsChanged([old]).length && (old.drawn !== box.drawn))) {
                return box;
            }

            return Object.assign({}, old, { source: box.source, nodes: box.nodes });
        });
    }

    // Whether two lists of boxes are of the same texts in the same layers,
    // in one order: the lines drawn for one do for the other. Pure.
    function languageTextsAlike(a, b) {
        return (a.length === b.length) && a.every(function (box, i) {
            return (box.string === b[i].string) && (box.nodes.join('\n') === b[i].nodes.join('\n'));
        });
    }

    // The list with one language's row replaced by a newer one. Pure.
    function languageRowPut(list, row) {
        return (list || []).map(function (lang) {
            return (row && (lang.code === row.code)) ? row : lang;
        });
    }

    // A row's "Texts" button: none for a language read right to left (its
    // picture is never drawn) or with no text; the row's main button while
    // a text is missing and the reader may write it. Pure.
    function languageTextsButton(lang, mayWrite) {
        if (!lang || lang.rtl || !(Number(lang.total) > 0)) {
            return null;
        }

        return { primary: !!mayWrite && (Number(lang.translated) < Number(lang.total)) };
    }

    // The list's status after a save: the label and its number, a line a
    // kind of result; drawn: the picture was drawn too. Pure.
    function languageTextsSaid(count, drawn) {
        var said = [];

        if (count.saved) {
            said.push({ key: (drawn ? 'langTextsDrawn' : 'langTextsSaved') + ((count.saved === 1) ? 'One' : ''), n: count.saved });
        }

        if (count.removed) {
            said.push({ key: 'langTextsRemoved' + ((count.removed === 1) ? 'One' : ''), n: count.removed });
        }

        if (!said.length && count.unchanged) {
            said.push({ key: 'langTextsKept', n: count.unchanged });
        }

        return said;
    }

    // The Save animation settings a language's copy of an animation is made
    // with: the animation's own save (animation.save, kept by Save to
    // Files) in its format (the dialog's key: gif, apng, webp, mp4, webm).
    // Null for an animation saved before its save was kept, or a format no
    // copy is made in: it is saved again first. Pure.
    function languageAnimSet(animation) {
        var save = animation && animation.save, format = animation && animation.format;

        if (!save || (typeof save !== 'object') || ['gif', 'apng', 'webp', 'mp4', 'webm'].indexOf(format) < 0
            || !(Number(save.edge) >= 1) || !(Number(save.fps) >= 1)) {
            return null;
        }

        return {
            format: format, edge: Math.round(Number(save.edge)), fps: Math.round(Number(save.fps)),
            loop: Math.max(0, Math.round(Number(save.loop) || 0)), dither: save.dither !== false, sound: save.sound !== false
        };
    }

    // A copy's step as its row shows it, from the renderer's stage
    // (animJob()): the frames with their count (the base and the sound's
    // mix come before the first frame), then encoding, then saving; pct is
    // the bar's width. Pure.
    function languageAnimStep(stage, done, count) {
        var m = Math.max(1, Number(count) || 1), n = Math.min(m, Math.max(0, Number(done) || 0));

        if ((stage === 'audio') || (stage === 'encode')) {
            return { key: 'encode', n: m, m: m, pct: 92 };
        }

        if (stage === 'upload') {
            return { key: 'save', n: m, m: m, pct: 97 };
        }

        return { key: 'frames', n: (stage === 'frames') ? n : 0, m: m, pct: Math.round(5 + 85 * ((stage === 'frames') ? n : 0) / m) };
    }

    // The work of making an animation's copy: its frames times the pixels
    // of each, at the save (set, languageAnimSet(): the longest edge and the
    // rate) over the document's whole length, as animJob() makes it. 0
    // without a document or a save. Pure.
    function languageAnimWork(doc, set) {
        if (!doc || !set) {
            return 0;
        }

        var f = ANIM_FORMATS[set.format] || ANIM_FORMATS.gif, size = animSize(saveSize(doc), set.edge, f.even);

        return animFrames(sceneTotal(doc), set.fps) * size.w * size.h;
    }

    var ARTBOARD = {
        LANGUAGE_FLOOR: LANGUAGE_FLOOR, languageAnimSet: languageAnimSet, languageAnimStep: languageAnimStep, languageAnimWork: languageAnimWork, languageFloor: languageFloor, languageFit: languageFit, languageRoom: languageRoom, languagePlace: languagePlace,
        languageWrap: languageWrap, languageWraps: languageWraps, languageWrapped: languageWrapped, languageFitted: languageFitted, languageDoc: languageDoc,
        languageScenes: languageScenes, languageNodeId: languageNodeId, languageKeyScale: languageKeyScale, sha1Hex: sha1Hex,
        languageCorrection: languageCorrection, languageCorrect: languageCorrect, languageCorrected: languageCorrected, languageDrawable: languageDrawable, languagesToDraw: languagesToDraw,
        languageCorrectedPut: languageCorrectedPut, languagePast: languagePast, languageCorrectionAt: languageCorrectionAt, languageView: languageView,
        languageViewSettle: languageViewSettle, languageViewCorrections: languageViewCorrections,
        languageRowPlan: languageRowPlan, languageRowStatus: languageRowStatus, languagesWaiting: languagesWaiting,
        languageTextNames: languageTextNames, languageTextBoxes: languageTextBoxes, languageTextsChanged: languageTextsChanged, languageTextsTaken: languageTextsTaken, languageTextsFresh: languageTextsFresh, languageTextsAlike: languageTextsAlike,
        languageRowPut: languageRowPut, languageTextsButton: languageTextsButton, languageTextsSaid: languageTextsSaid,
        BOARD_PRESETS: BOARD_PRESETS, BOARD_BACKGROUNDS: BOARD_BACKGROUNDS, boardSide: boardSide, boardPreset: boardPreset, blankStart: blankStart,
        boardDrag: boardDrag, boardAnchored: boardAnchored, boardAround: boardAround, applyBoard: applyBoard,
        canvasBox: canvasBox, FRAME_OUT: FRAME_OUT, frameOutward: frameOutward, framePads: framePads, saveBox: saveBox,
        saveLayout: saveLayout, cropShapePath: cropShapePath, saveSize: saveSize, applyCanvas: applyCanvas,
        picturePlace: picturePlace, placeMatrix: placeMatrix, pictureBox: pictureBox, placedMatrix: placedMatrix, pictureFree: pictureFree,
        keepCanvas: keepCanvas, lockPicture: lockPicture, placePicture: placePicture, dropPicture: dropPicture, pictureArea: pictureArea,
        pictureLayer: pictureLayer
    };

    // -- export (pg_image_editor_export.js) --

    // The export panel's formats: keep writes the file's own; another is
    // saved as a copy, so a file's bytes always match its name's extension.
    var EXPORT_FORMATS = ['keep', 'jpeg', 'webp', 'avif', 'png'];

    // Longest edges offered; 0 keeps the size.
    var EXPORT_EDGES = [0, 2560, 1920, 1280, 1080];

    // A file's own format from its name: jpeg, png, webp, avif, gif or ''.
    function fileFormat(name) {
        var m = /\.([a-z0-9]+)(?:[?#].*)?$/i.exec(String(name || '')), ext = m ? m[1].toLowerCase() : '';

        return { jpg: 'jpeg', jpeg: 'jpeg', png: 'png', webp: 'webp', avif: 'avif', gif: 'gif' }[ext] || '';
    }

    // The format a save writes: the chosen one, or the file's own for keep.
    function exportFormat(choice, own) {
        return ((choice === 'keep') || (EXPORT_FORMATS.indexOf(choice) < 0)) ? (own || '') : choice;
    }

    // The quality a save starts at: the server's answer (92, or a JPEG's own
    // quality when lower), else 92.
    function exportStart(start) {
        start = Math.round(Number(start));

        return ((start >= 40) && (start <= 100)) ? start : 92;
    }

    // The settings as a save starts: the file's own format at its start
    // quality and its size.
    function exportDefaults(start) {
        return { format: 'keep', quality: exportStart(start), edge: 0, colors: false, progressive: true, camera: false, srgb: false };
    }

    // w x h brought within a longest edge; never enlarged.
    function exportSize(w, h, edge) {
        var k = (edge > 0) ? Math.min(1, edge / Math.max(w, h, 1)) : 1;

        return { w: Math.max(1, Math.round(w * k)), h: Math.max(1, Math.round(h * k)) };
    }

    // The mode a save takes: a replace that would change the format is a
    // copy (the file keeps its format and its address).
    function exportMode(mode, choice, own) {
        return ((mode === 'replace') && (exportFormat(choice, own) !== own)) ? 'copy' : mode;
    }

    // What the save request carries: null when the settings change nothing.
    // A quality other than the start one is sent; the start one is not, and
    // the server starts at it itself.
    function exportRequest(ex, own, start) {
        var format = exportFormat(ex.format, own), out = {};

        if (format !== own) {
            out.format = format;
        }

        if (Math.round(ex.quality) !== exportStart(start)) {
            out.quality = Math.round(clamp(Number(ex.quality) || 92, 40, 100));
        }

        if (ex.edge > 0) {
            out.edge = ex.edge;
        }

        if (ex.colors && (format === 'png')) {
            out.colors = 256;
        }

        // A JPEG is written progressive unless asked otherwise.
        if ((ex.progressive === false) && (format === 'jpeg')) {
            out.progressive = false;
        }

        // Camera details (never the location) go from a JPEG into a JPEG.
        if (ex.camera && exportCamera(format, own)) {
            out.camera = true;
        }

        if (ex.srgb) {
            out.srgb = true;
        }

        return Object.keys(out).length ? out : null;
    }

    // Whether camera details can be kept: a JPEG saved as a JPEG.
    function exportCamera(format, own) {
        return (own === 'jpeg') && (format === 'jpeg');
    }

    // The panel's result card: after against before as a signed percent
    // (negative is lighter) and the bar's width in percent (3-100).
    function exportChange(before, after) {
        if (!(before > 0) || !(after > 0)) {
            return null;
        }

        return { percent: Math.round((after / before - 1) * 100), bar: Math.max(3, Math.min(100, Math.round(after / before * 1000) / 10)) };
    }

    // A file size for the result card: B, KB with no decimals, MB with one;
    // sep is the panel's decimal separator.
    function exportBytes(n, sep) {
        n = Math.max(0, Math.round(Number(n) || 0));

        if (n < 1024) {
            return n + ' B';
        }

        if (n < 1024 * 1024) {
            return Math.round(n / 1024) + ' KB';
        }

        return String(Math.round(n / 104857.6) / 10).replace('.', sep || '.') + ' MB';
    }

    var EXPORT = {
        EXPORT_FORMATS: EXPORT_FORMATS, EXPORT_EDGES: EXPORT_EDGES, fileFormat: fileFormat, exportFormat: exportFormat,
        exportDefaults: exportDefaults, exportStart: exportStart, exportSize: exportSize, exportMode: exportMode, exportRequest: exportRequest,
        exportChange: exportChange, exportBytes: exportBytes, exportCamera: exportCamera
    };

    // -- vector pen and nodes (pg_image_editor_vector.js) --

    // A vector path is a box layer like a drawn one (type path): its knots
    // are kept as parts of the box (knots: [{ x, y, ix, iy, ox, oy, s }],
    // the point, the handle in, the handle out, s for a smooth knot), so
    // moving, resizing, turning and the picture's turns carry it; closed
    // joins the last knot to the first. Its style is a drawn layer's.

    var KAPPA = 0.5523;

    function knot(x, y, s) {
        return { x: x, y: y, ix: x, iy: y, ox: x, oy: y, s: !!s };
    }

    function segments(knots, closed) {
        var out = [], i;

        for (i = 1; i < knots.length; i++) {
            out.push([knots[i - 1], knots[i]]);
        }

        if (closed && (knots.length > 2)) {
            out.push([knots[knots.length - 1], knots[0]]);
        }

        return out;
    }

    // The point at t of the curve from knot a to knot b.
    function cubicAt(a, b, t) {
        var m = 1 - t;

        return [m * m * m * a.x + 3 * m * m * t * a.ox + 3 * m * t * t * b.ix + t * t * t * b.x,
            m * m * m * a.y + 3 * m * m * t * a.oy + 3 * m * t * t * b.iy + t * t * t * b.y];
    }

    function knotsD(knots, closed) {
        if (!knots.length) {
            return '';
        }

        var d = 'M' + rnd(knots[0].x) + ' ' + rnd(knots[0].y);

        segments(knots, closed).forEach(function (s) {
            d += 'C' + rnd(s[0].ox) + ' ' + rnd(s[0].oy) + ' ' + rnd(s[1].ix) + ' ' + rnd(s[1].iy) + ' ' + rnd(s[1].x) + ' ' + rnd(s[1].y);
        });

        return d + ((closed && (knots.length > 2)) ? 'Z' : ((knots.length === 1) ? 'h0.01' : ''));
    }

    // Points along the curve, n per segment.
    function curvePoints(knots, closed, n) {
        var pts = knots.length ? [[knots[0].x, knots[0].y]] : [];

        segments(knots, closed).forEach(function (s) {
            for (var k = 1; k <= n; k++) {
                pts.push(cubicAt(s[0], s[1], k / n));
            }
        });

        return pts;
    }

    function knotBounds(knots, closed) {
        var pts = curvePoints(knots, closed, 24), xs = pts.map(function (p) { return p[0]; }), ys = pts.map(function (p) { return p[1]; });
        var r6 = function (v) { return Math.round(v * 1e6) / 1e6; }, x = r6(Math.min.apply(null, xs)), y = r6(Math.min.apply(null, ys));

        return { x: x, y: y, w: r6(Math.max.apply(null, xs)) - x, h: r6(Math.max.apply(null, ys)) - y };
    }

    function moveKnots(knots, fx, fy) {
        return knots.map(function (k) {
            var a = fx(k.x, k.y), i = fx(k.ix, k.iy), o = fx(k.ox, k.oy);

            return { x: a[0], y: a[1], ix: i[0], iy: i[1], ox: o[0], oy: o[1], s: !!k.s };
        });
    }

    function frac(v, size) {
        return Math.round(v / size * 1e5) / 1e5;
    }

    // A new path's box from knots in the rotated space: the box around its
    // curve, at least a pixel each way.
    function pathLayer(knots, closed) {
        var b = knotBounds(knots, closed), w = Math.max(1, b.w), h = Math.max(1, b.h), x = b.x + b.w / 2 - w / 2, y = b.y + b.h / 2 - h / 2;

        return {
            x: x, y: y, w: w, h: h, rot: 0, closed: !!closed,
            knots: moveKnots(knots, function (px, py) { return [frac(px - x, w), frac(py - y, h)]; })
        };
    }

    // A path's knots in its box's frame (pixels, 0, 0 its corner).
    function pathKnots(l) {
        return moveKnots(l.knots || [], function (u, v) { return [u * l.w, v * l.h]; });
    }

    // A path's box and knots after its knots (in its box's frame) changed:
    // the box fits the curve again, its angle and mirror kept.
    // subs: the path's other contours ({ knots, closed }, knots in its
    // box's frame), else the layer's own; the box fits them all and they
    // come back as parts of it too.
    function refitPath(l, knots, subs) {
        var more = subs || subKnots(l), b = knotBounds(knots, l.closed);

        more.forEach(function (sub) {
            var o = knotBounds(sub.knots, sub.closed), x1 = Math.max(b.x + b.w, o.x + o.w), y1 = Math.max(b.y + b.h, o.y + o.h);

            b.x = Math.min(b.x, o.x);
            b.y = Math.min(b.y, o.y);
            b.w = x1 - b.x;
            b.h = y1 - b.y;
        });

        var w = Math.max(1, b.w), h = Math.max(1, b.h), x0 = b.x + b.w / 2 - w / 2, y0 = b.y + b.h / 2 - h / 2, c = drawnPoint(l, x0 + w / 2, y0 + h / 2);
        var part = function (px, py) { return [frac(px - x0, w), frac(py - y0, h)]; };
        var out = { x: c[0] - w / 2, y: c[1] - h / 2, w: w, h: h, knots: moveKnots(knots, part) };

        if (more.length) {
            out.subs = more.map(function (sub) { return { knots: moveKnots(sub.knots, part), closed: !!sub.closed }; });
        }

        // The eraser's mask stays where it was on the document.
        if (eraseOn(l)) {
            out.erase = eraseShift(l, x0, y0, w, h);
        }

        return out;
    }

    // A path's other contours (outlined letters, their holes) in its box's
    // frame, as pathKnots() gives the first.
    function subKnots(l) {
        return (l.subs || []).map(function (sub) {
            return { knots: moveKnots(sub.knots || [], function (u, v) { return [u * l.w, v * l.h]; }), closed: !!sub.closed };
        });
    }

    function pathShape(l) {
        return {
            d: knotsD(pathKnots(l), !!l.closed) + subKnots(l).map(function (sub) { return knotsD(sub.knots, sub.closed); }).join(''),
            head: null, closed: !!l.closed
        };
    }

    // Knot i made smooth (handles along its neighbours' direction, a sixth
    // of their distance each way) or a corner (handles on the point).
    function smoothKnot(knots, i, closed) {
        var n = knots.length, k = knots[i], prev = knots[i - 1] || (closed ? knots[n - 1] : k), next = knots[i + 1] || (closed ? knots[0] : k);
        var tx = (next.x - prev.x) / 6, ty = (next.y - prev.y) / 6, out = knots.slice();

        out[i] = { x: k.x, y: k.y, ix: k.x - tx, iy: k.y - ty, ox: k.x + tx, oy: k.y + ty, s: true };

        return out;
    }

    function cornerKnot(knots, i) {
        var out = knots.slice();

        out[i] = knot(knots[i].x, knots[i].y, false);

        return out;
    }

    // A knot's point moved to x, y, its handles with it.
    function moveKnot(k, x, y) {
        var dx = x - k.x, dy = y - k.y;

        return { x: x, y: y, ix: k.ix + dx, iy: k.iy + dy, ox: k.ox + dx, oy: k.oy + dy, s: !!k.s };
    }

    // A knot's handle (which: 'i' or 'o') moved to x, y; a smooth knot turns
    // the other handle to stay in line, keeping its length.
    function moveHandle(k, which, x, y) {
        var out = { x: k.x, y: k.y, ix: k.ix, iy: k.iy, ox: k.ox, oy: k.oy, s: !!k.s }, other = (which === 'i') ? 'o' : 'i';

        out[which + 'x'] = x;
        out[which + 'y'] = y;

        if (k.s) {
            var len = Math.hypot(k[other + 'x'] - k.x, k[other + 'y'] - k.y), dx = k.x - x, dy = k.y - y, d = Math.hypot(dx, dy);

            if (d > 1e-9) {
                out[other + 'x'] = k.x + dx / d * len;
                out[other + 'y'] = k.y + dy / d * len;
            }
        }

        return out;
    }

    // The nearest point of the curve to p: its segment, t and distance.
    function nearestOnPath(knots, closed, p) {
        var best = { seg: -1, t: 0, d: Infinity };

        segments(knots, closed).forEach(function (s, i) {
            for (var k = 0; k <= 32; k++) {
                var q = cubicAt(s[0], s[1], k / 32), d = Math.hypot(q[0] - p[0], q[1] - p[1]);

                if (d < best.d) {
                    best = { seg: i, t: k / 32, d: d };
                }
            }
        });

        return best;
    }

    // A knot added at t of segment seg without changing the curve.
    function splitAt(knots, closed, seg, t) {
        var a = knots[seg], j = (seg + 1) % knots.length, b = knots[j];
        var lerp = function (p, q) { return [p[0] + (q[0] - p[0]) * t, p[1] + (q[1] - p[1]) * t]; };
        var p0 = [a.x, a.y], p1 = [a.ox, a.oy], p2 = [b.ix, b.iy], p3 = [b.x, b.y];
        var q0 = lerp(p0, p1), q1 = lerp(p1, p2), q2 = lerp(p2, p3), r0 = lerp(q0, q1), r1 = lerp(q1, q2), s = lerp(r0, r1);
        var out = knots.slice();

        out[seg] = { x: a.x, y: a.y, ix: a.ix, iy: a.iy, ox: q0[0], oy: q0[1], s: !!a.s };
        out[j] = { x: b.x, y: b.y, ix: q2[0], iy: q2[1], ox: b.ox, oy: b.oy, s: !!b.s };
        out.splice(seg + 1, 0, { x: s[0], y: s[1], ix: r0[0], iy: r0[1], ox: r1[0], oy: r1[1], s: true });

        return out;
    }

    // A drawn layer's outline as knots in its box's frame, and whether it
    // closes: "convert to path". Curves keep their shape (an ellipse, a
    // rounded box); a line keeps its ends, a pen stroke its smoothed points.
    function shapeKnots(l) {
        var w = l.w, h = l.h, r = clamp(Number(l.radius) || 0, 0, Math.min(w, h) / 2), c = KAPPA, pts, ks, i;

        if (l.type === 'ellipse') {
            var rx = w / 2, ry = h / 2;

            return { closed: true, knots: [
                { x: rx, y: 0, ix: rx - rx * c, iy: 0, ox: rx + rx * c, oy: 0, s: true },
                { x: w, y: ry, ix: w, iy: ry - ry * c, ox: w, oy: ry + ry * c, s: true },
                { x: rx, y: h, ix: rx + rx * c, iy: h, ox: rx - rx * c, oy: h, s: true },
                { x: 0, y: ry, ix: 0, iy: ry + ry * c, ox: 0, oy: ry - ry * c, s: true }
            ] };
        }

        if ((l.type === 'rect') && r) {
            var corner = function (ax, ay, bx, by, cx, cy) {
                // From (ax, ay) round the corner (bx, by) to (cx, cy).
                return [
                    { x: ax, y: ay, ix: ax, iy: ay, ox: ax + (bx - ax) * c, oy: ay + (by - ay) * c, s: false },
                    { x: cx, y: cy, ix: cx + (bx - cx) * c, iy: cy + (by - cy) * c, ox: cx, oy: cy, s: false }
                ];
            };

            return { closed: true, knots: [].concat(
                corner(w - r, 0, w, 0, w, r), corner(w, h - r, w, h, w - r, h), corner(r, h, 0, h, 0, h - r), corner(0, r, 0, 0, r, 0)) };
        }

        if (LINE_KINDS.indexOf(l.type) >= 0) {
            return { closed: false, knots: [knot(0, h / 2), knot(w, h / 2)] };
        }

        if (l.type === 'pen') {
            pts = tracePoints(l);
            ks = pts.map(function (p) { return knot(p[0], p[1]); });

            for (i = 0; i < ks.length; i++) {
                ks = smoothKnot(ks, i, false);
            }

            return { closed: false, knots: ks };
        }

        pts = outline(l)[0].slice(0, -1);

        return { closed: true, knots: pts.map(function (p) { return knot(p[0], p[1]); }) };
    }

    // -- scissors --

    // A cut this close to a knot (in t) falls on the knot.
    var CUT_EPS = 1e-4;

    // The nearest point of the curve to p as nearestOnPath(), its t refined
    // between the sampled steps around it: the place a click cuts.
    function nearestCut(knots, closed, p) {
        var best = nearestOnPath(knots, closed, p), segs = segments(knots, closed), s = segs[best.seg];

        if (!s) {
            return best;
        }

        var dist = function (t) { var q = cubicAt(s[0], s[1], t); return Math.hypot(q[0] - p[0], q[1] - p[1]); };
        var lo = Math.max(0, best.t - 1 / 32), hi = Math.min(1, best.t + 1 / 32);

        for (var i = 0; i < 48; i++) {
            var a = lo + (hi - lo) / 3, b = hi - (hi - lo) / 3;

            if (dist(a) < dist(b)) {
                hi = b;
            } else {
                lo = a;
            }
        }

        var t = (lo + hi) / 2, d = dist(t);

        return (d <= best.d) ? { seg: best.seg, t: t, d: d } : best;
    }

    // Where the line from a to b crosses the curve: [{ seg, t }] in the
    // curve's order, a crossing on a knot counted once.
    function lineCuts(knots, closed, a, b) {
        var dx = b[0] - a[0], dy = b[1] - a[1], N = 64, out = [], n = knots.length;
        var side = function (q) { return dx * (q[1] - a[1]) - dy * (q[0] - a[0]); };

        if (Math.hypot(dx, dy) < 1e-9) {
            return out;
        }

        segments(knots, closed).forEach(function (s, seg) {
            var at = function (t) { return cubicAt(s[0], s[1], t); }, p = at(0);

            for (var i = 0; i < N; i++) {
                var q = at((i + 1) / N), fp = side(p), fq = side(q);

                // A sign change (or a sample on the line) between the two
                // samples, half-open so a shared sample counts once.
                if (((fp <= 0) && (fq > 0)) || ((fp >= 0) && (fq < 0))) {
                    var lo = i / N, hi = (i + 1) / N, flo = fp, t = (fp === 0) ? lo : -1;

                    for (var j = 0; (t < 0) && (j < 40); j++) {
                        var mid = (lo + hi) / 2, fm = side(at(mid));

                        if (fm === 0) {
                            t = mid;
                        } else if ((fm < 0) === (flo < 0)) {
                            lo = mid;
                            flo = fm;
                        } else {
                            hi = mid;
                        }
                    }

                    t = (t < 0) ? (lo + hi) / 2 : t;

                    var c = at(t);
                    var u = ((c[0] - a[0]) * dx + (c[1] - a[1]) * dy) / (dx * dx + dy * dy);

                    if ((u >= -1e-9) && (u <= 1 + 1e-9)) {
                        if (t > 1 - CUT_EPS) {
                            // On the next knot: as the next segment's start.
                            out.push((seg + 1 < n) || !closed ? { seg: seg + 1, t: 0 } : { seg: 0, t: 0 });
                        } else {
                            out.push({ seg: seg, t: (t < CUT_EPS) ? 0 : t });
                        }
                    }
                }

                p = q;
            }
        });

        out.sort(function (x, y) { return (x.seg - y.seg) || (x.t - y.t); });

        return out.filter(function (c, i) {
            var o = out[i - 1];

            return !o || (o.seg !== c.seg) || (c.t - o.t > CUT_EPS);
        });
    }

    // The knots cut at cuts ([{ seg, t }]): open pieces [{ knots, closed }]
    // in the curve's order, each cut end a corner without the handle past
    // it. A closed path opens at its first cut; a cut on an end of an open
    // path does nothing. Null when nothing is cut.
    function cutKnots(knots, closed, cuts) {
        var n = knots.length, ks = knots.slice(), marks = knots.map(function () { return false; }), bySeg = {};

        if (n < 2) {
            return null;
        }

        (cuts || []).forEach(function (c) {
            var seg = Number(c.seg), t = Number(c.t);

            if (!(seg >= 0) || (seg >= (closed ? n : n - 1)) || !(t >= 0) || !(t <= 1)) {
                return;
            }

            if (t < CUT_EPS) {
                marks[seg] = true;
            } else if (t > 1 - CUT_EPS) {
                marks[(seg + 1) % n] = true;
            } else {
                (bySeg[seg] = bySeg[seg] || []).push(t);
            }
        });

        // Later segments first, the larger t first in a segment: the knots
        // before stay where they are, and the rest of a split segment runs
        // from 0 to the last split's t.
        Object.keys(bySeg).map(Number).sort(function (x, y) { return y - x; }).forEach(function (seg) {
            var ts = bySeg[seg].sort(function (x, y) { return y - x; }), span = 1;

            ts.forEach(function (t) {
                if (span - t < CUT_EPS * span) {
                    return;
                }

                ks = splitAt(ks, closed, seg, t / span);
                marks.splice(seg + 1, 0, true);
                span = t;
            });
        });

        var at = [];

        marks.forEach(function (m, i) {
            if (m && (closed || ((i > 0) && (i < ks.length - 1)))) {
                at.push(i);
            }
        });

        if (!at.length) {
            return null;
        }

        var seq = ks, bounds;

        if (closed) {
            var first = at[0];

            seq = ks.slice(first).concat(ks.slice(0, first), [ks[first]]);
            bounds = at.map(function (i) { return i - first; }).concat([seq.length - 1]);
        } else {
            bounds = [0].concat(at, [ks.length - 1]);
        }

        var pieces = [];

        for (var i = 0; i < bounds.length - 1; i++) {
            var part = seq.slice(bounds[i], bounds[i + 1] + 1).map(function (q) {
                return { x: q.x, y: q.y, ix: q.ix, iy: q.iy, ox: q.ox, oy: q.oy, s: !!q.s };
            });
            var a = part[0], b = part[part.length - 1];

            a.ix = a.x;
            a.iy = a.y;
            a.s = false;
            b.ox = b.x;
            b.oy = b.y;
            b.s = false;
            pieces.push({ knots: part, closed: false });
        }

        return pieces;
    }

    var VECTOR = {
        segments: segments, cubicAt: cubicAt, knotsD: knotsD, curvePoints: curvePoints, knotBounds: knotBounds, pathLayer: pathLayer,
        pathKnots: pathKnots, subKnots: subKnots, refitPath: refitPath, pathShape: pathShape, smoothKnot: smoothKnot, cornerKnot: cornerKnot,
        moveKnot: moveKnot, moveHandle: moveHandle, nearestOnPath: nearestOnPath, splitAt: splitAt, shapeKnots: shapeKnots,
        nearestCut: nearestCut, lineCuts: lineCuts, cutKnots: cutKnots
    };

    // -- SVG open and save (pg_image_editor_svg.js) --

    // A length of an SVG root (px, unitless or pt/in/cm/mm), or 0 for a
    // percentage or nothing.
    function svgLength(value) {
        var m = /^\s*([0-9]*\.?[0-9]+(?:e[-+]?[0-9]+)?)\s*(px|pt|pc|in|cm|mm)?\s*$/i.exec(String(value || ''));
        var unit = { px: 1, pt: 4 / 3, pc: 16, 'in': 96, cm: 96 / 2.54, mm: 96 / 25.4 };

        return m ? Number(m[1]) * (m[2] ? unit[m[2].toLowerCase()] : 1) : 0;
    }

    // The numbers of a list attribute (viewBox, points, a transform's).
    function svgNumbers(value) {
        return (String(value || '').match(/[-+]?(?:[0-9]*\.[0-9]+|[0-9]+\.?)(?:e[-+]?[0-9]+)?/gi) || []).map(Number);
    }

    // The length attributes a drawing's elements are placed and sized by, and
    // what their percentages are of: the width (0), the height (1) or the
    // diagonal (2).
    var SVG_LENGTHS = { x: 0, x1: 0, x2: 0, cx: 0, fx: 0, rx: 0, dx: 0, width: 0, y: 1, y1: 1, y2: 1, cy: 1, fy: 1, ry: 1, dy: 1, height: 1, r: 2, 'stroke-width': 2, 'stroke-dashoffset': 2 };

    // A length attribute (or a list of them) with its units and percentages
    // as plain numbers, a percentage as its share of whole; what is no such
    // length (ems, words), and a percentage where whole is null, as it is.
    function svgPlain(value, whole) {
        value = String((value === undefined) || (value === null) ? '' : value);

        if (!/[0-9](?:%|px|pt|pc|in|cm|mm)/i.test(value)) {
            return value;
        }

        var units = { '': 1, px: 1, pt: 4 / 3, pc: 16, 'in': 96, cm: 96 / 2.54, mm: 96 / 25.4 }, known = true;
        var out = value.trim().split(/[\s,]+/).map(function (one) {
            var m = /^([-+]?[0-9]*\.?[0-9]+(?:e[-+]?[0-9]+)?)(%|px|pt|pc|in|cm|mm)?$/i.exec(one), unit = m ? (m[2] || '').toLowerCase() : '';

            if (!m || ((unit === '%') && ((whole === null) || (whole === undefined)))) {
                known = false;

                return '';
            }

            return String(Math.round(Number(m[1]) * ((unit === '%') ? whole / 100 : units[unit]) * 1e6) / 1e6);
        });

        return known ? out.join(' ') : value;
    }

    // An SVG root's artboard (w, h, whole pixels within the editor's sizes)
    // and the matrix from its user space (the view box) to the artboard;
    // the view box fits as preserveAspectRatio (ratio) says: centred, keeping
    // its ratio, unless told otherwise. view: the width and height its
    // percentages are of.
    function svgRoot(width, height, viewBox, ratio) {
        var vb = svgNumbers(viewBox), w = svgLength(width), h = svgLength(height);

        vb = ((vb.length === 4) && (vb[2] > 0) && (vb[3] > 0)) ? vb : null;

        if (!w && !h) {
            w = vb ? vb[2] : 300;
            h = vb ? vb[3] : 150;
        } else if (!w) {
            w = vb ? h * vb[2] / vb[3] : h;
        } else if (!h) {
            h = vb ? w * vb[3] / vb[2] : w;
        }

        var aw = Math.round(clamp(w, SIZE_MIN, SIZE_MAX)), ah = Math.round(clamp(h, SIZE_MIN, SIZE_MAX));

        if (!vb) {
            return { w: aw, h: ah, m: scale(aw / w, ah / h), view: [w, h] };
        }

        var fit = /^\s*(none|x(Min|Mid|Max)Y(Min|Mid|Max))(?:\s+(meet|slice))?\s*$/.exec(String(ratio || '')) || ['', '', 'Mid', 'Mid'];
        var kx = aw / vb[2], ky = ah / vb[3], share = { Min: 0, Mid: 0.5, Max: 1 };

        if (fit[1] === 'none') {
            return { w: aw, h: ah, m: [kx, 0, 0, ky, -vb[0] * kx, -vb[1] * ky], view: [vb[2], vb[3]] };
        }

        var k = (fit[4] === 'slice') ? Math.max(kx, ky) : Math.min(kx, ky);

        return { w: aw, h: ah, m: [k, 0, 0, k, (aw - vb[2] * k) * share[fit[2]] - vb[0] * k, (ah - vb[3] * k) * share[fit[3]] - vb[1] * k], view: [vb[2], vb[3]] };
    }

    // Presentation attributes a root passes down to its children; those that
    // are of the drawing as a whole.
    var SVG_INHERITED = ['fill', 'fill-opacity', 'fill-rule', 'stroke', 'stroke-width', 'stroke-opacity', 'stroke-linecap', 'stroke-linejoin',
        'stroke-miterlimit', 'stroke-dasharray', 'stroke-dashoffset', 'font-family', 'font-size', 'font-weight', 'font-style', 'font-variant',
        'font-stretch', 'text-anchor', 'color', 'clip-rule', 'visibility', 'letter-spacing', 'word-spacing', 'text-decoration',
        'dominant-baseline', 'direction', 'writing-mode', 'paint-order', 'shape-rendering', 'text-rendering', 'image-rendering',
        'marker-start', 'marker-mid', 'marker-end', 'color-interpolation-filters'];
    var SVG_WHOLE = ['opacity', 'clip-path', 'mask', 'filter'];

    // The look a drawing's root gives it (name => value): its presentation
    // attributes, over them the rules of the style sheet that name the root
    // itself (by its id, its classes or both), over those its style
    // attribute.
    function svgRootLook(attributes, css) {
        var names = SVG_INHERITED.concat(SVG_WHOLE), id = String(attributes.id || ''), classes = String(attributes['class'] || '').trim().split(/\s+/), look = {};
        var put = function (text) {
            String(text || '').split(';').forEach(function (declaration) {
                var at = declaration.indexOf(':'), name = declaration.slice(0, Math.max(0, at)).trim().toLowerCase();
                var value = declaration.slice(at + 1).replace(/!\s*important\s*$/i, '').trim();

                if (value && (names.indexOf(name) >= 0)) {
                    look[name] = value;
                }
            });
        };

        names.forEach(function (name) {
            if ((attributes[name] !== undefined) && (attributes[name] !== null)) {
                look[name] = String(attributes[name]);
            }
        });

        var re = /([^{}]+)\{([^{}]*)\}/g, rule;
        var ofRoot = function (selector) {
            var at = selector.trim(), scope = '#' + id;

            // The sanitizer writes a rule on a class of the root under the
            // root's id too ("#id .icon").
            if (id && (at.indexOf(scope) === 0)) {
                var rest = at;

                while (rest.indexOf(scope) === 0) {
                    rest = rest.slice(scope.length);
                }
                at = /^\s/.test(rest) ? rest.trim() : at;
            }

            var m = at && /^(?:#([a-zA-Z0-9_-]+))?((?:\.[a-zA-Z0-9_-]+)*)$/.exec(at);

            return !!m && (!m[1] || (m[1] === id)) && m[2].split('.').every(function (c) { return !c || (classes.indexOf(c) >= 0); });
        };

        while ((rule = re.exec(String(css || ''))) !== null) {
            if (rule[1].split(',').some(ofRoot)) {
                put(rule[2]);
            }
        }

        put(attributes.style);

        return look;
    }

    // An opacity as written (a number or a percentage) from 0 to 1, 1 for
    // anything else.
    function svgOpacity(value) {
        var m = /^\s*([0-9]*\.?[0-9]+)\s*(%?)\s*$/.exec(String((value === undefined) || (value === null) ? '' : value));

        return m ? Math.min(1, Number(m[1]) / (m[2] ? 100 : 1)) : 1;
    }

    // Whether a style attribute, or a rule of the style sheets, sets a
    // property: it goes over the attribute of that name.
    function svgStyled(style, css, name) {
        var bodies = [String(style || '')], re = /\{([^{}]*)\}/g, m;

        while ((m = re.exec(String(css || ''))) !== null) {
            bodies.push(m[1]);
        }

        return bodies.some(function (body) {
            return body.split(';').some(function (declaration) { return declaration.split(':')[0].trim().toLowerCase() === name; });
        });
    }

    // A paint as the colour control knows it: '#rrggbb', 'transparent' for
    // none, anything else (a gradient, a named colour) as it is.
    function svgSwatch(value) {
        var c = shadowHex(value);

        return (value === 'none') ? 'transparent' : (c ? c.hex : String(value || ''));
    }

    // The opacity an element of these attributes gets with its layer's
    // (share) on it, and whether it must be written into the style
    // attribute: one there, or in a rule, goes over the attribute.
    function svgFade(attributes, css, share) {
        var own = svgOpacity(svgRootLook(attributes, css).opacity), plain = svgOpacity(attributes.opacity);
        var styled = svgRootLook({ id: attributes.id, 'class': attributes['class'], style: attributes.style }, css).opacity !== undefined;

        return { value: Math.round(share * (styled ? own : plain) * 1000) / 1000, style: styled };
    }

    // A transform attribute as a matrix.
    function svgTransform(value) {
        var m = [1, 0, 0, 1, 0, 0], re = /(matrix|translate|scale|rotate|skewX|skewY)\s*\(([^)]*)\)/g, f;

        while ((f = re.exec(String(value || ''))) !== null) {
            var n = svgNumbers(f[2]), step = null;

            if ((f[1] === 'matrix') && (n.length === 6)) {
                step = n;
            } else if (f[1] === 'translate') {
                step = translate(n[0] || 0, n[1] || 0);
            } else if (f[1] === 'scale') {
                step = scale((n[0] === undefined) ? 1 : n[0], (n[1] === undefined) ? n[0] : n[1]);
            } else if (f[1] === 'rotate') {
                step = (n.length >= 3) ? mul(translate(n[1], n[2]), mul(rotate(n[0] || 0), translate(-n[1], -n[2]))) : rotate(n[0] || 0);
            } else if (f[1] === 'skewX') {
                step = [1, 0, Math.tan((n[0] || 0) * Math.PI / 180), 1, 0, 0];
            } else if (f[1] === 'skewY') {
                step = [1, Math.tan((n[0] || 0) * Math.PI / 180), 0, 1, 0, 0];
            }

            if (step) {
                m = mul(m, step);
            }
        }

        return m;
    }

    // A box of the element's own space at least a unit wide and high, so a
    // straight line still has a box to scale.
    function svgOwnBox(b) {
        var box = { x: b.x, y: b.y, w: b.w, h: b.h };

        if (!(box.w >= 1)) {
            box.x -= (1 - (box.w || 0)) / 2;
            box.w = 1;
        }

        if (!(box.h >= 1)) {
            box.y -= (1 - (box.h || 0)) / 2;
            box.h = 1;
        }

        return box;
    }

    // A layer's box (x, y, w, h, rot, mirror) for an element whose own box
    // vb is drawn through matrix m; null when m skews, as a box cannot.
    function svgPlace(vb, m) {
        var a = m[0], b = m[1], c = m[2], d = m[3], sx = Math.hypot(a, b), det = a * d - b * c;

        if ((sx < 1e-9) || (Math.abs(det) < 1e-12) || (Math.abs(a * c + b * d) > 1e-6 * sx * Math.hypot(c, d))) {
            return null;
        }

        var rot = Math.atan2(b, a) * 180 / Math.PI, mirror = det < 0, sy = Math.abs(det) / sx;

        if (mirror) {
            rot += 180;
        }

        rot = ((rot + 540) % 360) - 180;

        var w = vb.w * sx, h = vb.h * sy, centre = apply(m, vb.x + vb.w / 2, vb.y + vb.h / 2);
        var box = { x: centre[0] - w / 2, y: centre[1] - h / 2, w: w, h: h, rot: Math.round(rot * 1e6) / 1e6 };

        if (mirror) {
            box.mirror = true;
        }

        return box;
    }

    // The matrix that draws an SVG layer's element (its own box vb) into the
    // layer's box: turned around the box's centre, mirrored inside it.
    function svgMatrix(l) {
        var vb = l.vb, m = translate(l.x, l.y);

        if (l.rot) {
            m = mul(m, mul(translate(l.w / 2, l.h / 2), mul(rotate(l.rot), translate(-l.w / 2, -l.h / 2))));
        }

        if (l.mirror) {
            m = mul(m, [-1, 0, 0, 1, l.w, 0]);
        }

        return mul(m, mul(scale(l.w / vb.w, l.h / vb.h), translate(-vb.x, -vb.y)));
    }

    // The same as a transform attribute.
    function svgMatrixText(m) {
        return 'matrix(' + m.map(function (n) { return Math.round(n * 1e6) / 1e6; }).join(' ') + ')';
    }

    // Text for an attribute value or a text node.
    function svgEscape(s) {
        return String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }

    // A whole SVG file: its size, the root's id (which its style rules are
    // scoped to), the artboard's fill, the kept definitions and the layers'
    // markup, in order.
    function svgFile(w, h, background, defs, bodies, id) {
        var fill = (background && (background !== 'transparent')) ? '<rect width="' + w + '" height="' + h + '" fill="' + svgEscape(background) + '"/>' : '';

        return '<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink"' + (id ? ' id="' + svgEscape(id) + '"' : '') + ' width="' + w + '" height="' + h + '" viewBox="0 0 ' + w + ' ' + h + '">'
            + (defs || '') + fill + bodies.join('') + '</svg>';
    }

    // -- An SVG layer's whole picture --

    // Elements that draw nothing where they stand, and those whose outline
    // has corners or ends that stand out of it.
    var SVG_UNDRAWN = ['defs', 'style', 'title', 'desc', 'metadata', 'clipPath', 'mask', 'marker', 'symbol', 'pattern', 'filter', 'linearGradient', 'radialGradient'];
    var SVG_SHAPES = ['path', 'line', 'polyline', 'polygon', 'rect', 'circle', 'ellipse', 'text'];
    var SVG_MARKED = ['path', 'line', 'polyline', 'polygon'];
    var SVG_PASSED = ['stroke', 'stroke-width', 'stroke-linecap', 'stroke-linejoin', 'stroke-miterlimit', 'font-size', 'marker-start', 'marker-mid', 'marker-end'];
    var SVG_FONT_SIZES = { 'xx-small': 9, 'x-small': 10, small: 13, medium: 16, large: 18, 'x-large': 24, 'xx-large': 32, 'xxx-large': 48 };
    var SVG_VISITS = 20000;

    // Markup text with its entities as the letters they stand for; a
    // numbered one as any letter, as text is only counted here.
    function svgDecode(text) {
        var named = { lt: '<', gt: '>', quot: '"', apos: "'", amp: '&' };

        return String(text).replace(/&(?:(lt|gt|quot|apos|amp)|#[0-9a-fA-FxX]+);/g, function (all, name) { return name ? named[name] : '_'; });
    }

    // Markup as a tree of { name, attrs, kids, text }. The kept markup is
    // written by a serializer, so it is well formed.
    function svgTree(text) {
        var root = { name: '', attrs: {}, kids: [], text: '' }, open = [root], last = 0, m;
        var re = /<(\/?)([A-Za-z_][\w:.-]*)([^"'<>]*(?:"[^"]*"[^"'<>]*|'[^']*'[^"'<>]*)*)>/g;
        var add = function (s) {
            if (s) {
                open[open.length - 1].kids.push({ name: '#text', attrs: {}, kids: [], text: svgDecode(s) });
            }
        };

        text = String(text || '').replace(/<!--[\s\S]*?-->|<\?[\s\S]*?\?>/g, '').replace(/<!\[CDATA\[([\s\S]*?)\]\]>/g, function (all, s) { return s.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;'); });

        while ((m = re.exec(text)) !== null) {
            add(text.slice(last, m.index));
            last = re.lastIndex;

            if (m[1]) {
                if (open.length > 1) {
                    open.pop();
                }
                continue;
            }

            var node = { name: m[2].replace(/^.*:/, ''), attrs: {}, kids: [], text: '' }, at = /([\w:.-]+)\s*=\s*(?:"([^"]*)"|'([^']*)')/g, a;

            while ((a = at.exec(m[3])) !== null) {
                node.attrs[a[1]] = svgDecode((a[2] === undefined) ? a[3] : a[2]);
            }

            open[open.length - 1].kids.push(node);

            if (!/\/\s*$/.test(m[3])) {
                open.push(node);
            }
        }

        return root;
    }

    // Style declarations as { property: value }.
    function svgStyle(text) {
        var out = {};

        String(text || '').split(';').forEach(function (d) {
            var at = d.indexOf(':'), v = (at > 0) ? d.slice(at + 1).replace(/!\s*important/i, '').trim() : '';

            if (v) {
                out[d.slice(0, at).trim().toLowerCase()] = v;
            }
        });

        return out;
    }

    // The rules of a style sheet as [{ tag, id, classes, style }], by what
    // the last part of each selector names: what it hangs on (a parent, a
    // state) is not checked, so a rule may count where it does not apply,
    // which only makes a picture larger.
    function svgRules(css) {
        var out = [], re = /([^{}]+)\{([^{}]*)\}/g, m;

        css = String(css || '').replace(/\/\*[\s\S]*?\*\//g, '');

        while ((m = re.exec(css)) !== null) {
            var style = svgStyle(m[2]);

            m[1].split(',').forEach(function (s) {
                var part = s.trim().split(/[\s>+~]+/).pop() || '', plain = part.replace(/\[[^\]]*\]|::?[\w-]+(?:\([^)]*\))?/g, '');
                var name = /^(?:\*|[A-Za-z][\w-]*)?/.exec(plain)[0], rest = plain.slice(name.length), ids = rest.match(/#[\w-]+/g) || [];

                if (part && /^(?:[#.][\w-]+)*$/.test(rest)) {
                    out.push({ tag: (name === '*') ? '' : name, id: ids.length ? ids[0].slice(1) : '', classes: (rest.match(/\.[\w-]+/g) || []).map(function (c) { return c.slice(1); }), style: style });
                }
            });
        }

        return out;
    }

    // A length in user units: em of the font size, a percentage of whole;
    // null when it is none.
    function svgUnits(value, em, whole) {
        var m = /^\s*([-+]?(?:[0-9]*\.[0-9]+|[0-9]+\.?)(?:e[-+]?[0-9]+)?)\s*(px|pt|pc|in|cm|mm|em|rem|ex|ch|%)?\s*$/i.exec(String(value));
        var unit = { px: 1, pt: 4 / 3, pc: 16, 'in': 96, cm: 96 / 2.54, mm: 96 / 25.4, em: em, rem: 16, ex: em / 2, ch: em / 2, '%': whole / 100 };

        return m ? Number(m[1]) * (m[2] ? unit[m[2].toLowerCase()] : 1) : null;
    }

    // The ids a value's url()s name.
    function svgUrls(value) {
        var out = [], re = /url\(\s*["']?#([^"')\s]+)/g, m;

        while ((m = re.exec(String(value))) !== null) {
            out.push(m[1]);
        }

        return out;
    }

    // How far a drawing paints out of its geometry box vb, to each side, in
    // vb's units: [x, y]. A stroke's half with its square ends and pointed
    // corners, markers, a filter's blur and offset inside its region, letters
    // wider or taller than their line. It answers at least what is painted,
    // never less: what cannot be told from the markup counts as larger.
    //
    // Each element's reach is worked out from the bottom up and taken
    // through its transform, so a turned stroke counts as it lies; the boxes
    // inside are no larger than vb, which bounds what is a share of a box.
    // per is the units of vb one pixel of the board takes, across and down,
    // for a stroke that keeps its width. pg_image_draw_svg_reach() is its
    // twin.
    function svgReach(markup, defs, rootId, vb, per) {
        var byId = {}, rules = [], outer = [0, 0], left = SVG_VISITS, whole = Math.hypot(vb.w, vb.h) / Math.SQRT2;
        var index = function (n) {
            if (n.attrs.id && !Object.prototype.hasOwnProperty.call(byId, n.attrs.id)) {
                byId[n.attrs.id] = n;
            }

            if (n.name === 'style') {
                rules = rules.concat(svgRules(n.kids.map(function (k) { return k.text; }).join('')));
            }

            n.kids.forEach(index);
        };
        var has = function (list, v) { return list.indexOf(v) >= 0; };
        var most = function (a, b) { return [Math.max(a[0], b[0]), Math.max(a[1], b[1])]; };
        var target = function (id) { return Object.prototype.hasOwnProperty.call(byId, id) ? byId[id] : null; };
        // Every value a property may have on n: its style attribute's, else
        // those of the rules that name it, else its attribute's.
        var values = function (n, name, style) {
            var out = [], classes;

            if (style[name] !== undefined) {
                return [style[name]];
            }

            classes = String(n.attrs['class'] || '').split(/\s+/);
            rules.forEach(function (r) {
                if ((r.style[name] !== undefined) && (!r.tag || (r.tag === n.name)) && (!r.id || (r.id === n.attrs.id)) && r.classes.every(function (c) { return has(classes, c); })) {
                    out.push(r.style[name]);
                }
            });

            return (out.length || (n.attrs[name] === undefined)) ? out : [n.attrs[name]];
        };
        // What n passes on: the properties its children take from it, its
        // font size as a number.
        var passed = function (n, from) {
            var style = svgStyle(n.attrs.style), out = {}, em = 0;

            SVG_PASSED.forEach(function (name) {
                var own = values(n, name, style).filter(function (v) { return v !== 'inherit'; });

                out[name] = own.length ? own : (from[name] || []);
            });
            out['font-size'].forEach(function (v) {
                var size = SVG_FONT_SIZES[v] || svgUnits(v, from.em, from.em);

                em = Math.max(em, (size === null) ? from.em : size);
            });
            // A size in em or % is taken once, not again by each child.
            out.em = out['font-size'].length ? em : from.em;
            out['font-size'] = out['font-size'].length ? [String(out.em)] : [];

            return out;
        };
        var largest = function (list, none, em) {
            return list.length ? Math.max.apply(null, list.map(function (v) {
                var u = svgUnits(v, em, whole);

                return (u === null) ? none : Math.max(0, u);
            })) : none;
        };
        // A marker's farthest corner from the point it stands on.
        var marker = function (n, width) {
            var a = n.attrs, mw = svgUnits(a.markerWidth, 16, whole), mh = svgUnits(a.markerHeight, 16, whole), b = svgNumbers(a.viewBox), sx = 1, sy = 1;

            mw = (mw === null) ? 3 : mw;
            mh = (mh === null) ? 3 : mh;

            if ((b.length !== 4) || !(b[2] > 0) || !(b[3] > 0)) {
                b = [0, 0, mw, mh];
            } else {
                sx = mw / b[2];
                sy = mh / b[3];

                if (!/none/.test(a.preserveAspectRatio || '')) {
                    sx = sy = Math.min(sx, sy);
                }
            }

            if (!(sx > 0) || !(sy > 0)) {
                return 0;
            }

            // The viewport around the view box, however it is aligned in it.
            var rx = svgNumbers(a.refX)[0] || 0, ry = svgNumbers(a.refY)[0] || 0, ox = mw / sx - b[2], oy = mh / sy - b[3];
            var dx = Math.max(Math.abs(b[0] - ox - rx), Math.abs(b[0] + b[2] + ox - rx)) * sx, dy = Math.max(Math.abs(b[1] - oy - ry), Math.abs(b[1] + b[3] + oy - ry)) * sy;

            // One that is not cut to its viewport may draw past it.
            return Math.hypot(dx, dy) * ((a.markerUnits === 'userSpaceOnUse') ? 1 : width) * (/visible|auto/.test(a.overflow || svgStyle(a.style).overflow || '') ? 2 : 1);
        };
        // reach after the filter f, on an element no larger than ext; its
        // region cuts it. A filter that paints where nothing was fills its
        // region.
        var filtered = function (f, reach, ext, m) {
            var a = f.attrs, k = (a.primitiveUnits === 'objectBoundingBox') ? ext : [1, 1], add = [0, 0], fills = false;
            var list = [['x', -0.1], ['y', -0.1], ['width', 1.2], ['height', 1.2]].map(function (r) {
                var n = svgNumbers(a[r[0]]);

                return n.length ? (/%/.test(a[r[0]]) ? n[0] / 100 : n[0]) : r[1];
            });

            f.kids.forEach(function (p) {
                var q = p.attrs, s, blur = [0, 0], by = [0, 0];

                if ((p.name === 'feGaussianBlur') || (p.name === 'feDropShadow')) {
                    s = svgNumbers(q.stdDeviation);
                    s = s.length ? s : [(p.name === 'feDropShadow') ? 2 : 0];
                    blur = [3 * s[0], 3 * ((s[1] === undefined) ? s[0] : s[1])];
                }

                if ((p.name === 'feOffset') || (p.name === 'feDropShadow')) {
                    s = (p.name === 'feDropShadow') ? 2 : 0;
                    by = ['dx', 'dy'].map(function (d) { var n = svgNumbers(q[d]); return Math.abs(n.length ? n[0] : s); });
                } else if ((p.name === 'feMorphology') && (q.operator === 'dilate')) {
                    s = svgNumbers(q.radius);
                    by = [s[0] || 0, ((s[1] === undefined) ? s[0] : s[1]) || 0];
                } else if (p.name === 'feDisplacementMap') {
                    s = Math.abs(svgNumbers(q.scale)[0] || 0);
                    by = [s, s];
                } else if (p.name === 'feConvolveMatrix') {
                    s = svgNumbers(q.order);
                    s = s.length ? s : [3];
                    by = [s[0], (s[1] === undefined) ? s[0] : s[1]];
                }

                add = [add[0] + (Math.max(0, blur[0]) + Math.max(0, by[0])) * k[0], add[1] + (Math.max(0, blur[1]) + Math.max(0, by[1])) * k[1]];
                fills = fills || has(['feFlood', 'feTurbulence', 'feTile', 'feDiffuseLighting', 'feSpecularLighting'], p.name)
                    || ((p.name === 'feColorMatrix') && (svgNumbers(q.values)[19] > 0)) || ((p.name === 'feComposite') && (svgNumbers(q.k4)[0] > 0))
                    || ((p.name === 'feComponentTransfer') && p.kids.some(function (c) { return c.name === 'feFuncA'; }));
            });

            if (a.filterUnits === 'userSpaceOnUse') {
                // The region's place is known only on the whole drawing.
                if (fills && a.width && a.height) {
                    var r = ['x', 'y', 'width', 'height'].map(function (d, i) { return svgUnits((a[d] === undefined) ? '-10%' : a[d], 16, (i % 2) ? vb.h : vb.w) || 0; });

                    [[0, 0], [1, 0], [0, 1], [1, 1]].forEach(function (c) {
                        var at = apply(m, r[0] + c[0] * r[2], r[1] + c[1] * r[3]);

                        outer = most(outer, [Math.max(vb.x - at[0], at[0] - vb.x - vb.w), Math.max(vb.y - at[1], at[1] - vb.y - vb.h)]);
                    });
                }

                return [reach[0] + add[0], reach[1] + add[1]];
            }

            var limit = [Math.max(-list[0], list[0] + list[2] - 1, 0) * ext[0], Math.max(-list[1], list[1] + list[3] - 1, 0) * ext[1]];

            return fills ? limit : [Math.min(reach[0] + add[0], limit[0]), Math.min(reach[1] + add[1], limit[1])];
        };
        // The letters of the longest line under a text: a tspan with an x
        // starts another.
        var letters = function (n) {
            var run = 0, top = 0;
            var walk = function (k) {
                if (k.name === '#text') {
                    run += Array.from(k.text.replace(/\s+/g, ' ')).length;
                    top = Math.max(top, run);
                    return;
                }

                run = (k.attrs.x !== undefined) ? 0 : run;
                k.kids.forEach(walk);
            };

            n.kids.forEach(walk);

            return top;
        };
        // The largest font size in a text; own is what the text passes on.
        var tallest = function (n, own) {
            return n.kids.reduce(function (em, k) { return (k.name === '#text') ? em : Math.max(em, tallest(k, passed(k, own))); }, own.em);
        };
        // How far an element's own stroke and markers stand out of it.
        var painted = function (n, from, style) {
            var out = [0, 0], width = largest(from['stroke-width'], 1, from.em);

            if (from.stroke.some(function (v) { return !/^\s*(none|transparent)\s*$/i.test(v); }) && (width > 0)) {
                var half = width / 2, grow = 1;

                if (has(from['stroke-linecap'], 'square') && (n.name !== 'rect')) {
                    grow = Math.SQRT2;
                }

                if (has(['path', 'polyline', 'polygon', 'text', 'tspan'], n.name) && (!from['stroke-linejoin'].length || from['stroke-linejoin'].some(function (v) { return !/^(round|bevel)$/.test(v); }))) {
                    grow = Math.max(grow, largest(from['stroke-miterlimit'], 4, from.em));
                }

                if (values(n, 'vector-effect', style).indexOf('non-scaling-stroke') >= 0) {
                    outer = most(outer, [half * grow * per[0], half * grow * per[1]]);
                } else {
                    out = [half * grow, half * grow];
                }
            }

            if (has(SVG_MARKED, n.name)) {
                ['marker-start', 'marker-mid', 'marker-end'].forEach(function (name) {
                    from[name].forEach(function (v) {
                        svgUrls(v).forEach(function (id) {
                            var r = target(id) ? marker(target(id), width) : 0;

                            out = most(out, [r, r]);
                        });
                    });
                });
            }

            return out;
        };
        // n's reach in its parent's units; ext the size of vb there, m the
        // matrix from there to vb.
        var walk = function (n, from, ext, m, depth) {
            if ((n.name === '#text') || has(SVG_UNDRAWN, n.name) || (depth > 40) || (--left < 0)) {
                return [0, 0];
            }

            var t = svgTransform(n.attrs.transform), det = t[0] * t[3] - t[1] * t[2], style = svgStyle(n.attrs.style), own = passed(n, from), out = [0, 0];

            if (Math.abs(det) < 1e-12) {
                return out;
            }

            ext = [(Math.abs(t[3]) * ext[0] + Math.abs(t[2]) * ext[1]) / Math.abs(det), (Math.abs(t[1]) * ext[0] + Math.abs(t[0]) * ext[1]) / Math.abs(det)];
            m = mul(m, t);

            if (has(SVG_SHAPES, n.name) || (n.name === 'tspan') || (n.name === 'textPath')) {
                out = painted(n, own, style);
            }

            if (n.name === 'use') {
                var to = target(String(n.attrs.href || n.attrs['xlink:href'] || '').replace(/^\s*#/, '').trim()), k = [1, 1], b, inside;

                if (to) {
                    b = svgNumbers(to.attrs.viewBox);

                    if ((to.name === 'symbol') && (b.length === 4) && (b[2] > 0) && (b[3] > 0)) {
                        k = ['width', 'height'].map(function (d, i) {
                            var v = svgUnits((n.attrs[d] !== undefined) ? n.attrs[d] : ((to.attrs[d] !== undefined) ? to.attrs[d] : '100%'), own.em, i ? vb.h : vb.w);

                            return Math.max(1e-6, (v || 0) / b[2 + i]);
                        });

                        if (!/none/.test(to.attrs.preserveAspectRatio || '')) {
                            k = /slice/.test(to.attrs.preserveAspectRatio || '') ? [Math.max(k[0], k[1]), Math.max(k[0], k[1])] : [Math.min(k[0], k[1]), Math.min(k[0], k[1])];
                        }
                    }

                    b = mul(m, mul(translate(svgUnits(n.attrs.x || 0, own.em, vb.w) || 0, svgUnits(n.attrs.y || 0, own.em, vb.h) || 0), scale(k[0], k[1])));
                    inside = [ext[0] / k[0], ext[1] / k[1]];
                    (to.name === 'symbol' ? to.kids : [to]).forEach(function (c) {
                        var r = walk(c, (to.name === 'symbol') ? passed(to, own) : own, inside, b, depth + 1);

                        out = most(out, [r[0] * k[0], r[1] * k[1]]);
                    });
                }
            } else {
                n.kids.forEach(function (c) { out = most(out, walk(c, own, ext, m, depth + 1)); });
            }

            if (n.name === 'text') {
                var em = tallest(n, own);

                // A line's box may be a guess from its letters: half a size
                // each, on either side.
                out = [out[0] + em * (1 + letters(n)) / 2, out[1] + em / 2];
            }

            var filters = values(n, 'filter', style), before = out;

            filters.forEach(function (v) {
                var now = before, re = /url\([^)]*\)|(blur|drop-shadow)\(((?:[^()]|\([^()]*\))*)\)/gi, f, s;

                while ((f = re.exec(v)) !== null) {
                    if (!f[1]) {
                        s = target(svgUrls(f[0])[0]);
                        now = (s && (s.name === 'filter')) ? filtered(s, now, ext, m) : now;
                        continue;
                    }

                    s = f[2].replace(/[a-z-]+\([^()]*\)|#[0-9a-f]+/gi, ' ').trim().split(/\s+/).map(function (u) { return svgUnits(u, own.em, 0); }).filter(function (u) { return u !== null; });
                    s = (f[1].toLowerCase() === 'blur') ? [0, 0, s[0] || 0] : s;
                    now = [now[0] + Math.abs(s[0] || 0) + 3 * (s[2] || 0), now[1] + Math.abs(s[1] || 0) + 3 * (s[2] || 0)];
                }

                // The largest of the filters a rule may give; the only one
                // may also cut.
                out = (filters.length > 1) ? most(out, now) : now;
            });

            return [Math.abs(t[0]) * out[0] + Math.abs(t[2]) * out[1], Math.abs(t[1]) * out[0] + Math.abs(t[3]) * out[1]];
        };
        var tree = svgTree(String(defs || '') + String(markup || '')), body = svgTree(markup), root = { name: 'svg', attrs: rootId ? { id: String(rootId) } : {}, kids: [], text: '' };
        var from = { em: 16 }, out = [0, 0];

        index(tree);
        SVG_PASSED.forEach(function (name) { from[name] = []; });
        from = passed(root, from);
        body.kids.forEach(function (n) { out = most(out, walk(n, from, [vb.w, vb.h], [1, 0, 0, 1, 0, 0], 0)); });

        return most(out, outer).map(function (v) { return isFinite(v) ? Math.min(v, 1e6) : 0; });
    }

    // An SVG layer as it is painted: its box and its view box grown alike
    // to all sides by what it paints out of them, so the matrix stays the
    // layer's own (svgMatrix()) and a moving layer keeps one picture.
    // Handles, hits and alignment keep the layer's box. An SVG imported
    // whole ends at its frame, as a browser ends an SVG file.
    // pg_image_draw_svg_frame() is its twin.
    function svgFrame(l, defs, rootId) {
        var vb = l.vb, r = l.imported ? [0, 0] : svgReach(l.markup, defs, rootId, vb, [vb.w / l.w, vb.h / l.h]), gx = r[0] * l.w / vb.w, gy = r[1] * l.h / vb.h;

        return {
            x: l.x - gx, y: l.y - gy, w: l.w + 2 * gx, h: l.h + 2 * gy,
            vb: { x: vb.x - r[0], y: vb.y - r[1], w: vb.w + 2 * r[0], h: vb.h + 2 * r[1] }
        };
    }

    // -- the font of a drawing's words (pg_image_editor_svg.js) --

    // Families a computer has by itself: a list that reaches one of them
    // before a site's family is drawn in it.
    var SVG_SYSTEM_FONTS = ['sans-serif', 'serif', 'monospace', 'cursive', 'fantasy', 'system-ui', 'ui-sans-serif', 'ui-serif', 'ui-monospace', 'ui-rounded',
        'math', 'emoji', '-apple-system', 'blinkmacsystemfont', 'segoe ui', 'arial', 'helvetica', 'helvetica neue', 'verdana', 'tahoma', 'georgia', 'times',
        'times new roman', 'courier', 'courier new', 'menlo', 'consolas', 'comic sans ms', 'impact'];

    // The face a word's computed font names: the first family of its list
    // that known (lower case family => family) has, unless a system font
    // stands before it. family is '' without one; unknown says a family was
    // passed that known does not have. alias is the name the face goes by in
    // the drawing's picture and on the stage, stack the word's list with the
    // alias before the family it stands for.
    function svgWordFace(list, weight, style, known) {
        var names = String(list || '').match(/"[^"]*"|'[^']*'|[^,"']+/g) || [], w = Math.round((Number(weight) || 400) / 100) * 100, out, i, name;

        names = names.map(function (n) { return n.trim(); }).filter(Boolean);
        out = { family: '', weight: Math.max(100, Math.min(900, w)), italic: /^(italic|oblique)/.test(String(style || '')), alias: '', stack: '', unknown: false };

        for (i = 0; i < names.length; i++) {
            name = names[i].replace(/^["']|["']$/g, '').trim().toLowerCase();

            if (Object.prototype.hasOwnProperty.call(known, name)) {
                out.family = known[name];
                out.alias = 'pgie-w-' + name.replace(/[^a-z0-9]+/g, '-') + '-' + out.weight + (out.italic ? 'i' : '');
                out.stack = names.slice(0, i).concat(['"' + out.alias + '"'], names.slice(i)).join(', ');
                break;
            }

            if (SVG_SYSTEM_FONTS.indexOf(name) >= 0) {
                break;
            }

            out.unknown = true;
        }

        return out;
    }

    // The weight and slant a TrueType or OpenType file says it has (its OS/2
    // table); those asked when it says none.
    function svgFontFacts(buf, weight, italic) {
        var out = { weight: weight, italic: !!italic }, v, i, at, own;

        try {
            v = new DataView(buf);

            for (i = 0; i < v.getUint16(4); i++) {
                at = 12 + i * 16;

                // "OS/2"
                if (v.getUint32(at) === 0x4F532F32) {
                    at = v.getUint32(at + 8);
                    own = v.getUint16(at + 4);
                    out = { weight: ((own >= 1) && (own <= 1000)) ? own : weight, italic: !!(v.getUint16(at + 62) & 1) };
                    break;
                }
            }
        } catch (err) {
            // Cut short: as asked.
        }

        return out;
    }

    // -- SVG import (Import in the top bar, pg_image_editor_svg.js) --

    // New ids for an imported SVG's ids, none of them already in the
    // document (taken): each id gets the prefix i<n>- with the smallest n
    // that clashes with nothing, so a file imported twice keeps apart.
    function svgIdMap(ids, taken) {
        var seen = {}, list = [], map = {}, n = 1;

        (ids || []).forEach(function (id) {
            id = String(id);

            if (id && !seen[id]) {
                seen[id] = true;
                list.push(id);
            }
        });

        var used = {};

        (taken || []).forEach(function (id) { used[String(id)] = true; });

        var clash = function (k) {
            return list.some(function (id) { return used['i' + k + '-' + id]; });
        };

        while (clash(n)) {
            n++;
        }

        list.forEach(function (id) { map[id] = 'i' + n + '-' + id; });

        return map;
    }

    // An attribute value with its references renamed: a whole "#id" of a link
    // (link is false for an attribute that is no href, where it is a colour
    // such as #add) and every url(#id) (fill, clip-path, filter, a style
    // attribute).
    function svgRenameValue(value, map, link) {
        var s = String(value === undefined || value === null ? '' : value), whole = /^\s*#([^\s]+)\s*$/.exec(s);

        if ((link !== false) && whole && Object.prototype.hasOwnProperty.call(map, whole[1])) {
            return '#' + map[whole[1]];
        }

        return s.replace(/url\(\s*(['"]?)#([^'")\s]+)\1\s*\)/g, function (all, q, id) {
            return Object.prototype.hasOwnProperty.call(map, id) ? 'url(' + q + '#' + map[id] + q + ')' : all;
        });
    }

    // A style sheet with its references renamed: #id in the selectors (the
    // sanitizer's scope among them) and url(#id) in the declarations; a
    // colour such as #fff inside a rule is left alone.
    function svgRenameCss(text, map) {
        var s = String(text || ''), out = '', depth = 0, from = 0, i;
        var selectors = function (part) {
            return part.replace(/#(-?[_a-zA-Z][-_a-zA-Z0-9]*)/g, function (all, id) {
                return Object.prototype.hasOwnProperty.call(map, id) ? '#' + map[id] : all;
            });
        };

        for (i = 0; i <= s.length; i++) {
            var c = s.charAt(i);

            if ((i === s.length) || (c === '{') || (c === '}')) {
                var part = s.slice(from, i);

                out += (depth > 0) ? svgRenameValue(part, map) : selectors(part);
                out += c;
                depth += (c === '{') ? 1 : ((c === '}') ? -1 : 0);
                depth = Math.max(0, depth);
                from = i + 1;
            }
        }

        return out;
    }

    // An imported picture's box: w x h scaled to share of the visible rect
    // vr and centred in it; a picture is never made larger than its size,
    // a drawing (grow) is.
    function svgFit(w, h, vr, share, grow) {
        w = Math.max(1, Number(w) || 1);
        h = Math.max(1, Number(h) || 1);

        var k = Math.min(share * vr.w / w, share * vr.h / h);

        if (!grow) {
            k = Math.min(1, k);
        }

        return { x: vr.x + (vr.w - w * k) / 2, y: vr.y + (vr.h - h * k) / 2, w: w * k, h: h * k };
    }

    var SVG = {
        svgLength: svgLength, svgNumbers: svgNumbers, svgRoot: svgRoot, svgTransform: svgTransform, svgOwnBox: svgOwnBox,
        svgPlace: svgPlace, svgMatrix: svgMatrix, svgMatrixText: svgMatrixText, svgEscape: svgEscape, svgFile: svgFile,
        svgIdMap: svgIdMap, svgRenameValue: svgRenameValue, svgRenameCss: svgRenameCss, svgFit: svgFit,
        svgReach: svgReach, svgFrame: svgFrame,
        SVG_INHERITED: SVG_INHERITED, SVG_WHOLE: SVG_WHOLE, SVG_LENGTHS: SVG_LENGTHS, svgPlain: svgPlain, svgRootLook: svgRootLook, svgOpacity: svgOpacity, svgFade: svgFade, svgStyled: svgStyled, svgSwatch: svgSwatch,
        svgWordFace: svgWordFace, svgFontFacts: svgFontFacts
    };

    // ---- motion (pg_image_editor_motion.js) ----
    //
    // A layer's anim is { in, loop, out }, each absent or { kind, ms, delay,
    // ease, dir }; the document's motion is { duration, loop, base }. Times
    // are ms; offsets are rotated-space units; a null playhead is the rest
    // state, which is what editing and a still save always see.

    var MOTION_IN = ['fade', 'slide', 'rise', 'pop', 'zoom', 'wipe', 'spin', 'type', 'draw'];
    var MOTION_LOOP = ['pulse', 'float', 'spin', 'blink', 'wiggle', 'swing'];
    var MOTION_DIRS = ['left', 'up', 'right', 'down'];
    var MOTION_EASES = ['linear', 'out', 'in', 'in-out', 'back', 'bounce'];
    var MOTION_BASES = ['none', 'zoomin', 'zoomout', 'panleft', 'panright'];
    var MOTION_MIN = 1000, MOTION_MAX = 60000, MOTION_DEFAULT = 5000;

    // A text's in or out may play its kind word by word or letter by
    // letter (unit), each unit gap seconds after the one before it.
    var MOTION_UNITS = ['whole', 'word', 'letter'];
    var MOTION_UNIT_KINDS = ['fade', 'slide', 'rise', 'pop'];
    var MOTION_GAP = { word: 0.12, letter: 0.04 }, MOTION_GAP_MAX = 2;

    // A direction as the unit step it moves by.
    var MOTION_STEP = { left: [-1, 0], right: [1, 0], up: [0, -1], down: [0, 1] };
    // The side a wipe moving that way starts its reveal from.
    var MOTION_SIDE = { left: 'right', right: 'left', up: 'bottom', down: 'top' };
    var MOTION_BACK = { left: 'right', right: 'left', up: 'down', down: 'up' };

    function easeAt(name, p) {
        p = clamp(p, 0, 1);

        switch (name) {
            case 'out':
                return 1 - Math.pow(1 - p, 3);
            case 'in':
                return p * p * p;
            case 'in-out':
                return (p < 0.5) ? 4 * p * p * p : 1 - Math.pow(-2 * p + 2, 3) / 2;
            case 'back':
                return (p >= 1) ? 1 : 1 + 2.70158 * Math.pow(p - 1, 3) + 1.70158 * Math.pow(p - 1, 2);
            case 'bounce':
                return bounceOut(p);
        }

        return p;
    }

    function bounceOut(p) {
        var n = 7.5625, d = 2.75;

        if (p < 1 / d) {
            return n * p * p;
        }

        if (p < 2 / d) {
            p -= 1.5 / d;
            return n * p * p + 0.75;
        }

        if (p < 2.5 / d) {
            p -= 2.25 / d;
            return n * p * p + 0.9375;
        }

        p -= 2.625 / d;

        return n * p * p + 0.984375;
    }

    function motionRest() {
        return { opacity: 1, x: 0, y: 0, scale: 1, rot: 0, clip: null, draw: 1, chars: null };
    }

    // A fresh phase of a kind, as the panel adds it.
    function newMotion(phase, kind) {
        return {
            kind: kind,
            ms: (phase === 'loop') ? 1500 : 800,
            delay: 0,
            ease: (kind === 'pop') ? 'back' : ((phase === 'loop') ? 'in-out' : 'out'),
            dir: 'up'
        };
    }

    function motionMs(a, fallback) {
        var ms = Number(a && a.ms);

        return (ms > 0) ? ms : fallback;
    }

    function motionDelay(a) {
        var d = Number(a && a.delay);

        return (d > 0) ? d : 0;
    }

    // Where a layer's exit ends when it has its own end on the timeline
    // (out.at, ms, written by a drag of the exit's bar): the layer is gone
    // from then on, and a document grown or cut by a clip edit leaves it
    // where it is. null for an exit counted back from the document's end.
    function motionAt0(a) {
        var at = Number(a && a.out && a.out.kind && a.out.at);

        return (at > 0) ? at : null;
    }

    // The time a layer is last drawn on a timeline of end ms: its own end
    // (inside the timeline), else the end.
    function layerUntil(l, end) {
        var at = motionAt0(l && l.anim);

        return (at === null) ? end : Math.min(at, end);
    }

    // The unit a phase a of layer l plays by: 'word' or 'letter' on a text
    // whose kind can, else null (the whole layer).
    function motionUnit(l, a) {
        return (l && (l.type === 'text') && a && (MOTION_UNIT_KINDS.indexOf(a.kind) >= 0) && ((a.unit === 'word') || (a.unit === 'letter'))) ? a.unit : null;
    }

    // The unit a text appears or leaves by: its in's, else its out's; null
    // when it moves as a whole.
    function motionSplit(l) {
        var a = l && l.anim;

        return a ? (motionUnit(l, a['in']) || motionUnit(l, a.out)) : null;
    }

    // The ms between two units' starts: gap seconds, 0 to 2, else the
    // unit's own.
    function motionGap(a) {
        var g = Number(a && a.gap);

        return Math.round(1000 * (((a && (a.gap !== undefined) && (a.gap !== null) && (a.gap !== '')) && isFinite(g)) ? clamp(g, 0, MOTION_GAP_MAX) : (MOTION_GAP[a && a.unit] || 0)));
    }

    // A text's units as [from, to) ranges of its characters (code points; a
    // new line counts as one, as typing and the marks count): a word is a
    // run of characters between blanks, a letter one letter not blank, with
    // every code point it is made of (textLetters()).
    function textUnitRanges(text, unit) {
        var list = Array.from(String(text || '')), out = [], from = -1;

        if (unit === 'letter') {
            return textLetters(list).map(function (at, k, heads) {
                return [at, (k + 1 < heads.length) ? heads[k + 1] : list.length];
            }).filter(function (r) { return !/\s/.test(list[r[0]]); });
        }

        list.forEach(function (c, i) {
            var blank = /\s/.test(c);

            if (!blank && (from < 0)) {
                from = i;
            } else if (blank && (from >= 0)) {
                out.push([from, i]);
                from = -1;
            }
        });

        if ((unit === 'word') && (from >= 0)) {
            out.push([from, list.length]);
        }

        return (unit === 'word') || (unit === 'letter') ? out : [];
    }

    // A phase's whole length in ms: its own, and for a phase by units the
    // gaps before its last unit starts.
    function motionPhaseMs(l, a) {
        var unit = motionUnit(l, a), n = unit ? textUnitRanges(l.text, unit).length : 0;

        return motionMs(a, 800) + ((n > 1) ? (n - 1) * motionGap(a) : 0);
    }

    // When each phase runs on a timeline of end ms; null for a phase the
    // layer does not have.
    function motionSpans(l, end) {
        var a = (l && l.anim) || {}, sp = { inStart: null, inEnd: null, loopStart: null, loopEnd: null, outStart: null, outEnd: null };

        if (a['in'] && a['in'].kind) {
            sp.inStart = motionDelay(a['in']);
            sp.inEnd = sp.inStart + motionPhaseMs(l, a['in']);
        }

        if (a.out && a.out.kind) {
            sp.outEnd = (motionAt0(a) === null) ? Math.max(0, end - motionDelay(a.out)) : layerUntil(l, end);
            sp.outStart = Math.max(0, sp.outEnd - motionPhaseMs(l, a.out));
        }

        if (a.loop && a.loop.kind) {
            sp.loopStart = ((sp.inEnd === null) ? 0 : sp.inEnd) + motionDelay(a.loop);
            sp.loopEnd = (sp.outStart === null) ? end : sp.outStart;
        }

        return sp;
    }

    // An in kind at eased progress e (0 hidden or away, 1 at rest).
    function motionEnter(l, kind, e, dir, started) {
        var st = motionRest(), step = MOTION_STEP[dir] || MOTION_STEP.up;
        var w = Math.abs(Number(l.w) || 0), h = Math.abs(Number(l.h) || 0);
        var along = step[0] ? w : h, sign = (dir === 'left') ? -1 : 1;
        var n;

        switch (kind) {
            case 'fade':
                st.opacity = e;
                break;
            case 'slide':
                st.x = -step[0] * along * (1 - e);
                st.y = -step[1] * along * (1 - e);
                st.opacity = started ? 1 : 0;
                break;
            case 'rise':
                st.x = -step[0] * along * 0.25 * (1 - e);
                st.y = -step[1] * along * 0.25 * (1 - e);
                st.opacity = e;
                break;
            case 'pop':
                st.scale = 0.3 + 0.7 * e;
                st.opacity = clamp(e * 2, 0, 1);
                break;
            case 'zoom':
                st.scale = 1.5 - 0.5 * e;
                st.opacity = e;
                break;
            case 'wipe':
                st.clip = (e < 1) ? { side: MOTION_SIDE[dir] || 'bottom', f: e } : null;
                break;
            case 'spin':
                st.rot = -sign * 180 * (1 - e);
                st.scale = 0.5 + 0.5 * e;
                st.opacity = e;
                break;
            case 'draw':
                st.draw = e;
                break;
            case 'type':
                n = Array.from(String(l.text || '')).length;
                st.chars = (e >= 1) ? null : Math.floor(e * n + 1e-9);
                break;
        }

        return st;
    }

    // A loop kind at phase f of its period (0 and 1 at rest).
    function motionLoop(l, kind, f, dir) {
        var st = motionRest(), c = (1 - Math.cos(2 * Math.PI * f)) / 2, step = MOTION_STEP[dir] || MOTION_STEP.up;
        var amp = (step[0] ? Math.abs(Number(l.w) || 0) : Math.abs(Number(l.h) || 0)) * 0.08;

        switch (kind) {
            case 'pulse':
                st.scale = 1 + 0.08 * c;
                break;
            case 'float':
                st.x = step[0] * amp * c;
                st.y = step[1] * amp * c;
                break;
            case 'spin':
                st.rot = ((dir === 'left') ? -1 : 1) * 360 * f;
                break;
            case 'blink':
                st.opacity = 1 - 0.8 * c;
                break;
            case 'wiggle':
                st.rot = 6 * Math.sin(4 * Math.PI * f);
                break;
            case 'swing':
                st.rot = 12 * Math.sin(2 * Math.PI * f);
                break;
        }

        return st;
    }

    function motionCompose(a, b) {
        return {
            opacity: a.opacity * b.opacity,
            x: a.x + b.x,
            y: a.y + b.y,
            scale: a.scale * b.scale,
            rot: a.rot + b.rot,
            clip: b.clip || a.clip,
            draw: Math.min(a.draw, b.draw),
            chars: (a.chars === null) ? b.chars : ((b.chars === null) ? a.chars : Math.min(a.chars, b.chars))
        };
    }

    // The layer at playhead t (ms) on a timeline of end ms: in, then the
    // loop between the end of in and the start of out, then out; composed.
    // An in or out played by units (motionUnit()) is left out here: it is
    // each unit's own, unit (a motionUnits() entry or an index) asks for
    // that unit's state alone, around the unit's middle.
    function motionAt(l, t, end, unit) {
        var st = motionRest(), a = l && l.anim, sp, p;

        if ((t === null) || (t === undefined) || !a) {
            return st;
        }

        sp = motionSpans(l, end);

        if ((unit !== undefined) && (unit !== null)) {
            return motionUnitAt(l, t, sp, unit);
        }

        // Past its own end a layer is not drawn.
        if ((motionAt0(a) !== null) && (t >= sp.outEnd)) {
            return Object.assign(st, { opacity: 0 });
        }

        if ((sp.inStart !== null) && (t < sp.inEnd) && !motionUnit(l, a['in'])) {
            p = (t - sp.inStart) / (sp.inEnd - sp.inStart);
            st = motionCompose(st, motionEnter(l, a['in'].kind, easeAt(a['in'].ease, p), a['in'].dir, t > sp.inStart));
        }

        if ((sp.loopStart !== null) && (t >= sp.loopStart) && (t < sp.loopEnd)) {
            p = ((t - sp.loopStart) % motionMs(a.loop, 1500)) / motionMs(a.loop, 1500);
            st = motionCompose(st, motionLoop(l, a.loop.kind, p, a.loop.dir));
        }

        if ((sp.outStart !== null) && (t >= sp.outStart) && !motionUnit(l, a.out)) {
            p = (sp.outEnd > sp.outStart) ? (t - sp.outStart) / (sp.outEnd - sp.outStart) : 1;
            st = motionCompose(st, motionEnter(l, a.out.kind, 1 - easeAt(a.out.ease, p), MOTION_BACK[a.out.dir] || 'down', p < 1));
        }

        // The layer's own keyframes on top of its presets (KEYS below).
        var k = keyAt(l, t);

        if (k) {
            st = motionCompose(st, Object.assign(motionRest(), { opacity: k.opacity, x: k.x, y: k.y, scale: k.scale, rot: k.rot }));
        }

        return st;
    }

    // Unit i of a text at playhead t, the phases' spans sp: unit i starts
    // its in i gaps after the in's start and its out i gaps after the
    // out's start, each running the phase's own ms. A slide or a rise moves
    // by the unit's box (unit.box) when given. A phase played by another
    // unit than unit.unit leaves it at rest.
    function motionUnitAt(l, t, sp, unit) {
        var st = motionRest(), a = l.anim, i = (typeof unit === 'number') ? unit : (Number(unit.i) || 0);
        var box = (typeof unit === 'object') && unit.box, size = box ? { w: box.w, h: box.h } : l;
        var own = function (ph) {
            var u = motionUnit(l, ph);

            return !!u && ((typeof unit === 'number') || !unit.unit || (unit.unit === u));
        };
        var s, ms, p;

        if ((sp.inStart !== null) && own(a['in'])) {
            ms = motionMs(a['in'], 800);
            s = sp.inStart + i * motionGap(a['in']);

            if (t < s + ms) {
                st = motionCompose(st, motionEnter(size, a['in'].kind, easeAt(a['in'].ease, (t - s) / ms), a['in'].dir, t > s));
            }
        }

        if ((sp.outStart !== null) && own(a.out)) {
            ms = motionMs(a.out, 800);
            s = sp.outStart + i * motionGap(a.out);

            if (t >= s) {
                p = (t - s) / ms;
                st = motionCompose(st, motionEnter(size, a.out.kind, 1 - easeAt(a.out.ease, p), MOTION_BACK[a.out.dir] || 'down', p < 1));
            }
        }

        return st;
    }

    // The unit a text is drawn by at playhead t: its in's while the in
    // runs (and before it, every unit still hidden), its out's once the
    // out starts; null while it stands whole (at rest, or a null t).
    function motionSplitAt(l, t, end) {
        var a = l && l.anim, sp;

        if ((t === null) || (t === undefined) || !motionSplit(l)) {
            return null;
        }

        sp = motionSpans(l, end);

        if ((sp.inStart !== null) && (t < sp.inEnd) && motionUnit(l, a['in'])) {
            return motionUnit(l, a['in']);
        }

        if ((sp.outStart !== null) && (t >= sp.outStart) && motionUnit(l, a.out)) {
            return motionUnit(l, a.out);
        }

        return null;
    }

    // A text's units in its layout (textLayout()): [{ i, unit, from, to,
    // box }], from and to its characters (motionAt()'s count), box { x, y,
    // w, h } in the layout's frame: a straight line's band between the
    // unit's edges, a curved text's bounds of its letters' turned cells.
    // [] for the whole unit or no layout.
    function motionUnits(lay, unit) {
        if (!lay || !Array.isArray(lay.lines) || ((unit !== 'word') && (unit !== 'letter'))) {
            return [];
        }

        var text = lay.lines.map(function (line) { return line.text; }).join('\n'), starts = [], at = 0;

        lay.lines.forEach(function (line) {
            starts.push(at);
            at += Array.from(line.text).length + 1;
        });

        return textUnitRanges(text, unit).map(function (r, i) {
            var box = null;

            if (lay.curve) {
                var x0 = Infinity, y0 = Infinity, x1 = -Infinity, y1 = -Infinity, size = lay.size;

                lay.curve.letters.forEach(function (c) {
                    if ((c.n < r[0]) || (c.n >= r[1])) {
                        return;
                    }

                    var a = c.a * Math.PI / 180, cos = Math.cos(a), sin = Math.sin(a);

                    [[-c.w / 2, -0.8 * size], [c.w / 2, -0.8 * size], [c.w / 2, 0.2 * size], [-c.w / 2, 0.2 * size]].forEach(function (p) {
                        var px = c.x + p[0] * cos - p[1] * sin, py = c.y + p[0] * sin + p[1] * cos;

                        x0 = Math.min(x0, px);
                        x1 = Math.max(x1, px);
                        y0 = Math.min(y0, py);
                        y1 = Math.max(y1, py);
                    });
                });

                box = (x1 >= x0) ? { x: textRound(x0), y: textRound(y0), w: textRound(x1 - x0), h: textRound(y1 - y0) } : null;
            } else {
                lay.lines.forEach(function (line, k) {
                    var list = Array.from(line.text), n = list.length, a = r[0] - starts[k], b = r[1] - starts[k], left, right, part;

                    if (box || (a < 0) || (a >= n)) {
                        return;
                    }

                    b = Math.min(b, n);
                    part = (line.stops && textRtlRuns(list).length) ? textPart(line, a, b).edges : null;
                    left = part ? part[0] : textStopAt(line, a);
                    right = part ? part[1] : textStopAt(line, b);
                    box = { x: textRound(line.x + left), y: textRound(lay.pad + k * lay.lineHeight), w: textRound(right - left), h: textRound(lay.lineHeight) };
                });
            }

            return { i: i, unit: unit, from: r[0], to: r[1], box: box || { x: 0, y: 0, w: 0, h: 0 } };
        });
    }

    // The point unit u (motionUnits()) of text l turns and grows about, in
    // the rotated space: its box's middle, turned with the text about the
    // text's box (l.x, l.y, l.w, l.h fitted to the layout, as textNode()
    // and textPaint() place it).
    function motionUnitPivot(l, u) {
        var w = Number(l.w) || 0, h = Number(l.h) || 0, a = (Number(l.rot) || 0) * Math.PI / 180, b = (u && u.box) || { x: 0, y: 0, w: w, h: h };
        var dx = b.x + b.w / 2 - w / 2, dy = b.y + b.h / 2 - h / 2;

        return [(Number(l.x) || 0) + w / 2 + dx * Math.cos(a) - dy * Math.sin(a), (Number(l.y) || 0) + h / 2 + dx * Math.sin(a) + dy * Math.cos(a)];
    }

    // The document's motion with its defaults: 5 s, repeat forever, no base move.
    function docMotion(doc) {
        var m = (doc && doc.motion) || {}, d = Math.round(Number(m.duration) || MOTION_DEFAULT), loop = Math.round(Number(m.loop) || 0);

        return {
            duration: clamp(d, MOTION_MIN, MOTION_MAX),
            loop: (loop > 0) ? loop : 0,
            base: (MOTION_BASES.indexOf(m.base) >= 0) ? m.base : 'none'
        };
    }

    // The base move of the picture under the layers at t: a scale around the
    // centre and a shift as fractions of the document's size.
    function baseAt(base, t, end) {
        var p = (end > 0) ? clamp(t / end, 0, 1) : 0;

        switch (base) {
            case 'zoomin':
                return { scale: 1 + 0.15 * p, x: 0, y: 0 };
            case 'zoomout':
                return { scale: 1.15 - 0.15 * p, x: 0, y: 0 };
            case 'panleft':
                return { scale: 1.12, x: 0.05 - 0.1 * p, y: 0 };
            case 'panright':
                return { scale: 1.12, x: -0.05 + 0.1 * p, y: 0 };
        }

        return { scale: 1, x: 0, y: 0 };
    }

    // The point of layer l at rest that the stage shows at x, y while the
    // layer stands at st (motionAt()): its group moves by st.x, st.y, turns
    // by st.rot and scales by st.scale round the layer's centre
    // (motionGroup() in pg_image_editor_motion.js), so a press is taken
    // back through that. Null while the layer is scaled to nothing.
    function restPoint(l, st, x, y) {
        var cx = (Number(l.x) || 0) + (Number(l.w) || 0) / 2, cy = (Number(l.y) || 0) + (Number(l.h) || 0) / 2;
        var k = (st && (st.scale !== undefined)) ? Number(st.scale) : 1, a = -((st && Number(st.rot)) || 0) * Math.PI / 180;
        var dx, dy;

        if (!(k > 0)) {
            return null;
        }

        dx = (x - cx - ((st && Number(st.x)) || 0)) / k;
        dy = (y - cy - ((st && Number(st.y)) || 0)) / k;

        return [cx + dx * Math.cos(a) - dy * Math.sin(a), cy + dx * Math.sin(a) + dy * Math.cos(a)];
    }

    // Whether any layer moves.
    function hasMotion(doc) {
        return ((doc && doc.layers) || []).some(function (l) {
            var a = l.anim;

            return !!(a && ((a['in'] && a['in'].kind) || (a.loop && a.loop.kind) || (a.out && a.out.kind) || keyList(l).length)) || groupPath(l).some(function (g) {
                // A group's own keys (GROUP below).
                var o = l.gfx && l.gfx[g];

                return !!(o && Array.isArray(o.keys) && o.keys.length);
            });
        });
    }

    var MOTION = {
        MOTION_IN: MOTION_IN, MOTION_LOOP: MOTION_LOOP, MOTION_DIRS: MOTION_DIRS, MOTION_EASES: MOTION_EASES, MOTION_BASES: MOTION_BASES,
        MOTION_MIN: MOTION_MIN, MOTION_MAX: MOTION_MAX, easeAt: easeAt, newMotion: newMotion, motionSpans: motionSpans, motionAt: motionAt, layerUntil: layerUntil,
        docMotion: docMotion, baseAt: baseAt, hasMotion: hasMotion, restPoint: restPoint,
        MOTION_UNITS: MOTION_UNITS, MOTION_UNIT_KINDS: MOTION_UNIT_KINDS, MOTION_GAP: MOTION_GAP, MOTION_GAP_MAX: MOTION_GAP_MAX, motionUnit: motionUnit, motionSplit: motionSplit,
        motionGap: motionGap, textUnitRanges: textUnitRanges, motionSplitAt: motionSplitAt, motionUnits: motionUnits, motionUnitPivot: motionUnitPivot
    };

    // -- keyframes (pg_image_editor_keyframes.js) --
    //
    // A layer's anim.keys: [{ t, x, y, scale, rot, opacity, ease }] in time
    // order; x and y move the layer (document units), scale and opacity
    // multiply, rot adds degrees, as M.motionAt()'s state does. Between two
    // keys the later key's ease runs; before the first and after the last
    // the state holds. Times are ms, rounded to KEY_STEP. A key without an
    // ease has KEY_EASE: even, so a path through several keys passes through
    // each of them; an eased span slows to a stop at its key. The server
    // reads the same default (pg_picture_motion_lists()).

    var KEY_STEP = 10, KEY_NEAR = 5, KEY_SCALE = [0.05, 10], KEY_EASE = 'linear';

    function keyRest(t) {
        return { t: t, x: 0, y: 0, scale: 1, rot: 0, opacity: 1, ease: KEY_EASE };
    }

    function keyNumber(v, fallback) {
        var n = Number(v);

        return isFinite(n) ? n : fallback;
    }

    // The layer's keys, cleaned: objects only, numbers, limits, defaults,
    // in time order.
    function keyList(l) {
        var list = (l && l.anim && Array.isArray(l.anim.keys)) ? l.anim.keys : [];

        return list.filter(function (k) { return k && (typeof k === 'object'); }).map(function (k) {
            return {
                t: Math.max(0, Math.round(keyNumber(k.t, 0))),
                x: keyNumber(k.x, 0),
                y: keyNumber(k.y, 0),
                scale: clamp(keyNumber(k.scale, 1), KEY_SCALE[0], KEY_SCALE[1]),
                rot: keyNumber(k.rot, 0),
                opacity: clamp(keyNumber(k.opacity, 1), 0, 1),
                ease: (MOTION_EASES.indexOf(k.ease) >= 0) ? k.ease : KEY_EASE
            };
        }).sort(function (a, b) { return a.t - b.t; });
    }

    // The keyed state at t, or null for a layer without keys.
    function keyAt(l, t) {
        var keys = keyList(l), i, a, b, e;

        if (!keys.length || (t === null) || (t === undefined)) {
            return null;
        }

        if (t <= keys[0].t) {
            return keys[0];
        }

        for (i = 1; i < keys.length; i++) {
            if (t < keys[i].t) {
                a = keys[i - 1];
                b = keys[i];
                e = easeAt(b.ease, (t - a.t) / (b.t - a.t));

                return {
                    t: t,
                    x: a.x + (b.x - a.x) * e,
                    y: a.y + (b.y - a.y) * e,
                    scale: Math.max(KEY_SCALE[0], a.scale + (b.scale - a.scale) * e),
                    rot: a.rot + (b.rot - a.rot) * e,
                    opacity: clamp(a.opacity + (b.opacity - a.opacity) * e, 0, 1),
                    ease: b.ease
                };
            }
        }

        return keys[keys.length - 1];
    }

    // The index of the key within KEY_NEAR ms of t, or -1.
    function keyIndex(keys, t) {
        for (var i = 0; i < keys.length; i++) {
            if (Math.abs(keys[i].t - t) <= KEY_NEAR) {
                return i;
            }
        }

        return -1;
    }

    function keyTime(t, end) {
        return clamp(Math.round(keyNumber(t, 0) / KEY_STEP) * KEY_STEP, 0, Math.max(0, end));
    }

    function keyClean(k) {
        return { t: k.t, x: k.x, y: k.y, scale: k.scale, rot: k.rot, opacity: k.opacity, ease: k.ease };
    }

    // The keys with patch at t (on a timeline of end ms): the key there
    // changed, or a new one from the state the layer has there. The first
    // key away from 0 brings a key at rest at 0, so the layer moves from
    // where it was put.
    function keySet(l, t, patch, end) {
        var keys = keyList(l), i, k;

        t = keyTime(t, end);
        i = keyIndex(keys, t);

        if (!keys.length && (t > 0)) {
            keys.push(keyRest(0));
        }

        if (i >= 0) {
            keys[i] = keyClean(Object.assign({}, keys[i], patch, { t: keys[i].t }));
        } else {
            k = keyAt({ anim: { keys: keys } }, t);
            keys.push(keyClean(Object.assign(k ? Object.assign({}, k) : keyRest(t), { ease: KEY_EASE }, patch, { t: t })));
        }

        return keyList({ anim: { keys: keys } });
    }

    // The key at from moved to to; one already there gives way.
    function keyMove(keys, from, to, end) {
        var i = keyIndex(keys, from), moved;

        if (i < 0) {
            return keys.slice();
        }

        to = keyTime(to, end);
        moved = Object.assign({}, keys[i], { t: to });

        return keyList({ anim: { keys: keys.filter(function (k, n) { return (n !== i) && (Math.abs(k.t - to) > KEY_NEAR); }).concat([moved]) } });
    }

    function keyDrop(keys, t) {
        var i = keyIndex(keys, t);

        return keys.filter(function (k, n) { return n !== i; });
    }

    // The spans between two of keys (keyList()) that an ease shapes, the
    // later key's: [{ from, to, ease }]. An even one is not listed.
    function keyEases(keys) {
        return keys.map(function (k, i) {
            return { from: i ? keys[i - 1].t : k.t, to: k.t, ease: k.ease };
        }).filter(function (s) { return (s.to > s.from) && (s.ease !== KEY_EASE); });
    }

    // The path the layer's centre takes: a dot [x, y, t] at each key and a
    // line sampled at n steps from the first key to the last; null without
    // keys.
    function keyPath(l, n) {
        var keys = keyList(l), cx = (Number(l.x) || 0) + (Number(l.w) || 0) / 2, cy = (Number(l.y) || 0) + (Number(l.h) || 0) / 2;
        var line = [], from, span, i, k;

        if (!keys.length) {
            return null;
        }

        n = Math.max(1, Math.round(n || 60));
        from = keys[0].t;
        span = keys[keys.length - 1].t - from;

        for (i = 0; i <= n; i++) {
            k = keyAt(l, from + span * i / n);
            line.push([cx + k.x, cy + k.y]);
        }

        return { line: line, dots: keys.map(function (q) { return [cx + q.x, cy + q.y, q.t]; }) };
    }

    var KEYS = { KEY_STEP: KEY_STEP, KEY_EASE: KEY_EASE, keyEases: keyEases, keyList: keyList, keyAt: keyAt, keyIndex: keyIndex, keySet: keySet, keyMove: keyMove, keyDrop: keyDrop, keyPath: keyPath };

    // -- a recorded move (pg_image_editor_record.js) --
    //
    // A layer dragged while the clock runs: samples { t, x, y, rot?, scale? }
    // (t on the document's own time, x and y the keyed offset, rot and
    // scale only where a twist or a corner recorded them), thinned into
    // linear keys that replace the keys of the recorded span.

    // The speeds the clock may run at while recording; a frame of 60 Hz.
    var RECORD_RATES = [0.5, 1, 2], RECORD_FRAME = 1000 / 60, RECORD_PX = 1, RECORD_ROT = 0.5, RECORD_SCALE = 0.005;

    // The clock elapsed real ms after a recording started at from.
    function recordClock(from, elapsed, rate) {
        return from + elapsed * ((RECORD_RATES.indexOf(rate) >= 0) ? rate : 1);
    }

    // The distance from point s to the segment a-b.
    function recordSegDist(s, a, b) {
        var dx = b[0] - a[0], dy = b[1] - a[1], len = dx * dx + dy * dy, f = 0;

        if (len > 0) {
            f = clamp(((s[0] - a[0]) * dx + (s[1] - a[1]) * dy) / len, 0, 1);
        }

        return Math.hypot(s[0] - a[0] - dx * f, s[1] - a[1] - dy * f);
    }

    // How far sample s is from the straight, even move from a to b: its
    // place against where that move is within a frame of its time; its
    // turn and size at its own time, scaled so the tolerance is 1.
    function recordError(s, a, b, px, frame) {
        var span = b.t - a.t, at = function (t) {
            var f = (span > 0) ? clamp((t - a.t) / span, 0, 1) : 0;

            return [a.x + (b.x - a.x) * f, a.y + (b.y - a.y) * f];
        };
        var f = (span > 0) ? (s.t - a.t) / span : 0, err = recordSegDist([s.x, s.y], at(s.t - frame), at(s.t + frame)) / px;

        if (s.rot !== undefined) {
            err = Math.max(err, Math.abs(a.rot + (b.rot - a.rot) * f - s.rot) / RECORD_ROT);
        }

        if (s.scale !== undefined) {
            err = Math.max(err, Math.abs(a.scale + (b.scale - a.scale) * f - s.scale) / RECORD_SCALE);
        }

        return err;
    }

    // The samples thinned (Douglas-Peucker in place and time): cleaned,
    // their times on the keys' 10 ms grid (the last of a slot kept), then
    // only the samples a straight even move between their neighbours
    // misses by more than px (default 1) within a frame of their time.
    // The kept samples as keys { t, x, y, rot?, scale?, ease: 'linear' }.
    function recordThin(samples, px, frame) {
        var byT = {}, list = [], keep, stack, seg, i, worst, at, e;

        px = (px > 0) ? px : RECORD_PX;
        frame = (frame >= 0) ? frame : RECORD_FRAME;

        (Array.isArray(samples) ? samples : []).forEach(function (s) {
            if (!s || !isFinite(Number(s.t)) || !isFinite(Number(s.x)) || !isFinite(Number(s.y))) {
                return;
            }

            var q = { t: Math.max(0, Math.round(Number(s.t) / KEY_STEP) * KEY_STEP), x: Number(s.x), y: Number(s.y) };

            if (isFinite(Number(s.rot)) && (s.rot !== null) && (s.rot !== undefined)) {
                q.rot = Number(s.rot);
            }

            if (isFinite(Number(s.scale)) && (s.scale !== null) && (s.scale !== undefined)) {
                q.scale = clamp(Number(s.scale), KEY_SCALE[0], KEY_SCALE[1]);
            }

            byT[q.t] = q;
        });

        Object.keys(byT).forEach(function (t) { list.push(byT[t]); });
        list.sort(function (a, b) { return a.t - b.t; });

        // A twist or a corner recorded part way: before it the first value
        // it recorded (no jump when it begins), after it the last.
        ['rot', 'scale'].forEach(function (f) {
            var first = list.filter(function (q) { return q[f] !== undefined; })[0], last;

            if (first) {
                last = first[f];
                list.forEach(function (q) {
                    last = (q[f] !== undefined) ? q[f] : last;
                    q[f] = last;
                });
            }
        });

        if (list.length < 3) {
            keep = list.map(function () { return true; });
        } else {
            keep = list.map(function () { return false; });
            keep[0] = keep[list.length - 1] = true;
            stack = [[0, list.length - 1]];

            while (stack.length) {
                seg = stack.pop();
                worst = 1;
                at = -1;

                for (i = seg[0] + 1; i < seg[1]; i++) {
                    e = recordError(list[i], list[seg[0]], list[seg[1]], px, frame);

                    if (e > worst) {
                        worst = e;
                        at = i;
                    }
                }

                if (at >= 0) {
                    keep[at] = true;
                    stack.push([seg[0], at], [at, seg[1]]);
                }
            }
        }

        return list.filter(function (q, n) { return keep[n]; }).map(function (q) {
            return Object.assign(q, { ease: 'linear' });
        });
    }

    // The layer's keys with samples recorded on a timeline of end ms: the
    // keys inside the recorded span replaced by the thinned samples (size,
    // turn and opacity from the old keys where not recorded), the rest
    // kept; the end lengthened past the last sample, up to MOTION_MAX.
    // px is the place tolerance in document units (a screen pixel at the
    // zoom the drag was made at; default 1). { keys, end }.
    function recordApply(l, samples, end, px) {
        var old = keyList(l), kept = recordThin((Array.isArray(samples) ? samples : []).filter(function (s) {
            return s && (Number(s.t) <= MOTION_MAX);
        }), px), from, to, keys;

        end = Math.max(0, Number(end) || 0);

        if (!kept.length) {
            return { keys: old, end: end };
        }

        from = kept[0].t;
        to = kept[kept.length - 1].t;

        keys = old.filter(function (k) { return (k.t < from - KEY_NEAR) || (k.t > to + KEY_NEAR); }).concat(kept.map(function (q) {
            var was = keyAt({ anim: { keys: old } }, q.t) || keyRest(q.t);

            return keyClean({
                t: q.t,
                x: q.x,
                y: q.y,
                scale: (q.scale !== undefined) ? q.scale : was.scale,
                rot: (q.rot !== undefined) ? q.rot : was.rot,
                opacity: was.opacity,
                ease: 'linear'
            });
        }));

        return {
            keys: keyList({ anim: { keys: keys } }),
            end: (to > end) ? Math.min(MOTION_MAX, Math.ceil(to / 100) * 100) : end
        };
    }

    var RECORD = { RECORD_RATES: RECORD_RATES, recordClock: recordClock, recordThin: recordThin, recordApply: recordApply };

    // ---- FOLLOW (pg_image_editor_follow.js) ----
    //
    // Follow: a layer moved with an area of a video. The tracker
    // (pg_image_editor_track.js) finds the area's centre in the clip's
    // frames; these turn its points into the layer's samples and keys. The
    // clip is taken as standing still in its box (its own keys and presets
    // are not counted).

    // The most frames a second read, the longer side they are read at, the
    // shortest span (ms), the smallest box side on the screen (px) and the
    // shorter box side (px) a small thing is read at least at.
    var FOLLOW_FPS = 30, FOLLOW_EDGE = 320, FOLLOW_MIN = 200, FOLLOW_BOX = 12, FOLLOW_SIDE = 24;

    // The topmost visible video layer showing at document time t whose box
    // holds document point p, or null.
    function followClip(doc, p, t) {
        var layers = (doc && Array.isArray(doc.layers)) ? doc.layers : [], i, l, q;

        for (i = layers.length - 1; i >= 0; i--) {
            l = layers[i];

            if (!l || (l.type !== 'video') || l.hidden || (clipAt(l, t) === null)) {
                continue;
            }

            q = followLocal(l, p);

            if ((Math.abs(q[0]) <= Math.abs(l.w) / 2) && (Math.abs(q[1]) <= Math.abs(l.h) / 2)) {
                return l;
            }
        }

        return null;
    }

    // Document point p from the clip box's centre, turned back.
    function followLocal(l, p) {
        var a = -(Number(l.rot) || 0) * Math.PI / 180, dx = p[0] - (Number(l.x) || 0) - (Number(l.w) || 0) / 2, dy = p[1] - (Number(l.y) || 0) - (Number(l.h) || 0) / 2;

        return [dx * Math.cos(a) - dy * Math.sin(a), dx * Math.sin(a) + dy * Math.cos(a)];
    }

    // Document point p in the source's pixels of clip l: through its box
    // (the source's size over the box's), its turn and its mirror.
    function followToSource(l, p) {
        var q = followLocal(l, p), w = Math.abs(Number(l.w)) || 1, h = Math.abs(Number(l.h)) || 1;

        if (l.mirror) {
            q[0] = -q[0];
        }

        return [(q[0] / w + 0.5) * (Number(l.width) || w), (q[1] / h + 0.5) * (Number(l.height) || h)];
    }

    // A move of du, dv source pixels in clip l as a move in document units.
    function followFromSource(l, du, dv) {
        var w = Math.abs(Number(l.w)) || 1, h = Math.abs(Number(l.h)) || 1, a = (Number(l.rot) || 0) * Math.PI / 180;
        var x = du * w / (Number(l.width) || w), y = dv * h / (Number(l.height) || h);

        if (l.mirror) {
            x = -x;
        }

        return [x * Math.cos(a) - y * Math.sin(a), x * Math.sin(a) + y * Math.cos(a)];
    }

    // The size frames are read at: FOLLOW_EDGE on the longer side, or larger
    // where the box's shorter side (side, source px) would be under
    // FOLLOW_SIDE there, but never above the source's own pixels; k is that
    // size over the source's. region: frames are read as the region round
    // the last place only (the tracker's want), not whole; small: the box is
    // under FOLLOW_SIDE even at the source's pixels.
    function followSize(width, height, side) {
        var w = Math.max(1, Number(width) || 1), h = Math.max(1, Number(height) || 1), k0 = Math.min(1, FOLLOW_EDGE / Math.max(w, h)), k = k0;

        side = Number(side) || 0;

        if (side > 0) {
            k = Math.min(1, Math.max(k0, FOLLOW_SIDE / side));
        }

        return { w: Math.max(1, Math.round(w * k)), h: Math.max(1, Math.round(h * k)), k: k, region: k > k0, small: (side > 0) && (side * k < FOLLOW_SIDE) };
    }

    // The region [x0, y0, x1, y1] the first frame is read in: box (frame
    // pixels at size) in whole pixels with a pixel round it, inside the frame.
    function followRegion(box, size) {
        return [
            Math.max(0, Math.floor(Math.min(box[0], box[2])) - 1), Math.max(0, Math.floor(Math.min(box[1], box[3])) - 1),
            Math.min(size.w, Math.ceil(Math.max(box[0], box[2])) + 1), Math.min(size.h, Math.ceil(Math.max(box[1], box[3])) + 1)
        ];
    }

    // The lost message's label key: why it was lost ('edge': it left the
    // picture; otherwise it no longer matched, small for a thing a few
    // pixels across), said in full the first time only; told holds the
    // keys said before and is added to. Leaving the picture is no fault.
    function followLostText(why, small, told) {
        var key = (why === 'edge') ? 'followLostEdge' : (small ? 'followLostSmall' : 'followLostMatch');

        if ((key === 'followLostEdge') || !told || !told[key]) {
            if (told) {
                told[key] = true;
            }

            return key;
        }

        return 'followLost';
    }

    // What Follow covers from document time now: to the first of the clip's
    // end, the layer's own end and the document's. ok is false under
    // FOLLOW_MIN.
    function followSpan(doc, l, clip, now) {
        var end = docMotion(doc).duration, to = Math.min(clipSpan(clip).to, layerUntil(l, end), end);

        return { from: now, to: to, ok: (to - now) >= FOLLOW_MIN };
    }

    // The frames read from document time from up to (not at) to: one per
    // source frame (frameMs long, the speed counted) but at most FOLLOW_FPS
    // a second. [{ t, src }] in whole ms, t the document's, src the source's.
    function followTimes(clip, from, to, frameMs) {
        var c = clipLayer(clip), step = Math.max(1000 / FOLLOW_FPS, ((frameMs > 0) ? frameMs : 1000 / FOLLOW_FPS) / c.speed), list = [], i, t, src;

        for (i = 0; (t = from + i * step) < to; i++) {
            src = clipAt(clip, t);

            if (src !== null) {
                list.push({ t: Math.round(t), src: Math.round(src) });
            }
        }

        return list;
    }

    // The layer's samples from the tracker's points [{ t, x, y }] (document
    // time, the frame's pixels at k of the source; the first at now): the
    // place the layer shows at now plus what the point moved since.
    function followSamples(l, clip, now, points, k) {
        var base = keyAt(l, now) || { x: 0, y: 0 }, first = (points || [])[0];

        k = (k > 0) ? k : 1;

        return first ? points.map(function (q) {
            var d = followFromSource(clip, (q.x - first.x) / k, (q.y - first.y) / k);

            return { t: q.t, x: base.x + d[0], y: base.y + d[1] };
        }) : [];
    }

    // The samples as the layer's keys, as a recorded move's are: thinned,
    // the keys inside their span replaced. { keys, end }.
    function followApply(l, samples, end, px) {
        return recordApply(l, samples, end, px);
    }

    // The hint's label key: while the box is set up or while it runs; on a
    // touch screen without naming Escape (the pill's Cancel is the way out).
    function followHint(running, touch) {
        return (running ? 'followHintRun' : 'followHint') + (touch ? 'Touch' : '');
    }

    var FOLLOW = {
        followHint: followHint, FOLLOW_MIN: FOLLOW_MIN, FOLLOW_BOX: FOLLOW_BOX, followClip: followClip, followToSource: followToSource, followFromSource: followFromSource,
        followSize: followSize, followRegion: followRegion, followLostText: followLostText, followSpan: followSpan, followTimes: followTimes, followSamples: followSamples, followApply: followApply
    };

    // -- tracks (pg_image_editor_tracks.js) --
    //
    // A row per layer under the play bar: a bar per phase from M.motionSpans(),
    // dragged whole (its delay) or by an end (its length). Times are ms.

    var TRACK_STEP = 100, TRACK_FINE = 10, TRACK_MIN = 100;

    // A layer's bars in time order: { phase, from, to }; the loop has no end grip.
    function trackBars(l, end) {
        var sp = motionSpans(l, end), bars = [];

        if (sp.inStart !== null) {
            bars.push({ phase: 'in', from: sp.inStart, to: sp.inEnd });
        }

        if ((sp.loopStart !== null) && (sp.loopEnd > sp.loopStart)) {
            bars.push({ phase: 'loop', from: sp.loopStart, to: sp.loopEnd });
        }

        if (sp.outStart !== null) {
            bars.push({ phase: 'out', from: sp.outStart, to: sp.outEnd });
        }

        return bars;
    }

    // The times a dragged end snaps to: the start, the end and every bar's
    // ends of the other layers, sorted, once each.
    function trackTargets(layers, end, skipId) {
        var seen = [0, end];

        (layers || []).forEach(function (l) {
            if (l.id === skipId) {
                return;
            }

            trackBars(l, end).forEach(function (b) {
                seen.push(b.from, b.to);
            });
        });

        return seen.filter(function (n, i) { return seen.indexOf(n) === i; }).sort(function (a, b) { return a - b; });
    }

    // The nearest target within slack ms, or null.
    function trackNear(ms, targets, slack) {
        var best = null;

        (targets || []).forEach(function (n) {
            if ((Math.abs(n - ms) <= slack) && ((best === null) || (Math.abs(n - ms) < Math.abs(best - ms)))) {
                best = n;
            }
        });

        return best;
    }

    // A time on the grid: a tenth of a second, a hundredth with fine (Shift).
    function trackRound(ms, fine) {
        var step = fine ? TRACK_FINE : TRACK_STEP;

        return Math.round(ms / step) * step;
    }

    // One end moved to ms: another bar's end within slack, else the grid.
    function trackSnap(ms, targets, slack, fine) {
        var near = fine ? null : trackNear(ms, targets, slack);

        return (near === null) ? trackRound(ms, fine) : near;
    }

    // The phase patch ({ delay, ms } or { delay }) for a drag of dt ms on
    // layer l as it was at the press: grip 'move' shifts the bar, 'start'
    // and 'end' move one end. Clamped to the timeline and a 0.1 s bar; null
    // for a phase the layer lacks. opts: { targets, slack, fine }.
    function trackEdit(l, phase, grip, dt, end, opts) {
        var o = opts || {}, sp = motionSpans(l, end), a = (l && l.anim && l.anim[phase]) || null;
        var from = sp[phase + 'Start'], to = sp[phase + 'End'], len, nf, nt, s1, s2, base;

        if (!a || (from === null)) {
            return null;
        }

        // A loop runs to the exit: only its start moves.
        if (phase === 'loop') {
            base = (sp.inEnd === null) ? 0 : sp.inEnd;
            nf = clamp(trackSnap(from + dt, o.targets, o.slack || 0, o.fine), base, Math.max(base, to - TRACK_MIN));

            return { delay: Math.max(0, nf - base) };
        }

        len = to - from;

        if (grip === 'move') {
            nf = from + dt;
            nt = to + dt;
            s1 = o.fine ? null : trackNear(nf, o.targets, o.slack || 0);
            s2 = o.fine ? null : trackNear(nt, o.targets, o.slack || 0);

            if ((s1 !== null) && ((s2 === null) || (Math.abs(s1 - nf) <= Math.abs(s2 - nt)))) {
                nf = s1;
            } else if (s2 !== null) {
                nf = s2 - len;
            } else {
                nf = trackRound(nf, o.fine);
            }

            nf = clamp(nf, 0, Math.max(0, end - len));
            nt = nf + len;
        } else if (grip === 'start') {
            nt = to;
            nf = clamp(trackSnap(from + dt, o.targets, o.slack || 0, o.fine), 0, Math.max(0, to - TRACK_MIN));
        } else {
            nf = from;
            nt = clamp(trackSnap(to + dt, o.targets, o.slack || 0, o.fine), Math.min(end, from + TRACK_MIN), end);
        }

        if (phase === 'in') {
            return { delay: Math.round(nf), ms: Math.round(nt - nf) };
        }

        // The exit keeps where it was dropped (its own end, out.at): a clip
        // edit that changes the document's length no longer moves it.
        return { delay: Math.round(end - nt), ms: Math.round(nt - nf), at: Math.round(nt) };
    }

    // Where the selected bar's tip goes, from the bar's start and end and
    // the length (ms): 'right' of the bar, 'left' of it when the bar ends
    // past the middle, or 'in' it at its start when neither side has room
    // (a whole-length loop), so the tip never leaves the lane over the
    // names. Room is a quarter of the lane, about a tip's width.
    var TRACK_TIP_ROOM = 0.25;

    function trackTipPlace(from, to, end) {
        var room = TRACK_TIP_ROOM * end;

        if (!(end > 0) || (to <= end / 2)) {
            return 'right';
        }

        if (from >= room) {
            return 'left';
        }

        return (end - to >= room) ? 'right' : 'in';
    }

    // Whether a track row offers the Motion button that opens the bar's
    // Motion popover: a shown, unlocked layer that may move (a redaction
    // never moves; a locked one's bar offers only Unlock and More), and
    // never on a phone, whose rows and selection bar stay as they are.
    function trackMotionOn(l, phone) {
        return !!l && !phone && (l.type !== 'redact') && !l.locked && !l.hidden;
    }

    var TRACKS = { TRACK_STEP: TRACK_STEP, trackBars: trackBars, trackTargets: trackTargets, trackSnap: trackSnap, trackEdit: trackEdit, trackMotionOn: trackMotionOn, trackTipPlace: trackTipPlace };

    // -- frames and animation files (pg_image_editor_render.js) --

    // The formats the Save animation dialog offers, with their limits:
    // longest edges (never past the picture's), the default edge, the
    // longest animation in ms and the frame rates; needs names what the
    // browser must have (animFormats()), dither whether it is offered.
    var ANIM_FORMATS = {
        gif: { mime: 'image/gif', ext: 'gif', edges: [240, 320, 480, 640, 800], edge: 480, maxMs: 15000, rates: [10, 15, 20, 25], rate: 15, dither: true },
        apng: { mime: 'image/png', ext: 'png', edges: [240, 320, 480, 640, 800, 1080], edge: 480, maxMs: 15000, rates: [10, 15, 20, 25], rate: 15, needs: 'deflate' },
        webp: { mime: 'image/webp', ext: 'webp', edges: [240, 320, 480, 640, 800, 1080], edge: 480, maxMs: 15000, rates: [10, 15, 20, 25], rate: 15, needs: 'webp' },
        // Video: even sides; codecs are tried in order by WebCodecs (the
        // baseline H.264 profile first: no reordered frames for the muxer),
        // recorder the MediaRecorder types where WebCodecs has none.
        mp4: {
            mime: 'video/mp4', ext: 'mp4', video: true, even: true, edges: [480, 640, 720, 960, 1280, 1920], edge: 1280, maxMs: 60000, rates: [24, 30], rate: 30, needs: 'mp4',
            codecs: ['avc1.42E028', 'avc1.4D0028', 'avc1.640028'], recorder: ['video/mp4;codecs=avc1.42E028', 'video/mp4']
        },
        webm: {
            mime: 'video/webm', ext: 'webm', video: true, even: true, edges: [480, 640, 720, 960, 1280, 1920], edge: 1280, maxMs: 60000, rates: [24, 30], rate: 30, needs: 'webm',
            codecs: ['vp09.00.40.08'], recorder: ['video/webm;codecs=vp9', 'video/webm;codecs=vp8', 'video/webm']
        },
        // A page per scene, each still (pg_image_editor_present.js): offered
        // with two scenes or more; no rate or length limit of its own.
        pdf: { mime: 'application/pdf', ext: 'pdf', pdf: true, edges: [640, 960, 1280, 1920, 2560], edge: 1920, maxMs: Infinity, rates: [1], rate: 1, needs: 'scenes' }
    };

    // Every edge some format offers.
    var ANIM_EDGES = Object.keys(ANIM_FORMATS).reduce(function (all, k) {
        return all.concat(ANIM_FORMATS[k].edges.filter(function (e) { return all.indexOf(e) < 0; }));
    }, []);

    // The formats a browser with caps ({ deflate, webp, mp4, webm }) can make.
    function animFormats(caps) {
        return Object.keys(ANIM_FORMATS).filter(function (k) { return !ANIM_FORMATS[k].needs || !!(caps && caps[ANIM_FORMATS[k].needs]); });
    }

    // The settings on switching to format: the edge and the rate kept
    // inside its limits; an edge another format lists becomes the largest
    // of this one's under it (the picture's own edge is kept).
    function animSwitch(set, format) {
        var f = ANIM_FORMATS[format] || ANIM_FORMATS.gif, edge = Math.min(Number(set.edge) || f.edge, f.edges[f.edges.length - 1]);

        if ((f.edges.indexOf(edge) < 0) && (ANIM_EDGES.indexOf(edge) >= 0)) {
            var under = f.edges.filter(function (e) { return e <= edge; });

            edge = under.length ? under[under.length - 1] : f.edges[0];
        }

        return Object.assign({}, set, {
            format: ANIM_FORMATS[format] ? format : 'gif',
            edge: edge,
            fps: (f.rates.indexOf(set.fps) >= 0) ? set.fps : f.rate
        });
    }

    // The settings the Save animation dialog shows from kinds (the formats
    // this browser makes): want (the settings asked for on opening, "Save as
    // a video…") once kinds holds its format, else the set's own format while
    // kinds holds it, else GIF. The first draw comes before the video formats
    // are known, so want is kept, whole, until it can be taken. Answers
    // { set, want }. Pure.
    function animShown(set, kinds, want) {
        if (want && (kinds.indexOf(want.format) >= 0)) {
            return { set: want, want: null };
        }

        return { set: (kinds.indexOf(set.format) < 0) ? animSwitch(set, 'gif') : set, want: want || null };
    }

    // Repeat choices: forever (0), once, three times, and the document's own.
    function animLoops(loop) {
        var list = [0, 1, 3];

        loop = Math.max(0, Math.round(Number(loop) || 0));

        if (list.indexOf(loop) < 0) {
            list.push(loop);
        }

        return list.sort(function (a, b) { return (a === 0) ? -1 : ((b === 0) ? 1 : a - b); });
    }

    // The settings the dialog starts from; small (a phone with little
    // memory) starts at the smallest edge.
    function animDefaults(doc, format, small) {
        var f = ANIM_FORMATS[format] || ANIM_FORMATS.gif;

        return { format: ANIM_FORMATS[format] ? format : 'gif', edge: small ? f.edges[0] : f.edge, fps: f.rate, loop: docMotion(doc).loop, dither: true };
    }

    // The frame size for out (the save's size) at a longest edge, never
    // larger than out; whole pixels, at least 1; even sides (a video's
    // chroma is halved) rounded down, at least 2.
    function animSize(out, edge, even) {
        var long = Math.max(out.w, out.h), k = Math.min(1, Math.max(1, Number(edge) || long) / long);
        var w = Math.max(1, Math.round(out.w * k)), h = Math.max(1, Math.round(out.h * k));

        return even ? { w: Math.max(2, w - (w & 1)), h: Math.max(2, h - (h & 1)) } : { w: w, h: h };
    }

    // A video's bit rate for frames of size at fps: a tenth of a bit per
    // pixel, at least 250 kbit/s.
    function animBitrate(size, fps) {
        return Math.max(250000, Math.round(size.w * size.h * fps / 10));
    }

    // The edges the dialog offers for out: those under its longest edge,
    // and that edge itself when it is shorter than the largest.
    function animEdges(out, format) {
        var f = ANIM_FORMATS[format] || ANIM_FORMATS.gif, long = Math.max(out.w, out.h);
        var list = f.edges.filter(function (e) { return e < long; });

        if (long <= f.edges[f.edges.length - 1]) {
            list.push(long);
        }

        return list.length ? list : [long];
    }

    // How many frames one play of ms holds at fps.
    function animFrames(ms, fps) {
        return Math.max(1, Math.round(Math.max(0, Number(ms) || 0) * fps / 1000));
    }

    // n frame numbers spread evenly over count, each once: the samples the
    // palette and the estimate come from.
    function animSamples(count, n) {
        var out = [];

        for (var k = 0; k < Math.min(n, count); k++) {
            var i = Math.floor((k + 0.5) * count / Math.min(n, count));

            if (out.indexOf(i) < 0) {
                out.push(i);
            }
        }

        return out;
    }

    // The file's size from the encoder's header and average frame.
    function animEstimate(header, frame, count) {
        return Math.round((Number(header) || 0) + (Number(frame) || 0) * Math.max(0, count) + 1);
    }

    // The file name: the picture's name with the format's extension.
    function animName(name, ext) {
        var base = String(name || '').replace(/^.*[\\/]/, '').replace(/\.[^.]*$/, '');

        return (base || 'animation') + '.' + ext;
    }

    var RENDER = {
        ANIM_FORMATS: ANIM_FORMATS, animFormats: animFormats, animSwitch: animSwitch, animShown: animShown, animLoops: animLoops, animDefaults: animDefaults, animSize: animSize, animEdges: animEdges,
        animBitrate: animBitrate, animFrames: animFrames, animSamples: animSamples, animEstimate: animEstimate, animName: animName
    };

    // -- saving an animation into Files (pg_image_editor_render.js) --

    // Whether a file of bytes fits the server's limit (0: none known).
    function animFits(bytes, limit) {
        return !(Number(limit) > 0) || (Number(bytes) || 0) <= Number(limit);
    }

    // A smaller longest edge or frame rate whose file fits limit, from the
    // estimate at set: the size scales with the frame's area and the frame
    // count. The largest such file (the least lost), with a tenth spare;
    // null when the settings fit or nothing offered does.
    function animSmaller(out, set, bytes, limit) {
        var f = ANIM_FORMATS[set.format] || ANIM_FORMATS.gif, now = animSize(out, set.edge), best = null;

        if (animFits(bytes, limit)) {
            return null;
        }

        animEdges(out, set.format).forEach(function (edge) {
            var size = animSize(out, edge), area = (size.w * size.h) / (now.w * now.h);

            f.rates.forEach(function (fps) {
                var est = Math.round(bytes * area * fps / set.fps);

                if ((size.w <= now.w) && (fps <= set.fps) && ((size.w < now.w) || (fps < set.fps)) && (est * 1.1 <= limit)
                    && (!best || (est > best.bytes) || ((est === best.bytes) && (edge > best.edge)))) {
                    best = { edge: edge, fps: fps, bytes: est };
                }
            });
        });

        return best;
    }

    // What a save into Files does: replace the animation the editor opened
    // when it is of the same format and may be written over, else a new
    // file.
    function animSaveMode(made, format) {
        return (made && made.replace && (made.format === (ANIM_FORMATS[format] || ANIM_FORMATS.gif).ext)) ? 'replace' : 'new';
    }

    // The layers of a document: the open scene's and each closed scene's
    // (a canvas's scenes keep theirs in their entry).
    function docLayerLists(doc) {
        var lists = (doc && Array.isArray(doc.layers)) ? [doc.layers] : [];

        ((doc && Array.isArray(doc.scenes)) ? doc.scenes : []).forEach(function (s) {
            if (s && Array.isArray(s.layers)) {
                lists.push(s.layers);
            }
        });

        return lists;
    }

    // Pictures from this computer (a PNG or JPEG data: address, no file
    // yet) of picture layers and frames in every scene: a save into Files
    // sends them along to be kept as files, so the document its version
    // keeps holds no pixels.
    function animPictures(doc) {
        var list = [];

        docLayerLists(doc).forEach(function (layers) {
            layers.forEach(function (l) {
                if (l && ((l.type === 'image') || (l.type === 'frame')) && !l.fileId && /^data:image\/(png|jpeg);base64,/.test(l.src || '')) {
                    list.push({ id: l.id, data: l.src, name: l.fileName || '' });
                }
            });
        });

        return list;
    }

    // The files a save kept ({ layer id: { id, url } }): their layers, in
    // every scene, point at them from now on. How many changed.
    function picturesTaken(doc, saved) {
        var n = 0;

        if (!saved || (typeof saved !== 'object')) {
            return 0;
        }

        docLayerLists(doc).forEach(function (layers) {
            layers.forEach(function (l) {
                if (l && Object.prototype.hasOwnProperty.call(saved, l.id) && saved[l.id]) {
                    l.src = saved[l.id].url;
                    l.fileId = saved[l.id].id;
                    delete l.fileName;
                    n++;
                }
            });
        });

        return n;
    }

    var ANIMSAVE = { animFits: animFits, animSmaller: animSmaller, animSaveMode: animSaveMode, animPictures: animPictures, picturesTaken: picturesTaken };

    // -- motion in a saved SVG (pg_image_editor_svg.js) --

    // Samples over one play: enough for an ease to read as a curve.
    var SVG_MOTION_STEPS = 50;

    // The motion of an SVG file's layers, as numbers the server writes its
    // own @keyframes from (pg_image_editor_svg_motion_css()): for each of
    // layers (in the file's order) that moves, its index n (its group's
    // class pgm-n), the centre it turns about and frames [percent, opacity,
    // x, y, scale, rot]. A wipe, a drawn stroke or typed letters show as the
    // share revealed, faded: a style sheet cannot cut them. A clipped layer
    // whose masks move otherwise than it does (clipApart()) lies inside
    // them, not at the top of the file: its entry is marked deep, and each
    // of its masks that moves has a deep entry of its own ({ of: l's id,
    // mask: the mask's id }), numbered after the layers. null when nothing
    // moves.
    function svgMotion(doc, layers) {
        var m = docMotion(doc), out = [], all = (doc && doc.layers) || layers, next = (layers || []).length;
        var add = function (l, n, stateAt, more) {
            var frames = [], len = Array.from(String(l.text || '')).length;

            for (var i = 0; i <= SVG_MOTION_STEPS; i++) {
                var t = Math.min(m.duration - 1, m.duration * i / SVG_MOTION_STEPS), st = stateAt(all, l, t, m.duration);
                var shown = (st.clip ? clamp(Number(st.clip.f) || 0, 0, 1) : 1) * clamp(st.draw, 0, 1) * ((st.chars !== null) && len ? clamp(st.chars / len, 0, 1) : 1);

                frames.push([Math.round(10000 * i / SVG_MOTION_STEPS) / 100].concat([clamp(st.opacity, 0, 1) * shown, st.x, st.y, st.scale, st.rot].map(function (v) {
                    return Math.round(v * 1000) / 1000;
                })));
            }

            // A frame equal to both neighbours adds nothing.
            frames = frames.filter(function (f, i) {
                var a = frames[i - 1], b = frames[i + 1];

                return !a || !b || (f.slice(1).join() !== a.slice(1).join()) || (f.slice(1).join() !== b.slice(1).join());
            });

            out.push(Object.assign({ n: n, cx: Math.round(((Number(l.x) || 0) + (Number(l.w) || 0) / 2) * 1000) / 1000, cy: Math.round(((Number(l.y) || 0) + (Number(l.h) || 0) / 2) * 1000) / 1000, frames: frames }, more));
        };

        (layers || []).forEach(function (l, n) {
            var apart = clipApart({ layers: all, motion: doc && doc.motion }, l);

            if (attachMoves(all, l) && (l.type !== 'redact')) {
                add(l, n, groupMotionAt, apart ? { deep: true } : null);
            }

            (apart ? clipMasks(all, l) : []).forEach(function (k) {
                if (attachMoves(all, k)) {
                    add(k, next++, clipMotionAt, { deep: true, of: l.id, mask: k.id });
                }
            });
        });

        return out.length ? { duration: m.duration, loop: m.loop, layers: out } : null;
    }

    // Whether a top-level element of a saved SVG is the group a save put
    // around one moving layer: a g whose only class is pgm-n, with no other
    // attribute than that and a transform, holding one element. It opens as
    // that element (svgMotionOpen()), so a text stays a text.
    function svgMotionGroup(name, cls, attrs, children) {
        return (name === 'g') && /^\s*pgm-\d+\s*$/.test(String(cls || '')) && (children === 1)
            && (attrs || []).every(function (a) { return (a === 'class') || (a === 'transform'); });
    }

    // A class list without the pgm-n names a save gives its groups, so a
    // stale one never matches a later save's rules.
    function svgMotionClass(cls) {
        return String(cls || '').split(/\s+/).filter(function (c) { return c && !/^pgm-\d+$/.test(c); }).join(' ');
    }

    var SVGMOTION = { svgMotion: svgMotion, svgMotionGroup: svgMotionGroup, svgMotionClass: svgMotionClass };

    // -- access (pg_image_editor_access.js) --

    // A letter picks a tool of the call: the first of its tools the call
    // has, so A is Adjust on the rail and Arrow on the mini bar.
    var KEY_TOOLS = {
        v: ['select'], c: ['crop'], a: ['adjust', 'arrow'], d: ['draw'], t: ['text'], r: ['redact'], u: ['rect'], s: ['sticker'],
        f: ['frame'], p: ['vector', 'pen'], b: ['artboard'], i: ['image'], e: ['export'], l: ['line'], o: ['ellipse'],
        m: ['motion'], q: ['area'], x: ['scissors'], g: ['builder'], w: ['warp'], n: ['puppet']
    };

    function toolForKey(key, list) {
        var k = String(key || '').toLowerCase(), i;

        if (!list || !KEY_TOOLS.hasOwnProperty(k)) {
            return null;
        }

        for (i = 0; i < KEY_TOOLS[k].length; i++) {
            if (list.indexOf(KEY_TOOLS[k][i]) >= 0) {
                return KEY_TOOLS[k][i];
            }
        }

        return null;
    }

    // The letter that picks tool id in a call with these tools, upper case,
    // or '' when another tool of the call takes it first.
    function toolKey(id, list) {
        var keys = Object.keys(KEY_TOOLS), i;

        for (i = 0; i < keys.length; i++) {
            if ((KEY_TOOLS[keys[i]].indexOf(id) >= 0) && (toolForKey(keys[i], list || [id]) === id)) {
                return keys[i].toUpperCase();
            }
        }

        return '';
    }

    // Tab in a box that keeps the focus: the next control (back: the one
    // before), round from the last to the first; -1 with none. From outside
    // the list Tab starts at the first, Shift+Tab at the last.
    function trapFocus(count, index, back) {
        if (!(count > 0)) {
            return -1;
        }

        if ((index < 0) || (index >= count)) {
            return back ? count - 1 : 0;
        }

        return (index + (back ? count - 1 : 1)) % count;
    }

    // A layer's angle under a two-finger twist: its angle at the start plus
    // the turn of the line between the fingers (radians, from and to),
    // within -180 to 180, held on a right angle or a half one within 4
    // degrees, to a tenth of a degree.
    function twistAngle(rot, from, to) {
        var a = (Number(rot) || 0) + ((to - from) * 180 / Math.PI), near;

        a = ((a % 360) + 360) % 360;
        a = (a > 180) ? a - 360 : a;
        near = Math.round(a / 45) * 45;

        if (Math.abs(a - near) <= 4) {
            a = near;
        }

        a = Math.round(a * 10) / 10;

        return (a <= -180) ? a + 360 : (a === 0 ? 0 : a);
    }

    // How near, in screen pixels, a press must come to a point or an edge
    // a tool picks up (pointer: the PointerEvent's pointerType): a finger
    // gets half of a 44 px target, a mouse or a pen the tool's own reach.
    var TOUCH_REACH = 22;

    function touchReach(pointer, px) {
        return (pointer === 'touch') ? Math.max(TOUCH_REACH, Number(px) || 0) : (Number(px) || 0);
    }

    // The keys and touches of the tools that have their own, one group per
    // tool of the call, titled with its name.
    var KEY_MODES = {
        area: [
            { keys: ['Shift', 'Drag'], label: 'keyAreaAdd' },
            { keys: ['Alt', 'Drag'], label: 'keyAreaSubtract' },
            { keys: ['DoubleClick'], label: 'keyAreaClose' },
            { keys: [], label: 'touchAreaClose' }
        ],
        builder: [
            { keys: ['Alt', 'Drag'], label: 'keyBuilderRemove' }
        ],
        puppet: [
            { keys: ['Click'], label: 'keyPinAdd' },
            { keys: ['Alt', 'Click'], label: 'keyPinRemove' },
            { keys: ['Delete'], label: 'keyPinDelete' },
            { keys: ['Arrows'], label: 'keyPinNudge' },
            { keys: ['Shift', 'Arrows'], label: 'keyPinNudgeMore' }
        ]
    };

    // The help sheet's groups for a call's tools: { title, rows: [{ keys,
    // label }] }, keys as tokens (Mod is Ctrl, or Cmd on a Mac; Space,
    // Delete, Arrows, Drag, Click and DoubleClick are named by the sheet),
    // title and label as label keys. Layer keys show only with a tool that
    // makes layers, Enter only with Crop, a tool's own group (KEY_MODES)
    // only with that tool.
    var KEY_NOLAYERS = ['crop', 'adjust', 'export'];

    function keyMap(list) {
        list = list || [];

        var tools = [], layers = list.some(function (id) { return KEY_NOLAYERS.indexOf(id) < 0; });
        var groups = [];

        list.forEach(function (id) {
            var k = toolKey(id, list);

            if (k) {
                tools.push({ keys: [k], label: 'tool_' + id });
            }
        });

        if (tools.length) {
            groups.push({ title: 'keysTools', rows: tools });
        }

        groups.push({ title: 'keysEdit', rows: [
            { keys: ['Mod', 'Z'], label: 'undo' },
            { keys: ['Mod', 'Shift', 'Z'], label: 'redo' },
            { keys: ['Mod', 'S'], label: 'save' }
        ].concat((list.indexOf('crop') >= 0) ? [{ keys: ['Enter'], label: 'keyApply' }] : [], [
            { keys: ['Esc'], label: 'keyEscape' },
            { keys: ['?'], label: 'keyHelp' }
        ]) });

        if (layers) {
            groups.push({ title: 'keysLayers', rows: [
                { keys: ['Arrows'], label: 'keyNudge' },
                { keys: ['Shift', 'Arrows'], label: 'keyNudgeMore' },
                { keys: ['Delete'], label: 'keyDelete' },
                { keys: ['Mod', 'D'], label: 'keyDuplicate' },
                { keys: ['Mod', 'C'], label: 'keyCopy' },
                { keys: ['Mod', 'V'], label: 'keyPaste' },
                { keys: ['Mod', 'A'], label: 'keySelectAll' },
                { keys: ['Mod', 'G'], label: 'keyGroup' },
                { keys: ['Mod', 'Shift', 'G'], label: 'keyUngroup' }
            ] });
        }

        list.forEach(function (id) {
            if (KEY_MODES.hasOwnProperty(id)) {
                groups.push({ title: 'tool_' + id, rows: KEY_MODES[id].slice() });
            }
        });

        if (list.indexOf('motion') >= 0) {
            groups.push({ title: 'keysTimeline', rows: [
                { keys: ['K'], label: 'keyPlay' },
                { keys: ['J / L'], label: 'keyShuttle' },
                { keys: ['LeftRight'], label: 'keyFrame' },
                { keys: ['Shift', 'LeftRight'], label: 'keySecond' },
                { keys: ['Home'], label: 'keyStart' },
                { keys: ['End'], label: 'keyEnd' },
                { keys: ['I'], label: 'keyMarkIn' },
                { keys: ['O'], label: 'keyMarkOut' },
                { keys: ['S'], label: 'keySplit' }
            ] });
        }

        groups.push({ title: 'keysView', rows: [
            { keys: ['+'], label: 'zoomIn' },
            { keys: ['-'], label: 'zoomOut' },
            { keys: ['0'], label: 'zoomFit' },
            { keys: ['1'], label: 'zoomActual' },
            { keys: ['Space', 'Drag'], label: 'keyPan' }
        ] });

        groups.push({ title: 'keysTouch', rows: [
            { keys: [], label: 'touchPan' },
            { keys: [], label: 'touchFit' }
        ].concat(layers ? [{ keys: [], label: 'touchTwist' }] : []) });

        return groups;
    }

    // The letters the Animate tool keeps for its timeline (play, shuttle,
    // trim, split) over the tool letters they would pick elsewhere.
    var TIMELINE_LETTERS = 'jklios';

    function timelineLetter(k) {
        return (typeof k === 'string') && (k.length === 1) && (TIMELINE_LETTERS.indexOf(k.toLowerCase()) >= 0);
    }

    // The playhead after key k in the Animate tool, at now on a timeline of
    // end ms: the arrows step to the next or previous frame of fps (Shift: to
    // the next or previous whole second), Home goes to the start and End to
    // the end; null for another key. Half a millisecond of slack keeps a
    // playhead on a rounded frame from stepping to that same frame again.
    var TIMELINE_FPS = 30;

    function timelineKey(now, k, shift, end, fps) {
        var dir = { ArrowLeft: -1, ArrowRight: 1 }[k], step, at;

        end = Math.max(0, Number(end) || 0);
        now = clamp(Number(now) || 0, 0, end);

        if (k === 'Home') {
            return 0;
        }

        if (k === 'End') {
            return end;
        }

        if (!dir) {
            return null;
        }

        step = shift ? 1000 : 1000 / ((fps > 0) ? fps : TIMELINE_FPS);
        at = (dir > 0) ? Math.floor((now + 0.5) / step) + 1 : Math.ceil((now - 0.5) / step) - 1;

        return clamp(Math.round(at * step), 0, end);
    }

    // True when an animation of total ms played loop times (0 forever) moves
    // for longer than 5 seconds: WCAG 2.2.2 then asks for a way to pause it
    // where it shows beside other content, which a GIF, APNG or WebP lacks.
    var MOTION_PAUSE_MS = 5000;

    function motionLong(total, loop) {
        total = Number(total) || 0;
        loop = Math.round(Number(loop) || 0);

        return (total > 0) && ((loop <= 0) || (total * loop > MOTION_PAUSE_MS));
    }

    var ACCESS = { KEY_TOOLS: KEY_TOOLS, toolForKey: toolForKey, toolKey: toolKey, trapFocus: trapFocus, twistAngle: twistAngle, keyMap: keyMap,
        TOUCH_REACH: TOUCH_REACH, touchReach: touchReach, KEY_MODES: KEY_MODES, TIMELINE_FPS: TIMELINE_FPS, timelineKey: timelineKey, timelineLetter: timelineLetter, motionLong: motionLong };

    // -- The selection's commands (pg_image_editor_actions.js) --

    // The commands the bar over a small screen's stage offers for what is
    // selected, in order, as [{ name, off }]. s.layers and s.free: the
    // selected layers (with a tool that selects layers) and how many of them
    // are unlocked; s.picture: the picture selected; s.area: an area
    // selected with Select area; s.sheet: a closed panel sheet that Options
    // opens; s.can: which of the area's commands the editor has, and
    // pictureLayer, whether it can have the server draw the picture for
    // Convert to a layer. Options comes first; the rest keep the panel's
    // order. Short enough for a phone's width: what does not fit (arrange,
    // align) is in the panel.
    function actionList(s) {
        var can = s.can || {}, out = [];
        var add = function (name, off) { out.push({ name: name, off: !!off }); };

        if (s.place === 'object') {
            return objectActions(s);
        }

        if (!s.layers && !s.picture && !s.area) {
            return out;
        }

        // A chosen deformation pin: its removal first, as a phone has
        // neither Alt nor the Delete key; Delete still removes the layer.
        if (s.pin && s.layers) {
            add('removePin');
        }

        if (s.sheet) {
            add('options');
        }

        if (s.layers) {
            // Group for several layers, Ungroup for a picked group (s.group,
            // s.ungroup as the context menu reads them).
            if (s.group) {
                add('group');
            }

            if (s.ungroup) {
                add('ungroup');
            }

            // Make and Release clipping mask (s.clipMake, s.clipRelease).
            if (s.clipMake) {
                add('clipMaskMake');
            }

            if (s.clipRelease) {
                add('clipMaskRelease');
            }

            // One clip in the Animate tool: Split at the playhead too.
            if (s.split) {
                add('split', !s.free);
            }

            add('duplicate');
            add('remove', !s.free);

            // s.move: how many of them move (neither locked nor fixed). A
            // phone has no arrow keys: four arrows nudge them (nudgeStep()).
            if (s.move) {
                ['nudgeLeft', 'nudgeUp', 'nudgeDown', 'nudgeRight'].forEach(function (name) { add(name); });
            }
        } else if (s.picture) {
            add('lockPicture');

            if (can.pictureLayer) {
                add('pictureLayer');
            }

            add('removePicture');
        } else {
            ['erase', 'keep', 'copy', 'cutToLayer', 'adjust'].forEach(function (name) {
                if (can[name]) {
                    add(name);
                }
            });
            add('redact', !can.redact);
            add('invert');
            add('deselect');
        }

        return out;
    }

    // Whether a corner keeps a layer's proportions while it resizes it
    // (pointer: the PointerEvent's pointerType): with a finger or a pen
    // always, a touch screen having no Shift; with the mouse when the type
    // keeps them (ratio: a picture), Shift doing the other.
    function keepRatio(pointer, shift, ratio) {
        return (pointer === 'touch') || (pointer === 'pen') || (!!shift !== !!ratio);
    }

    // The bar over the selected object where the panel is not a sheet (s as
    // actionList() reads it, and s.kind: the one layer's type; s.animate:
    // the Animate tool; s.sound: the one clip has a sound track). The type's
    // own command (a text: Edit text; a video in Animate: Split, then Detach
    // sound with a sound track), Motion in Animate (never for a redaction, which
    // does not move), Group or Ungroup (s.group, s.ungroup), Duplicate,
    // Delete, Lock, More (the context menu's list). Every layer locked:
    // Unlock and More. The picture and an area keep their commands in the
    // panel: no bar.
    function objectActions(s) {
        var out = [];
        var add = function (name) { out.push({ name: name, off: false }); };

        if (!s.layers) {
            return out;
        }

        if (!s.free) {
            add('unlock');
            add('more');
            return out;
        }

        if (s.layers === 1) {
            if (s.kind === 'text') {
                add('editText');
            }

            if (s.animate && (s.kind === 'video')) {
                add('split');
            }

            // Detach sound for one clip with a sound track (s.sound); off
            // 1× its press says why.
            if (s.animate && (s.kind === 'video') && s.sound) {
                add('detachSound');
            }

            // Follow an area of the video showing at the playhead: never a
            // video itself, never a redaction (it does not move).
            if (s.animate && s.follow && (s.kind !== 'video') && (s.kind !== 'redact')) {
                add('follow');
            }

            if (s.animate && (s.kind !== 'redact')) {
                add('motion');
            }
        }

        if (s.group) {
            add('group');
        }

        if (s.ungroup) {
            add('ungroup');
        }

        if (s.clipMake) {
            add('clipMaskMake');
        }

        if (s.clipRelease) {
            add('clipMaskRelease');
        }

        ['duplicate', 'remove', 'lock', 'more'].forEach(add);

        return out;
    }

    // How far the bar keeps from the selection's box in screen px: the gap,
    // a box handle's half size, and the turning handle's reach above the
    // box (26 px out, 5 px its half size).
    var ACT_GAP = 8, ACT_HANDLE = 5, ACT_TURN = 31;

    // Where the bar over the object goes, in px of the stage: box { x, y,
    // w, h } the selection's bounds, bar { w, h } its size, stage { w, h,
    // bottom } with bottom what the play bar and the tracks cover. Centred
    // above the box, clear of the turning handle; below it where there is
    // no room above; always inside the stage and above its covered bottom.
    // { x, y, below }.
    function actBarPlace(box, bar, stage) {
        var pad = ACT_GAP, floor = (stage.h - (stage.bottom || 0)) - bar.h - pad;
        var x = box.x + box.w / 2 - bar.w / 2, y = box.y - ACT_TURN - ACT_GAP - bar.h, below = false;

        if (y < pad) {
            y = box.y + box.h + ACT_HANDLE + ACT_GAP;
            below = true;
        }

        x = Math.max(pad, Math.min(x, stage.w - bar.w - pad));
        y = Math.max(pad, Math.min(y, floor));

        return { x: Math.round(x), y: Math.round(y), below: below };
    }

    // A nudge of the selected layers in document px: dir left, right, up
    // or down; 1 px, big (Shift with an arrow key, a held arrow on the bar)
    // 10 px. [dx, dy], or null for another dir.
    var NUDGE_DIRS = { left: [-1, 0], right: [1, 0], up: [0, -1], down: [0, 1] };

    function nudgeStep(dir, big) {
        var d = Object.prototype.hasOwnProperty.call(NUDGE_DIRS, dir) ? NUDGE_DIRS[dir] : null, n = big ? 10 : 1;

        return d ? [d[0] * n, d[1] * n] : null;
    }

    var ACTIONS = { actionList: actionList, keepRatio: keepRatio, actBarPlace: actBarPlace, nudgeStep: nudgeStep };

    // -- The context menu (pg_image_editor_menu.js) --

    // The layers' order and alignment and the shapes' combinations, as the
    // panel offers them.
    var MENU_ORDER = ['front', 'forward', 'backward', 'back'];
    var MENU_ALIGN = ['alignLeft', 'alignCenter', 'alignRight', 'alignTop', 'alignMiddle', 'alignBottom', 'distX', 'distY'];
    var MENU_COMBINE = ['unite', 'minusFront', 'intersect', 'exclude', 'divide'];

    // The items of the menu a right click, a long press or the menu key
    // opens, in order: [{ name, off, sub, mode, on }], a separator as
    // { sep: true }. s.at: 'stage', 'rail' or 'scene'.
    // On the stage the selection's commands start from actionList() (s.layers,
    // s.free, s.picture, s.area, s.can as there) and the menu adds the rest:
    // s.clip (layers to paste), s.locked and s.hidden (every selected layer
    // is), s.areas (selected unlocked shapes with an area), s.texts, s.warp
    // (one warped layer), s.svg (one imported SVG), s.count (the layers),
    // s.imports (the Import button is there) and s.site (Import from the
    // site), s.canvas (the Canvas tool is offered), s.attach (the targets
    // one free layer may attach to) and s.attached (it is attached),
    // s.styleCopy (a selected layer has a look, styleOf()) and s.stylePaste
    // (a look is copied and a selected layer may take it).
    // On a clip's row of the tracks s.clipRow { sound } adds Split clip and,
    // with a sound track, Detach sound before the stage's items.
    // On a rail item: s.modes, its tools, and s.tool; one mode has no menu.
    // On a scene: s.index, s.count and s.max of the scenes.
    // Under Add sound (s.at 'detachFrom'): s.clips, the ids of the clips
    // whose sound may be detached, one item each.
    function menuList(s) {
        var out = [], acts;
        var item = function (name, off, extra) {
            var it = { name: name, off: !!off };

            Object.keys(extra || {}).forEach(function (k) { it[k] = extra[k]; });
            out.push(it);
        };
        var sep = function () {
            if (out.length && !out[out.length - 1].sep) {
                out.push({ sep: true });
            }
        };
        var sub = function (names, off) {
            return names.map(function (n) { return { name: n, off: !!(off && off(n)) }; });
        };

        if (s.at === 'rail') {
            return ((s.modes || []).length > 1) ? s.modes.map(function (m) { return { name: 'mode', mode: m, on: m === s.tool, off: false }; }) : out;
        }

        if (s.at === 'detachFrom') {
            return (s.clips || []).map(function (id) { return { name: 'detachClip', clip: id, off: false }; });
        }

        if (s.at === 'scene') {
            item('sceneDuplicate', s.count >= s.max);
            item('sceneEarlier', s.index <= 0);
            item('sceneLater', s.index >= s.count - 1);
            sep();
            item('sceneDelete', s.count < 2);

            return out;
        }

        acts = actionList({ layers: s.layers, free: s.free, picture: s.picture, area: s.area, sheet: false, can: s.can });

        if (s.layers) {
            if (s.clipRow) {
                item('split', !s.free);

                if (s.clipRow.sound) {
                    item('detachSound', !s.free);
                }

                sep();
            }

            item('cut', !s.free);
            item('copyLayers');
            item('paste', !s.clip);

            // A layer with a look: its style copied and laid on others.
            if (s.styleCopy || s.stylePaste) {
                item('copyStyle', !s.styleCopy);
                item('pasteStyle', !s.stylePaste);
            }

            acts.forEach(function (a) { item(a.name, a.off); });
            sep();

            if (s.group || s.ungroup) {
                item('group', !s.group);
                item('ungroup', !s.ungroup);
            }

            if (s.clipMake || s.clipRelease) {
                item('clipMaskMake', !s.clipMake);
                item('clipMaskRelease', !s.clipRelease);
            }

            // One free layer: the layers and groups it may attach to.
            if ((s.attach || []).length) {
                item('attach', false, { sub: s.attach.map(function (att) { return { name: 'attachTo', att: att, off: false }; }) });
            }

            if (s.attached) {
                item('detach');
            }

            item('order', false, { sub: sub(MENU_ORDER) });
            item('align', !s.free, { sub: sub(MENU_ALIGN, function (n) { return (n === 'distX' || n === 'distY') && (s.free < 3); }) });
            item(s.locked ? 'unlock' : 'lock');
            item(s.hidden ? 'show' : 'hide');
            sep();

            if (s.areas >= 2) {
                item('combine', false, { sub: sub(MENU_COMBINE) });
            }

            if (s.texts) {
                item('outlines');
            }

            if (s.warp) {
                item('expandWarp');
            }

            if (s.svg) {
                item('breakApart');
            }
        } else if (s.picture || s.area) {
            acts.forEach(function (a) { item(a.name, a.off); });

            if (s.picture) {
                sep();
                item('paste', !s.clip);
            }
        } else {
            item('paste', !s.clip);
            item('selectAll', !s.count);
            sep();

            if (s.imports && s.site) {
                item('import', false, { sub: sub(['importComputer', 'importSite']) });
            } else if (s.imports) {
                item('importFile');
            }

            if (s.canvas) {
                item('canvasSize');
            }

            item('fit');
        }

        if (out.length && out[out.length - 1].sep) {
            out.pop();
        }

        return out;
    }

    var MENU = { menuList: menuList };

    // ---- video: demux and seek (pg_image_editor_video.js) ----

    // A video file read in the browser: its tracks from its own MP4 (ISO
    // BMFF) or WebM (Matroska) reader, each with the decoder configuration
    // WebCodecs takes and its samples in decode order as
    // { at, size, ts, dur, key } (bytes from at, presentation time and
    // length in microseconds, a key frame). A failure throws an Error whose
    // message is a code: video-format, video-broken, video-fragmented.

    // Frames kept decoded: about this many bytes of pictures, never fewer
    // than VIDEO_CACHE_MIN nor more than VIDEO_CACHE_MAX frames.
    var VIDEO_CACHE_BYTES = 192 * 1024 * 1024;
    var VIDEO_CACHE_MIN = 8;
    var VIDEO_CACHE_MAX = 90;
    // Samples a source keeps fed past the one asked for, so a decoder that
    // reorders (B-frames) gives it out without a flush; at most what the
    // cache holds beside it (videoFeedAhead()).
    var VIDEO_AHEAD = 12;
    // Decoding on is chosen over a reset while the decoder stands at most
    // this many samples before the asked frame's key frame.
    var VIDEO_NEAR = 30;
    // With nothing out of the decoder for this long a wait ends in a flush
    // even while samples are queued or more could be fed.
    var VIDEO_STALL_MS = 2000;

    function videoFail(code) {
        return new Error(code);
    }

    function vU16(b, i) {
        return (b[i] << 8) | b[i + 1];
    }

    function vU32(b, i) {
        if (i + 4 > b.length) {
            throw videoFail('video-broken');
        }

        return ((b[i] << 24) >>> 0) + ((b[i + 1] << 16) | (b[i + 2] << 8) | b[i + 3]);
    }

    function vU64(b, i) {
        return vU32(b, i) * 4294967296 + vU32(b, i + 4);
    }

    function vHex(n) {
        return ((n < 16) ? '0' : '') + n.toString(16);
    }

    function vPad(n) {
        return ((n < 10) ? '0' : '') + n;
    }

    function vText(b, i, n) {
        return String.fromCharCode.apply(null, Array.prototype.slice.call(b.subarray(i, i + n)));
    }

    // The format told by the first bytes: 'mp4', 'webm' or ''.
    function videoKind(b) {
        if ((b.length >= 12) && (['ftyp', 'moov', 'mdat', 'free', 'wide', 'skip'].indexOf(vText(b, 4, 4)) >= 0)) {
            return 'mp4';
        }

        return ((b.length >= 4) && (b[0] === 0x1A) && (b[1] === 0x45) && (b[2] === 0xDF) && (b[3] === 0xA3)) ? 'webm' : '';
    }

    // The codec strings of the decoder configuration records.
    function avcCodec(c) {
        return 'avc1.' + vHex(c[1]) + vHex(c[2]) + vHex(c[3]);
    }

    // RFC 6381 for HEVC: profile space and idc, the compatibility flags in
    // reverse bit order, tier and level, the constraint bytes without the
    // trailing zeros.
    function hevcCodec(type, c) {
        var flags = vU32(c, 2), rev = 0, i, s, last = 11;

        for (i = 0; i < 32; i++) {
            rev = ((rev << 1) | ((flags >>> i) & 1)) >>> 0;
        }

        s = type + '.' + ['', 'A', 'B', 'C'][c[1] >> 6] + (c[1] & 31) + '.' + rev.toString(16).toUpperCase() + '.' + ((c[1] & 32) ? 'H' : 'L') + c[12];

        while ((last >= 6) && !c[last]) {
            last--;
        }

        for (i = 6; i <= last; i++) {
            s += '.' + c[i].toString(16).toUpperCase();
        }

        return s;
    }

    function av1Codec(c) {
        var depth = (c[2] & 64) ? ((c[2] & 32) ? 12 : 10) : 8;

        return 'av01.' + (c[1] >> 5) + '.' + vPad(c[1] & 31) + ((c[2] & 128) ? 'H' : 'M') + '.' + vPad(depth);
    }

    // AAC: the audio object type of the AudioSpecificConfig.
    function aacCodec(asc) {
        var aot = asc.length ? (asc[0] >> 3) : 2;

        if ((aot === 31) && (asc.length > 1)) {
            aot = 32 + (((asc[0] & 7) << 3) | (asc[1] >> 5));
        }

        return 'mp4a.40.' + aot;
    }

    // ---- MP4 ----

    // The boxes from `from` to `to` as [{ type, at (body), end }].
    function mp4Boxes(b, from, to) {
        var out = [], at = from;

        while (at + 8 <= to) {
            var size = vU32(b, at), head = 8;

            if (size === 1) {
                size = vU64(b, at + 8);
                head = 16;
            } else if (size === 0) {
                size = to - at;
            }

            if ((size < head) || (at + size > to)) {
                throw videoFail('video-broken');
            }

            out.push({ type: vText(b, at + 4, 4), at: at + head, end: at + size });
            at += size;
        }

        return out;
    }

    // The first box along path (['mdia', 'minf']) under a box, or null.
    function mp4Find(b, box, path) {
        for (var i = 0; box && (i < path.length); i++) {
            var next = null;

            mp4Boxes(b, box.at, box.end).some(function (c) {
                return (c.type === path[i]) && !!(next = c);
            });
            box = next;
        }

        return box;
    }

    // A table box's entries (count at body + 4) through read(i, at).
    function mp4Table(b, box, width, read) {
        if (!box) {
            return [];
        }

        var n = vU32(b, box.at + 4), out = [], i;

        if (box.at + 8 + n * width > box.end) {
            throw videoFail('video-broken');
        }

        for (i = 0; i < n; i++) {
            out.push(read(box.at + 8 + i * width));
        }

        return out;
    }

    // The sample entry's codec, its description and size or sound.
    function mp4Entry(b, stsd, tr) {
        var e = mp4Boxes(b, stsd.at + 8, stsd.end)[0];

        if (!e) {
            throw videoFail('video-broken');
        }

        tr.fourcc = e.type;

        if (tr.kind === 'video') {
            tr.width = vU16(b, e.at + 24);
            tr.height = vU16(b, e.at + 26);
            mp4Boxes(b, e.at + 78, e.end).forEach(function (c) {
                var body = b.slice(c.at, c.end);

                if (c.type === 'avcC') {
                    tr.codec = avcCodec(body);
                    tr.description = body;
                } else if (c.type === 'hvcC') {
                    tr.codec = hevcCodec((e.type === 'hev1') ? 'hev1' : 'hvc1', body);
                    tr.description = body;
                } else if (c.type === 'vpcC') {
                    tr.codec = 'vp09.' + vPad(body[4]) + '.' + vPad(body[5]) + '.' + vPad(body[6] >> 4);
                } else if (c.type === 'av1C') {
                    tr.codec = av1Codec(body);
                    tr.description = body;
                }
            });
        } else {
            var version = vU16(b, e.at + 8);

            tr.channels = vU16(b, e.at + 16);
            tr.rate = vU16(b, e.at + 24);
            mp4Boxes(b, e.at + 28 + ((version === 1) ? 16 : (version === 2) ? 36 : 0), e.end).forEach(function (c) {
                if (c.type === 'esds') {
                    var dsi = mp4Descriptor(b, c.at + 4, c.end, 5);

                    tr.description = dsi;
                    tr.codec = aacCodec(dsi || new Uint8Array(0));
                } else if (c.type === 'dOps') {
                    tr.codec = 'opus';
                }
            });

            if (!tr.codec && (e.type === 'Opus')) {
                tr.codec = 'opus';
            }
        }

        if (!tr.codec) {
            tr.codec = e.type;
        }
    }

    // The body of the descriptor with tag `want` inside an esds (ES 3,
    // DecoderConfig 4, DecoderSpecificInfo 5), or null.
    function mp4Descriptor(b, at, end, want) {
        while (at + 2 <= end) {
            var tag = b[at++], len = 0, k = 0;

            do {
                len = (len << 7) | (b[at] & 127);
            } while ((b[at++] & 128) && (++k < 4));

            if (tag === want) {
                return b.slice(at, Math.min(end, at + len));
            }

            if (tag === 3) {
                var flags = b[at + 2];

                at += 3 + ((flags & 128) ? 2 : 0) + ((flags & 32) ? 1 + b[at + 3] : 0) + ((flags & 64) ? 2 : 0);
            } else if (tag === 4) {
                at += 13;
            } else {
                at += len;
            }
        }

        return null;
    }

    // The samples of a stbl in decode order; shift (media units) is taken
    // from each composition time, delay (microseconds) added.
    function mp4Samples(b, stbl, scale, shift, delay) {
        var stts = mp4Table(b, mp4Find(b, stbl, ['stts']), 8, function (i) { return [vU32(b, i), vU32(b, i + 4)]; });
        var cttsBox = mp4Find(b, stbl, ['ctts']), signed = cttsBox && b[cttsBox.at];
        var ctts = mp4Table(b, cttsBox, 8, function (i) { var v = vU32(b, i + 4); return [vU32(b, i), (signed && (v > 2147483647)) ? v - 4294967296 : v]; });
        var stssBox = mp4Find(b, stbl, ['stss']), keys = {};
        var stsc = mp4Table(b, mp4Find(b, stbl, ['stsc']), 12, function (i) { return [vU32(b, i), vU32(b, i + 4)]; });
        var co64 = mp4Find(b, stbl, ['co64']);
        var chunks = co64 ? mp4Table(b, co64, 8, function (i) { return vU64(b, i); }) : mp4Table(b, mp4Find(b, stbl, ['stco']), 4, function (i) { return vU32(b, i); });
        var stsz = mp4Find(b, stbl, ['stsz']), sizes = [], i, j, c;

        if (!stsz) {
            throw videoFail('video-broken');
        }

        var fixed = vU32(b, stsz.at + 4), count = vU32(b, stsz.at + 8);

        for (i = 0; i < count; i++) {
            sizes.push(fixed || vU32(b, stsz.at + 12 + 4 * i));
        }

        mp4Table(b, stssBox, 4, function (i) { keys[vU32(b, i) - 1] = true; });

        var out = [], dts = 0, n = 0, ci = 0, cLeft = ctts.length ? ctts[0][0] : 0;

        stts.forEach(function (run) {
            for (j = 0; (j < run[0]) && (n < count); j++, n++) {
                var off = 0;

                if (ctts.length) {
                    while ((cLeft === 0) && (ci + 1 < ctts.length)) {
                        cLeft = ctts[++ci][0];
                    }
                    off = ctts[ci][1];
                    cLeft--;
                }

                out.push({ at: 0, size: sizes[n], ts: Math.round((dts + off - shift) * 1e6 / scale + delay), dur: Math.round(run[1] * 1e6 / scale), key: !stssBox || !!keys[n] });
                dts += run[1];
            }
        });

        // Offsets: chunk by chunk, samples per chunk from stsc.
        for (n = 0, c = 0; (c < chunks.length) && (n < out.length); c++) {
            var per = 0;

            stsc.forEach(function (r) {
                if (r[0] <= c + 1) {
                    per = r[1];
                }
            });

            for (j = 0, i = chunks[c]; (j < per) && (n < out.length); j++, n++) {
                out[n].at = i;
                i += out[n].size;
            }
        }

        return out;
    }

    function mp4Demux(b) {
        var top = mp4Boxes(b, 0, b.length), moov = null, frag = false;

        top.forEach(function (x) {
            moov = moov || ((x.type === 'moov') ? x : null);
            frag = frag || (x.type === 'moof');
        });

        if (!moov) {
            throw videoFail('video-broken');
        }

        var mvhd = mp4Find(b, moov, ['mvhd']), v1 = b[mvhd.at] === 1;
        var movieScale = vU32(b, mvhd.at + (v1 ? 20 : 12)), length = v1 ? vU64(b, mvhd.at + 24) : vU32(b, mvhd.at + 16);
        var out = { kind: 'mp4', duration: Math.round(length * 1000 / movieScale), tracks: [] };

        if (frag && mp4Find(b, moov, ['mvex'])) {
            throw videoFail('video-fragmented');
        }

        mp4Boxes(b, moov.at, moov.end).forEach(function (trak) {
            if (trak.type !== 'trak') {
                return;
            }

            var hdlr = mp4Find(b, trak, ['mdia', 'hdlr']), handler = hdlr ? vText(b, hdlr.at + 8, 4) : '';
            var kind = { vide: 'video', soun: 'audio' }[handler];
            var mdhd = mp4Find(b, trak, ['mdia', 'mdhd']), stbl = mp4Find(b, trak, ['mdia', 'minf', 'stbl']);
            var tkhd = mp4Find(b, trak, ['tkhd']);

            if (!kind || !mdhd || !stbl || !mp4Find(b, stbl, ['stsd'])) {
                return;
            }

            var m1 = b[mdhd.at] === 1, scale = vU32(b, mdhd.at + (m1 ? 20 : 12));
            var tr = { id: tkhd ? vU32(b, tkhd.at + ((b[tkhd.at] === 1) ? 20 : 12)) : out.tracks.length + 1, kind: kind, codec: '', description: null, timescale: scale };
            var edit = mp4Edit(b, mp4Find(b, trak, ['edts', 'elst']), movieScale);

            mp4Entry(b, mp4Find(b, stbl, ['stsd']), tr);
            tr.samples = mp4Samples(b, stbl, scale, edit.shift, edit.delay);
            out.tracks.push(tr);
        });

        return out;
    }

    // The edit list's start: empty edits first delay the track, the first
    // real edit's media time is where it starts (both 0 without one).
    function mp4Edit(b, elst, movieScale) {
        var r = { shift: 0, delay: 0 };

        if (!elst) {
            return r;
        }

        var v1 = b[elst.at] === 1, w = v1 ? 20 : 12;

        mp4Table(b, elst, w, function (i) {
            var dur = v1 ? vU64(b, i) : vU32(b, i), mt = v1 ? vU64(b, i + 8) : vU32(b, i + 4);
            var empty = v1 ? (vU32(b, i + 8) === 0xFFFFFFFF) : (mt === 0xFFFFFFFF);

            if (r.done) {
                return;
            }

            if (empty) {
                r.delay += dur * 1e6 / movieScale;
            } else {
                r.shift = mt;
                r.done = true;
            }
        });

        return { shift: r.shift, delay: r.delay };
    }

    // ---- WebM ----

    var EBML_UNKNOWN = -1;
    // The ids a Cluster holds; another id ends a Cluster of unknown size.
    var WEBM_IN_CLUSTER = [0xE7, 0xA3, 0xA0, 0xAB, 0xA7, 0x5854, 0xEC, 0xBF];

    // An element head at i: { id, size (EBML_UNKNOWN for all ones), at }.
    function ebmlHead(b, i) {
        var first = b[i], len = 1, id, size, k, ones;

        if (first === undefined) {
            throw videoFail('video-broken');
        }

        while ((len <= 4) && !(first & (0x80 >> (len - 1)))) {
            len++;
        }

        if (len > 4) {
            throw videoFail('video-broken');
        }

        for (id = 0, k = 0; k < len; k++) {
            id = id * 256 + b[i + k];
        }

        i += len;
        first = b[i];
        len = 1;

        while ((len <= 8) && !(first & (0x80 >> (len - 1)))) {
            len++;
        }

        if ((len > 8) || (i + len > b.length)) {
            throw videoFail('video-broken');
        }

        size = first & (0xFF >> len);
        ones = size === (0xFF >> len);

        for (k = 1; k < len; k++) {
            size = size * 256 + b[i + k];
            ones = ones && (b[i + k] === 0xFF);
        }

        return { id: id, size: ones ? EBML_UNKNOWN : size, at: i + len };
    }

    function ebmlUint(b, at, n) {
        for (var v = 0, k = 0; k < n; k++) {
            v = v * 256 + b[at + k];
        }

        return v;
    }

    function ebmlFloat(b, at, n) {
        var view = new DataView(b.buffer, b.byteOffset + at, n);

        return (n === 4) ? view.getFloat32(0) : view.getFloat64(0);
    }

    // The children of a master element from at to end as heads with end;
    // an unknown size runs to `end` (Segment) or to the next id not in
    // `inside` (Cluster).
    function ebmlChildren(b, at, end, each, inside) {
        while (at < end) {
            var h = ebmlHead(b, at);

            if (inside && (inside.indexOf(h.id) < 0)) {
                return at;
            }

            h.end = (h.size === EBML_UNKNOWN) ? end : Math.min(end, h.at + h.size);

            var next = each(h);

            at = (typeof next === 'number') ? next : h.end;
        }

        return at;
    }

    var WEBM_CODECS = { V_VP8: 'vp8', V_VP9: 'vp09.00.10.08', A_OPUS: 'opus', A_VORBIS: 'vorbis' };

    function webmTrack(b, h) {
        var tr = { id: 0, kind: '', codec: '', description: null, timescale: 1e6, defaultDur: 0, samples: [] }, id = '', priv = null;

        ebmlChildren(b, h.at, h.end, function (c) {
            if (c.id === 0xD7) {
                tr.id = ebmlUint(b, c.at, c.size);
            } else if (c.id === 0x83) {
                tr.kind = { 1: 'video', 2: 'audio' }[ebmlUint(b, c.at, c.size)] || '';
            } else if (c.id === 0x86) {
                id = vText(b, c.at, c.size).replace(/\0+$/, '');
            } else if (c.id === 0x63A2) {
                priv = b.slice(c.at, c.end);
            } else if (c.id === 0x23E383) {
                tr.defaultDur = ebmlUint(b, c.at, c.size) / 1000;
            } else if ((c.id === 0xE0) || (c.id === 0xE1)) {
                ebmlChildren(b, c.at, c.end, function (d) {
                    if (d.id === 0xB0) {
                        tr.width = ebmlUint(b, d.at, d.size);
                    } else if (d.id === 0xBA) {
                        tr.height = ebmlUint(b, d.at, d.size);
                    } else if (d.id === 0xB5) {
                        tr.rate = Math.round(ebmlFloat(b, d.at, d.size));
                    } else if (d.id === 0x9F) {
                        tr.channels = ebmlUint(b, d.at, d.size);
                    }
                });
            }
        });

        tr.fourcc = id;
        tr.codec = WEBM_CODECS[id] || '';

        if ((id === 'V_VP9') && priv) {
            tr.codec = webmVp9(priv);
        } else if (priv && (id === 'V_AV1')) {
            tr.codec = av1Codec(priv);
            tr.description = priv;
        } else if (priv && (id === 'V_MPEG4/ISO/AVC')) {
            tr.codec = avcCodec(priv);
            tr.description = priv;
        } else if (priv && (id === 'V_MPEGH/ISO/HEVC')) {
            tr.codec = hevcCodec('hvc1', priv);
            tr.description = priv;
        } else if (id === 'A_AAC') {
            tr.codec = aacCodec(priv || new Uint8Array(0));
            tr.description = priv;
        } else if (/^A_/.test(id)) {
            tr.description = priv;
        }

        tr.codec = tr.codec || id;

        return tr;
    }

    // VP9's CodecPrivate features: 1 profile, 2 level, 3 bit depth.
    function webmVp9(p) {
        var f = { 1: 0, 2: 10, 3: 8 }, i = 0;

        while (i + 2 <= p.length) {
            if (p[i + 1] === 1) {
                f[p[i]] = p[i + 2];
            }
            i += 2 + p[i + 1];
        }

        return 'vp09.' + vPad(f[1]) + '.' + vPad(f[2]) + '.' + vPad(f[3]);
    }

    // A Block or SimpleBlock body: its frames, laced or not.
    function webmBlock(b, h, cluster, scale, tracks, simple, keyGiven) {
        var num = ebmlNumber(b, h.at), at = num.at, tr = tracks[num.value];

        if (!tr || (at + 3 > h.end)) {
            return;
        }

        var rel = (b[at] << 8) | b[at + 1], flags = b[at + 2], ts = (cluster + ((rel > 32767) ? rel - 65536 : rel)) * scale / 1000;
        var key = simple ? !!(flags & 0x80) : keyGiven, sizes = [], lacing = (flags >> 1) & 3, k;

        at += 3;

        if (!lacing) {
            sizes.push(h.end - at);
        } else {
            var frames = b[at++] + 1, total = 0;

            if (lacing === 2) {
                for (k = 0; k < frames - 1; k++) {
                    sizes.push(Math.floor((h.end - at) / frames));
                }
            } else if (lacing === 1) {
                for (k = 0; k < frames - 1; k++) {
                    var s = 0;

                    do {
                        s += b[at];
                    } while (b[at++] === 255);
                    sizes.push(s);
                }
            } else {
                var v = ebmlNumber(b, at);

                sizes.push(v.value);
                at = v.at;

                for (k = 1; k < frames - 1; k++) {
                    v = ebmlNumber(b, at);
                    sizes.push(sizes[k - 1] + v.value - (Math.pow(2, 7 * v.len - 1) - 1));
                    at = v.at;
                }
            }

            sizes.forEach(function (n) { total += n; });
            sizes.push(h.end - at - total);
        }

        sizes.forEach(function (n, i) {
            if ((n < 0) || (at + n > h.end)) {
                throw videoFail('video-broken');
            }

            tr.samples.push({ at: at, size: n, ts: Math.round(ts + i * (tr.defaultDur || 0)), dur: 0, key: key && !i });
            at += n;
        });
    }

    // An unsigned EBML number (its length marker removed) at i.
    function ebmlNumber(b, i) {
        var first = b[i], len = 1;

        while ((len <= 8) && !(first & (0x80 >> (len - 1)))) {
            len++;
        }

        return { value: ebmlUint(b, i, len) - (0x80 >> (len - 1)) * Math.pow(256, len - 1), len: len, at: i + len };
    }

    function webmDemux(b) {
        var out = { kind: 'webm', duration: 0, tracks: [] }, byNum = {}, scale = 1e6, length = 0, segment = null;

        ebmlChildren(b, 0, b.length, function (h) {
            if (h.id === 0x18538067) {
                segment = h;
            }
        });

        if (!segment) {
            throw videoFail('video-broken');
        }

        ebmlChildren(b, segment.at, segment.end, function (h) {
            if (h.id === 0x1549A966) {
                ebmlChildren(b, h.at, h.end, function (c) {
                    if (c.id === 0x2AD7B1) {
                        scale = ebmlUint(b, c.at, c.size);
                    } else if (c.id === 0x4489) {
                        length = ebmlFloat(b, c.at, c.size);
                    }
                });
            } else if (h.id === 0x1654AE6B) {
                ebmlChildren(b, h.at, h.end, function (c) {
                    if (c.id === 0xAE) {
                        var tr = webmTrack(b, c);

                        if (tr.kind) {
                            byNum[tr.id] = tr;
                            out.tracks.push(tr);
                        }
                    }
                });
            } else if (h.id === 0x1F43B675) {
                var tc = 0;

                return ebmlChildren(b, h.at, h.end, function (c) {
                    if (c.id === 0xE7) {
                        tc = ebmlUint(b, c.at, c.size);
                    } else if (c.id === 0xA3) {
                        webmBlock(b, c, tc, scale, byNum, true);
                    } else if (c.id === 0xA0) {
                        var block = null, ref = false;

                        ebmlChildren(b, c.at, c.end, function (d) {
                            block = (d.id === 0xA1) ? d : block;
                            ref = ref || (d.id === 0xFB);
                        });

                        if (block) {
                            webmBlock(b, block, tc, scale, byNum, false, !ref);
                        }
                    }
                }, (h.size === EBML_UNKNOWN) ? WEBM_IN_CLUSTER : null);
            }
        });

        out.duration = Math.round(length * scale / 1e6);

        out.tracks.forEach(function (tr) {
            var s = tr.samples, i, end = out.duration * 1000;

            for (i = 0; i < s.length; i++) {
                s[i].dur = (i + 1 < s.length) ? Math.max(0, s[i + 1].ts - s[i].ts) : (tr.defaultDur ? Math.round(tr.defaultDur) : ((end > s[i].ts) ? end - s[i].ts : (i ? s[i - 1].dur : 0)));
            }

            if (s.length && !length) {
                out.duration = Math.max(out.duration, Math.round((s[s.length - 1].ts + s[s.length - 1].dur) / 1000));
            }

            delete tr.defaultDur;
        });

        return out;
    }

    // ---- reading and seeking ----

    // The file's tracks: { kind, duration (ms), tracks }.
    function videoDemux(bytes) {
        var b = (bytes instanceof Uint8Array) ? bytes : new Uint8Array(bytes), kind = videoKind(b);

        if (!kind) {
            throw videoFail('video-format');
        }

        try {
            var d = (kind === 'mp4') ? mp4Demux(b) : webmDemux(b);

            // A file cut off after its index: samples past its end.
            d.tracks.forEach(function (tr) {
                tr.samples.forEach(function (s) {
                    if (s.at + s.size > b.length) {
                        throw videoFail('video-broken');
                    }
                });
            });

            return d;
        } catch (e) {
            throw /^video-/.test(e && e.message) ? e : videoFail('video-broken');
        }
    }

    // The first track of a kind ('video', 'audio') with samples, or null.
    function videoTrack(d, kind) {
        return (d && d.tracks || []).filter(function (tr) { return (tr.kind === kind) && tr.samples.length; })[0] || null;
    }

    // VideoDecoder.configure()'s argument for a track.
    function videoConfig(tr) {
        var c = { codec: tr.codec, codedWidth: tr.width, codedHeight: tr.height };

        if (tr.description) {
            c.description = tr.description;
        }

        return c;
    }

    // The codec's name for a message: H.264, H.265 (HEVC), VP8, VP9, AV1,
    // else the codec string.
    function videoCodecName(codec) {
        var names = [[/^avc[13]\./, 'H.264'], [/^(hvc1|hev1)/, 'H.265 (HEVC)'], [/^vp8$/, 'VP8'], [/^vp09\./, 'VP9'], [/^av01\./, 'AV1']];

        for (var i = 0; i < names.length; i++) {
            if (names[i][0].test(codec || '')) {
                return names[i][1];
            }
        }

        return String(codec || '');
    }

    // The sample shown at us (microseconds): the one with the latest
    // presentation time not after it (the first before the start), the key
    // frame decoding starts from (the last one at or before it in decode
    // order), as { frame, from } sample indexes; null for no samples.
    function videoSeek(tr, us) {
        var s = tr && tr.samples, frame = -1, first = -1, i;

        if (!s || !s.length) {
            return null;
        }

        for (i = 0; i < s.length; i++) {
            if ((s[i].ts <= us) && ((frame < 0) || (s[i].ts > s[frame].ts))) {
                frame = i;
            }

            if ((first < 0) || (s[i].ts < s[first].ts)) {
                first = i;
            }
        }

        frame = (frame < 0) ? first : frame;

        for (i = frame; (i > 0) && !s[i].key; i--) {
            // back to the key frame
        }

        return { frame: frame, from: i };
    }

    // How many decoded frames of w x h the cache keeps.
    function videoCacheSize(w, h) {
        return Math.max(VIDEO_CACHE_MIN, Math.min(VIDEO_CACHE_MAX, Math.floor(VIDEO_CACHE_BYTES / Math.max(1, w * h * 4))));
    }

    // Decoded frames by sample index, the least recently used closed past
    // max: get(i), put(i, frame), has(i), clear().
    function videoCache(max) {
        var map = new Map();

        function drop(i) {
            var f = map.get(i);

            map.delete(i);

            if (f && f.close) {
                f.close();
            }
        }

        return {
            has: function (i) { return map.has(i); },
            get: function (i) {
                var f = map.get(i);

                if (f) {
                    map.delete(i);
                    map.set(i, f);
                }

                return f || null;
            },
            put: function (i, f) {
                if (map.has(i)) {
                    drop(i);
                }

                map.set(i, f);

                while (map.size > max) {
                    drop(map.keys().next().value);
                }
            },
            size: function () { return map.size; },
            clear: function () { Array.from(map.keys()).forEach(drop); }
        };
    }

    // How many samples a source keeps fed past the asked one with a cache
    // of max frames: the frames decoded ahead stay cached until shown.
    function videoFeedAhead(max) {
        return Math.max(2, Math.min(VIDEO_AHEAD, max - 2));
    }

    // What a source does for seek point p (videoSeek()) over n samples. st
    // is the decoder's place: next (the sample fed next, -1 when it needs
    // a key frame), pending (sample index -> true: fed, not out yet),
    // ahead (videoFeedAhead()); cached tells whether p.frame is in the
    // cache. -> { reset, from, to, wait, flush }: reset the decoder first,
    // feed samples from..to (none when from > to), wait for p.frame, and
    // flush at once because nothing more can be fed. The decoder is kept
    // fed st.ahead samples past the asked one on every request, a cached one
    // too while the decoder stands past it; a frame fed and not out is
    // waited for, never reset.
    function videoFeedPlan(st, p, n, cached) {
        var end = Math.min(n - 1, p.frame + st.ahead), r = { reset: false, from: 0, to: -1, wait: !cached, flush: false };

        if (cached) {
            if ((st.next >= 0) && (st.next > p.frame)) {
                r.from = st.next;
                r.to = end;
            }

            return r;
        }

        if ((st.next >= 0) && (st.pending[p.frame] || ((st.next <= p.frame) && (st.next >= p.from - VIDEO_NEAR)))) {
            r.from = st.next;
        } else {
            r.reset = true;
            r.from = p.from;
        }

        r.to = end;
        r.flush = ((r.from <= r.to) ? r.to + 1 : st.next) > n - 1;

        return r;
    }

    // What a source does when its wait for a frame ran out: 'wait' again
    // while the decoder has samples queued, 'feed' st.ahead more samples
    // while there are more, else 'flush'; 'flush' too once nothing came out
    // for VIDEO_STALL_MS (idle, ms).
    function videoOnWait(st, n, queue, idle) {
        if (idle >= VIDEO_STALL_MS) {
            return 'flush';
        }

        if (queue > 0) {
            return 'wait';
        }

        return ((st.next >= 0) && (st.next < n)) ? 'feed' : 'flush';
    }

    // An animated picture's own reader: a GIF, an APNG (acTL before its
    // first IDAT) or a WebP with the animation flag as { kind, type, width,
    // height, duration (ms), frames, samples: [{ ts, dur, key, frame }] },
    // the samples as a video track's (microseconds, videoSeek()); null for
    // any other file and for one with a single picture. A file cut short
    // gives the pictures it holds whole. A picture of 10 ms or less lasts
    // 100, as browsers show it. The shortest timeline is MOTION_MIN: a file
    // that plays faster runs again, whole, until it fills it.
    function picAnim(b) {
        var r = null, ms = 0, rounds, samples = [], ts = 0, n, i;

        try {
            r = picGif(b) || picPng(b) || picWebp(b);
        } catch (e) {
            r = null;
        }

        if (!r || (r.times.length < 2) || !r.width || !r.height) {
            return null;
        }

        r.times = r.times.map(function (d) { return (d > 10) ? d : 100; });
        ms = r.times.reduce(function (sum, d) { return sum + d; }, 0);
        rounds = Math.max(1, Math.ceil(MOTION_MIN / ms));

        for (n = 0; n < rounds; n++) {
            for (i = 0; i < r.times.length; i++) {
                samples.push({ ts: Math.round(ts * 1000), dur: Math.round(r.times[i] * 1000), key: true, frame: i });
                ts += r.times[i];
            }
        }

        return { kind: r.kind, type: 'image/' + r.kind, width: r.width, height: r.height, duration: Math.round(ts), frames: r.times.length, samples: samples };
    }

    // A GIF's pictures: each image descriptor with the delay (1/100 s) of
    // the graphic control extension before it.
    function picGif(b) {
        var at, delay = 0, times = [], flags;

        if ((b.length < 13) || !/^GIF8[79]a$/.test(vText(b, 0, 6))) {
            return null;
        }

        // Past the blocks that follow: a length byte each, 0 at the end; -1
        // when the file ends before.
        function skip(i) {
            while ((i < b.length) && b[i]) {
                i += b[i] + 1;
            }

            return (i < b.length) ? i + 1 : -1;
        }

        at = 13 + ((b[10] & 0x80) ? 3 * (2 << (b[10] & 7)) : 0);

        while ((at > 0) && (at + 1 < b.length) && (b[at] !== 0x3B)) {
            if (b[at] === 0x21) {
                if (b[at + 1] === 0xF9) {
                    delay = (b[at + 4] | (b[at + 5] << 8)) * 10;
                }

                at = skip(at + 2);
            } else if (b[at] === 0x2C) {
                flags = b[at + 9];
                at = skip(at + 11 + ((flags & 0x80) ? 3 * (2 << (flags & 7)) : 0));

                if (at > 0) {
                    times.push(delay);
                }

                delay = 0;
            } else {
                break;
            }
        }

        return { kind: 'gif', width: b[6] | (b[7] << 8), height: b[8] | (b[9] << 8), times: times };
    }

    // An APNG's pictures: a delay in each fcTL, a fraction of a second (a
    // denominator of 0 is 100).
    function picPng(b) {
        var at = 8, size, type, moves = false, times = [];

        if ((b.length < 33) || (vU32(b, 0) !== 0x89504E47) || (vU32(b, 4) !== 0x0D0A1A0A)) {
            return null;
        }

        while (at + 12 <= b.length) {
            size = vU32(b, at);
            type = vText(b, at + 4, 4);

            if ((type === 'IEND') || (at + 12 + size > b.length) || ((type === 'IDAT') && !moves)) {
                break;
            }

            if (type === 'acTL') {
                moves = true;
            } else if ((type === 'fcTL') && moves) {
                times.push(1000 * vU16(b, at + 28) / (vU16(b, at + 30) || 100));
            }

            at += 12 + size;
        }

        return { kind: 'png', width: vU32(b, 16), height: vU32(b, 20), times: times };
    }

    // An animated WebP's pictures: a delay in each ANMF, the canvas's size
    // in VP8X.
    function picWebp(b) {
        var at = 12, size, times = [];
        var u24 = function (i) { return b[i] | (b[i + 1] << 8) | (b[i + 2] << 16); };

        if ((b.length < 30) || (vText(b, 0, 4) !== 'RIFF') || (vText(b, 8, 8) !== 'WEBPVP8X') || !(b[20] & 2)) {
            return null;
        }

        while (at + 8 <= b.length) {
            size = u24(at + 4) + b[at + 7] * 16777216;

            if (at + 8 + size > b.length) {
                break;
            }

            if ((vText(b, at, 4) === 'ANMF') && (size >= 16)) {
                times.push(u24(at + 20));
            }

            at += 8 + size + (size & 1);
        }

        return { kind: 'webp', width: u24(24) + 1, height: u24(27) + 1, times: times };
    }

    var VIDEO = {
        picAnim: picAnim,
        videoKind: videoKind, videoDemux: videoDemux, videoTrack: videoTrack, videoConfig: videoConfig, videoCodecName: videoCodecName,
        videoSeek: videoSeek, videoCacheSize: videoCacheSize, videoCache: videoCache,
        videoFeedAhead: videoFeedAhead, videoFeedPlan: videoFeedPlan, videoOnWait: videoOnWait
    };

    // -- Google Fonts choice of the Text tool (pg_image_editor_fonts.js) --

    // The catalogue's families (window.PgGoogleFonts) whose name holds the
    // query, any letter case, in one category or all, in catalogue order:
    // [{ family, category }]. The capital İ and the dotless ı read as i
    // (JavaScript lowers İ to i and a combining dot), white space as one
    // space, as the designer's font browser reads them.
    function fontFold(s) {
        return String(s == null ? '' : s).replace(/[\u0130I\u0131]/g, 'i').toLowerCase().replace(/\s+/g, ' ').trim();
    }

    function fontSearch(catalogue, query, category) {
        var q = fontFold(query), out = [];

        ((catalogue && catalogue.order) || []).forEach(function (key) {
            if (category && (key !== category)) {
                return;
            }

            (catalogue.categories[key] || []).forEach(function (family) {
                if (!q || (fontFold(family).indexOf(q) >= 0)) {
                    out.push({ family: family, category: key });
                }
            });
        });

        return out;
    }

    // The last five families used, newest first, each once; a name that is
    // not a plain family leaves the list as it was.
    function fontRecent(list, family) {
        var name = textFamilyName(family), keep = Array.isArray(list) ? list.filter(function (f) {
            return (typeof f === 'string') && (textFamilyName(f) === f) && (f !== '');
        }) : [];

        if (!name || (name !== family)) {
            return keep.slice(0, 5);
        }

        return [name].concat(keep.filter(function (f) { return f !== name; })).slice(0, 5);
    }

    var GFONTS = { fontSearch: fontSearch, fontRecent: fontRecent };

    // -- Icons and emoji of the Sticker tool (pg_image_editor_glyph.js) --

    // A glyph layer: { type: 'glyph', set: 'bi'|'emoji', code, color, x, y,
    // w, h, rot, opacity }. An icon's code is its Bootstrap Icons code point,
    // an emoji's code the emoji itself.
    var EMOJI = {
        order: ['smileys', 'people', 'nature', 'food', 'travel', 'activities', 'objects', 'symbols'],
        categories: {
            smileys: ['😀', '😃', '😄', '😁', '😆', '😅', '😂', '🤣', '😊', '😇', '🙂', '😉', '😍', '🥰', '😘', '😋', '😜', '🤪', '😎', '🤩', '🥳', '😏', '😢', '😭', '😡', '😱', '🤔', '🤗', '😴', '🙄', '😬', '🤯'],
            people: ['👋', '👍', '👎', '👏', '🙌', '🙏', '🤝', '💪', '✌️', '🤞', '👌', '🤙', '👉', '👈', '👆', '👇', '✋', '👀', '👶', '🧒', '👩', '👨', '🧓', '👵', '👴', '👮', '👷', '🧑‍🍳', '🧑‍🎓', '🧑‍💻', '🧑‍🎨', '🏃'],
            nature: ['🐶', '🐱', '🐭', '🐰', '🦊', '🐻', '🐼', '🐨', '🐯', '🦁', '🐮', '🐷', '🐸', '🐵', '🐔', '🐧', '🐦', '🦋', '🐝', '🐞', '🐢', '🐟', '🐬', '🐳', '🌵', '🌲', '🌳', '🌴', '🌱', '🍀', '🌸', '🌻', '🌹', '🌷', '🍁', '🌈', '☀️', '🌙', '⭐', '❄️'],
            food: ['🍎', '🍐', '🍊', '🍋', '🍌', '🍉', '🍇', '🍓', '🍒', '🍑', '🥝', '🥑', '🍅', '🥕', '🌽', '🥐', '🍞', '🧀', '🥚', '🍳', '🍔', '🍟', '🍕', '🌭', '🥙', '🌮', '🍝', '🍣', '🍰', '🎂', '🍩', '🍪', '🍫', '🍦', '☕', '🍵', '🥤', '🍷', '🍺', '🥂'],
            travel: ['🚗', '🚕', '🚌', '🚑', '🚒', '🚓', '🚚', '🚲', '🛵', '🏍️', '🚆', '✈️', '🚀', '🚢', '⛵', '🚦', '🗺️', '🧭', '🏔️', '🏕️', '🏖️', '🏝️', '🏠', '🏡', '🏢', '🏥', '🏫', '🏛️', '🕌', '⛪', '🗼', '🌉'],
            activities: ['⚽', '🏀', '🏈', '⚾', '🎾', '🏐', '🏓', '🏸', '🥊', '🎯', '⛳', '🎳', '🚴', '🏊', '🧘', '🏆', '🥇', '🥈', '🥉', '🏅', '🎉', '🎊', '🎈', '🎁', '🎄', '🎃', '🎨', '🎬', '🎤', '🎧', '🎸', '🎮'],
            objects: ['📱', '💻', '⌨️', '🖨️', '📷', '🎥', '📺', '📻', '⏰', '⌛', '💡', '🔦', '🔋', '🔌', '💰', '💳', '💎', '🔧', '🔨', '⚙️', '🔑', '🔒', '📦', '✉️', '📅', '📌', '📎', '✏️', '📝', '📚', '🛒', '🎀'],
            symbols: ['❤️', '🧡', '💛', '💚', '💙', '💜', '🖤', '🤍', '💔', '💯', '✅', '☑️', '✔️', '❌', '❗', '❓', '⚠️', '🚫', '⛔', '♻️', '🔥', '✨', '⚡', '💥', '💫', '🆕', '🆓', '🆗', '🔝', '🔴', '🟢', '🔵']
        }
    };

    // The icons (a Bootstrap Icons name => code point map) whose name holds
    // the query, any case, spaces read as dashes; names starting with it
    // first, then the rest, each group by name: [{ name, code }], at most
    // limit of them and the total in found.
    function iconSearch(map, query, limit) {
        var q = String(query || '').trim().toLowerCase().replace(/\s+/g, '-'), first = [], rest = [];

        Object.keys(map || {}).sort().forEach(function (name) {
            var at = q ? name.indexOf(q) : 0, code = Number(map[name]);

            if ((at < 0) || !(code > 0)) {
                return;
            }

            (at === 0 ? first : rest).push({ name: name, code: code });
        });

        var all = first.concat(rest);

        return { icons: all.slice(0, (limit > 0) ? limit : all.length), found: all.length };
    }

    // The last eight emoji used, newest first, each once; only short
    // strings count.
    function emojiRecent(list, emoji) {
        var ok = function (e) { return (typeof e === 'string') && (e !== '') && (e.length <= 16); };
        var keep = Array.isArray(list) ? list.filter(ok) : [];

        if (!ok(emoji)) {
            return keep.slice(0, 8);
        }

        return [emoji].concat(keep.filter(function (e) { return e !== emoji; })).slice(0, 8);
    }

    // The characters a glyph layer draws: an icon's code point or the emoji;
    // '' for anything else.
    function glyphText(l) {
        if (!l) {
            return '';
        }

        if (l.set === 'bi') {
            var code = Number(l.code);

            return ((code > 0) && (code <= 0x10ffff)) ? String.fromCodePoint(code) : '';
        }

        return ((l.set === 'emoji') && (typeof l.code === 'string')) ? l.code.slice(0, 16) : '';
    }

    // A glyph's font size in its box: the box's shorter side, so a stretched
    // box keeps the glyph's own shape.
    function glyphSize(l) {
        return Math.max(1, Math.min(Number(l.w) || 0, Number(l.h) || 0));
    }

    // A placed sticker or glyph with another one in its place: pick is a
    // built-in sticker { type: 'sticker', kind, label, fill, ink, w, h } (its
    // label already translated) or a glyph { type: 'glyph', set: 'bi'|'emoji',
    // code }; oldText is the old sticker kind's own label text (translated).
    // Turn, opacity, motion and every other field stay. What the person
    // changed on the old one stays too: a label other than its kind's text, a
    // colour or ink other than its kind's (an icon's other than #212529);
    // else the pick brings its own. The pick keeps its own proportions,
    // fitted inside the old box about its centre; a swap between the same
    // proportions keeps the box. The old type's own fields go (a sticker's
    // kind, label and ink, a glyph's set and code); the colour stays on an
    // emoji, so an emoji turned back into an icon gets it again. null when
    // the layer or the pick is not one of these.
    function swapGlyph(l, pick, oldText) {
        if (!l || ((l.type !== 'sticker') && (l.type !== 'glyph')) || !pick) {
            return null;
        }

        var toSticker = (pick.type === 'sticker');

        if (toSticker ? !pick.kind : ((pick.type !== 'glyph') || !glyphText({ set: pick.set, code: pick.code }))) {
            return null;
        }

        var next = clone(l), was = l.type, def = null, i;

        for (i = 0; (was === 'sticker') && (i < STICKER.STICKERS.length); i++) {
            if (STICKER.STICKERS[i].kind === l.kind) {
                def = STICKER.STICKERS[i];
            }
        }

        // The old colour when the person chose it, else null.
        var own = function (value, given) {
            return (value && (String(value).toLowerCase() !== String(given || '').toLowerCase())) ? value : null;
        };
        var color = (was === 'sticker') ? own(l.color, def && def.fill) : ((l.set === 'bi') ? own(l.color, '#212529') : null);

        ['kind', 'label', 'ink', 'set', 'code'].forEach(function (k) { delete next[k]; });

        if (toSticker) {
            next.type = 'sticker';
            next.kind = pick.kind;
            next.label = ((was === 'sticker') && (String(l.label || '') !== String(oldText || ''))) ? String(l.label || '') : String(pick.label || '');
            next.color = color || pick.fill || '#000000';
            next.ink = ((was === 'sticker') && own(l.ink, def && def.ink)) || pick.ink || '#ffffff';
        } else {
            next.type = 'glyph';
            next.set = pick.set;
            next.code = pick.code;

            if (was === 'sticker') {
                next.color = color || '#212529';
            } else if ((pick.set === 'bi') && !next.color) {
                next.color = '#212529';
            }
        }

        // The pick's own proportions inside the old box, same centre.
        var ratio = (toSticker && (pick.w > 0) && (pick.h > 0)) ? pick.w / pick.h : 1;
        var w = Number(l.w) || 0, h = Number(l.h) || 0;

        if ((w > 0) && (h > 0) && (Math.abs(w / h - ratio) > 1e-6)) {
            var nw = (w / h > ratio) ? h * ratio : w, nh = nw / ratio;

            next.x = l.x + (w - nw) / 2;
            next.y = l.y + (h - nh) / 2;
            next.w = nw;
            next.h = nh;
        }

        return next;
    }

    var GLYPH = { EMOJI: EMOJI, iconSearch: iconSearch, emojiRecent: emojiRecent, glyphText: glyphText, glyphSize: glyphSize, swapGlyph: swapGlyph };

    // ---- warp ----

    // A path or a drawn shape bent as a whole, kept as l.warp and drawn by
    // mapping its flattened outline: a preset ({ style, bend, h, v }: bend,
    // horizontal and vertical distortion, each -1 to 1) or an envelope mesh
    // ({ style: 'mesh', cols, rows, pts }: cols x rows points, row by row,
    // as parts of the box; the curve runs through them). The mapping works in
    // the box's frame before the mirror, so turns and flips carry it.

    var WARP_STYLES = ['arc', 'arch', 'bulge', 'flag', 'wave', 'fish', 'rise', 'squeeze', 'twist'];
    var MESH_MIN = 3;
    var MESH_MAX = 6;

    // A curve's flattening step in pixels and the most points one segment gets.
    var WARP_STEP = 3;
    var WARP_MAX = 64;

    // Whether a layer can be warped: a path, or a drawn shape that is not a
    // line or an arrow (their heads do not bend).
    function warpable(l) {
        if (!l) {
            return false;
        }

        if (l.type === 'path') {
            return !!(l.knots && (l.knots.length > 1));
        }

        return (DRAW_KINDS.indexOf(l.type) >= 0) && (LINE_KINDS.indexOf(l.type) < 0);
    }

    function meshValid(wp) {
        var c = Number(wp.cols), r = Number(wp.rows);

        return (c >= MESH_MIN) && (c <= MESH_MAX) && (r >= MESH_MIN) && (r <= MESH_MAX)
            && Array.isArray(wp.pts) && (wp.pts.length === c * r);
    }

    // Whether the layer's drawing goes through its warp.
    function warpOn(l) {
        var wp = l && l.warp;

        if (!wp || !warpable(l)) {
            return false;
        }

        return (wp.style === 'mesh') ? meshValid(wp) : (WARP_STYLES.indexOf(wp.style) >= 0);
    }

    // The even mesh that changes nothing.
    function meshGrid(cols, rows) {
        var c = clamp(Math.round(cols) || MESH_MIN, MESH_MIN, MESH_MAX), r = clamp(Math.round(rows) || MESH_MIN, MESH_MIN, MESH_MAX), pts = [], i, j;

        for (j = 0; j < r; j++) {
            for (i = 0; i < c; i++) {
                pts.push([frac(i, c - 1), frac(j, r - 1)]);
            }
        }

        return { style: 'mesh', cols: c, rows: r, pts: pts };
    }

    // One Catmull-Rom step between p1 and p2: an even row stays straight.
    function catmull(p0, p1, p2, p3, t) {
        var t2 = t * t, t3 = t2 * t;

        return [0, 1].map(function (k) {
            return 0.5 * (2 * p1[k] + (p2[k] - p0[k]) * t + (2 * p0[k] - 5 * p1[k] + 4 * p2[k] - p3[k]) * t2 + (3 * p1[k] - p0[k] - 3 * p2[k] + p3[k]) * t3);
        });
    }

    // A mesh point; one past an edge is mirrored through the edge point.
    function meshPoint(wp, i, j) {
        var c = wp.cols, r = wp.rows;
        var ext = function (a, b) { return [2 * a[0] - b[0], 2 * a[1] - b[1]]; };

        if (i < 0) { return ext(meshPoint(wp, 0, j), meshPoint(wp, 1, j)); }
        if (i >= c) { return ext(meshPoint(wp, c - 1, j), meshPoint(wp, c - 2, j)); }
        if (j < 0) { return ext(meshPoint(wp, i, 0), meshPoint(wp, i, 1)); }
        if (j >= r) { return ext(meshPoint(wp, i, r - 1), meshPoint(wp, i, r - 2)); }

        return wp.pts[j * c + i];
    }

    // Where the mesh takes the box's point u, v (parts of the box).
    function meshAt(wp, u, v) {
        var s = clamp(u, 0, 1) * (wp.cols - 1), q = clamp(v, 0, 1) * (wp.rows - 1);
        var i = Math.min(Math.floor(s), wp.cols - 2), j = Math.min(Math.floor(q), wp.rows - 2), rows = [], n;

        for (n = j - 1; n <= j + 2; n++) {
            rows.push(catmull(meshPoint(wp, i - 1, n), meshPoint(wp, i, n), meshPoint(wp, i + 1, n), meshPoint(wp, i + 2, n), s - i));
        }

        return catmull(rows[0], rows[1], rows[2], rows[3], q - j);
    }

    // The mesh with cols x rows points, each where the old mesh took it.
    function meshResize(wp, cols, rows) {
        var grid = meshGrid(cols, rows), old = (wp && (wp.style === 'mesh') && meshValid(wp)) ? wp : null;

        if (old) {
            grid.pts = grid.pts.map(function (p) {
                var q = meshAt(old, p[0], p[1]);

                return [frac(q[0], 1), frac(q[1], 1)];
            });
        }

        return grid;
    }

    // Where the warp takes the point u, v of a w x h box, in the box's
    // pixels. The presets bend around the box's middle.
    function warpPoint(wp, w, h, u, v) {
        if (wp.style === 'mesh') {
            var m = meshAt(wp, u, v);

            return [m[0] * w, m[1] * h];
        }

        var b = clamp(Number(wp.bend) || 0, -1, 1), X = u - 0.5, Y = v - 0.5;
        var x = X * w * (1 + clamp(Number(wp.v) || 0, -1, 1) * Y), y = Y * h * (1 + clamp(Number(wp.h) || 0, -1, 1) * X);
        var dome = 1 - 4 * X * X, a, r, phi, R;

        if (wp.style === 'arc') {
            a = b * Math.PI;

            if (Math.abs(a) > 1e-9) {
                // The middle line becomes an arc of angle a; the box's top
                // lies outside it, its bottom inside.
                R = w / a;
                phi = x / R;
                r = R - y;
                x = r * Math.sin(phi);
                y = R - r * Math.cos(phi);
            }
        } else if (wp.style === 'arch') {
            y -= b * h / 2 * dome;
        } else if (wp.style === 'bulge') {
            y *= 1 + b * dome;
        } else if (wp.style === 'flag') {
            y -= b * h / 4 * Math.sin(2 * Math.PI * X);
        } else if (wp.style === 'wave') {
            y -= b * h / 4 * Math.sin(2 * Math.PI * (X + Y));
        } else if (wp.style === 'fish') {
            y *= 1 - b / 2 * Math.sin(2 * Math.PI * X);
        } else if (wp.style === 'rise') {
            y -= b * h / 2 * Math.sin(Math.PI * X);
        } else if (wp.style === 'squeeze') {
            x *= 1 - b / 2 * (1 - 4 * Y * Y);
        } else if (wp.style === 'twist') {
            // Turns most in the middle, not at all at the corners.
            a = b * Math.PI * (1 - Math.min(1, Math.hypot(2 * X, 2 * Y) / Math.SQRT2));
            r = x;
            x = r * Math.cos(a) - y * Math.sin(a);
            y = r * Math.sin(a) + y * Math.cos(a);
        }

        return [x + w / 2, y + h / 2];
    }

    // Knots as a point list in short steps, straight segments included
    // (a warp bends them).
    function flattenKnots(knots, closed) {
        var pts = knots.length ? [[knots[0].x, knots[0].y]] : [];

        segments(knots, closed).forEach(function (s) {
            var a = s[0], b = s[1];
            var len = Math.hypot(a.ox - a.x, a.oy - a.y) + Math.hypot(b.ix - a.ox, b.iy - a.oy) + Math.hypot(b.x - b.ix, b.y - b.iy);
            var n = clamp(Math.ceil(len / WARP_STEP), 2, WARP_MAX), k;

            for (k = 1; k <= n; k++) {
                pts.push(cubicAt(a, b, k / n));
            }
        });

        return pts;
    }

    // The layer's contours before the warp, as knots in its box's frame: a
    // path's own (and the other contours of outlined letters), a shape's as
    // convert to path gives them.
    function warpSource(l) {
        var bare = Object.assign({}, l), out;

        delete bare.warp;
        delete bare.puppet;

        if (l.type !== 'path') {
            return [shapeKnots(bare)];
        }

        out = [{ knots: pathKnots(bare), closed: !!l.closed }];

        (Array.isArray(l.subs) ? l.subs : []).forEach(function (sub) {
            out.push({ knots: moveKnots(sub.knots || [], function (u, v) { return [u * l.w, v * l.h]; }), closed: !!sub.closed });
        });

        return out;
    }

    // The warped contours: [{ pts, closed }] in the box's frame; a closed
    // one does not repeat its first point. The free deformation's pins
    // (l.puppet) move the points after the warp.
    function warpContours(l) {
        var w = l.w, h = l.h, warped = warpOn(l), pins = puppetOn(l) ? puppetPins(l) : null;

        return warpSource(l).map(function (c) {
            var pts = flattenKnots(c.knots, c.closed && (c.knots.length > 2)), closed = c.closed && (c.knots.length > 2);

            if (closed && (pts.length > 1)) {
                pts.pop();
            }

            return {
                closed: closed,
                pts: pts.map(function (p) {
                    var q = warped ? warpPoint(l.warp, w, h, w ? p[0] / w : 0, h ? p[1] / h : 0) : [p[0], p[1]];

                    return pins ? mlsRigid(pins, q) : q;
                })
            };
        });
    }

    // The warped drawing as shapePath() answers it.
    function warpShape(l) {
        var cs = warpContours(l);

        return {
            d: cs.map(function (c) {
                return c.pts.map(function (p, i) { return (i ? 'L' : 'M') + rnd(p[0]) + ' ' + rnd(p[1]); }).join('') + (c.closed ? 'Z' : '');
            }).join(''),
            head: null,
            closed: cs.length ? cs[0].closed : false
        };
    }

    // The warped outline as outline() answers it: a closed list ends on its
    // first point.
    function warpOutline(l) {
        return warpContours(l).map(function (c) {
            return c.closed ? c.pts.concat([c.pts[0]]) : c.pts;
        });
    }

    // Expand: the drawn outline baked into a path of corner points, its box
    // fitted to it, angle and mirror kept. The fields to set; the caller
    // drops the warp and a shape's own fields.
    function warpExpand(l) {
        var cs = warpContours(l).filter(function (c) { return c.pts.length > 1; }), all = [];

        cs.forEach(function (c) { all = all.concat(c.pts); });

        if (!all.length) {
            return null;
        }

        var xs = all.map(function (p) { return p[0]; }), ys = all.map(function (p) { return p[1]; });
        var x0 = Math.min.apply(null, xs), y0 = Math.min.apply(null, ys), bw = Math.max.apply(null, xs) - x0, bh = Math.max.apply(null, ys) - y0;
        var w = Math.max(1, bw), h = Math.max(1, bh), left = x0 + bw / 2 - w / 2, top = y0 + bh / 2 - h / 2, c = drawnPoint(l, left + w / 2, top + h / 2);
        var part = function (pts) {
            return pts.map(function (p) { return knot(frac(p[0] - left, w), frac(p[1] - top, h)); });
        };
        var out = { type: 'path', x: c[0] - w / 2, y: c[1] - h / 2, w: w, h: h, knots: part(cs[0].pts), closed: cs[0].closed };

        if (cs.length > 1) {
            out.subs = cs.slice(1).map(function (o) { return { knots: part(o.pts), closed: o.closed }; });
        }

        if (eraseOn(l)) {
            out.erase = eraseShift(l, left, top, w, h);
        }

        return out;
    }

    var WARP = {
        WARP_STYLES: WARP_STYLES, MESH_MIN: MESH_MIN, MESH_MAX: MESH_MAX, warpable: warpable, warpOn: warpOn, meshGrid: meshGrid,
        meshAt: meshAt, meshResize: meshResize, warpPoint: warpPoint, flattenKnots: flattenKnots, warpContours: warpContours,
        warpShape: warpShape, warpOutline: warpOutline, warpExpand: warpExpand
    };

    // ---- free deformation ----

    // Pins on a path or a drawn shape, kept as l.puppet { pins: [{ rest,
    // at }] } (each [u, v] as parts of the box, before the mirror): a pin
    // dragged from rest to at bends the outline around the others by rigid
    // moving least squares (Schaefer, McPhail, Warren 2006). It is drawn on
    // the outline the warp gives, through warpContours().

    var PUPPET_MAX = 32;

    function pinValid(p) {
        var ok = function (a) { return Array.isArray(a) && (a.length === 2) && isFinite(a[0]) && isFinite(a[1]); };

        return !!p && ok(p.rest) && ok(p.at);
    }

    // Whether the layer's drawing goes through its pins.
    function puppetOn(l) {
        var pp = l && l.puppet;

        return !!pp && warpable(l) && Array.isArray(pp.pins) && (pp.pins.length > 0) && (pp.pins.length <= PUPPET_MAX) && pp.pins.every(pinValid);
    }

    // The pins in the box's pixels: [{ p: rest, q: moved }].
    function puppetPins(l) {
        return l.puppet.pins.map(function (pin) {
            return { p: [pin.rest[0] * l.w, pin.rest[1] * l.h], q: [pin.at[0] * l.w, pin.at[1] * l.h] };
        });
    }

    // Where the pins take the point v: the rotation and shift that best
    // carry the pins near v (weights 1 / distance squared) to their moved
    // places. One pin shifts everything; on a pin, its moved place.
    function mlsRigid(pins, v) {
        var sw = 0, px = 0, py = 0, qx = 0, qy = 0, dot = 0, crs = 0, spread = 0, i, w, dx, dy, a, b, c, d;
        var ws = [];

        if (!pins.length) {
            return [v[0], v[1]];
        }

        for (i = 0; i < pins.length; i++) {
            dx = pins[i].p[0] - v[0];
            dy = pins[i].p[1] - v[1];
            w = dx * dx + dy * dy;

            if (w < 1e-12) {
                return [pins[i].q[0], pins[i].q[1]];
            }

            w = 1 / w;
            ws.push(w);
            sw += w;
            px += w * pins[i].p[0];
            py += w * pins[i].p[1];
            qx += w * pins[i].q[0];
            qy += w * pins[i].q[1];
        }

        px /= sw;
        py /= sw;
        qx /= sw;
        qy /= sw;

        for (i = 0; i < pins.length; i++) {
            a = pins[i].p[0] - px;
            b = pins[i].p[1] - py;
            c = pins[i].q[0] - qx;
            d = pins[i].q[1] - qy;
            dot += ws[i] * (a * c + b * d);
            crs += ws[i] * (a * d - b * c);
            spread += ws[i] * (a * a + b * b);
        }

        // Pins on one spot (or one pin) give no turn, only the shift:
        // rounding would otherwise pick a random angle.
        var len = (spread / sw > 1e-8) ? Math.hypot(dot, crs) : 0, cos = len ? dot / len : 1, sin = len ? crs / len : 0;

        dx = v[0] - px;
        dy = v[1] - py;

        return [cos * dx - sin * dy + qx, sin * dx + cos * dy + qy];
    }

    // The rest place (parts of the box) of the drawn point u, v of a w x h
    // box under its pins: the deformation undone by a few fixed-point
    // steps, so a pin added to a bent shape sits where it was pressed.
    function puppetRest(l, u, v) {
        var pins = puppetOn(l) ? puppetPins(l) : [], w = l.w || 1, h = l.h || 1, goal = [u * w, v * h], r = goal.slice(), i, f;

        for (i = 0; pins.length && (i < 24); i++) {
            f = mlsRigid(pins, r);
            r = [r[0] + goal[0] - f[0], r[1] + goal[1] - f[1]];

            if (Math.hypot(goal[0] - f[0], goal[1] - f[1]) < 0.01) {
                break;
            }
        }

        return [frac(r[0], w), frac(r[1], h)];
    }

    // The puppet with a pin added where the drawn point u, v is (nothing
    // moves), or the same puppet when it holds the most pins.
    function puppetAdd(l, u, v) {
        var pp = (l.puppet && Array.isArray(l.puppet.pins)) ? clone(l.puppet) : { pins: [] };

        if (pp.pins.length >= PUPPET_MAX) {
            return pp;
        }

        pp.pins.push({ rest: puppetRest(l, u, v), at: [frac(u, 1), frac(v, 1)] });

        return pp;
    }

    // The pin nearest to the drawn point x, y (the box's pixels) within
    // slack pixels, or -1.
    function puppetHit(l, x, y, slack) {
        var best = -1, near = slack, pins = (l.puppet && Array.isArray(l.puppet.pins)) ? l.puppet.pins : [];

        pins.forEach(function (pin, i) {
            var dd = pinValid(pin) ? Math.hypot(pin.at[0] * l.w - x, pin.at[1] * l.h - y) : Infinity;

            if (dd <= near) {
                near = dd;
                best = i;
            }
        });

        return best;
    }

    // Where pin i moves when the arrow keys nudge it by dx, dy document
    // pixels: its drawn point as a share of the box, the layer's turn and
    // mirror taken into account; null without that pin. Its rest stays.
    function puppetNudge(l, i, dx, dy) {
        var pin = (l && l.puppet && Array.isArray(l.puppet.pins)) ? l.puppet.pins[i] : null;

        if (!pin || !pinValid(pin) || !(l.w > 0) || !(l.h > 0)) {
            return null;
        }

        var a = drawnLocal(l, 0, 0), b = drawnLocal(l, dx, dy);

        return [frac(pin.at[0] * l.w + b[0] - a[0], l.w), frac(pin.at[1] * l.h + b[1] - a[1], l.h)];
    }

    var PUPPET = {
        PUPPET_MAX: PUPPET_MAX, puppetOn: puppetOn, puppetPins: puppetPins, mlsRigid: mlsRigid, puppetRest: puppetRest,
        puppetAdd: puppetAdd, puppetHit: puppetHit, puppetNudge: puppetNudge
    };

    // -- scenes (pg_image_editor_scenes.js) --

    // A canvas may hold scenes played one after another: doc.scenes lists
    // them as { id, name, transition } and doc.scene names the open one,
    // whose layers, background and duration are the document's own
    // (doc.layers, doc.artboard.background, doc.motion.duration), so the
    // tools need no change. A closed scene keeps them in its entry: layers,
    // background, duration. A document without doc.scenes is one scene.
    var SCENE_MAX = 50;
    var SCENE_LAYERS_MAX = 500;
    var SCENE_TRANSITIONS = ['none', 'fade', 'slide', 'zoom', 'wipe'];
    var SCENE_TRANSITION_MIN = 100, SCENE_TRANSITION_MAX = 2000, SCENE_TRANSITION_MS = 600;
    var SCENE_DEFAULT = 3000;

    function sceneCount(doc) {
        return (doc && Array.isArray(doc.scenes)) ? doc.scenes.length : 0;
    }

    // The open scene's place in doc.scenes; -1 without scenes.
    function sceneIndex(doc) {
        var list = (doc && Array.isArray(doc.scenes)) ? doc.scenes : [];

        for (var i = 0; i < list.length; i++) {
            if (list[i] && (list[i].id === doc.scene)) {
                return i;
            }
        }

        return -1;
    }

    // A transition to the next scene with its defaults: a kind from
    // SCENE_TRANSITIONS and its time in ms, in steps of 100.
    function sceneTransition(tr) {
        tr = (tr && (typeof tr === 'object')) ? tr : {};

        return {
            kind: (SCENE_TRANSITIONS.indexOf(tr.kind) >= 0) ? tr.kind : 'none',
            ms: clamp(Math.round((Number(tr.ms) || SCENE_TRANSITION_MS) / 100) * 100, SCENE_TRANSITION_MIN, SCENE_TRANSITION_MAX)
        };
    }

    function sceneDuration(ms) {
        return clamp(Math.round(Number(ms) || SCENE_DEFAULT), MOTION_MIN, MOTION_MAX);
    }

    // The scenes as they play, the open one filled from the document:
    // [{ id, name, layers, background, grad, duration, transition, open }]
    // (grad, the ground's gradient or blobs, only when set). One entry for
    // a document without scenes. The layers are the document's own arrays,
    // not copies.
    function sceneList(doc) {
        var bg = (doc.artboard && (typeof doc.artboard.background === 'string')) ? doc.artboard.background : '#ffffff';
        var live = { layers: doc.layers || [], background: bg, duration: docMotion(doc).duration };
        var withGrad = function (entry, grad) {
            if (grad) {
                entry.grad = grad;
            }

            return entry;
        };

        if (!sceneCount(doc)) {
            return [withGrad({ id: '', name: '', layers: live.layers, background: bg, duration: live.duration, transition: sceneTransition(null), open: true }, doc.artboard && doc.artboard.grad)];
        }

        return doc.scenes.map(function (s) {
            var open = (s.id === doc.scene);

            return withGrad({
                id: s.id,
                name: (typeof s.name === 'string') ? s.name : '',
                layers: open ? live.layers : (Array.isArray(s.layers) ? s.layers : []),
                background: open ? bg : ((typeof s.background === 'string') ? s.background : '#ffffff'),
                duration: open ? live.duration : sceneDuration(s.duration),
                transition: sceneTransition(s.transition),
                open: open
            }, open ? (doc.artboard && doc.artboard.grad) : s.grad);
        });
    }

    // A scene id not yet in the document.
    function sceneNewId(doc) {
        var n = sceneCount(doc) + 1;

        while ((doc.scenes || []).some(function (s) { return s.id === 's' + n; })) {
            n++;
        }

        return 's' + n;
    }

    // The document's own content as its first scene (changes doc).
    function sceneStart(doc) {
        if (!sceneCount(doc)) {
            doc.scenes = [{ id: 's1', name: '', transition: sceneTransition(null) }];
            doc.scene = 's1';
            doc.motion = docMotion(doc);
        }

        return doc;
    }

    // Opens the scene id: the open one's layers, background and duration go
    // into its entry, the other's come out of it (changes doc).
    function sceneOpen(doc, id) {
        var from = sceneIndex(doc), to = -1;

        (doc.scenes || []).forEach(function (s, i) {
            if (s.id === id) {
                to = i;
            }
        });

        if ((to < 0) || (to === from)) {
            return doc;
        }

        var motion = docMotion(doc), board = doc.artboard || {}, next = doc.scenes[to];

        if (from >= 0) {
            Object.assign(doc.scenes[from], {
                layers: doc.layers || [],
                background: (typeof board.background === 'string') ? board.background : '#ffffff',
                duration: motion.duration
            });

            if (board.grad) {
                doc.scenes[from].grad = board.grad;
            }
        }

        doc.layers = Array.isArray(next.layers) ? next.layers : [];

        // The ground's gradient goes with its scene: one without leaves none.
        if (doc.artboard) {
            doc.artboard.background = (typeof next.background === 'string') ? next.background : '#ffffff';

            if (next.grad) {
                doc.artboard.grad = next.grad;
            } else {
                delete doc.artboard.grad;
            }
        }

        doc.motion = Object.assign({}, doc.motion || motion, { duration: sceneDuration(next.duration) });
        delete next.layers;
        delete next.background;
        delete next.grad;
        delete next.duration;
        doc.scene = id;

        return doc;
    }

    // A new scene after the open one, opened: empty, or a copy of the open
    // one (copy true) with its duration and transition (changes doc).
    function sceneAdd(doc, copy) {
        sceneStart(doc);

        if (sceneCount(doc) >= SCENE_MAX) {
            return doc;
        }

        var at = sceneIndex(doc), open = doc.scenes[at], id = sceneNewId(doc), board = doc.artboard || {};

        doc.scenes.splice(at + 1, 0, {
            id: id,
            name: '',
            transition: copy ? sceneTransition(open.transition) : sceneTransition(null),
            layers: copy ? clone(doc.layers || []) : [],
            background: (typeof board.background === 'string') ? board.background : '#ffffff',
            duration: copy ? docMotion(doc).duration : SCENE_DEFAULT
        });

        if (board.grad) {
            doc.scenes[at + 1].grad = clone(board.grad);
        }

        return sceneOpen(doc, id);
    }

    // Deletes the scene id, opening its neighbour when it was open; with one
    // scene left the document has none (changes doc).
    function sceneDelete(doc, id) {
        var at = -1;

        (doc.scenes || []).forEach(function (s, i) {
            if (s.id === id) {
                at = i;
            }
        });

        if ((at < 0) || (sceneCount(doc) < 2)) {
            return doc;
        }

        if (doc.scene === id) {
            sceneOpen(doc, doc.scenes[(at + 1 < doc.scenes.length) ? at + 1 : at - 1].id);
        }

        doc.scenes.splice(at, 1);

        if (doc.scenes.length === 1) {
            delete doc.scenes;
            delete doc.scene;
        }

        return doc;
    }

    // Moves the scene id by delta places, within the list (changes doc).
    function sceneMove(doc, id, delta) {
        var list = doc.scenes || [], at = -1;

        list.forEach(function (s, i) {
            if (s.id === id) {
                at = i;
            }
        });

        var to = clamp(at + delta, 0, list.length - 1);

        if ((at >= 0) && (to !== at)) {
            list.splice(to, 0, list.splice(at, 1)[0]);
        }

        return doc;
    }

    // Sets a scene's duration or its transition to the next ({ kind, ms }
    // merged) (changes doc). The open scene's duration is the document's.
    function sceneSet(doc, id, patch) {
        var s = (doc.scenes || []).filter(function (e) { return e.id === id; })[0];

        if (patch.duration !== undefined) {
            if (!s || (s.id === doc.scene)) {
                doc.motion = Object.assign(docMotion(doc), { duration: sceneDuration(patch.duration) });
            } else {
                s.duration = sceneDuration(patch.duration);
            }
        }

        if (s && patch.transition) {
            s.transition = sceneTransition(Object.assign({}, sceneTransition(s.transition), patch.transition));
        }

        return doc;
    }

    // The whole length: every scene back to back.
    function sceneTotal(doc) {
        return sceneList(doc).reduce(function (sum, s) { return sum + s.duration; }, 0);
    }

    // Where scene i starts on the whole timeline (ms): the scenes before it
    // back to back; 0 for the first scene or a document without scenes.
    function sceneStartAt(doc, i) {
        return sceneList(doc).slice(0, Math.max(0, i)).reduce(function (sum, s) { return sum + s.duration; }, 0);
    }

    // The place a dragged card lands at: mids are the middles of the other
    // cards (in order, without the dragged one), x the pointer's; answers
    // how many of them stay before it.
    function sceneSlot(mids, x) {
        var n = 0;

        (mids || []).forEach(function (m) {
            if (x > m) {
                n++;
            }
        });

        return n;
    }

    // The moment t of the whole animation: the scene playing (index) at its
    // own time (local) and, while the previous scene's transition runs over
    // the start of this one, that scene (from, shown at its end), the kind
    // and its progress p (0-1, eased). A transition is never longer than the
    // scene it leads into.
    function sceneAt(doc, t) {
        var list = sceneList(doc), start = 0, i;

        t = Math.max(0, Number(t) || 0);

        for (i = 0; i < list.length - 1; i++) {
            if (t < start + list[i].duration) {
                break;
            }

            start += list[i].duration;
        }

        var local = Math.min(t - start, list[i].duration), at = { index: i, local: local, from: null, kind: 'none', p: 1 };
        var tr = (i > 0) ? list[i - 1].transition : null, ms = tr ? Math.min(tr.ms, list[i].duration) : 0;

        if (tr && (tr.kind !== 'none') && (local < ms)) {
            at.from = i - 1;
            at.kind = tr.kind;
            at.p = easeAt('in-out', local / ms);
        }

        return at;
    }

    // Scene i as a document of its own for drawing a frame: its layers,
    // background and duration in place of the open scene's.
    function sceneView(doc, i) {
        var s = sceneList(doc)[i], view = Object.assign({}, doc, { layers: s.layers, motion: Object.assign(docMotion(doc), { duration: s.duration }) });

        if (doc.artboard) {
            view.artboard = Object.assign({}, doc.artboard, { background: s.background });
            delete view.artboard.grad;

            if (s.grad) {
                view.artboard.grad = s.grad;
            }
        }

        delete view.scenes;
        delete view.scene;

        return view;
    }

    // How the two scenes are drawn at a transition's progress p on a w x h
    // frame: each { alpha, x, y, scale } (scale about the centre), the new
    // one with clip, the part of the frame it shows (a wipe), or null.
    function sceneTransitionAt(kind, p, w, h) {
        var from = { alpha: 1, x: 0, y: 0, scale: 1 }, to = { alpha: 1, x: 0, y: 0, scale: 1, clip: null };

        p = clamp(p, 0, 1);

        switch (kind) {
            case 'fade':
                to.alpha = p;
                break;
            case 'slide':
                from.x = -w * p;
                to.x = w * (1 - p);
                break;
            case 'zoom':
                to.scale = 0.6 + 0.4 * p;
                to.alpha = p;
                from.scale = 1 + 0.15 * p;
                break;
            case 'wipe':
                to.clip = { x: 0, y: 0, w: w * p, h: h };
                break;
            default:
                from = null;
        }

        return { from: from, to: to };
    }

    // Where the scene strip is drawn for a tool: 'motion' a row under the
    // Animate tool's play bar, 'sheet' first in its sheet on a phone,
    // 'stage' a dock at the stage's foot in every other tool; null for a
    // picture, whose base is one server render.
    function sceneStripPlace(doc, tool, phone) {
        if (!doc || !doc.artboard) {
            return null;
        }

        if (tool === 'motion') {
            return phone ? 'sheet' : 'motion';
        }

        return 'stage';
    }

    // Whether the strip is folded to its slim row: the person's kept choice
    // (true or false) wins, else one scene folds it and two or more open it.
    function sceneStripFolded(count, kept) {
        return (typeof kept === 'boolean') ? kept : (count < 2);
    }

    // Where the scene strip, drawn again, is scrolled: where it was (kept)
    // unless the open card, from left to right in the strip's content, is
    // outside the view's width; then just far enough to show it with a
    // margin, its start first when it is wider than the view.
    function sceneStripScroll(kept, view, left, right) {
        var pad = 14, at = Math.max(0, Number(kept) || 0);

        if (left - pad < at) {
            at = left - pad;
        } else if (right + pad > at + view) {
            at = Math.min(right + pad - view, left - pad);
        }

        return Math.max(0, Math.round(at));
    }

    // "All scenes as a PDF…" in the save menu: a canvas of two scenes or
    // more whose editor offers Save animation (offered), where the PDF is.
    function scenesPdfOffered(doc, offered) {
        return !!offered && !!(doc && doc.artboard) && (sceneCount(doc) > 1);
    }

    // What a canvas's Save writes (c: { presentation, scenes, file }): the
    // kind of its file when it has one (file, its name: a .pptx stays a
    // presentation, anything else a picture), else a presentation (pptx)
    // when opened as one or holding two scenes or more, else a png.
    function canvasSaveKind(c) {
        c = c || {};

        if (c.file) {
            return /\.pptx$/i.test(String(c.file)) ? 'pptx' : 'png';
        }

        return (c.presentation || ((Number(c.scenes) || 0) > 1)) ? 'pptx' : 'png';
    }

    // Whether the texts of the open document are translated with the site
    // once saved (c: { languages: the site has a language pictures are drawn
    // in, mode: the save's, kind: canvasSaveKind(), artboard, svg }). Only a
    // save into Files keeps them for the translation, not one posted to the
    // Workspace (url) or handed to a caller (callback); a photo's copy keeps
    // no document, and a page shows no presentation or SVG file in another
    // language.
    function textsTranslated(c) {
        c = c || {};

        if (!c.languages || c.svg || (c.kind === 'pptx')) {
            return false;
        }

        return (c.mode === 'replace') || (!!c.artboard && ((c.mode === 'new') || (c.mode === 'copy')));
    }

    // What a save of a document nothing was changed in does (c: { mode,
    // blank, reopened, doc }): over its file the canvas stays as it is
    // (stay); one opened for another place (url) closes (close), but a new
    // canvas is sent when it opened with something on it (save) and says
    // that it is empty when not (empty).
    function saveUnchanged(c) {
        c = c || {};

        if (c.mode === 'replace') {
            return 'stay';
        }

        if (c.mode !== 'url') {
            return 'save';
        }

        if (!c.blank || c.reopened) {
            return 'close';
        }

        return (((c.doc || {}).layers || []).length || (sceneCount(c.doc) > 1)) ? 'save' : 'empty';
    }

    // Whether a canvas kept as a .png that gained a second scene is told,
    // once an editor (c.said), it can be saved as a presentation.
    function pptxNoticeDue(c) {
        c = c || {};

        return !c.said && /\.png$/i.test(String(c.file || '')) && ((Number(c.scenes) || 0) > 1);
    }

    // The rows a canvas's Save arrow gains, in their order (c: { artboard,
    // kind, files, moves, offered }): the open scene's PNG on a presentation
    // when Files may be written, then the video and the animated GIF while
    // something moves where Save animation is offered. "All scenes as a
    // PDF…" and "Export settings…" follow (their parts' rows).
    function saveArrowRows(c) {
        var out = [];

        c = c || {};

        if (c.artboard && (c.kind === 'pptx') && c.files) {
            out.push('scenePng');
        }

        if (c.offered && c.moves) {
            out.push('saveAsVideo', 'saveAsGif');
        }

        return out;
    }

    // ---- a plain scene as PowerPoint's own boxes (CP3c) ----

    // The family a system stack is written as in a .pptx: the name only,
    // no font goes into the file.
    var SLIDE_FONTS = { sans: 'Arial', serif: 'Georgia', hand: 'Comic Sans MS', display: 'Impact', mono: 'Consolas' };

    // Fields a layer may carry and still be a box, by type; any other field
    // that is set (an effect, a mask, a warp, an attachment, a motion) keeps
    // the scene one picture.
    var SLIDE_COMMON = ['id', 'type', 'x', 'y', 'w', 'h', 'rot', 'opacity', 'hidden', 'locked', 'name', 'grp', 'gfx', 'credit', 'fileId', 'fileName', 'drawing3d'];
    var SLIDE_FIELDS = {
        text: ['text', 'font', 'size', 'weight', 'italic', 'align', 'lineHeight', 'spacing', 'color', 'bg', 'pad', 'radius', 'outline', 'shadow', 'corrections', 'maxW'],
        image: ['src'],
        rect: ['color', 'fill', 'stroke', 'radius', 'mirror', 'dash'],
        ellipse: ['color', 'fill', 'stroke', 'mirror', 'dash']
    };

    function slideSet(v) {
        if ((v === undefined) || (v === null) || (v === false) || (v === 0) || (v === '')) {
            return false;
        }

        return (typeof v !== 'object') || (Array.isArray(v) ? v.length > 0 : Object.keys(v).length > 0);
    }

    function slideNumber(v) {
        return (typeof v === 'number') && isFinite(v);
    }

    // One layer as a box, or null when the slide cannot say it.
    function slideBox(o) {
        var l = groupLook(o), own = SLIDE_FIELDS[l.type], alpha = (l.opacity === undefined) ? 1 : Number(l.opacity), box, fx, font, stroke;

        if (!own || !slideNumber(l.x) || !slideNumber(l.y) || !slideNumber(l.w) || !slideNumber(l.h) || (l.w <= 0) || (l.h <= 0)
                || !(alpha >= 0) || (alpha > 1) || (Math.abs((((Number(l.rot) || 0) % 360) + 360) % 360) > 0.001)) {
            return null;
        }

        if (Object.keys(l).some(function (k) { return (SLIDE_COMMON.indexOf(k) < 0) && (own.indexOf(k) < 0) && slideSet(l[k]); })) {
            return null;
        }

        // A group's keys move it: a motion the slide does not say.
        if (l.gfx && Object.keys(l.gfx).some(function (g) { return l.gfx[g] && slideSet(l.gfx[g].keys); })) {
            return null;
        }

        box = { x: l.x, y: l.y, w: l.w, h: l.h, opacity: alpha };

        if (l.type === 'text') {
            fx = textEffects(l);
            font = String(l.font || 'sans');
            font = (font.slice(0, 2) === 'g:') ? textFamilyName(font.slice(2)) : SLIDE_FONTS[font];

            if (fx.outline || fx.shadow || fx.echo || fx.splice || slideSet(l.bg) || (textFill(l).kind !== 'color') || !font || !slideNumber(l.size) || (l.size <= 0) || !/^#[0-9a-f]{6}$/i.test(l.color || '')
                    || (typeof l.text !== 'string') || !l.text.trim()) {
                return null;
            }

            return Object.assign(box, {
                kind: 'text', text: l.text, font: font, size: l.size, bold: !TEXT_ONE_WEIGHT.hasOwnProperty(font) && (textWeightDrawn(l) >= 600), italic: !!l.italic,
                align: (['center', 'right'].indexOf(l.align) >= 0) ? l.align : 'left', lineHeight: slideNumber(l.lineHeight) ? l.lineHeight : 1.2,
                spacing: slideNumber(l.spacing) ? l.spacing : 0, color: l.color.toLowerCase()
            });
        }

        if (l.type === 'image') {
            return (typeof l.src === 'string') && l.src ? Object.assign(box, { kind: 'picture', src: l.src }) : null;
        }

        // A gradient or glass fill is more than a slide's box says: the scene stays a picture.
        if ((slideSet(l.dash) && (l.dash !== 'solid')) || (l.fill === 'gradient') || (l.fill === 'glass')) {
            return null;
        }

        if (!/^#[0-9a-f]{6}$/i.test(l.color || '#000000')) {
            return null;
        }

        stroke = (l.stroke === 0) ? 0 : (Number(l.stroke) || 1);

        return Object.assign(box, {
            kind: l.type, fill: (fillFor(l) === 'none') ? '' : (l.color || '#000000').toLowerCase(), fillAlpha: (l.fill === 'soft') ? 0.28 : 1,
            line: stroke ? (l.color || '#000000').toLowerCase() : '', lineWidth: stroke,
            radius: (l.type === 'rect') ? clamp(Number(l.radius) || 0, 0, maxRadius(l)) : 0
        });
    }

    // A scene (M.sceneView()) as PowerPoint's own boxes: { background,
    // items } with its visible layers in order, each a text, a picture
    // (src, which the editor turns into the picture's data), a rect or an
    // ellipse in board pixels; null when any layer or the board is more
    // than the slide can say, so the scene stays one picture, whole.
    function slideBoxes(view) {
        var a = view && view.artboard, bg = a ? (a.background || '') : null, items = [], adjust = (view && view.adjust) || {}, i, box;

        if (!a || ((bg !== '') && (bg !== 'transparent') && !/^#[0-9a-f]{6}$/i.test(bg)) || slideSet(a.grad) || slideSet(view.frame)
                || (view.filter && (view.filter !== 'none')) || Object.keys(adjust).some(function (k) { return slideSet(adjust[k]); })) {
            return null;
        }

        for (i = 0; i < (view.layers || []).length; i++) {
            if (view.layers[i].hidden) {
                continue;
            }

            box = slideBox(view.layers[i]);

            if (!box) {
                return null;
            }

            items.push(box);
        }

        return items.length ? { background: ((bg === '') || (bg === 'transparent')) ? '#ffffff' : bg.toLowerCase(), items: items } : null;
    }

    // What a still picture of a canvas took: the open scene's number and the
    // count, or null for one scene (a picture's output says nothing).
    function sceneStillNote(doc) {
        var total = (doc && doc.artboard) ? sceneCount(doc) : 0;

        return (total > 1) ? { n: Math.max(0, sceneIndex(doc)) + 1, total: total } : null;
    }

    var SCENES = {
        sceneStripPlace: sceneStripPlace, sceneStripFolded: sceneStripFolded, sceneStripScroll: sceneStripScroll, scenesPdfOffered: scenesPdfOffered, sceneStillNote: sceneStillNote,
        canvasSaveKind: canvasSaveKind, textsTranslated: textsTranslated, saveUnchanged: saveUnchanged, pptxNoticeDue: pptxNoticeDue, saveArrowRows: saveArrowRows, slideBoxes: slideBoxes,
        SCENE_MAX: SCENE_MAX, SCENE_LAYERS_MAX: SCENE_LAYERS_MAX, SCENE_TRANSITIONS: SCENE_TRANSITIONS, SCENE_TRANSITION_MIN: SCENE_TRANSITION_MIN,
        SCENE_TRANSITION_MAX: SCENE_TRANSITION_MAX, sceneCount: sceneCount, sceneIndex: sceneIndex, sceneTransition: sceneTransition, sceneList: sceneList,
        sceneStart: sceneStart, sceneOpen: sceneOpen, sceneAdd: sceneAdd, sceneDelete: sceneDelete, sceneMove: sceneMove, sceneSet: sceneSet,
        sceneTotal: sceneTotal, sceneStartAt: sceneStartAt, sceneSlot: sceneSlot, sceneAt: sceneAt, sceneView: sceneView, sceneTransitionAt: sceneTransitionAt
    };

    // -- presenting the scenes and their PDF (pg_image_editor_present.js) --

    // A swipe moves on once it is this long and mostly sideways; a press
    // that moved less than PRESENT_TAP is a tap.
    var PRESENT_SWIPE = 40, PRESENT_TAP = 10;
    // A PDF page's points per pixel: a pixel is 1/96 inch, a point 1/72.
    var PDF_PT = 0.75;

    // A sw x sh scene inside a vw x vh screen at its largest, centred
    // (letterboxed): whole pixels, at least 1.
    function presentFit(sw, sh, vw, vh) {
        var k = Math.min(vw / Math.max(1, sw), vh / Math.max(1, sh));
        var w = Math.max(1, Math.round(sw * k)), h = Math.max(1, Math.round(sh * k));

        return { x: Math.round((vw - w) / 2), y: Math.round((vh - h) / 2), w: w, h: h };
    }

    // What a key does while presenting: next, prev, first, last, close,
    // play (P plays or pauses) or null (the key is not Present's).
    function presentKey(key) {
        var map = {
            ArrowRight: 'next', ArrowDown: 'next', PageDown: 'next', ' ': 'next', Spacebar: 'next', Enter: 'next',
            ArrowLeft: 'prev', ArrowUp: 'prev', PageUp: 'prev', Backspace: 'prev',
            Home: 'first', End: 'last', Escape: 'close', Esc: 'close', p: 'play', P: 'play'
        };

        return map.hasOwnProperty(key) ? map[key] : null;
    }

    // A press that moved dx, dy: a swipe to the left is next, to the right
    // prev, a short press a tap; anything else (mostly up or down) null.
    function presentGesture(dx, dy) {
        var ax = Math.abs(dx), ay = Math.abs(dy);

        if (Math.max(ax, ay) < PRESENT_TAP) {
            return 'tap';
        }

        if ((ax >= PRESENT_SWIPE) && (ax > 1.5 * ay)) {
            return (dx < 0) ? 'next' : 'prev';
        }

        return null;
    }

    // The scene an action leads to from index of count; -1 closes. Next on
    // the last scene and prev on the first stay where they are.
    function presentGo(index, count, action) {
        var last = Math.max(0, count - 1);

        switch (action) {
            case 'next':
                return Math.min(last, index + 1);
            case 'prev':
                return Math.max(0, index - 1);
            case 'first':
                return 0;
            case 'last':
                return last;
            case 'close':
                return -1;
            default:
                return index;
        }
    }

    // How scene index is drawn at its own time local: arriving forward
    // over the previous scene's transition the whole animation's moment
    // (whole, the transition shown), else the scene alone at its time,
    // held at its end (local).
    function presentTime(doc, index, local, forward) {
        var list = sceneList(doc), s = list[index], prev = list[index - 1], ms = 0;

        local = Math.max(0, Number(local) || 0);

        if (forward && prev && (prev.transition.kind !== 'none')) {
            ms = Math.min(prev.transition.ms, s.duration);
        }

        if (local < ms) {
            return { whole: sceneStartAt(doc, index) + local, local: local };
        }

        return { whole: null, local: Math.min(local, s.duration) };
    }

    // ASCII text as bytes.
    function pdfText(s) {
        var out = new Uint8Array(s.length);

        for (var i = 0; i < s.length; i++) {
            out[i] = s.charCodeAt(i) & 255;
        }

        return out;
    }

    // A PDF with a page per picture: pages [{ jpeg (Uint8Array, a baseline
    // RGB JPEG), w, h (its pixels) }], each page the picture's size at 96
    // pixels an inch, the picture filling it (DCTDecode, no re-encoding).
    // Answers the file's bytes.
    function pdfFile(pages) {
        var parts = [], offsets = [], at = 0, kids = [], n = pages.length;

        function put(bytes) {
            parts.push(bytes);
            at += bytes.length;
        }

        function obj(num, text, stream) {
            offsets[num] = at;
            put(pdfText(num + ' 0 obj\n' + text + (stream ? '\nstream\n' : '\nendobj\n')));

            if (stream) {
                put(stream);
                put(pdfText('\nendstream\nendobj\n'));
            }
        }

        function pt(px) {
            return String(Math.round(px * PDF_PT * 100) / 100);
        }

        put(pdfText('%PDF-1.4\n'));
        put(new Uint8Array([37, 226, 227, 207, 211, 10]));

        for (var i = 0; i < n; i++) {
            kids.push((3 + 3 * i) + ' 0 R');
        }

        obj(1, '<< /Type /Catalog /Pages 2 0 R >>');
        obj(2, '<< /Type /Pages /Kids [' + kids.join(' ') + '] /Count ' + n + ' >>');

        pages.forEach(function (p, i) {
            var page = 3 + 3 * i, w = pt(p.w), h = pt(p.h), draw = pdfText('q ' + w + ' 0 0 ' + h + ' 0 0 cm /Im0 Do Q');

            obj(page, '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 ' + w + ' ' + h + '] /Resources << /XObject << /Im0 ' + (page + 2) + ' 0 R >> >> /Contents ' + (page + 1) + ' 0 R >>');
            obj(page + 1, '<< /Length ' + draw.length + ' >>', draw);
            obj(page + 2, '<< /Type /XObject /Subtype /Image /Width ' + p.w + ' /Height ' + p.h + ' /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length ' + p.jpeg.length + ' >>', p.jpeg);
        });

        var count = 3 + 3 * n, xref = at, table = 'xref\n0 ' + count + '\n0000000000 65535 f \n';

        for (var k = 1; k < count; k++) {
            table += ('0000000000' + offsets[k]).slice(-10) + ' 00000 n \n';
        }

        put(pdfText(table + 'trailer\n<< /Size ' + count + ' /Root 1 0 R >>\nstartxref\n' + xref + '\n%%EOF\n'));

        var out = new Uint8Array(at), o = 0;

        parts.forEach(function (b) {
            out.set(b, o);
            o += b.length;
        });

        return out;
    }

    // The play options' choices of a scene's stay: its own time or seconds.
    var PRESENT_STAYS = ['scene', 5, 10, 20, 30];
    // Playing never moves on sooner than this; the bar hides after the
    // pointer rests this long.
    var PRESENT_STAY_MIN = 2000, PRESENT_BAR_REST = 3000;

    // How the canvas plays (doc.present): auto starts playing when Present
    // opens, stay is a choice of PRESENT_STAYS, loop starts over after the
    // last scene. Absent or odd values read as off, the scene's own time,
    // off.
    function presentOptions(doc) {
        var o = (doc && doc.present && (typeof doc.present === 'object')) ? doc.present : {};

        return {
            auto: o.auto === true,
            stay: (PRESENT_STAYS.indexOf(o.stay) > 0) ? o.stay : 'scene',
            loop: o.loop === true
        };
    }

    // Changes the play options by patch; back at all off it takes
    // doc.present away, so the canvas saves as one never set.
    function presentOptionsSet(doc, patch) {
        var o = presentOptions(doc);

        patch = patch || {};
        ['auto', 'stay', 'loop'].forEach(function (k) {
            if (patch.hasOwnProperty(k)) {
                o[k] = patch[k];
            }
        });
        o = presentOptions({ present: o });

        if (!o.auto && (o.stay === 'scene') && !o.loop) {
            delete doc.present;
        } else {
            doc.present = o;
        }

        return doc;
    }

    // How long scene index stays while playing, in ms: its own duration or
    // the seconds chosen, never under PRESENT_STAY_MIN.
    function presentStay(doc, index) {
        var o = presentOptions(doc), list = sceneList(doc), s = list[Math.max(0, Math.min(list.length - 1, index))];

        return Math.max(PRESENT_STAY_MIN, (o.stay === 'scene') ? s.duration : o.stay * 1000);
    }

    // The time left of a stay as a share from 1 to 0 (the thin line).
    function presentLeft(elapsed, stay) {
        return Math.max(0, Math.min(1, 1 - (Number(elapsed) || 0) / Math.max(1, stay)));
    }

    // The scene playing goes on to from index of count: the next one; after
    // the last the first with loop, else -1 (playing stops).
    function presentNext(index, count, loop) {
        if (index + 1 < count) {
            return index + 1;
        }

        return loop ? 0 : -1;
    }

    // Where Play starts from: here, but the last scene without loop has
    // nothing after it, so the first.
    function presentPlayFrom(index, count, loop) {
        return (!loop && (count > 1) && (index >= count - 1)) ? 0 : index;
    }

    // Whether Present starts playing when it opens: with auto, never for a
    // person who asked for reduced motion.
    function presentAutoStart(doc, reduced) {
        return presentOptions(doc).auto && !reduced;
    }

    // Whether the bar hides after the pointer rested restMs; never while
    // one of its buttons has the focus.
    function presentBarHides(restMs, barFocused) {
        return !barFocused && (restMs >= PRESENT_BAR_REST);
    }

    // Where the focus goes when Present closes: the control it was opened
    // from while that shows ('back'); else the head's menu button, as on a
    // phone where Present sits in that menu, closed by then ('more'); else
    // the stage. A control that does not show cannot take the focus.
    function presentBackTo(backShown, moreShown) {
        if (backShown) {
            return 'back';
        }

        return moreShown ? 'more' : 'stage';
    }

    var PRESENT = {
        presentFit: presentFit, presentKey: presentKey, presentGesture: presentGesture, presentGo: presentGo, presentTime: presentTime, pdfFile: pdfFile,
        PRESENT_STAYS: PRESENT_STAYS, PRESENT_STAY_MIN: PRESENT_STAY_MIN, PRESENT_BAR_REST: PRESENT_BAR_REST, presentOptions: presentOptions,
        presentOptionsSet: presentOptionsSet, presentStay: presentStay, presentLeft: presentLeft, presentNext: presentNext, presentPlayFrom: presentPlayFrom,
        presentAutoStart: presentAutoStart, presentBarHides: presentBarHides, presentBackTo: presentBackTo
    };

    // -- outlines (pg_image_editor_outline.js) --

    // A font file read for its outlines (TrueType glyf or CFF), its
    // character map (formats 4 and 12), advances and pair kerning (GPOS
    // pair adjustments of the kern feature, else the kern table). Throws on
    // what it cannot read: WOFF, WOFF2, a collection, a CID-keyed CFF.
    function fontRead(buf) {
        var b = (buf instanceof Uint8Array) ? buf : new Uint8Array(buf), v = new DataView(b.buffer, b.byteOffset, b.byteLength);
        var tag = function (o) { return String.fromCharCode(b[o], b[o + 1], b[o + 2], b[o + 3]); };
        var t = {}, n, i, f;

        if (['\u0000\u0001\u0000\u0000', 'OTTO', 'true'].indexOf(tag(0)) < 0) {
            throw new Error('font');
        }

        n = v.getUint16(4);

        for (i = 0; i < n; i++) {
            t[tag(12 + 16 * i)] = v.getUint32(12 + 16 * i + 8);
        }

        if (!t.head || !t.maxp || !t.hhea || !t.hmtx || !t.cmap || !(t['CFF '] || (t.glyf && t.loca))) {
            throw new Error('font');
        }

        f = {
            v: v, t: t, upm: v.getUint16(t.head + 18) || 1000, longLoca: v.getInt16(t.head + 50) === 1, count: v.getUint16(t.maxp + 4),
            metrics: v.getUint16(t.hhea + 34), ascent: v.getInt16(t.hhea + 4), descent: v.getInt16(t.hhea + 6)
        };
        f.cmap = fontCmap(v, t.cmap);
        f.cff = t['CFF '] ? fontCff(v, t['CFF ']) : null;
        f.pairs = t.GPOS ? fontGposPairs(v, t.GPOS) : [];
        f.kern = (!f.pairs.length && t.kern) ? fontKernTable(v, t.kern) : {};

        return f;
    }

    // The character map's lookup: the best Unicode subtable, format 12
    // before format 4.
    function fontCmap(v, at) {
        var n = v.getUint16(at + 2), best = null, i, o, pid, eid, fmt, rank;

        for (i = 0; i < n; i++) {
            pid = v.getUint16(at + 4 + 8 * i);
            eid = v.getUint16(at + 6 + 8 * i);
            o = at + v.getUint32(at + 8 + 8 * i);
            fmt = v.getUint16(o);
            rank = ((pid === 0) || ((pid === 3) && ((eid === 1) || (eid === 10)))) ? ((fmt === 12) ? 2 : ((fmt === 4) ? 1 : 0)) : 0;

            if (rank && (!best || (rank > best.rank))) {
                best = { o: o, rank: rank };
            }
        }

        if (!best) {
            throw new Error('font');
        }

        o = best.o;

        if (best.rank === 2) {
            return function (cp) {
                for (var g = 0, count = v.getUint32(o + 12), p; g < count; g++) {
                    p = o + 16 + 12 * g;

                    if ((cp >= v.getUint32(p)) && (cp <= v.getUint32(p + 4))) {
                        return v.getUint32(p + 8) + cp - v.getUint32(p);
                    }
                }

                return 0;
            };
        }

        return function (cp) {
            var seg = v.getUint16(o + 6), ends = o + 14, starts = ends + seg + 2, deltas = starts + seg, ranges = deltas + seg, s, start, ro, g;

            for (s = 0; (s < seg) && (cp <= 0xffff); s += 2) {
                if (cp <= v.getUint16(ends + s)) {
                    start = v.getUint16(starts + s);

                    if (cp < start) {
                        return 0;
                    }

                    ro = v.getUint16(ranges + s);

                    if (!ro) {
                        return (cp + v.getInt16(deltas + s)) & 0xffff;
                    }

                    g = v.getUint16(ranges + s + ro + 2 * (cp - start));

                    return g ? ((g + v.getInt16(deltas + s)) & 0xffff) : 0;
                }
            }

            return 0;
        };
    }

    // The kern table's horizontal format 0 pairs as { 'left,right': value }.
    function fontKernTable(v, at) {
        var out = {}, n = (v.getUint16(at) === 0) ? v.getUint16(at + 2) : 0, o = at + 4, i, p, count;

        for (i = 0; i < n; i++) {
            if (((v.getUint16(o + 4) >> 8) === 0) && (v.getUint16(o + 4) & 1)) {
                for (p = 0, count = v.getUint16(o + 6); p < count; p++) {
                    out[v.getUint16(o + 14 + 6 * p) + ',' + v.getUint16(o + 16 + 6 * p)] = v.getInt16(o + 18 + 6 * p);
                }
            }

            o += v.getUint16(o + 2);
        }

        return out;
    }

    // The pair adjustment subtables (lookup type 2, or 9 holding one) that
    // the kern feature uses, in lookup order.
    function fontGposPairs(v, at) {
        var feats = at + v.getUint16(at + 6), looks = at + v.getUint16(at + 8), used = [], out = [], i, j, fo, l, type, sub, so;

        for (i = 0; i < v.getUint16(feats); i++) {
            if (String.fromCharCode(v.getUint8(feats + 2 + 6 * i), v.getUint8(feats + 3 + 6 * i), v.getUint8(feats + 4 + 6 * i), v.getUint8(feats + 5 + 6 * i)) === 'kern') {
                fo = feats + v.getUint16(feats + 6 + 6 * i);

                for (j = 0; j < v.getUint16(fo + 2); j++) {
                    if (used.indexOf(v.getUint16(fo + 4 + 2 * j)) < 0) {
                        used.push(v.getUint16(fo + 4 + 2 * j));
                    }
                }
            }
        }

        used.sort(function (a, c) { return a - c; }).forEach(function (index) {
            l = looks + v.getUint16(looks + 2 + 2 * index);
            type = v.getUint16(l);

            for (sub = 0; sub < v.getUint16(l + 4); sub++) {
                so = l + v.getUint16(l + 6 + 2 * sub);

                if ((type === 9) && (v.getUint16(so + 2) === 2)) {
                    out.push(so + v.getUint32(so + 4));
                } else if (type === 2) {
                    out.push(so);
                }
            }
        });

        return out;
    }

    // A glyph's index in a coverage table, or -1.
    function fontCoverage(v, at, g) {
        var n = v.getUint16(at + 2), i, o;

        for (i = 0; i < n; i++) {
            if (v.getUint16(at) === 1) {
                if (v.getUint16(at + 4 + 2 * i) === g) {
                    return i;
                }
            } else {
                o = at + 4 + 6 * i;

                if ((g >= v.getUint16(o)) && (g <= v.getUint16(o + 2))) {
                    return v.getUint16(o + 4) + g - v.getUint16(o);
                }
            }
        }

        return -1;
    }

    // A glyph's class in a class definition table (0 when not listed).
    function fontClass(v, at, g) {
        var i, o;

        if (v.getUint16(at) === 1) {
            i = g - v.getUint16(at + 2);

            return ((i >= 0) && (i < v.getUint16(at + 4))) ? v.getUint16(at + 6 + 2 * i) : 0;
        }

        for (i = 0; i < v.getUint16(at + 2); i++) {
            o = at + 4 + 6 * i;

            if ((g >= v.getUint16(o)) && (g <= v.getUint16(o + 2))) {
                return v.getUint16(o + 4);
            }
        }

        return 0;
    }

    function bitCount(n) {
        for (var c = 0; n; n >>= 1) {
            c += n & 1;
        }

        return c;
    }

    // The advance change between glyphs a and b in font units: the first
    // pair subtable that holds the pair, else the kern table.
    function fontKerning(f, a, c) {
        var v = f.v, i, s, cov, vf1, size, adv, o, k, n;

        for (i = 0; i < f.pairs.length; i++) {
            s = f.pairs[i];
            cov = fontCoverage(v, s + v.getUint16(s + 2), a);

            if (cov < 0) {
                continue;
            }

            vf1 = v.getUint16(s + 4);
            size = 2 * (bitCount(vf1) + bitCount(v.getUint16(s + 6)));
            adv = (vf1 & 4) ? 2 * bitCount(vf1 & 3) : -1;

            if (v.getUint16(s) === 1) {
                o = s + v.getUint16(s + 10 + 2 * cov);

                for (k = 0, n = v.getUint16(o); k < n; k++) {
                    if (v.getUint16(o + 2 + k * (2 + size)) === c) {
                        return (adv < 0) ? 0 : v.getInt16(o + 4 + k * (2 + size) + adv);
                    }
                }
            } else if (v.getUint16(s) === 2) {
                k = fontClass(v, s + v.getUint16(s + 10), c);

                if (k < v.getUint16(s + 14)) {
                    o = s + 16 + (fontClass(v, s + v.getUint16(s + 8), a) * v.getUint16(s + 14) + k) * size;

                    return (adv < 0) ? 0 : v.getInt16(o + adv);
                }
            }
        }

        return f.kern[a + ',' + c] || 0;
    }

    function fontAdvance(f, g) {
        return f.v.getUint16(f.t.hmtx + 4 * Math.min(g, f.metrics - 1));
    }

    function fontGlyph(f, cp) {
        var g = f.cmap(cp);

        return (g > 0) && (g < f.count) ? g : 0;
    }

    // Contours as cubic knots in font units (y up): move, line, curve and
    // close, each closed contour ending on its first point.
    function knotPen() {
        var list = [], cur = null;
        var close = function () {
            if (cur && (cur.length > 1)) {
                var a = cur[0], z = cur[cur.length - 1];

                if ((Math.abs(a.x - z.x) < 1e-9) && (Math.abs(a.y - z.y) < 1e-9)) {
                    a.ix = z.ix;
                    a.iy = z.iy;
                    cur.pop();
                }

                if (cur.length > 1) {
                    list.push(cur);
                }
            }

            cur = null;
        };

        return {
            move: function (x, y) { close(); cur = [knot(x, y)]; },
            line: function (x, y) { cur.push(knot(x, y)); },
            curve: function (x1, y1, x2, y2, x, y) {
                var z = cur[cur.length - 1];

                z.ox = x1;
                z.oy = y1;
                cur.push({ x: x, y: y, ix: x2, iy: y2, ox: x, oy: y, s: false });
            },
            done: function () { close(); return list; }
        };
    }

    // A TrueType glyph's points per contour ({ x, y, on }), components
    // placed by their offsets and matrices.
    function ttPoints(f, g, depth) {
        var v = f.v, loca = f.t.loca, at = f.longLoca ? v.getUint32(loca + 4 * g) : 2 * v.getUint16(loca + 2 * g);
        var end = f.longLoca ? v.getUint32(loca + 4 * g + 4) : 2 * v.getUint16(loca + 2 * g + 2), o = f.t.glyf + at, nc, out = [];

        if ((end <= at) || (depth > 8)) {
            return out;
        }

        nc = v.getInt16(o);

        if (nc < 0) {
            var flags = 0x20, p = o + 10, comp, dx, dy, a, bb, c, d;

            while (flags & 0x20) {
                flags = v.getUint16(p);
                comp = v.getUint16(p + 2);
                p += 4;
                dx = (flags & 1) ? v.getInt16(p) : v.getInt8(p);
                dy = (flags & 1) ? v.getInt16(p + 2) : v.getInt8(p + 1);
                p += (flags & 1) ? 4 : 2;
                a = d = 1;
                bb = c = 0;

                if (flags & 8) {
                    a = d = v.getInt16(p) / 16384;
                    p += 2;
                } else if (flags & 0x40) {
                    a = v.getInt16(p) / 16384;
                    d = v.getInt16(p + 2) / 16384;
                    p += 4;
                } else if (flags & 0x80) {
                    a = v.getInt16(p) / 16384;
                    bb = v.getInt16(p + 2) / 16384;
                    c = v.getInt16(p + 4) / 16384;
                    d = v.getInt16(p + 6) / 16384;
                    p += 8;
                }

                // Point-matched placement (no x, y values) is read as no shift.
                if (!(flags & 2)) {
                    dx = dy = 0;
                }

                ttPoints(f, comp, depth + 1).forEach(function (contour) {
                    out.push(contour.map(function (q) { return { x: a * q.x + c * q.y + dx, y: bb * q.x + d * q.y + dy, on: q.on }; }));
                });
            }

            return out;
        }

        var ends = [], i, total, flag = [], fl, rep, x = 0, y = 0, pts = [], q = o + 10;

        for (i = 0; i < nc; i++) {
            ends.push(v.getUint16(q));
            q += 2;
        }

        total = nc ? ends[nc - 1] + 1 : 0;
        q += 2 + v.getUint16(q);

        while (flag.length < total) {
            fl = v.getUint8(q++);
            flag.push(fl);

            if (fl & 8) {
                for (rep = v.getUint8(q++); rep > 0; rep--) {
                    flag.push(fl);
                }
            }
        }

        for (i = 0; i < total; i++) {
            if (flag[i] & 2) {
                x += (flag[i] & 16) ? v.getUint8(q) : -v.getUint8(q);
                q += 1;
            } else if (!(flag[i] & 16)) {
                x += v.getInt16(q);
                q += 2;
            }

            pts.push({ x: x, on: !!(flag[i] & 1) });
        }

        for (i = 0; i < total; i++) {
            if (flag[i] & 4) {
                y += (flag[i] & 32) ? v.getUint8(q) : -v.getUint8(q);
                q += 1;
            } else if (!(flag[i] & 32)) {
                y += v.getInt16(q);
                q += 2;
            }

            pts[i].y = y;
        }

        for (i = 0, q = 0; i < nc; i++) {
            out.push(pts.slice(q, ends[i] + 1));
            q = ends[i] + 1;
        }

        return out;
    }

    // Quadratic contours as cubic knots: two curve points in a row have an
    // on-curve point between them.
    function ttContours(f, g) {
        var pen = knotPen();

        ttPoints(f, g, 0).forEach(function (pts) {
            var n = pts.length, s = -1, i, at, p, q, e, mid = function (a, c) { return { x: (a.x + c.x) / 2, y: (a.y + c.y) / 2, on: true }; };

            if (n < 2) {
                return;
            }

            for (i = 0; (i < n) && (s < 0); i++) {
                s = pts[i].on ? i : -1;
            }

            var ring = (s < 0) ? [mid(pts[0], pts[1])].concat(pts.slice(1), pts.slice(0, 1)) : pts.slice(s).concat(pts.slice(0, s));

            ring.push(ring[0]);
            at = ring[0];
            pen.move(at.x, at.y);

            for (i = 1; i < ring.length; i++) {
                p = ring[i];

                if (p.on) {
                    pen.line(p.x, p.y);
                    at = p;
                    continue;
                }

                q = ring[i + 1] || ring[0];
                e = q.on ? q : mid(p, q);

                if (q.on) {
                    i++;
                }

                pen.curve(at.x + 2 / 3 * (p.x - at.x), at.y + 2 / 3 * (p.y - at.y), e.x + 2 / 3 * (p.x - e.x), e.y + 2 / 3 * (p.y - e.y), e.x, e.y);
                at = e;
            }
        });

        return pen.done();
    }

    // A CFF INDEX: its items as [start, end] offsets and where it ends.
    function cffIndex(v, at) {
        var n = v.getUint16(at), size, base, items = [], i, off = function (k) {
            for (var r = 0, j = 0; j < size; j++) {
                r = r * 256 + v.getUint8(at + 3 + k * size + j);
            }

            return r;
        };

        if (!n) {
            return { items: items, end: at + 2 };
        }

        size = v.getUint8(at + 2);
        base = at + 2 + (n + 1) * size;

        for (i = 0; i < n; i++) {
            items.push([base + off(i), base + off(i + 1)]);
        }

        return { items: items, end: base + off(n) };
    }

    // A CFF DICT as { operator: [operands] } (12 x as 1200 + x).
    function cffDict(v, at, end) {
        var out = {}, ops = [], b, n;

        while (at < end) {
            b = v.getUint8(at++);

            if (b <= 21) {
                out[(b === 12) ? 1200 + v.getUint8(at++) : b] = ops;
                ops = [];
            } else if (b === 28) {
                ops.push(v.getInt16(at));
                at += 2;
            } else if (b === 29) {
                ops.push(v.getInt32(at));
                at += 4;
            } else if (b === 30) {
                // A real number: read past its nibbles.
                do {
                    n = v.getUint8(at++);
                } while (((n & 15) !== 15) && ((n >> 4) !== 15));
                ops.push(0);
            } else if (b >= 32 && b <= 246) {
                ops.push(b - 139);
            } else if (b >= 247 && b <= 250) {
                ops.push((b - 247) * 256 + v.getUint8(at++) + 108);
            } else if (b >= 251 && b <= 254) {
                ops.push(-(b - 251) * 256 - v.getUint8(at++) - 108);
            }
        }

        return out;
    }

    function cffBias(n) {
        return (n < 1240) ? 107 : ((n < 33900) ? 1131 : 32768);
    }

    function fontCff(v, at) {
        var names = cffIndex(v, at + v.getUint8(at + 2)), tops = cffIndex(v, names.end), strings = cffIndex(v, tops.end);
        var top = tops.items.length ? cffDict(v, tops.items[0][0], tops.items[0][1]) : {}, priv = top[18] || [0, 0], pd, subrs;

        if (top[1230] || !top[17]) {
            throw new Error('font');
        }

        pd = cffDict(v, at + priv[1], at + priv[1] + priv[0]);
        subrs = pd[19] ? cffIndex(v, at + priv[1] + pd[19][0]).items : [];

        return { glyphs: cffIndex(v, at + top[17][0]).items, gsubrs: cffIndex(v, strings.end).items, subrs: subrs };
    }

    // A Type 2 charstring run into knots; hints are skipped.
    function cffContours(f, g) {
        var v = f.v, c = f.cff, pen = knotPen(), s = [], stems = 0, width = false, x = 0, y = 0, open = false, done = false;
        var shift = function (odd) {
            if (!width) {
                width = true;

                if (odd) {
                    s.shift();
                }
            }
        };
        var moveTo = function (dx, dy) {
            x += dx;
            y += dy;
            pen.move(x, y);
            open = true;
        };
        var lineTo = function (dx, dy) {
            x += dx;
            y += dy;
            pen.line(x, y);
        };
        var curveTo = function (a, b, cc, d, e, h) {
            var x1 = x + a, y1 = y + b, x2 = x1 + cc, y2 = y1 + d;

            x = x2 + e;
            y = y2 + h;
            pen.curve(x1, y1, x2, y2, x, y);
        };
        var run = function (range, depth) {
            var p = range[0], b, i, op, horiz, five, last, list, bias, dx, dy, y0, x0;

            if (depth > 10) {
                return;
            }

            while ((p < range[1]) && !done) {
                b = v.getUint8(p++);

                if ((b >= 32) || (b === 28)) {
                    if (b === 28) {
                        s.push(v.getInt16(p));
                        p += 2;
                    } else if (b <= 246) {
                        s.push(b - 139);
                    } else if (b <= 250) {
                        s.push((b - 247) * 256 + v.getUint8(p++) + 108);
                    } else if (b <= 254) {
                        s.push(-(b - 251) * 256 - v.getUint8(p++) - 108);
                    } else {
                        s.push(v.getInt32(p) / 65536);
                        p += 4;
                    }
                    continue;
                }

                op = (b === 12) ? 1200 + v.getUint8(p++) : b;

                switch (op) {
                case 1: case 3: case 18: case 23:
                    shift(s.length % 2);
                    stems += s.length >> 1;
                    break;
                case 19: case 20:
                    shift(s.length % 2);
                    stems += s.length >> 1;
                    p += (stems + 7) >> 3;
                    break;
                case 21:
                    shift(s.length > 2);
                    moveTo(s[s.length - 2], s[s.length - 1]);
                    break;
                case 22:
                    shift(s.length > 1);
                    moveTo(s[s.length - 1], 0);
                    break;
                case 4:
                    shift(s.length > 1);
                    moveTo(0, s[s.length - 1]);
                    break;
                case 5:
                    for (i = 0; i + 1 < s.length; i += 2) {
                        lineTo(s[i], s[i + 1]);
                    }
                    break;
                case 6: case 7:
                    for (i = 0, horiz = (op === 6); i < s.length; i++, horiz = !horiz) {
                        lineTo(horiz ? s[i] : 0, horiz ? 0 : s[i]);
                    }
                    break;
                case 8: case 24:
                    for (i = 0; i + 6 <= s.length - ((op === 24) ? 2 : 0); i += 6) {
                        curveTo(s[i], s[i + 1], s[i + 2], s[i + 3], s[i + 4], s[i + 5]);
                    }

                    if (op === 24) {
                        lineTo(s[i], s[i + 1]);
                    }
                    break;
                case 25:
                    for (i = 0; i + 2 <= s.length - 6; i += 2) {
                        lineTo(s[i], s[i + 1]);
                    }
                    curveTo(s[i], s[i + 1], s[i + 2], s[i + 3], s[i + 4], s[i + 5]);
                    break;
                case 26: case 27:
                    i = 0;
                    dy = 0;

                    if (s.length % 2) {
                        dy = s[0];
                        i = 1;
                    }

                    for (; i + 3 < s.length; i += 4, dy = 0) {
                        if (op === 27) {
                            curveTo(s[i], dy, s[i + 1], s[i + 2], s[i + 3], 0);
                        } else {
                            curveTo(dy, s[i], s[i + 1], s[i + 2], 0, s[i + 3]);
                        }
                    }
                    break;
                case 30: case 31:
                    for (i = 0, horiz = (op === 31); i + 3 < s.length; horiz = !horiz) {
                        five = (s.length - i === 5);
                        last = five ? s[i + 4] : 0;

                        if (horiz) {
                            curveTo(s[i], 0, s[i + 1], s[i + 2], last, s[i + 3]);
                        } else {
                            curveTo(0, s[i], s[i + 1], s[i + 2], s[i + 3], last);
                        }

                        i += five ? 5 : 4;
                    }
                    break;
                case 10: case 29:
                    list = (op === 10) ? c.subrs : c.gsubrs;
                    bias = s.pop() + cffBias(list.length);

                    if (list[bias]) {
                        run(list[bias], depth + 1);
                    }
                    continue;
                case 11:
                    return;
                case 14:
                    shift(s.length % 2);
                    done = true;
                    break;
                case 1235:
                    curveTo(s[0], s[1], s[2], s[3], s[4], s[5]);
                    curveTo(s[6], s[7], s[8], s[9], s[10], s[11]);
                    break;
                case 1234:
                    y0 = y;
                    curveTo(s[0], 0, s[1], s[2], s[3], 0);
                    curveTo(s[4], 0, s[5], y0 - y, s[6], 0);
                    break;
                case 1236:
                    y0 = y;
                    curveTo(s[0], s[1], s[2], s[3], s[4], 0);
                    curveTo(s[5], 0, s[6], s[7], s[8], y0 - y - s[7]);
                    break;
                case 1237:
                    x0 = x;
                    y0 = y;
                    dx = s[0] + s[2] + s[4] + s[6] + s[8];
                    dy = s[1] + s[3] + s[5] + s[7] + s[9];
                    curveTo(s[0], s[1], s[2], s[3], s[4], s[5]);

                    if (Math.abs(dx) > Math.abs(dy)) {
                        curveTo(s[6], s[7], s[8], s[9], s[10], y0 - (y + s[7] + s[9]));
                    } else {
                        curveTo(s[6], s[7], s[8], s[9], x0 - (x + s[6] + s[8]), s[10]);
                    }
                    break;
                }

                s = [];
            }
        };

        if (c.glyphs[g]) {
            run(c.glyphs[g], 0);
        }

        return open ? pen.done() : [];
    }

    // A glyph's contours as knots in font units (y up).
    function fontContours(f, g) {
        return f.cff ? cffContours(f, g) : ttContours(f, g);
    }

    // Letters drawn by shaping their neighbours (Arabic, Syriac, Thaana,
    // N'Ko, the Indic scripts, Tibetan, Myanmar, Khmer, Mongolian): their
    // outlines need a shaper this reader does not have.
    function outlineNeedsShaping(text) {
        return /[؀-߿ऀ-෿ༀ-࿿က-႟ក-᢯ꡀ-꡿ﭐ-﷿ﹰ-﻿]/.test(String(text || ''));
    }

    // A text layer's letters as contours of knots in its box's frame (px,
    // 0, 0 its corner, y down) from font f, on the text tool's layout lay
    // (textLayout()): each line's baseline, its spaced characters' x as
    // laid out, else the font's advances and pair kerning from the aligned
    // side, a stretch read from the right turned as the layout turns it
    // (textTurned()). A bracket in such a stretch takes the glyph of the one
    // it faces. missing lists the characters the font does not have.
    function outlineText(f, l, lay) {
        var facing = { '(': ')', ')': '(', '[': ']', ']': '[', '{': '}', '}': '{', '<': '>', '>': '<', '\u00ab': '\u00bb', '\u00bb': '\u00ab', '\u2039': '\u203a', '\u203a': '\u2039' };
        var k = lay.size / f.upm, contours = [], missing = [], inner = lay.w - 2 * lay.pad;

        lay.lines.forEach(function (line) {
            var chars = Array.from(line.text || ''), runs = textRtlRuns(chars), gids, xs = [], at = 0, free;

            gids = chars.map(function (ch, i) {
                var turned = facing.hasOwnProperty(ch) && runs.some(function (run) { return (i >= run[0]) && (i < run[1]); });

                return fontGlyph(f, (turned ? facing[ch] : ch).codePointAt(0));
            });
            gids.forEach(function (g, i) {
                var w = fontAdvance(f, g) * k;

                xs.push({ c: chars[i], x: at, w: w });
                at += w + ((i + 1 < gids.length) ? fontKerning(f, g, gids[i + 1]) * k : 0);
            });
            free = inner - at;
            textTurned(xs, line.text || '');

            gids.forEach(function (g, i) {
                var x0 = line.chars ? line.x + line.chars[i][1] : lay.pad + ((l.align === 'center') ? free / 2 : ((l.align === 'right') ? free : 0)) + xs[i].x;

                if (!g && /\S/.test(chars[i])) {
                    missing.push(chars[i]);
                    return;
                }

                fontContours(f, g).forEach(function (ks) {
                    contours.push(moveKnots(ks, function (px, py) { return [x0 + px * k, line.base - py * k]; }));
                });
            });
        });

        return { contours: contours, missing: missing };
    }

    // The fields of the path layer that takes a text's place: its box
    // fitted to the letters (the text's angle kept), the first contour as
    // its knots and the rest as subs; closed and filled in the text's
    // colour; the outline as a stroke under the fill (ink), the shadow as
    // the text's in px, its soft edge and inner light the same lengths.
    function outlineLayer(l, contours) {
        var fx = textEffects(l), stub = { x: l.x, y: l.y, w: l.w, h: l.h, rot: l.rot || 0, closed: true };
        var fit = refitPath(stub, contours[0], contours.slice(1).map(function (ks) { return { knots: ks, closed: true }; }));
        var out = {
            type: 'path', x: fit.x, y: fit.y, w: fit.w, h: fit.h, rot: l.rot || 0, opacity: (l.opacity === undefined) ? 1 : l.opacity,
            knots: fit.knots, subs: fit.subs || [], closed: true, fill: 'solid', color: l.color || '#000000', stroke: 0, dash: 'solid'
        };

        if (fx.outline) {
            out.stroke = fx.outline.width * 2;
            out.ink = fx.outline.color;
        }

        if (fx.shadow && !l.bg) {
            out.shadow = fx.shadow;
        }

        return lightOnto(out, l);
    }

    var OUTLINE = {
        fontRead: fontRead, fontGlyph: fontGlyph, fontAdvance: fontAdvance, fontKerning: fontKerning, fontContours: fontContours,
        outlineNeedsShaping: outlineNeedsShaping, outlineText: outlineText, outlineLayer: outlineLayer
    };

    // -- shape builder (pg_image_editor_builder.js) --

    // Closed shapes and paths combined as areas: their outlines are
    // flattened to polygons (FLAT_TOL px from the curve), the polygons
    // clipped with the Martinez-Rueda sweep, and the rings that come out
    // fitted to curves again (FIT_TOL px). A result's holes wind against
    // its outer rings, so the nonzero and even-odd rules fill it alike.

    var FLAT_TOL = 0.25, FIT_TOL = 0.5, GRID = 1024;

    // The polygon of one cubic segment from a to b (its end point onward),
    // split until each piece lies within tol of its chord.
    function flattenSegment(a, b, tol, out) {
        var walk = function (p0, p1, p2, p3, depth) {
            var dx = p3[0] - p0[0], dy = p3[1] - p0[1], len = Math.hypot(dx, dy) || 1e-9;
            var d1 = Math.abs((p1[0] - p3[0]) * dy - (p1[1] - p3[1]) * dx) / len, d2 = Math.abs((p2[0] - p3[0]) * dy - (p2[1] - p3[1]) * dx) / len;

            if ((depth > 16) || (d1 + d2 <= tol)) {
                out.push(p3);
                return;
            }

            var m = function (u, v) { return [(u[0] + v[0]) / 2, (u[1] + v[1]) / 2]; };
            var q0 = m(p0, p1), q1 = m(p1, p2), q2 = m(p2, p3), r0 = m(q0, q1), r1 = m(q1, q2), s = m(r0, r1);

            walk(p0, q0, r0, s, depth + 1);
            walk(s, r1, q2, p3, depth + 1);
        };

        walk([a.x, a.y], [a.ox, a.oy], [b.ix, b.iy], [b.x, b.y], 0);
    }

    // A closed contour's polygon (knots in any frame), on the GRID, its
    // repeated points dropped.
    function flattenRing(knots, tol) {
        var pts = knots.length ? [[knots[0].x, knots[0].y]] : [], out = [];

        segments(knots, true).forEach(function (s) { flattenSegment(s[0], s[1], tol || FLAT_TOL, pts); });
        pts.forEach(function (p) {
            var q = [Math.round(p[0] * GRID) / GRID, Math.round(p[1] * GRID) / GRID], last = out[out.length - 1];

            if (!last || (last[0] !== q[0]) || (last[1] !== q[1])) {
                out.push(q);
            }
        });

        if ((out.length > 1) && (out[0][0] === out[out.length - 1][0]) && (out[0][1] === out[out.length - 1][1])) {
            out.pop();
        }

        return out;
    }

    // A closed shape's or path's contours as polygons in the rotated space,
    // or null for a layer that is not a closed area.
    function layerRings(l) {
        if (!l || !isClosed(l) || (l.type === 'pen')) {
            return null;
        }

        // A warped or pinned layer: the contours it draws, not its knots.
        if (warpOn(l) || puppetOn(l)) {
            var bent = warpContours(l).filter(function (c) { return c.closed && (c.pts.length > 2); }).map(function (c) {
                return c.pts.map(function (q) { return drawnPoint(l, q[0], q[1]); });
            });

            return bent.length ? bent : null;
        }

        var kc = (l.type === 'path') ? [{ knots: pathKnots(l), closed: true }].concat(subKnots(l)) : [shapeKnots(l)];
        var rings = kc.filter(function (c) { return c.closed && (c.knots.length > 2); }).map(function (c) {
            return flattenRing(moveKnots(c.knots, function (u, v) { return drawnPoint(l, u, v); }), FLAT_TOL);
        }).filter(function (r) { return r.length > 2; });

        return rings.length ? rings : null;
    }

    function ringArea(r) {
        var a = 0, i, j;

        for (i = 0, j = r.length - 1; i < r.length; j = i++) {
            a += (r[j][0] - r[i][0]) * (r[j][1] + r[i][1]);
        }

        return a / 2;
    }

    // The area of rings wound as clipRings() gives them.
    function ringsArea(rings) {
        return rings.reduce(function (s, r) { return s + ringArea(r); }, 0);
    }

    // ---- the Martinez-Rueda sweep ----

    var EV_NORMAL = 0, EV_NONE = 1, EV_SAME = 2, EV_DIFF = 3, evId = 0;

    function sweepEvent(p, left, other, subject) {
        return { p: p, left: left, other: other, subject: subject, type: EV_NORMAL, inOut: false, otherInOut: false, inResult: false, id: ++evId, ring: 0 };
    }

    function samePoint(a, b) {
        return (a[0] === b[0]) && (a[1] === b[1]);
    }

    function signedArea(p0, p1, p2) {
        return (p0[0] - p2[0]) * (p1[1] - p2[1]) - (p1[0] - p2[0]) * (p0[1] - p2[1]);
    }

    function evBelow(e, p) {
        return e.left ? (signedArea(e.p, e.other.p, p) > 0) : (signedArea(e.other.p, e.p, p) > 0);
    }

    function evVertical(e) {
        return e.p[0] === e.other.p[0];
    }

    // The queue's order: left to right, bottom to top, a right end before a
    // left one, the lower segment first.
    function compareEvents(a, b) {
        var p = a.p, q = b.p;

        if (p[0] !== q[0]) {
            return (p[0] > q[0]) ? 1 : -1;
        }

        if (p[1] !== q[1]) {
            return (p[1] > q[1]) ? 1 : -1;
        }

        if (a.left !== b.left) {
            return a.left ? 1 : -1;
        }

        if (signedArea(p, a.other.p, b.other.p) !== 0) {
            return evBelow(a, b.other.p) ? -1 : 1;
        }

        if (a.subject !== b.subject) {
            return (!a.subject && b.subject) ? 1 : -1;
        }

        return (a.id > b.id) ? 1 : -1;
    }

    // The sweep line's order of two left events: the lower segment first.
    function compareSegments(a, b) {
        if (a === b) {
            return 0;
        }

        if ((signedArea(a.p, a.other.p, b.p) !== 0) || (signedArea(a.p, a.other.p, b.other.p) !== 0)) {
            if (samePoint(a.p, b.p)) {
                return evBelow(a, b.other.p) ? -1 : 1;
            }

            if (a.p[0] === b.p[0]) {
                return (a.p[1] < b.p[1]) ? -1 : 1;
            }

            if (compareEvents(a, b) === 1) {
                return evBelow(b, a.p) ? 1 : -1;
            }

            return evBelow(a, b.p) ? -1 : 1;
        }

        if (a.subject !== b.subject) {
            return a.subject ? -1 : 1;
        }

        if (samePoint(a.p, b.p) && samePoint(a.other.p, b.other.p)) {
            return (a.id > b.id) ? 1 : -1;
        }

        return (compareEvents(a, b) === 1) ? 1 : -1;
    }

    // A binary heap of events, the first by compareEvents() on top.
    function eventQueue() {
        var h = [];

        return {
            size: function () { return h.length; },
            push: function (e) {
                var i = h.push(e) - 1, up;

                while (i > 0 && compareEvents(h[i], h[up = (i - 1) >> 1]) < 0) {
                    h[i] = h[up];
                    h[up] = e;
                    i = up;
                }
            },
            pop: function () {
                var top = h[0], last = h.pop(), i = 0, n = h.length, l, r, m;

                if (n) {
                    h[0] = last;

                    for (;;) {
                        l = 2 * i + 1;
                        r = l + 1;
                        m = i;

                        if ((l < n) && (compareEvents(h[l], h[m]) < 0)) { m = l; }
                        if ((r < n) && (compareEvents(h[r], h[m]) < 0)) { m = r; }
                        if (m === i) { break; }

                        h[i] = h[m];
                        h[m] = last;
                        i = m;
                    }
                }

                return top;
            }
        };
    }

    // Points closer than WELD px are one point: the same corner reached by
    // two cuts in other runs differs in its last digits.
    var WELD = 1e-5;

    // b's points moved onto a's within WELD.
    function weldRings(a, b) {
        var cells = {}, cell = function (v) { return Math.floor(v / WELD); };

        a.forEach(function (r) {
            r.forEach(function (p) { cells[cell(p[0]) + ',' + cell(p[1])] = p; });
        });

        return b.map(function (r) {
            return r.map(function (p) {
                for (var dx = -1; dx <= 1; dx++) {
                    for (var dy = -1; dy <= 1; dy++) {
                        var q = cells[(cell(p[0]) + dx) + ',' + (cell(p[1]) + dy)];

                        if (q && (Math.abs(q[0] - p[0]) <= WELD) && (Math.abs(q[1] - p[1]) <= WELD)) {
                            return q;
                        }
                    }
                }

                return p;
            });
        });
    }

    // A crossing on a fine binary grid, so the same crossing found again
    // from other pieces of the same edges is the same point.
    function onGrid(p) {
        return [Math.round(p[0] * 1048576) / 1048576, Math.round(p[1] * 1048576) / 1048576];
    }

    // Where segments a1-a2 and b1-b2 meet: no point, one, or the two ends
    // of their overlap. A point near an end is that end.
    function segmentCross(a1, a2, b1, b2) {
        var va = [a2[0] - a1[0], a2[1] - a1[1]], vb = [b2[0] - b1[0], b2[1] - b1[1]], e = [b1[0] - a1[0], b1[1] - a1[1]];
        var kross = va[0] * vb[1] - va[1] * vb[0], la = va[0] * va[0] + va[1] * va[1], lb = vb[0] * vb[0] + vb[1] * vb[1], s, t, at;
        var snap = function (p) {
            var ends = [a1, a2, b1, b2], i;

            for (i = 0; i < 4; i++) {
                if (Math.abs(p[0] - ends[i][0]) < WELD && Math.abs(p[1] - ends[i][1]) < WELD) {
                    return ends[i];
                }
            }

            return p;
        };

        if (kross * kross > 1e-10 * la * lb) {
            s = (e[0] * vb[1] - e[1] * vb[0]) / kross;
            t = (e[0] * va[1] - e[1] * va[0]) / kross;

            if ((s < 0) || (s > 1) || (t < 0) || (t > 1)) {
                return [];
            }

            return [snap((s === 0) ? a1 : ((s === 1) ? a2 : ((t === 0) ? b1 : ((t === 1) ? b2 : onGrid([a1[0] + s * va[0], a1[1] + s * va[1]])))))];
        }

        kross = e[0] * va[1] - e[1] * va[0];

        if (kross * kross > 1e-10 * la * (e[0] * e[0] + e[1] * e[1])) {
            return [];
        }

        s = (va[0] * e[0] + va[1] * e[1]) / la;
        t = s + (va[0] * vb[0] + va[1] * vb[1]) / la;
        at = function (v) { return snap((v <= 0) ? a1 : ((v >= 1) ? a2 : onGrid([a1[0] + v * va[0], a1[1] + v * va[1]]))); };

        if ((Math.min(s, t) > 1) || (Math.max(s, t) < 0)) {
            return [];
        }

        if ((Math.min(s, t) === 1) || (Math.max(s, t) === 0)) {
            return [at(Math.min(s, t))];
        }

        return [at(Math.min(s, t)), at(Math.max(s, t))];
    }

    // Splits the segment of left event e at p: two segments, four events.
    function divideSegment(e, p, queue) {
        var r = sweepEvent(p, false, e, e.subject), l = sweepEvent(p, true, e.other, e.subject);

        r.ring = l.ring = e.ring;

        if (compareEvents(l, e.other) > 0) {
            e.other.left = true;
            l.left = false;
        }

        e.other.other = l;
        e.other = r;
        queue.push(l);
        queue.push(r);
    }

    // Splits two neighbours on the sweep line where they cross; 2 when
    // they share their left part (their types are set).
    function crossEvents(a, b, queue) {
        var x = segmentCross(a.p, a.other.p, b.p, b.other.p), ev = [], leftSame = false, rightSame = false;

        if (!x.length || ((x.length === 1) && (samePoint(a.p, b.p) || samePoint(a.other.p, b.other.p)))) {
            return 0;
        }

        if ((x.length === 2) && (a.subject === b.subject)) {
            return 0;
        }

        if (x.length === 1) {
            if (!samePoint(a.p, x[0]) && !samePoint(a.other.p, x[0])) {
                divideSegment(a, x[0], queue);
            }

            if (!samePoint(b.p, x[0]) && !samePoint(b.other.p, x[0])) {
                divideSegment(b, x[0], queue);
            }

            return 1;
        }

        if (samePoint(a.p, b.p)) {
            leftSame = true;
        } else {
            ev.push.apply(ev, (compareEvents(a, b) === 1) ? [b, a] : [a, b]);
        }

        if (samePoint(a.other.p, b.other.p)) {
            rightSame = true;
        } else {
            ev.push.apply(ev, (compareEvents(a.other, b.other) === 1) ? [b.other, a.other] : [a.other, b.other]);
        }

        if (leftSame) {
            b.type = EV_NONE;
            a.type = (b.inOut === a.inOut) ? EV_SAME : EV_DIFF;

            if (!rightSame) {
                divideSegment(ev[1].other, ev[0].p, queue);
            }

            return 2;
        }

        if (rightSame) {
            divideSegment(ev[0], ev[1].p, queue);
            return 3;
        }

        if (ev[0] !== ev[3].other) {
            divideSegment(ev[0], ev[1].p, queue);
            divideSegment(ev[1], ev[2].p, queue);
            return 3;
        }

        divideSegment(ev[0], ev[1].p, queue);
        divideSegment(ev[3].other, ev[2].p, queue);

        return 3;
    }

    function evInResult(e, op) {
        if (e.type === EV_NONE) {
            return false;
        }

        if (e.type === EV_SAME) {
            return (op === 'intersect') || (op === 'union');
        }

        if (e.type === EV_DIFF) {
            return op === 'difference';
        }

        if (op === 'intersect') {
            return !e.otherInOut;
        }

        if (op === 'union') {
            return e.otherInOut;
        }

        return (op === 'difference') ? (e.subject ? e.otherInOut : !e.otherInOut) : true;
    }

    // Whether the sweep enters or leaves each polygon along e, from the
    // segment below it.
    function evFields(e, prev, op) {
        if (!prev) {
            e.inOut = false;
            e.otherInOut = true;
        } else if (e.subject === prev.subject) {
            e.inOut = !prev.inOut;
            e.otherInOut = prev.otherInOut;
        } else {
            e.inOut = !prev.otherInOut;
            e.otherInOut = evVertical(prev) ? !prev.inOut : prev.inOut;
        }

        e.inResult = evInResult(e, op);
    }

    function ringsBox(rings) {
        var b = [Infinity, Infinity, -Infinity, -Infinity];

        rings.forEach(function (r) {
            r.forEach(function (p) {
                b = [Math.min(b[0], p[0]), Math.min(b[1], p[1]), Math.max(b[2], p[0]), Math.max(b[3], p[1])];
            });
        });

        return b;
    }

    // The rings (polygons in one frame, even-odd) of a and b combined: op is
    // union, intersect, difference (a without b) or xor. The result's rings
    // are simple, outer ones of positive ringArea(), holes negative.
    function clipRings(a, b, op) {
        var ba = ringsBox(a), bb = ringsBox(b), queue = eventQueue(), line = [], done = [], e, i, prev, next;

        b = weldRings(a, b);

        if (!a.length || !b.length || (ba[0] > bb[2]) || (bb[0] > ba[2]) || (ba[1] > bb[3]) || (bb[1] > ba[3])) {
            return nestRings((op === 'intersect') ? [] : ((op === 'difference') ? a : a.concat(b)));
        }

        [a, b].forEach(function (rings, which) {
            rings.forEach(function (r, ri) {
                r.forEach(function (p, pi) {
                    var q = r[(pi + 1) % r.length], e1, e2;

                    if (samePoint(p, q)) {
                        return;
                    }

                    e1 = sweepEvent(p, false, null, !which);
                    e2 = sweepEvent(q, false, e1, !which);
                    e1.other = e2;
                    e1.ring = e2.ring = which * 1e6 + ri + 1;
                    (compareEvents(e1, e2) > 0 ? e2 : e1).left = true;
                    queue.push(e1);
                    queue.push(e2);
                });
            });
        });

        var find = function (ev) {
            var lo = 0, hi = line.length;

            while (lo < hi) {
                var mid = (lo + hi) >> 1;

                if (compareSegments(line[mid], ev) < 0) {
                    lo = mid + 1;
                } else {
                    hi = mid;
                }
            }

            return lo;
        };

        while (queue.size()) {
            e = queue.pop();
            done.push(e);

            if (e.left) {
                i = find(e);
                line.splice(i, 0, e);
                prev = line[i - 1] || null;
                next = line[i + 1] || null;
                evFields(e, prev, op);

                if (next && (crossEvents(e, next, queue) === 2)) {
                    evFields(e, prev, op);
                    evFields(next, e, op);
                }

                if (prev && (crossEvents(prev, e, queue) === 2)) {
                    evFields(prev, line[line.indexOf(prev) - 1] || null, op);
                    evFields(e, prev, op);
                }
            } else {
                e = e.other;
                i = line.indexOf(e);

                if (i >= 0) {
                    prev = line[i - 1];
                    next = line[i + 1];
                    line.splice(i, 1);

                    if (prev && next) {
                        crossEvents(prev, next, queue);
                    }
                }
            }
        }

        return nestRings(joinEdges(done.filter(function (ev) { return ev.left && ev.inResult; })));
    }

    // The result's edges (left events) joined into rings, split where a
    // ring meets itself.
    function joinEdges(edges) {
        var at = {}, used = [], rings = [], key = function (p) { return p[0] + ',' + p[1]; };

        edges.forEach(function (ev, n) {
            [ev.p, ev.other.p].forEach(function (p) { (at[key(p)] = at[key(p)] || []).push(n); });
        });

        edges.forEach(function (ev, n) {
            if (used[n]) {
                return;
            }

            var ring = [ev.p], from = ev.p, to = ev.other.p, cur = n, guard = edges.length + 1;

            used[n] = true;

            while (!samePoint(to, ring[0]) && guard--) {
                var din = Math.atan2(to[1] - from[1], to[0] - from[0]), best = -1, bestTurn = Infinity;

                at[key(to)].forEach(function (m) {
                    if (used[m] || (m === cur)) {
                        return;
                    }

                    var o = samePoint(edges[m].p, to) ? edges[m].other.p : edges[m].p, turn = Math.atan2(o[1] - to[1], o[0] - to[0]) - din;

                    while (turn <= -Math.PI) { turn += 2 * Math.PI; }
                    while (turn > Math.PI) { turn -= 2 * Math.PI; }

                    if (turn < bestTurn) {
                        bestTurn = turn;
                        best = m;
                    }
                });

                if (best < 0) {
                    break;
                }

                used[best] = true;
                ring.push(to);
                from = to;
                to = samePoint(edges[best].p, to) ? edges[best].other.p : edges[best].p;
                cur = best;
            }

            splitRing(ring).forEach(function (r) { rings.push(r); });
        });

        return rings;
    }

    // A ring that passes a point twice (rings touching there) as simple
    // rings, one per loop.
    function splitRing(ring) {
        var out = [], seen = {}, stack = [], i;

        for (i = 0; i < ring.length; i++) {
            var key = ring[i][0] + ',' + ring[i][1];

            if (seen.hasOwnProperty(key)) {
                var loop = stack.splice(seen[key]);

                loop.forEach(function (p) { delete seen[p[0] + ',' + p[1]]; });

                if (loop.length > 2) {
                    out.push(loop);
                }
            }

            seen[key] = stack.length;
            stack.push(ring[i]);
        }

        if (stack.length > 2) {
            out.push(stack);
        }

        return out;
    }

    // Rings wound by depth: one inside an even number of others winds
    // positive (an outer ring), the rest negative (holes). Slivers under
    // half a pixel go.
    function nestRings(rings) {
        rings = rings.filter(function (r) { return (r.length > 2) && (Math.abs(ringArea(r)) >= 0.5); });

        return rings.map(function (r) {
            var p = [(r[0][0] + r[1][0]) / 2, (r[0][1] + r[1][1]) / 2], depth = 0, a = ringArea(r);

            rings.forEach(function (o) {
                if ((o !== r) && inside(p, o)) {
                    depth++;
                }
            });

            return ((a > 0) === !(depth % 2)) ? r : r.slice().reverse();
        });
    }

    // Rings split into islands: each outer ring with the holes straight
    // inside it.
    function ringIslands(rings) {
        var outers = rings.filter(function (r) { return ringArea(r) > 0; }), out = outers.map(function (r) { return [r]; });

        rings.forEach(function (h) {
            if (ringArea(h) > 0) {
                return;
            }

            var best = -1, bestArea = Infinity, p = [(h[0][0] + h[1][0]) / 2, (h[0][1] + h[1][1]) / 2];

            outers.forEach(function (o, i) {
                if (inside(p, o) && (ringArea(o) < bestArea)) {
                    best = i;
                    bestArea = ringArea(o);
                }
            });

            if (best >= 0) {
                out[best].push(h);
            }
        });

        return out;
    }

    // Whether p lies in the area of rings (even-odd).
    function insideRings(p, rings) {
        return rings.reduce(function (n, r) { return n + (inside(p, r) ? 1 : 0); }, 0) % 2 === 1;
    }

    // ---- the operations ----

    // items [{ id, rings }] bottom to top combined by op: unite, minusFront
    // (the bottom one without the rest), intersect, exclude, divide. Gives
    // [{ id, rings }]: the layer whose style each result takes (the top
    // one; the bottom one for minusFront; for divide each piece's top
    // cover) and its rings; [] when nothing is left.
    function pathfinder(op, items) {
        var top = items[items.length - 1], fold = function (kind, list) {
            return list.slice(1).reduce(function (acc, it) { return clipRings(acc, it.rings, kind); }, nestRings(list[0].rings));
        };
        var rings;

        if (items.length < 2) {
            return [];
        }

        if (op === 'divide') {
            return builderRegions(items).map(function (r) { return { id: r.id, rings: r.rings }; });
        }

        if (op === 'minusFront') {
            rings = clipRings(nestRings(items[0].rings), fold('union', items.slice(1)), 'difference');
            return rings.length ? [{ id: items[0].id, rings: rings }] : [];
        }

        rings = fold({ unite: 'union', intersect: 'intersect', exclude: 'xor' }[op] || 'union', items);

        return rings.length ? [{ id: top.id, rings: rings }] : [];
    }

    // The pieces the items' outlines cut each other into: [{ rings,
    // members (ids covering it, bottom to top), id (the top member) }], one
    // per island. Each piece is the overlap of its members less the other
    // items, cut from the items' own outlines (pieces cut from pieces share
    // edges, which the sweep takes less exactly).
    function builderRegions(items) {
        var out = [], own = items.map(function (it) { return nestRings(it.rings); });
        var visit = function (last, members, area) {
            var rest = area;

            items.forEach(function (it, j) {
                if (rest.length && (members.indexOf(j) < 0)) {
                    rest = clipRings(rest, own[j], 'difference');
                }
            });

            ringIslands(rest).forEach(function (rings) {
                var ids = members.map(function (j) { return items[j].id; });

                out.push({ rings: rings, members: ids, id: ids[ids.length - 1] });
            });

            for (var j = last + 1; j < items.length; j++) {
                var both = clipRings(area, own[j], 'intersect');

                if (both.length) {
                    visit(j, members.concat([j]), both);
                }
            }
        };

        own.forEach(function (rings, i) { visit(i, [i], rings); });

        return out;
    }

    // The index of the region under p, or -1.
    function regionAt(regions, p) {
        for (var i = 0; i < regions.length; i++) {
            if (insideRings(p, regions[i].rings)) {
                return i;
            }
        }

        return -1;
    }

    // A shape builder drag over regions: the regions touched (indexes)
    // merged into one piece in the style of the first, or dropped with
    // remove. Gives the ids of the layers it changes (every member of a
    // touched region) and their pieces [{ id, rings }]: the merged one, and
    // the untouched regions that one of them covers, each in the style of
    // its top member among them.
    function builderMerge(regions, touched, remove) {
        var hit = {}, ids = [], pieces = [], merged = [];

        if (!touched.length) {
            return { ids: [], pieces: [] };
        }

        touched.forEach(function (i) {
            hit[i] = true;
            regions[i].members.forEach(function (id) {
                if (ids.indexOf(id) < 0) {
                    ids.push(id);
                }
            });
        });

        if (!remove) {
            merged = touched.reduce(function (acc, i) { return acc.length ? clipRings(acc, regions[i].rings, 'union') : nestRings(regions[i].rings); }, []);
        }

        regions.forEach(function (r, i) {
            var own = r.members.filter(function (id) { return ids.indexOf(id) >= 0; });

            if (!hit[i] && own.length) {
                pieces.push({ id: own[own.length - 1], rings: r.rings });
            }
        });

        if (merged.length) {
            pieces.unshift({ id: regions[touched[0]].id, rings: merged });
        }

        return { ids: ids, pieces: pieces };
    }

    // A shape builder click, merging (one region touched): the shapes
    // stacked over that region (items [{ id, rings }] bottom to top) united
    // whole in the style of the top one, as builderMerge() gives it; nothing
    // for a region of one shape, which a click leaves as it is.
    function builderStack(items, region) {
        var stack = region ? items.filter(function (it) { return region.members.indexOf(it.id) >= 0; }) : [];

        if (stack.length < 2) {
            return { ids: [], pieces: [] };
        }

        return { ids: stack.map(function (it) { return it.id; }), pieces: pathfinder('unite', stack) };
    }

    // ---- back to curves ----

    // A closed polygon's knots: straight runs between corners (turns over
    // CORNER radians) stay lines, curved runs are fitted with cubic
    // segments (within FIT_TOL); only the corners are sharp knots.
    var CORNER = 0.6;

    function ringKnots(ring) {
        var n = ring.length, starts = [], beziers = [], sharp = {}, dir = function (a, b) { return Math.atan2(b[1] - a[1], b[0] - a[0]); }, i, k;

        for (i = 0; i < n; i++) {
            var turn = dir(ring[i], ring[(i + 1) % n]) - dir(ring[(i + n - 1) % n], ring[i]);

            while (turn <= -Math.PI) { turn += 2 * Math.PI; }
            while (turn > Math.PI) { turn -= 2 * Math.PI; }

            if (Math.abs(turn) > CORNER) {
                starts.push(i);
            }
        }

        var round = !starts.length;

        for (k = 0; k < (round ? 1 : starts.length); k++) {
            var from = round ? 0 : starts[k], to = round ? 0 : starts[(k + 1) % starts.length], run = [ring[from]];

            for (i = (from + 1) % n; ; i = (i + 1) % n) {
                run.push(ring[i]);

                if (i === to) {
                    break;
                }
            }

            sharp[beziers.length] = !round;

            if (straightRun(run)) {
                beziers.push([run[0], run[0], run[run.length - 1], run[run.length - 1]]);
            } else if (round) {
                fitCubic(run, 0, run.length - 1, unit(ring[1], ring[n - 1]), unit(ring[n - 1], ring[1]), beziers);
            } else {
                fitCubic(run, 0, run.length - 1, unit(run[1], run[0]), unit(run[run.length - 2], run[run.length - 1]), beziers);
            }
        }

        return beziers.map(function (bz, j) {
            var before = beziers[(j + beziers.length - 1) % beziers.length];

            return { x: bz[0][0], y: bz[0][1], ix: before[2][0], iy: before[2][1], ox: bz[1][0], oy: bz[1][1], s: !sharp[j] };
        });
    }

    function straightRun(run) {
        var a = run[0], b = run[run.length - 1];

        return run.every(function (p) { return segmentDistance(p, a, b) <= FLAT_TOL; });
    }

    function unit(a, b) {
        var dx = a[0] - b[0], dy = a[1] - b[1], d = Math.hypot(dx, dy) || 1;

        return [dx / d, dy / d];
    }

    // Schneider's least-squares fit of cubic segments to pts[first..last]
    // with the end tangents t1 (out of the first point) and t2 (into the
    // last, pointing back); pushes [p0, c1, c2, p3] onto out.
    function fitCubic(pts, first, last, t1, t2, out) {
        var count = last - first + 1, u, bz, err, i, it;

        if (count === 2) {
            var d = Math.hypot(pts[last][0] - pts[first][0], pts[last][1] - pts[first][1]) / 3;

            out.push([pts[first], [pts[first][0] + t1[0] * d, pts[first][1] + t1[1] * d], [pts[last][0] + t2[0] * d, pts[last][1] + t2[1] * d], pts[last]]);
            return;
        }

        u = [0];

        for (i = first + 1; i <= last; i++) {
            u.push(u[u.length - 1] + Math.hypot(pts[i][0] - pts[i - 1][0], pts[i][1] - pts[i - 1][1]));
        }

        u = u.map(function (v) { return v / (u[u.length - 1] || 1); });

        for (it = 0; it < 6; it++) {
            bz = fitBezier(pts, first, last, u, t1, t2);
            err = fitError(pts, first, last, bz, u);

            if (err.max <= FIT_TOL) {
                out.push(bz);
                return;
            }

            if (err.max > FIT_TOL * 16) {
                break;
            }

            u = u.map(function (v, j) { return newtonRoot(bz, pts[first + j], v); });
        }

        var split = Math.min(Math.max(err.at, first + 1), last - 1), tc = unit(pts[split - 1], pts[split + 1]);

        fitCubic(pts, first, split, t1, tc, out);
        fitCubic(pts, split, last, [-tc[0], -tc[1]], t2, out);
    }

    function bezierAt(bz, t) {
        var m = 1 - t;

        return [m * m * m * bz[0][0] + 3 * m * m * t * bz[1][0] + 3 * m * t * t * bz[2][0] + t * t * t * bz[3][0],
            m * m * m * bz[0][1] + 3 * m * m * t * bz[1][1] + 3 * m * t * t * bz[2][1] + t * t * t * bz[3][1]];
    }

    function fitBezier(pts, first, last, u, t1, t2) {
        var p0 = pts[first], p3 = pts[last], c = [[0, 0], [0, 0]], x = [0, 0], i;

        for (i = 0; i < u.length; i++) {
            var t = u[i], m = 1 - t, b1 = 3 * t * m * m, b2 = 3 * t * t * m, a1 = [t1[0] * b1, t1[1] * b1], a2 = [t2[0] * b2, t2[1] * b2];
            var b0 = m * m * m + b1, b3 = b2 + t * t * t, q = pts[first + i];
            var tmp = [q[0] - (p0[0] * b0 + p3[0] * b3), q[1] - (p0[1] * b0 + p3[1] * b3)];

            c[0][0] += a1[0] * a1[0] + a1[1] * a1[1];
            c[0][1] += a1[0] * a2[0] + a1[1] * a2[1];
            c[1][1] += a2[0] * a2[0] + a2[1] * a2[1];
            x[0] += a1[0] * tmp[0] + a1[1] * tmp[1];
            x[1] += a2[0] * tmp[0] + a2[1] * tmp[1];
        }

        c[1][0] = c[0][1];

        var det = c[0][0] * c[1][1] - c[1][0] * c[0][1], seg = Math.hypot(p3[0] - p0[0], p3[1] - p0[1]);
        var al = det ? (x[0] * c[1][1] - x[1] * c[0][1]) / det : 0, ar = det ? (c[0][0] * x[1] - c[1][0] * x[0]) / det : 0;

        if ((al < seg * 1e-6) || (ar < seg * 1e-6)) {
            al = ar = seg / 3;
        }

        return [p0, [p0[0] + t1[0] * al, p0[1] + t1[1] * al], [p3[0] + t2[0] * ar, p3[1] + t2[1] * ar], p3];
    }

    function fitError(pts, first, last, bz, u) {
        var max = 0, at = Math.floor((first + last) / 2), i;

        for (i = first + 1; i < last; i++) {
            var p = bezierAt(bz, u[i - first]), d = Math.hypot(p[0] - pts[i][0], p[1] - pts[i][1]);

            if (d > max) {
                max = d;
                at = i;
            }
        }

        return { max: max, at: at };
    }

    // One Newton step of t towards the point of the curve nearest p.
    function newtonRoot(bz, p, t) {
        var q = bezierAt(bz, t), m = 1 - t, d1 = [], d2 = [], j;

        for (j = 0; j < 2; j++) {
            d1[j] = 3 * (m * m * (bz[1][j] - bz[0][j]) + 2 * m * t * (bz[2][j] - bz[1][j]) + t * t * (bz[3][j] - bz[2][j]));
            d2[j] = 6 * (m * (bz[2][j] - 2 * bz[1][j] + bz[0][j]) + t * (bz[3][j] - 2 * bz[2][j] + bz[1][j]));
        }

        var num = (q[0] - p[0]) * d1[0] + (q[1] - p[1]) * d1[1], den = d1[0] * d1[0] + d1[1] * d1[1] + (q[0] - p[0]) * d2[0] + (q[1] - p[1]) * d2[1];

        return den ? Math.min(1, Math.max(0, t - num / den)) : t;
    }

    // A path layer's box, knots and subs (rot 0) for rings in the rotated
    // space, the largest outer ring first.
    function ringsPath(rings) {
        var order = rings.slice().sort(function (a, b) { return ringArea(b) - ringArea(a); });
        var contours = order.map(function (r) { return { knots: ringKnots(r), closed: true }; });
        var fit = refitPath({ x: 0, y: 0, w: 1, h: 1, rot: 0, closed: true }, contours[0].knots, contours.slice(1));

        return { x: fit.x, y: fit.y, w: fit.w, h: fit.h, rot: 0, closed: true, knots: fit.knots, subs: fit.subs || [] };
    }

    var BUILDER = {
        flattenRing: flattenRing, layerRings: layerRings, ringArea: ringArea, ringsArea: ringsArea, clipRings: clipRings,
        ringIslands: ringIslands, insideRings: insideRings, pathfinder: pathfinder, builderRegions: builderRegions, regionAt: regionAt,
        builderMerge: builderMerge, builderStack: builderStack, ringKnots: ringKnots, ringsPath: ringsPath
    };

    // -- area selection (pg_image_editor_area.js) --

    // A selection is kept in the document as doc.selection: { ops, invert,
    // feather }. Each op adds (op 'add') or takes away ('sub') a shape:
    // kind rect, ellipse, lasso or polygon with its ring in the turned
    // space, or kind wand with the seed point (at, turned space),
    // tolerance (0-100) and contiguous. A wand's outline is worked out from
    // the picture each time the document opens, so only its seed is kept.
    // Kind subject (pg_image_editor_subject.js) keeps its rings (rings) and
    // the box the cut started from, since the cut takes too long to redo;
    // its Keep and Remove brushes (strokes: [{ keep, r, pts }], turned
    // space) the cut ran again from, and its soft edge (edge, units, 0 or
    // none for hard) that layers made from the selection take as matte.

    var AREA_MAX_POINTS = 4000, AREA_MAX_OPS = 40;

    // A subject op keeps at most this many brush strokes; its soft edge is
    // at most SUBJECT_EDGE_MAX units, the guided filter's eps MATTE_EPS.
    var SUBJECT_MAX_STROKES = 60, SUBJECT_EDGE_MAX = 20, MATTE_EPS = 1e-4;

    function areaRound(v) {
        return Math.round(v * 100) / 100;
    }

    // A ring as clipRings() gives one: wound as an outer ring, null when it
    // has no area.
    function areaRing(r) {
        var out = nestRings([r.map(function (p) { return [areaRound(p[0]), areaRound(p[1])]; })]);

        return out.length ? out[0] : null;
    }

    // The rectangle between two corners.
    function areaRect(a, b) {
        var x0 = Math.min(a[0], b[0]), y0 = Math.min(a[1], b[1]), x1 = Math.max(a[0], b[0]), y1 = Math.max(a[1], b[1]);

        return ((x1 - x0 < 0.5) || (y1 - y0 < 0.5)) ? null : areaRing([[x0, y0], [x1, y0], [x1, y1], [x0, y1]]);
    }

    // The ellipse in the rectangle between two corners, as 96 points.
    function areaEllipse(a, b) {
        var x0 = Math.min(a[0], b[0]), y0 = Math.min(a[1], b[1]), rx = Math.abs(b[0] - a[0]) / 2, ry = Math.abs(b[1] - a[1]) / 2, pts = [], i;

        if ((rx < 0.25) || (ry < 0.25)) {
            return null;
        }

        for (i = 0; i < 96; i++) {
            pts.push([x0 + rx + rx * Math.cos(i * Math.PI / 48), y0 + ry + ry * Math.sin(i * Math.PI / 48)]);
        }

        return areaRing(pts);
    }

    // The ring a lasso or a polygon went round: points closer than step to
    // the last one kept are dropped, a long trace is thinned to
    // AREA_MAX_POINTS; null below three points or without area.
    function areaLasso(pts, step) {
        var out = [];

        (pts || []).forEach(function (p) {
            var last = out[out.length - 1];

            if (!last || (Math.hypot(p[0] - last[0], p[1] - last[1]) >= (step || 0))) {
                out.push([p[0], p[1]]);
            }
        });

        if ((out.length > 2) && (Math.hypot(out[0][0] - out[out.length - 1][0], out[0][1] - out[out.length - 1][1]) < (step || 0))) {
            out.pop();
        }

        if (out.length > AREA_MAX_POINTS) {
            var every = out.length / AREA_MAX_POINTS;

            out = out.filter(function (p, i) { return Math.floor(i / every) !== Math.floor((i - 1) / every); });
        }

        return (out.length > 2) ? areaRing(out) : null;
    }

    // Whether a drag went at least slack from its press at any point of its
    // path (pts), in the same units: a lasso closed on its first point ends
    // where it began and is still a shape.
    function areaDragged(at, pts, slack) {
        return (pts || []).some(function (p) { return Math.hypot(p[0] - at[0], p[1] - at[1]) >= slack; });
    }

    // The magic wand: 1 for each pixel of data (RGBA, w x h) whose channels
    // are all within the tolerance (0-100 of 255) of the seed pixel's at x,
    // y; with contiguous only those reached from the seed through such
    // pixels (four neighbours). A seed off the picture takes nothing.
    function wandMask(data, w, h, x, y, tolerance, contiguous) {
        var mask = new Uint8Array(w * h), sx = Math.floor(x), sy = Math.floor(y), limit = clamp(Number(tolerance) || 0, 0, 100) * 2.55;

        if ((sx < 0) || (sy < 0) || (sx >= w) || (sy >= h)) {
            return mask;
        }

        var o = (sy * w + sx) * 4, r = data[o], g = data[o + 1], b = data[o + 2], a = data[o + 3];
        var like = function (i) {
            var q = i * 4;

            return (Math.abs(data[q] - r) <= limit) && (Math.abs(data[q + 1] - g) <= limit)
                && (Math.abs(data[q + 2] - b) <= limit) && (Math.abs(data[q + 3] - a) <= limit);
        };
        var i;

        if (!contiguous) {
            for (i = 0; i < w * h; i++) {
                mask[i] = like(i) ? 1 : 0;
            }

            return mask;
        }

        var seen = new Uint8Array(w * h), stack = new Int32Array(w * h), top = 0;

        stack[top++] = sy * w + sx;
        seen[sy * w + sx] = 1;

        while (top) {
            i = stack[--top];

            if (!like(i)) {
                continue;
            }

            mask[i] = 1;

            var px = i % w, py = (i - px) / w;

            [[px > 0, i - 1], [px < w - 1, i + 1], [py > 0, i - w], [py < h - 1, i + w]].forEach(function (n) {
                if (n[0] && !seen[n[1]]) {
                    seen[n[1]] = 1;
                    stack[top++] = n[1];
                }
            });
        }

        return mask;
    }

    // The outline of a mask's pixels (w x h, 1 in) as rings in pixel units
    // on the pixels' edges, holes included, wound as clipRings() gives them.
    // Each edge between a pixel in and one out is walked with the pixel on
    // its right; where two pixels touch only at a corner the walk turns
    // right, so every ring is simple. Straight runs are one edge.
    function maskRings(mask, w, h) {
        var W = w + 1, outA = new Int32Array(W * (h + 1)).fill(-1), outB = new Int32Array(W * (h + 1)).fill(-1), rings = [], x, y;
        var on = function (px, py) { return (px >= 0) && (py >= 0) && (px < w) && (py < h) && !!mask[py * w + px]; };
        var add = function (from, to) {
            if (outA[from] < 0) {
                outA[from] = to;
            } else {
                outB[from] = to;
            }
        };

        for (y = 0; y < h; y++) {
            for (x = 0; x < w; x++) {
                if (!on(x, y)) {
                    continue;
                }

                if (!on(x, y - 1)) {
                    add(y * W + x, y * W + x + 1);
                }

                if (!on(x + 1, y)) {
                    add(y * W + x + 1, (y + 1) * W + x + 1);
                }

                if (!on(x, y + 1)) {
                    add((y + 1) * W + x + 1, (y + 1) * W + x);
                }

                if (!on(x - 1, y)) {
                    add((y + 1) * W + x, y * W + x);
                }
            }
        }

        var dir = function (a, b) { return [(b % W) - (a % W), Math.floor(b / W) - Math.floor(a / W)]; };
        var take = function (v, d) {
            var a = outA[v], b = outB[v], pick;

            if (b < 0) {
                pick = a;
                outA[v] = -1;
            } else if (a < 0) {
                pick = b;
                outB[v] = -1;
            } else {
                // Two ways on at a corner: the right turn (screen axes).
                var da = dir(v, a), turnA = d[0] * da[1] - d[1] * da[0];

                if (turnA > 0) {
                    pick = a;
                    outA[v] = -1;
                } else {
                    pick = b;
                    outB[v] = -1;
                }
            }

            return pick;
        };
        var v0;

        for (v0 = 0; v0 < W * (h + 1); v0++) {
            while (outA[v0] >= 0 || outB[v0] >= 0) {
                var pts = [], v = v0, d = null, start = null, next, nd, guard = 0;

                do {
                    next = take(v, d || [0, 0]);

                    if (next < 0) {
                        break;
                    }

                    nd = dir(v, next);
                    start = start || nd;

                    // A corner only where the way turns.
                    if (!d || (nd[0] !== d[0]) || (nd[1] !== d[1])) {
                        pts.push([v % W, Math.floor(v / W)]);
                    }

                    d = nd;
                    v = next;
                } while ((v !== v0) && (++guard < 4 * W * (h + 1)));

                // Back at the start on the way it left: no corner there.
                if (d && start && (d[0] === start[0]) && (d[1] === start[1])) {
                    pts.shift();
                }

                if (pts.length > 2) {
                    rings.push(pts);
                }
            }
        }

        return nestRings(rings);
    }

    // Rings carried by the matrix m.
    function mapRings(rings, m) {
        return rings.map(function (r) { return r.map(function (p) { return apply(m, p[0], p[1]); }); });
    }

    // The selection's area as rings in the turned space: its shapes folded
    // in order (a wand's rings from wands[i], skipped until worked out),
    // inverted within frame { x, y, w, h } when sel.invert.
    function selectionRings(sel, wands, frame) {
        var acc = [];

        if (!sel) {
            return acc;
        }

        (sel.ops || []).slice(0, AREA_MAX_OPS).forEach(function (o, i) {
            var rings = (o.kind === 'wand') ? (wands && wands[i]) : (o.rings || (o.ring ? [o.ring] : null));

            if (!rings || !rings.length) {
                return;
            }

            if (o.op === 'sub') {
                acc = acc.length ? clipRings(acc, rings, 'difference') : [];
            } else {
                acc = acc.length ? clipRings(acc, rings, 'union') : nestRings(rings);
            }
        });

        if (sel.invert && frame) {
            var all = [[frame.x, frame.y], [frame.x + frame.w, frame.y], [frame.x + frame.w, frame.y + frame.h], [frame.x, frame.y + frame.h]];

            acc = acc.length ? clipRings(nestRings([all]), acc, 'difference') : nestRings([all]);
        }

        return acc;
    }

    // A redaction area of the selection's rings: their box (rot 0) and the
    // rings in parts of it, so the area moves, stretches and turns with its
    // box; null for no rings.
    function areaLayer(rings) {
        if (!rings || !rings.length) {
            return null;
        }

        var b = ringsBox(rings), w = Math.max(1, b[2] - b[0]), h = Math.max(1, b[3] - b[1]);
        var part = function (v) { return Math.round(v * 1e5) / 1e5; };

        return {
            x: b[0], y: b[1], w: w, h: h, rot: 0, shape: 'area',
            area: rings.map(function (r) { return r.map(function (p) { return [part((p[0] - b[0]) / w), part((p[1] - b[1]) / h)]; }); })
        };
    }

    // An area redaction's rings in the turned space, its box turned as a
    // brush's is.
    function areaPoints(l) {
        var m = mul(translate(l.x + l.w / 2, l.y + l.h / 2), mul(rotate(l.rot || 0), translate(-l.w / 2, -l.h / 2)));

        return (l.area || []).map(function (r) { return r.map(function (p) { return apply(m, p[0] * l.w, p[1] * l.h); }); });
    }

    // Whether p, in an area layer's own frame (as M.hitLayer() passes it),
    // lies inside its outline. An erased background's hole is not the
    // layer's, so a press there reaches what is under it. Other shapes are
    // hit anywhere in their box.
    function areaHit(l, p) {
        if ((l.shape !== 'area') || !l.area || !l.w || !l.h) {
            return true;
        }

        return insideRings([p[0] / l.w, p[1] / l.h], l.area);
    }

    // What lies in frame { x, y, w, h } outside the selection's rings: the
    // part Keep only erases.
    function areaRest(rings, frame) {
        var all = [[frame.x, frame.y], [frame.x + frame.w, frame.y], [frame.x + frame.w, frame.y + frame.h], [frame.x, frame.y + frame.h]];

        return (rings && rings.length) ? clipRings(nestRings([all]), rings, 'difference') : nestRings([all]);
    }

    // A closed ring with the points that lie within tol of the line between
    // their neighbours kept dropped (Douglas-Peucker from its two farthest
    // points apart).
    function simplifyRing(r, tol) {
        if (r.length < 5) {
            return r.slice();
        }

        var far = 0, best = -1, keep = new Uint8Array(r.length);

        r.forEach(function (p, i) {
            var d = Math.hypot(p[0] - r[0][0], p[1] - r[0][1]);

            if (d > best) {
                best = d;
                far = i;
            }
        });

        var run = function (a, b) {
            var stack = [[a, b]];

            while (stack.length) {
                var s = stack.pop(), i0 = s[0], i1 = s[1], p0 = r[i0 % r.length], p1 = r[i1 % r.length];
                var dx = p1[0] - p0[0], dy = p1[1] - p0[1], len = Math.hypot(dx, dy), top = -1, at = -1;

                for (var i = i0 + 1; i < i1; i++) {
                    var p = r[i % r.length];
                    var d = len ? Math.abs(dx * (p[1] - p0[1]) - dy * (p[0] - p0[0])) / len : Math.hypot(p[0] - p0[0], p[1] - p0[1]);

                    if (d > top) {
                        top = d;
                        at = i;
                    }
                }

                if (top > tol) {
                    keep[at % r.length] = 1;
                    stack.push([i0, at], [at, i1]);
                }
            }
        };

        keep[0] = keep[far] = 1;
        run(0, far);
        run(far, r.length);

        return r.filter(function (p, i) { return keep[i]; });
    }

    // The rings of a subject's mask (a byte a pixel, w x h) in the turned
    // space through the matrix m: specks and holes under 0.05 % of the
    // picture go, the pixel steps are smoothed within 0.75 px.
    function subjectRings(mask, w, h, m) {
        var least = Math.max(4, w * h * 0.0005);
        var rings = maskRings(mask, w, h).filter(function (r) { return Math.abs(ringArea(r)) >= least; }).map(function (r) {
            return simplifyRing(r, 0.75);
        }).filter(function (r) { return r.length > 2; });

        return nestRings(mapRings(rings, m).map(function (r) {
            return r.map(function (p) { return [areaRound(p[0]), areaRound(p[1])]; });
        }));
    }

    // The subject op whose brushes and soft edge the panel shows: the last
    // op of kind subject in the selection; -1 for none.
    function subjectIndex(sel) {
        var ops = (sel && sel.ops) || [], i;

        for (i = Math.min(ops.length, AREA_MAX_OPS) - 1; i >= 0; i--) {
            if (ops[i] && (ops[i].kind === 'subject')) {
                return i;
            }
        }

        return -1;
    }

    // The soft edge a layer of the selection takes (its subject's edge, in
    // the turned space's units); 0 for a hard one.
    function selectionMatte(sel) {
        var i = subjectIndex(sel), e = (i >= 0) ? Number(sel.ops[i].edge) : 0;

        return (isFinite(e) && (e > 0)) ? Math.min(SUBJECT_EDGE_MAX, e) : 0;
    }

    // A brush stroke kept on a subject op: its path thinned to points at
    // least a quarter of its radius apart (at most AREA_MAX_POINTS), in the
    // turned space; null without a point.
    function subjectStroke(keep, r, pts) {
        var out = [], step = Math.max(0.25, r / 4);

        (pts || []).forEach(function (p) {
            var last = out[out.length - 1];

            if (!last || (Math.hypot(p[0] - last[0], p[1] - last[1]) >= step)) {
                out.push([areaRound(p[0]), areaRound(p[1])]);
            }
        });

        if (!out.length || !(r > 0)) {
            return null;
        }

        if (out.length > AREA_MAX_POINTS) {
            var every = out.length / AREA_MAX_POINTS;

            out = out.filter(function (p, i) { return Math.floor(i / every) !== Math.floor((i - 1) / every); });
        }

        return { keep: keep ? 1 : 0, r: areaRound(r), pts: out };
    }

    // The mean of src (w x h) over a (2r + 1) square round each pixel, the
    // square cut at the edges, into out.
    function boxMean(src, w, h, r, out, tmp) {
        var x, y, s, a, b;

        for (y = 0; y < h; y++) {
            var row = y * w;

            s = 0;

            for (x = 0; x < Math.min(r, w); x++) {
                s += src[row + x];
            }

            for (x = 0; x < w; x++) {
                a = x + r;
                b = x - r - 1;

                if (a < w) {
                    s += src[row + a];
                }

                if (b >= 0) {
                    s -= src[row + b];
                }

                tmp[row + x] = s / (Math.min(w - 1, a) - Math.max(0, b + 1) + 1);
            }
        }

        for (x = 0; x < w; x++) {
            s = 0;

            for (y = 0; y < Math.min(r, h); y++) {
                s += tmp[y * w + x];
            }

            for (y = 0; y < h; y++) {
                a = y + r;
                b = y - r - 1;

                if (a < h) {
                    s += tmp[a * w + x];
                }

                if (b >= 0) {
                    s -= tmp[b * w + x];
                }

                out[y * w + x] = s / (Math.min(h - 1, a) - Math.max(0, b + 1) + 1);
            }
        }

        return out;
    }

    // The guided filter (He, Sun and Tang) of the alpha p (0-1, w x h) with
    // the colour picture guide (RGBA bytes) as its guide, radius r, eps
    // the smoothing in (0-1)^2 colour units: the alpha follows the
    // picture's edges within r of its own.
    function guidedFilter(guide, p, w, h, r, eps) {
        var n = w * h, I = [new Float32Array(n), new Float32Array(n), new Float32Array(n)], tmp = new Float32Array(n), i, c;
        var mean = function (src) { return boxMean(src, w, h, r, new Float32Array(n), tmp); };
        var prod = function (a, b) { var o = new Float32Array(n); for (var k = 0; k < n; k++) { o[k] = a[k] * b[k]; } return o; };

        for (i = 0; i < n; i++) {
            for (c = 0; c < 3; c++) {
                I[c][i] = guide[i * 4 + c] / 255;
            }
        }

        var mI = I.map(mean), mp = mean(p), cIp = I.map(function (ch) { return mean(prod(ch, p)); });
        var vRR = mean(prod(I[0], I[0])), vRG = mean(prod(I[0], I[1])), vRB = mean(prod(I[0], I[2]));
        var vGG = mean(prod(I[1], I[1])), vGB = mean(prod(I[1], I[2])), vBB = mean(prod(I[2], I[2]));
        var A = [new Float32Array(n), new Float32Array(n), new Float32Array(n)], B = new Float32Array(n);

        for (i = 0; i < n; i++) {
            var m0 = mI[0][i], m1 = mI[1][i], m2 = mI[2][i], mpi = mp[i];
            var c0 = cIp[0][i] - m0 * mpi, c1 = cIp[1][i] - m1 * mpi, c2 = cIp[2][i] - m2 * mpi;
            var s00 = vRR[i] - m0 * m0 + eps, s01 = vRG[i] - m0 * m1, s02 = vRB[i] - m0 * m2;
            var s11 = vGG[i] - m1 * m1 + eps, s12 = vGB[i] - m1 * m2, s22 = vBB[i] - m2 * m2 + eps;
            var i00 = s11 * s22 - s12 * s12, i01 = s02 * s12 - s01 * s22, i02 = s01 * s12 - s02 * s11;
            var i11 = s00 * s22 - s02 * s02, i12 = s01 * s02 - s00 * s12, i22 = s00 * s11 - s01 * s01;
            var det = s00 * i00 + s01 * i01 + s02 * i02;
            var a0 = (c0 * i00 + c1 * i01 + c2 * i02) / det, a1 = (c0 * i01 + c1 * i11 + c2 * i12) / det, a2 = (c0 * i02 + c1 * i12 + c2 * i22) / det;

            A[0][i] = a0;
            A[1][i] = a1;
            A[2][i] = a2;
            B[i] = mpi - a0 * m0 - a1 * m1 - a2 * m2;
        }

        var mA = A.map(mean), mB = mean(B), q = new Float32Array(n);

        for (i = 0; i < n; i++) {
            q[i] = Math.max(0, Math.min(1, mA[0][i] * I[0][i] + mA[1][i] * I[1][i] + mA[2][i] * I[2][i] + mB[i]));
        }

        return q;
    }

    // The soft edge of a mask: its alpha (RGBA bytes, w x h, the alpha
    // byte) guided by the picture under it (guide, RGBA bytes of the same
    // size) with radius r pixels, in place. The work goes tile by tile and
    // skips a tile whose alpha is one value 2r round it, where the filter
    // changes nothing, so a large mask costs only its edge. Every tile reads
    // the alpha as it came: a neighbour already softened would leave a seam.
    function matteMask(mask, guide, w, h, r) {
        r = Math.max(1, Math.round(r));

        var T = 256, halo = 2 * r, tx, ty, alpha = new Uint8Array(w * h);

        for (tx = 0; tx < alpha.length; tx++) {
            alpha[tx] = mask[tx * 4 + 3];
        }

        for (ty = 0; ty < h; ty += T) {
            for (tx = 0; tx < w; tx += T) {
                var x0 = Math.max(0, tx - halo), y0 = Math.max(0, ty - halo), x1 = Math.min(w, tx + T + halo), y1 = Math.min(h, ty + T + halo);
                var tw = x1 - x0, th = y1 - y0, first = alpha[y0 * w + x0], flat = true, x, y;

                for (y = y0; (y < y1) && flat; y++) {
                    for (x = x0; x < x1; x++) {
                        if (alpha[y * w + x] !== first) {
                            flat = false;
                            break;
                        }
                    }
                }

                if (flat) {
                    continue;
                }

                var p = new Float32Array(tw * th), g = new Uint8ClampedArray(tw * th * 4);

                for (y = 0; y < th; y++) {
                    for (x = 0; x < tw; x++) {
                        var at = ((y0 + y) * w + x0 + x) * 4, k = y * tw + x;

                        p[k] = alpha[at / 4] / 255;
                        g[k * 4] = guide[at];
                        g[k * 4 + 1] = guide[at + 1];
                        g[k * 4 + 2] = guide[at + 2];
                    }
                }

                var q = guidedFilter(g, p, tw, th, r, MATTE_EPS);

                for (y = ty; y < Math.min(h, ty + T); y++) {
                    for (x = tx; x < Math.min(w, tx + T); x++) {
                        mask[(y * w + x) * 4 + 3] = Math.round(q[(y - y0) * tw + x - x0] * 255);
                    }
                }
            }
        }

        return mask;
    }

    var SELECTION = {
        AREA_MAX_OPS: AREA_MAX_OPS, areaDragged: areaDragged, areaRect: areaRect, areaEllipse: areaEllipse, areaLasso: areaLasso, wandMask: wandMask,
        maskRings: maskRings, mapRings: mapRings, selectionRings: selectionRings, areaLayer: areaLayer, areaPoints: areaPoints, areaRest: areaRest, areaHit: areaHit,
        simplifyRing: simplifyRing, subjectRings: subjectRings, subjectIndex: subjectIndex, selectionMatte: selectionMatte, subjectStroke: subjectStroke,
        guidedFilter: guidedFilter, matteMask: matteMask, SUBJECT_MAX_STROKES: SUBJECT_MAX_STROKES, SUBJECT_EDGE_MAX: SUBJECT_EDGE_MAX
    };

    // ---- SOUND (pg_image_editor_sound.js) ----

    // Music and sounds on the whole animation's timeline: doc.sounds lists
    // { id, fileId, name, src, length, start, from, to, volume, fadeIn,
    // fadeOut, muted }. Times in ms: length is the file's, from and to cut
    // it, start places the cut on the timeline (every scene back to back).
    var SOUND_TYPES = ['mp3', 'm4a', 'aac', 'wav', 'ogg', 'oga', 'opus'];
    var SOUND_MAX = 20;
    var SOUND_MIN = 100;

    function soundNumber(v, min, max, fallback) {
        v = Number(v);

        return isFinite(v) ? Math.max(min, Math.min(max, v)) : fallback;
    }

    // A sound's address may only be the site's own: a path from the root
    // or an http(s) address of the same origin. A document from elsewhere
    // never makes the editor fetch another host.
    function soundSrcOk(src, origin) {
        src = String(src || '');

        if (/^\/(?![\/\\])/.test(src)) {
            return true;
        }

        return !!origin && /^https?:\/\//i.test(src) && (src.slice(0, origin.length + 1).toLowerCase() === (origin + '/').toLowerCase());
    }

    // The document's sounds as the editor uses them: entries that are no
    // object, have no id or address, or another origin's address are left
    // out; the numbers are put in range.
    function soundList(doc, origin) {
        var list = (doc && Array.isArray(doc.sounds)) ? doc.sounds : [];

        return list.filter(function (s) {
            return s && (typeof s === 'object') && s.id && soundSrcOk(s.src, origin);
        }).slice(0, SOUND_MAX).map(function (s) {
            var length = soundNumber(s.length, 0, 36e5, 0);
            var from = soundNumber(s.from, 0, length, 0);
            var to = soundNumber(s.to, from, length, length);

            return {
                id: String(s.id), fileId: Number(s.fileId) || 0, name: String(s.name || ''), src: String(s.src), length: length,
                start: soundNumber(s.start, 0, 36e5, 0), from: from, to: to, volume: soundNumber(s.volume, 0, 1, 1),
                fadeIn: soundNumber(s.fadeIn, 0, to - from, 0), fadeOut: soundNumber(s.fadeOut, 0, to - from, 0), muted: !!s.muted
            };
        });
    }

    // A file from Files as a new sound at start, cut to what fits the
    // timeline (all of it when the timeline is shorter than 0.1 s past it).
    function soundNew(doc, file, length, start, total) {
        length = Math.max(0, Math.round(Number(length) || 0));
        start = Math.max(0, Math.round(Number(start) || 0));

        var room = Math.max(0, (Number(total) || 0) - start);

        return {
            id: soundId(doc), fileId: Number(file.id) || 0, name: String(file.name || ''), src: String(file.url || ''), length: length,
            start: start, from: 0, to: (room >= SOUND_MIN) ? Math.min(length, room) : length, volume: 1, fadeIn: 0, fadeOut: 0, muted: false
        };
    }

    // Where the sound lies on the timeline.
    function soundSpan(s) {
        return { from: s.start, to: s.start + (s.to - s.from) };
    }

    // The gain at timeline time t: the volume, rising over the fade in and
    // falling over the fade out; 0 outside the span or muted.
    function soundGain(s, t) {
        var sp = soundSpan(s), g = s.muted ? 0 : s.volume;

        if ((t < sp.from) || (t > sp.to)) {
            return 0;
        }

        if (s.fadeIn > 0) {
            g *= Math.min(1, (t - sp.from) / s.fadeIn);
        }

        if (s.fadeOut > 0) {
            g *= Math.min(1, (sp.to - t) / s.fadeOut);
        }

        return g;
    }

    // What to play from timeline time t: wait ms, then offset ms into the
    // file for dur ms; null when the sound is over, muted or empty.
    function soundPlan(s, t) {
        var sp = soundSpan(s), wait = Math.max(0, sp.from - t);

        if (s.muted || (s.volume <= 0) || (t >= sp.to) || (sp.to - sp.from < 1)) {
            return null;
        }

        return { wait: wait, offset: s.from + Math.max(0, t - sp.from), dur: sp.to - Math.max(t, sp.from) };
    }

    // A drag on the sound's bar by dt ms: 'move' shifts it, 'start' trims
    // its beginning (the rest stays in place), 'end' trims its end. Snapped
    // to 0.1 s unless fine; at least 0.1 s stays. Answers the changed fields.
    function soundEdit(s, grip, dt, fine) {
        var step = fine ? 10 : 100, snap = function (v) { return Math.round(v / step) * step; };

        if (grip === 'move') {
            return { start: Math.max(0, snap(s.start + dt)) };
        }

        if (grip === 'start') {
            var d = snap(dt);

            d = Math.max(-s.from, -s.start, Math.min(d, s.to - s.from - SOUND_MIN));

            return { start: s.start + d, from: s.from + d };
        }

        return { to: Math.max(s.from + SOUND_MIN, Math.min(s.length, snap(s.to + dt))) };
    }

    // Split at timeline time t into two sounds on the same file: the first
    // keeps its id and fade in, the second (newId) its fade out. Null when t
    // is not 0.1 s inside the sound.
    function soundSplit(s, t, newId) {
        var sp = soundSpan(s), cut = Math.round(t);

        if ((cut < sp.from + SOUND_MIN) || (cut > sp.to - SOUND_MIN)) {
            return null;
        }

        var at = s.from + (cut - sp.from);

        return [
            Object.assign({}, s, { to: at, fadeOut: 0, fadeIn: Math.min(s.fadeIn, at - s.from) }),
            Object.assign({}, s, { id: newId, start: cut, from: at, fadeIn: 0, fadeOut: Math.min(s.fadeOut, s.to - at) })
        ];
    }

    // An unused sound id.
    function soundId(doc) {
        var used = (doc && Array.isArray(doc.sounds)) ? doc.sounds.map(function (s) { return s.id; }) : [], n = 1;

        while (used.indexOf('s' + n) >= 0) {
            n++;
        }

        return 's' + n;
    }

    // n peaks (0-1) of a channel's samples from..to, for the waveform.
    function soundPeaks(samples, n, from, to) {
        var out = [], len = samples ? samples.length : 0, i, j, a, b, peak, v;

        from = Math.max(0, Math.min(len, Math.floor(from || 0)));
        to = Math.max(from, Math.min(len, (to === undefined) ? len : Math.floor(to)));

        for (i = 0; i < n; i++) {
            a = from + Math.floor((to - from) * i / n);
            b = Math.max(a + 1, from + Math.floor((to - from) * (i + 1) / n));
            peak = 0;

            for (j = a; (j < b) && (j < to); j++) {
                v = Math.abs(samples[j]);
                peak = (v > peak) ? v : peak;
            }

            out.push(Math.min(1, Math.round(peak * 1000) / 1000));
        }

        return out;
    }

    // A file name's sound type, lower case, or '' for another type.
    function soundType(name) {
        var m = /\.([a-z0-9]+)$/i.exec(String(name || '')), ext = m ? m[1].toLowerCase() : '';

        return (SOUND_TYPES.indexOf(ext) >= 0) ? ext : '';
    }

    var SOUND = {
        SOUND_TYPES: SOUND_TYPES, SOUND_MAX: SOUND_MAX, SOUND_MIN: SOUND_MIN, soundSrcOk: soundSrcOk, soundList: soundList, soundNew: soundNew,
        soundSpan: soundSpan, soundGain: soundGain, soundPlan: soundPlan, soundEdit: soundEdit, soundSplit: soundSplit, soundId: soundId,
        soundPeaks: soundPeaks, soundType: soundType
    };

    // ---- CLIP (pg_image_editor_clip.js) ----

    // A video layer: { type: 'video', fileId, name, src, length, width,
    // height, sound, from, to, start, speed, volume, muted, x, y, w, h, rot,
    // opacity }. Times in ms: length is the file's, from and to are the
    // source in and out, start places the clip on the document's own
    // timeline; speed plays the cut faster or slower, so the clip lasts
    // (to - from) / speed. width and height are the source's pixels, sound
    // whether it has a sound track. picture: true when the file is an
    // animated picture (GIF, APNG, WebP) and not a video.
    var CLIP_SPEEDS = [0.25, 0.5, 1, 1.5, 2, 4];
    var CLIP_TYPES = ['mp4', 'm4v', 'webm'];
    var CLIP_MIN = 100;
    // The most frames a clip bar's filmstrip asks for.
    var CLIP_STRIP_MAX = 24;

    // The layer's timing as the editor uses it: numbers in range, the
    // speed one of CLIP_SPEEDS (the nearest), at least 0.1 s of source.
    function clipLayer(l) {
        var length = soundNumber(l && l.length, 0, 36e5, 0);
        var from = soundNumber(l && l.from, 0, Math.max(0, length - CLIP_MIN), 0);
        var to = soundNumber(l && l.to, Math.min(length, from + CLIP_MIN), length, length);
        var speed = soundNumber(l && l.speed, CLIP_SPEEDS[0], CLIP_SPEEDS[CLIP_SPEEDS.length - 1], 1);

        speed = CLIP_SPEEDS.reduce(function (best, s) { return (Math.abs(s - speed) < Math.abs(best - speed)) ? s : best; }, 1);

        return {
            length: length, from: from, to: to, start: soundNumber(l && l.start, 0, 36e5, 0), speed: speed,
            volume: soundNumber(l && l.volume, 0, 1, 1), muted: !!(l && l.muted), sound: !!(l && l.sound)
        };
    }

    // Where the clip lies on the document's timeline.
    function clipSpan(l) {
        var c = clipLayer(l);

        return { from: c.start, to: c.start + (c.to - c.from) / c.speed };
    }

    // The source time shown at document time t: at rest (t null) the source
    // in; null while the clip is not on the timeline at t (before its start,
    // from its end on), so the layer shows nothing there.
    function clipAt(l, t) {
        var c = clipLayer(l), end;

        if ((t === null) || (t === undefined)) {
            return c.from;
        }

        end = c.start + (c.to - c.from) / c.speed;

        // A 3D drawing's loop starts again until the timeline ends.
        if (l && l.loop3d && (t >= end) && (end > c.start)) {
            t = c.start + (t - c.start) % (end - c.start);
        }

        if ((t < c.start) || (t >= end)) {
            return null;
        }

        return Math.min(c.to - 1, c.from + (t - c.start) * c.speed);
    }

    // A box of the source's ratio inside the box (the canvas or the visible
    // part of the stage), centred.
    function clipFit(width, height, box) {
        var w = Math.max(1, Number(width) || 1), h = Math.max(1, Number(height) || 1), k = Math.min(box.w / w, box.h / h);

        return { x: box.x + (box.w - w * k) / 2, y: box.y + (box.h - h * k) / 2, w: w * k, h: h * k };
    }

    // The canvas a plain video opens on (Design Canvas on an MP4 or WebM in
    // Files): the video's own size, scaled down as a whole when a side is
    // over the canvas's largest, each side then kept inside its limits.
    function clipCanvas(width, height) {
        var w = Number(width) || 0, h = Number(height) || 0;

        if ((w <= 0) || (h <= 0)) {
            return null;
        }

        var k = Math.min(1, SIZE_MAX / Math.max(w, h));

        return { w: boardSide(w * k), h: boardSide(h * k) };
    }

    // A video from Files (or uploaded) as a new layer filling the box, from
    // start on the timeline; meta is what the source read: length, width,
    // height, sound, picture (an animated picture, picAnim(): the layer's
    // picture). Its id is the caller's (M.newId()).
    function clipNew(file, meta, box, start) {
        var place = clipFit(meta.width, meta.height, box), length = Math.max(0, Math.round(Number(meta.length) || 0));

        return Object.assign({
            type: 'video', fileId: Number(file.id) || 0, name: String(file.name || ''), src: String(file.url || ''),
            length: length, width: Math.round(Number(meta.width) || 0), height: Math.round(Number(meta.height) || 0), sound: !!meta.sound,
            from: 0, to: length, start: Math.max(0, Math.round(Number(start) || 0)), speed: 1, volume: 1, muted: false,
            x: place.x, y: place.y, w: place.w, h: place.h, rot: 0, opacity: 1
        }, meta.picture ? { picture: true } : {});
    }

    // The fields a new source changes on the layer: its file, length and
    // size; the cut kept where the new file is long enough; the box keeps
    // its width and centre, its height the new ratio.
    function clipReplace(l, file, meta) {
        var length = Math.max(0, Math.round(Number(meta.length) || 0)), c = clipLayer(Object.assign({}, l, { length: length }));
        var ratio = (Number(meta.width) > 0) ? (Number(meta.height) || 0) / Number(meta.width) : 0, h = ratio ? l.w * ratio : l.h;

        return {
            fileId: Number(file.id) || 0, name: String(file.name || ''), src: String(file.url || ''), length: length,
            width: Math.round(Number(meta.width) || 0), height: Math.round(Number(meta.height) || 0), sound: !!meta.sound,
            from: c.from, to: c.to, y: l.y + (l.h - h) / 2, h: h
        };
    }

    // The latest end of the document's video layers, 0 with none.
    function clipEnd(doc) {
        return ((doc && Array.isArray(doc.layers)) ? doc.layers : []).reduce(function (end, l) {
            return (l && (l.type === 'video')) ? Math.max(end, clipSpan(l).to) : end;
        }, 0);
    }

    // The clip's own sound as the sound part plays it (soundPlan()), on the
    // whole timeline from offset (the open scene's start): silent when the
    // clip is muted, hidden or has no sound, and off 1× speed, where the
    // sound would no longer match the pictures.
    function clipSound(l, offset) {
        var c = clipLayer(l);

        return {
            id: 'clip-' + l.id, fileId: Number(l.fileId) || 0, name: String(l.name || ''), src: String(l.src || ''), length: c.length,
            start: c.start + (Number(offset) || 0), from: c.from, to: c.to, volume: c.volume, fadeIn: 0, fadeOut: 0,
            muted: c.muted || !c.sound || !!l.hidden || (c.speed !== 1)
        };
    }

    // Detach sound: the clip's sound as an entry of doc.sounds with the id
    // given (soundId()), at full volume when the clip was muted; null when
    // the clip has no sound or does not play at 1×.
    function clipDetach(l, id, offset) {
        var c = clipLayer(l), s;

        if (!c.sound || (c.speed !== 1)) {
            return null;
        }

        s = clipSound(l, offset);
        s.id = id;
        s.muted = false;

        return s;
    }

    // Whether clip l's sound is already one of sounds: the same file, cut
    // and place on the timeline from offset (the open scene's start), as
    // Detach sound leaves it. A copy moved or cut since does not count.
    function clipDetached(l, sounds, offset) {
        var s = clipSound(l, offset);

        return (sounds || []).some(function (o) {
            return !!o && (String(o.src || '') === s.src) && (Number(o.from) === s.from) && (Number(o.to) === s.to) && (Number(o.start) === s.start);
        });
    }

    // Why Detach sound is refused for clip l in a document holding count
    // sounds (the list sounds when given, from offset): 'locked', 'sound'
    // (no sound track), 'speed' (off 1×, its sound would not match the
    // pictures), 'detached' (its sound is already a row, clipDetached()),
    // 'full' (SOUND_MAX sounds); '' when it may be detached.
    function clipDetachWhy(l, count, sounds, offset) {
        var c = clipLayer(l);

        if (l.locked) {
            return 'locked';
        }

        if (!c.sound) {
            return 'sound';
        }

        if (c.speed !== 1) {
            return 'speed';
        }

        if (clipDetached(l, sounds, offset)) {
            return 'detached';
        }

        return ((Number(count) || 0) >= SOUND_MAX) ? 'full' : '';
    }

    // The clips whose sound Detach from a video offers: unlocked ones with
    // a sound track not yet among sounds (clipDetached()), in the stack's
    // order from the top.
    function clipDetachList(layers, sounds, offset) {
        return (layers || []).filter(function (l) { return (l.type === 'video') && !l.locked && clipLayer(l).sound && !clipDetached(l, sounds, offset); }).reverse();
    }

    // A file name's video type, lower case, or '' for another type.
    function clipType(name) {
        var m = /\.([a-z0-9]+)$/i.exec(String(name || '')), ext = m ? m[1].toLowerCase() : '';

        return (CLIP_TYPES.indexOf(ext) >= 0) ? ext : '';
    }

    // What Import makes of a file of this computer, a drop or a paste
    // ({ type, name }), by its type or else its name: 'svg', 'video' (MP4,
    // M4V, WebM), 'sound', 'picture', or '' for a file Import refuses. The
    // name counts where the type is missing or generic (some systems give a
    // pasted file application/octet-stream).
    function importKind(f) {
        var type = String((f && f.type) || '').toLowerCase(), name = (f && f.name) || '';

        if ((type === 'image/svg+xml') || /\.svg$/i.test(name)) {
            return 'svg';
        }

        if (/^video\/(mp4|webm|x-m4v)$/.test(type) || (!/^(image|audio)\//.test(type) && clipType(name))) {
            return 'video';
        }

        if (/^audio\//.test(type) || (!/^(image|video)\//.test(type) && soundType(name))) {
            return 'sound';
        }

        return /^image\//.test(type) ? 'picture' : '';
    }

    // Whether a file ({ type, name }) is a phone's HEIC photo, which only
    // Safari opens; elsewhere it often comes without a type, so the name
    // counts too.
    function heicFile(f) {
        return /^image\/hei[cf]/i.test((f && f.type) || '') || /\.hei[cf]$/i.test((f && f.name) || '');
    }

    // What a paste on the canvas does with the clipboard's files (each
    // { type, name }) and the layers copied with Ctrl+C: 'files' hands every
    // file to Import in the clipboard's order, each with its kind ('' for one
    // Import refuses); else 'layers', or '' when there is nothing to paste.
    // Text on the clipboard (a file's path from a screen recorder too) is
    // never a file, so nothing is fetched for it.
    function pasteChoice(files, copied) {
        var list = Array.prototype.slice.call(files || []).filter(Boolean).map(function (f) {
            return { name: String(f.name || ''), kind: importKind(f) };
        });

        if (list.length) {
            return { action: 'files', files: list };
        }

        return { action: copied ? 'layers' : '', files: [] };
    }

    // ---- a drop on the window ----

    // Whether a drag carries something the canvas takes: a file (the type
    // list's "Files") or an address (text/uri-list: a picture, a video or a
    // sound dragged from another tab, M.dropAddress()); text dragged from a
    // page is left to the browser.
    function dropTakes(types) {
        return !!types && ((Array.prototype.indexOf.call(types, 'Files') >= 0) || (Array.prototype.indexOf.call(types, 'text/uri-list') >= 0));
    }

    // One address read against the page's origin ('https://host[:port]'):
    // { url, same, path } for an http(s), protocol-relative or root-relative
    // address, same when it is the page's own site, path without its query
    // and fragment; null for anything else (data:, blob:, mailto:, text, an
    // address with a user name). absolute: only an http(s) address counts.
    function dropUrl(s, origin, absolute) {
        var o = /^(https?):\/\/([^\/?#]+)$/i.exec(String(origin || '').replace(/\/+$/, '')), m, host, here, rest;

        s = String(s || '').trim();

        if (!s || /\s/.test(s) || !o) {
            return null;
        }

        if (!absolute && /^\/\/[^\/]/.test(s)) {
            s = o[1] + ':' + s;
        } else if (!absolute && /^\/(?!\/)/.test(s)) {
            s = o[1] + '://' + o[2] + s;
        }

        m = /^(https?):\/\/([^\/?#]*)([^#]*)/i.exec(s);

        if (!m || !m[2] || (m[2].indexOf('@') >= 0)) {
            return null;
        }

        var norm = function (scheme, h) {
            scheme = scheme.toLowerCase();
            h = h.toLowerCase();

            return scheme + '://' + h.replace((scheme === 'https') ? /:443$/ : /:80$/, '');
        };

        host = norm(m[1], m[2]);
        here = norm(o[1], o[2]);
        rest = m[3].split('?')[0];

        return { url: s, same: host === here, path: (rest === '') ? '/' : rest };
    }

    // The address a drop or a paste carries, read against the page's origin
    // (dropUrl()): the first of text/uri-list (lines starting with # are
    // comments), else the first picture, video or sound of text/html, else
    // a text/plain that is one http(s) address; null when there is none.
    // data: { uri, html, text } as the browser gives them.
    function dropAddress(data, origin) {
        var d = data || {}, lines = String(d.uri || '').split(/\r?\n/), i, a, m;
        var ents = { '&amp;': '&', '&quot;': '"', '&#39;': "'", '&#x27;': "'", '&lt;': '<', '&gt;': '>' };

        for (i = 0; i < lines.length; i++) {
            var line = lines[i].trim();

            if (line && (line.charAt(0) !== '#')) {
                a = dropUrl(line, origin, false);

                if (a) {
                    return a;
                }

                break;
            }
        }

        m = /<(?:img|video|audio|source)\b[^>]*?\ssrc\s*=\s*(?:"([^"]*)"|'([^']*)'|([^\s"'>]+))/i.exec(String(d.html || ''));

        if (m) {
            a = dropUrl(String(m[1] || m[2] || m[3] || '').replace(/&(?:amp|quot|#39|#x27|lt|gt);/g, function (x) { return ents[x]; }), origin, false);

            if (a) {
                return a;
            }
        }

        return dropUrl(d.text, origin, true);
    }

    // Where the n-th picture of a drop goes (its top left corner), w x h in
    // the document's units: centred on the point it is dropped at (null off
    // the stage: the middle), each next one step further right and down,
    // then moved back inside what is seen of the document (seen, the stage
    // in the document's units, cut to box); one larger than that is centred
    // on it.
    function dropPlace(o) {
        var box = o.box, seen = o.seen || box, step = (o.step || 0) * (o.n || 0);
        var x0 = Math.max(box.x, seen.x), y0 = Math.max(box.y, seen.y);
        var x1 = Math.min(box.x + box.w, seen.x + seen.w), y1 = Math.min(box.y + box.h, seen.y + seen.h);
        var v = ((x1 > x0) && (y1 > y0)) ? { x: x0, y: y0, w: x1 - x0, h: y1 - y0 } : box;
        var at = o.at || [v.x + v.w / 2, v.y + v.h / 2];
        var put = function (c, size, from, len) {
            return (size >= len) ? from + (len - size) / 2 : Math.min(Math.max(c - size / 2, from), from + len - size);
        };

        return { x: put(at[0] + step, o.w, v.x, v.w), y: put(at[1] + step, o.h, v.y, v.h) };
    }

    // ---- timeline editing (V3) ----

    // A clip's row on the tracks: clips split from one another share it
    // (l.row), any other clip has a row of its own (its id).
    function clipRowKey(l) {
        return String((l && (l.row !== undefined) && (l.row !== null) && (l.row !== '')) ? l.row : (l && l.id));
    }

    // The video layers on l's row, by their start.
    function clipRow(layers, l) {
        var key = clipRowKey(l);

        return (layers || []).filter(function (o) {
            return o && (o.type === 'video') && (clipRowKey(o) === key);
        }).sort(function (a, b) { return clipSpan(a).from - clipSpan(b).from; });
    }

    function clipFind(layers, id) {
        return (layers || []).filter(function (o) { return o && (o.type === 'video') && (o.id === id); })[0] || null;
    }

    // A dragged time on the grid or on a target within slack (trackSnap());
    // snapped says a target took it.
    function clipSnapTo(ms, o) {
        var at = trackSnap(ms, o.targets, o.slack || 0, o.fine);

        return { at: at, snapped: !o.fine && ((o.targets || []).indexOf(at) >= 0) && (Math.abs(at - ms) <= (o.slack || 0)) };
    }

    function clipTarget(at, o) {
        return !o.fine && ((o.targets || []).indexOf(at) >= 0);
    }

    // A change of clip id that may change its end: the clips after it on
    // its row (starting at or after its old end) follow by as much, so a
    // row with no gap keeps none. A patch that moves the start pulls none.
    // [{ id, patch }].
    function clipRipple(layers, id, patch) {
        var l = clipFind(layers, id), end, delta, out;

        if (!l) {
            return [];
        }

        out = [{ id: id, patch: patch }];

        if (patch.start !== undefined) {
            return out;
        }

        end = clipSpan(l).to;
        delta = Math.round(clipSpan(Object.assign({}, l, patch)).to - end);

        if (delta) {
            clipRow(layers, l).forEach(function (o) {
                if ((o.id !== id) && (clipSpan(o).from >= end - 1)) {
                    out.push({ id: o.id, patch: { start: Math.max(0, Math.round(clipSpan(o).from + delta)) } });
                }
            });
        }

        return out;
    }

    // A drag of dt ms on one end of clip id ('start' or 'end'): { patches,
    // at, source, snapped }, at the end's time on the timeline and source
    // its time in the file. The start trims the source in and keeps the end,
    // never before 0, the source's start or the clip before it on its row;
    // the end trims the source out, the clips after it follow, all of them
    // inside opts.max (the longest document). At least 0.1 s of source.
    // opts: { targets, slack, fine, max }. null for no such clip.
    function clipTrim(layers, id, grip, dt, opts) {
        var o = opts || {}, l = clipFind(layers, id), c, sp, max = Number(o.max) || MOTION_MAX, s, lo, hi, prev, tail, at, src, patch;

        if (!l) {
            return null;
        }

        c = clipLayer(l);
        sp = clipSpan(l);

        if (grip === 'start') {
            prev = 0;
            clipRow(layers, l).forEach(function (n) {
                var e = clipSpan(n).to;

                if ((n.id !== id) && (e <= sp.from + 1)) {
                    prev = Math.max(prev, e);
                }
            });
            lo = Math.max(prev, sp.from - c.from / c.speed);
            hi = sp.to - CLIP_MIN / c.speed;
            s = clipSnapTo(sp.from + dt, o);
            at = Math.round(clamp(s.at, lo, Math.max(lo, hi)));
            src = Math.round(clamp(c.from + (at - sp.from) * c.speed, 0, c.to - CLIP_MIN));
            patch = { start: at, from: src };

            return { patches: [{ id: id, patch: patch }], at: at, source: src, snapped: clipTarget(at, o) };
        }

        tail = 0;
        clipRow(layers, l).forEach(function (n) {
            var ns = clipSpan(n);

            if ((n.id !== id) && (ns.from >= sp.to - 1)) {
                tail = Math.max(tail, ns.to - sp.to);
            }
        });
        lo = sp.from + CLIP_MIN / c.speed;
        hi = Math.min(sp.from + (c.length - c.from) / c.speed, max - tail);
        s = clipSnapTo(sp.to + dt, o);
        at = clamp(s.at, lo, Math.max(lo, hi));
        src = Math.round(clamp(c.from + (at - sp.from) * c.speed, c.from + CLIP_MIN, Math.max(c.from + CLIP_MIN, c.length)));
        at = Math.round(sp.from + (src - c.from) / c.speed);

        return { patches: clipRipple(layers, id, { to: src }), at: at, source: src, snapped: clipTarget(at, o) };
    }

    // A drag of dt ms on the middle of clip id: { patches, at, snapped },
    // at the new start. Either end snaps; never before 0, over a
    // neighbour on its row or past opts.max.
    function clipMove(layers, id, dt, opts) {
        var o = opts || {}, l = clipFind(layers, id), sp, len, lo = 0, hi, nf, s1, s2;

        if (!l) {
            return null;
        }

        sp = clipSpan(l);
        len = sp.to - sp.from;
        hi = (Number(o.max) || MOTION_MAX) - len;
        clipRow(layers, l).forEach(function (n) {
            var ns = clipSpan(n);

            if (n.id === id) {
                return;
            }

            if (ns.to <= sp.from + 1) {
                lo = Math.max(lo, ns.to);
            } else if (ns.from >= sp.to - 1) {
                hi = Math.min(hi, ns.from - len);
            }
        });

        nf = sp.from + dt;
        s1 = clipSnapTo(nf, o);
        s2 = clipSnapTo(nf + len, o);

        if (s1.snapped && (!s2.snapped || (Math.abs(s1.at - nf) <= Math.abs(s2.at - nf - len)))) {
            nf = s1.at;
        } else if (s2.snapped) {
            nf = s2.at - len;
        } else {
            nf = s1.at;
        }

        nf = Math.round(clamp(nf, lo, Math.max(lo, hi)));

        return { patches: [{ id: id, patch: { start: nf } }], at: nf, snapped: clipTarget(nf, o) || clipTarget(nf + len, o) };
    }

    // Split clip l at document time t: { left, right }, left the patch of
    // the first part (its source out at t), right the second part as a new
    // layer with the id given, on the same source and row from t. The first
    // part keeps the entrance, the second the exit. null at rest, off the
    // clip or within 0.1 s of source of either end.
    function clipSplit(l, t, id) {
        var c = clipLayer(l), sp = clipSpan(l), src, right, row = clipRowKey(l), left;

        if ((t === null) || (t === undefined) || !(t > sp.from) || !(t < sp.to)) {
            return null;
        }

        src = Math.round(c.from + (t - sp.from) * c.speed);

        if ((src - c.from < CLIP_MIN) || (c.to - src < CLIP_MIN)) {
            return null;
        }

        right = clone(l);
        right.id = id;
        right.from = src;
        right.start = Math.round(sp.from + (src - c.from) / c.speed);
        right.row = row;
        left = { to: src, row: row };

        // The transition leads out of the clip's end, which is the second
        // part's now; the first meets it in a cut.
        if (l.transition) {
            left.transition = null;
        }

        if (l.anim) {
            right.anim = clone(l.anim);
            delete right.anim['in'];
            left.anim = clone(l.anim);
            delete left.anim.out;
        }

        return { left: left, right: right };
    }

    // The clip a Split without a target takes at document time t (the play
    // bar's button, the S key): the one selected clip when the playhead can
    // split it (clipSplit()'s rule), else the clip the playhead can split,
    // the lowest in the stack with clips on several rows; null for none. A
    // hidden or locked clip is never taken.
    function clipSplitPick(layers, selected, t) {
        var list = layers || [], picked, i;

        function can(l) {
            return !!l && (l.type === 'video') && !l.hidden && !l.locked && !!clipSplit(l, t, '');
        }

        picked = (selected || []).map(function (id) {
            return list.find(function (l) { return l.id === id; });
        }).filter(function (l) { return l && (l.type === 'video'); });

        if ((picked.length === 1) && can(picked[0])) {
            return picked[0].id;
        }

        for (i = 0; i < list.length; i++) {
            if (can(list[i])) {
                return list[i].id;
            }
        }

        return null;
    }

    // The shortest document that keeps a layer's motion whole: its
    // entrance, the loop's delay and a tenth for it to run, then its exit
    // with its delay, in a row (the exit runs back from the end,
    // motionSpans()); 0 for a layer with none.
    function clipMotionNeed(l) {
        var a = (l && l.anim) || {}, need = 0;

        if (a['in'] && a['in'].kind) {
            need += motionDelay(a['in']) + motionMs(a['in'], 800);
        }

        if (a.loop && a.loop.kind) {
            need += motionDelay(a.loop) + TRACK_MIN;
        }

        // An exit with its own end needs the timeline up to there.
        if (motionAt0(a) !== null) {
            return Math.max(need, motionAt0(a));
        }

        if (a.out && a.out.kind) {
            need += motionDelay(a.out) + motionMs(a.out, 800);
        }

        return need;
    }

    // The document's length that follows its clips: the last clip's end,
    // never before the motion of a shown layer that is not a clip (an end
    // card after the video), a tenth of a second up, inside
    // MOTION_MIN-MOTION_MAX; null with no clip. An animated picture that
    // ends last sets its own end, or the canvas would be blank between its
    // last picture and its first when it starts again.
    function clipLength(doc) {
        var layers = (doc && Array.isArray(doc.layers)) ? doc.layers : [], end, pics;

        if (!layers.some(function (l) { return l && (l.type === 'video'); })) {
            return null;
        }

        end = layers.reduce(function (n, l) {
            return (l && (l.type !== 'video') && !l.hidden) ? Math.max(n, clipMotionNeed(l)) : n;
        }, clipEnd(doc));
        pics = clipEnd({ layers: layers.filter(function (l) { return l && l.picture; }) });

        return clamp((pics >= end) ? Math.round(end) : Math.ceil(end / 100) * 100, MOTION_MIN, MOTION_MAX);
    }

    // The length of doc once the animated picture l is put on it: l's end
    // where nothing else moves on a canvas of one scene and nothing sounds,
    // else no shorter than it is.
    function clipPictureLength(doc, l) {
        var end = clamp(Math.round(clipSpan(l).to), MOTION_MIN, MOTION_MAX), dm = docMotion(doc);
        var others = ((doc && doc.layers) || []).some(function (o) { return o && (o.id !== l.id) && (o.type === 'video'); });

        return (others || hasMotion(doc) || (dm.base !== 'none') || (sceneCount(doc) > 1) || ((doc && doc.sounds) || []).length) ? Math.max(dm.duration, end) : end;
    }

    // The source times of a clip bar's n frames: the middles of n equal
    // parts of its cut, on a 0.1 s grid so a redraw finds them decoded; at
    // least one, at most CLIP_STRIP_MAX.
    function clipStripTimes(l, n) {
        var c = clipLayer(l), k = clamp(Math.round(Number(n) || 0), 1, CLIP_STRIP_MAX), out = [], i;

        for (i = 0; i < k; i++) {
            out.push(Math.floor((c.from + (c.to - c.from) * (i + 0.5) / k) / 100) * 100);
        }

        return out;
    }

    // The source time each visible clip shows in an animation's frame at
    // document time t (clipAt(): the trim and the speed), by layer id, in
    // whole milliseconds; null while t is off the clip's span. A still (t
    // null) waits for no frame: each clip paints its source in.
    function clipFramesAt(doc, t) {
        var out = {};

        if ((t === null) || (t === undefined)) {
            return out;
        }

        ((doc && doc.layers) || []).forEach(function (l) {
            var at;

            if ((l.type === 'video') && !l.hidden) {
                at = clipShowAt(doc.layers, l, t).at;
                out[l.id] = (at === null) ? null : Math.round(at);
            }
        });

        return out;
    }

    // The patches ([{ id, patch }]) put on doc's clips in place (inside an
    // editor change), then the length following them.
    function clipApply(doc, patches) {
        var length;

        (patches || []).forEach(function (p) {
            var l = clipFind(doc.layers, p.id);

            if (l) {
                Object.assign(l, p.patch);
            }
        });

        length = clipLength(doc);

        if (length !== null) {
            doc.motion = Object.assign({}, doc.motion || {}, { duration: length });
        }

        return doc;
    }

    // Which part of its source l is: { n, of } among the video layers on
    // the same file, by their start.
    function clipPart(layers, l) {
        var same = (layers || []).filter(function (o) { return o && (o.type === 'video') && (o.src === l.src); });

        same.sort(function (a, b) { return (clipSpan(a).from - clipSpan(b).from) || (String(a.id) < String(b.id) ? -1 : 1); });

        return { n: same.indexOf(l) + 1, of: same.length };
    }

    // The times on a row (clips by their start) where one source goes on in
    // the next clip with no gap: the cuts a split left.
    function clipJoins(row) {
        var out = [];

        (row || []).forEach(function (b, i) {
            var a = row[i - 1], ca, cb;

            if (!a) {
                return;
            }

            ca = clipLayer(a);
            cb = clipLayer(b);

            if ((a.src === b.src) && (ca.to === cb.from) && (ca.speed === cb.speed) && (Math.abs(clipSpan(a).to - cb.start) < 1)) {
                out.push(cb.start);
            }
        });

        return out;
    }

    // ---- effects and transitions (V5) ----

    // A clip's effects (l.fx): whole numbers in [min, max], 0 changes
    // nothing. The colour four take the Adjust tool's ranges and numbers;
    // blur and vignette are 0-100.
    var CLIP_FX = [['brightness', -100, 100], ['contrast', -100, 100], ['saturation', -100, 100], ['temperature', -100, 100], ['blur', 0, 100], ['vignette', 0, 100]];
    // Blur at 100: a standard deviation of this part of the box's shorter
    // side, so a clip blurs alike at any size.
    var CLIP_BLUR = 0.02;

    function clipFx(l) {
        var fx = (l && l.fx && (typeof l.fx === 'object')) ? l.fx : {}, out = {};

        CLIP_FX.forEach(function (d) {
            out[d[0]] = clamp(Math.round(Number(fx[d[0]]) || 0), d[1], d[2]);
        });

        return out;
    }

    function clipFxOn(l) {
        var fx = clipFx(l);

        return CLIP_FX.some(function (d) { return fx[d[0]] !== 0; });
    }

    // The clip's colour step as the Adjust tool's (colorMatrix()), null for
    // none; the stage's feColorMatrix and a saved frame's applyColor() take
    // the same numbers.
    function clipFxColor(l) {
        var fx = clipFx(l);

        return colorMatrix(colorValues({ adjust: { brightness: fx.brightness, contrast: fx.contrast, saturation: fx.saturation, temperature: fx.temperature } }));
    }

    // The blur's standard deviation in the layer's units, 0 for none.
    function clipFxBlur(l) {
        var b = clipFx(l).blur;

        return b ? Math.round(b / 100 * CLIP_BLUR * Math.min(Math.abs(Number(l.w) || 0), Math.abs(Number(l.h) || 0)) * 1000) / 1000 : 0;
    }

    function clipFxVignette(l) {
        return vignetteStops(clipFx(l).vignette);
    }

    // The transition out of a clip into the next one on its row (l.transition,
    // as a scene's: sceneTransition()), null for none.
    function clipTransition(l) {
        var tr = (l && l.transition && (typeof l.transition === 'object')) ? sceneTransition(l.transition) : null;

        return (tr && (tr.kind !== 'none')) ? tr : null;
    }

    // The shown clip after l on its row when it starts where l ends, or
    // before l when it ends where l starts (dir -1); null for none, so a
    // transition kept on a clip that no longer meets the next one plays
    // nothing.
    function clipTouching(layers, l, dir) {
        var row = clipRow(layers, l).filter(function (o) { return !o.hidden; }), i = row.indexOf(l), o = row[i + (dir || 1)];

        if ((i < 0) || !o) {
            return null;
        }

        return (Math.abs(((dir === -1) ? clipSpan(o).to : clipSpan(l).to) - ((dir === -1) ? clipSpan(l).from : clipSpan(o).from)) < 1) ? o : null;
    }

    // How long l's transition runs: its time, never longer than the clip it
    // leads into; 0 with no transition or no clip meeting it.
    function clipTransitionMs(layers, l) {
        var tr = clipTransition(l), next = tr ? clipTouching(layers, l, 1) : null, sp;

        if (!next) {
            return 0;
        }

        sp = clipSpan(next);

        return Math.min(tr.ms, sp.to - sp.from);
    }

    // How the clip leading out (a) and the one coming in (b) are drawn at
    // progress p, each in its own box: { from, to }, each { alpha, x, y,
    // scale, clip } (clip in the box's own units, null for whole). The
    // scenes' states (sceneTransitionAt()) draw the new one over the old;
    // when a is the upper layer, fade, wipe and zoom take a away instead,
    // so the change shows either way.
    function clipTransitionStates(kind, p, a, b, aAbove) {
        var from = sceneTransitionAt(kind, p, Math.abs(a.w), Math.abs(a.h)).from, to = sceneTransitionAt(kind, p, Math.abs(b.w), Math.abs(b.h)).to;

        from = Object.assign({ alpha: 1, x: 0, y: 0, scale: 1 }, from || {}, { clip: null });
        p = clamp(p, 0, 1);

        if (aAbove && (kind === 'wipe')) {
            from.clip = { x: Math.abs(a.w) * p, y: 0, w: Math.abs(a.w) * (1 - p), h: Math.abs(a.h) };
            to.clip = null;
        } else if (aAbove && ((kind === 'fade') || (kind === 'zoom'))) {
            from.alpha = 1 - p;
            to.alpha = 1;
        }

        return { from: from, to: to };
    }

    // What clip l shows at document time t: the source time (null for
    // nothing) and, while a transition runs, its drawing state (else null).
    // The clip leading out holds its last frame (to - 1, as clipAt() ends)
    // over the first ms of the next one; no clip's span changes.
    function clipShowAt(layers, l, t) {
        var at = clipAt(l, t), other, ms, p, states, idx;

        // The loop of a 3D drawing shows nothing over the drawing at rest,
        // nor over a hidden one.
        if (l.loop3d && (layers || []).some(function (o) { return o && (o.id === l.loop3d) && ((t === null) || (t === undefined) || !!o.hidden); })) {
            return { at: null, state: null };
        }

        if ((t === null) || (t === undefined)) {
            return { at: at, state: null };
        }

        idx = function (o) { return (layers || []).indexOf(o); };

        if (at !== null) {
            other = clipTouching(layers, l, -1);
            ms = other ? clipTransitionMs(layers, other) : 0;

            if (ms && (t - clipSpan(l).from < ms)) {
                p = easeAt('in-out', (t - clipSpan(l).from) / ms);
                states = clipTransitionStates(clipTransition(other).kind, p, other, l, idx(other) > idx(l));

                return { at: at, state: states.to };
            }

            return { at: at, state: null };
        }

        other = clipTouching(layers, l, 1);
        ms = other ? clipTransitionMs(layers, l) : 0;

        if (ms && (t >= clipSpan(other).from) && (t - clipSpan(other).from < ms)) {
            p = easeAt('in-out', (t - clipSpan(other).from) / ms);
            states = clipTransitionStates(clipTransition(l).kind, p, l, other, idx(l) > idx(other));

            return { at: clipLayer(l).to - 1, state: states.from };
        }

        return { at: null, state: null };
    }

    // A clip's frame for picture in picture: rounded corners (radius in the
    // layer's units, at most half the shorter side) and a border in one of
    // CLIP_BORDERS, drawn inside the box, its width a share of the shorter
    // side. The stage and a save draw from these numbers.
    var CLIP_BORDERS = ['#ffffff', '#000000', '#e53935', '#1e88e5'];

    function clipFrame(l) {
        var side = Math.min(Math.abs(Number(l && l.w) || 0), Math.abs(Number(l && l.h) || 0));
        var radius = Math.round(clamp(Number(l && l.radius) || 0, 0, side / 2));
        var border = (l && (CLIP_BORDERS.indexOf(l.border) >= 0)) ? l.border : '';

        return { radius: radius, border: border, width: border ? Math.max(2, Math.round(side * 0.015)) : 0 };
    }

    // The clip panel's transition tiles, in the screen's order; the scenes
    // keep SCENE_TRANSITIONS.
    var CLIP_TRANSITIONS = ['none', 'fade', 'slide', 'wipe', 'zoom'];

    var CLIP = {
        CLIP_SPEEDS: CLIP_SPEEDS, CLIP_TYPES: CLIP_TYPES, CLIP_MIN: CLIP_MIN, clipLayer: clipLayer, clipSpan: clipSpan, clipAt: clipAt,
        clipFit: clipFit, clipCanvas: clipCanvas, clipNew: clipNew, clipReplace: clipReplace, clipEnd: clipEnd, clipSound: clipSound, clipDetach: clipDetach, clipDetached: clipDetached, clipDetachWhy: clipDetachWhy, clipDetachList: clipDetachList, clipType: clipType, importKind: importKind, heicFile: heicFile, pasteChoice: pasteChoice, dropTakes: dropTakes, dropPlace: dropPlace, dropAddress: dropAddress,
        clipRowKey: clipRowKey, clipRow: clipRow, clipRipple: clipRipple, clipTrim: clipTrim, clipMove: clipMove, clipSplit: clipSplit, clipSplitPick: clipSplitPick, clipLength: clipLength, clipPictureLength: clipPictureLength,
        clipApply: clipApply, clipPart: clipPart, clipJoins: clipJoins, clipMotionNeed: clipMotionNeed, CLIP_STRIP_MAX: CLIP_STRIP_MAX, clipStripTimes: clipStripTimes,
        clipFramesAt: clipFramesAt, CLIP_FX: CLIP_FX, clipFx: clipFx, clipFxOn: clipFxOn, clipFxColor: clipFxColor, clipFxBlur: clipFxBlur,
        clipFxVignette: clipFxVignette, clipTransition: clipTransition, clipTouching: clipTouching, clipTransitionMs: clipTransitionMs,
        clipTransitionStates: clipTransitionStates, clipShowAt: clipShowAt, CLIP_BORDERS: CLIP_BORDERS, clipFrame: clipFrame, CLIP_TRANSITIONS: CLIP_TRANSITIONS
    };

    // ---- MIX (pg_image_editor_mix.js) ----

    // An animation's sound in its MP4 or WebM: the sounds mixed into one
    // stereo track at 48 kHz by an OfflineAudioContext, then AAC (MP4) or
    // Opus (WebM) at 128 kbit/s through the browser's AudioEncoder.
    var MIX_RATE = 48000;
    var MIX_CHANNELS = 2;
    var MIX_BITRATE = 128000;
    var MIX_CODECS = { mp4: { codec: 'mp4a.40.2', name: 'AAC', kind: 'aac' }, webm: { codec: 'opus', name: 'Opus', kind: 'opus' } };

    // What the mix plays for sounds (M.soundList()) over total ms: per heard
    // sound its file, when it starts in the output, where in the file and
    // for how long (ms), and its gain as [time, gain] corners (output
    // time) between which it ramps linearly. A sound past the end, muted,
    // silent or shorter than 1 ms is left out; one running past the end
    // is cut there.
    function mixPlan(sounds, total) {
        total = Math.max(0, Number(total) || 0);

        return (sounds || []).map(function (s) {
            var sp = soundSpan(s), stop = Math.min(sp.to, total), times = [];

            if (s.muted || (s.volume <= 0) || (stop - sp.from < 1)) {
                return null;
            }

            [sp.from, sp.from + s.fadeIn, sp.to - s.fadeOut, stop].forEach(function (k) {
                k = Math.max(sp.from, Math.min(stop, k));

                if (times.indexOf(k) < 0) {
                    times.push(k);
                }
            });
            times.sort(function (a, b) { return a - b; });

            return {
                src: s.src, when: sp.from, offset: s.from, dur: stop - sp.from,
                gains: times.map(function (k) { return [k, Math.round(soundGain(s, k) * 1000) / 1000]; })
            };
        }).filter(Boolean);
    }

    // The files a plan needs, each once.
    function mixSources(plan) {
        var out = [];

        plan.forEach(function (p) {
            if (out.indexOf(p.src) < 0) {
                out.push(p.src);
            }
        });

        return out;
    }

    // The names the dialog lists after "Add sound", each once, in order.
    function mixNames(sounds, total) {
        var heard = mixPlan(sounds, total).map(function (p) { return p.src; }), out = [];

        (sounds || []).forEach(function (s) {
            if ((heard.indexOf(s.src) >= 0) && s.name && (out.indexOf(s.name) < 0)) {
                out.push(s.name);
            }
        });

        return out;
    }

    // Sample frames of ms at rate.
    function mixFrames(ms, rate) {
        return Math.max(1, Math.ceil(Math.max(0, Number(ms) || 0) * (rate || MIX_RATE) / 1000));
    }

    // The sound's share of the file: the bit rate over ms and a few bytes
    // of index per packet (AAC's 1024 samples, Opus's 20 ms).
    function mixBytes(ms, format) {
        var packets = (format === 'webm') ? Math.ceil(ms / 20) : Math.ceil(ms * MIX_RATE / 1000 / 1024);

        return Math.round(Math.max(0, ms) * MIX_BITRATE / 8000) + packets * 8;
    }

    // Whether a format carries sound: only the video formats do.
    function mixCarries(format) {
        return !!(ANIM_FORMATS[format] && ANIM_FORMATS[format].video && MIX_CODECS[format]);
    }

    // The encoder's audio settings for a format (the begin message), or
    // null where it carries none.
    function mixConfig(format) {
        var c = mixCarries(format) ? MIX_CODECS[format] : null;

        return c ? { codec: c.codec, kind: c.kind, rate: MIX_RATE, channels: MIX_CHANNELS, bitrate: MIX_BITRATE } : null;
    }

    var MIX = {
        MIX_RATE: MIX_RATE, MIX_CHANNELS: MIX_CHANNELS, MIX_BITRATE: MIX_BITRATE, MIX_CODECS: MIX_CODECS,
        mixPlan: mixPlan, mixSources: mixSources, mixNames: mixNames, mixFrames: mixFrames, mixBytes: mixBytes,
        mixCarries: mixCarries, mixConfig: mixConfig
    };

    // ---- UPLOAD (pg_image_editor_upload.js) ----

    // A file larger than one part goes to the server in parts, each one
    // request (pg_image_editor_upload_limits()); a broken upload goes on
    // from the bytes the server holds.
    var UPLOAD_TRIES = 6;

    // Whether a file of size bytes goes in parts of part bytes.
    function uploadChunked(size, part) {
        return (part > 0) && (size > part);
    }

    // The part to send once the server holds received bytes, null when
    // the file is all there.
    function uploadNext(size, part, received) {
        var at = Math.max(0, Math.floor(Number(received) || 0));

        if (!(part > 0) || (at >= size)) {
            return null;
        }

        return { offset: at, length: Math.min(part, size - at) };
    }

    // Every part of a file in order: [{ offset, length }].
    function uploadParts(size, part) {
        var out = [], next = uploadNext(size, part, 0);

        while (next) {
            out.push(next);
            next = uploadNext(size, part, next.offset + next.length);
        }

        return out;
    }

    // The wait in ms before try n (1 the first retry): 1, 2, 4, 8 then
    // 15 s.
    function uploadDelay(n) {
        return Math.min(15000, 1000 * Math.pow(2, Math.max(0, (Number(n) || 1) - 1)));
    }

    // Where a file picked again goes on: its kind, where it lands and the
    // file itself (name, size, time); '' for bytes made here (a Blob has
    // no name), which cannot be picked again.
    function uploadKey(kind, where, file) {
        if (!file || (typeof file.name !== 'string') || !file.name || !(file.size > 0)) {
            return '';
        }

        return ['pgie-upload', kind, where || '', file.name, file.size, file.lastModified || 0].join('|');
    }

    // Whether a file fits the largest the server takes (0: none known).
    function uploadFits(size, max) {
        return !(max > 0) || (size <= max);
    }

    var UPLOAD = {
        UPLOAD_TRIES: UPLOAD_TRIES, uploadChunked: uploadChunked, uploadNext: uploadNext, uploadParts: uploadParts,
        uploadDelay: uploadDelay, uploadKey: uploadKey, uploadFits: uploadFits
    };

    // ---- PHONE (pg_image_editor_phone.js) ----

    // Whether a phone's sheet shows the rows under its play bar: once the
    // document holds a shown clip (without one the panel's fields do it).
    function phoneRows(layers) {
        return (layers || []).some(function (l) { return !!l && (l.type === 'video') && !l.hidden; });
    }

    // The folded sounds' line: its label key and the count it names.
    function phoneSoundLine(n) {
        n = Math.max(0, Math.floor(Number(n) || 0));

        return { key: (n === 1) ? 'phoneSoundsOne' : 'phoneSounds', n: n };
    }

    var PHONE = { phoneRows: phoneRows, phoneSoundLine: phoneSoundLine };

    // ---- GROUP (pg_image_editor_layers.js) ----

    // Layer groups live on the layers themselves: l.grp lists the groups a
    // layer is in, the outermost first (['g1', 'g2']: g2 inside g1). There
    // is no group entry anywhere else, so a scene's layers carry their
    // groups and a document without grp opens as before. A group has no
    // look of its own: the layers draw as they did ungrouped. Its members
    // lie next to each other in doc.layers (groupTidy()).

    // The groups a layer is in, the outermost first; [] for none.
    function groupPath(l) {
        return (l && Array.isArray(l.grp)) ? l.grp.filter(function (g) { return (typeof g === 'string') && (g !== ''); }) : [];
    }

    // The ids of the layers in group gid, bottom first.
    function groupMembers(layers, gid) {
        return (layers || []).filter(function (l) { return groupPath(l).indexOf(gid) >= 0; }).map(function (l) { return l.id; });
    }

    function layerById(layers, id) {
        for (var i = 0; i < (layers || []).length; i++) {
            if (layers[i].id === id) {
                return layers[i];
            }
        }

        return null;
    }

    // What layer id belongs to at depth d: the members of its group there,
    // or the layer alone below its last group.
    function groupItem(layers, id, d) {
        var path = groupPath(layerById(layers, id));

        return (d < path.length) ? groupMembers(layers, path[d]) : [id];
    }

    function sameSet(a, b) {
        return (a.length === b.length) && a.every(function (x) { return b.indexOf(x) >= 0; });
    }

    function commonPath(paths) {
        var out = paths.length ? paths[0].slice() : [];

        paths.forEach(function (p) {
            var i = 0;

            while ((i < out.length) && (i < p.length) && (out[i] === p[i])) {
                i++;
            }

            out.length = i;
        });

        return out;
    }

    // The group a selection sits in: its layers' shared groups, without the
    // ones it holds whole (a picked group is an item of its parent). picked
    // are layer objects, all the layers of the document.
    function groupScope(layers, picked) {
        var ids = (picked || []).map(function (l) { return l.id; }), scope = commonPath((picked || []).map(groupPath));

        while (scope.length && groupMembers(layers, scope[scope.length - 1]).every(function (id) { return ids.indexOf(id) >= 0; })) {
            scope.pop();
        }

        return scope;
    }

    function pickedLayers(layers, ids) {
        return (layers || []).filter(function (l) { return (ids || []).indexOf(l.id) >= 0; });
    }

    // The depth a press on layer id picks at, by the selection sel: inside
    // the group the selection sits in, else the outermost group.
    function groupDepth(layers, sel, id) {
        var scope = (sel && sel.length) ? groupScope(layers, pickedLayers(layers, sel)) : [];

        return commonPath([scope, groupPath(layerById(layers, id))]).length;
    }

    // The selection a press on layer id (not selected) makes: its whole
    // outermost group, or, while the selection sits inside a group, the
    // item of that group it lies in.
    function groupPick(layers, sel, id) {
        return groupItem(layers, id, groupDepth(layers, sel, id));
    }

    // A click on layer id while it is selected: when the selection is just
    // the group it shows, one level in (the group inside, or the layer);
    // null when there is nothing deeper.
    function groupDeeper(layers, sel, id) {
        var path = groupPath(layerById(layers, id));

        for (var d = 0; d < path.length; d++) {
            if (sameSet(sel, groupItem(layers, id, d))) {
                return groupItem(layers, id, d + 1);
            }
        }

        return null;
    }

    // Shift and a press on layer id: its item added to the selection, or
    // taken out when every layer of it is already in.
    function groupToggle(layers, sel, id) {
        var item = groupItem(layers, id, groupDepth(layers, sel, id));

        if (item.every(function (x) { return sel.indexOf(x) >= 0; })) {
            return sel.filter(function (x) { return item.indexOf(x) < 0; });
        }

        return sel.concat(item.filter(function (x) { return sel.indexOf(x) < 0; }));
    }

    // Layer ids widened to their outermost groups (a selection box).
    function groupExpand(layers, ids) {
        var out = [];

        (ids || []).forEach(function (id) {
            groupItem(layers, id, 0).forEach(function (x) {
                if (out.indexOf(x) < 0) {
                    out.push(x);
                }
            });
        });

        return out;
    }

    // A group id used by no layer of the document, its scenes included.
    function groupNewId(doc) {
        var used = {}, n = 1;
        var mark = function (list) {
            (list || []).forEach(function (l) { groupPath(l).forEach(function (g) { used[g] = true; }); });
        };

        mark(doc.layers);
        (Array.isArray(doc.scenes) ? doc.scenes : []).forEach(function (s) { mark(s && s.layers); });

        while (used['g' + n]) {
            n++;
        }

        return 'g' + n;
    }

    // The layers as a tree, each group's members gathered where its topmost
    // member lies: { kids } of { group, kids } and { layer }, the top first.
    function groupTree(layers) {
        var root = { kids: [] };

        (layers || []).slice().reverse().forEach(function (l) {
            var at = root;

            groupPath(l).forEach(function (g) {
                var next = null;

                at.kids.forEach(function (k) {
                    if (k.group === g) {
                        next = k;
                    }
                });

                if (!next) {
                    next = { group: g, kids: [] };
                    at.kids.push(next);
                }

                at = next;
            });
            at.kids.push({ layer: l });
        });

        return root;
    }

    // A tree back to layers, the bottom first.
    function groupFlat(node) {
        var out = [];

        node.kids.slice().reverse().forEach(function (k) {
            out = out.concat(k.layer ? [k.layer] : groupFlat(k));
        });

        return out;
    }

    // The layers with every group of fewer than two layers taken out and
    // each group's members next to each other (where the topmost one is).
    // An ordered, tidy list comes back in the same order.
    function groupTidy(layers) {
        var count = {};

        (layers || []).forEach(function (l) {
            groupPath(l).forEach(function (g) { count[g] = (count[g] || 0) + 1; });
        });

        return groupFlat(groupTree((layers || []).map(function (l) {
            var path = groupPath(l).filter(function (g) { return count[g] > 1; });
            var stale = l.gfx ? Object.keys(l.gfx).filter(function (g) { return path.indexOf(g) < 0; }) : [];
            // A clipping mask's mark goes with its group (clipMaskTidy()).
            var unclip = !!l.clipMask && !clipMarkOn(l, path);
            // A laid frame's layout goes with its group: an ungrouped one is
            // a plain frame.
            var unlay = !!l.layout && (path.indexOf(l.layout.g) < 0);

            if ((!l.grp || (path.length && (path.length === l.grp.length))) && !stale.length && !unclip && !unlay) {
                return l;
            }

            var c = clone(l);

            if (unclip) {
                delete c.clipMask;
            }

            if (unlay) {
                delete c.layout;
            }

            if (path.length) {
                c.grp = path;
            } else {
                delete c.grp;
            }

            // A group's look (gfx) goes with the group.
            stale.forEach(function (g) { fxPut(c, g, null); });

            return c;
        })));
    }

    // The selected ids grouped as gid: the items they make in the group
    // they sit in (a layer, or a whole group inside it) become one group
    // there, on the place of the topmost. Null for fewer than two items.
    function groupMake(layers, ids, gid) {
        var picked = pickedLayers(layers, ids), scope = groupScope(layers, picked), d = scope.length, keys = [];
        var keyOf = function (l) {
            var path = groupPath(l);

            return (path.length > d) ? 'g:' + path[d] : 'l:' + l.id;
        };
        var inside = function (l) {
            return commonPath([groupPath(l), scope]).length === d;
        };

        picked.forEach(function (l) {
            if (keys.indexOf(keyOf(l)) < 0) {
                keys.push(keyOf(l));
            }
        });

        if (keys.length < 2) {
            return null;
        }

        return groupTidy(layers.map(function (l) {
            if (!inside(l) || (keys.indexOf(keyOf(l)) < 0)) {
                return l;
            }

            var c = clone(l), path = groupPath(l);

            c.grp = path.slice(0, d).concat([gid], path.slice(d));

            return c;
        }));
    }

    // The group gid taken apart: its layers stay where they are, in the
    // groups around it.
    function groupBreak(layers, gid) {
        return groupTidy((layers || []).map(function (l) {
            if (groupPath(l).indexOf(gid) < 0) {
                return l;
            }

            var c = clone(l);

            c.grp = groupPath(l).filter(function (g) { return g !== gid; });

            return c;
        }));
    }

    // The group Ungroup takes apart: the outermost one the selection holds
    // whole; '' when it holds none.
    function groupOfSelection(layers, ids) {
        var picked = pickedLayers(layers, ids), scope = groupScope(layers, picked), path = commonPath(picked.map(groupPath));

        return (picked.length && (path.length > scope.length)) ? path[scope.length] : '';
    }

    // The selected ids moved in the stack ('top', 'up', 'down', 'bottom')
    // as items of the group they sit in: a picked group moves whole and a
    // member stays inside its group.
    function groupReorder(layers, ids, how) {
        var picked = pickedLayers(layers, ids), scope = groupScope(layers, picked), root = groupTree(groupTidy(layers)), at = root;

        scope.forEach(function (g) {
            at = at.kids.filter(function (k) { return k.group === g; })[0] || at;
        });

        var key = function (k) { return k.layer ? 'l:' + k.layer.id : 'g:' + k.group; };
        var chosen = picked.map(function (l) {
            var path = groupPath(l);

            return (path.length > scope.length) ? 'g:' + path[scope.length] : 'l:' + l.id;
        });
        var nodes = at.kids.slice().reverse().map(function (k) { return { id: key(k), node: k }; });

        at.kids = reorder(nodes, chosen, how).reverse().map(function (n) { return n.node; });

        return groupFlat(root);
    }

    // Copies of layers list (clones) with their groups renamed to new ids
    // from doc, the groups around the copied ones dropped (the copies go
    // on top of the stack). layers are the document's.
    function groupCopy(doc, list) {
        var scope = groupScope(doc.layers, list), names = {}, probe = { layers: (doc.layers || []).slice(), scenes: doc.scenes };

        return list.map(function (o) {
            var c = clone(o), path = groupPath(o).slice(scope.length).map(function (g) {
                if (!names[g]) {
                    names[g] = groupNewId(probe);
                    probe.layers.push({ grp: [names[g]] });
                }

                return names[g];
            });

            if (path.length) {
                c.grp = path;
            } else {
                delete c.grp;
            }

            // A clipping mask's mark under its group's new id; none for a
            // group left behind.
            delete c.clipMask;

            if (o.clipMask && names[o.clipMask]) {
                c.clipMask = names[o.clipMask];
            }

            // A laid frame's layout under its group's new id; none for a
            // group left behind.
            delete c.layout;

            if (o.layout && names[o.layout.g]) {
                c.layout = Object.assign(clone(o.layout), { g: names[o.layout.g] });
            }

            // The look of a copied group under its new id; the groups
            // left behind keep theirs.
            delete c.gfx;
            groupPath(o).forEach(function (g) {
                if (names[g] && o.gfx && o.gfx[g]) {
                    fxPut(c, names[g], clone(o.gfx[g]));
                }
            });

            return c;
        });
    }

    // The layers list's rows, the top first: { group, depth, count, open }
    // for a group (clip: true for a clipping group) and { id, depth } for a
    // layer (mask: true for a clipping mask); a closed group hides its
    // members. open: group id => true.
    function groupRows(layers, open) {
        var rows = [];
        var walk = function (node, depth) {
            node.kids.forEach(function (k) {
                if (k.layer) {
                    rows.push(clipMarkOn(k.layer, groupPath(k.layer)) ? { id: k.layer.id, depth: depth, mask: true } : { id: k.layer.id, depth: depth });
                    return;
                }

                var on = !!(open && open[k.group]), flat = groupFlat(k), row = { group: k.group, depth: depth, count: flat.length, open: on };

                if (flat.some(function (l) { return l.clipMask === k.group; })) {
                    row.clip = true;
                }

                rows.push(row);

                if (on) {
                    walk(k, depth + 1);
                }
            });
        };

        walk(groupTree(layers), 0);

        return rows;
    }

    // The number in a group id ('g3' -> 3) for its name in the list.
    function groupNumber(gid) {
        var m = /^g(\d+)$/.exec(String(gid));

        return m ? parseInt(m[1], 10) : 0;
    }

    // Whether Group and Ungroup are offered for the selection.
    function groupCan(layers, ids) {
        var gid = 'g0';

        return { group: !!groupMake(layers, ids, gid), ungroup: !!groupOfSelection(layers, ids) };
    }

    // -- a group's own look: opacity and Animate's keys (GC1b) --
    //
    // A group's own opacity and keys sit on each of its members as
    // l.gfx[gid] = { opacity, keys }, the same on every one, so a layer
    // carries all it needs to be drawn (the server's draw reads it alone)
    // and a scene's layers carry their groups' looks. Nothing for a group
    // at opacity 1 without keys. The opacity multiplies each member's own;
    // the keys move, turn, scale and fade the members round the group's
    // centre, over each member's own motion.

    // l's gfx with gid set to val, or taken out for null (changes l).
    function fxPut(l, gid, val) {
        var m = Object.assign({}, l.gfx || {});

        if (val) {
            m[gid] = val;
        } else {
            delete m[gid];
        }

        if (Object.keys(m).length) {
            l.gfx = m;
        } else {
            delete l.gfx;
        }
    }

    // A group's own opacity from its entry o: 1 without one.
    function fxOpacity(o) {
        return (o && (o.opacity !== undefined) && (o.opacity !== null)) ? clamp(keyNumber(o.opacity, 1), 0, 1) : 1;
    }

    function fxOf(l, gid) {
        var o = l && l.gfx && l.gfx[gid];

        return (o && (typeof o === 'object')) ? o : null;
    }

    // Group gid's own look: { opacity, keys, blend } (keys cleaned,
    // keyList(); blend '' for normal, blendOf()).
    function groupFx(layers, gid) {
        var own = null;

        (layers || []).forEach(function (l) {
            if (!own && (groupPath(l).indexOf(gid) >= 0)) {
                own = fxOf(l, gid);
            }
        });

        return {
            opacity: fxOpacity(own),
            keys: keyList({ anim: { keys: (own && Array.isArray(own.keys)) ? own.keys : [] } }),
            blend: blendOf(own)
        };
    }

    // The layers with group gid's look changed by patch ({ opacity, keys,
    // blend }) on every member; nothing left at opacity 1 without keys or
    // a blend.
    function groupFxSet(layers, gid, patch) {
        var fx = Object.assign(groupFx(layers, gid), patch || {}), val = {};

        fx.opacity = clamp(keyNumber(fx.opacity, 1), 0, 1);
        fx.keys = keyList({ anim: { keys: fx.keys || [] } });
        fx.blend = blendOf(fx);

        if (fx.opacity < 1) {
            val.opacity = fx.opacity;
        }

        if (fx.keys.length) {
            val.keys = fx.keys;
        }

        if (fx.blend) {
            val.blend = fx.blend;
        }

        return (layers || []).map(function (l) {
            if (groupPath(l).indexOf(gid) < 0) {
                return l;
            }

            var c = clone(l);

            fxPut(c, gid, Object.keys(val).length ? clone(val) : null);

            return c;
        });
    }

    // The opacity l's groups give it: their own opacities multiplied.
    function groupAlpha(l) {
        return groupPath(l).reduce(function (a, g) {
            return a * fxOpacity(fxOf(l, g));
        }, 1);
    }

    // l as it is drawn: a copy with its groups' opacity on its own; l
    // itself when its groups do not fade it.
    function groupLook(l) {
        var a = groupAlpha(l);

        return (a >= 1) ? l : Object.assign({}, l, { opacity: ((l.opacity === undefined) ? 1 : keyNumber(l.opacity, 1)) * a });
    }

    // The group ids pick when they are exactly one whole group's layers
    // (its own size, turn, opacity and keys then apply); '' otherwise.
    function groupPicked(layers, ids) {
        var gid = groupOfSelection(layers, ids);

        return (gid && sameSet(groupMembers(layers, gid), ids || [])) ? gid : '';
    }

    // The box round group gid's layers, turned ones by their corners.
    function groupBox(layers, gid) {
        return bounds((layers || []).filter(function (l) { return groupPath(l).indexOf(gid) >= 0; }));
    }

    // list (layers) scaled from box to nb as one, proportions kept by
    // nb's width: each centre keeps its place in the box, each size grows
    // as the box; turns stay. Copies with the new x, y, w, h.
    function groupScale(list, box, nb) {
        var f = (box && (box.w > 0)) ? nb.w / box.w : 1;

        return (list || []).map(function (l) {
            var c = clone(l), cx = nb.x + (l.x + l.w / 2 - box.x) * f, cy = nb.y + (l.y + l.h / 2 - box.y) * f;

            c.w = l.w * f;
            c.h = l.h * f;
            c.x = cx - c.w / 2;
            c.y = cy - c.h / 2;

            return c;
        });
    }

    function turnWrap(a) {
        a = ((a + 180) % 360 + 360) % 360 - 180;

        return (a === -180) ? 180 : a;
    }

    // list (layers) turned as one by deg (clockwise) round cx, cy: each
    // centre turns, each own turn grows by deg (in -180..180). Copies.
    function groupTurn(list, cx, cy, deg) {
        var a = deg * Math.PI / 180, cos = Math.cos(a), sin = Math.sin(a);

        return (list || []).map(function (l) {
            var c = clone(l), dx = l.x + l.w / 2 - cx, dy = l.y + l.h / 2 - cy;

            c.x = cx + dx * cos - dy * sin - l.w / 2;
            c.y = cy + dx * sin + dy * cos - l.h / 2;
            c.rot = turnWrap((Number(l.rot) || 0) + deg);

            return c;
        });
    }

    // st (a state round the point cx, cy) carried by k ({ x, y, scale,
    // rot }, a state round gx, gy): the point turns and scales round gx, gy
    // and moves by k.x, k.y. fade multiplies the opacity too. The result is
    // a state round cx, cy again.
    function motionAround(st, cx, cy, gx, gy, k, fade) {
        var a = k.rot * Math.PI / 180, px = cx + st.x - gx, py = cy + st.y - gy;

        return Object.assign({}, st, {
            x: gx + k.x + k.scale * (px * Math.cos(a) - py * Math.sin(a)) - cx,
            y: gy + k.y + k.scale * (px * Math.sin(a) + py * Math.cos(a)) - cy,
            scale: st.scale * k.scale,
            rot: st.rot + k.rot,
            opacity: fade ? st.opacity * k.opacity : st.opacity
        });
    }

    // Layer l at playhead t as motionAt() gives it, with the motion of the
    // layer or group it is attached to (ATTACH below) and then its groups'
    // keys composed over it, the innermost first: each moves, turns and
    // scales round its group's centre at rest and fades. The result is a
    // state round l's own centre, so the stage, the export and a press's
    // restPoint() read it as before. layers: the document's (the groups'
    // boxes, the targets). seen: the attachments walked so far; skip: the
    // count of outer groups left out (attachOver()).
    function groupMotionAt(layers, l, t, end, seen, skip) {
        var st = motionAt(l, t, end), path = groupPath(l), cx = l.x + l.w / 2, cy = l.y + l.h / 2;

        if ((t === null) || (t === undefined)) {
            return st;
        }

        st = attachOver(layers, l, st, t, end, seen);

        // skip: the outer groups a follower shares with this target; the
        // follower's own pass composes them once.
        for (var i = path.length - 1; i >= (skip || 0); i--) {
            var fx = fxOf(l, path[i]), k = (fx && Array.isArray(fx.keys) && fx.keys.length) ? keyAt({ anim: { keys: fx.keys } }, t) : null, b;

            if (!k) {
                continue;
            }

            b = groupBox(layers, path[i]) || { x: cx, y: cy, w: 0, h: 0 };
            st = motionAround(st, cx, cy, b.x + b.w / 2, b.y + b.h / 2, k, true);
        }

        return st;
    }

    // The box round group gid's layers where they show at t: each at its
    // place, size and turn then (groupMotionAt()); null while none of them
    // is away from its rest place, and without a group.
    function groupBoxAt(layers, gid, t, end) {
        var moved = false, list = (layers || []).filter(function (l) { return groupPath(l).indexOf(gid) >= 0; }).map(function (l) {
            var st = groupMotionAt(layers, l, t, end), w = l.w * st.scale, h = l.h * st.scale;

            moved = moved || !!(st.x || st.y);

            return Object.assign({}, l, { x: l.x + l.w / 2 + st.x - w / 2, y: l.y + l.h / 2 + st.y - h / 2, w: w, h: h, rot: (Number(l.rot) || 0) + st.rot });
        });

        return moved ? bounds(list) : null;
    }

    // The layers with group gid's key at t set by patch (keySet()).
    function groupKeySet(layers, gid, t, patch, end) {
        return groupFxSet(layers, gid, { keys: keySet({ anim: { keys: groupFx(layers, gid).keys } }, t, patch, end) });
    }

    // Group gid as the Path tab reads a layer: id 'group:<gid>', its box at
    // rest and its keys.
    function groupKeyLayer(layers, gid) {
        var b = groupBox(layers, gid) || { x: 0, y: 0, w: 0, h: 0 };

        return { id: 'group:' + gid, type: 'group', x: b.x, y: b.y, w: b.w, h: b.h, rot: 0, anim: { keys: groupFx(layers, gid).keys } };
    }

    // A move recorded with group gid picked (recordApply() on the group's
    // keys): the group's keys replaced in the recorded span, one motion
    // for every member; the members' own keys stay as they are.
    // { layers, end }.
    function groupRecordApply(layers, gid, samples, end, px) {
        var res = recordApply(groupKeyLayer(layers, gid), samples, end, px);

        return { layers: groupFxSet(layers, gid, { keys: res.keys }), end: res.end };
    }

    // The ids of group gid's members that move on keys of their own.
    function groupOwnPaths(layers, gid) {
        return (layers || []).filter(function (l) {
            return (groupPath(l).indexOf(gid) >= 0) && (keyList(l).length > 0);
        }).map(function (l) { return l.id; });
    }

    // The layers with the own keys of group gid's members removed (an
    // anim left with nothing goes); the group's keys and every other
    // motion stay.
    function groupDropPaths(layers, gid) {
        return (layers || []).map(function (l) {
            if ((groupPath(l).indexOf(gid) < 0) || !l.anim || !l.anim.keys) {
                return l;
            }

            var c = clone(l);

            delete c.anim.keys;

            if (!Object.keys(c.anim).length) {
                delete c.anim;
            }

            return c;
        });
    }

    // The tracks' rows, the top first: every group open (groupRows()), a
    // group's row above its members.
    function groupTrackRows(layers) {
        var open = {};

        (layers || []).forEach(function (l) {
            groupPath(l).forEach(function (g) { open[g] = true; });
        });

        return groupRows(layers, open);
    }

    var GROUP = {
        groupPath: groupPath, groupMembers: groupMembers, groupItem: groupItem, groupScope: groupScope, groupPick: groupPick,
        groupDeeper: groupDeeper, groupToggle: groupToggle, groupExpand: groupExpand, groupNewId: groupNewId, groupTidy: groupTidy,
        groupMake: groupMake, groupBreak: groupBreak, groupOfSelection: groupOfSelection, groupReorder: groupReorder,
        groupCopy: groupCopy, groupRows: groupRows, groupNumber: groupNumber, groupCan: groupCan,
        groupFx: groupFx, groupFxSet: groupFxSet, groupAlpha: groupAlpha, groupLook: groupLook, groupPicked: groupPicked, groupBox: groupBox,
        groupScale: groupScale, groupTurn: groupTurn, groupMotionAt: groupMotionAt, groupBoxAt: groupBoxAt, groupKeySet: groupKeySet, groupKeyLayer: groupKeyLayer,
        groupRecordApply: groupRecordApply, groupOwnPaths: groupOwnPaths, groupDropPaths: groupDropPaths, groupTrackRows: groupTrackRows
    };

    // ---- BLEND (pg_image_editor_layers.js, the svg and scene parts) ----

    // A layer's blend mode (l.blend) and a group's (gfx[gid].blend): how it
    // mixes with what lies under it. Absent is normal. The names are both
    // CSS mix-blend-mode and canvas globalCompositeOperation values, so the
    // stage and the save's canvas draw the same mode.
    var BLEND_MODES = ['multiply', 'screen', 'overlay', 'soft-light'];

    // o's blend: one of BLEND_MODES, '' for normal or anything else.
    function blendOf(o) {
        var b = (o && (typeof o === 'object')) ? o.blend : '';

        return (typeof b === 'string') && (BLEND_MODES.indexOf(b) >= 0) ? b : '';
    }

    // The layers in stack order (bottom first) as items to draw: { layer }
    // and { group, blend, kids } for a group with a blend of its own, which
    // is drawn as one. A group without one passes through: its members are
    // items of the level around it.
    function blendTree(layers) {
        var root = { kids: [] }, open = [];

        (layers || []).forEach(function (l) {
            var path = groupPath(l).filter(function (g) { return !!blendOf(fxOf(l, g)); }), d = 0;

            while ((d < open.length) && (d < path.length) && (open[d].group === path[d])) {
                d++;
            }

            open = open.slice(0, d);

            for (; d < path.length; d++) {
                var node = { group: path[d], blend: blendOf(fxOf(l, path[d])), kids: [] };

                (d ? open[d - 1] : root).kids.push(node);
                open.push(node);
            }

            (open.length ? open[open.length - 1] : root).kids.push({ layer: l });
        });

        return root.kids;
    }

    // The one blend of the layers, '' for all normal, null when they differ
    // (the Blend row's dash).
    function blendShared(list) {
        var first = blendOf((list || [])[0]);

        return (list || []).every(function (l) { return blendOf(l) === first; }) ? first : null;
    }

    // Whether a photo's save must premix its overlay: a visible layer, or a
    // group one is in, reads what lies under it (a blend mode, a texture's
    // soft light: TEXTURE below; glass: GLASS below). A blank
    // canvas never does: the browser paints its whole picture.
    function premixNeeded(doc) {
        if (!doc || doc.artboard) {
            return false;
        }

        return textureAny(doc) || glassAny(doc) || (doc.layers || []).some(function (l) {
            return !l.hidden && (!!blendOf(l) || groupPath(l).some(function (g) { return !!blendOf(fxOf(l, g)); }));
        });
    }

    // One pixel of a premixed overlay at index i of the flat RGBA arrays:
    // b the base the server draws, n the layers with every blend taken as
    // normal, f the base with the layers as the stage shows them. The
    // overlay keeps n's alpha a and takes the colour (f - (1 - a) b) / a, so
    // laid on b with plain alpha it gives f again. A clear n stays clear;
    // where the base is see-through n is kept (a blend over nothing is
    // plain). Written into out at i.
    function premixAt(b, n, f, i, out) {
        var a = n[i + 3], k, c, v;

        if (!a) {
            out[i] = out[i + 1] = out[i + 2] = out[i + 3] = 0;
            return;
        }

        if (b[i + 3] < 255) {
            for (c = 0; c < 4; c++) {
                out[i + c] = n[i + c];
            }

            return;
        }

        k = a / 255;

        for (c = 0; c < 3; c++) {
            v = Math.round((f[i + c] - (1 - k) * b[i + c]) / k);
            out[i + c] = (v < 0) ? 0 : ((v > 255) ? 255 : v);
        }

        out[i + 3] = a;
    }

    // premixAt() for one pixel given as [r, g, b, a] each; answers the
    // overlay's pixel.
    function premixPixel(base, plain, full) {
        var out = [0, 0, 0, 0];

        premixAt(base, plain, full, 0, out);

        return out;
    }

    // The overlay premixed in strips of rows, so a large photo never holds
    // its three pictures as whole pixel arrays: read(y0, y1) answers
    // { base, plain, full } flat RGBA arrays of rows y0 to y1 (not
    // included), plain is premixed in place and handed to write(y0, y1,
    // plain). h the height, rows a strip's.
    function premixRows(read, write, h, rows) {
        var y0, y1, d, i, len;

        rows = Math.max(1, Math.floor(rows) || 1);

        for (y0 = 0; y0 < h; y0 = y1) {
            y1 = Math.min(h, y0 + rows);
            d = read(y0, y1);
            len = d.plain.length;

            for (i = 0; i < len; i += 4) {
                premixAt(d.base, d.plain, d.full, i, d.plain);
            }

            write(y0, y1, d.plain);
        }
    }

    var BLEND = {
        BLEND_MODES: BLEND_MODES, blendOf: blendOf, blendTree: blendTree, blendShared: blendShared,
        premixNeeded: premixNeeded, premixPixel: premixPixel, premixRows: premixRows
    };

    // ---- CLIPMASK (pg_image_editor_layers.js, the bars, the menu) ----

    // A clipping mask is a group (GROUP above) whose topmost member is
    // marked l.clipMask = <its group's id>: the mask is not drawn, and every
    // other member of the group shows only inside the mask's shape. Kept on
    // the layers alone, so a scene, a copy and undo carry it; groupTidy()
    // drops the mark once its group ends, groupCopy() renames it.

    // Whether l may be a mask: a closed shape or path (an open one has no
    // area to show through), or a text.
    function clipMaskable(l) {
        return !!l && (isClosed(l) || (l.type === 'text'));
    }

    // Whether l, whose groups are path, is the mask of its own innermost
    // group (a mask is a direct member of the group it clips).
    function clipMarkOn(l, path) {
        return !!l && (typeof l.clipMask === 'string') && (l.clipMask !== '') && (path.length > 0) && (path[path.length - 1] === l.clipMask);
    }

    // Whether l is a clipping mask (drawn as no layer of its own).
    function clipIsMask(l) {
        return clipMarkOn(l, groupPath(l));
    }

    // The mask layer of group gid; null when gid clips nothing.
    function clipMaskLayer(layers, gid) {
        for (var i = 0; i < (layers || []).length; i++) {
            if ((layers[i].clipMask === gid) && clipIsMask(layers[i])) {
                return layers[i];
            }
        }

        return null;
    }

    // The masks l is drawn inside, the outermost first: one per clipping
    // group l is in, never l itself. [] for a layer nothing clips.
    function clipMasks(layers, l) {
        var out = [];

        groupPath(l).forEach(function (g) {
            var m = clipMaskLayer(layers, g);

            if (m && (m.id !== l.id)) {
                out.push(m);
            }
        });

        return out;
    }

    // Whether x, y lies inside every mask clipping l (on each mask's box,
    // its drawn extent for a warped one), so a press on a part a mask hides
    // passes through. moment { t, end }: each mask where it stands at t
    // (clipMotionAt()); a mask scaled to nothing then shows nothing.
    function clipShows(layers, l, x, y, moment) {
        return clipMasks(layers, l).every(function (m) {
            var q = moment ? restPoint(m, clipMotionAt(layers, m, moment.t, moment.end), x, y) : [x, y], p = q && local(m, q[0], q[1]), e = drawnExtent(m);

            return !!p && (p[0] >= e[0]) && (p[1] >= e[1]) && (p[0] <= e[2]) && (p[1] <= e[3]);
        });
    }

    // The selected ids made a clipping mask under group id gid: the topmost
    // selected layer (clipMaskable(), not inside a selected group) becomes the mask of a new group of the selection (groupMake()).
    // Null when that cannot be: fewer than two items, another kind on top.
    function clipMake(layers, ids, gid) {
        var picked = pickedLayers(layers, ids), top = picked[picked.length - 1], made;

        if ((picked.length < 2) || !clipMaskable(top) || (groupPath(top).length !== groupScope(layers, picked).length)) {
            return null;
        }

        made = groupMake(layers, ids, gid);

        return made ? made.map(function (l) {
            if (l.id !== top.id) {
                return l;
            }

            var c = clone(l);

            c.clipMask = gid;

            return c;
        }) : null;
    }

    // The clipping group Release takes apart: the innermost one holding the
    // whole selection (a picked clipping group, or a layer inside one);
    // '' when there is none.
    function clipOfSelection(layers, ids) {
        var picked = pickedLayers(layers, ids), path = picked.length ? commonPath(picked.map(groupPath)) : [];

        for (var i = path.length - 1; i >= 0; i--) {
            if (clipMaskLayer(layers, path[i])) {
                return path[i];
            }
        }

        return '';
    }

    // The clipping group gid released: its layers stay where they are, the
    // mask drawn again as itself (groupBreak(), groupTidy()).
    function clipRelease(layers, gid) {
        return groupBreak(layers, gid);
    }

    // The mask as the stage and a save's canvas cut with it: its shape
    // drawn solid and fully opaque, without line, gradient, shadow, soft
    // edge, inner light, eraser's strokes or motion, as an SVG <clipPath> takes only the
    // shape's area. A text keeps its letters and its background box, its
    // letters filled: no picture, hollow, echo or splice.
    function clipSolid(l) {
        var c = clone(l);

        ['clipMask', 'grp', 'gfx', 'hidden', 'shadow', 'soft', 'innerLight', 'grad', 'bgGrad', 'erase', 'ink', 'outline', 'anim', 'att', 'pic', 'hollow', 'echo', 'splice'].forEach(function (k) { delete c[k]; });
        c.opacity = 1;
        c.color = '#000000';

        if (c.type === 'text') {
            if (c.bg) {
                c.bg = '#000000';
            }
        } else {
            c.fill = 'solid';
            c.stroke = 0;
        }

        return c;
    }

    // The mask m at playhead t on a timeline of end ms, a state as
    // groupMotionAt() gives a drawn layer: its own keys and presets, its
    // target's motion and its groups' keys, as place, size and turn alone.
    // A mask cuts with its whole shape at every moment, so its opacity, a
    // wipe, a drawn stroke and typed letters are left out, and past an end
    // of its own (out.at) it stays where its exit left it.
    function clipMotionAt(layers, m, t, end) {
        var st;

        if ((t !== null) && (t !== undefined) && (motionAt0(m && m.anim) !== null) && (t >= layerUntil(m, end))) {
            m = clone(m);
            m.anim.out.delay = end - layerUntil(m, end);
            delete m.anim.out.at;
        }

        st = groupMotionAt(layers, m, t, end);

        return Object.assign(motionRest(), { x: st.x, y: st.y, scale: st.scale, rot: st.rot });
    }

    // State st of layer l (motionAt()) as a matrix: moved by st.x, st.y,
    // turned and scaled around the centre of l's box, as the stage and a
    // frame's canvas place the layer.
    function motionMatrix(l, st) {
        var cx = (Number(l.x) || 0) + (Number(l.w) || 0) / 2, cy = (Number(l.y) || 0) + (Number(l.h) || 0) / 2;

        return mul(mul(translate(cx + st.x, cy + st.y), rotate(st.rot)), mul(scale(st.scale), translate(-cx, -cy)));
    }

    // Whether a mask clipping l ever moves otherwise than l does, so that a
    // file cannot carry the two in one moving group: a motion of the mask's
    // own, or of l's own under a mask that stands still. A redaction never
    // moves, nor does what clips it.
    function clipApart(doc, l) {
        var layers = (doc && doc.layers) || [], masks = clipMasks(layers, l), end = docMotion(doc).duration;

        return !!l && (l.type !== 'redact') && masks.some(function (m) {
            for (var i = 0; i <= SVG_MOTION_STEPS; i++) {
                var t = Math.min(end - 1, end * i / SVG_MOTION_STEPS), a, b;

                a = motionMatrix(l, groupMotionAt(layers, l, t, end));
                b = motionMatrix(m, clipMotionAt(layers, m, t, end));

                if (a.some(function (v, k) { return Math.abs(v - b[k]) > ((k < 4) ? 1e-6 : 1e-3); })) {
                    return true;
                }
            }

            return false;
        });
    }

    // The group path copies of list (duplicate, paste) are kept inside: the
    // groups around list down to the innermost clipping group that still
    // clips in layers and whose mask is not among them, so a copy made in a
    // clipping group stays clipped. [] when no such group holds list (the
    // copies go on top, outside the groups, as groupCopy() makes them).
    function clipCopyInto(layers, list) {
        var ids = (list || []).map(function (l) { return l.id; }), scope = (list && list.length) ? groupScope(layers, list) : [];

        for (var i = scope.length - 1; i >= 0; i--) {
            var m = clipMaskLayer(layers, scope[i]);

            if (m && (ids.indexOf(m.id) < 0)) {
                return scope.slice(0, i + 1);
            }
        }

        return [];
    }

    // Whether Make clipping mask and Release clipping mask are offered.
    function clipCan(layers, ids) {
        return { make: !!clipMake(layers, ids, 'g0'), release: !!clipOfSelection(layers, ids) };
    }

    var CLIPMASK = {
        clipMaskable: clipMaskable, clipIsMask: clipIsMask, clipMaskLayer: clipMaskLayer, clipMasks: clipMasks, clipShows: clipShows,
        clipMake: clipMake, clipOfSelection: clipOfSelection, clipRelease: clipRelease, clipCan: clipCan, clipSolid: clipSolid,
        clipCopyInto: clipCopyInto, clipMotionAt: clipMotionAt, clipApart: clipApart, motionMatrix: motionMatrix
    };

    // ---- ATTACH (pg_image_editor_layers.js, the menu, the Path tab) ----

    // A layer attached to another layer or to a group (l.att: that layer's
    // id, or 'group:<gid>') takes its target's move, turn and size at every
    // moment, its entrance, loop, exit and keys included, and keeps its own
    // place and keys on top. At rest the target stands still, so attaching
    // moves nothing; a move, size or turn of the target at rest carries its
    // followers (attachKeep()). Kept on the layer alone: no schema, and a
    // document without att opens as before. Nothing is searched in pixels.

    var ATTACH_GROUP = 'group:';

    // The target layer l is attached to; '' for none.
    function attachOf(l) {
        return (l && (typeof l.att === 'string')) ? l.att : '';
    }

    function attachGroupId(att) {
        return (String(att).indexOf(ATTACH_GROUP) === 0) ? String(att).slice(ATTACH_GROUP.length) : '';
    }

    // The layers target att moves with: the layer, or the group's members
    // (a group lives while it has two); [] when it is gone.
    function attachSource(layers, att) {
        var gid = attachGroupId(att), list, l;

        if (gid) {
            list = (layers || []).filter(function (o) { return groupPath(o).indexOf(gid) >= 0; });

            return (list.length > 1) ? list : [];
        }

        l = att ? layerById(layers, att) : null;

        return l ? [l] : [];
    }

    // Target att as groupMotionAt() reads it: the layer, or the group as a
    // layer of its box carrying the group's path and look and no motion of
    // its own; null when it is gone.
    function attachTarget(layers, att) {
        var gid = attachGroupId(att), src = attachSource(layers, att), path, b;

        if (!gid || !src.length) {
            return src[0] || null;
        }

        path = groupPath(src[0]);
        b = groupBox(layers, gid);

        return { id: att, type: 'group', x: b.x, y: b.y, w: b.w, h: b.h, rot: 0, grp: path.slice(0, path.indexOf(gid) + 1), gfx: src[0].gfx };
    }

    // How many outer groups paths a and b share.
    function pathShared(a, b) {
        var n = 0;

        while ((n < a.length) && (n < b.length) && (a[n] === b[n])) {
            n++;
        }

        return n;
    }

    // st (layer l's own state at t) carried by its target's motion at t;
    // st itself without a target or on a circle. The groups l shares with
    // the target are left to l's own pass.
    function attachOver(layers, l, st, t, end, seen) {
        var att = attachOf(l), tg, ts;

        seen = seen || [];

        if (!att || (seen.indexOf(l.id) >= 0) || !(tg = attachTarget(layers, att)) || (seen.indexOf(tg.id) >= 0)) {
            return st;
        }

        ts = groupMotionAt(layers, tg, t, end, seen.concat([l.id]), pathShared(groupPath(l), groupPath(tg)));

        return motionAround(st, l.x + l.w / 2, l.y + l.h / 2, tg.x + tg.w / 2, tg.y + tg.h / 2, ts, false);
    }

    // Whether layer id may be attached to att: not to itself, not to a
    // group it is in, and nothing att moves with comes back to id (no
    // circle). A gone target cannot be named.
    function attachCan(layers, id, att) {
        var l = layerById(layers, id), gid = attachGroupId(att), seen = {}, todo;

        if (!l || !att || (att === id) || (gid && (groupPath(l).indexOf(gid) >= 0))) {
            return false;
        }

        todo = attachSource(layers, att);

        if (!todo.length) {
            return false;
        }

        while (todo.length) {
            var o = todo.pop();

            if (o.id === id) {
                return false;
            }

            if (!seen[o.id]) {
                seen[o.id] = true;
                todo = todo.concat(attachOf(o) ? attachSource(layers, attachOf(o)) : []);
            }
        }

        return true;
    }

    // What layer id may be attached to, in the layers list's order (the top
    // first, a group before its layers): layer ids and 'group:<gid>'.
    function attachTargets(layers, id) {
        var out = [];

        (layers || []).slice().reverse().forEach(function (l) {
            groupPath(l).forEach(function (g) {
                if (out.indexOf(ATTACH_GROUP + g) < 0) {
                    out.push(ATTACH_GROUP + g);
                }
            });
            out.push(l.id);
        });

        return out.filter(function (att) { return attachCan(layers, id, att); });
    }

    // The layers with layer id attached to att ('' detaches it, where it
    // stands); null when att is refused (attachCan()).
    function attachSet(layers, id, att) {
        if (att && !attachCan(layers, id, att)) {
            return null;
        }

        return (layers || []).map(function (l) {
            if ((l.id !== id) || (attachOf(l) === (att || ''))) {
                return l;
            }

            var c = clone(l);

            if (att) {
                c.att = att;
            } else {
                delete c.att;
            }

            return c;
        });
    }

    // How layer o became l at rest: { c0, c1, s, r } (centre before and
    // after, scale, turn); null when it did not move. A size changed
    // without its proportions scales nothing.
    function attachMove(o, l) {
        var sw, sh;

        if ((o.x === l.x) && (o.y === l.y) && (o.w === l.w) && (o.h === l.h) && ((Number(o.rot) || 0) === (Number(l.rot) || 0))) {
            return null;
        }

        sw = (o.w > 0) ? l.w / o.w : 1;
        sh = (o.h > 0) ? l.h / o.h : 1;

        return {
            c0: [o.x + o.w / 2, o.y + o.h / 2],
            c1: [l.x + l.w / 2, l.y + l.h / 2],
            s: ((sw > 0) && (Math.abs(sw - sh) <= 0.001 * Math.max(sw, sh))) ? sw : 1,
            r: turnWrap((Number(l.rot) || 0) - (Number(o.rot) || 0))
        };
    }

    // Point p carried by move m.
    function attachPoint(m, p) {
        var a = m.r * Math.PI / 180, dx = p[0] - m.c0[0], dy = p[1] - m.c0[1];

        return [m.c1[0] + m.s * (dx * Math.cos(a) - dy * Math.sin(a)), m.c1[1] + m.s * (dx * Math.sin(a) + dy * Math.cos(a))];
    }

    // The move target att made (moved: id => attachMove()); a group's only
    // when every member moved as one.
    function attachSourceMove(layers, att, moved) {
        var src = attachSource(layers, att), m = src.length ? moved[src[0].id] : null;

        if (!m) {
            return null;
        }

        for (var i = 1; i < src.length; i++) {
            var o = moved[src[i].id], q = o ? attachPoint(m, o.c0) : null;

            if (!o || (Math.abs(q[0] - o.c1[0]) > 0.5) || (Math.abs(q[1] - o.c1[1]) > 0.5) || (Math.abs(o.s - m.s) > 0.001) || (Math.abs(turnWrap(o.r - m.r)) > 0.01)) {
                return null;
            }
        }

        return m;
    }

    // Layer l carried by move m: its centre moved, its size scaled, its
    // turn added. fit(l, copy) may redo a type's own resize (a text's
    // letters). A copy.
    function attachCarry(l, m, fit) {
        var c = clone(l), p = attachPoint(m, [l.x + l.w / 2, l.y + l.h / 2]);

        c.w = l.w * m.s;
        c.h = l.h * m.s;
        c.x = p[0] - c.w / 2;
        c.y = p[1] - c.h / 2;

        if (m.r) {
            c.rot = turnWrap((Number(l.rot) || 0) + m.r);
        }

        return ((m.s !== 1) && fit) ? (fit(l, c) || c) : c;
    }

    // After a change from before to doc (the editor's change()): a follower
    // whose target is gone, or that would close a circle, lets go where it
    // stands; one the change left alone goes with its target's move, size
    // and turn at rest, followers of followers too. A follower the change
    // moved itself keeps its own place. doc changed in place, returned.
    function attachKeep(before, doc, fit) {
        var layers = (doc && doc.layers) || [], old = {}, moved = {}, more = true, turns = 0;

        if (!layers.some(function (l) { return attachOf(l); })) {
            return doc;
        }

        // Another scene's layers are no earlier state of these, even where a
        // copied scene shares their ids: after a scene switch nothing is
        // carried.
        ((before && (before.scene === doc.scene) && before.layers) || []).forEach(function (l) {
            old[l.id] = l;
        });

        layers = doc.layers = layers.map(function (l) {
            var c;

            if (attachOf(l) && !attachCan(layers, l.id, attachOf(l))) {
                c = clone(l);
                delete c.att;

                return c;
            }

            return l;
        });

        layers.forEach(function (l) {
            var m = old[l.id] ? attachMove(old[l.id], l) : null;

            if (m) {
                moved[l.id] = m;
            }
        });

        while (more && (turns++ <= layers.length)) {
            more = false;
            layers.forEach(function (l, i) {
                var m;

                if (!attachOf(l) || !old[l.id] || moved[l.id] || !(m = attachSourceMove(layers, attachOf(l), moved))) {
                    return;
                }

                layers[i] = attachCarry(l, m, fit);
                moved[l.id] = m;
                more = true;
            });
        }

        return doc;
    }

    // Copies made together (map: an original's id => its copy's id) attach
    // to each other's copies; a copy of a follower alone keeps its target.
    function attachRemap(copies, map) {
        (copies || []).forEach(function (c) {
            var att = attachOf(c);

            if (att && map[att]) {
                c.att = map[att];
            }
        });

        return copies;
    }

    // Whether layer l moves: by its own motion, its groups' keys or the
    // target it is attached to.
    function attachMoves(layers, l, seen) {
        var tg;

        seen = seen || [];

        if (hasMotion({ layers: [l] })) {
            return true;
        }

        if (!attachOf(l) || (seen.indexOf(l.id) >= 0) || !(tg = attachTarget(layers, attachOf(l)))) {
            return false;
        }

        return attachMoves(layers, tg, seen.concat([l.id]));
    }

    var ATTACH = {
        attachOf: attachOf, attachTarget: attachTarget, attachCan: attachCan, attachTargets: attachTargets, attachSet: attachSet,
        attachKeep: attachKeep, attachRemap: attachRemap, attachMoves: attachMoves
    };

    // ---- DATA ----
    // A data layer: { type: 'data', x, y, w, h, rot, opacity, data } where
    // data describes a Workspace table drawn as a chart or a table. It holds
    // the description and never the rows; the rows are read when the layer
    // is drawn, and the drawing is a list of marks in the layer's box
    // (dataMarks()) that the stage, a save and the server's draw paint the
    // same way. Every number is rounded to hundredths, so the server's port
    // gives the same list (tests/fixtures/canvas_data/).

    var DATA_KINDS = ['bar', 'stacked_bar', 'line', 'area', 'donut'];
    var DATA_GROUPS = ['none', 'sum', 'count', 'average'];
    var DATA_SORTS = ['none', 'label', 'value'];
    var DATA_MAX = { values: 5, title: 120, colours: 5, labels: 24, slices: 6, tableRows: 50, rows: 5000, cell: 80 };
    // The type sizes a layer's words take, as a share of the guide's.
    var DATA_SIZES = { s: 0.85, m: 1, l: 1.2 };

    // The values of the Workspace canvas guide a data layer draws by
    // (ws_canvas_guide_values(); tests/image_editor_data_test.php holds the
    // two alike).
    var DATA_GUIDE = {
        base: 675,
        grid: { margin: 48, gutter: 24, axis: 64 },
        type: {
            title: [44, 700, 'ink'], figure: [72, 700, 'ink'], label: [20, 600, 'ink2'], axis: [18, 400, 'ink3'], note: [16, 400, 'ink3']
        },
        spacing: { legend: 24, plot: 40 },
        palettes: {
            dark: {
                background: '#14161c', ink: '#eef0f3', ink2: '#a4a9b1', ink3: '#6d737c', grid: '#262930', baseline: '#3a3e47',
                series: ['#5892ea', '#00ac86', '#9580e0', '#be8700', '#d46d83'], other: '#5d636c'
            },
            light: {
                background: '#ffffff', ink: '#12151a', ink2: '#58606a', ink3: '#8a919b', grid: '#eceef1', baseline: '#c9cdd3',
                series: ['#2f6fed', '#0e9a74', '#7150e6', '#b7791f', '#d43d6b'], other: '#a3a9b1'
            }
        },
        marks: {
            barMax: 40, barBand: 56, barRadius: 6, groupGap: 4, stackGap: 2, line: 6, dot: 6, ring: 3, areaMix: 14,
            grid: 1, baseline: 2, ticksMax: 5, donutOuter: 190, donutInner: 128, row: 44
        }
    };

    function dataRound(n) {
        return Math.round(n * 100) / 100;
    }

    function dataColumnId(v) {
        return (typeof v === 'string' || typeof v === 'number') && /^[A-Za-z0-9_-]{1,40}$/.test(String(v));
    }

    // A description checked and filled with its defaults: { ok, data } or
    // { ok: false, error } with error data_table, data_show, data_kind,
    // data_columns, data_group, data_sort, data_format, data_title,
    // data_colours, data_theme, data_font, data_legend, data_limit or
    // data_size. limit (0: the kind's own) keeps that many labels or rows;
    // legendAt puts the legend over or under the plot; size scales the
    // words (DATA_SIZES).
    function dataCheck(d) {
        var out = {}, fail = function (code) { return { ok: false, error: code }; };

        if (!d || (typeof d !== 'object') || Array.isArray(d)) {
            return fail('data_table');
        }

        out.table = Number(d.table);

        if (!(out.table > 0) || (Math.floor(out.table) !== out.table)) {
            return fail('data_table');
        }

        out.show = (d.show === undefined) ? 'chart' : d.show;

        if ((out.show !== 'chart') && (out.show !== 'table')) {
            return fail('data_show');
        }

        out.kind = (out.show === 'table') ? 'table' : ((d.kind === undefined) ? 'bar' : d.kind);

        if ((out.show === 'chart') && (DATA_KINDS.indexOf(out.kind) < 0)) {
            return fail('data_kind');
        }

        out.group = (d.group === undefined) ? 'none' : d.group;

        if (DATA_GROUPS.indexOf(out.group) < 0) {
            return fail('data_group');
        }

        out.values = (d.values === undefined) ? [] : d.values;

        if (!dataColumnId(d.label) || !Array.isArray(out.values) || (out.values.length > DATA_MAX.values) || !out.values.every(dataColumnId)) {
            return fail('data_columns');
        }

        out.label = String(d.label);
        out.values = out.values.map(String).filter(function (v, i, all) { return all.indexOf(v) === i; });

        if (out.group === 'count') {
            out.values = [];
        } else if ((out.show === 'chart') && (!out.values.length || ((out.kind === 'donut') && (out.values.length > 1)))) {
            return fail('data_columns');
        }

        out.sort = (d.sort === undefined) ? 'none' : d.sort;
        out.dir = (d.dir === undefined) ? 'asc' : d.dir;

        if ((DATA_SORTS.indexOf(out.sort) < 0) || ((out.dir !== 'asc') && (out.dir !== 'desc'))) {
            return fail('data_sort');
        }

        out.format = (d.format === undefined) ? 'en' : d.format;

        if ((out.format !== 'en') && (out.format !== 'tr')) {
            return fail('data_format');
        }

        out.title = (d.title === undefined) ? '' : d.title;

        if ((typeof out.title !== 'string') || (out.title.length > DATA_MAX.title) || /[\n\r]/.test(out.title)) {
            return fail('data_title');
        }

        out.title = out.title.trim();
        out.colours = (d.colours === undefined) ? [] : d.colours;

        if (!Array.isArray(out.colours) || (out.colours.length > DATA_MAX.colours) || !out.colours.every(function (c) { return (typeof c === 'string') && /^#[0-9a-fA-F]{6}$/.test(c); })) {
            return fail('data_colours');
        }

        out.colours = out.colours.map(function (c) { return c.toLowerCase(); });
        out.theme = (d.theme === undefined) ? 'light' : d.theme;

        if (!DATA_GUIDE.palettes.hasOwnProperty(out.theme)) {
            return fail('data_theme');
        }

        out.font = (d.font === undefined) ? 'g:Inter' : d.font;

        if ((typeof out.font !== 'string') || !(TEXT_FONTS.hasOwnProperty(out.font) || ((out.font.slice(0, 2) === 'g:') && (textFamilyName(out.font.slice(2)) === out.font.slice(2)) && (out.font.length > 2)))) {
            return fail('data_font');
        }

        out.legend = (d.legend === undefined) ? true : !!d.legend;
        out.legendAt = (d.legendAt === undefined) ? 'top' : d.legendAt;

        if ((out.legendAt !== 'top') && (out.legendAt !== 'bottom')) {
            return fail('data_legend');
        }

        out.limit = (d.limit === undefined) ? 0 : d.limit;

        if ((typeof out.limit !== 'number') || !(out.limit >= 0) || (Math.floor(out.limit) !== out.limit) || (out.limit > DATA_MAX.tableRows)) {
            return fail('data_limit');
        }

        out.size = (d.size === undefined) ? 'm' : d.size;

        if ((typeof out.size !== 'string') || !DATA_SIZES.hasOwnProperty(out.size)) {
            return fail('data_size');
        }

        return { ok: true, data: out };
    }

    // A cell as a number: a number, or a string that is one ('1250.5');
    // else null.
    function dataNumber(v) {
        if ((typeof v === 'number') && isFinite(v)) {
            return v;
        }

        if ((typeof v === 'string') && /^\s*-?(\d+\.?\d*|\.\d+)\s*$/.test(v)) {
            return parseFloat(v);
        }

        return null;
    }

    // A cell as words: a list joined by commas, an object or nothing as ''.
    function dataText(v) {
        if (Array.isArray(v)) {
            return v.map(dataText).filter(function (s) { return s !== ''; }).join(', ');
        }

        if ((typeof v === 'number') && isFinite(v)) {
            return String(v);
        }

        if (typeof v === 'boolean') {
            return v ? '1' : '0';
        }

        return (typeof v === 'string') ? v.replace(/\s+/g, ' ').trim() : '';
    }

    // A number as the chart writes it (ws_canvas_chart_number()): whole
    // below 10,000 with a decimal when it has one, else with one suffix
    // per step of a thousand (en K, M, B, T; tr B, Mn, Mr, Tn) and one
    // decimal; a minus kept. Full: a plain table's cell, every digit with
    // up to two decimals. Axis: up to two decimals, so a label stays on
    // its gridline.
    function dataFormat(n, format, full, axis) {
        var tr = (format === 'tr'), minus = (n < 0) ? '-' : '', a = Math.abs(n), short = !full && (a >= 10000), step = 0, most, v, places, parts;

        if (short) {
            // A value that rounds to 1,000 of a step is written in the next; the divisors stay whole numbers.
            most = axis ? 100 : 10;
            v = Math.round(a / (1000 / most)) / most;

            while ((v >= 1000) && (step < 3)) {
                step++;
                v = Math.round(a / (Math.pow(1000, step + 1) / most)) / most;
            }

            a = v;
        } else if (full || axis) {
            a = Math.round(a * 100) / 100;
        } else {
            a = Math.round(a * 10) / 10;
        }

        places = (Math.floor(a) === a) ? 0 : ((Math.round(a * 10) / 10 === a) ? 1 : 2);
        parts = a.toFixed(places).split('.');

        return minus + parts[0].replace(/\B(?=(\d{3})+(?!\d))/g, tr ? '.' : ',') + (parts[1] ? (tr ? ',' : '.') + parts[1] : '') + (short ? (tr ? [' B', ' Mn', ' Mr', ' Tn'] : ['K', 'M', 'B', 'T'])[step] : '');
    }

    // The step of a value axis (ws_canvas_chart_step()).
    function dataStep(max, steps) {
        var unit, m = [1, 2, 2.5, 5, 10], i;

        if (max <= 0) {
            return 1;
        }

        unit = Math.pow(10, Math.floor(Math.log(max / steps) / Math.LN10 + 1e-12));

        for (i = 0; i < m.length; i++) {
            if (max / (unit * m[i]) <= steps) {
                return unit * m[i];
            }
        }

        return unit * 10;
    }

    // A value axis that holds lo..hi with zero on a gridline
    // (pg_image_draw_data_scale()): { step, lo, hi, below, above }, below
    // and above the gridlines under and over zero. Without a value below
    // zero it is the axis of 0..hi as before, and 0..1 in one step when
    // nothing is above zero either; a side reaching near its last gridline
    // takes one more step, so its figure has room.
    function dataScale(lo, hi, steps) {
        var step, below, above;

        function count(v) {
            var c = Math.max(1, Math.ceil(v / step - 1e-9));

            return (v > step * (c - 0.25)) ? c + 1 : c;
        }

        if (!(lo < 0)) {
            // Nothing above zero either (all values 0): one step of 0 to 1,
            // as a step taken from a near-zero maximum writes every figure
            // as 0.
            if (!(hi > 1e-9)) {
                return { step: 1, lo: 0, hi: 1, below: 0, above: 1 };
            }

            step = dataStep(hi, steps);
            above = count(hi);

            return { step: step, lo: 0, hi: step * above, below: 0, above: above };
        }

        hi = Math.max(hi, 0);
        step = dataStep(hi - lo, steps);
        below = count(-lo);
        above = (hi > 1e-9) ? count(hi) : 0;

        return { step: step, lo: -step * below, hi: step * above, below: below, above: above };
    }

    // Two labels as a sort orders them: numbers first in numeric order, then
    // the rest as words without case. A number never meets a word as words,
    // so the order is transitive and one whatever the rows' order.
    function dataCompare(a, b) {
        var x = dataNumber(a), y = dataNumber(b);

        if ((x !== null) && (y !== null)) {
            return x - y;
        }

        if ((x !== null) || (y !== null)) {
            return (x !== null) ? -1 : 1;
        }

        x = String(a).toLowerCase();
        y = String(b).toLowerCase();

        return (x < y) ? -1 : ((x > y) ? 1 : 0);
    }

    // The rows of a table as the description shows them: { labels, series
    // [{ name, values, texts }], cut } where values are numbers (0 for a
    // cell that is none) and texts the cells' words for a plain table (null
    // where the value is the number). Rows: [{ cells: { column id: value } }]
    // in the table's order, 5000 at most taken; columns: { id: { name } }.
    // Grouping gathers the rows of one label in the order they first come;
    // count counts them, average is over the cells that are numbers. A chart
    // keeps 24 labels, a donut 5 and Other, a table 50; cut is how many were
    // left out. words: count, other.
    // A date cell as the description's format writes it: en Dec 1, 2026,
    // tr 01.12.2026, with its time when it has one; anything else as
    // dataText() writes it (PHP twin pg_image_draw_data_date()).
    function dataDate(v, format) {
        var m = (typeof v === 'string') ? /^(\d{4})-(\d{2})-(\d{2})(?: (\d{2}:\d{2}))?$/.exec(v) : null, y, mo, day, when;

        if (m) {
            y = parseInt(m[1], 10);
            mo = parseInt(m[2], 10);
            day = parseInt(m[3], 10);
            when = new Date(Date.UTC(2000, mo - 1, day));
            when.setUTCFullYear(y);
        }

        if (!m || (y < 1) || (when.getUTCFullYear() !== y) || (when.getUTCMonth() !== mo - 1) || (when.getUTCDate() !== day)) {
            return dataText(v);
        }

        return ((format === 'tr') ? m[3] + '.' + m[2] + '.' + m[1]
            : ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'][mo - 1] + ' ' + day + ', ' + m[1]) + (m[4] ? ' ' + m[4] : '');
    }

    function dataSeries(d, columns, rows, words) {
        var keys = [], byKey = {}, names, entries, cut = 0, other, i;

        columns = columns || {};
        words = words || {};
        rows = (Array.isArray(rows) ? rows : []).slice(0, DATA_MAX.rows);
        names = (d.group === 'count') ? [words.count || 'Count'] : d.values.map(function (id) { return columns[id] ? String(columns[id].name || '') : ''; });

        rows.forEach(function (r) {
            var cells = (r && r.cells && (typeof r.cells === 'object')) ? r.cells : {}, label = dataText(cells[d.label]).slice(0, DATA_MAX.cell), key = (d.group === 'none') ? keys.length : '=' + label, e;

            if (!byKey.hasOwnProperty(key)) {
                byKey[key] = { label: label, n: 0, sums: d.values.map(function () { return 0; }), counts: d.values.map(function () { return 0; }), texts: d.values.map(function () { return null; }) };
                keys.push(key);
            }

            e = byKey[key];
            e.n++;
            d.values.forEach(function (id, j) {
                var v = dataNumber(cells[id]);

                if (v !== null) {
                    e.sums[j] += v;
                    e.counts[j]++;
                } else if (d.group === 'none') {
                    e.texts[j] = dataText(cells[id]).slice(0, DATA_MAX.cell);
                }
            });
        });

        entries = keys.map(function (key) {
            var e = byKey[key];

            return {
                label: e.label,
                values: (d.group === 'count') ? [e.n] : e.sums.map(function (s, j) { return (d.group === 'average') ? (e.counts[j] ? dataRound(s / e.counts[j]) : 0) : dataRound(s); }),
                texts: (d.group === 'count') ? [null] : e.texts
            };
        });

        if (d.sort !== 'none') {
            entries = entries.map(function (e, i) { return [e, i]; }).sort(function (a, b) {
                var c = (d.sort === 'label') ? dataCompare(a[0].label, b[0].label)
                    : a[0].values.reduce(function (s, v) { return s + v; }, 0) - b[0].values.reduce(function (s, v) { return s + v; }, 0);

                return (c ? ((d.dir === 'desc') ? -c : c) : 0) || (a[1] - b[1]);
            }).map(function (p) { return p[0]; });
        }

        // Sorted on the stored 2026-12-01, shown by the page's language.
        if (columns[d.label] && (columns[d.label].type === 'date')) {
            entries.forEach(function (e) { e.label = dataDate(e.label, d.format); });
        }

        if ((d.kind === 'donut') && (entries.length > DATA_MAX.slices)) {
            other = { label: words.other || 'Other', values: [0], texts: [null] };

            for (i = DATA_MAX.slices - 1; i < entries.length; i++) {
                other.values[0] = dataRound(other.values[0] + entries[i].values[0]);
            }

            cut = entries.length - DATA_MAX.slices + 1;
            entries = entries.slice(0, DATA_MAX.slices - 1).concat([other]);
        } else {
            i = (d.kind === 'table') ? DATA_MAX.tableRows : DATA_MAX.labels;
            i = d.limit ? Math.min(i, d.limit) : i;
            cut = Math.max(0, entries.length - i);
            entries = entries.slice(0, i);
        }

        return {
            labelName: columns[d.label] ? String(columns[d.label].name || '') : '',
            labels: entries.map(function (e) { return e.label; }),
            series: names.map(function (name, j) {
                return { name: name, values: entries.map(function (e) { return e.values[j]; }), texts: entries.map(function (e) { return e.texts[j]; }) };
            }),
            cut: cut
        };
    }

    // A colour mixed into the board by the guide's area share, solid.
    function dataWash(colour, background) {
        var t = DATA_GUIDE.marks.areaMix / 100, out = '#', i, v;

        for (i = 1; i < 7; i += 2) {
            v = Math.round(parseInt(colour.substr(i, 2), 16) * t + parseInt(background.substr(i, 2), 16) * (1 - t));
            out += (v < 16 ? '0' : '') + v.toString(16);
        }

        return out;
    }

    // The points of an arc around (cx, cy), from angle a to b, in pieces of
    // at most three degrees.
    function dataArc(cx, cy, r, a, b) {
        var n = Math.max(2, Math.ceil(Math.abs(b - a) / (Math.PI / 60) - 1e-9)), out = [], i, t;

        for (i = 0; i <= n; i++) {
            t = a + (b - a) * i / n;
            out.push([cx + r * Math.cos(t), cy + r * Math.sin(t)]);
        }

        return out;
    }

    // The drawing of a data layer as marks in its box's frame (0, 0 its top
    // left corner, in the layer's pixels), drawn in this order:
    //   { t: 'poly', pts: [[x, y], …], fill }               a filled outline
    //   { t: 'line', pts: [[x, y], …], stroke, width }      a round-capped line
    //   { t: 'text', x, y, v, size, weight, fill, anchor }  y the baseline;
    //                                                       anchor start, middle, end
    // d is a checked description, w and h the box; read is dataSeries()'s
    // answer, or { state: 'refused' } when the reader may not read the
    // table, or null before the rows are read. The board is laid out in the
    // guide's units (675 on its shorter side) and scaled to the box. words:
    // empty, refused, more (with %d).
    function dataMarks(d, w, h, read, words) {
        var g = DATA_GUIDE, p = g.palettes[d.theme], mk = g.marks, s = Math.max(0.01, Math.min(w, h) / g.base), W = w / s, H = h / s;
        var marks = [], M0 = g.grid.margin, series = (read && read.series) || [], labels = (read && read.labels) || [], n = labels.length;
        var colours, legend = [], top, bot, empty, k = DATA_SIZES[d.size] || 1, under = (d.legendAt === 'bottom');

        words = words || {};

        function pt(x, y) {
            return [dataRound(x * s), dataRound(y * s)];
        }

        function poly(pts, fill) {
            marks.push({ t: 'poly', pts: pts.map(function (q) { return pt(q[0], q[1]); }), fill: fill });
        }

        function rect(x, y, rw, rh, fill) {
            if ((rw > 0) && (rh > 0)) {
                poly([[x, y], [x + rw, y], [x + rw, y + rh], [x, y + rh]], fill);
            }
        }

        function line(pts, stroke, width) {
            marks.push({ t: 'line', pts: pts.map(function (q) { return pt(q[0], q[1]); }), stroke: stroke, width: dataRound(width * s) });
        }

        function text(x, y, v, role, fill, anchor) {
            var r = g.type[role];

            if (v !== '') {
                marks.push({ t: 'text', x: dataRound(x * s), y: dataRound(y * s), v: v, size: dataRound(r[0] * k * s), weight: r[1], fill: fill || p[r[2]], anchor: anchor || 'start' });
            }
        }

        // Words cut to a width, by the guide's average letter of 0.56 em.
        function fit(v, role, room) {
            var most = Math.max(1, Math.floor(room / (g.type[role][0] * k * 0.56)));

            return (v.length > most) ? v.slice(0, Math.max(1, most - 1)) + '…' : v;
        }

        function dot(x, y, colour) {
            poly(dataArc(x, y, mk.dot + mk.ring, 0, 2 * Math.PI).slice(0, -1), p.background);
            poly(dataArc(x, y, mk.dot, 0, 2 * Math.PI).slice(0, -1), colour);
        }

        // The legend's keys along a line, y its baseline.
        function keys(y) {
            var x = M0;

            legend.forEach(function (e) {
                rect(x, y - 15, 16, 16, e[1]);
                text(x + 24, y, e[0], 'label');
                x += 24 + e[0].length * g.type.label[0] * k * 0.56 + g.grid.gutter;
            });
        }

        function head() {
            var y = M0, over = legend.length && !under;

            if (d.title !== '') {
                y += g.type.title[0] * k * 0.8;
                text(M0, y, fit(d.title, 'title', W - 2 * M0), 'title');
            }

            if (over) {
                y += ((d.title !== '') ? g.spacing.legend : 0) + g.type.label[0] * k;
                keys(y);
            }

            return y + ((d.title !== '' || over) ? g.spacing.plot : 0);
        }

        // The value axis of lo..hi: its gridlines, the zero line drawn as
        // the baseline, and the figures with their sign.
        function axis(x0, x1, top, bot, lo, hi) {
            var sc = dataScale(lo, hi, mk.ticksMax), all = sc.below + sc.above, i, y;

            for (i = -sc.below; i <= sc.above; i++) {
                y = bot - (bot - top) * (i + sc.below) / all;

                if (i) {
                    rect(x0, y, x1 - x0, mk.grid, p.grid);
                } else {
                    rect(x0, y - mk.baseline / 2, x1 - x0, mk.baseline, p.baseline);
                }

                text(x0 - 14, y + 6, dataFormat(sc.step * i, d.format, false, true), 'axis', null, 'end');
            }

            return sc;
        }

        // A value's height on an axis: zero on its zero line.
        function level(sc, v) {
            return bot - (bot - top) * (v - sc.lo) / (sc.hi - sc.lo);
        }

        rect(0, 0, W, H, p.background);
        colours = d.colours.length ? d.colours : ((series.length === 1) && (d.kind !== 'donut') ? [p.series[0]] : p.series);
        // A donut with no value above zero has no whole to share: the empty chart.
        empty = !read || (read.state === 'refused') || !n || ((d.kind === 'donut') && !(series[0] ? series[0].values : []).some(function (v) { return v > 0; }));

        if (!empty && d.legend && (series.length > 1) && (d.kind !== 'donut') && (d.kind !== 'table')) {
            series.forEach(function (one, j) {
                legend.push([fit(one.name, 'label', W / 3), colours[j % colours.length]]);
            });
        }

        top = head();
        bot = H - M0 - g.type.axis[0] - 14;

        // A legend under the plot takes its line from the plot's foot.
        if (legend.length && under) {
            bot -= g.type.label[0] * k + g.spacing.legend;
            keys(H - M0 + 4);
        }

        if (empty) {
            text(W / 2, Math.max(top, (top + H - M0) / 2), fit((read && (read.state === 'refused')) ? (words.refused || '') : (words.empty || ''), 'label', W - 2 * M0), 'label', p.ink3, 'middle');

            return marks;
        }

        if (d.kind === 'table') {
            dataTable();
        } else if (d.kind === 'donut') {
            dataDonut();
        } else if ((d.kind === 'line') || (d.kind === 'area')) {
            dataLine();
        } else {
            dataBars();
        }

        return marks;

        function every() {
            return Math.max(1, Math.ceil(n / 12));
        }

        // Columns grow up from the zero line, and down from it for a value
        // below zero; a stack keeps its parts above and below zero apart.
        // The figure stands over the highest column, or under the lowest
        // when no column rises above zero.
        function dataBars() {
            var x0 = M0 + g.grid.axis, x1 = W - M0, stacked = (d.kind === 'stacked_bar'), totals = [], lows = [], sc, band, k, bw, r, mark, under, i;
            var Y = function (v) { return level(sc, v); }, cap = g.type.label[0] * (DATA_SIZES[d.size] || 1) * 0.8;

            for (i = 0; i < n; i++) {
                totals[i] = 0;
                lows[i] = 0;
                series.forEach(function (one) {
                    var v = Math.max(0, one.values[i]), u = Math.min(0, one.values[i]);

                    totals[i] = stacked ? totals[i] + v : Math.max(totals[i], v);
                    lows[i] = stacked ? lows[i] + u : Math.min(lows[i], u);
                });
            }

            sc = axis(x0, x1, top, bot, Math.min.apply(null, lows), Math.max(Math.max.apply(null, totals), 1e-9));
            band = (x1 - x0) / n;
            k = stacked ? 1 : series.length;
            bw = Math.min(mk.barMax, band * mk.barBand / 100 / k);
            r = Math.min(mk.barRadius, bw / 2);
            under = (Math.max.apply(null, totals) <= 0) && (Math.min.apply(null, lows) < 0);
            mark = under ? lows.indexOf(Math.min.apply(null, lows)) : totals.indexOf(Math.max.apply(null, totals));

            for (i = 0; i < n; i++) {
                (function (i) {
                    var cx = x0 + band * (i + 0.5), acc = 0, low = 0, last = series.length - 1, lastLow = -1;

                    series.forEach(function (one, j) {
                        if (one.values[i] < 0) {
                            lastLow = j;
                        }
                    });

                    series.forEach(function (one, j) {
                        var v = Math.max(0, one.values[i]), u = Math.min(0, one.values[i]), x = stacked ? cx - bw / 2 : cx - (k * bw + (k - 1) * mk.groupGap) / 2 + j * (bw + mk.groupGap);
                        var y0 = Y(acc) - ((stacked && j) ? mk.stackGap : 0), y1 = Y(acc + v), rr, q;

                        if (y0 - y1 > 0.5) {
                            if (!stacked || (j === last)) {
                                rr = Math.min(r, (y0 - y1) / 2);
                                q = [[x, y0]].concat(dataArc(x + rr, y1 + rr, rr, Math.PI, 1.5 * Math.PI), dataArc(x + bw - rr, y1 + rr, rr, 1.5 * Math.PI, 2 * Math.PI), [[x + bw, y0]]);
                                poly(q, colours[j % colours.length]);
                            } else {
                                rect(x, y1, bw, y0 - y1, colours[j % colours.length]);
                            }
                        }

                        // A part below zero: from the zero line (or the part above it) down.
                        if (u < 0) {
                            y0 = Y(low) + ((stacked && (low < 0)) ? mk.stackGap : 0);
                            y1 = Y(low + u);

                            if (y1 - y0 > 0.5) {
                                if (!stacked || (j === lastLow)) {
                                    rr = Math.min(r, (y1 - y0) / 2);
                                    q = [[x + bw, y0]].concat(dataArc(x + bw - rr, y1 - rr, rr, 0, 0.5 * Math.PI), dataArc(x + rr, y1 - rr, rr, 0.5 * Math.PI, Math.PI), [[x, y0]]);
                                    poly(q, colours[j % colours.length]);
                                } else {
                                    rect(x, y0, bw, y1 - y0, colours[j % colours.length]);
                                }
                            }
                        }

                        if (stacked) {
                            acc += v;
                            low += u;
                        }
                    });

                    if ((i % every() === 0) || (i === n - 1)) {
                        text(cx, bot + 32, fit(labels[i], 'axis', band * every() - 8), 'axis', null, 'middle');
                    }

                    if ((i === mark) && under) {
                        text(cx, Y(lows[i]) + 14 + cap, dataFormat(lows[i], d.format), 'label', p.ink, 'middle');
                    } else if (i === mark) {
                        text(cx, Y(totals[i]) - 14, dataFormat(totals[i], d.format), 'label', p.ink, 'middle');
                    }
                }(i));
            }
        }

        function dataLine() {
            var x0 = M0 + g.grid.axis, x1 = W - M0 - 90, max = 1e-9, min = 0, sc, X, Y, i;

            series.forEach(function (one) {
                one.values.forEach(function (v) { max = Math.max(max, v); min = Math.min(min, v); });
            });

            // A line passes below the zero line; an area fills to it.
            sc = axis(x0, x1, top, bot, min, max);
            X = function (i) { return (n > 1) ? x0 + 12 + (x1 - x0 - 24) * i / (n - 1) : (x0 + x1) / 2; };
            Y = function (v) { return level(sc, v); };

            for (i = 0; i < n; i++) {
                if ((i % every() === 0) || (i === n - 1)) {
                    text(X(i), bot + 32, fit(labels[i], 'axis', (x1 - x0) / Math.min(n, 12) - 8), 'axis', null, 'middle');
                }
            }

            series.forEach(function (one, j) {
                var c = colours[j % colours.length], pts = one.values.map(function (v, i) { return [X(i), Y(v)]; }), end = one.values[n - 1];

                if (d.kind === 'area') {
                    poly(pts.concat([[X(n - 1), Y(0)], [X(0), Y(0)]]), dataWash(c, p.background));
                }

                line(pts, c, mk.line);
                dot(X(n - 1), Y(end), c);
                text(X(n - 1) + 18, Y(end) + 7, dataFormat(end, d.format), 'label', p.ink);
            });
        }

        // A slice below zero has no share of a whole: it is left out of the
        // ring and its total, and its legend line keeps its figure with the
        // sign and a dash for the share.
        function dataDonut() {
            var values = series[0].values.map(function (v) { return Math.max(0, v); }), total = values.reduce(function (a, b) { return a + b; }, 0);
            var wide = (W >= 1000), R = Math.max(40, Math.min(mk.donutOuter, (W - 2 * M0) / 2, wide ? (H - M0 - top) / 2 : (H - M0 - top - 64 * n) / 2));
            var r = R * mk.donutInner / mk.donutOuter, cx = wide ? M0 + R + 90 : W / 2, cy = wide ? Math.max(top + R, (top + H) / 2) : top + R;
            var a = -Math.PI / 2, live = values.filter(function (v) { return v > 0; }).length, lx = wide ? cx + R + 110 : M0, rx = W - M0;
            var ly = wide ? cy - (n - 1) * 32 : cy + R + 64, colour = function (i) { return d.colours.length ? d.colours[i % d.colours.length] : ((i < p.series.length) ? p.series[i] : p.other); };

            values.forEach(function (v, i) {
                var b, gap = (live > 1) ? 0.012 : 0;

                if (v <= 0) {
                    return;
                }

                b = a + 2 * Math.PI * v / total;
                poly(dataArc(cx, cy, R, a + gap, b - gap).concat(dataArc(cx, cy, r, b - gap * R / r, a + gap * R / r)), colour(i));
                a = b;
            });

            text(cx, cy + 20, dataFormat(total, d.format), 'figure', null, 'middle');

            values.forEach(function (v, i) {
                var y = ly + i * 64;

                rect(lx, y - 16, 18, 18, colour(i));
                text(lx + 32, y, fit(labels[i], 'label', rx - lx - 180), 'label', p.ink);
                text(rx, y, (series[0].values[i] < 0) ? '–' : (total ? Math.round(v / total * 100) : 0) + ' %', 'label', p.ink, 'end');
                text(rx - 100, y, dataFormat(series[0].values[i], d.format), 'axis', null, 'end');
            });
        }

        function dataTable() {
            var row = mk.row, x0 = M0, x1 = W - M0, cols = series.length, first = cols ? (x1 - x0) * 0.4 : (x1 - x0), each = cols ? (x1 - x0 - first) / cols : 0;
            var room = Math.floor((H - M0 - top - row) / row), shown = Math.min(n, Math.max(0, room)), more = n + (read.cut || 0) - shown, y = top, i;

            if (more > 0) {
                shown = Math.max(0, Math.min(n, room - 1));
                more = n + (read.cut || 0) - shown;
            }

            text(x0, y + 28, fit(read.labelName || '', 'label', first - 16), 'label');
            series.forEach(function (one, j) {
                text(x0 + first + each * (j + 1), y + 28, fit(one.name, 'label', each - 16), 'label', null, 'end');
            });
            y += row;
            rect(x0, y - mk.baseline / 2, x1 - x0, mk.baseline, p.baseline);

            for (i = 0; i < shown; i++) {
                text(x0, y + 29, fit(labels[i], 'axis', first - 16), 'axis', p.ink);
                series.forEach(function (one, j) {
                    var v = (one.texts[i] !== null) ? one.texts[i] : dataFormat(one.values[i], d.format, true);

                    text(x0 + first + each * (j + 1), y + 29, fit(v, 'axis', each - 16), 'axis', p.ink, 'end');
                });
                y += row;
                rect(x0, y, x1 - x0, mk.grid, p.grid);
            }

            if (more > 0) {
                text(x0, y + 29, String(words.more || '').replace('%d', String(more)), 'note');
            }
        }
    }

    // The rows the Data menu's samples are drawn from.
    var DATA_SAMPLE_ROWS = 50;

    // A table's columns in order as the Data menu reads them: [{ id, name,
    // number }], number when the column has a cell that is a number among
    // the first rows and every cell there that is not empty is one.
    // columns: { id: { name } } in the table's order; rows as dataSeries().
    function dataColumns(columns, rows) {
        var first = (Array.isArray(rows) ? rows : []).slice(0, 200);

        return Object.keys(columns || {}).filter(dataColumnId).map(function (id) {
            var seen = 0, ok = true;

            first.forEach(function (r) {
                var v = (r && r.cells && (typeof r.cells === 'object')) ? r.cells[id] : undefined;

                if (dataText(v) === '') {
                    return;
                }

                if (dataNumber(v) === null) {
                    ok = false;
                } else {
                    seen++;
                }
            });

            return { id: id, name: String((columns[id] && columns[id].name) || ''), number: ok && (seen > 0) };
        });
    }

    // A starting description of a kind ('table' or a chart kind) for a
    // table, or null when its columns do not fit the kind: a chart needs a
    // number column (a stacked bar two, a line or an area two rows). The
    // label is the first column that is no number (else the first), the
    // values the number columns beside it, up to five (a donut one, a
    // plain table any five columns); a label that comes again is grouped
    // with sum. title: the table's name.
    function dataStart(table, kind, columns, rows, title) {
        var cols = dataColumns(columns, rows), label, values, labels = {}, again = false, d;

        rows = Array.isArray(rows) ? rows : [];

        if (!cols.length) {
            return null;
        }

        label = (cols.filter(function (c) { return !c.number; })[0] || cols[0]).id;

        if (kind === 'table') {
            values = cols.filter(function (c) { return c.id !== label; }).slice(0, DATA_MAX.values).map(function (c) { return c.id; });
            d = { table: table, show: 'table', label: label, values: values };
        } else {
            values = cols.filter(function (c) { return c.number && (c.id !== label); }).map(function (c) { return c.id; });
            values = values.slice(0, (kind === 'donut') ? 1 : DATA_MAX.values);

            if (!values.length || ((kind === 'stacked_bar') && (values.length < 2)) || (((kind === 'line') || (kind === 'area')) && (rows.length < 2)) || (DATA_KINDS.indexOf(kind) < 0)) {
                return null;
            }

            rows.forEach(function (r) {
                var v = dataText((r && r.cells) ? r.cells[label] : '');

                again = again || labels.hasOwnProperty('=' + v);
                labels['=' + v] = true;
            });
            d = { table: table, show: 'chart', kind: kind, label: label, values: values, group: again ? 'sum' : 'none' };
        }

        d.title = String(title || '').replace(/[\n\r]+/g, ' ').trim().slice(0, DATA_MAX.title);

        return dataCheck(d).ok ? dataCheck(d).data : null;
    }

    // The kinds the Data menu offers for a table, in the menu's order:
    // 'table' and each chart kind its columns fit (dataStart()).
    function dataFits(columns, rows) {
        return ['table'].concat(DATA_KINDS).filter(function (kind) {
            return dataStart(1, kind, columns, rows, '') !== null;
        });
    }

    // The cards "Show on a canvas" offers (the Data screen): 'table' alone
    // for As a table; for As a chart the chart kinds the columns fit, or
    // 'table' alone when none does (the picker then says why).
    function dataShowKinds(show, columns, rows) {
        var charts = dataFits(columns, rows).filter(function (kind) { return kind !== 'table'; });

        return ((show === 'chart') && charts.length) ? charts : ['table'];
    }

    // A checked description turned to another kind, its choices kept where
    // the kind takes them: a donut keeps the first value, a chart without a
    // value takes the first number column; null when the columns do not fit.
    function dataWithKind(d, kind, columns, rows) {
        var out = clone(d), nums;

        if (kind === 'table') {
            out.show = 'table';
            delete out.kind;
        } else {
            out.show = 'chart';
            out.kind = kind;
            nums = dataColumns(columns, rows).filter(function (c) { return c.number && (c.id !== out.label); }).map(function (c) { return c.id; });

            if (out.group !== 'count') {
                out.values = out.values.filter(function (id) { return nums.indexOf(id) >= 0; });
                out.values = out.values.length ? out.values : nums.slice(0, 1);
                out.values = (kind === 'donut') ? out.values.slice(0, 1) : out.values;
            }
        }

        return dataCheck(out).ok ? dataCheck(out).data : null;
    }

    // The tables a document's data layers name, in the open scene and every
    // other one, once each in the order they first come, as strings.
    function dataTablesOf(doc) {
        var out = [], lists = [(doc && Array.isArray(doc.layers)) ? doc.layers : []];

        ((doc && Array.isArray(doc.scenes)) ? doc.scenes : []).forEach(function (sc) {
            lists.push((sc && Array.isArray(sc.layers)) ? sc.layers : []);
        });
        lists.forEach(function (layers) {
            layers.forEach(function (l) {
                var id = (l && (l.type === 'data') && l.data) ? (parseInt(l.data.table, 10) || 0) : 0;

                if ((id > 0) && (out.indexOf(String(id)) < 0)) {
                    out.push(String(id));
                }
            });
        });

        return out;
    }

    // Is the picture a save draws kept by the Workspace (the caller's
    // save.url: a channel's or a note's canvas, edited in place or sent), or
    // a copy sent to a channel (to.url)? That file is shown to every reader
    // of the channel and to a guest, whatever table they may read, so its
    // data layers are drawn with no rows; the card draws them again for each
    // reader. A copy into Files (to.folder), a File Manager save and a
    // download keep the rows of now: a still.
    function dataSendBare(mode, to) {
        return to ? !!to.url : (mode === 'url');
    }

    var DATA = {
        dataTablesOf: dataTablesOf, dataSendBare: dataSendBare,
        DATA_SIZES: DATA_SIZES, DATA_SAMPLE_ROWS: DATA_SAMPLE_ROWS, dataColumns: dataColumns, dataStart: dataStart, dataFits: dataFits, dataShowKinds: dataShowKinds, dataWithKind: dataWithKind,
        DATA_KINDS: DATA_KINDS, DATA_GROUPS: DATA_GROUPS, DATA_SORTS: DATA_SORTS, DATA_MAX: DATA_MAX, DATA_GUIDE: DATA_GUIDE,
        dataCheck: dataCheck, dataNumber: dataNumber, dataText: dataText, dataFormat: dataFormat, dataStep: dataStep, dataScale: dataScale,
        dataDate: dataDate, dataSeries: dataSeries, dataMarks: dataMarks
    };

    // ---- SEND (pg_image_editor.js: the main button's menu) ----

    // The choices of the menu beside the main button (the split button's
    // chevron), in order. c.channel: the caller's save posts in a channel
    // (save.url with a send option); c.send: the caller can send to channels
    // (the Workspace is on, the person in it); c.files: the person may edit a
    // folder of Files (Save to Files); c.replace: Save writes over a file;
    // c.motion: something moves; c.artboard: the document is a canvas, which
    // is what a channel takes and what Download draws; c.convert: a photo
    // the server can draw, sent to a channel as a copy turned into a canvas.
    function sendMenu(c) {
        var out = [];

        c = c || {};

        if (c.channel) {
            if (c.send && c.artboard) {
                out.push('sendOther');
            }

            if (c.files) {
                out.push('savePicture');

                if (c.motion) {
                    out.push('saveVideo');
                }
            }

            if (c.artboard) {
                out.push('download');
            }

            return out;
        }

        if (c.replace) {
            out.push('saveCopy');
        }

        if (c.send && (c.artboard || c.convert)) {
            out.push('sendChannel');
        }

        return out;
    }

    // The channels a send offers: the ones the server says the person may
    // write in, without the channel the canvas is posted in already and
    // without a row marked post false, in the order given.
    function sendChannels(list, current) {
        var seen = {};

        return (Array.isArray(list) ? list : []).filter(function (ch) {
            var id = ch ? Number(ch.id) : 0;

            if (!(id > 0) || (id === Number(current || 0)) || (ch.post === false) || seen[id]) {
                return false;
            }

            seen[id] = true;

            return true;
        }).map(function (ch) {
            return { id: Number(ch.id), name: String(ch.name || '') };
        });
    }

    // The channels whose name holds the words typed, case and accents
    // aside; all of them for no words.
    function sendFilter(list, words) {
        var fold = function (s) {
            return String(s || '').toLocaleLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/\u0131/g, 'i');
        };
        var w = fold(words).trim();

        return w ? list.filter(function (ch) { return fold(ch.name).indexOf(w) >= 0; }) : list.slice();
    }

    // A downloaded canvas's file name: the canvas's name without its own
    // extension or characters a file name cannot hold, as .png.
    function sendFileName(name) {
        var stem = String(name || '').replace(/\.[a-z0-9]{2,5}$/i, '').replace(/[\\/:*?"<>|\u0000-\u001f]+/g, ' ').replace(/\s+/g, ' ').trim();

        return (stem || 'canvas').slice(0, 120) + '.png';
    }

    // The folder Save to Files chose last, kept in this browser: written
    // through set(key, value), read through get(key) (either may throw or
    // answer nothing: then no folder is picked first).
    var FILES_KEY = 'pgie.filesFolder';

    function filesRemember(id, set) {
        id = Number(id);

        if (id > 0) {
            set(FILES_KEY, String(id));
        }
    }

    function filesRemembered(get) {
        var id = Number(get(FILES_KEY));

        return (id > 0) ? Math.floor(id) : 0;
    }

    // A folder's place in the indented list: two no-break spaces a level.
    function filesIndent(depth) {
        return new Array(Math.max(0, Math.min(12, Number(depth) || 0)) + 1).join('\u00a0\u00a0');
    }

    var SEND = {
        sendMenu: sendMenu, sendChannels: sendChannels, sendFilter: sendFilter, sendFileName: sendFileName,
        filesRemember: filesRemember, filesRemembered: filesRemembered, filesIndent: filesIndent
    };

    // ---- Site colours (pg_image_editor_colors.js) ----

    var SITE_COLORS_MAX = 12;

    // The site_colors answer made safe for the swatch row: well-formed
    // #rrggbb colours, each once, lower case, named (the colour itself when
    // the answer names none), twelve at most; [] for a refusal or no answer.
    function siteColors(res) {
        var out = [], seen = {};

        if (!res || (res.status !== 'success') || !Array.isArray(res.colors)) {
            return out;
        }

        res.colors.forEach(function (c) {
            var hex = (c && (typeof c.color === 'string')) ? c.color.trim().toLowerCase() : '';

            if ((out.length >= SITE_COLORS_MAX) || !/^#[0-9a-f]{6}$/.test(hex) || seen[hex]) {
                return;
            }

            seen[hex] = true;
            out.push({ color: hex, name: ((typeof c.name === 'string') && c.name.trim()) ? c.name.trim().slice(0, 60) : hex });
        });

        return out;
    }

    var SITECOLORS = { siteColors: siteColors };

    // ---- text styles and font pairs (pg_image_editor_textstyles.js) ----

    // The three styles at the top of the Text panel: a size as a part of the
    // board's shorter side, a weight and a line height.
    var TEXT_PRESETS = {
        heading: { size: 0.1, weight: 700, lineHeight: 1.1 },
        subheading: { size: 0.06, weight: 600, lineHeight: 1.2 },
        body: { size: 0.035, weight: 400, lineHeight: 1.4 }
    };

    // A font pair's two parts: the heading and the line under it.
    var FONT_PAIR_PARTS = { head: { size: 0.09, lineHeight: 1.1 }, line: { size: 0.04, lineHeight: 1.3 } };

    var FONT_PAIR_MAX = 12;

    // A size from a part of the board's shorter side, never under 12 px.
    function presetSize(part, board) {
        var side = Math.min(Number(board && board.w) || 0, Number(board && board.h) || 0);

        return Math.max(12, Math.round(side * part));
    }

    // A plain centred text style from `base` (the style last chosen, for its
    // font and colour): no background, outline or shadow.
    function presetBase(base) {
        var s = clone(base || textDefaults());

        s.align = 'center';
        s.italic = false;
        s.spacing = 0;
        s.bg = '';
        s.outline = null;
        s.shadow = null;

        return s;
    }

    // The style of "Add a heading", "Add a subheading" or "Add body text" on
    // a board; null for another kind.
    function textPreset(kind, board, base) {
        var p = TEXT_PRESETS.hasOwnProperty(kind) ? TEXT_PRESETS[kind] : null, s;

        if (!p) {
            return null;
        }

        s = presetBase(base);
        s.size = presetSize(p.size, board);
        s.weight = p.weight;
        s.lineHeight = p.lineHeight;

        return s;
    }

    // The font pairs file (assets/canvas/font-pairs.json) checked: each pair
    // an id, and a head and a line with a family `known` accepts (the Google
    // Fonts catalogue), a weight of TEXT_WEIGHTS and a label key; ids once,
    // at most twelve.
    function fontPairs(data, known) {
        var out = [], seen = {};
        var part = function (p) {
            var family = p ? textFamilyName(p.family) : '';

            if (!family || (family !== p.family) || (known && !known(family)) || (typeof p.text !== 'string') || !/^fontPair[A-Za-z0-9]+$/.test(p.text)) {
                return null;
            }

            return { family: family, weight: (TEXT_WEIGHTS.indexOf(p.weight) >= 0) ? p.weight : 400, text: p.text };
        };

        ((data && Array.isArray(data.pairs)) ? data.pairs : []).forEach(function (p) {
            var head, line;

            if (!p || (typeof p.id !== 'string') || !/^[a-z0-9-]{1,40}$/.test(p.id) || seen[p.id] || (out.length >= FONT_PAIR_MAX)) {
                return;
            }

            head = part(p.head);
            line = part(p.line);

            if (head && line) {
                seen[p.id] = true;
                out.push({ id: p.id, head: head, line: line });
            }
        });

        return out;
    }

    // The two text styles of a pair on a board, heading first.
    function fontPairStyles(pair, board, base) {
        return ['head', 'line'].map(function (k) {
            var s = presetBase(base);

            s.font = 'g:' + pair[k].family;
            s.weight = pair[k].weight;
            s.size = presetSize(FONT_PAIR_PARTS[k].size, board);
            s.lineHeight = FONT_PAIR_PARTS[k].lineHeight;

            return s;
        });
    }

    // Boxes ({ w, h }) stacked in the board's middle, `gap` apart, each
    // centred across: their { x, y }.
    function textStack(board, boxes, gap) {
        var total = 0, y;

        boxes.forEach(function (b, i) {
            total += b.h + (i ? gap : 0);
        });

        y = board.y + (board.h - total) / 2;

        return boxes.map(function (b) {
            var at = { x: textRound(board.x + (board.w - b.w) / 2), y: textRound(y) };

            y += b.h + gap;

            return at;
        });
    }

    var TEXTSTYLES = { TEXT_PRESETS: TEXT_PRESETS, FONT_PAIR_MAX: FONT_PAIR_MAX, textPreset: textPreset, fontPairs: fontPairs, fontPairStyles: fontPairStyles, textStack: textStack };

    // -- Element sets (pg_image_editor_elements.js) --

    // The Sticker tool's element chips, in order; the file's limit; the
    // range of a stroked element's width, in its own box's units.
    var ELEMENT_SETS = ['lines', 'badges', 'ribbons', 'blobs', 'arrows', 'speech', 'ornaments'];
    var ELEMENT_MAX = 60;
    var ELEMENT_WIDTH = [1, 12];
    // The share of the visible board a placed element fits into.
    var ELEMENT_SHARE = 0.35;

    // The checked elements of the elements file: an id [a-z0-9-] once, a set
    // of ELEMENT_SETS, a label key element…, a box 1 to 1000 a side, a path
    // of numbers and path commands only, starting with a move, a stroke
    // width (0 filled) in the range; ELEMENT_MAX at most.
    function elementSets(data) {
        var out = [], seen = {}, list = (data && Array.isArray(data.elements)) ? data.elements : [];
        var size = function (n) { return (typeof n === 'number') && isFinite(n) && (n >= 1) && (n <= 1000); };

        list.forEach(function (e) {
            if (!e || (out.length >= ELEMENT_MAX) || (typeof e.id !== 'string') || !/^[a-z0-9-]{1,40}$/.test(e.id) || seen[e.id]
                || (ELEMENT_SETS.indexOf(e.set) < 0) || (typeof e.label !== 'string') || !/^element[A-Z][A-Za-z0-9]*$/.test(e.label)
                || !size(e.w) || !size(e.h) || (typeof e.d !== 'string') || (e.d.length > 4000) || !/^M[MLHVCQZ0-9.,\s-]*$/.test(e.d)
                || (typeof e.stroke !== 'number') || ((e.stroke !== 0) && ((e.stroke < ELEMENT_WIDTH[0]) || (e.stroke > ELEMENT_WIDTH[1])))) {
                return;
            }

            seen[e.id] = true;
            out.push({ id: e.id, set: e.set, label: e.label, w: e.w, h: e.h, d: e.d, stroke: e.stroke });
        });

        return out;
    }

    function elementWidth(n) {
        return clamp(Math.round(Number(n) || 0), ELEMENT_WIDTH[0], ELEMENT_WIDTH[1]);
    }

    // An element's one path: a filled one takes the colour as its fill, a
    // stroked one as its stroke, with its width and round ends.
    function elementMarkup(e, color, width) {
        var c = svgEscape(color);

        return '<path d="' + svgEscape(e.d) + '"' + (e.stroke
            ? ' fill="none" stroke="' + c + '" stroke-width="' + elementWidth((width === undefined) ? e.stroke : width) + '" stroke-linecap="round" stroke-linejoin="round"/>'
            : ' fill="' + c + '" stroke="none"/>');
    }

    // The colour and width (null for a filled one) of an element's markup;
    // null for markup elementMarkup() did not write.
    function elementPaint(markup) {
        var m = /^<path d="[^"]*" fill="([^"]*)" stroke="([^"]*)"(?: stroke-width="([0-9]+)")?/.exec(String(markup || ''));

        if (!m) {
            return null;
        }

        return (m[1] === 'none') ? { color: m[2], width: m[3] ? Number(m[3]) : null } : { color: m[1], width: null };
    }

    // The markup with a new colour (null keeps it) and, on a stroked one, a
    // new width (undefined keeps it).
    function elementRepaint(markup, color, width) {
        var now = elementPaint(markup), c;

        if (!now) {
            return markup;
        }

        c = svgEscape((color === null) || (color === undefined) ? now.color : color);

        if (now.width === null) {
            return markup.replace(/ fill="[^"]*"/, ' fill="' + c + '"');
        }

        return markup.replace(/ stroke="[^"]*"/, ' stroke="' + c + '"')
            .replace(/ stroke-width="[0-9]+"/, ' stroke-width="' + elementWidth((width === undefined) ? now.width : width) + '"');
    }

    // A placed element: one svg path layer, its box the element's
    // proportions fitted into ELEMENT_SHARE of the visible board, its middle
    // on the point given.
    function elementLayer(e, vr, centre, color) {
        var box = svgFit(e.w, e.h, vr, ELEMENT_SHARE, true);

        return { type: 'svg', kind: 'path', element: e.id, markup: elementMarkup(e, color), vb: { x: 0, y: 0, w: e.w, h: e.h },
            x: centre[0] - box.w / 2, y: centre[1] - box.h / 2, w: box.w, h: box.h, rot: 0, opacity: 1 };
    }

    var ELEMENTS = { ELEMENT_SETS: ELEMENT_SETS, ELEMENT_MAX: ELEMENT_MAX, ELEMENT_WIDTH: ELEMENT_WIDTH, elementSets: elementSets, elementMarkup: elementMarkup,
        elementPaint: elementPaint, elementRepaint: elementRepaint, elementLayer: elementLayer };

    // -- Tabler Icons (pg_image_editor_tabler.js) --

    // The icons' own box, the stroke width range in its units (Tabler draws
    // at 2) and its step, the share of the visible board a placed icon takes
    // (a fifth, as a Bootstrap icon).
    var TABLER_BOX = 24;
    var TABLER_WIDTH = [0.5, 3];
    var TABLER_STEP = 0.25;
    var TABLER_SHARE = 0.2;

    // The checked icons of the file: name => path, a name [a-z0-9-] and a
    // path of path commands and numbers only, starting with a move; none
    // when the file is not a map.
    function tablerIcons(data) {
        var out = Object.create(null), icons = (data && data.icons && (typeof data.icons === 'object') && !Array.isArray(data.icons)) ? data.icons : {};

        Object.keys(icons).forEach(function (name) {
            var d = icons[name];

            if (/^[a-z0-9-]{1,60}$/.test(name) && (typeof d === 'string') && (d.length <= 4000) && /^[Mm][MmLlHhVvCcSsQqTtAaZz0-9.,\s-]*$/.test(d)) {
                out[name] = d;
            }
        });

        return out;
    }

    // The icons whose name holds the query, as iconSearch() finds them:
    // [{ name, d }], at most limit of them and the total in found.
    function tablerSearch(map, query, limit) {
        var codes = {};

        Object.keys(map || {}).forEach(function (name) { codes[name] = 1; });

        var r = iconSearch(codes, query, limit);

        return { icons: r.icons.map(function (i) { return { name: i.name, d: map[i.name] }; }), found: r.found };
    }

    function tablerWidth(n) {
        return clamp(Math.round((Number(n) || 0) / TABLER_STEP) * TABLER_STEP, TABLER_WIDTH[0], TABLER_WIDTH[1]);
    }

    // An icon's one path, stroked in the colour with its width and round
    // ends, as Tabler draws it.
    function tablerMarkup(d, color, width) {
        return '<path d="' + svgEscape(d) + '" fill="none" stroke="' + svgEscape(color) + '" stroke-width="' + tablerWidth(width)
            + '" stroke-linecap="round" stroke-linejoin="round"/>';
    }

    var TABLER_PAINT = /^<path d="([^"]*)" fill="none" stroke="([^"]*)" stroke-width="([0-9.]+)" stroke-linecap="round" stroke-linejoin="round"\/>$/;

    // The colour and width of an icon's markup; null for markup
    // tablerMarkup() did not write.
    function tablerPaint(markup) {
        var m = TABLER_PAINT.exec(String(markup || ''));

        return m ? { color: m[2], width: Number(m[3]) } : null;
    }

    // The markup with a new colour (null keeps it) and width (undefined
    // keeps it); other markup is left as it is.
    function tablerRepaint(markup, color, width) {
        var m = TABLER_PAINT.exec(String(markup || ''));

        if (!m) {
            return markup;
        }

        // The path is written back as it was read, already escaped.
        return '<path d="' + m[1] + '" fill="none" stroke="' + svgEscape((color === null) || (color === undefined) ? m[2] : color) + '" stroke-width="'
            + tablerWidth((width === undefined) ? Number(m[3]) : width) + '" stroke-linecap="round" stroke-linejoin="round"/>';
    }

    // A placed icon: one svg path layer in the icons' box, TABLER_SHARE of
    // the visible board's shorter side, its middle on the point given.
    function tablerLayer(name, d, vr, centre, color) {
        var box = svgFit(TABLER_BOX, TABLER_BOX, vr, TABLER_SHARE, true);

        return { type: 'svg', kind: 'path', tabler: name, markup: tablerMarkup(d, color, 2), vb: { x: 0, y: 0, w: TABLER_BOX, h: TABLER_BOX },
            x: centre[0] - box.w / 2, y: centre[1] - box.h / 2, w: box.w, h: box.h, rot: 0, opacity: 1 };
    }

    var TABLER = { TABLER_BOX: TABLER_BOX, TABLER_WIDTH: TABLER_WIDTH, TABLER_STEP: TABLER_STEP, tablerIcons: tablerIcons, tablerSearch: tablerSearch,
        tablerMarkup: tablerMarkup, tablerPaint: tablerPaint, tablerRepaint: tablerRepaint, tablerLayer: tablerLayer };

    // -- Start from a design (pg_image_editor_starts.js) --

    // The purpose chips in order ('all' shows every design); the index's
    // and a design's limits; the longest side a picture filling a "Your
    // picture" box is cut at.
    var START_PURPOSES = ['all', 'post', 'story', 'banner', 'announcement', 'sale', 'event', 'quote', 'invitation'];
    var START_MAX = 60;
    var START_LAYER_MAX = 40;
    var START_PICTURE_SIDE = 2000;
    var START_SHAPES = ['rect', 'ellipse', 'triangle', 'polygon', 'star'];
    var START_KEY = /^start[A-Z][A-Za-z0-9]*$/;
    var START_HEX = /^#[0-9a-f]{6}$/;
    var START_FILLS = ['solid', 'soft', 'none', 'gradient', 'glass'];
    var START_SITE = [1, 2, 3];
    var START_TEXT_LOOKS = ['blend', 'shadow', 'grad', 'hollow', 'arc', 'echo', 'splice', 'anim'];
    var START_GRID = /^[a-z0-9-]{1,40}$/;

    function startNumber(n, lo, hi) {
        return (typeof n === 'number') && isFinite(n) && (n >= lo) && (n <= hi);
    }

    function startColor(c) {
        return (typeof c === 'string') && START_HEX.test(c.toLowerCase());
    }

    // The designs index (assets/canvas/designs.json) checked: each an id
    // [a-z0-9-] once, a purpose of START_PURPOSES but 'all', a label key
    // start…; START_MAX at most, in the file's order.
    function startIndex(data) {
        var out = [], seen = {};

        ((data && Array.isArray(data.designs)) ? data.designs : []).forEach(function (d) {
            if (!d || (out.length >= START_MAX) || (typeof d.id !== 'string') || !/^[a-z0-9-]{1,40}$/.test(d.id) || seen[d.id]
                || (START_PURPOSES.indexOf(d.purpose) < 1) || (typeof d.label !== 'string') || !START_KEY.test(d.label)) {
                return;
            }

            seen[d.id] = true;
            out.push({ id: d.id, purpose: d.purpose, label: d.label });
        });

        return out;
    }

    // A box inside the board, or null: whole numbers are not asked, a side
    // at least 1 and the box within one board of the edges.
    function startBox(d, W, H) {
        if (!d || !startNumber(d.x, -W, 2 * W) || !startNumber(d.y, -H, 2 * H) || !startNumber(d.w, 1, 2 * W) || !startNumber(d.h, 1, 2 * H)) {
            return null;
        }

        return { x: d.x, y: d.y, w: d.w, h: d.h, rot: startNumber(d.rot, -360, 360) ? d.rot : 0, opacity: startNumber(d.opacity, 0, 1) ? d.opacity : 1 };
    }

    // The widest a text anchored at x may be on a board W wide, by its
    // align, when its design names none.
    function startRoom(align, x, W) {
        var room = (align === 'center') ? 2 * Math.min(x, W - x) : ((align === 'right') ? x : W - x);

        return Math.max(1, room);
    }

    // The looks a design's layer may carry beside its drawing, each checked
    // by the norm the canvas draws it with and kept in that form: on every
    // layer a blend mode and a shadow; on a shape a texture, the gradient
    // or glass its fill names and a Site colour's place (site, 1-3); on a
    // text a gradient fill, hollow letters, a curve, an echo or a splice;
    // on a "Your picture" box a duotone the picture filling it takes.
    // False when a look is given and not usable: the design is refused, as
    // for any bad layer.
    function startLooks(d, l) {
        var v, shape = START_SHAPES.indexOf(l.type) >= 0;

        if (d.blend !== undefined) {
            if (!blendOf(d)) {
                return false;
            }

            l.blend = d.blend;
        }

        if (d.shadow !== undefined) {
            if (!(v = shadowNorm(d.shadow))) {
                return false;
            }

            l.shadow = v;
        }

        if (shape) {
            if (d.texture !== undefined) {
                if (!(v = textureNorm(d.texture))) {
                    return false;
                }

                l.texture = v;
            }

            if (l.fill === 'gradient') {
                if (!(v = gradNorm(d.grad))) {
                    return false;
                }

                l.grad = v;
            } else if (l.fill === 'glass') {
                if (GLASS_KINDS.indexOf(l.type) < 0) {
                    return false;
                }

                l.glass = glassNorm((d.glass && (typeof d.glass === 'object')) ? d.glass : GLASS_DEFAULT);
            }

            if (d.site !== undefined) {
                if ((START_SITE.indexOf(d.site) < 0) || (l.fill === 'gradient') || (l.fill === 'glass')) {
                    return false;
                }

                l.site = d.site;
            }
        } else if (l.type === 'text') {
            if (d.grad !== undefined) {
                if (!(v = gradNorm(d.grad)) || (d.hollow === true)) {
                    return false;
                }

                l.grad = v;
            }

            if (d.hollow === true) {
                l.hollow = true;
            }

            if (d.arc !== undefined) {
                if (!startNumber(d.arc, -360, 360) || !d.arc) {
                    return false;
                }

                l.arc = d.arc;
            }

            if ((d.echo !== undefined) && (d.splice !== undefined)) {
                return false;
            }

            if (d.echo !== undefined) {
                if (!(v = textEcho(d.echo))) {
                    return false;
                }

                l.echo = v.color ? v : { count: v.count, dx: v.dx, dy: v.dy };
            }

            if (d.splice !== undefined) {
                if (!(v = textSplice(d.splice))) {
                    return false;
                }

                l.splice = v.color ? v : { dx: v.dx, dy: v.dy };
            }

            // A highlight over the whole text (a curved text has none): its
            // kind and colour, the range set once the words are known.
            if (d.mark !== undefined) {
                if (!d.mark || (TEXT_MARK_KINDS.indexOf(d.mark.kind) < 0) || ((d.mark.color !== undefined) && !startColor(d.mark.color)) || (l.arc !== undefined)) {
                    return false;
                }

                l.mark = { kind: d.mark.kind, color: (d.mark.color !== undefined) ? d.mark.color.toLowerCase() : TEXT_MARK_COLORS[d.mark.kind] };
            }

            if (d.anim !== undefined) {
                if (!(v = startMotion(d.anim))) {
                    return false;
                }

                l.anim = v;
            }
        } else if (d.filter !== undefined) {
            if ((d.filter !== 'duotone') || !Array.isArray(d.duo) || (d.duo.length !== 2) || !startColor(d.duo[0]) || !startColor(d.duo[1])) {
                return false;
            }

            l.filter = 'duotone';
            l.duo = [d.duo[0].toLowerCase(), d.duo[1].toLowerCase()];
        }

        return true;
    }

    // A design text's entrance: { in: { kind, unit, gap, ms, delay, ease,
    // dir } } with a kind that can play by units (Fade, Slide, Rise, Pop),
    // by word or by letter; what it leaves out is the panel's own start.
    // null for anything else (the design is refused).
    function startMotion(a) {
        var p = a && (typeof a === 'object') && a['in'], m;

        if (!p || (typeof p !== 'object') || (Object.keys(a).length !== 1) || (MOTION_UNIT_KINDS.indexOf(p.kind) < 0) || (MOTION_UNITS.indexOf(p.unit) < 1)
            || ((p.gap !== undefined) && !startNumber(p.gap, 0, MOTION_GAP_MAX)) || ((p.ms !== undefined) && !startNumber(p.ms, 100, 10000))
            || ((p.delay !== undefined) && !startNumber(p.delay, 0, MOTION_MAX)) || ((p.ease !== undefined) && (MOTION_EASES.indexOf(p.ease) < 0))
            || ((p.dir !== undefined) && (MOTION_DIRS.indexOf(p.dir) < 0))) {
            return null;
        }

        m = newMotion('in', p.kind);
        m.unit = p.unit;
        ['gap', 'ms', 'delay', 'ease', 'dir'].forEach(function (k) {
            if (p[k] !== undefined) {
                m[k] = p[k];
            }
        });

        return { 'in': m };
    }

    // A shape's colour on the board: the site's colour at its place (site,
    // 1-3) when the site has one, else the design's own.
    function startSiteColor(l, colors) {
        var c = (l && l.site && Array.isArray(colors)) ? colors[l.site - 1] : null;

        c = (c && (typeof c === 'object')) ? c.color : c;

        return startColor(c) ? c.toLowerCase() : l.color;
    }

    // One layer of a design checked, or null. A text keeps a label key as
    // its words, a font (sans, serif or a family `known` accepts), its
    // anchor (x by its align, y its top) and the widest it may be (maxW); a
    // shape of START_SHAPES its box and paint; a slot ("Your picture") its
    // box and corner radius.
    function startLayer(d, W, H, known) {
        var l, box;

        if (!d || (typeof d !== 'object')) {
            return null;
        }

        if (d.type === 'text') {
            var font = String(d.font || 'sans'), family = (font.slice(0, 2) === 'g:') ? textFamilyName(font.slice(2)) : '';

            if ((typeof d.text !== 'string') || !START_KEY.test(d.text) || !startNumber(d.x, 0, W) || !startNumber(d.y, 0, H) || !startNumber(d.size, 8, 1000)
                || !startColor(d.color) || (family ? ((family !== font.slice(2)) || (known && !known(family))) : !TEXT_FONTS.hasOwnProperty(font))) {
                return null;
            }

            l = { type: 'text', text: d.text, font: font, size: d.size, weight: (TEXT_WEIGHTS.indexOf(d.weight) >= 0) ? d.weight : 400,
                italic: d.italic === true, align: (['left', 'center', 'right'].indexOf(d.align) >= 0) ? d.align : 'left', color: d.color.toLowerCase(),
                lineHeight: startNumber(d.lineHeight, 0.8, 3) ? d.lineHeight : 1.2, spacing: startNumber(d.spacing, -0.2, 1) ? d.spacing : 0,
                x: d.x, y: d.y, maxW: startNumber(d.maxW, 1, W) ? d.maxW : startRoom(d.align, d.x, W), opacity: startNumber(d.opacity, 0, 1) ? d.opacity : 1 };

            return startLooks(d, l) ? l : null;
        }

        box = startBox(d, W, H);

        if (!box) {
            return null;
        }

        if (d.type === 'slot') {
            box.type = 'slot';
            box.radius = startNumber(d.radius, 0, Math.min(d.w, d.h) / 2) ? d.radius : 0;

            return startLooks(d, box) ? box : null;
        }

        // An empty device frame of a kind, its tone dark, light or a colour.
        if (d.type === 'device') {
            if ((DEVICE_KINDS.indexOf(d.kind) < 0) || ((d.tone !== undefined) && (d.tone !== 'dark') && (d.tone !== 'light') && !startColor(d.tone))) {
                return null;
            }

            box.type = 'device';
            box.kind = d.kind;

            if (d.tone !== undefined) {
                box.tone = d.tone.toLowerCase();
            }

            return startLooks(d, box) ? box : null;
        }

        // A layout grid's empty frames in the box, upright: the grid's id and
        // its cells (as the layouts file has them), gap, corners and margin.
        if (d.type === 'layout') {
            if ((typeof d.grid !== 'string') || !START_GRID.test(d.grid) || (box.rot !== 0) || !Array.isArray(d.cells)
                || (d.cells.length < LAYOUT_CELLS[0]) || (d.cells.length > LAYOUT_CELLS[1]) || !d.cells.every(layoutCellOk)) {
                return null;
            }

            box.type = 'layout';
            box.grid = d.grid;
            box.cells = d.cells.map(function (c) { return c.slice(); });
            Object.assign(box, layoutValues(d));

            return startLooks(d, box) ? box : null;
        }

        if ((START_SHAPES.indexOf(d.type) < 0) || !startColor(d.color)) {
            return null;
        }

        l = box;
        l.type = d.type;
        l.color = d.color.toLowerCase();
        l.fill = (START_FILLS.indexOf(d.fill) >= 0) ? d.fill : 'solid';
        l.stroke = startNumber(d.stroke, 0, 200) ? d.stroke : 0;
        l.dash = (['solid', 'dashed', 'dotted'].indexOf(d.dash) >= 0) ? d.dash : 'solid';

        if (l.fill === 'none' && !l.stroke) {
            return null;
        }

        if (d.type === 'rect') {
            l.radius = startNumber(d.radius, 0, Math.min(d.w, d.h) / 2) ? d.radius : 0;
        } else if (d.type === 'polygon') {
            l.sides = startNumber(d.sides, 3, 12) ? Math.round(d.sides) : 6;
        } else if (d.type === 'star') {
            l.points = startNumber(d.points, 3, 12) ? Math.round(d.points) : 5;
            l.inner = startNumber(d.inner, 0.1, 0.9) ? d.inner : 0.48;
        }

        return startLooks(d, l) ? l : null;
    }

    // A design file checked against its index entry: the same id, the
    // entry's purpose and label, a size of 16-8000 a side, a background
    // colour or transparent, its layers (bottom first) each well formed;
    // null when the file is not the design or keeps no layer.
    function startDesign(data, entry, known) {
        var W, H, out, layers = [];

        if (!data || !entry || (data.id !== entry.id) || !startNumber(data.width, 16, 8000) || !startNumber(data.height, 16, 8000)
            || !Array.isArray(data.layers) || (data.layers.length > START_LAYER_MAX)) {
            return null;
        }

        W = Math.round(data.width);
        H = Math.round(data.height);

        for (var i = 0; i < data.layers.length; i++) {
            var l = startLayer(data.layers[i], W, H, known);

            if (!l) {
                return null;
            }

            layers.push(l);
        }

        if (!layers.length) {
            return null;
        }

        out = { id: entry.id, purpose: entry.purpose, label: entry.label, width: W, height: H,
            background: (data.background === 'transparent') ? 'transparent' : (startColor(data.background) ? data.background.toLowerCase() : '#ffffff'), layers: layers };

        // The ground's gradient or colour blobs and its texture, checked as
        // the Canvas tool keeps them on a blank canvas.
        if (data.grad !== undefined) {
            if (!(out.grad = blobsNorm(data.grad) || gradNorm(data.grad))) {
                return null;
            }
        }

        if (data.texture !== undefined) {
            if (!(out.texture = textureNorm(data.texture)) || (out.background === 'transparent')) {
                return null;
            }
        }

        return out;
    }

    // The designs a purpose chip shows, in their order.
    function startPurposeList(designs, purpose) {
        return (designs || []).filter(function (d) {
            return !purpose || (purpose === 'all') || (d.purpose === purpose);
        });
    }

    // A design's text as a text layer with its words, without its box.
    function startText(d, words) {
        var l = textDefaults();

        ['font', 'size', 'weight', 'italic', 'align', 'color', 'lineHeight', 'spacing', 'opacity'].forEach(function (k) {
            l[k] = d[k];
        });
        START_TEXT_LOOKS.forEach(function (k) {
            if (d[k] !== undefined) {
                l[k] = clone(d[k]);
            }
        });
        l.type = 'text';
        l.text = String(words || '');
        l.rot = 0;

        // The highlight covers the words in the panel's language.
        if (d.mark && l.text) {
            l.marks = [{ from: 0, to: Array.from(l.text).length, kind: d.mark.kind, color: d.mark.color }];
        }

        return l;
    }

    // A design's device as an empty device frame layer in its box (as the
    // Devices chip adds one), named, with its blend and shadow.
    function startDeviceLayer(d, name) {
        var def = DEVICES.filter(function (x) { return x.id === d.kind; })[0], l;

        if (!def) {
            return null;
        }

        l = { type: 'frame', shape: def.id, d: devicePath(def.id, { x: 0, y: 0, w: def.w, h: def.h }).clip, vw: def.w, vh: def.h,
            x: d.x, y: d.y, w: d.w, h: d.h, rot: d.rot || 0, opacity: (d.opacity === undefined) ? 1 : d.opacity, tone: d.tone || def.tone, name: String(name || '') };
        startLookCopy(d, l);

        return deviceNorm(l);
    }

    // A design's layout as the laid group gid of empty frames in its box
    // (as the Layouts chip lays one), each named "<name> n", bottom first;
    // side is the board's shorter side the thousandths are of.
    function startLayoutLayers(d, side, gid, name) {
        return layoutFrames({ id: d.grid, cells: d.cells }, { x: d.x, y: d.y, w: d.w, h: d.h }, d, side, gid).map(function (l, i) {
            l.name = String(name || '') + ' ' + (i + 1);
            startLookCopy(d, l);

            return l;
        });
    }

    // A frame's looks from its design layer: a blend and a shadow.
    function startLookCopy(d, l) {
        ['blend', 'shadow'].forEach(function (k) {
            if (d[k] !== undefined) {
                l[k] = clone(d[k]);
            }
        });
    }

    // The size a text of width w at `size` takes so it is no wider than
    // maxW (a longer translation); never under 8 px.
    function startTextFit(size, w, maxW) {
        if (!(w > maxW) || !(maxW > 0)) {
            return size;
        }

        return Math.max(8, Math.floor(size * maxW / w));
    }

    // Where a text of width w sits: x is its left edge, middle or right
    // edge by its align; y its top.
    function startTextPlace(d, w) {
        var x = (d.align === 'center') ? d.x - w / 2 : ((d.align === 'right') ? d.x - w : d.x);

        return { x: textRound(x), y: textRound(d.y) };
    }

    // A "Your picture" box as an svg layer: a light, dashed rectangle with
    // the words in its middle, marked slot so a picture can fill it.
    function startSlotLayer(d, label) {
        var w = d.w, h = d.h, sw = Math.max(2, Math.round(Math.min(w, h) / 120)), fs = Math.max(12, Math.round(Math.min(w, h) / 10));
        var r = Math.max(0, d.radius || 0), dash = sw * 4;

        return { type: 'svg', kind: 'g', slot: true, name: String(label || ''), vb: { x: 0, y: 0, w: w, h: h },
            markup: '<g><rect x="' + sw / 2 + '" y="' + sw / 2 + '" width="' + (w - sw) + '" height="' + (h - sw) + '" rx="' + r + '" fill="#e9ecef" stroke="#868e96" stroke-width="' + sw
                + '" stroke-dasharray="' + dash + ' ' + dash + '"/><text x="' + (w / 2) + '" y="' + (h / 2) + '" text-anchor="middle" dominant-baseline="middle" font-family="system-ui, sans-serif" font-size="' + fs
                + '" fill="#495057">' + svgEscape(label) + '</text></g>',
            x: d.x, y: d.y, w: w, h: h, rot: d.rot || 0, opacity: (d.opacity === undefined) ? 1 : d.opacity };
    }

    // The part of a picture (iw × ih) a box (bw × bh) shows when the picture
    // covers it, centred: sx, sy, sw, sh in the picture's pixels, and the
    // size it is kept at (w × h, the box's ratio, the longer side at most
    // `max`, never more pixels than the part has).
    function startCover(iw, ih, bw, bh, max) {
        var ratio = bw / bh, sw = iw, sh = iw / ratio, k;

        if (sh > ih) {
            sh = ih;
            sw = ih * ratio;
        }

        k = Math.min(1, (max || START_PICTURE_SIDE) / Math.max(sw, sh));

        return { sx: textRound((iw - sw) / 2), sy: textRound((ih - sh) / 2), sw: textRound(sw), sh: textRound(sh),
            w: Math.max(1, Math.round(sw * k)), h: Math.max(1, Math.round(sh * k)) };
    }

    // The type a picture filling a box is kept as: a JPEG only when it came
    // as one (its name, or its data address), else a PNG, so a GIF's or a
    // WebP's see-through parts stay see-through instead of turning black.
    function startPictureType(name, src) {
        return (/\.jpe?g$/i.test(String(name || '')) || /^data:image\/jpeg[;,]/i.test(String(src || ''))) ? 'image/jpeg' : 'image/png';
    }

    // The design that stays picked once the purpose chip changes: the one
    // picked while its tile is still shown, else none (Blank).
    function startPickAfter(designs, purpose, picked) {
        return (picked && startPurposeList(designs, purpose).some(function (d) { return d.id === picked; })) ? picked : null;
    }

    var STARTS = { START_PURPOSES: START_PURPOSES, START_MAX: START_MAX, START_PICTURE_SIDE: START_PICTURE_SIDE, startIndex: startIndex, startDesign: startDesign,
        startPurposeList: startPurposeList, startText: startText, startTextFit: startTextFit, startTextPlace: startTextPlace, startSlotLayer: startSlotLayer, startCover: startCover,
        startPictureType: startPictureType, startPickAfter: startPickAfter, startSiteColor: startSiteColor, startDeviceLayer: startDeviceLayer,
        startLayoutLayers: startLayoutLayers };

    // -- resize to other sizes (pg_image_editor_resize.js) --

    // A unit (a layer, or an outermost group as one) spans a side of the
    // board when its box covers RESIZE_SPAN of it. A text drawn under
    // RESIZE_FLOOR px after a resize, when it was not before, is named. At
    // most RESIZE_MAX sizes at a time: every preset and a custom one.
    var RESIZE_SPAN = 0.9, RESIZE_FLOOR = 12, RESIZE_MAX = BOARD_PRESETS.length + 1;

    // Layer types whose drawing follows their box, so a bar or a
    // background of them may stretch; a picture, a text or an icon never
    // does.
    var RESIZE_STRETCH = ['rect', 'ellipse', 'svg'];

    // The sizes to make: the ticked presets in their order, then the
    // custom size when it is ticked and both sides are whole numbers of
    // SIZE_MIN to SIZE_MAX; a size twice once. [[key, w, h]], 'custom' as
    // the custom one's key.
    function resizeSizes(ticks, custom) {
        var out = [], seen = {}, side = function (v) {
            var n = Number(v);

            return ((String(v).trim() !== '') && (n === Math.round(n)) && (n >= SIZE_MIN) && (n <= SIZE_MAX)) ? n : 0;
        };
        var put = function (key, w, h) {
            if (w && h && !seen[w + 'x' + h] && (out.length < RESIZE_MAX)) {
                seen[w + 'x' + h] = true;
                out.push([key, w, h]);
            }
        };

        BOARD_PRESETS.forEach(function (p) {
            if ((ticks || []).indexOf(p[0]) >= 0) {
                put(p[0], p[1], p[2]);
            }
        });

        if (custom && custom.on) {
            put('custom', side(custom.w), side(custom.h));
        }

        return out;
    }

    // A made canvas's name: the canvas's name without its extension, then
    // the size ("Poster 1080x1920"); the size alone for an unnamed one.
    function resizeName(name, w, h) {
        var stem = String(name || '').split(/[\\/]/).pop().replace(/\.[a-z0-9]{2,5}$/i, '').trim();

        return (stem ? stem + ' ' : '') + w + 'x' + h;
    }

    // The units of a layer list: each outermost group as one, every other
    // layer alone, in the order their first layer comes. { list, box }.
    function resizeUnits(layers) {
        var units = [], byGroup = {};

        (layers || []).forEach(function (l) {
            var g = groupPath(l)[0];

            if (g && byGroup.hasOwnProperty(g)) {
                byGroup[g].list.push(l);
                return;
            }

            var u = { list: [l] };

            if (g) {
                byGroup[g] = u;
            }

            units.push(u);
        });

        units.forEach(function (u) {
            u.box = bounds(u.list);
        });

        return units;
    }

    // One side of a unit on the new board: a unit whose middle lies in the
    // first third keeps its distance from that edge times k, one in the
    // last third its distance from the far edge, one between keeps its
    // middle at the same share of the side. a and len on the old side
    // `from`, len1 its new length on the side `to`; answers the new start.
    function resizeAxis(a, len, from, to, k, len1) {
        var mid = a + len / 2;

        if (mid < from / 3) {
            return a * k;
        }

        if (mid > from * 2 / 3) {
            return to - (from - a - len) * k - len1;
        }

        return mid / from * to - len1 / 2;
    }

    // Where a unit's box (on a W x H board) goes on a w x h board, and its
    // scale on each axis: { x, y, sx, sy }. Every unit scales by k, the
    // scale that fits the old board in the new one. A unit spanning both
    // sides is a background: it stretches when it may (stretch), else it
    // covers the new board (the larger scale), centred. A unit spanning
    // one side that may stretch is a bar: that side stretches with the
    // board, the other scales by k. The rest is placed by resizeAxis().
    function resizePlace(box, W, H, w, h, stretch) {
        var k = Math.min(w / W, h / H), spanX = box.w >= RESIZE_SPAN * W, spanY = box.h >= RESIZE_SPAN * H;
        var sx = k, sy = k, x, y;

        if (spanX && spanY && !stretch) {
            sx = sy = Math.max(w / W, h / H);
        } else {
            sx = (stretch && spanX) ? w / W : k;
            sy = (stretch && spanY) ? h / H : k;
        }

        x = (stretch && spanX) ? box.x * sx : resizeAxis(box.x, box.w, W, w, k, box.w * sx);
        y = (stretch && spanY) ? box.y * sy : resizeAxis(box.y, box.h, H, h, k, box.h * sy);

        return { x: x, y: y, sx: sx, sy: sy };
    }

    // Layer l of a unit whose box goes to place: its middle carried, its
    // box scaled on each axis; a text's letters, a stroke, a rectangle's
    // corners, a shadow by the smaller scale; motion keys' moves (its own and its
    // groups') by the axes' scales.
    function resizeLayer(l, box, place) {
        var c = clone(l), s = Math.min(place.sx, place.sy);
        var mx = place.x + (l.x + l.w / 2 - box.x) * place.sx, my = place.y + (l.y + l.h / 2 - box.y) * place.sy;

        c.w = textRound(l.w * place.sx);
        c.h = textRound(l.h * place.sy);
        c.x = textRound(mx - c.w / 2);
        c.y = textRound(my - c.h / 2);

        if (l.type === 'text') {
            c.size = textRound(clamp((Number(l.size) || 1) * s, 2, 4000));

            // A language's correction by hand is a box in document units:
            // it goes where the layer goes, its width and letters scaled as
            // the layer's (languageCorrection()).
            if (c.corrections && (typeof c.corrections === 'object') && !Array.isArray(c.corrections)) {
                Object.keys(c.corrections).forEach(function (code) {
                    var fix = languageCorrectionBox(c.corrections[code]);

                    if (fix) {
                        c.corrections[code] = { x: textRound(clamp(place.x + (fix.x - box.x) * place.sx, -100000, 100000)), y: textRound(clamp(place.y + (fix.y - box.y) * place.sy, -100000, 100000)),
                            w: textRound(clamp(fix.w * place.sx, 1, 100000)), size: textRound(clamp(fix.size * s, 0.5, 10000)) };
                    }
                });
            }
        }

        if (Number(l.stroke) > 0) {
            c.stroke = textRound(Number(l.stroke) * s);
        }

        if ((l.type === 'rect') && (Number(l.radius) > 0)) {
            c.radius = textRound(Number(l.radius) * s);
        }

        // A text's shadow is a share of its letters; the others' is in
        // document units.
        if (l.shadow && (typeof l.shadow === 'object') && (l.type !== 'text')) {
            c.shadow = Object.assign({}, l.shadow, shadowScale(l.shadow, s));
        }

        var moves = function (keys) {
            return keys.map(function (key) {
                return (key && (typeof key === 'object')) ? Object.assign({}, key, { x: keyNumber(key.x, 0) * place.sx, y: keyNumber(key.y, 0) * place.sy }) : key;
            });
        };

        if (c.anim && Array.isArray(c.anim.keys)) {
            c.anim.keys = moves(c.anim.keys);
        }

        // A group's own motion, kept on each of its layers (fxOf()), moves
        // in document units too.
        if (c.gfx && (typeof c.gfx === 'object')) {
            Object.keys(c.gfx).forEach(function (gid) {
                var fx = c.gfx[gid];

                if (fx && (typeof fx === 'object') && Array.isArray(fx.keys)) {
                    fx.keys = moves(fx.keys);
                }
            });
        }

        return c;
    }

    // layers from a W x H board placed on a w x h one (resizePlace() per
    // unit). Texts that fall under RESIZE_FLOOR there are added to small.
    function resizeLayers(layers, W, H, w, h, small) {
        var out = [];

        resizeUnits(layers).forEach(function (u) {
            var one = u.list[0], stretch = (u.list.length === 1) && !groupPath(one).length && (RESIZE_STRETCH.indexOf(one.type) >= 0) && !Number(one.rot);
            var place = u.box ? resizePlace(u.box, W, H, w, h, stretch) : null;

            u.list.forEach(function (l) {
                var c = place ? resizeLayer(l, u.box, place) : clone(l);

                if ((l.type === 'text') && (Number(l.size) >= RESIZE_FLOOR) && (c.size < RESIZE_FLOOR)) {
                    small.push(l.id);
                }

                out.push(c);
            });
        });

        // The units are walked in order, so a group's layers, which lie
        // next to each other (groupTidy()), keep the document's order.
        return out;
    }

    // A copy of a canvas (doc with an artboard) at w x h: every scene's
    // layers placed by resizeLayers(), the background kept. small lists
    // the texts under the floor: { id, scene } ('' the open scene's).
    function resizeDoc(doc, w, h) {
        var d = clone(doc), W = Number(doc.artboard.width) || 1, H = Number(doc.artboard.height) || 1, small = [], list;

        w = boardSide(w);
        h = boardSide(h);
        list = [];
        d.layers = resizeLayers(d.layers || [], W, H, w, h, list);
        list.forEach(function (id) { small.push({ id: id, scene: '' }); });

        (d.scenes || []).forEach(function (s) {
            if ((s.id !== d.scene) && Array.isArray(s.layers)) {
                list = [];
                s.layers = resizeLayers(s.layers, W, H, w, h, list);
                list.forEach(function (id) { small.push({ id: id, scene: s.id }); });
            }
        });

        d.artboard.width = w;
        d.artboard.height = h;
        delete d.selection;

        return { doc: d, small: small };
    }

    var RESIZE = { RESIZE_SPAN: RESIZE_SPAN, RESIZE_FLOOR: RESIZE_FLOOR, RESIZE_MAX: RESIZE_MAX, RESIZE_STRETCH: RESIZE_STRETCH, resizeSizes: resizeSizes,
        resizeName: resizeName, resizeUnits: resizeUnits, resizeAxis: resizeAxis, resizePlace: resizePlace, resizeLayer: resizeLayer, resizeLayers: resizeLayers, resizeDoc: resizeDoc };

    // ---- photo frames (pg_image_editor_frames.js) ----
    //
    // A frame is the one layer type of its own: a shape (a path in its own
    // box, kept in the layer) that cuts a photo. The photo covers the frame
    // at zoom 1 and is moved inside it by fx, fy: -1 to 1 of the room the
    // photo has past the frame's edges on each axis, 0 centred. The place is
    // a share of the frame, so a resized or turned frame keeps it.

    var FRAME_ZOOM = [1, 8];
    var FRAME_SHARE = 0.45;
    var FRAME_PHOTO = ['src', 'pw', 'ph', 'zoom', 'fx', 'fy', 'fileId', 'fileName'];
    var FRAME_OWN = [
        { id: 'circle', label: 'frameCircle', w: 100, h: 100, d: 'M50 0 C77.6 0 100 22.4 100 50 C100 77.6 77.6 100 50 100 C22.4 100 0 77.6 0 50 C0 22.4 22.4 0 50 0 Z' },
        { id: 'rounded', label: 'frameRounded', w: 100, h: 100, d: 'M16 0 H84 C92.8 0 100 7.2 100 16 V84 C100 92.8 92.8 100 84 100 H16 C7.2 100 0 92.8 0 84 V16 C0 7.2 7.2 0 16 0 Z' },
        { id: 'arch', label: 'frameArch', w: 80, h: 100, d: 'M0 100 V40 C0 17.9 17.9 0 40 0 C62.1 0 80 17.9 80 40 V100 Z' },
        { id: 'blob', label: 'frameBlob', w: 100, h: 100, d: 'M52 3 C72 1 91 13 96 34 C100 55 92 78 73 90 C54 100 28 97 14 82 C2 68 1 43 10 26 C19 10 34 4 52 3 Z' }
    ];

    // The frame shapes: the own four, then the element set's filled badges
    // (checked by elementSets()) but its circle, which the first one is.
    function frameShapes(elements) {
        var out = FRAME_OWN.map(clone);

        (Array.isArray(elements) ? elements : []).forEach(function (e) {
            if (e && (e.set === 'badges') && (e.stroke === 0) && (e.id !== 'badge-circle')) {
                out.push({ id: e.id, label: e.label, w: e.w, h: e.h, d: e.d });
            }
        });

        return out;
    }

    // An empty frame of the shape, its proportions fitted into FRAME_SHARE
    // of the visible board, its middle on the point given.
    function frameLayer(shape, vr, centre) {
        var box = svgFit(shape.w, shape.h, vr, FRAME_SHARE, true);

        return { type: 'frame', shape: shape.id, d: shape.d, vw: shape.w, vh: shape.h,
            x: centre[0] - box.w / 2, y: centre[1] - box.h / 2, w: box.w, h: box.h, rot: 0, opacity: 1 };
    }

    // The frame without its photo.
    function frameClear(l) {
        var n = clone(l);

        FRAME_PHOTO.forEach(function (k) {
            delete n[k];
        });

        return n;
    }

    // The frame holding a picture ({ src, w, h } and its fileId, or the
    // fileName of one from this computer), covering it, centred.
    function frameFill(l, pic) {
        var n = frameClear(l);

        n.src = pic.src;
        n.pw = Math.max(1, Number(pic.w) || 1);
        n.ph = Math.max(1, Number(pic.h) || 1);
        n.zoom = 1;
        n.fx = 0;
        n.fy = 0;

        if (pic.fileId) {
            n.fileId = pic.fileId;
        } else if (pic.fileName) {
            n.fileName = pic.fileName;
        }

        return n;
    }

    // The box the photo covers, unturned, in the layers' units: the frame's
    // box, or a device's screen (devicePath()).
    function frameWindow(l) {
        var kind = deviceKind(l), s = kind ? devicePath(kind, l).screen : null;

        return s ? { x: s.x, y: s.y, w: s.w, h: s.h } : { x: l.x, y: l.y, w: l.w, h: l.h };
    }

    // The photo's size in the frame's units: covering its window, times the
    // zoom.
    function frameScaled(l) {
        var b = frameWindow(l), s = Math.max(b.w / l.pw, b.h / l.ph) * clamp(Number(l.zoom) || 1, FRAME_ZOOM[0], FRAME_ZOOM[1]);

        return { w: l.pw * s, h: l.ph * s };
    }

    // The photo's box, unturned, in the layers' units; null for an empty
    // frame.
    function frameFit(l) {
        if (!l || !l.src || !(l.pw > 0) || !(l.ph > 0)) {
            return null;
        }

        var b = frameWindow(l), p = frameScaled(l), fx = clamp(Number(l.fx) || 0, -1, 1), fy = clamp(Number(l.fy) || 0, -1, 1);

        return { x: b.x + (b.w - p.w) / 2 + fx * (p.w - b.w) / 2, y: b.y + (b.h - p.h) / 2 + fy * (p.h - b.h) / 2, w: p.w, h: p.h };
    }

    // The photo's place after a move by dx, dy (layers' units, on screen),
    // taken along the frame's own axes; it never shows the frame's ground.
    function frameMove(l, dx, dy) {
        var b = frameWindow(l), p = frameScaled(l), a = -(l.rot || 0) * Math.PI / 180;
        var lx = dx * Math.cos(a) - dy * Math.sin(a), ly = dx * Math.sin(a) + dy * Math.cos(a);
        var share = function (now, d, room) {
            return (room > 1e-9) ? Math.round(clamp((Number(now) || 0) + 2 * d / room, -1, 1) * 1e6) / 1e6 : 0;
        };

        return { fx: share(l.fx, lx, p.w - b.w), fy: share(l.fy, ly, p.h - b.h) };
    }

    // A zoom held to FRAME_ZOOM; the place stays the same share.
    function frameZoom(l, zoom) {
        return { zoom: clamp(Number(zoom) || 1, FRAME_ZOOM[0], FRAME_ZOOM[1]) };
    }

    // ---- LAYOUT: layout grids (pg_image_editor_frames.js, the Layouts chip) ----
    //
    // A grid is a list of cells, each [x, y, w, h] as fractions of a box
    // (assets/canvas/layouts.json, six bento and six collage grids). A press
    // lays a group of photo frames over the canvas inside a margin. Each
    // frame keeps layout: { g, id, cell, gap, radius, margin }: g its group,
    // id the grid, cell its own fractions, and gap, radius (the corners)
    // and margin in thousandths of the canvas's shorter side, the same on
    // every member. The frames hold their cells, so a saved canvas needs no
    // grids file; the group is laid again from them.

    var LAYOUT_KINDS = ['bento', 'collage'];
    var LAYOUT_MAX = 24;
    var LAYOUT_CELLS = [2, 9];
    var LAYOUT_GAP = [0, 100];
    var LAYOUT_RADIUS = [0, 200];
    var LAYOUT_MARGIN = [0, 200];
    var LAYOUT_LEAST = 2;
    var LAYOUT_START = { gap: 16, radius: 24, margin: 40 };

    function layoutRound(v) {
        return Math.round(v * 100) / 100;
    }

    // A cell: four numbers 0-1, at least 0.05 wide and high, inside the box.
    function layoutCellOk(c) {
        return Array.isArray(c) && (c.length === 4) && c.every(function (n) { return (typeof n === 'number') && isFinite(n) && (n >= 0) && (n <= 1); })
            && (c[2] >= 0.05) && (c[3] >= 0.05) && (c[0] + c[2] <= 1.0001) && (c[1] + c[3] <= 1.0001);
    }

    // The checked grids of the layouts file: an id [a-z0-9-] once, a kind
    // of LAYOUT_KINDS, LAYOUT_CELLS cells each layoutCellOk(); LAYOUT_MAX at
    // most. [] for anything else.
    function layoutGrids(data) {
        var out = [], seen = {};

        ((data && Array.isArray(data.layouts)) ? data.layouts : []).forEach(function (g) {
            if ((out.length >= LAYOUT_MAX) || !g || (typeof g.id !== 'string') || !/^[a-z0-9-]{1,40}$/.test(g.id) || seen[g.id]
                || (LAYOUT_KINDS.indexOf(g.kind) < 0) || !Array.isArray(g.cells)
                || (g.cells.length < LAYOUT_CELLS[0]) || (g.cells.length > LAYOUT_CELLS[1]) || !g.cells.every(layoutCellOk)) {
                return;
            }

            seen[g.id] = true;
            out.push({ id: g.id, kind: g.kind, cells: g.cells.map(function (c) { return c.slice(); }) });
        });

        return out;
    }

    // Gap, radius and margin held to their ranges, whole thousandths.
    function layoutValues(o) {
        var v = function (key, range) {
            var n = Number(o && o[key]);

            return isFinite(n) && (o[key] !== null) && (o[key] !== '') ? clamp(Math.round(n), range[0], range[1]) : LAYOUT_START[key];
        };

        return { gap: v('gap', LAYOUT_GAP), radius: v('radius', LAYOUT_RADIUS), margin: v('margin', LAYOUT_MARGIN) };
    }

    // The cells of layout ({ cells, gap, radius, margin, side }) laid in
    // box: the margin taken off each side, gap between neighbouring cells
    // (none on the inner box's edge), each { x, y, w, h, r } with its
    // corner radius held to half its shorter side. side is the canvas's
    // shorter side the thousandths are of (the box's when not given).
    function layoutCells(box, layout) {
        var o = layout || {}, v = layoutValues(o), side = (Number(o.side) > 0) ? Number(o.side) : Math.min(box.w, box.h), u = side / 1000;
        var g = v.gap * u, r = v.radius * u, m = Math.min(v.margin * u, Math.max(0, Math.min(box.w, box.h) / 2 - 1));
        var iw = box.w - 2 * m, ih = box.h - 2 * m, ix = box.x + m, iy = box.y + m;

        return (Array.isArray(o.cells) ? o.cells : []).filter(layoutCellOk).map(function (c) {
            var w = Math.max(1, c[2] * (iw + g) - g), h = Math.max(1, c[3] * (ih + g) - g);

            return { x: layoutRound(ix + c[0] * (iw + g)), y: layoutRound(iy + c[1] * (ih + g)), w: layoutRound(w), h: layoutRound(h),
                r: layoutRound(Math.min(r, w / 2, h / 2)) };
        });
    }

    // A rounded rectangle's path in its own w x h box (lines and cubic
    // curves only, as a frame's shapes).
    function layoutPath(w, h, r) {
        var k = 0.5523, c = r * (1 - k), n = layoutRound;

        if (!(r > 0)) {
            return 'M0 0 H' + n(w) + ' V' + n(h) + ' H0 Z';
        }

        return 'M' + n(r) + ' 0 H' + n(w - r) + ' C' + n(w - c) + ' 0 ' + n(w) + ' ' + n(c) + ' ' + n(w) + ' ' + n(r)
            + ' V' + n(h - r) + ' C' + n(w) + ' ' + n(h - c) + ' ' + n(w - c) + ' ' + n(h) + ' ' + n(w - r) + ' ' + n(h)
            + ' H' + n(r) + ' C' + n(c) + ' ' + n(h) + ' 0 ' + n(h - c) + ' 0 ' + n(h - r)
            + ' V' + n(r) + ' C0 ' + n(c) + ' ' + n(c) + ' 0 ' + n(r) + ' 0 Z';
    }

    // Frame l laid on cell c ({ x, y, w, h, r }), its picture kept: the
    // photo covers the new box from the same place (frameFit()).
    function layoutPut(l, c, layout) {
        var n = clone(l);

        n.x = c.x;
        n.y = c.y;
        n.w = c.w;
        n.h = c.h;
        n.rot = 0;
        n.d = layoutPath(c.w, c.h, c.r);
        n.vw = c.w;
        n.vh = c.h;
        n.shape = 'cell';
        n.layout = layout;

        return n;
    }

    // The empty frames of grid laid in box (values: gap, radius, margin),
    // bottom first, grouped as gid; no ids yet.
    function layoutFrames(grid, box, values, side, gid) {
        var v = layoutValues(values);

        return layoutCells(box, { cells: grid.cells, gap: v.gap, radius: v.radius, margin: v.margin, side: side }).map(function (c, i) {
            return layoutPut({ type: 'frame', opacity: 1, grp: [gid] }, c,
                { g: gid, id: grid.id, cell: grid.cells[i].slice(), gap: v.gap, radius: v.radius, margin: v.margin });
        });
    }

    // Whether l is a laid frame of group gid.
    function layoutMember(l, gid) {
        return !!l && (l.type === 'frame') && !!l.layout && (l.layout.g === gid) && layoutCellOk(l.layout.cell) && (groupPath(l).indexOf(gid) >= 0);
    }

    // Group gid's layout: { id, gap, radius, margin }; null when no frame
    // of it is laid.
    function layoutOf(layers, gid) {
        var l = (layers || []).filter(function (o) { return layoutMember(o, gid); })[0];

        return l ? Object.assign({ id: String(l.layout.id || '') }, layoutValues(l.layout)) : null;
    }

    // The laid group ids pick (M.groupPicked(), each member laid and none
    // locked: laying it again moves them all); '' otherwise.
    function layoutPicked(layers, ids) {
        var gid = groupPicked(layers, ids);

        return (gid && (layers || []).every(function (l) { return (groupPath(l).indexOf(gid) < 0) || (layoutMember(l, gid) && !l.locked); })) ? gid : '';
    }

    // The inner box (the margin's inside) group gid's frames are laid in,
    // found from their boxes and their cells: a moved group, or one with a
    // frame deleted, is laid again where it is. A group turned as one is
    // read as it was before the turn, about the same middle. box: the
    // frames' outer box to read instead of their own (a group resized).
    function layoutInner(layers, gid, side, box) {
        var list = (layers || []).filter(function (l) { return layoutMember(l, gid); }), now = layoutOf(layers, gid);
        var rot = list.length ? (Number(list[0].rot) || 0) : 0, turn = null, mid, out;
        var g, x0, y0, x1, y1, u0, v0, u1, v1, sx, sy;

        if (!list.length) {
            return null;
        }

        if (!box && (rot % 360) && list.every(function (l) { return Math.abs((Number(l.rot) || 0) - rot) < 0.01; })) {
            turn = function (x, y, deg) {
                var a = deg * Math.PI / 180;

                return [x * Math.cos(a) - y * Math.sin(a), x * Math.sin(a) + y * Math.cos(a)];
            };
            list = list.map(function (l) {
                var c = turn(l.x + l.w / 2, l.y + l.h / 2, -rot);

                return { x: c[0] - l.w / 2, y: c[1] - l.h / 2, w: l.w, h: l.h, layout: l.layout };
            });
        }

        if (box) {
            x0 = box.x;
            y0 = box.y;
            x1 = box.x + box.w;
            y1 = box.y + box.h;
        } else {
            x0 = Math.min.apply(null, list.map(function (l) { return l.x; }));
            y0 = Math.min.apply(null, list.map(function (l) { return l.y; }));
            x1 = Math.max.apply(null, list.map(function (l) { return l.x + l.w; }));
            y1 = Math.max.apply(null, list.map(function (l) { return l.y + l.h; }));
        }

        g = now.gap * side / 1000;
        u0 = Math.min.apply(null, list.map(function (l) { return l.layout.cell[0]; }));
        v0 = Math.min.apply(null, list.map(function (l) { return l.layout.cell[1]; }));
        u1 = Math.max.apply(null, list.map(function (l) { return l.layout.cell[0] + l.layout.cell[2]; }));
        v1 = Math.max.apply(null, list.map(function (l) { return l.layout.cell[1] + l.layout.cell[3]; }));
        sx = (x1 - x0 + g) / Math.max(0.05, u1 - u0);
        sy = (y1 - y0 + g) / Math.max(0.05, v1 - v0);

        out = { x: x0 - u0 * sx, y: y0 - v0 * sy, w: Math.max(1, sx - g), h: Math.max(1, sy - g) };

        if (turn) {
            mid = turn(out.x + out.w / 2, out.y + out.h / 2, rot);
            out.x = mid[0] - out.w / 2;
            out.y = mid[1] - out.h / 2;
        }

        return out;
    }

    // Layout values v held to what box has room for on these cells, each
    // cell at least LAYOUT_LEAST wide and high: a value past that would
    // draw as the held one, and the box could not be found again from the
    // frames (layoutInner()). The one being changed (key) gives way first.
    function layoutHeld(box, cells, v, side, key) {
        var u = side / 1000, out = Object.assign({}, v), least = function (at) {
            return Math.max(0.05, Math.min.apply(null, cells.map(function (c) { return c[at]; })));
        };
        var sides = [[box.w, 1 / least(2)], [box.h, 1 / least(3)]];
        var most = {
            margin: function (s) { return (s[0] - LAYOUT_LEAST * s[1] - out.gap * u * (s[1] - 1)) / 2; },
            gap: function (s) { return (s[1] > 1) ? (s[0] - LAYOUT_LEAST * s[1] - 2 * out.margin * u) / (s[1] - 1) : Infinity; }
        };

        ((key === 'gap') ? ['gap', 'margin'] : ['margin', 'gap']).forEach(function (k) {
            out[k] = Math.max(0, Math.min(out[k], Math.floor(Math.min(most[k](sides[0]), most[k](sides[1])) / u + 0.1)));
        });

        return out;
    }

    // The layers with group gid laid again: patch changes its gap, radius
    // or margin (the outer box stays, so a margin grows inward); inner, a
    // new inner box (a resized group), else the one it has. Each frame
    // keeps its cell and its picture. side: the canvas's shorter side.
    function layoutLay(layers, gid, patch, side, inner) {
        var now = layoutOf(layers, gid), from = inner || layoutInner(layers, gid, side), u = side / 1000, m, outer, v;

        if (!now || !from) {
            return layers;
        }

        m = now.margin * u;
        outer = { x: from.x - m, y: from.y - m, w: from.w + 2 * m, h: from.h + 2 * m };
        v = layoutHeld(outer, layers.filter(function (l) { return layoutMember(l, gid); }).map(function (l) { return l.layout.cell; }),
            layoutValues(Object.assign({}, now, patch || {})), side, (patch && (patch.gap !== undefined)) ? 'gap' : 'margin');

        return layers.map(function (l) {
            if (!layoutMember(l, gid)) {
                return l;
            }

            return layoutPut(l, layoutCells(outer, { cells: [l.layout.cell], gap: v.gap, radius: v.radius, margin: v.margin, side: side })[0],
                { g: gid, id: now.id, cell: l.layout.cell.slice(), gap: v.gap, radius: v.radius, margin: v.margin });
        });
    }

    // The layers with group gid laid on another grid in the same box. Its
    // frames take the new cells in reading order, filled ones first, so
    // pictures stay; a missing cell gets an empty frame on top of the
    // group, a frame past the new count leaves the group (empty ones go).
    function layoutChange(layers, gid, grid, side) {
        var now = layoutOf(layers, gid), from = layoutInner(layers, gid, side), u = side / 1000, m, outer, cells, order, out, take = {}, add = [];

        if (!now || !from || !grid || !Array.isArray(grid.cells)) {
            return layers;
        }

        m = now.margin * u;
        outer = { x: from.x - m, y: from.y - m, w: from.w + 2 * m, h: from.h + 2 * m };
        now = Object.assign(layoutHeld(outer, grid.cells, now, side, ''), { id: now.id });
        cells = layoutCells(outer, { cells: grid.cells, gap: now.gap, radius: now.radius, margin: now.margin, side: side });
        order = layers.filter(function (l) { return layoutMember(l, gid); }).sort(function (a, b) {
            return ((b.src ? 1 : 0) - (a.src ? 1 : 0)) || (a.layout.cell[1] - b.layout.cell[1]) || (a.layout.cell[0] - b.layout.cell[0]);
        });

        order.forEach(function (l, i) {
            take[l.id] = i;
        });

        var layout = function (i) {
            return { g: gid, id: grid.id, cell: grid.cells[i].slice(), gap: now.gap, radius: now.radius, margin: now.margin };
        };

        out = [];
        layers.forEach(function (l) {
            var i = layoutMember(l, gid) ? take[l.id] : -1, c;

            if (i < 0) {
                out.push(l);

                return;
            }

            if (i < cells.length) {
                out.push(layoutPut(l, cells[i], layout(i)));
            } else if (l.src) {
                c = clone(l);
                c.grp = groupPath(l).filter(function (g) { return g !== gid; });
                delete c.layout;
                out.push(c);
            }
        });

        for (var i = order.length; i < cells.length; i++) {
            add.push(layoutPut({ type: 'frame', opacity: 1, grp: groupPath(order[0]).slice(0, groupPath(order[0]).indexOf(gid) + 1) }, cells[i], layout(i)));
        }

        add.forEach(function (l) {
            l.id = newId({ layers: out.concat(add.filter(function (o) { return o.id; })) });
        });

        // The new frames go right after the group's topmost frame.
        var last = -1;

        out.forEach(function (l, at) {
            if (layoutMember(l, gid)) {
                last = at;
            }
        });

        Array.prototype.splice.apply(out, [last + 1, 0].concat(add));

        return groupTidy(out);
    }

    // ---- DEVICES: device frames (pg_image_editor_frames.js, the Devices chip) ----
    //
    // A device is a photo frame whose shape names it: phone, tablet,
    // laptop, desktop (a screen on a stand) or browser (a window). Its body
    // is drawn from the box by devicePath(), so a resized device keeps its
    // bezels; the photo covers the screen's rectangle (frameWindow()). The
    // layer keeps tone ('dark', 'light' or '#rrggbb') and, for the browser,
    // address (the address line's text). Its d, vw and vh are the screen at
    // the device's own size, so a drawer that knows no devices still cuts
    // the photo to about the screen.

    var DEVICES = [
        { id: 'phone', label: 'devicePhone', w: 100, h: 204, tone: 'dark' },
        { id: 'tablet', label: 'deviceTablet', w: 150, h: 200, tone: 'dark' },
        { id: 'laptop', label: 'deviceLaptop', w: 200, h: 128, tone: 'dark' },
        { id: 'desktop', label: 'deviceDesktop', w: 200, h: 170, tone: 'dark' },
        { id: 'browser', label: 'deviceBrowser', w: 200, h: 140, tone: 'light' }
    ];
    var DEVICE_KINDS = DEVICES.map(function (d) { return d.id; });
    var DEVICE_ADDRESS_MAX = 120;
    var DEVICE_COLOR = '#3b5bdb';
    var DEVICE_TONES = {
        dark: { body: '#1d1f23', detail: '#0b0c0e', field: '#34383e', ink: '#d0d4d9' },
        light: { body: '#e6e8eb', detail: '#b8bec5', field: '#ffffff', ink: '#495057' }
    };
    // The browser window's three dots, the same in every tone.
    var DEVICE_DOTS = ['#ff5f57', '#febc2e', '#28c840'];

    // The device a layer is, or ''.
    function deviceKind(l) {
        return (!!l && (l.type === 'frame') && (DEVICE_KINDS.indexOf(l.shape) >= 0)) ? l.shape : '';
    }

    // A tone as stored: 'dark', 'light' or a '#rrggbb' colour; anything
    // else is dark.
    function deviceToneValue(tone) {
        return ((tone === 'dark') || (tone === 'light')) ? tone : (hexParse(tone) || 'dark');
    }

    // The colours a tone draws with: body, detail (camera, notch, stand),
    // field (the address line) and ink (its text). A colour tone darkens
    // for the details and lightens for the field.
    function deviceTone(tone) {
        var v = deviceToneValue(tone);

        if (DEVICE_TONES[v]) {
            return clone(DEVICE_TONES[v]);
        }

        return { body: v, detail: hexMix(v, '#000000', 0.45), field: hexMix(v, '#ffffff', 0.75), ink: '#343a40' };
    }

    function devNum(v) {
        return String(Math.round(v * 100) / 100);
    }

    // A rectangle's path with its corners rounded by r (one number, or
    // [top left, top right, bottom right, bottom left]), each held to half
    // the shorter side.
    function devRect(x, y, w, h, r) {
        var m = Math.max(0, Math.min(w, h) / 2), c = (Array.isArray(r) ? r : [r, r, r, r]).map(function (v) { return clamp(Number(v) || 0, 0, m); });
        var arc = function (rad, tx, ty) {
            return rad ? ' A' + devNum(rad) + ' ' + devNum(rad) + ' 0 0 1 ' + devNum(tx) + ' ' + devNum(ty) : '';
        };

        return 'M' + devNum(x + c[0]) + ' ' + devNum(y) + ' H' + devNum(x + w - c[1]) + arc(c[1], x + w, y + c[1])
            + ' V' + devNum(y + h - c[2]) + arc(c[2], x + w - c[2], y + h)
            + ' H' + devNum(x + c[3]) + arc(c[3], x, y + h - c[3])
            + ' V' + devNum(y + c[0]) + arc(c[0], x + c[0], y) + ' Z';
    }

    function devCircle(cx, cy, r) {
        return 'M' + devNum(cx - r) + ' ' + devNum(cy) + ' A' + devNum(r) + ' ' + devNum(r) + ' 0 1 1 ' + devNum(cx + r) + ' ' + devNum(cy)
            + ' A' + devNum(r) + ' ' + devNum(r) + ' 0 1 1 ' + devNum(cx - r) + ' ' + devNum(cy) + ' Z';
    }

    // The device of kind drawn in box ({ x, y, w, h }): screen, the
    // rectangle the photo covers ({ x, y, w, h, r }); clip, the screen's
    // path; parts, [{ role, d }] drawn over the photo in order, role body
    // (filled even-odd, the screen a hole in it), detail, field or dot0 to
    // dot2; field, the browser's address line ({ x, y, w, h }), else null.
    // Every length is a share of the box's shorter side, so a stretched
    // device keeps its bezels. null for an unknown kind.
    function devicePath(kind, box) {
        var x = Number(box.x) || 0, y = Number(box.y) || 0, w = Math.max(1e-6, Number(box.w) || 0), h = Math.max(1e-6, Number(box.h) || 0);
        var s = Math.min(w, h), parts = [], field = null, sc, r, b, lid, hb, hm, hf, bar, d, fx, fy, fw, fh, cx = x + w / 2;
        var screen = function (sx, sy, sw, sh, corners) {
            sc = { x: sx, y: sy, w: Math.max(1e-6, sw), h: Math.max(1e-6, sh), r: corners };
        };

        if (kind === 'phone') {
            r = 0.17 * s;
            b = 0.045 * s;
            screen(x + b, y + b, w - 2 * b, h - 2 * b, Math.max(0, r - b));
            parts.push({ role: 'body', d: devRect(x, y, w, h, r) });
            parts.push({ role: 'detail', d: devRect(cx - 0.15 * sc.w, sc.y + 0.035 * s, 0.3 * sc.w, 0.075 * s, 0.0375 * s) });
        } else if (kind === 'tablet') {
            r = 0.08 * s;
            b = 0.06 * s;
            screen(x + b, y + b, w - 2 * b, h - 2 * b, Math.max(0, 0.4 * (r - b)));
            parts.push({ role: 'body', d: devRect(x, y, w, h, r) });
            parts.push({ role: 'detail', d: devCircle(cx, y + b / 2, 0.012 * s) });
        } else if (kind === 'laptop') {
            hb = 0.07 * h;
            lid = { x: x + 0.09 * w, y: y, w: 0.82 * w, h: h - hb };
            b = 0.03 * s;
            screen(lid.x + b, lid.y + b, lid.w - 2 * b, lid.h - 2.6 * b, 0);
            parts.push({ role: 'body', d: devRect(lid.x, lid.y, lid.w, lid.h, [0.035 * s, 0.035 * s, 0, 0]) });
            parts.push({ role: 'body', d: devRect(x, y + h - hb, w, hb, [0, 0, 0.6 * hb, 0.6 * hb]) });
            parts.push({ role: 'detail', d: devRect(cx - 0.08 * w, y + h - hb, 0.16 * w, 0.35 * hb, [0, 0, 0.17 * hb, 0.17 * hb]) });
        } else if (kind === 'desktop') {
            hm = 0.8 * h;
            hf = 0.05 * h;
            b = 0.03 * s;
            screen(x + b, y + b, w - 2 * b, hm - 3.2 * b, 0);
            parts.push({ role: 'body', d: devRect(x, y, w, hm, 0.03 * s) });
            parts.push({ role: 'detail', d: devRect(cx - 0.05 * w, y + hm, 0.1 * w, h - hm - hf, 0) });
            parts.push({ role: 'body', d: devRect(cx - 0.18 * w, y + h - hf, 0.36 * w, hf, [0.4 * hf, 0.4 * hf, 0.2 * hf, 0.2 * hf]) });
        } else if (kind === 'browser') {
            r = 0.035 * s;
            bar = Math.min(0.13 * s, 0.4 * h);
            screen(x, y + bar, w, h - bar, [0, 0, r, r]);
            parts.push({ role: 'body', d: devRect(x, y, w, h, r) });
            d = 0.13 * bar;
            [0, 1, 2].forEach(function (i) {
                parts.push({ role: 'dot' + i, d: devCircle(x + 0.45 * bar + d + i * 3.2 * d, y + bar / 2, d) });
            });
            fx = x + 0.45 * bar + 8.4 * d + 0.45 * bar;
            fh = 0.52 * bar;
            fy = y + (bar - fh) / 2;
            fw = Math.max(0, x + w - 0.45 * bar - fx);
            field = { x: fx, y: fy, w: fw, h: fh };
            parts.push({ role: 'field', d: devRect(fx, fy, fw, fh, fh / 2) });
        } else {
            return null;
        }

        var clip = devRect(sc.x, sc.y, sc.w, sc.h, sc.r);

        parts[0].d += ' ' + clip;

        return { kind: kind, screen: sc, clip: clip, parts: parts, field: field };
    }

    // The fill of a part's role in a tone's colours.
    function deviceFill(role, colors) {
        var dot = /^dot([0-2])$/.exec(role);

        return dot ? DEVICE_DOTS[Number(dot[1])] : (colors[role] || colors.body);
    }

    // The address text as the field shows it: one line, at most as many
    // letters as fit in a field w x h (a letter about half its size wide),
    // cut with an ellipsis; '' without one.
    function deviceAddressFit(text, w, h) {
        var s = String(text || '').replace(/\s+/g, ' ').trim(), room = Math.floor(Math.max(0, w - 1.2 * h) / (0.5 * 0.55 * h));

        if (!s || (room < 1)) {
            return '';
        }

        return (s.length <= room) ? s : s.slice(0, Math.max(0, room - 1)).replace(/\s+$/, '') + '\u2026';
    }

    // A device's own fields made sound: tone one of the three, the address
    // one line of at most DEVICE_ADDRESS_MAX letters on a browser (gone
    // when empty, and on any other device). Any other layer as it is.
    function deviceNorm(l) {
        var kind = deviceKind(l), n, a;

        if (!kind) {
            return l;
        }

        n = clone(l);
        n.tone = deviceToneValue(n.tone);
        a = (kind === 'browser') ? String(n.address || '').replace(/\s+/g, ' ').trim().slice(0, DEVICE_ADDRESS_MAX) : '';

        if (a) {
            n.address = a;
        } else {
            delete n.address;
        }

        return n;
    }

    // The empty device of kind, its proportions fitted into FRAME_SHARE of
    // the visible board, its middle on the point given; null for an
    // unknown kind.
    function deviceLayer(kind, vr, centre) {
        var def = DEVICES.filter(function (d) { return d.id === kind; })[0], p, l;

        if (!def) {
            return null;
        }

        p = devicePath(kind, { x: 0, y: 0, w: def.w, h: def.h });
        l = frameLayer({ id: def.id, w: def.w, h: def.h, d: p.clip }, vr, centre);
        l.tone = def.tone;

        return l;
    }

    // ---- a picture cropped on a canvas (the crop part's canvas mode) ----
    //
    // The cut is kept as fields, never in the pixels: Apply turns the
    // picture layer into a rectangle frame holding the same picture, its box
    // the crop box, so every drawer of frames draws it. The whole photo is
    // { x, y, w, h } unturned in the layers' units, turned by rot about c
    // (the layer's middle); the crop box is in the photo's own units from
    // its top left corner.

    var CROP_RECT = { shape: 'rect', d: 'M0 0 H100 V100 H0 Z', vw: 100, vh: 100 };
    var CROP_FIELDS = ['shape', 'd', 'vw', 'vh', 'pw', 'ph', 'zoom', 'fx', 'fy'];

    // Why the layer is not cropped on a canvas: '' when it is; 'video',
    // 'svg', 'unsplash' (a photo kept by its address), else 'none' (no
    // layer, a locked one, or neither a picture nor a filled rectangle
    // frame this crop made).
    function cropRefusal(l) {
        if (!l || l.locked) {
            return 'none';
        }

        if ((l.type === 'video') || (l.type === 'svg')) {
            return l.type;
        }

        if ((l.type !== 'image') && !((l.type === 'frame') && (l.shape === CROP_RECT.shape) && frameFit(l))) {
            return 'none';
        }

        return (l.credit && (l.credit.source === 'unsplash')) ? 'unsplash' : '';
    }

    // The whole photo of a layer cropRefusal() lets through, with its crop
    // box now (a picture layer's is the whole photo).
    function cropPhoto(l) {
        var fit = (l.type === 'frame') ? frameFit(l) : { x: l.x, y: l.y, w: l.w, h: l.h };

        return { x: fit.x, y: fit.y, w: fit.w, h: fit.h, c: [l.x + l.w / 2, l.y + l.h / 2], rot: Number(l.rot) || 0,
            box: { x: clamp(l.x - fit.x, 0, fit.w), y: clamp(l.y - fit.y, 0, fit.h), w: Math.min(l.w, fit.w), h: Math.min(l.h, fit.h) } };
    }

    // A point of the layers' space in the photo's own units.
    function cropPoint(photo, x, y) {
        var a = -photo.rot * Math.PI / 180, dx = x - photo.c[0], dy = y - photo.c[1];

        return [photo.c[0] + dx * Math.cos(a) - dy * Math.sin(a) - photo.x, photo.c[1] + dx * Math.sin(a) + dy * Math.cos(a) - photo.y];
    }

    // The crop box in the layers' space: its unturned box, turned by rot
    // about its own middle, as a layer's.
    function cropPlace(photo, box) {
        var a = photo.rot * Math.PI / 180, bx = photo.x + box.x + box.w / 2 - photo.c[0], by = photo.y + box.y + box.h / 2 - photo.c[1];
        var cx = photo.c[0] + bx * Math.cos(a) - by * Math.sin(a), cy = photo.c[1] + bx * Math.sin(a) + by * Math.cos(a);

        return { x: cx - box.w / 2, y: cy - box.h / 2, w: box.w, h: box.h, rot: photo.rot };
    }

    // Whether the frame can draw the box: it zooms the photo at most
    // FRAME_ZOOM's top.
    function cropHeld(photo, box) {
        return (box.w > 0) && (box.h > 0) && (Math.min(photo.w / box.w, photo.h / box.h) <= FRAME_ZOOM[1] + 1e-9);
    }

    // The layer after Apply: a rectangle frame showing box of the photo,
    // which stays where it was; the whole photo is a picture layer again.
    // Its other fields (id, credit, alt, file, opacity, name, motion) are
    // carried. pic is the picture's own size, kept as pw, ph when the photo
    // is drawn at its shape, else the drawn size is.
    function cropLayer(l, photo, box, pic) {
        var n = clone(l), whole = (box.x < 0.5) && (box.y < 0.5) && (Math.abs(box.w - photo.w) < 1) && (Math.abs(box.h - photo.h) < 1);
        var at = cropPlace(photo, whole ? { x: 0, y: 0, w: photo.w, h: photo.h } : box), p;
        var share = function (off, room) {
            return (room > 1e-9) ? Math.round(clamp(1 - 2 * off / room, -1, 1) * 1e6) / 1e6 : 0;
        };

        CROP_FIELDS.forEach(function (k) {
            delete n[k];
        });
        n.x = at.x;
        n.y = at.y;
        n.w = at.w;
        n.h = at.h;
        n.rot = at.rot;

        if (whole) {
            n.type = 'image';

            return n;
        }

        n.type = 'frame';
        Object.keys(CROP_RECT).forEach(function (k) {
            n[k] = CROP_RECT[k];
        });
        n.pw = photo.w;
        n.ph = photo.h;

        if (pic && (pic.w > 0) && (pic.h > 0) && (Math.abs(pic.w / pic.h - photo.w / photo.h) <= 0.001 * photo.w / photo.h)) {
            n.pw = pic.w;
            n.ph = pic.h;
        }

        n.zoom = clamp(photo.w / (n.pw * Math.max(box.w / n.pw, box.h / n.ph)), FRAME_ZOOM[0], FRAME_ZOOM[1]);
        p = frameScaled(n);
        n.fx = share(box.x, p.w - box.w);
        n.fy = share(box.y, p.h - box.h);

        return n;
    }

    // ---- a picture adjusted on a canvas (the layer adjust part) ----
    //
    // A picture layer or a filled frame keeps Adjust's numbers as its own
    // fields `adjust` (the slider values) and `filter` (a filter's name, its
    // fixed values added to them; a duotone's pair as `duo`), read as a
    // document's are (colorValues()); no vignette and no sharpening.
    // Without them it draws as before.

    // Whether l takes Adjust on a canvas: an unlocked picture layer or a
    // filled frame.
    function layerAdjustable(l) {
        return !!l && !l.locked && ((l.type === 'image') || ((l.type === 'frame') && !!l.src));
    }

    // The colour step of a picture layer or a filled frame (colorMatrix()):
    // the stage's SVG filter and a save's applyColor() take the same
    // numbers; null when nothing changes.
    function layerColor(l) {
        if (!l || ((l.type !== 'image') && !((l.type === 'frame') && l.src)) || (!l.adjust && !l.filter)) {
            return null;
        }

        return colorMatrix(colorValues({ adjust: l.adjust || {}, filter: l.filter || 'none', duo: l.duo }));
    }

    // Whether a frame comes out empty: no photo in it, not hidden, and some
    // of its turned box on the board (board: { x, y, w, h }).
    function frameEmptyOn(l, board) {
        var b;

        if (!l || (l.type !== 'frame') || l.hidden || frameFit(l)) {
            return false;
        }

        b = bounds([l]);

        return (b.x < board.x + board.w) && (b.x + b.w > board.x) && (b.y < board.y + board.h) && (b.y + b.h > board.y);
    }

    // The empty frames a document would be drawn with, by scene in playing
    // order: [{ index, id, name, ids }], only the scenes that have one (id ''
    // without scenes); openOnly looks at the open scene alone.
    function framesEmpty(doc, openOnly) {
        var size, crop, board;

        if (!doc) {
            return [];
        }

        size = docSize(doc);
        crop = (!doc.artboard && doc.geometry && doc.geometry.crop) || { x: 0, y: 0 };
        board = { x: crop.x || 0, y: crop.y || 0, w: size.w, h: size.h };

        return sceneList(doc).map(function (s, i) {
            return { index: i, id: s.id, name: s.name, open: s.open, ids: s.layers.filter(function (l) { return frameEmptyOn(l, board); }).map(function (l) { return l.id; }) };
        }).filter(function (s) {
            return (s.ids.length > 0) && (!openOnly || s.open);
        });
    }

    // Those frames (framesEmpty()'s answer) taken out of their scenes; a
    // layer attached to one lets go where it stands. doc changed in place,
    // returned.
    function framesDrop(doc, found) {
        var drop = function (layers, ids) {
            return groupTidy(layers.filter(function (l) { return ids.indexOf(l.id) < 0; }));
        };

        found.forEach(function (f) {
            var kept;

            if (f.open) {
                doc.layers = drop(doc.layers || [], f.ids);

                return;
            }

            doc.scenes.forEach(function (s) {
                if (s.id === f.id) {
                    kept = { scene: s.id, layers: drop(s.layers || [], f.ids) };
                    s.layers = attachKeep({ scene: s.id, layers: s.layers }, kept).layers;
                }
            });
        });

        return doc;
    }

    var FRAMES = { FRAME_ZOOM: FRAME_ZOOM, framesEmpty: framesEmpty, framesDrop: framesDrop, frameShapes: frameShapes, frameLayer: frameLayer, frameClear: frameClear, frameFill: frameFill,
        frameFit: frameFit, frameMove: frameMove, frameZoom: frameZoom,
        cropRefusal: cropRefusal, cropPhoto: cropPhoto, cropPoint: cropPoint, cropPlace: cropPlace, cropHeld: cropHeld, cropLayer: cropLayer,
        layerAdjustable: layerAdjustable, layerColor: layerColor,
        LAYOUT_KINDS: LAYOUT_KINDS, LAYOUT_GAP: LAYOUT_GAP, LAYOUT_RADIUS: LAYOUT_RADIUS, LAYOUT_MARGIN: LAYOUT_MARGIN, LAYOUT_START: LAYOUT_START,
        layoutGrids: layoutGrids, layoutValues: layoutValues, layoutCells: layoutCells, layoutPath: layoutPath, layoutFrames: layoutFrames,
        layoutOf: layoutOf, layoutPicked: layoutPicked, layoutInner: layoutInner, layoutLay: layoutLay, layoutChange: layoutChange,
        DEVICES: DEVICES, DEVICE_KINDS: DEVICE_KINDS, DEVICE_ADDRESS_MAX: DEVICE_ADDRESS_MAX, DEVICE_COLOR: DEVICE_COLOR, frameWindow: frameWindow,
        deviceKind: deviceKind, deviceTone: deviceTone, devicePath: devicePath, deviceFill: deviceFill, deviceAddressFit: deviceAddressFit,
        deviceNorm: deviceNorm, deviceLayer: deviceLayer };

    // ---- From Unsplash (pg_image_editor_unsplash.js) ----

    // A picked photo (pgUnsplash.pure.photo()) as a picture layer in the
    // middle of the view, at most 60 % of it, w x h its loaded size. The layer
    // keeps the returned address, not a files row, and the photographer's
    // credit, as the Unsplash API guidelines ask; null without a photo.
    function unsplashLayer(info, w, h, vr) {
        if (!info || (typeof info.src !== 'string') || !(w > 0) || !(h > 0)) {
            return null;
        }

        var fit = Math.min(1, 0.6 * vr.w / w, 0.6 * vr.h / h), lw = w * fit, lh = h * fit;
        var layer = {
            type: 'image', src: info.src, x: vr.x + (vr.w - lw) / 2, y: vr.y + (vr.h - lh) / 2, w: lw, h: lh, rot: 0, opacity: 1,
            credit: { source: 'unsplash', name: String(info.name || ''), profile: String(info.profile || ''), page: String(info.page || '') }
        };

        if (info.alt) {
            layer.alt = String(info.alt);
        }

        return layer;
    }

    // Whether a link of a credit leads to Unsplash's own site.
    function unsplashPage(href) {
        return (typeof href === 'string') && /^https:\/\/unsplash\.com(\/|\?|$)/.test(href);
    }

    // A picture layer's credit as its panel may show it: an Unsplash one
    // with a name and both links on unsplash.com, else null.
    function pictureCredit(l) {
        var c = l && l.credit;

        if (!c || (c.source !== 'unsplash') || (typeof c.name !== 'string') || (c.name.trim() === '') || !unsplashPage(c.profile) || !unsplashPage(c.page)) {
            return null;
        }

        return { source: 'unsplash', name: c.name, profile: c.profile, page: c.page };
    }

    // Whether a picture is loaded asking for CORS: Unsplash's host answers
    // it, so a save's canvas can read the pixels; anything else is loaded as
    // before (a host without CORS would not load at all).
    function corsPicture(src) {
        return (typeof src === 'string') && (src.indexOf('https://images.unsplash.com/') === 0);
    }

    var UNSPLASH = { unsplashLayer: unsplashLayer, pictureCredit: pictureCredit, corsPicture: corsPicture };

    // ---- Free photos (pg_image_editor_openverse.js) ----

    // The licences the panel has its own words for.
    var OPENVERSE_LICENCES = ['cc0', 'pdm'];

    // A link kept only over https, else ''.
    function openverseLink(href) {
        return ((typeof href === 'string') && /^https:\/\/[^\s"'<>]+$/.test(href)) ? href : '';
    }

    // One photo of the site's answer (action free_photos or free_photo) as
    // the canvas keeps it, or null for one it cannot show or ask for again.
    // `full` is there only for a photo shown from its own address (keep
    // 'link') on the host a canvas reads (corsPicture()); a copied photo's
    // picture comes from the site.
    function openverseRecord(p) {
        var text = function (v) { return (typeof v === 'string') ? v.trim() : ''; };
        var id = text(p && p.id), keep = text(p && p.keep), thumb = openverseLink(p && p.thumb);

        if (!/^[\x21-\x7e]{1,97}$/.test(id) || !thumb || ((keep !== 'copy') && (keep !== 'link'))) {
            return null;
        }

        return {
            id: id, source: text(p.source) || 'openverse', sourceName: text(p.sourceName), title: text(p.title), creator: text(p.creator), creatorUrl: openverseLink(p.creatorUrl),
            license: text(p.license), licenseUrl: openverseLink(p.licenseUrl), licenseName: text(p.licenseName), page: openverseLink(p.page),
            thumb: thumb, full: ((keep === 'link') && corsPicture(p.full)) ? p.full : '', width: parseInt(p.width, 10) || 0, height: parseInt(p.height, 10) || 0,
            keep: keep, creditRequired: p.creditRequired === true
        };
    }

    // A search's answer: its usable photos in the order they came and
    // whether a next page is there.
    function openverseList(answer) {
        var list = (answer && Array.isArray(answer.photos)) ? answer.photos : [];

        return { photos: list.map(openverseRecord).filter(function (p) { return p !== null; }), more: !!answer && (answer.more === true) };
    }

    // The credit a layer keeps, from a record or read back from a layer. A
    // photo of another source, or under a licence the panel has no words
    // for, is shown by the names it came with (sourceName, licenseName),
    // null without them. Twin of ws_canvas_photo_layer_credit().
    function openverseCreditOf(c) {
        var name = function (v) { return (typeof v === 'string') ? v.trim() : ''; };
        var source = c ? (name(c.source) || 'openverse') : '', own = (source === 'openverse') && (OPENVERSE_LICENCES.indexOf(c.license) >= 0), credit;

        if (!c || (source === 'unsplash') || (!own && (!name(c.sourceName) || !name(c.licenseName)))) {
            return null;
        }

        credit = {
            source: source, title: String(c.title || ''), creator: String(c.creator || ''), creatorUrl: openverseLink(c.creatorUrl),
            license: name(c.license), licenseUrl: openverseLink(c.licenseUrl), page: openverseLink(c.page)
        };

        if (!own) {
            credit.sourceName = name(c.sourceName);
            credit.licenseName = name(c.licenseName);
        }

        return credit;
    }

    // A picked photo (openverseRecord()) as a picture layer in the middle of
    // the view, at most 60 % of it; w x h its loaded size. A copied photo's
    // src is its own pixels as a data: address, so a save keeps it as the
    // site's file like any inserted picture. A photo shown from its own
    // address keeps that address and no file, with the credit of a photo
    // From Unsplash. Null without a record or with another address.
    function openverseLayer(info, src, w, h, vr) {
        if (info && (info.keep === 'link')) {
            return (corsPicture(src) && info.creator) ? unsplashLayer({ src: src, name: info.creator, profile: unsplashPage(info.creatorUrl) ? info.creatorUrl : 'https://unsplash.com',
                page: unsplashPage(info.page) ? info.page : 'https://unsplash.com', alt: info.title }, w, h, vr) : null;
        }

        var credit = openverseCreditOf(info);

        if (!credit || (typeof src !== 'string') || (src.indexOf('data:image/') !== 0) || !(w > 0) || !(h > 0)) {
            return null;
        }

        var fit = Math.min(1, 0.6 * vr.w / w, 0.6 * vr.h / h), lw = w * fit, lh = h * fit;
        var layer = {
            type: 'image', src: src, fileName: credit.title || credit.sourceName || 'Openverse', x: vr.x + (vr.w - lw) / 2, y: vr.y + (vr.h - lh) / 2, w: lw, h: lh, rot: 0, opacity: 1,
            credit: credit
        };

        if (credit.title) {
            layer.alt = credit.title;
        }

        return layer;
    }

    // A picture layer's free photo credit as its panel shows it, else null.
    function openverseCredit(l) {
        return (l && l.credit && (typeof l.credit.source === 'string') && l.credit.source) ? openverseCreditOf(l.credit) : null;
    }

    // The Photos mode's topics, asked in English whatever the panel's
    // language; the first is pressed when the mode first opens empty and
    // shows the first OPENVERSE_EXAMPLES photos of its answer.
    var OPENVERSE_TOPICS = ['Nature', 'Office', 'Food', 'City'];
    var OPENVERSE_EXAMPLES = 8;

    // The session store's key of an answer, by word and page.
    function openverseKeepKey(q, page) {
        return 'pgie-photos:' + String(q || '').trim().toLowerCase() + ':' + Math.max(1, parseInt(page, 10) || 1);
    }

    // An answer (openverseList()) as the session keeps it: its records and
    // whether a next page is there.
    function openverseKeep(store, q, page, list) {
        try {
            store.setItem(openverseKeepKey(q, page), JSON.stringify({ photos: list.photos, more: !!list.more }));
        } catch (e) {
            // A full or blocked store keeps nothing; the next opening asks again.
        }
    }

    // The answer kept for word and page, or null: read back as the site's
    // answer is, so a record changed in the store is checked again.
    function openverseKept(store, q, page) {
        var kept = null;

        try {
            kept = JSON.parse(store.getItem(openverseKeepKey(q, page)) || 'null');
        } catch (e) {
            return null;
        }

        return (kept && Array.isArray(kept.photos)) ? openverseList(kept) : null;
    }

    // The Photos mode's state of a refused answer.
    var OPENVERSE_FAILED = 'openverseError';

    // The Photos mode's fields once page `page` is asked. The photos shown
    // stay until an answer replaces them, so a refusal takes none away.
    function openverseAsked(page) {
        return { status: 'searching', wanted: page, message: '' };
    }

    // The fields once page `page` is answered with list (openverseList()):
    // the first page replaces the photos, a next one adds to them. A topic's
    // first page shows its first examples, More photos the rest; a search
    // shows its whole page.
    function openverseAnswered(st, page, list) {
        var photos = (page === 1) ? list.photos : st.photos.concat(list.photos);

        return { photos: photos, more: list.more, page: page, wanted: page, message: '', status: photos.length ? '' : 'openverseNone',
            limit: ((page === 1) && st.topic) ? Math.min(OPENVERSE_EXAMPLES, photos.length) : photos.length };
    }

    // The fields once the page asked is refused or not answered; message is
    // the site's own words, '' for the panel's.
    function openverseRefused(message) {
        return { status: OPENVERSE_FAILED, message: (typeof message === 'string') ? message : '' };
    }

    // The Photos mode's next state after a change, as the fields to set on
    // its state plus `load`, the page to load (0: draw what is there).
    // change.kind is 'open' (the mode shown), 'topic' (change.word pressed),
    // 'search' (change.text typed) or 'more' (More photos pressed).
    // - 'open': the first opening with an empty field presses the first
    //   topic; a later one asks a refused page again (a kept answer is read
    //   back, else one call), so a stale refusal is never shown again.
    // - 'search': a typed word lifts the pressed topic and remembers it in
    //   `before`; an emptied field (spaces alone are empty) presses that
    //   topic again, else the first, so the tiles' place is never empty.
    // - 'more': the rest of the shown answer, else its next page; after a
    //   refused next page the same page is asked again.
    function openverseStep(st, change) {
        var shown = (st.photos || []).length, text;

        switch (change && change.kind) {
        case 'open':
            if (!st.started) {
                return String(st.search || '').trim() ? { started: true, load: 0 } : { started: true, topic: OPENVERSE_TOPICS[0], before: '', load: 1 };
            }

            return { load: (st.status === OPENVERSE_FAILED) ? st.wanted : 0 };
        case 'topic':
            return { topic: change.word, before: '', search: '', load: 1 };
        case 'search':
            text = String(change.text || '');

            if (text.trim()) {
                return { search: text, topic: '', before: st.topic || st.before || '', load: 1 };
            }

            return { search: '', topic: st.topic || st.before || OPENVERSE_TOPICS[0], before: '', load: 1 };
        case 'more':
            if (st.limit < shown) {
                return { limit: shown, load: 0 };
            }

            return { load: openverseMoreOffered(st) ? st.page + 1 : 0 };
        }

        return { load: 0 };
    }

    // Whether More photos is offered: the rest of the shown answer, or a
    // next page while nothing is asked, again after a refused one. After a
    // refused first page the photos shown answer an earlier word, so they
    // have no next page.
    function openverseMoreOffered(st) {
        if (st.limit < (st.photos || []).length) {
            return true;
        }

        return !!st.more && (st.status !== 'searching') && ((st.status !== OPENVERSE_FAILED) || (st.wanted > 1));
    }

    // Whether one of the photos shown is Openverse's, whose terms ask to be
    // named under the results.
    function openverseNamed(st) {
        return st.photos.slice(0, st.limit).some(function (p) { return p.source === 'openverse'; });
    }

    var OPENVERSE = { openverseRecord: openverseRecord, openverseList: openverseList, openverseLayer: openverseLayer, openverseCredit: openverseCredit,
        OPENVERSE_TOPICS: OPENVERSE_TOPICS, OPENVERSE_EXAMPLES: OPENVERSE_EXAMPLES, openverseKeepKey: openverseKeepKey,
        openverseKeep: openverseKeep, openverseKept: openverseKept, openverseAsked: openverseAsked, openverseAnswered: openverseAnswered, openverseRefused: openverseRefused,
        openverseStep: openverseStep, openverseMoreOffered: openverseMoreOffered, openverseNamed: openverseNamed };

    // ---- the Assistant tab (pg_image_editor_assistant.js) ----

    // The most layers an outline names and the characters of a layer's
    // text (the server checks the same, assistant_talk_canvas.php).
    var ASSIST_LAYERS = 200;
    var ASSIST_TEXT = 200;

    // The scope a request goes with: Selection only while something is
    // chosen and the person picked it, else the whole canvas.
    function assistScope(picked, sel) {
        return ((picked === 'selection') && sel && sel.length) ? 'selection' : 'canvas';
    }

    function assistWords(text, max) {
        text = (typeof text === 'string') ? text.replace(/\s+/g, ' ').trim() : '';

        return (text.length > max) ? text.slice(0, max) : text;
    }

    // What a request is told of the open canvas, built from the document:
    // its name and size, its scenes, and the layers in scope, bottom first
    // (id, kind, name, box, text cut to ASSIST_TEXT, fill, and locked,
    // hidden or drawing3d only on a layer that is), at most
    // ASSIST_LAYERS with the count of the rest. Never a picture's bytes.
    // opts: name, scope, sel, size ({w, h}, else the document's; x, y its
    // top left, of a cropped photo), layerName(l), notes (the notes pinned
    // on the canvas, scene the index of their scene: their layers are
    // named first when there are more than ASSIST_LAYERS).
    function assistOutline(doc, opts) {
        var scope = assistScope(opts.scope, opts.sel), sel = opts.sel || [], size = opts.size || docSize(doc);
        var layers = (doc.layers || []).filter(function (l) {
            return (scope === 'canvas') || (sel.indexOf(l.id) >= 0);
        });
        var scenes = (doc.scenes && (doc.scenes.length > 1)) ? doc.scenes : [];
        var open = scenes.filter(function (s) { return s.id === doc.scene; })[0], notes = opts.notes || [], all = layers.length, out;

        if (all > ASSIST_LAYERS) {
            layers = assistNoted(layers, notes);
        }

        out = {
            name: assistWords(opts.name, 120),
            size: { w: Math.max(1, Math.round(size.w)), h: Math.max(1, Math.round(size.h)) },
            scenes: scenes.map(function (s, i) { return assistWords(s.name, 80) || String(i + 1); }),
            scene: open ? assistWords(open.name, 80) : '',
            scope: scope,
            chosen: (scope === 'selection') ? layers.length : 0,
            layers: layers.map(function (l) {
                var b = bounds([l]) || { x: l.x || 0, y: l.y || 0, w: l.w || 0, h: l.h || 0 };
                var fill = ((typeof l.fill === 'string') && (l.fill !== 'none') && l.fill) ? l.fill : ((typeof l.color === 'string') ? l.color : '');

                // A drawn shape: its colour, or none when it is an outline.
                if (assistDrawn(l)) {
                    fill = (isClosed(l) && (l.fill === 'none')) ? 'none' : String(l.color || '');
                }

                var told = {
                    id: String(l.id), kind: String(l.type || 'layer'), name: assistWords(opts.layerName ? opts.layerName(l) : (l.name || ''), 80),
                    box: [Math.round(b.x), Math.round(b.y), Math.round(b.w), Math.round(b.h)], text: assistWords(l.text, ASSIST_TEXT), fill: fill
                };

                ['locked', 'hidden', 'drawing3d'].forEach(function (k) {
                    if (l[k]) {
                        told[k] = true;
                    }
                });

                return told;
            }),
            left_out: Math.max(0, all - ASSIST_LAYERS),
            // A photo has no board: no background, scene, size or look.
            photo: !doc.artboard
        };

        // Where the canvas starts among the layers' boxes, when not at 0.
        if (Math.round(size.x || 0) || Math.round(size.y || 0)) {
            out.origin = [Math.round(size.x || 0), Math.round(size.y || 0)];
        }

        if (notes.length) {
            out.notes = notes.map(function (note) {
                var other = scenes[note.scene] && (scenes[note.scene] !== open);

                return Object.assign({}, note, { scene: other ? out.scenes[note.scene] : out.scene });
            });
        }

        return out;
    }

    // ASSIST_LAYERS of the layers, in their order: those a note stands on,
    // then the lowest others.
    function assistNoted(layers, notes) {
        var noted = notes.reduce(function (ids, note) { return ids.concat(note.layers || note.layer || []); }, []);
        var on = layers.filter(function (l) { return noted.indexOf(l.id) >= 0; });
        var told = on.concat(layers.filter(function (l) { return noted.indexOf(l.id) < 0; })).slice(0, ASSIST_LAYERS);

        return layers.filter(function (l) { return told.indexOf(l) >= 0; });
    }

    // Whether an operation of the assistant may run in the scope the
    // request went with: with Selection, an operation on a layer outside it
    // is refused, with its reason; a new layer is no layer outside it.
    function assistAllowed(request, op) {
        if (!op || !op.layer || (request.scope !== 'selection') || ((request.sel || []).indexOf(op.layer) >= 0)) {
            return { ok: true, reason: '' };
        }

        return { ok: false, reason: 'outside' };
    }

    // The operations an answer carries to the open canvas (the server
    // checks their shape, assistant_talk_canvas.php) and order's words as
    // reorder()'s.
    var ASSIST_OPS = ['add', 'remove', 'text', 'box', 'style', 'order', 'name', 'lock', 'size', 'background', 'scene', 'look'];
    var ASSIST_ORDER = { front: 'top', back: 'bottom', forward: 'up', backward: 'down' };

    function assistColor(v) {
        return ((typeof v === 'string') && /^#([0-9a-f]{3}|[0-9a-f]{6})$/i.test(v)) ? v.toLowerCase() : null;
    }

    function assistNumber(v) {
        return ((typeof v === 'number') && isFinite(v)) ? v : null;
    }

    // A layer the Draw or Pen tool makes: it has a colour and a stroke.
    function assistDrawn(l) {
        return (DRAW_KINDS.indexOf(l.type) >= 0) || (l.type === 'path');
    }

    // A text's lines broken between words so each fits width (a word
    // longer than it stands alone); layout(l) measures as the stage does.
    function assistWrap(l, width, layout) {
        return String(l.text).split('\n').map(function (para) {
            var lines = [], line = '';

            para.split(' ').forEach(function (word) {
                var next = line ? line + ' ' + word : word;

                if (line && (layout(Object.assign({}, l, { text: next })).w > width)) {
                    lines.push(line);
                    line = word;
                } else {
                    line = next;
                }
            });

            return lines.concat([line]).join('\n');
        }).join('\n');
    }

    // The layer an operation names: by its id, else by the name the
    // layers list shows (name(l)); null when the canvas holds neither.
    function assistFind(doc, ref, name) {
        var layers = doc.layers || [], i;

        ref = String((ref === undefined) || (ref === null) ? '' : ref);

        for (i = 0; i < layers.length; i++) {
            if (String(layers[i].id) === ref) {
                return layers[i];
            }
        }

        for (i = 0; i < layers.length; i++) {
            if (ref && (String(name ? name(layers[i]) : (layers[i].name || '')) === ref)) {
                return layers[i];
            }
        }

        return null;
    }

    // A text's or a shape's look from an operation's fields; how many
    // applied (a font on a shape does not).
    function assistStyle(l, op) {
        var n = 0, text = (l.type === 'text'), drawn = assistDrawn(l), v;

        if (text && Object.prototype.hasOwnProperty.call(TEXT_FONTS, op.font)) {
            l.font = op.font;
            n++;
        }

        if (text && (v = assistNumber(op.size)) !== null) {
            l.size = Math.round(clamp(v, 4, 2000));
            n++;
        }

        if (text && (v = assistNumber(op.weight)) !== null) {
            l.weight = TEXT_WEIGHTS.reduce(function (a, b) { return (Math.abs(b - v) < Math.abs(a - v)) ? b : a; });
            n++;
        }

        if (text && (typeof op.italic === 'boolean')) {
            l.italic = op.italic;
            n++;
        }

        if (text && (['left', 'center', 'right'].indexOf(op.align) >= 0)) {
            l.align = op.align;
            n++;
        }

        // A colour shows on a text, a drawn shape and an icon only; on an
        // svg or a picture it would change nothing.
        if ((text || drawn || (l.type === 'glyph')) && (v = assistColor(op.color)) !== null) {
            l.color = v;
            n++;
        }

        // A text's fill is its background; a closed shape's is its colour,
        // filled; "none" takes either away. A flat fill keeps no gradient.
        if ((text || (drawn && isClosed(l))) && ((v = assistColor(op.fill)) !== null || (op.fill === 'none'))) {
            if (text) {
                if (v) {
                    l.bg = v;
                } else {
                    delete l.bg;
                }

                delete l.bgGrad;
            } else if (v) {
                l.color = v;
                l.fill = (l.fill === 'soft') ? 'soft' : 'solid';
            } else {
                l.fill = 'none';
            }

            if (!text) {
                delete l.grad;
            }

            n++;
        }

        if (drawn && (v = assistNumber(op.stroke)) !== null) {
            l.stroke = Math.round(clamp(v, 0, 1000) * 10) / 10;

            // A line's box follows its stroke, its ends kept.
            if (LINE_KINDS.indexOf(l.type) >= 0) {
                Object.assign(l, lineBox.apply(null, lineEnds(l).concat([false, { kind: l.type, stroke: l.stroke || 1, head: l.head }])));
            }
            n++;
        }

        if (((l.type === 'rect') || (l.type === 'bubble')) && (v = assistNumber(op.radius)) !== null) {
            l.radius = Math.round(clamp(v, 0, maxRadius(l)));
            n++;
        }

        if ((v = assistNumber(op.opacity)) !== null) {
            l.opacity = clamp((v > 1) ? v / 100 : v, 0, 1);
            n++;
        }

        return n + assistLooks(l, op);
    }

    // The looks a layer of a type takes (the server's
    // ws_canvas_look_kind_keys(), canvas_look_fields.php).
    function assistLookKeys(type) {
        var keys = ['blend', 'texture'];

        if (type === 'text') {
            return keys.concat(['gradient', 'shadow', 'soft', 'inner', 'arc', 'hollow', 'echo', 'splice', 'marks']);
        }

        if ((type === 'rect') || (type === 'ellipse')) {
            return keys.concat(['gradient', 'glass', 'shadow', 'soft', 'inner']);
        }

        if (['triangle', 'polygon', 'star', 'bubble'].indexOf(type) >= 0) {
            return keys.concat(['gradient', 'shadow', 'soft', 'inner']);
        }

        if (['line', 'arrow', 'pen', 'path', 'sticker', 'glyph', 'svg'].indexOf(type) >= 0) {
            return keys.concat(['shadow', 'soft', 'inner']);
        }

        return ((type === 'image') || (type === 'frame')) ? keys.concat(['shadow', 'soft', 'inner', 'duotone']) : keys;
    }

    // An operation's looks written as the layer's own fields, as the
    // panels write them (the server checked their ranges and wrote "none"
    // as null): a gradient or glass fill (the other fill's value gone), a
    // text's gradient in place of a picture or hollow letters, one text
    // effect at a time, a text's shadow in parts of its size, inner as
    // innerLight, duotone as the filter. How many applied; a look the type does not take is
    // left out.
    function assistLooks(l, op) {
        var keys = assistLookKeys(l.type), text = (l.type === 'text'), n = 0;
        var has = function (k) { return (keys.indexOf(k) >= 0) && Object.prototype.hasOwnProperty.call(op, k) && (op[k] !== undefined); };
        var unit, v;

        if (has('gradient')) {
            v = op.gradient ? gradNorm(op.gradient) : null;

            if (text) {
                delete l.pic;
                delete l.hollow;
            } else {
                delete l.glass;
                l.fill = v ? 'gradient' : ((l.fill === 'gradient') ? 'solid' : l.fill);
            }

            if (v) {
                l.grad = v;
            } else {
                delete l.grad;
            }
            n++;
        }

        if (has('glass')) {
            v = op.glass ? glassNorm(op.glass) : null;
            delete l.grad;
            l.fill = v ? 'glass' : ((l.fill === 'glass') ? 'solid' : l.fill);

            if (v) {
                l.glass = v;
            } else {
                delete l.glass;
            }
            n++;
        }

        if (has('blend')) {
            v = blendOf({ blend: op.blend });

            if (v) {
                l.blend = v;
            } else {
                delete l.blend;
            }
            n++;
        }

        if (has('texture')) {
            v = textureNorm(op.texture);

            if (v) {
                l.texture = v;
            } else {
                delete l.texture;
            }
            n++;
        }

        if (has('shadow')) {
            v = op.shadow;
            unit = text ? Math.max(1, Number(l.size) || 16) : 1;
            v = (v && (typeof v === 'object')) ? shadowNorm({ color: shadowColor(v.color, (v.alpha === undefined) ? 0.35 : v.alpha),
                blur: (Number(v.blur) || 0) / unit, dx: (Number(v.dx) || 0) / unit, dy: (Number(v.dy) || 0) / unit }) : null;

            if (v) {
                l.shadow = v;

                if (text) {
                    delete l.echo;
                    delete l.splice;
                }
            } else {
                delete l.shadow;
            }
            n++;
        }

        if (has('soft')) {
            v = softOf(op);

            if (v) {
                l.soft = v;
            } else {
                delete l.soft;
            }
            n++;
        }

        if (has('inner')) {
            v = innerNorm(op.inner);

            if (v) {
                l.innerLight = v;
            } else {
                delete l.innerLight;
            }
            n++;
        }

        if (has('duotone')) {
            v = Array.isArray(op.duotone) ? op.duotone.map(function (c) { return assistColor(c); }) : null;

            if (v && (v.length === 2) && v[0] && v[1] && (v[0].length === 7) && (v[1].length === 7)) {
                l.filter = 'duotone';
                l.duo = v;
            } else if (l.filter === 'duotone') {
                delete l.filter;
                delete l.duo;
            }
            n++;
        }

        if (has('arc')) {
            v = textArc(op.arc);

            if (v) {
                l.arc = v;
            } else {
                delete l.arc;
            }
            n++;
        }

        if (has('hollow')) {
            delete l.hollow;

            if (op.hollow === true) {
                delete l.grad;
                delete l.pic;
                l.hollow = true;
            }
            n++;
        }

        ['echo', 'splice'].forEach(function (k) {
            if (has(k)) {
                v = (k === 'echo') ? textEcho(op.echo) : textSplice(op.splice);
                delete l[k];

                if (v) {
                    delete l.echo;
                    delete l.splice;
                    delete l.shadow;
                    l[k] = op[k];
                }
                n++;
            }
        });

        if (has('marks')) {
            v = textMarks(op.marks, Array.from(String(l.text || '')).length);

            if (v.length) {
                l.marks = v;
            } else {
                delete l.marks;
            }
            n++;
        }

        return n;
    }

    // A device frame (device, tone, address) or a layout's group of empty
    // frames (cells, written by the server from the Layouts chip's file;
    // gap, corners, margin) as new layers; null when it cannot be made.
    function assistFrames(doc, op, size) {
        var box = { x: 0, y: 0, w: size.w, h: size.h }, l, k, side = Math.max(1, Math.min(size.w, size.h));

        if (op.type === 'device') {
            l = deviceLayer(op.device, box, [size.w / 2, size.h / 2]);

            if (!l) {
                return null;
            }

            if ((assistNumber(op.w) !== null) && (op.w > 0)) {
                k = op.w / l.w;
                l.x += (l.w - op.w) / 2;
                l.y += (l.h - l.h * k) / 2;
                l.w = op.w;
                l.h *= k;
            }

            if (op.tone) {
                l.tone = op.tone;
            }

            if (op.address) {
                l.address = op.address;
            }

            return [deviceNorm(l)];
        }

        if (!Array.isArray(op.cells) || !op.cells.length) {
            return null;
        }

        ['x', 'y', 'w', 'h'].forEach(function (key) {
            if ((assistNumber(op[key]) !== null) && (((key !== 'w') && (key !== 'h')) || (op[key] > 0))) {
                box[key] = op[key];
            }
        });

        return layoutFrames({ id: String(op.grid || ''), cells: op.cells }, box,
            { gap: (op.gap !== undefined) ? op.gap : LAYOUT_START.gap, radius: (op.corners !== undefined) ? op.corners : LAYOUT_START.radius, margin: (op.margin !== undefined) ? op.margin : LAYOUT_START.margin },
            side, groupNewId(doc));
    }

    // An svg (make.svg(text): the editor's layer of a sanitized svg, as
    // Import makes it) or a picture of Files (src, file_id and natural, its
    // size, as the server wrote them into the op) as a new layer: w sets
    // its width, its height kept to its shape; without w a picture takes
    // at most 40 % of the board. Null when it cannot be made.
    function assistMedia(op, size, make) {
        var l, ratio, fit;

        if (op.type === 'svg') {
            l = (make.svg && (typeof op.svg === 'string')) ? make.svg(op.svg) : null;

            if (!l) {
                return null;
            }

            ratio = (l.vb && l.vb.w) ? l.vb.h / l.vb.w : ((l.w && l.h) ? l.h / l.w : 1);
        } else {
            if ((typeof op.src !== 'string') || !op.src || !Array.isArray(op.natural)) {
                return null;
            }

            fit = Math.min(1, 0.4 * size.w / (op.natural[0] || 1), 0.4 * size.h / (op.natural[1] || 1));
            l = { type: 'image', src: op.src, fileId: op.file_id, w: Math.round((op.natural[0] || 1) * fit), h: Math.round((op.natural[1] || 1) * fit), rot: 0, opacity: 1 };
            l.x = Math.round((size.w - l.w) / 2);
            l.y = Math.round((size.h - l.h) / 2);
            ratio = (op.natural[1] || 1) / (op.natural[0] || 1);
        }

        if ((assistNumber(op.w) !== null) && (op.w > 0)) {
            l.w = Math.round(op.w);
            l.h = (assistNumber(op.h) !== null) && (op.h > 0) ? Math.round(op.h) : Math.round(op.w * ratio);
        }

        return l;
    }

    // One operation of the assistant run on the document as it stands now
    // (changes doc): ok, reason when refused (unknown, gone, outside,
    // locked, nottext, empty, nofit, noboard, full), did (what the row
    // says) and the layer's name; a look also says how many locked layers
    // it left (kept). request: the scope the line went with
    // (assistAllowed()). make: text(x, y) and shape(kind), the editor's own
    // new layers, and name(l), the layers list's name.
    function assistApply(doc, op, request, make) {
        var res = function (ok, reason, did, name) {
            return { ok: ok, reason: reason, did: did, name: String(name || '') };
        };
        var name, l, size, v;

        make = make || {};
        name = function (layer) { return make.name ? make.name(layer) : (layer.name || String(layer.type || '')); };

        if (!op || (ASSIST_OPS.indexOf(op.op) < 0)) {
            return res(false, 'unknown', '', '');
        }

        doc.layers = doc.layers || [];
        size = docSize(doc);

        if (op.op === 'add') {
            if (op.type === 'text') {
                if ((typeof op.text !== 'string') || !op.text.trim()) {
                    return res(false, 'empty', 'add', '');
                }

                l = make.text ? make.text(size.w / 2, size.h / 2) : Object.assign(textDefaults(), { type: 'text', x: size.w / 2, y: size.h / 2, w: 0, h: 0, rot: 0, opacity: 1 });
                l.text = op.text;
            } else if ((op.type === 'shape') && (op.shape === 'line')) {
                l = make.shape ? make.shape('line') : { type: 'line', color: '#000000', stroke: 2, opacity: 1 };
                l.stroke = (assistNumber(op.stroke) !== null) ? Math.max(0.5, op.stroke) : (l.stroke || 2);
                Object.assign(l, lineBox([op.x, op.y], [op.x2, op.y2], false, { kind: 'line', stroke: l.stroke, head: l.head }));
            } else if (op.type === 'shape') {
                v = (op.shape === 'ellipse') ? 'ellipse' : 'rect';
                l = make.shape ? make.shape(v) : { type: v, color: '#000000', fill: 'none', stroke: 2, opacity: 1 };
                l.w = Math.round(size.w / 4);
                l.h = Math.round(size.h / 4);
                l.x = Math.round((size.w - l.w) / 2);
                l.y = Math.round((size.h - l.h) / 2);
                l.rot = 0;
                ['w', 'h'].forEach(function (k) {
                    if ((assistNumber(op[k]) !== null) && (op[k] > 0)) {
                        l[k] = op[k];
                    }
                });
            } else if ((op.type === 'svg') || (op.type === 'image')) {
                l = assistMedia(op, size, make);

                if (!l) {
                    return res(false, 'nofit', 'add', '');
                }
            } else if ((op.type === 'device') || (op.type === 'layout')) {
                l = assistFrames(doc, op, size);

                if (!l) {
                    return res(false, 'nofit', 'add', '');
                }

                // A device's x and y place its box; a layout's are its box.
                l.forEach(function (o, i) {
                    if (op.type === 'device') {
                        ['x', 'y'].forEach(function (k) {
                            if (assistNumber(op[k]) !== null) {
                                o[k] = op[k];
                            }
                        });
                    }

                    assistLooks(o, op);

                    if ((typeof op.name === 'string') && op.name.trim()) {
                        o.name = assistWords(op.name, 80) + ((l.length > 1) ? ' ' + (i + 1) : '');
                    }

                    o.id = newId(doc);
                    doc.layers.push(o);
                });

                return res(true, '', 'add', name(l[0]));
            } else {
                return res(false, 'unknown', 'add', '');
            }

            if ((op.shape !== 'line') || (op.type !== 'shape')) {
                ['x', 'y'].forEach(function (k) {
                    if (assistNumber(op[k]) !== null) {
                        l[k] = op[k];
                    }
                });
            }

            assistStyle(l, op);

            // A shape added with a colour is filled; "none" keeps it an outline.
            if ((op.type === 'shape') && isClosed(l) && (op.fill !== 'none') && (assistColor(op.color) || assistColor(op.fill))) {
                l.fill = 'solid';
            }

            // A text of width w: its lines wrapped to it, placed in that box
            // by its alignment (measured as the stage draws it).
            if ((op.type === 'text') && make.layout && (assistNumber(op.w) !== null) && (op.w > 0)) {
                l.text = assistWrap(l, op.w, make.layout);
                v = make.layout(l);
                l.x = ((assistNumber(op.x) !== null) ? op.x : (size.w - op.w) / 2) + ((l.align === 'center') ? (op.w - v.w) / 2 : ((l.align === 'right') ? op.w - v.w : 0));
                l.w = v.w;
                l.h = v.h;
            }

            if ((typeof op.name === 'string') && op.name.trim()) {
                l.name = assistWords(op.name, 80);
            }

            l.id = newId(doc);
            doc.layers.push(l);

            return res(true, '', 'add', name(l));
        }

        // A ready look of the Canvas tool: the document's colours and fonts
        // mapped to it, on a blank canvas only.
        if (op.op === 'look') {
            v = LOOKS_READY.filter(function (o) { return o.id === op.look; })[0];

            if (!doc.artboard) {
                return res(false, 'noboard', op.op, '');
            }

            if (!v) {
                return res(false, 'nofit', op.op, '');
            }

            l = lookApply(doc, v);
            Object.keys(l).forEach(function (k) {
                doc[k] = l[k];
            });

            return Object.assign(res(true, '', op.op, op.look), { kept: lookLeft(doc) });
        }

        if ((op.op === 'background') || (op.op === 'scene') || (op.op === 'size')) {
            if (!doc.artboard) {
                return res(false, 'noboard', op.op, '');
            }

            // The board's sides; its layers stay where they are.
            if (op.op === 'size') {
                if ((assistNumber(op.w) === null) || (assistNumber(op.h) === null)) {
                    return res(false, 'nofit', op.op, '');
                }

                doc.artboard.width = boardSide(op.w);
                doc.artboard.height = boardSide(op.h);

                return res(true, '', op.op, '');
            }

            // The ground: a colour (a flat one drops the gradient), a
            // gradient or blobs, a texture; null takes either away.
            if (op.op === 'background') {
                v = assistColor(op.color);

                if (!v && (op.gradient === undefined) && (op.texture === undefined)) {
                    return res(false, 'nofit', op.op, '');
                }

                if (v) {
                    doc.artboard.background = v;
                    delete doc.artboard.grad;
                }

                if (op.gradient !== undefined) {
                    v = op.gradient ? (blobsNorm(op.gradient) || gradNorm(op.gradient)) : null;

                    if (v) {
                        doc.artboard.grad = v;
                    } else {
                        delete doc.artboard.grad;
                    }
                }

                if (op.texture !== undefined) {
                    v = textureNorm(op.texture);

                    if (v) {
                        doc.artboard.texture = v;
                    } else {
                        delete doc.artboard.texture;
                    }
                }

                return res(true, '', op.op, '');
            }

            if (sceneCount(doc) >= SCENE_MAX) {
                return res(false, 'full', op.op, '');
            }

            sceneAdd(doc, false);
            (doc.scenes || []).forEach(function (s) {
                if ((s.id === doc.scene) && (typeof op.name === 'string')) {
                    s.name = assistWords(op.name, 80);
                }
            });

            return res(true, '', op.op, assistWords(op.name, 80));
        }

        l = assistFind(doc, op.layer, make.name);

        if (!l) {
            return res(false, 'gone', op.op, op.layer);
        }

        v = name(l);

        if (!assistAllowed(request || {}, { layer: l.id }).ok) {
            return res(false, 'outside', op.op, v);
        }

        if (l.locked && (op.op !== 'lock')) {
            return res(false, 'locked', op.op, v);
        }

        if (op.op === 'remove') {
            doc.layers = groupTidy(doc.layers.filter(function (o) { return o !== l; }));
        } else if (op.op === 'text') {
            if ((l.type !== 'text') || (typeof op.text !== 'string') || !op.text.trim()) {
                return res(false, (l.type !== 'text') ? 'nottext' : 'empty', op.op, v);
            }

            l.text = op.text;

            if (assistColor(op.color)) {
                l.color = assistColor(op.color);
            }
        } else if (op.op === 'box') {
            // A text's box follows its letters: only its place and angle.
            ['x', 'y', 'rot'].concat((l.type === 'text') ? [] : ['w', 'h']).forEach(function (k) {
                var n = assistNumber(op[k]);

                if ((n !== null) && (((k !== 'w') && (k !== 'h')) || (n > 0))) {
                    l[k] = n;
                }
            });
        } else if (op.op === 'style') {
            if (!assistStyle(l, op)) {
                return res(false, 'nofit', op.op, v);
            }
        } else if (op.op === 'order') {
            if (!ASSIST_ORDER[op.to]) {
                return res(false, 'unknown', op.op, v);
            }

            doc.layers = reorder(doc.layers, [l.id], ASSIST_ORDER[op.to]);
        } else if (op.op === 'name') {
            if ((typeof op.name !== 'string') || !op.name.trim()) {
                return res(false, 'nofit', op.op, v);
            }

            l.name = assistWords(op.name, 80);
        } else if (op.op === 'lock') {
            l.locked = !!op.locked;

            return res(true, '', l.locked ? 'lock' : 'unlock', v);
        }

        return res(true, '', op.op, v);
    }

    // The picture of the canvas a line carries beside its outline: the
    // saved box's long side at most this many pixels, a JPEG of at most
    // this many bytes (the server checks both,
    // includes/workspace/assistant_talk_canvas.php), tried at these
    // qualities in turn.
    var ASSIST_PICTURE_EDGE = 1024;
    var ASSIST_PICTURE_BYTES = 409600;
    var ASSIST_PICTURE_QUALITY = [0.85, 0.75, 0.65, 0.5, 0.35];

    // The size the picture is drawn at for the saved box (M.saveBox()),
    // and how many of the canvas's units one of its pixels stands for.
    function assistPictureSize(box) {
        var bw = Math.max(1, box.w || 0), bh = Math.max(1, box.h || 0), k = Math.min(1, ASSIST_PICTURE_EDGE / Math.max(bw, bh));
        var w = Math.max(1, Math.min(ASSIST_PICTURE_EDGE, Math.round(bw * k))), h = Math.max(1, Math.min(ASSIST_PICTURE_EDGE, Math.round(bh * k)));

        return { w: w, h: h, scale: Math.round((bw / w) * 10000) / 10000 };
    }

    // The bytes a base64 data: URL carries.
    function assistPictureBytes(url) {
        var at = (typeof url === 'string') ? url.indexOf(',') : -1, n, pad;

        if (at < 0) {
            return 0;
        }

        n = url.length - at - 1;
        pad = (url.slice(-2) === '==') ? 2 : ((url.slice(-1) === '=') ? 1 : 0);

        return Math.floor(n * 3 / 4) - pad;
    }

    // The first JPEG that fits: encode(quality) answers a data: URL; ''
    // when none fits or the browser made no JPEG.
    function assistPictureFit(encode) {
        var i, url;

        for (i = 0; i < ASSIST_PICTURE_QUALITY.length; i++) {
            url = encode(ASSIST_PICTURE_QUALITY[i]);

            if ((typeof url !== 'string') || (url.indexOf('data:image/jpeg;base64,') !== 0)) {
                return '';
            }

            if (assistPictureBytes(url) <= ASSIST_PICTURE_BYTES) {
                return url;
            }
        }

        return '';
    }

    var ASSIST = { ASSIST_LAYERS: ASSIST_LAYERS, ASSIST_TEXT: ASSIST_TEXT, ASSIST_OPS: ASSIST_OPS, assistScope: assistScope, assistOutline: assistOutline,
        assistAllowed: assistAllowed, assistFind: assistFind, assistApply: assistApply, ASSIST_PICTURE_EDGE: ASSIST_PICTURE_EDGE,
        ASSIST_PICTURE_BYTES: ASSIST_PICTURE_BYTES, assistPictureSize: assistPictureSize, assistPictureBytes: assistPictureBytes, assistPictureFit: assistPictureFit };

    // ---- the side panel's parts (pg_image_editor.js) ----

    // The ruler's scale: a tick every 2 degrees 8 px apart.
    var RULER_PX = 4;

    // A number kept to the decimals of step (0.5 keeps one, 1 none), so
    // adding steps leaves no binary tail.
    function stepRound(v, step) {
        var s = String(step || 1), dot = s.indexOf('.'), places = (dot < 0) ? 0 : s.length - dot - 1, k = Math.pow(10, places);

        return Math.round(Math.round(v / (step || 1)) * (step || 1) * k) / k;
    }

    // A slider's fill, its knob and its zero in per cent of the track: the
    // fill runs from 0 (or the nearer end when 0 is outside the range) to
    // the value, to the right above it and to the left below it.
    function slideFill(v, min, max) {
        var span = (max - min) || 1, at = (clamp(v, min, max) - min) / span * 100, zero = (clamp(0, min, max) - min) / span * 100;
        var r = function (n) { return Math.round(n * 10000) / 10000; };

        return { from: r(Math.min(at, zero)), len: r(Math.abs(at - zero)), at: r(at), zero: r(zero), notch: (min < 0) && (max > 0) };
    }

    // A typed number: the panel's decimal separator, a typographic minus,
    // a plus sign and the unit (px, %, °, or a short word as the seconds'
    // s and sn) are accepted. NaN when nothing is a number.
    function numParse(text, sep) {
        var s = String((text === null || text === undefined) ? '' : text).replace(/[\s\u00a0]/g, '').replace(/\u2212/g, '-').replace(/^\+/, '').replace(/(px|%|°|[a-z\u00e7\u011f\u0131\u00f6\u015f\u00fc]{1,3})$/i, '');

        // Marked thousands (1.920 where the decimal is a comma, 1,920 where it
        // is a point) are the whole number, not 1.92.
        if ((sep === ',') ? /^-?[1-9]\d{0,2}(\.\d{3})+(,\d+)?$/.test(s) : /^-?[1-9]\d{0,2}(,\d{3})+(\.\d+)?$/.test(s)) {
            s = s.split((sep === ',') ? '.' : ',').join('');
        }

        if (sep && (sep !== '.')) {
            s = s.split(sep).join('.');
        }

        return /^-?(\d+\.?\d*|\.\d+)$/.test(s) ? Number(s) : NaN;
    }

    // A number as the field shows it: the panel's separator, and with
    // signed a plus above 0 and a typographic minus below it.
    function numText(v, sep, signed) {
        var n = Math.round(v * 10) / 10, s = String(Math.abs(n)).replace('.', sep || '.');

        if (n < 0) {
            return '\u2212' + s;
        }

        return ((n > 0) && signed) ? '+' + s : s;
    }

    // An arrow key on a number field: one step, ten with Shift.
    function numStep(v, dir, shift, step, min, max) {
        step = step || 1;

        return clamp(stepRound((Number(v) || 0) + dir * step * (shift ? 10 : 1), step), (min === undefined) ? -Infinity : min, (max === undefined) ? Infinity : max);
    }

    // Dragging a number field's letter dx px from where it was pressed:
    // a step a pixel, ten with Shift.
    function numScrub(start, dx, shift, step, min, max) {
        return numStep(start, Math.round(dx), shift, step, min, max);
    }

    // How far the ruler's ticks slide, in px, for an angle: the ruler moves
    // under the needle the other way.
    function rulerOffset(v) {
        var o = -v * RULER_PX;

        return (o === 0) ? 0 : o;
    }

    // The angle after dragging the ruler dx px from where it was pressed.
    function rulerAngle(start, dx, min, max, step) {
        return clamp(stepRound(start - dx / RULER_PX, step || 0.5), min, max);
    }

    // The shape a ratio tile draws (width / height; 0 is free) inside a
    // 26 x 22 px box.
    function tileShape(ratio) {
        if (!(ratio > 0)) {
            return { w: 26, h: 20 };
        }

        return { w: Math.round(Math.min(26, 22 * ratio)), h: Math.round(Math.min(22, 26 / ratio)) };
    }

    // A typed colour code: six or three hex digits, with or without the
    // hash, spaces ignored. The colour as '#rrggbb' in lower case, or null.
    function hexParse(text) {
        var s = String((text === null || text === undefined) ? '' : text).replace(/[\s\u00a0]/g, '').replace(/^#/, '').toLowerCase();

        if (/^[0-9a-f]{3}$/.test(s)) {
            s = s.charAt(0) + s.charAt(0) + s.charAt(1) + s.charAt(1) + s.charAt(2) + s.charAt(2);
        }

        return /^[0-9a-f]{6}$/.test(s) ? '#' + s : null;
    }

    // A colour's code as the colour control's head shows it: six hex
    // digits in capitals without the hash; empty for none or a colour that
    // is not a hex code.
    function hexText(color) {
        var c = /^#[0-9a-f]{6}$/i.test(String(color || '')) ? String(color) : '';

        return c.slice(1).toUpperCase();
    }

    var PANEL = { RULER_PX: RULER_PX, stepRound: stepRound, slideFill: slideFill, numParse: numParse, numText: numText, numStep: numStep, numScrub: numScrub,
        rulerOffset: rulerOffset, rulerAngle: rulerAngle, tileShape: tileShape, hexParse: hexParse, hexText: hexText };

    // ---- fill: a gradient on a drawn layer (docs/memory/ui/image-editor-fill.md) ----

    // A gradient is { kind: 'linear' | 'radial', angle (degrees, as CSS:
    // 0 runs up, 90 to the right), stops: [{ at 0-1, color '#rrggbb',
    // alpha 0-1 }] }, a radial one with its centre cx, cy (0-1 of the box).
    // An opaque stop has no alpha, a centre in the middle no cx and cy.
    var GRAD_KINDS = ['linear', 'radial'], GRAD_MAX = 5;

    // What a new gradient fill starts with.
    var GRAD_DEFAULT = { kind: 'linear', angle: 135, stops: [{ at: 0, color: '#7c3aed' }, { at: 0.55, color: '#ec4899' }, { at: 1, color: '#f59e0b' }] };

    // A share of a gradient (an opacity, a side of the centre) cut to 0-1,
    // four decimals; anything but a number is missing.
    function gradPart(v, missing) {
        return ((typeof v === 'number') && isFinite(v)) ? Math.round(clamp(v, 0, 1) * 10000) / 10000 : missing;
    }

    // A stop as it is kept: alpha only under 1.
    function gradStop(at, color, alpha) {
        return (alpha < 1) ? { at: at, color: color, alpha: alpha } : { at: at, color: color };
    }

    // The stops sorted by place, each cut to 0-1 (four decimals) with its
    // colour in lower case; a stop without a hex colour is left out, five
    // at most. null when fewer than two are left.
    function gradStops(stops) {
        var list = [];

        if (!Array.isArray(stops)) {
            return null;
        }

        stops.forEach(function (s, i) {
            var at = s ? Number(s.at) : NaN;

            if (!s || !/^#[0-9a-f]{6}$/i.test(String(s.color || '')) || !isFinite(at)) {
                return;
            }

            list.push({ at: Math.round(clamp(at, 0, 1) * 10000) / 10000, color: String(s.color).toLowerCase(), alpha: gradPart(s.alpha, 1), i: i });
        });

        list.sort(function (a, b) { return (a.at - b.at) || (a.i - b.i); });
        list = list.slice(0, GRAD_MAX).map(function (s) { return gradStop(s.at, s.color, s.alpha); });

        return (list.length >= 2) ? list : null;
    }

    // A gradient as it is drawn: a known kind (else linear), the angle in
    // 0-359 (missing: 180, as CSS), the stops of gradStops(), a radial one's
    // centre when it is off the middle; null when it has no stops to draw.
    function gradNorm(grad) {
        var stops = grad ? gradStops(grad.stops) : null, angle = grad ? Number(grad.angle) : NaN, out, cx, cy;

        if (!stops) {
            return null;
        }

        angle = isFinite(angle) ? Math.round(angle * 100) / 100 : 180;

        out = { kind: (GRAD_KINDS.indexOf(grad.kind) >= 0) ? grad.kind : 'linear', angle: ((angle % 360) + 360) % 360, stops: stops };
        cx = gradPart(grad.cx, 0.5);
        cy = gradPart(grad.cy, 0.5);

        if ((out.kind === 'radial') && ((cx !== 0.5) || (cy !== 0.5))) {
            out.cx = cx;
            out.cy = cy;
        }

        return out;
    }

    // Whether something shows through a gradient: a stop under full opacity.
    function gradSeeThrough(grad) {
        var g = gradNorm(grad);

        return !!g && g.stops.some(function (s) { return s.alpha !== undefined; });
    }

    // The gradient's geometry in a box's own frame ({ w, h }, origin at
    // its top left), so it turns with the layer. Linear as CSS draws it:
    // the line through the centre at the angle, long enough that the far
    // corners fall on its ends ({ kind, x0, y0, x1, y1 }). Radial from its
    // centre to the corner farthest from it ({ kind, cx, cy, r }).
    function gradLine(box, grad) {
        var g = gradNorm(grad) || { kind: 'linear', angle: 180 }, w = box.w, h = box.h, a = g.angle * Math.PI / 180;
        var dx = Math.sin(a), dy = -Math.cos(a), half = (Math.abs(w * dx) + Math.abs(h * dy)) / 2, cx, cy;

        if (g.kind === 'radial') {
            cx = w * gradPart(g.cx, 0.5);
            cy = h * gradPart(g.cy, 0.5);

            return { kind: 'radial', cx: cx, cy: cy, r: Math.hypot(Math.max(cx, w - cx), Math.max(cy, h - cy)) };
        }

        return { kind: 'linear', x0: w / 2 - dx * half, y0: h / 2 - dy * half, x1: w / 2 + dx * half, y1: h / 2 + dy * half };
    }

    // The editor's checker as a CSS background layer, its tile px wide.
    function checkerCss(px) {
        return 'conic-gradient(#d5dbe1 25%, #ffffff 0 50%, #d5dbe1 0 75%, #ffffff 0) 0 0 / ' + px + 'px ' + px + 'px';
    }

    // The stops as CSS. CSS mixes two stops with the opacity counted into
    // the colour, SVG and a canvas mix the two apart: where both change,
    // stops between them follow SVG, so the stage shows what is saved.
    function gradCssStops(stops) {
        var out = [], n = 16;
        var put = function (s) {
            out.push(((s.alpha === undefined) ? s.color : hexAlpha(s.color, s.alpha)) + ' ' + (Math.round(s.at * 10000) / 100) + '%');
        };

        stops.forEach(function (s, i) {
            var a = stops[i - 1], k, at;

            if (a && (a.color !== s.color) && (a.alpha !== s.alpha) && (s.at > a.at)) {
                for (k = 1; k < n; k++) {
                    at = a.at + (s.at - a.at) * k / n;
                    put({ at: at, color: gradColorAt([a, s], at), alpha: gradAlphaAt([a, s], at) });
                }
            }

            put(s);
        });

        return out.join(', ');
    }

    // The gradient as CSS. flat paints it left to right whatever its kind
    // and angle (the gradient bar, its tile); checker (px) lays the
    // editor's checker under a see-through one.
    function gradCss(grad, flat, checker) {
        var g = gradNorm(grad), stops, css;

        if (!g) {
            return 'none';
        }

        stops = gradCssStops(g.stops);

        if (flat) {
            css = 'linear-gradient(90deg, ' + stops + ')';
        } else if (g.kind === 'radial') {
            css = 'radial-gradient(circle farthest-corner' + ((g.cx === undefined) ? '' : ' at ' + (Math.round(g.cx * 10000) / 100) + '% ' + (Math.round(g.cy * 10000) / 100) + '%') + ', ' + stops + ')';
        } else {
            css = 'linear-gradient(' + g.angle + 'deg, ' + stops + ')';
        }

        return (checker && gradSeeThrough(g)) ? css + ', ' + checkerCss(checker) : css;
    }

    // The gradient bar's place (0-1) under a pointer x px from the bar's
    // left of a bar w px wide: the stops lie 14 px in from each end, so a
    // knob at an end stays on the bar.
    function gradBarAt(x, w) {
        return Math.round(clamp((x - 14) / Math.max(1, w - 28), 0, 1) * 10000) / 10000;
    }

    // The colour the stops paint at place at, as '#rrggbb'.
    function gradColorAt(stops, at) {
        var list = gradStops(stops) || [], i, a, b, k, mix;

        if (!list.length) {
            return '#000000';
        }

        if (at <= list[0].at) {
            return list[0].color;
        }

        for (i = 1; i < list.length; i++) {
            if (at <= list[i].at) {
                a = parseInt(list[i - 1].color.slice(1), 16);
                b = parseInt(list[i].color.slice(1), 16);
                k = (list[i].at > list[i - 1].at) ? (at - list[i - 1].at) / (list[i].at - list[i - 1].at) : 1;
                mix = [16, 8, 0].map(function (shift) {
                    var x = (a >> shift) & 255, y = (b >> shift) & 255;

                    return ('0' + Math.round(x + (y - x) * k).toString(16)).slice(-2);
                });

                return '#' + mix.join('');
            }
        }

        return list[list.length - 1].color;
    }

    // The opacity the stops paint at place at (0-1).
    function gradAlphaAt(stops, at) {
        var list = gradStops(stops) || [], of = function (s) { return (s.alpha === undefined) ? 1 : s.alpha; }, i, a, b;

        if (!list.length) {
            return 1;
        }

        if (at <= list[0].at) {
            return of(list[0]);
        }

        for (i = 1; i < list.length; i++) {
            if (at <= list[i].at) {
                a = list[i - 1];
                b = list[i];

                return Math.round((of(a) + (of(b) - of(a)) * ((b.at > a.at) ? (at - a.at) / (b.at - a.at) : 1)) * 10000) / 10000;
            }
        }

        return of(list[list.length - 1]);
    }

    // A stop added at place at in the colour and opacity painted there:
    // { stops, index } (the new stop's place in the sorted list), or null when five
    // are there already.
    function gradAdd(stops, at) {
        var list = gradStops(stops) || [], stop = gradStop(Math.round(clamp(at, 0, 1) * 10000) / 10000, gradColorAt(list, at), gradAlphaAt(list, at)), index = 0;

        if (list.length >= GRAD_MAX) {
            return null;
        }

        while ((index < list.length) && (list[index].at <= stop.at)) {
            index++;
        }

        list.splice(index, 0, stop);

        return { stops: list, index: index };
    }

    // The gradient the other way round: each stop at 1 - at, the angle kept.
    function gradReverse(grad) {
        var g = gradNorm(grad);

        if (!g) {
            return null;
        }

        g.stops = g.stops.map(function (s) { return gradStop(Math.round((1 - s.at) * 10000) / 10000, s.color, s.alpha); }).reverse();

        return g;
    }

    // A drawn layer's gradient (gradNorm()) when it is a closed shape with
    // fill 'gradient' and stops to draw; null otherwise, and the layer
    // draws as today (its stroke keeps its colour).
    function gradFill(l) {
        return (l && (l.fill === 'gradient') && isClosed(l)) ? gradNorm(l.grad) : null;
    }

    // A radial fill's centre on the layer, { x, y } from its box's corner
    // in the layer's frame (mirrored with it); null without one.
    function gradPoint(l) {
        var g = gradFill(l), line = (g && (g.kind === 'radial')) ? gradLine(l, g) : null;

        return line ? { x: l.mirror ? l.w - line.cx : line.cx, y: line.cy } : null;
    }

    // The layer's gradient with its centre dragged to the document's x, y:
    // kept in the box, at the middle of a side within slack px of it.
    function gradPointDrag(l, x, y, slack) {
        var g = gradFill(l), p = drawnLocal(l, x, y);
        var side = function (v, size) { return (Math.abs(v - size / 2) <= slack) ? 0.5 : Math.round(clamp(v / Math.max(1, size), 0, 1) * 1000) / 1000; };

        return gradNorm(Object.assign({}, g, { cx: side(p[0], l.w), cy: side(p[1], l.h) }));
    }

    // ---- fill: ready gradients, blobs and a ground (docs/memory/ui/image-editor-fill-grounds.md) ----

    // Six fixed ready gradients, the second row of "Ready gradients".
    var GRAD_READY = [
        GRAD_DEFAULT,
        { kind: 'linear', angle: 135, stops: [{ at: 0, color: '#0ea5e9' }, { at: 1, color: '#2563eb' }] },
        { kind: 'linear', angle: 135, stops: [{ at: 0, color: '#34d399' }, { at: 1, color: '#22d3ee' }] },
        { kind: 'linear', angle: 135, stops: [{ at: 0, color: '#fde68a' }, { at: 1, color: '#fca5a5' }] },
        { kind: 'linear', angle: 160, stops: [{ at: 0, color: '#334155' }, { at: 1, color: '#0f172a' }] },
        { kind: 'linear', angle: 135, stops: [{ at: 0, color: '#a78bfa' }, { at: 1, color: '#22d3ee' }] }
    ];

    // What a new ground of blobs starts with.
    var BLOBS_DEFAULT = { kind: 'blobs', seed: 1, colors: ['#7c3aed', '#ec4899', '#f59e0b', '#22d3ee'], soft: 70 };
    var BLOBS_MIN = 3, BLOBS_MAX = 5;

    // Colour a mixed toward colour b by k (0-1), as '#rrggbb'.
    function hexMix(a, b, k) {
        return gradColorAt([{ at: 0, color: a }, { at: 1, color: b }], k);
    }

    // Six ready gradients made from the site's colours (M.siteColors()
    // answers, or plain '#rrggbb' strings): [] without one. With fewer
    // than three, the second is the first made lighter, the third the
    // first made darker.
    function gradFromSite(colors) {
        var list = (Array.isArray(colors) ? colors : []).map(function (c) {
            return String((c && (typeof c === 'object')) ? c.color : c).toLowerCase();
        }).filter(function (c) {
            return /^#[0-9a-f]{6}$/.test(c);
        }), a, b, c;

        if (!list.length) {
            return [];
        }

        a = list[0];
        b = list[1] || hexMix(a, '#ffffff', 0.45);
        c = list[2] || hexMix(a, '#000000', 0.45);

        return [
            { kind: 'linear', angle: 135, stops: [{ at: 0, color: a }, { at: 1, color: b }] },
            { kind: 'linear', angle: 180, stops: [{ at: 0, color: b }, { at: 1, color: c }] },
            { kind: 'radial', angle: 180, stops: [{ at: 0, color: hexMix(a, '#ffffff', 0.45) }, { at: 1, color: a }] },
            { kind: 'linear', angle: 90, stops: [{ at: 0, color: a }, { at: 0.5, color: b }, { at: 1, color: c }] },
            { kind: 'linear', angle: 135, stops: [{ at: 0, color: hexMix(a, '#000000', 0.45) }, { at: 1, color: a }] },
            { kind: 'linear', angle: 45, stops: [{ at: 0, color: c }, { at: 1, color: a }] }
        ];
    }

    // Whether two gradients draw the same (a ready one is chosen).
    function gradSame(a, b) {
        var x = gradNorm(a), y = gradNorm(b);

        return !!x && !!y && (JSON.stringify(x) === JSON.stringify(y));
    }

    // Blobs as they are drawn: { kind: 'blobs', seed (a whole number of
    // 1 or more), colors (three to five '#rrggbb'), soft (0-100, missing
    // 70) }; null when it is no blobs or has fewer than three colours.
    function blobsNorm(grad) {
        var colors, seed, soft;

        if (!grad || (grad.kind !== 'blobs') || !Array.isArray(grad.colors)) {
            return null;
        }

        colors = grad.colors.map(function (c) { return String(c || '').toLowerCase(); }).filter(function (c) { return /^#[0-9a-f]{6}$/.test(c); }).slice(0, BLOBS_MAX);
        seed = Math.max(1, Math.floor(Math.abs(Number(grad.seed) || 1)));
        soft = Number(grad.soft);

        return (colors.length >= BLOBS_MIN) ? { kind: 'blobs', seed: seed, colors: colors, soft: isFinite(soft) ? Math.round(clamp(soft, 0, 100)) : 70 } : null;
    }

    // A small seeded generator (mulberry32): the same seed, the same row.
    function seeded(seed) {
        var a = seed >>> 0;

        return function () {
            var t;

            a = (a + 0x6d2b79f5) >>> 0;
            t = Math.imul(a ^ (a >>> 15), 1 | a);
            t = (t + Math.imul(t ^ (t >>> 7), 61 | t)) ^ t;

            return ((t ^ (t >>> 14)) >>> 0) / 4294967296;
        };
    }

    // The seed Shuffle gives after seed.
    function blobsShuffle(seed) {
        var next = Math.floor(seeded(Math.max(1, Math.floor(Number(seed) || 1)) * 7919)() * 2147483646) + 1;

        return (next === seed) ? next + 1 : next;
    }

    // Blobs in a box { w, h }: { base, hold, circles: [{ x, y, r, color }] }.
    // base is the deep colour under them (the colours' mean, darkened);
    // each circle is a radial gradient of its colour, solid to hold (0-1)
    // of its radius, then fading out; they are painted in order, one over
    // the other. Everything comes from the seed. null for no blobs.
    function gradBlobs(box, grad) {
        var g = blobsNorm(grad), rnd, n, turn, big, sum = [0, 0, 0], r2 = function (v) { return Math.round(v * 100) / 100; };

        if (!g) {
            return null;
        }

        rnd = seeded(g.seed);
        n = g.colors.length;
        turn = rnd() * 2 * Math.PI;
        big = Math.max(box.w, box.h);

        g.colors.forEach(function (c) {
            var v = parseInt(c.slice(1), 16);

            sum[0] += (v >> 16) & 255;
            sum[1] += (v >> 8) & 255;
            sum[2] += v & 255;
        });

        return {
            base: '#' + sum.map(function (v) { return ('0' + Math.round(v / n * 0.45).toString(16)).slice(-2); }).join(''),
            hold: Math.round((1 - g.soft / 100) * 0.6 * 1000) / 1000,
            circles: g.colors.map(function (c, i) {
                var a = turn + 2 * Math.PI * i / n + (rnd() - 0.5) * 0.9, d = 0.16 + 0.3 * rnd();

                return {
                    x: r2(box.w * (0.5 + Math.cos(a) * d)),
                    y: r2(box.h * (0.5 + Math.sin(a) * d)),
                    r: r2(big * (0.3 + 0.25 * rnd()) * (0.75 + 0.5 * g.soft / 100)),
                    color: c
                };
            })
        };
    }

    // An rgba() of a '#rrggbb' colour at alpha a.
    function hexAlpha(c, a) {
        var v = parseInt(c.slice(1), 16);

        return 'rgba(' + ((v >> 16) & 255) + ', ' + ((v >> 8) & 255) + ', ' + (v & 255) + ', ' + a + ')';
    }

    // Blobs as CSS for a box of any size: the last circle first (on top),
    // the base colour last; each circle in parts of the box.
    function blobsCss(box, grad) {
        var b = gradBlobs(box, grad), p = function (v, of) { return (Math.round(v / of * 10000) / 100) + '%'; };

        if (!b) {
            return 'none';
        }

        return b.circles.slice().reverse().map(function (o) {
            return 'radial-gradient(' + p(o.r, box.w) + ' ' + p(o.r, box.h) + ' at ' + p(o.x, box.w) + ' ' + p(o.y, box.h) + ', '
                + hexAlpha(o.color, 1) + ' ' + Math.round(b.hold * 100) + '%, ' + hexAlpha(o.color, 0) + ' 100%)';
        }).concat([b.base]).join(', ');
    }

    // A ground's gradient (doc.artboard, a scene): its blobs or its
    // gradient as drawn, else null and the ground is its colour.
    function groundGrad(a) {
        return (a && a.grad) ? (blobsNorm(a.grad) || gradNorm(a.grad)) : null;
    }

    // A ground as the stage's CSS background: '' for transparent (the
    // checker shows), its colour, or its gradient or blobs over the board;
    // under a see-through gradient the colour, or the checker.
    function groundCss(a) {
        var g = groundGrad(a), bg = (a && (typeof a.background === 'string')) ? a.background.toLowerCase() : '#ffffff';

        if (g) {
            if (g.kind === 'blobs') {
                return blobsCss({ w: a.width || 1, h: a.height || 1 }, g);
            }

            return (gradSeeThrough(g) && (bg !== 'transparent')) ? gradCss(g) + ', ' + bg : gradCss(g, false, 20);
        }

        return (bg === 'transparent') ? '' : bg;
    }

    var FILL = {
        GRAD_KINDS: GRAD_KINDS, GRAD_MAX: GRAD_MAX, GRAD_DEFAULT: GRAD_DEFAULT, gradStops: gradStops, gradNorm: gradNorm, gradLine: gradLine,
        gradCss: gradCss, gradBarAt: gradBarAt, gradColorAt: gradColorAt, gradAdd: gradAdd, gradReverse: gradReverse, gradFill: gradFill,
        gradAlphaAt: gradAlphaAt, gradSeeThrough: gradSeeThrough, gradPoint: gradPoint, gradPointDrag: gradPointDrag, checkerCss: checkerCss,
        GRAD_READY: GRAD_READY, BLOBS_DEFAULT: BLOBS_DEFAULT, BLOBS_MIN: BLOBS_MIN, BLOBS_MAX: BLOBS_MAX, gradFromSite: gradFromSite, gradSame: gradSame,
        blobsNorm: blobsNorm, blobsShuffle: blobsShuffle, gradBlobs: gradBlobs, hexAlpha: hexAlpha, blobsCss: blobsCss, groundGrad: groundGrad, groundCss: groundCss
    };

    // ---- TEXTURE (pg_image_editor_texture.js, the layers and fill parts) ----

    // A texture laid over a layer (l.texture) or a blank canvas's ground
    // (doc.artboard.texture): a grey tile made from a seed, never stored,
    // repeated over the board and mixed in soft light at its amount, cut
    // to the layer's own shape. Grey 128 leaves a colour as it is.
    var TEXTURE_KINDS = ['grain', 'paper', 'dots'];

    // A tile's side in pixels; it repeats without a seam.
    var TEXTURE_TILE = 256;

    // A texture as drawn: { kind, amount 1-100, size 1-4, seed 1+ }, or
    // null for none (an unknown kind, an amount of 0).
    function textureNorm(tx) {
        var amount, size, seed;

        if (!tx || (typeof tx !== 'object') || (TEXTURE_KINDS.indexOf(tx.kind) < 0)) {
            return null;
        }

        amount = Number((tx.amount === undefined) ? 40 : tx.amount);
        size = Number((tx.size === undefined) ? 2 : tx.size);
        seed = Number((tx.seed === undefined) ? 1 : tx.seed);
        amount = isFinite(amount) ? Math.round(clamp(amount, 0, 100)) : 40;

        if (!amount) {
            return null;
        }

        return {
            kind: tx.kind, amount: amount, size: isFinite(size) ? Math.round(clamp(size, 1, 4)) : 2,
            seed: (isFinite(seed) && (seed >= 1)) ? Math.floor(seed) : 1
        };
    }

    // Value noise of period p (a power of two dividing the tile): a seeded
    // lattice, smoothly mixed between its points, wrapping at the tile's
    // edge. Answers a function of x, y giving 0-1.
    function textureNoise(p, rand) {
        var n = TEXTURE_TILE / p, grid = [], i;

        for (i = 0; i < n * n; i++) {
            grid.push(rand());
        }

        var at = function (gx, gy) { return grid[((gy + n) % n) * n + ((gx + n) % n)]; };
        var ease = function (f) { return f * f * (3 - 2 * f); };

        return function (x, y) {
            var gx = Math.floor(x / p), gy = Math.floor(y / p), fx = ease(x / p - gx), fy = ease(y / p - gy);
            var top = at(gx, gy) + (at(gx + 1, gy) - at(gx, gy)) * fx, bottom = at(gx, gy + 1) + (at(gx + 1, gy + 1) - at(gx, gy + 1)) * fx;

            return top + (bottom - top) * fy;
        };
    }

    // A texture's tile: TEXTURE_TILE x TEXTURE_TILE grey bytes, row by row,
    // around 128 so the mix keeps a colour's tone on average. The same
    // kind, size and seed give the same bytes. Grain: noise in blocks of
    // 1, 2, 4 or 8 px; paper: soft fibres of two scales with a fine grain;
    // dots: a dark dot every 8, 16, 32 or 64 px, the grid shifted by the
    // seed. null for an unknown kind.
    function textureTile(kind, size, seed) {
        var n = TEXTURE_TILE, out, rand, x, y, v, b, i;

        if (TEXTURE_KINDS.indexOf(kind) < 0) {
            return null;
        }

        size = Math.round(clamp(Number(size) || 2, 1, 4));
        rand = seeded((Math.floor(Number(seed) || 1) * 2654435761 + TEXTURE_KINDS.indexOf(kind) * 97 + size) >>> 0);
        out = new Uint8Array(n * n);

        if (kind === 'grain') {
            b = 1 << (size - 1);
            var blocks = [];

            for (i = 0; i < (n / b) * (n / b); i++) {
                blocks.push(Math.round(128 + (rand() + rand() + rand() - 1.5) * 150));
            }

            for (y = 0; y < n; y++) {
                for (x = 0; x < n; x++) {
                    out[y * n + x] = clamp(blocks[Math.floor(y / b) * (n / b) + Math.floor(x / b)], 0, 255);
                }
            }

            return out;
        }

        if (kind === 'paper') {
            var p = 1 << (size + 3), wide = textureNoise(p, rand), fine = textureNoise(p / 4, rand);

            for (y = 0; y < n; y++) {
                for (x = 0; x < n; x++) {
                    v = 128 + (wide(x, y) * 0.65 + fine(x, y) * 0.35 - 0.5) * 150 + (rand() - 0.5) * 36;
                    out[y * n + x] = Math.round(clamp(v, 0, 255));
                }
            }

            return out;
        }

        // Dots: the light ground and the dark dot weighted by their areas,
        // so the tile's mean stays near 128.
        var s = 1 << (size + 2), r = s * 0.3, area = Math.PI * 0.09, light = 128 + 90 * area, dark = 128 - 90 * (1 - area);
        var ox = Math.floor(rand() * s), oy = Math.floor(rand() * s), dx, dy, edge;

        for (y = 0; y < n; y++) {
            for (x = 0; x < n; x++) {
                dx = ((x + ox) % s) + 0.5 - s / 2;
                dy = ((y + oy) % s) + 0.5 - s / 2;
                edge = clamp(r + 0.5 - Math.sqrt(dx * dx + dy * dy), 0, 1);
                out[y * n + x] = Math.round(light + (dark - light) * edge);
            }
        }

        return out;
    }

    // The board's length one tile covers: a quarter of the shorter side of
    // box ({ w, h }), so a texture looks the same at any output size.
    function textureCell(box) {
        return Math.max(16, Math.min((box && box.w) || 0, (box && box.h) || 0) / 4) || 16;
    }

    // Whether a visible layer of the document is textured (the save over a
    // photo premixes it, M.premixNeeded()).
    function textureAny(doc) {
        return ((doc && doc.layers) || []).some(function (l) { return !l.hidden && !!textureNorm(l.texture); });
    }

    var TEXTURE = {
        TEXTURE_KINDS: TEXTURE_KINDS, TEXTURE_TILE: TEXTURE_TILE, textureNorm: textureNorm, textureTile: textureTile,
        textureCell: textureCell, textureAny: textureAny
    };

    // ---- SHADOW (pg_image_editor_shadow.js, the text and draw parts) ----

    // A shadow under a layer (l.shadow): { color, blur, dx, dy }. A drawn
    // layer, a picture, a sticker, an icon, an element and a photo frame
    // keep its lengths in px of the rotated space; a text in parts of its
    // size. The blur is the canvas's shadowBlur (twice the SVG
    // stdDeviation); dx and dy fall the same way at any angle.
    var SHADOW_KINDS = ['soft', 'hard', 'glow'];

    // The ready shadows in parts of a unit (a text's size; another layer's
    // shadowUnit()): the Text panel's three shadows as they were saved.
    var SHADOW_READY = {
        soft: { color: 'rgba(0,0,0,0.55)', blur: 0.12, dx: 0.03, dy: 0.05 },
        hard: { color: 'rgba(0,0,0,0.8)', blur: 0, dx: 0.05, dy: 0.06 },
        glow: { color: 'rgba(255,255,255,0.9)', blur: 0.18, dx: 0, dy: 0 }
    };

    // The angle a shadow falls at once it gets a distance after none (a
    // glow): down and to the right, as the soft one.
    var SHADOW_ANGLE = 60;

    function shadowRound(v) {
        return Math.round(v * 10000) / 10000;
    }

    // A shadow colour's parts: { hex, alpha } from '#rrggbb', 'rgb()' or
    // 'rgba()'; null for anything else.
    function shadowHex(color) {
        var s = String(color || '').replace(/\s+/g, '').toLowerCase(), m = /^rgba?\((\d{1,3}),(\d{1,3}),(\d{1,3})(?:,([0-9.]+))?\)$/.exec(s);
        var hex = hexParse(s.charAt(0) === '#' ? s : ''), part = function (v) { return ('0' + Math.min(255, Number(v)).toString(16)).slice(-2); };

        if (hex) {
            return { hex: hex, alpha: 1 };
        }

        if (!m || ((m[4] !== undefined) && !isFinite(Number(m[4])))) {
            return null;
        }

        return { hex: '#' + part(m[1]) + part(m[2]) + part(m[3]), alpha: (m[4] === undefined) ? 1 : clamp(Number(m[4]), 0, 1) };
    }

    // A colour of hex at alpha: the hex itself when opaque.
    function shadowColor(hex, alpha) {
        var c = hexParse(hex) || '#000000', a = clamp(Number(alpha), 0, 1);

        return ((a >= 1) || !isFinite(a)) ? c : hexAlpha(c, shadowRound(a)).replace(/\s+/g, '');
    }

    // A shadow as drawn: its colour as saved, blur 0 or more, dx and dy;
    // null for none (no colour, a clear one, no blur and no offset).
    function shadowNorm(s) {
        var c, blur, dx, dy;

        if (!s || (typeof s !== 'object')) {
            return null;
        }

        c = shadowHex(s.color);
        blur = clamp(Number(s.blur) || 0, 0, 10000);
        dx = clamp(Number(s.dx) || 0, -10000, 10000);
        dy = clamp(Number(s.dy) || 0, -10000, 10000);

        if (!c || !c.alpha || (!blur && !dx && !dy)) {
            return null;
        }

        return { color: String(s.color), blur: blur, dx: dx, dy: dy };
    }

    // Which tile a shadow shows: 'none', 'hard' without blur, 'glow'
    // without offset, else 'soft'; a changed ready one keeps its tile.
    function shadowKind(s) {
        s = shadowNorm(s);

        if (!s) {
            return 'none';
        }

        if (!s.blur) {
            return 'hard';
        }

        return (!s.dx && !s.dy) ? 'glow' : 'soft';
    }

    // A ready shadow of kind at unit px.
    function shadowReady(kind, unit) {
        var r = SHADOW_READY[kind], u = Math.max(0, Number(unit) || 0);

        return r ? { color: r.color, blur: shadowRound(r.blur * u), dx: shadowRound(r.dx * u), dy: shadowRound(r.dy * u) } : null;
    }

    // The length a layer's ready shadows are made of: a text's size; for
    // another layer its shorter side, at most a third of the board's
    // (box) shorter side, so a full-board picture's shadow stays modest.
    function shadowUnit(l, box) {
        var side = Math.min(Math.abs(Number(l && l.w) || 0), Math.abs(Number(l && l.h) || 0));

        if (l && (l.type === 'text')) {
            return Math.max(1, Number(l.size) || 1);
        }

        if (box && (box.w > 0) && (box.h > 0)) {
            side = Math.min(side, Math.min(box.w, box.h) / 3);
        }

        return Math.max(1, side);
    }

    // A shadow's lengths times k (a text's parts of its size to px and
    // back); null stays null.
    function shadowScale(s, k) {
        return s ? { color: s.color, blur: shadowRound((Number(s.blur) || 0) * k), dx: shadowRound((Number(s.dx) || 0) * k), dy: shadowRound((Number(s.dy) || 0) * k) } : null;
    }

    // s for a space turned by deg: seen from outside it falls as s does.
    function shadowTurned(s, deg) {
        var a = (Number(deg) || 0) * Math.PI / 180, c = Math.cos(a), n = Math.sin(a);

        return { color: s.color, blur: s.blur, dx: s.dx * c + s.dy * n, dy: s.dy * c - s.dx * n };
    }

    // Its offset as the panel shows it: the distance and the angle in
    // whole degrees 0-359 (0 to the right, 90 down); SHADOW_ANGLE when
    // it falls nowhere.
    function shadowPolar(s) {
        var dx = Number(s && s.dx) || 0, dy = Number(s && s.dy) || 0, d = Math.hypot(dx, dy);

        if (!d) {
            return { distance: 0, angle: SHADOW_ANGLE };
        }

        return { distance: shadowRound(d), angle: (Math.round(Math.atan2(dy, dx) * 180 / Math.PI) + 360) % 360 };
    }

    // s falling distance at angle (degrees).
    function shadowAt(s, distance, angle) {
        var d = Math.max(0, Number(distance) || 0), a = (Number(angle) || 0) * Math.PI / 180;

        return { color: s.color, blur: s.blur, dx: shadowRound(Math.cos(a) * d) || 0, dy: shadowRound(Math.sin(a) * d) || 0 };
    }

    // The area an SVG filter needs for a shadow under box (the layer's
    // bounds in the rotated space): the box and the shadow's offset copy,
    // each grown by three times its blur's deviation.
    function shadowRegion(box, s) {
        var m = 1.5 * s.blur + 1, x0 = Math.min(box.x, box.x + s.dx) - m, y0 = Math.min(box.y, box.y + s.dy) - m;
        var x1 = Math.max(box.x + box.w, box.x + box.w + s.dx) + m, y1 = Math.max(box.y + box.h, box.y + box.h + s.dy) + m;

        return { x: x0, y: y0, w: x1 - x0, h: y1 - y0 };
    }

    var SHADOW = {
        SHADOW_KINDS: SHADOW_KINDS, SHADOW_READY: SHADOW_READY, SHADOW_ANGLE: SHADOW_ANGLE, shadowHex: shadowHex, shadowColor: shadowColor,
        shadowNorm: shadowNorm, shadowKind: shadowKind, shadowReady: shadowReady, shadowUnit: shadowUnit, shadowScale: shadowScale,
        shadowTurned: shadowTurned, shadowPolar: shadowPolar, shadowAt: shadowAt, shadowRegion: shadowRegion
    };

    // ---- LIGHT (pg_image_editor_light.js): soft edge and inner light ----

    // A layer's own edge blurred (l.soft, 0 to 100) and a light edge toward
    // a light with a dark one away from it (l.innerLight). Both are shares
    // of the layer (lightUnit()), so a resized one keeps its look. The field
    // is not named inner: a star's inner is the depth of its points.
    var LIGHT_KINDS = DRAW_KINDS.concat(['path', 'text', 'image', 'sticker', 'glyph', 'svg', 'frame']);

    // The layers whose inside stays sharp under a soft edge: only the edge
    // of a photo fades, inward, over half the length.
    var SOFT_INSIDE = ['image', 'frame'];

    // The blur's standard deviation at soft 100, and an inner light's at
    // size 100, as shares of lightUnit(). The light's two edges lie 1.5
    // deviations off the layer's own.
    var SOFT_SHARE = 0.3, SOFT_SHARE_INSIDE = 0.15, INNER_SHARE = 0.22, INNER_SHIFT = 1.5;

    // The panel's ready lights: strengths in per cent, the angle the side
    // the light comes from (0 right, 90 below; 225 above left).
    var INNER_READY = {
        light: { light: 45, shade: 30, size: 40, angle: 225 },
        strong: { light: 80, shade: 60, size: 65, angle: 225 }
    };

    // The colours of the two edges.
    var INNER_LIGHT = '#ffffff', INNER_SHADE = '#000000';

    // How far an alpha is lifted before an inner light is cut from it, so a
    // tinted fill's edge gives as clear a light as a solid one's: 16 times,
    // as four doublings on a canvas and one feFuncA slope on the stage.
    var INNER_LIFT = 16;

    function lightNumber(v, min, max, or) {
        var n = ((v === null) || (typeof v === 'boolean') || (v === '')) ? NaN : Number(v);

        return isFinite(n) ? Math.round(clamp(n, min, max)) : or;
    }

    // A layer's soft edge as drawn: a whole number, 0 for none.
    function softOf(l) {
        return lightNumber(l && l.soft, 0, 100, 0);
    }

    // An inner light as drawn, a missing part the ready one's; null for no
    // object and for one without any strength.
    function innerNorm(v) {
        var r = INNER_READY.light, out;

        if (!v || (typeof v !== 'object') || Array.isArray(v)) {
            return null;
        }

        out = { light: lightNumber(v.light, 0, 100, r.light), shade: lightNumber(v.shade, 0, 100, r.shade), size: lightNumber(v.size, 1, 100, r.size),
            angle: (((lightNumber(v.angle, -100000, 100000, r.angle) % 360) + 360) % 360) };

        return (out.light || out.shade) ? out : null;
    }

    // Which tile an inner light shows: 'none', 'light' or 'strong' by its
    // two strengths; a changed ready one keeps its tile.
    function innerKind(v) {
        var n = innerNorm(v);

        return !n ? 'none' : ((n.light + n.shade >= 100) ? 'strong' : 'light');
    }

    // The length both looks are shares of: a text's size, another layer's
    // shorter side, no less than its line (a level line has no height).
    function lightUnit(l) {
        if (l && (l.type === 'text')) {
            return Math.max(0.5, Number(l.size) || 1);
        }

        return Math.max(1, Math.min(Math.abs(Number(l && l.w) || 0), Math.abs(Number(l && l.h) || 0)), Number(l && l.stroke) || 0);
    }

    function softInside(type) {
        return SOFT_INSIDE.indexOf(type) >= 0;
    }

    // The soft edge's blur (standard deviation) in the layer's px.
    function softPx(l) {
        return softOf(l) / 100 * (softInside(l && l.type) ? SOFT_SHARE_INSIDE : SOFT_SHARE) * lightUnit(l);
    }

    // The inner light in the layer's px: the strengths 0 to 1, the blur
    // (sd) and the shift toward the light (dx, dy; the shade's is the
    // opposite). It falls the same way at any turn of the layer. null for
    // none.
    function innerPx(l) {
        var n = innerNorm(l && l.innerLight), sd, a;

        if (!n) {
            return null;
        }

        sd = n.size / 100 * INNER_SHARE * lightUnit(l);
        a = n.angle * Math.PI / 180;

        return { light: n.light / 100, shade: n.shade / 100, sd: sd, dx: shadowRound(Math.cos(a) * INNER_SHIFT * sd) || 0, dy: shadowRound(Math.sin(a) * INNER_SHIFT * sd) || 0 };
    }

    // Whether a layer draws one of the two.
    function lightOn(l) {
        return !!l && (LIGHT_KINDS.indexOf(l.type) >= 0) && ((softOf(l) > 0) || !!innerNorm(l.innerLight));
    }

    // The room the two need round the layer's own drawing, in its px.
    function lightReach(l) {
        var p = innerPx(l), soft = 3 * softPx(l);

        return Math.max(soft, p ? Math.hypot(p.dx, p.dy) + 3 * p.sd : 0);
    }

    // The two looks of l on out, a layer of another size made from it (a
    // text made a shape): the same lengths as shares of out, at most 100.
    function lightOnto(out, l) {
        var k = lightUnit(l) / lightUnit(out), n = innerNorm(l.innerLight);

        if (softOf(l)) {
            out.soft = lightNumber(softOf(l) * k, 1, 100, 1);
        }

        if (n) {
            n.size = lightNumber(n.size * k, 1, 100, 1);
            out.innerLight = n;
        }

        return out;
    }

    var LIGHT = {
        LIGHT_KINDS: LIGHT_KINDS, INNER_READY: INNER_READY, INNER_LIGHT: INNER_LIGHT, INNER_SHADE: INNER_SHADE, INNER_LIFT: INNER_LIFT,
        softOf: softOf, softInside: softInside, softPx: softPx, innerNorm: innerNorm, innerKind: innerKind, innerPx: innerPx,
        lightUnit: lightUnit, lightOn: lightOn, lightReach: lightReach, lightOnto: lightOnto
    };

    // ---- GLASS (pg_image_editor_glass.js, the draw and fill parts) ----

    // Glass on a drawn rect or ellipse (fill 'glass', l.glass): what lies
    // under the layer shows again inside its shape, blurred, then a tint
    // and a light line inside the edge. { blur 0-40 (thousandths of the
    // board's shorter side), tint { color, amount 0-60 % }, edge }.
    var GLASS_KINDS = ['rect', 'ellipse'];

    // A new glass: soft blur, a light white tint, the edge lit.
    var GLASS_DEFAULT = { blur: 12, tint: { color: '#ffffff', amount: 20 }, edge: true };

    var GLASS_BLUR_MAX = 40, GLASS_TINT_MAX = 60;

    // The edge light's colour, drawn inside the shape.
    var GLASS_EDGE = 'rgba(255, 255, 255, 0.55)';

    // A glass value as drawn: every part cut to its range, a missing blur
    // or tint the default's, a missing edge off; null for no object.
    function glassNorm(g) {
        var blur, amount, tint;

        if (!g || (typeof g !== 'object')) {
            return null;
        }

        tint = (g.tint && (typeof g.tint === 'object')) ? g.tint : {};
        blur = Number((g.blur === undefined) ? GLASS_DEFAULT.blur : g.blur);
        amount = Number((tint.amount === undefined) ? GLASS_DEFAULT.tint.amount : tint.amount);

        return {
            blur: isFinite(blur) ? Math.round(clamp(blur, 0, GLASS_BLUR_MAX)) : GLASS_DEFAULT.blur,
            tint: { color: hexParse(tint.color) || GLASS_DEFAULT.tint.color, amount: isFinite(amount) ? Math.round(clamp(amount, 0, GLASS_TINT_MAX)) : GLASS_DEFAULT.tint.amount },
            edge: g.edge === true
        };
    }

    // The layer's glass as drawn: a rect or an ellipse filled with glass
    // (a missing value is the default); null otherwise.
    function glassOf(l) {
        if (!l || (l.fill !== 'glass') || (GLASS_KINDS.indexOf(l.type) < 0)) {
            return null;
        }

        return glassNorm((l.glass && (typeof l.glass === 'object')) ? l.glass : GLASS_DEFAULT);
    }

    // Whether a visible layer of the document is glass.
    function glassAny(doc) {
        return ((doc && doc.layers) || []).some(function (l) { return !l.hidden && !!glassOf(l); });
    }

    // The blur's standard deviation in board units: board is the save box.
    function glassBlurPx(g, board) {
        var side = Math.min(Math.abs(Number(board && board.w) || 0), Math.abs(Number(board && board.h) || 0));

        return Math.round((g ? g.blur : 0) * side) / 1000;
    }

    // The tint as a fill: its colour at its amount, 'none' at 0 %.
    function glassTint(g) {
        return (g && g.tint.amount) ? hexAlpha(g.tint.color, g.tint.amount / 100) : 'none';
    }

    // The edge light's width in the layer's units: 1.2 % of its shorter
    // side, at least 1; drawn inside the shape (twice as wide, clipped).
    function glassEdgeWidth(l) {
        return Math.max(1, Math.round(Math.min(Math.abs(l.w), Math.abs(l.h)) * 12) / 1000);
    }

    // The layer's shape alone, opaque white: what cuts the blurred pixels.
    // Box, turn, mirror, corners, the eraser's strokes and the soft edge stay.
    function glassCut(l) {
        var c = clone(l);

        ['glass', 'grad', 'shadow', 'innerLight', 'texture', 'blend', 'ink', 'dash'].forEach(function (k) { delete c[k]; });
        c.fill = 'solid';
        c.color = '#ffffff';
        c.stroke = 0;
        c.opacity = 1;

        return c;
    }

    // The radius of a box blur that, three times over, comes close to a
    // Gaussian of standard deviation sigma (px).
    function boxBlurRadius(sigma) {
        var s = Math.max(0, Number(sigma) || 0);

        return Math.round((Math.sqrt(4 * s * s + 1) - 1) / 2);
    }

    // One box blur of radius r over the RGBA pixels px (w x h), in place:
    // each channel the mean of the 2r + 1 values around it, across and
    // then down; a pixel off the picture counts as clear, as a canvas's
    // blur takes it.
    function boxBlur(px, w, h, r) {
        var n, line, c, i, s, len;

        r = Math.max(0, Math.floor(r) || 0);

        if (!r || (w < 1) || (h < 1)) {
            return px;
        }

        n = 2 * r + 1;
        line = new Float64Array(Math.max(w, h) * 4);

        var pass = function (count, size, at) {
            var j, k;

            for (j = 0; j < count; j++) {
                for (k = 0; k < size; k++) {
                    i = at(j, k);
                    line[k * 4] = px[i];
                    line[k * 4 + 1] = px[i + 1];
                    line[k * 4 + 2] = px[i + 2];
                    line[k * 4 + 3] = px[i + 3];
                }

                for (c = 0; c < 4; c++) {
                    s = 0;

                    for (k = 0; k <= Math.min(r, size - 1); k++) {
                        s += line[k * 4 + c];
                    }

                    for (k = 0; k < size; k++) {
                        px[at(j, k) + c] = Math.round(s / n);
                        len = k + r + 1;

                        if (len < size) {
                            s += line[len * 4 + c];
                        }

                        if (k - r >= 0) {
                            s -= line[(k - r) * 4 + c];
                        }
                    }
                }
            }
        };

        pass(h, w, function (j, k) { return (j * w + k) * 4; });
        pass(w, h, function (j, k) { return (k * w + j) * 4; });

        return px;
    }

    // The pixels px (w x h, RGBA as a canvas gives them) blurred as a
    // Gaussian of sigma: premultiplied, three box blurs, then back. In
    // place; for a canvas without filter.
    function glassBlurPixels(px, w, h, sigma) {
        var r = boxBlurRadius(sigma), i, a;

        if (!r) {
            return px;
        }

        for (i = 0; i < px.length; i += 4) {
            a = px[i + 3] / 255;
            px[i] = Math.round(px[i] * a);
            px[i + 1] = Math.round(px[i + 1] * a);
            px[i + 2] = Math.round(px[i + 2] * a);
        }

        boxBlur(px, w, h, r);
        boxBlur(px, w, h, r);
        boxBlur(px, w, h, r);

        for (i = 0; i < px.length; i += 4) {
            a = px[i + 3];

            if (a) {
                px[i] = Math.min(255, Math.round(px[i] * 255 / a));
                px[i + 1] = Math.min(255, Math.round(px[i + 1] * 255 / a));
                px[i + 2] = Math.min(255, Math.round(px[i + 2] * 255 / a));
            }
        }

        return px;
    }

    var GLASS = {
        GLASS_KINDS: GLASS_KINDS, GLASS_DEFAULT: GLASS_DEFAULT, GLASS_BLUR_MAX: GLASS_BLUR_MAX, GLASS_TINT_MAX: GLASS_TINT_MAX, GLASS_EDGE: GLASS_EDGE,
        glassNorm: glassNorm, glassOf: glassOf, glassAny: glassAny, glassBlurPx: glassBlurPx, glassTint: glassTint, glassEdgeWidth: glassEdgeWidth,
        glassCut: glassCut, boxBlurRadius: boxBlurRadius, boxBlur: boxBlur, glassBlurPixels: glassBlurPixels
    };

    // ---- LOOKS (pg_image_editor_looks.js, the Canvas tool's panel) ----

    // A look is a palette of five colours (ground, text, three accents)
    // and a font pair (head, body: a Google family and a weight). Applying
    // one changes the document's colours and the texts' fonts; it stores
    // nothing of its own, so a saved document draws as any other.
    function lookFont(family, weight) {
        return { family: family, weight: weight };
    }

    var LOOKS_READY = [
        { id: 'sunset', colors: ['#fff4e8', '#2b1d1a', '#ff6b4a', '#ffb547', '#c2416b'], head: lookFont('Playfair Display', 700), body: lookFont('Source Sans 3', 400) },
        { id: 'ocean', colors: ['#eaf4f8', '#0d2b3e', '#1f7a9c', '#46c2cb', '#f2a541'], head: lookFont('Montserrat', 700), body: lookFont('Merriweather', 400) },
        { id: 'forest', colors: ['#f3f1e7', '#1f2d24', '#2f6b4f', '#9bbf6a', '#d98c3f'], head: lookFont('DM Serif Display', 400), body: lookFont('DM Sans', 400) },
        { id: 'night', colors: ['#12131a', '#f4f1ea', '#7c5cff', '#2ee6c5', '#ff5c8a'], head: lookFont('Bebas Neue', 400), body: lookFont('Open Sans', 400) },
        { id: 'pastel', colors: ['#fdf6fb', '#3a2e3f', '#f5a3c7', '#a8d8f0', '#c3b5f5'], head: lookFont('Fraunces', 700), body: lookFont('Nunito', 400) },
        { id: 'mono', colors: ['#ffffff', '#111111', '#e63946', '#6c757d', '#dee2e6'], head: lookFont('Space Grotesk', 700), body: lookFont('IBM Plex Mono', 400) }
    ];

    // The contrast a text must keep against its ground (WCAG AA).
    var LOOK_CONTRAST = 4.5;

    // A shape covering this share of the board or more is a ground.
    var LOOK_GROUND_SHARE = 0.5;

    // The canvas's own colour is the largest ground once this share of it
    // shows through what lies over it.
    var LOOK_SHINE = 0.25;

    // A hex colour's relative luminance (WCAG), 0 to 1; null for anything
    // else.
    function lookLum(color) {
        var hex = hexParse(color);

        if (!hex) {
            return null;
        }

        return [1, 3, 5].reduce(function (sum, at, i) {
            var c = parseInt(hex.substr(at, 2), 16) / 255;

            c = (c <= 0.03928) ? c / 12.92 : Math.pow((c + 0.055) / 1.055, 2.4);

            return sum + c * [0.2126, 0.7152, 0.0722][i];
        }, 0);
    }

    // The contrast ratio of two hex colours, 1 to 21; 1 when one is not a
    // hex colour.
    function lookContrast(a, b) {
        var la = lookLum(a), lb = lookLum(b);

        if ((la === null) || (lb === null)) {
            return 1;
        }

        return (Math.max(la, lb) + 0.05) / (Math.min(la, lb) + 0.05);
    }

    // A look as applied: five hex colours and two fonts; null when it has
    // fewer than three usable colours or no fonts.
    function lookNorm(look) {
        var colors, font = function (f) {
            return (f && (typeof f === 'object') && f.family) ? { family: textFamilyName(f.family), weight: (TEXT_WEIGHTS.indexOf(Number(f.weight)) >= 0) ? Number(f.weight) : 400 } : null;
        };

        if (!look || (typeof look !== 'object') || !Array.isArray(look.colors)) {
            return null;
        }

        colors = look.colors.map(hexParse).filter(Boolean).slice(0, 5);

        if ((colors.length < 3) || !font(look.head) || !font(look.body)) {
            return null;
        }

        return { id: String(look.id || ''), colors: colors, head: font(look.head), body: font(look.body), shuffle: Math.max(0, Math.floor(Number(look.shuffle) || 0)) };
    }

    // A look from the site's colours (X.siteColorList(): { color, name })
    // and a font pair (assets/canvas/font-pairs.json): the lightest light
    // colour is the ground (else white), the darkest dark one the text
    // (else near black), the rest in their order the accents. Null without
    // an accent.
    function lookFromSite(colors, pair, id) {
        var list = [], ground = null, text = null, accents, n;

        (colors || []).forEach(function (c) {
            var hex = hexParse(c && (typeof c === 'object') ? c.color : c);

            if (hex && (list.indexOf(hex) < 0)) {
                list.push(hex);
            }
        });

        list.forEach(function (hex) {
            var lum = lookLum(hex);

            if ((lum >= 0.8) && (!ground || (lum > lookLum(ground)))) {
                ground = hex;
            }

            if ((lum <= 0.05) && (!text || (lum < lookLum(text)))) {
                text = hex;
            }
        });

        accents = list.filter(function (hex) { return (hex !== ground) && (hex !== text); }).slice(0, 3);

        if (!accents.length || !pair || !pair.head || !pair.line) {
            return null;
        }

        for (n = accents.length; accents.length < 3;) {
            accents.push(accents[accents.length % n]);
        }

        return lookNorm({ id: id || ('site-' + (pair.id || '')), colors: [ground || '#ffffff', text || '#1b1b1f'].concat(accents), head: pair.head, body: pair.line });
    }

    // The area of a layer's box (an ellipse its own).
    function lookArea(l) {
        var a = Math.abs(Number(l.w) || 0) * Math.abs(Number(l.h) || 0);

        return (l.type === 'ellipse') ? a * Math.PI / 4 : a;
    }

    function lookFilled(l) {
        return (CLOSED_KINDS.indexOf(l.type) >= 0) && ['solid', 'soft', 'gradient'].indexOf(l.fill) >= 0;
    }

    // How opaque a gradient is, 0 to 1: the mean of its stops' opacities.
    function lookGradAlpha(grad) {
        var list = (grad && Array.isArray(grad.stops)) ? grad.stops : [];

        return list.length ? list.reduce(function (sum, s) { return sum + gradPart(s && s.alpha, 1); }, 0) / list.length : 1;
    }

    // Whether a look changes a layer: a text or a drawn kind that is not
    // locked. Pictures and stickers keep their own colours, a locked layer
    // its colours and its font.
    function lookTakes(l) {
        return !l.locked && ((l.type === 'text') || (DRAW_KINDS.indexOf(l.type) >= 0));
    }

    // How many layers a look leaves as they are only because they are
    // locked.
    function lookLeft(doc) {
        return ((doc && doc.layers) || []).filter(function (l) {
            return l.locked && lookTakes(Object.assign({}, l, { locked: false }));
        }).length;
    }

    // A layer's own opacity, 0 to 1.
    function lookOpacity(l) {
        return gradPart(l.opacity, 1);
    }

    // The share of the canvas's own colour that shows through a see-through
    // ground, 0 to 1: through its gradient's stops, and through the ground
    // shapes when together they cover the board. 0 without a colour, and
    // where nothing see-through lies over it.
    function lookShine(doc) {
        var art = doc.artboard || {}, size = docSize(doc), board = Math.max(1, (Number(size.w) || 0) * (Number(size.h) || 0)), covered = 0, through = 1, over = 1;

        if (!hexParse(art.background)) {
            return 0;
        }

        if (art.grad) {
            over = 1 - lookGradAlpha(art.grad);
        }

        (doc.layers || []).forEach(function (l) {
            var area = lookArea(l);

            if (!l.hidden && lookFilled(l) && (area >= LOOK_GROUND_SHARE * board)) {
                covered += area;
                through *= 1 - lookOpacity(l) * ((l.fill === 'gradient') ? lookGradAlpha(l.grad) : 1);
            }
        });

        if (covered >= board) {
            return over * through;
        }

        return art.grad ? over : 0;
    }

    // The objects of a text whose color is one of its effects': the stops of
    // its gradient and of its background's, its outline, echo, splice and
    // highlight marks (one without a colour of its own is left out).
    function lookTextColors(l) {
        var stops = function (g) { return (g && Array.isArray(g.stops)) ? g.stops : []; };

        return stops(l.grad).concat(stops(l.bgGrad), [l.outline, l.echo, l.splice], Array.isArray(l.marks) ? l.marks : []).filter(function (o) {
            return !!o && !!hexParse(o.color);
        });
    }

    // The document's colours ranked: { color, role, area } for each hex
    // colour once, its role (ground, text, accent) the one it covers most
    // area in, largest first. The board's fill is a ground by the area the
    // ground shapes over it leave shown;
    // a filled shape over half the board a ground, a smaller one an accent
    // (an open line a tenth of its box); a text's colour text, its
    // background and the colours of its effects (lookTextColors()) accents.
    // Pictures, stickers and locked layers keep theirs and are not ranked;
    // a locked ground shape still covers the board.
    function lookColors(doc) {
        var size = docSize(doc), board = Math.max(1, (Number(size.w) || 0) * (Number(size.h) || 0)), seen = {}, order = [], covered = 0;
        var add = function (color, role, area) {
            var hex = hexParse(color), e;

            if (!hex) {
                return;
            }

            if (!seen.hasOwnProperty(hex)) {
                seen[hex] = { color: hex, areas: { ground: 0, text: 0, accent: 0 }, role: role, first: order.length };
                order.push(hex);
            }

            e = seen[hex];
            e.areas[role] += area;
        };
        var stops = function (grad, role, area) {
            var list = (grad && Array.isArray(grad.stops)) ? grad.stops : [];

            list.forEach(function (s) { add(s && s.color, role, area / list.length); });
        };
        var art = doc.artboard || {}, shown;

        (doc.layers || []).forEach(function (l) {
            var area = lookArea(l), role;

            if (!lookTakes(l)) {
                covered += (lookFilled(l) && (area >= LOOK_GROUND_SHARE * board)) ? area : 0;
            } else if (l.type === 'text') {
                add(l.color, 'text', area);
                add(l.bg, 'accent', area);
                lookTextColors(l).forEach(function (o) { add(o.color, 'accent', area / 10); });
            } else {
                role = (lookFilled(l) && (area >= LOOK_GROUND_SHARE * board)) ? 'ground' : 'accent';

                // An open line or an unfilled outline: about its stroke.
                if (!lookFilled(l)) {
                    area = (Math.abs(Number(l.w) || 0) + Math.abs(Number(l.h) || 0)) * 4;
                }

                if (role === 'ground') {
                    covered += area;
                }

                if ((l.fill === 'gradient') && l.grad) {
                    stops(l.grad, role, area);
                } else {
                    add(l.color, role, area);
                }
            }
        });

        // The board's fill counts by what the grounds over it leave shown.
        shown = Math.max(0, board - covered);

        if (art.grad) {
            stops(art.grad, 'ground', shown);
        } else {
            add(art.background, 'ground', shown);
        }

        return order.map(function (hex) {
            var e = seen[hex], role = ['ground', 'text', 'accent'].reduce(function (best, r) { return (e.areas[r] > e.areas[best]) ? r : best; }, e.role);

            return { color: hex, role: role, area: e.areas[role], first: e.first };
        }).sort(function (a, b) {
            return (b.area - a.area) || (a.first - b.first);
        }).map(function (e) {
            return { color: e.color, role: e.role, area: e.area };
        });
    }

    // Each document colour's palette colour: the largest ground the look's
    // ground, every text colour its text, the other grounds and the
    // accents by area in turn over the look's accents, started shuffle
    // places on. A canvas colour that shows through its ground
    // (lookShine()) is the largest ground, though it is not ranked.
    function lookMap(doc, look) {
        var map = {}, accents = look.colors.slice(2), n = 0, groundTaken = lookShine(doc) >= LOOK_SHINE;

        lookColors(doc).forEach(function (e) {
            if ((e.role === 'ground') && !groundTaken) {
                map[e.color] = look.colors[0];
                groundTaken = true;
            } else if (e.role === 'text') {
                map[e.color] = look.colors[1];
            } else {
                map[e.color] = accents[(n + look.shuffle) % accents.length];
                n += 1;
            }
        });

        return map;
    }

    // A colour of an opacity as seen over another; itself where there is no
    // colour under it.
    function lookOver(color, alpha, under) {
        var hex = hexParse(color);

        return (hex && under && (alpha < 1)) ? hexMix(under, hex, alpha) : hex;
    }

    // The place (0 to 1) on a gradient's stops of a point [x, y] of its box.
    function lookGradAt(box, grad, point) {
        var g = gradLine(box, grad), dx, dy;

        if (g.kind === 'radial') {
            return clamp(Math.hypot(point[0] - g.cx, point[1] - g.cy) / Math.max(1, g.r), 0, 1);
        }

        dx = g.x1 - g.x0;
        dy = g.y1 - g.y0;

        return clamp(((point[0] - g.x0) * dx + (point[1] - g.y0) * dy) / Math.max(1, dx * dx + dy * dy), 0, 1);
    }

    // A gradient of an opacity as seen over the colour under it: an opaque
    // one by its first stop, a see-through one at the point [x, y] of its
    // box, as its far end can be the colour under it alone.
    function lookGradOver(box, grad, point, opacity, under) {
        var stops = (grad && Array.isArray(grad.stops)) ? grad.stops : [], at;

        if (!gradSeeThrough(grad)) {
            return lookOver(stops[0] && stops[0].color, opacity, under);
        }

        at = lookGradAt(box, grad, point);

        return lookOver(gradColorAt(stops, at), opacity * gradAlphaAt(stops, at), under);
    }

    // What a text stands on after the look: its own background, else the
    // top filled solid or gradient shape under it holding its centre, else
    // the board's fill (a gradient's first stop). A see-through one counts
    // as seen under the text's centre, over the board.
    function lookGroundOf(doc, index) {
        var l = doc.layers[index], cx = l.x + l.w / 2, cy = l.y + l.h / 2, i, s, art = doc.artboard || {}, board = hexParse(art.background);

        if (hexParse(l.bg)) {
            return hexParse(l.bg);
        }

        if (art.grad) {
            board = lookGradOver({ w: Number(art.width) || 0, h: Number(art.height) || 0 }, art.grad, [cx, cy], 1, board);
        }

        for (i = index - 1; i >= 0; i -= 1) {
            s = doc.layers[i];

            if (!s.hidden && lookFilled(s) && (s.fill !== 'soft') && (cx >= s.x) && (cx <= s.x + s.w) && (cy >= s.y) && (cy <= s.y + s.h)) {
                return (s.fill === 'gradient') ? lookGradOver(s, s.grad, drawnLocal(s, cx, cy), lookOpacity(s), board) : lookOver(s.color, lookOpacity(s), board);
            }
        }

        return board;
    }

    // A colour moved towards ends' darkest or lightest, whichever stands
    // out more against the colours of others, until it keeps LOOK_CONTRAST
    // with each; at the end itself where none does.
    function lookReadable(color, others, ends) {
        var least = function (c) { return Math.min.apply(null, others.map(function (o) { return lookContrast(c, o); })); };
        var end = (least(ends[0]) >= least(ends[1])) ? ends[0] : ends[1], out = color, k;

        for (k = 1; (k <= 10) && (least(out) < LOOK_CONTRAST); k++) {
            out = hexMix(color, end, k / 10);
        }

        return out;
    }

    // A text's effects made readable once its colour is: a gradient's stops
    // and the outline of hollow letters against ground, then the highlight
    // behind the letters and a gradient background against the letters.
    function lookEffects(l, ground, ends) {
        var fill = textFill(l), inks = [l.color], bg = gradNorm(l.bgGrad);

        if (ground && (fill.kind === 'grad')) {
            l.grad.stops.forEach(function (s) { s.color = lookReadable(s.color, [ground], ends); });
            inks = l.grad.stops.map(function (s) { return s.color; });
        } else if (ground && (fill.kind === 'hollow') && l.outline && hexParse(l.outline.color)) {
            l.outline.color = lookReadable(l.outline.color, [ground], ends);
            inks = [l.outline.color];
        }

        (Array.isArray(l.marks) ? l.marks : []).forEach(function (m) {
            if (m && (m.kind !== 'underline') && hexParse(m.color)) {
                m.color = lookReadable(m.color, inks, ends);
            }
        });

        if (bg && hexParse(l.bg)) {
            l.bgGrad.stops.forEach(function (s) { s.color = lookReadable(s.color, inks, ends); });
        }
    }

    // The document with a look applied (a new document; doc is not
    // changed): its colours mapped to the palette (lookMap()), the canvas's
    // own colour to the ground where it shows through; a text that
    // falls under 4.5:1 against its ground takes the palette's darkest or
    // lightest colour, whichever stands out more, and its effects follow
    // (lookEffects()); the texts of the largest
    // size take the pair's heading font, the others its body font. A locked
    // layer stays as it is (lookTakes()).
    function lookApply(doc, look) {
        var out = clone(doc), map, swap, swapStops, pal, darkest, lightest, top = 0;

        look = lookNorm(look);

        if (!look || !out) {
            return out;
        }

        map = lookMap(doc, look);
        swap = function (c) {
            var hex = hexParse(c);

            return (hex && map.hasOwnProperty(hex)) ? map[hex] : c;
        };
        swapStops = function (grad) {
            if (grad && Array.isArray(grad.stops)) {
                grad.stops.forEach(function (s) {
                    if (s && s.color) {
                        s.color = swap(s.color);
                    }
                });
            }
        };
        pal = look.colors.slice().sort(function (a, b) { return lookLum(a) - lookLum(b); });
        darkest = pal[0];
        lightest = pal[pal.length - 1];

        if (out.artboard) {
            if (out.artboard.grad) {
                swapStops(out.artboard.grad);
            } else if (hexParse(out.artboard.background)) {
                out.artboard.background = swap(out.artboard.background);
            }

            if (lookShine(doc) > 0) {
                out.artboard.background = look.colors[0];
            }
        }

        out.layers = out.layers || [];
        out.layers.filter(lookTakes).forEach(function (l) {
            if (l.type === 'text') {
                top = Math.max(top, Number(l.size) || 0);
                l.color = swap(l.color);

                if (hexParse(l.bg)) {
                    l.bg = swap(l.bg);
                }

                lookTextColors(l).forEach(function (o) { o.color = swap(o.color); });
            } else {
                l.color = swap(l.color);
                swapStops(l.grad);
            }
        });

        out.layers.forEach(function (l, i) {
            var ground, font;

            if ((l.type !== 'text') || !lookTakes(l)) {
                return;
            }

            ground = lookGroundOf(out, i);

            if (ground && hexParse(l.color) && (lookContrast(l.color, ground) < LOOK_CONTRAST)) {
                l.color = (lookContrast(darkest, ground) >= lookContrast(lightest, ground)) ? darkest : lightest;
            }

            lookEffects(l, ground, [darkest, lightest]);
            font = ((Number(l.size) || 0) === top) ? look.head : look.body;
            l.font = 'g:' + font.family;
            l.weight = font.weight;
        });

        return out;
    }

    var LOOKS = {
        LOOKS_READY: LOOKS_READY, LOOK_CONTRAST: LOOK_CONTRAST, lookLum: lookLum, lookContrast: lookContrast, lookNorm: lookNorm,
        lookFromSite: lookFromSite, lookColors: lookColors, lookShine: lookShine, lookMap: lookMap, lookLeft: lookLeft, lookApply: lookApply
    };

    // ---- style: copy and paste a layer's look (pg_image_editor_style.js) ----

    // Two families of layers share a look: drawn layers, paths and elements
    // (shape), and texts (text). Each family's own fields, then the ones
    // both carry; a style passes only the shared ones across.
    var STYLE_SHAPE = ['color', 'stroke', 'ink', 'fill', 'grad', 'glass', 'dash', 'radius'];
    var STYLE_TEXT = ['font', 'size', 'weight', 'italic', 'spacing', 'lineHeight', 'color', 'grad', 'hollow', 'outline', 'echo', 'splice'];
    var STYLE_SHARED = ['color', 'grad', 'shadow', 'soft', 'innerLight', 'blend', 'texture', 'opacity'];

    function styleRound(n) {
        return Math.round(n * 1e6) / 1e6;
    }

    // An element placed from the Elements set: one path whose paint the
    // markup holds.
    function styleElement(l) {
        return !!l && (l.type === 'svg') && !!l.element && !!elementPaint(l.markup);
    }

    // The family of l: 'shape', 'text' or null (a picture, a sticker, an
    // icon, a frame, a video: they give and take no style).
    function styleFamily(l) {
        if (!l || (typeof l !== 'object')) {
            return null;
        }

        if (l.type === 'text') {
            return 'text';
        }

        return ((DRAW_KINDS.indexOf(l.type) >= 0) || (l.type === 'path') || styleElement(l)) ? 'shape' : null;
    }

    // A shadow scaled by k (a text's em to px and back).
    function styleShadow(s, k) {
        var n = shadowNorm(s);

        return n ? { color: n.color, blur: styleRound(n.blur * k), dx: styleRound(n.dx * k), dy: styleRound(n.dy * k) } : null;
    }

    // The look of layer l, never its text, its box or a picture: null for a
    // layer without one. { family, ... } with every field of its family; a
    // field it lacks is null (none). The shadow is kept in px, a text's em
    // times its size, so it passes between the families.
    function styleOf(l) {
        var family = styleFamily(l), out, size, paint;

        if (!family) {
            return null;
        }

        out = { family: family, shadow: null, blend: blendOf(l) || null, texture: textureNorm(l.texture) ? clone(l.texture) : null,
            soft: softOf(l) || null, innerLight: innerNorm(l.innerLight),
            opacity: (l.opacity === undefined) ? 1 : clamp(Number(l.opacity) || 0, 0, 1) };

        if (family === 'text') {
            size = Math.max(0.5, Number(l.size) || 1);
            out.shadow = styleShadow(l.shadow, size);
            STYLE_TEXT.forEach(function (k) {
                out[k] = (l[k] === undefined) ? null : clone(l[k]);
            });
            out.grad = gradNorm(l.grad) ? clone(l.grad) : null;
            out.hollow = (l.hollow === true) || null;

            return out;
        }

        out.shadow = styleShadow(l.shadow, 1);

        if (styleElement(l)) {
            paint = elementPaint(l.markup);
            out.color = paint.color;
            out.element = true;

            return out;
        }

        STYLE_SHAPE.forEach(function (k) {
            out[k] = (l[k] === undefined) ? null : clone(l[k]);
        });
        out.grad = ((l.fill === 'gradient') && gradNorm(l.grad)) ? clone(l.grad) : null;
        out.glass = ((l.fill === 'glass') && l.glass) ? clone(l.glass) : null;
        // Only a closed shape or path carries a fill; a line's is no word on
        // the target's.
        out.fill = isClosed(l) ? (l.fill || 'none') : undefined;
        out.radius = (['rect', 'bubble'].indexOf(l.type) >= 0) ? (Number(l.radius) || 0) : undefined;
        out.ink = (l.type === 'path') ? (l.ink || null) : undefined;

        return out;
    }

    function styleSet(l, k, v) {
        if ((v === null) || (v === undefined) || (v === false)) {
            delete l[k];
        } else {
            l[k] = clone(v);
        }
    }

    // A line's box again from its ends after its stroke changed: as thick
    // as the stroke and its head (the Draw tool's refit).
    function styleRefitLine(l) {
        var ends = lineEnds(l), b = lineBox(ends[0], ends[1], false, { kind: l.type, stroke: l.stroke, head: l.head });

        l.x = b.x;
        l.y = b.y;
        l.w = b.w;
        l.h = b.h;
        l.rot = b.rot;
        delete l.mirror;
    }

    // A copy of layer l with style laid on: its family's fields when the
    // families match, else only the shared ones (colour, gradient, shadow,
    // soft edge, inner light, blend, texture, opacity). The text, the box and a picture stay; a
    // field the target's kind cannot take is left as it is.
    function styleOnto(l, style) {
        var out = clone(l), family = styleFamily(l), same, size, closed, grad;

        if (!family || !style || (typeof style !== 'object') || ((style.family !== 'shape') && (style.family !== 'text'))) {
            return out;
        }

        same = (style.family === family);
        grad = style.grad && gradNorm(style.grad) ? style.grad : null;

        styleSet(out, 'blend', (BLEND_MODES.indexOf(style.blend) >= 0) ? style.blend : null);
        styleSet(out, 'texture', textureNorm(style.texture) ? style.texture : null);
        styleSet(out, 'soft', softOf(style) || null);
        styleSet(out, 'innerLight', innerNorm(style.innerLight));
        out.opacity = clamp((style.opacity === undefined || style.opacity === null) ? 1 : Number(style.opacity) || 0, 0, 1);

        if (family === 'text') {
            size = Math.max(0.5, Number(same && style.size ? style.size : out.size) || 1);

            if (same) {
                ['font', 'size', 'weight', 'italic', 'spacing', 'lineHeight', 'outline', 'echo', 'splice'].forEach(function (k) {
                    if (style[k] !== undefined) {
                        styleSet(out, k, style[k]);
                    }
                });
            }

            if (style.color) {
                out.color = style.color;
            }

            // One fill: the style's gradient, its hollow, else its colour.
            delete out.pic;
            styleSet(out, 'grad', grad);
            styleSet(out, 'hollow', same && (style.hollow === true) && !grad);
            out.shadow = styleShadow(style.shadow, 1 / size);

            if (out.shadow) {
                // An echo or a splice is one effect with the shadow: the
                // shadow passed across takes their place.
                if (!same) {
                    delete out.echo;
                    delete out.splice;
                }
            } else {
                delete out.shadow;
            }

            return out;
        }

        styleSet(out, 'shadow', styleShadow(style.shadow, 1));

        if (styleElement(out)) {
            if (style.color) {
                out.markup = elementRepaint(out.markup, style.color);
            }

            return out;
        }

        closed = isClosed(out);

        if (style.color) {
            out.color = style.color;
        }

        if (!same || style.element) {
            // Across the families (or from an element), a gradient is the
            // shared fill: a text's gradient fills a closed shape, and a
            // plain colour takes a gradient's place.
            if (grad && closed) {
                out.fill = 'gradient';
                out.grad = clone(grad);
                delete out.glass;
            } else if (out.fill === 'gradient') {
                out.fill = 'solid';
                delete out.grad;
            }

            return out;
        }

        // A line or an open path is its stroke: a filled shape's zero would
        // leave nothing of it to see.
        if ((typeof style.stroke === 'number') && (closed || (style.stroke > 0))) {
            out.stroke = style.stroke;

            if (LINE_KINDS.indexOf(out.type) >= 0) {
                styleRefitLine(out);
            }
        }

        styleSet(out, 'dash', (style.dash && (style.dash !== 'solid')) ? style.dash : null);

        if ((out.type === 'path') && (style.ink !== undefined)) {
            styleSet(out, 'ink', style.ink);
        }

        if (closed && (typeof style.fill === 'string')) {
            out.fill = style.fill;
            delete out.grad;
            delete out.glass;

            if (style.fill === 'gradient') {
                if (grad) {
                    out.grad = clone(grad);
                } else {
                    out.fill = 'solid';
                }
            } else if (style.fill === 'glass') {
                if ((GLASS_KINDS.indexOf(out.type) >= 0) && style.glass) {
                    out.glass = clone(style.glass);
                } else {
                    out.fill = 'solid';
                }
            }
        }

        if ((typeof style.radius === 'number') && (['rect', 'bubble'].indexOf(out.type) >= 0)) {
            out.radius = Math.round(clamp(style.radius, 0, maxRadius(out)) * 100) / 100;
        }

        return out;
    }

    // The eyedropper's colour: a pixel's red, green and blue as #rrggbb.
    function styleHex(r, g, b) {
        return '#' + [r, g, b].map(function (n) {
            var v = clamp(Math.round(Number(n) || 0), 0, 255);

            return (v < 16 ? '0' : '') + v.toString(16);
        }).join('');
    }

    var STYLE = { STYLE_SHARED: STYLE_SHARED, styleFamily: styleFamily, styleOf: styleOf, styleOnto: styleOnto, styleHex: styleHex };

    var api = {
        mul: mul, inv: inv, apply: apply, translate: translate, scale: scale, rotate: rotate, clamp: clamp, sizeLetters: sizeLetters,
        flipRot: flipRot, coverScale: coverScale, fitZoom: fitZoom, centred: centred, fitView: fitView, zoomAt: zoomAt,
        PROFILES: PROFILES, TOOLS: TOOLS, resolveTools: resolveTools, pictureTool: pictureTool,
        RAIL_GROUPS: RAIL_GROUPS, railGroup: railGroup, railItems: railItems, railItemOf: railItemOf, railOpen: railOpen,
        clone: clone, sameDocument: sameDocument, newDocument: newDocument, docSize: docSize, History: History,
        RATIOS: RATIOS, givenRatio: givenRatio, cropRatios: cropRatios, cropBox: cropBox, pictureMatrix: pictureMatrix, fitRatio: fitRatio, resizeCrop: resizeCrop,
        moveCrop: moveCrop, mapLayer: mapLayer, reorient: reorient, turnDocument: turnDocument, flipDocument: flipDocument,
        outputSize: outputSize, ADJUST: ADJUST, FILTERS: FILTERS, FILTER_NAMES: FILTER_NAMES, colorValues: colorValues,
        colorMatrix: colorMatrix, applyColor: applyColor, vignetteStops: vignetteStops, sharpenKernel: sharpenKernel,
        DUO_READY: DUO_READY, duoPair: duoPair, duoReady: duoReady,
        newId: newId, corners: corners, bounds: bounds, drawnBounds: drawnBounds, local: local, hitLayer: hitLayer, layersInBox: layersInBox, insideBox: insideBox, resizeBox: resizeBox, angleTo: angleTo,
        align: align, distribute: distribute, snapBox: snapBox, reorder: reorder, pressSelects: pressSelects,
        ownsKey: ownsKey, typesIn: typesIn, focusMatch: focusMatch, panelTitle: panelTitle, helpAnchor: helpAnchor
    };

    // A name taken twice would hide a function: the model refuses to load,
    // so the tests stop it.
    [DRAW, TEXT, STICKER, REDACT, VERSIONS, ARTBOARD, EXPORT, VECTOR, SVG, MOTION, KEYS, RECORD, FOLLOW, TRACKS, RENDER, ANIMSAVE, SVGMOTION, ACCESS, GFONTS, GLYPH, WARP, PUPPET, SCENES, PRESENT, OUTLINE, BUILDER, SELECTION, ACTIONS, MENU, VIDEO, SOUND, CLIP, MIX, UPLOAD, PHONE, GROUP, BLEND, CLIPMASK, ATTACH, DATA, SEND, SITECOLORS, TEXTSTYLES, ELEMENTS, TABLER, STARTS, RESIZE, FRAMES, UNSPLASH, OPENVERSE, ASSIST, PANEL, FILL, TEXTURE, SHADOW, LIGHT, GLASS, LOOKS, STYLE].forEach(function (part) {
        Object.keys(part).forEach(function (name) {
            if (api.hasOwnProperty(name)) {
                throw new Error('PgImageEditorModel: ' + name + ' is named twice');
            }

            api[name] = part[name];
        });
    });

    if ((typeof module === 'object') && module.exports) {
        module.exports = api;
    }

    if (root) {
        root.PgImageEditorModel = api;
    }
}((typeof window !== 'undefined') ? window : null));
