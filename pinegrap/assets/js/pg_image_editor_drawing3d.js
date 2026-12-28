/**
 * Pinegrap - Enterprise Website Platform
 *
 * Image editor: a 3D drawing as a picture layer. Its pixels are a free
 * photo's; the layer's field drawing3d keeps what they were made from:
 *
 *   { scene, kind, id, name, size, names, items, free, beside, want, change,
 *     turn }
 *
 * scene is the recipe's JSON text, kind the size shown (draft or final), id
 * the drawing shown, name its first thing's name by language, size its
 * picture's in pixels, names the things' words are laid on, items, free
 * and beside where its things and its empty sides are, want the id of a
 * full size still to come, change what a person changed in the recipe and is
 * not drawn yet (pg_image_editor_drawing3dhand.js), turn the thing drawn from
 * all sides, only where a person asked for it
 * (pg_image_editor_drawing3dturning.js). A draft is drawn at once; the full
 * size is ordered when the drawing is left (another layer chosen, the panel closed,
 * the canvas saved or exported) and takes the draft's place in the same
 * layer and the same undo step.
 *
 * The 3D mode of the rail's Photo item stands last: a ready thing searched
 * for and placed as such a drawing.
 *
 * The site is asked (actions drawing3d_order, drawing3d_read and
 * drawing3d_picture, includes/fn/drawing_3d_layer.php, and drawing3d_things,
 * includes/fn/drawing_3d_things.php), never the address.
 * While 3D is not offered (config().drawing3d) nothing here shows or asks
 * and a drawing is a picture layer like any other; what drops a recipe
 * holds all the same.
 *
 * The pure functions stand first and join the model (M). A part of
 * window.PgImageEditor bundled after Shadow's, so its part comes first in a
 * picture's panel (docs/memory/ui/image-editor-drawing-3d.md).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2026 Erdal Güral. All rights reserved.
 * @license     Proprietary, see license-editors.txt
 */

(function (X) {
    'use strict';

    var Editor = X.Editor, M = X.M, el = X.el;
    var t = function (key) { return X.t(key); };

    // ---- the model's part ----

    // The bytes all recipes of a document may take together, places
    // included: the document itself is kept up to 1 MB.
    var DRAWING3D_ROOM = 300 * 1024;

    // The layers of every scene of doc that satisfy test.
    function layersOf(doc, test) {
        var lists = [doc.layers || []], out = [];

        (Array.isArray(doc.scenes) ? doc.scenes : []).forEach(function (s) {
            if (s && Array.isArray(s.layers)) {
                lists.push(s.layers);
            }
        });
        lists.forEach(function (layers) {
            layers.forEach(function (l) {
                if (l && test(l)) {
                    out.push(l);
                }
            });
        });

        return out;
    }

    // A picture layer, or the frame a crop on the canvas made of one, that
    // keeps a recipe.
    function drawing3dOn(l) {
        return !!l && ((l.type === 'image') || (l.type === 'frame')) && !!l.src && !!l.drawing3d && (typeof l.drawing3d.scene === 'string') && !!l.drawing3d.id;
    }

    function drawing3dLayers(doc) {
        return layersOf(doc, drawing3dOn);
    }

    // The UTF-8 bytes of a field as the document keeps it.
    function weight(field) {
        return encodeURIComponent(JSON.stringify(field)).replace(/%[0-9A-F]{2}/g, 'x').length;
    }

    // Whether a drawing with this field may be added to doc.
    function drawing3dFits(doc, field) {
        return drawing3dLayers(doc).reduce(function (sum, l) { return sum + weight(l.drawing3d); }, weight(field)) <= DRAWING3D_ROOM;
    }

    // The page that is open, by its id; a document without pages is what its
    // first page becomes (M.sceneStart()).
    function pageOf(doc) {
        return doc.scene || 's1';
    }

    // fn(layer, key) for every layer of doc that satisfies test. Each page
    // counts its layers from the start, so key holds the page as well.
    function eachPlaced(doc, test, fn) {
        [{ id: pageOf(doc), layers: doc.layers || [] }].concat(Array.isArray(doc.scenes) ? doc.scenes : []).forEach(function (s) {
            if (s && Array.isArray(s.layers)) {
                s.layers.filter(function (l) { return !!l && test(l); }).forEach(function (l) { fn(l, s.id + ' ' + l.id); });
            }
        });
    }

    // The drawings of doc before a change, for drawing3dKeep(): at, by where
    // they stand, and pairs, every drawing with the pixels it had.
    function drawing3dSeen(doc) {
        var seen = { at: {}, pairs: {} };

        eachPlaced(doc, drawing3dOn, function (l, key) {
            seen.at[key] = { src: l.src, id: l.drawing3d.id };
            seen.pairs[l.drawing3d.id + ' ' + l.src] = true;
        });

        return seen;
    }

    // After a change: a layer whose pixels are no longer its drawing's
    // (another picture in its place, its background removed, a frame
    // emptied) lets its recipe go and is an ordinary picture. A copy keeps
    // it while the document has room for it.
    function drawing3dKeep(seen, doc) {
        var added = [];

        eachPlaced(doc, function (l) { return !!l.drawing3d; }, function (l, key) {
            var was = seen.at[key];

            // A page left alone by a deletion has another key, and its
            // drawing's pixels are among the pairs.
            if (!drawing3dOn(l) || (was && (was.id === l.drawing3d.id) && (was.src !== l.src) && !seen.pairs[was.id + ' ' + l.src])) {
                delete l.drawing3d;
            } else if (!was) {
                added.push(l);
            }
        });

        added.reverse().forEach(function (l) {
            var field = l.drawing3d;

            delete l.drawing3d;

            if (drawing3dFits(doc, field)) {
                l.drawing3d = field;
            }
        });
    }

    // A layer with a drawing's new pixels, no file of the site yet, and
    // their field; its place, turn and looks stay, and its turning object.
    function drawing3dLaid(l, made) {
        var turn = l.drawing3d && l.drawing3d.turn, loop = l.drawing3d && l.drawing3d.loop;

        l.src = made.src;
        l.drawing3d = M.clone(made.field);
        delete l.fileId;

        if (turn && !l.drawing3d.turn) {
            l.drawing3d.turn = turn;
        }

        // Its movements (pg_image_editor_drawing3dloop.js).
        if (loop) {
            l.drawing3d.loop = loop;
        }

        if (made.name) {
            l.fileName = made.name;
        }

        return l;
    }

    // What became of the full sizes, put into doc. ended: the draft's id
    // => { src, field, name } once drawn, or { want: id } while it is
    // awaited, '' when it will not come. How many layers changed.
    function drawing3dSettle(doc, ended) {
        var n = 0;

        drawing3dLayers(doc).forEach(function (l) {
            var d = l.drawing3d, e = ((d.kind !== 'final') && Object.prototype.hasOwnProperty.call(ended, d.id)) ? ended[d.id] : null;

            if (!e) {
                return;
            }

            if (e.src) {
                drawing3dLaid(l, e);

                // What is not drawn yet is still wanted of the full size.
                if (d.change) {
                    l.drawing3d.change = d.change;
                }

                // A loop of the draft is one of its full size.
                if (d.loop && (d.loop.of === d.id)) {
                    l.drawing3d.loop.of = l.drawing3d.id;
                }

                n++;
            } else if ((d.want || '') !== (e.want || '')) {
                if (e.want) {
                    d.want = e.want;
                } else {
                    delete d.want;
                }

                n++;
            }
        });

        return n;
    }

    // A drawing's name in the panel's language, else in English, else in
    // whatever language it has; '' without one.
    function drawing3dName(field, lang) {
        var names = (field && field.name && (typeof field.name === 'object')) ? field.name : {};
        var own = names[lang] || names[String(lang || '').split('-')[0]] || names.en || names[Object.keys(names)[0]];

        return (typeof own === 'string') ? own : '';
    }

    Object.assign(M, {
        DRAWING3D_ROOM: DRAWING3D_ROOM, drawing3dOn: drawing3dOn, drawing3dLayers: drawing3dLayers, drawing3dFits: drawing3dFits, drawing3dSeen: drawing3dSeen,
        drawing3dKeep: drawing3dKeep, drawing3dLaid: drawing3dLaid, drawing3dSettle: drawing3dSettle, drawing3dName: drawing3dName
    });

    // ---- words and pictures laid on a thing: the model's part ----
    //
    // A layer laid on a thing keeps on: { layer, item, n, fit }: the
    // drawing's layer (its att too), the thing, which of its places, and fit
    // true while it stands as it was fitted there. size, where one was asked
    // for, is the largest its letters may be; words are its words before
    // they were broken into lines. The functions here have PHP twins in
    // includes/fn/drawing_3d_layer.php, held by
    // tests/drawing_3d_words_test.php.

    function r2(n) {
        return Math.round(n * 100) / 100;
    }

    function byId(layers) {
        var out = {};

        (layers || []).forEach(function (l) { out[l.id] = l; });

        return out;
    }

    // Layer l's tie; null without a well formed one.
    function onOf(l) {
        var on = l ? l.on : null;

        return (on && (typeof on === 'object') && (typeof on.layer === 'string') && (typeof on.item === 'string')) ? on : null;
    }

    // Place n of a thing as the answer names it; null for none.
    function writeOf(l, item, n) {
        var items = drawing3dOn(l) ? l.drawing3d.items : null, thing = (items && Object.prototype.hasOwnProperty.call(items, item)) ? items[item] : null;
        var w = (thing && Array.isArray(thing.write)) ? thing.write[Number(n) || 0] : null;

        return (w && Array.isArray(w.middle) && isFinite(w.middle[0]) && isFinite(w.middle[1]) && (w.width > 0) && (w.height > 0)) ? w : null;
    }

    // Where place n of a thing stands on the canvas: a layer's box (x, y, w,
    // h, turned by rot round its middle) with its ground and ink. Its
    // percents are the picture's, its angle is in the picture's own pixels
    // (drawing3d.size), so a stretched drawing slants the face: the largest
    // upright box inside it is taken. Mirrored with a mirrored picture,
    // whose words still read; a frame draws its picture unmirrored. A crop
    // leaves the part inside it, unless whole asks for all. Null when there
    // is no such place or the crop cut it away.
    function drawing3dPlace(l, item, n, whole) {
        var write = writeOf(l, item, n), pic = !write ? null : ((l.type === 'frame') ? (M.deviceKind(l) ? null : M.frameFit(l)) : l);

        if (!pic || !(pic.w > 0) || !(pic.h > 0)) {
            return null;
        }

        var size = Array.isArray(l.drawing3d.size) && (l.drawing3d.size[0] > 0) && (l.drawing3d.size[1] > 0) ? l.drawing3d.size : [pic.w, pic.h];
        var kx = pic.w / size[0], ky = pic.h / size[1], flip = l.mirror && (l.type === 'image');
        var a = (flip ? -1 : 1) * (Number(write.angle) || 0) * Math.PI / 180, wide = write.width / 100 * size[0], high = write.height / 100 * size[1];
        var ux = wide * Math.cos(a) * kx, uy = wide * Math.sin(a) * ky, vx = -high * Math.sin(a) * kx, vy = high * Math.cos(a) * ky;
        var w = Math.hypot(ux, uy), h = Math.abs(ux * vy - uy * vx) / w, slant = Math.abs(ux * vx + uy * vy) / w, part = (slant > 0) ? Math.min(1, w / (2 * slant)) : 1;
        var cx = pic.x + pic.w * (flip ? 100 - write.middle[0] : write.middle[0]) / 100, cy = pic.y + pic.h * write.middle[1] / 100;
        var cos = ux / w, sin = uy / w, turn = Math.atan2(uy, ux) * 180 / Math.PI, gone = false, p, q;

        w -= part * slant;
        h *= part;
        p = [-w / 2, w / 2];
        q = [-h / 2, h / 2];

        // Each edge of the crop takes from the side that loses the least.
        ((whole || (l.type !== 'frame')) ? [] : [[-1, 0, -l.x], [1, 0, l.x + l.w], [0, -1, -l.y], [0, 1, l.y + l.h]]).forEach(function (e) {
            var nu = e[0] * cos + e[1] * sin, nv = e[1] * cos - e[0] * sin;
            var over = cx * e[0] + cy * e[1] + Math.max(p[0] * nu, p[1] * nu) + Math.max(q[0] * nv, q[1] * nv) - e[2];
            var du = (Math.abs(nu) > 1e-9) ? over / Math.abs(nu) : Infinity, dv = (Math.abs(nv) > 1e-9) ? over / Math.abs(nv) : Infinity;

            if (gone || (over <= 1e-6)) {
                return;
            }

            if (du * (q[1] - q[0]) <= dv * (p[1] - p[0])) {
                p[(nu > 0) ? 1 : 0] -= (nu > 0) ? du : -du;
            } else {
                q[(nv > 0) ? 1 : 0] -= (nv > 0) ? dv : -dv;
            }

            gone = (p[1] - p[0] < 0.1 * w) || (q[1] - q[0] < 0.1 * h);
        });

        if (gone) {
            return null;
        }

        var mx = (p[0] + p[1]) / 2, my = (q[0] + q[1]) / 2, rot = Number(l.rot) || 0, b = rot * Math.PI / 180;
        var dx = cx + mx * cos - my * sin - (l.x + l.w / 2), dy = cy + mx * sin + my * cos - (l.y + l.h / 2);
        var x = l.x + l.w / 2 + dx * Math.cos(b) - dy * Math.sin(b), y = l.y + l.h / 2 + dx * Math.sin(b) + dy * Math.cos(b);

        w = p[1] - p[0];
        h = q[1] - q[0];

        return { x: x - w / 2, y: y - h / 2, w: w, h: h, rot: r2(wrapTurn(turn + rot)), ground: String(write.ground || ''), ink: String(write.ink || '') };
    }

    // An angle between -180 and 180.
    function wrapTurn(d) {
        return d - 360 * Math.floor((d + 180) / 360);
    }

    // A text's words before they were broken into lines: its own while they
    // are still those, else the text as it is.
    function drawing3dWords(l) {
        var text = String(l.text || ''), on = onOf(l), bare = function (s) { return s.replace(/\s+/g, ''); };

        return (on && (typeof on.words === 'string') && (bare(on.words) === bare(text))) ? on.words : text;
    }

    // Highlight marks of text from as marks of to, the same letters broken
    // otherwise: each edge keeps the letters before it.
    function marksOver(marks, from, to) {
        var count = function (at) { return Array.from(from).slice(0, at).filter(function (c) { return /\S/.test(c); }).length; }, list = Array.from(to);
        var place = function (n, end) {
            var seen = 0, i;

            for (i = 0; i < list.length; i++) {
                if (end && (seen === n)) {
                    return i;
                }

                if (/\S/.test(list[i]) && (seen++ === n) && !end) {
                    return i;
                }
            }

            return list.length;
        };

        return marks.map(function (m) { return Object.assign({}, m, { from: place(count(m.from), false), to: place(count(m.to), true) }); });
    }

    // Layer l fitted into place p, changed in place: a text in the lines
    // that give the largest letters, none larger than on.size, in the
    // middle; anything else whole at its own shape. layout: a text layer =>
    // its laid out w, h; hint: what an empty text is measured by. False,
    // and nothing changed, when it cannot be laid out.
    function drawing3dLay(l, p, layout, hint) {
        var on = onOf(l), w = l.w, h = l.h, words, probe, box, size, share, i;

        if (l.type === 'text') {
            words = drawing3dWords(l);
            probe = Object.assign({}, l, { text: words.trim() ? words : String(hint || ''), size: 2 * p.h });

            if (on && (on.size > 0)) {
                probe.size = Math.min(probe.size, on.size);
            }

            box = layout ? layout(probe) : null;

            if (!box || !(box.w > 0) || !(box.h > 0)) {
                return false;
            }

            box = words.trim() ? M.languageWrapped(probe, box, layout, p.w, p.h) : box;
            size = probe.size;

            // The letters' widths are not quite in step with their size.
            for (i = 0; i < 6; i++) {
                share = Math.min(1, p.w / box.w, p.h / box.h);

                if (share > 1 - 1e-6) {
                    break;
                }

                size = probe.size = Math.max(0.5, Math.floor(size * share * 100) / 100);
                box = layout(probe);
            }

            if (words.trim() && (probe.text !== l.text)) {
                if (Array.isArray(l.marks)) {
                    l.marks = marksOver(l.marks, String(l.text || ''), probe.text);
                }

                l.text = probe.text;
            }

            l.size = size;
            w = box.w;
            h = box.h;
        } else if (!(w > 0) || !(h > 0)) {
            return false;
        } else {
            share = Math.min(p.w / w, p.h / h);
            w = r2(w * share);
            h = r2(h * share);
        }

        l.w = w;
        l.h = h;
        l.x = r2(p.x + (p.w - w) / 2);
        l.y = r2(p.y + (p.h - h) / 2);
        l.rot = p.rot;

        if (on) {
            on.fit = true;
            delete on.words;

            if ((l.type === 'text') && words.trim() && (words !== l.text)) {
                on.words = words;
            }
        }

        return true;
    }

    // Layer l moved by hand: from now on it goes along with its place.
    function loosen(l) {
        l.on.fit = false;
        delete l.on.words;
    }

    // How place p became q: both middles, the size and the turn.
    function placeMove(p, q) {
        return { from: [p.x + p.w / 2, p.y + p.h / 2], to: [q.x + q.w / 2, q.y + q.h / 2], s: Math.sqrt(q.w * q.h / (p.w * p.h)), r: q.rot - p.rot };
    }

    function placeSame(p, q) {
        return ['x', 'y', 'w', 'h', 'rot'].every(function (k) { return Math.abs(p[k] - q[k]) < 1e-6; });
    }

    // Point x, y carried by move m.
    function placePoint(m, x, y) {
        var a = m.r * Math.PI / 180, dx = x - m.from[0], dy = y - m.from[1];

        return [m.to[0] + m.s * (dx * Math.cos(a) - dy * Math.sin(a)), m.to[1] + m.s * (dx * Math.sin(a) + dy * Math.cos(a))];
    }

    // The box, turn and letters layer was carried by move m has.
    function placeCarried(was, m) {
        var c = placePoint(m, was.x + was.w / 2, was.y + was.h / 2), w = was.w * m.s, h = was.h * m.s;
        var out = { x: r2(c[0] - w / 2), y: r2(c[1] - h / 2), w: r2(w), h: r2(h), rot: r2(wrapTurn((Number(was.rot) || 0) + m.r)) };

        if (was.type === 'text') {
            out.size = Math.max(0.5, r2((Number(was.size) || 1) * m.s));
        }

        return out;
    }

    // A text's boxes corrected by hand for a language go along too.
    function placeCorrections(l, was, m) {
        Object.keys(((l.type === 'text') && l.corrections) || {}).forEach(function (code) {
            var fix = M.languageCorrection(was, code), h, c;

            if (fix) {
                h = was.h * fix.size / (Number(was.size) || 1);
                c = placePoint(m, fix.x + fix.w / 2, fix.y + h / 2);
                l.corrections[code] = { x: r2(c[0] - fix.w * m.s / 2), y: r2(c[1] - h * m.s / 2), w: r2(fix.w * m.s), size: Math.max(0.5, r2(fix.size * m.s)) };
            }
        });
    }

    // Whether layer l stands as box b says, its middle and sides within off
    // pixels, its letters and its turn as nearly.
    function standsAs(l, b, off) {
        return ((l.type === 'text') ? (Math.abs(l.size - b.size) <= off * 0.02 * b.size) : ((Math.abs(l.w - b.w) <= off) && (Math.abs(l.h - b.h) <= off)))
            && (Math.abs(l.x + l.w / 2 - b.x - b.w / 2) <= off) && (Math.abs(l.y + l.h / 2 - b.y - b.h / 2) <= off) && (Math.abs(wrapTurn((Number(l.rot) || 0) - (Number(b.rot) || 0))) <= off * 0.1);
    }

    // What a text's fit depends on beside its place.
    function letters(l) {
        return JSON.stringify([drawing3dWords(l)].concat(['font', 'weight', 'italic', 'spacing', 'lineHeight', 'align', 'pad', 'arc'].map(function (k) { return l[k] || 0; }), [!!l.bg]));
    }

    // After a change from the layers was to layers (one scene's, changed in
    // place): each layer on a thing fitted anew where its place, its words
    // or its letters changed, carried with its place when it was moved,
    // turned or sized by hand, and let go where it stands when the thing,
    // its place or the tie is gone. o: layout and hint as for
    // drawing3dLay(); typing, the id of the text being typed; whole, the
    // change moved every layer itself (a turned photo, another board size);
    // plain, no text is fitted (3D is not offered), all are carried.
    function drawing3dKeepWords(was, layers, o) {
        var old = byId(was), now = byId(layers);

        layers.forEach(function (l) {
            var on = onOf(l), before = old[l.id], tie = onOf(before), p, q, seen, shown, m, carried;

            if (!l.on) {
                return;
            }

            // A copy made with its drawing stands on that one's copy.
            if (on && !before && (l.att !== on.layer) && writeOf(now[l.att], on.item, on.n)) {
                on.layer = l.att;
            }

            q = (on && (l.att === on.layer)) ? drawing3dPlace(now[on.layer], on.item, on.n, true) : null;

            if (!q) {
                delete l.on;

                return;
            }

            shown = drawing3dPlace(now[on.layer], on.item, on.n);
            p = (tie && (tie.layer === on.layer) && (tie.item === on.item) && ((tie.n || 0) === (on.n || 0))) ? drawing3dPlace(old[tie.layer], tie.item, tie.n, true) : null;

            if (!p) {
                // New here: fitted when it is being typed or an old layer was
                // tied just now; a copy that stands beside its place is moved.
                if (on.fit && shown && !o.plain && (before || (o.typing === l.id))) {
                    drawing3dLay(l, shown, o.layout, o.hint);
                } else if (on.fit && shown && ((Math.abs(l.x + l.w / 2 - shown.x - shown.w / 2) > 0.5) || (Math.abs(l.y + l.h / 2 - shown.y - shown.h / 2) > 0.5))) {
                    loosen(l);
                }

                return;
            }

            m = placeMove(p, q);
            carried = placeCarried(before, m);

            if (!o.whole && !standsAs(l, before, 1e-6) && (placeSame(p, q) || !standsAs(l, carried, 0.5))) {
                loosen(l);

                return;
            }

            if (!placeSame(p, q)) {
                placeCorrections(l, before, m);
            }

            if ((l.type === 'text') && p.ink && (p.ink !== q.ink) && (String(l.color || '').toLowerCase() === p.ink.toLowerCase()) && /^#[0-9a-f]{6}$/i.test(q.ink)) {
                l.color = q.ink;
            }

            seen = drawing3dPlace(old[tie.layer], tie.item, tie.n);

            // The same room elsewhere: the same letters, only moved.
            if (on.fit && shown && !o.plain && (!seen || (Math.abs(seen.w - shown.w) > 1e-6) || (Math.abs(seen.h - shown.h) > 1e-6) || (letters(l) !== letters(before)) || (l.text !== before.text))
                && drawing3dLay(l, shown, o.layout, o.hint)) {
                return;
            }

            if (!placeSame(p, q)) {
                Object.assign(l, (on.fit && shown && seen) ? placeCarried(before, placeMove(seen, shown)) : carried);
            }
        });
    }

    // The room of a translated text on a thing, in its own turned frame
    // (M.languageRoom()): its place. A text moved by hand inside it takes
    // the place too, turned otherwise its own box; one that left it is read
    // as any text. tight: smaller than its floor rather than past the room.
    function drawing3dRoom(layers, l) {
        var on = onOf(l), p = (on && (l.att === on.layer)) ? drawing3dPlace(byId(layers)[on.layer], on.item, on.n) : null, a, dx, dy, x, y;

        if (!p) {
            return null;
        }

        if (!M.corners(l).every(function (c) { return M.insideBox(p, c[0], c[1], -0.5); })) {
            return null;
        }

        if (Math.abs(wrapTurn((Number(l.rot) || 0) - p.rot)) > 0.05) {
            return { x: l.x, y: l.y, w: l.w, h: l.h, tight: true };
        }

        a = p.rot * Math.PI / 180;
        dx = p.x + p.w / 2 - l.x - l.w / 2;
        dy = p.y + p.h / 2 - l.y - l.h / 2;
        x = l.x + l.w / 2 + dx * Math.cos(a) + dy * Math.sin(a);
        y = l.y + l.h / 2 - dx * Math.sin(a) + dy * Math.cos(a);

        return { x: r2(x - p.w / 2), y: r2(y - p.h / 2), w: r2(p.w), h: r2(p.h), tight: true };
    }

    // The places of a drawing words fit on now, in the answer's order:
    // [{ item, n, name }]; things of one name are numbered.
    function drawing3dPlaces(l, lang) {
        var out = [], names = (l.drawing3d && l.drawing3d.names) || {}, items = (l.drawing3d && l.drawing3d.items) || {}, many = {};

        Object.keys(items).forEach(function (item) {
            ((items[item] && Array.isArray(items[item].write)) ? items[item].write : []).forEach(function (w, n) {
                if (drawing3dPlace(l, item, n)) {
                    out.push({ item: item, n: n, name: drawing3dName({ name: names[item] }, lang) || item });
                }
            });
        });
        out.forEach(function (p) { many[p.name] = (many[p.name] || 0) + 1; });
        out.filter(function (p) { return many[p.name] > 1; }).reduce(function (count, p) {
            count[p.name] = (count[p.name] || 0) + 1;
            p.name += ' ' + count[p.name];

            return count;
        }, {});

        return out;
    }

    Object.assign(M, {
        drawing3dPlace: drawing3dPlace, drawing3dPlaces: drawing3dPlaces, drawing3dWords: drawing3dWords, drawing3dLay: drawing3dLay, drawing3dKeepWords: drawing3dKeepWords, drawing3dRoom: drawing3dRoom
    });

    // ---- asking the site ----

    // The most a save waits for full sizes, how long a drawing is asked
    // after at all, and the longest pause before the address is asked again
    // (ms).
    var HOLD = 20000;
    var PATIENCE = 600000;
    var PAUSE = 3600000;

    X.icons.drawing3d = 'M12 3l7.8 4.4v9.2L12 21l-7.8-4.4V7.4zM4.2 7.4L12 11.8l7.8-4.4M12 11.8V21';

    function pause(ms) {
        return new Promise(function (resolve) { setTimeout(resolve, ms); });
    }

    // One action: a promise of how the drawing stands
    // (pg_drawing_3d_told()), never rejected.
    function ask(body) {
        return X.post(body).then(function (r) {
            return r.json();
        }).then(function (answer) {
            if (!answer || (answer.status !== 'success') || !answer.drawing) {
                throw new Error('refused');
            }

            return answer.drawing;
        }).catch(function () {
            return { id: '', state: 'away', wait: 0, message: t('drawing3dAway'), details: '' };
        });
    }

    // Asked again until it has ended; first(d) hears the first answer.
    function follow(self, body, first) {
        var until = Date.now() + PATIENCE, step = function (d) {
            var asked = Date.now();

            if ((d.state !== 'running') || self.finished) {
                return d;
            }

            if (asked > until) {
                return { id: d.id, state: 'away', wait: 0, message: t('drawing3dAway'), details: '' };
            }

            // The site waits for the end itself; an answer that comes at
            // once is not asked for again at once.
            return ask({ action: 'drawing3d_read', id: d.id }).then(function (next) {
                return ((next.state === 'running') && (Date.now() - asked < 1000)) ? pause(1000).then(function () { return next; }) : next;
            }).then(step);
        };

        return ask(body).then(function (d) {
            if (first) {
                first(d);
            }

            return step(d);
        });
    }

    // A finished drawing's pixels as the canvas keeps a photo's: a promise
    // of { src, field, name }, the picture loaded.
    function pixels(self, d) {
        return X.post({ action: 'drawing3d_picture', id: d.id }).then(function (r) {
            if (!r.ok || !/^image\//.test(r.headers.get('Content-Type') || '')) {
                throw new Error('refused');
            }

            return r.blob();
        }).then(function (blob) {
            return self.readPicture(blob);
        }).then(function (pic) {
            return self.picture(pic.src).then(function () {
                return { src: pic.src, field: d.field, name: drawing3dName(d.field, self.drawing3dLang()) };
            });
        });
    }

    Editor.prototype.drawing3dLang = function () {
        return (X.config().drawing3d || {}).lang || 'en';
    };

    // Whether 3D is offered here: the site says so and nothing has said
    // since that the licence no longer has it.
    Editor.prototype.drawing3dOffered = function () {
        return !!X.config().drawing3d && !!this.drawing3d && !this.drawing3d.off;
    };

    // What the parts bundled after this one ask the site with.
    X.drawing3d = { ask: ask, follow: follow, pixels: pixels, pause: pause, HOLD: HOLD, PAUSE: PAUSE };

    // The draft layer l waits for, or how its last one ended; null for none.
    Editor.prototype.drawing3dJob = function (l) {
        return this.drawing3d.drafts[l.id] || null;
    };

    // ---- the full size ----

    // The full size of layer l's draft, ordered once: a promise that is
    // over when it is drawn, refused or must wait. again asks once more for
    // one that failed.
    Editor.prototype.drawing3dFinal = function (l, again) {
        var self = this, st = this.drawing3d, from = l.drawing3d.id, job = st.jobs[from];

        // A changed drawing is drawn as a draft first.
        if (!this.drawing3dOffered() || (l.drawing3d.kind === 'final') || l.drawing3d.change) {
            return Promise.resolve();
        }

        if (job && (!again || (job.state === 'running'))) {
            return job.promise;
        }

        job = st.jobs[from] = { state: 'running', message: '', details: '' };
        job.promise = follow(this, { action: 'drawing3d_order', kind: 'final', scene: l.drawing3d.scene }, function (d) {
            // Its id stands in the document from the order on: a canvas
            // saved meanwhile asks for it when it is opened again.
            if (d.id && (d.state !== 'refused') && (d.state !== 'failed') && (d.state !== 'off')) {
                st.ended[from] = { want: d.id };
                self.drawing3dShow();
            }
        }).then(function (d) {
            if (d.state !== 'done') {
                return d;
            }

            return pixels(self, d).then(function (made) {
                st.ended[from] = made;

                return d;
            }, function () {
                return { id: d.id, state: 'failed', wait: 0, message: t('drawing3dFailed'), details: '' };
            });
        }).then(function (d) {
            job.state = d.state;
            job.message = d.message || '';
            job.details = d.details || '';

            if (d.state === 'off') {
                st.off = true;
            } else if ((d.state === 'refused') || (d.state === 'failed')) {
                st.ended[from] = { want: '' };
            } else if (((d.state === 'away') || (d.state === 'busy')) && (d.wait > 0)) {
                // Asked again once the address may be.
                pause(Math.min(d.wait * 1000, PAUSE)).then(function () {
                    var now = drawing3dLayers(self.doc).filter(function (o) { return o.drawing3d.id === from; })[0];

                    if (!self.finished && now && (st.jobs[from] === job)) {
                        self.drawing3dFinal(now, true);
                    }
                });
            }

            self.drawing3dShow();
        });
        this.drawing3dShow();

        return job.promise;
    };

    // ---- a draft ----

    // Layer id drawn anew as a draft: o.scene (the recipe, else the
    // layer's own), o.change (what changes in it), o.key (the undo step's).
    // What stood there stays, faded, until the draft takes its place as one
    // undo step. A promise of whether it was drawn; a later draft of the
    // layer makes an earlier one count for nothing.
    Editor.prototype.drawing3dDraw = function (id, o) {
        var self = this, st = this.drawing3d, l = this.layer(id), body, job, change;

        o = o || {};

        if (!this.drawing3dOffered() || !drawing3dOn(l)) {
            return Promise.resolve(false);
        }

        body = { action: 'drawing3d_order', kind: 'draft', scene: o.scene || l.drawing3d.scene };

        // What was changed by hand and is not drawn yet goes with it.
        change = (l.drawing3d.change && !o.scene) ? M.drawing3dJoined(l.drawing3d.change, o.change) : o.change;

        if (change) {
            body.change = change;
        }

        job = st.drafts[id] = { state: 'running', message: '', details: '', redo: o };
        job.promise = follow(this, body).then(function (d) {
            return (d.state === 'done') ? pixels(self, d).then(function (made) { return { state: 'done', made: made }; }, function () {
                return { state: 'failed', message: t('drawing3dFailed') };
            }) : d;
        }).then(function (d) {
            return self.drawing3dFree().then(function () { return d; });
        }).then(function (d) {
            if (self.finished || (st.drafts[id] !== job)) {
                return false;
            }

            if ((d.state !== 'done') || !self.layer(id)) {
                job.state = d.state;
                job.message = d.message || '';
                job.details = d.details || '';
                st.off = st.off || (d.state === 'off');
                self.drawing3dShow();

                return false;
            }

            delete st.drafts[id];
            self.change(function (doc) {
                drawing3dLaid(X.find(doc, id), d.made);
            }, o.key);

            // Drawn while another layer was at hand: it has been left.
            if (!st.shown || (st.shown.id !== id)) {
                self.drawing3dLeave(X.find(self.doc, id));
            }

            return true;
        });
        this.drawing3dShow();

        return job.promise;
    };

    // The drawing of layer l, on whichever page, is left: its full size is
    // ordered, unless a draft is still being drawn for it or its last try
    // ended without one.
    Editor.prototype.drawing3dLeave = function (l) {
        var draft = drawing3dOn(l) ? this.drawing3dJob(l) : null;

        if (drawing3dOn(l) && !(draft && (draft.state === 'running'))) {
            this.drawing3dFinal(l);
        }
    };

    // "Draw again" after a failure: the draft that failed, else the full
    // size.
    Editor.prototype.drawing3dAgain = function (l) {
        var draft = this.drawing3d.drafts[l.id];

        if (draft) {
            this.drawing3dDraw(l.id, draft.redo);
        } else {
            this.drawing3dFinal(l, true);
        }
    };

    // ---- the document while a save runs ----

    // A save sends the document and then points its pictures at the files
    // it became, so nothing is laid into it meanwhile. A promise of the
    // moment it is free.
    Editor.prototype.drawing3dFree = function () {
        var st = this.drawing3d;

        return (!this.saving || st.holding) ? Promise.resolve() : new Promise(function (resolve) { st.waiting.push(resolve); });
    };

    var setSaving = Editor.prototype.setSaving;

    Editor.prototype.setSaving = function (on) {
        setSaving.apply(this, arguments);

        if (!on && this.drawing3d) {
            this.drawing3dApply();
            this.drawing3d.waiting.splice(0).forEach(function (go) { go(); });
        }
    };

    // What became of the full sizes, into the document. No undo step: every
    // redraw does it, so an undo that brings a draft back shows its full
    // size.
    Editor.prototype.drawing3dApply = function () {
        var st = this.drawing3d;

        if (this.ready && (!this.saving || st.holding) && drawing3dSettle(this.doc, st.ended)) {
            this.layersDirty = true;
            this.settleDirty();
        }
    };

    // The stage, and the panel where a drawing's state shows in it.
    Editor.prototype.drawing3dShow = function () {
        if (this.finished || !this.ready) {
            return;
        }

        this.drawing3dApply();

        if (this.layersOpen || this.selected().some(drawing3dOn)) {
            this.render();
        } else {
            this.renderView();
        }
    };

    // Before a save or an export: the drafts still being drawn, then every
    // draft's full size, for at most HOLD; null when there is nothing to
    // wait for. Afterwards a draft goes as it is and keeps its want.
    Editor.prototype.drawing3dHold = function () {
        var self = this, st = this.drawing3d, drafts, open;

        if (!this.drawing3dOffered()) {
            return null;
        }

        drafts = Object.keys(st.drafts).map(function (id) { return st.drafts[id]; }).filter(function (job) { return job.state === 'running'; });
        open = function () {
            return drawing3dLayers(self.doc).filter(function (l) {
                var job = st.jobs[l.drawing3d.id];

                return (l.drawing3d.kind !== 'final') && !l.drawing3d.change && (!job || (job.state === 'running'));
            });
        };

        if (!drafts.length && !open().length) {
            return null;
        }

        return Promise.race([pause(HOLD), Promise.all(drafts.map(function (job) { return job.promise; })).then(function () {
            return Promise.all(open().map(function (l) { return self.drawing3dFinal(l); }));
        })]);
    };

    ['save', 'saveToFiles', 'sendTo', 'downloadCanvas', 'startAnimation'].forEach(function (name) {
        var own = Editor.prototype[name];

        if (!own) {
            return;
        }

        Editor.prototype[name] = function () {
            var self = this, args = arguments, st = this.drawing3d, hold = (st && this.ready && !this.saving) ? this.drawing3dHold() : null;

            if (!hold) {
                return own.apply(this, args);
            }

            st.holding = true;
            this.hideMessage();
            this.setSaving(true);
            this.labelSave(t('drawing3dFinal'), t('drawing3dFinal'));
            hold.then(function () {
                if (self.finished) {
                    return;
                }

                self.setSaving(false);
                st.holding = false;

                // Save animation's dialog may have been closed meanwhile.
                if ((name !== 'startAnimation') || self.animBox) {
                    own.apply(self, args);
                }
            });
        };
    });

    // ---- what keeps a recipe ----

    var change = Editor.prototype.change;

    Editor.prototype.change = function (mutate, key, viewOnly) {
        return change.call(this, function (doc) {
            var seen = drawing3dSeen(doc);

            mutate(doc);
            drawing3dKeep(seen, doc);
        }, key, viewOnly);
    };

    // ---- the stage ----

    // Before the layers are drawn: a layer brought back from an older copy
    // (an undo, a paste) takes the full size it has had since. On the first
    // redraw the full sizes the document still waits for are asked for.
    // Then whether a drawing was left: another layer chosen, or its panel
    // closed.
    Editor.views.unshift(function () {
        var self = this, st = this.drawing3d, picked, open, was;

        if (!st || !this.ready) {
            return;
        }

        this.drawing3dApply();

        if (!this.drawing3dOffered()) {
            return;
        }

        if (!st.started) {
            st.started = true;
            drawing3dLayers(this.doc).filter(function (l) { return !!l.drawing3d.want; }).forEach(function (l) {
                pause(0).then(function () { self.drawing3dFinal(l); });
            });
        }

        picked = (((this.tool === 'select') || (this.tool === 'drawing3d')) && !this.layersOpen) ? this.selected() : [];
        open = ((picked.length === 1) && drawing3dOn(picked[0])) ? picked[0].id : '';
        was = st.shown;
        st.shown = open ? { id: open, page: pageOf(this.doc), sheet: !!this.sheetOpen } : null;

        if (was && ((was.id !== open) || (was.page !== pageOf(this.doc)) || (was.sheet && !this.sheetOpen))) {
            pause(0).then(function () {
                if (!self.finished) {
                    eachPlaced(self.doc, drawing3dOn, function (l, key) {
                        if (key === was.page + ' ' + was.id) {
                            self.drawing3dLeave(l);
                        }
                    });
                }
            });
        }
    });

    // A layer whose draft is awaited stands faded under a small spinner.
    Editor.views.push(function () {
        var self = this, st = this.drawing3d, v = this.view, vr;

        if (!st || !this.stage || !this.ready) {
            return;
        }

        if (st.spins && st.spins.parentNode) {
            st.spins.parentNode.removeChild(st.spins);
        }

        st.spins = null;

        if (this.cropping()) {
            return;
        }

        vr = this.viewRect();
        this.doc.layers.filter(drawing3dOn).forEach(function (l) {
            var job = self.drawing3dJob(l), g = (self.layerGroups || {})[l.id], on = !!job && !l.hidden && (job.state === 'running');

            if (g) {
                g.classList.toggle('pgie-d3wait', on);
            }

            if (on) {
                st.spins = st.spins || self.stage.appendChild(el('div', { class: 'pgie-d3spins', role: 'status', 'aria-label': t('drawing3dDrawing') }));
                st.spins.appendChild(el('span', { class: 'pgie-d3spin', style: 'left: ' + (v.x + (l.x + l.w / 2 - vr.x) * v.k) + 'px; top: ' + (v.y + (l.y + l.h / 2 - vr.y) * v.k) + 'px' }, [
                    el('span', { class: 'pgie-followspin' })
                ]));
            }
        });
    });

    // ---- the layers list ----

    // Its row: the box, and the drawing's name.
    var layerIcon = Editor.prototype.layerIcon;

    Editor.prototype.layerIcon = function (l) {
        return (drawing3dOn(l) && this.drawing3dOffered()) ? 'drawing3d' : layerIcon.apply(this, arguments);
    };

    // ---- words and pictures laid on a thing: the editor's part ----

    // How the change being made fits words; without one, as in a test, by
    // no layout at all: everything is carried.
    var acting = {};

    // The model's attachment after a change: a layer on a thing goes with
    // its place, never with the drawing's box, and its own followers with
    // it.
    var attachKeep = M.attachKeep;

    M.attachKeep = function (before, doc, fit) {
        var layers = (doc && doc.layers) || [], tied = {};

        if (before && before.layers && (before.scene === doc.scene) && layers.some(function (l) { return !!l.on; })) {
            drawing3dKeepWords(before.layers, layers, acting);
            layers.forEach(function (l) {
                if (l.on) {
                    tied[l.id] = l.att;
                    l.att = '';
                }
            });
        }

        attachKeep(before, doc, fit);
        doc.layers.forEach(function (l) {
            if (tied[l.id]) {
                l.att = tied[l.id];
            }
        });

        return doc;
    };

    // The same layers at another board size, every scene's.
    var resizeDoc = M.resizeDoc;

    M.resizeDoc = function (doc) {
        var made = resizeDoc.apply(this, arguments), closed = byId(doc.scenes), o = { whole: true, layout: Editor.prototype.textLayout, plain: !X.config().drawing3d };

        drawing3dKeepWords(doc.layers, made.doc.layers, o);
        (made.doc.scenes || []).forEach(function (s) {
            if (Array.isArray(s.layers) && closed[s.id]) {
                drawing3dKeepWords(closed[s.id].layers, s.layers, o);
            }
        });

        return made;
    };

    Editor.prototype.drawing3dActing = function (more) {
        return Object.assign({ layout: Editor.prototype.textLayout, hint: t('textPlaceholder'), plain: !this.drawing3dOffered() }, more || {});
    };

    // New places laid into the layers without a change() of their own: the
    // words on them go along, in the open scene (before is the document as
    // it was) and in a closed one's list of layers.
    Editor.prototype.drawing3dRefit = function (before) {
        var was = acting;

        acting = this.drawing3dActing(this.textEdit ? { typing: this.textEdit.id } : {});

        try {
            M.attachKeep(before, this.doc, this.attachFit.bind(this));
        } finally {
            acting = was;
        }
    };

    Editor.prototype.drawing3dRefitClosed = function (was, layers) {
        drawing3dKeepWords(was, layers, this.drawing3dActing({}));
    };

    var changeKept = Editor.prototype.change;

    Editor.prototype.change = function (mutate, key, viewOnly) {
        var self = this, was = acting;

        acting = this.drawing3dActing({});

        try {
            return changeKept.call(this, function (doc) {
                var l = (self.textEdit && self.textEdit.id) ? X.find(doc, self.textEdit.id) : null, words = l ? drawing3dWords(l) : '';

                // What is typed is an edit of the words, not of their lines.
                if (l && onOf(l) && (words !== l.text)) {
                    if (Array.isArray(l.marks)) {
                        l.marks = marksOver(l.marks, l.text, words);
                    }

                    l.text = words;
                    delete l.on.words;
                }

                mutate(doc);
                acting.typing = self.textEdit ? self.textEdit.id : null;
            }, key, viewOnly);
        } finally {
            acting = was;
        }
    };

    var replaceDoc = Editor.prototype.replaceDoc;

    // A turned or flipped photo moves every layer itself.
    Editor.prototype.replaceDoc = function (next) {
        if (next && next.layers && this.doc && (this.doc.scene === next.scene)) {
            drawing3dKeepWords(this.doc.layers, next.layers, this.drawing3dActing({ whole: true }));
        }

        return replaceDoc.apply(this, arguments);
    };

    // Typing shows the words as they were typed; the box breaks them.
    var startTextEdit = Editor.prototype.startTextEdit, placeTextEdit = Editor.prototype.placeTextEdit;

    if (startTextEdit) {
        Editor.prototype.startTextEdit = function (l) {
            var ed, words;

            startTextEdit.apply(this, arguments);
            ed = this.textEdit;
            words = (ed && ed.id && onOf(l)) ? drawing3dWords(l) : '';

            if (words && (words !== ed.area.value)) {
                ed.area.value = words;
                ed.area.setSelectionRange(words.length, words.length);
            }
        };

        // A letter typed may change the size: the panel's figure follows.
        var typeText = Editor.prototype.typeText;

        Editor.prototype.typeText = function () {
            var id = this.textEdit ? this.textEdit.id : null, l = id ? this.layer(id) : null, size = l ? l.size : 0;

            typeText.apply(this, arguments);
            l = id ? this.layer(id) : null;

            if (l && onOf(l) && l.on.fit && (l.size !== size)) {
                this.renderPanel();
            }
        };

        Editor.prototype.placeTextEdit = function () {
            var ed = this.textEdit, l = ed ? ((ed.id && this.layer(ed.id)) || ed.layer) : null, on = onOf(l), p;

            // Not in the document yet: a face chosen for it fits it anew.
            if (on && !ed.id) {
                p = drawing3dPlace(this.layer(on.layer), on.item, on.n);

                if (p) {
                    drawing3dLay(l, p, Editor.prototype.textLayout, t('textPlaceholder'));
                }
            }

            placeTextEdit.apply(this, arguments);

            if (ed) {
                ed.area.style.whiteSpace = (on && on.fit) ? 'pre-wrap' : '';
            }
        };
        Editor.views[Editor.views.indexOf(placeTextEdit)] = Editor.prototype.placeTextEdit;
    }

    // Before the layers are drawn, once the full sizes are laid in: a fitted
    // text whose letters are not as
    // wide as they were (its face has loaded since) is fitted again, without
    // an undo step, as the stage keeps every text's box.
    Editor.views.splice(1, 0, function () {
        var self = this;

        if (!this.ready || this.saving || !this.drawing3dOffered()) {
            return;
        }

        this.doc.layers.forEach(function (l) {
            var on = (l.type === 'text') ? onOf(l) : null, box = (on && on.fit && String(l.text || '').trim()) ? self.textLayout(l) : null, p;

            if (box && ((Math.abs(box.w - l.w) > 0.5) || (Math.abs(box.h - l.h) > 0.5))) {
                p = drawing3dPlace(self.layer(on.layer), on.item, on.n);

                if (p && drawing3dLay(l, p, Editor.prototype.textLayout)) {
                    self.layersDirty = true;
                }
            }
        });
    });

    // "Write on it": the text that stands fitted there, else a new one in
    // the place's ink, ready for typing.
    Editor.prototype.drawing3dWriteOn = function (id, item, n) {
        var p = drawing3dPlace(this.layer(id), item, n), there, l;

        if (!p) {
            return;
        }

        there = this.doc.layers.filter(function (o) {
            var on = (o.type === 'text') && !o.hidden && !o.locked ? onOf(o) : null;

            return on && on.fit && (on.layer === id) && (on.item === item) && ((on.n || 0) === n);
        })[0];
        this.toSelect();

        if (there) {
            this.select([there.id]);
            this.startTextEdit(this.layer(there.id));

            return;
        }

        l = this.newText(p.x + p.w / 2, p.y + p.h / 2);
        ['bg', 'bgGrad', 'arc'].forEach(function (k) { delete l[k]; });
        l.align = 'center';
        l.color = /^#[0-9a-f]{6}$/i.test(p.ink) ? p.ink : l.color;
        l.att = id;
        l.on = { layer: id, item: item, n: n, fit: true };
        drawing3dLay(l, p, Editor.prototype.textLayout, t('textPlaceholder'));
        this.startTextEdit(l);
    };

    // The part's rows, one a place.
    Editor.prototype.drawing3dWriteRows = function (l) {
        var self = this, places = this.newText ? drawing3dPlaces(l, this.drawing3dLang()) : [];

        return places.map(function (p) {
            var text = (places.length > 1) ? t('drawing3dWriteNamed').replace('{name}', function () { return p.name; }) : t('drawing3dWrite');

            return el('button', { type: 'button', class: 'pgie-rowbtn', onclick: function () { self.drawing3dWriteOn(l.id, p.item, p.n); } }, [
                el('span', { text: text }), X.icon('text')
            ]);
        });
    };

    // ---- the panel ----

    // The part "3D drawing": how the drawing stands, then what kept it from
    // being drawn.
    Editor.prototype.drawing3dPanel = function (l) {
        var self = this, st = this.drawing3d, draft = this.drawing3dJob(l), final = (l.drawing3d.kind === 'final');
        var full = final ? null : (st.jobs[l.drawing3d.id] || null), going = function (job) { return !!job && (job.state === 'running'); };
        var runs = going(draft) || going(full), job = going(draft) ? null : (draft || (going(full) ? null : full)), rows;
        var state = t(going(draft) ? 'drawing3dDrawing' : (going(full) ? 'drawing3dFinal' : (final ? 'drawing3dFull' : 'drawing3dDraft')));

        rows = [el('p', { class: 'pgie-d3state', role: 'status' }, (runs ? [el('span', { class: 'pgie-followspin', 'aria-hidden': 'true' })] : []).concat([el('span', { text: state })]))];

        if (job && job.message) {
            rows.push(el('p', { class: 'pgie-note', role: 'status', text: job.message }));

            if (job.details) {
                rows.push(el('button', { type: 'button', class: 'pgie-fold', 'aria-expanded': st.details ? 'true' : 'false', onclick: function () {
                    st.details = !st.details;
                    self.renderPanel();
                } }, [el('span', { text: t('drawing3dDetails') }), X.icon('chev')]));

                if (st.details) {
                    rows.push(el('p', { class: 'pgie-note pgie-d3why', lang: 'en', text: job.details }));
                }
            }

            if (['failed', 'away', 'busy'].indexOf(job.state) >= 0) {
                rows.push(el('button', { type: 'button', class: 'pgie-rowbtn', onclick: function () { self.drawing3dAgain(l); } }, [
                    el('span', { text: t('drawing3dAgain') }), X.icon('rotr')
                ]));
            }
        }

        return X.part(t('drawing3dPart'), rows.concat(this.drawing3dWriteRows(l)));
    };

    ['image', 'frame'].forEach(function (type) {
        var own = Editor.layerTypes[type], panel = own ? own.panel : null, name = own ? own.name : null;

        if (!own) {
            return;
        }

        own.name = function (l) {
            return (drawing3dOn(l) && this.drawing3dOffered() && drawing3dName(l.drawing3d, this.drawing3dLang())) || (name ? name.apply(this, arguments) : '');
        };

        own.panel = function (body, layers) {
            if (panel) {
                panel.apply(this, arguments);
            }

            if ((layers.length === 1) && drawing3dOn(layers[0]) && this.drawing3dOffered()) {
                body.insertBefore(this.drawing3dPanel(layers[0]), body.firstChild);
            }
        };
    });

    Editor.inits.push(function () {
        // jobs: the full sizes asked for, by their draft's id; ended: what
        // became of them (drawing3dSettle()); drafts: by layer; shown: the
        // drawing whose panel is open; waiting: what a running save holds
        // up.
        this.drawing3d = { off: false, started: false, jobs: {}, ended: {}, drafts: {}, shown: null, holding: false, waiting: [], details: false, spins: null };
    });
    // ---- the 3D mode ----

    // A mode of the rail's Photo item, the Photos mode's panel part by part:
    // a person searches the catalogue's ready things (action
    // drawing3d_things, includes/fn/drawing_3d_things.php) and presses one.
    // Until its draft comes the tile's picture stands on the stage, faded:
    // it is no layer, so a refusal, an undo or a closed canvas leaves
    // nothing behind. The draft then becomes a chosen picture layer in one
    // undo step.

    // The pixels of a placed thing's full size (a side), and the most of the
    // board it takes.
    var THING_SIDE = 1200;
    var THING_SHARE = 0.4;

    // The recipe of one ready thing alone: a cut-out.
    function drawing3dThing(name) {
        return JSON.stringify({ size: [THING_SIDE, THING_SIDE], stage: { transparent: true }, items: [{ id: 'thing', object: name, at: [0, 0] }] });
    }

    // The side of a thing placed on a board of w x h.
    function drawing3dSide(w, h) {
        return Math.min(THING_SIDE, THING_SHARE * w, THING_SHARE * h);
    }

    // Where a thing of this side goes, moved on by step until no other thing
    // stands exactly there: place(n) gives the n-th place, taken the places
    // already used.
    function drawing3dSpot(place, taken) {
        var n = 0, at = place(0), next, used = function (p) {
            return taken.some(function (q) { return (Math.abs(q.x - p.x) < 1) && (Math.abs(q.y - p.y) < 1); });
        };

        while (used(at) && (n < 50)) {
            next = place(++n);

            // Against the board's edge no step goes further.
            if ((next.x === at.x) && (next.y === at.y)) {
                break;
            }

            at = next;
        }

        return at;
    }

    // A finished thing (pixels()) as a picture layer in its box, the
    // picture's own shape kept.
    function drawing3dLayer(made, box) {
        var k = Math.min(box.w / made.w, box.h / made.h), w = made.w * k, h = made.h * k;
        var l = { type: 'image', src: made.src, x: box.x + (box.w - w) / 2, y: box.y + (box.h - h) / 2, w: w, h: h, rot: 0, opacity: 1, drawing3d: M.clone(made.field) };

        if (made.name) {
            l.fileName = made.name;
            l.alt = made.name;
        }

        return l;
    }

    Object.assign(M, { drawing3dThing: drawing3dThing, drawing3dSide: drawing3dSide, drawing3dSpot: drawing3dSpot, drawing3dLayer: drawing3dLayer });

    // While 3D is not offered no list of tools has the mode.
    var resolveTools = M.resolveTools;

    M.resolveTools = function () {
        var tools = resolveTools.apply(this, arguments), list = tools.list.filter(function (id) { return id !== 'drawing3d'; });

        return X.config().drawing3d ? tools : Object.assign({}, tools, { list: list.length ? list : ['select'] });
    };

    // The licence no longer has it: the mode goes from this page's canvases.
    Editor.prototype.drawing3dGone = function () {
        X.config().drawing3d = null;

        if (this.finished || (this.tools.list.indexOf('drawing3d') < 0)) {
            return;
        }

        this.tools = Object.assign({}, this.tools, { list: this.tools.list.filter(function (id) { return id !== 'drawing3d'; }) });

        if (this.tool === 'drawing3d') {
            this.tool = (this.tools.list.indexOf('photos') >= 0) ? 'photos' : 'select';
        }

        this.renderTools();
        this.render();
    };

    // ---- its things ----

    // A page of things for the search and the group asked: the first
    // replaces the tiles, a next one adds to them. An answer to an older
    // search is dropped; one had before is not asked for again.
    Editor.prototype.drawing3dLoad = function (page) {
        var self = this, st = this.d3things, serial = ++st.serial, key = JSON.stringify([st.search.trim(), st.group, page]);
        var take = function (a) {
            st.things = (page === 1) ? a.things : st.things.concat(a.things);
            st.more = !!a.more;
            st.groups = a.groups;
            st.page = page;
            st.status = st.things.length ? '' : 'drawing3dNone';
        };

        st.started = true;
        st.wanted = page;

        if (st.answers[key]) {
            take(st.answers[key]);
            this.drawing3dTiles();
            return;
        }

        st.status = 'drawing3dLoading';
        this.drawing3dTiles();
        X.post({ action: 'drawing3d_things', q: st.search.trim(), group: st.group, page: page }).then(function (r) {
            return r.json();
        }).catch(function () {
            return null;
        }).then(function (a) {
            var ok = !!a && (a.status === 'success') && Array.isArray(a.things), last = -1, tile;

            if (self.finished) {
                return;
            }

            if (a && (a.code === 'off')) {
                self.drawing3d.off = true;
                self.showMessage(a.message || t('drawing3dAway'), true);
                self.drawing3dGone();
                return;
            }

            // One whose pictures did not all come is asked for anew the
            // next time.
            if (ok && a.things.every(function (o) { return !!o.picture; })) {
                st.answers[key] = a;
            }

            if (ok) {
                self.drawing3dHeld(a.held);
            }

            if (serial !== st.serial) {
                return;
            }

            if (ok) {
                last = ((page > 1) && !a.more && !!st.moreBtn && (document.activeElement === st.moreBtn)) ? st.things.length : -1;
                take(a);
            } else {
                st.status = 'drawing3dThingsError';
            }

            self.drawing3dTiles();

            // No more to come: the focus goes from the hidden button to the
            // first of the new tiles.
            tile = (last >= 0) ? st.grid.querySelectorAll('[data-thing]')[last] : null;

            if (tile) {
                tile.focus();
            }
        });
    };

    // What keeps a person from drawing now (the day used up, nobody who
    // draws), until its time is over; null for nothing.
    Editor.prototype.drawing3dHeld = function (told) {
        var self = this, st = this.d3things;

        st.held = (told && (told.wait > 0)) ? told : null;

        if (st.held) {
            pause(Math.min(told.wait * 1000, PAUSE)).then(function () {
                if (!self.finished && (st.held === told)) {
                    st.held = null;
                    self.drawing3dTiles();
                    self.drawing3dShow();
                }
            });
        }
    };

    // Whether a thing is being drawn.
    function drawn(self, name) {
        return self.d3things.places.some(function (p) { return p.name === name; });
    }

    // The tiles, More things, the groups and the words over them, wherever
    // the panel shows them.
    Editor.prototype.drawing3dTiles = function () {
        var self = this, st = this.d3things, grid = st.grid, at = document.activeElement, note, held, kept;

        if (!grid) {
            return;
        }

        at = (at && at.getAttribute && grid.contains(at)) ? at.getAttribute('data-thing') : null;

        grid.textContent = '';
        grid.setAttribute('aria-busy', (st.status === 'drawing3dLoading') ? 'true' : 'false');
        held = st.held || st.told;

        if (held && held.message) {
            grid.appendChild(el('p', { class: 'pgie-note', text: held.message }));

            if (held.details) {
                grid.appendChild(el('button', { type: 'button', class: 'pgie-fold pgie-d3fold', 'aria-expanded': st.details ? 'true' : 'false', onclick: function () {
                    st.details = !st.details;
                    self.drawing3dTiles();
                    grid.querySelector('.pgie-d3fold').focus();
                } }, [el('span', { text: t('drawing3dDetails') }), X.icon('chev')]));

                if (st.details) {
                    grid.appendChild(el('p', { class: 'pgie-note pgie-d3why', lang: 'en', text: held.details }));
                }
            }
        }

        if (st.status) {
            note = el('p', { class: 'pgie-note', text: t(st.status) });
        }

        if (note && (st.wanted === 1)) {
            grid.appendChild(note);
        }

        st.things.forEach(function (o) {
            var busy = drawn(self, o.name);
            var tile = el('button', { type: 'button', class: 'pgie-stkfile pgie-ovtile pgie-d3tile' + (busy ? ' pgie-busy' : ''), title: o.label, 'aria-label': o.label, 'aria-busy': busy ? 'true' : 'false', 'data-thing': o.name,
                onclick: function () { self.drawing3dPlace(o); } }, [
                o.picture ? el('img', { src: o.picture, alt: '', decoding: 'async', draggable: 'false' }) : el('span', { class: 'pgie-d3blank' }, [X.icon('drawing3d')]),
                el('span', { class: 'pgie-ovname', text: o.label })
            ]);

            tile.disabled = !!st.held;
            grid.appendChild(tile);
        });

        if (note && (st.wanted > 1)) {
            grid.appendChild(note);
        }

        // It stays while its page is loaded, so the focus stays on it.
        st.moreBtn.hidden = !st.more || (!!st.status && (st.wanted === 1));

        if (st.pick.options.length !== st.groups.length + 1) {
            st.pick.textContent = '';
            [{ key: '', label: t('drawing3dAllGroups') }].concat(st.groups).forEach(function (g) {
                st.pick.appendChild(el('option', { value: g.key, text: g.label }));
            });
        }

        st.pick.value = st.group;

        // The focus stood on a tile: its new copy takes it, else the stage,
        // where the editor's keys arrive.
        if (at !== null) {
            kept = Array.prototype.filter.call(grid.querySelectorAll('[data-thing]'), function (b) { return (b.getAttribute('data-thing') === at) && !b.disabled; })[0];
            (kept || this.stage).focus({ preventScroll: true });
        }
    };

    // The tiles' marks alone, the focus kept: which are being drawn.
    function markTiles(self) {
        Array.prototype.forEach.call(self.d3things.grid ? self.d3things.grid.querySelectorAll('[data-thing]') : [], function (b) {
            var busy = drawn(self, b.getAttribute('data-thing'));

            b.classList.toggle('pgie-busy', busy);
            b.setAttribute('aria-busy', busy ? 'true' : 'false');
        });
    }

    Editor.panels.drawing3d = function (body) {
        var self = this, st = this.d3things, timer = null, rows;
        var find = el('input', { type: 'search', class: 'pgie-input pgie-stkfind pgie-ovfind', value: st.search, maxlength: '100', placeholder: t('drawing3dFind'), 'aria-label': t('drawing3dFind') });

        find.addEventListener('input', function () {
            clearTimeout(timer);
            st.search = find.value;
            timer = setTimeout(function () { self.drawing3dLoad(1); }, 300);
        });
        // The editor's letters stay out of the field.
        find.addEventListener('keydown', function (e) { e.stopPropagation(); });

        st.pick = el('select', { class: 'pgie-select pgie-d3groups', 'aria-label': t('drawing3dGroups') });
        st.pick.addEventListener('change', function () {
            clearTimeout(timer);
            st.group = st.pick.value;
            self.drawing3dLoad(1);
        });
        st.grid = el('div', { class: 'pgie-stkfiles pgie-ovgrid', 'aria-live': 'polite' });
        st.moreBtn = el('button', { type: 'button', class: 'pgie-rowbtn pgie-ovmore', hidden: 'hidden', onclick: function () {
            if (st.status !== 'drawing3dLoading') {
                self.drawing3dLoad(st.page + 1);
            }
        } }, [el('span', { text: t('drawing3dMore') }), X.icon('plus')]);
        rows = [find, st.pick, st.grid, st.moreBtn];

        body.classList.add('pgie-parts');
        body.appendChild(X.part(t('drawing3dThings'), rows));

        if (this.assistOffered && this.assistOffered()) {
            body.appendChild(X.part(null, [el('button', { type: 'button', class: 'pgie-rowbtn', onclick: function () { self.drawing3dAskScene(); } }, [
                el('span', { text: t('drawing3dAsk') }), X.icon('bubble')
            ])]));
        }

        // The first opening asks for the first page; a later one draws what
        // was found, or asks again for a refused page and for a page whose
        // pictures did not all come.
        if (st.left && ((st.status === 'drawing3dThingsError') || st.things.some(function (o) { return !o.picture; }))) {
            st.started = false;
        }

        st.left = false;

        if (!st.started) {
            this.drawing3dLoad(1);
        } else {
            this.drawing3dTiles();
        }
    };

    // The selection keeps its handles and its press, as in Photos.
    Editor.selectTools.push('drawing3d');
    Editor.pointers.drawing3d = Editor.pointers.select;

    // ---- a thing placed ----

    // Whether the open scene is the one a thing was pressed in. A canvas of
    // one page names none; that page is the first once there are more.
    function sceneOf(self, p) {
        return p.on || (self.doc.scene ? ((self.doc.scenes || [])[0] || {}).id : '');
    }

    function onScene(self, p) {
        return sceneOf(self, p) === (self.doc.scene || '');
    }

    // The boxes the drawings of the open scene and those awaited stand in.
    function takenSpots(self) {
        return self.doc.layers.filter(drawing3dOn).concat(self.d3things.places.map(function (p) { return p.box; }));
    }

    // A tile pressed: the thing ordered as a draft for the middle of what is
    // seen, or for the point its tile was dropped at. The same thing pressed
    // again while it is being drawn adds nothing.
    Editor.prototype.drawing3dPlace = function (o) {
        var self = this, st = this.d3things, vr = this.viewRect(), side = drawing3dSide(vr.w, vr.h), drop = this.takeTileDrop(), scene, place, at;

        if (!this.drawing3dOffered() || st.held || drawn(this, o.name)) {
            return;
        }

        scene = drawing3dThing(o.name);
        st.told = null;

        if (!drawing3dFits(this.doc, { scene: scene, more: st.places.map(function (p) { return p.scene; }) })) {
            this.drawing3dTold({ message: t('drawing3dNoRoom') });
            return;
        }

        at = drawing3dSpot(function (n) { return self.dropPlace({ at: drop ? drop.at : null, n: n }, side, side); }, takenSpots(this));
        place = { name: o.name, picture: o.picture, scene: scene, on: this.doc.scene || '', box: { x: at.x, y: at.y, w: side, h: side }, made: null, promise: null };
        st.places.push(place);
        place.promise = follow(this, { action: 'drawing3d_order', kind: 'draft', scene: scene }).then(function (d) {
            return (d.state === 'done') ? pixels(self, d).then(function (made) {
                return self.picture(made.src).then(function (img) {
                    place.made = Object.assign({ w: img.naturalWidth || 1, h: img.naturalHeight || 1 }, made);
                });
            }).catch(function () {
                place.told = { state: 'failed', message: t('drawing3dFailed') };
            }) : (place.told = d);
        }).then(function () {
            self.drawing3dLand();
        });
        this.drawing3dTiles();
        this.renderView();
    };

    // What a person is told when a thing was not drawn: on the stage, as the
    // tiles may be scrolled, and over the tiles, where it stays.
    Editor.prototype.drawing3dTold = function (told) {
        var st = this.d3things;

        if ((told.state === 'used') || (told.state === 'away') || (told.state === 'busy')) {
            this.drawing3dHeld(told);
        }

        st.told = st.held ? null : told;

        this.showMessage(told.message || t('drawing3dAway'), true);
        this.drawing3dTiles();
    };

    // The things drawn meanwhile become layers, each one undo step in the
    // scene it was pressed in; those that were not drawn go. Nothing lands
    // while a save runs, a crop or a language's view is open: the next
    // redraw after it lays them in.
    Editor.prototype.drawing3dLand = function () {
        var self = this, st = this.d3things, ended;

        if (this.finished || !this.ready || this.lv || this.cropping() || (this.layerCropping && this.layerCropping()) || (this.saving && !this.drawing3d.holding)) {
            return;
        }

        ended = st.places.filter(function (p) { return p.made || p.told; });

        if (!ended.length) {
            return;
        }

        st.places = st.places.filter(function (p) { return ended.indexOf(p) < 0; });
        ended.forEach(function (p) {
            var on = sceneOf(self, p);

            if (p.told) {
                if (p.told.state === 'off') {
                    self.drawing3d.off = true;
                    self.showMessage(p.told.message || t('drawing3dAway'), true);
                } else {
                    self.drawing3dTold(p.told);
                }
            } else if (!drawing3dFits(self.doc, p.made.field)) {
                self.drawing3dTold({ message: t('drawing3dNoRoom') });
            } else if (onScene(self, p)) {
                self.addLayers([drawing3dLayer(p.made, p.box)], 0);
            } else if ((self.doc.scenes || []).some(function (s) { return s.id === on; })) {
                // Another page is open now: it lands on its own. One whose
                // page is gone is placed nowhere.
                self.change(function (doc) {
                    var s = doc.scenes.filter(function (o) { return o.id === on; })[0], l = drawing3dLayer(p.made, p.box);

                    // A new list: the page's small picture is kept as long
                    // as its list of layers is the same one.
                    l.id = M.newId({ layers: s.layers || [] });
                    s.layers = (s.layers || []).concat([l]);
                });
            }
        });
        markTiles(this);
        this.renderView();

        if (this.drawing3d.off) {
            this.drawing3dGone();
        }
    };

    // An undo while a thing is being drawn takes that thing back, the one
    // pressed last first.
    var undo = Editor.prototype.undo;

    Editor.prototype.undo = function () {
        var self = this, st = this.d3things, mine = st ? st.places.filter(function (p) { return onScene(self, p); }) : [];

        if (!mine.length) {
            return undo.apply(this, arguments);
        }

        st.places.splice(st.places.indexOf(mine[mine.length - 1]), 1);
        markTiles(this);
        this.render();
    };

    // A save waits for the things being drawn too.
    var holdDrawings = Editor.prototype.drawing3dHold;

    Editor.prototype.drawing3dHold = function () {
        var self = this, places = this.d3things.places;

        if (!places.length) {
            return holdDrawings.call(this);
        }

        return Promise.race([pause(HOLD), Promise.all(places.map(function (p) { return p.promise; })).then(function () {
            return holdDrawings.call(self);
        })]);
    };

    // The awaited things over the stage: the tile's picture, faded, under a
    // small spinner.
    Editor.views.push(function () {
        var self = this, st = this.d3things, v = this.view, vr, mine;

        if (!st || !this.stage || !this.ready) {
            return;
        }

        st.left = st.left || (this.tool !== 'drawing3d');

        if (this.drawing3d.off && (this.tools.list.indexOf('drawing3d') >= 0)) {
            pause(0).then(function () { self.drawing3dGone(); });
        }

        if (st.places.some(function (p) { return p.made || p.told; })) {
            pause(0).then(function () { self.drawing3dLand(); });
        }

        if (st.ghosts && st.ghosts.parentNode) {
            st.ghosts.parentNode.removeChild(st.ghosts);
        }

        st.ghosts = null;
        mine = (this.cropping() || this.lv) ? [] : st.places.filter(function (p) { return onScene(self, p); });

        if (this.undoBtn) {
            this.undoBtn.disabled = !mine.length && !this.history.canUndo();
        }

        if (!mine.length) {
            return;
        }

        vr = this.viewRect();
        st.ghosts = this.stage.appendChild(el('div', { class: 'pgie-d3spins', role: 'status', 'aria-label': t('drawing3dDrawing') }));
        mine.forEach(function (p) {
            var b = p.box, side = b.w * v.k;

            st.ghosts.appendChild(el('span', { class: 'pgie-d3ghost', style: 'left: ' + (v.x + (b.x - vr.x) * v.k) + 'px; top: ' + (v.y + (b.y - vr.y) * v.k) + 'px; width: ' + side + 'px; height: ' + side + 'px' }, [
                p.picture ? el('img', { class: 'pgie-d3wait', src: p.picture, alt: '' }) : null,
                el('span', { class: 'pgie-d3spin' }, [el('span', { class: 'pgie-followspin' })])
            ].filter(Boolean)));
        });
    });

    Editor.inits.push(function () {
        // The mode's search, group and answers; the tiles shown; held: what
        // keeps a person from drawing, told: why the last thing was not
        // drawn; places: the things being drawn.
        this.d3things = { search: '', group: '', page: 1, wanted: 1, serial: 0, started: false, left: false, things: [], groups: [], more: false, status: '', answers: {}, held: null, told: null, details: false, places: [],
            ghosts: null, grid: null, moreBtn: null, pick: null };
    });

    // ---- the assistant's drawings ----

    // The recipes and places of the drawings a line's outline names, beside
    // it: the assistant changes a drawing by its recipe and lays words on
    // its things. Together at most as many bytes as the server takes
    // (WS_CANVAS_AI_RECIPES, canvas_ai_drawing3d.php).
    var RECIPES = 96 * 1024;
    var assistOutline = M.assistOutline, assistApply = M.assistApply;

    M.assistOutline = function (doc) {
        var out = assistOutline.apply(this, arguments), layers = byId(doc.layers), room = RECIPES, drawings = {};

        (X.config().drawing3d ? out.layers : []).forEach(function (told) {
            var d = drawing3dOn(layers[told.id]) ? layers[told.id].drawing3d : null, one = d ? { scene: (d.loop && d.loop.move) ? M.drawing3dLoopScene(d) : d.scene, items: d.items || {}, free: d.free || {}, beside: d.beside || {} } : null;

            // Of a loop: still to come, playing on the canvas, or made and
            // not shown there.
            if (d && d.loop && (d.loop.of === d.id) && (d.loop.want || d.loop.made)) {
                one.loop = d.loop.want ? 'awaited' : (doc.layers.some(function (v) { return v.loop3d === told.id; }) ? 'on the canvas' : 'made');
            }

            if (one && ((room -= weight(one)) >= 0)) {
                drawings[told.id] = one;
            }
        });

        if (Object.keys(drawings).length) {
            out.drawings = drawings;
        }

        return out;
    };

    // The steps of an answer that take a 3D drawing away and add another,
    // in either order: the number of its swap for each step from the first
    // of the two to the last, 0 for any other. One Undo then brings the old
    // drawing back, and never shows the canvas without one.
    M.assistSwaps = function (doc, ops) {
        var out = ops.map(function () { return 0; }), had = byId(drawing3dLayers(doc)), gone = [], come = [], n = 0;

        ops.forEach(function (op, i) {
            if (op && (op.op === 'remove') && had[op.layer]) {
                gone.push(i);
            } else if (op && (op.op === 'add') && (op.type === 'drawing3d')) {
                come.push(i);
            }
        });
        gone.forEach(function (at, k) {
            var i, from, to;

            if (come[k] === undefined) {
                return;
            }

            from = Math.min(at, come[k]);
            to = Math.max(at, come[k]);
            // Two swaps that cross are one.
            n += (out[from] === 0) ? 1 : 0;

            for (i = from; i <= to; i++) {
                out[i] = n;
            }
        });

        return out;
    };

    // Whether a layer hides the board: a picture or a filled shape as large
    // as it.
    function fillsBoard(l, board) {
        var b = M.bounds([l]);

        return !!b && !l.hidden && (l.type !== 'text') && (l.fill !== 'none') && (b.x <= board.x + 1) && (b.y <= board.y + 1) && (b.x + b.w >= board.x + board.w - 1) && (b.y + b.h >= board.y + board.h - 1);
    }

    // An answer's 3D drawing as a layer: over the whole board (cover), under
    // everything but what lies as a ground there already, or as a cut-out in
    // the box asked for, its own shape kept.
    function assistAdd(doc, op, request, make) {
        var board = M.saveBox(doc), nat = op.natural, n = 0, w = Number(op.w) || 0, h = Number(op.h) || 0, k, box, r, l;

        if (!drawing3dFits(doc, op.drawing3d)) {
            return { ok: false, reason: 'noroom', did: 'add', name: '' };
        }

        if (op.cover) {
            k = Math.max(board.w / nat[0], board.h / nat[1]);
        } else if (w || h) {
            k = Math.min(w ? w / nat[0] : Infinity, h ? h / nat[1] : Infinity);
        } else {
            k = Math.min(1, THING_SHARE * board.w / nat[0], THING_SHARE * board.h / nat[1]);
        }

        w = nat[0] * k;
        h = nat[1] * k;
        // A picture's sides are whole pixels: a ground of the board's shape
        // is as large as the board.
        w = (op.cover && (Math.abs(w - board.w) < 0.01 * board.w)) ? board.w : w;
        h = (op.cover && (Math.abs(h - board.h) < 0.01 * board.h)) ? board.h : h;
        box = { x: board.x + (board.w - w) / 2, y: board.y + (board.h - h) / 2, w: w, h: h };
        ['x', 'y'].forEach(function (at) {
            if (!op.cover && isFinite(op[at]) && (op[at] !== null) && (op[at] !== undefined)) {
                box[at] = op[at];
            }
        });
        r = assistApply(doc, Object.assign({}, op, { type: 'image', x: 0, y: 0, w: undefined, h: undefined }), request, make);

        if (!r.ok) {
            return r;
        }

        l = doc.layers[doc.layers.length - 1];
        delete l.fileId;
        Object.assign(l, box, { drawing3d: M.clone(op.drawing3d) });

        if (op.title) {
            l.fileName = l.alt = op.title;
        }

        if (op.cover) {
            doc.layers.pop();

            while ((n < doc.layers.length) && fillsBoard(doc.layers[n], board)) {
                n++;
            }

            doc.layers.splice(n, 0, l);
        }

        return Object.assign(r, { name: (make && make.name) ? make.name(l) : r.name, layer: l.id });
    }

    // A text or a picture laid on a thing of a drawing: fitted there, a text
    // in the ink that reads on it unless a colour was asked for.
    function assistOn(doc, op, request, make) {
        var on = op.on, id = on.layer || (((make && make.drawn) || {})[on.id] || ''), drawing = byId(doc.layers)[id], p = drawing ? drawing3dPlace(drawing, on.item, on.n) : null, r, l;

        if (!p) {
            return { ok: false, reason: drawing ? 'noplace' : 'gone', did: 'add', name: drawing ? ((make && make.name) ? make.name(drawing) : '') : String(on.item) };
        }

        r = assistApply(doc, Object.assign({}, op, { on: undefined }), request, make);

        if (!r.ok) {
            return r;
        }

        l = doc.layers[doc.layers.length - 1];
        l.att = id;
        l.on = { layer: id, item: on.item, n: on.n || 0, fit: true };

        if (l.type === 'text') {
            ['bg', 'bgGrad', 'arc'].forEach(function (key) {
                if (op[key] === undefined) {
                    delete l[key];
                }
            });
            l.align = op.align || 'center';
            l.color = (!op.color && /^#[0-9a-f]{6}$/i.test(p.ink)) ? p.ink : l.color;

            if (op.size > 0) {
                l.on.size = op.size;
            }
        }

        if (!drawing3dLay(l, p, make && make.layout)) {
            doc.layers.pop();

            return { ok: false, reason: 'nofit', did: 'add', name: r.name };
        }

        return r;
    }

    M.assistApply = function (doc, op, request, make) {
        var adds = !!op && (op.op === 'add');

        if (adds && (op.type === 'drawing3d')) {
            return (op.src && op.drawing3d && Array.isArray(op.natural)) ? assistAdd(doc, op, request, make) : { ok: false, reason: 'nofit', did: 'add', name: '' };
        }

        return (adds && op.on) ? assistOn(doc, op, request, make) : assistApply(doc, op, request, make);
    };

    // The draft's pixels read before the answer's steps run: a promise of a
    // copy of the step, marked failed when they did not come.
    Editor.prototype.assistDrawing = function (op) {
        var self = this, copy = M.clone(op);

        return pixels(this, { id: op.drawing3d.id, field: op.drawing3d }).then(function (made) {
            return self.picture(made.src).then(function (img) {
                copy.src = made.src;
                copy.title = made.name;
                copy.natural = (img && img.naturalWidth && img.naturalHeight) ? [img.naturalWidth, img.naturalHeight] : op.natural;

                return copy;
            });
        }).catch(function () {
            copy.drawingFailed = true;

            return copy;
        });
    };

    // The drawings an answer laid are left at once: their full sizes.
    Editor.prototype.assistDrawn = function (ids) {
        var self = this;

        drawing3dLayers(this.doc).filter(function (l) { return ids.indexOf(l.id) >= 0; }).forEach(function (l) { self.drawing3dFinal(l); });
    };

    // "Ask the assistant for a scene": the tab, its field begun with words
    // the person finishes. What stood there stays.
    Editor.prototype.drawing3dAskScene = function () {
        this.assistShow('assistant');

        if (this.assistTalk && this.assistTalk.begin) {
            this.assistTalk.begin(t('drawing3dAskWords'));
        } else {
            this.assistBegin = t('drawing3dAskWords');
        }
    };
}(window.PgImageEditor.parts));
