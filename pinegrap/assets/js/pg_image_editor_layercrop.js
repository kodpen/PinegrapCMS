/**
 * Pinegrap - Enterprise Website Platform
 *
 * Image editor: Crop on a canvas. With no opened photo, the Photo item's
 * Crop mode cuts the one selected picture layer: the whole photo shows faint
 * round the crop box, the box's handles cut and the photo stays still; the
 * panel holds the ratio tiles and the foot bar. Apply turns the layer into a
 * rectangle photo frame holding the same picture (M.cropLayer()), one undo
 * step, so the stage, a save, an animation and every export draw it with the
 * frame's drawers; Crop on such a frame opens the whole photo again. Nothing
 * changes in the document before Apply.
 *
 * A part of window.PgImageEditor, bundled after the frames and the free
 * photos (pg_js_bundles()); it hangs its code on the editor through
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

    // The panel's line for a selection Crop does not take (M.cropRefusal()).
    var REFUSED = { none: 'layerCropNone', video: 'layerCropVideo', svg: 'layerCropSvg', unsplash: 'layerCropUnsplash' };

    // Each stage drawing of the cut photo takes a clip path id of its own.
    var clips = 0;

    // The crop's own undo steps: each state is { box, ratio }; past and
    // future hold the states before and after the current one. The
    // document's history is not touched until Apply.
    var steps = {
        same: function (a, b) {
            return JSON.stringify(a) === JSON.stringify(b);
        },
        // A change from was to now: was becomes a step back, the steps
        // forward are dropped. No change takes no step.
        push: function (s, was, now) {
            if (steps.same(was, now)) {
                return false;
            }

            s.past.push(M.clone(was));
            s.future = [];

            return true;
        },
        // The state one step back (or forward) from now; null at the end,
        // where nothing moves.
        undo: function (s, now) {
            if (!s.past.length) {
                return null;
            }

            s.future.push(M.clone(now));

            return s.past.pop();
        },
        redo: function (s, now) {
            if (!s.future.length) {
                return null;
            }

            s.past.push(M.clone(now));

            return s.future.pop();
        }
    };

    X.layerCropSteps = steps;

    function svg(name, attrs) {
        var n = document.createElementNS(SVGNS, name);

        Object.keys(attrs || {}).forEach(function (k) {
            n.setAttribute(k, String(attrs[k]));
        });

        return n;
    }

    // Crop on a canvas is under way: the Crop tool without an opened photo,
    // a picture layer taken.
    Editor.prototype.layerCropping = function () {
        return !!this.layerCrop && (this.tool === 'crop') && !this.doc.source;
    };

    // The one selected layer and why Crop does not take it ('' when it does).
    Editor.prototype.layerCropPick = function () {
        var picked = this.selected(), l = (picked.length === 1) ? picked[0] : null;

        return { layer: l, refusal: M.cropRefusal(l) };
    };

    // The crop follows the selection: it starts on a croppable layer when
    // Crop shows on a canvas and ends when another layer, a changed one
    // (an undo) or another tool takes its place.
    Editor.prototype.layerCropSync = function () {
        var pick = (this.ready !== false) && (this.tool === 'crop') && !this.doc.source ? this.layerCropPick() : null;
        var l = (pick && !pick.refusal) ? pick.layer : null, c = this.layerCrop, photo;

        // The stage draws the layer again, cut or whole.
        if (c && (!l || (l.id !== c.id) || (JSON.stringify(l) !== c.was))) {
            this.layerCrop = null;
            this.layerCropDrag = null;
            this.layersDirty = true;
        }

        if (l && !this.layerCrop) {
            photo = M.cropPhoto(l);
            this.layerCrop = { id: l.id, was: JSON.stringify(l), photo: photo, box: M.clone(photo.box), past: [], future: [] };
            this.cropRatio = 0;
            this.layersDirty = true;
            this.layerCropFocus();
        }
    };

    // The button that opened the mode (the Crop item, a layer row) would
    // take Enter for itself; the stage takes the focus, so Enter applies
    // and Ctrl+Z reaches the crop's own steps. Also called when Crop is
    // pressed again while the mode already holds the layer (modeAgain()),
    // and when a press starts a drag on the box: neither makes a new crop.
    Editor.prototype.layerCropFocus = function () {
        var st = this.stage, a = (typeof document !== 'undefined') ? document.activeElement : null;

        if (st && st.focus && a && (a !== st) && !(st.contains && st.contains(a))) {
            st.focus({ preventScroll: true });
        }
    };

    // The state the crop's steps keep.
    Editor.prototype.layerCropState = function () {
        return { box: M.clone(this.layerCrop.box), ratio: this.cropRatio || 0 };
    };

    // Ctrl+Z and Ctrl+Y inside the mode: the crop's own steps, never the
    // document's; at the first state nothing moves.
    Editor.prototype.layerCropStep = function (back) {
        var c = this.layerCrop, to = back ? steps.undo(c, this.layerCropState()) : steps.redo(c, this.layerCropState());

        if (to) {
            c.box = M.clone(to.box);
            this.cropRatio = to.ratio;
            this.layersDirty = true;
            this.render();
        }
    };

    // Apply: the layer as M.cropLayer() makes it, one undo step when it
    // changed; the Select tool after, the layer selected. next keeps a tool
    // being picked instead.
    Editor.prototype.applyLayerCrop = function (next) {
        var c = this.layerCrop, l = c ? this.layer(c.id) : null, img = l ? this.pictures[l.src] : null, n;

        this.layerCrop = null;
        this.layerCropDrag = null;
        this.layersDirty = true;

        if (!next) {
            this.tool = 'select';
            this.sheetOpen = false;
        }

        if (!l) {
            this.render();

            return;
        }

        n = M.cropLayer(l, c.photo, c.box, (img && img.naturalWidth) ? { w: img.naturalWidth, h: img.naturalHeight } : null);

        if (JSON.stringify(n) === JSON.stringify(l)) {
            this.render();

            return;
        }

        this.change(function (doc) {
            doc.layers = doc.layers.map(function (o) {
                return (o.id === n.id) ? n : o;
            });
        });
        this.select([n.id]);
    };

    // Cancel and Escape: the layer as it was, the Select tool.
    Editor.prototype.cancelLayerCrop = function () {
        this.layerCrop = null;
        this.layerCropDrag = null;
        this.layersDirty = true;
        this.tool = 'select';
        this.sheetOpen = false;
        this.render();
    };

    // A new box, held where the frame's zoom stops it (M.cropHeld()).
    Editor.prototype.layerCropBox = function (box) {
        var c = this.layerCrop;

        if (c && M.cropHeld(c.photo, box)) {
            c.box = box;
            this.layersDirty = true;
            this.renderView();
        }
    };

    // A ratio tile and Reset are one step each.
    Editor.prototype.layerCropRatio = function (r) {
        var c = this.layerCrop, ratio = (r === -1) ? c.photo.w / c.photo.h : r, was = this.layerCropState();

        this.cropRatio = r;

        if (ratio) {
            this.layerCropBox(M.fitRatio(c.box, ratio, c.photo.w, c.photo.h));
        }

        steps.push(c, was, this.layerCropState());
        this.render();
    };

    Editor.prototype.resetLayerCrop = function () {
        var c = this.layerCrop, p = c.photo, was = this.layerCropState();

        this.cropRatio = 0;
        this.layerCropBox({ x: 0, y: 0, w: p.w, h: p.h });
        steps.push(c, was, this.layerCropState());
        this.render();
    };

    // ---- the stage ----

    // The layer while it is cropped: the whole photo faint, the box's part
    // of it as drawn, turned as the layer.
    function cropNode(l, c) {
        var p = c.photo, b = c.box, g = svg('g'), id = 'pgie-layercrop-' + (++clips), clip = svg('clipPath', { id: id });
        var photo = { href: l.src, x: p.x, y: p.y, width: p.w, height: p.h, preserveAspectRatio: 'none' };

        if (p.rot) {
            g.setAttribute('transform', 'rotate(' + p.rot + ' ' + p.c[0] + ' ' + p.c[1] + ')');
        }

        if ((l.opacity !== undefined) && (l.opacity < 1)) {
            g.setAttribute('opacity', l.opacity);
        }

        clip.appendChild(svg('rect', { x: p.x + b.x, y: p.y + b.y, width: b.w, height: b.h }));
        g.appendChild(svg('image', Object.assign({ opacity: 0.35 }, photo)));
        g.appendChild(clip);
        g.appendChild(svg('image', Object.assign({ 'clip-path': 'url(#' + id + ')' }, photo)));

        return g;
    }

    // Only the stage's own drawing (the frames part marks it): a save or a
    // scene's thumbnail made meanwhile draws the layer as it is.
    var layerNode = Editor.prototype.layerNode;

    Editor.prototype.layerNode = function (l) {
        var c = this.layerCrop;

        if (c && this.frameStage && (c.id === l.id) && this.layerCropping()) {
            return cropNode(l, c);
        }

        return layerNode.apply(this, arguments);
    };

    // The crop box over the stage, turned as the layer; the faint photo
    // shows what is cut, so the box dims nothing.
    Editor.views.unshift(Editor.prototype.layerCropSync);
    Editor.views.push(function () {
        var on = this.layerCropping(), st = this.cropEl ? this.cropEl.style : null, v = this.view, vr, k, b;

        if (!st) {
            return;
        }

        this.root.classList.toggle('pgie-layercrop', on);
        st.transform = '';

        if (!on) {
            return;
        }

        vr = this.viewRect();
        k = v.k;
        b = M.cropPlace(this.layerCrop.photo, this.layerCrop.box);
        this.root.classList.add('pgie-cropping');
        st.left = (v.x + (b.x - vr.x) * k) + 'px';
        st.top = (v.y + (b.y - vr.y) * k) + 'px';
        st.width = (b.w * k) + 'px';
        st.height = (b.h * k) + 'px';
        st.borderRadius = '';
        st.transform = b.rot ? 'rotate(' + b.rot + 'deg)' : '';
    });

    // The box's handles and its inside, in the photo's own units.
    ['startCropDrag', 'moveCropDrag', 'endCropDrag'].forEach(function (name) {
        var own = Editor.prototype[name];

        Editor.prototype[name] = function (e) {
            return this.layerCropping() ? this[name.replace('Crop', 'LayerCrop')](e) : own.call(this, e);
        };
    });

    Editor.prototype.startLayerCropDrag = function (e) {
        var c = this.layerCrop, p;

        if (e.button > 0) {
            return;
        }

        e.preventDefault();
        e.stopPropagation();
        this.layerCropFocus();
        p = this.toDoc(e.clientX, e.clientY);
        this.layerCropDrag = { id: e.pointerId, handle: e.target.getAttribute('data-h') || '', box: M.clone(c.box), at: M.cropPoint(c.photo, p[0], p[1]), was: this.layerCropState() };

        try {
            this.cropEl.setPointerCapture(e.pointerId);
        } catch (err) {
            // The pointer is already gone.
        }
    };

    Editor.prototype.moveLayerCropDrag = function (e) {
        var d = this.layerCropDrag, c = this.layerCrop, p, q, ratio, min;

        if (!d || (e.pointerId !== d.id)) {
            return;
        }

        p = this.toDoc(e.clientX, e.clientY);
        q = M.cropPoint(c.photo, p[0], p[1]);
        ratio = (this.cropRatio === -1) ? c.photo.w / c.photo.h : (this.cropRatio || 0);
        min = Math.max(4, 24 / this.view.k);
        this.layerCropBox(d.handle ? M.resizeCrop(d.box, d.handle, q[0], q[1], ratio, c.photo.w, c.photo.h, min)
            : M.moveCrop(d.box, q[0] - d.at[0], q[1] - d.at[1], c.photo.w, c.photo.h));
    };

    // A handle or box drag is one step.
    Editor.prototype.endLayerCropDrag = function (e) {
        var d = this.layerCropDrag;

        if (d && (e.pointerId === d.id)) {
            this.layerCropDrag = null;

            if (this.layerCrop) {
                steps.push(this.layerCrop, d.was, this.layerCropState());
            }
        }
    };

    // A press on another picture while cropping keeps this crop and takes
    // that one; an opened photo's Crop has no press of its own.
    Editor.pointers.crop = {
        down: function (e) {
            var p, hit, c = this.layerCrop;

            if (this.doc.source) {
                return;
            }

            p = this.toDoc(e.clientX, e.clientY);
            hit = M.hitLayer(this.doc, p[0], p[1], 0);

            if (hit && (!c || (hit.id !== c.id))) {
                if (c) {
                    this.applyLayerCrop('crop');
                }

                this.select([hit.id]);
                this.render();
            }
        },
        move: function () {},
        up: function () {}
    };

    // Another tool keeps the crop, as leaving an opened photo's Crop does;
    // so do saving and sending.
    var pickTool = Editor.prototype.pickTool;

    Editor.prototype.pickTool = function (id) {
        if (this.layerCropping() && (id !== 'crop') && (this.tools.list.indexOf(id) >= 0)) {
            this.applyLayerCrop(id);
        }

        return pickTool.apply(this, arguments);
    };

    // Crop pressed again in the mode bar while the mode holds the layer
    // (Photo had already opened it): the press focused that button, so the
    // stage takes the focus back.
    var modeAgain = Editor.prototype.modeAgain;

    Editor.prototype.modeAgain = function (id) {
        if ((id === 'crop') && this.layerCropping()) {
            this.layerCropFocus();
        } else if (modeAgain) {
            modeAgain.call(this, id);
        }
    };

    ['save', 'sendTo'].forEach(function (name) {
        var own = Editor.prototype[name];

        if (own) {
            Editor.prototype[name] = function () {
                if (this.layerCropping() && this.ready && !this.saving) {
                    this.applyLayerCrop();
                }

                return own.apply(this, arguments);
            };
        }
    });

    // The top bar's Undo and Redo buttons do as the keys below: inside the
    // mode they step through the crop's own changes. Otherwise they undid
    // the document's step before Crop (a photo just placed went away) and
    // the crop box was thrown away with it.
    ['undo', 'redo'].forEach(function (name) {
        var own = Editor.prototype[name];

        Editor.prototype[name] = function () {
            if (this.layerCropping()) {
                this.layerCropStep(name === 'undo');

                return;
            }

            return own.apply(this, arguments);
        };
    });

    // Ctrl+Z, Ctrl+Shift+Z and Ctrl+Y step through the crop's own changes
    // and never reach the document's history while the box is unapplied.
    Editor.keys.unshift(function (e, mod, k) {
        var key = String(k || '').toLowerCase();

        if (!this.layerCropping() || !mod || ((key !== 'z') && (key !== 'y'))) {
            return false;
        }

        this.layerCropStep((key === 'z') && !e.shiftKey);

        return true;
    });

    // Enter applies (a focused button, link or field that uses Enter gets
    // pressed instead), Escape cancels.
    Editor.keys.push(function (e, mod, k) {
        var tg = e.target;

        if (!this.layerCropping() || mod || (k !== 'Enter') || M.ownsKey((tg && tg.tagName) ? { tag: tg.tagName, type: tg.type,
            role: tg.getAttribute ? tg.getAttribute('role') : null, editable: tg.isContentEditable } : null, k)) {
            return false;
        }

        this.applyLayerCrop();

        return true;
    });

    Editor.escapes.unshift(function () {
        if (!this.layerCropping()) {
            return false;
        }

        this.cancelLayerCrop();

        return true;
    });

    // ---- the panel ----

    // Crop on a canvas: the ratio tiles (the chosen ratio named in the
    // head) and the foot bar; with no picture to crop, one line saying why.
    Editor.prototype.layerCropPanel = function (body) {
        var self = this, c, pick, ratios = [], chosen = '';

        this.layerCropSync();
        c = this.layerCrop;
        body.classList.add('pgie-parts');

        if (!c) {
            pick = this.layerCropPick();
            body.appendChild(X.part(null, [el('p', { class: 'pgie-note', role: 'status', text: t(REFUSED[pick.refusal] || REFUSED.none) })]));

            return;
        }

        M.cropRatios(null).forEach(function (r) {
            var on = ((self.cropRatio || 0) === r[1]);
            var label = (r[0] === 'free') ? t('cropFree') : (r[0] === 'original') ? t('cropOriginal') : r[0];
            var shape = M.tileShape((r[1] === -1) ? c.photo.w / c.photo.h : r[1]);

            shape.free = !r[1];

            if (on) {
                chosen = label;
            }

            ratios.push(X.ratioTile(shape, label, on, function () { self.layerCropRatio(r[1]); }));
        });

        body.appendChild(X.part(t('cropRatio'), [X.ratioTiles(t('cropRatio'), ratios)], chosen));
        body.appendChild(X.footBar({
            reset: function () { self.resetLayerCrop(); },
            cancel: function () { self.cancelLayerCrop(); },
            apply: function () { self.applyLayerCrop(); }
        }));
    };

    var cropPanel = Editor.panels.crop;

    Editor.panels.crop = function (body) {
        if (this.doc.source) {
            return cropPanel.call(this, body);
        }

        this.layerCropPanel(body);
    };

    Editor.inits.push(function () {
        this.layerCrop = null;
        this.layerCropDrag = null;
    });
}(window.PgImageEditor.parts));
