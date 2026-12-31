/**
 * Pinegrap - Enterprise Website Platform
 *
 * Image editor: the artboard: the canvas size, the New image dialog and growing
 * or trimming a picture's canvas.
 *
 * A part of window.PgImageEditor, bundled after pg_image_editor.js
 * (pg_js_bundles()); it hangs its code on the editor through
 * PgImageEditor.parts (docs/memory/ui/image-editor-parts.md).
 *
 * A blank document opens on the New image dialog (a preset size or a custom
 * one, and a background). The Canvas tool drags the board by its edges and
 * corners, sets its size on a nine-point anchor, fits it to the layers or
 * the selection: the artwork stays where it is and the board slides over
 * it. On a picture the same tool grows or trims its canvas around the crop
 * box (doc.canvas, the rest in a fill), which the server's save lays the
 * picture on; an outward frame grows it too. Import in the top bar adds
 * pictures as layers and SVG files as SVG layers, from this computer or
 * Files (a drop and the clipboard too); a caller that names the Image tool
 * gets its panel. A save keeps pictures from this computer as files in the
 * target folder.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2026 Erdal Güral. All rights reserved.
 * @license     Proprietary, see license-editors.txt
 */

(function (X) {
    'use strict';

    var Editor = X.Editor, M = X.M, t = X.t, el = X.el, icon = X.icon, section = X.section, button = X.button;
    var SVGNS = X.SVGNS;

    var HANDLES = ['nw', 'n', 'ne', 'e', 'se', 's', 'sw', 'w'];
    var ANCHORS = [[0, 0, 'anchorTopLeft'], [0.5, 0, 'anchorTop'], [1, 0, 'anchorTopRight'], [0, 0.5, 'anchorLeft'], [0.5, 0.5, 'anchorCenter'],
        [1, 0.5, 'anchorRight'], [0, 1, 'anchorBottomLeft'], [0.5, 1, 'anchorBottom'], [1, 1, 'anchorBottomRight']];

    // ---- the board ----

    // The board in the rotated space: an artboard's, a picture's canvas
    // (without an outward frame); null before a picture has loaded.
    Editor.prototype.boardBox = function () {
        if (this.doc.artboard) {
            return { x: 0, y: 0, w: this.doc.artboard.width, h: this.doc.artboard.height };
        }

        return (this.ready && this.doc.source) ? M.canvasBox(this.doc) : null;
    };

    // The board's fill: an artboard's background, a picture canvas's.
    Editor.prototype.boardFill = function () {
        return this.doc.artboard ? this.doc.artboard.background : (this.doc.canvas ? this.doc.canvas.background : '#ffffff');
    };

    // The board moved to r (in its own units, M.applyBoard()): one undo
    // step. A view the user zoomed or moved keeps the artwork where it is on
    // the screen; a fitted view fits the new board. On a picture the layers
    // stay and the canvas moves (M.applyCanvas()); followBoard() keeps the
    // view.
    Editor.prototype.setBoard = function (r) {
        if (!this.doc.artboard) {
            var canvas = M.applyCanvas(this.doc, r).canvas;

            if (!M.sameDocument(canvas, this.doc.canvas || null)) {
                this.change(function (doc) { doc.canvas = canvas; });
            }

            return;
        }

        var next = M.applyBoard(this.doc, r), v = this.view;

        if ((next.artboard.width === this.doc.artboard.width) && (next.artboard.height === this.doc.artboard.height) && !Math.round(r.x) && !Math.round(r.y)) {
            return;
        }

        this.change(function (doc) {
            doc.artboard = next.artboard;
            doc.layers = next.layers;
        });

        if (this.fitMode) {
            this.fit();
        } else {
            this.view = { k: v.k, x: v.x + Math.round(r.x) * v.k, y: v.y + Math.round(r.y) * v.k };
            this.renderView();
        }
    };

    // A size typed in or a preset: placed by the anchor.
    Editor.prototype.setBoardSize = function (w, h) {
        var b = this.boardBox();

        this.setBoard(M.boardAnchored(b.w, b.h, w, h, this.board.anchor[0], this.board.anchor[1]));
    };

    // The content's box in the board's units: the visible layers, or the
    // selected ones; on a picture with the crop box (the picture) too.
    Editor.prototype.contentBox = function (selected) {
        var b = this.boardBox(), r = M.boardAround(selected ? this.selected() : this.doc.layers), c;

        if (!b) {
            return null;
        }

        if (!this.doc.artboard && !selected) {
            c = M.pictureBox(this.doc);
            r = r ? { x: Math.min(r.x, c.x), y: Math.min(r.y, c.y), w: Math.max(r.x + r.w, c.x + c.w) - Math.min(r.x, c.x), h: Math.max(r.y + r.h, c.y + c.h) - Math.min(r.y, c.y) } : c;
        }

        return r ? { x: r.x - b.x, y: r.y - b.y, w: r.w, h: r.h } : null;
    };

    Editor.prototype.fitBoard = function (selected) {
        var r = this.contentBox(selected);

        if (r) {
            this.setBoard(r);
        }
    };

    // The stage's frame painted as ground a (an artboard, a scene): its
    // colour, gradient or blobs (M.groundCss()); a checker for transparent.
    Editor.prototype.paintGround = function (a) {
        var css = a ? M.groundCss(a) : '';

        this.frame.style.background = css;
        this.frame.classList.toggle('pgie-checker', !!a && !css);
    };

    Editor.prototype.setBoardBackground = function (color, live) {
        this.change(function (doc) {
            if (doc.artboard) {
                doc.artboard.background = color;
            } else {
                doc.canvas = doc.canvas || { l: 0, t: 0, r: 0, b: 0, background: '#ffffff' };
                doc.canvas.background = color;
            }
        }, 'board-background', live);

        if (!live) {
            this.history.key = null;
        }
    };

    // The dashed board and its handles over the stage while the Canvas tool
    // is on: the board as it is, or as a drag would leave it, with its size.
    Editor.prototype.renderBoard = function () {
        var a = this.doc.artboard, b = this.board, box = this.boardBox(), on = !!box && (this.tool === 'artboard') && !b.dialog && !this.cropping();

        if (a) {
            this.paintGround(a);
        }

        if (!b.el) {
            if (!on) {
                return;
            }

            b.size = el('span', { class: 'pgie-boardsize' });
            b.el = el('div', { class: 'pgie-board' }, [b.size].concat(HANDLES.map(function (h) { return el('span', { class: 'pgie-h', 'data-h': h }); })));
            this.stage.appendChild(b.el);
        }

        b.el.hidden = !on;

        if (!on) {
            return;
        }

        var r = b.ghost || { x: 0, y: 0, w: box.w, h: box.h }, v = this.view, k = v.k, st = b.el.style, vr = this.viewRect();

        st.left = (v.x + (box.x - vr.x + r.x) * k) + 'px';
        st.top = (v.y + (box.y - vr.y + r.y) * k) + 'px';
        st.width = (r.w * k) + 'px';
        st.height = (r.h * k) + 'px';
        b.size.textContent = Math.round(r.w) + ' × ' + Math.round(r.h) + ' px';
    };

    Editor.pointers.artboard = {
        down: function (e) {
            var h = this.boardBox() && e.target && e.target.getAttribute && e.target.getAttribute('data-h');

            if (!h || !this.board.el || !this.board.el.contains(e.target)) {
                return;
            }

            e.preventDefault();
            this.drag = { kind: 'board', h: h, x: e.clientX, y: e.clientY };

            try {
                this.stage.setPointerCapture(e.pointerId);
            } catch (err) {
                // The pointer is already gone.
            }
        },
        move: function (e) {
            var d = this.drag, a = this.boardBox(), k = this.view.k;

            this.board.ghost = M.boardDrag(a.w, a.h, d.h, (e.clientX - d.x) / k, (e.clientY - d.y) / k, e.shiftKey, e.altKey);
            this.renderBoard();
        },
        up: function () {
            var ghost = this.board.ghost;

            this.drag = null;
            this.board.ghost = null;

            if (ghost) {
                this.setBoard(ghost);
            }

            this.renderBoard();
        }
    };

    // ---- the panel ----

    // Canvas size, then (the Canvas tool) the anchor, fitting and the
    // presets, then the background; of the panel's parts: the size as two
    // number fields, the anchor's grid, the presets as tiles drawing their
    // shape (the chosen one named in the head).
    Editor.prototype.boardSection = function (body, full) {
        var self = this, box = this.boardBox(), a = { width: Math.round(box.w), height: Math.round(box.h) }, b = this.board;
        var letters = M.sizeLetters(t('width'), t('height'));
        var size = function (key, letter, label) {
            return X.numField({ value: a[key], label: label, letter: letter, unit: 'px', min: 16, max: 8000, step: 1,
                change: function (v) {
                    a[key] = v;
                    self.setBoardSize(a.width, a.height);
                } });
        };

        body.classList.add('pgie-parts');
        body.appendChild(X.part(t('canvasSize'), [el('div', { class: 'pgie-size' }, [
            size('width', letters[0], t('width')),
            el('span', { text: '\u00d7', 'aria-hidden': 'true' }),
            size('height', letters[1], t('height'))
        ])]));

        if (full) {
            var grid = el('div', { class: 'pgie-anchors', role: 'group', 'aria-label': t('anchor') });

            ANCHORS.forEach(function (p) {
                var on = (b.anchor[0] === p[0]) && (b.anchor[1] === p[1]);

                grid.appendChild(el('button', { type: 'button', class: 'pgie-anchor' + (on ? ' on' : ''), title: t(p[2]), 'aria-label': t(p[2]), 'aria-pressed': on ? 'true' : 'false',
                    onclick: function () {
                        b.anchor = [p[0], p[1]];
                        self.renderPanel();
                    } }, [el('span')]));
            });

            var fits = el('div', { class: 'pgie-boardfits' }, [
                button('pgie-btn', t('fitContent'), 'fit', function () { self.fitBoard(false); }, true),
                this.sel.length ? button('pgie-btn', t('fitSelection'), 'fit', function () { self.fitBoard(true); }, true) : null
            ]);

            fits.firstChild.disabled = !this.contentBox(false);
            body.appendChild(X.part(t('anchor'), [el('div', { class: 'pgie-boardrow' }, [X.arrowKeys(grid), fits])]));

            var now = M.boardPreset(a.width, a.height), chosen = '', tiles = [];

            M.BOARD_PRESETS.forEach(function (p) {
                var on = (now === p[0]), label = t('preset_' + p[0]);

                if (on) {
                    chosen = label;
                }

                tiles.push(X.ratioTile(M.tileShape(p[1] / p[2]), label, on, function () { self.setBoardSize(p[1], p[2]); }, { title: p[1] + ' \u00d7 ' + p[2] + ' px' }));
            });
            body.appendChild(X.part(t('boardPresets'), [X.ratioTiles(t('boardPresets'), tiles, true)], chosen));
        }

        // A blank canvas's ground is the Fill part (pg_image_editor_fill.js);
        // a photo's canvas fill stays a colour, as the server paints it.
        if (!this.doc.artboard) {
            body.appendChild(X.swatches(t('boardBackground'), this.boardFill(), function (color, live) { self.setBoardBackground(color, live); }, { transparent: true }));
            return;
        }

        this.groundPart().forEach(function (node) { body.appendChild(node); });
    };

    // The ground's Fill part: Transparent, Color, Gradient or Blobs. The
    // colour stays under a gradient (doc.artboard.background) and the last
    // gradient and blobs come back when their tile is pressed again.
    Editor.prototype.groundPart = function () {
        var self = this, a = this.doc.artboard, g = M.groundGrad(a), bg = a.background || '#ffffff';
        var shown = { fill: g ? ((g.kind === 'blobs') ? 'blobs' : 'gradient') : ((bg === 'transparent') ? 'clear' : 'solid'), color: (bg === 'transparent') ? '#ffffff' : bg, grad: g };
        var last = this.groundLast = this.groundLast || {};
        var set = function (field, value, live) {
            var grad = (field === 'grad') ? M.clone(value) : null;

            if (field === 'fill') {
                grad = (value === 'gradient') ? M.clone(last.gradient || M.GRAD_DEFAULT) : ((value === 'blobs') ? M.clone(last.blobs || M.BLOBS_DEFAULT) : null);
            }

            if (grad) {
                last[(grad.kind === 'blobs') ? 'blobs' : 'gradient'] = M.clone(grad);
            }

            self.change(function (doc) {
                if (grad) {
                    doc.artboard.grad = grad;
                } else {
                    delete doc.artboard.grad;
                    doc.artboard.background = (value === 'clear') ? 'transparent' : shown.color;
                }
            }, live ? 'board-grad' : null, !!live);

            if (!live) {
                self.history.key = null;
            }
        };

        return this.fillPart(t('boardBackground'), shown, set, {
            kinds: [['clear', t('colorTransparent')], ['solid', t('fillSolid')], ['gradient', t('fillGradient')], ['blobs', t('colorBlobs')]],
            solid: function () {
                return X.swatches(t('fillSolid'), shown.color, function (color, live) { self.setBoardBackground(color, live); });
            }
        });
    };

    Editor.panels.artboard = function (body) {
        if (this.boardBox()) {
            this.boardSection(body, true);
        }
    };

    // ---- a picture's canvas ----

    // What the canvas adds around the picture, in its fill, under the
    // layers: the save box less the crop box (a checker for transparent),
    // its hole in the crop shape, which cuts the picture only, as the save
    // does.
    Editor.prototype.renderMat = function () {
        var b = this.board, show = this.ready && !!this.doc.source && !this.cropping() && !!M.saveLayout(this.doc);

        this.placeVignette(show);

        if (!b.mat) {
            if (!show) {
                return;
            }

            b.mat = document.createElementNS(SVGNS, 'svg');
            b.mat.setAttribute('class', 'pgie-mat');
            b.mat.setAttribute('aria-hidden', 'true');
            b.mat.innerHTML = '<defs><pattern id="' + this.fxId + '-mat" patternUnits="userSpaceOnUse"><rect fill="#ffffff"/><path fill="#d5dbe1"/></pattern></defs><path fill-rule="evenodd"/>';
            this.frame.insertBefore(b.mat, this.layersSvg);
        }

        b.mat.style.display = show ? '' : 'none';

        if (!show) {
            return;
        }

        var vr = this.viewRect(), c = M.pictureBox(this.doc), x0 = Math.max(vr.x, c.x), y0 = Math.max(vr.y, c.y);
        var x1 = Math.min(vr.x + vr.w, c.x + c.w), y1 = Math.min(vr.y + vr.h, c.y + c.h), fill = this.boardFill(), q = 10 / this.view.k;
        var d = 'M' + vr.x + ' ' + vr.y + 'h' + vr.w + 'v' + vr.h + 'h' + (-vr.w) + 'Z';
        var pattern = b.mat.firstChild.firstChild, shape = this.doc.geometry.cropShape || 'rect';

        // A rounded or round hole is the whole crop box's shape: the canvas
        // edge trims it as the save does, the even-odd rule leaves its part
        // off the canvas outside the view.
        if ((x1 > x0) && (y1 > y0)) {
            d += (shape === 'rect') ? M.cropShapePath({ x: x0, y: y0, w: x1 - x0, h: y1 - y0 }, 'rect') : M.cropShapePath(c, shape);
        }

        b.mat.setAttribute('viewBox', [vr.x, vr.y, vr.w, vr.h].join(' '));
        b.mat.lastChild.setAttribute('d', d);
        b.mat.lastChild.setAttribute('fill', (fill === 'transparent') ? 'url(#' + this.fxId + '-mat)' : fill);
        pattern.setAttribute('width', 2 * q);
        pattern.setAttribute('height', 2 * q);
        pattern.firstChild.setAttribute('width', 2 * q);
        pattern.firstChild.setAttribute('height', 2 * q);
        pattern.lastChild.setAttribute('d', 'M0 0h' + q + 'v' + q + 'h' + (-q) + 'ZM' + q + ' ' + q + 'h' + q + 'v' + q + 'h' + (-q) + 'Z');
    };

    // The vignette belongs to the picture's adjustments: over the crop box
    // only, as the save draws it, when the canvas reaches past it.
    Editor.prototype.placeVignette = function (on) {
        var st = this.vignette.style, vr, c, k;

        if (!on) {
            st.left = st.top = st.width = st.height = '';
            return;
        }

        vr = this.viewRect();
        c = M.pictureBox(this.doc);
        k = this.view.k;
        st.left = ((c.x - vr.x) * k) + 'px';
        st.top = ((c.y - vr.y) * k) + 'px';
        st.width = (c.w * k) + 'px';
        st.height = (c.h * k) + 'px';
    };

    // The shown box changed by the canvas or an outward frame (an edit, undo,
    // redo): a fitted view fits it, another keeps the artwork where it is on
    // the screen. True when the view was drawn again.
    Editor.prototype.followBoard = function () {
        if (!this.ready || !this.doc.source) {
            return false;
        }

        var vr = this.viewRect(), last = this.board.last, crop = this.cropping(), v = this.view;

        this.board.last = { crop: crop, x: vr.x, y: vr.y, w: vr.w, h: vr.h };

        if (!last || crop || last.crop || ((last.x === vr.x) && (last.y === vr.y) && (last.w === vr.w) && (last.h === vr.h))) {
            return false;
        }

        if (this.fitMode) {
            this.fit();
        } else {
            this.view = { k: v.k, x: v.x + (vr.x - last.x) * v.k, y: v.y + (vr.y - last.y) * v.k };
            this.renderView();
        }

        return true;
    };

    // The Frame panel on a picture: a line, a thick line or a polaroid may
    // lie outside it, growing the canvas.
    var framePanel = Editor.panels.frame;

    Editor.panels.frame = function (body) {
        var self = this, fr = this.doc.frame;

        framePanel.call(this, body);

        if (this.doc.source && fr && M.FRAME_OUT.hasOwnProperty(fr.kind)) {
            var box = el('input', { type: 'checkbox' });

            box.checked = !!fr.outside;
            box.addEventListener('change', function () { self.setFrame({ outside: box.checked }); });
            body.appendChild(el('label', { class: 'pgie-check' }, [box, el('span', { text: t('frameOutside') })]));
        }
    };

    // A file saved before as a canvas opens from its document (the open
    // answer's canvas and doc), its layers editable, with the canvas's
    // tools and no New image dialog.
    var openFile = Editor.prototype.openFile;

    Editor.prototype.openFile = function (r) {
        var doc = (r && r.canvas && !this.opts.src) ? M.canvasOpenDoc(r.doc) : null;

        if (!doc) {
            openFile.call(this, r);
            return;
        }

        this.versionCount = Number(r.versions) || 0;
        this.versionBase = 0;
        this.canvasTemplate = !!r.template;
        this.doc = doc;
        this.layersDirty = true;

        if (!this.tools.mini) {
            this.tools = M.resolveTools('canvas', this.opts.tools);
            this.tool = this.tools.list[0];
            this.renderTools();
        }

        if (this.renderVersionCount) {
            this.renderVersionCount();
        }

        this.paintGround(doc.artboard);
        this.setReady();
        this.render();
    };

    // A picture's save lays it on its canvas (extend); a canvas reopened
    // from its file names it for a replace or a copy (the core sends its
    // PNG, picture); pictures from this computer go along to be kept as files
    // (pictures) in the target folder, a canvas another endpoint keeps
    // included (save.url, the Workspace): not for a picture's copy, which
    // keeps no document. A closed scene's pictures go too (M.animPictures()):
    // one left as a data: address keeps the document from being stored.
    Editor.saveHooks.push(function (body, mode) {
        var layout = (mode !== 'new') ? M.saveLayout(this.doc) : null, list = [];

        if (layout) {
            body.extend = layout;
        }

        if (this.doc.artboard && ((mode === 'replace') || (mode === 'copy'))) {
            body.file_id = this.opts.fileId;
        }

        if ((mode === 'replace') || (mode === 'new') || (((mode === 'copy') || (mode === 'url')) && this.doc.artboard)) {
            list = M.animPictures(this.doc);
        }

        if (list.length) {
            body.pictures = list;
        }
    });

    // The files a save kept: their layers point at them from now on.
    // A closed scene's layers too (M.picturesTaken()).
    Editor.prototype.takePictures = function (saved) {
        M.picturesTaken(this.doc, saved);
    };

    // Select with nothing selected on a canvas: the canvas first, then the
    // layers' part (layerList(), its note when there are none).
    var layersPanel = Editor.panels.select;

    Editor.panels.select = function (body) {
        if (this.doc.artboard && !this.sel.length) {
            this.boardSection(body, false);
            this.layerList(body);
            return;
        }

        layersPanel.call(this, body);
    };

    // ---- the Image tool ----

    // Why a file did not become a layer, under the key why (importBroken,
    // importRefused); a HEIC photo is told what to do with it instead.
    Editor.prototype.importSays = function (f, why) {
        var name = f.name || t('layer_image');

        this.showMessage(t(M.heicFile(f) ? 'importHeic' : why).replace('{name}', function () { return name; }), true);
    };

    // A picture the browser cannot open (an iPhone's HEIC) is said, as
    // Import says it; a frame or a slot taking the picture answers no
    // promise.
    Editor.prototype.pickPictures = function () {
        var self = this, n = 0, input = el('input', { type: 'file', accept: 'image/*', multiple: true, hidden: true });

        input.addEventListener('change', function () {
            Array.prototype.forEach.call(input.files || [], function (f) {
                if (/^image\//.test(f.type)) {
                    self.dropSpot = { at: null, n: n++ };
                    Promise.resolve(self.addPicture(f)).then(null, function () {
                        self.importSays(f, 'importBroken');
                    });
                } else if (M.heicFile(f)) {
                    self.importSays(f, 'importBroken');
                }
            });
            self.dropSpot = null;
            input.parentNode.removeChild(input);
        });
        this.root.appendChild(input);
        input.click();
    };

    Editor.panels.image = function (body) {
        var self = this;

        // One row button: the choice as its title, the other ways in (a
        // drop, a paste) as its note.
        body.classList.add('pgie-parts');
        body.appendChild(X.part(null, [
            el('button', { type: 'button', class: 'pgie-rowbtn', onclick: function () { self.pickPictures(); } }, [
                el('span', {}, [el('b', { text: t('imagePick') }), el('small', { text: t('imageNote') })]), icon('image')
            ])
        ]));

        if (X.config().api && (this.saveMode !== 'callback') && this.stickerFilesSection) {
            this.stickerFilesSection(body);
        }
    };

    // ---- a file dropped anywhere on the window ----

    X.icons.drop = 'M12 3v12M7 10l5 5 5-5M4 17v2a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-2';

    // Whether the canvas may take a drop now: open, not saving, no box open,
    // not the Languages view.
    Editor.prototype.dropOpen = function () {
        return !!(this.ready && !this.saving && !this.failed && !this.finished && !this.board.dialog && !this.confirmBox && !this.lv);
    };

    // The photo frame a drop at a point of the page would fill (frames part).
    Editor.prototype.dropFrameUnder = function () {
        return null;
    };

    // The sign over the window's body while a file is dragged over it: the
    // stage stays in sight, a photo frame under the pointer is outlined.
    Editor.prototype.dropSign = function (on, frame) {
        var d = this.dropEls, k = this.view.k, v = this.view, vr = this.viewRect();

        if (!d) {
            d = this.dropEls = {
                text: el('b', { text: t('dropLayer') }),
                say: el('span', { class: 'pgie-dropsay', role: 'status' }),
                frame: el('div', { class: 'pgie-dropframe', hidden: true })
            };
            d.sign = el('div', { class: 'pgie-dropsign', hidden: true }, [
                el('div', { class: 'pgie-dropcard' }, [icon('drop'), d.text, el('span', { text: t('dropKinds') })])
            ]);
            this.stage.parentNode.appendChild(d.sign);
            this.stage.parentNode.appendChild(d.say);
            this.stage.appendChild(d.frame);
        }

        if (on && d.sign.hidden) {
            this.dropFrameRoom(d.sign);
            d.say.textContent = t('dropLayer');
        } else if (!on) {
            d.say.textContent = '';
        }

        d.sign.hidden = !on;
        d.frame.hidden = !(on && frame);
        d.text.textContent = (on && frame) ? t('dropFrame') : t('dropLayer');

        if (on && frame) {
            d.frame.style.left = (v.x + (frame.x - vr.x) * k) + 'px';
            d.frame.style.top = (v.y + (frame.y - vr.y) * k) + 'px';
            d.frame.style.width = (frame.w * k) + 'px';
            d.frame.style.height = (frame.h * k) + 'px';
            d.frame.style.transform = frame.rot ? 'rotate(' + frame.rot + 'deg)' : '';
        }
    };

    // The sign's dashed frame runs round the stage and the panel, not
    // through the rail: its labels are as wide as its buttons. The rail's
    // width (at the left) or height (a phone's bar at the bottom) goes to
    // the frame's inset.
    Editor.prototype.dropFrameRoom = function (sign) {
        var rail = this.rail, b = sign.parentNode.getBoundingClientRect(), r = (rail && rail.offsetParent) ? rail.getBoundingClientRect() : null;
        var left = 0, bottom = 0;

        if (r && (r.width > r.height) && (r.bottom >= b.bottom - 1)) {
            bottom = b.bottom - r.top;
        } else if (r && (r.left <= b.left + 1)) {
            left = r.right - b.left;
        }

        sign.style.setProperty('--pgie-drop-left', Math.max(0, Math.round(left)) + 'px');
        sign.style.setProperty('--pgie-drop-bottom', Math.max(0, Math.round(bottom)) + 'px');
    };

    // The point of the document a drag is at, null off the stage.
    Editor.prototype.dropPoint = function (e) {
        var r = this.stage.getBoundingClientRect();

        if ((e.clientX < r.left) || (e.clientX > r.right) || (e.clientY < r.top) || (e.clientY > r.bottom)) {
            return null;
        }

        return this.toDoc(e.clientX, e.clientY);
    };

    // What of the document the stage shows, in the document's units.
    Editor.prototype.dropSeen = function () {
        var r = this.stage.getBoundingClientRect(), st = this.stageSize(), a = this.toDoc(r.left, r.top), b = this.toDoc(r.left + st.w, r.top + st.h);

        return { x: a[0], y: a[1], w: b[0] - a[0], h: b[1] - a[1] };
    };

    // The editor's whole window takes a file. Every file drag over it has
    // its default prevented, so the browser never opens the file in place of
    // the page; while the canvas cannot take it the drop is refused
    // (dropEffect none). Enters and leaves are counted: the sign shows from
    // the first enter until the drag leaves, is dropped or ends.
    Editor.prototype.bindDrop = function () {
        var self = this, win = this.dialog || this.root, depth = 0, inside = false;
        // A drag started inside the window (a picture of the panel) is not
        // taken, and a text field keeps an address dropped on it.
        var takes = function (e) {
            var types = e.dataTransfer && e.dataTransfer.types, t = e.target || {};

            return !inside && M.dropTakes(types) && ((Array.prototype.indexOf.call(types, 'Files') >= 0)
                || !(/^(INPUT|TEXTAREA|SELECT)$/.test(t.tagName || '') || t.isContentEditable));
        };

        var ended = function () {
            inside = false;
        };

        // The dragged node may leave the page before its drag ends (a tile
        // dropped on the stage redraws the panel): its dragend then reaches
        // that node only, never the window, so the node is listened to too.
        win.addEventListener('dragstart', function (e) {
            inside = true;

            if (e.target && e.target.addEventListener) {
                e.target.addEventListener('dragend', ended, { once: true });
            }
        });
        win.addEventListener('dragend', ended);
        var over = function (e) {
            var open = self.dropOpen();

            e.preventDefault();
            e.dataTransfer.dropEffect = open ? 'copy' : 'none';
            self.dropSign(open, open ? self.dropFrameUnder(e) : null);
        };

        win.addEventListener('dragenter', function (e) {
            if (takes(e)) {
                depth++;
                over(e);
            }
        });
        win.addEventListener('dragover', function (e) {
            if (takes(e)) {
                over(e);
            }
        });
        win.addEventListener('dragleave', function (e) {
            if (takes(e)) {
                depth = Math.max(0, depth - 1);

                if (!depth) {
                    self.dropSign(false);
                }
            }
        });
        win.addEventListener('drop', function (e) {
            // A drop ends the drag, the one started inside too.
            if (inside) {
                inside = false;
                return;
            }

            if (!takes(e)) {
                return;
            }

            e.preventDefault();
            depth = 0;
            self.dropSign(false);

            if (self.dropOpen()) {
                var files = Array.prototype.slice.call(e.dataTransfer.files || []), at = self.dropPoint(e);

                if (files.length) {
                    self.dropFiles(files, at);
                } else {
                    self.dropAddress(M.dropAddress(dropData(e.dataTransfer), location.origin), at);
                }
            }
        });
    };

    // What a drag or a clipboard carries as text: { uri, html, text }.
    function dropData(dt) {
        var get = function (type) {
            try {
                return dt.getData(type) || '';
            } catch (e) {
                return '';
            }
        };

        return dt ? { uri: get('text/uri-list'), html: get('text/html'), text: get('text/plain') } : {};
    }

    Editor.dropData = dropData;

    // An item that came by its address (M.dropAddress()), dropped at a
    // point of the document (null off the stage) or pasted. Another site's
    // address is never fetched: the notice tells the cure. With the
    // editor's API the action site_file reads the file through the gates of
    // Import's lists and it becomes a layer by its kind, nothing uploaded
    // again; with a callback save a picture is read with the person's own
    // session and goes through importFile(), a video or a sound is refused
    // as Import refuses them there. Answers whether the address was taken.
    Editor.prototype.dropAddress = function (addr, at) {
        var self = this;

        if (!addr) {
            return false;
        }

        if (!addr.same) {
            this.showMessage(t('dropOutside'), true);
            return true;
        }

        var missing = function () {
            if (!self.finished) {
                self.showMessage(t('dropMissing'), true);
            }
        };

        if (this.importApi()) {
            this.request({ action: 'site_file', path: addr.path }).then(function (r) {
                if (self.finished) {
                    return;
                }

                if (!r || (r.status !== 'success') || !r.file) {
                    self.showMessage((r && r.message) || t('dropMissing'), true);
                    return;
                }

                self.dropSiteFile(r.file, at);
            }, missing);

            return true;
        }

        // M.importKind() tells a picture by its type, which an address has
        // not: its name's extension does.
        var name = decodeURIComponent(addr.path.split('/').pop() || ''), kind = M.importKind({ name: name, type: '' });

        kind = (!kind && /\.(jpe?g|png|gif|webp)$/i.test(name)) ? 'picture' : kind;

        if (kind === 'video') {
            this.showMessage(t('clipNeedsFiles'), true);
        } else if (kind === 'sound') {
            this.showMessage(t('soundNeedsFiles'), true);
        } else if ((kind === 'picture') || (kind === 'svg')) {
            fetch(addr.url, { credentials: 'same-origin' }).then(function (res) {
                if (!res.ok) {
                    throw new Error('missing');
                }

                return res.blob();
            }).then(function (blob) {
                var f;

                if (self.finished) {
                    return;
                }

                try {
                    f = new File([blob], name, { type: blob.type || '' });
                } catch (e) {
                    f = blob;
                    f.name = name;
                }

                self.dropFiles([f], at);
            }).catch(missing);
        } else {
            missing();
        }

        return true;
    };

    // A file of the site the action site_file answered, as a layer by its
    // kind: a picture through addFilePicture() under the point (it keeps the
    // file's address and id; a photo frame under it is filled), an SVG
    // through the sanitizer by its id, a video and a sound as their site
    // lists make them.
    Editor.prototype.dropSiteFile = function (f, at) {
        if ((f.kind === 'video') && this.clipPicked) {
            this.clipPicked(f, null);
        } else if ((f.kind === 'sound') && this.addSound) {
            this.addSound(f);
        } else if ((f.kind === 'picture') || (f.kind === 'svg')) {
            if (at && this.frameDropAt && (f.kind === 'picture')) {
                this.frameDropAt(at[0], at[1]);
            }

            this.dropSpot = { at: at, n: 0 };
            this.importPicked(f);
            this.dropSpot = null;
            this.frameDrop = null;
        } else {
            this.showMessage(t('dropMissing'), true);
        }
    };

    // Each dropped, chosen or pasted file through importFile(), in order; a
    // picture lands at the point it is dropped at (dropSpot, read by
    // addPicture()), in the middle where there is none (at null), each next
    // one 24 px further right and down.
    Editor.prototype.dropFiles = function (files, at) {
        var self = this, n = 0;

        files.forEach(function (f) {
            self.dropSpot = (M.importKind(f) === 'picture') ? { at: at, n: n++ } : null;
            self.importFile(f);
            self.dropSpot = null;
        });
    };

    // Where a dropped picture of w x h goes: { x, y } (M.dropPlace()).
    Editor.prototype.dropPlace = function (spot, w, h) {
        return M.dropPlace({ box: this.viewRect(), seen: this.dropSeen(), w: w, h: h, at: spot.at, n: spot.n, step: 24 / (this.view.k || 1) });
    };

    // ---- Import in the top bar ----

    X.icons['import'] = 'M12 15V4M7.5 8.5L12 4l4.5 4.5M4.5 15v4.5h15V15';

    // Whether Files can be listed and an SVG passed through the server's
    // sanitizer: the editor's API, not a caller's own save.
    Editor.prototype.importApi = function () {
        return !!X.config().api && (this.saveMode !== 'callback');
    };

    // More items of the Import menu (the video layer's part): fn() on the
    // editor gives [label, action] or null.
    Editor.importItems = [];

    // The design file's script (pg_image_editor_design.js), loaded the first
    // time Import's design item is used: it is not part of the canvas's load.
    Editor.prototype.designScript = function () {
        if (this.designImport) {
            return Promise.resolve();
        }

        return (X.config().design || []).reduce(function (p, url) {
            return p.then(function () {
                return new Promise(function (resolve, reject) {
                    var tag = document.createElement('script');

                    tag.src = url;
                    tag.onload = resolve;
                    tag.onerror = reject;
                    document.head.appendChild(tag);
                });
            });
        }, Promise.resolve());
    };

    // A presentation of Files opened here (opts.designFile { url, name },
    // the preview's Edit in Artifact Canvas): its bytes fetched from its
    // address and read as the New image dialog's "Open a design file"
    // reads a file from this computer, its pages chosen in the window.
    Editor.prototype.designFileOpen = function (file) {
        var self = this;

        this.showMessage(t('designReading'));

        Promise.all([this.designScript(), fetch(file.url, { credentials: 'same-origin' }).then(function (r) {
            if (!r.ok) {
                throw new Error('fetch');
            }

            return r.blob();
        })]).then(function (got) {
            var blob = got[1], f;

            if (self.finished) {
                return null;
            }

            try {
                f = new File([blob], file.name || '', { type: blob.type || '' });
            } catch (e) {
                f = blob;
                f.name = file.name || '';
            }

            return self.designImport(f, 'new');
        }).catch(function () {
            if (!self.finished) {
                self.showMessage(t('designError'), true);
            }
        });
    };

    // Import's "A design file (.pptx)": a page of it as one group.
    Editor.importItems.push(function () {
        var self = this;

        return this.importApi() ? [t('designImport'), function () {
            self.designScript().then(function () {
                self.designPick('import');
            }, function () {
                self.showMessage(t('designError'), true);
            });
        }] : null;
    });

    // Rows of the New image dialog under its sizes: fn() on the editor
    // gives an element or null; close() closes the dialog as Cancel does.
    Editor.newImageRows = [];

    // Rows of the New image dialog above its sizes: fn(api) on the editor
    // gives an element or null. api.close() closes the dialog as Cancel
    // does; api.choose(make) picks a ready document instead of a blank
    // board (make() gives { artboard, layers }), null goes back to blank.
    // While one is picked the sizes and backgrounds are hidden.
    Editor.newImageHeads = [];

    // "Open a design file": a new canvas from a folder of Files (save mode
    // new) opens a .pptx's pages as canvases or scenes. How the file is made
    // and the reading or its refusal are written under the button; the
    // dialog closes once the file is read and the window shows its pages.
    Editor.newImageRows.push(function (close) {
        var self = this, note, row;

        if (!this.importApi() || (this.saveMode !== 'new') || !(this.opts.save && this.opts.save.folderId)) {
            return null;
        }

        note = el('p', { class: 'pgie-doorhint', text: t('designDoorHint') });

        var say = function (text, error) {
            note.textContent = text;
            note.classList.toggle('pgie-derror', !!error);
            note.setAttribute('role', error ? 'alert' : 'status');
        };

        row = el('div', { class: 'pgie-door' }, [
            el('button', { type: 'button', class: 'pgie-btn pgie-doorbtn', onclick: function () {
                self.designScript().then(function () {
                    self.designPick('new', say, close);
                }, function () {
                    say(t('designError'), true);
                });
            } }, [X.icon('import'), el('span', { text: t('designDoor') })]),
            note
        ]);

        return row;
    });

    // A file from this computer, a drop or a paste (M.importKind()): an SVG
    // becomes one SVG layer (svgImport(), through the sanitizer), a video a
    // video layer (videoImport()), a sound a sound at the playhead
    // (soundImport()), any other picture a picture layer as the Image tool
    // makes it. A file Import refuses is said, never dropped in silence.
    Editor.prototype.importFile = function (f) {
        var self = this, kind = M.importKind(f);

        if ((kind === 'svg') && this.svgImport && this.importApi()) {
            var reader = new FileReader();

            reader.onload = function () {
                self.importSvgRequest({ svg: String(reader.result) }, f.name || '');
            };
            reader.readAsText(f);
        } else if ((kind === 'video') && this.videoImport) {
            this.videoImport(f);
        } else if ((kind === 'sound') && this.soundImport) {
            this.soundImport(f);
        } else if (/^image\//.test(f.type || '')) {
            // A frame or a slot taking the picture answers no promise.
            Promise.resolve(this.addPicture(f)).then(null, function () {
                self.importSays(f, 'importBroken');
            });
        } else {
            this.importSays(f, 'importRefused');
        }
    };

    // The sanitized SVG from the server, made a layer; a refusal is shown.
    // One after the other: each answer's ids are clear of those the document
    // holds when it is asked for.
    Editor.prototype.importSvgRequest = function (body, name) {
        var self = this;

        body.action = 'svg_import';
        this.svgImports = (this.svgImports || Promise.resolve()).then(function () {
            if (self.finished) {
                return null;
            }

            body.taken = Editor.svgWords.taken(self.doc);

            return self.request(body);
        }).then(function (r) {
            if (self.finished) {
                return null;
            }

            if (!r || (r.status !== 'success')) {
                self.showMessage((r && r.message) || t('importError'), true);
                return null;
            }

            return self.svgImportAnswer(r, name || r.name || '');
        }).catch(function () {
            self.showMessage(t('importError'), true);
        });
    };

    Editor.prototype.pickImports = function () {
        var self = this, input = el('input', { type: 'file', accept: 'image/*,.svg' + (this.videoImport ? ',video/mp4,video/webm,.mp4,.m4v,.webm' : ''), multiple: true, hidden: true });

        input.addEventListener('change', function () {
            self.dropFiles(Array.prototype.slice.call(input.files || []), null);
            input.parentNode.removeChild(input);
        });
        this.root.appendChild(input);
        input.click();
    };

    Editor.prototype.toggleImportMenu = function (open) {
        var self = this, ib = this.importBox;

        open = (open === undefined) ? !this.importMenu : open;

        if (this.importMenu) {
            ib.removeChild(this.importMenu);
            this.importMenu = null;
            document.removeEventListener('pointerdown', this.importOutside, true);
        }

        this.importBtn.setAttribute('aria-expanded', open ? 'true' : 'false');

        if (!open) {
            return;
        }

        var item = function (label, fn) {
            return el('button', { type: 'button', role: 'menuitem', text: label, onclick: function () {
                self.toggleImportMenu(false);
                fn();
            } });
        };
        var items = [item(t('importComputer'), function () { self.pickImports(); })];

        if (this.importApi()) {
            items.push(item(t('importSite'), function () { self.openImportFiles(); }));
        }

        Editor.importItems.forEach(function (more) {
            var it = more.call(self);

            if (it) {
                items.push(item(it[0], it[1]));
            }
        });

        this.importMenu = el('div', { class: 'pgie-menu pgie-importmenu', role: 'menu', 'aria-label': t('import') }, items);

        // Arrows move between the items; the editor's keys stay out.
        this.importMenu.addEventListener('keydown', function (e) {
            var list = Array.prototype.slice.call(self.importMenu.querySelectorAll('button')), at = list.indexOf(document.activeElement);

            if ((e.key === 'Escape') || (e.key === 'Tab')) {
                return;
            }

            e.stopPropagation();

            if ((e.key === 'ArrowDown') || (e.key === 'ArrowUp')) {
                e.preventDefault();
                list[(at + ((e.key === 'ArrowDown') ? 1 : list.length - 1)) % list.length].focus();
            } else if ((e.key === 'Home') || (e.key === 'End')) {
                e.preventDefault();
                list[(e.key === 'Home') ? 0 : list.length - 1].focus();
            }
        });
        this.importOutside = function (e) {
            if (self.importMenu && !ib.contains(e.target)) {
                self.toggleImportMenu(false);
            }
        };
        document.addEventListener('pointerdown', this.importOutside, true);
        ib.appendChild(this.importMenu);
        items[0].focus();
    };

    // ---- the one picker ----

    // The one picker (assets/js/pg_picker.js) answers From the site on a
    // panel screen, where Bootstrap 6 dialogs are (pgUI 6): it opens over
    // the editor in the browser's top layer. A site page in Edit mode has
    // neither, so it keeps the editor's own Files lists.
    Editor.prototype.sitePickerOk = function () {
        var ui = window.pgUI;

        return !!X.config().picker && !!ui && (typeof ui.version === 'function') && (ui.version() === 6);
    };

    // The picker's script, and its settings where the screen did not print
    // them (#pg_picker_config), loaded once.
    var pickerLoading = null;

    function pickerLoad() {
        if (window.pgPicker && window.pgPicker.open) {
            return Promise.resolve(window.pgPicker);
        }

        if (pickerLoading) {
            return pickerLoading;
        }

        var cfg = X.config().picker || {}, urls = (cfg.scripts || []).slice();

        if (!document.getElementById('pg_picker_config')) {
            document.head.appendChild(el('script', { type: 'application/json', id: 'pg_picker_config', text: JSON.stringify(cfg.config || {}) }));
        }

        pickerLoading = new Promise(function (resolve, reject) {
            (function next() {
                if (!urls.length) {
                    if (window.pgPicker && window.pgPicker.open) {
                        resolve(window.pgPicker);
                    } else {
                        reject(new Error('picker'));
                    }

                    return;
                }

                var tag = document.createElement('script');

                tag.src = urls.shift();
                tag.onload = next;
                tag.onerror = function () { reject(new Error('picker')); };
                document.head.appendChild(tag);
            })();
        }).catch(function (e) {
            pickerLoading = null;
            throw e;
        });

        return pickerLoading;
    }

    // A pick of the picker as the editor's Files lists hand a file on:
    // id, name, address, picture size, size as text and whether it is SVG.
    Editor.pickedFile = function (item) {
        return {
            id: item.id, name: String(item.text || ''), url: String(item.url || ''),
            width: item.width || 0, height: item.height || 0,
            size: item.size_label || '', svg: String(item.type || '').toLowerCase() === 'svg'
        };
    };

    // Opens the picker on a kind of pg_picker_kinds() and answers the file
    // picked, or null. The focus goes back to back (or the Import button)
    // when the button that opened it has gone with its menu.
    Editor.prototype.sitePick = function (kind, title, back) {
        var self = this;

        return pickerLoad().then(function (P) {
            return P.open({ kind: kind, title: title });
        }).then(function (item) {
            var to = back || self.importBtn;

            if (!self.finished && to && to.focus && self.root.contains(to) && (!document.activeElement || (document.activeElement === document.body))) {
                to.focus();
            }

            return (item && !self.finished) ? Editor.pickedFile(item) : null;
        }, function () {
            self.showMessage(t('stickerFilesError'), true);

            return null;
        });
    };

    // A file from the site imported: an SVG as its own layer, a picture as
    // a picture layer; given pick(file), that picture is handed to it.
    Editor.prototype.importPicked = function (f, pick) {
        if (pick) {
            pick(f);
            return;
        }

        this.toSelect();

        if (f.svg) {
            this.importSvgRequest({ file_id: f.id }, f.name);
        } else {
            this.addFilePicture(f);
        }
    };

    // "From the site": the picker (pictures and SVG files; given pick(file),
    // pictures only, handed to it) or, without it, the Files list of the
    // sticker part over the editor.
    Editor.prototype.openImportFiles = function (pick) {
        var self = this, st = this.importFiles, timer = null;

        if (this.sitePickerOk()) {
            pick = (typeof pick === 'function') ? pick : null;
            this.sitePick(pick ? 'canvas_photo' : 'canvas_picture', t('importSite'), pick ? document.activeElement : this.importBtn).then(function (f) {
                if (f) {
                    self.importPicked(f, pick);
                }
            });

            return;
        }

        st.pick = (typeof pick === 'function') ? pick : null;
        var find = el('input', { type: 'search', class: 'pgie-input pgie-stkfind', value: st.search, placeholder: t('stickerFilesFind'), 'aria-label': t('stickerFilesFind') });
        var close = button('pgie-ibtn', t('close'), 'close', function () { self.closeConfirm(); });

        st.grid = el('div', { class: 'pgie-stkfiles pgie-importfiles' });
        find.addEventListener('input', function () {
            clearTimeout(timer);
            timer = setTimeout(function () { self.loadImportFiles(find.value); }, 350);
        });

        this.confirmBox = el('div', { class: 'pgie-confirm', role: 'dialog', 'aria-modal': 'true', 'aria-labelledby': 'pgie-import-title' }, [
            el('div', { class: 'pgie-confirm-box pgie-importbox' }, [
                el('div', { class: 'pgie-importhead' }, [el('h2', { id: 'pgie-import-title', text: t('importSite') }), close]),
                find,
                st.grid
            ])
        ]);
        this.confirmReturn = st.pick ? document.activeElement : this.importBtn;
        this.root.appendChild(this.confirmBox);
        this.loadImportFiles(st.search);
        find.focus();
    };

    Editor.prototype.loadImportFiles = function (search) {
        var self = this, st = this.importFiles, ask = ++st.serial;

        st.search = search || '';
        this.request({ action: 'sticker_files', search: st.search, svg: !st.pick }).then(function (r) {
            if (ask === st.serial) {
                self.showImportFiles((r && (r.status === 'success')) ? (r.files || []) : null);
            }
        }, function () {
            if (ask === st.serial) {
                self.showImportFiles(null);
            }
        });
    };

    Editor.prototype.showImportFiles = function (list) {
        var self = this, grid = this.importFiles.grid;

        if (!grid || !this.confirmBox || !this.confirmBox.contains(grid)) {
            return;
        }

        grid.textContent = '';

        if (!list || !list.length) {
            grid.appendChild(el('p', { class: 'pgie-note', text: t(list ? 'stickerFilesNone' : 'stickerFilesError') }));
            return;
        }

        list.forEach(function (f) {
            grid.appendChild(el('button', { type: 'button', class: 'pgie-stkfile', title: f.name, 'aria-label': f.name, onclick: function () {
                var pick = self.importFiles.pick;

                self.closeConfirm();
                self.importPicked(f, pick);
            } }, [
                el('img', { src: f.url, alt: '', loading: 'lazy', decoding: 'async', draggable: 'false' })
            ]));
        });
    };

    // The Import button, before Save, where layers can be added: not on the
    // mini bar or a file being optimised. Named, so a part may put its own
    // button beside it (the data layer's Data).
    Editor.topImport = function () {
        var self = this;

        if (this.tools.list.indexOf('select') < 0) {
            return null;
        }

        this.importBtn = el('button', { type: 'button', class: 'pgie-btn pgie-importbtn', title: t('import'), 'aria-label': t('import'), 'aria-haspopup': 'menu', 'aria-expanded': 'false', onclick: function () {
            self.toggleImportMenu();
        } }, [X.icon('import'), el('span', { class: 'pgie-vlabel', text: t('import') })]);
        this.importBox = el('div', { class: 'pgie-importwrap' }, [this.importBtn]);

        return this.importBox;
    };

    Editor.topItems.push(Editor.topImport);

    Editor.inits.push(function () {
        this.importMenu = null;
        this.importFiles = { search: '', serial: 0, grid: null };
    });

    // Escape closes the menu first, the focus back on its button.
    Editor.escapes.unshift(function () {
        if (!this.importMenu) {
            return false;
        }

        this.toggleImportMenu(false);
        this.importBtn.focus();

        return true;
    });

    // ---- the New image dialog ----

    // Over the editor: the presets (custom shows width and height), the
    // backgrounds, Cancel (the canvas as it was opened) and Create. Its keys
    // stay in it: Tab goes round, Escape cancels, Enter in a size creates.
    // Opened as a presentation it is "New presentation" with the 16:9 size
    // chosen (M.blankStart()).
    Editor.prototype.openNewImage = function () {
        var self = this, a = this.doc.artboard, start = M.blankStart(!!this.opts.presentation, a.width, a.height);
        var s = { preset: start.preset, w: a.width, h: a.height, bg: a.background, design: null };
        var presets = el('div', { class: 'pgie-presets' }), bgs = el('div', { class: 'pgie-bgopts' });
        var w = el('input', { type: 'number', class: 'pgie-input', min: '16', max: '8000', value: String(s.w), 'aria-label': t('width') });
        var h = el('input', { type: 'number', class: 'pgie-input', min: '16', max: '8000', value: String(s.h), 'aria-label': t('height') });
        var custom = el('div', { class: 'pgie-wh' }, [w, el('span', { text: '×' }), h, el('span', { text: 'px' })]);
        var create = el('button', { type: 'button', class: 'pgie-btn pgie-primary', text: t('create'), onclick: function () { self.closeNewImage(s); } });
        var cancel = el('button', { type: 'button', class: 'pgie-btn', text: t('cancel'), onclick: function () { self.closeNewImage(null); } });
        var refresh = function () {
            Array.prototype.forEach.call(presets.children, function (n) {
                var on = n.getAttribute('data-preset') === s.preset;

                n.classList.toggle('on', on);
                n.setAttribute('aria-pressed', on ? 'true' : 'false');
            });
            Array.prototype.forEach.call(bgs.children, function (n) {
                var on = n.getAttribute('data-bg') === s.bg;

                n.classList.toggle('on', on);
                n.setAttribute('aria-pressed', on ? 'true' : 'false');
            });
            custom.hidden = (s.preset !== 'custom');
            check();
        };
        // A custom side must be a number of 16-8000 px: an empty or refused
        // field (the browser reads '12,5' as '') is marked and Create waits,
        // instead of the side silently becoming the 16 px minimum.
        var sideOk = function (v) {
            var n = (String(v).trim() === '') ? NaN : Number(v);

            return isFinite(n) && (n >= 16) && (n <= 8000);
        };
        var check = function () {
            var mine = (s.preset === 'custom') && !s.design, okW = !mine || sideOk(w.value), okH = !mine || sideOk(h.value);

            w.setAttribute('aria-invalid', okW ? 'false' : 'true');
            h.setAttribute('aria-invalid', okH ? 'false' : 'true');
            create.disabled = !(okW && okH);

            return okW && okH;
        };

        M.BOARD_PRESETS.concat([['custom', 0, 0]]).forEach(function (p) {
            var pw = p[1] || 1, ph = p[2] || 1, k = 30 / Math.max(pw, ph);

            presets.appendChild(el('button', { type: 'button', class: 'pgie-preset', 'data-preset': p[0], onclick: function () {
                s.preset = p[0];
                refresh();

                if (p[0] === 'custom') {
                    w.focus();
                }
            } }, [
                el('span', { class: 'pgie-pthumb' }, [el('span', { class: (p[0] === 'custom') ? 'pgie-pcustom' : null,
                    style: 'width: ' + Math.max(8, Math.round(pw * k)) + 'px; height: ' + Math.max(8, Math.round(ph * k)) + 'px' })]),
                el('span', { class: 'pgie-ptext' }, [
                    el('b', { text: t('preset_' + p[0]) }),
                    el('span', { text: p[1] ? p[1] + ' × ' + p[2] + ' px' : t('width') + ' × ' + t('height') })
                ])
            ]));
        });

        M.BOARD_BACKGROUNDS.forEach(function (c) {
            bgs.appendChild(el('button', { type: 'button', class: 'pgie-bgopt', 'data-bg': c[0], onclick: function () {
                s.bg = c[0];
                refresh();
            } }, [
                el('span', { class: 'pgie-bgsw' + ((c[0] === 'transparent') ? ' pgie-checker' : ''), style: (c[0] === 'transparent') ? null : 'background: ' + c[0] }),
                el('span', { text: t(c[1]) })
            ]));
        });

        [w, h].forEach(function (input) {
            input.addEventListener('input', function () {
                s.w = w.value;
                s.h = h.value;
                check();
            });
            input.addEventListener('keydown', function (e) {
                if (e.key === 'Enter') {
                    e.preventDefault();

                    if (check()) {
                        self.closeNewImage(s);
                    }
                }
            });
        });

        var rows = Editor.newImageRows.map(function (fn) {
            return fn.call(self, function () { self.closeNewImage(null); });
        });

        var box, heads = Editor.newImageHeads.map(function (fn) {
            return fn.call(self, {
                close: function () { self.closeNewImage(null); },
                choose: function (make) {
                    s.design = make || null;
                    box.classList.toggle('pgie-newdesign', !!make);
                    check();
                }
            });
        });

        box = el('div', { class: 'pgie-confirm-box pgie-newbox' }, [
            el('h2', { id: 'pgie-new-title', text: t(start.title) })
        ].concat(heads, [
            presets,
            custom
        ], rows, [
            el('div', { class: 'pgie-newbg' }, [section(t('boardBackground'), bgs)]),
            el('div', { class: 'pgie-confirm-actions' }, [cancel, create])
        ]));

        this.board.dialog = el('div', { class: 'pgie-confirm', role: 'dialog', 'aria-modal': 'true', 'aria-labelledby': 'pgie-new-title' }, [box]);
        this.board.dialog.addEventListener('keydown', function (e) {
            var list = Array.prototype.filter.call(box.querySelectorAll('button, input'), function (n) { return !n.disabled && n.offsetParent !== null; });
            var i = list.indexOf(document.activeElement);

            // The editor's own keys wait till the dialog has closed.
            e.stopPropagation();

            if (e.key === 'Escape') {
                e.preventDefault();
                self.closeNewImage(null);
            } else if ((e.key === 'Tab') && list.length && (e.shiftKey ? i <= 0 : i === list.length - 1)) {
                e.preventDefault();
                list[e.shiftKey ? list.length - 1 : 0].focus();
            }
        });
        this.board.dialog.addEventListener('paste', function (e) { e.stopPropagation(); });
        refresh();
        this.root.appendChild(this.board.dialog);
        (presets.querySelector('.on') || create).focus();
    };

    // s: the dialog's choice, or null for Cancel. The chosen canvas is the
    // one the editor opened with: nothing to undo, and nothing to save yet
    // but a design's layers, which count as a change (a canvas saved over
    // its address keeps them).
    Editor.prototype.closeNewImage = function (s) {
        var a = this.doc.artboard, p, layers = null;

        if (s && s.design) {
            p = s.design.call(this);
            a.width = p.artboard.width;
            a.height = p.artboard.height;
            a.background = p.artboard.background;
            layers = p.layers;

            // The design's ground looks: its gradient or blobs and its texture.
            ['grad', 'texture'].forEach(function (k) {
                if (p.artboard[k]) {
                    a[k] = M.clone(p.artboard[k]);
                } else {
                    delete a[k];
                }
            });
        } else if (s) {
            p = M.BOARD_PRESETS.filter(function (x) { return x[0] === s.preset; })[0];
            a.width = p ? p[1] : M.boardSide(s.w);
            a.height = p ? p[2] : M.boardSide(s.h);
            a.background = s.bg;
            delete a.grad;
            delete a.texture;
        }

        if (s) {
            this.opening = M.clone(this.doc);

            if (layers) {
                this.doc.layers = layers;
            }

            this.settleDirty();
            this.layersDirty = true;
            this.renderMeta();
        }

        this.board.dialog.parentNode.removeChild(this.board.dialog);
        this.board.dialog = null;
        this.fit();
        this.render();
        this.stage.focus({ preventScroll: true });
    };

    Editor.inits.push(function () {
        // anchor: where a typed size keeps the board; ghost: the board while
        // a handle is dragged; dialog: the New image dialog while it is open.
        // mat: a picture canvas's fill; last: the box last shown.
        this.board = { anchor: [0.5, 0.5], ghost: null, el: null, size: null, dialog: null, ask: !!this.opts.blank && !this.tools.mini, bound: false,
            mat: null, last: null };
    });

    Editor.views.push(function () {
        if (!this.board.bound) {
            this.board.bound = true;
            this.bindDrop();
        }

        if (this.board.ask) {
            this.board.ask = false;

            if (this.opts.designFile && this.importApi() && (this.saveMode === 'new')) {
                this.designFileOpen(this.opts.designFile);
            } else {
                this.openNewImage();
            }
        }

        if (this.followBoard()) {
            return;
        }

        this.renderMat();
        this.renderBoard();
    });

    // ---- the picture as the bottom layer ----

    var PIC_HANDLES = ['nw', 'ne', 'se', 'sw'];

    // The picture is the Select tool's to move: unlocked, not while cropping.
    Editor.prototype.pictureOn = function () {
        return this.ready && (this.tool === 'select') && !this.cropping() && M.pictureFree(this.doc);
    };

    // The picture selected (true) or not; a layer selected drops it.
    Editor.prototype.selectPicture = function (on) {
        this.board.pic = !!on && M.pictureFree(this.doc);

        if (this.board.pic) {
            this.sel = [];
        }

        this.render();
    };

    // Unlocked or locked again, where it is: one undo step. Unlocking a
    // photo without a canvas makes one on the picture.
    Editor.prototype.lockPicture = function (locked) {
        var next = M.lockPicture(this.doc, locked);

        this.board.pic = !locked && (this.tool === 'select');

        if (this.board.pic) {
            this.sel = [];
        }

        this.change(function (doc) { doc.canvas = next.canvas; });
    };

    // The picture deleted: the canvas with its fill and the layers become
    // an artboard (M.dropPicture()), one undo step.
    Editor.prototype.deletePicture = function () {
        this.board.pic = false;
        this.replaceDoc(M.dropPicture(this.doc));
        this.syncKind();
    };

    // A picture converted to a layer is kept at most this long a side, as a
    // cut-out is (a data: URL in the document until a save keeps it).
    var LAYER_SIDE = 4096;

    // Whether the background can become a layer: the server draws the
    // picture (action base), so it needs the editor's API and the file.
    Editor.prototype.pictureLayerOn = function () {
        return this.ready && !!this.doc.source && !this.doc.artboard && !this.cropping() && !!this.fetchBase && !!X.config().api && !!this.opts.fileId;
    };

    // The picture the server drew as a data: URL at most LAYER_SIDE a side:
    // a JPEG when nothing in it is see-through, else a PNG.
    function layerPicture(img) {
        var k = Math.min(1, LAYER_SIDE / Math.max(img.naturalWidth, img.naturalHeight, 1)), canvas = document.createElement('canvas'), g, data, i;

        canvas.width = Math.max(1, Math.round(img.naturalWidth * k));
        canvas.height = Math.max(1, Math.round(img.naturalHeight * k));
        g = canvas.getContext('2d');
        g.drawImage(img, 0, 0, canvas.width, canvas.height);
        data = g.getImageData(0, 0, canvas.width, canvas.height).data;

        for (i = 3; i < data.length; i += 4) {
            if (data[i] < 255) {
                return { url: canvas.toDataURL('image/png'), ext: 'png' };
            }
        }

        return { url: canvas.toDataURL('image/jpeg', 0.92), ext: 'jpg' };
    }

    // Convert to a layer, as other editors convert a background layer: the
    // picture as the server draws it (a PNG, so erased areas stay clear)
    // becomes a picture layer at the bottom of a canvas of the photo's size
    // (M.pictureLayer()), the canvas keeping its fill, so layers can go
    // under it. Its crop, colour, erased and adjusted areas and redaction
    // are in its pixels: the picture's own tools no longer apply. One undo
    // step back to the photo; an edit made while the server drew it leaves
    // the photo as it is. The layer's file is named after the photo and
    // Background ("cover-background.png"): a copy of the photo saved as a
    // canvas takes the photo's own name beside it.
    Editor.prototype.pictureToLayer = function () {
        var self = this, before = M.clone(this.doc);
        var stem = String(this.opts.fileName || this.nameEl.textContent || '').replace(/\.[a-z0-9]{2,5}$/i, '');

        stem = (stem ? stem + '-' : '') + t('boardBackground');

        if (!this.pictureLayerOn() || this.pictureLayering) {
            return;
        }

        this.pictureLayering = true;
        this.fetchBase(true, t('pictureLayerError')).then(function (img) {
            var pic = layerPicture(img), next;

            self.pictureLayering = false;

            if (!M.sameDocument(self.doc, before)) {
                return;
            }

            next = M.pictureLayer(self.doc, pic.url, stem + '.' + pic.ext);
            self.board.pic = false;
            self.tool = 'select';
            self.sel = [next.layers[0].id];
            self.replaceDoc(next);
            self.syncKind();
        }).then(null, function (err) {
            // The server's refusal says why; anything else (no network, a
            // picture that cannot be read back) gets the general sentence.
            self.pictureLayering = false;
            self.showMessage((err && (err.name === 'Error') && err.message) || t('pictureLayerError'), true);
        });
    };

    // What a send to a channel posts (pg_image_editor.js, sendTo()): a
    // canvas as it is; a photo as a copy turned into a canvas the way
    // Convert to a layer turns it (M.pictureLayer(): the picture as the
    // server draws it, the bottom layer of a canvas of its size, the edits
    // above), the open document left as it is. photo names that layer, so
    // the channel refuses it with its own sentence when it is too large.
    Editor.prototype.canvasCopy = function () {
        var self = this, before;
        var stem = String(this.opts.fileName || this.nameEl.textContent || '').replace(/\.[a-z0-9]{2,5}$/i, '');

        if (this.doc.artboard) {
            return Promise.resolve({ doc: this.doc, photo: '' });
        }

        if (!this.pictureLayerOn()) {
            return Promise.reject(new Error(t('sendError')));
        }

        before = M.clone(this.doc);

        return this.fetchBase(true, t('sendError')).then(function (img) {
            var pic = layerPicture(img), doc = M.pictureLayer(before, pic.url, (stem ? stem + '-' : '') + t('boardBackground') + '.' + pic.ext);

            return { doc: doc, photo: doc.layers[0].id };
        });
    };

    // The rail, the picture and the frame's fill follow the document's kind
    // after a deletion of the picture and its undo or redo.
    Editor.prototype.syncKind = function () {
        var a = this.doc.artboard, want = a ? 'canvas' : this.board.profile;

        if (this.img) {
            this.img.style.display = a ? 'none' : '';
        }

        this.paintGround(a);

        if (a || !M.pictureFree(this.doc)) {
            this.board.pic = false;
        }

        if (!this.tools.mini && this.board.profile && (this.tools.profile !== want)) {
            this.tools = M.resolveTools(want, this.opts.tools);

            if (this.tools.list.indexOf(this.tool) < 0) {
                this.tool = this.tools.list[0];
            }

            this.renderTools();
            this.fit();
        }
    };

    // A press with Select: a handle of the selected picture resizes it, a
    // press on the picture where no layer lies selects and moves it.
    var startDrag = Editor.prototype.startDrag;

    Editor.prototype.startDrag = function (e) {
        var b = this.board, h = e.target && e.target.getAttribute && e.target.getAttribute('data-h'), p, box, hit;

        if (!this.pictureOn()) {
            b.pic = false;
            return startDrag.call(this, e);
        }

        p = this.toDoc(e.clientX, e.clientY);
        box = M.pictureBox(this.doc);

        if (b.pic && h && b.picEl && b.picEl.contains(e.target)) {
            this.drag = { kind: 'picture', h: h, start: box, doc: M.clone(this.doc) };
        } else {
            // A redacted area takes the press only inside its outline; an
            // erased or adjusted area is the picture's own, so a press in a
            // see-through hole takes the picture with it. A selected layer
            // within a finger's reach keeps the press (pickedReach()).
            hit = M.hitLayer(this.doc, p[0], p[1], 4 / this.view.k, function (l, q) { return !M.pictureArea(l) && M.areaHit(l, q); }, this.pickedReach(e));

            if (hit || (p[0] < box.x) || (p[1] < box.y) || (p[0] > box.x + box.w) || (p[1] > box.y + box.h)) {
                b.pic = false;
                return startDrag.call(this, e);
            }

            if (!b.pic) {
                this.selectPicture(true);
            }

            // A click on the picture outside the selected area deselects it
            // as anywhere else (endDrag()).
            this.drag = { kind: 'picture', h: null, at: p, start: box, doc: M.clone(this.doc), click: this.pressClick(e) };
        }

        e.preventDefault();

        try {
            this.stage.setPointerCapture(e.pointerId);
        } catch (err) {
            // The pointer is already gone.
        }
    };

    // A move snaps to the canvas and the layers (Alt moves freely); a
    // corner resizes, the ratio kept. One undo step a drag.
    var moveDrag = Editor.prototype.moveDrag;

    Editor.prototype.moveDrag = function (e) {
        var d = this.drag, p, r, k = this.view.k;

        if (!d || (d.kind !== 'picture')) {
            return moveDrag.call(this, e);
        }

        this.dragAway(e);
        p = this.toDoc(e.clientX, e.clientY);

        if (d.h) {
            r = M.resizeBox({ x: d.start.x, y: d.start.y, w: d.start.w, h: d.start.h }, d.h, p[0], p[1], true, 8 / k);
        } else {
            r = { x: d.start.x + p[0] - d.at[0], y: d.start.y + p[1] - d.at[1], w: d.start.w, h: d.start.h };
            this.guides = null;

            if (!e.altKey) {
                var lines = this.snapLines(), s = M.snapBox(r, lines.x, lines.y, 6 / k);

                r.x += s.dx;
                r.y += s.dy;
                this.guides = (s.gx.length || s.gy.length) ? s : null;
            }
        }

        var next = M.placePicture(d.doc, r);

        this.change(function (doc) {
            doc.canvas = next.canvas;
            doc.layers = next.layers;
        }, 'drag', true);
    };

    Editor.pointers.select.down = Editor.prototype.startDrag;
    Editor.pointers.select.move = Editor.prototype.moveDrag;

    // Choosing a layer drops the picture from the selection.
    var select = Editor.prototype.select;

    Editor.prototype.select = function (ids) {
        if (ids.length) {
            this.board.pic = false;
        }

        select.call(this, ids);
    };

    // The selected picture's outline and corner handles over the stage.
    Editor.views.push(function () {
        var b = this.board, on = b.pic && this.pictureOn(), box, v, vr, k, d;

        b.picEl = null;

        if (!on) {
            return;
        }

        box = M.pictureBox(this.doc);
        v = this.view;
        vr = this.viewRect();
        k = v.k;
        d = el('div', { class: 'pgie-selbox pgie-picsel' }, PIC_HANDLES.map(function (h) { return el('span', { class: 'pgie-sh', 'data-h': h }); }));
        d.style.left = (v.x + (box.x - vr.x) * k) + 'px';
        d.style.top = (v.y + (box.y - vr.y) * k) + 'px';
        d.style.width = (box.w * k) + 'px';
        d.style.height = (box.h * k) + 'px';
        this.selEl.appendChild(d);
        b.picEl = d;
    });

    // Delete removes the selected picture, the arrows nudge it.
    Editor.keys.push(function (e, mod, k) {
        var dir = { ArrowLeft: [-1, 0], ArrowRight: [1, 0], ArrowUp: [0, -1], ArrowDown: [0, 1] }[k], step = e.shiftKey ? 10 : 1, box, next;

        if (!this.board.pic || !this.pictureOn() || mod) {
            return false;
        }

        if ((k === 'Delete') || (k === 'Backspace')) {
            this.deletePicture();
            return true;
        }

        if (!dir) {
            return false;
        }

        box = M.pictureBox(this.doc);
        next = M.placePicture(this.doc, { x: box.x + dir[0] * step, y: box.y + dir[1] * step, w: box.w, h: box.h });
        this.change(function (doc) {
            doc.canvas = next.canvas;
            doc.layers = next.layers;
        }, 'nudge');

        return true;
    });

    Editor.escapes.push(function () {
        if (!this.board.pic) {
            return false;
        }

        this.selectPicture(false);

        return true;
    });

    // The picture's row at the foot of the layers list: Background, Convert
    // to a layer (locked or not), its lock; a press selects it when it is
    // unlocked.
    var layerList = Editor.prototype.layerList;

    Editor.prototype.layerList = function (body) {
        var self = this, free = M.pictureFree(this.doc), list, on = this.board.pic && free;

        layerList.call(this, body);

        if (!this.ready || !this.doc.source || this.doc.artboard || this.tools.mini) {
            return;
        }

        list = body.querySelector('.pgie-layerlist');

        if (!list) {
            list = el('ul', { class: 'pgie-layerlist', 'aria-label': t('layers') });
            // Under the list's note that there are no layers, in its part.
            (body.lastChild || body).appendChild(list);
        }

        list.appendChild(el('li', { class: 'pgie-lrow pgie-picrow' + (on ? ' on' : '') }, [
            el('button', { type: 'button', class: 'pgie-lname', 'aria-pressed': on ? 'true' : 'false', 'aria-disabled': free ? null : 'true', onclick: function () {
                if (!free) {
                    return;
                }

                self.tool = 'select';
                self.selectPicture(true);
            } }, [X.icon('image'), el('span', { text: t('boardBackground') })]),
            this.pictureLayerOn() ? button('pgie-ibtn sm', t('pictureLayer'), 'layers', function () { self.pictureToLayer(); }) : null,
            button('pgie-ibtn sm', free ? t('lock') : t('unlock'), free ? 'unlock' : 'lock', function () { self.lockPicture(free); })
        ]));
    };

    // Select's panel: the selected picture's lock, Convert to a layer and
    // delete; with nothing selected on a photo the list, the picture's row
    // included.
    var picturePanel = Editor.panels.select;

    Editor.panels.select = function (body) {
        var self = this;

        // The file's name under the panel's title (renderPanel() below).
        if (this.board.pic && this.pictureOn()) {
            body.appendChild(el('div', { class: 'pgie-sec' }, [
                el('div', { class: 'pgie-picname' }, [X.icon('image'), el('span', { text: this.nameEl.textContent || t('pictureTitle') })]),
                el('div', { class: 'pgie-btnrow' }, [
                    button('pgie-ibtn', t('lock'), 'lock', function () { self.lockPicture(true); }),
                    this.pictureLayerOn() ? button('pgie-ibtn', t('pictureLayer'), 'layers', function () { self.pictureToLayer(); }) : null,
                    button('pgie-ibtn', t('pictureDelete'), 'trash', function () { self.deletePicture(); })
                ])
            ]));
            return;
        }

        if (this.doc.source && !this.doc.artboard && !this.sel.length) {
            this.layerList(body);
            return;
        }

        picturePanel.call(this, body);
    };

    // The selected picture titles the panel as its row in the layers list
    // does (Background), not as the list.
    var renderPanel = Editor.prototype.renderPanel;

    Editor.prototype.renderPanel = function () {
        renderPanel.call(this);

        var h = this.panel && !this.layersOpen && this.board.pic && this.pictureOn() && this.panel.querySelector('.pgie-ph h2');

        if (h) {
            h.textContent = t('boardBackground');
            this.panel.setAttribute('aria-label', h.textContent);
        }
    };

    // The Canvas panel on a photo: unlock the picture there too.
    var boardPanel = Editor.panels.artboard;

    Editor.panels.artboard = function (body) {
        var self = this, box;

        boardPanel.call(this, body);

        if (this.doc.source && !this.doc.artboard && this.ready) {
            box = el('input', { type: 'checkbox' });
            box.checked = M.pictureFree(this.doc);
            box.addEventListener('change', function () { self.lockPicture(!box.checked); });
            body.appendChild(el('label', { class: 'pgie-check' }, [box, el('span', { text: t('pictureFree') })]));
        }
    };

    Editor.inits.push(function () {
        // pic: the picture selected; picEl: its outline; profile: the
        // photo's tools, given back when a deletion is undone.
        this.board.pic = false;
        this.board.picEl = null;
        this.board.profile = this.opts.blank ? null : this.tools.profile;
    });

    Editor.hints.artboard = 'hintArtboard';
    Editor.hints.image = 'hintImage';

    // "Save as template" in the save menu, for a canvas opened from Files:
    // agents make canvases from the site's templates by their named layers.
    // Last in the menu (order 70).
    Editor.menuItems.push(Object.assign(function () {
        var self = this, on = !this.canvasTemplate;

        if ((typeof this.canvasTemplate !== 'boolean') || !this.opts.fileId || (this.saveMode !== 'replace')) {
            return null;
        }

        return el('button', { type: 'button', role: 'menuitem', text: t(on ? 'templateSave' : 'templateRemove'), onclick: function () {
            self.toggleSaveMenu(false);
            self.request({ action: 'template', file_id: self.opts.fileId, on: on }).then(function (r) {
                if (!r || (r.status !== 'success')) {
                    self.showMessage((r && r.message) ? r.message : t('saveError'), true);
                    return;
                }

                self.canvasTemplate = !!r.template;
                self.showMessage(t(self.canvasTemplate ? 'templateSaved' : 'templateRemoved'));
            }, function () {
                self.showMessage(t('saveError'), true);
            });
        } });
    }, { order: 70 }));

    // ---- Languages: a canvas file's pictures in the site's other languages ----

    // A canvas or a photo with text layers opened from Files, whose texts the
    // site translates, gets a Languages button in the top bar: each target
    // language with its state, Draw and Draw all. A language's picture is
    // drawn here, from the last saved document with that language's words,
    // by the save's own renderer on a painter that opens no dialog: a
    // canvas's whole picture (drawArtboard()), a photo's overlay and the
    // parts a save sends with it, which the server draws on the photo's base
    // (action picture_language_draw keeps it beside the source).
    X.icons.languages = 'M12 3a9 9 0 1 0 0 18 9 9 0 0 0 0-18zM3.5 9h17M3.5 15h17M12 3c-2.4 2.6-3.6 5.6-3.6 9s1.2 6.4 3.6 9M12 3c2.4 2.6 3.6 5.6 3.6 9s-1.2 6.4-3.6 9';

    var LANG_STATES = { not_translated: 'langNotTranslated', translated: 'langTranslated', drawn: 'langDrawn', out_of_date: 'langOutOfDate', look: 'langLook' };

    Editor.topItems.push(function () {
        var self = this;

        if (!X.config().api || (this.tools.list.indexOf('select') < 0)) {
            return null;
        }

        this.langBtn = el('button', { type: 'button', class: 'pgie-btn pgie-langbtn', title: t('languages'), 'aria-label': t('languages'), hidden: true, 'aria-haspopup': 'dialog', onclick: function () {
            self.openLanguages();
        } }, [X.icon('languages'), el('span', { class: 'pgie-vlabel', text: t('languages') })]);

        return this.langBtn;
    });

    Editor.inits.push(function () {
        this.langFileId = 0;
        this.langData = null;
        this.langBusy = false;
        this.langList = null;
        // An animation's copy being made: its language, step and stop
        // (langMaking), the languages Draw all has not started (langQueue).
        this.langMaking = null;
        this.langQueue = [];
        this.langRun = null;
    });

    // The button shows once the file is known to be a canvas with words, or
    // when its list could not be read: a press reads it again.
    var openLanguagesFile = Editor.prototype.openFile;

    Editor.prototype.openFile = function (r) {
        var self = this;

        openLanguagesFile.call(this, r);

        if (!this.langBtn || !r || !(r.canvas || r.base) || this.opts.src) {
            return;
        }

        // An animation opens on the canvas or photo it was made from; its
        // Languages list is the animation file's own.
        this.langFileId = (r.animation && r.animation.id) || (r.file && r.file.id) || this.opts.fileId || 0;
        this.loadLanguages().then(function (data) { self.languagesButton(data); });
    };

    // A save that leaves the canvas open: a new canvas is its own file from
    // now on, a canvas may have its first text or a photo its first document,
    // so the list is read again and the button follows it. A copy leaves the
    // canvas on its file; the list of an animation it was opened from, an
    // SVG and a presentation have none of the canvas's own.
    Editor.keptHooks.push(function (result, mode) {
        var self = this, file = result.file || {}, id = (mode === 'copy') ? 0 : (Number(file.id) || 0);

        if (!this.langBtn || !id || this.opts.src || this.svgFileId || (file.kind === 'pptx')
            || ((mode !== 'new') && this.langFileId && (Number(this.langFileId) !== id))) {
            return;
        }

        this.langFileId = id;
        this.loadLanguages().then(function (data) {
            self.languagesButton(data);
            self.showLanguages();
        });
    });

    // Hidden only for a list that came with nothing to draw (or a picture
    // that is no file); null is a list that could not be read.
    Editor.prototype.languagesButton = function (data) {
        this.langBtn.hidden = data ? !(data.words && data.languages && data.languages.length) : !this.langFileId;

        // A box opened from the button gives the focus to the stage then.
        if (this.langBtn.hidden && (this.confirmReturn === this.langBtn)) {
            this.confirmReturn = null;
        }
    };

    // The list from the server; null when it could not be read.
    Editor.prototype.loadLanguages = function () {
        var self = this;

        if (!this.langFileId) {
            return Promise.resolve(null);
        }

        return this.request({ action: 'picture_languages', file_id: this.langFileId }).then(function (r) {
            self.langData = (r && (r.status === 'success')) ? r : null;

            return self.langData;
        }, function () {
            self.langData = null;

            return null;
        });
    };

    Editor.prototype.openLanguages = function () {
        var self = this;
        var close = button('pgie-ibtn', t('close'), 'close', function () { self.closeConfirm(); });

        this.langList = el('div', { class: 'pgie-langlist', 'aria-busy': 'true' }, [el('p', { class: 'pgie-note', text: t('langLoading') })]);
        this.langAll = el('button', { type: 'button', class: 'pgie-btn pgie-primary', text: t('langDrawAll'), disabled: true, onclick: function () {
            self.drawLanguages(M.languagesToDraw(self.langData ? self.langData.languages : []));
        } });
        this.langStatus = el('p', { class: 'pgie-note pgie-langstatus', role: 'status' });
        // An animation's note, and the line of one saved before its save
        // was kept, are set once the list is read (showLanguages()).
        this.langNoteEl = el('p', { class: 'pgie-note', text: langNote(this.langData) });
        // Gone once Ctrl+S saved them under the open list.
        this.langUnsavedEl = el('p', { class: 'pgie-note pgie-langwarn', text: t('langUnsaved'), hidden: !this.dirty });
        this.langOldEl = el('p', { class: 'pgie-note pgie-langwarn', text: t('langAnimOld'), hidden: true });
        this.confirmBox = el('div', { class: 'pgie-confirm', role: 'dialog', 'aria-modal': 'true', 'aria-labelledby': 'pgie-lang-title' }, [
            el('div', { class: 'pgie-confirm-box pgie-langbox' }, [
                el('div', { class: 'pgie-importhead' }, [el('h2', { id: 'pgie-lang-title', text: t('languages') }), close]),
                this.langNoteEl,
                this.langUnsavedEl,
                this.langOldEl,
                this.langList,
                el('div', { class: 'pgie-langfoot' }, [this.langStatus, this.langAll])
            ])
        ]);
        this.confirmReturn = this.langBtn;
        this.root.appendChild(this.confirmBox);
        close.focus();
        this.loadLanguages().then(function (data) {
            self.languagesButton(data);
            self.showLanguages();
        });
    };

    // The box's note: an animation's copy is made from the last saved
    // animation, and a text is corrected on the canvas it was made from.
    function langNote(data) {
        return (data && (data.kind === 'animation')) ? t('langAnimNote') + ' ' + t('langSame') + ' ' + t('langAnimFix')
            : t('langNote') + ' ' + t('langSame') + ' ' + t('langFixNote');
    }

    // An animation copy's thumbnail: its first frame drawn on a canvas (a
    // GIF, APNG or WebP plays in an img, a video shows nothing until it
    // loads), with a play mark at its corner.
    function animThumb(url, video) {
        var c = el('canvas', { width: '64', height: '44', 'aria-hidden': 'true' });

        function paint(src, w, h) {
            var k = Math.min(c.width / w, c.height / h), g = c.getContext('2d');

            if (!(w > 0) || !(h > 0)) {
                return;
            }

            g.clearRect(0, 0, c.width, c.height);
            g.drawImage(src, (c.width - w * k) / 2, (c.height - h * k) / 2, w * k, h * k);
        }

        if (video) {
            var v = document.createElement('video');

            v.muted = true;
            v.preload = 'auto';
            v.playsInline = true;
            v.addEventListener('loadeddata', function () { paint(v, v.videoWidth, v.videoHeight); v.removeAttribute('src'); v.load(); }, { once: true });
            v.src = url;
        } else {
            var img = new Image();

            img.decoding = 'async';
            img.onload = function () { paint(img, img.naturalWidth, img.naturalHeight); };
            img.src = url;
        }

        return [c, el('span', { class: 'pgie-langplay', 'aria-hidden': 'true' }, [X.icon('play')])];
    }

    // A row's line while its copy is made: the step over the bar.
    function makingLine(step) {
        return (step.key === 'encode') ? t('langAnimEncoding') : ((step.key === 'save') ? t('langAnimSaving')
            : t('langAnimFrame').replace('{n}', String(step.n)).replace('{m}', String(step.m)));
    }

    // One row per language: the drawn picture beside its name, the state,
    // how many texts are translated, how many are corrected by hand; under
    // them Texts (the open row, pg_image_editor_langtexts.js), Draw and, once every text is translated, Correct by hand (the language
    // view, pg_image_editor_langview.js): the row's main button where the
    // picture is to look at by hand.
    Editor.prototype.showLanguages = function () {
        var self = this, list = this.langList, data = this.langData;

        if (!list || !this.confirmBox || !this.confirmBox.contains(list)) {
            return;
        }

        list.textContent = '';
        list.setAttribute('aria-busy', 'false');

        var anim = !!(data && (data.kind === 'animation')), makes = !anim || !!M.languageAnimSet(data.animation);

        if (this.langNoteEl) {
            this.langNoteEl.textContent = langNote(data);
            this.langOldEl.hidden = makes;
            this.langUnsavedEl.hidden = !this.dirty;
        }

        if (!data || !data.words || !data.languages.length) {
            list.appendChild(el('p', { class: 'pgie-note', text: t(data ? 'langNone' : 'langError') }));
            this.langAll.disabled = true;
            return;
        }

        this.langProgress = null;

        data.languages.forEach(function (lang) {
            var state = lang.rtl ? '' : lang.state;
            var count = t('langCount').replace('{n}', String(lang.translated)).replace('{m}', String(lang.total));
            var missing = Math.max(0, (Number(lang.total) || 0) - (Number(lang.translated) || 0));
            var making = anim && self.langMaking && (self.langMaking.code === lang.code) ? self.langMaking : null;
            var waiting = anim && (self.langQueue.indexOf(lang.code) >= 0);
            // While a copy is made its row's Draw is Cancel, until the file
            // is sent (then it is written whatever happens).
            var draw = making ? el('button', { type: 'button', class: 'pgie-btn', text: t('cancel'), 'data-act': 'draw', disabled: !making.watch.cancel,
                'aria-label': t('cancel') + ': ' + lang.name, onclick: function () {
                    self.stopLanguages();
                } }) : (makes ? el('button', { type: 'button', class: 'pgie-btn', text: t('langDraw'), 'data-act': 'draw', disabled: !M.languageDrawable(lang) || self.langBusy,
                'aria-label': t('langDraw') + ': ' + lang.name, onclick: function () {
                    self.drawLanguages([lang.code]);
                } }) : null);
            var fixes = anim ? 0 : (Number(lang.corrected) || 0);
            var correct = (!anim && M.languageDrawable(lang) && self.correctLanguage) ? el('button', { type: 'button', class: 'pgie-btn' + ((state === 'look') ? ' pgie-primary' : ''),
                text: t('langCorrect'), 'data-act': 'correct', disabled: self.langBusy, 'aria-label': t('langCorrect') + ': ' + lang.name, onclick: function () {
                    self.correctLanguage(lang);
                } }) : null;

            // The row says what a visitor sees where it asks for a draw, and
            // why Draw waits while a text is not translated.
            var note = lang.rtl ? t('langRtl') : (missing ? t((missing === 1) ? 'langMissingOne' : 'langMissing').replace('{n}', String(missing))
                : ((state === 'look') ? t((anim ? 'langAnimLook' : 'langLookNote')) : ((state === 'out_of_date') ? t('langOutOfDateNote') : count)));
            var open = t(anim ? 'langAnimOpen' : 'langOpen').replace('{name}', function () { return lang.name; });
            var thumb = !lang.url ? null : (anim ? animThumb(lang.url, /\.(mp4|webm)(\?|$)/i.test(lang.url))
                : [el('img', { src: lang.url, alt: '', loading: 'lazy', decoding: 'async', draggable: 'false' })]);
            var line = el('span', { class: 'pgie-note', text: waiting ? t('langWaiting') : note });
            var bar = null;

            // The copy being made: its step and a bar in place of the line.
            if (making) {
                bar = el('span');
                line.textContent = makingLine(making.step);
                bar.style.width = making.step.pct + '%';
                self.langProgress = { line: line, bar: bar };
            }

            // A drawn picture opens at full size in a new tab.
            list.appendChild(el('div', { class: 'pgie-langrow' + (making ? ' pgie-langmaking' : ''), 'data-lang': lang.code }, [
                lang.url ? el('a', { class: 'pgie-langthumb pgie-checker', href: lang.url, target: '_blank', rel: 'noopener', 'aria-label': open, title: open }, thumb)
                    : el('span', { class: 'pgie-langthumb pgie-checker' }),
                el('span', { class: 'pgie-langname' }, [
                    el('strong', { text: lang.name }),
                    making ? null : line,
                    fixes ? el('span', { class: 'pgie-note pgie-langfixed', text: (fixes === 1) ? t('langCorrectedOne') : t('langCorrected').replace('{n}', String(fixes)) }) : null
                ]),
                state ? el('span', { class: 'pgie-langstate pgie-lang-' + state, text: t(LANG_STATES[state] || 'langNotTranslated') }) : null,
                el('span', { class: 'pgie-langacts' }, [self.langTextsButton ? self.langTextsButton(lang) : null, draw, correct]),
                making ? el('div', { class: 'pgie-langprogress' }, [
                    el('div', { class: 'pgie-exbar', role: 'progressbar', 'aria-valuemin': '0', 'aria-valuemax': '100', 'aria-valuenow': String(making.step.pct), 'aria-label': lang.name }, [bar]),
                    line
                ]) : null,
                self.langTextsPart ? self.langTextsPart(lang) : null
            ]));
        });

        // The row being made stays in sight in a list that scrolls.
        var now = this.langProgress ? this.langProgress.line.closest('.pgie-langrow') : null;

        if (now && now.scrollIntoView) {
            now.scrollIntoView({ block: 'nearest' });
        }

        this.langAll.disabled = this.langBusy || !makes || !M.languagesToDraw(data.languages).length;
    };

    // A copy's step on its row, in place: the line and the bar.
    Editor.prototype.languageStep = function (stage, done, count) {
        var making = this.langMaking, step = M.languageAnimStep(stage, done, count), shown = this.langProgress;
        var hold = !!(making && making.watch.cancel);

        if (!making) {
            return;
        }

        making.step = step;

        // Once the file is sent Cancel waits: the row is drawn again.
        if (making.shown !== hold) {
            making.shown = hold;
            this.showLanguages();
            return;
        }

        if (shown) {
            shown.line.textContent = makingLine(step);
            shown.bar.style.width = step.pct + '%';
            shown.bar.parentNode.setAttribute('aria-valuenow', String(step.pct));
        }
    };

    // Cancel: the copy in hand stops and nothing of it is kept; the
    // languages Draw all had not started are left.
    Editor.prototype.stopLanguages = function () {
        var making = this.langMaking;

        this.langQueue = [];

        if (making && making.watch.cancel) {
            making.watch.cancel();
        }
    };

    // The box closed while a copy is made: it stops, as Cancel stops it.
    var closeLanguages = Editor.prototype.closeConfirm;

    Editor.prototype.closeConfirm = function () {
        if (this.langMaking && this.confirmBox && this.langList && this.confirmBox.contains(this.langList)) {
            this.stopLanguages();
        }

        return closeLanguages.apply(this, arguments);
    };

    // Draws the languages one after another, then reads the list again. An
    // animation's copies are made one at a time with their progress on
    // their row; the rows not started yet read Waiting, and the foot says
    // how many are made. said: the foot's line for a draw that follows a
    // save of texts ({ drawn, failed }: failed stands before the reason).
    Editor.prototype.drawLanguages = function (codes, said) {
        var self = this, data = this.langData, failed = false, anim = !!(data && (data.kind === 'animation')), at = 0;

        if (this.langBusy || !data || !codes.length) {
            return;
        }

        this.langBusy = true;
        this.langQueue = anim ? codes.slice() : [];
        this.showLanguages();
        this.langStatus.textContent = t('langDrawing');
        this.langStatus.classList.remove('pgie-error');

        codes.reduce(function (chain, code) {
            return chain.then(function () {
                var lang = data.languages.filter(function (l) { return l.code === code; })[0];
                var watch = { progress: function (stage, done, count) { self.languageStep(stage, done, count); } };

                // Cancel left this one out.
                if (anim && (self.langQueue.indexOf(code) < 0)) {
                    return null;
                }

                at++;

                if (anim) {
                    self.langQueue = self.langQueue.filter(function (c) { return c !== code; });
                    self.langMaking = { code: code, step: M.languageAnimStep('base', 0, 1), watch: watch, shown: false };
                    self.langStatus.textContent = t('langAnimMaking').replace('{n}', String(at)).replace('{m}', String(codes.length));
                }

                var made = lang ? self.drawLanguage(data, lang, watch) : null;

                // Cancel works from the start until the file is sent.
                if (anim && made) {
                    self.languageStep('base', 0, 1);
                }

                return made ? made.then(function (r) {
                    if (r && (r.status === 'cancelled')) {
                        return;
                    }

                    if (!r || (r.status !== 'success')) {
                        failed = (r && r.message) || t('langDrawError');
                    }
                }, function () {
                    failed = t('langDrawError');
                }) : null;
            });
        }, Promise.resolve()).then(function () {
            self.langMaking = null;
            self.langQueue = [];

            return self.loadLanguages();
        }).then(function () {
            self.langBusy = false;

            if (self.langStatus) {
                self.langStatus.textContent = failed ? ((said ? said.failed + ' ' : '') + failed) : (said ? said.drawn : '');
                self.langStatus.classList.toggle('pgie-error', !!failed);
            }

            self.showLanguages();
        });
    };

    // A photo's base row as a picture the painter draws from (its colour
    // layer, a matte's guide), read once per base.
    Editor.prototype.langBaseImage = function (data) {
        var self = this, key = this.langFileId + ':' + data.base;

        if (!this.langBases) {
            this.langBases = {};
        }

        if (!this.langBases[key]) {
            this.langBases[key] = X.post({ action: 'picture', file_id: this.langFileId, version_id: data.base }).then(function (res) {
                if (!res.ok || ((res.headers.get('Content-Type') || '').indexOf('image/') !== 0)) {
                    throw new Error('picture');
                }

                return res.blob();
            }).then(function (blob) {
                return new Promise(function (resolve, reject) {
                    var img = new Image();

                    img.onload = function () { resolve(img); };
                    img.onerror = reject;
                    img.src = URL.createObjectURL(blob);
                });
            });

            // Not kept when it failed: the next Draw reads it again.
            this.langBases[key].then(null, function () {
                delete self.langBases[key];
            });
        }

        return this.langBases[key];
    };

    // What a photo's save sends beside its document, drawn by the painter
    // from the language's document: the overlay, the canvas around the
    // picture, the masks of a redaction and of the selection's areas, a
    // JPEG with a see-through erase as a PNG, and the colour layer where
    // the server has no colour step. Null when it cannot be drawn here.
    function photoParts(painter) {
        var body = { overlay: painter.drawOverlay() }, doc = painter.doc, layout = M.saveLayout(doc);
        var redact = painter.redactMasks ? painter.redactMasks() : [], masks = painter.areaMasks ? painter.areaMasks() : [];

        if (layout) {
            body.extend = layout;
        }

        if (redact.length) {
            body.redact = redact;
        }

        if (masks.length) {
            body.masks = masks;
        }

        if (painter.areaJpeg && painter.areaJpeg() && painter.areaSeeThrough()) {
            body.export = { format: 'png' };
        }

        if (!X.config().serverColor && M.colorMatrix(M.colorValues(doc))) {
            body.colour = painter.drawColour();

            if (!body.colour) {
                return null;
            }
        }

        return body;
    }

    // A painter for a still: the editor's prototype on doc, with the state
    // its layer types read while loading and painting, and no stage.
    function stillPainter(doc, fileId, name) {
        var painter = Object.create(Editor.prototype);

        painter.doc = doc;
        painter.opts = { fileId: fileId, fileName: name };
        painter.file = { name: name };
        painter.pictures = {};
        painter.textFonts = {};
        painter.layersDirty = true;
        painter.renderView = function () { /* no stage to draw */ };

        return painter;
    }

    // One language's picture: its words in the layers, each changed text
    // fitted by M.languageFitted() (grown into its free room, wrapped
    // between words past its width, smaller only past that, never under the
    // floor of its size on the picture's shorter side) or put where it is
    // corrected by hand for the language, drawn and posted.
    Editor.prototype.drawLanguage = function (data, lang, watch) {
        var self = this, photo = (data.kind === 'photo');

        if (data.kind === 'animation') {
            return this.drawAnimationLanguage(data, lang, watch);
        }

        var opened = photo ? M.versionOpenDoc(data.doc, this.langFileId) : M.canvasOpenDoc(data.doc);
        var put = opened ? M.languageDoc(opened, lang.texts, lang.code) : null;

        if (!put) {
            return Promise.resolve(null);
        }

        var painter = stillPainter(put.doc, this.langFileId, data.name || ''), mark = false, size = M.docSize(put.doc);

        return (photo ? this.langBaseImage(data) : Promise.resolve(null)).then(function (img) {
            painter.img = img;

            return painter.layersReady();
        }).then(function () {
            var fitted = M.languageFitted(put, function (l) { return painter.textLayout(l); }, size);

            mark = !!(fitted && fitted.fit);

            return painter.layersReady();
        }).then(function () {
            var body = photo ? photoParts(painter) : { picture: painter.drawArtboard() };

            if (!body) {
                return null;
            }

            body.action = 'picture_language_draw';
            body.file_id = self.langFileId;
            body.language = lang.code;
            body.stamp = lang.stamp;
            body.fit = mark ? 1 : 0;

            return self.request(body);
        });
    };

    // A painter for an animation's copy: the editor's prototype with the
    // state the save's renderer reads (animJob(), renderFrame(), the clip
    // and sound parts), on doc, with no stage. info: the answer's
    // animation (the photo it is drawn on and that photo's base row).
    function animPainter(doc, info, name) {
        var p = Object.create(Editor.prototype);

        p.doc = doc;
        p.opts = { fileId: Number(info.source) || 0, fileName: name };
        p.file = { name: name };
        p.versionBase = Number(info.base) || 0;
        p.pictures = {};
        p.textFonts = {};
        p.layersDirty = true;
        p.renderView = function () { /* no stage to draw */ };
        p.showMessage = function () { /* no stage to show it on */ };
        p.time = null;
        p.animBase = null;
        p.animEls = null;
        p.animVia = null;
        p.mixVia = null;
        p.frameCuts = null;
        p.clipFrames = null;
        p.soundBufs = {};
        p.soundCtx = null;
        p.clipSources = {};
        p.clipFailed = {};
        p.clipStates = {};
        p.clipRests = {};
        p.clipThumbSets = {};
        p.clipFrameSets = {};

        return p;
    }

    // One language's copy of an animation: its words put in every scene it
    // plays (M.languageDoc() with motion) and fitted scene by scene, then
    // made by the save's own renderer with the animation's save
    // (makeAnimationCopy()) and kept by action picture_language_animation.
    // watch: progress(stage, done, count), and cancel set while it may stop.
    // An animation's document as its copy is made from it: a canvas's as
    // the canvas opens, a photo's on its photo, without the animation
    // member. Null when it cannot be opened.
    function animOpened(data) {
        var info = data.animation || {};
        var opened = (data.doc && data.doc.artboard) ? M.canvasOpenDoc(data.doc) : M.versionOpenDoc(data.doc, info.source);

        if (opened) {
            delete opened.animation;
        }

        return opened || null;
    }

    Editor.prototype.drawAnimationLanguage = function (data, lang, watch) {
        var self = this, info = data.animation || {}, set = M.languageAnimSet(info), mark = false;
        var opened = animOpened(data);

        watch = watch || {};
        // Cancel before the frames start: makeAnimationCopy() reads it.
        watch.cancel = function () { watch.stopped = true; };

        var put = (opened && set) ? M.languageDoc(opened, lang.texts, lang.code, true) : null;

        if (!put) {
            return Promise.resolve(null);
        }

        var painter = animPainter(put.doc, info, data.name || ''), size = M.docSize(put.doc);

        return painter.layersReady().then(function () {
            var fitted = M.languageFitted(put, function (l) { return painter.textLayout(l); }, size);

            mark = !!(fitted && fitted.fit);

            return painter.layersReady();
        }).then(function () {
            return painter.makeAnimationCopy(set, {
                action: 'picture_language_animation', file_id: self.langFileId, language: lang.code, stamp: lang.stamp, fit: mark ? 1 : 0
            }, watch);
        });
    };

    // A video of a canvas the panel's Assistant left to this tab
    // (pg_assistant_pieces.js): the canvas opened as the editor opens it,
    // made by the Save animation's renderer with the piece's settings and
    // sent once with head (action talk_piece). sourceId: the canvas's file,
    // whose folder holds its sounds. Answers as makeAnimationCopy().
    X.makePiece = function (doc, set, head, sourceId, name, watch) {
        var opened = M.canvasOpenDoc(doc);

        if (!opened) {
            return Promise.resolve({ status: 'error', message: t('langDrawError') });
        }

        delete opened.animation;

        var painter = animPainter(opened, { source: sourceId }, name || '');

        return painter.layersReady().then(function () {
            return painter.makeAnimationCopy(set, head, watch);
        });
    };

    // A file of a canvas for the panel's Assistant to hand to the browser
    // (pg_assistant_pieces.js), drawn by the save's own code with no
    // editor open: kind png (the first scene), pdf (every scene a page,
    // pdfJob()), pptx (the slides of drawSlides(), which the server writes)
    // or video (MP4 where the browser makes it, else WebM: animJob()).
    // watch.progress(done, count) follows the pages or frames. Answers a
    // Blob, or the slides for pptx; rejects with a message.
    X.makeDownload = function (doc, kind, sourceId, name, watch) {
        var opened = M.canvasOpenDoc(doc), progress = (watch && watch.progress) || function () {};

        if (!opened) {
            return Promise.reject(new Error(t('langDrawError')));
        }

        delete opened.animation;

        var painter = animPainter(opened, { source: sourceId }, name || ''), a = opened.artboard;

        return painter.layersReady().then(function () {
            if (kind === 'png') {
                var canvas = document.createElement('canvas');

                return painter.renderFrame(null, a.width, a.height, canvas, M.sceneView(opened, 0)).then(function () {
                    return new Promise(function (resolve, reject) {
                        canvas.toBlob(function (blob) { return blob ? resolve(blob) : reject(new Error(t('langDrawError'))); }, 'image/png');
                    });
                });
            }

            if (kind === 'pptx') {
                return painter.drawSlides();
            }

            if (kind === 'pdf') {
                return painter.pdfJob({ format: 'pdf', edge: 0 }, false, function (stage, done, count) { progress(done, count); }).promise;
            }

            return painter.animReady().then(function () {
                var via = painter.animVia || {}, format = via.mp4 ? 'mp4' : (via.webm ? 'webm' : '');

                if (!format) {
                    throw new Error(t('langAnimFormat'));
                }

                return painter.animJob(M.animDefaults(opened, format, false), false, function (stage, done, count) {
                    if (stage === 'frames') {
                        progress(done, count);
                    }
                }).promise;
            });
        });
    };

    // ---- The queue's drawing: a waiting row drawn with no editor open ----

    // Shared by "Draw the waiting pictures" (picture_queue.js), the panel's
    // background draw (picture_auto.js) and the Design Canvas after a Save.
    // A painter on the editor's prototype draws one picture: what
    // drawLanguage() reads from an open editor.
    function drawer(fileId) {
        var d = Object.create(Editor.prototype);

        d.langFileId = fileId;

        return d;
    }

    // A picture's live document and languages (action picture_languages),
    // read once per cache; null when it cannot be read or has no words.
    function pictureLanguages(fileId, cache) {
        if (!cache[fileId]) {
            cache[fileId] = drawer(fileId).request({ action: 'picture_languages', file_id: fileId }).then(function (r) {
                return (r && (r.status === 'success') && r.words) ? r : null;
            }, function () {
                return null;
            });
        }

        return cache[fileId];
    }

    // One row (a picture and a language) as the Languages list draws it,
    // unless it was drawn meanwhile or a text is no longer translated
    // (M.languageRowPlan()). Answers { status: drawn | look | skipped |
    // failed | large | later | stopped, message } with the server's message
    // of a refusal. opts: watch, handed to an animation's copy (its
    // progress, and cancel, which stops it after the frame in hand and
    // keeps nothing: stopped); bound, the most work (frames times pixels,
    // M.languageAnimWork()) an animation may take, past which it is left
    // for later. An animation found over the upload limit before it is made
    // is recorded on the server (action picture_language_large): large.
    X.drawWaiting = function (fileId, code, cache, opts) {
        opts = opts || {};

        return pictureLanguages(fileId, cache || {}).then(function (data) {
            var lang = data ? data.languages.filter(function (l) { return l.code === code; })[0] : null;
            var plan = M.languageRowPlan(lang), d = drawer(fileId), set = null;

            if (plan !== 'draw') {
                return { status: plan, message: '' };
            }

            if (data.kind === 'animation') {
                set = M.languageAnimSet(data.animation);

                // An animation saved before its save was kept is saved again first.
                if (!set) {
                    return { status: 'failed', message: t('langAnimOld') };
                }

                if (opts.bound && (M.languageAnimWork(animOpened(data), set) > opts.bound)) {
                    return { status: 'later', message: '' };
                }
            }

            return d.drawLanguage(data, lang, opts.watch).then(function (r) {
                var large = { status: 'large', message: (r && r.message) || '' };

                if (r && (r.status === 'cancelled')) {
                    return { status: 'stopped', message: '' };
                }

                if (r && (r.status === 'large')) {
                    return d.request({ action: 'picture_language_large', file_id: fileId, language: code, stamp: lang.stamp }).then(function () {
                        return large;
                    }, function () {
                        return large;
                    });
                }

                return { status: M.languageRowStatus(r), message: (r && r.message) || '' };
            });
        }).then(null, function () {
            return { status: 'failed', message: '' };
        });
    };

    // A picture written into Files that the server left to a browser (its
    // version marked pending, includes/fn/picture_drawing.php), drawn as a
    // save draws it and taken once. Answers { status: drawn | skipped (drawn
    // or changed meanwhile) | failed, message }.
    X.drawPending = function (fileId, version) {
        var d = drawer(fileId), end = function (r) {
            return { status: (r && (r.status === 'success')) ? 'drawn' : 'failed', message: (r && r.message) || '' };
        };

        return d.request({ action: 'drawing', file_id: fileId, version: version }).then(function (data) {
            var photo, opened, painter;

            if (!data || (data.status !== 'success')) {
                return { status: 'skipped', message: (data && data.message) || '' };
            }

            photo = (data.kind === 'photo');
            opened = photo ? M.versionOpenDoc(data.doc, fileId) : M.canvasOpenDoc(data.doc);

            if (!opened) {
                return end(null);
            }

            painter = stillPainter(opened, fileId, data.name || '');

            return (photo ? d.langBaseImage(data) : Promise.resolve(null)).then(function (img) {
                painter.img = img;

                return painter.layersReady();
            }).then(function () {
                var body = photo ? photoParts(painter) : { picture: painter.drawArtboard() };

                if (!body) {
                    return end(null);
                }

                body.action = 'drawing_take';
                body.file_id = fileId;
                body.version = version;

                return d.request(body).then(end);
            });
        }).then(null, function () {
            return end(null);
        });
    };

    // Every row of one picture that waits and may be drawn
    // (M.languagesWaiting()), one after another.
    X.drawPicture = function (fileId) {
        var cache = {};

        return pictureLanguages(fileId, cache).then(function (data) {
            // An animation's copies are made from its Languages list or the
            // queue view, one at a time, never right after a Save.
            if (data && (data.kind === 'animation')) {
                return null;
            }

            return M.languagesWaiting(data ? data.languages : []).reduce(function (chain, code) {
                return chain.then(function () {
                    return X.drawWaiting(fileId, code, cache);
                });
            }, Promise.resolve());
        });
    };

    // A Save of the file the Languages list belongs to turned its drawn
    // languages out of date: they are drawn again at once, with no press,
    // as the queue draws them, after the editor has closed. A copy is
    // another file and has no row.
    var finishLanguages = Editor.prototype.finish;

    Editor.prototype.finish = function (result) {
        var fileId = this.langFileId, first = !this.finished;
        var listed = !!(this.langData && this.langData.words && this.langData.languages && this.langData.languages.length);

        finishLanguages.apply(this, arguments);

        if (first && fileId && listed && result && result.file && (Number(result.fileId) === Number(fileId))) {
            X.drawPicture(fileId);
        }
    };
}(window.PgImageEditor.parts));
