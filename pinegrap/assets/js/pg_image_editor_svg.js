/**
 * Pinegrap - Enterprise Website Platform
 *
 * Image editor: SVG files. Opening one gives a transparent artboard of its
 * size with one layer per drawing element (path, rect, circle, ellipse,
 * line, polyline, polygon, text, g, image); definitions (gradients,
 * patterns, clip paths, styles) are kept for the file; anything else is a
 * locked layer kept as written. A save writes SVG again: every layer as the
 * stage draws it, pictures embedded, fonts by name. The server passes it
 * through pg_svg_sanitize() before it touches the disk.
 *
 * Import in the top bar brings an SVG file into any document as one layer
 * (its ids made unique), which Break apart turns into a layer per element
 * and Take the words out into text layers over the drawing.
 * An SVG layer paints on a save's canvas as a picture of its own markup.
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

    var Editor = X.Editor, M = X.M, SVGNS = X.SVGNS, t = X.t, el = X.el, section = X.section, swatches = X.swatches;

    // Elements that become editable layers; definitions kept for the file.
    var EDITABLE = ['path', 'rect', 'circle', 'ellipse', 'line', 'polyline', 'polygon', 'text', 'g', 'image'];
    var PAINTED = ['path', 'rect', 'circle', 'ellipse', 'line', 'polyline', 'polygon', 'text', 'g'];
    var DEFS = ['defs', 'style', 'linearGradient', 'radialGradient', 'pattern', 'clipPath', 'mask', 'marker', 'filter', 'symbol'];
    var SKIP = ['title', 'desc', 'metadata'];

    // Parsed markup by its text: one parse per change, not per redraw.
    var parsed = {};

    function serialize(node) {
        return new XMLSerializer().serializeToString(node);
    }

    function attributesOf(node) {
        var out = {};

        Array.prototype.forEach.call(node.attributes, function (a) { out[a.name] = a.value; });

        return out;
    }

    // The text of the style sheets in a parsed drawing or definitions.
    function sheetsOf(node) {
        return node ? Array.prototype.map.call(node.querySelectorAll('style'), function (n) { return n.textContent; }).join('\n') : '';
    }

    // The look a parsed drawing's root gives it (M.svgRootLook()).
    function rootLook(root) {
        return M.svgRootLook(attributesOf(root), sheetsOf(root));
    }

    // Which attribute says that an element's own lengths, or its content's,
    // are shares of what it is used on.
    var OWN_UNITS = { linearGradient: 'gradientUnits', radialGradient: 'gradientUnits', pattern: 'patternUnits', mask: 'maskUnits', filter: 'filterUnits' };
    var CONTENT_UNITS = { clipPath: 'clipPathUnits', mask: 'maskContentUnits', pattern: 'patternContentUnits', filter: 'primitiveUnits' };

    // The lengths below a drawing's node as plain numbers of its space (view:
    // the width and height percentages are of, null inside what is measured
    // by a box of its own): moved into a layer, a percentage would be of
    // another size than the file's. ws_canvas_svg_resolve() on the server.
    function resolveUnits(node, view) {
        var whole = view ? [view[0], view[1], Math.sqrt((view[0] * view[0] + view[1] * view[1]) / 2)] : [null, null, null];

        Array.prototype.forEach.call(node.children, function (child) {
            var name = child.localName, inner = view;
            var shares = !!OWN_UNITS[name] && (child.getAttribute(OWN_UNITS[name]) !== 'userSpaceOnUse');

            Object.keys(M.SVG_LENGTHS).concat('font-size').forEach(function (a) {
                if (child.hasAttribute(a)) {
                    child.setAttribute(a, M.svgPlain(child.getAttribute(a), (shares || (a === 'font-size')) ? null : whole[M.SVG_LENGTHS[a]]));
                }
            });

            if (child.hasAttribute('style')) {
                child.setAttribute('style', child.getAttribute('style').replace(/((?:^|;)\s*(font-size|stroke-width|stroke-dashoffset)\s*:\s*)([^;!]*[^;!\s])/gi, function (all, before, a, value) {
                    var size = M.svgPlain(value, (a.toLowerCase() === 'font-size') ? null : whole[2]);

                    return before + size + ((size !== value) ? 'px' : '');
                }));
            }

            if (['svg', 'symbol', 'marker', 'pattern'].indexOf(name) >= 0) {
                var vb = M.svgNumbers(child.getAttribute('viewBox'));

                if ((vb.length === 4) && (vb[2] > 0) && (vb[3] > 0)) {
                    inner = [vb[2], vb[3]];
                } else if (name === 'svg') {
                    inner = view && [M.svgLength(child.getAttribute('width')) || view[0], M.svgLength(child.getAttribute('height')) || view[1]];
                } else if (name !== 'pattern') {
                    inner = null;
                }
            }

            if (CONTENT_UNITS[name] && (child.getAttribute(CONTENT_UNITS[name]) === 'objectBoundingBox')) {
                inner = null;
            }

            resolveUnits(child, inner);
        });
    }

    // A layer's markup as an element of this page, ready to be placed.
    function markupNode(markup) {
        if (!parsed[markup]) {
            var doc = new DOMParser().parseFromString('<svg xmlns="' + SVGNS + '" xmlns:xlink="http://www.w3.org/1999/xlink">' + markup + '</svg>', 'image/svg+xml');

            parsed[markup] = doc.documentElement.firstElementChild;
        }

        return parsed[markup] ? document.importNode(parsed[markup], true) : null;
    }

    // ---- opening ----

    // The blend mode a top element (in the page) mixes with the drawing in,
    // taken off it as the layer's own where the canvas has that mode ('' and
    // left on it otherwise): a layer is painted as a picture, which mixes
    // with what lies under it only by the layer's blend.
    function takeBlend(node) {
        var mode = window.getComputedStyle(node).mixBlendMode;

        if (M.BLEND_MODES.indexOf(mode) < 0) {
            return '';
        }

        node.removeAttribute('mix-blend-mode');
        node.style.removeProperty('mix-blend-mode');

        // Still given by a style rule.
        if (window.getComputedStyle(node).mixBlendMode !== 'normal') {
            node.style.setProperty('mix-blend-mode', 'normal');
        }

        if (!node.getAttribute('style')) {
            node.removeAttribute('style');
        }

        return mode;
    }

    // The layers of an SVG's text: its artboard size, its definitions as one
    // <defs> string, and a layer per drawing element; null when it does not
    // parse as an SVG.
    Editor.prototype.svgLayers = function (text) {
        var doc = new DOMParser().parseFromString(String(text || ''), 'image/svg+xml'), root = doc.documentElement;

        if (!root || (root.localName !== 'svg') || doc.getElementsByTagName('parsererror').length) {
            return null;
        }

        var size = M.svgRoot(root.getAttribute('width'), root.getAttribute('height'), root.getAttribute('viewBox'), root.getAttribute('preserveAspectRatio'));

        resolveUnits(root, size.view);

        var look = rootLook(root), opacity = M.svgOpacity(look.opacity);
        var probe = document.createElementNS(SVGNS, 'svg'), defs = [], items = [], layers = [], out = { w: size.w, h: size.h, id: root.getAttribute('id') || '', defs: '', layers: layers };

        // Measured in the page (getBBox), out of sight, under the root's id
        // so the file's scoped style sheet applies.
        probe.setAttribute('style', 'position:absolute;left:-10000px;top:0;width:10px;height:10px;visibility:hidden');

        if (out.id) {
            probe.setAttribute('id', out.id);
        }
        document.body.appendChild(probe);

        Array.prototype.forEach.call(root.children, function (child) {
            var name = child.localName;

            if (SKIP.indexOf(name) >= 0) {
                return;
            }

            if (DEFS.indexOf(name) >= 0) {
                defs.push(name === 'defs' ? Array.prototype.map.call(child.children, serialize).join('') : serialize(child));
                return;
            }

            // A save's motion group gives back its one element, the group's
            // transform before the element's own.
            if (M.svgMotionGroup(name, child.getAttribute('class'), Array.prototype.map.call(child.attributes, function (a) { return a.name; }), child.children.length)) {
                var inner = child.children[0], moved = ((child.getAttribute('transform') || '') + ' ' + (inner.getAttribute('transform') || '')).trim();

                if (moved) {
                    inner.setAttribute('transform', moved);
                }

                child = inner;
                name = child.localName;

                if ((SKIP.indexOf(name) >= 0) || (DEFS.indexOf(name) >= 0)) {
                    return;
                }
            }

            var node = document.importNode(child, true), own = M.svgTransform(node.getAttribute('transform'));

            M.SVG_INHERITED.forEach(function (a) {
                if ((look[a] !== undefined) && !node.hasAttribute(a)) {
                    node.setAttribute(a, look[a]);
                }
            });

            node.removeAttribute('transform');

            // A drawing inside the drawing gives its box without its own
            // place and view box: a group around it is measured as drawn.
            if (name === 'svg') {
                var around = document.createElementNS(SVGNS, 'g');

                around.appendChild(node);
                node = around;
            }

            items.push({ name: name, node: node, own: own, editable: EDITABLE.indexOf(name) >= 0 });
        });

        out.defs = defs.length ? '<defs>' + defs.join('') + '</defs>' : '';
        probe.appendChild(markupNode(out.defs || '<defs/>'));

        items.forEach(function (item) {
            var node = item.node, m = M.mul(size.m, item.own), vb = null, box = null, wrap = null, blend;

            probe.appendChild(node);
            blend = takeBlend(node);

            try {
                var b = node.getBBox();

                vb = M.svgOwnBox({ x: b.x, y: b.y, w: b.width, h: b.height });
                box = M.svgPlace(vb, m);
            } catch (err) {
                // Not drawn (display: none): measured as nothing below.
            }

            // A skewed element keeps its own transform inside a group, which
            // the box then moves.
            if (vb && !box) {
                wrap = document.createElementNS(SVGNS, 'g');
                node.setAttribute('transform', M.svgMatrixText(item.own));
                probe.appendChild(wrap);
                wrap.appendChild(node);

                var gb = wrap.getBBox();

                vb = M.svgOwnBox({ x: gb.x, y: gb.y, w: gb.width, h: gb.height });
                box = M.svgPlace(vb, size.m);
            }

            if (!box) {
                vb = { x: 0, y: 0, w: 1, h: 1 };
                box = { x: 0, y: 0, w: 1, h: 1, rot: 0 };
            }

            var l = Object.assign({ id: 'l' + layers.length, type: 'svg', kind: item.editable ? item.name : 'kept', markup: serialize(wrap || node), vb: vb }, box);

            if (blend) {
                l.blend = blend;
            }

            if (opacity < 1) {
                l.opacity = opacity;
            }

            if (!item.editable) {
                l.locked = true;
            }

            layers.push(l);
        });

        document.body.removeChild(probe);

        return out;
    };

    // The open answer of an SVG file: the artboard and its layers instead of
    // a picture; the canvas tools, as on a new image.
    var openFile = Editor.prototype.openFile;

    Editor.prototype.openFile = function (r) {
        if (typeof r.svg !== 'string') {
            openFile.call(this, r);
            return;
        }

        var got = this.svgLayers(r.svg), fileId = this.doc.source ? this.doc.source.fileId : 0;

        if (!got) {
            this.fail(t('svgOpenError'));
            return;
        }

        this.doc = M.newDocument({ blank: { width: got.w, height: got.h, background: 'transparent' } });
        this.doc.layers = got.layers;
        this.doc.svgDefs = got.defs;
        this.doc.svgRootId = got.id;
        this.svgFileId = fileId;

        // Versions keep pictures: an SVG file has none to show.
        if (this.versionsBtn) {
            this.versionsBtn.hidden = true;
        }
        this.tools = M.resolveTools('canvas', this.opts.tools);
        this.tool = this.tools.list[0];
        this.sheetOpen = (this.tool !== 'select');
        this.frame.style.background = '';
        this.frame.classList.add('pgie-checker');
        this.layersDirty = true;
        this.renderTools();
        this.setReady();
        this.render();
    };

    // ---- Import (the top bar's, pg_image_editor_artboard.js) ----

    // Every id in a document's SVG layers and definitions, which an import
    // must not take again.
    function takenIds(doc) {
        var text = (doc.svgDefs || '') + doc.layers.map(function (l) { return (l.type === 'svg') ? l.markup : ''; }).join(''), ids = [], re = /\sid="([^"]*)"/g, m;

        while ((m = re.exec(text)) !== null) {
            ids.push(m[1]);
        }

        if (doc.svgRootId) {
            ids.push(doc.svgRootId);
        }

        return ids;
    }

    // Ids and the references to them renamed through map, in node and
    // below: ids, url(#…) and #… in attributes, style sheets' selectors.
    function renameIds(node, map) {
        [node].concat(Array.prototype.slice.call(node.querySelectorAll('*'))).forEach(function (n) {
            Array.prototype.slice.call(n.attributes).forEach(function (a) {
                var v = (a.name === 'id') ? (Object.prototype.hasOwnProperty.call(map, a.value) ? map[a.value] : a.value) : M.svgRenameValue(a.value, map, a.localName === 'href');

                if (v !== a.value) {
                    if (a.namespaceURI) {
                        n.setAttributeNS(a.namespaceURI, a.name, v);
                    } else {
                        n.setAttribute(a.name, v);
                    }
                }
            });

            if (n.localName === 'style') {
                n.textContent = M.svgRenameCss(n.textContent, map);
            }
        });
    }

    // A sanitized SVG's text as one SVG layer (a group) in the middle of
    // the visible stage, its ids made unique in the document, the file's
    // view box fitted into the layer's box; null when it does not parse.
    // The group's id is the root's, which its style rules are scoped to.
    // Also the assistant's svg step (M.assistApply()).
    Editor.prototype.svgLayer = function (text, name) {
        var parsedDoc = new DOMParser().parseFromString(String(text || ''), 'image/svg+xml'), root = parsedDoc.documentElement;

        if (!root || (root.localName !== 'svg') || parsedDoc.getElementsByTagName('parsererror').length) {
            return null;
        }

        if (!root.getAttribute('id')) {
            root.setAttribute('id', 'svg');
        }

        var ids = Array.prototype.map.call(root.querySelectorAll('[id]'), function (n) { return n.getAttribute('id'); });

        renameIds(root, M.svgIdMap([root.getAttribute('id')].concat(ids), takenIds(this.doc)));

        var size = M.svgRoot(root.getAttribute('width'), root.getAttribute('height'), root.getAttribute('viewBox'), root.getAttribute('preserveAspectRatio'));

        resolveUnits(root, size.view);

        var top = document.createElementNS(SVGNS, 'g'), inner = document.createElementNS(SVGNS, 'g');

        top.setAttribute('id', root.getAttribute('id'));
        inner.setAttribute('transform', M.svgMatrixText(size.m));
        var look = rootLook(root);

        Object.keys(look).forEach(function (a) { inner.setAttribute(a, look[a]); });
        Array.prototype.slice.call(root.children).forEach(function (child) {
            if (SKIP.indexOf(child.localName) < 0) {
                inner.appendChild(document.importNode(child, true));
            }
        });
        top.appendChild(inner);

        var box = M.svgFit(size.w, size.h, this.viewRect(), 0.6, true);
        var l = { type: 'svg', kind: 'g', imported: true, markup: serialize(top), vb: { x: 0, y: 0, w: size.w, h: size.h }, x: box.x, y: box.y, w: box.w, h: box.h, rot: 0, opacity: 1 };

        if (name) {
            l.fileName = String(name);
        }

        return l;
    };

    // The layer of svgLayer() added to the document; false when the text
    // does not parse.
    Editor.prototype.svgImport = function (text, name) {
        var l = this.svgLayer(text, name);

        if (!l) {
            return false;
        }

        this.toSelect();
        this.addLayers([l], 0);

        return true;
    };

    // An imported drawing as an SVG of its own: the size of its box, its
    // elements at the top, what its groups hand down on the root; null for
    // any other layer.
    function standAlone(l) {
        var top = l && (l.type === 'svg') && l.imported ? markupNode(l.markup) : null, inner = top && top.firstElementChild;

        if (!inner) {
            return null;
        }

        var svg = document.createElementNS(SVGNS, 'svg'), m = inner.getAttribute('transform') || '';

        svg.setAttribute('width', l.vb.w);
        svg.setAttribute('height', l.vb.h);

        if (top.getAttribute('id')) {
            svg.setAttribute('id', top.getAttribute('id'));
        }

        M.SVG_INHERITED.concat(M.SVG_WHOLE).forEach(function (a) {
            if (inner.hasAttribute(a)) {
                svg.setAttribute(a, inner.getAttribute(a));
            }
        });
        Array.prototype.slice.call(inner.children).forEach(function (child) {
            var n = child.cloneNode(true);

            if ((DEFS.indexOf(n.localName) < 0) && m) {
                n.setAttribute('transform', (m + ' ' + (n.getAttribute('transform') || '')).trim());
            }

            svg.appendChild(n);
        });

        return svg;
    }

    // An imported drawing as a layer per element, as an opened SVG gets them
    // (svgLayers()), each where it was drawn: { scope, defs, parts }; null
    // when it holds nothing.
    Editor.prototype.svgParts = function (l) {
        var svg = standAlone(l), got = svg && this.svgLayers(serialize(svg));

        if (!got || !got.layers.length) {
            return null;
        }

        var place = M.svgMatrix(l), opacity = (l.opacity === undefined) ? 1 : l.opacity;
        var parts = got.layers.map(function (s) {
            var own = M.svgMatrix(s), box = M.svgPlace(s.vb, M.mul(place, own)), blend = s.blend || l.pieceBlend;
            var out = { type: 'svg', kind: s.kind, markup: s.markup, vb: s.vb, opacity: opacity * ((s.opacity === undefined) ? 1 : s.opacity) };

            if (blend) {
                out.blend = blend;
            }

            // Turned and stretched at once the element skews: it keeps its
            // place inside a group as large as the import.
            if (!box) {
                out.kind = (s.kind === 'kept') ? 'kept' : 'g';
                out.markup = '<g transform="' + M.svgMatrixText(own) + '">' + s.markup + '</g>';
                out.vb = M.clone(l.vb);
                box = { x: l.x, y: l.y, w: l.w, h: l.h, rot: l.rot || 0 };

                if (l.mirror) {
                    box.mirror = true;
                }
            }

            if (s.locked) {
                out.locked = true;
            }

            return drawingState(l, Object.assign(out, box));
        });

        return { scope: svg.getAttribute('id') || '', defs: got.defs, parts: parts };
    };

    // A broken drawing's definitions joined to the document's, their style
    // rules scoped to the document's root id.
    function joinDefs(doc, text, scope) {
        if (text) {
            var defs = markupNode(text);

            if (doc.svgRootId && scope && (doc.svgRootId !== scope)) {
                var map = {};

                map[scope] = doc.svgRootId;
                renameIds(defs, map);
            }

            var body = Array.prototype.map.call(defs.children, serialize).join('');

            // A function replacement: the imported markup may hold "$$" or
            // "$&", which a replacement string would read as patterns.
            doc.svgDefs = doc.svgDefs ? doc.svgDefs.replace(/<\/defs>\s*$/, function () { return body + '</defs>'; }) : '<defs>' + body + '</defs>';
        }

        if (!doc.svgRootId && scope) {
            doc.svgRootId = scope;
        }
    }

    // The layer id gives its place to layers, in one undo step; one that
    // carries an id keeps it, the others get new ones. Answers the ids.
    Editor.prototype.svgSwap = function (id, layers, defs) {
        var added = [];

        this.change(function (doc) {
            var at = doc.layers.findIndex(function (x) { return x.id === id; });

            if (at < 0) {
                return;
            }

            doc.layers.splice(at, 1);
            layers.forEach(function (p, i) {
                p.id = p.id || M.newId(doc);
                doc.layers.splice(at + i, 0, p);
                added.push(p.id);
            });
            (defs || []).forEach(function (d) { joinDefs(doc, d.defs, d.scope); });
        });

        return added;
    };

    // An imported SVG broken apart: a layer per element, its texts as text
    // layers where they can be (askWords()). One undo step.
    Editor.prototype.svgBreakApart = function (id) {
        var self = this, l = this.layer(id);
        var apart = function (pieces, r) {
            var layers = [], defs = [];

            pieces.forEach(function (p) {
                var got = (p.type === 'svg') ? self.svgParts(p) : null;

                if (got) {
                    layers = layers.concat(got.parts);
                    defs.push(got);
                } else if (p.type !== 'svg') {
                    layers.push(p);
                }
            });

            if (layers.length) {
                if (r) {
                    rememberStayed(layers.filter(function (p) { return p.type === 'svg'; }), r.left);
                }

                self.select(self.svgSwap(id, layers, defs));

                if (r) {
                    self.showMessage(wordsNotice(r.texts, r.left.length));
                }
            }
        };

        if (!l || (l.type !== 'svg') || !l.imported) {
            return;
        }

        if (!wordsIn(l.markup).length || !this.importApi() || wordsHeld(l)) {
            apart([l]);
            return;
        }

        this.askWords(l, standAlone(l), function (r, now) {
            // Its parts get the fields a broken drawing's parts have.
            var bare = drawingState(now, { type: 'svg', kind: 'g', imported: true, vb: now.vb, x: now.x, y: now.y, w: now.w, h: now.h, rot: now.rot, mirror: now.mirror, opacity: now.opacity });

            apart(self.wordsLaid(bare, r.layers, M.svgMatrix(now)).map(function (p) {
                if (p.blend) {
                    p.pieceBlend = p.blend;
                }

                return p;
            }), r);
        });
    };

    // ---- words of a drawing as text layers ----

    // The texts with words in a markup, as they read.
    function wordsIn(markup) {
        if (!parsed[markup] && !markupNode(markup)) {
            return [];
        }

        var top = parsed[markup], list = Array.prototype.slice.call(top.querySelectorAll('text'));

        return ((top.localName === 'text') ? [top] : list).map(function (n) {
            return n.textContent.replace(/\s+/g, ' ').trim();
        }).filter(function (words) { return words !== ''; });
    }

    // Why a drawing keeps every text: a text layer is never stretched or
    // mirrored, and a blended drawing mixes as one; '' when it does not.
    function wordsHeld(l) {
        var kx = l.w / l.vb.w, ky = l.h / l.vb.h;

        if (l.blend && (l.blend !== 'normal')) {
            return 'blend';
        }

        return (l.mirror || (Math.abs(kx - ky) > 0.005 * Math.max(kx, ky))) ? 'slant' : '';
    }

    // Where the drawing l stands as a layer, given to a layer made of a piece
    // of it (to): hidden, in its groups, with its motion. A shadow or a blend
    // is of the drawing as a whole: on every piece it would fall on the others.
    function drawingState(l, to) {
        ['grp', 'gfx', 'hidden', 'anim', 'att'].forEach(function (f) {
            if (l[f] !== undefined) {
                to[f] = M.clone(l[f]);
            }
        });

        return to;
    }

    // The layers the server answered for the drawing l, m bringing their
    // space to the document: a text turned, sized and faded with l and in
    // its groups, with its motion; a drawing l itself with less in it, the
    // first keeping l's id.
    function wordsPlace(l, layers, m) {
        var k = Math.hypot(m[0], m[1]), turn = Math.atan2(m[1], m[0]) * 180 / Math.PI, first = true;
        var round = function (v) { return Math.round(v * 1e6) / 1e6; };

        return layers.map(function (s) {
            var out;

            if (s.type === 'svg') {
                out = Object.assign(M.clone(l), { markup: s.markup, vb: M.clone(s.vb) });

                if (s.blend) {
                    out.blend = s.blend;
                }

                if (!first) {
                    delete out.id;
                }

                first = false;

                return out;
            }

            var cx = s.x + s.w / 2, cy = s.y + s.h / 2, w = s.w * k, h = s.h * k;

            out = Object.assign(M.clone(s), (s.size === undefined) ? {} : { size: round(s.size * k) }, {
                x: round(m[0] * cx + m[2] * cy + m[4] - w / 2), y: round(m[1] * cx + m[3] * cy + m[5] - h / 2), w: round(w), h: round(h),
                rot: round((((s.rot || 0) + turn + 540) % 360) - 180),
                opacity: round(((s.opacity === undefined) ? 1 : s.opacity) * ((l.opacity === undefined) ? 1 : l.opacity))
            });

            return drawingState(l, out);
        });
    }

    // What came out and what stayed, in one sentence.
    function wordsNotice(out, left) {
        var key = !out ? 'svgWordsNone' : ((left ? 'svgWordsSome' : 'svgWordsAll') + ((out === 1) ? 'One' : ''));

        return t(key).replace('{n}', String(out)).replace('{m}', String(left));
    }

    // A placed text's box as large as its letters are in the browser, its
    // first line where the drawing had it, from the end it is aligned to,
    // along its turn. The server sets it by estimated letter widths and
    // heights (M.textLayout() without metrics); lay is the stage's layout.
    function wordsFit(l, lay) {
        var a = (l.rot || 0) * Math.PI / 180, cos = Math.cos(a), sin = Math.sin(a), end = (l.align === 'center') ? 0 : ((l.align === 'right') ? 1 : -1);
        var x = end * (l.w - lay.w) / 2, y = (lay.h - l.h) / 2 - lay.lines[0].base + M.textLayout(l, function () { return 0; }).lines[0].base;
        var cx = l.x + l.w / 2 + x * cos - y * sin, cy = l.y + l.h / 2 + x * sin + y * cos;

        return Object.assign(l, { x: Math.round((cx - lay.w / 2) * 1e6) / 1e6, y: Math.round((cy - lay.h / 2) * 1e6) / 1e6, w: lay.w, h: lay.h });
    }

    Editor.svgWords = { place: wordsPlace, fit: wordsFit, state: drawingState, held: wordsHeld, notice: wordsNotice, taken: takenIds };

    // The server's layers in the document's space (wordsPlace()), the texts
    // as the stage sets them.
    Editor.prototype.wordsLaid = function (l, layers, m) {
        var self = this;

        return wordsPlace(l, layers, m).map(function (p) { return (p.type === 'svg') ? p : wordsFit(p, self.textLayout(p)); });
    };

    // The ids without the prefixes earlier imports gave them (M.svgIdMap()),
    // which the server gives anew; as they are when two would meet.
    function bareIds(svg) {
        var map = {}, seen = {}, twice = false;

        [svg].concat(Array.prototype.slice.call(svg.querySelectorAll('[id]'))).forEach(function (n) {
            var id = n.getAttribute('id') || '', bare = id.replace(/^(?:i[0-9]+-)+/, '') || id;

            if (id) {
                twice = twice || !!seen[bare];
                seen[bare] = true;
                map[id] = bare;
            }
        });

        if (!twice) {
            renameIds(svg, map);
        }
    }

    // What a run of letters may look different in within its text, read as
    // the browser computed it.
    var RUN_LOOK = ['fill', 'fill-opacity', 'stroke', 'stroke-width', 'stroke-opacity', 'stroke-dasharray', 'font-family', 'font-size', 'font-weight',
        'font-style', 'letter-spacing', 'word-spacing', 'text-decoration-line', 'baseline-shift'];

    // A text's runs: [{ words, at (its first letter's number), look }], a
    // new one at every other look and every placed span; null when it has
    // one look or its letters cannot be counted as the browser does.
    function wordRuns(text) {
        var runs = [], looks = {}, count = 0, space = true, walker, node;

        if (text.querySelector(':not(tspan)') || /pre|break-spaces/.test(window.getComputedStyle(text).whiteSpace)) {
            return null;
        }

        walker = document.createTreeWalker(text, NodeFilter.SHOW_TEXT);

        while ((node = walker.nextNode())) {
            var css = window.getComputedStyle(node.parentNode), look = {}, words = '', placed = false, up;

            RUN_LOOK.forEach(function (name) { look[name] = css.getPropertyValue(name); });

            for (up = node.parentNode; up !== text; up = up.parentNode) {
                placed = placed || (up.firstChild === node) && (up.hasAttribute('x') || up.hasAttribute('y'));
            }

            Array.prototype.forEach.call(node.data.split(''), function (c) {
                var blank = /[ \t\r\n]/.test(c);

                if (!blank || !space) {
                    words += blank ? ' ' : c;
                }

                space = blank;
            });

            if (!words) {
                continue;
            }

            var key = JSON.stringify(look), last = runs[runs.length - 1];

            if (words.trim()) {
                looks[key] = true;
            }

            if (last && (last.key === key) && !placed) {
                last.words += words;
            } else {
                runs.push({ words: words, at: count, look: look, key: key });
            }

            count += words.length;
        }

        // A space at the text's end is not drawn.
        if (space && runs.length) {
            var end = runs[runs.length - 1];

            end.words = end.words.replace(/ $/, '');
            count--;
        }

        if ((Object.keys(looks).length < 2) || (text.getNumberOfChars() !== count)) {
            return null;
        }

        return runs.map(function (r) {
            var lead = r.words.length - r.words.replace(/^ /, '').length;

            return { words: r.words.trim(), at: r.at + lead, look: r.look };
        }).filter(function (r) { return r.words !== ''; });
    }

    // A gradient measured on a whole text (its parts have boxes of their
    // own) written in the text's space, added to the drawing under a new
    // id; '' for what is no such gradient.
    function wordsPaint(svg, fill, box) {
        var id = (/^url\(["']?#([^"')]+)["']?\)/.exec(fill) || [])[1], chain = [], g, find = function (name) {
            return Array.prototype.filter.call(svg.querySelectorAll('linearGradient, radialGradient'), function (n) { return n.getAttribute('id') === name; })[0];
        };

        for (g = id ? find(id) : null; g && (chain.length < 6); g = find((g.getAttribute('href') || g.getAttribute('xlink:href') || '#').slice(1))) {
            chain.push(g);
        }

        var attr = function (name) {
            var from = chain.filter(function (n) { return n.hasAttribute(name); })[0];

            return from ? from.getAttribute(name) : '';
        };

        if (!chain.length || (attr('gradientUnits') === 'userSpaceOnUse')) {
            return '';
        }

        var own = chain[0].cloneNode(false), stops = chain.filter(function (n) { return n.querySelector('stop'); })[0], n = 1;
        var ends = (own.localName === 'linearGradient') ? { x1: 0, y1: 0, x2: 1, y2: 0 } : { cx: 0.5, cy: 0.5, r: 0.5, fx: attr('cx') || 0.5, fy: attr('cy') || 0.5 };

        Object.keys(ends).forEach(function (name) {
            var v = String(attr(name) || ends[name]);

            own.setAttribute(name, String(parseFloat(v) / (/%\s*$/.test(v) ? 100 : 1)));
        });
        own.removeAttribute('href');
        own.removeAttribute('xlink:href');
        own.setAttribute('gradientUnits', 'userSpaceOnUse');
        own.setAttribute('gradientTransform', ('matrix(' + [box.width, 0, 0, box.height, box.x, box.y].join(' ') + ') ' + attr('gradientTransform')).trim());

        if (attr('spreadMethod')) {
            own.setAttribute('spreadMethod', attr('spreadMethod'));
        }

        Array.prototype.forEach.call(stops ? stops.children : [], function (s) { own.appendChild(s.cloneNode(true)); });

        while (svg.querySelector('[id="' + id + '-w' + n + '"]')) {
            n++;
        }

        own.setAttribute('id', id + '-w' + n);
        chain[0].parentNode.insertBefore(own, chain[0]);

        return 'url(#' + id + '-w' + n + ')';
    }

    // A text whose parts look different written as a text per part, each
    // where the browser set its first letter and with what differs of its
    // look; left as it is when a letter would move. svg stands in the page.
    function splitText(svg, text) {
        var runs = wordRuns(text), css = window.getComputedStyle(text), box, made, at = function (n, i) { return n.getStartPositionOfChar(i); };

        if (!runs || (runs.length < 2)) {
            return;
        }

        box = text.getBBox();
        made = runs.map(function (r, i) {
            var n = text.cloneNode(false), start = at(text, r.at), fill = wordsPaint(svg, r.look.fill, box);

            ['dx', 'dy', 'rotate', 'textLength', 'lengthAdjust'].concat(i ? ['id'] : []).forEach(function (name) { n.removeAttribute(name); });
            n.setAttribute('x', String(start.x));
            n.setAttribute('y', String(start.y));
            RUN_LOOK.forEach(function (name) {
                if (r.look[name] !== css.getPropertyValue(name)) {
                    n.style.setProperty((name === 'text-decoration-line') ? 'text-decoration' : name, r.look[name]);
                }
            });
            n.style.setProperty('text-anchor', 'start');

            if (fill) {
                n.style.setProperty('fill', fill);
            }

            n.textContent = r.words;
            text.parentNode.insertBefore(n, text);

            return n;
        });

        var same = made.every(function (n, i) {
            return (n.getNumberOfChars() === runs[i].words.length) && runs[i].words.split('').every(function (c, k) {
                var was = at(text, runs[i].at + k), now = at(n, k);

                return (Math.abs(was.x - now.x) < 0.5) && (Math.abs(was.y - now.y) < 0.5) && (text.getRotationOfChar(runs[i].at + k) === 0);
            });
        });

        (same ? [text] : made).forEach(function (n) { n.parentNode.removeChild(n); });
    }

    // All of waits, or five seconds: a font that does not come holds nothing.
    function soon(waits) {
        return Promise.race([Promise.all(waits), new Promise(function (resolve) { setTimeout(resolve, 5000); })]);
    }

    // The drawing svg with every text the browser can part written so. The
    // fonts its text layers will have are loaded first, so that the letters
    // are measured in them.
    Editor.prototype.svgWordsMarkup = function (svg) {
        var self = this, host = document.createElement('div'), known = window.PgGoogleFonts ? window.PgGoogleFonts.all() : [], waits = [];

        bareIds(svg);
        host.setAttribute('aria-hidden', 'true');
        host.setAttribute('style', 'position:absolute;left:-10000px;top:0;width:10px;height:10px;overflow:hidden;visibility:hidden');
        svg = document.importNode(svg, true);
        host.appendChild(svg);
        document.body.appendChild(host);

        var parted = Array.prototype.filter.call(svg.querySelectorAll('text'), function (n) { return !!n.querySelector('tspan'); });

        parted.forEach(function (n) {
            [n].concat(Array.prototype.slice.call(n.querySelectorAll('tspan'))).forEach(function (part) {
                var css = window.getComputedStyle(part), name = css.fontFamily.split(',')[0].replace(/["']/g, '').trim().toLowerCase();
                var family = known.filter(function (f) { return f.toLowerCase() === name; })[0];

                if (family) {
                    waits.push(self.loadTextFont({ font: 'g:' + family, size: 40, weight: Number(css.fontWeight) || 400, italic: css.fontStyle !== 'normal', text: part.textContent }));
                }
            });
        });

        return soon(waits).then(function () {
            parted.forEach(function (n) {
                try {
                    splitText(svg, n);
                } catch (err) {
                    // Not drawn (display: none): the text stays as written.
                }
            });

            return serialize(svg);
        }).then(function (text) {
            document.body.removeChild(host);

            return text;
        }, function (err) {
            document.body.removeChild(host);

            throw err;
        });
    };

    // The layers of svg, a drawing of the layer l, from the server:
    // done(answer, the layer as it is now), unless the layer changed or
    // went while it was asked.
    Editor.prototype.askWords = function (l, svg, done) {
        var self = this, id = l.id, markup = l.markup;

        if (this.wordsAsked || !svg) {
            return;
        }

        this.wordsAsked = true;
        this.svgWordsMarkup(svg).then(function (text) {
            return self.request({ action: 'svg_words', svg: text, taken: takenIds(self.doc) });
        }).then(function (r) {
            return soon(((r && r.layers) || []).filter(function (s) { return s.type !== 'svg'; }).map(function (s) { return self.loadTextFont(s); })).then(function () { return r; });
        }).catch(function () { return null; }).then(function (r) {
            var now = self.finished ? null : self.layer(id);

            self.wordsAsked = false;

            if (!now || (now.markup !== markup) || now.locked || wordsHeld(now)) {
                return;
            }

            if (!r || (r.status !== 'success')) {
                self.showMessage((r && r.message) || t('svgWordsError'), true);
                return;
            }

            done(r, now);
        });
    };

    // Why each text of a drawing stayed, by the drawing as it was answered:
    // told on its panel until the page is left, not kept in the document.
    var stayed = new Map();

    function stayKey(l) {
        return wordsHeld(l) + '\n' + l.markup;
    }

    // The answer's texts left, each told with the piece that holds it.
    function rememberStayed(pieces, left) {
        var rest = left.slice(), plain = function (s) { return s.replace(/\s+/g, '').slice(0, 100); };

        pieces.forEach(function (p) {
            stayed.set(stayKey(p), wordsIn(p.markup).map(function (words) {
                var at = rest.findIndex(function (r) { return plain(r.text) === plain(words); });

                return { text: words, reason: (at < 0) ? '' : rest.splice(at, 1)[0].reason };
            }));
        });
    }

    // The texts of an imported drawing as text layers, the rest left in one
    // piece under its own id. One undo step; none when no text came out.
    Editor.prototype.svgWordsOut = function (id) {
        var self = this, l = this.layer(id), held = l && wordsHeld(l);

        if (!l || (l.type !== 'svg') || !l.imported) {
            return;
        }

        if (held) {
            rememberStayed([l], wordsIn(l.markup).map(function (words) { return { text: words, reason: held }; }));
            this.showMessage(wordsNotice(0, 1));
            this.render();
            return;
        }

        this.askWords(l, standAlone(l), function (r, now) {
            if (!r.texts) {
                rememberStayed([now], r.left);
                self.showMessage(wordsNotice(0, r.left.length));
                self.render();
                return;
            }

            var layers = self.wordsLaid(now, r.layers, M.svgMatrix(now)), art = layers.filter(function (p) { return p.type === 'svg'; });

            rememberStayed(art, r.left);
            self.svgSwap(id, layers);

            // The drawings that still hold a text, so that the panel tells why.
            var holding = art.filter(function (p) { return stayed.get(stayKey(p)).length > 0; });

            self.select((holding.length ? holding : (art.length ? art.slice(0, 1) : layers)).map(function (p) { return p.id; }));
            self.showMessage(wordsNotice(r.texts, r.left.length));
        });
    };

    // A text an earlier Break apart left as an SVG element, as a text layer.
    Editor.prototype.svgTextLayer = function (id) {
        var self = this, l = this.layer(id), held = l && wordsHeld(l), svg, vb;

        if (!l || (l.kind !== 'text')) {
            return;
        }

        if (held) {
            this.showMessage(t('svgWord_' + held), true);
            return;
        }

        // Room around the letters: the box of a text layer is its lines'.
        vb = { x: l.vb.x - l.vb.h, y: l.vb.y - l.vb.h, w: l.vb.w + 2 * l.vb.h, h: 3 * l.vb.h };
        svg = document.createElementNS(SVGNS, 'svg');
        svg.setAttribute('width', vb.w);
        svg.setAttribute('height', vb.h);
        svg.setAttribute('viewBox', [vb.x, vb.y, vb.w, vb.h].join(' '));

        if (this.doc.svgRootId) {
            svg.setAttribute('id', this.doc.svgRootId);
        }

        [this.doc.svgDefs, l.markup].forEach(function (markup) {
            if (markup) {
                svg.appendChild(markupNode(markup));
            }
        });

        this.askWords(l, svg, function (r, now) {
            var texts = r.layers.filter(function (p) { return p.type !== 'svg'; });

            // Only a text that comes out whole.
            if (!r.texts || r.left.length) {
                self.showMessage((r.left.length && t('svgWord_' + r.left[0].reason)) || t('svgWordsNone'), true);
                return;
            }

            texts = self.wordsLaid(now, texts, M.mul(M.svgMatrix(now), [1, 0, 0, 1, vb.x, vb.y]));

            if (texts.length === 1) {
                texts[0].id = id;
            }

            self.select(self.svgSwap(id, texts));
        });
    };

    // The texts that stayed in these layers, as far as one was asked for.
    function stayedIn(layers) {
        return layers.reduce(function (list, l) { return list.concat(stayed.get(stayKey(l)) || []); }, []);
    }

    // An imported drawing's rows: what its texts are, its two ways apart.
    Editor.prototype.svgWordsPanel = function (body, layers) {
        var self = this, texts = 0, known = true, one = (layers.length === 1) ? layers[0] : null, buttons = [], take;

        layers.forEach(function (l) {
            var n = wordsIn(l.markup).length;

            texts += n;
            known = known && (!n || stayed.has(stayKey(l)));
        });

        if (texts) {
            body.appendChild(el('p', { class: 'pgie-note', text: t((texts === 1) ? 'svgWordsNoteOne' : 'svgWordsNote').replace('{n}', String(texts)) }));
        }

        if (one) {
            take = !!texts && !known && this.importApi();

            if (take) {
                buttons.push(X.button('pgie-btn pgie-primary', t('svgWordsTake'), 'text', function () { self.svgWordsOut(one.id); }, true));
            }

            buttons.push(X.button('pgie-btn' + (take ? ' pgie-quiet' : ''), t('svgBreakApart'), 'layers', function () { self.svgBreakApart(one.id); }, true));
            body.appendChild(el('div', { class: 'pgie-btnrow' }, buttons));
        }
    };

    // Why the texts that stayed in the drawing did, in a closed fold.
    Editor.prototype.svgStayedPanel = function (body, layers) {
        var self = this, left = stayedIn(layers);

        if (!left.length) {
            return;
        }

        body.appendChild(X.part(null, [el('button', { type: 'button', class: 'pgie-fold', 'aria-expanded': this.wordsOpen ? 'true' : 'false', onclick: function () {
            self.wordsOpen = !self.wordsOpen;
            self.render();
        } }, [el('span', { text: t('svgWordsLeft') }), X.icon('chev')])].concat(!this.wordsOpen ? [] : [
            el('ul', { class: 'pgie-wordsleft' }, left.map(function (w) {
                return el('li', {}, [el('b', { text: w.text })].concat(w.reason ? [el('small', { text: t('svgWord_' + w.reason) })] : []));
            }))
        ])));
    };

    // ---- the layer type ----

    // What an imported drawing's element n holds, cut to the drawing's own
    // frame vb, as a browser cuts an SVG file and as its picture is cut.
    function frameClip(n, vb, id) {
        var cp = document.createElementNS(SVGNS, 'clipPath'), rect = document.createElementNS(SVGNS, 'rect'), g = document.createElementNS(SVGNS, 'g');

        cp.setAttribute('id', id);
        rect.setAttribute('x', vb.x);
        rect.setAttribute('y', vb.y);
        rect.setAttribute('width', vb.w);
        rect.setAttribute('height', vb.h);
        cp.appendChild(rect);
        g.setAttribute('clip-path', 'url(#' + id + ')');

        while (n.firstChild) {
            g.appendChild(n.firstChild);
        }

        n.appendChild(cp);
        n.appendChild(g);
    }

    var clipIds = 0;

    // A blend inside a drawing mixes within the drawing only, as in its
    // picture, which does not know what lies under it.
    function svgNode(l) {
        var g = document.createElementNS(SVGNS, 'g'), child = markupNode(l.markup);

        g.setAttribute('transform', M.svgMatrixText(M.svgMatrix(l)));

        if ((l.opacity !== undefined) && (l.opacity < 1)) {
            g.setAttribute('opacity', l.opacity);
        }

        if (/mix-blend-mode/.test(l.markup + (this.doc.svgDefs || ''))) {
            g.style.isolation = 'isolate';
        }

        if (child) {
            if (l.imported) {
                frameClip(child, l.vb, 'pgie-sf-' + (++clipIds));
            }

            g.appendChild(child);
        }

        return g;
    }

    // The style sheets of a document.
    function docSheets(doc) {
        return doc.svgDefs ? sheetsOf(markupNode(doc.svgDefs)) : '';
    }

    // The paint of a layer's top element as it is drawn: a rule or its style
    // over its attribute.
    function topPaint(l, name, css) {
        var n = markupNode(l.markup);

        return n ? M.svgSwatch(M.svgRootLook(attributesOf(n), css)[name]) : '';
    }

    // A paint given to an element where nothing goes over it.
    function setPaint(n, name, value, css) {
        n.setAttribute(name, value);

        if (M.svgStyled(n.getAttribute('style'), css, name)) {
            n.style.setProperty(name, value);
        }
    }

    function withTop(l, fn) {
        var n = markupNode(l.markup);

        if (n) {
            fn(n);
            l.markup = serialize(n);
        }
    }

    // A text the panel can edit: a text element with no tspan inside.
    function plainText(l) {
        var n = (l.kind === 'text') ? markupNode(l.markup) : null;

        return (n && !n.firstElementChild) ? n : null;
    }

    // A layer's own box measured again after its markup changed (a text
    // got longer); its scale stays, so the letters keep their size.
    Editor.prototype.svgRemeasure = function (l) {
        var probe = document.createElementNS(SVGNS, 'svg'), n = markupNode(l.markup), kx = l.w / l.vb.w, ky = l.h / l.vb.h;

        probe.setAttribute('style', 'position:absolute;left:-10000px;top:0;width:10px;height:10px;visibility:hidden');
        probe.appendChild(markupNode(this.doc.svgDefs || '<defs/>'));
        probe.appendChild(n);

        if (this.doc.svgRootId) {
            probe.setAttribute('id', this.doc.svgRootId);
        }

        document.body.appendChild(probe);

        try {
            var b = n.getBBox(), vb = M.svgOwnBox({ x: b.x, y: b.y, w: b.width, h: b.height });

            l.x += (vb.x - l.vb.x) * kx;
            l.y += (vb.y - l.vb.y) * ky;
            l.vb = vb;
            l.w = vb.w * kx;
            l.h = vb.h * ky;
        } catch (err) {
            // Not measurable: the box stays.
        }

        document.body.removeChild(probe);
    };

    Editor.prototype.svgPanel = function (body, layers) {
        var self = this, open = layers.filter(function (l) { return !l.locked; });

        if (open.length < layers.length) {
            body.appendChild(el('p', { class: 'pgie-note', text: t('svgKeptNote') }));
        }

        // An imported SVG is one layer until its words or parts are taken out.
        if (open.length && (open.length === layers.length) && layers.every(function (l) { return l.imported; })) {
            this.svgWordsPanel(body, layers);
        }

        if ((layers.length === 1) && (open.length === 1) && !layers[0].imported && (layers[0].kind === 'text') && this.importApi() && wordsIn(layers[0].markup).length && !stayedIn(layers).length) {
            body.appendChild(X.part(null, [el('button', { type: 'button', class: 'pgie-rowbtn pgie-rowbtn-2', onclick: function () { self.svgTextLayer(layers[0].id); } }, [
                el('span', {}, [el('b', { text: t('svgWordsLayer') }), el('small', { text: t('svgWordsLayerNote') })]), X.icon('chevRight')
            ])]));
        }

        this.svgStayedPanel(body, layers);

        var painted = open.filter(function (l) { return PAINTED.indexOf(l.kind) >= 0; });

        if (!painted.length) {
            return;
        }

        var ids = painted.map(function (l) { return l.id; });
        var paint = function (attr, c, live) {
            var value = (c === 'transparent') ? 'none' : c;

            self.change(function (doc) {
                var sheets = docSheets(doc), ruled = M.svgStyled('', sheets, attr);

                doc.layers.forEach(function (l) {
                    if (ids.indexOf(l.id) >= 0) {
                        withTop(l, function (n) {
                            setPaint(n, attr, value, sheets);

                            // A painted group's children take its colour; one
                            // that a rule may paint has it by itself.
                            if (l.kind === 'g') {
                                Array.prototype.forEach.call(n.querySelectorAll('*'), function (k) {
                                    k.removeAttribute(attr);

                                    if (k.hasAttribute('style')) {
                                        k.style.removeProperty(attr);
                                    }

                                    if (ruled && ((PAINTED.indexOf(k.localName) >= 0) || (k.localName === 'tspan') || (k.localName === 'use'))) {
                                        k.style.setProperty(attr, value);
                                    }
                                });
                            }
                        });
                    }
                });
            }, live ? 'svg-' + attr : null);

            if (!live) {
                self.history.key = null;
            }
        };

        var css = docSheets(this.doc);

        body.appendChild(swatches(t('svgFill'), topPaint(painted[0], 'fill', css), function (c, live) { paint('fill', c, live); }, { transparent: true }));
        body.appendChild(swatches(t('svgStroke'), topPaint(painted[0], 'stroke', css), function (c, live) { paint('stroke', c, live); }, { transparent: true }));

        var text = (painted.length === 1) ? plainText(painted[0]) : null;

        if (text) {
            var area = el('textarea', { class: 'pgie-svgtext', rows: '3', 'aria-label': t('svgText') });

            area.value = text.textContent;
            area.addEventListener('input', function () {
                var id = painted[0].id;

                self.change(function (doc) {
                    doc.layers.forEach(function (l) {
                        if (l.id === id) {
                            withTop(l, function (n) { n.textContent = area.value; });
                            self.svgRemeasure(l);
                        }
                    });
                }, 'svg-text', true);
            });
            area.addEventListener('change', function () { self.history.key = null; });
            body.appendChild(section(t('svgText'), area));
        }
    };

    // The frame of a layer's picture (M.svgFrame()), kept for the drawings
    // last painted: a moving layer asks for it on every frame.
    var frames = new Map();

    function svgFrame(doc, l) {
        var key = [l.vb.x, l.vb.y, l.vb.w, l.vb.h, l.x, l.y, l.w, l.h, !!l.imported, doc.svgRootId || '', doc.svgDefs || '', l.markup].join('\n'), f = frames.get(key);

        if (!f) {
            f = M.svgFrame(l, doc.svgDefs || '', doc.svgRootId || '');

            if (frames.size >= 300) {
                frames.clear();
            }

            frames.set(key, f);
        }

        return f;
    }

    // A layer as an SVG picture of all it paints: its own box grown by its
    // stroke, shadow and ends, one picture however the layer moves (the
    // document's definitions and root id with it, so gradients and scoped
    // rules draw), for the canvas a save paints on. own: the same drawing
    // with its words named by their faces ({ rules, defs, markup },
    // wordedSrc() below), the rules' base64 left unescaped.
    function svgPictureSrc(doc, l, own) {
        var f = svgFrame(doc, l), vb = f.vb, head = '<svg xmlns="' + SVGNS + '" xmlns:xlink="http://www.w3.org/1999/xlink"' + (doc.svgRootId ? ' id="' + M.svgEscape(doc.svgRootId) + '"' : '')
            + ' width="' + Math.max(1, Math.round(f.w)) + '" height="' + Math.max(1, Math.round(f.h)) + '" viewBox="' + [vb.x, vb.y, vb.w, vb.h].join(' ') + '" preserveAspectRatio="none">';
        var body = (own ? own.defs + own.markup : (doc.svgDefs || '') + l.markup) + '</svg>';

        return 'data:image/svg+xml;charset=utf-8,' + (own ? encodeURIComponent(head + '<style>') + own.rules.replace(/["{}]/g, encodeURIComponent) + encodeURIComponent('</style>' + body) : encodeURIComponent(head + body));
    }

    // For the part that puts the words' fonts into that picture.
    X.svgPictureSrc = svgPictureSrc;
    X.svgMarkupNode = markupNode;

    function svgPaint(g, l) {
        var img = this.pictures[svgPictureSrc(this.doc, l)], m = M.svgMatrix(l), vb = svgFrame(this.doc, l).vb;

        if (img && img.complete) {
            g.transform(m[0], m[1], m[2], m[3], m[4], m[5]);
            g.drawImage(img, vb.x, vb.y, vb.w, vb.h);
        }
    }

    Editor.layerTypes.svg = {
        node: svgNode,
        paint: svgPaint,
        ready: function (l) { return this.picture(svgPictureSrc(this.doc, l)).catch(function () { return null; }); },
        name: function (l) { return l.name || l.fileName || t('svgKind_' + l.kind); },
        panel: function (body, layers) { this.svgPanel(body, layers); }
    };

    // The kept definitions on the stage, so gradients and clip paths draw;
    // the stage takes the file's root id, which its style rules are scoped to.
    Editor.views.push(function () {
        var host = this.layersSvg, defs = this.doc.svgDefs || '', now = host.querySelector('[data-pgie-svgdefs]');

        if (this.doc.svgRootId) {
            host.setAttribute('id', this.doc.svgRootId);
        }

        if (now && (now.getAttribute('data-src') === defs) && (now === host.firstChild)) {
            return;
        }

        if (now) {
            host.removeChild(now);
        }

        if (!defs) {
            return;
        }

        var node = markupNode(defs);

        if (node) {
            node.setAttribute('data-pgie-svgdefs', '');
            node.setAttribute('data-src', defs);
            host.insertBefore(node, host.firstChild);
        }
    });

    // ---- saving ----

    // An SVG layer as written to the file: its element with the layer's
    // matrix as its own transform, so it opens again as the same kind. css:
    // the document's style sheets.
    function svgSaveNode(l, css) {
        var n = markupNode(l.markup);

        if (!n) {
            return null;
        }

        n.setAttribute('transform', M.svgMatrixText(M.svgMatrix(l)));

        if (l.imported && n.getAttribute('id')) {
            frameClip(n, l.vb, n.getAttribute('id') + '-frame');
        }

        var cls = M.svgMotionClass(n.getAttribute('class'));

        if (cls) {
            n.setAttribute('class', cls);
        } else {
            n.removeAttribute('class');
        }

        // A clipped drawing saved before holds moving groups inside it.
        Array.prototype.forEach.call(n.querySelectorAll('[class]'), function (k) {
            var kept = M.svgMotionClass(k.getAttribute('class'));

            if (kept) {
                k.setAttribute('class', kept);
            } else {
                k.removeAttribute('class');
            }
        });

        if ((l.opacity !== undefined) && (l.opacity < 1)) {
            var fade = M.svgFade(attributesOf(n), css, l.opacity);

            if (fade.style) {
                n.style.setProperty('opacity', String(fade.value));
            } else {
                n.setAttribute('opacity', String(fade.value));
            }
        }

        return n;
    }

    // A picture's address as a data: URL; '' when it cannot be read.
    function embed(src) {
        if (/^data:/i.test(src)) {
            return Promise.resolve(src);
        }

        return fetch(src, { credentials: 'same-origin' }).then(function (res) {
            return res.ok ? res.blob() : null;
        }).then(function (blob) {
            if (!blob || !/^image\/(png|jpeg|gif|webp|avif)$/.test(blob.type)) {
                return '';
            }

            return new Promise(function (resolve) {
                var reader = new FileReader();

                reader.onload = function () { resolve(String(reader.result)); };
                reader.onerror = function () { resolve(''); };
                reader.readAsDataURL(blob);
            });
        }, function () {
            return '';
        });
    }

    // The document as an SVG file: the artboard's fill, the kept
    // definitions and every visible layer as the stage draws it, with its
    // pictures embedded. A layer that moves sits in a group of class pgm-n,
    // which the style the server writes from this.svgMotion (M.svgMotion())
    // animates.
    Editor.prototype.svgText = function () {
        var self = this, a = this.doc.artboard, nodes = [], saved = [], apart = {}, masks = {}, css = docSheets(this.doc);

        // A text layer then keeps its own weight in the file (textNode()).
        this.svgWriting = true;

        try {
            this.doc.layers.forEach(write);
        } finally {
            this.svgWriting = false;
        }

        function write(l) {
            // With its groups' opacity on its own (M.groupLook()); an svg
            // layer inside the masks clipping it, as layerNode() puts the
            // others (clipNode()). Where a mask moves otherwise than the
            // layer does (M.clipApart()) the masks go around the layer's
            // moving group below.
            var own = !l.hidden && !!self.clipNode && M.clipApart(self.doc, l);
            var n = l.hidden ? null : ((l.type === 'svg') ? svgSaveNode(M.groupLook(l), css) : self.layerNode(M.groupLook(l), own ? [] : undefined));

            apart[l.id] = own;

            if (n && (l.type === 'svg') && self.clipNode && !own) {
                n = self.clipNode(l, n);
            }

            if (n) {
                nodes.push(n);
                saved.push(l);
            }
        }

        this.svgMotion = M.svgMotion(this.doc, saved);
        (this.svgMotion ? this.svgMotion.layers : []).forEach(function (m) {
            var g;

            if (m.mask) {
                masks[m.of + ' ' + m.mask] = 'pgm-' + m.n;
                return;
            }

            g = document.createElementNS('http://www.w3.org/2000/svg', 'g');
            g.setAttribute('class', 'pgm-' + m.n);
            g.appendChild(nodes[m.n]);
            nodes[m.n] = g;
        });
        saved.forEach(function (l, i) {
            if (apart[l.id]) {
                nodes[i] = self.clipNode(l, nodes[i], null, function (m) { return masks[l.id + ' ' + m.id] || ''; });
            }
        });

        // Blend modes on the outermost node of each layer, a blended
        // group's in one group of its own (blendNodes()).
        var byId = {};

        saved.forEach(function (l, i) { byId[l.id] = nodes[i]; });
        nodes = this.blendNodes(this.doc.layers, function (l) { return byId[l.id] || null; });

        var links = [];

        nodes.forEach(function (n) {
            [n].concat(Array.prototype.slice.call(n.querySelectorAll('image'))).forEach(function (img) {
                if (img.localName === 'image') {
                    links.push(img);
                }
            });
        });

        return Promise.all(links.map(function (img) {
            var src = img.getAttribute('href') || img.getAttributeNS('http://www.w3.org/1999/xlink', 'href') || '';

            return embed(src).then(function (data) {
                img.removeAttributeNS('http://www.w3.org/1999/xlink', 'href');
                img.setAttribute('href', data);
            });
        })).then(function () {
            // A gradient ground goes in as the file's first drawing.
            var ground = M.groundGrad(a) ? X.groundSvg(a) : null;

            return M.svgFile(a.width, a.height, ground ? 'transparent' : a.background, self.doc.svgDefs || '', (ground ? [ground] : []).concat(nodes).map(serialize), self.doc.svgRootId || '');
        });
    };

    // An SVG file is saved as SVG (over the file, or as a copy beside it).
    // Every other save goes on with all its arguments: a send to another
    // channel or into a folder of Files names its target in the second.
    var send = Editor.prototype.send;

    Editor.prototype.send = function (mode) {
        var self = this;

        if (!this.svgFileId || ((mode !== 'replace') && (mode !== 'copy'))) {
            send.apply(this, arguments);
            return;
        }

        this.svgText().then(function (text) {
            return self.request({ action: 'svg_save', mode: mode, file_id: self.svgFileId, svg: text, motion: self.svgMotion });
        }).then(function (r) {
            if (!r || (r.status !== 'success')) {
                self.setSaving(false);
                self.showMessage((r && r.message) || t('saveError'), true);
                return;
            }

            // A text that appears by word or by letter is kept still in the
            // file (M.svgMotion() moves whole layers): the save's line says so.
            self.svgUnitsStill = self.doc.layers.some(function (l) { return !l.hidden && !!M.motionSplit(l); });

            // The canvas stays open on the drawing, as after any save.
            self.saved({ file: r, doc: M.clone(self.doc), fileId: r.id }, mode);
        }, function () {
            self.setSaving(false);
            self.showMessage(t('saveError'), true);
        });
    };

    // The note of an SVG save that kept a text by units still, once.
    Editor.stillNotes.push(function () {
        if (!this.svgUnitsStill) {
            return;
        }

        this.svgUnitsStill = false;

        if (!this.toastEl) {
            this.showMessage('');
        }

        this.toastEl.appendChild(el('span', { class: 'pgie-toastnote', text: t('motionUnitsSvg') }));
    });
}(window.PgImageEditor.parts));

// ---- the font of a drawing's words ----
//
// A picture made of SVG loads no web font, so each face the words of an svg
// layer name goes into the layer's picture as data, from the file the
// outlines read (action font). The stage draws the same words from the same
// bytes. Every face has a family name of its own here (pgie-w-...), so one
// weight added to the page changes neither the panel's texts nor a text
// layer in that family. The names stand on copies only: the document's
// markup, a saved SVG and what the server gets keep the words as written
// (docs/memory/ui/image-editor-svg-fonts.md).
(function (X) {
    'use strict';

    var Editor = X.Editor, M = X.M, SVGNS = X.SVGNS, type = Editor.layerTypes.svg;

    // How long a save waits for a face, and how long one that did not come
    // is left alone before it is asked again.
    var WAIT_MS = 8000;
    var RETRY_MS = 60000;
    var KEPT = 300;

    // ---- the files ----

    var files = {};

    // A Google or site family's file through the editor's action font (the
    // server keeps the TrueType file Google serves to non-browsers): its
    // bytes, asked once a page. A failed one is asked again by the next call.
    X.fontFile = function (family, weight, italic) {
        var key = family + '|' + weight + '|' + (italic ? 1 : 0);

        if (!files[key]) {
            files[key] = X.post({ action: 'font', family: family, weight: weight, italic: !!italic }).then(function (res) {
                if (!res.ok || ((res.headers.get('Content-Type') || '').indexOf('font/') !== 0)) {
                    throw new Error('font');
                }

                return res.arrayBuffer();
            });
            files[key].catch(function () { delete files[key]; });
        }

        return files[key];
    };

    // Bytes as a base64 data address.
    function dataAddress(buf) {
        return new Promise(function (resolve, reject) {
            var reader = new FileReader();

            reader.onload = function () { resolve(String(reader.result)); };
            reader.onerror = reject;
            reader.readAsDataURL(new Blob([buf], { type: 'font/ttf' }));
        });
    }

    // ---- the faces ----

    // By alias: { ready: a promise that never fails, rule: the @font-face
    // rule once the file has come ('' before and without it), failed: when
    // it did not come }.
    var faces = {};

    function loadFace(word) {
        var face = faces[word.alias];

        if (face && (!face.failed || ((Date.now() - face.failed) < RETRY_MS))) {
            return face.ready;
        }

        face = faces[word.alias] = { ready: null, rule: '', failed: 0 };
        face.ready = X.fontFile(word.family, word.weight, word.italic).then(function (buf) {
            // Described as the file is, not as it was asked: a family without
            // the italic answers with its upright, which the browser then
            // slants as it does a page's text. One without a bold is named
            // as the weight asked: the browser would thicken it, and a text
            // layer in that font is not thickened either.
            var facts = M.svgFontFacts(buf, word.weight, word.italic), style = facts.italic ? 'italic' : 'normal';

            if ((word.weight >= 600) && (facts.weight < 600)) {
                facts.weight = word.weight;
            }

            return dataAddress(buf).then(function (src) {
                if (window.FontFace && document.fonts) {
                    document.fonts.add(new window.FontFace(word.alias, buf, { weight: String(facts.weight), style: style }));
                }

                face.rule = '@font-face{font-family:"' + word.alias + '";font-weight:' + facts.weight + ';font-style:' + style + ';src:url("' + src + '")}';
            });
        }).catch(function () {
            face.failed = Date.now();
        });

        return face.ready;
    }

    // ---- the families the site knows ----

    var known = null, siteAsked = null;

    // Lower case family => family: the Google catalogue, then the families
    // of the site's styles once they are asked (siteFamilies()).
    function families() {
        if (!known) {
            known = {};
            (window.PgGoogleFonts ? window.PgGoogleFonts.all() : []).forEach(function (name) { known[name.toLowerCase()] = name; });
        }

        return known;
    }

    // Asked only when a word names a family the catalogue does not have.
    function siteFamilies() {
        if (!siteAsked) {
            siteAsked = X.post({ action: 'text_fonts' }).then(function (res) { return res.json(); }).then(function (r) {
                ((r && (r.status === 'success') && Array.isArray(r.fonts)) ? r.fonts : []).map(M.textFamilyName).filter(Boolean).forEach(function (name) {
                    families()[name.toLowerCase()] = name;
                });
                found.clear();
            }).catch(function () {
                // No list: the catalogue only.
            });
        }

        return siteAsked;
    }

    // ---- the words ----

    // The elements of root that hold letters of their own, in their order.
    function wordNodes(root) {
        return [root].concat(Array.prototype.slice.call(root.querySelectorAll('*'))).filter(function (n) {
            return n.closest('text') && Array.prototype.some.call(n.childNodes, function (c) { return (c.nodeType === 3) && !!c.nodeValue.trim(); });
        });
    }

    var found = new Map();

    // The faces the words of a drawing name: { defs, body: for each of
    // wordNodes() its word ({ alias, family, weight, italic, stack }) or
    // null, unknown: whether a family was met that the list does not have }.
    // Read from the browser's own styles, class rules and inheritance
    // included, in a shadow tree the page's rules do not reach.
    function wordsOf(doc, markup) {
        var defs = doc.svgDefs || '', key, out, host, svg, parts;

        if (!/<text[\s>]/.test(markup + defs)) {
            return null;
        }

        key = [doc.svgRootId || '', defs, markup].join('\n');
        out = found.get(key);

        if (out) {
            return out;
        }

        out = { defs: [], body: [], all: [], unknown: false };
        host = document.createElement('div');
        svg = document.createElementNS(SVGNS, 'svg');
        host.setAttribute('style', 'all:initial;display:none');

        if (doc.svgRootId) {
            svg.setAttribute('id', doc.svgRootId);
        }

        parts = [['defs', defs ? X.svgMarkupNode(defs) : null], ['body', X.svgMarkupNode(markup)]];
        parts.forEach(function (p) {
            if (p[1]) {
                svg.appendChild(p[1]);
            }
        });
        host.attachShadow({ mode: 'open' }).appendChild(svg);
        document.body.appendChild(host);

        try {
            parts.forEach(function (p) {
                out[p[0]] = p[1] ? wordNodes(p[1]).map(function (n) {
                    var style = window.getComputedStyle(n), word = M.svgWordFace(style.fontFamily, style.fontWeight, style.fontStyle, families());

                    out.unknown = out.unknown || word.unknown;

                    if (!word.family) {
                        return null;
                    }

                    if (!out.all.some(function (w) { return w.alias === word.alias; })) {
                        out.all.push(word);
                    }

                    return word;
                }) : [];
            });
        } finally {
            document.body.removeChild(host);
        }

        if (found.size >= KEPT) {
            found.clear();
        }

        found.set(key, out);

        return out;
    }

    // The words of a copy (node) named by their faces' own names, each in
    // the place of the family it stands for.
    function nameWords(node, words) {
        if (node && words.length) {
            wordNodes(node).forEach(function (n, i) {
                if (words[i]) {
                    n.style.setProperty('font-family', words[i].stack, 'important');
                }
            });
        }

        return node;
    }

    // The faces of a drawing's words, all asked at once; true once each has
    // come or failed. Nothing is asked without the editor's API.
    function loadWords(doc, markup) {
        var words = X.config().api ? wordsOf(doc, markup) : null;

        if (!words) {
            return Promise.resolve();
        }

        return Promise.all(words.all.map(loadFace).concat(words.unknown && !siteAsked ? [siteFamilies().then(function () { return loadWords(doc, markup); })] : (words.unknown ? [siteAsked] : [])));
    }

    // The @font-face rules of the faces that have come.
    function rulesOf(words) {
        return words.all.map(function (w) { return faces[w.alias] ? faces[w.alias].rule : ''; }).join('');
    }

    // ---- the layer's picture ----

    // Its place beside the plain picture in the editor's pictures.
    function wordedKey(src) {
        return src + '#words';
    }

    // The layer's picture with its faces inside, as an address: the fonts'
    // base64 needs no escaping, which on half a megabyte would be slow.
    function wordedSrc(doc, l, words, rules) {
        var defs = doc.svgDefs ? nameWords(X.svgMarkupNode(doc.svgDefs), words.defs) : null, body = nameWords(X.svgMarkupNode(l.markup), words.body);
        var write = function (n) { return n ? new XMLSerializer().serializeToString(n) : ''; };

        return X.svgPictureSrc(doc, l, { rules: rules, defs: write(defs), markup: write(body) });
    }

    // The faces that have come, put into the layer's picture; the picture
    // made before stays when it holds the same ones.
    function wordedPicture(editor, doc, l, src) {
        var words = wordsOf(doc, l.markup), rules = words ? rulesOf(words) : '', key = wordedKey(src), old = editor.pictures[key];

        if (!rules || (old && (old.pgieRules === rules))) {
            return Promise.resolve();
        }

        return new Promise(function (resolve) {
            var img = new Image();

            img.pgieRules = rules;
            img.onload = function () {
                editor.pictures[key] = img;
                resolve();
            };
            img.onerror = function () { resolve(); };
            img.src = wordedSrc(doc, l, words, rules);
        });
    }

    var ready = type.ready, paint = type.paint, node = type.node;

    // A save waits for the plain picture and, no longer than WAIT_MS, for
    // the faces; one that comes later joins the picture then.
    type.ready = function (l) {
        var self = this, doc = this.doc, plain = ready.call(this, l), src, loaded, make;

        if (!X.config().api || !wordsOf(doc, l.markup)) {
            return plain;
        }

        src = X.svgPictureSrc(doc, l);
        make = function () { return wordedPicture(self, doc, l, src); };
        loaded = loadWords(doc, l.markup).then(make);

        return Promise.all([plain, Promise.race([loaded, new Promise(function (resolve) {
            setTimeout(resolve, WAIT_MS);
        }).then(make)])]);
    };

    type.paint = function (g, l) {
        var words = wordsOf(this.doc, l.markup), src = (words && words.all.length) ? X.svgPictureSrc(this.doc, l) : '', img = src ? this.pictures[wordedKey(src)] : null, pictures;

        if (!img) {
            return paint.apply(this, arguments);
        }

        pictures = Object.create(this.pictures);
        pictures[src] = img;

        return paint.call(Object.assign(Object.create(this), { pictures: pictures }), g, l);
    };

    // ---- the stage ----

    // The words under their faces' names at once: until a face comes the
    // browser goes on to the families written after it.
    type.node = function (l) {
        var n = node.apply(this, arguments), words = X.config().api ? wordsOf(this.doc, l.markup) : null, self = this, asked = siteAsked;

        if (words) {
            loadWords(this.doc, l.markup).then(function () {
                // The site's own families were not known when this was drawn.
                if (words.unknown && !asked && wordsOf(self.doc, l.markup).all.length > words.all.length) {
                    self.layersDirty = true;
                    self.renderView();
                }
            });
            nameWords(n, words.body);
        }

        return n;
    };

    // The kept definitions on the stage too: a text in them is drawn by the
    // elements that use it. After the view that puts them there.
    Editor.views.push(function () {
        var defs = X.config().api && this.doc.svgDefs ? this.layersSvg.querySelector('[data-pgie-svgdefs]') : null, words;

        if (!defs || (defs.pgieNamed === siteAsked)) {
            return;
        }

        defs.pgieNamed = siteAsked;
        words = wordsOf(this.doc, '');

        if (words) {
            loadWords(this.doc, '');
            nameWords(defs, words.defs);
        }
    });

    // The words of a node drawn by type.node(), put into a picture of its
    // own (a stroke drawn on, drawCut()): the faces beside it as a style
    // element, or null.
    Editor.prototype.svgWordStyle = function (l) {
        var words = (l.type === 'svg') ? wordsOf(this.doc, l.markup) : null, rules = words ? rulesOf(words) : '', style = rules ? document.createElementNS(SVGNS, 'style') : null;

        if (style) {
            style.textContent = rules;
        }

        return style;
    };
}(window.PgImageEditor.parts));
