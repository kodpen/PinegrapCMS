/**
 * Pinegrap - Enterprise Website Platform
 *
 * Image editor: text layers: typing in place, fonts, sizes, the letters' fill
 * (a colour, a gradient, a picture or hollow), a background box, outline,
 * one effect (a shadow, an echo or a splice) and highlights behind words.
 *
 * A part of window.PgImageEditor, bundled after pg_image_editor.js
 * (pg_js_bundles()); it hangs its code on the editor through
 * PgImageEditor.parts (docs/memory/ui/image-editor-parts.md).
 *
 * The stage and the saved overlay draw a text from one layout
 * (PgImageEditorModel.textLayout()) measured on one canvas, so what is seen
 * is what is saved (docs/memory/ui/image-editor-text.md).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2026 Erdal Güral. All rights reserved.
 * @license     Proprietary, see license-editors.txt
 */

(function (X) {
    'use strict';

    var Editor = X.Editor, M = X.M, SVGNS = X.SVGNS, find = X.find, t = X.t, el = X.el, icon = X.icon, button = X.button;
    var part = X.part, iconRow = X.iconRow, slideRow = X.slideRow;

    var FONTS = [['sans', 'textFontSans'], ['serif', 'textFontSerif'], ['hand', 'textFontHand'], ['display', 'textFontDisplay'], ['mono', 'textFontMono']];

    X.icons.textBold = 'M7 5h6a3.5 3.5 0 0 1 0 7H7zM7 12h7a3.5 3.5 0 0 1 0 7H7z';
    X.icons.textItalic = 'M10 5h8M6 19h8M14 5l-4 14';
    X.icons.textLeft = 'M4 6h16M4 10h10M4 14h16M4 18h10';
    X.icons.textCenter = 'M4 6h16M7 10h10M4 14h16M7 18h10';
    X.icons.textRight = 'M4 6h16M10 10h10M4 14h16M10 18h10';
    X.icons.markMarker = 'M9 15l-4 4h5l2-2M9 15l7.5-7.5a2.1 2.1 0 0 1 3 3L12 18zM14 7l3 3';
    X.icons.markBrush = 'M3.5 20.5c3.5 0 5.5-1.2 5.5-3.7a2.3 2.3 0 1 1 4.6 0M11.5 14.5L20 4.8a1.4 1.4 0 0 0-2-2L8.3 11.3';
    X.icons.markUnderline = 'M7 4v7a5 5 0 0 0 10 0V4M5 20h14';

    var measureCtx = null, metricsCache = {}, linked = {}, serial = 0;
    // Fields a style change deletes when it sets them empty.
    var CLEARED = ['bgGrad', 'grad', 'pic', 'hollow', 'echo', 'splice'];
    // The site's font families: null until asked, then a list.
    var siteFamilies = null;

    // ---- measuring ----

    // A canvas for letters, in the page's language: some fonts draw a
    // letter by its language (a small i drawn as a capital keeps its dot in
    // Turkish), and a canvas outside the page has none of its own.
    function textCanvas() {
        var c = document.createElement('canvas');

        c.lang = pageLanguage();

        return c;
    }

    function pageLanguage() {
        return (document.documentElement && document.documentElement.lang) || '';
    }

    function context() {
        if (!measureCtx) {
            measureCtx = textCanvas().getContext('2d');
        }

        return measureCtx;
    }

    function measure(font, s) {
        var g = context();

        g.font = font;

        return g.measureText(s).width;
    }

    // The font's own ascent and descent (one for every line), where the
    // browser tells them.
    function metrics(font, size) {
        if (!metricsCache[font]) {
            var g = context(), m;

            g.font = font;
            m = g.measureText('Hg');
            metricsCache[font] = (m.fontBoundingBoxAscent > 0) ? { ascent: m.fontBoundingBoxAscent, descent: m.fontBoundingBoxDescent || 0 } : { ascent: size * 0.8, descent: size * 0.2 };
        }

        return metricsCache[font];
    }

    function layout(l) {
        return M.textLayout(l, measure, metrics);
    }

    // Whether this computer has a font family: a text set in it is not as
    // wide as in each of three generic families alone. Asked once a page.
    var installed = {};

    function hasFamily(name) {
        if (installed[name] === undefined) {
            installed[name] = ['monospace', 'serif', 'sans-serif'].some(function (generic) {
                return measure('72px "' + name + '", ' + generic, 'mmMWQ@ilfj1') !== measure('72px ' + generic, 'mmMWQ@ilfj1');
            });
        }

        return installed[name];
    }

    // The weights a layer's font has here (M.textWeightDrawn()): a system
    // stack's from the families installed, a web font's from the faces its
    // stylesheet brought; those are read again after each load.
    var ranges = {};

    M.textRangeFrom(function (font, italic) {
        var key = font + (italic ? '|i' : ''), faces;

        if (!ranges[key]) {
            if (font.slice(0, 2) === 'g:') {
                faces = [];

                if (document.fonts && document.fonts.forEach) {
                    document.fonts.forEach(function (f) { faces.push(f); });
                }

                ranges[key] = M.textFaceRange(faces, M.textFamilyName(font.slice(2)), italic);
            } else {
                return M.textStackRange(font, hasFamily);
            }
        }

        return ranges[key];
    });

    // Whether every one of layers is in a font with one weight, so that a
    // choice of weight changes nothing that is seen.
    function oneWeight(layers) {
        return layers.length > 0 && layers.every(function (l) {
            var range = M.textRange(l);

            return !!range && (range.min === range.max);
        });
    }

    // The layout the stage draws, for other parts (outlines).
    Editor.prototype.textLayout = function (l) {
        return layout(l);
    };

    // ---- fonts ----

    // A site font comes from Google Fonts as on the site's pages: its
    // stylesheet is linked once, then the browser loads the face asked.
    function linkFamily(name) {
        if (!linked[name]) {
            linked[name] = new Promise(function (resolve) {
                var link = document.createElement('link');
                var faces = M.TEXT_WEIGHTS.map(function (w) { return '0,' + w; }).concat(['1,400', '1,700']).join(';');

                link.rel = 'stylesheet';
                link.href = 'https://fonts.googleapis.com/css2?family=' + encodeURIComponent(name) + ':ital,wght@' + faces + '&display=swap';
                link.onload = resolve;
                // The list is answered with the faces the family has; only
                // a request for one face alone it lacks is refused. Should
                // the list fail, the regular face is linked instead.
                link.onerror = function () {
                    var plain = document.createElement('link');

                    plain.rel = 'stylesheet';
                    plain.href = 'https://fonts.googleapis.com/css2?family=' + encodeURIComponent(name) + '&display=swap';
                    plain.onload = resolve;
                    plain.onerror = resolve;
                    document.head.appendChild(plain);
                };
                document.head.appendChild(link);
            });
        }

        return linked[name];
    }

    // The face a layer needs, loaded once per face and asked again for
    // the letters of a layer's text it was not asked for yet, so a second
    // text of one face in another part of the font (digits, then Cyrillic)
    // waits for that part too; the stage is drawn again when a part comes,
    // as the letters' widths change.
    Editor.prototype.loadTextFont = function (l) {
        var self = this, font = M.textFont(l), family = String(l.font || ''), key = font + '|' + family, face = this.textFonts[key], letters, name;

        if (!face) {
            name = (family.slice(0, 2) === 'g:') ? M.textFamilyName(family.slice(2)) : '';
            face = this.textFonts[key] = { asked: '', ready: (name ? linkFamily(name) : Promise.resolve()) };
        }

        letters = M.textFontLetters(face.asked, (face.asked === '') ? (l.text || 'Aa') : l.text);

        if (letters === '') {
            return face.ready;
        }

        face.asked += letters;
        face.ready = face.ready.then(function () {
            // The stylesheet is in: the font's weights can be told.
            ranges = {};

            return (document.fonts && document.fonts.load) ? document.fonts.load(font, letters) : null;
        }).catch(function () {
            // A face that does not load falls back to the next family.
            return null;
        }).then(function (faces) {
            ranges = {};

            if (faces && faces.length) {
                metricsCache = {};
                self.layersDirty = true;
                self.renderView();
            }

            // The panel's Bold and weight follow a font told only now.
            if (self.textOneShown && (self.textOneShown.on !== oneWeight(self.textOneShown.layers)) && self.textOneShown.body.isConnected) {
                self.renderPanel();
            }
        });

        return face.ready;
    };

    // The site's fonts (the families its styles load), asked once a page.
    Editor.prototype.siteFonts = function () {
        var self = this;

        if (siteFamilies) {
            return siteFamilies;
        }

        siteFamilies = [];

        if (X.config().api) {
            this.request({ action: 'text_fonts' }).then(function (res) {
                siteFamilies = (res && (res.status === 'success') && Array.isArray(res.fonts)) ? res.fonts.map(M.textFamilyName).filter(Boolean) : [];

                if (siteFamilies.length && (self.tool === 'text' || self.selectedTexts().length)) {
                    self.render();
                }
            }, function () {
                // No list: the system fonts only.
            });
        }

        return siteFamilies;
    };

    // ---- drawing ----

    function svg(tag, attrs) {
        var n = document.createElementNS(SVGNS, tag);

        Object.keys(attrs).forEach(function (k) {
            if ((attrs[k] !== null) && (attrs[k] !== undefined)) {
                n.setAttribute(k, String(attrs[k]));
            }
        });

        return n;
    }

    // A mark's rectangle (M.marksRects()) on the stage: a brush its rough
    // stroke (M.brushPath()), a marker and an underline a rounded band.
    function markNode(r) {
        if (r.kind === 'brush') {
            return svg('path', { d: M.brushPath(r, r.seed), fill: r.color });
        }

        return svg('rect', { x: r.x, y: r.y, width: r.w, height: r.h, rx: markRadius(r), fill: r.color });
    }

    // The corner of a marker's or an underline's band.
    function markRadius(r) {
        return Math.round(Math.min(r.w / 2, (r.kind === 'underline') ? r.h / 2 : r.h * 0.18) * 100) / 100;
    }

    // The marks on a canvas in the box's frame, as markNode() draws them.
    function drawMarks(g, lay, l) {
        M.marksRects(lay, l.marks).forEach(function (r) {
            g.fillStyle = r.color;

            if (r.kind === 'brush') {
                g.fill(new Path2D(M.brushPath(r, r.seed)));
                return;
            }

            g.beginPath();

            if (g.roundRect) {
                g.roundRect(r.x, r.y, r.w, r.h, markRadius(r));
            } else {
                g.rect(r.x, r.y, r.w, r.h);
            }

            g.fill();
        });
    }

    // A text on the stage. Its box keeps up with the layout (a face that
    // loaded later, another computer's widths) without an undo step; the
    // text being typed is left to the typing box, which shows its marks
    // and background from here.
    function textNode(l) {
        var lay = layout(l), fx = M.textEffects(l), box = M.textFit(l, lay), typing = !!(this.textEdit && (this.textEdit.id === l.id));
        var marks = lay.curve ? [] : M.marksRects(lay, l.marks);

        l.x = box.x;
        l.w = box.w;
        l.h = box.h;
        this.loadTextFont(l);

        if (typing && !marks.length) {
            return null;
        }

        var outer = svg('g', { opacity: ((l.opacity !== undefined) && (l.opacity < 1)) ? l.opacity : null });
        var g = svg('g', { transform: 'translate(' + l.x + ' ' + l.y + ')' + (l.rot ? ' rotate(' + l.rot + ' ' + (l.w / 2) + ' ' + (l.h / 2) + ')' : '') });

        // The shadow falls the same way whatever the text's angle: the filter
        // sits outside the turn.
        if (fx.shadow && !typing) {
            var id = 'pgie-ts-' + (++serial), filter = svg('filter', { id: id, x: '-50%', y: '-50%', width: '200%', height: '200%', 'color-interpolation-filters': 'sRGB' });

            filter.appendChild(svg('feDropShadow', { dx: fx.shadow.dx, dy: fx.shadow.dy, stdDeviation: fx.shadow.blur / 2, 'flood-color': fx.shadow.color }));
            outer.appendChild(filter);
            outer.setAttribute('filter', 'url(#' + id + ')');
        }

        // A typing text's background covers the letters typed so far; a
        // curved text has none.
        var back = lay.back || { x: 0, y: 0, w: lay.w, h: lay.h };

        if (l.bg && back.w && !lay.curve) {
            var bgGrad = M.gradNorm(l.bgGrad), paint = bgGrad ? X.gradNode({ w: lay.w, h: lay.h }, bgGrad) : null;

            if (paint) {
                g.appendChild(paint);
            }

            g.appendChild(svg('rect', { x: back.x, y: back.y, width: back.w, height: back.h, rx: fx.radius || null, fill: paint ? 'url(#' + paint.getAttribute('id') + ')' : l.bg }));
        }

        // The marks under the letters (and under an echo's copies).
        marks.forEach(function (r) { g.appendChild(markNode(r)); });

        if (typing) {
            outer.appendChild(g);

            return outer;
        }

        var fill = M.textFill(l), paint;

        // A picture that does not load leaves the letters in the text's
        // colour, as in the save (drawLetters()).
        if ((fill.kind === 'pic') && this.pictureLost(fill.pic.src)) {
            fill = { kind: 'color', color: l.color || '#000000' };
        }

        paint = (fill.kind === 'grad') || (fill.kind === 'pic');

        // A saved SVG is shown on computers with other fonts: it keeps the
        // weight chosen and forbids a made-up bold itself (svgText()).
        var inFile = !!this.svgWriting;
        var letterNode = function (extra) {
            var n = svg('text', Object.assign({
                'font-family': M.textFamily(l.font), 'font-size': lay.size, 'font-weight': inFile ? (Number(l.weight) || 400) : M.textWeightDrawn(l),
                'font-style': l.italic ? 'italic' : null, fill: (fill.kind === 'color') ? fill.color : 'none',
                stroke: fx.outline ? fx.outline.color : null, 'stroke-width': fx.outline ? fx.outline.width * 2 : null,
                'stroke-linejoin': fx.outline ? 'round' : null, 'paint-order': fx.outline ? 'stroke' : null
            }, extra || {}));

            n.style.whiteSpace = 'pre';

            if (inFile) {
                n.style.setProperty('font-synthesis-weight', 'none');

                // The file is read outside this page (textCanvas()).
                if (pageLanguage()) {
                    n.setAttribute('lang', pageLanguage());
                }
            }

            return n;
        };

        // Every letter into parent: a curved text a <text> per letter turned
        // on its own place of the arc (no textPath, which a saved SVG would
        // not keep), a straight one a <text> per line.
        var letters = function (parent, extra) {
            if (lay.curve) {
                lay.curve.letters.forEach(function (c) {
                    var n = letterNode(Object.assign({ x: Math.round(-c.w * 50) / 100, y: 0, transform: 'translate(' + c.x + ' ' + c.y + ')' + (c.a ? ' rotate(' + c.a + ')' : '') }, extra));

                    n.textContent = c.c;
                    parent.appendChild(n);
                });

                return;
            }

            lay.lines.forEach(function (line) {
                if (!line.text) {
                    return;
                }

                if (line.chars) {
                    var n = letterNode(extra);

                    line.chars.forEach(function (c) {
                        if (!c[0]) {
                            return;
                        }

                        var s = svg('tspan', { x: line.x + c[1], y: line.base });

                        s.textContent = c[0];
                        n.appendChild(s);
                    });
                    parent.appendChild(n);

                    return;
                }

                M.textStrings(line).forEach(function (p) {
                    var t = letterNode(Object.assign({ x: p.x, y: line.base }, extra));

                    t.textContent = p.text;
                    parent.appendChild(t);
                });
            });
        };

        var plain = { stroke: null, 'stroke-width': null, 'stroke-linejoin': null, 'paint-order': null };

        // The letters into parent: all (outline and fill), 'stroke' (the
        // outline alone) or 'fill' (the fill alone). A gradient or a
        // picture lies in the box's frame cut to the letters by a clip
        // path of them, so a curved text's turned letters show one
        // gradient or picture.
        var body = function (parent, mode) {
            var withStroke = !!fx.outline && (mode !== 'fill'), withFill = (mode !== 'stroke') && (fill.kind !== 'hollow');

            if (!paint) {
                if (withStroke || withFill) {
                    letters(parent, withFill ? (withStroke ? null : plain) : { fill: 'none' });
                }

                return;
            }

            if (withStroke) {
                letters(parent, { fill: 'none' });
            }

            if (!withFill) {
                return;
            }

            var clipId = 'pgie-tc-' + (++serial), clip = svg('clipPath', { id: clipId, clipPathUnits: 'userSpaceOnUse' }), cut = svg('g', { 'clip-path': 'url(#' + clipId + ')' });

            letters(clip, plain);
            parent.appendChild(clip);

            if (fill.kind === 'grad') {
                var grad = X.gradNode({ w: lay.w, h: lay.h }, fill.grad);

                parent.appendChild(grad);
                cut.appendChild(svg('rect', { x: -lay.size, y: -lay.size, width: lay.w + 2 * lay.size, height: lay.h + 2 * lay.size, fill: 'url(#' + grad.getAttribute('id') + ')' }));
            } else {
                var pic = svg('image', { x: 0, y: 0, width: lay.w, height: lay.h, preserveAspectRatio: 'xMidYMid slice' });

                pic.setAttribute('href', fill.pic.src);
                cut.appendChild(pic);
            }

            parent.appendChild(cut);
        };
        // A group moved by dx, dy in the text's turned frame.
        var moved = function (dx, dy, alpha) {
            return svg('g', { transform: 'translate(' + dx + ' ' + dy + ')', opacity: (alpha !== undefined) ? alpha : null });
        };

        if (fx.echo) {
            // The copies under the text, the farthest and faintest first:
            // the text's own letters, or the letters in the echo's colour.
            M.textEchoCopies(fx.echo).forEach(function (c) {
                var copy = moved(c.dx, c.dy, c.alpha);

                if (fx.echo.color) {
                    letters(copy, { fill: (fill.kind === 'hollow') ? 'none' : fx.echo.color, stroke: fx.outline ? fx.echo.color : null });
                } else {
                    body(copy, 'all');
                }

                g.appendChild(copy);
            });
            body(g, 'all');
        } else if (fx.splice) {
            // The fill moved, the outline where the letters are.
            var shift = moved(fx.splice.dx, fx.splice.dy), tint = spliceTint(l, fx, fill);

            if (tint) {
                letters(shift, Object.assign({}, plain, { fill: tint }));
            } else {
                body(shift, 'fill');
            }

            g.appendChild(shift);
            body(g, 'stroke');
        } else {
            body(g, 'all');
        }

        outer.appendChild(g);

        return outer;
    }

    // Whether the picture at src was asked for and did not load. The first
    // call asks for it, and draws the stage again when it does not come.
    Editor.prototype.pictureLost = function (src) {
        var self = this, lost = this.lostPictures = this.lostPictures || {};

        if (lost[src] === undefined) {
            lost[src] = false;
            this.picture(src).catch(function () {
                lost[src] = true;
                self.layersDirty = true;
                self.renderView();
            });
        }

        return lost[src];
    };

    // The flat colour a splice's moved fill takes: the splice's own, the
    // text's colour for a hollow text (which has no fill to move), else
    // none and the text's own fill moves.
    function spliceTint(l, fx, fill) {
        return fx.splice.color || ((fill.kind === 'hollow') ? (l.color || '#000000') : '');
    }

    // The layout's background on a canvas in the rotated space's units,
    // from the box's top left; a typing text's covers the letters typed
    // so far, a curved text has none.
    function drawBack(g, l, lay, fx) {
        var back = lay.back || { x: 0, y: 0, w: lay.w, h: lay.h };

        if (!l.bg || !back.w || lay.curve) {
            return;
        }

        g.fillStyle = M.gradNorm(l.bgGrad) ? X.gradPaint(g, { w: lay.w, h: lay.h }, M.gradNorm(l.bgGrad)) : l.bg;
        g.beginPath();

        if (fx.radius && g.roundRect) {
            g.roundRect(back.x, back.y, back.w, back.h, Math.min(fx.radius, back.w / 2, back.h / 2));
        } else {
            g.rect(back.x, back.y, back.w, back.h);
        }

        g.fill();
    }

    // The layout's letters on a canvas as drawBack() places them: mode
    // 'all' the outline under the letters (none on a hollow text),
    // 'stroke' the outline alone, 'fill' the letters alone. tint draws
    // outline and letters in one flat colour (an echo's or a splice's).
    // A gradient or a picture (img, loaded by ready()) fills the letters
    // on a canvas of their own, kept where they are by source-in and laid
    // over the outline: a curved text's letters are each turned, and a
    // canvas paint turns with the letter.
    function drawLetters(g, l, lay, fx, img, mode, tint) {
        var put = function (ctx, paint, line) {
            if (lay.curve) {
                // A curved text's letters, each turned on its place of the
                // arc (lay.curve, so put() is called once).
                lay.curve.letters.forEach(function (c) {
                    ctx.save();
                    ctx.translate(c.x, c.y);
                    ctx.rotate(c.a * Math.PI / 180);
                    paint(c.c, -c.w / 2, 0);
                    ctx.restore();
                });
            } else if (line.chars) {
                line.chars.forEach(function (c) { if (c[0]) { paint(c[0], line.x + c[1], line.base); } });
            } else {
                M.textStrings(line).forEach(function (p) { paint(p.text, p.x, line.base); });
            }
        };
        var lines = lay.curve ? [null] : lay.lines, fill = M.textFill(l), cover = !tint && ((fill.kind === 'grad') || ((fill.kind === 'pic') && !!img));
        var withStroke = !!fx.outline && (mode !== 'fill'), withFill = (mode === 'fill') || ((mode !== 'stroke') && (fill.kind !== 'hollow'));
        var fillLetters = function (ctx) {
            ctx.font = lay.font;
            ctx.textBaseline = 'alphabetic';
            ctx.textAlign = 'left';
            lines.forEach(function (line) { put(ctx, function (s, x, y) { ctx.fillText(s, x, y); }, line); });
        };

        g.font = lay.font;
        g.textBaseline = 'alphabetic';
        g.textAlign = 'left';

        if (withStroke) {
            g.strokeStyle = tint || fx.outline.color;
            g.lineWidth = fx.outline.width * 2;
            g.lineJoin = 'round';
            lines.forEach(function (line) { put(g, function (s, x, y) { g.strokeText(s, x, y); }, line); });
        }

        if (!withFill) {
            return;
        }

        if (!cover) {
            // A picture not loaded draws the letters in the text's colour.
            g.fillStyle = tint || ((fill.kind === 'color') ? fill.color : (l.color || '#000000'));
            fillLetters(g);
            return;
        }

        var f = textCanvas(), fg, r;

        f.width = g.canvas.width;
        f.height = g.canvas.height;
        fg = f.getContext('2d');
        fg.setTransform(g.getTransform());
        fg.fillStyle = '#000000';
        fillLetters(fg);
        fg.globalCompositeOperation = 'source-in';

        if (fill.kind === 'grad') {
            fg.fillStyle = X.gradPaint(fg, { w: lay.w, h: lay.h }, fill.grad);
            fg.fillRect(-lay.size, -lay.size, lay.w + 2 * lay.size, lay.h + 2 * lay.size);
        } else {
            r = M.textPicCover({ w: lay.w, h: lay.h }, img.naturalWidth || img.width, img.naturalHeight || img.height);
            fg.drawImage(img, r.x, r.y, r.w, r.h);
        }

        g.save();
        g.setTransform(1, 0, 0, 1, 0, 0);
        g.drawImage(f, 0, 0);
        g.restore();
    }

    // The whole text on a canvas: the background, then an echo's copies
    // under the letters (the farthest and faintest first) or a splice's
    // moved fill under the outline, as textNode() draws them.
    function drawBody(g, l, lay, fx, img) {
        var fill = M.textFill(l), m, copy, cg;

        drawBack(g, l, lay, fx);
        drawMarks(g, lay, l);

        if (fx.echo) {
            // The copy's letters once on a canvas of g's pixels, laid on at
            // each copy's place (its offset turned into g's pixels).
            copy = textCanvas();
            copy.width = g.canvas.width;
            copy.height = g.canvas.height;
            cg = copy.getContext('2d');
            m = g.getTransform();
            cg.setTransform(m);
            drawLetters(cg, l, lay, fx, img, 'all', fx.echo.color || '');
            M.textEchoCopies(fx.echo).forEach(function (c) {
                g.save();
                g.setTransform(1, 0, 0, 1, 0, 0);
                g.globalAlpha *= c.alpha;
                g.drawImage(copy, m.a * c.dx + m.c * c.dy, m.b * c.dx + m.d * c.dy);
                g.restore();
            });
            copy.width = copy.height = 0;
            drawLetters(g, l, lay, fx, img, 'all', '');
        } else if (fx.splice) {
            g.save();
            g.translate(fx.splice.dx, fx.splice.dy);
            drawLetters(g, l, lay, fx, img, 'fill', spliceTint(l, fx, fill));
            g.restore();
            drawLetters(g, l, lay, fx, img, 'stroke', '');
        } else {
            drawLetters(g, l, lay, fx, img, 'all', '');
        }
    }

    // A text on the save's canvas, drawn first on a canvas of its own so a
    // shadow falls from the whole text and the opacity covers background
    // and letters as one, as on the stage. Its box is fitted to the layout
    // as textNode() fits it (M.textFit(), the aligned side kept): a painter
    // with no stage (a picture drawn in the background, a download) gets a
    // document whose widths were estimated elsewhere, and drawing from the
    // stored x with the measured width would move centred and right
    // aligned texts by the difference. An echo's or a splice's letters
    // past the box widen the margin.
    function textPaint(g, l) {
        var lay = layout(l), box = M.textFit(l, lay), fx = M.textEffects(l), m = g.getTransform(), k = Math.hypot(m.a, m.b) || 1;
        var margin = lay.size + (fx.outline ? fx.outline.width : 0) + M.textEffectReach(fx), fw = lay.w + 2 * margin, fh = lay.h + 2 * margin;
        var c = textCanvas(), cg, fill, img;

        c.width = Math.max(1, Math.min(Math.ceil(fw * k), 16000));
        c.height = Math.max(1, Math.min(Math.ceil(fh * k), 16000));
        cg = c.getContext('2d');
        cg.setTransform(c.width / fw, 0, 0, c.height / fh, 0, 0);
        cg.translate(margin, margin);
        fill = M.textFill(l);
        img = (fill.kind === 'pic') ? this.pictures[fill.pic.src] : null;
        drawBody(cg, l, lay, fx, (img && img.complete && img.naturalWidth) ? img : null);

        // A canvas shadow is in the canvas's pixels, whatever the transform.
        var put = function (to) {
            if (fx.shadow) {
                to.shadowColor = fx.shadow.color;
                to.shadowBlur = fx.shadow.blur * k;
                to.shadowOffsetX = fx.shadow.dx * k;
                to.shadowOffsetY = fx.shadow.dy * k;
            }

            to.translate(box.x + lay.w / 2, box.y + lay.h / 2);
            to.rotate((l.rot || 0) * Math.PI / 180);
            to.drawImage(c, -lay.w / 2 - margin, -lay.h / 2 - margin, fw, fh);
        };
        var whole, wg;

        // The stage's filter casts the shadow from the opaque text and its
        // opacity covers both: a shadow cast at the opacity would show
        // through the clear letters. So the text and its shadow go on a
        // canvas of their own, laid on at the opacity.
        if (!fx.shadow || (g.globalAlpha >= 1)) {
            put(g);
            return;
        }

        whole = textCanvas();
        whole.width = g.canvas.width;
        whole.height = g.canvas.height;
        wg = whole.getContext('2d');
        wg.setTransform(m);
        put(wg);
        g.save();
        g.setTransform(1, 0, 0, 1, 0, 0);
        g.drawImage(whole, 0, 0);
        g.restore();
        whole.width = whole.height = 0;
    }

    // ---- typing in place ----

    // A new text with the style last chosen, its caret where the stage was
    // pressed; it joins the document with its first letter.
    Editor.prototype.newText = function (x, y) {
        var l = M.clone(this.textStyle), lay;

        l.size = this.textSize();
        l.type = 'text';
        l.text = '';
        l.rot = 0;
        l.opacity = 1;
        lay = layout(l);
        l.w = lay.w;
        l.h = lay.h;
        l.y = y - lay.h / 2;
        l.x = x - lay.pad - ((l.align === 'center') ? lay.w / 2 - lay.pad : ((l.align === 'right') ? lay.w - 2 * lay.pad : 0));

        return l;
    };

    // The size of a new text: the one chosen last, else a twelfth of the
    // picture's shorter side, so a small picture gets small letters.
    Editor.prototype.textSize = function () {
        var vr = this.viewRect();

        return this.textStyle.size || Math.max(12, Math.round(Math.min(vr.w, vr.h) / 12));
    };

    // Typing into layer l; a new one is l without an id.
    Editor.prototype.startTextEdit = function (l) {
        var self = this, area;

        this.endTextEdit();

        if (l.locked) {
            return;
        }

        area = el('textarea', { class: 'pgie-textedit', rows: '1', spellcheck: 'false', autocomplete: 'off', 'aria-label': t('layer_text'), placeholder: t('textPlaceholder') });
        area.value = l.text || '';
        this.textEdit = { id: l.id || null, layer: l, area: area, key: 'type-' + (++serial) };

        area.addEventListener('input', function () { self.typeText(area.value); });
        area.addEventListener('keydown', function (e) {
            // Escape and Ctrl+Enter end the typing; Enter is a new line.
            if ((e.key === 'Escape') || ((e.key === 'Enter') && (e.ctrlKey || e.metaKey))) {
                e.preventDefault();
                e.stopPropagation();
                self.endTextEdit();
                self.stage.focus({ preventScroll: true });
            } else if ((e.key === 'Tab') && !e.shiftKey && self.textTabStop()) {
                // Tab goes to the panel of the text, past the stage's other
                // controls, where it would end the typing.
                e.preventDefault();
                e.stopPropagation();
                self.textTabStop().focus();
            }
        });
        // A press in the box places the caret, not a new text.
        area.addEventListener('pointerdown', function (e) { e.stopPropagation(); });
        area.addEventListener('dblclick', function (e) { e.stopPropagation(); });
        // A press on the panel (a colour, a font) keeps the typing on.
        if (this.panel && !this.textPanelWatch) {
            this.textPanelWatch = true;
            this.panel.addEventListener('pointerdown', function () { self.textKeep = !!self.textEdit; }, true);
            // Shift+Tab on the panel's first control goes back to the text.
            this.panel.addEventListener('keydown', function (e) {
                if ((e.key === 'Tab') && e.shiftKey && self.textEdit && (e.target === self.textTabStop())) {
                    e.preventDefault();
                    e.stopPropagation();
                    self.textCaretBack();
                }
            });
        }

        // The Highlight button follows the caret and the selection, moved by
        // the mouse, the keys or a phone's handles. Browsers tell it on the
        // document or on the box itself, from where it bubbles.
        document.addEventListener('selectionchange', this.textEdit.moved = function () { self.showMarkAct(); });

        area.addEventListener('blur', function (e) {
            if (self.textKeep) {
                self.textKeep = false;
                return;
            }

            // The focus moved into the panel by a key keeps the typing on as
            // a press there does: its buttons work on the selected words.
            if (self.panel && e.relatedTarget && self.panel.contains(e.relatedTarget)) {
                return;
            }

            if (self.textEdit && (self.textEdit.area === area)) {
                self.endTextEdit();
            }
        });
        this.stage.appendChild(area);
        this.root.classList.add('pgie-typing');
        this.sel = l.id ? [l.id] : [];
        this.layersDirty = true;
        this.render();
        area.focus({ preventScroll: true });
        area.setSelectionRange(area.value.length, area.value.length);
    };

    // A letter typed: the first adds the new layer, the rest change it; the
    // whole typing is one undo step.
    Editor.prototype.typeText = function (value) {
        var ed = this.textEdit;

        if (!ed) {
            return;
        }

        if (!ed.id) {
            if (value === '') {
                return;
            }

            this.change(function (doc) {
                var l = M.clone(ed.layer);

                l.id = M.newId(doc);
                l.text = value;
                ed.id = l.id;
                doc.layers.push(l);
            }, ed.key, true);
            this.sel = [ed.id];
            this.renderPanel();
        } else {
            this.change(function (doc) {
                var l = find(doc, ed.id), marks;

                if (l) {
                    // The marks follow the edit; an emptied one goes.
                    if (l.marks) {
                        marks = M.marksAfterEdit(l.text, value, l.marks);

                        if (marks.length) {
                            l.marks = marks;
                        } else {
                            delete l.marks;
                        }
                    }

                    l.text = value;
                }
            }, ed.key, true);
        }

        ed.layer = this.layer(ed.id) || ed.layer;
        this.showMarkAct();
    };

    // The end of typing: a text left empty goes away.
    Editor.prototype.endTextEdit = function () {
        var ed = this.textEdit, l;

        if (!ed) {
            return;
        }

        this.textEdit = null;
        document.removeEventListener('selectionchange', ed.moved);
        // A panel press that ended no blur must not swallow the next
        // typing's blur.
        this.textKeep = false;
        this.root.classList.remove('pgie-typing');

        if (ed.area.parentNode) {
            ed.area.parentNode.removeChild(ed.area);
        }

        this.history.key = null;
        this.layersDirty = true;
        l = ed.id ? this.layer(ed.id) : null;

        if (l && !String(l.text || '').trim()) {
            this.sel = this.sel.filter(function (id) { return id !== ed.id; });
            this.change(function (doc) {
                doc.layers = doc.layers.filter(function (o) { return o.id !== ed.id; });
            });
            return;
        }

        this.render();
    };

    // The typing box over the layer in the same letters at the view's zoom.
    Editor.prototype.placeTextEdit = function () {
        var ed = this.textEdit;

        if (!ed || !this.ready) {
            return;
        }

        // A curved text is typed straight, its box kept round the curve's
        // middle (M.textFit()); it bends again when the typing ends.
        var l = (ed.id && this.layer(ed.id)) || ed.layer, lay = layout(Object.assign({}, M.textShown(l, t('textPlaceholder')), { arc: 0 })), fx = M.textEffects(l), box = M.textFit(l, lay);
        var v = this.view, vr = this.viewRect(), k = v.k, s = ed.area.style;

        s.left = (v.x + (box.x - vr.x) * k) + 'px';
        s.top = (v.y + (box.y - vr.y) * k) + 'px';
        s.width = Math.ceil(lay.w * k + 2) + 'px';
        s.height = Math.ceil(lay.h * k) + 'px';
        s.padding = (lay.pad * k) + 'px';
        s.font = (l.italic ? 'italic ' : '') + M.textWeightDrawn(l) + ' ' + (lay.size * k) + 'px ' + M.textFamily(l.font);
        s.lineHeight = (lay.lineHeight * k) + 'px';
        s.letterSpacing = ((Number(l.spacing) || 0) * lay.size * k) + 'px';
        s.textAlign = l.align || 'left';
        // The letters being typed in their fill's main colour: a gradient's
        // first stop; a hollow text shows its outline alone.
        var fill = M.textFill(l);

        s.color = (fill.kind === 'hollow') ? 'transparent' : ((fill.kind === 'grad') ? fill.grad.stops[0].color : (l.color || '#000000'));
        // A highlighted text's background and marks are drawn under the box
        // by textNode().
        s.background = (M.textMarks(l.marks).length && !M.textArc(l.arc)) ? 'transparent' : ((l.bg && M.gradNorm(l.bgGrad)) ? M.gradCss(l.bgGrad) : (l.bg || 'transparent'));
        s.borderRadius = (fx.radius * k) + 'px';
        s.transform = l.rot ? 'rotate(' + l.rot + 'deg)' : '';
        s.webkitTextStroke = fx.outline ? (fx.outline.width * k) + 'px ' + fx.outline.color : '';
        s.opacity = String((l.opacity === undefined) ? 1 : l.opacity);
    };

    // ---- the tool ----

    // A press with the Text tool: a handle or a layer selects, moves and
    // sizes it as Select does (a layer that is not a text leaves the panel
    // with nothing to set); an empty spot or the picture (its erased and
    // adjusted areas included) starts a new text. A press while typing only
    // ends the typing.
    Editor.prototype.textDown = function (e) {
        if (this.textEdit) {
            this.endTextEdit();
            return;
        }

        var p = this.toDoc(e.clientX, e.clientY), h = e.target.getAttribute && e.target.getAttribute('data-h');
        var hit = M.hitLayer(this.doc, p[0], p[1], 4 / this.view.k, function (l, q, slack) {
            var type = Editor.layerTypes[l.type] || {};

            return !type.fixed && ((l.type === 'text') || !type.hit || type.hit(l, q, slack));
        }, this.pickedReach(e));

        if (h || hit) {
            this.startDrag(e);
            return;
        }

        e.preventDefault();
        this.startTextEdit(this.newText(p[0], p[1]));
    };

    // A double click with the Text tool types into the text there, else
    // starts a new one; the view does not zoom.
    Editor.prototype.textDouble = function (e) {
        var p = this.toDoc(e.clientX, e.clientY);

        if (!this.editLayer(e)) {
            this.startTextEdit(this.newText(p[0], p[1]));
        }

        return true;
    };

    // A new text in the middle of the view, from the panel's button: the
    // box, the hint's width till a letter is typed, centred.
    Editor.prototype.addTextMiddle = function () {
        var vr = this.viewRect(), l = this.newText(vr.x + vr.w / 2, vr.y + vr.h / 2);

        l.x = M.textMiddleX(l, layout(M.textShown(l, t('textPlaceholder'))), vr.x + vr.w / 2);
        this.startTextEdit(l);
    };

    Editor.prototype.selectedTexts = function () {
        return this.selected().filter(function (l) { return l.type === 'text'; });
    };

    // A style change: to the selected texts (or the one being typed) and to
    // the next new one.
    Editor.prototype.setTextStyle = function (patch, key, viewOnly) {
        var self = this, ed = this.textEdit, texts = this.selectedTexts(), ids = texts.filter(function (l) { return !l.locked; }).map(function (l) { return l.id; });

        // Refused by locked texts alone, it is not the next text's either.
        if (texts.length && !ids.length) {
            return;
        }

        // A gradient background or a fill taken away leaves no field.
        var gone = function (k) { return (CLEARED.indexOf(k) >= 0) && !patch[k]; };

        Object.keys(patch).forEach(function (k) {
            [self.textStyle].concat((ed && !ed.id) ? [ed.layer] : []).forEach(function (o) {
                if (gone(k)) {
                    delete o[k];
                } else {
                    o[k] = M.clone(patch[k]);
                }
            });
        });

        if (ids.length) {
            this.change(function (doc) {
                ids.forEach(function (id) {
                    var l = find(doc, id);

                    Object.keys(patch).forEach(function (k) {
                        if (gone(k)) {
                            delete l[k];
                        } else {
                            l[k] = M.clone(patch[k]);
                        }
                    });
                });
            }, key || null, viewOnly);
        } else if (!viewOnly) {
            this.renderPanel();
        }

        this.placeTextEdit();

        // A button pressed while typing gives the caret back to the text.
        if (ed && !viewOnly && (this.textEdit === ed)) {
            ed.area.focus({ preventScroll: true });
        }
    };

    // A slider row (X.slideRow()): range [min, max, step], now the value,
    // unit beside the typed value, to(n) the change. It moves the texts as
    // one undo step; letting go or a typed value ends it.
    Editor.prototype.textSlider = function (label, range, now, unit, to, key) {
        var self = this;

        return slideRow({ label: label, min: range[0], max: range[1], step: range[2] || 1, value: now, unit: unit,
            input: function (n) { self.setTextStyle(to(n), key, true); },
            change: function () { self.history.key = null; } });
    };

    // A colour of the core's palette (X.swatches()); its transparent
    // dot is none ('' or null by the field).
    function colorOrNone(c) {
        return (c === 'transparent') ? '' : c;
    }

    // A length kept in parts of the text's size, shown and moved in px.
    function pxOf(v, size) {
        return Math.round((Number(v) || 0) * size);
    }

    // The text controls: for the selected texts, else for the next new one.
    // Each is a part (image-editor-panel-parts.md): colour, font with its
    // size, format and alignment, background, then Details folded.
    Editor.prototype.textControls = function (body, layers) {
        var self = this, l = (layers && layers[0]) || this.textStyle, size = Number(l.size) || this.textSize(), weight = Number(l.weight) || 400;
        var texts = (layers && layers.length) ? layers : [l], one = oneWeight(texts);
        var set = function (patch, key, viewOnly) { self.setTextStyle(patch, key, viewOnly); };
        var fonts = el('div', { class: 'pgie-fonts', role: 'group', 'aria-label': t('textFont') }), chosen = '';
        var align = l.align || 'left';

        this.textOneShown = { on: one, layers: texts, body: body };
        this.textFillParts(l, set).forEach(function (node) { body.appendChild(node); });

        var site = this.siteFonts();

        // The site's fonts, then the Google families chosen last
        // (pg_image_editor_fonts.js) that are not among them. A tile shows
        // the face; its name is the tooltip and the head's value when chosen.
        FONTS.map(function (f) {
            return { value: f[0], label: t(f[1]) };
        }).concat(site.concat((this.recentFonts ? this.recentFonts() : []).filter(function (name) {
            return site.indexOf(name) < 0;
        })).map(function (name) {
            return { value: 'g:' + name, label: name, site: true };
        })).forEach(function (f) {
            var on = (l.font === f.value), sample = el('b', { text: 'Aa', 'aria-hidden': 'true' });

            sample.style.fontFamily = M.textFamily(f.value);

            if (f.site) {
                self.loadTextFont({ font: f.value, size: 20, weight: 400, text: 'Aa' });
            }

            if (on) {
                chosen = f.label;
            }

            fonts.appendChild(el('button', { type: 'button', class: 'pgie-font' + (on ? ' on' : ''), 'aria-pressed': on ? 'true' : 'false', title: f.label, 'aria-label': f.label,
                onclick: function () { set({ font: f.value }); } }, [sample]));
        });

        body.appendChild(part(t('textFont'), [
            X.arrowKeys(fonts),
            this.fontSheetButton ? this.fontSheetButton(l.font) : null,
            this.textSlider(t('textSize'), [4, Math.max(200, Math.round(Math.max(this.viewRect().h * 0.6, size)))], Math.round(size), 'px', function (n) { return { size: n }; }, 'text-size'),
            // The bend in degrees, its notch at 0 (straight); a minus bends downward.
            slideRow({ label: t('textCurve'), min: -360, max: 360, step: 1, value: Math.round(M.textArc(l.arc)), unit: '°', signed: true,
                input: function (n) { set({ arc: n }, 'text-curve', true); },
                change: function () { self.history.key = null; } })
        ], chosen || (/^g:/.test(String(l.font || '')) ? String(l.font).slice(2) : '')));

        body.appendChild(part(t('textStyle'), [el('div', { class: 'pgie-two' }, [
            iconRow(t('textStyle'), [
                { icon: 'textBold', label: t('textBold'), on: (one ? M.textRange(l).max : weight) >= 600, off: one, title: one ? t('textOneWeight') : '', onClick: function () { set({ weight: (weight >= 600) ? 400 : 700 }); } },
                { icon: 'textItalic', label: t('textItalic'), on: !!l.italic, onClick: function () { set({ italic: !l.italic }); } }
            ]),
            iconRow(t('textStyle'), [['left', 'textAlignLeft', 'textLeft'], ['center', 'textAlignCenter', 'textCenter'], ['right', 'textAlignRight', 'textRight']].map(function (a) {
                return { icon: a[2], label: t(a[1]), on: align === a[0], onClick: function () { set({ align: a[0] }); } };
            }))
        ]), one ? el('p', { class: 'pgie-note', text: t('textOneWeight') }) : null]));

        // The background is the Fill part (pg_image_editor_fill.js): none,
        // a colour or a gradient (bgGrad over the colour kept in bg).
        var bgGrad = l.bg ? M.gradNorm(l.bgGrad) : null;

        this.fillPart(t('textBackground'), { fill: bgGrad ? 'gradient' : (l.bg ? 'solid' : 'none'), color: l.bg || '#ffffff', grad: bgGrad }, function (field, value, live) {
            if (field === 'grad') {
                set({ bgGrad: M.clone(value) }, live ? 'text-bg-grad' : null, live);
            } else if (value === 'none') {
                set({ bg: null, bgGrad: null });
            } else {
                set({ bg: l.bg || '#ffffff', bgGrad: (value === 'gradient') ? M.clone(M.gradNorm(self.textStyle.bgGrad) || M.GRAD_DEFAULT) : null });
            }
        }, {
            kinds: [['none', t('fillNone')], ['solid', t('fillSolid')], ['gradient', t('fillGradient')]],
            solid: function () {
                return X.swatches(t('fillSolid'), l.bg, function (c, live) { set({ bg: colorOrNone(c) || '#ffffff' }, live ? 'text-bg' : null, live); });
            }
        }).forEach(function (node) { body.appendChild(node); });

        this.textEffectParts(l, set).forEach(function (node) { body.appendChild(node); });
        this.textHighlightParts(l).forEach(function (node) { body.appendChild(node); });

        body.appendChild(part(null, [el('button', { type: 'button', class: 'pgie-fold' + (this.textMore ? ' on' : ''), 'aria-expanded': this.textMore ? 'true' : 'false', onclick: function () {
            self.textMore = !self.textMore;
            self.renderPanel();
        } }, [el('span', { text: t('details') }), icon('chev')])].concat(this.textMore ? this.textDetails(l, set, one) : [])));

        if (this.textMore) {
            this.textEffects(body, l, set);
        }
    };

    // The letters' fill, the Fill part (pg_image_editor_fill.js) with the
    // text's tiles: Color, Gradient (grad), Picture (pic, a file chosen in
    // Import's picker, offered where Files can be listed and never on an
    // opened SVG file, whose save keeps no such picture) and Hollow (the
    // outline alone). Color and Hollow show the colour control: a hollow
    // text without an outline draws it in the text's colour.
    Editor.prototype.textFillParts = function (l, set) {
        var self = this, fill = M.textFill(l), none = { grad: null, pic: null, hollow: null };
        var kind = { grad: 'gradient', pic: 'picture', hollow: 'hollow' }[fill.kind] || 'solid';
        var kinds = [['solid', t('fillSolid')], ['gradient', t('fillGradient')]], parts, tile;
        var color = function () {
            return X.swatches(t('textColor'), l.color, function (c, live) { set({ color: c }, live ? 'text-color' : null, live); });
        };
        var pick = function () {
            self.openImportFiles(function (f) {
                self.picture(f.url).then(function () {
                    set(Object.assign({}, none, { pic: M.textPic({ fileId: f.id, src: f.url, name: f.name }) }));
                }, function () {
                    self.showMessage(t('stickerFilesError'), true);
                });
            });
        };

        if ((this.importApi() && !this.svgFileId) || (kind === 'picture')) {
            kinds.push(['picture', t('fillPicture')]);
        }

        kinds.push(['hollow', t('fillHollow')]);

        parts = this.fillPart(t('textColor'), { fill: kind, color: l.color || '#000000', grad: fill.grad || null }, function (field, value, live) {
            if (field === 'grad') {
                set(Object.assign({}, none, { grad: M.clone(value) }), live ? 'text-grad' : null, live);
            } else if (value === 'gradient') {
                set(Object.assign({}, none, { grad: M.clone(M.GRAD_DEFAULT) }));
            } else if (value === 'hollow') {
                set(Object.assign({}, none, { hollow: true }));
            } else if (value === 'picture') {
                if (self.importApi()) {
                    pick();
                }
            } else {
                set(none);
            }
        }, { kinds: kinds, solid: color });

        // The Picture tile shows the chosen picture; its row names the file
        // and opens the picker again.
        if (fill.kind === 'pic') {
            tile = parts[0].querySelector('[data-fill="picture"] i');

            if (tile) {
                tile.style.background = 'center / cover no-repeat url("' + fill.pic.src.replace(/["\\\n]/g, '') + '")';
                tile.style.border = '0';
            }

            parts[0].appendChild(el('button', { type: 'button', class: 'pgie-rowbtn', disabled: !this.importApi(), onclick: pick }, [
                el('span', {}, [el('b', { text: t('fillChoosePicture') }), el('small', { text: fill.pic.name || fill.pic.src.split('/').pop() })]),
                icon('import')
            ]));
        }

        if (kind === 'hollow') {
            parts.push(color());
        }

        return parts;
    };

    // Under Details, in its part: weight, line height, letter spacing, the
    // background's padding and corners. Lengths are kept in parts of the
    // size and shown in px. A font with one weight (one) shows that weight
    // and offers no other.
    Editor.prototype.textDetails = function (l, set, one) {
        var size = Number(l.size) || this.textSize(), rows = [];
        var weights = el('select', { class: 'pgie-input pgie-textweight', 'aria-label': t('textWeight'), disabled: !!one, title: one ? t('textOneWeight') : null });
        var shown = one ? M.textRange(l).max : (Number(l.weight) || 400);
        var inSize = function (field) { return function (n) { var o = {}; o[field] = n / size; return o; }; };

        M.TEXT_WEIGHTS.forEach(function (w) {
            weights.appendChild(el('option', { value: String(w), text: t('textWeight' + w), selected: shown === w }));
        });
        weights.addEventListener('change', function () { set({ weight: Number(weights.value) }); });
        rows.push(el('div', { class: 'pgie-slide' }, [el('span', { text: t('textWeight') }), weights]));

        rows.push(this.textSlider(t('textLineHeight'), [80, 300, 5], Math.round((Number(l.lineHeight) || 1.25) * 100), '%', function (n) { return { lineHeight: n / 100 }; }, 'text-line'));
        rows.push(this.textSlider(t('textSpacing'), [Math.round(-0.1 * size), Math.max(1, Math.round(0.5 * size))], pxOf(l.spacing, size), 'px', inSize('spacing'), 'text-spacing'));

        if (l.bg) {
            rows.push(this.textSlider(t('textPadding'), [0, Math.max(1, Math.round(size))], pxOf(l.pad, size), 'px', inSize('pad'), 'text-pad'));
            rows.push(this.textSlider(t('textRadius'), [0, Math.max(1, Math.round(size))], pxOf(l.radius, size), 'px', inSize('radius'), 'text-radius'));
        }

        return rows;
    };

    // The rest of Details, each a part: outline with its width, then the
    // core's Shadow part (pg_image_editor_shadow.js), its lengths kept in
    // parts of the size and shown in px.
    Editor.prototype.textEffects = function (body, l, set) {
        var size = Number(l.size) || this.textSize(), outline = l.outline || null;
        var outlinePart = X.swatches(t('textOutline'), outline ? outline.color : 'transparent', function (c, live) {
            c = colorOrNone(c);
            set({ outline: c ? { color: c, width: outline ? outline.width : 0.04 } : null }, live ? 'text-outline-color' : null, live);
        }, { transparent: true });

        if (outline) {
            outlinePart.appendChild(this.textSlider(t('textOutlineWidth'), [Math.max(1, Math.round(0.01 * size)), Math.max(2, Math.round(0.2 * size))], Math.max(1, pxOf(outline.width || 0.04, size)), 'px', function (n) {
                return { outline: { color: outline.color, width: n / size } };
            }, 'text-outline'));
        }

        body.appendChild(outlinePart);
    };

    // The "Aa" a tile of the Effects part draws in its effect, in the
    // panel's ink so it reads in both themes.
    var EFFECT_LOOKS = {
        none: '',
        soft: 'text-shadow: 1px 2px 3px color-mix(in srgb, currentColor 55%, transparent)',
        hard: 'text-shadow: 2px 2px 0 color-mix(in srgb, currentColor 45%, transparent)',
        glow: 'text-shadow: 0 0 4px color-mix(in srgb, currentColor 70%, transparent)',
        echo: 'text-shadow: 2px 2px 0 color-mix(in srgb, currentColor 60%, transparent), 4px 4px 0 color-mix(in srgb, currentColor 35%, transparent), 6px 6px 0 color-mix(in srgb, currentColor 15%, transparent)',
        splice: '-webkit-text-fill-color: transparent; -webkit-text-stroke: 1px currentColor; text-shadow: 2px 2px 0 color-mix(in srgb, currentColor 45%, transparent)'
    };

    // The Effects part: one effect at a time, as tiles None, Soft, Hard,
    // Glow (the shadow's kinds), Echo and Splice. With one chosen, its
    // Details fold (this.shadowMore, shared with the Shadow part): a
    // shadow's rows from the core's Shadow part (pg_image_editor_shadow.js),
    // an echo's Copies, Distance, Angle and colour, a splice's Distance,
    // Angle and colour. Lengths are kept in parts of the size and shown
    // in px; a colour left clear draws the text's own letters (an echo)
    // or moves the text's own fill (a splice).
    Editor.prototype.textEffectParts = function (l, set) {
        var self = this, size = Number(l.size) || this.textSize(), kind = M.textEffectKind(l), scrubbed = false, head, tiles, out;
        var off = { shadow: null, echo: null, splice: null };
        var kinds = [['none', t('textEffectNone')], ['soft', t('shadowSoft')], ['hard', t('shadowHard')], ['glow', t('shadowGlow')], ['echo', t('textEcho')], ['splice', t('textSplice')]];
        var chosen = kinds.filter(function (k) { return k[0] === kind; })[0];
        var pick = function (k) {
            var patch = Object.assign({}, off);

            if ((k === 'echo') || (k === 'splice')) {
                patch[k] = M.clone(M.TEXT_EFFECT_READY[k]);
            } else if (k !== 'none') {
                patch.shadow = M.shadowReady(k, 1);
            }

            set(patch);
        };

        tiles = X.ratioTiles(t('textEffects'), kinds.map(function (k) {
            var on = (k[0] === kind);

            return el('button', { type: 'button', class: 'pgie-ratio' + (on ? ' on' : ''), 'aria-pressed': on ? 'true' : 'false', 'data-effect': k[0],
                onclick: function () {
                    if (!on) {
                        pick(k[0]);
                    }
                } }, [
                el('span', { class: 'pgie-ratio-shape' }, [el('b', { class: 'pgie-fxtile', text: 'Aa', style: EFFECT_LOOKS[k[0]] || null, 'aria-hidden': 'true' })]),
                el('span', { text: k[1] })
            ]);
        }), true);
        head = part(t('textEffects'), [tiles], chosen[1]);
        head.classList.add('pgie-effects-part');
        out = [head];

        if (kind === 'none') {
            return out;
        }

        if ((kind !== 'echo') && (kind !== 'splice')) {
            // A shadow: the Shadow part's fold and rows, its tiles left out.
            return out.concat(this.shadowParts(M.shadowScale(M.shadowNorm(l.shadow), size), size, function (next, live) {
                set({ shadow: next ? M.shadowScale(next, 1 / size) : null }, live ? 'text-shadow' : null, live);
            }).map(function (n, i) {
                var fold = i ? null : n.querySelector('.pgie-fold');

                if (fold) {
                    head.appendChild(fold);
                }

                return i ? n : null;
            }).filter(Boolean));
        }

        head.appendChild(el('button', { type: 'button', class: 'pgie-fold' + (this.shadowMore ? ' on' : ''), 'aria-expanded': this.shadowMore ? 'true' : 'false', onclick: function () {
            self.shadowMore = !self.shadowMore;
            self.renderPanel();
        } }, [el('span', { text: t('details') }), icon('chev')]));

        if (!this.shadowMore) {
            return out;
        }

        var now = (kind === 'echo') ? M.textEcho(l.echo) : M.textSplice(l.splice);
        var polar = M.shadowPolar({ dx: now.dx * size, dy: now.dy * size }), top = Math.max(4, Math.round(size * M.TEXT_EFFECT_REACH));
        var put = function (fields, live) {
            var o = {};

            o[kind] = Object.assign({}, now, fields);

            if (!o[kind].color) {
                delete o[kind].color;
            }

            set(o, live ? 'text-effect' : null, live);
        };
        var at = function (distance, angle) {
            var p = M.shadowAt({}, distance, angle);

            return { dx: Math.round(p.dx / size * 10000) / 10000, dy: Math.round(p.dy / size * 10000) / 10000 };
        };
        var done = function () {
            if (scrubbed) {
                scrubbed = false;
                self.history.key = null;
                self.render();
            }
        };
        var slide = function (label, value, min, max, unit, next) {
            return slideRow({ label: label, min: min, max: Math.max(max, Math.ceil(value)), step: 1, value: Math.round(value), unit: unit,
                input: function (v) {
                    scrubbed = true;
                    put(next(v), true);
                },
                change: done });
        };
        var rows = [];

        out.push(X.swatches(t('shadowColor'), now.color || 'transparent', function (c, live) {
            put({ color: colorOrNone(c) || '' }, live);

            if (!live) {
                self.history.key = null;
            }
        }, { transparent: true }));

        if (kind === 'echo') {
            rows.push(slide(t('textEchoCopies'), now.count, 1, M.TEXT_ECHO_MAX, '', function (v) { return { count: v }; }));
        }

        rows.push(slide(t('shadowDistance'), polar.distance, 1, top, 'px', function (v) { return at(v, polar.angle); }));
        rows.push(el('div', { class: 'pgie-slide' }, [el('span', { text: t('shadowAngle'), title: t('shadowAngle') }), el('span', { 'aria-hidden': 'true' }), X.numField({ value: polar.angle, label: t('shadowAngle'), unit: '°', min: 0, max: 359, small: true,
            live: function (v) {
                scrubbed = true;
                put(at(polar.distance, v), true);
            },
            change: function (v) {
                if (scrubbed) {
                    done();
                    return;
                }

                put(at(polar.distance, v), false);
                self.history.key = null;
            } })]));
        out.push(part(null, rows));

        return out;
    };

    // What Highlight works on while typing (M.textMarkAt()): the selection,
    // else the word at the caret, and whether it is marked; null for none.
    Editor.prototype.textMarkNow = function () {
        var ed = this.textEdit, a = ed && ed.area, l = ed && ed.id && this.layer(ed.id);

        return l ? M.textMarkAt(a.value, l.marks, M.textCharAt(a.value, a.selectionStart), M.textCharAt(a.value, a.selectionEnd)) : null;
    };

    // The Highlight button as its next press acts: pressed and "Remove
    // highlight" where the selection or the word at the caret is marked.
    Editor.prototype.showMarkAct = function () {
        var b = this.markButton, now, on, label;

        if (!b) {
            return;
        }

        now = this.textMarkNow();
        on = !!(now && now.marked);
        label = t(on ? 'textMarkRemove' : 'textHighlight');

        // Told on every move of the caret: written only when it changed.
        if (b.on !== on) {
            b.on = on;
            b.node.classList.toggle('on', on);
            b.node.setAttribute('aria-pressed', on ? 'true' : 'false');
            b.label.textContent = label;

            if (!b.node.disabled) {
                b.node.title = label;
            }
        }
    };

    // New marks for the text being typed, one undo step. caret is where the
    // caret goes (in the text box's units) with nothing selected, as the
    // selection's colour would cover a mark just made; without it the caret
    // and the selection stay where they were.
    Editor.prototype.setTextMarks = function (marks, caret) {
        var ed = this.textEdit, a = ed && ed.area, start, end;

        if (!ed || !ed.id) {
            return;
        }

        start = (caret === undefined) ? a.selectionStart : caret;
        end = (caret === undefined) ? a.selectionEnd : caret;
        this.change(function (doc) {
            var l = find(doc, ed.id);

            if (!l) {
                return;
            }

            if (marks.length) {
                l.marks = marks;
            } else {
                delete l.marks;
            }
        });
        ed.layer = this.layer(ed.id) || ed.layer;
        this.placeTextEdit();

        if (this.textEdit === ed) {
            a.focus({ preventScroll: true });
            a.setSelectionRange(start, end);
            this.showMarkAct();
        }
    };

    // The Highlight part: the kinds (Highlighter, Brush, Underline) as an
    // icon row, the colour control and the Highlight button. While typing
    // the button marks the selection or the word at the caret, or clears
    // the marks it meets, and reads which of the two (showMarkAct());
    // otherwise it is off with its hint as the tooltip. A kind or a colour chosen is kept for the next mark; a mark
    // is restyled by clearing it and marking again. Not on a curved text.
    Editor.prototype.textHighlightParts = function (l) {
        var self = this, ed = this.textEdit, style = this.markStyle, colorPart;
        var typing = !!(ed && ed.id && (ed.id === l.id));
        var color = style.color || M.TEXT_MARK_COLORS[style.kind];

        if (M.textArc(l.arc)) {
            return [];
        }

        var kinds = iconRow(t('textHighlight'), [['marker', 'textMarkMarker', 'markMarker'], ['brush', 'textMarkBrush', 'markBrush'], ['underline', 'textMarkUnderline', 'markUnderline']].map(function (k) {
            return { icon: k[2], label: t(k[1]), on: style.kind === k[0], onClick: function () {
                style.kind = k[0];
                style.color = null;
                self.renderPanel();
                self.textCaretBack();
            } };
        }));

        colorPart = X.swatches(t('textMarkColor'), color, function (c, moving) {
            style.color = c;

            if (!moving) {
                self.renderPanel();
                self.textCaretBack();
            }
        });

        var label = el('span', { text: t('textHighlight') });
        var press = el('button', { type: 'button', class: 'pgie-btn pgie-soft pgie-markact', disabled: !typing, 'aria-pressed': 'false', title: typing ? t('textHighlight') : t('textMarkHint'), onclick: function () {
            var r = self.textMarkNow(), now = (self.textEdit && self.layer(self.textEdit.id)) || {};

            if (!r) {
                self.textCaretBack();
                return;
            }

            self.setTextMarks(M.marksToggle(now.marks, r.from, r.to, style.kind, style.color || M.TEXT_MARK_COLORS[style.kind]),
                r.marked ? undefined : M.textUnitAt(now.text, r.to));
        } }, [icon('markMarker'), label]);

        this.markButton = { node: press, label: label, on: false };
        this.showMarkAct();
        colorPart.appendChild(press);

        return [part(t('textHighlight'), [kinds], t({ marker: 'textMarkMarker', brush: 'textMarkBrush', underline: 'textMarkUnderline' }[style.kind])), colorPart];
    };

    // The panel's first control the Tab key stops at; null with none in
    // sight (a phone's closed sheet).
    Editor.prototype.textTabStop = function () {
        return this.panelControls().nodes.filter(function (n) { return !n.disabled && (n.tabIndex >= 0) && n.getClientRects().length; })[0] || null;
    };

    // A panel button pressed while typing gives the caret back to the text.
    Editor.prototype.textCaretBack = function () {
        if (this.textEdit) {
            this.textEdit.area.focus({ preventScroll: true });
        }
    };

    // The Text tool's panel, built of parts: Add text in the title row
    // (Editor.headers.text), the note in the first part, then the controls.
    Editor.prototype.textPanel = function (body) {
        var texts = this.selectedTexts();

        var translated = M.textsTranslated({
            languages: X.config().textLanguages, mode: this.saveMode, kind: this.saveKind(this.saveMode), artboard: !!this.doc.artboard, svg: !!this.svgFileId
        });

        body.classList.add('pgie-parts');
        body.appendChild(el('div', { class: 'pgie-part pgie-flush pgie-textadd' }, [
            el('p', { class: 'pgie-note', text: t(texts.length ? 'textNoteEdit' : 'textNoteAdd') }),
            translated ? el('p', { class: 'pgie-note', text: t('textNoteLanguages') }) : null
        ]));
        this.textControls(body, texts.length ? texts : null);
    };

    Editor.headers.text = function () {
        var self = this;

        return button('pgie-btn pgie-soft pgie-sm', t('textAdd'), 'plus', function () { self.addTextMiddle(); }, true);
    };

    // Enter on one selected text types into it.
    Editor.prototype.textKey = function (e, mod, k) {
        var picked = this.selected(), tag = (e.target && e.target.tagName) || '';

        if (mod || (k !== 'Enter') || (Editor.selectTools.indexOf(this.tool) < 0) || /^(BUTTON|A|SUMMARY|SELECT|INPUT)$/.test(tag)) {
            return false;
        }

        if ((picked.length === 1) && (picked[0].type === 'text') && !picked[0].locked) {
            this.startTextEdit(picked[0]);
            return true;
        }

        return false;
    };

    // Typing ends with another tool, and with a press on the stage in one:
    // while a text is typed its box lies over it and takes the presses, and
    // the layer itself is not drawn (textNode()), so Select and Animate
    // could not pick it. The box's blur alone does not end it where the
    // tool's button takes no focus (a phone) or a press on the panel set
    // textKeep.
    var pickTool = Editor.prototype.pickTool, onDown = Editor.prototype.onDown;

    Editor.prototype.pickTool = function (id) {
        if (this.textEdit && (id !== 'text') && (this.tools.list.indexOf(id) >= 0)) {
            this.endTextEdit();
        }

        return pickTool.call(this, id);
    };

    Editor.prototype.onDown = function (e) {
        if (this.textEdit && (this.tool !== 'text')) {
            this.endTextEdit();
        }

        return onDown.call(this, e);
    };

    Editor.inits.push(function () {
        this.textEdit = null;
        this.textKeep = false;
        this.textPanelWatch = false;
        this.textMore = false;
        this.textFonts = {};
        this.textStyle = M.textDefaults();
        // The kind and colour (null: the kind's own) of the next mark.
        this.markStyle = { kind: 'marker', color: null };
        // The panel's Highlight button (showMarkAct()).
        this.markButton = null;

        // On a blank canvas a text starts dark; a caller's mini bar marks in
        // red on a white box.
        if (this.opts.blank) {
            this.textStyle.color = '#1a1c1e';
        } else if (this.tools.mini) {
            this.textStyle.color = '#e53935';
            this.textStyle.bg = '#ffffff';
            this.textStyle.size = 32;
        }
    });

    Editor.layerTypes.text = {
        node: textNode,
        paint: textPaint,
        ratio: true,
        // A picture fill waits for its file too; one that does not load
        // leaves the letters in the text's colour.
        ready: function (l) {
            var fill = M.textFill(l);

            return Promise.all([this.loadTextFont(l), (fill.kind === 'pic') ? this.picture(fill.pic.src).catch(function () { return null; }) : null]);
        },
        name: function (l) {
            var s = String(l.text || '').replace(/\s+/g, ' ').trim();

            return (s.length > 32) ? s.slice(0, 31) + '…' : s;
        },
        edit: function (l) { this.startTextEdit(l); },
        resize: function (start, box, h) { return M.textResize(start, box, h); },
        panel: function (body, layers) { this.textControls(body, layers); }
    };

    Editor.selectTools.push('text');
    Editor.panels.text = Editor.prototype.textPanel;
    Editor.hints.text = 'hintText';
    Editor.pointers.text = { down: Editor.prototype.textDown, move: Editor.prototype.moveDrag, up: Editor.prototype.endDrag, double: Editor.prototype.textDouble };
    Editor.keys.push(Editor.prototype.textKey);
    Editor.views.push(Editor.prototype.placeTextEdit);
}(window.PgImageEditor.parts));
