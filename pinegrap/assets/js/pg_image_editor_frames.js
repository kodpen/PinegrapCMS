/**
 * Pinegrap - Enterprise Website Platform
 *
 * Image editor: photo frames. In the Sticker tool's Elements a chip
 * "Picture frames" lists the shapes (circle, rounded square, arch, blob and the
 * element set's filled badges); a press puts an empty frame, a shape saying
 * "Your picture". A picture dropped on it, or picked through its panel from
 * Files or this computer, fills it, cut to the shape. A double press on a
 * filled frame moves the photo inside it (Zoom in its panel scales it);
 * Escape or a press outside the frame ends that. A chip "Layouts" lays a
 * grid of frames over the canvas as one group, laid again by its panel's
 * Gap, Corners and Margin and by a resize (the model's layout section).
 * A chip "Devices" puts a phone, tablet, laptop, desktop screen or browser
 * window: a frame whose photo is cut to the screen, its body drawn from
 * the box in a tone (the model's device section).
 *
 * The frame is a layer type of its own (type 'frame'): the shape's path is
 * kept in the layer, the photo as a picture layer keeps it (src, fileId or
 * a fileName until a save makes it a file), its place as shares of the
 * frame (the model's FRAMES section). A part of window.PgImageEditor
 * bundled after the elements and the "Your picture" box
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

    // Each stage drawing of a filled frame takes a clip path id of its own.
    var clips = 0;

    function svg(name, attrs) {
        var n = document.createElementNS(SVGNS, name);

        Object.keys(attrs || {}).forEach(function (k) {
            n.setAttribute(k, String(attrs[k]));
        });

        return n;
    }

    function isFrame(l) {
        return !!l && (l.type === 'frame') && !l.locked;
    }

    // A picture can be chosen for a frame: from Files (the editor's API, not
    // a caller's own save), or from this computer through the Image tool
    // (a caller's own save too, where a touch screen has no drop).
    function filesReachable(editor) {
        return (!!X.config().api && (editor.saveMode !== 'callback')) || (M.pictureTool(editor.tools || {}) === 'image');
    }

    // ---- the layer type ----

    // The shape's path in the frame's box.
    function shapeNode(l) {
        return svg('path', { d: l.d, transform: 'translate(' + l.x + ' ' + l.y + ') scale(' + (l.w / l.vw) + ' ' + (l.h / l.vh) + ')' });
    }

    // On the stage: the photo cut to the shape (while it is being moved, the
    // rest of it faint around the frame), or the empty shape with its words.
    function frameNode(l) {
        var g = svg('g'), fit = M.frameFit(l), id, clip, img, shape, words;

        if (M.deviceKind(l)) {
            return deviceNode.call(this, l);
        }

        if (l.rot) {
            g.setAttribute('transform', 'rotate(' + l.rot + ' ' + (l.x + l.w / 2) + ' ' + (l.y + l.h / 2) + ')');
        }

        if ((l.opacity !== undefined) && (l.opacity < 1)) {
            g.setAttribute('opacity', l.opacity);
        }

        if (fit) {
            // Only the stage's own drawing: an SVG save or a scene's
            // thumbnail made meanwhile holds the cut photo alone.
            if (this.frameStage && (this.frameEdit === l.id)) {
                g.appendChild(svg('image', { href: l.src, x: fit.x, y: fit.y, width: fit.w, height: fit.h, preserveAspectRatio: 'none', opacity: 0.35 }));
            }

            id = 'pgie-frame-' + (++clips);
            clip = svg('clipPath', { id: id });
            clip.appendChild(shapeNode(l));
            img = svg('image', { href: l.src, x: fit.x, y: fit.y, width: fit.w, height: fit.h, preserveAspectRatio: 'none', 'clip-path': 'url(#' + id + ')' });
            g.appendChild(clip);
            g.appendChild(img);

            return g;
        }

        shape = shapeNode(l);
        shape.setAttribute('fill', '#e9ecef');
        shape.setAttribute('stroke', '#868e96');
        shape.setAttribute('stroke-width', '1.5');
        shape.setAttribute('stroke-dasharray', '6 4');
        shape.setAttribute('vector-effect', 'non-scaling-stroke');
        words = svg('text', { x: l.x + l.w / 2, y: l.y + l.h / 2, 'text-anchor': 'middle', 'dominant-baseline': 'middle',
            'font-family': 'system-ui, sans-serif', 'font-size': Math.max(1, Math.min(l.w, l.h) * 0.1), fill: '#495057' });
        words.textContent = t('framePicture');
        g.appendChild(shape);
        g.appendChild(words);

        return g;
    }

    // On the save's canvas, from the same numbers: the photo clipped to the
    // shape, or the empty shape with its words.
    function framePaint(g, l) {
        var fit = M.frameFit(l), img = fit ? this.pictures[l.src] : null, sx = l.w / l.vw, sy = l.h / l.vh, path;

        if (M.deviceKind(l)) {
            devicePaint.call(this, g, l);

            return;
        }

        path = new Path2D(l.d);
        g.translate(l.x + l.w / 2, l.y + l.h / 2);
        g.rotate((l.rot || 0) * Math.PI / 180);
        g.translate(-l.w / 2, -l.h / 2);
        g.scale(sx, sy);

        if (fit) {
            g.clip(path);
            g.scale(1 / sx, 1 / sy);

            if (img && img.complete) {
                g.drawImage(img, fit.x - l.x, fit.y - l.y, fit.w, fit.h);
            }

            return;
        }

        g.fillStyle = '#e9ecef';
        g.fill(path);
        g.scale(1 / sx, 1 / sy);
        g.fillStyle = '#495057';
        g.font = Math.max(1, Math.min(l.w, l.h) * 0.1) + 'px system-ui, sans-serif';
        g.textAlign = 'center';
        g.textBaseline = 'middle';
        g.fillText(t('framePicture'), l.w / 2, l.h / 2);
    }

    // ---- device frames ----
    //
    // A frame whose shape names a device (M.deviceKind()): the photo cut to
    // the screen, then the body's parts from M.devicePath() in the tone's
    // colours, and on a browser window the address text. The same numbers
    // on the stage and on the save's canvas.

    // The empty screen's ground and words, the device's numbers and its
    // tone's colours.
    function deviceParts(l, box) {
        var n = M.deviceNorm(l), p = M.devicePath(n.shape, box);

        return { n: n, p: p, colors: M.deviceTone(n.tone), text: (p.field && n.address) ? M.deviceAddressFit(n.address, p.field.w, p.field.h) : '' };
    }

    function deviceNode(l) {
        var g = svg('g'), fit = M.frameFit(l), d = deviceParts(l, l), sc = d.p.screen, id, clip, words, f;

        if (l.rot) {
            g.setAttribute('transform', 'rotate(' + l.rot + ' ' + (l.x + l.w / 2) + ' ' + (l.y + l.h / 2) + ')');
        }

        if ((l.opacity !== undefined) && (l.opacity < 1)) {
            g.setAttribute('opacity', l.opacity);
        }

        if (fit) {
            if (this.frameStage && (this.frameEdit === l.id)) {
                g.appendChild(svg('image', { href: l.src, x: fit.x, y: fit.y, width: fit.w, height: fit.h, preserveAspectRatio: 'none', opacity: 0.35 }));
            }

            id = 'pgie-frame-' + (++clips);
            clip = svg('clipPath', { id: id });
            clip.appendChild(svg('path', { d: d.p.clip }));
            g.appendChild(clip);
            g.appendChild(svg('image', { href: l.src, x: fit.x, y: fit.y, width: fit.w, height: fit.h, preserveAspectRatio: 'none', 'clip-path': 'url(#' + id + ')' }));
        } else {
            g.appendChild(svg('path', { d: d.p.clip, fill: '#e9ecef' }));
            words = svg('text', { x: sc.x + sc.w / 2, y: sc.y + sc.h / 2, 'text-anchor': 'middle', 'dominant-baseline': 'middle',
                'font-family': 'system-ui, sans-serif', 'font-size': Math.max(1, Math.min(sc.w, sc.h) * 0.1), fill: '#495057' });
            words.textContent = t('framePicture');
            g.appendChild(words);
        }

        d.p.parts.forEach(function (part) {
            g.appendChild(svg('path', { d: part.d, fill: M.deviceFill(part.role, d.colors), 'fill-rule': (part.role === 'body') ? 'evenodd' : 'nonzero' }));
        });

        if (d.text) {
            f = d.p.field;
            words = svg('text', { x: f.x + 0.6 * f.h, y: f.y + f.h / 2, 'dominant-baseline': 'middle', 'font-family': 'system-ui, sans-serif',
                'font-size': 0.5 * f.h, fill: d.colors.ink });
            words.textContent = d.text;
            g.appendChild(words);
        }

        return g;
    }

    // On the save's canvas, in the device's own box from its top left.
    function devicePaint(g, l) {
        var fit = M.frameFit(l), img = fit ? this.pictures[l.src] : null, d = deviceParts(l, { x: 0, y: 0, w: l.w, h: l.h }), sc = d.p.screen, f;

        g.translate(l.x + l.w / 2, l.y + l.h / 2);
        g.rotate((l.rot || 0) * Math.PI / 180);
        g.translate(-l.w / 2, -l.h / 2);
        g.save();

        if (fit) {
            g.clip(new Path2D(d.p.clip));

            if (img && img.complete) {
                g.drawImage(img, fit.x - l.x, fit.y - l.y, fit.w, fit.h);
            }
        } else {
            g.fillStyle = '#e9ecef';
            g.fill(new Path2D(d.p.clip));
            g.fillStyle = '#495057';
            g.font = Math.max(1, Math.min(sc.w, sc.h) * 0.1) + 'px system-ui, sans-serif';
            g.textAlign = 'center';
            g.textBaseline = 'middle';
            g.fillText(t('framePicture'), sc.x + sc.w / 2, sc.y + sc.h / 2);
        }

        g.restore();
        d.p.parts.forEach(function (part) {
            g.fillStyle = M.deviceFill(part.role, d.colors);
            g.fill(new Path2D(part.d), (part.role === 'body') ? 'evenodd' : 'nonzero');
        });

        if (d.text) {
            f = d.p.field;
            g.fillStyle = d.colors.ink;
            g.font = (0.5 * f.h) + 'px system-ui, sans-serif';
            g.textAlign = 'left';
            g.textBaseline = 'middle';
            g.fillText(d.text, f.x + 0.6 * f.h, f.y + f.h / 2);
        }
    }

    Editor.layerTypes.frame = {
        node: frameNode,
        paint: framePaint,
        ready: function (l) { return l.src ? this.picture(l.src) : null; },
        name: function () { return t('framePicture'); },
        // A double press: the photo's moving, or picking one for an empty
        // frame.
        edit: function (l) {
            if (l.src) {
                this.frameEditStart(l.id);
            } else if (filesReachable(this)) {
                this.framePick(l.id);
            }
        },
        panel: function (body, layers) {
            if ((layers.length === 1) && isFrame(layers[0])) {
                this.framePanel(body, layers[0]);
            }
        }
    };

    // The stage's drawing of the layers, marked while it runs (frameNode());
    // the views list holds the drawing itself, so its entry is the mark's.
    var renderLayers = Editor.prototype.renderLayers, at = Editor.views.indexOf(renderLayers);

    Editor.prototype.renderLayers = function () {
        this.frameStage = true;

        try {
            return renderLayers.apply(this, arguments);
        } finally {
            this.frameStage = false;
        }
    };

    if (at >= 0) {
        Editor.views[at] = Editor.prototype.renderLayers;
    }

    // ---- placing and filling ----

    // An empty frame in the middle of what the stage shows, selected; one
    // undo step.
    Editor.prototype.addFrame = function (shape) {
        var l = M.frameLayer(shape, this.viewRect(), this.stickerCentre());

        l.name = t(shape.label);
        this.frameEditEnd();
        this.addLayers([l], 0);
    };

    // Picture from Files for a frame: the Image panel with its list open
    // (M.pictureTool()). It ends a picking for a "Your picture" box, so the
    // next picture does not replace that box.
    Editor.prototype.framePick = function (id) {
        this.frameTarget = id;
        this.slotTarget = null;
        this.frameEditEnd();
        this.stickerFiles.open = true;
        this.tool = M.pictureTool(this.tools);
        // The panel shows it: the phone's sheet opens, the layers list
        // closes (a double press on the frame reaches here with either).
        this.sheetOpen = true;
        this.layersOpen = false;
        this.render();
    };

    // A picking for a "Your picture" box ends the one for a frame.
    var slotPick = Editor.prototype.slotPick;

    if (slotPick) {
        Editor.prototype.slotPick = function (id) {
            this.frameTarget = null;
            slotPick.call(this, id);
        };
    }

    // The frame a picture goes into (picked for, or dropped on), taken once.
    Editor.prototype.frameTaken = function () {
        var id = this.frameDrop || this.frameTarget, l = id ? this.layer(id) : null;

        this.frameDrop = null;
        this.frameTarget = null;

        return isFrame(l) ? l : null;
    };

    // The frame under a point of the rotated space a picture is dropped on.
    Editor.prototype.frameDropAt = function (x, y) {
        var hit = M.hitLayer(this.doc, x, y, 0, function (l) { return l.type === 'frame'; });

        this.frameDrop = hit ? hit.id : null;
    };

    // The frame with its photo's credit and alt text, or without any: they
    // are the photo's, so they never stay for another one.
    function credited(l, extra) {
        ['credit', 'alt'].forEach(function (k) {
            delete l[k];

            if (extra && extra[k]) {
                l[k] = extra[k];
            }
        });

        return l;
    }

    // A picture put in the frame, covering it, with its credit and alt text
    // when extra has them; one undo step, the frame selected. A promise
    // settled once it is in or refused. One from this computer (local) larger than 2000 px is kept
    // at that size, one in another type than PNG or JPEG as a PNG.
    Editor.prototype.frameFillFrom = function (id, src, extra) {
        var self = this;

        return this.picture(src).then(function (img) {
            var w = img.naturalWidth || 1, h = img.naturalHeight || 1, k = Math.min(1, 2000 / Math.max(w, h)), name = extra.fileName || '', canvas, png;

            if (extra.local && ((k < 1) || !/^data:image\/(png|jpeg);/.test(src))) {
                png = !/^data:image\/jpeg;/.test(src);
                canvas = document.createElement('canvas');
                canvas.width = w = Math.max(1, Math.round(w * k));
                canvas.height = h = Math.max(1, Math.round(h * k));
                canvas.getContext('2d').drawImage(img, 0, 0, w, h);
                src = canvas.toDataURL(png ? 'image/png' : 'image/jpeg', 0.92);
                name = name.replace(/\.[a-z0-9]+$/i, '') + (png ? '.png' : '.jpg');
            }

            self.change(function (doc) {
                doc.layers = doc.layers.map(function (l) {
                    return (l.id === id) ? credited(M.frameFill(l, { src: src, w: w, h: h, fileId: extra.fileId, fileName: name }), extra) : l;
                });
            });
            self.select([id]);
        }).catch(function () {
            self.showMessage(t('frameError'), true);
        });
    };

    // The frame under a side panel tile dropped on the stage (tileDrop, live
    // during the tile's press), null for none.
    Editor.prototype.frameUnderTile = function () {
        var at = this.tileDrop && this.tileDrop.at, hit = at ? M.hitLayer(this.doc, at[0], at[1], 0, function (l) { return l.type === 'frame'; }) : null;

        return isFrame(hit) ? hit : null;
    };

    // Picture from Files, and a picture from this computer or dropped, fill
    // the frame they are for; with none they go on as before. A Files tile
    // dropped on a frame fills that frame, as a file dropped there does, and
    // its drop point is taken so no later add lands on it.
    var addFilePicture = Editor.prototype.addFilePicture;

    Editor.prototype.addFilePicture = function (f) {
        var under = this.frameUnderTile(), l = this.frameTaken();

        if (under) {
            this.takeTileDrop();
            l = under;
        }

        if (l) {
            this.frameFillFrom(l.id, f.url, { fileId: f.id });
        } else {
            addFilePicture.call(this, f);
        }
    };

    var addPicture = Editor.prototype.addPicture;

    Editor.prototype.addPicture = function (file) {
        var self = this, l = this.frameTaken(), reader;

        if (!l) {
            return addPicture.call(this, file);
        }

        reader = new FileReader();
        reader.onload = function () {
            self.frameFillFrom(l.id, String(reader.result), { local: true, fileName: file.name || '' });
        };
        reader.readAsDataURL(file);
    };

    // The photo frame under a drag at a point of the page, outlined by the
    // drop sign; a drop there fills it.
    Editor.prototype.dropFrameUnder = function (e) {
        var p = this.dropPoint(e), hit = p ? M.hitLayer(this.doc, p[0], p[1], 0, function (l) { return l.type === 'frame'; }) : null;

        return isFrame(hit) ? hit : null;
    };

    // A drop on the stage notes the frame under it before its files are
    // added, and forgets it after.
    var dropFiles = Editor.prototype.dropFiles;

    Editor.prototype.dropFiles = function (files, at) {
        if (at) {
            this.frameDropAt(at[0], at[1]);
        }

        dropFiles.call(this, files, at);
        this.frameDrop = null;
    };

    // ---- the photo moved and zoomed inside ----

    Editor.prototype.frameEditStart = function (id) {
        this.frameEdit = id;
        this.frameDrag = null;
        this.select([id]);
        this.render();
    };

    // A drag of the photo ends: the core's drag with it.
    function photoDragEnd(editor) {
        editor.frameDrag = null;

        if (editor.drag && (editor.drag.kind === 'frame-photo')) {
            editor.drag = null;
        }
    }

    // Whether a moving ended.
    Editor.prototype.frameEditEnd = function () {
        if (!this.frameEdit) {
            return false;
        }

        this.frameEdit = null;
        photoDragEnd(this);
        this.history.key = null;
        this.render();

        return true;
    };

    // A new zoom; one undo step, or one per slider drag when live.
    Editor.prototype.frameZoomTo = function (id, zoom, live) {
        var z = M.frameZoom(null, zoom);

        this.change(function (doc) {
            doc.layers.forEach(function (l) {
                if (l.id === id) {
                    l.zoom = z.zoom;
                }
            });
        }, live ? 'frame-zoom' : null, !!live);
    };

    Editor.prototype.frameRemove = function (id) {
        this.frameEditEnd();
        this.change(function (doc) {
            doc.layers = doc.layers.map(function (l) {
                return (l.id === id) ? credited(M.frameClear(l), null) : l;
            });
        });
    };

    // While the photo moves, a press inside the frame drags it (one undo
    // step a drag); a press outside ends the moving and goes on as Select's.
    // The Sticker tool shares Select's pointers.
    var P = Editor.pointers.select, down = P.down, move = P.move, up = P.up;

    P.down = function (e) {
        var l = this.frameEdit ? this.layer(this.frameEdit) : null, p;

        if (l && l.src) {
            p = this.toDoc(e.clientX, e.clientY);

            if (M.insideBox(l, p[0], p[1], 0)) {
                // The core hands a move and the release to the tool only
                // while this.drag is set.
                this.frameDrag = { id: l.id, at: p, start: M.clone(l) };
                this.drag = { kind: 'frame-photo' };
                e.preventDefault();

                try {
                    this.stage.setPointerCapture(e.pointerId);
                } catch (err) {
                    // The pointer is already gone.
                }

                return;
            }
        }

        this.frameEditEnd();

        return down.call(this, e);
    };

    P.move = function (e) {
        var d = this.frameDrag, p, place;

        if (!d) {
            return move.call(this, e);
        }

        p = this.toDoc(e.clientX, e.clientY);
        place = M.frameMove(d.start, p[0] - d.at[0], p[1] - d.at[1]);
        this.change(function (doc) {
            doc.layers.forEach(function (l) {
                if (l.id === d.id) {
                    l.fx = place.fx;
                    l.fy = place.fy;
                }
            });
        }, 'frame-move', true);
    };

    P.up = function (e) {
        if (!this.frameDrag) {
            return up.call(this, e);
        }

        photoDragEnd(this);
        this.history.key = null;
    };

    Editor.escapes.unshift(function () {
        return this.frameEditEnd();
    });

    // ---- the panels ----

    // A frame's own controls: Choose a picture for an empty one; the
    // photo's moving, Zoom, Replace and Remove for a filled one.
    Editor.prototype.framePanel = function (body, l) {
        var self = this, files = filesReachable(this), rows = [], editing = (this.frameEdit === l.id);
        var choose = function (key) {
            return el('button', { type: 'button', class: 'pgie-btn' + (l.src ? '' : ' pgie-primary'), onclick: function () { self.framePick(l.id); } },
                [X.icon('image'), el('span', { text: t(key) })]);
        };

        if (!l.src) {
            rows.push(el('p', { class: 'pgie-note', text: t('frameNote') }));

            if (files) {
                rows.push(choose('frameChoose'));
            }

            body.appendChild(X.part(t('framePicture'), rows));

            return;
        }

        rows.push(el('button', { type: 'button', class: 'pgie-btn' + (editing ? ' pgie-primary' : ''), 'aria-pressed': editing ? 'true' : 'false', onclick: function () {
            if (editing) {
                self.frameEditEnd();
            } else {
                self.frameEditStart(l.id);
            }
        } }, [el('span', { text: t(editing ? 'frameDone' : 'frameMove') })]));

        if (editing) {
            rows.push(el('p', { class: 'pgie-note', role: 'status', text: t('frameMoving') }));
        }

        if (files) {
            rows.push(choose('frameReplace'));
        }

        rows.push(el('button', { type: 'button', class: 'pgie-btn', onclick: function () { self.frameRemove(l.id); } }, [el('span', { text: t('frameRemove') })]));
        body.appendChild(X.part(t('framePicture'), rows.concat([X.slideRow({ label: t('frameZoom'), min: Math.round(M.FRAME_ZOOM[0] * 100), max: Math.round(M.FRAME_ZOOM[1] * 100),
            step: 5, value: Math.round((l.zoom || 1) * 100), unit: '%', zero: 100,
            input: function (v) { self.frameZoomTo(l.id, v / 100, true); },
            change: function () { self.history.key = null; } })])));
    };

    // The frame shapes as tiles, drawn in the panel's ink.
    function preview(s) {
        var n = svg('svg', { viewBox: '0 0 ' + s.w + ' ' + s.h, 'aria-hidden': 'true', focusable: 'false' });

        n.appendChild(svg('path', { d: s.d, fill: 'currentColor' }));

        return n;
    }

    // The chip "Picture frames" after the element sets', its shapes as the tiles.
    var elementTiles = Editor.prototype.elementTiles;

    Editor.prototype.elementTiles = function (holder) {
        var self = this;

        if (this.elementSet === 'layouts') {
            showGrids(holder, function (g) { self.addLayout(g); });

            return;
        }

        if (this.elementSet === 'devices') {
            deviceTiles(holder, function (kind) { self.addDevice(kind); });

            return;
        }

        if (this.elementSet !== 'frames') {
            elementTiles.call(this, holder);

            return;
        }

        holder.textContent = '';
        M.frameShapes(X.elementList ? X.elementList() : []).forEach(function (s) {
            holder.appendChild(el('button', { type: 'button', class: 'pgie-elb', title: t(s.label), 'aria-label': t(s.label), onclick: function () {
                self.addFrame(s);
            } }, [preview(s)]));
        });
    };

    // "Picture frames", "Devices" and "Layouts" after the element sets.
    var elementSets = Editor.prototype.elementSets;

    Editor.prototype.elementSets = function () {
        return elementSets.call(this).concat(['frames', 'devices', 'layouts']);
    };

    // The Sticker tool shows a selected frame's controls after Elements.
    var stickerPanel = Editor.panels.sticker;

    Editor.panels.sticker = function (body) {
        var picked = this.selected(), own = el('div'), at;

        stickerPanel.call(this, body);

        if ((picked.length === 1) && isFrame(picked[0])) {
            this.framePanel(own, picked[0]);
            at = body.querySelector('.pgie-els');
            at = at ? at.closest('.pgie-part') : null;

            while (own.lastChild) {
                body.insertBefore(own.lastChild, at ? at.nextSibling : body.firstChild);
            }
        }
    };

    // The Image tool says a picture is being picked for a frame.
    var imagePanel = Editor.panels.image;

    Editor.panels.image = function (body) {
        if (isFrame(this.frameTarget ? this.layer(this.frameTarget) : null)) {
            body.appendChild(X.part(null, [el('p', { class: 'pgie-note', role: 'status', text: t('frameFor') })]));
        }

        imagePanel.call(this, body);
    };

    // Leaving Image and Sticker ends the picking; another tool, another
    // selection or an emptied frame ends the moving, before the stage draws.
    Editor.views.unshift(function () {
        var l = this.frameEdit ? this.layer(this.frameEdit) : null;

        if (this.frameTarget && (this.tool !== 'image') && (this.tool !== 'sticker')) {
            this.frameTarget = null;
        }

        if (this.frameEdit && (!l || !l.src || ((this.tool !== 'select') && (this.tool !== 'sticker')) || (this.sel.length !== 1) || (this.sel[0] !== l.id))) {
            this.frameEdit = null;
            photoDragEnd(this);
        }
    });

    // ---- layout grids ----
    //
    // The chip "Layouts" after "Picture frames": twelve grids (six bento,
    // six collage) from assets/canvas/layouts.json (config layouts, checked
    // by M.layoutGrids()). A press lays a group of empty frames over the
    // canvas inside a margin (M.layoutFrames()); with that group picked, its
    // panel's Gap, Corners and Margin rows and "Change layout" lay the
    // frames again with their pictures kept (M.layoutLay(),
    // M.layoutChange()), and a corner of the group's box lays them again in
    // the new box instead of scaling them.

    // The checked grids: null until read, then a list (empty when the file
    // could not be read); one read a page.
    var grids = null, gridsReading = null;

    function readGrids() {
        var url = X.config().layouts;

        if (!gridsReading) {
            gridsReading = (url && window.fetch) ? window.fetch(url, { credentials: 'same-origin' }).then(function (r) {
                if (!r.ok) {
                    throw new Error('layouts');
                }

                return r.json();
            }).then(function (data) {
                grids = M.layoutGrids(data);
            }, function () {
                grids = [];
            }) : Promise.resolve().then(function () { grids = []; });
        }

        return gridsReading;
    }

    // The canvas's shorter side, the unit of gap, corners and margin.
    Editor.prototype.layoutSide = function () {
        var vr = this.viewRect();

        return Math.max(1, Math.min(vr.w, vr.h));
    };

    // A grid's name: its kind and its place among that kind's grids.
    function gridName(grid) {
        var n = 0;

        (grids || []).some(function (g) {
            if (g.kind === grid.kind) {
                n++;
            }

            return g === grid;
        });

        return t((grid.kind === 'collage') ? 'layoutCollage' : 'layoutBento') + ' ' + n;
    }

    // A grid drawn as its cells in a 3:2 box, in the panel's ink.
    function gridPreview(grid) {
        var n = svg('svg', { viewBox: '0 0 60 40', 'aria-hidden': 'true', focusable: 'false' });

        M.layoutCells({ x: 0, y: 0, w: 60, h: 40 }, { cells: grid.cells, gap: 60, radius: 50, margin: 0, side: 40 }).forEach(function (c) {
            n.appendChild(svg('rect', { x: c.x, y: c.y, width: c.w, height: c.h, rx: c.r, fill: 'currentColor' }));
        });

        return n;
    }

    // The grids as tiles, three a row; pick(grid) on a press.
    function gridTiles(holder, pick) {
        holder.textContent = '';
        holder.classList.add('pgie-lays');

        if (!grids.length) {
            holder.appendChild(el('p', { class: 'pgie-note', text: t('layoutError') }));

            return;
        }

        grids.forEach(function (g) {
            holder.appendChild(el('button', { type: 'button', class: 'pgie-elb', title: gridName(g), 'aria-label': gridName(g), onclick: function () {
                pick(g);
            } }, [gridPreview(g)]));
        });
    }

    // The grids into holder, read first when need be.
    function showGrids(holder, pick) {
        if (grids) {
            gridTiles(holder, pick);

            return;
        }

        readGrids().then(function () {
            if (holder.isConnected) {
                gridTiles(holder, pick);
            }
        });
    }

    // A grid laid over the canvas inside its margin: a group of empty
    // frames, picked; one undo step.
    Editor.prototype.addLayout = function (grid) {
        var list = M.layoutFrames(grid, this.viewRect(), M.LAYOUT_START, this.layoutSide(), M.groupNewId(this.doc));

        list.forEach(function (l, i) {
            l.name = t('framePicture') + ' ' + (i + 1);
        });
        this.frameEditEnd();
        this.layoutChoosing = false;
        this.addLayers(list, 0);
    };

    // Group gid laid again with patch ({ gap, radius, margin }); one undo
    // step, or one a slider drag when live.
    Editor.prototype.layoutSet = function (gid, patch, live) {
        var side = this.layoutSide();

        this.change(function (doc) {
            doc.layers = M.layoutLay(doc.layers, gid, patch, side);
        }, live ? 'layout-' + Object.keys(patch).join('') : null, !!live);
    };

    // Group gid laid on another grid; its frames stay picked. One undo
    // step.
    Editor.prototype.layoutSwap = function (gid, grid) {
        var side = this.layoutSide();

        this.layoutChoosing = false;
        this.change(function (doc) {
            doc.layers = M.layoutChange(doc.layers, gid, grid, side);
        });
        this.select(M.groupMembers(this.doc.layers, gid));
        this.render();
    };

    // A laid group's part: Gap, Corners and Margin, then "Change layout",
    // which opens the grids.
    Editor.prototype.layoutPanel = function (body, gid) {
        var self = this, now = M.layoutOf(this.doc.layers, gid), rows, tiles;
        var slide = function (key, label, range) {
            var patch = function (v) { var p = {}; p[key] = v; return p; };

            return X.slideRow({ label: t(label), min: range[0], max: range[1], step: 1, value: now[key],
                input: function (v) { self.layoutSet(gid, patch(v), true); },
                change: function () { self.history.key = null; } });
        };

        rows = [slide('gap', 'layoutGap', M.LAYOUT_GAP), slide('radius', 'layoutCorners', M.LAYOUT_RADIUS), slide('margin', 'layoutMargin', M.LAYOUT_MARGIN),
            el('button', { type: 'button', class: 'pgie-btn' + (this.layoutChoosing ? ' pgie-primary' : ''), 'aria-expanded': this.layoutChoosing ? 'true' : 'false', onclick: function () {
                self.layoutChoosing = !self.layoutChoosing;
                self.renderPanel();
            } }, [el('span', { text: t('layoutChange') })])];

        if (this.layoutChoosing) {
            tiles = el('div', { class: 'pgie-els', role: 'group', 'aria-label': t('layoutChange') });
            showGrids(tiles, function (g) { self.layoutSwap(gid, g); });
            rows.push(tiles);
        }

        body.appendChild(X.part(t('layoutHead'), rows));
    };

    // Select's panel for a picked laid group: its part.
    var framePanelOf = Editor.layerTypes.frame.panel;

    Editor.layerTypes.frame.panel = function (body, layers) {
        var gid = M.layoutPicked(this.doc.layers, layers.map(function (l) { return l.id; }));

        if (gid) {
            this.layoutPanel(body, gid);
        } else {
            framePanelOf.call(this, body, layers);
        }
    };

    // The Sticker tool shows a picked laid group's part after Elements.
    var layoutStickerPanel = Editor.panels.sticker;

    Editor.panels.sticker = function (body) {
        var gid = M.layoutPicked(this.doc.layers, this.sel), own = el('div'), at;

        layoutStickerPanel.call(this, body);

        if (gid) {
            this.layoutPanel(own, gid);
            at = body.querySelector('.pgie-els');
            at = at ? at.closest('.pgie-part') : null;

            while (own.lastChild) {
                body.insertBefore(own.lastChild, at ? at.nextSibling : body.firstChild);
            }
        }
    };

    // "Change layout" closes once its group is no longer picked.
    Editor.views.unshift(function () {
        if (this.layoutChoosing && !M.layoutPicked(this.doc.layers, this.sel)) {
            this.layoutChoosing = false;
        }
    });

    // A corner of a laid group's box lays its frames again in the new box,
    // which keeps no proportions; other groups scale as before.
    var groupHandleMove = Editor.prototype.groupHandleMove;

    Editor.prototype.groupHandleMove = function (e, p) {
        var d = this.drag, gid = (d && (d.kind === 'gsize')) ? M.layoutPicked(this.doc.layers, this.sel) : '', side, b, nb, inner, sx, sy, list;

        if (!gid) {
            return groupHandleMove.call(this, e, p);
        }

        side = this.layoutSide();
        b = d.box;
        nb = M.resizeBox({ x: b.x, y: b.y, w: b.w, h: b.h, rot: 0 }, d.h, p[0], p[1], false, 4 / this.view.k);
        inner = M.layoutInner(d.start, gid, side, b);
        sx = nb.w / Math.max(1e-9, b.w);
        sy = nb.h / Math.max(1e-9, b.h);
        list = M.layoutLay(d.start, gid, {}, side, { x: nb.x + (inner.x - b.x) * sx, y: nb.y + (inner.y - b.y) * sy, w: inner.w * sx, h: inner.h * sy });
        this.change(function (doc) {
            list.forEach(function (o) {
                doc.layers.forEach(function (l) {
                    if (l.id === o.id) {
                        Object.keys(o).forEach(function (key) { l[key] = o[key]; });
                    }
                });
            });
        }, 'drag', true);
    };

    // ---- the Devices chip and a device's panel ----

    // A device drawn at its own size in the panel's ink, its screen faint,
    // centred in a square view so a tall device does not stretch its row.
    function devicePreview(def) {
        var m = Math.max(def.w, def.h), p = M.devicePath(def.id, { x: 0, y: 0, w: def.w, h: def.h });
        var n = svg('svg', { viewBox: ((def.w - m) / 2) + ' ' + ((def.h - m) / 2) + ' ' + m + ' ' + m, 'aria-hidden': 'true', focusable: 'false' });

        n.appendChild(svg('path', { d: p.clip, fill: 'currentColor', opacity: 0.25 }));
        p.parts.forEach(function (part) {
            var a = { d: part.d, fill: 'currentColor', 'fill-rule': (part.role === 'body') ? 'evenodd' : 'nonzero' };

            if ((part.role === 'field') || /^dot/.test(part.role)) {
                a.class = 'pgie-frpic';
            }

            n.appendChild(svg('path', a));
        });

        return n;
    }

    // The five devices as tiles; pick(kind) on a press.
    function deviceTiles(holder, pick) {
        holder.textContent = '';
        M.DEVICES.forEach(function (def) {
            holder.appendChild(el('button', { type: 'button', class: 'pgie-elb', title: t(def.label), 'aria-label': t(def.label), onclick: function () {
                pick(def.id);
            } }, [devicePreview(def)]));
        });
    }

    // An empty device in the middle of what the stage shows, selected; one
    // undo step.
    Editor.prototype.addDevice = function (kind) {
        var l = M.deviceLayer(kind, this.viewRect(), this.stickerCentre()), def = M.DEVICES.filter(function (d) { return d.id === kind; })[0];

        if (!l) {
            return;
        }

        l.name = t(def.label);
        this.frameEditEnd();
        this.addLayers([l], 0);
    };

    // A device's tone or address changed (patch { tone } or { address });
    // one undo step, or one a typing or a colour drag when live.
    Editor.prototype.deviceSet = function (id, patch, live) {
        this.change(function (doc) {
            doc.layers = doc.layers.map(function (l) {
                return (l.id === id) ? M.deviceNorm(Object.assign({}, l, patch)) : l;
            });
        }, live ? 'device-' + Object.keys(patch).join('') : null, !!live);
    };

    // The part "Devices": Tone as tiles Dark, Light, Color (Color opens the
    // colour control); a browser window's "Address text".
    Editor.prototype.devicePanel = function (body, l) {
        var self = this, n = M.deviceNorm(l), own = /^#/.test(n.tone), rows = [], input;
        var tile = function (value, label, fill) {
            var on = own ? (value === 'color') : (value === n.tone);

            return el('button', { type: 'button', class: 'pgie-ratio' + (on ? ' on' : ''), 'aria-pressed': on ? 'true' : 'false', 'data-tone': value, onclick: function () {
                if (!on) {
                    self.deviceSet(l.id, { tone: (value === 'color') ? M.DEVICE_COLOR : value });
                }
            } }, [el('span', { class: 'pgie-ratio-shape' }, [el('i', { class: 'pgie-fk', style: 'background: ' + fill })]), el('span', { text: label })]);
        };

        rows.push(X.ratioTiles(t('deviceTone'), [tile('dark', t('deviceDark'), M.deviceTone('dark').body), tile('light', t('deviceLight'), M.deviceTone('light').body),
            tile('color', t('deviceColor'), own ? n.tone : M.DEVICE_COLOR)], true));
        body.appendChild(X.part(t('deviceTone'), rows));

        if (own) {
            body.appendChild(X.swatches(t('deviceColor'), n.tone, function (c, live) {
                var hex = M.hexParse(c);

                if (hex) {
                    self.deviceSet(l.id, { tone: hex }, live);
                }

                if (!live) {
                    self.history.key = null;
                }
            }));
        }

        if (n.shape !== 'browser') {
            return;
        }

        input = el('input', { type: 'text', class: 'pgie-input pgie-devaddress', maxlength: String(M.DEVICE_ADDRESS_MAX), value: n.address || '', 'aria-label': t('deviceAddress'),
            autocomplete: 'off', spellcheck: 'false' });
        input.addEventListener('input', function () {
            self.deviceSet(l.id, { address: input.value }, true);
        });
        input.addEventListener('change', function () { self.history.key = null; });
        input.addEventListener('keydown', function (e) {
            if (e.key === 'Enter') {
                e.preventDefault();
                self.history.key = null;
                self.stage.focus({ preventScroll: true });
            }
        });
        body.appendChild(X.part(t('deviceAddress'), [input]));
    };

    // A device's panel shows its part after the picture's.
    var framePanelOwn = Editor.prototype.framePanel;

    Editor.prototype.framePanel = function (body, l) {
        framePanelOwn.call(this, body, l);

        if (M.deviceKind(l)) {
            this.devicePanel(body, l);
        }
    };

    // ---- empty frames before a save ----

    // The most scenes the question names one by one.
    var EMPTY_SCENES = 5;

    function emptyCount(found) {
        return found.reduce(function (n, s) { return n + s.ids.length; }, 0);
    }

    function emptyTitle(n) {
        return (n === 1) ? t('framesEmptyOne') : t('framesEmptyMany').replace('{n}', n);
    }

    function emptyNote() {
        return t('framesEmptyNote').replace('{words}', function () { return t('framePicture'); });
    }

    // "On: Front (2), Scene 3 (1)", '' for a document without scenes.
    function emptyWhere(found) {
        var list;

        if (!found[0].id) {
            return '';
        }

        list = found.slice(0, EMPTY_SCENES).map(function (s) {
            return (s.name || t('sceneName').replace('{n}', s.index + 1)) + ' (' + s.ids.length + ')';
        }).join(', ');

        if (found.length > EMPTY_SCENES) {
            list += ' ' + t('framesEmptyMore').replace('{n}', found.length - EMPTY_SCENES);
        }

        return t('framesEmptyWhere').replace('{list}', function () { return list; });
    }

    // The line an export of a document with empty frames shows beside its
    // settings; null when every frame has its picture.
    Editor.prototype.framesEmptyLine = function () {
        var found = M.framesEmpty(this.doc);

        return found.length ? el('p', { class: 'pgie-note pgie-framesempty', text: emptyTitle(emptyCount(found)) + '. ' + emptyNote() }) : null;
    };

    // The first empty frame shown, chosen, with its panel.
    Editor.prototype.framesEmptyGo = function (found) {
        if (this.animBox) {
            this.closeAnimation();
        }

        if (found[0].id && !found[0].open) {
            this.openScene(found[0].id);
        } else if (this.time !== null) {
            this.stopMotion(true);
        }

        this.frameEditEnd();
        this.toSelect();
        this.select([found[0].ids[0]]);
        this.fit();
        this.stage.focus({ preventScroll: true });
    };

    // The question before an output that would show empty frames; go() is the
    // output. Escape and "Go to the first one" leave it undone.
    Editor.prototype.framesEmptyAsk = function (found, go) {
        var self = this, n = emptyCount(found), where = emptyWhere(found);
        var answer = function (fn) {
            return function () {
                self.framesGoing = true;
                self.closeConfirm();
                self.framesGoing = false;
                fn();
            };
        };
        var show = el('button', { type: 'button', class: 'pgie-btn pgie-primary', text: (n === 1) ? t('framesEmptyShowOne') : t('framesEmptyShow'), onclick: function () {
            self.closeConfirm();
            self.framesEmptyGo(found);
        } });
        var drop = el('button', { type: 'button', class: 'pgie-btn', text: (n === 1) ? t('framesEmptyDropOne') : t('framesEmptyDrop'), onclick: answer(function () {
            if (self.time !== null) {
                self.stopMotion(true);
            }

            self.frameEditEnd();
            self.sel = self.sel.filter(function (id) { return !found.some(function (s) { return s.open && (s.ids.indexOf(id) >= 0); }); });
            self.change(function (doc) { M.framesDrop(doc, found); });
            go();
        }) });
        var keep = el('button', { type: 'button', class: 'pgie-btn', text: t('framesEmptyKeep'), onclick: answer(go) });

        if (this.confirmBox) {
            this.closeConfirm();
        }

        this.confirmBox = el('div', { class: 'pgie-confirm', role: 'alertdialog', 'aria-modal': 'true', 'aria-labelledby': 'pgie-confirm-title', 'aria-describedby': 'pgie-confirm-text' }, [
            el('div', { class: 'pgie-confirm-box pgie-conflict-box' }, [
                el('h2', { id: 'pgie-confirm-title', text: emptyTitle(n) }),
                el('p', { id: 'pgie-confirm-text', text: emptyNote() }),
                where ? el('p', { class: 'pgie-framesempty-where', text: where }) : null,
                el('div', { class: 'pgie-confirm-actions' }, [show, drop, keep])
            ])
        ]);
        this.framesAsking = true;
        this.confirmReturn = document.activeElement;
        this.root.appendChild(this.confirmBox);
        show.focus();
    };

    // The question closed without an output: a presentation asked for from
    // the scenes' notice is not what the next save makes.
    var closeConfirm = Editor.prototype.closeConfirm;

    Editor.prototype.closeConfirm = function () {
        if (this.framesAsking && !this.framesGoing) {
            this.asPresentation = false;
        }

        this.framesAsking = false;
        closeConfirm.call(this);
    };

    // Every way a drawing leaves the editor asks once. A download is the
    // open scene's picture; the others take the whole document.
    ['writeSave', 'saveToFiles', 'sendTo', 'downloadCanvas', 'startAnimation', 'resizeMake'].forEach(function (name) {
        var own = Editor.prototype[name];

        if (!own) {
            return;
        }

        Editor.prototype[name] = function () {
            var self = this, args = arguments, found;

            // A save over a newer version (its second argument) was asked for.
            if (!this.ready || this.saving || ((name === 'writeSave') && args[1])) {
                return own.apply(this, args);
            }

            found = M.framesEmpty(this.doc, name === 'downloadCanvas');

            if (!found.length) {
                return own.apply(this, args);
            }

            this.framesEmptyAsk(found, function () { own.apply(self, args); });
        };
    });

    Editor.inits.push(function () {
        this.frameTarget = null;
        this.frameDrop = null;
        this.frameEdit = null;
        this.frameDrag = null;
        this.frameStage = false;
        this.layoutChoosing = false;
        this.framesAsking = false;
        this.framesGoing = false;
    });
}(window.PgImageEditor.parts));
