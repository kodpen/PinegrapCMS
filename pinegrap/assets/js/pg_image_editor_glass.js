/**
 * Pinegrap - Enterprise Website Platform
 *
 * Image editor: glass on a drawn rect or ellipse (fill 'glass', l.glass).
 * What lies under the layer shows again inside its shape, blurred; the
 * draw part lays the tint and the edge light over it. On the stage a
 * <use> of the lower layers' group (with the ground or the photo under
 * them) through an SVG blur, under an alpha mask of the layer's shape; on
 * a canvas (saves, frames, video) the canvas drawn so far through
 * filter: blur(), or M.glassBlurPixels() where a canvas has no filter,
 * cut to the shape. Over a photo the save premixes it (M.premixNeeded()).
 * The Fill part's Glass tile and its rows: Blurriness, Glass tint with
 * its Strength, Edge light.
 *
 * A part of window.PgImageEditor, bundled after pg_image_editor_texture.js
 * (pg_js_bundles()), whose textureHere() it shares; it hangs its code on
 * the editor through PgImageEditor.parts (docs/memory/ui/image-editor-parts.md).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2026 Erdal Güral. All rights reserved.
 * @license     Proprietary, see license-editors.txt
 */

(function (X) {
    'use strict';

    var Editor = X.Editor, M = X.M, t = X.t, el = X.el, SVGNS = X.SVGNS, ids = 0;

    function svg(name, attrs) {
        var n = document.createElementNS(SVGNS, name);

        Object.keys(attrs || {}).forEach(function (k) {
            n.setAttribute(k, String(attrs[k]));
        });

        return n;
    }

    function canvas(w, h) {
        var c = document.createElement('canvas');

        c.width = Math.max(1, w);
        c.height = Math.max(1, h);

        return c;
    }

    // Whether glass is drawn and offered: where a texture is (a blank
    // canvas, a photo whose save premixes), never on an opened SVG file,
    // whose markup cannot keep a blur of what lies under a shape.
    Editor.prototype.glassHere = function () {
        return this.textureHere();
    };

    // Whether the Fill part offers Glass for shown (a layer, or what the
    // tool draws next): a rect or an ellipse, where glassHere().
    Editor.prototype.glassOffered = function (shown) {
        return !!shown && (M.GLASS_KINDS.indexOf(shown.type) >= 0) && this.glassHere();
    };

    // ---- the stage ----

    // What the stage shows under the layers, as SVG in the rotated space:
    // a blank canvas's ground (X.groundSvg()), or the photo at its place
    // with its colour step; null when there is neither.
    Editor.prototype.glassBackdrop = function () {
        var a = this.doc.artboard, img = this.img, m, n;

        if (a) {
            return X.groundSvg(a);
        }

        if (!img || !img.src) {
            return null;
        }

        m = M.placedMatrix(this.doc);
        n = svg('image', { href: img.src, width: img.naturalWidth, height: img.naturalHeight, preserveAspectRatio: 'none',
            transform: 'matrix(' + m.map(function (v) { return Math.round(v * 1e6) / 1e6; }).join(' ') + ')' });

        if (img.style.filter) {
            n.style.filter = img.style.filter;
        }

        return n;
    };

    // The group a glass layer's <use> shows: the backdrop, then everything
    // drawn before its node g, each by a <use> of its own (an id is given
    // where it has none); a parent group of g (a blended group) is copied
    // without its children around the ones before g inside it.
    Editor.prototype.glassBelow = function (g) {
        var src = svg('g', { id: 'pgie-gl-s' + (++ids) }), into = src, chain = [], back = this.glassBackdrop(), n, sib, wrap;

        if (back) {
            src.appendChild(back);
        }

        for (n = g; n && (n !== this.layersSvg); n = n.parentNode) {
            chain.unshift(n);
        }

        chain.forEach(function (node) {
            for (sib = node.parentNode.firstChild; sib && (sib !== node); sib = sib.nextSibling) {
                if ((sib.nodeType !== 1) || (sib.localName === 'defs')) {
                    continue;
                }

                if (!sib.id) {
                    sib.id = 'pgie-gl-n' + (++ids);
                }

                into.appendChild(svg('use', { href: '#' + sib.id }));
            }

            if (node !== g) {
                wrap = node.cloneNode(false);
                wrap.removeAttribute('id');
                into.appendChild(wrap);
                into = wrap;
            }
        });

        return src;
    };

    // A glass layer's backdrop, put first in its <g> (g, the node's group
    // in the stage's SVG): the lower layers' group blurred by glass's
    // length, under an alpha mask of the layer's cut shape (eraser and
    // turn included), at the layer's opacity. The layer's own node then
    // lays the tint and the edge over it.
    Editor.prototype.glassNode = function (l, gl, g) {
        var box = M.saveBox(this.doc), sd = M.glassBlurPx(gl, box), id = ++ids, look = M.groupLook(l);
        var pad = 3 * sd + 2, area = { x: box.x - pad, y: box.y - pad, width: box.w + 2 * pad, height: box.h + 2 * pad };
        var out = svg('g', { class: 'pgie-glass', 'pointer-events': 'none' }), defs = svg('defs'), src = this.glassBelow(g);
        var mask = svg('mask', Object.assign({ id: 'pgie-gl-m' + id, maskUnits: 'userSpaceOnUse' }, area)), cut = this.layerNode(M.glassCut(look));
        var shown = svg('g', { mask: 'url(#pgie-gl-m' + id + ')' }), use = svg('use', { href: '#' + src.getAttribute('id') }), filter;

        mask.style.maskType = 'alpha';

        if (cut) {
            mask.appendChild(cut);
        }

        defs.appendChild(src);
        defs.appendChild(mask);

        // The blur on the <use>, the mask on its group: blurred, then cut.
        if (sd > 0) {
            filter = svg('filter', Object.assign({ id: 'pgie-gl-f' + id, filterUnits: 'userSpaceOnUse', 'color-interpolation-filters': 'sRGB' }, area));
            filter.appendChild(svg('feGaussianBlur', { stdDeviation: sd }));
            defs.appendChild(filter);
            use.setAttribute('filter', 'url(#pgie-gl-f' + id + ')');
        }

        shown.appendChild(use);

        if ((look.opacity !== undefined) && (look.opacity < 1)) {
            out.setAttribute('opacity', look.opacity);
        }

        out.appendChild(defs);
        out.appendChild(shown);

        return out;
    };

    // The stage: after the layers are drawn, each visible glass layer,
    // bottom first, gets its backdrop under its node. The views list holds
    // the drawing itself, so its entry becomes this one.
    var renderLayers = Editor.prototype.renderLayers, at = Editor.views.indexOf(renderLayers);

    Editor.prototype.renderLayers = function () {
        var self = this, dirty = this.layersDirty;

        renderLayers.apply(this, arguments);

        if (!dirty || !this.glassHere()) {
            return;
        }

        this.doc.layers.forEach(function (l) {
            var g = self.layerGroups[l.id], gl = (g && !l.hidden) ? M.glassOf(l) : null;

            if (gl) {
                g.pgGlass = self.glassNode(l, gl, g);
                g.insertBefore(g.pgGlass, g.firstChild);
            }
        });
    };

    // The backdrop in l's group g as the layer moves (motionGroup(), st its
    // state at the playhead): what lies beneath stays where it is while the
    // shape moves over it, so its <use> undoes g's transform; the blur
    // grows with the layer, and it fades in with a drawn stroke's fill, as
    // on a canvas (glassPaint()).
    Editor.prototype.glassMoved = function (g, l, st) {
        var use = g.pgGlass.lastChild.firstChild, blur = g.pgGlass.querySelector('feGaussianBlur'), scale = Number(st.scale) || 0;
        var cx = (Number(l.x) || 0) + (Number(l.w) || 0) / 2, cy = (Number(l.y) || 0) + (Number(l.h) || 0) / 2;

        if (scale && (st.x || st.y || st.rot || (scale !== 1))) {
            use.setAttribute('transform', 'translate(' + cx + ' ' + cy + ') scale(' + (1 / scale) + ') rotate(' + (-st.rot) + ') translate(' + (-cx - st.x) + ' ' + (-cy - st.y) + ')');
        } else {
            use.removeAttribute('transform');
        }

        if (blur) {
            blur.setAttribute('stdDeviation', String(M.glassBlurPx(M.glassOf(l), M.saveBox(this.doc)) * (scale || 1)));
        }

        g.pgGlass.lastChild.setAttribute('opacity', String((st.draw < 1) ? Math.max(0, st.draw) : 1));
    };

    if (at >= 0) {
        Editor.views[at] = Editor.prototype.renderLayers;
    }

    // ---- the canvas ----

    // The pixel rectangle of g's canvas the layer l covers, grown by pad
    // and cut to the canvas; null for the whole canvas (a moving layer).
    function areaOf(g, l, pad) {
        var m = g.getTransform(), W = g.canvas.width, H = g.canvas.height, xs, ys, x0, y0, x1, y1;

        if (!l) {
            return { x: 0, y: 0, w: W, h: H };
        }

        xs = [];
        ys = [];
        M.corners(l).forEach(function (p) {
            xs.push(m.a * p[0] + m.c * p[1] + m.e);
            ys.push(m.b * p[0] + m.d * p[1] + m.f);
        });
        x0 = Math.max(0, Math.floor(Math.min.apply(null, xs) - pad));
        y0 = Math.max(0, Math.floor(Math.min.apply(null, ys) - pad));
        x1 = Math.min(W, Math.ceil(Math.max.apply(null, xs) + pad));
        y1 = Math.min(H, Math.ceil(Math.max.apply(null, ys) + pad));

        return ((x1 > x0) && (y1 > y0)) ? { x: x0, y: y0, w: x1 - x0, h: y1 - y0 } : null;
    }

    // Glass gl onto g before its layer is painted (paintLayers()): mode
    // 'full' blurs what g holds so far and keeps it inside the shape that
    // cut(c) paints (with g's transform); 'cut' puts the shape alone,
    // opaque, for a premixed overlay's alpha. l is the layer at rest (its
    // area), null when it moves. g's opacity applies as it is put. under is
    // the canvas to blur where g is a blend's own canvas, which holds none
    // of what lies beneath (blendPaint()); it is emptied here.
    Editor.prototype.glassPaint = function (g, gl, mode, l, cut, under) {
        var src = under || g.canvas, m = g.getTransform(), k = Math.hypot(m.a, m.b) || 1, sd = M.glassBlurPx(gl, M.saveBox(this.doc)) * k;
        var r = areaOf(g, l, 3 * sd + 2 + 2 * k), c, cg, b, bg, img;

        if (!r) {
            return;
        }

        c = canvas(r.w, r.h);
        cg = c.getContext('2d');
        cg.setTransform(m.a, m.b, m.c, m.d, m.e - r.x, m.f - r.y);
        cut(cg);

        if (mode === 'full') {
            b = canvas(r.w, r.h);
            bg = b.getContext('2d');

            if (sd > 0 && ('filter' in bg)) {
                bg.filter = 'blur(' + sd + 'px)';
                bg.drawImage(src, r.x, r.y, r.w, r.h, 0, 0, r.w, r.h);
                bg.filter = 'none';
            } else {
                bg.drawImage(src, r.x, r.y, r.w, r.h, 0, 0, r.w, r.h);

                if (sd > 0) {
                    img = bg.getImageData(0, 0, r.w, r.h);
                    M.glassBlurPixels(img.data, r.w, r.h, sd);
                    bg.putImageData(img, 0, 0);
                }
            }

            bg.globalCompositeOperation = 'destination-in';
            bg.drawImage(c, 0, 0);
            c.width = c.height = 0;
            c = b;
        }

        g.save();
        g.setTransform(1, 0, 0, 1, 0, 0);
        g.drawImage(c, r.x, r.y);
        g.restore();
        c.width = c.height = 0;

        if (under) {
            under.width = under.height = 0;
        }
    };

    // ---- the panel ----

    // Glass's rows under the Fill part's tiles: Blurriness, Glass tint (the
    // colour control) with its Strength, and Edge light. set(next, live)
    // as the Fill part's 'glass'; a drag is one undo step.
    Editor.prototype.glassParts = function (glass, set) {
        var self = this, now = M.glassNorm(glass) || M.clone(M.GLASS_DEFAULT), scrubbed = false;
        var with_ = function (patch) { return Object.assign({}, now, patch); };
        var done = function () {
            if (scrubbed) {
                scrubbed = false;
                self.history.key = null;
                self.render();
            }
        };
        var slide = function (label, value, max, unit, next) {
            return X.slideRow({ label: label, min: 0, max: max, value: value, unit: unit,
                input: function (v) {
                    scrubbed = true;
                    set(next(v), true);
                },
                change: done });
        };
        var tint = X.swatches(t('glassTint'), now.tint.color, function (c, live) {
            var hex = M.hexParse(c);

            if (hex) {
                set(with_({ tint: { color: hex, amount: now.tint.amount } }), live);
            }

            if (!live) {
                self.history.key = null;
            }
        });

        tint.appendChild(slide(t('glassStrength'), now.tint.amount, M.GLASS_TINT_MAX, '%', function (v) { return with_({ tint: { color: now.tint.color, amount: v } }); }));

        return [
            X.part(null, [slide(t('glassBlur'), now.blur, M.GLASS_BLUR_MAX, '', function (v) { return with_({ blur: v }); })]),
            tint,
            X.part(null, [X.iconRow(t('glassEdge'), [{ label: t('glassEdge'), on: now.edge, onClick: function () {
                set(with_({ edge: !now.edge }), false);
            } }])])
        ];
    };

    // The Fill part of a rect or an ellipse gains the Glass tile; chosen,
    // its rows follow the part.
    var fillPart = Editor.prototype.fillPart;

    Editor.prototype.fillPart = function (label, shown, set, opts) {
        var parts, kinds, tiles;

        if (opts || !this.glassOffered(shown)) {
            return fillPart.apply(this, arguments);
        }

        kinds = [['none', t('fillNone')], ['solid', t('fillSolid')], ['soft', t('fillSoft')], ['gradient', t('fillGradient')], ['glass', t('fillGlass')]];
        parts = fillPart.call(this, label, shown, set, { kinds: kinds });
        tiles = parts[0].querySelector('.pgie-ratios');

        if (tiles) {
            tiles.classList.add('pgie-kinds5');
        }

        if (shown.fill === 'glass') {
            parts = parts.concat(this.glassParts(shown.glass || this.drawDefaults.glass, function (next, live) { set('glass', next, live); }));
        }

        return parts;
    };
}(window.PgImageEditor.parts));
