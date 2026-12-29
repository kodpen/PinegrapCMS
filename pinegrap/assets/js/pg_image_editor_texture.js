/**
 * Pinegrap - Enterprise Website Platform
 *
 * Image editor: texture over a layer (l.texture) or a blank canvas's ground
 * (doc.artboard.texture). A grey tile made from a seed (M.textureTile())
 * repeated over the board, mixed in soft light at its amount and cut to
 * the layer's own shape: on the stage as an SVG pattern under an alpha
 * mask of the layer's node, on a canvas (saves, frames, video) as a
 * pattern cut by the layer's own painted pixels. Over a photo the save
 * premixes it (M.premixNeeded()). The panel's Texture part: tiles None,
 * Grain, Paper, Dots, then Strength and Size.
 *
 * A part of window.PgImageEditor, bundled after pg_image_editor_artboard.js
 * (pg_js_bundles()), whose groundPart() it wraps; it hangs its code on the
 * editor through PgImageEditor.parts (docs/memory/ui/image-editor-parts.md).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2026 Erdal Güral. All rights reserved.
 * @license     Proprietary, see license-editors.txt
 */

(function (X) {
    'use strict';

    var Editor = X.Editor, M = X.M, t = X.t, el = X.el, SVGNS = X.SVGNS;

    // Made tiles by kind, size and seed: a canvas each and its data URL.
    var tiles = {}, ids = 0;

    // A new texture's amount and size.
    var TEXTURE_NEW = { amount: 40, size: 2, seed: 1 };

    function svg(name, attrs) {
        var n = document.createElementNS(SVGNS, name);

        Object.keys(attrs || {}).forEach(function (k) {
            n.setAttribute(k, String(attrs[k]));
        });

        return n;
    }

    // The tile of texture tx ({ kind, size, seed }) as a grey canvas and its
    // PNG address, made once.
    function tileOf(tx) {
        var key = tx.kind + ':' + tx.size + ':' + tx.seed, bytes, c, g, img, i, v;

        if (tiles[key]) {
            return tiles[key];
        }

        bytes = M.textureTile(tx.kind, tx.size, tx.seed);
        c = document.createElement('canvas');
        c.width = c.height = M.TEXTURE_TILE;
        g = c.getContext('2d');
        img = g.createImageData(M.TEXTURE_TILE, M.TEXTURE_TILE);

        for (i = 0; i < bytes.length; i++) {
            v = bytes[i];
            img.data[i * 4] = img.data[i * 4 + 1] = img.data[i * 4 + 2] = v;
            img.data[i * 4 + 3] = 255;
        }

        g.putImageData(img, 0, 0);
        tiles[key] = { canvas: c, url: c.toDataURL('image/png') };

        return tiles[key];
    }

    // Whether a texture is drawn and offered: where a blend is (a blank
    // canvas, a photo whose save premixes: blendHere()), never on an opened
    // SVG file, whose markup cannot keep it.
    Editor.prototype.textureHere = function () {
        return this.blendHere() && !this.svgFileId;
    };

    // The board's length one tile covers (M.textureCell() of the save box),
    // the same on the stage and on every canvas.
    Editor.prototype.textureCell = function () {
        return M.textureCell(M.saveBox(this.doc));
    };

    // The area a layer's texture fills in the layer's own space: the board and
    // as much again on every side, for a layer that comes in from beside it.
    function around(b) {
        return { x: (b.x || 0) - b.w, y: (b.y || 0) - b.h, w: 3 * b.w, h: 3 * b.h };
    }

    // Texture tx painted on g in soft light at its amount over box (in g's
    // units, the board's), the tile's origin at the board's; cut, a canvas
    // the size of g's, keeps it to where cut has pixels (a layer's shape). m:
    // the matrix of a moving layer, which its texture goes with.
    Editor.prototype.paintTexture = function (g, tx, box, cut, m) {
        var c = document.createElement('canvas'), k = this.textureCell() / M.TEXTURE_TILE, cg, pat;

        c.width = g.canvas.width;
        c.height = g.canvas.height;
        cg = c.getContext('2d');
        cg.setTransform(g.getTransform());

        if (m) {
            cg.transform.apply(cg, m);
            box = around(box);
        }

        pat = cg.createPattern(tileOf(tx).canvas, 'repeat');

        if (pat && pat.setTransform && (typeof DOMMatrix === 'function')) {
            pat.setTransform(new DOMMatrix([k, 0, 0, k, 0, 0]));
        }

        cg.fillStyle = pat;
        cg.fillRect(box.x || 0, box.y || 0, box.w, box.h);

        if (cut) {
            cg.setTransform(1, 0, 0, 1, 0, 0);
            cg.globalCompositeOperation = 'destination-in';
            cg.drawImage(cut, 0, 0);
        }

        g.save();
        g.setTransform(1, 0, 0, 1, 0, 0);
        g.globalAlpha = tx.amount / 100;
        g.globalCompositeOperation = 'soft-light';
        g.drawImage(c, 0, 0);
        g.restore();
        c.width = c.height = 0;
    };

    // A textured layer onto g (paintLayers()): draw(c) paints it, with g's
    // transform and opacity, on a canvas of its own, which is put on g and
    // then cuts the texture to the layer's shape. m: as paintTexture()'s.
    Editor.prototype.texturedPaint = function (g, tx, box, draw, m) {
        var s = document.createElement('canvas'), sg;

        s.width = g.canvas.width;
        s.height = g.canvas.height;
        sg = s.getContext('2d');
        sg.setTransform(g.getTransform());
        sg.globalAlpha = g.globalAlpha;
        draw(sg);
        g.save();
        g.setTransform(1, 0, 0, 1, 0, 0);
        g.globalAlpha = 1;
        g.drawImage(s, 0, 0);
        g.restore();
        this.paintTexture(g, tx, box, s, m);
        s.width = s.height = 0;
    };

    // The stage's texture of a layer drawn as n (or of the ground without
    // n): a rect over the save box (around() it for a layer) filled with the
    // tile as a pattern, in soft light at the amount, under an alpha mask of
    // a copy of n.
    Editor.prototype.textureNode = function (n, tx) {
        var box = n ? around(M.saveBox(this.doc)) : M.saveBox(this.doc), cell = this.textureCell(), id = ++ids;
        var g = svg('g', { opacity: tx.amount / 100, 'pointer-events': 'none', class: 'pgie-texture' });
        var defs = svg('defs'), pat = svg('pattern', { id: 'pgie-tx-p' + id, patternUnits: 'userSpaceOnUse', width: cell, height: cell });
        var rect = svg('rect', { x: box.x, y: box.y, width: box.w, height: box.h, fill: 'url(#pgie-tx-p' + id + ')' }), mask;

        g.style.mixBlendMode = 'soft-light';
        pat.appendChild(svg('image', { href: tileOf(tx).url, width: cell, height: cell, preserveAspectRatio: 'none' }));
        defs.appendChild(pat);

        if (n) {
            mask = svg('mask', { id: 'pgie-tx-m' + id, maskUnits: 'userSpaceOnUse', x: box.x, y: box.y, width: box.w, height: box.h });
            mask.style.maskType = 'alpha';
            mask.appendChild(n.cloneNode(true));
            defs.appendChild(mask);
            rect.setAttribute('mask', 'url(#pgie-tx-m' + id + ')');
        }

        g.appendChild(defs);
        g.appendChild(rect);

        return g;
    };

    // The texture of layer l in its group g on the stage, cut to what g
    // draws now: the letters or the line so far, the words where they are
    // (motionGroup()). off takes it out alone, for g to be drawn again.
    Editor.prototype.textureAgain = function (g, l, off) {
        var tx = this.textureHere() ? M.textureNorm(l.texture) : null, n;

        Array.prototype.slice.call(g.childNodes).forEach(function (c) {
            if (c.getAttribute('class') === 'pgie-texture') {
                g.removeChild(c);
            }
        });

        if (off || !tx || !g.firstChild) {
            return;
        }

        n = svg('g');
        Array.prototype.forEach.call(g.childNodes, function (c) {
            if (c !== g.pgGlass) {
                n.appendChild(c.cloneNode(true));
            }
        });
        g.appendChild(this.textureNode(n, tx));
    };

    // The ground's texture: drawn over a ground that has a colour or a
    // gradient (a transparent one has nothing to texture), where
    // textureHere(); null otherwise.
    Editor.prototype.groundTexture = function (a) {
        return (a && this.textureHere() && M.groundCss(a)) ? M.textureNorm(a.texture) : null;
    };

    // A ground painted on a canvas gets its texture over it.
    var paintGround = Editor.prototype.paintGroundOn;

    Editor.prototype.paintGroundOn = function (g, a) {
        var tx = this.groundTexture(a);

        paintGround.call(this, g, a);

        if (tx) {
            this.paintTexture(g, tx, { x: 0, y: 0, w: a.width, h: a.height }, null);
        }
    };

    // ---- the panel ----

    // The Texture part: tiles None, Grain, Paper, Dots, each drawing its own
    // texture; with one chosen, Strength and Size. shown is the texture
    // (or null), set(next, live) the setter: next null for none; live
    // while a slider moves, one undo step a drag.
    Editor.prototype.texturePart = function (shown, set) {
        var self = this, now = M.textureNorm(shown), kind = now ? now.kind : 'none', scrubbed = false, parts;
        var kinds = [['none', t('textureNone')], ['grain', t('textureGrain')], ['paper', t('texturePaper')], ['dots', t('textureDots')]];
        var chosen = kinds.filter(function (k) { return k[0] === kind; })[0];
        var list = kinds.map(function (k) {
            var on = (k[0] === kind), look = (k[0] === 'none') ? null : 'background-image: url(' + tileOf({ kind: k[0], size: now ? now.size : TEXTURE_NEW.size, seed: 1 }).url + ')';

            return el('button', { type: 'button', class: 'pgie-ratio' + (on ? ' on' : ''), 'aria-pressed': on ? 'true' : 'false', 'data-texture': k[0],
                onclick: function () {
                    if (!on) {
                        set((k[0] === 'none') ? null : Object.assign({}, TEXTURE_NEW, now || {}, { kind: k[0] }), false);
                    }
                } }, [
                el('span', { class: 'pgie-ratio-shape' }, [el('i', { class: 'pgie-fk pgie-fk-' + ((k[0] === 'none') ? 'none' : 'tx'), style: look })]),
                el('span', { text: k[1] })
            ]);
        });
        var tilesRow = X.ratioTiles(t('texture'), list);
        var slide = function (label, field, min, max, unit) {
            return X.slideRow({ label: label, min: min, max: max, value: now[field], unit: unit, zero: TEXTURE_NEW[field],
                input: function (v) {
                    var next = Object.assign({}, now);

                    next[field] = v;
                    scrubbed = true;
                    set(next, true);
                },
                change: function () {
                    if (scrubbed) {
                        scrubbed = false;
                        self.history.key = null;
                        self.render();
                    }
                } });
        };

        tilesRow.classList.add('pgie-kinds4');
        parts = X.part(t('texture'), [tilesRow], chosen[1]);
        parts.classList.add('pgie-texture-part');

        if (now) {
            parts.appendChild(slide(t('textureStrength'), 'amount', 1, 100, '%'));
            parts.appendChild(slide(t('textureSize'), 'size', 1, 4, ''));
        }

        return parts;
    };

    // The picked layers' texture: each gets next (null takes it off).
    Editor.prototype.setTexture = function (picked, next, live) {
        var ids_ = picked.map(function (l) { return l.id; });

        this.change(function (doc) {
            doc.layers.forEach(function (l) {
                if (ids_.indexOf(l.id) < 0) {
                    return;
                }

                if (next) {
                    l.texture = M.clone(next);
                } else {
                    delete l.texture;
                }
            });
        }, live ? 'texture' : null, !!live);

        if (!live) {
            this.history.key = null;
        }
    };

    // Select's Texture part for the picked layers: the first one's texture.
    Editor.prototype.layersTexturePart = function (picked) {
        var self = this;

        return this.texturePart(picked[0].texture, function (next, live) { self.setTexture(picked, next, live); });
    };

    // The Frame panel's Background gets the ground's Texture part under it,
    // on a ground that has a colour or a gradient.
    var groundPart = Editor.prototype.groundPart;

    Editor.prototype.groundPart = function () {
        var self = this, parts = groundPart.call(this), a = this.doc.artboard;

        if (!a || !this.textureHere() || !M.groundCss(a)) {
            return parts;
        }

        return parts.concat([this.texturePart(a.texture, function (next, live) {
            self.change(function (doc) {
                if (next) {
                    doc.artboard.texture = M.clone(next);
                } else {
                    delete doc.artboard.texture;
                }
            }, live ? 'board-texture' : null, !!live);

            if (!live) {
                self.history.key = null;
            }
        })]);
    };
}(window.PgImageEditor.parts));
