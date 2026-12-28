/**
 * Pinegrap - Enterprise Website Platform
 *
 * Image editor: layers and the Select tool: drawing the layers, the selection
 * and its handles, snapping, the layers panel, the keys, pasting, and the
 * overlay a save draws.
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

    var Editor = X.Editor, M = X.M, SVGNS = X.SVGNS, find = X.find, t = X.t, el = X.el, button = X.button;

    // Group and Ungroup: boxes held in a frame, and the frame broken.
    X.icons.group = 'M3.5 3.5h4M16.5 3.5h4v4M20.5 16.5v4h-4M7.5 20.5h-4v-4M3.5 7.5v-4M7 7h6v6H7zM11 11h6v6h-6z';
    X.icons.ungroup = 'M3 3h7v7H3zM14 14h7v7h-7z';
    X.icons.link = 'M10 14a4.5 4.5 0 0 0 6.4 0l3-3a4.5 4.5 0 0 0-6.4-6.4l-1 1M14 10a4.5 4.5 0 0 0-6.4 0l-3 3a4.5 4.5 0 0 0 6.4 6.4l1-1';

    // The eight handles of a box and the turning handle. The corners come
    // after the edges, so on a small box their touch targets lie on top.
    var BOX_HANDLES = ['n', 'e', 's', 'w', 'nw', 'ne', 'se', 'sw', 'rot'];

    // A press stays a click while the pointer keeps within this many screen
    // pixels of where it went down, as with Select area.
    var CLICK_PX = 3;

    // What a layer's type adds (Editor.layerTypes, the list in
    // pg_image_editor.js); an empty object for a type no tool file knows.
    function kind(l) {
        return Editor.layerTypes[l.type] || {};
    }

    // A press inside a layer's box hits it unless its type's own test says
    // no (a line is thinner than its box).
    function layerHit(l, p, slack) {
        var type = kind(l);

        return !type.hit || type.hit(l, p, slack);
    }

    // A layer the Select tool neither moves, resizes nor lines up: a locked
    // one, or one of a fixed type (an erased or adjusted area, which moves
    // with the picture). It can still be chosen in the Layers list and
    // deleted unless it is locked.
    function fixed(l) {
        return !!l.locked || !!kind(l).fixed;
    }

    Editor.prototype.layer = function (id) {
        return find(this.doc, id);
    };

    Editor.prototype.selected = function () {
        var self = this;

        return this.doc.layers.filter(function (l) { return self.sel.indexOf(l.id) >= 0; });
    };

    // The one place that asks for the lock: of layers the unlocked ones, whose
    // look the panel may change; all of them when every one is locked (their
    // controls are drawn off: the lock part). A locked one among them has
    // the panel say so (lockShown).
    Editor.prototype.lockPick = function (layers) {
        var free = layers.filter(function (l) { return !l.locked; });

        if (free.length < layers.length) {
            this.lockShown = true;
        }

        return free.length ? free : layers;
    };

    Editor.prototype.select = function (ids) {
        this.sel = ids;
        this.render();
    };

    // After an undo, only ids still in the document stay selected.
    Editor.prototype.keepSelection = function () {
        var self = this;

        this.sel = this.sel.filter(function (id) { return !!self.layer(id); });
    };

    // A picture by address, loaded once, for the overlay and the artboard.
    Editor.prototype.picture = function (src) {
        var self = this;

        if (!this.pictures[src]) {
            this.pictures[src] = new Promise(function (resolve, reject) {
                var img = new Image();

                img.onload = function () {
                    self.pictures[src] = img;
                    resolve(img);
                };
                img.onerror = reject;
                // An Unsplash photo is kept by its address on another host:
                // asked with CORS, a save's canvas can still read it.
                if (M.corsPicture(src)) {
                    img.crossOrigin = 'anonymous';
                }
                img.src = src;
            });
        }

        return Promise.resolve(this.pictures[src]);
    };

    Editor.prototype.renderLayers = function () {
        var self = this, svg = this.layersSvg;

        if (!this.layersDirty) {
            return;
        }

        this.layersDirty = false;

        while (svg.firstChild) {
            svg.removeChild(svg.firstChild);
        }

        // Each layer in a <g> of its own, by id: the motion part
        // (pg_image_editor_motion.js) moves, fades and clips the group.
        this.layerGroups = {};

        // A layer is drawn with its groups' opacity on its own (M.groupLook()).
        // Its blend goes on that <g>, outside the motion's fade; none where a
        // save could not keep it (blendHere()). A texture (the texture part)
        // lies in the same <g> over the layer, cut to its shape; the
        // ground's lies under every layer.
        var textured = !!this.textureNode && this.textureHere(), ground = textured ? this.groundTexture(this.doc.artboard) : null;

        if (ground) {
            svg.appendChild(this.textureNode(null, ground));
        }

        this.blendNodes(this.doc.layers, function (l) {
            var n = l.hidden ? null : self.layerNode(M.groupLook(l)), g = null, tx = textured ? M.textureNorm(l.texture) : null;

            if (n) {
                g = document.createElementNS(SVGNS, 'g');
                g.appendChild(n);

                if (tx) {
                    g.appendChild(self.textureNode(n, tx));
                }
                self.layerGroups[l.id] = g;
            }

            return g;
        }, !this.blendHere()).forEach(function (n) { svg.appendChild(n); });
    };

    // Whether a blend mode is drawn and offered: on a blank canvas, and on
    // a photo whose save can fetch its base from the server to premix the
    // overlay (premixReady()). Elsewhere the server would lay the layers on
    // with plain alpha, so they draw plain.
    Editor.prototype.blendHere = function () {
        return !!this.doc.artboard || !!((this.opts || {}).fileId && (window.pgImageEditorConfig || {}).api);
    };

    // A drawn node's blend mode, and for a group drawn as one its own
    // stacking: the blends inside it mix only with each other.
    function blendStyle(n, mode, group) {
        if (mode) {
            n.style.mixBlendMode = mode;
        }

        if (group) {
            n.style.isolation = 'isolate';
        }
    }

    // The nodes of layers in stack order, make(l) giving a layer's node or
    // null: a blended layer's node carries its mode, a blended group's
    // members sit in one <g> with the group's (M.blendTree()); plain, every
    // node as it is. The stage, the SVG file and the thumbnails draw
    // through it.
    Editor.prototype.blendNodes = function (layers, make, plain) {
        var walk = function (items) {
            var out = [];

            items.forEach(function (it) {
                var n;

                if (it.layer) {
                    n = make(it.layer);

                    if (n) {
                        blendStyle(n, plain ? '' : M.blendOf(it.layer), false);
                        out.push(n);
                    }

                    return;
                }

                n = document.createElementNS(SVGNS, 'g');
                walk(it.kids).forEach(function (k) { n.appendChild(k); });

                if (n.firstChild) {
                    blendStyle(n, it.blend, true);
                    out.push(n);
                }
            });

            return out;
        };

        return walk(plain ? (layers || []).map(function (l) { return { layer: l }; }) : M.blendTree(layers));
    };

    // One layer as SVG in the rotated space, drawn by its type
    // (Editor.layerTypes); null for a type no tool file knows. layers is the
    // list l is drawn from, where its masks are found (a closed scene's, a
    // design page's); the open scene's when left out.
    Editor.prototype.layerNode = function (l, layers) {
        var type = kind(l), n;

        // A clipping mask is drawn only as the shape its group shows
        // through (clipNode()).
        if (M.clipIsMask(l)) {
            return null;
        }

        n = type.node ? type.node.call(this, l) : null;

        return n ? this.clipNode(l, n, layers) : null;
    };

    // What a clipPath may hold of a mask's drawing: the shapes with an
    // area; definitions, the eraser's mask and pictures are left out.
    var CLIP_SHAPES = ['path', 'rect', 'circle', 'ellipse', 'polygon', 'text'];
    var CLIP_SKIP = ['defs', 'mask', 'clipPath', 'filter', 'linearGradient', 'radialGradient', 'pattern', 'marker', 'symbol', 'style', 'title', 'image'];
    var clipIds = 0;

    // The shapes of a drawn node into the clipPath out, each with the
    // transforms of the groups it lay in (tf) before its own.
    function clipShapes(n, tf, out) {
        var own = n.getAttribute ? n.getAttribute('transform') : '', at = own ? (tf ? tf + ' ' + own : own) : tf, c;

        if (CLIP_SKIP.indexOf(n.localName) >= 0) {
            return;
        }

        if (CLIP_SHAPES.indexOf(n.localName) >= 0) {
            c = n.cloneNode(true);
            ['transform', 'clip-path', 'mask', 'filter', 'opacity'].forEach(function (a) { c.removeAttribute(a); });

            if (at) {
                c.setAttribute('transform', at);
            }

            out.appendChild(c);
            return;
        }

        Array.prototype.slice.call(n.childNodes || []).forEach(function (k) {
            if (k.nodeType === 1) {
                clipShapes(k, at, out);
            }
        });
    }

    // Layer l's node n inside the masks clipping it (M.clipMasks()), the
    // innermost nearest: a <clipPath> of each mask's shapes beside a group
    // that holds n, so the stage and the saved SVG clip alike. n alone
    // when nothing clips l. The masks are looked for in layers, the list l
    // is drawn from (the open scene's when left out): a closed scene's card
    // or a design page's tile clips as the stage does. moving(m), when
    // given, answers the class a saved SVG moves mask m by, or '': its
    // shapes then lie beside the clipPath, which shows them through <use>
    // elements of that class, so a shape keeps its own transform.
    Editor.prototype.clipNode = function (l, n, layers, moving) {
        var self = this;

        M.clipMasks(layers || this.doc.layers, l).reverse().forEach(function (m) {
            // The mask's solid shape (M.clipSolid()), as the save's canvas
            // cuts: a text's gradient or picture fill would add its cover
            // rect, or keep its letters only inside a clip path of its own.
            var type = kind(m), drawn = type.node ? type.node.call(self, M.clipSolid(m)) : null, cp, outer, inner, id, cls, defs;

            if (!drawn) {
                return;
            }

            id = 'pgie-cm-' + (++clipIds);
            cp = document.createElementNS(SVGNS, 'clipPath');
            cp.setAttribute('id', id);
            cp.setAttribute('clipPathUnits', 'userSpaceOnUse');
            clipShapes(drawn, '', cp);
            // The mask, for the stage at the playhead (clipMoved()).
            cp.pgMask = m;
            outer = document.createElementNS(SVGNS, 'g');
            cls = moving ? moving(m) : '';

            if (cls) {
                defs = document.createElementNS(SVGNS, 'defs');
                Array.prototype.slice.call(cp.childNodes).forEach(function (s, i) {
                    var use = document.createElementNS(SVGNS, 'use');

                    s.setAttribute('id', id + '-' + i);
                    use.setAttribute('href', '#' + id + '-' + i);
                    use.setAttribute('class', cls);
                    cp.replaceChild(use, s);
                    defs.appendChild(s);
                });
                outer.appendChild(defs);
            }

            inner = document.createElementNS(SVGNS, 'g');
            inner.setAttribute('clip-path', 'url(#' + id + ')');
            inner.appendChild(n);
            outer.appendChild(cp);
            outer.appendChild(inner);
            n = outer;
        });

        return n;
    };

    // Where mask m stands at time (the document's own ms), as a matrix over
    // its place at rest (M.clipMotionAt()). A text turns and grows about
    // its box fitted to the layout, as paintMoving() places one.
    Editor.prototype.clipMove = function (m, time) {
        var l = ((m.type === 'text') && this.textLayout) ? Object.assign({}, m, M.textFit(m, this.textLayout(m))) : m;

        return M.motionMatrix(l, M.clipMotionAt(this.doc.layers, l, time, M.docMotion(this.doc).duration));
    };

    // The masks in node n of layer l put where they stand at time: their
    // clipPaths lie in l's own space, which moves by at (a matrix) then, so
    // each takes its mask's move with at undone. What clips a redaction
    // stays on it.
    Editor.prototype.clipMoved = function (n, l, at, time) {
        var self = this, still = (l.type === 'redact') || !(Math.abs(at[0] * at[3] - at[1] * at[2]) > 1e-9), back = still ? null : M.inv(at);

        Array.prototype.forEach.call(n.querySelectorAll('clipPath'), function (cp) {
            var m = (cp.pgMask && back) ? M.mul(back, self.clipMove(cp.pgMask, time)) : null;

            if (!cp.pgMask) {
                return;
            }

            if (m && m.some(function (v, i) { return Math.abs(v - [1, 0, 0, 1, 0, 0][i]) > 1e-6; })) {
                cp.setAttribute('transform', 'matrix(' + m.map(function (v) { return Math.round(v * 1e6) / 1e6; }).join(' ') + ')');
            } else {
                cp.removeAttribute('transform');
            }
        });
    };

    // draw(cg) painted onto g inside the masks: on a canvas of its own with
    // g's transform and opacity, each mask's solid shape (M.clipSolid())
    // keeping only what lies inside it, then put onto g, so the cut takes
    // nothing from the layers under it. With a time each mask cuts where it
    // stands then (clipMove()); without one, at rest.
    Editor.prototype.clipPaint = function (g, masks, draw, time) {
        var self = this, m = g.getTransform(), c = document.createElement('canvas'), cg;

        c.width = g.canvas.width;
        c.height = g.canvas.height;
        cg = c.getContext('2d');
        cg.setTransform(m);
        cg.globalAlpha = g.globalAlpha;
        draw(cg);

        masks.forEach(function (mask) {
            var type = kind(mask);

            if (!type.paint) {
                return;
            }

            cg.save();
            cg.setTransform(m);
            cg.globalAlpha = 1;
            cg.globalCompositeOperation = 'destination-in';

            if ((time !== undefined) && (time !== null)) {
                cg.transform.apply(cg, self.clipMove(mask, time));
            }

            type.paint.call(self, cg, M.clipSolid(mask));
            cg.restore();
        });

        g.save();
        g.setTransform(1, 0, 0, 1, 0, 0);
        g.globalAlpha = 1;
        g.drawImage(c, 0, 0);
        g.restore();
    };

    // A picture layer: the picture in its box, turned around its centre.
    function pictureNode(l) {
        var n = document.createElementNS(SVGNS, 'image');

        n.setAttribute('href', l.src);
        n.setAttribute('x', l.x);
        n.setAttribute('y', l.y);
        n.setAttribute('width', l.w);
        n.setAttribute('height', l.h);
        n.setAttribute('preserveAspectRatio', 'none');

        if (l.rot) {
            n.setAttribute('transform', 'rotate(' + l.rot + ' ' + (l.x + l.w / 2) + ' ' + (l.y + l.h / 2) + ')');
        }

        if ((l.opacity !== undefined) && (l.opacity < 1)) {
            n.setAttribute('opacity', l.opacity);
        }

        return n;
    }

    function picturePaint(g, l) {
        var img = this.pictures[l.src];

        if (img && img.complete) {
            g.translate(l.x + l.w / 2, l.y + l.h / 2);
            g.rotate((l.rot || 0) * Math.PI / 180);
            g.drawImage(img, -l.w / 2, -l.h / 2, l.w, l.h);
        }
    }

    // The outlines of the selected layers on the stage; one unlocked layer
    // gets eight handles and the turning handle; guides while a move snaps.
    // A tool that does not select shows them while Ctrl or Cmd is held
    // (selectShown()) or a press it made Select's runs. None while
    // cropping, an opened photo or a picture layer on a canvas: the crop
    // box has its own handles.
    Editor.prototype.renderSelection = function () {
        var self = this, box = this.selEl, v = this.view, vr = this.viewRect(), k = v.k, picked = this.selected();

        box.textContent = '';

        if (!this.ready || this.cropping() || (!!this.layerCropping && this.layerCropping()) || ((Editor.selectTools.indexOf(this.tool) < 0) && !this.selectShown() && !(this.press && this.drag))) {
            return;
        }

        picked.forEach(function (l) {
            var d = el('div', { class: 'pgie-selbox' + (l.locked ? ' pgie-locked' : '') }), type = kind(l);

            d.style.left = (v.x + (l.x - vr.x) * k) + 'px';
            d.style.top = (v.y + (l.y - vr.y) * k) + 'px';
            d.style.width = (l.w * k) + 'px';
            d.style.height = (l.h * k) + 'px';
            d.style.transform = l.rot ? 'rotate(' + l.rot + 'deg)' : '';

            if ((picked.length === 1) && !fixed(l)) {
                ((type.box === false) ? [] : BOX_HANDLES).forEach(function (h) {
                    d.appendChild(el('span', { class: 'pgie-sh', 'data-h': h, title: (h === 'rot') ? t('rotate') : null }));
                });

                // A type's own handles, placed in the layer's frame from the
                // box's corner; they turn with the box.
                (type.handles ? type.handles.call(self, l) : []).forEach(function (m) {
                    var s = el('span', { class: 'pgie-sh pgie-shx', 'data-h': m.h, title: m.title || null });

                    s.style.left = (m.x * k) + 'px';
                    s.style.top = (m.y * k) + 'px';
                    d.appendChild(s);
                });
            }

            box.appendChild(d);
        });

        this.groupSelection(box);

        // The selection box being dragged.
        if (this.drag && (this.drag.kind === 'box')) {
            var a = this.drag.at, b = this.drag.to, m = el('div', { class: 'pgie-marquee' });

            m.style.left = (v.x + (Math.min(a[0], b[0]) - vr.x) * k) + 'px';
            m.style.top = (v.y + (Math.min(a[1], b[1]) - vr.y) * k) + 'px';
            m.style.width = (Math.abs(b[0] - a[0]) * k) + 'px';
            m.style.height = (Math.abs(b[1] - a[1]) * k) + 'px';
            box.appendChild(m);
        }

        (this.guides ? this.guides.gx : []).forEach(function (x) {
            box.appendChild(el('div', { class: 'pgie-guide pgie-gx', style: 'left: ' + (v.x + (x - vr.x) * k) + 'px' }));
        });

        (this.guides ? this.guides.gy : []).forEach(function (y) {
            box.appendChild(el('div', { class: 'pgie-guide pgie-gy', style: 'top: ' + (v.y + (y - vr.y) * k) + 'px' }));
        });
    };

    // A picked group's own box (M.groupPicked()) round its members, after
    // their boxes: four corners that size it and the turning handle, while
    // every member moves (neither locked nor fixed). The handles are named
    // 'g' and the box's: gnw, gne, gse, gsw, grot.
    Editor.prototype.groupSelection = function (box) {
        var gid = M.groupPicked(this.doc.layers, this.sel), picked = this.selected(), v = this.view, vr = this.viewRect(), k = v.k, b, d;

        if (!gid || picked.some(function (l) { return l.locked || fixed(l); }) || !(b = M.groupBox(this.doc.layers, gid))) {
            return;
        }

        d = el('div', { class: 'pgie-selbox pgie-grpsel' });
        d.style.left = (v.x + (b.x - vr.x) * k) + 'px';
        d.style.top = (v.y + (b.y - vr.y) * k) + 'px';
        d.style.width = (b.w * k) + 'px';
        d.style.height = (b.h * k) + 'px';

        ['nw', 'ne', 'se', 'sw', 'rot'].forEach(function (h) {
            d.appendChild(el('span', { class: 'pgie-sh', 'data-h': h, 'data-gh': 'g' + h, title: (h === 'rot') ? t('rotate') : null }));
        });

        box.appendChild(d);
    };

    // A press on a picked group's handle: its corner sizes the members as
    // one, proportions kept, round the opposite corner (M.groupScale()); its
    // turning handle turns them round the box's centre (M.groupTurn()).
    // One undo step each ('drag'). False when e is not on such a handle.
    Editor.prototype.groupHandleDown = function (e, p) {
        var gh = e.target.getAttribute && (e.target.getAttribute('data-gh') || e.target.getAttribute('data-h'));
        var gid = M.groupPicked(this.doc.layers, this.sel), b;

        if (!gid || !/^g(nw|ne|se|sw|rot)$/.test(gh || '') || !(b = M.groupBox(this.doc.layers, gid))) {
            return false;
        }

        this.drag = { kind: (gh === 'grot') ? 'gturn' : 'gsize', h: gh.slice(1), box: b, at: p, start: this.selected().map(M.clone) };
        this.drag.from = M.angleTo(b, p[0], p[1], false);

        return true;
    };

    // A group's size or turn followed to p: its members from their start.
    Editor.prototype.groupHandleMove = function (e, p) {
        var d = this.drag, k = this.view.k, list;

        if (d.kind === 'gsize') {
            list = M.groupScale(d.start, d.box, M.resizeBox({ x: d.box.x, y: d.box.y, w: d.box.w, h: d.box.h, rot: 0 }, d.h, p[0], p[1], true, 4 / k));

            // A type's own resize (a text scales its letters).
            list = list.map(function (l, i) {
                var own = kind(l).resize, f;

                if (!own) {
                    return l;
                }

                f = own.call(this, d.start[i], { x: l.x, y: l.y, w: l.w, h: l.h }, 'se');

                return Object.assign(l, f, { x: l.x, y: l.y, w: l.w, h: l.h });
            }, this);
        } else {
            // Shift turns by steps of 15°.
            var deg = M.angleTo(d.box, p[0], p[1], false) - d.from;

            list = M.groupTurn(d.start, d.box.x + d.box.w / 2, d.box.y + d.box.h / 2, e.shiftKey ? Math.round(deg / 15) * 15 : deg);
        }

        this.change(function (doc) {
            list.forEach(function (o) {
                var l = find(doc, o.id);

                Object.keys(o).forEach(function (key) { l[key] = o[key]; });
            });
        }, 'drag', true);
    };

    // The opacity n (0..1) of the picked layers: a picked group's own
    // (M.groupFxSet(), its members keep theirs), else each layer's. One
    // undo step per slider drag ('opacity').
    Editor.prototype.setOpacity = function (picked, n) {
        var gid = M.groupPicked(this.doc.layers, picked.map(function (l) { return l.id; }));

        this.change(function (doc) {
            if (gid) {
                doc.layers = M.groupFxSet(doc.layers, gid, { opacity: n });
            } else {
                picked.forEach(function (o) { find(doc, o.id).opacity = n; });
            }
        }, 'opacity', true);
    };

    // The blend mode of the picked layers ('' for normal): a picked
    // group's own (M.groupFxSet(), its members keep theirs), else each
    // layer's. One undo step a choice.
    Editor.prototype.setBlend = function (picked, mode) {
        var gid = M.groupPicked(this.doc.layers, picked.map(function (l) { return l.id; }));

        mode = M.blendOf({ blend: mode });
        this.change(function (doc) {
            if (gid) {
                doc.layers = M.groupFxSet(doc.layers, gid, { blend: mode });
                return;
            }

            picked.forEach(function (o) {
                var l = find(doc, o.id);

                if (mode) {
                    l.blend = mode;
                } else {
                    delete l.blend;
                }
            });
        });
    };

    // Select's Blend row: the label and the editor's select, the picked
    // group's mode or the layers' one mode, a dash when they differ. Only
    // on a blank canvas: over a photo the server lays the layers on with
    // plain alpha.
    Editor.prototype.blendRow = function (picked, gid) {
        var self = this, now = gid ? M.groupFx(this.doc.layers, gid).blend : M.blendShared(picked);
        var select = el('select', { class: 'pgie-select', 'aria-label': t('blendMode') });
        var modes = [['', t('blendNormal')], ['multiply', t('blendMultiply')], ['screen', t('blendScreen')], ['overlay', t('blendOverlay')], ['soft-light', t('blendSoftLight')]];

        if (now === null) {
            select.appendChild(el('option', { value: '-', text: '\u2014', disabled: true }));
        }

        modes.forEach(function (m) {
            select.appendChild(el('option', { value: m[0], text: m[1] }));
        });
        select.value = (now === null) ? '-' : now;
        select.addEventListener('change', function () { self.setBlend(picked, select.value); });

        return el('div', { class: 'pgie-slide' }, [el('span', { text: t('blendMode'), title: t('blendMode') }), select]);
    };

    // A press with the Select tool: a handle of the one selected layer
    // resizes or turns it; a layer is selected (Shift adds or removes it)
    // and moved with the rest of the selection; the empty stage clears it.
    // A press that ends as a click outside the selected area also clears
    // that (endDrag()).
    Editor.prototype.startDrag = function (e) {
        var p = this.toDoc(e.clientX, e.clientY), h = e.target.getAttribute && e.target.getAttribute('data-h');
        var one = (this.sel.length === 1) ? this.layer(this.sel[0]) : null, hit = null;

        // A picked group's own handles (groupSelection()).
        if (!one && h && this.groupHandleDown(e, p)) {
            e.preventDefault();

            try {
                this.stage.setPointerCapture(e.pointerId);
            } catch (err) {
                // The pointer is already gone.
            }

            return;
        }

        // On touch a box handle's 44 px target covers a small layer's middle:
        // a press well inside the box moves the layer instead of resizing it.
        if (h && one && (h !== 'rot') && (BOX_HANDLES.indexOf(h) >= 0) && M.insideBox(one, p[0], p[1], 10 / this.view.k)) {
            h = null;
            hit = one;
        }

        if (h && one) {
            this.drag = { kind: (h === 'rot') ? 'rotate' : ((BOX_HANDLES.indexOf(h) >= 0) ? 'resize' : 'handle'), h: h, start: M.clone(one) };
        } else {
            // A finger keeps a selected layer as far as its reach
            // (M.touchReach()), so a small layer moves by a drag anywhere on it.
            hit = hit || this.pressHit(p, 4 / this.view.k, this.pickedReach(e));

            if (!hit) {
                // An empty spot: a drag draws a box that selects the layers it
                // touches (with Shift, besides the selection); a click clears
                // the selection.
                if (this.sel.length && !e.shiftKey) {
                    this.select([]);
                }

                this.drag = { kind: 'box', at: p, to: p, base: this.sel.slice(), click: this.pressClick(e) };
            } else {
                // A layer in a group picks the group (Shift adds or takes
                // it out); a click on a picked group picks the item inside
                // it (endDrag(), M.groupDeeper()).
                if (e.shiftKey) {
                    this.select(M.groupToggle(this.doc.layers, this.sel, hit.id));
                    return;
                }

                var again = (this.sel.indexOf(hit.id) >= 0) ? hit.id : null;

                if (!again) {
                    this.select(M.groupPick(this.doc.layers, this.sel, hit.id));
                }

                this.drag = { kind: 'move', at: p, start: this.selected().filter(function (l) { return !fixed(l); }).map(M.clone), click: this.pressClick(e), again: again };
            }
        }

        e.preventDefault();

        try {
            this.stage.setPointerCapture(e.pointerId);
        } catch (err) {
            // The pointer is already gone.
        }
    };

    // The layer a press at p (document px) takes: M.hitLayer() with each
    // type's own test, then, where no other layer lies, a closed shape
    // without a fill pressed inside its line. moment: as M.hitLayer() takes
    // it, the layers where they show at the playhead (keyHit()).
    Editor.prototype.pressHit = function (p, slack, picked, moment) {
        return M.hitLayer(this.doc, p[0], p[1], slack, layerHit, picked, moment) || M.hitLayer(this.doc, p[0], p[1], function (l) { return Math.min((typeof slack === 'function') ? slack(l) : slack, 0); }, function (l, own, s, q) {
            var rings = M.layerRings(l);

            return !!rings && M.insideRings(q, rings);
        }, null, moment);
    };

    // The selection and how far, in document px, a press e keeps it, as
    // M.hitLayer() reads its picked option: 22 screen px for a finger, the
    // usual 4 for a mouse or a pen (M.touchReach()).
    Editor.prototype.pickedReach = function (e) {
        return { ids: this.sel.slice(), reach: M.touchReach(e && e.pointerType, 4) / this.view.k };
    };

    // The layers a selection box touches, after the ones selected before it
    // with Shift; while the box is still a click, only those.
    Editor.prototype.boxSelection = function (d) {
        var k = this.view.k, box = { x: Math.min(d.at[0], d.to[0]), y: Math.min(d.at[1], d.to[1]), w: Math.abs(d.to[0] - d.at[0]), h: Math.abs(d.to[1] - d.at[1]) };

        if ((box.w * k < 3) && (box.h * k < 3)) {
            return d.base.slice();
        }

        // An erased or adjusted area is not caught: it is the picture's own.
        var doc = this.doc;

        // A layer in a group brings its whole group.
        return d.base.concat(M.groupExpand(doc.layers, M.layersInBox(doc, box).filter(function (id) { return !kind(find(doc, id)).fixed; })).filter(function (id) {
            return d.base.indexOf(id) < 0;
        }));
    };

    // Where a press without Shift, Alt, Ctrl or Cmd went down on the screen:
    // it may end as a click (endDrag()). Null for a press with one of them.
    Editor.prototype.pressClick = function (e) {
        return (e.shiftKey || e.altKey || e.ctrlKey || e.metaKey) ? null : [e.clientX, e.clientY];
    };

    // The pointer at e: once further than CLICK_PX from the press, the press
    // is a drag, even if it comes back.
    Editor.prototype.dragAway = function (e) {
        var d = this.drag;

        if (d && d.click && (Math.hypot(e.clientX - d.click[0], e.clientY - d.click[1]) > CLICK_PX)) {
            d.click = null;
        }
    };

    Editor.prototype.moveDrag = function (e) {
        var d = this.drag, p = this.toDoc(e.clientX, e.clientY), k = this.view.k;

        this.dragAway(e);

        if (d.kind === 'box') {
            d.to = p;
            this.sel = this.boxSelection(d);
            this.renderView();
            return;
        }

        if ((d.kind === 'gsize') || (d.kind === 'gturn')) {
            this.groupHandleMove(e, p);
            return;
        }

        if (d.kind === 'move') {
            var dx = p[0] - d.at[0], dy = p[1] - d.at[1], moved = M.bounds(d.start);

            this.guides = null;

            // Alt moves freely; else an edge or the middle snaps to the
            // canvas and the other layers.
            if (moved && !e.altKey) {
                var lines = this.snapLines(), s = M.snapBox({ x: moved.x + dx, y: moved.y + dy, w: moved.w, h: moved.h }, lines.x, lines.y, 6 / k);

                dx += s.dx;
                dy += s.dy;
                this.guides = (s.gx.length || s.gy.length) ? s : null;
            }

            this.change(function (doc) {
                d.start.forEach(function (o) {
                    var l = find(doc, o.id);

                    l.x = o.x + dx;
                    l.y = o.y + dy;
                });
            }, 'drag', true);
        } else if (d.kind === 'resize') {
            // A type with ratio (a picture) keeps its shape from a corner;
            // Shift does the other. A finger or a pen keeps it from any
            // corner (M.keepRatio()).
            // A type's resize(start, box, handle) answers the fields that
            // change (a text scales its letters).
            var b = M.resizeBox(d.start, d.h, p[0], p[1], M.keepRatio(e.pointerType, e.shiftKey, !!kind(d.start).ratio), 4 / k);

            if (kind(d.start).resize) {
                b = kind(d.start).resize.call(this, d.start, b, d.h);
            }

            this.change(function (doc) {
                var l = find(doc, d.start.id);

                Object.keys(b).forEach(function (key) { l[key] = b[key]; });
            }, 'drag', true);
        } else if (d.kind === 'handle') {
            // A type's own handle: its drag() names the fields it changes.
            var fields = kind(d.start).drag ? kind(d.start).drag.call(this, d.start, d.h, p[0], p[1], e) : null;

            this.change(function (doc) {
                var l = find(doc, d.start.id);

                Object.keys(fields || {}).forEach(function (key) { l[key] = fields[key]; });
            }, 'drag', true);
        } else {
            var a = M.angleTo(d.start, p[0], p[1], e.shiftKey);

            this.change(function (doc) { find(doc, d.start.id).rot = a; }, 'drag', true);
        }
    };

    // A double click on a layer whose type edits in place (a text) opens it
    // there; true when it did, else the view zooms.
    Editor.prototype.editLayer = function (e) {
        var p = this.toDoc(e.clientX, e.clientY), hit = M.hitLayer(this.doc, p[0], p[1], 4 / this.view.k, layerHit);

        if (!hit || !kind(hit).edit) {
            return false;
        }

        this.select([hit.id]);
        kind(hit).edit.call(this, hit);

        return true;
    };

    // The end of a press; e is the pointer's release. Only a pointerup can
    // make a click: a cancelled pointer, the second finger that starts a
    // pan and a long press (the menu ends it with the press itself) do not,
    // nor the context menu's own press (no event).
    Editor.prototype.endDrag = function (e) {
        var d = this.drag, click;

        if (!d) {
            return;
        }

        if (e && (e.type === 'pointerup')) {
            this.dragAway(e);
        }

        click = !!(e && (e.type === 'pointerup') && d.click);
        this.drag = null;
        this.guides = null;
        this.history.key = null;

        // A selection box ends in its selection; a second finger, which pans
        // the view, gives back the one before it.
        if (d.kind === 'box') {
            this.select((Object.keys(this.pointers).length > 1) ? d.base : this.boxSelection(d));
        } else if (click && d.again && M.groupDeeper(this.doc.layers, this.sel, d.again)) {
            this.select(M.groupDeeper(this.doc.layers, this.sel, d.again));
        } else {
            this.render();
        }

        // With Select a click outside the selected area (Select area's
        // marching ants) deselects it, whatever the click selected.
        if (click && (this.tool === 'select') && this.areaClickOut) {
            this.areaClickOut(d.at);
        }
    };

    // Every layer selected: Ctrl+A, and Select all in the layers list (from
    // a tool that does not select, Select takes over).
    Editor.prototype.selectAll = function () {
        if (Editor.selectTools.indexOf(this.tool) < 0) {
            this.tool = 'select';
        }

        this.select(this.doc.layers.map(function (l) { return l.id; }));
    };

    // What a moved layer snaps to: the canvas's edges and middle, and the
    // edges and middles of the other visible layers.
    Editor.prototype.snapLines = function () {
        var self = this, vr = this.viewRect(), xs = [vr.x, vr.x + vr.w / 2, vr.x + vr.w], ys = [vr.y, vr.y + vr.h / 2, vr.y + vr.h];

        this.doc.layers.forEach(function (l) {
            if (!l.hidden && (self.sel.indexOf(l.id) < 0)) {
                var b = M.bounds([l]);

                xs.push(b.x, b.x + b.w / 2, b.x + b.w);
                ys.push(b.y, b.y + b.h / 2, b.y + b.h);
            }
        });

        return { x: xs, y: ys };
    };

    // The keys of the selection: arrows nudge (Shift: 10), Delete removes,
    // Ctrl+D duplicates, Ctrl+C copies, Ctrl+A selects all. True when used.
    Editor.prototype.layerKey = function (e, mod, k) {
        var ids = this.sel, free = this.selected().filter(function (l) { return !l.locked; });
        var movable = free.filter(function (l) { return !fixed(l); });

        if (Editor.selectTools.indexOf(this.tool) < 0) {
            return false;
        }

        if (mod && (k === 'a' || k === 'A')) {
            this.selectAll();
            return true;
        }

        if (!ids.length) {
            return false;
        }

        if (mod && (k === 'c' || k === 'C')) {
            this.clip = this.selected().map(M.clone);
            return true;
        }

        if (mod && (k === 'd' || k === 'D')) {
            this.addLayers(this.selected(), 10);
            return true;
        }

        // Ctrl+G groups, Ctrl+Shift+G ungroups (Cmd on a Mac).
        if (mod && (k === 'g' || k === 'G')) {
            if (e.shiftKey) {
                this.ungroupLayers();
            } else {
                this.groupLayers();
            }

            return true;
        }

        if (!mod && (k === 'Delete' || k === 'Backspace') && free.length) {
            this.removeLayers();
            return true;
        }

        var dir = { ArrowLeft: 'left', ArrowRight: 'right', ArrowUp: 'up', ArrowDown: 'down' }[k];

        if (!mod && dir && movable.length) {
            this.nudge(dir, e.shiftKey);
            return true;
        }

        return false;
    };

    // The selected layers that move (neither locked nor fixed) nudged by
    // M.nudgeStep(dir, big), from an arrow key or the bar's arrows; nudges
    // in a row are one undo step. True when one moved.
    Editor.prototype.nudge = function (dir, big) {
        var d = M.nudgeStep(dir, big), ids = this.selected().filter(function (l) { return !fixed(l); }).map(function (l) { return l.id; });

        if (!d || !ids.length) {
            return false;
        }

        this.change(function (doc) {
            ids.forEach(function (id) {
                var l = find(doc, id);

                l.x += d[0];
                l.y += d[1];
            });
        }, 'nudge');

        return true;
    };

    // Copies of layers with new ids, moved by offset, on top and selected.
    // Groups among them are copied as new groups (M.groupCopy()); copies
    // made inside a clipping group stay in it, under its mask
    // (M.clipCopyInto()), so they are still clipped. The
    // layers a tile dropped on the stage adds are centred on its drop
    // point: drop, taken at the tile's press (takeTileDrop()) by a tile
    // whose layer comes later, else the drop of the press running now.
    Editor.prototype.addLayers = function (list, offset, drop) {
        var self = this, added = [];

        drop = drop || this.takeTileDrop();

        this.change(function (doc) {
            var copies = M.groupCopy(doc, list), map = {}, into = M.clipCopyInto(doc.layers, list);
            var mask = into.length ? M.clipMaskLayer(doc.layers, into[into.length - 1]) : null;
            var at = mask ? doc.layers.indexOf(mask) : -1;

            copies.forEach(function (l, i) {
                // A copy of an erased or adjusted area keeps its place on the
                // picture.
                l.id = M.newId(doc);
                map[list[i].id] = l.id;
                if (!kind(l).fixed) {
                    l.x += offset;
                    l.y += offset;
                }
                if (at >= 0) {
                    // In the groups it stays in, with their look.
                    l.grp = into.concat(l.grp || []);
                    into.forEach(function (g) {
                        if (list[i].gfx && list[i].gfx[g]) {
                            l.gfx = Object.assign({}, l.gfx || {});
                            l.gfx[g] = M.clone(list[i].gfx[g]);
                        }
                    });
                    doc.layers.splice(at++, 0, l);
                } else {
                    doc.layers.push(l);
                }
                added.push(l.id);
            });
            tileMove(self, copies, drop);
            // A target copied with its follower: the copies hold together.
            M.attachRemap(copies, map);
            doc.layers = M.groupTidy(doc.layers);
        });
        this.select(added);
    };

    // The layers a dropped tile added, moved together so their box is
    // centred on the drop point (dropPlace(): kept inside what the stage
    // shows); an erased or adjusted area keeps its place.
    function tileMove(self, copies, drop) {
        var free = copies.filter(function (l) { return !kind(l).fixed; }), b, p;

        if (!drop || !free.length || !self.dropPlace) {
            return;
        }

        b = M.bounds(free);
        p = self.dropPlace({ at: drop.at, n: 0 }, b.w, b.h);
        free.forEach(function (l) {
            l.x += p.x - b.x;
            l.y += p.y - b.y;
        });
    }

    // The side panel's tiles that add a layer when pressed: Free photos and
    // the site's pictures, stickers, elements and picture frames.
    var DRAG_TILES = '.pgie-stkfile, .pgie-stb, .pgie-elb';
    function tileOf(node) {
        var tile = (node && node.closest) ? node.closest(DRAG_TILES) : null;

        return (tile && !tile.disabled && !tile.classList.contains('pgie-busy')) ? tile : null;
    }

    // The drop point of the dropped tile being pressed now, taken once;
    // null outside that press. A tile whose layer is added once its picture
    // has loaded takes it at its press and hands it to addLayers().
    Editor.prototype.takeTileDrop = function () {
        var drop = this.tileDrop;

        this.tileDrop = null;

        return drop;
    };

    // Such a tile dragged onto the stage adds its layer where it is dropped:
    // the drop presses the tile, and the layer its press adds, at once or
    // once its picture has loaded, is centred on the drop point. The point
    // lives only during that press, so a press that adds nothing (a refusal,
    // a load that fails later) leaves none for another add. Dropped anywhere
    // else it adds nothing. bindDrop() leaves a drag started in the window
    // alone, so the two never meet.
    Editor.prototype.bindTileDrag = function () {
        var self = this, panel = this.panel, stage = this.stage, dragged = null;

        if (!panel || !stage || this.tileDragBound) {
            return;
        }

        this.tileDragBound = true;

        // A tile drawn later (a search's answer) is made draggable as the
        // pointer comes over it.
        panel.addEventListener('pointerover', function (e) {
            var tile = tileOf(e.target);

            if (tile && !tile.draggable) {
                tile.draggable = true;
            }
        });
        panel.addEventListener('dragstart', function (e) {
            var tile = tileOf(e.target), pic = tile ? tile.querySelector('img, svg') : null, r;

            if (!tile || !e.dataTransfer || (self.dropOpen && !self.dropOpen())) {
                return;
            }

            dragged = tile;
            e.dataTransfer.effectAllowed = 'copy';
            e.dataTransfer.setData('text/plain', tile.getAttribute('aria-label') || '');

            if (pic && e.dataTransfer.setDragImage) {
                r = pic.getBoundingClientRect();
                e.dataTransfer.setDragImage(pic, r.width / 2, r.height / 2);
            }
        });
        panel.addEventListener('dragend', function () {
            dragged = null;
        });
        stage.addEventListener('dragover', function (e) {
            if (dragged) {
                e.preventDefault();
                e.dataTransfer.dropEffect = 'copy';
            }
        });
        stage.addEventListener('drop', function (e) {
            var tile = dragged, at;

            if (!tile) {
                return;
            }

            e.preventDefault();
            dragged = null;
            at = self.dropPoint(e);

            if (at && (!self.dropOpen || self.dropOpen())) {
                self.tileDrop = { at: at };

                try {
                    tile.click();
                } finally {
                    self.tileDrop = null;
                }
            }
        });
    };

    Editor.views.push(function () {
        this.bindTileDrag();
    });

    // The selected layers but locked ones deleted; a group left with one
    // layer ends (M.groupTidy()).
    Editor.prototype.removeLayers = function () {
        var ids = this.selected().filter(function (l) { return !l.locked; }).map(function (l) { return l.id; });

        this.change(function (doc) {
            doc.layers = M.groupTidy(doc.layers.filter(function (l) { return ids.indexOf(l.id) < 0; }));
        });
        this.select(this.sel.filter(function (id) { return ids.indexOf(id) < 0; }));
    };

    // Files pasted from the clipboard go through Import one by one in their
    // order, as a drop does (importFile(): a picture, an SVG, a video, a
    // sound, or a notice saying why not); else layers copied with Ctrl+C
    // come back. A text field or an edited text keeps its own paste; a
    // clipboard holding an address of the site takes the item it names
    // (dropAddress()), any other text (a file's path too) fetches nothing.
    Editor.prototype.onPaste = function (e) {
        var data = e.clipboardData, files = [], items, choice, i;

        if (!this.ready || this.saving || this.confirmBox || (e.target.tagName === 'SELECT')
            || M.typesIn({ tag: e.target.tagName, type: e.target.type, editable: e.target.isContentEditable })) {
            return;
        }

        // The list of files where the browser gives it, else the file items.
        if (data && data.files && data.files.length) {
            files = Array.prototype.slice.call(data.files);
        } else {
            items = (data && data.items) || [];

            for (i = 0; i < items.length; i++) {
                if (items[i].kind === 'file') {
                    files.push(items[i].getAsFile());
                }
            }
            files = files.filter(Boolean);
        }

        choice = M.pasteChoice(files, !!(this.clip && this.clip.length));

        // A clipboard holding only an item's address (copied from another
        // tab) goes as a drop of it does (dropAddress()); layers copied with
        // Ctrl+C come back first, as before.
        if ((choice.action === '') && this.dropAddress && this.dropAddress(M.dropAddress(Editor.dropData(data), location.origin), null)) {
            e.preventDefault();
            return;
        }

        if (choice.action === 'files') {
            e.preventDefault();
            this.dropFiles(files, null);
        } else if (choice.action === 'layers') {
            e.preventDefault();
            this.toSelect();
            this.addLayers(this.clip, 10);
        }
    };

    // The Select tool, keeping a crop being drawn.
    Editor.prototype.toSelect = function () {
        if (this.cropping()) {
            this.applyCrop('select');
        } else {
            this.tool = 'select';
        }
    };

    // A picture file's pixels as the canvas keeps them: a promise of
    // { src, w, h }, src a data: address; one larger than 2000 px is kept at
    // that size, one in another type than PNG or JPEG as a PNG. A JPEG stays
    // a JPEG: a photo as a PNG weighs several times as much, and a board of
    // photos was more than a server takes.
    Editor.prototype.readPicture = function (file) {
        return new Promise(function (resolve, reject) {
            var reader = new FileReader();

            reader.onerror = reject;
            reader.onload = function () {
                var img = new Image();

                img.onerror = reject;
                img.onload = function () {
                    var src = String(reader.result), w = img.naturalWidth, h = img.naturalHeight, k = Math.min(1, 2000 / Math.max(w, h));

                    if ((k < 1) || !/^data:image\/(png|jpeg);/.test(src)) {
                        var canvas = document.createElement('canvas');

                        canvas.width = Math.round(w * k);
                        canvas.height = Math.round(h * k);
                        canvas.getContext('2d').drawImage(img, 0, 0, canvas.width, canvas.height);
                        src = canvas.toDataURL(/^data:image\/jpeg;/.test(src) ? 'image/jpeg' : 'image/png', 0.92);
                    }

                    resolve({ src: src, w: w, h: h });
                };
                img.src = String(reader.result);
            };
            reader.readAsDataURL(file);
        });
    };

    // A picture file as a layer in the middle of the canvas, at most 60 % of
    // it (readPicture(); a save keeps it as a file, fileName naming it); a
    // dropped one under the pointer (dropSpot, dropPlace()). An animated
    // one becomes a clip there (clipPicture()). A promise,
    // rejected for a file the browser cannot open as a picture.
    Editor.prototype.addPicture = function (file) {
        var self = this, spot = this.dropSpot;
        var clip = this.clipPicture ? this.clipPicture(file, { k: 0.6, spot: spot }) : Promise.resolve(false);

        return clip.then(function (taken) {
            return taken ? null : self.readPicture(file);
        }).then(function (pic) {
            if (!pic) {
                return;
            }

            var src = pic.src, w = pic.w, h = pic.h;

            return self.picture(src).then(function () {
                var vr = self.viewRect(), fit = Math.min(1, 0.6 * vr.w / w, 0.6 * vr.h / h), lw = w * fit, lh = h * fit;
                var p = spot ? self.dropPlace(spot, lw, lh) : { x: vr.x + (vr.w - lw) / 2, y: vr.y + (vr.h - lh) / 2 };

                self.toSelect();
                self.addLayers([{ type: 'image', src: src, fileName: file.name || '', x: p.x, y: p.y, w: lw, h: lh, rot: 0, opacity: 1 }], 0);
            });
        });
    };

    // The number in a layer's id ("l3" → 3, M.newId()); -1 for an id
    // without one.
    function idNumber(l) {
        var m = /^l(\d+)$/.exec(String(l.id));

        return m ? parseInt(m[1], 10) : -1;
    }

    // The layers list's name: the layer's own name (an agent gives one),
    // else the type's own (a text's words), else its
    // label, numbered when there are more of the type. The number follows
    // the order the layers were added in (their ids), not the stacking
    // order, so arranging a layer moves its row and keeps its name; ids
    // without a number come after, in stacking order.
    Editor.prototype.layerName = function (l) {
        var own = ((typeof l.name === 'string') && l.name) ? l.name : (kind(l).name ? kind(l).name.call(this, l) : ''), layers = this.doc.layers, same;

        if (own) {
            return own;
        }

        same = layers.filter(function (o) { return o.type === l.type; });

        if (same.length < 2) {
            return t('layer_' + l.type);
        }

        same.sort(function (a, b) {
            var na = idNumber(a), nb = idNumber(b);

            if (na < 0 || nb < 0 || na === nb) {
                return (na < 0) - (nb < 0) || layers.indexOf(a) - layers.indexOf(b);
            }

            return na - nb;
        });

        return t('layer_' + l.type) + ' ' + (same.indexOf(l) + 1);
    };

    // The Select tool's panel: the selection's arrange, groups, align and
    // distribute as icon rows, opacity as a slider row, duplicate and
    // delete; then every layer, the top one first.
    Editor.prototype.layersPanel = function (body) {
        var self = this, picked = this.selected(), free = picked.filter(function (l) { return !l.locked; });
        // An icon row whose items may be off: [name, label, fn, off].
        var row = function (label, items) {
            var r = X.iconRow(label, items.map(function (it) { return { icon: it[0], label: it[1], onClick: it[2] }; }));

            items.forEach(function (it, i) { r.children[i].disabled = !!it[3]; });

            return r;
        };

        if (!this.doc.layers.length) {
            body.appendChild(el('p', { class: 'pgie-note', text: t('noLayers') }));
            return;
        }

        if (picked.length) {
            // What changes a layer is for the unlocked ones, as if they alone
            // were selected; a group with a locked member is no group here.
            var take = this.lockPick(picked), ids = take.map(function (l) { return l.id; });
            var arrange = function (how) { self.arrangeLayers(how, ids); };
            var align = function (how) { self.alignLayers(how); };
            var spread = function (axis) { self.spreadLayers(axis); };
            // A picked group's opacity is its own (setOpacity()).
            var gid = M.groupPicked(this.doc.layers, ids), label = gid ? t('groupOpacity') : t('opacity');
            var opacity = Math.round(100 * (gid ? M.groupFx(this.doc.layers, gid).opacity : ((take[0].opacity === undefined) ? 1 : take[0].opacity)));
            var own = kind(take[0]), can = this.groupState(), clip = this.clipMaskState();

            body.classList.add('pgie-parts');

            // Layers of one type get that type's own controls first (a
            // shape's stroke and fill, a text's font). Controls not yet
            // built of parts keep the padded column they were drawn for.
            if (own.panel && take.every(function (l) { return l.type === take[0].type; })) {
                var box = el('div', { class: 'pgie-ownpanel' });

                own.panel.call(self, box, take);
                ownPanelInto(body, box);
            }

            body.appendChild(X.part(t('arrange'), [row(t('arrange'), [
                ['front', t('bringFront'), function () { arrange('top'); }],
                ['forward', t('bringForward'), function () { arrange('up'); }],
                ['backward', t('sendBackward'), function () { arrange('down'); }],
                ['back', t('sendBack'), function () { arrange('bottom'); }]
            ])]));
            body.appendChild(X.part(t('groups'), [row(t('groups'), [
                ['group', t('groupLayers'), function () { self.groupLayers(); }, !can.group],
                ['ungroup', t('ungroupLayers'), function () { self.ungroupLayers(); }, !can.ungroup],
                ['clipMaskMake', t('clipMaskMake'), function () { self.clipMaskMake(); }, !clip.make],
                ['clipMaskRelease', t('clipMaskRelease'), function () { self.clipMaskRelease(); }, !clip.release]
            ])]));
            body.appendChild(X.part(t('align'), [row(t('align'), [
                ['alignleft', t('alignLeft'), function () { align('left'); }, !free.length],
                ['aligncenter', t('alignCenter'), function () { align('center'); }, !free.length],
                ['alignright', t('alignRight'), function () { align('right'); }, !free.length],
                ['aligntop', t('alignTop'), function () { align('top'); }, !free.length],
                ['alignmiddle', t('alignMiddle'), function () { align('middle'); }, !free.length],
                ['alignbottom', t('alignBottom'), function () { align('bottom'); }, !free.length]
            ]), row(t('distributeX') + ', ' + t('distributeY'), [
                ['distx', t('distributeX'), function () { spread('x'); }, free.length < 3],
                ['disty', t('distributeY'), function () { spread('y'); }, free.length < 3]
            ])]));
            body.appendChild(X.part(null, [X.slideRow({ label: label, min: 0, max: 100, step: 1, value: opacity, unit: '%',
                input: function (n) { self.setOpacity(take, n / 100); },
                // Letting go ends the undo step: the next drag is one of its own.
                change: function () { self.history.key = null; } })].concat(this.blendHere() ? [this.blendRow(take, gid)] : [])));

            if (this.layersTexturePart && this.textureHere()) {
                body.appendChild(this.layersTexturePart(take));
            }
            body.appendChild(X.part(null, [row(t('duplicate') + ', ' + t('delete'), [
                ['duplicate', t('duplicate'), function () { self.addLayers(self.selected(), 10); }],
                ['trash', t('delete'), function () { self.removeLayers(); }, !free.length]
            ])]));

            // The list is the rail's Layers button's, and Select's with
            // nothing selected: the selection's own panel ends here.
            return;
        }

        this.layerList(body);
    };

    // A type's own controls in the Select panel: built of parts (an Adjust
    // inside layer), they join the panel's parts; otherwise they stay in
    // their padded column, a part of its own.
    function ownPanelInto(body, box) {
        var kids = Array.prototype.slice.call(box.children);

        if (!kids.length) {
            return;
        }

        if (kids.every(function (n) { return /(^|\s)pgie-(part|tabline)(\s|$)/.test(n.className); })) {
            kids.forEach(function (n) { body.appendChild(n); });
        } else {
            body.appendChild(box);
        }
    }

    // The selected layers moved in the stack: 'top', 'up', 'down', 'bottom'
    // (the panel's Arrange, the context menu's Order). A group moves whole,
    // a layer in a group inside it (M.groupReorder()). ids: only these.
    Editor.prototype.arrangeLayers = function (how, ids) {
        ids = ids || this.sel;

        this.change(function (doc) { doc.layers = M.groupReorder(doc.layers, ids, how); });
    };

    // Whether Group and Ungroup can work on the selection.
    Editor.prototype.groupState = function () {
        return M.groupCan(this.doc.layers, this.sel);
    };

    // The selection made one group (Ctrl+G, the panel, the context menu),
    // picked; one undo step.
    Editor.prototype.groupLayers = function () {
        var ids = this.sel.slice(), gid = M.groupNewId(this.doc), made = M.groupMake(this.doc.layers, ids, gid);

        if (!made) {
            return false;
        }

        this.change(function (doc) { doc.layers = M.groupMake(doc.layers, ids, gid); });
        this.select(M.groupMembers(this.doc.layers, gid));

        return true;
    };

    // The group the selection picks taken apart (Ctrl+Shift+G); its layers
    // stay picked and where they are. One undo step.
    Editor.prototype.ungroupLayers = function () {
        var gid = M.groupOfSelection(this.doc.layers, this.sel);

        if (!gid) {
            return false;
        }

        this.change(function (doc) { doc.layers = M.groupBreak(doc.layers, gid); });
        this.render();

        return true;
    };

    // Whether Make and Release clipping mask work on the selection.
    Editor.prototype.clipMaskState = function () {
        return M.clipCan(this.doc.layers, this.sel);
    };

    // Make clipping mask: the selection's topmost layer clips the others
    // (M.clipMake()); the new group stays picked. One undo step.
    Editor.prototype.clipMaskMake = function () {
        var ids = this.sel.slice(), gid = M.groupNewId(this.doc);

        if (!M.clipMake(this.doc.layers, ids, gid)) {
            return false;
        }

        this.change(function (doc) { doc.layers = M.clipMake(doc.layers, ids, gid); });
        this.select(M.groupMembers(this.doc.layers, gid));

        return true;
    };

    // Release clipping mask: the clipping group the selection lies in taken
    // apart, the mask drawn again; the layers stay picked and in place.
    Editor.prototype.clipMaskRelease = function () {
        var gid = M.clipOfSelection(this.doc.layers, this.sel);

        if (!gid) {
            return false;
        }

        this.change(function (doc) { doc.layers = M.clipRelease(doc.layers, gid); });
        this.render();

        return true;
    };

    // What the one picked layer may be attached to (M.attachTargets()):
    // [] for a group, several layers, a locked or a fixed one.
    Editor.prototype.attachOffer = function () {
        var picked = this.selected();

        return ((picked.length === 1) && !fixed(picked[0])) ? M.attachTargets(this.doc.layers, picked[0].id) : [];
    };

    // A target's name as the layers list gives it: a layer's, or "Group n".
    Editor.prototype.attachLabel = function (att) {
        var gid = (String(att).indexOf('group:') === 0) ? String(att).slice(6) : '', l = gid ? null : find(this.doc, att);

        if (gid) {
            return t('groupName').replace('{n}', String(M.groupNumber(gid) || ''));
        }

        return l ? this.layerName(l) : '';
    };

    // Layer id attached to att (the menu's Attach to, the Path tab), or
    // let go where it stands with att ''. One undo step; false when
    // refused (a circle, a gone target) or nothing changes.
    Editor.prototype.attachLayer = function (id, att) {
        var l = find(this.doc, id), next = l ? M.attachSet(this.doc.layers, id, att) : null;

        if (!next || (M.attachOf(l) === (att || ''))) {
            return false;
        }

        this.change(function (doc) { doc.layers = M.attachSet(doc.layers, id, att); });

        return true;
    };

    // The selected layers the Select tool may move lined up on how ('left'
    // … 'bottom'): on their joint box when two or more are selected, else on
    // the canvas.
    Editor.prototype.alignLayers = function (how) {
        var picked = this.selected(), free = picked.filter(function (l) { return !fixed(l); });
        var target = (picked.length > 1) ? M.bounds(free) : this.viewRect();

        if (free.length) {
            this.moveLayers(free, M.align(free.map(function (l) { return M.bounds([l]); }), how, target));
        }
    };

    // The selected layers the Select tool may move spaced evenly along axis
    // 'x' or 'y'.
    Editor.prototype.spreadLayers = function (axis) {
        var free = this.selected().filter(function (l) { return !fixed(l); });

        if (free.length >= 3) {
            this.moveLayers(free, M.distribute(free.map(function (l) { return M.bounds([l]); }), axis));
        }
    };

    // Layers list moved by moves[i] ([dx, dy]), one undo step.
    Editor.prototype.moveLayers = function (list, moves) {
        this.change(function (doc) {
            list.forEach(function (o, i) {
                var l = find(doc, o.id);

                l.x += moves[i][0];
                l.y += moves[i][1];
            });
        });
    };

    // The icon beside a layer's name in the list, by its type.
    var LAYER_ICONS = {
        image: 'image', text: 'text', sticker: 'sticker', glyph: 'sticker', redact: 'redact', path: 'vector', svg: 'vector',
        pen: 'pen', rect: 'rect', ellipse: 'ellipse', arrow: 'arrow', line: 'line'
    };

    // Every layer, the top one first, with show and hide and lock; a press
    // on a name selects it (Shift adds). Select's panel with nothing
    // selected and the rail's Layers button show it, a part of the panel:
    // Select all is its head's action.
    Editor.prototype.layerList = function (body) {
        var self = this;

        body.classList.add('pgie-parts');

        if (!this.doc.layers.length) {
            body.appendChild(X.part(t('layers'), [el('p', { class: 'pgie-note', text: t('noLayers') })]));
            return;
        }

        var list = el('ul', { class: 'pgie-layerlist', 'aria-label': t('layers') });
        // Two layers or more: Select all, for a touch screen without Shift
        // or Ctrl+A.
        var all = (this.doc.layers.length > 1) ? el('button', { type: 'button', class: 'pgie-link pgie-selall', text: t('selectAll'), onclick: function () { self.selectAll(); } }) : null;

        // A row per layer and per group (M.groupRows()), the top first. A
        // group the selection lies inside is open, so its picked row shows.
        var open = Object.assign({}, this.groupsOpen);

        this.selected().forEach(function (l) {
            M.groupPath(l).forEach(function (g) {
                if ((self.groupsOpen[g] !== false) && M.groupMembers(self.doc.layers, g).some(function (id) { return self.sel.indexOf(id) < 0; })) {
                    open[g] = true;
                }
            });
        });

        M.groupRows(this.doc.layers, open).forEach(function (r) {
            list.appendChild(r.group ? self.groupRow(r) : self.layerRow(find(self.doc, r.id), r.depth, r.mask));
        });

        body.appendChild(X.part(t('layers'), [list], all));
    };

    // A row's show/hide or lock button for the layers ids: on when every
    // one has the flag; a press sets or clears it on all, one undo step.
    Editor.prototype.flagButton = function (ids, key, labels, icons) {
        var self = this, all = ids.every(function (id) { return !!(find(self.doc, id) || {})[key]; });

        return button('pgie-ibtn sm', all ? labels[1] : labels[0], all ? icons[1] : icons[0], function () {
            self.change(function (doc) {
                ids.forEach(function (id) { find(doc, id)[key] = !all; });
            });
        });
    };

    // The name of a layer's icon in its row.
    Editor.prototype.layerIcon = function (l) {
        return LAYER_ICONS[l.type] || 'draw';
    };

    // A layer's row, indented by its depth in the groups: a press on its
    // name selects it alone (Shift adds or takes it out). mask: a clipping
    // mask, marked after its name.
    Editor.prototype.layerRow = function (l, depth, mask) {
        var self = this, on = (this.sel.indexOf(l.id) >= 0);
        var li = el('li', { class: 'pgie-lrow' + (on ? ' on' : '') + (l.hidden ? ' off' : '') }, [
            el('button', { type: 'button', class: 'pgie-lname', 'aria-pressed': on ? 'true' : 'false', onclick: function (e) {
                // The tool stays: one that does not select shows the
                // handles while Ctrl or Cmd is held.
                self.select(e.shiftKey ? ((on ? self.sel.filter(function (id) { return id !== l.id; }) : self.sel.concat([l.id]))) : [l.id]);
            } }, [X.icon(self.layerIcon(l)), el('span', { text: self.layerName(l) })].concat(mask ? [this.clipMaskMark()] : [], this.followMark(l))),
            this.flagButton([l.id], 'hidden', [t('hide'), t('show')], ['eye', 'eyeoff']),
            this.flagButton([l.id], 'locked', [t('lock'), t('unlock')], ['unlock', 'lock'])
        ]);

        li.style.setProperty('--pgie-depth', String(depth));

        return li;
    };

    // A clipping mask's mark after its name: the mask icon, its words as
    // the title, so a long name keeps its room.
    Editor.prototype.clipMaskMark = function () {
        return el('span', { class: 'pgie-lfollow', role: 'img', title: t('clipMaskMark'), 'aria-label': t('clipMaskMark') }, [X.icon('clipMaskMake')]);
    };

    // A follower's mark after its name: a link and its target's name
    // (attachLabel()); none for a layer not attached or a gone target.
    Editor.prototype.followMark = function (l) {
        var name = M.attachOf(l) ? this.attachLabel(M.attachOf(l)) : '';

        if (!name) {
            return [];
        }

        return [el('span', { class: 'pgie-lfollow', title: t('attachedTo').replace('{name}', function () { return name; }) }, [X.icon('link'), el('span', { text: name })])];
    };

    // A group's row: a button opening it to its members, its name picking
    // them all (Shift adds them), show/hide and lock for all of them.
    Editor.prototype.groupRow = function (r) {
        var self = this, ids = M.groupMembers(this.doc.layers, r.group);
        var on = ids.every(function (id) { return self.sel.indexOf(id) >= 0; });
        var hidden = ids.every(function (id) { return !!(find(self.doc, id) || {}).hidden; });
        var name = t('groupName').replace('{n}', String(M.groupNumber(r.group) || ''));
        var toggle = button('pgie-ibtn sm pgie-gtoggle', r.open ? t('groupClose') : t('groupOpen'), 'chev', function () {
            self.groupsOpen[r.group] = !r.open;
            self.renderPanel();
        });
        var li;

        toggle.setAttribute('aria-expanded', r.open ? 'true' : 'false');
        li = el('li', { class: 'pgie-lrow pgie-grow' + (on ? ' on' : '') + (hidden ? ' off' : '') + (r.open ? ' open' : '') }, [
            toggle,
            el('button', { type: 'button', class: 'pgie-lname', 'aria-pressed': on ? 'true' : 'false', onclick: function (e) {
                var rest = self.sel.filter(function (id) { return ids.indexOf(id) < 0; });

                self.select(e.shiftKey ? (on ? rest : rest.concat(ids)) : ids);
            } }, [X.icon(r.clip ? 'clipMaskMake' : 'group'), el('span', { text: name + ' (' + r.count + ')' })]),
            this.flagButton(ids, 'hidden', [t('hide'), t('show')], ['eye', 'eyeoff']),
            this.flagButton(ids, 'locked', [t('lock'), t('unlock')], ['unlock', 'lock'])
        ]);
        li.style.setProperty('--pgie-depth', String(r.depth));

        return li;
    };

    // The layers over a picture, drawn at its output size into a clear PNG
    // the server lays over the pixels it makes with plain alpha; null
    // without layers or extra. extra(g, box, w, h) paints over them (the
    // frame). With the base a save fetched (premixReady()) a blend is
    // premixed into it (premix()); without one every layer is normal.
    Editor.prototype.drawOverlay = function (extra) {
        if (!extra && !this.doc.layers.some(function (l) { return !l.hidden; })) {
            return null;
        }

        var out = M.saveSize(this.doc), box = M.saveBox(this.doc), canvas = document.createElement('canvas'), g;

        canvas.width = out.w;
        canvas.height = out.h;
        g = canvas.getContext('2d');
        this.paintLayers(g, box, out.w, out.h, null, true);

        if (extra) {
            extra.call(this, g, box, out.w, out.h);
        }

        if (this.premixBase && M.premixNeeded(this.doc)) {
            this.premix(canvas, box, extra);
        }

        return canvas.toDataURL('image/png');
    };

    // Before a photo's save whose layers blend (M.premixNeeded()): the
    // base as the server draws it without layers, for this document's
    // recipe, as a PNG (fetchBase(), the render part) in this.premixBase;
    // a promise, rejected when the fetch fails. Fetched for every such
    // save, so a turned or cropped picture never meets an older base.
    Editor.prototype.premixReady = function () {
        var self = this;

        this.premixBase = null;

        if (!this.blendHere() || !M.premixNeeded(this.doc) || !this.fetchBase) {
            return Promise.resolve();
        }

        return this.fetchBase(true, t('saveError')).then(function (img) {
            self.premixBase = img;
        });
    };

    // Rows a premix works at a time (M.premixRows()).
    var PREMIX_ROWS = 256;

    // The overlay n (the layers drawn plain) premixed in place: the base
    // as the server lays it (premixBaseOn()) and that base with the layers
    // in their modes (and extra) are drawn on canvases of n's size, and
    // each pixel takes the colour that, laid on the base with plain alpha,
    // gives the blended one (M.premixPixel()).
    Editor.prototype.premix = function (n, box, extra) {
        var w = n.width, h = n.height, base = document.createElement('canvas'), full = document.createElement('canvas');
        var gb, gf, gn = n.getContext('2d'), strip = null;

        base.width = full.width = w;
        base.height = full.height = h;
        gb = base.getContext('2d');
        gf = full.getContext('2d');
        this.premixBaseOn(gb);
        this.premixBaseOn(gf);
        this.paintLayers(gf, box, w, h);

        if (extra) {
            extra.call(this, gf, box, w, h);
        }

        M.premixRows(function (y0, y1) {
            strip = gn.getImageData(0, y0, w, y1 - y0);

            return { base: gb.getImageData(0, y0, w, y1 - y0).data, plain: strip.data, full: gf.getImageData(0, y0, w, y1 - y0).data };
        }, function (y0) {
            gn.putImageData(strip, 0, y0);
        }, h, PREMIX_ROWS);

        base.width = base.height = full.width = full.height = 0;
    };

    // The base the server draws without layers (this.premixBase, at the
    // output size) on g as a save lays it: on a grown canvas the fill, then
    // the picture at its place (M.saveLayout(), the server's extend step).
    Editor.prototype.premixBaseOn = function (g) {
        var layout = M.saveLayout(this.doc), size = M.outputSize(this.doc);

        if (!layout) {
            g.drawImage(this.premixBase, 0, 0, size.w, size.h);
            return;
        }

        if (layout.fill !== 'transparent') {
            g.fillStyle = layout.fill;
            g.fillRect(0, 0, layout.w, layout.h);
        }

        g.drawImage(this.premixBase, layout.x, layout.y, layout.pw || size.w, layout.ph || size.h);
    };

    // Each visible layer onto g, the box of the rotated space drawn at w x h:
    // its type paints it in rotated-space units, its opacity set. With a
    // time (ms) each layer is painted as it moves then (paintMoving(), the
    // render part); without one, at rest. Where blendHere() a blended
    // layer or group is painted on a canvas of its own and put on g in its
    // mode (M.blendTree()), as the stage's mix-blend-mode mixes it. plain:
    // every layer normal (a premixed overlay's alpha, a photo whose save
    // cannot keep a blend: blendHere()). Glass (the glass part) blurs what
    // g holds so far into its shape; in a premixed overlay's alpha it is
    // its shape opaque, so the premix gives the blurred pixels.
    Editor.prototype.paintLayers = function (g, box, w, h, time, plain) {
        var self = this, sx = w / box.w, sy = h / box.h, timed = (time !== undefined) && (time !== null) && !!this.paintMoving, textured;
        var glassy = !!this.glassPaint && this.glassHere(), glassMode = !plain ? 'full' : (this.premixBase ? 'cut' : '');

        plain = !!plain || !this.blendHere();
        textured = !plain && !!this.texturedPaint && this.textureHere();

        // Each with its groups' opacity on its own (M.groupLook()).
        // A clipping mask is not painted; the layers it clips are painted
        // inside it (clipPaint()). A textured layer is painted on a canvas
        // of its own whose pixels cut its texture (texturedPaint()); plain,
        // the texture is left out as a blend is.
        // below() is what glass on a canvas of its own blurs (blendPaint()).
        // A layer fading at time is painted whole on a canvas of its own and
        // laid on once at that opacity (alone: this is that canvas), so its
        // shadow does not show through it; a wipe cuts all it paints, the
        // shadow too, and a shadow and a texture move and grow with it, as
        // the stage's group does (motionGroup()).
        var one = function (to, o, below, alone) {
            var type = kind(o), l = M.groupLook(o), at = null, masks, paint, draw, tx, sh, clipped, gl;

            if (l.hidden || !type.paint || M.clipIsMask(o)) {
                return;
            }

            if (timed) {
                at = self.movingAt(l, time);

                if (at && (at.st.opacity <= 0)) {
                    return;
                }

                if (at && (at.st.opacity < 1) && !alone) {
                    blendPaint(to, 'source-over', function (c, under) { one(c, o, under, true); }, below, at.st.opacity);
                    return;
                }
            }

            masks = M.clipMasks(self.doc.layers, o);
            // as: another layer painted the same way (glass's cut shape).
            paint = function (c, as) {
                // The picture of a layer being drawn on holds its opacity
                // (drawCut()).
                var cut = timed && self.frameCuts && self.frameCuts[l.id];

                if ((c.globalAlpha < 1) && partsOf(l) && !(cut && cut.own)) {
                    blendPaint(c, 'source-over', function (cc) {
                        cc.setTransform(c.getTransform());
                        paint(cc, as);
                    }, null, c.globalAlpha);
                } else if (timed) {
                    self.paintMoving(c, as || l, time, type);
                } else {
                    type.paint.call(self, c, as || l);
                }
            };
            to.save();
            to.setTransform(sx, 0, 0, sy, -box.x * sx, -box.y * sy);

            if (at && at.wipe) {
                to.transform.apply(to, at.m);
                to.beginPath();
                to.rect(at.wipe.x, at.wipe.y, at.wipe.w, at.wipe.h);
                to.clip();
                to.setTransform(sx, 0, 0, sy, -box.x * sx, -box.y * sy);
            }

            to.globalAlpha = (l.opacity === undefined) ? 1 : l.opacity;
            draw = function (c, as) {
                if (masks.length) {
                    self.clipPaint(c, masks, function (cc) { paint(cc, as); }, (timed && (o.type !== 'redact')) ? time : null);
                } else {
                    paint(c, as);
                }
            };
            gl = (glassy && glassMode) ? M.glassOf(o) : null;

            if (gl) {
                self.glassPaint(to, gl, glassMode, timed ? null : l, function (c) { draw(c, M.glassCut(l)); }, below ? below() : null);
            }
            sh = self.layerShadow ? self.layerShadow(o) : null;

            // A shadow a type does not draw itself (the shadow part): the
            // layer, clipped, painted over its shadow, as the stage's
            // filter around its node.
            if (sh) {
                sh = at ? M.shadowScale(sh, at.st.scale) : sh;
                clipped = draw;
                draw = function (c) { self.shadowPaint(c, sh, clipped); };
            }
            tx = textured ? M.textureNorm(o.texture) : null;

            if (tx) {
                self.texturedPaint(to, tx, box, draw, at ? at.m : null);
            } else {
                draw(to);
            }

            to.restore();
        };
        var walk = function (to, items, below) {
            items.forEach(function (it) {
                var mode = plain ? '' : (it.layer ? M.blendOf(it.layer) : it.blend);

                if (!mode) {
                    one(to, it.layer, below);
                    return;
                }

                blendPaint(to, mode, function (c, under) {
                    if (it.layer) {
                        one(c, it.layer, under);
                    } else {
                        walk(c, it.kids, under);
                    }
                }, below);
            });
        };

        walk(g, plain ? this.doc.layers.map(function (l) { return { layer: l }; }) : M.blendTree(this.doc.layers));
    };

    // Whether layer l's painter lays several parts on each other (a fill and
    // its line, an arrow and its head, a sticker's tick): see-through they
    // are painted opaque together and laid on once, as the stage's group is.
    // A picture is one part; a text sees to it itself, and so does a layer
    // that casts its own shadow, which falls from the see-through drawing.
    function partsOf(l) {
        return (['image', 'text'].indexOf(l.type) < 0) && !((l.shadow || {}).color && ((l.type === 'path') || (M.DRAW_KINDS.indexOf(l.type) >= 0)));
    }

    // draw(c) painted on a clear canvas the size of g's, then put on g in
    // mode: the layer or group mixes with what lies under it as one. draw's
    // second argument, under(), answers a new canvas of everything beneath
    // at that moment, c so far mixed in, for a glass layer to blur; below()
    // is the same of g, when g is such a canvas itself. alpha: the opacity
    // it is put on with, 1 without it.
    function blendPaint(g, mode, draw, below, alpha) {
        var c = document.createElement('canvas');
        var put = function (to) {
            to.save();
            to.setTransform(1, 0, 0, 1, 0, 0);
            to.globalAlpha = (alpha === undefined) ? 1 : alpha;
            to.globalCompositeOperation = mode;
            to.drawImage(c, 0, 0);
            to.restore();
        };

        c.width = g.canvas.width;
        c.height = g.canvas.height;
        draw(c.getContext('2d'), function () {
            var all = below ? below() : document.createElement('canvas');

            if (!below) {
                all.width = c.width;
                all.height = c.height;
                all.getContext('2d').drawImage(g.canvas, 0, 0);
            }

            put(all.getContext('2d'));

            return all;
        });
        put(g);
    }

    // What the visible layers need for painting (pictures, fonts), loaded.
    Editor.prototype.layersReady = function () {
        var self = this;

        return Promise.all(this.doc.layers.map(function (l) {
            return (!l.hidden && kind(l).ready) ? kind(l).ready.call(self, l) : null;
        }));
    };

    Editor.layerTypes.image = {
        node: pictureNode,
        paint: picturePaint,
        ratio: true,
        ready: function (l) { return this.picture(l.src); }
    };
    Editor.selectTools.push('select');
    Editor.panels.select = Editor.prototype.layersPanel;
    Editor.hints.select = 'hintSelect';
    Editor.pointers.select = { down: Editor.prototype.startDrag, move: Editor.prototype.moveDrag, up: Editor.prototype.endDrag, double: Editor.prototype.editLayer };
    Editor.keys.push(Editor.prototype.layerKey);

    // The rail's Layers button: the list from any tool; a second press,
    // another tool or Escape closes it. A crop being drawn is kept first,
    // as leaving the tool keeps it.
    Editor.prototype.toggleLayers = function (open) {
        var show = (open === undefined) ? !this.layersOpen : !!open;

        if (show && this.cropping()) {
            this.applyCrop();
        }

        this.layersOpen = show;
        this.sheetOpen = show || (this.tool !== 'select') || (this.sel.length > 0);
        this.render();
    };

    Editor.inits.push(function () {
        this.layersOpen = false;
        this.groupsOpen = {};
        // The drop of a panel tile while its press runs ({ at }), and
        // whether the panel's drag listeners are on.
        this.tileDrop = null;
        this.tileDragBound = false;
    });

    Editor.escapes.unshift(function () {
        if (!this.layersOpen) {
            return false;
        }

        this.toggleLayers(false);

        return true;
    });
    Editor.views.push(Editor.prototype.renderLayers, Editor.prototype.renderSelection);
}(window.PgImageEditor.parts));
