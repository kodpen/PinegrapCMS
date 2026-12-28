/**
 * Pinegrap - Enterprise Website Platform
 *
 * Image editor: shadow under a layer (l.shadow, the model's SHADOW
 * section). Drawn layers and texts draw their own; a picture, a sticker,
 * an icon, an element (an svg layer) and a photo frame gain it here, the
 * same numbers twice: on the stage as an SVG drop shadow around the
 * layer's node (layerNode()), on a canvas (saves, frames, video) as a
 * canvas shadow under the layer painted on a canvas of its own
 * (shadowPaint(), called by paintLayers()). The panel's Shadow part: tiles
 * No shadow, Soft, Hard, Glow; under Details the colour control,
 * Blurriness, Distance and Angle. Text, Draw, Sticker, Elements, photo
 * frames and Select's panel of a picture show it.
 *
 * A part of window.PgImageEditor, bundled after every layer type it
 * draws and every panel it extends (pg_js_bundles()); it hangs its code on
 * the editor through PgImageEditor.parts
 * (docs/memory/ui/image-editor-parts.md).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2026 Erdal Güral. All rights reserved.
 * @license     Proprietary, see license-editors.txt
 */

(function (X) {
    'use strict';

    var Editor = X.Editor, M = X.M, SVGNS = X.SVGNS, el = X.el;
    var t = function (key) { return X.t(key); };

    // The layer types that gain the shadow here; drawn layers and texts
    // draw their own in their node() and paint().
    var GAINS = ['image', 'sticker', 'glyph', 'svg', 'frame'];

    // Each stage filter takes an id of its own.
    var ids = 0;

    function svg(name, attrs) {
        var n = document.createElementNS(SVGNS, name);

        Object.keys(attrs || {}).forEach(function (k) {
            n.setAttribute(k, String(attrs[k]));
        });

        return n;
    }

    // Whether layer l gains its shadow here: a type above, never on an
    // opened SVG file, whose save writes an svg layer's own markup.
    Editor.prototype.shadowGains = function (l) {
        return !!l && (GAINS.indexOf(l.type) >= 0) && !this.svgFileId;
    };

    // The shadow this part draws for l, or null.
    Editor.prototype.layerShadow = function (l) {
        return this.shadowGains(l) ? M.shadowNorm(l.shadow) : null;
    };

    // ---- the stage ----

    // The layer's node inside a group carrying its drop shadow, the filter
    // in the rotated space's units over the layer's bounds and its shadow.
    var layerNode = Editor.prototype.layerNode;

    Editor.prototype.layerNode = function (l) {
        var n = layerNode.apply(this, arguments), s = n ? this.layerShadow(l) : null, b, r, id, g, f;

        if (!s || !(b = M.bounds([l]))) {
            return n;
        }

        r = M.shadowRegion(b, s);
        id = 'pgie-sh-' + (++ids);
        f = svg('filter', { id: id, filterUnits: 'userSpaceOnUse', x: r.x, y: r.y, width: r.w, height: r.h, 'color-interpolation-filters': 'sRGB' });
        f.appendChild(svg('feDropShadow', { dx: s.dx, dy: s.dy, stdDeviation: s.blur / 2, 'flood-color': s.color }));
        g = svg('g', { filter: 'url(#' + id + ')' });
        g.appendChild(f);
        g.appendChild(n);

        return g;
    };

    // The shadows drawn in node n, moved into a space turned by deg (a
    // layer's motion), falling the way they do at rest: each offset turned
    // back, the filter's area grown to hold it on any side. deg 0 puts them
    // back as they were. A shadow seen through glass is not the layer's.
    Editor.prototype.shadowsTurned = function (n, deg) {
        Array.prototype.forEach.call(n.querySelectorAll('feDropShadow'), function (d) {
            var f = d.parentNode, own = d.pgOwn, s, r;

            if (d.closest('mask') || d.closest('.pgie-glass')) {
                return;
            }

            if (!own) {
                own = d.pgOwn = { dx: Number(d.getAttribute('dx')) || 0, dy: Number(d.getAttribute('dy')) || 0 };

                // A text's area is a share of its box, wide on every side.
                if (f.getAttribute('filterUnits') === 'userSpaceOnUse') {
                    own.area = ['x', 'y', 'width', 'height'].map(function (k) { return Number(f.getAttribute(k)) || 0; });
                }
            }

            s = M.shadowTurned(own, deg);
            d.setAttribute('dx', s.dx);
            d.setAttribute('dy', s.dy);

            if (own.area) {
                r = deg ? Math.hypot(own.dx, own.dy) : 0;
                f.setAttribute('x', own.area[0] - r);
                f.setAttribute('y', own.area[1] - r);
                f.setAttribute('width', own.area[2] + 2 * r);
                f.setAttribute('height', own.area[3] + 2 * r);
            }
        });
    };

    // ---- the save's canvas ----

    // A shadowed layer onto g (paintLayers()): draw(c) paints it, with g's
    // transform and opacity, on a canvas of its own, which is put on g
    // with the shadow (a canvas shadow is in g's pixels, so its lengths
    // are scaled by g's transform).
    Editor.prototype.shadowPaint = function (g, s, draw) {
        var c = document.createElement('canvas'), m = g.getTransform(), k = Math.hypot(m.a, m.b) || 1, cg;

        c.width = g.canvas.width;
        c.height = g.canvas.height;
        cg = c.getContext('2d');
        cg.setTransform(m);
        cg.globalAlpha = g.globalAlpha;
        draw(cg);
        g.save();
        g.setTransform(1, 0, 0, 1, 0, 0);
        g.globalAlpha = 1;
        g.shadowColor = s.color;
        g.shadowBlur = s.blur * k;
        g.shadowOffsetX = s.dx * k;
        g.shadowOffsetY = s.dy * k;
        g.drawImage(c, 0, 0);
        g.restore();
        c.width = c.height = 0;
    };

    // ---- the panel ----

    // The Shadow part: tiles No shadow, Soft, Hard, Glow, each showing its
    // shadow; with one chosen and Details open, the colour control, then
    // Blurriness, Distance and Angle. shown is the shadow in px (or null),
    // unit the px the ready ones are made of (M.shadowUnit()), set(next,
    // live) the setter, next in px or null for none; live while a slider
    // moves, one undo step a drag. Answers the part and, open, the colour
    // control and the rows, each a part.
    Editor.prototype.shadowParts = function (shown, unit, set) {
        var self = this, now = M.shadowNorm(shown), kind = M.shadowKind(now), scrubbed = false, parts, out, color, polar, max;
        var kinds = [['none', t('shadowNone')], ['soft', t('shadowSoft')], ['hard', t('shadowHard')], ['glow', t('shadowGlow')]];
        var chosen = kinds.filter(function (k) { return k[0] === kind; })[0];
        var list = kinds.map(function (k) {
            // The tile's square casts its kind's shadow in the panel's ink
            // at the ready one's strength, seen in both themes.
            var on = (k[0] === kind), r = (k[0] === 'none') ? null : M.shadowReady(k[0], 40), a = r ? M.shadowHex(r.color) : null;
            var look = r ? 'box-shadow: ' + r.dx + 'px ' + r.dy + 'px ' + r.blur + 'px color-mix(in srgb, currentColor ' + Math.round(a.alpha * 100) + '%, transparent)' : null;

            return el('button', { type: 'button', class: 'pgie-ratio' + (on ? ' on' : ''), 'aria-pressed': on ? 'true' : 'false', 'data-shadow': k[0],
                onclick: function () {
                    if (!on) {
                        set((k[0] === 'none') ? null : M.shadowReady(k[0], unit), false);
                    }
                } }, [
                el('span', { class: 'pgie-ratio-shape' }, [el('i', { class: 'pgie-fk pgie-fk-' + ((k[0] === 'none') ? 'none' : 'sh'), style: look })]),
                el('span', { text: k[1] })
            ]);
        });
        var tiles = X.ratioTiles(t('shadow'), list);
        var done = function () {
            if (scrubbed) {
                scrubbed = false;
                self.history.key = null;
                self.render();
            }
        };
        var slide = function (label, value, top, next) {
            return X.slideRow({ label: label, min: 0, max: Math.max(top, Math.ceil(value)), step: 1, value: Math.round(value), unit: 'px',
                input: function (v) {
                    scrubbed = true;
                    set(next(v), true);
                },
                change: done });
        };

        tiles.classList.add('pgie-kinds4');
        parts = X.part(t('shadow'), [tiles], chosen[1]);
        parts.classList.add('pgie-shadow-part');
        out = [parts];

        if (!now) {
            return out;
        }

        parts.appendChild(el('button', { type: 'button', class: 'pgie-fold' + (this.shadowMore ? ' on' : ''), 'aria-expanded': this.shadowMore ? 'true' : 'false', onclick: function () {
            self.shadowMore = !self.shadowMore;
            self.renderPanel();
        } }, [el('span', { text: t('details') }), X.icon('chev')]));

        if (!this.shadowMore) {
            return out;
        }

        color = M.shadowHex(now.color) || { hex: '#000000', alpha: 1 };
        polar = M.shadowPolar(now);
        max = Math.max(4, Math.round(unit / 2));
        out.push(X.swatches(t('shadowColor'), color.hex, function (c, live) {
            var hex = M.hexParse(c);

            if (hex) {
                set(Object.assign({}, now, { color: M.shadowColor(hex, color.alpha) }), live);
            }

            if (!live) {
                self.history.key = null;
            }
        }));
        out.push(X.part(null, [
            slide(t('shadowBlur'), now.blur, max, function (v) { return Object.assign({}, now, { blur: v }); }),
            slide(t('shadowDistance'), polar.distance, max, function (v) { return M.shadowAt(now, v, polar.angle); }),
            // The angle in the value column, under the sliders' values.
            el('div', { class: 'pgie-slide' }, [el('span', { text: t('shadowAngle'), title: t('shadowAngle') }), el('span', { 'aria-hidden': 'true' }), X.numField({ value: polar.angle, label: t('shadowAngle'), unit: '°', min: 0, max: 359, small: true,
                live: function (v) {
                    scrubbed = true;
                    set(M.shadowAt(now, polar.distance, v), true);
                },
                change: function (v) {
                    if (scrubbed) {
                        done();
                        return;
                    }

                    set(M.shadowAt(now, polar.distance, v), false);
                    self.history.key = null;
                } })])
        ]));

        return out;
    };

    // The picked layers' shadow in px: each gets next (null takes it off).
    Editor.prototype.setShadow = function (picked, next, live) {
        var ids_ = picked.map(function (l) { return l.id; });

        this.change(function (doc) {
            doc.layers.forEach(function (l) {
                if (ids_.indexOf(l.id) < 0) {
                    return;
                }

                if (next) {
                    l.shadow = M.clone(next);
                } else {
                    delete l.shadow;
                }
            });
        }, live ? 'shadow' : null, !!live);

        if (!live) {
            this.history.key = null;
        }
    };

    // The Shadow part of picked layers (not texts) into body: the first
    // one's shadow, its ready ones made of its shadowUnit().
    Editor.prototype.layersShadow = function (body, picked) {
        var self = this, first = picked[0];

        this.shadowParts(first.shadow, M.shadowUnit(first, M.saveBox(this.doc)), function (next, live) {
            self.setShadow(picked, next, live);
        }).forEach(function (n) { body.appendChild(n); });
    };

    // Whether every picked layer takes a shadow from these panels: a drawn
    // one (Draw's panel adds it) is left out here.
    function gained(self, picked) {
        return !!picked.length && picked.every(function (l) { return self.shadowGains(l); });
    }

    // Draw's style, for its tool and Select, ends with the selection's
    // Shadow; what is drawn next takes none.
    var drawStyle = Editor.prototype.drawStyle;

    Editor.prototype.drawStyle = function (body, layers) {
        drawStyle.apply(this, arguments);

        if (layers && layers.length) {
            this.layersShadow(body, layers);
        }
    };

    // Select's panel of pictures, stickers, icons, elements and frames
    // ends with their Shadow (a picture had no panel of its own).
    GAINS.forEach(function (type) {
        var own = Editor.layerTypes[type], panel = own ? own.panel : null;

        if (!own) {
            return;
        }

        own.panel = function (body, layers) {
            if (panel) {
                panel.apply(this, arguments);
            }

            if (gained(this, layers)) {
                this.layersShadow(body, layers);
            }
        };
    });

    // The Sticker tool's panel ends with the selection's Shadow.
    var stickerPanel = Editor.panels.sticker;

    Editor.panels.sticker = function (body) {
        var picked = this.selected();

        stickerPanel.call(this, body);

        if (gained(this, picked)) {
            this.layersShadow(body, picked);
        }
    };

    Editor.inits.push(function () {
        this.shadowMore = false;
    });
}(window.PgImageEditor.parts));
