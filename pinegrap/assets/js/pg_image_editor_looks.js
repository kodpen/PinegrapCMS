/**
 * Pinegrap - Enterprise Website Platform
 *
 * Image editor: apply a look. The part "Looks" in the Canvas tool's panel
 * on a blank canvas: tiles in two columns, each five colour dots and "Aa"
 * in the pair's heading font. The site's colours come first, with the
 * first font pairs of the Text panel, then six fixed looks. A press maps
 * the document's colours to the palette and the texts to the pair's fonts
 * (M.lookApply()), one undo step; Shuffle in the part's head then maps the
 * accents another way.
 *
 * A part of window.PgImageEditor bundled after the canvas, the text styles
 * and the site colours; it adds its part at the end of the Canvas tool's
 * own panel (docs/memory/ui/image-editor-looks.md).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2026 Erdal Güral. All rights reserved.
 * @license     Proprietary, see license-editors.txt
 */

(function (X) {
    'use strict';

    var Editor = X.Editor, M = X.M, t = X.t, el = X.el;

    // The font pairs the site's colours are shown with.
    var SITE_PAIRS = 2;

    // The label key of each fixed look's name.
    var NAMES = { sunset: 'lookSunset', ocean: 'lookOcean', forest: 'lookForest', night: 'lookNight', pastel: 'lookPastel', mono: 'lookMono' };

    // The font pairs once read: null until then.
    var pairs = null;

    // The looks offered: the site's (when it has colours and the pairs are
    // read), then the fixed ones.
    function looks() {
        var site = [];

        (pairs || []).slice(0, SITE_PAIRS).forEach(function (pair) {
            var look = M.lookFromSite(X.siteColorList(), pair);

            if (look) {
                look.name = t('siteColors');
                site.push(look);
            }
        });

        return site.concat(M.LOOKS_READY.map(function (look) {
            return Object.assign(M.clone(look), { name: t(NAMES[look.id]) });
        }));
    }

    // The document with the look applied, one undo step, and how many locked
    // layers it left as they are. A shuffle of the
    // look last applied starts again from the document it was applied to,
    // when nothing changed since.
    Editor.prototype.applyLook = function (look, shuffle) {
        var st = this.lookState, base = this.doc, res, left;

        if (shuffle && st) {
            base = (JSON.stringify(this.doc) === st.result) ? st.base : this.doc;
            look = Object.assign(M.clone(st.look), { shuffle: st.look.shuffle + 1 });
        } else {
            look = Object.assign(M.clone(look), { shuffle: 0 });
        }

        res = M.lookApply(base, look);
        // Kept before the change, which draws the panel again with Shuffle.
        st = { look: look, base: M.clone(base), result: null };
        this.lookState = st;
        this.change(function (doc) {
            doc.artboard = res.artboard;
            doc.layers = res.layers;
        });
        st.result = JSON.stringify(this.doc);
        left = M.lookLeft(base);
        // The line of the look before is not this one's.
        this.hideMessage();

        if (left) {
            this.showMessage((left === 1) ? t('lookLeftOne') : t('lookLeft').replace('{n}', left));
        }
    };

    // The tiles of the looks; "Aa" in each head font, linked as drawn.
    Editor.prototype.lookTiles = function (holder) {
        var self = this;

        holder.textContent = '';

        looks().forEach(function (look) {
            var dots = el('span', { class: 'pgie-look-dots', 'aria-hidden': 'true' }), aa = el('b', { text: 'Aa', 'aria-hidden': 'true' });

            look.colors.forEach(function (c) {
                dots.appendChild(el('i', { style: 'background:' + c }));
            });
            aa.style.fontFamily = M.textFamily('g:' + look.head.family);
            aa.style.fontWeight = String(look.head.weight);
            self.loadTextFont({ font: 'g:' + look.head.family, size: 20, weight: look.head.weight, text: 'Aa' });
            holder.appendChild(el('button', { type: 'button', class: 'pgie-look', title: look.name + ' (' + look.head.family + ', ' + look.body.family + ')',
                'aria-label': look.name + ' (' + look.head.family + ', ' + look.body.family + ')',
                onclick: function () { self.applyLook(look, false); } }, [aa, dots]));
        });
    };

    // The part "Looks" at the end of the Canvas tool's panel; Shuffle in
    // its head once a look is applied.
    Editor.prototype.looksPart = function (body) {
        var self = this, tiles = X.arrowKeys(el('div', { class: 'pgie-looks', role: 'group', 'aria-label': t('looks') }));
        var shuffle = this.lookState ? el('button', { type: 'button', class: 'pgie-link', text: t('lookShuffle'), onclick: function () { self.applyLook(null, true); } }) : null;

        body.appendChild(X.part(t('looks'), [tiles], shuffle));
        this.lookTiles(tiles);

        if (!pairs && X.fontPairs) {
            X.fontPairs().then(function (list) {
                pairs = list || [];

                if (tiles.isConnected) {
                    self.lookTiles(tiles);
                }
            });
        }
    };

    var artboardPanel = Editor.panels.artboard;

    // On a blank canvas only, and not on a caller's mini bar.
    Editor.panels.artboard = function (body) {
        artboardPanel.call(this, body);

        if (this.doc.artboard && !this.doc.source && !this.tools.mini) {
            this.looksPart(body);
        }
    };

    Editor.inits.push(function () {
        this.lookState = null;
    });
}(window.PgImageEditor.parts));
