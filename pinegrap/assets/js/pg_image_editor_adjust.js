/**
 * Pinegrap - Enterprise Website Platform
 *
 * Image editor: the Adjust tool: the adjustments and filters, their preview
 * and the colour layer a server without Imagick saves from.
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

    var Editor = X.Editor, M = X.M, t = X.t, el = X.el, icon = X.icon;

    // The preview of the colour step, the sharpening and the vignette; the
    // server draws the same numbers (platform/image-editor-save.md).
    Editor.prototype.renderColor = function () {
        var v = M.colorValues(this.doc), c = M.colorMatrix(v), k = M.sharpenKernel(v.sharpen), stops = M.vignetteStops(v.vignette);
        var key = JSON.stringify([c, k, stops]);

        if (!this.img || (key === this.colorKey)) {
            return;
        }

        var f = this.fxSvg.firstChild, matrix = f.childNodes[0], funcs = f.childNodes[1].childNodes, convolve = f.childNodes[2];

        this.colorKey = key;
        matrix.setAttribute('values', (c ? c.matrix : [1, 0, 0, 0, 0, 0, 1, 0, 0, 0, 0, 0, 1, 0, 0, 0, 0, 0, 1, 0]).join(' '));

        for (var i = 0; i < 3; i++) {
            funcs[i].setAttribute('exponent', String(c ? c.gamma : 1));
        }

        convolve.setAttribute('kernelMatrix', (k || [0, 0, 0, 0, 1, 0, 0, 0, 0]).join(' '));
        this.img.style.filter = (c || k) ? 'url(#' + this.fxId + ')' : '';
        this.vignette.style.background = stops ? 'radial-gradient(ellipse farthest-corner at 50% 50%, ' + stops.map(function (s) {
            return 'rgba(0, 0, 0, ' + s[1] + ') ' + (s[0] * 100) + '%';
        }).join(', ') + ')' : '';
    };

    Editor.prototype.hasColor = function () {
        var a = this.doc.adjust || {};

        return ((this.doc.filter || 'none') !== 'none') || Object.keys(a).some(function (key) { return !!a[key]; });
    };

    // The panel of parts: the tab line Adjustments | Filters, then the
    // sliders (a row each) under Details, or the filter tiles. In the
    // Adjust tool the head of the controls holds Reset while anything is
    // set; an Adjust inside layer (Select) has none, as before.
    Editor.prototype.adjustPanel = function (body) {
        var self = this, reset = null, controls;

        body.classList.add('pgie-parts');
        body.appendChild(X.tabLine(t('adjustments'), [{ id: 'adjust', label: t('adjustments') }, { id: 'filters', label: t('filters') }], this.adjustTab, function (id) {
            self.adjustTab = id;
            self.render();
        }, true));

        if (this.tool === 'adjust') {
            reset = el('button', { type: 'button', class: 'pgie-link', text: t('reset'), onclick: function () {
                self.change(function (doc) {
                    var target = self.adjustTarget(doc);

                    target.adjust = {};
                    target.filter = 'none';
                    self.duoCustom = false;
                    bare(target);
                });
            } });
        }

        // The head comes with the first value set and goes with the last one:
        // a slider's change draws no panel, so it is asked again then.
        var showReset = function () {
            if (reset) {
                controls.firstChild.hidden = !self.hasColor();
            }
        };

        if (this.adjustTab === 'filters') {
            controls = X.part(reset ? '' : null, [this.filterTiles()], reset);
            controls.classList.add('pgie-flush');
            showReset();
            body.appendChild(controls);
            this.duoParts().forEach(function (p) { body.appendChild(p); });
            return;
        }

        // Five sliders, the rest under Details; an area takes no vignette or
        // sharpening (the server's mask step is a colour step).
        var local = (this.adjustTarget(this.doc) !== this.doc), rows = [];

        M.ADJUST.filter(function (d) { return !local || ((d[0] !== 'vignette') && (d[0] !== 'sharpen')); }).forEach(function (d, i) {
            if ((i < 5) || self.adjustMore) {
                rows.push(self.adjustSlider(d, showReset));
            }
        });

        controls = X.part(reset ? '' : null, rows, reset);
        controls.classList.add('pgie-flush');
        showReset();
        body.appendChild(controls);
        body.appendChild(X.part(null, [el('button', { type: 'button', class: 'pgie-fold', 'aria-expanded': this.adjustMore ? 'true' : 'false', onclick: function () {
            self.adjustMore = !self.adjustMore;
            self.render();
        } }, [el('span', { text: t('details') }), icon('chev')])]));
    };

    // A duotone's pair goes with it. A picture layer or frame left with
    // nothing set keeps no empty fields: it is saved as it was before
    // Adjust (M.layerAdjustable()).
    function bare(target) {
        if (target.filter !== 'duotone') {
            delete target.duo;
        }

        if (!M.layerAdjustable(target)) {
            return;
        }

        if (target.adjust && !Object.keys(target.adjust).length) {
            delete target.adjust;
        }

        if (target.filter === 'none') {
            delete target.filter;
        }
    }

    // What the sliders and filters change in doc: the document itself, or
    // an Adjust inside layer being edited (pg_image_editor_area.js).
    Editor.prototype.adjustTarget = function (doc) {
        return doc;
    };

    // One adjustment set to n; at 0 it leaves the document, so a slider moved
    // and brought back matches the opening document (settleDirty()).
    Editor.prototype.setAdjust = function (key, n, step) {
        var self = this;

        this.change(function (doc) {
            var target = self.adjustTarget(doc);

            target.adjust = target.adjust || {};

            if (n) {
                target.adjust[key] = n;
            } else {
                delete target.adjust[key];
            }

            bare(target);
        }, step, true);
    };

    // The slider row of one adjustment: name, track and a value that can
    // be typed; a double click sets it back to 0. One undo step a drag.
    // done() runs once the value is set.
    Editor.prototype.adjustSlider = function (d, done) {
        var self = this, key = d[0], value = Number((this.adjustTarget(this.doc).adjust || {})[key]) || 0;

        return X.slideRow({ label: t('adj_' + key), min: d[1], max: d[2], step: 1, value: value, signed: true,
            input: function (n) { self.setAdjust(key, n, 'adjust-' + key); },
            // Letting go ends the undo step: the next drag is one of its own.
            change: function () {
                self.history.key = null;

                if (done) {
                    done();
                }
            } });
    };

    Editor.prototype.filterTiles = function () {
        var self = this, thumbs = this.filterThumbs(this.duoThumbPairs());
        var grid = el('div', { class: 'pgie-filters', role: 'group', 'aria-label': t('filters') });

        M.FILTER_NAMES.forEach(function (name) {
            var on = ((self.adjustTarget(self.doc).filter || 'none') === name);

            grid.appendChild(el('button', { type: 'button', class: 'pgie-ftile' + (on ? ' on' : ''), 'aria-pressed': on ? 'true' : 'false', onclick: function () {
                self.duoCustom = false;
                self.change(function (doc) {
                    var target = self.adjustTarget(doc);

                    target.filter = name;
                    bare(target);
                });
            } }, [
                el('span', { class: 'pgie-fthumb', style: thumbs[name] ? 'background-image: url(' + thumbs[name] + ')' : null }),
                el('span', { text: t('filter_' + name) })
            ]));
        });

        return grid;
    };

    // ---- duotone ----

    // The ready pairs: the first two from Site colours when the site has
    // any (M.duoReady()).
    Editor.prototype.duoPairs = function () {
        return M.duoReady(X.siteColorList ? X.siteColorList() : []);
    };

    // Whether target takes a duotone: the document or a picture layer, not
    // an Adjust inside area (the server's mask step knows the nine filters
    // only).
    Editor.prototype.duoTakes = function (target) {
        return (target === this.doc) || M.layerAdjustable(target);
    };

    // The target's duotone pair, or null.
    Editor.prototype.duoNow = function () {
        var target = this.adjustTarget(this.doc);

        return (target.filter === 'duotone') ? M.duoPair(target.duo) : null;
    };

    // The pairs the tiles show: the ready ones and Custom's (the current
    // pair, else the first); one list for the filters' thumbnails and the
    // duotone's, so one set is made a render.
    Editor.prototype.duoThumbPairs = function () {
        var pairs;

        if (!this.duoTakes(this.adjustTarget(this.doc))) {
            return [];
        }

        pairs = this.duoPairs();

        return pairs.concat([this.duoNow() || pairs[0]]);
    };

    // The thumbnail key of a duotone pair.
    function duoKey(pair) {
        return 'duo:' + pair.join('');
    }

    // The Duotone group under the nine filters: six ready pairs and Custom,
    // each tile showing the picture in its two colours; Custom chosen adds
    // the "Dark color" and "Light color" controls. Not on an Adjust inside
    // area (duoTakes()).
    Editor.prototype.duoParts = function () {
        var self = this, pairs, now, custom, thumbs, grid, tile, parts;

        if (!this.duoTakes(this.adjustTarget(this.doc))) {
            return [];
        }

        pairs = this.duoPairs();
        now = this.duoNow();
        custom = !!now && (this.duoCustom || !pairs.some(function (p) { return p.join() === now.join(); }));
        thumbs = this.filterThumbs(this.duoThumbPairs());
        grid = el('div', { class: 'pgie-filters', role: 'group', 'aria-label': t('duotone') });
        tile = function (pair, label, on, press) {
            var shot = thumbs[duoKey(pair)];

            return el('button', { type: 'button', class: 'pgie-ftile' + (on ? ' on' : ''), 'aria-pressed': on ? 'true' : 'false', onclick: press }, [
                el('span', { class: 'pgie-fthumb', style: 'background-image: ' + (shot ? 'url(' + shot + '), ' : '') + 'linear-gradient(90deg, ' + pair[0] + ', ' + pair[1] + ')' }),
                el('span', { text: label })
            ]);
        };

        pairs.forEach(function (pair, i) {
            grid.appendChild(tile(pair, t('duotone') + ' ' + (i + 1), !custom && !!now && (now.join() === pair.join()), function () {
                self.duoCustom = false;
                self.setDuo(pair);
            }));
        });

        grid.appendChild(tile(now || pairs[0], t('duoCustom'), custom, function () {
            self.duoCustom = true;
            self.setDuo(now || pairs[0]);
        }));

        parts = [X.part(t('duotone'), [X.arrowKeys(grid)])];

        if (custom) {
            parts.push(this.duoColor(now, 0, t('duoDark')), this.duoColor(now, 1, t('duoLight')));
        }

        return parts;
    };

    // The target takes the duotone of pair; step (a colour input's drag) makes
    // one undo step of many.
    Editor.prototype.setDuo = function (pair, step) {
        var self = this;

        this.change(function (doc) {
            var target = self.adjustTarget(doc);

            target.filter = 'duotone';
            target.duo = pair.slice();
        }, step, !!step);
    };

    // One of a custom pair's colours, the core's colour control: a colour
    // input's drag is one undo step, its closing change adds none.
    Editor.prototype.duoColor = function (pair, i, label) {
        var self = this, moved = false;
        var with_ = function (c) {
            var out = pair.slice();

            out[i] = c;

            return out;
        };

        return X.swatches(label, pair[i], function (c, live) {
            if (live) {
                moved = true;
                self.setDuo(with_(c), 'duo-' + i);
                return;
            }

            self.history.key = null;

            if (moved) {
                moved = false;
                self.render();
                return;
            }

            self.setDuo(with_(c));
        });
    };

    // Small copies of the picture with each filter over the adjustments,
    // and with each duotone pair of pairs (keyed duoKey()), made once for
    // the adjustments and pairs they show.
    Editor.prototype.filterThumbs = function (pairs) {
        var self = this, key = JSON.stringify([this.doc.adjust || {}, pairs || []]), out = {};

        if (this.thumbs && (this.thumbs.key === key)) {
            return this.thumbs.urls;
        }

        if (!this.img) {
            return out;
        }

        try {
            var nw = this.img.naturalWidth, nh = this.img.naturalHeight, k = Math.min(112 / nw, 76 / nh, 1);
            var canvas = document.createElement('canvas'), g = canvas.getContext('2d'), base;

            canvas.width = Math.max(1, Math.round(nw * k));
            canvas.height = Math.max(1, Math.round(nh * k));
            g.drawImage(this.img, 0, 0, canvas.width, canvas.height);
            base = g.getImageData(0, 0, canvas.width, canvas.height);

            M.FILTER_NAMES.forEach(function (name) {
                var c = M.colorMatrix(M.colorValues({ adjust: self.doc.adjust, filter: name }));
                var data = g.createImageData(canvas.width, canvas.height);

                data.data.set(base.data);

                if (c) {
                    M.applyColor(data.data, c);
                }

                g.putImageData(data, 0, 0);
                out[name] = canvas.toDataURL('image/png');
            });

            (pairs || []).forEach(function (pair) {
                var data = g.createImageData(canvas.width, canvas.height);

                data.data.set(base.data);
                M.applyColor(data.data, M.colorMatrix(M.colorValues({ adjust: self.doc.adjust, filter: 'duotone', duo: pair })));
                g.putImageData(data, 0, 0);
                out[duoKey(pair)] = canvas.toDataURL('image/png');
            });
        } catch (err) {
            // A picture from another site cannot be read back: plain tiles.
            out = {};
        }

        this.thumbs = { key: key, urls: out };

        return out;
    };

    // The colour step for a server without Imagick: the picture as loaded,
    // colour applied, no larger than the output needs (at most 16 MP, a
    // phone browser's canvas). Its crop follows by the size.
    Editor.prototype.drawColour = function () {
        var img = this.img, nw = img.naturalWidth, nh = img.naturalHeight, fr = this.turns();
        var crop = M.cropBox(this.doc), out = M.outputSize(this.doc);
        var need = Math.max(out.w / crop.w, out.h / crop.h) * M.coverScale(crop, fr.rw, fr.rh, this.doc.geometry.straighten || 0);
        var k = Math.min(1, need, Math.sqrt(16e6 / (nw * nh)));

        try {
            var canvas = document.createElement('canvas'), g = canvas.getContext('2d'), data;

            canvas.width = Math.max(1, Math.round(nw * k));
            canvas.height = Math.max(1, Math.round(nh * k));
            g.drawImage(img, 0, 0, canvas.width, canvas.height);
            data = g.getImageData(0, 0, canvas.width, canvas.height);
            M.applyColor(data.data, M.colorMatrix(M.colorValues(this.doc)));
            g.putImageData(data, 0, 0);

            return canvas.toDataURL(/\.jpe?g$/i.test(this.file ? this.file.name : '') ? 'image/jpeg' : 'image/png', 0.95);
        } catch (err) {
            return null;
        }
    };

    // The panel's tab and whether Details is open.
    Editor.inits.push(function () {
        this.adjustTab = 'adjust';
        this.adjustMore = false;
        this.duoCustom = false;
    });

    Editor.panels.adjust = function (body) {
        if (this.doc.source) {
            this.adjustPanel(body);
        }
    };

    Editor.hints.adjust = 'hintAdjust';
    Editor.views.unshift(Editor.prototype.renderColor);
}(window.PgImageEditor.parts));
