/**
 * Pinegrap - Enterprise Website Platform
 *
 * Image editor: text styles and font pairs at the top of the Text panel.
 * Three rows of one card, each written in its own size ("Add a heading",
 * "Add a subheading", "Add body text"), put a text layer sized to the board
 * in its middle. Under them the part "Font pairs": tiles in two columns,
 * the first four and "Show all" for the rest, each a heading and a line in
 * the pair's two Google faces; a press puts both as one group.
 *
 * The pairs are a file (assets/canvas/font-pairs.json, config fontPairs)
 * read when the Text panel first opens and checked by the model's
 * M.fontPairs(); the sizes and the stack in the board's middle are
 * M.textPreset(), M.fontPairStyles() and M.textStack(). A part of
 * window.PgImageEditor bundled after the Text tool and the Google Fonts
 * sheet; it puts its card and pairs at the top of the Text tool's own panel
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

    var PRESETS = [['heading', 'textAddHeading'], ['subheading', 'textAddSubheading'], ['body', 'textAddBody']];
    // The pairs shown before "Show all".
    var PAIRS_SHOWN = 4;

    // The checked pairs: null until read, then a list (empty when the file
    // could not be read); one read a page.
    var pairs = null, reading = null;

    function known(family) {
        return !!window.PgGoogleFonts && (window.PgGoogleFonts.all().indexOf(family) >= 0);
    }

    function readPairs() {
        var url = X.config().fontPairs;

        if (!reading) {
            reading = (url && window.fetch) ? window.fetch(url, { credentials: 'same-origin' }).then(function (r) {
                if (!r.ok) {
                    throw new Error('font pairs');
                }

                return r.json();
            }).then(function (data) {
                pairs = M.fontPairs(data, known);
            }, function () {
                pairs = [];
            }) : Promise.resolve().then(function () { pairs = []; });
        }

        return reading;
    }

    // The checked pairs once read (the Canvas tool's looks take the first
    // ones for the site's colours).
    X.fontPairs = function () {
        return readPairs().then(function () { return pairs; });
    };

    // Text layers of the given styles and words stacked in the board's
    // middle, two or more as one group; one undo step, the new layers
    // selected.
    Editor.prototype.addStyledTexts = function (styles, words) {
        var self = this, board = this.viewRect(), added = [], layers, at;

        if (this.textEdit) {
            this.endTextEdit();
        }

        layers = styles.map(function (s, i) {
            var l = M.clone(s), lay;

            l.type = 'text';
            l.text = words[i];
            l.rot = 0;
            l.opacity = 1;
            lay = self.textLayout(l);
            l.w = lay.w;
            l.h = lay.h;

            return l;
        });
        at = M.textStack(board, layers, (layers.length > 1) ? Math.round(layers[1].size * 0.6) : 0);

        this.change(function (doc) {
            var g = (layers.length > 1) ? M.groupNewId(doc) : null;

            layers.forEach(function (l, i) {
                l.x = at[i].x;
                l.y = at[i].y;
                l.id = M.newId(doc);

                if (g) {
                    l.grp = [g];
                }

                doc.layers.push(l);
                added.push(l.id);
            });
        });
        this.select(added);
    };

    // A pair's faces, linked when its tile is drawn; the stage refits the
    // texts when a face comes later (image-editor-text.md).
    function pairFaces(editor, pair) {
        return Promise.all(['head', 'line'].map(function (k) {
            return editor.loadTextFont({ font: 'g:' + pair[k].family, size: 20, weight: pair[k].weight, text: t(pair[k].text) });
        }));
    }

    // The pairs as two columns of tiles: the first four, and all of them
    // once "Show all" in the part's head is pressed (this.pairsAll).
    Editor.prototype.fontPairTiles = function (holder, more) {
        var self = this, shown;

        holder.textContent = '';

        if (!pairs.length) {
            holder.appendChild(el('p', { class: 'pgie-note', text: t('fontPairsError') }));
            more.hidden = true;
            return;
        }

        shown = this.pairsAll ? pairs : pairs.slice(0, PAIRS_SHOWN);
        more.hidden = (pairs.length <= PAIRS_SHOWN);
        more.textContent = this.pairsAll ? t('showLess') : t('showAll').replace('{var:1}', String(pairs.length));
        more.setAttribute('aria-expanded', this.pairsAll ? 'true' : 'false');

        shown.forEach(function (pair) {
            var head = el('b', { text: t(pair.head.text) }), line = el('span', { text: t(pair.line.text) });

            head.style.fontFamily = M.textFamily('g:' + pair.head.family);
            head.style.fontWeight = String(pair.head.weight);
            line.style.fontFamily = M.textFamily('g:' + pair.line.family);
            line.style.fontWeight = String(pair.line.weight);
            pairFaces(self, pair);
            holder.appendChild(el('button', { type: 'button', class: 'pgie-pair', title: pair.head.family + ' + ' + pair.line.family,
                'aria-label': t(pair.head.text) + ', ' + t(pair.line.text) + ' (' + pair.head.family + ', ' + pair.line.family + ')',
                onclick: function () {
                    self.addStyledTexts(M.fontPairStyles(pair, self.viewRect(), self.textStyle), [t(pair.head.text), t(pair.line.text)]);
                } }, [head, line]));
        });
    };

    // The parts before the Text tool's own: the three ready styles as one
    // card at the top of its first part (each row in its own size), then
    // the font pairs.
    Editor.prototype.textStylesPanel = function (body) {
        var self = this, board = this.viewRect(), list = el('div', { class: 'pgie-addlist' });
        var tiles = X.arrowKeys(el('div', { class: 'pgie-pairs', role: 'group', 'aria-label': t('fontPairs') }));
        var more = el('button', { type: 'button', class: 'pgie-link', hidden: true, onclick: function () {
            self.pairsAll = !self.pairsAll;
            self.fontPairTiles(tiles, more);
        } });
        var first = body.querySelector('.pgie-textadd');

        PRESETS.forEach(function (p, n) {
            var s = M.textPreset(p[0], board, self.textStyle), b = el('button', { type: 'button', class: 'pgie-add-' + (n + 1), onclick: function () {
                self.addStyledTexts([M.textPreset(p[0], self.viewRect(), self.textStyle)], [t(p[1])]);
            } }, [el('span', { text: t(p[1]) }), X.icon('plus')]);

            b.style.fontFamily = M.textFamily(s.font);
            list.appendChild(b);
        });

        first.insertBefore(list, first.firstChild);
        first.parentNode.insertBefore(X.part(t('fontPairs'), [tiles], more), first.nextSibling);

        if (pairs) {
            this.fontPairTiles(tiles, more);
        } else {
            readPairs().then(function () {
                if (tiles.isConnected) {
                    self.fontPairTiles(tiles, more);
                }
            });
        }
    };

    var textPanel = Editor.panels.text;

    // Not on a caller's mini bar, which marks a screenshot.
    Editor.panels.text = function (body) {
        textPanel.call(this, body);

        if (!this.tools.mini) {
            this.textStylesPanel(body);
        }
    };
}(window.PgImageEditor.parts));
