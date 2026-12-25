/**
 * Pinegrap - Enterprise Website Platform
 *
 * Image editor: "Start from a design" at the top of the New image dialog.
 * Opened, the row shows purpose chips (All, Post, Story, Banner,
 * Announcement, Sale, Event, Quote, Invitation) and the designs as tiles
 * drawn small by the canvas's own layer drawing, "Blank" first; a design
 * picked and Create open it as the new canvas. Its texts are label words in
 * the panel's language, its shapes drawn layers, and a place for a photo a
 * dashed box "Your picture" (an svg layer marked slot): Choose a picture in
 * its panel opens Picture from Files, and the picked picture fills the box,
 * cut to it, as a picture layer.
 *
 * The designs are files (assets/canvas/designs.json, the index, and
 * assets/canvas/designs/<id>.json, config starts) read when the row first
 * opens and checked by the model's M.startIndex() and M.startDesign(). A
 * part of window.PgImageEditor bundled after the svg layers; it hangs its
 * row on the artboard part's Editor.newImageHeads
 * (docs/memory/ui/image-editor-parts.md).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2026 Erdal Güral. All rights reserved.
 * @license     Proprietary, see license-editors.txt
 */

(function (X) {
    'use strict';

    var Editor = X.Editor, M = X.M, SVGNS = X.SVGNS, el = X.el, section = X.section;
    var t = function (key) { return X.t(key); };

    // The checked designs: null until read, then a list in the index's
    // order (empty when nothing could be read); one read a page.
    var designs = null, reading = null;

    function fetchJson(url) {
        return window.fetch(url, { credentials: 'same-origin' }).then(function (r) {
            if (!r.ok) {
                throw new Error('designs');
            }

            return r.json();
        });
    }

    function known(family) {
        return !window.PgGoogleFonts || (window.PgGoogleFonts.all().indexOf(family) >= 0);
    }

    // The index, then every design it names; a design whose file is
    // missing or refused is left out.
    function readDesigns() {
        var c = X.config().starts;

        if (!reading) {
            reading = (c && c.index && window.fetch) ? fetchJson(c.index).then(function (data) {
                var list = M.startIndex(data);

                return Promise.all(list.map(function (entry) {
                    return fetchJson(c.base + entry.id + '.json?v=' + encodeURIComponent(String(c.v || ''))).then(function (file) {
                        return M.startDesign(file, entry, known);
                    }, function () {
                        return null;
                    });
                }));
            }).then(function (all) {
                designs = all.filter(Boolean);
            }, function () {
                designs = [];
            }) : Promise.resolve().then(function () { designs = []; });
        }

        return reading;
    }

    // ---- the document a design opens as ----

    // The looks a design's "Your picture" box may carry (M.startDesign()).
    var SLOT_LOOKS = ['blend', 'shadow', 'filter', 'duo'];

    // Whether a design's layer is a rectangle lying over a whole "Your picture"
    // box under it, both upright: a tint. Opened unlocked it would take
    // every press meant for the box; locked, it lets the press through and
    // is drawn the same.
    function coversSlot(design, i) {
        var d = design.layers[i];

        return (d.type === 'rect') && !d.rot && design.layers.slice(0, i).some(function (s) {
            return (s.type === 'slot') && !s.rot && (d.x <= s.x) && (d.y <= s.y) && (d.x + d.w >= s.x + s.w) && (d.y + d.h >= s.y + s.h);
        });
    }

    // A design's board and layers: texts in the panel's words, made smaller
    // when a translation is wider than its room, placed at their anchors;
    // "Your picture" boxes as svg slot layers; a device as an empty device
    // frame, a layout as a laid group of empty frames; a tint over a whole
    // box locked; each layer its own id.
    Editor.prototype.startDocument = function (design) {
        var self = this, doc = { layers: [] };

        design.layers.forEach(function (d, i) {
            var l, lay, size, at, def;

            if (d.type === 'layout') {
                M.startLayoutLayers(d, Math.min(design.width, design.height), M.groupNewId(doc), t('framePicture')).forEach(function (f) {
                    f.id = M.newId(doc);
                    doc.layers.push(f);
                });

                return;
            }

            if (d.type === 'device') {
                def = M.DEVICES.filter(function (x) { return x.id === d.kind; })[0];
                l = M.startDeviceLayer(d, def ? t(def.label) : '');
            } else if (d.type === 'text') {
                l = M.startText(d, t(d.text));
                lay = self.textLayout(l);
                size = M.startTextFit(l.size, lay.w, d.maxW);

                if (size !== l.size) {
                    l.size = size;
                    lay = self.textLayout(l);
                }

                at = M.startTextPlace(d, lay.w);
                l.x = at.x;
                l.y = at.y;
                l.w = lay.w;
                l.h = lay.h;
            } else if (d.type === 'slot') {
                l = M.startSlotLayer(d, t('startPicture'));

                // Its looks: drawn on the box, kept by the picture filling it.
                SLOT_LOOKS.forEach(function (k) {
                    if (d[k] !== undefined) {
                        l[k] = M.clone(d[k]);
                    }
                });
            } else {
                l = M.clone(d);

                if (l.site) {
                    l.color = M.startSiteColor(l, X.siteColorList ? X.siteColorList() : []);
                    delete l.site;
                }

                if (coversSlot(design, i)) {
                    l.locked = true;
                }
            }

            l.id = M.newId(doc);
            doc.layers.push(l);
        });

        return { artboard: startGround(design), layers: doc.layers };
    };

    // A design's board: its size and colour, its gradient or colour blobs
    // and its texture when it names them.
    function startGround(design) {
        var a = { width: design.width, height: design.height, background: design.background };

        ['grad', 'texture'].forEach(function (k) {
            if (design[k]) {
                a[k] = M.clone(design[k]);
            }
        });

        return a;
    }

    // A design's faces, asked for as its tile is drawn so the canvas opens
    // with them; the stage refits the texts when a face comes later.
    function designFaces(editor, design) {
        return Promise.all(design.layers.filter(function (d) {
            return d.type === 'text';
        }).map(function (d) {
            return editor.loadTextFont ? editor.loadTextFont(M.startText(d, t(d.text))) : null;
        }));
    }

    // A design drawn small by the canvas's own layer drawing.
    Editor.prototype.startThumb = function (design) {
        var self = this, svg = document.createElementNS(SVGNS, 'svg'), bg = document.createElementNS(SVGNS, 'rect');

        svg.setAttribute('viewBox', '0 0 ' + design.width + ' ' + design.height);
        svg.setAttribute('preserveAspectRatio', 'xMidYMid meet');
        svg.setAttribute('aria-hidden', 'true');
        svg.setAttribute('focusable', 'false');
        bg.setAttribute('width', String(design.width));
        bg.setAttribute('height', String(design.height));
        bg.setAttribute('fill', (design.background === 'transparent') ? '#ffffff' : design.background);
        svg.appendChild(bg);

        // A gradient or colour blobs over the board, drawn as a scene's
        // thumbnail draws its ground.
        if (design.grad && X.groundSvg) {
            svg.appendChild(X.groundSvg(startGround(design)));
        }

        var layers = this.startDocument(design).layers;

        this.blendNodes(layers, function (l) {
            return self.layerNode(l, layers);
        }).forEach(function (n) { svg.appendChild(n); });

        return svg;
    };

    // ---- the row of the New image dialog ----

    Editor.newImageHeads.push(function (api) {
        var self = this, purpose = 'all', picked = null, open = false;
        var head = el('button', { type: 'button', class: 'pgie-starthead', 'aria-expanded': 'false' }, [X.icon('chev'), el('span', { text: t('startRow') })]);
        var chips = el('div', { class: 'pgie-seg pgie-gf-cats', role: 'group', 'aria-label': t('startRow') });
        var tiles = el('div', { class: 'pgie-sttiles', role: 'group', 'aria-label': t('startRow') });
        var body = el('div', { class: 'pgie-startbody' }, [chips, tiles]);

        // The designs are post, story and banner sizes: a new presentation
        // starts empty or from a design file instead.
        if (this.tools.mini || this.opts.presentation) {
            return null;
        }

        body.hidden = true;

        var mark = function () {
            Array.prototype.forEach.call(tiles.querySelectorAll('.pgie-sttile'), function (n) {
                var on = (n.getAttribute('data-design') || '') === (picked || '');

                n.classList.toggle('on', on);
                n.setAttribute('aria-pressed', on ? 'true' : 'false');
            });
        };

        var pick = function (design) {
            picked = design ? design.id : null;
            api.choose(design ? function () { return this.startDocument(design); } : null);
            mark();
        };

        var tile = function (design) {
            var thumb = el('span', { class: 'pgie-stthumb' }), size = design ? design.width + ' × ' + design.height + ' px' : '';
            var name = design ? t(design.label) : t('startBlank');
            var b = el('button', { type: 'button', class: 'pgie-sttile', 'data-design': design ? design.id : '', title: name, onclick: function () { pick(design); } }, [
                thumb,
                el('b', { text: name }),
                el('span', { class: 'pgie-stsize', text: size })
            ]);

            if (design) {
                thumb.appendChild(self.startThumb(design));
                designFaces(self, design).then(function () {
                    if (thumb.isConnected) {
                        thumb.replaceChild(self.startThumb(design), thumb.firstChild);
                    }
                });
            } else {
                thumb.classList.add('pgie-stblank');
            }

            return b;
        };

        var drawTiles = function () {
            var list = M.startPurposeList(designs, purpose);

            tiles.textContent = '';

            if (!designs.length) {
                tiles.appendChild(el('p', { class: 'pgie-note', role: 'alert', text: t('startError') }));

                return;
            }

            tiles.appendChild(tile(null));
            list.forEach(function (design) {
                tiles.appendChild(tile(design));
            });

            if (!list.length) {
                tiles.appendChild(el('p', { class: 'pgie-note', text: t('startNone') }));
            }

            mark();
        };

        M.START_PURPOSES.forEach(function (key) {
            chips.appendChild(el('button', { type: 'button', 'data-purpose': key, class: (key === purpose) ? 'on' : '', 'aria-pressed': (key === purpose) ? 'true' : 'false',
                text: t('startPurpose_' + key), onclick: function () {
                    purpose = key;

                    // A design the new chip hides is not kept picked: Create
                    // would open what the dialog no longer shows.
                    if (designs && picked && !M.startPickAfter(designs, purpose, picked)) {
                        pick(null);
                    }

                    Array.prototype.forEach.call(chips.children, function (n) {
                        var on = n.getAttribute('data-purpose') === key;

                        n.classList.toggle('on', on);
                        n.setAttribute('aria-pressed', on ? 'true' : 'false');
                    });

                    if (designs) {
                        drawTiles();
                    }
                } }));
        });

        head.addEventListener('click', function () {
            open = !open;
            body.hidden = !open;
            head.setAttribute('aria-expanded', open ? 'true' : 'false');
            head.classList.toggle('on', open);

            // Closed, the dialog makes a blank board again.
            if (!open) {
                pick(null);

                return;
            }

            if (designs) {
                drawTiles();
            } else {
                tiles.textContent = '';
                tiles.appendChild(el('p', { class: 'pgie-note', role: 'status', text: t('startLoading') }));
                readDesigns().then(function () {
                    if (tiles.isConnected && open) {
                        drawTiles();
                    }
                });
            }
        });

        return el('div', { class: 'pgie-start' }, [head, body]);
    });

    // ---- the "Your picture" box ----

    function isSlot(l) {
        return !!l && (l.type === 'svg') && (l.slot === true) && !l.locked;
    }

    // The slot a picture is being picked for, while it is still there.
    Editor.prototype.slotTargetLayer = function () {
        var id = this.slotTarget;

        return id ? this.doc.layers.filter(function (l) { return (l.id === id) && isSlot(l); })[0] || null : null;
    };

    // Picture from Files for a box: the Image panel with its list open
    // (M.pictureTool()).
    Editor.prototype.slotPick = function (id) {
        this.slotTarget = id;
        this.stickerFiles.open = true;
        this.tool = M.pictureTool(this.tools);
        // The panel shows it: the phone's sheet opens, the layers list
        // closes (a double press on the box reaches here with either).
        this.sheetOpen = true;
        this.layersOpen = false;
        this.render();
    };

    // What a filled box keeps beside its place, size, turn and opacity: its
    // groups and their look and motion (gfx, kept on each layer), its own
    // motion, a hidden state, and the looks a design gave it (a blend, a
    // shadow, a duotone the picture is drawn in).
    var SLOT_KEEP = ['grp', 'gfx', 'anim', 'hidden', 'blend', 'shadow', 'filter', 'duo'];

    // The box replaced by a picture layer in its place, its size and turn;
    // one undo step, the picture selected.
    Editor.prototype.slotPut = function (id, src, name) {
        this.change(function (doc) {
            doc.layers = doc.layers.map(function (l) {
                var n;

                if (l.id !== id) {
                    return l;
                }

                n = { id: l.id, type: 'image', src: src, fileName: name || '', x: l.x, y: l.y, w: l.w, h: l.h, rot: l.rot || 0, opacity: (l.opacity === undefined) ? 1 : l.opacity };

                SLOT_KEEP.forEach(function (k) {
                    if (l[k] !== undefined) {
                        n[k] = M.clone(l[k]);
                    }
                });

                return n;
            });
        });
        this.slotTarget = null;
        this.select([id]);
    };

    // A picture cut to cover the box (M.startCover()), kept as a new
    // picture: a JPEG when it came as one, else a PNG (M.startPictureType()).
    Editor.prototype.slotFill = function (box, src, name) {
        var self = this;

        this.picture(src).then(function (img) {
            var c = M.startCover(img.naturalWidth || 1, img.naturalHeight || 1, box.w, box.h), canvas = document.createElement('canvas');
            var png = M.startPictureType(name, src) === 'image/png';

            canvas.width = c.w;
            canvas.height = c.h;
            canvas.getContext('2d').drawImage(img, c.sx, c.sy, c.sw, c.sh, 0, 0, c.w, c.h);
            self.slotPut(box.id, canvas.toDataURL(png ? 'image/png' : 'image/jpeg', 0.92), String(name || '').replace(/\.[a-z0-9]+$/i, '') + (png ? '.png' : '.jpg'));
        }).catch(function () {
            self.showMessage(t('startPictureError'), true);
        });
    };

    // Picture from Files, and a picture from this computer, fill the box
    // being picked for; with none they add a layer as before.
    var addFilePicture = Editor.prototype.addFilePicture;

    Editor.prototype.addFilePicture = function (f) {
        var box = this.slotTargetLayer();

        if (box) {
            this.slotFill(box, f.url, f.name || '');
        } else {
            addFilePicture.call(this, f);
        }
    };

    var addPicture = Editor.prototype.addPicture;

    Editor.prototype.addPicture = function (file) {
        var self = this, box = this.slotTargetLayer(), reader;

        if (!box) {
            return addPicture.call(this, file);
        }

        reader = new FileReader();
        reader.onload = function () {
            self.slotFill(box, String(reader.result), file.name || '');
        };
        reader.readAsDataURL(file);
    };

    // Select's panel for a box: what it is for and Choose a picture, where
    // Files can be reached; its outline and fill stay as an svg layer's.
    var svgPanel = Editor.prototype.svgPanel;

    Editor.prototype.svgPanel = function (body, layers) {
        var self = this, box = (layers.length === 1) && isSlot(layers[0]) ? layers[0] : null;

        if (!box) {
            svgPanel.call(this, body, layers);

            return;
        }

        body.appendChild(section(t('startPicture'), el('div', { class: 'pgie-stslot' }, [
            el('p', { class: 'pgie-note', text: t('startPictureNote') }),
            (X.config().api && (this.saveMode !== 'callback')) ? el('button', { type: 'button', class: 'pgie-btn pgie-primary', onclick: function () { self.slotPick(box.id); } },
                [X.icon('image'), el('span', { text: t('startPictureChoose') })]) : null
        ])));
    };

    // The Image tool says which box the picture is for.
    var imagePanel = Editor.panels.image;

    Editor.panels.image = function (body) {
        if (this.slotTargetLayer()) {
            body.appendChild(X.part(null, [el('p', { class: 'pgie-note pgie-stfor', role: 'status', text: t('startPictureHint') })]));
        }

        imagePanel.call(this, body);
    };

    // Leaving the Image tool ends the picking.
    Editor.views.push(function () {
        if (this.slotTarget && (this.tool !== 'image') && (this.tool !== 'sticker')) {
            this.slotTarget = null;
        }
    });

    Editor.inits.push(function () {
        this.slotTarget = null;
    });
}(window.PgImageEditor.parts));
