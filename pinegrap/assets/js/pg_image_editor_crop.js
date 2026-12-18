/**
 * Pinegrap - Enterprise Website Platform
 *
 * Image editor: the crop tool: the crop box and its handles, ratios, quarter
 * turns and flips, straightening, the crop shape and the output size.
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

    var Editor = X.Editor, M = X.M, t = X.t, el = X.el, shapeRadius = X.shapeRadius;

    Editor.prototype.renderCrop = function () {
        var on = this.cropping();

        this.root.classList.toggle('pgie-cropping', on);

        if (!on) {
            return;
        }

        var b = M.cropBox(this.doc), v = this.view, k = v.k, st = this.cropEl.style;

        st.left = (v.x + b.x * k) + 'px';
        st.top = (v.y + b.y * k) + 'px';
        st.width = (b.w * k) + 'px';
        st.height = (b.h * k) + 'px';
        st.borderRadius = shapeRadius(this.doc.geometry.cropShape, b, k);
    };

    // The crop ratio as width / height; 0 is free.
    Editor.prototype.ratioValue = function () {
        if (this.cropRatio === -1) {
            var fr = this.turns();

            return fr.rw / fr.rh;
        }

        return this.cropRatio || 0;
    };

    // A word's first letter, the number field's letter (W and H, G and Y).
    function initial(word) {
        return String(word || '').charAt(0).toLocaleUpperCase();
    }

    // The longest output side a save accepts (pg_image_edit_validate()).
    var OUTPUT_MAX = 8000;

    // w x h in whole pixels, brought down at the same ratio when a side is
    // longer than OUTPUT_MAX: a size the save would refuse is never set.
    function fitOutput(w, h) {
        var k = Math.min(1, OUTPUT_MAX / Math.max(w, h, 1));

        return { w: Math.max(1, Math.round(w * k)), h: Math.max(1, Math.round(h * k)) };
    }

    // A set output size keeps the crop box's ratio: its height follows.
    function keepOutput(d) {
        var o = d.geometry.output, c = d.geometry.crop;

        if (o && c) {
            d.geometry.output = fitOutput(o.w, o.w * c.h / c.w);
        }
    }

    Editor.prototype.startCropDrag = function (e) {
        if (e.button > 0) {
            return;
        }

        e.preventDefault();
        e.stopPropagation();
        this.dragCount = (this.dragCount || 0) + 1;
        this.cropDrag = { id: e.pointerId, handle: e.target.getAttribute('data-h') || '', box: M.cropBox(this.doc), at: this.toDoc(e.clientX, e.clientY), key: 'crop' + this.dragCount };

        try {
            this.cropEl.setPointerCapture(e.pointerId);
        } catch (err) {
            // The pointer is already gone.
        }
    };

    Editor.prototype.moveCropDrag = function (e) {
        var d = this.cropDrag;

        if (!d || (e.pointerId !== d.id)) {
            return;
        }

        var fr = this.turns(), p = this.toDoc(e.clientX, e.clientY), min = Math.max(16, 24 / this.view.k);
        var box = d.handle ? M.resizeCrop(d.box, d.handle, p[0], p[1], this.ratioValue(), fr.rw, fr.rh, min) : M.moveCrop(d.box, p[0] - d.at[0], p[1] - d.at[1], fr.rw, fr.rh);

        this.change(function (doc) { doc.geometry.crop = box; keepOutput(doc); }, d.key, true);
    };

    Editor.prototype.endCropDrag = function (e) {
        if (this.cropDrag && (e.pointerId === this.cropDrag.id)) {
            this.cropDrag = null;
            this.renderMeta();
            this.renderPanel();
        }
    };

    // Entering the crop tool remembers the document, so Cancel can bring it
    // back and drop the steps taken since.
    // A picture with no crop yet starts on the caller's ratio (the shape the
    // page shows it in); Cancel takes that back too.
    Editor.prototype.enterCrop = function () {
        this.cropEntry = { doc: M.clone(this.doc), depth: this.history.past.length };
        this.cropRatio = 0;

        if (this.doc.geometry.crop) {
            return;
        }

        var self = this;

        M.cropRatios(this.opts.ratio).forEach(function (r) {
            if (r[2]) {
                self.setRatio(r[1]);
            }
        });
    };

    // Leaving the crop tool keeps what was done; a box as big as the picture
    // is no crop.
    Editor.prototype.applyCrop = function (next) {
        var g = this.doc.geometry, fr = this.turns(), c = g.crop;

        if (c && (c.x < 0.5) && (c.y < 0.5) && (Math.abs(c.w - fr.rw) < 1) && (Math.abs(c.h - fr.rh) < 1)) {
            g.crop = null;
        }

        this.settleDirty();
        this.cropEntry = null;
        this.tool = next || 'select';
        this.sheetOpen = (this.tool !== 'select');
        this.renderMeta();
        this.fit();
        this.render();
    };

    Editor.prototype.cancelCrop = function () {
        var entry = this.cropEntry;

        if (!entry) {
            return;
        }

        this.doc = entry.doc;

        if (this.history.past.length > entry.depth) {
            this.history.past.length = entry.depth;
        }

        this.history.future = [];
        this.history.key = null;
        this.settleDirty();
        this.cropEntry = null;
        this.tool = 'select';
        this.sheetOpen = false;
        this.renderMeta();
        this.fit();
        this.render();
    };

    Editor.prototype.setRatio = function (r) {
        this.cropRatio = r;

        var ratio = this.ratioValue(), fr = this.turns();

        if (!ratio) {
            this.render();
            return;
        }

        var box = M.fitRatio(M.cropBox(this.doc), ratio, fr.rw, fr.rh);

        this.change(function (d) { d.geometry.crop = box; keepOutput(d); });
    };

    // A circle starts square.
    Editor.prototype.setShape = function (shape) {
        var box = null;

        if ((shape === 'circle') && (this.cropRatio !== 1)) {
            var fr = this.turns();

            this.cropRatio = 1;
            box = M.fitRatio(M.cropBox(this.doc), 1, fr.rw, fr.rh);
        }

        this.change(function (d) {
            d.geometry.cropShape = shape;

            if (box) {
                d.geometry.crop = box;
                keepOutput(d);
            }
        });
    };

    Editor.prototype.setOutput = function (axis, value) {
        var c = M.cropBox(this.doc);

        if (!isFinite(value) || (value < 1)) {
            this.render();
            return;
        }

        value = Math.round(M.clamp(value, 1, OUTPUT_MAX));

        // The other side follows the crop box; a tall or wide box brings
        // both down so neither passes the limit.
        var o = (axis === 'w') ? fitOutput(value, value * c.h / c.w) : fitOutput(value * c.w / c.h, value);

        this.change(function (d) { d.geometry.output = o; });
    };

    Editor.prototype.resetGeometry = function () {
        var next = M.reorient(this.doc, { rot: 0, flipX: false, flipY: false });

        next.geometry.straighten = 0;
        next.geometry.crop = null;
        next.geometry.output = null;
        next.geometry.cropShape = 'rect';
        this.cropRatio = 0;
        this.replaceDoc(next);
    };

    // The Crop panel, of the panel's parts: ratio tiles (each draws its own
    // shape, the chosen one named in the head), turns and flips as an icon
    // row, the straightening ruler, the crop shape's tiles, the output size's
    // number fields, and the foot bar.
    Editor.prototype.cropPanel = function (body) {
        var self = this, g = this.doc.geometry, out = M.outputSize(this.doc), chosen = '';
        var ratios = [], shapes = [];

        M.cropRatios(this.opts.ratio).forEach(function (r) {
            var on = ((self.cropRatio || 0) === r[1]);
            var label = (r[0] === 'free') ? t('cropFree') : (r[0] === 'original') ? t('cropOriginal') : r[0];
            var value = (r[1] === -1) ? self.turns().rw / self.turns().rh : r[1];
            var shape = M.tileShape(value), attrs = null;

            shape.free = !value;

            // The caller's ratio, the shape the page shows the picture in.
            if (r[2]) {
                attrs = { class: 'pgie-ratio-given', title: t('cropGiven'), 'aria-label': label + ', ' + t('cropGiven') };
            }

            if (on) {
                chosen = label;
            }

            ratios.push(X.ratioTile(shape, label, on, function () { self.setRatio(r[1]); }, attrs));
        });

        [['rect', t('shapeRect'), { w: 26, h: 20, radius: '1px' }], ['rounded', t('shapeRounded'), { w: 26, h: 20, radius: '7px' }], ['circle', t('shapeCircle'), { w: 22, h: 22, radius: '50%' }]].forEach(function (sh) {
            var on = ((g.cropShape || 'rect') === sh[0]);

            shapes.push(X.ratioTile(sh[2], sh[1], on, function () { self.setShape(sh[0]); }));
        });

        var straighten = X.ruler({ label: t('straighten'), min: -45, max: 45, step: 0.5, value: g.straighten || 0,
            input: function (v) { self.change(function (d) { d.geometry.straighten = v; }, 'straighten', true); },
            // One drag or one typed angle is one undo step.
            change: function () { self.history.key = null; } });

        var size = function (axis, letter, label, value) {
            return X.numField({ value: value, label: label, letter: letter, unit: 'px', min: 1, max: OUTPUT_MAX, step: 1,
                change: function (v) { self.setOutput(axis, v); } });
        };

        body.classList.add('pgie-parts');
        body.appendChild(X.part(t('cropRatio'), [X.ratioTiles(t('cropRatio'), ratios)], chosen));
        body.appendChild(X.part(t('rotateFlip'), [
            X.iconRow(t('rotateFlip'), [
                { icon: 'rotl', label: t('rotateLeft'), onClick: function () { self.replaceDoc(M.turnDocument(self.doc, -1)); } },
                { icon: 'rotr', label: t('rotateRight'), onClick: function () { self.replaceDoc(M.turnDocument(self.doc, 1)); } },
                { icon: 'fliph', label: t('flipH'), onClick: function () { self.replaceDoc(M.flipDocument(self.doc, 'x')); } },
                { icon: 'flipv', label: t('flipV'), onClick: function () { self.replaceDoc(M.flipDocument(self.doc, 'y')); } }
            ]),
            el('div', { class: 'pgie-part-head' }, [el('span', { text: t('straighten') })]),
            straighten
        ]));
        body.appendChild(X.part(t('cropShape'), [X.ratioTiles(t('cropShape'), shapes, true)]));
        body.appendChild(X.part(t('outputSize'), [el('div', { class: 'pgie-size' }, [
            size('w', initial(t('width')), t('width'), out.w),
            el('span', { text: '\u00d7', 'aria-hidden': 'true' }),
            size('h', initial(t('height')), t('height'), out.h)
        ])]));
        body.appendChild(X.footBar({
            reset: function () { self.resetGeometry(); },
            cancel: function () { self.cancelCrop(); },
            apply: function () { self.applyCrop(); }
        }));
    };

    Editor.panels.crop = function (body) {
        if (this.cropping()) {
            this.cropPanel(body);
        }
    };

    Editor.views.push(Editor.prototype.renderCrop);
}(window.PgImageEditor.parts));
