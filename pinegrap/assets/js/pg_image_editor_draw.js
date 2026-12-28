/**
 * Pinegrap - Enterprise Website Platform
 *
 * Image editor: drawing: the pen and eraser, lines and arrows, and the ready-made
 * shapes (box, ellipse, triangle, polygon, star, speech bubble).
 *
 * A part of window.PgImageEditor, bundled after pg_image_editor.js
 * (pg_js_bundles()); it hangs its code on the editor through
 * PgImageEditor.parts (docs/memory/ui/image-editor-parts.md).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2026 Erdal Güral. All rights reserved.
 * @license     Proprietary, see license-editors.txt
 */

(function (X) {
    'use strict';

    var Editor = X.Editor, M = X.M, SVGNS = X.SVGNS, find = X.find, t = X.t, el = X.el, section = X.section;
    var swatches = X.swatches;

    X.icons.triangle = 'M12 4.5l8.5 15h-17z';
    X.icons.polygon = 'M12 3.5l7.4 4.25v8.5L12 20.5l-7.4-4.25v-8.5z';
    X.icons.star = 'M12 3.5l2.6 5.5 6 .7-4.4 4.1 1.1 5.9L12 16.8l-5.3 2.9 1.1-5.9-4.4-4.1 6-.7z';
    X.icons.bubble = 'M4.5 5.5h15v10h-9l-4 3.5v-3.5h-2z';
    X.icons.eraser = 'M9 19.5h11M4.6 14.6l8.8-8.8a2 2 0 0 1 2.8 0l2.5 2.5a2 2 0 0 1 0 2.8l-7.3 7.3a2 2 0 0 1-1.4.6H8.3a2 2 0 0 1-1.4-.6l-2.3-2.3a1 1 0 0 1 0-1.5zM9 10l5.5 5.5';

    // The kinds of the Draw tool's grid, and the marking tools a caller's mini
    // bar names, each drawing one kind.
    var KINDS = M.DRAW_KINDS, MINI = ['arrow', 'line', 'rect', 'ellipse', 'pen'];

    // Which kinds a style field applies to (all when missing).
    var FIELDS = {
        fill: M.CLOSED_KINDS.concat(['path']),
        grad: M.CLOSED_KINDS.concat(['path']),
        glass: M.GLASS_KINDS,
        radius: ['rect', 'bubble'],
        sides: ['polygon'],
        points: ['star'],
        inner: ['star'],
        heads: ['arrow'],
        head: ['arrow'],
        smooth: ['pen']
    };

    function applies(type, field) {
        return !FIELDS[field] || (FIELDS[field].indexOf(type) >= 0);
    }

    function isDrawn(l) {
        return KINDS.indexOf(l.type) >= 0;
    }

    function isLine(type) {
        return M.LINE_KINDS.indexOf(type) >= 0;
    }

    // A press hits a layer unless its type's own test says no.
    function hitTest(l, p, slack) {
        var type = Editor.layerTypes[l.type];

        return !type || !type.hit || type.hit(l, p, slack);
    }

    // A line's box again from its ends, after its stroke or head changed:
    // the box is as thick as they are.
    function refitLine(l) {
        var ends = M.lineEnds(l), b = M.lineBox(ends[0], ends[1], false, { kind: l.type, stroke: l.stroke, head: l.head });

        l.x = b.x;
        l.y = b.y;
        l.w = b.w;
        l.h = b.h;
        l.rot = b.rot;
        delete l.mirror;
    }

    // p moved around o to the nearest step of 45 degrees.
    function snap45(o, p) {
        var a = Math.round(Math.atan2(p[1] - o[1], p[0] - o[0]) / (Math.PI / 4)) * (Math.PI / 4), len = Math.hypot(p[0] - o[0], p[1] - o[1]);

        return [o[0] + Math.cos(a) * len, o[1] + Math.sin(a) * len];
    }

    // ---- the layer types ----

    var shadows = 0, masks = 0, grads = 0;

    // A gradient fill (M.gradFill()) as an SVG paint server in the layer's
    // box frame (M.gradLine()), so it turns and mirrors with the drawing.
    function gradNode(l, grad) {
        var line = M.gradLine(l, grad), n = document.createElementNS(SVGNS, (line.kind === 'radial') ? 'radialGradient' : 'linearGradient');
        var at = (line.kind === 'radial') ? [['cx', line.cx], ['cy', line.cy], ['r', line.r]] : [['x1', line.x0], ['y1', line.y0], ['x2', line.x1], ['y2', line.y1]];

        n.setAttribute('id', 'pgie-gr-' + (++grads));
        n.setAttribute('gradientUnits', 'userSpaceOnUse');
        at.forEach(function (a) { n.setAttribute(a[0], a[1]); });
        grad.stops.forEach(function (s) {
            var stop = document.createElementNS(SVGNS, 'stop');

            stop.setAttribute('offset', s.at);
            stop.setAttribute('stop-color', s.color);

            if (s.alpha !== undefined) {
                stop.setAttribute('stop-opacity', s.alpha);
            }

            n.appendChild(stop);
        });

        return n;
    }

    // The same gradient for the save's canvas, in the box frame g draws in.
    function gradPaint(g, l, grad) {
        var line = M.gradLine(l, grad);
        var paint = (line.kind === 'radial') ? g.createRadialGradient(line.cx, line.cy, 0, line.cx, line.cy, line.r) : g.createLinearGradient(line.x0, line.y0, line.x1, line.y1);

        grad.stops.forEach(function (s) { paint.addColorStop(s.at, (s.alpha === undefined) ? s.color : M.hexAlpha(s.color, s.alpha)); });

        return paint;
    }

    // A text's background and a ground paint with the same two.
    X.gradNode = gradNode;
    X.gradPaint = gradPaint;

    // The eraser's mask over a drawn layer (M.eraseStrokes()) in its box's
    // frame before the mirror: white where the drawing shows, the eraser's
    // strokes black. Its area reaches well past the box, where a line, a
    // warp or a shadow's source may draw.
    function eraseMask(l) {
        var mask = document.createElementNS(SVGNS, 'mask'), white = document.createElementNS(SVGNS, 'rect'), big = 4 * Math.max(l.w, l.h) + 1000;
        var area = [['x', -big], ['y', -big], ['width', l.w + 2 * big], ['height', l.h + 2 * big]];

        mask.setAttribute('id', 'pgie-er-' + (++masks));
        mask.setAttribute('maskUnits', 'userSpaceOnUse');
        area.forEach(function (a) {
            mask.setAttribute(a[0], a[1]);
            white.setAttribute(a[0], a[1]);
        });
        white.setAttribute('fill', '#ffffff');
        mask.appendChild(white);

        M.eraseStrokes(l).forEach(function (s) {
            var line = document.createElementNS(SVGNS, 'polyline');

            line.setAttribute('points', s.pts.map(function (p) { return p[0] + ',' + p[1]; }).join(' '));
            line.setAttribute('fill', 'none');
            line.setAttribute('stroke', '#000000');
            line.setAttribute('stroke-width', 2 * s.r);
            line.setAttribute('stroke-linecap', 'round');
            line.setAttribute('stroke-linejoin', 'round');

            if ((s.w !== l.w) || (s.h !== l.h)) {
                line.setAttribute('transform', 'scale(' + (l.w / s.w) + ' ' + (l.h / s.h) + ')');
            }

            mask.appendChild(line);
        });

        return mask;
    }

    // A drawn layer with the eraser's mask onto g: drawn on a canvas of its
    // own as big as g's and with its transform, the strokes cut out there,
    // then put onto g, so the cut takes nothing from the layers under it.
    // g's opacity and clip apply as it is put.
    function erasedPaint(g, l) {
        var m = g.getTransform(), c = document.createElement('canvas'), cg, bare = M.clone(l);

        c.width = g.canvas.width;
        c.height = g.canvas.height;
        cg = c.getContext('2d');
        cg.setTransform(m);
        delete bare.erase;
        drawnPaint(cg, bare);

        cg.setTransform(m);
        cg.translate(l.x + l.w / 2, l.y + l.h / 2);
        cg.rotate((l.rot || 0) * Math.PI / 180);

        if (l.mirror) {
            cg.scale(-1, 1);
        }

        cg.translate(-l.w / 2, -l.h / 2);
        cg.globalCompositeOperation = 'destination-out';
        cg.strokeStyle = '#000000';
        cg.lineCap = 'round';
        cg.lineJoin = 'round';

        M.eraseStrokes(l).forEach(function (s) {
            cg.save();
            cg.scale(l.w / s.w, l.h / s.h);
            cg.lineWidth = 2 * s.r;
            cg.beginPath();
            cg.moveTo(s.pts[0][0], s.pts[0][1]);
            s.pts.forEach(function (p) { cg.lineTo(p[0], p[1]); });
            cg.stroke();
            cg.restore();
        });

        g.save();
        g.setTransform(1, 0, 0, 1, 0, 0);
        g.drawImage(c, 0, 0);
        g.restore();
    }

    var glassClips = 0;

    // Glass's edge light as SVG: the outline at twice its width, clipped
    // to the shape so only its inner half shows (M.glassEdgeWidth()).
    function glassEdgeNode(l, d) {
        var g = document.createElementNS(SVGNS, 'g'), clip = document.createElementNS(SVGNS, 'clipPath'), inner = document.createElementNS(SVGNS, 'path');
        var line = document.createElementNS(SVGNS, 'path'), id = 'pgie-ge-' + (++glassClips);

        clip.setAttribute('id', id);
        inner.setAttribute('d', d);
        clip.appendChild(inner);
        line.setAttribute('d', d);
        line.setAttribute('fill', 'none');
        line.setAttribute('stroke', M.GLASS_EDGE);
        line.setAttribute('stroke-width', 2 * M.glassEdgeWidth(l));
        line.setAttribute('clip-path', 'url(#' + id + ')');
        g.setAttribute('class', 'pgie-glass-edge');
        g.appendChild(clip);
        g.appendChild(line);

        return g;
    }

    // A drawn layer as SVG: its path in its box's frame, turned around the
    // box's centre and mirrored inside it. stroke 0 draws no line; ink (an
    // outlined text's outline) is a line of its own colour under the fill;
    // a shadow ({ color, blur, dx, dy } in px) falls outside the turn, so
    // the same way at any angle.
    function drawnNode(l) {
        var g = document.createElementNS(SVGNS, 'g'), shape = M.shapePath(l), path = document.createElementNS(SVGNS, 'path');
        var dash = M.dashFor(l), tf = 'translate(' + l.x + ' ' + l.y + ')', s = l.shadow, outer, filter, drop, body = g, mask, region, grow;
        var grad = M.gradFill(l), gradDef, glass = M.glassOf(l);

        if (l.rot) {
            tf += ' rotate(' + l.rot + ' ' + (l.w / 2) + ' ' + (l.h / 2) + ')';
        }

        if (l.mirror) {
            tf += ' translate(' + l.w + ' 0) scale(-1 1)';
        }

        g.setAttribute('transform', tf);

        if ((l.opacity !== undefined) && (l.opacity < 1)) {
            g.setAttribute('opacity', l.opacity);
        }

        path.setAttribute('d', shape.d);
        path.setAttribute('fill', M.fillFor(l));

        if (grad) {
            gradDef = gradNode(l, grad);
            path.setAttribute('fill', 'url(#' + gradDef.getAttribute('id') + ')');
            g.appendChild(gradDef);
        }

        // Glass: its tint here; the blurred backdrop under it is the glass
        // part's (pg_image_editor_glass.js).
        if (glass) {
            path.setAttribute('fill', M.glassTint(glass));
        }
        path.setAttribute('stroke', (l.stroke === 0) ? 'none' : (l.ink || l.color || '#000000'));
        path.setAttribute('stroke-width', l.stroke || 1);

        if (l.ink) {
            path.setAttribute('paint-order', 'stroke');
        }
        path.setAttribute('stroke-linecap', 'round');
        path.setAttribute('stroke-linejoin', 'round');

        if (dash) {
            path.setAttribute('stroke-dasharray', dash.join(' '));
        }

        // What the eraser took: the drawing in a group of its own under the
        // mask, both in the box's frame.
        if (M.eraseOn(l)) {
            mask = eraseMask(l);
            body = document.createElementNS(SVGNS, 'g');
            body.setAttribute('mask', 'url(#' + mask.getAttribute('id') + ')');
            g.appendChild(mask);
            g.appendChild(body);
        }

        body.appendChild(path);

        if (glass && glass.edge) {
            body.insertBefore(glassEdgeNode(l, shape.d), path.nextSibling);
        }

        if (shape.head) {
            var head = document.createElementNS(SVGNS, 'path');

            head.setAttribute('d', shape.head.d);
            head.setAttribute('fill', shape.head.fill ? (l.color || '#000000') : 'none');
            head.setAttribute('stroke', shape.head.stroke ? (l.color || '#000000') : 'none');
            head.setAttribute('stroke-width', shape.head.stroke || 0);
            head.setAttribute('stroke-linecap', 'round');
            head.setAttribute('stroke-linejoin', 'round');
            body.appendChild(head);
        }

        if (!s || !s.color) {
            return g;
        }

        outer = document.createElementNS(SVGNS, 'g');
        filter = document.createElementNS(SVGNS, 'filter');
        drop = document.createElementNS(SVGNS, 'feDropShadow');
        filter.setAttribute('id', 'pgie-ds-' + (++shadows));
        // The filter's area in the layer's own space: its drawn bounds grown
        // by the line, with the shadow's offset copy and blur. A share of
        // the bounding box cut a thin shape's shadow, and a level line's
        // box has no height, which drew neither the line nor its shadow.
        region = M.drawnBounds(l);
        grow = (Number(l.stroke) || 1) + 2;
        region = M.shadowRegion({ x: region.x - grow, y: region.y - grow, w: region.w + 2 * grow, h: region.h + 2 * grow },
            { blur: Math.max(0, Number(s.blur) || 0), dx: Number(s.dx) || 0, dy: Number(s.dy) || 0 });
        [['filterUnits', 'userSpaceOnUse'], ['x', region.x], ['y', region.y], ['width', region.w], ['height', region.h], ['color-interpolation-filters', 'sRGB']].forEach(function (a) { filter.setAttribute(a[0], a[1]); });
        [['dx', s.dx || 0], ['dy', s.dy || 0], ['stdDeviation', (s.blur || 0) / 2], ['flood-color', s.color]].forEach(function (a) { drop.setAttribute(a[0], a[1]); });
        filter.appendChild(drop);
        outer.appendChild(filter);
        outer.setAttribute('filter', 'url(#' + filter.getAttribute('id') + ')');
        outer.appendChild(g);

        return outer;
    }

    // The same drawing onto the save's canvas. With a shadow it is drawn
    // on a canvas of its own first, so the shadow falls from the whole
    // drawing once (a canvas shadow is in its pixels, whatever the
    // transform).
    function drawnPaint(g, l) {
        var s = l.shadow, m, k, margin, fw, fh, c, cg, bare;

        if (s && s.color) {
            m = g.getTransform();
            k = Math.hypot(m.a, m.b) || 1;
            margin = (l.stroke || 1) + Math.max(l.w, l.h) * 0.5;
            fw = Math.hypot(l.w, l.h) + 2 * margin;
            fh = fw;
            c = document.createElement('canvas');
            c.width = Math.max(1, Math.min(Math.ceil(fw * k), 16000));
            c.height = Math.max(1, Math.min(Math.ceil(fh * k), 16000));
            cg = c.getContext('2d');
            cg.setTransform(c.width / fw, 0, 0, c.height / fh, 0, 0);
            bare = M.clone(l);
            delete bare.shadow;
            bare.x = fw / 2 - l.w / 2;
            bare.y = fh / 2 - l.h / 2;
            drawnPaint(cg, bare);
            g.shadowColor = s.color;
            g.shadowBlur = (s.blur || 0) * k;
            g.shadowOffsetX = (s.dx || 0) * k;
            g.shadowOffsetY = (s.dy || 0) * k;
            g.drawImage(c, l.x + l.w / 2 - fw / 2, l.y + l.h / 2 - fh / 2, fw, fh);
            g.shadowColor = 'transparent';
            return;
        }

        // A layer the eraser masked; with a shadow it comes here from the
        // branch above, so the shadow falls from what the eraser left.
        if (M.eraseOn(l)) {
            erasedPaint(g, l);
            return;
        }

        var shape = M.shapePath(l), fill = M.fillFor(l), color = l.color || '#000000', path = new Path2D(shape.d), grad, glass;

        g.translate(l.x + l.w / 2, l.y + l.h / 2);
        g.rotate((l.rot || 0) * Math.PI / 180);

        if (l.mirror) {
            g.scale(-1, 1);
        }

        g.translate(-l.w / 2, -l.h / 2);
        g.lineCap = 'round';
        g.lineJoin = 'round';

        // ink: the line goes under the fill.
        if (l.ink && l.stroke) {
            g.strokeStyle = l.ink;
            g.lineWidth = l.stroke;
            g.stroke(path);
        }

        if (fill !== 'none') {
            g.fillStyle = fill;
            g.fill(path);
        } else if ((grad = M.gradFill(l))) {
            g.fillStyle = gradPaint(g, l, grad);
            g.fill(path);
        } else if ((glass = M.glassOf(l))) {
            if (glass.tint.amount) {
                g.fillStyle = M.glassTint(glass);
                g.fill(path);
            }
        }

        if ((l.stroke !== 0) && !l.ink) {
            g.strokeStyle = color;
            g.lineWidth = l.stroke || 1;
            g.setLineDash(M.dashFor(l) || []);
            g.stroke(path);
            g.setLineDash([]);
        }

        // Glass's edge light over the line, as the stage's after its path.
        if (glass && glass.edge) {
            g.save();
            g.clip(path);
            g.strokeStyle = M.GLASS_EDGE;
            g.lineWidth = 2 * M.glassEdgeWidth(l);
            g.stroke(path);
            g.restore();
        }

        if (shape.head) {
            var head = new Path2D(shape.head.d);

            if (shape.head.fill) {
                g.fillStyle = color;
                g.fill(head);
            }

            if (shape.head.stroke) {
                g.lineWidth = shape.head.stroke;
                g.stroke(head);
            }
        }
    }

    // A line's handles are its two ends (no box, no turning handle: the ends
    // turn it); a box or a bubble has a dot inside its corner for the radius.
    function drawnHandles(l) {
        var k = this.view.k;

        if (isLine(l.type)) {
            return [{ h: 'a', x: 0, y: l.h / 2 }, { h: 'b', x: l.w, y: l.h / 2 }];
        }

        if (!applies(l.type, 'radius')) {
            return [];
        }

        var r = Math.min(Math.max(Number(l.radius) || 0, 12 / k), l.w / 2, l.h / 2);

        return [{ h: 'radius', x: l.mirror ? l.w - r : r, y: r, title: t('cornerRadius') }];
    }

    // The fields a drag of such a handle changes.
    function drawnDrag(start, h, x, y, e) {
        if (h === 'radius') {
            var q = M.drawnLocal(start, x, y);

            return { radius: Math.round(M.clamp((q[0] + q[1]) / 2, 0, M.maxRadius(start))) };
        }

        // Frame left is the line's start unless it is mirrored.
        var ends = M.lineEnds(start), i = ((h === 'a') === !start.mirror) ? 0 : 1, other = ends[1 - i], p = [x, y];

        if (e.shiftKey) {
            p = snap45(other, p);
        }

        var b = M.lineBox(i ? other : p, i ? p : other, false, { kind: start.type, stroke: start.stroke, head: start.head });

        return { x: b.x, y: b.y, w: b.w, h: b.h, rot: b.rot, mirror: false };
    }

    KINDS.forEach(function (kind) {
        Editor.layerTypes[kind] = {
            node: drawnNode,
            paint: drawnPaint,
            hit: M.hitShape,
            handles: drawnHandles,
            drag: drawnDrag,
            box: isLine(kind) ? false : true,
            panel: function (body, layers) { this.drawStyle(body, layers, layers[0].type); }
        };
    });

    // ---- drawing on the stage ----

    // The kind the active tool draws: the grid's pick, or a mini bar tool's.
    Editor.prototype.drawKind = function () {
        return (this.tool === 'draw') ? this.drawPick : this.tool;
    };

    // A new layer of kind in the tool's style, its stroke a share of the
    // picture's size.
    Editor.prototype.newShape = function (kind) {
        var s = this.drawDefaults, size = M.docSize(this.doc), l = { type: kind, color: s.color, stroke: M.strokeFor(s.width, size.w, size.h), opacity: s.opacity };

        Object.keys(FIELDS).forEach(function (field) {
            if (applies(kind, field)) {
                l[field] = s[field];
            }
        });

        if (s.dash !== 'solid') {
            l.dash = s.dash;
        }

        // A gradient is kept only under a gradient fill, glass only under
        // glass; a kind glass does not take is drawn with the tint fill.
        if (l.fill !== 'gradient') {
            delete l.grad;
        } else if (l.grad) {
            l.grad = M.clone(l.grad);
        }

        if ((l.fill === 'glass') && !applies(kind, 'glass')) {
            l.fill = 'soft';
        }

        if (l.fill !== 'glass') {
            delete l.glass;
        } else if (l.glass) {
            l.glass = M.clone(l.glass);
        }

        return l;
    };

    Editor.prototype.drawDown = function (e) {
        var h = e.target.getAttribute && e.target.getAttribute('data-h'), p = this.toDoc(e.clientX, e.clientY), kind = this.drawKind();

        // The eraser erases under a selected layer's handles too: on touch
        // their 44 px targets cover much of a small shape.
        if (h && (this.sel.length === 1) && (kind !== 'eraser')) {
            this.startDrag(e);
            return;
        }

        if (kind === 'eraser') {
            this.drag = { kind: 'erase', last: p, open: {} };
            this.eraseAt(p);
        } else {
            // A press on a selected layer moves it; anywhere else draws.
            var hit = M.hitLayer(this.doc, p[0], p[1], 4 / this.view.k, hitTest);

            if (hit && (this.sel.indexOf(hit.id) >= 0)) {
                this.startDrag(e);
                return;
            }

            this.drag = { kind: 'draw', shape: kind, at: p, pts: [p], id: null, hit: hit ? hit.id : null };
        }

        e.preventDefault();

        try {
            this.stage.setPointerCapture(e.pointerId);
        } catch (err) {
            // The pointer is already gone.
        }
    };

    Editor.prototype.drawMove = function (e) {
        var self = this, d = this.drag, p = this.toDoc(e.clientX, e.clientY), k = this.view.k, geo;

        if (d.kind === 'erase') {
            this.eraseAt(p);
            return;
        }

        if (d.kind !== 'draw') {
            this.moveDrag(e);
            return;
        }

        // A few screen pixels before anything is drawn: a click selects.
        if (!d.id && (Math.hypot(p[0] - d.at[0], p[1] - d.at[1]) * k < 3)) {
            return;
        }

        if (d.shape === 'pen') {
            var last = d.pts[d.pts.length - 1];

            if (Math.hypot(p[0] - last[0], p[1] - last[1]) * k < 2) {
                return;
            }

            d.pts.push(p);
            geo = M.penLayer(d.pts);
        } else if (isLine(d.shape)) {
            geo = M.lineBox(d.at, p, e.shiftKey, { kind: d.shape, stroke: M.strokeFor(this.drawDefaults.width, M.docSize(this.doc).w, M.docSize(this.doc).h), head: this.drawDefaults.head });
        } else {
            geo = M.shapeBox(d.at[0], d.at[1], p[0], p[1], e.shiftKey);
        }

        this.change(function (doc) {
            var l = d.id ? find(doc, d.id) : null;

            if (!l) {
                l = self.newShape(d.shape);
                l.id = M.newId(doc);
                d.id = l.id;
                doc.layers.push(l);
                self.sel = [l.id];
            }

            Object.keys(geo).forEach(function (key) { l[key] = geo[key]; });

            // A bubble drawn with square corners gets its rounded ones.
            if ((d.shape === 'bubble') && !self.drawDefaults.radius) {
                l.radius = Math.round(M.maxRadius(l));
            }
        }, 'draw', true);
    };

    Editor.prototype.drawUp = function (e) {
        var self = this, d = this.drag;

        if (d.kind !== 'draw' && d.kind !== 'erase') {
            this.endDrag(e);
            return;
        }

        this.drag = null;
        this.eraser = null;
        this.history.key = null;

        if (d.kind === 'erase') {
            this.keepSelection();
            this.render();
            return;
        }

        if (!d.id && (d.shape === 'pen')) {
            // A click with the pen leaves a dot.
            this.change(function (doc) {
                var l = self.newShape('pen'), geo = M.penLayer([d.at]);

                Object.keys(geo).forEach(function (key) { l[key] = geo[key]; });
                l.id = M.newId(doc);
                d.id = l.id;
                doc.layers.push(l);
            });
        }

        if (!d.id) {
            this.select(d.hit ? [d.hit] : []);
            return;
        }

        this.select([d.id]);
    };

    // The eraser's radius in picture pixels: a share of the picture, at
    // least 8 screen pixels.
    Editor.prototype.eraserRadius = function () {
        var size = M.docSize(this.doc);

        return Math.max(M.strokeFor(this.drawDefaults.eraser, size.w, size.h) * 2.5, 8 / this.view.k);
    };

    // The eraser at p cuts the visible, unlocked pen strokes it touches and
    // masks the shapes and paths it passes over on its way from the drag's
    // last point (M.eraseAdd()): a layer it touched goes on taking the
    // drag's points, so its stroke follows the eraser.
    Editor.prototype.eraseAt = function (p) {
        var r = this.eraserRadius(), d = (this.drag && (this.drag.kind === 'erase')) ? this.drag : null, from = (d && d.last) || p;
        var cuts = {}, masked = [], any = false;

        this.eraser = { x: p[0], y: p[1], r: r };

        this.doc.layers.forEach(function (l) {
            if (!l.hidden && !l.locked && M.erasable(l) && ((d && (d.open[l.id] !== undefined)) || M.eraseTouches(l, from, p, r))) {
                masked.push(l.id);
                any = true;
            }
        });

        if (d) {
            d.last = p;
        }

        this.doc.layers.forEach(function (l) {
            var b = (l.type === 'pen') && !l.hidden && !l.locked ? M.bounds([l]) : null, reach = r + (l.stroke || 1), pieces;

            if (!b || (Math.max(p[0], from[0]) < b.x - reach) || (Math.min(p[0], from[0]) > b.x + b.w + reach)
                    || (Math.max(p[1], from[1]) < b.y - reach) || (Math.min(p[1], from[1]) > b.y + b.h + reach)) {
                return;
            }

            pieces = M.eraseTrace(l, p[0], p[1], r, from);

            if (pieces) {
                cuts[l.id] = pieces;
                any = true;
            }
        });

        if (!any) {
            this.renderView();
            return;
        }

        this.change(function (doc) {
            var out = [], taken = doc.layers.map(function (l) { return l.id; });
            var fresh = function () {
                var n = doc.layers.length;

                while (taken.indexOf('l' + n) >= 0) {
                    n++;
                }

                taken.push('l' + n);

                return 'l' + n;
            };

            doc.layers.forEach(function (l) {
                if (!cuts[l.id]) {
                    out.push(l);
                    return;
                }

                cuts[l.id].forEach(function (geo, i) {
                    var piece = M.clone(l);

                    Object.keys(geo).forEach(function (key) { piece[key] = geo[key]; });

                    if (!piece.mirror) {
                        delete piece.mirror;
                    }

                    piece.id = i ? fresh() : l.id;
                    out.push(piece);
                });
            });

            doc.layers = out;

            masked.forEach(function (id) {
                var l = find(doc, id), next = l ? M.eraseAdd(l, from, p, r, d ? d.open[id] : null) : null;

                if (next) {
                    l.erase = next.erase;

                    if (d) {
                        d.open[id] = next.i;
                    }
                }
            });
        }, 'erase', true);
        this.keepSelection();
    };

    // The eraser's ring while it erases; the eraser's hint.
    Editor.prototype.renderEraser = function () {
        var v = this.view, vr = this.viewRect(), e = this.eraser;

        if ((this.tool === 'draw') && (this.drawPick === 'eraser')) {
            this.hint.textContent = t('hintEraser');
        }

        if (!e || !this.ready || (this.tool !== 'draw')) {
            return;
        }

        var ring = el('div', { class: 'pgie-eraser' }), d = 2 * e.r * v.k;

        ring.style.left = (v.x + (e.x - e.r - vr.x) * v.k) + 'px';
        ring.style.top = (v.y + (e.y - e.r - vr.y) * v.k) + 'px';
        ring.style.width = d + 'px';
        ring.style.height = d + 'px';
        this.selEl.appendChild(ring);
    };

    // ---- the panel ----

    // The Draw panel, of the panel's parts: the kinds as tiles (the chosen
    // one named in the head), then the style of the selection or of what
    // is drawn next, and the selection's actions as an icon row.
    Editor.prototype.drawPanel = function (body) {
        var self = this, kind = this.drawKind(), picked = this.selected().filter(isDrawn);

        body.classList.add('pgie-parts');

        if (this.tool === 'draw') {
            var tiles = [], chosen = '';

            KINDS.concat(['eraser']).forEach(function (k) {
                var on = (self.drawPick === k), name = (k === 'eraser') ? t('eraser') : t('layer_' + k);

                if (on) {
                    chosen = name;
                }

                tiles.push(self.iconTile(k, name, on, function () {
                    self.drawPick = k;
                    self.render();
                }));
            });

            body.appendChild(X.part(t('drawKinds'), [X.ratioTiles(t('drawKinds'), tiles)], chosen));
        }

        if (kind === 'eraser') {
            body.appendChild(X.part(t('eraserSize'), [this.wordRow(t('eraserSize'), [['thin', t('strokeThin')], ['medium', t('strokeMedium')], ['thick', t('strokeThick')]],
                this.drawDefaults.eraser, function (v) {
                    self.drawDefaults.eraser = v;
                    self.render();
                }), el('p', { class: 'pgie-note', text: t('eraserNote') })]));
            return;
        }

        this.drawStyle(body, picked.length ? picked : null, picked.length ? picked[0].type : kind);

        if (picked.length) {
            body.appendChild(this.pickedActs(picked));
        }
    };

    // The selection's Duplicate, Forward, Backward and Delete as an icon
    // row in a part (Draw, Redact).
    Editor.prototype.pickedActs = function (picked) {
        var self = this, free = picked.filter(function (l) { return !l.locked; });
        var arrange = function (how) {
            var ids = self.lockPick(self.selected()).map(function (l) { return l.id; });

            self.change(function (doc) { doc.layers = M.reorder(doc.layers, ids, how); });
        };
        var acts = X.iconRow(t('arrange'), [
            { icon: 'duplicate', label: t('duplicate'), onClick: function () { self.addLayers(self.selected(), 10); } },
            { icon: 'forward', label: t('bringForward'), onClick: function () { arrange('up'); } },
            { icon: 'backward', label: t('sendBackward'), onClick: function () { arrange('down'); } },
            { icon: 'trash', label: t('delete'), onClick: function () { self.removeLayers(); } }
        ]);

        acts.lastChild.disabled = !free.length;

        return X.part(null, [acts]);
    };

    // A control that is not built of parts yet (the colour control) in a
    // part of its own; a part is kept as it is.
    Editor.prototype.asPart = function (node) {
        return node.classList.contains('pgie-part') ? node : X.part(null, [node]);
    };

    // A row of choices; the chosen one pressed. Kept for the panels not
    // built of parts yet (the chart's).
    Editor.prototype.drawSegment = function (choices, value, pick) {
        var row = el('div', { class: 'pgie-seg' });

        choices.forEach(function (c) {
            var on = (c[0] === value);

            row.appendChild(el('button', { type: 'button', class: on ? 'on' : '', 'aria-pressed': on ? 'true' : 'false', text: c[1], onclick: function () { pick(c[0]); } }));
        });

        return row;
    };

    // A slider; its label shows the value as shown(v). Kept for the panels
    // not built of parts yet (the chart's).
    Editor.prototype.drawSlider = function (label, min, max, value, shown, set) {
        var self = this, out = el('span', { class: 'pgie-val', text: shown(value) });
        var slider = el('input', { type: 'range', class: 'pgie-range', min: String(min), max: String(max), step: '1', value: String(value), 'aria-label': label });

        slider.addEventListener('input', function () {
            out.textContent = shown(Number(slider.value));
            set(Number(slider.value), true);
        });
        // Letting go ends the undo step: the next drag is one of its own.
        slider.addEventListener('change', function () {
            self.history.key = null;
            self.render();
        });

        return section(label, slider, out);
    };

    // The style controls for the selected drawn layers, or for what the tool
    // draws next (layers null): a change goes to both.
    Editor.prototype.drawStyle = function (body, layers, kind) {
        var self = this, s = this.drawDefaults, size = M.docSize(this.doc), shown = layers ? layers[0] : this.newShape(kind);
        var types = layers ? layers.map(function (l) { return l.type; }) : [kind];
        var has = function (field) { return types.some(function (type) { return applies(type, field); }); };

        // set(field, value, live): live keeps the panel while a slider moves.
        var set = function (field, value, live) {
            if (field === 'stroke') {
                s.width = M.strokePreset(value, size.w, size.h);
            } else if (s.hasOwnProperty(field)) {
                s[field] = ((field === 'grad') || (field === 'glass')) ? M.clone(value) : value;
            }

            if (!layers) {
                if (!live) {
                    self.render();
                }

                return;
            }

            self.change(function (doc) {
                layers.forEach(function (o) {
                    var l = find(doc, o.id);

                    if (!l || !applies(l.type, field)) {
                        return;
                    }

                    if ((field === 'dash') && (value === 'solid')) {
                        delete l.dash;
                    } else if (field === 'fill') {
                        // A gradient fill starts from the layer's own
                        // gradient or the last one set; another fill drops it.
                        // Glass only on a rect or an ellipse, where it keeps
                        // its own value or takes the last one set; another
                        // kind picked with them takes the Tint fill, as a new
                        // one drawn with the tool's glass fill does.
                        l.fill = ((value === 'glass') && !applies(l.type, 'glass')) ? 'soft' : value;

                        if (l.fill === 'gradient') {
                            l.grad = M.clone(M.gradNorm(l.grad) || s.grad);
                        } else {
                            delete l.grad;
                        }

                        if (l.fill === 'glass') {
                            l.glass = M.clone(M.glassNorm(l.glass) || s.glass);
                        } else {
                            delete l.glass;
                        }
                    } else if (field === 'glass') {
                        if (l.fill === 'glass') {
                            l.glass = M.clone(value);
                        }
                    } else if (field === 'grad') {
                        if (l.fill === 'gradient') {
                            l.grad = M.clone(value);
                        }
                    } else {
                        l[field] = value;
                    }

                    if (isLine(l.type) && ((field === 'stroke') || (field === 'head'))) {
                        refitLine(l);
                    }
                });
            }, live ? 'style-' + field : null, live);

            if (!live) {
                self.history.key = null;
            }
        };

        // Colour: the swatches and a picker of any colour; the picker's
        // drag is one undo step, its closing change adds none.
        var moved = false;

        body.appendChild(this.asPart(swatches(t('drawColor'), shown.color || s.color, function (c, live) {
            if (live) {
                moved = true;
                set('color', c, true);
                return;
            }

            self.history.key = null;

            if (moved) {
                moved = false;
                self.render();
                return;
            }

            set('color', c, false);
        })));

        body.appendChild(X.part(t('strokeWidth'), [this.wordRow(t('strokeWidth'), [['thin', t('strokeThin')], ['medium', t('strokeMedium')], ['thick', t('strokeThick')]],
            M.strokePreset(shown.stroke, size.w, size.h), function (v) { set('stroke', M.strokeFor(v, size.w, size.h), false); })]));

        // The Fill part (pg_image_editor_fill.js): the kind's tiles and,
        // for a gradient, its bar, way and the chosen stop's colour.
        if (has('fill')) {
            this.fillPart(t('drawFill'), shown, set).forEach(function (node) { body.appendChild(node); });
        }

        var shape = [];

        if (has('radius')) {
            var most = layers ? Math.round(M.maxRadius(shown)) : 200;

            shape.push(this.slide(t('cornerRadius'), 0, Math.max(1, most), Math.min(most, Math.round(shown.radius || 0)),
                function (v, live) { set('radius', v, live); }, { unit: 'px' }));
        }

        if (has('sides')) {
            shape.push(this.slide(t('sides'), 3, 12, shown.sides || 6, function (v, live) { set('sides', v, live); }, { zero: 6 }));
        }

        if (has('points')) {
            shape.push(this.slide(t('starPoints'), 4, 12, shown.points || 5, function (v, live) { set('points', v, live); }, { zero: 5 }));
            shape.push(this.slide(t('innerRatio'), 20, 80, Math.round((shown.inner || 0.48) * 100),
                function (v, live) { set('inner', v / 100, live); }, { unit: '%', zero: 48 }));
        }

        if (shape.length) {
            body.appendChild(X.part(null, shape));
        }

        if (has('heads')) {
            body.appendChild(X.part(t('arrowHeads'), [this.wordRow(t('arrowHeads'), [['end', t('headsEnd')], ['both', t('headsBoth')]],
                shown.heads || 'end', function (v) { set('heads', v, false); })]));
            body.appendChild(X.part(t('headStyle'), [this.wordRow(t('headStyle'), [['fill', t('headFill')], ['open', t('headOpen')], ['dot', t('headDot')]],
                shown.head || 'fill', function (v) { set('head', v, false); })]));
        }

        if (has('smooth')) {
            body.appendChild(X.part(null, [this.slide(t('smoothing'), 0, 10, (shown.smooth === undefined) ? 4 : shown.smooth,
                function (v, live) { set('smooth', v, live); }, { zero: 4 })]));
        }

        var look = [this.slide(t('drawOpacity'), 10, 100, Math.round(100 * ((shown.opacity === undefined) ? 1 : shown.opacity)),
            function (v, live) { set('opacity', v / 100, live); }, { unit: '%', zero: 100 })];

        body.appendChild(X.part(t('lineStyle'), [this.wordRow(t('lineStyle'), [['solid', t('dashSolid')], ['dashed', t('dashDashed')], ['dotted', t('dashDotted')]],
            shown.dash || 'solid', function (v) { set('dash', v, false); })].concat(look)));
    };

    // The tool's pick and the style it draws with next.
    Editor.inits.push(function () {
        this.drawPick = 'arrow';
        this.eraser = null;
        this.drawDefaults = {
            color: '#e53935', width: 'medium', fill: 'none', dash: 'solid', radius: 0, sides: 6, points: 5, inner: 0.48,
            heads: 'end', head: 'fill', smooth: 4, opacity: 1, eraser: 'medium', grad: M.clone(M.GRAD_DEFAULT), glass: M.clone(M.GLASS_DEFAULT)
        };
    });

    ['draw'].concat(MINI).forEach(function (tool) {
        Editor.panels[tool] = Editor.prototype.drawPanel;
        Editor.hints[tool] = 'hintDraw';
        Editor.pointers[tool] = { down: Editor.prototype.drawDown, move: Editor.prototype.drawMove, up: Editor.prototype.drawUp };
        Editor.selectTools.push(tool);
    });

    Editor.views.push(Editor.prototype.renderEraser);
}(window.PgImageEditor.parts));
