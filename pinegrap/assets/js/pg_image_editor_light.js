/**
 * Pinegrap - Enterprise Website Platform
 *
 * Image editor: a layer's soft edge (l.soft) and inner light (l.innerLight,
 * the model's LIGHT section), on drawn layers, texts, pictures, stickers,
 * icons, elements and photo frames. Each type's node() and paint() are
 * wrapped, so the stage, a save, an animation's frame, a thumbnail and an
 * exported SVG draw the same: on the stage an SVG filter around the
 * layer's node (lightNode()), on a canvas the same steps with canvas
 * operations on canvases of the layer's own size (lightPaint()). Both work
 * in the layer's space, so a motion moves, turns and scales the look with
 * the layer, and a clipping mask cuts it. A drawn layer's or a text's own
 * shadow falls from the finished look. The panel's two parts after Shadow:
 * the Soft edge slider row, and Inner light's tiles None, Slight, Strong
 * with their Details.
 *
 * A part of window.PgImageEditor, bundled after pg_image_editor_shadow.js
 * and every layer type it wraps (pg_js_bundles()); it hangs its code on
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

    var Editor = X.Editor, M = X.M, SVGNS = X.SVGNS, el = X.el, t = X.t, ids = 0;

    // The most pixels a layer's own canvas takes; a larger one is drawn at
    // a smaller scale (a phone browser refuses more).
    var MOST = 16e6;

    function svg(name, attrs) {
        var n = document.createElementNS(SVGNS, name);

        Object.keys(attrs || {}).forEach(function (k) {
            n.setAttribute(k, String(attrs[k]));
        });

        return n;
    }

    // Whether layer l's soft edge or inner light is drawn: a type that has
    // them; on an opened SVG file only those its save draws through node()
    // (shadowGains() names the others).
    Editor.prototype.lightHere = function (l) {
        return M.lightOn(l) && (!this.svgFileId || (l.type === 'text') || (l.type === 'path') || (M.DRAW_KINDS.indexOf(l.type) >= 0));
    };

    // ---- what the layer draws without the two looks ----

    // The layer drawn alone: opaque, without its own shadow and the two
    // looks. Opacity and shadow are laid on the finished look.
    function bareOf(l) {
        var o = Object.assign({}, l, { opacity: 1 });

        delete o.soft;
        delete o.innerLight;

        if ((l.type === 'text') || (l.type === 'path') || (M.DRAW_KINDS.indexOf(l.type) >= 0)) {
            delete o.shadow;
        }

        return o;
    }

    // The shadow a drawn layer or a text casts itself, in the layer's px;
    // null for none and for the types whose shadow the Shadow part draws.
    function ownShadow(l) {
        if (l.type === 'text') {
            return M.textEffects(l).shadow;
        }

        return ((l.type === 'path') || (M.DRAW_KINDS.indexOf(l.type) >= 0)) ? M.shadowNorm(l.shadow) : null;
    }

    // The box l's own drawing stays inside, in the rotated space: its
    // bounds with its line, a text's outline and copies, and what an
    // element paints past its geometry.
    Editor.prototype.lightBox = function (l) {
        var b = M.drawnBounds(l), grow = 2, fx, f;

        if (l.type === 'text') {
            fx = M.textEffects(l);
            grow += (Number(l.size) || 0) + (fx.outline ? fx.outline.width : 0) + M.textEffectReach(fx);
        } else if ((l.type === 'svg') && l.vb && M.svgFrame) {
            f = M.svgFrame(l, this.doc.svgDefs || '', this.doc.svgRootId || '');
            grow += Math.hypot(f.w - l.w, f.h - l.h) / 2;
        } else {
            grow += Number(l.stroke) || 0;
        }

        return { x: b.x - grow, y: b.y - grow, w: b.w + 2 * grow, h: b.h + 2 * grow };
    };

    function grown(b, by) {
        return { x: b.x - by, y: b.y - by, w: b.w + 2 * by, h: b.h + 2 * by };
    }

    // ---- the stage ----

    // The filter of layer l over the area box: the inner light on what the
    // layer draws, then the soft edge.
    function lightFilter(l, box) {
        var f = svg('filter', { id: 'pgie-lt-' + (++ids), filterUnits: 'userSpaceOnUse', x: box.x, y: box.y, width: box.w, height: box.h, 'color-interpolation-filters': 'sRGB' });
        var p = M.innerPx(l), sd = M.softPx(l), src = 'SourceGraphic';
        var add = function (name, attrs) {
            var n = svg(name, attrs);

            f.appendChild(n);

            return n;
        };
        var alpha = function (from, slope, intercept, to) {
            add('feComponentTransfer', { 'in': from, result: to }).appendChild(svg('feFuncA', { type: 'linear', slope: slope, intercept: intercept }));
        };
        // One edge: where the alpha shifted one way lies past the alpha
        // shifted the other, in a colour, laid inside the drawing.
        var edge = function (name, one, two, color, strength) {
            if (!strength) {
                return;
            }

            add('feFlood', { 'flood-color': color, 'flood-opacity': strength, result: name + 'c' });
            add('feComposite', { 'in': one, in2: two, operator: 'out', result: name + 'm' });
            add('feComposite', { 'in': name + 'c', in2: name + 'm', operator: 'in', result: name + 'e' });
            add('feComposite', { 'in': name + 'e', in2: src, operator: 'atop', result: name });
            src = name;
        };

        if (p) {
            alpha('SourceAlpha', M.INNER_LIFT, 0, 'lift');
            add('feGaussianBlur', { 'in': 'lift', stdDeviation: p.sd, result: 'blur' });
            add('feOffset', { 'in': 'blur', dx: p.dx, dy: p.dy, result: 'to' });
            add('feOffset', { 'in': 'blur', dx: -p.dx, dy: -p.dy, result: 'from' });
            edge('shade', 'from', 'to', M.INNER_SHADE, p.shade);
            edge('light', 'to', 'from', M.INNER_LIGHT, p.light);
        }

        if (sd && M.softInside(l.type)) {
            // The inside stays sharp: the alpha runs from 0 at the edge.
            add('feGaussianBlur', { 'in': 'SourceAlpha', stdDeviation: sd, result: 'soft' });
            alpha('soft', 2, -1, 'fade');
            add('feComposite', { 'in': src, in2: 'fade', operator: 'in' });
        } else if (sd) {
            add('feGaussianBlur', { 'in': src, stdDeviation: sd });
        }

        return f;
    }

    // n inside a group carrying filter f and an opacity.
    function filtered(n, f, opacity) {
        var g = svg('g');

        if (f) {
            g.setAttribute('filter', 'url(#' + f.getAttribute('id') + ')');
            g.appendChild(f);
        }

        if ((opacity !== undefined) && (opacity < 1)) {
            g.setAttribute('opacity', opacity);
        }

        g.appendChild(n);

        return g;
    }

    // A layer with one of the two looks as SVG: node(o) draws it alone. A
    // text's opacity covers its shadow, a drawn layer's shadow falls from
    // the see-through drawing, as each does without the looks.
    Editor.prototype.lightNode = function (l, node) {
        var o = bareOf(l), n = node.call(this, o), s, box, r, f;

        // A text keeps its box up with its layout as it is drawn.
        if (l.type === 'text') {
            l.x = o.x;
            l.w = o.w;
            l.h = o.h;
        }

        if (!n) {
            return n;
        }

        s = ownShadow(l);
        box = grown(this.lightBox(o), M.lightReach(l));
        n = filtered(n, lightFilter(l, box), (l.type === 'text') ? 1 : l.opacity);

        if (s) {
            r = M.shadowRegion(box, s);
            f = svg('filter', { id: 'pgie-lt-' + (++ids), filterUnits: 'userSpaceOnUse', x: r.x, y: r.y, width: r.w, height: r.h, 'color-interpolation-filters': 'sRGB' });
            f.appendChild(svg('feDropShadow', { dx: s.dx, dy: s.dy, stdDeviation: s.blur / 2, 'flood-color': s.color }));
            n = filtered(n, f);
        }

        return ((l.type === 'text') && (l.opacity !== undefined) && (l.opacity < 1)) ? filtered(n, null, l.opacity) : n;
    };

    // ---- the save's canvas ----

    function canvas(w, h) {
        var c = document.createElement('canvas');

        c.width = w;
        c.height = h;

        return c;
    }

    function free(c) {
        c.width = c.height = 0;
    }

    // The deviation a blur keeps on a smaller canvas (px): a wider one is
    // made at half the size, a quarter and so on. Nothing finer than the
    // blur is lost, and a large layer takes a small part of the time.
    var LEAST = 8;

    // Canvas c blurred by the standard deviation sd (px), on a canvas k
    // times its size (1, 1/2, 1/4 …): { canvas, k }. lift doubles its alpha
    // first, that many times over (M.INNER_LIFT). Where a canvas has no
    // filter it blurs as glass does (M.glassBlurPixels()).
    function blurred(c, sd, lift) {
        var small = c, k = 1, half, b, g, img, i;

        while (sd * k / 2 >= LEAST) {
            half = canvas(Math.ceil(small.width / 2), Math.ceil(small.height / 2));
            half.getContext('2d').drawImage(small, 0, 0, small.width / 2, small.height / 2);

            if (small !== c) {
                free(small);
            }

            small = half;
            k /= 2;
        }

        if (lift && (small === c)) {
            small = canvas(c.width, c.height);
            small.getContext('2d').drawImage(c, 0, 0);
        }

        for (i = lift || 1; i > 1; i /= 2) {
            doubled(small.getContext('2d'));
        }

        b = canvas(small.width, small.height);
        g = b.getContext('2d');

        if ('filter' in g) {
            g.filter = 'blur(' + (sd * k) + 'px)';
            g.drawImage(small, 0, 0);
            g.filter = 'none';
        } else {
            g.drawImage(small, 0, 0);
            img = g.getImageData(0, 0, b.width, b.height);
            M.glassBlurPixels(img.data, b.width, b.height, sd * k);
            g.putImageData(img, 0, 0);
        }

        if (small !== c) {
            free(small);
        }

        return { canvas: b, k: k };
    }

    // Canvas b (blurred(), k times the size) drawn over the whole of g.
    function whole(g, b, k) {
        g.drawImage(b, 0, 0, b.width / k, b.height / k);
    }

    // Every alpha of c doubled, at most opaque.
    function doubled(g) {
        g.globalCompositeOperation = 'lighter';
        g.drawImage(g.canvas, 0, 0);
        g.globalCompositeOperation = 'source-over';
    }

    // The inner light p (M.innerPx()) laid inside what canvas c holds, k px
    // to the layer's unit: lightFilter()'s steps.
    function innerOn(c, p, k) {
        var cg = c.getContext('2d'), b = blurred(c, p.sd * k, M.INNER_LIFT), m, mg;
        var edge = function (sign, color, strength) {
            var dx = sign * p.dx * k * b.k, dy = sign * p.dy * k * b.k;

            if (!strength) {
                return;
            }

            mg.globalCompositeOperation = 'copy';
            mg.drawImage(b.canvas, dx, dy);
            mg.globalCompositeOperation = 'destination-out';
            mg.drawImage(b.canvas, -dx, -dy);
            mg.globalCompositeOperation = 'source-in';
            mg.globalAlpha = strength;
            mg.fillStyle = color;
            mg.fillRect(0, 0, m.width, m.height);
            mg.globalAlpha = 1;
            whole(cg, m, b.k);
        };

        m = canvas(b.canvas.width, b.canvas.height);
        mg = m.getContext('2d');
        cg.setTransform(1, 0, 0, 1, 0, 0);
        cg.globalCompositeOperation = 'source-atop';
        edge(-1, M.INNER_SHADE, p.shade);
        edge(1, M.INNER_LIGHT, p.light);
        cg.globalCompositeOperation = 'source-over';
        free(b.canvas);
        free(m);
    }

    // Canvas c with its edge soft by sd px; inside keeps what is drawn
    // sharp and lets only the alpha run from 0 at the edge. Answers the
    // canvas that holds it.
    function softOn(c, sd, inside) {
        var b = blurred(c, sd), i = canvas(c.width, c.height), g = i.getContext('2d');

        if (!inside) {
            whole(g, b.canvas, b.k);
            free(b.canvas);
            free(c);

            return i;
        }

        g.fillRect(0, 0, i.width, i.height);
        g.globalCompositeOperation = 'destination-out';
        whole(g, b.canvas, b.k);
        doubled(g);
        free(b.canvas);
        g = c.getContext('2d');
        g.setTransform(1, 0, 0, 1, 0, 0);
        g.globalCompositeOperation = 'destination-out';
        g.drawImage(i, 0, 0);
        g.globalCompositeOperation = 'source-over';
        free(i);

        return c;
    }

    // The part of box (the layer's space) that can reach g's canvas under
    // its transform, with reach round it, as a pixel grid: x, y, the scales
    // kx and ky, w and h in px. Unturned, the grid is g's own, so laying it
    // back moves no pixel. null where nothing shows.
    function gridOf(g, box, reach) {
        var m = g.getTransform(), kx = Math.hypot(m.a, m.b), ky = Math.hypot(m.c, m.d), det = m.a * m.d - m.b * m.c, xs = [], ys = [], x0, y0, x1, y1, less;

        if (!det || !isFinite(det)) {
            return null;
        }

        [[0, 0], [g.canvas.width, 0], [0, g.canvas.height], [g.canvas.width, g.canvas.height]].forEach(function (p) {
            var dx = p[0] - m.e, dy = p[1] - m.f;

            xs.push((m.d * dx - m.c * dy) / det);
            ys.push((m.a * dy - m.b * dx) / det);
        });
        x0 = Math.max(box.x, Math.min.apply(null, xs) - reach);
        y0 = Math.max(box.y, Math.min.apply(null, ys) - reach);
        x1 = Math.min(box.x + box.w, Math.max.apply(null, xs) + reach);
        y1 = Math.min(box.y + box.h, Math.max.apply(null, ys) + reach);

        if ((x1 <= x0) || (y1 <= y0)) {
            return null;
        }

        less = Math.min(1, Math.sqrt(MOST / ((x1 - x0) * kx * (y1 - y0) * ky)));

        if (less < 1) {
            kx *= less;
            ky *= less;
        } else if (!m.b && !m.c && (m.a > 0) && (m.d > 0)) {
            x0 = (Math.floor(m.a * x0 + m.e) - m.e) / m.a;
            y0 = (Math.floor(m.d * y0 + m.f) - m.f) / m.d;
        }

        return { x: x0, y: y0, kx: kx, ky: ky, w: Math.max(1, Math.ceil((x1 - x0) * kx)), h: Math.max(1, Math.ceil((y1 - y0) * ky)) };
    }

    // A layer with one of the two looks onto g: paint(c, o) draws it alone
    // on a canvas of its own in the layer's space, the looks are laid on
    // there, then its shadow, and the whole goes on g with its transform
    // and opacity.
    Editor.prototype.lightPaint = function (g, l, paint) {
        var o = bareOf(l), s = ownShadow(l), reach = M.lightReach(l), text = (l.type === 'text'), at = g.getTransform(), box, r, k, c, cg, w, p, sd;

        // The shadow is laid on in the layer's space: turned back where a
        // motion turns that space.
        if (s && at.b) {
            s = M.shadowTurned(s, Math.atan2(at.b, at.a) * 180 / Math.PI);
        }

        // The box the text is laid out in, not one estimated elsewhere.
        if (text && this.textLayout) {
            Object.assign(o, M.textFit(o, this.textLayout(o)));
        }

        box = grown(this.lightBox(o), reach);
        r = gridOf(g, s ? M.shadowRegion(box, s) : box, reach + (s ? 1.5 * s.blur + Math.hypot(s.dx, s.dy) : 0));

        if (!r) {
            return;
        }

        c = canvas(r.w, r.h);
        cg = c.getContext('2d');
        cg.setTransform(r.kx, 0, 0, r.ky, -r.x * r.kx, -r.y * r.ky);
        // What a type's painter leaves set (a clip, a shadow) ends with it.
        cg.save();
        paint.call(this, cg, o);
        cg.restore();
        k = Math.sqrt(r.kx * r.ky);
        p = M.innerPx(l);
        sd = M.softPx(l) * k;

        if (p) {
            innerOn(c, p, k);
        }

        if (sd) {
            c = softOn(c, sd, M.softInside(l.type));
        }

        g.save();

        if (s) {
            w = canvas(r.w, r.h);
            cg = w.getContext('2d');
            cg.globalAlpha = text ? 1 : g.globalAlpha;
            cg.shadowColor = s.color;
            cg.shadowBlur = s.blur * k;
            cg.shadowOffsetX = s.dx * k;
            cg.shadowOffsetY = s.dy * k;
            cg.drawImage(c, 0, 0);
            free(c);
            c = w;
            g.globalAlpha = text ? g.globalAlpha : 1;
        }

        g.drawImage(c, r.x, r.y, r.w / r.kx, r.h / r.ky);
        g.restore();
        free(c);
    };

    // ---- the layer types ----

    // Each type with the two looks draws through them; a layer without one
    // is drawn as before.
    M.LIGHT_KINDS.forEach(function (kind) {
        var type = Editor.layerTypes[kind], node, paint;

        if (!type || !type.node || !type.paint) {
            return;
        }

        node = type.node;
        paint = type.paint;

        type.node = function (l) {
            return this.lightHere(l) ? this.lightNode(l, node) : node.apply(this, arguments);
        };
        type.paint = function (g, l) {
            if (this.lightHere(l)) {
                this.lightPaint(g, l, paint);
            } else {
                paint.apply(this, arguments);
            }
        };
    });

    // ---- the panel ----

    // One of the two fields of the picked layers: null or 0 takes it off;
    // live while a slider moves, one undo step a drag.
    Editor.prototype.setLight = function (picked, field, next, live) {
        var ids_ = picked.map(function (l) { return l.id; });

        this.change(function (doc) {
            doc.layers.forEach(function (l) {
                if (ids_.indexOf(l.id) < 0) {
                    return;
                }

                if (next) {
                    l[field] = M.clone(next);
                } else {
                    delete l[field];
                }
            });
        }, live ? 'light-' + field : null, !!live);

        if (!live) {
            this.history.key = null;
        }
    };

    // The two parts for the picked layers, the first one's values shown.
    Editor.prototype.lightParts = function (picked) {
        var self = this, first = picked[0], now = M.innerNorm(first.innerLight), kind = M.innerKind(now), scrubbed = false, out, head;
        var kinds = [['none', t('innerNone')], ['light', t('innerSlight')], ['strong', t('innerStrong')]];
        var chosen = kinds.filter(function (k) { return k[0] === kind; })[0];
        var done = function () {
            if (scrubbed) {
                scrubbed = false;
                self.history.key = null;
                self.render();
            }
        };
        var set = function (field, next) {
            scrubbed = true;
            self.setLight(picked, field, next, true);
        };
        var row = function (label, field, min, unit) {
            return X.slideRow({ label: label, min: min, max: 100, value: now[field], unit: unit, zero: M.INNER_READY.light[field],
                input: function (v) {
                    var next = Object.assign({}, now);

                    next[field] = v;
                    now = next;
                    set('innerLight', next);
                },
                change: done });
        };

        out = [X.part(null, [X.slideRow({ label: t('softEdge'), min: 0, max: 100, value: M.softOf(first), unit: '%',
            input: function (v) { set('soft', v); },
            change: done })])];
        out[0].classList.add('pgie-soft-part');

        head = X.part(t('innerLight'), [X.ratioTiles(t('innerLight'), kinds.map(function (k) {
            var on = (k[0] === kind);

            return el('button', { type: 'button', class: 'pgie-ratio' + (on ? ' on' : ''), 'aria-pressed': on ? 'true' : 'false', 'data-inner': k[0],
                onclick: function () {
                    if (!on) {
                        // Another tile keeps the side the light comes from.
                        self.setLight(picked, 'innerLight', (k[0] === 'none') ? null : Object.assign({}, M.INNER_READY[k[0]], now ? { angle: now.angle } : {}), false);
                    }
                } }, [
                el('span', { class: 'pgie-ratio-shape' }, [el('i', { class: 'pgie-fk pgie-fk-' + ((k[0] === 'none') ? 'none' : 'il pgie-fk-il-' + k[0]) })]),
                el('span', { text: k[1] })
            ]);
        }), true)], chosen[1]);
        head.classList.add('pgie-inner-part');
        out.push(head);

        if (!now) {
            return out;
        }

        head.appendChild(el('button', { type: 'button', class: 'pgie-fold' + (this.innerMore ? ' on' : ''), 'aria-expanded': this.innerMore ? 'true' : 'false', onclick: function () {
            self.innerMore = !self.innerMore;
            self.renderPanel();
        } }, [el('span', { text: t('details') }), X.icon('chev')]));

        if (!this.innerMore) {
            return out;
        }

        out.push(X.part(null, [
            row(t('innerLit'), 'light', 0, '%'),
            row(t('innerShaded'), 'shade', 0, '%'),
            row(t('innerSize'), 'size', 1, '%'),
            // The angle in the value column, under the sliders' values.
            el('div', { class: 'pgie-slide' }, [el('span', { text: t('innerAngle'), title: t('innerAngle') }), el('span', { 'aria-hidden': 'true' }), X.numField({ value: now.angle, label: t('innerAngle'), unit: '°', min: 0, max: 359, small: true,
                live: function (v) {
                    now = Object.assign({}, now, { angle: v });
                    set('innerLight', now);
                },
                change: function (v) {
                    if (scrubbed) {
                        done();
                        return;
                    }

                    self.setLight(picked, 'innerLight', Object.assign({}, now, { angle: v }), false);
                } })])
        ]));

        return out;
    };

    // The parts follow the Shadow part of drawn layers, pictures, stickers,
    // icons, elements and photo frames.
    var layersShadow = Editor.prototype.layersShadow;

    Editor.prototype.layersShadow = function (body, picked) {
        layersShadow.apply(this, arguments);
        this.lightParts(picked).forEach(function (n) { body.appendChild(n); });
    };

    // And the Text panel's Effects part, for selected texts: what is typed
    // next takes neither, as what is drawn next takes no shadow.
    var textEffectParts = Editor.prototype.textEffectParts;

    Editor.prototype.textEffectParts = function () {
        var parts = textEffectParts.apply(this, arguments), picked = this.selectedTexts().filter(function (l) { return !l.locked; });

        return picked.length ? parts.concat(this.lightParts(picked)) : parts;
    };

    Editor.inits.push(function () {
        this.innerMore = false;
    });
}(window.PgImageEditor.parts));
