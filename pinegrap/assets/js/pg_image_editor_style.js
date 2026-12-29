/**
 * Pinegrap - Enterprise Website Platform
 *
 * Image editor: copy and paste style, and the eyedropper. Ctrl+Alt+C (also
 * Cmd+Alt+C) takes the look of the first selected layer that has one, and
 * Ctrl+Alt+V lays it on the selected layers as one undo step; the context
 * menu has the same two rows. What a look holds and how it passes between
 * drawn layers and texts is the model's M.styleOf() and M.styleOnto().
 *
 * The eyedropper is the last button of the core's colour control: the
 * browser's EyeDropper where it exists, else the stage drawn into a canvas
 * at its view size (renderFrame()), a ring showing the pixels under the
 * pointer enlarged, and a press that takes the colour. Escape leaves.
 *
 * A part of window.PgImageEditor, bundled before the menu (pg_js_bundles());
 * it hangs its code on the editor through PgImageEditor.parts
 * (docs/memory/ui/image-editor-parts.md).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2026 Erdal Güral. All rights reserved.
 * @license     Proprietary, see license-editors.txt
 */

(function (X) {
    'use strict';

    var Editor = X.Editor, M = X.M, t = X.t, el = X.el;

    X.icons.eyedropper = 'M11 7l6 6M4 20v-4L15.6 4.4a2 2 0 0 1 2.8 0l1.2 1.2a2 2 0 0 1 0 2.8L8 20H4z';

    // The ring: this many pixels across, each drawn this many times larger.
    var RING_PIXELS = 11, RING_ZOOM = 8;

    // The largest side of the canvas the stage is drawn into.
    var DROP_MAX = 4096;

    Editor.inits.push(function () {
        this.styleClip = null;
        this.eyedrop = null;
    });

    // ---- copy and paste style ----

    // The first selected layer that has a look, its look; null when none.
    Editor.prototype.styleSource = function () {
        var list = this.selected();

        for (var i = 0; i < list.length; i++) {
            if (M.styleOf(list[i])) {
                return M.styleOf(list[i]);
            }
        }

        return null;
    };

    // The selected layers a style may go onto: unlocked, with a family.
    Editor.prototype.styleTargets = function () {
        return this.selected().filter(function (l) { return !l.locked && M.styleFamily(l); });
    };

    // What the context menu reads: whether Copy style and Paste style work.
    Editor.prototype.styleState = function () {
        return { copy: !!this.styleSource(), paste: !!this.styleClip && (this.styleTargets().length > 0) };
    };

    Editor.prototype.copyStyle = function () {
        var style = this.styleSource();

        if (!style) {
            return false;
        }

        this.styleClip = style;
        this.showMessage(t('styleCopied'));

        return true;
    };

    // The copied look on the selected layers, one undo step. Where the
    // canvas draws no blend, texture or glass (an opened SVG file, a photo
    // whose save cannot premix), those stay as they are.
    Editor.prototype.pasteStyle = function () {
        var self = this, style = this.styleClip, ids = this.styleTargets().map(function (l) { return l.id; });

        if (!style || !ids.length) {
            return false;
        }

        style = M.clone(style);

        if (!this.blendHere()) {
            delete style.blend;
        }

        if (!this.textureHere || !this.textureHere()) {
            delete style.texture;
        }

        if (this.svgFileId && (style.fill === 'glass')) {
            delete style.fill;
            delete style.glass;
        }

        this.change(function (doc) {
            doc.layers.forEach(function (l, i) {
                if (ids.indexOf(l.id) < 0) {
                    return;
                }

                var out = M.styleOnto(l, style);

                // A field the canvas does not draw here keeps its value.
                ['blend', 'texture'].forEach(function (k) {
                    if (!style.hasOwnProperty(k)) {
                        if (l.hasOwnProperty(k)) {
                            out[k] = M.clone(l[k]);
                        } else {
                            delete out[k];
                        }
                    }
                });
                doc.layers[i] = out;
            });
        });

        this.history.key = null;

        if (this.loadTextFont) {
            this.selected().forEach(function (l) {
                if ((l.type === 'text') && (String(l.font || '').slice(0, 2) === 'g:')) {
                    self.loadTextFont(l);
                }
            });
        }

        return true;
    };

    // Ctrl+Alt+C and Ctrl+Alt+V (Control+Option on a Mac, where
    // Cmd+Option+C is the browser's own), read by the key's place so
    // Alt's own letter on a Mac does not hide it. Ahead of the layers'
    // Ctrl+C, which would take the same press.
    Editor.keys.unshift(function (e, mod) {
        var code = e.code || '', k = String(e.key || '').toLowerCase();
        var copy = (code === 'KeyC') || (!code && (k === 'c')), paste = (code === 'KeyV') || (!code && (k === 'v'));

        if (!mod || !e.altKey || e.shiftKey || (!copy && !paste) || (Editor.selectTools.indexOf(this.tool) < 0) || !this.sel.length) {
            return false;
        }

        if (copy) {
            this.copyStyle();
        } else {
            this.pasteStyle();
        }

        return true;
    });

    // ---- the eyedropper ----

    // The eyedropper's button for a colour control: pick(color, live) as
    // the control's.
    X.swatchTools.push(function (now, pick) {
        var ed = window.PgImageEditor && window.PgImageEditor.current();
        var on = !!(ed && ed.eyedrop);

        if (!ed) {
            return null;
        }

        return el('button', { type: 'button', class: 'pgie-dot pgie-eyedrop' + (on ? ' on' : ''), 'aria-pressed': on ? 'true' : 'false',
            'aria-label': t('eyedropper'), title: t('eyedropper'), onclick: function () {
                if (ed.eyedrop) {
                    ed.eyedropStop();
                } else {
                    ed.eyedropStart(pick);
                }
            } }, [X.icon('eyedropper')]);
    });

    // The eyedropper on: the browser's own where it has one, else the
    // stage's ring. pick(color, false) takes the colour.
    Editor.prototype.eyedropStart = function (pick) {
        var self = this;

        this.eyedropStop();

        if (typeof window.EyeDropper === 'function') {
            try {
                new window.EyeDropper().open().then(function (r) {
                    var c = M.hexParse(String((r && r.sRGBHex) || ''));

                    if (c) {
                        pick(c, false);
                    }
                }, function () {
                    // Escape or a click outside the page: nothing taken.
                });

                return;
            } catch (err) {
                // A browser that refuses it here gets the ring.
            }
        }

        this.eyedropOwn(pick);
    };

    // The ring follows the pointer over the stage drawn once
    // (eyedropDraw()), and a press takes the colour there.
    Editor.prototype.eyedropOwn = function (pick) {
        var self = this;
        var lens = el('canvas', { class: 'pgie-droplens', width: String(RING_PIXELS * RING_ZOOM), height: String(RING_PIXELS * RING_ZOOM) });
        var ring = el('div', { class: 'pgie-dropring', 'aria-hidden': 'true', hidden: 'hidden' }, [lens]);
        var d = { pick: pick, ring: ring, lens: lens, canvas: null, box: null, k: 0, color: '', tool: this.tool };

        this.eyedrop = d;
        this.stage.appendChild(ring);
        this.stage.classList.add('pgie-dropping');
        this.eyedropHint();
        this.renderPanel();

        d.move = function (e) { self.eyedropAt(e.clientX, e.clientY); };
        d.down = function (e) {
            if (e.button !== 0) {
                return;
            }

            e.preventDefault();
            e.stopPropagation();
            self.eyedropAt(e.clientX, e.clientY);

            if (d.color) {
                self.eyedropStop();
                d.pick(d.color, false);
            }
        };
        d.leave = function () { ring.hidden = true; };
        this.stage.addEventListener('pointermove', d.move, true);
        this.stage.addEventListener('pointerdown', d.down, true);
        this.stage.addEventListener('pointerleave', d.leave, true);

        this.eyedropDraw();
    };

    // The stage as it is now, drawn at its view size for the eyedropper to
    // read. One drawing at a time: a change meanwhile draws once more after
    // it, and until then no colour is taken from the old picture.
    Editor.prototype.eyedropDraw = function () {
        var self = this, d = this.eyedrop, vr = this.viewRect(), k = this.view.k, doc = null;
        var w = Math.max(1, Math.round(vr.w * k)), h = Math.max(1, Math.round(vr.h * k)), f = Math.min(1, DROP_MAX / Math.max(w, h));

        d.canvas = null;
        d.color = '';
        d.drawn = this.layerGroups;
        d.time = this.motionNow ? this.motionNow() : null;

        if (d.busy) {
            d.again = true;
            return;
        }

        w = Math.max(1, Math.round(w * f));
        h = Math.max(1, Math.round(h * f));

        if (M.sceneCount(this.doc) > 1) {
            doc = M.sceneView(this.doc, Math.max(0, M.sceneIndex(this.doc)));
        }

        d.busy = true;
        d.again = false;
        this.layersLoaded(doc || this.doc, function () {
            if (self.eyedrop === d) {
                self.eyedropDraw();
            }
        }).then(function () {
            return self.renderFrame(d.time, w, h, null, doc);
        }).then(function (canvas) {
            d.busy = false;

            if (self.eyedrop !== d) {
                return;
            }

            if (d.again) {
                self.eyedropDraw();
                return;
            }

            d.box = vr;
            d.k = w / vr.w;
            d.canvas = canvas;
        }, function () {
            if (self.eyedrop === d) {
                self.eyedropStop();
            }
        });
    };

    // After a redraw of the stage: another tool leaves the eyedropper, and
    // layers drawn anew (layerGroups is a new list then) or another moment
    // of the animation are drawn again for it.
    Editor.prototype.eyedropFollow = function () {
        var d = this.eyedrop;

        if (!d) {
            return;
        }

        if (this.tool !== d.tool) {
            this.eyedropStop();
            return;
        }

        if ((d.drawn !== this.layerGroups) || (d.time !== (this.motionNow ? this.motionNow() : null))) {
            this.eyedropDraw();
        }
    };

    // The ring at the page's point x, y: the pixels around it enlarged, its
    // edge in the colour under its middle.
    Editor.prototype.eyedropAt = function (x, y) {
        var d = this.eyedrop, r = this.stage.getBoundingClientRect(), p, px, py, g, c, half = (RING_PIXELS - 1) / 2;

        if (!d) {
            return;
        }

        d.ring.hidden = false;
        d.ring.style.left = (x - r.left) + 'px';
        d.ring.style.top = (y - r.top) + 'px';

        if (!d.canvas) {
            return;
        }

        p = this.toDoc(x, y);
        px = Math.floor((p[0] - d.box.x) * d.k);
        py = Math.floor((p[1] - d.box.y) * d.k);
        g = d.lens.getContext('2d');
        g.imageSmoothingEnabled = false;
        g.clearRect(0, 0, d.lens.width, d.lens.height);
        g.drawImage(d.canvas, px - half, py - half, RING_PIXELS, RING_PIXELS, 0, 0, d.lens.width, d.lens.height);

        if ((px < 0) || (py < 0) || (px >= d.canvas.width) || (py >= d.canvas.height)) {
            d.color = '';
            d.ring.style.borderColor = '';
            return;
        }

        try {
            c = d.canvas.getContext('2d').getImageData(px, py, 1, 1).data;
        } catch (err) {
            // A picture from another site leaves the canvas unreadable.
            c = null;
        }

        d.color = (c && c[3]) ? M.styleHex(c[0], c[1], c[2]) : '';
        d.ring.style.borderColor = d.color;
    };

    // The status line's hint while the eyedropper is on.
    Editor.prototype.eyedropHint = function () {
        if (this.eyedrop && this.hint) {
            this.hint.textContent = t('eyedropHint');
            this.hint.title = this.hint.textContent;
        }
    };

    // The eyedropper off: true when it was on.
    Editor.prototype.eyedropStop = function () {
        var d = this.eyedrop;

        if (!d) {
            return false;
        }

        this.eyedrop = null;
        this.stage.removeEventListener('pointermove', d.move, true);
        this.stage.removeEventListener('pointerdown', d.down, true);
        this.stage.removeEventListener('pointerleave', d.leave, true);
        this.stage.classList.remove('pgie-dropping');

        if (d.ring.parentNode) {
            d.ring.parentNode.removeChild(d.ring);
        }

        this.render();

        return true;
    };

    // Escape leaves the eyedropper before anything else.
    Editor.escapes.unshift(function () {
        return this.eyedropStop();
    });

    // A redraw sets the tool's hint again: the eyedropper's stays.
    Editor.views.push(function () {
        this.eyedropFollow();
        this.eyedropHint();
    });
}(window.PgImageEditor.parts));
