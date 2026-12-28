/**
 * Pinegrap - Enterprise Website Platform
 *
 * Image editor: Adjust on a canvas. With no opened photo, the Photo item's
 * Adjust mode changes the colour of the one selected picture layer or filled
 * frame: Adjust's own panel (the sliders and the filters, no vignette and
 * no sharpening) writes the layer's `adjust` and `filter` fields. One set
 * of numbers (M.layerColor(), Adjust's colorMatrix()) draws the stage's SVG
 * filter and the save's canvas; a layer without the fields draws as before.
 *
 * A part of window.PgImageEditor, bundled after the canvas crop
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

    var Editor = X.Editor, M = X.M, SVGNS = X.SVGNS, el = X.el;
    var t = function (key) { return X.t(key); };

    // Each stage filter takes an id of its own.
    var filters = 0;

    // The most coloured pictures kept for painting (an animation paints
    // every frame from them).
    var KEPT = 8;

    // ---- the stage ----

    // Node n of picture layer or frame l with the colour filter on its
    // pictures: the matrix, then the gamma, on sRGB values as Adjust's
    // preview. An empty frame, a device's body and what is laid over the
    // picture (an inner light) keep their colours, as on the save's canvas.
    function coloured(n, l) {
        var c = n ? M.layerColor(l) : null, list, id, f, funcs;

        if (!c) {
            return n;
        }

        list = Array.prototype.slice.call(n.querySelectorAll('image'));

        if (n.localName === 'image') {
            list.push(n);
        }

        if (!list.length) {
            return n;
        }

        id = 'pgie-ladj-' + (++filters);
        f = svgNode('filter', { id: id, 'color-interpolation-filters': 'sRGB' });
        f.appendChild(svgNode('feColorMatrix', { type: 'matrix', values: c.matrix.join(' ') }));
        funcs = svgNode('feComponentTransfer', {});
        ['feFuncR', 'feFuncG', 'feFuncB'].forEach(function (name) {
            funcs.appendChild(svgNode(name, { type: 'gamma', amplitude: 1, exponent: c.gamma, offset: 0 }));
        });
        f.appendChild(funcs);
        list.forEach(function (img) { img.setAttribute('filter', 'url(#' + id + ')'); });

        if (n.localName === 'image') {
            list = svgNode('g', {});
            list.appendChild(n);
            n = list;
        }

        n.insertBefore(f, n.firstChild);

        return n;
    }

    function svgNode(name, attrs) {
        var n = document.createElementNS(SVGNS, name);

        Object.keys(attrs).forEach(function (k) {
            n.setAttribute(k, attrs[k]);
        });

        return n;
    }

    // ---- the save's canvas ----

    // The picture of src with colour c through applyColor(), at its own size
    // (at most 16 MP, a phone browser's canvas), kept for the next paint;
    // null when it cannot be read back (a picture from another site).
    Editor.prototype.layerColorPicture = function (src, c) {
        var img = this.pictures ? this.pictures[src] : null, key = src + ' ' + JSON.stringify(c), kept = this.layerColorKept, k, canvas, g, data;

        if (!img || !img.complete || !img.naturalWidth) {
            return null;
        }

        for (var i = 0; i < kept.length; i++) {
            if ((kept[i].key === key) && (kept[i].img === img)) {
                return kept[i].canvas;
            }
        }

        k = Math.min(1, Math.sqrt(16e6 / (img.naturalWidth * img.naturalHeight)));

        try {
            canvas = document.createElement('canvas');
            canvas.width = Math.max(1, Math.round(img.naturalWidth * k));
            canvas.height = Math.max(1, Math.round(img.naturalHeight * k));
            g = canvas.getContext('2d');
            g.drawImage(img, 0, 0, canvas.width, canvas.height);
            data = g.getImageData(0, 0, canvas.width, canvas.height);
            M.applyColor(data.data, c);
            g.putImageData(data, 0, 0);
        } catch (err) {
            return null;
        }

        // The type's painter asks whether a picture is loaded.
        canvas.complete = true;
        kept.unshift({ key: key, img: img, canvas: canvas });
        kept.length = Math.min(kept.length, KEPT);

        return canvas;
    };

    // The type's own node with its picture coloured, and its own painter given
    // the coloured picture in place of the loaded one.
    ['image', 'frame'].forEach(function (type) {
        var own = Editor.layerTypes[type], node = own ? own.node : null, paint = own ? own.paint : null;

        if (!node || !paint) {
            return;
        }

        own.node = function (l) {
            return coloured(node.apply(this, arguments), l);
        };

        own.paint = function (g, l) {
            var c = M.layerColor(l), coloured = c ? this.layerColorPicture(l.src, c) : null, pictures;

            if (!coloured) {
                return paint.apply(this, arguments);
            }

            pictures = Object.assign({}, this.pictures);
            pictures[l.src] = coloured;

            return paint.call(Object.assign(Object.create(this), { pictures: pictures }), g, l);
        };
    });

    // ---- the panel ----

    // The one picture layer or filled frame the panel changes, or null.
    Editor.prototype.layerAdjustPick = function (doc) {
        var picked, l;

        if ((this.tool !== 'adjust') || (doc || this.doc).source) {
            return null;
        }

        picked = this.selected();
        l = (picked.length === 1) ? picked[0] : null;
        l = (l && doc && (doc !== this.doc)) ? (doc.layers || []).filter(function (o) { return o.id === l.id; })[0] : l;

        return M.layerAdjustable(l) ? l : null;
    };

    // On a canvas the sliders and filters change the selected picture.
    var adjustTarget = Editor.prototype.adjustTarget;

    Editor.prototype.adjustTarget = function (doc) {
        return this.layerAdjustPick(doc) || adjustTarget.apply(this, arguments);
    };

    // The filter tiles show the layer's picture under its own numbers.
    var filterThumbs = Editor.prototype.filterThumbs;

    Editor.prototype.filterThumbs = function () {
        var self = this, l = this.layerAdjustPick(), img = l ? this.pictures[l.src] : null, was = this.img, doc = this.doc, out;

        if (!l) {
            return filterThumbs.apply(this, arguments);
        }

        // A picture no paint has asked for yet (a reopened canvas): ask for
        // it once and draw the panel again when it arrives, while the same
        // layer is still picked under Filters. Only the panel: the stage
        // already shows the layer. A failed load draws nothing again.
        if (!img || !img.complete) {
            if (this.thumbsWait !== l.src) {
                this.thumbsWait = l.src;
                this.picture(l.src).then(function () {
                    var now = self.layerAdjustPick();

                    self.thumbsWait = null;

                    if (now && (now.id === l.id) && (self.adjustTab === 'filters')) {
                        self.renderPanel();
                    }
                }, function () {});
            }

            return {};
        }

        if (this.thumbs && (this.thumbs.src !== l.src)) {
            this.thumbs = null;
        }

        try {
            this.img = img;
            this.doc = { adjust: l.adjust || {} };
            out = filterThumbs.apply(this, arguments);
        } finally {
            this.img = was;
            this.doc = doc;
        }

        this.thumbs.src = l.src;

        return out;
    };

    // Reset in the head of the controls clears the layer's numbers.
    var hasColor = Editor.prototype.hasColor;

    Editor.prototype.hasColor = function () {
        var l = this.layerAdjustPick();

        return l ? !!M.layerColor(l) : hasColor.apply(this, arguments);
    };

    // Adjust on a canvas: Adjust's own panel for the selected picture; with
    // nothing to adjust, one line saying what to select.
    var adjustPanel = Editor.panels.adjust;

    Editor.panels.adjust = function (body) {
        if (this.doc.source) {
            return adjustPanel.call(this, body);
        }

        if (this.layerAdjustPick()) {
            return this.adjustPanel(body);
        }

        body.classList.add('pgie-parts');
        body.appendChild(X.part(null, [el('p', { class: 'pgie-note', role: 'status', text: t('layerAdjustNone') })]));
    };

    // A press on a picture in the mode selects it, so its sliders show.
    Editor.pointers.adjust = {
        down: function (e) {
            var p, hit;

            if (this.doc.source) {
                return;
            }

            p = this.toDoc(e.clientX, e.clientY);
            hit = M.hitLayer(this.doc, p[0], p[1], 0);

            if (hit && ((this.sel.length !== 1) || (this.sel[0] !== hit.id))) {
                this.select([hit.id]);
                this.render();
            }
        },
        move: function () {},
        up: function () {}
    };

    Editor.inits.push(function () {
        this.layerColorKept = [];
    });
}(window.PgImageEditor.parts));
