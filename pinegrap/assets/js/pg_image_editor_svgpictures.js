/**
 * Pinegrap - Enterprise Website Platform
 *
 * Image editor: the pictures written inside an imported SVG, as picture
 * layers. The server says which come out and cuts the art around them
 * (pg_image_editor_svg_pictures()); here they are laid with the drawing and
 * the person is told what stayed and what was left out.
 *
 * A part of window.PgImageEditor, bundled after pg_image_editor_svg.js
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

    var Editor = X.Editor, M = X.M, t = X.t;

    // The answer's layers in the document's space, the drawing fitted into
    // the view as an import without pictures is (svgLayer()). sources holds
    // the pixels of each picture, null for one the browser cannot open.
    function picturesLayers(r, sources, view, name) {
        var box = M.svgFit(r.w, r.h, view, 0.6, true);
        var base = { type: 'svg', kind: 'g', imported: true, markup: '', vb: { x: 0, y: 0, w: r.w, h: r.h }, x: box.x, y: box.y, w: box.w, h: box.h, rot: 0, opacity: 1 };

        if (name) {
            base.fileName = String(name);
        }

        return Editor.svgWords.place(base, r.layers.filter(function (s) { return (s.type !== 'image') || sources[s.picture]; }), M.svgMatrix(base)).map(function (l) {
            if (l.type === 'image') {
                l.src = sources[l.picture];
                l.fileName = String(name || '').replace(/\.svg$/i, '');
                delete l.picture;
            }

            return l;
        });
    }

    // What came out, what stayed with each reason once, and the types left
    // out; '' for a drawing without pictures.
    function picturesNotice(out, left, types) {
        var once = function (list) { return list.filter(function (v, i) { return list.indexOf(v) === i; }); }, say = [];
        var count = function (key, n) { return t(key + ((n === 1) ? 'One' : '')).replace('{n}', String(n)); };

        if (out) {
            say.push(count('svgPicsOut', out));
        }

        if (left.length) {
            say.push(count('svgPicsStayed', left.length));
            once(left).forEach(function (reason) {
                say.push(t(((reason === 'filter') || (reason === 'slant')) ? 'svgPic_' + reason : 'svgWord_' + reason));
            });
        }

        if (types.length) {
            say.push(t('svgPicsLeft').replace('{types}', once(types).join(', ')));
        }

        return say.join(' ');
    }

    Editor.svgPictures = { layers: picturesLayers, notice: picturesNotice };

    // A data: address as a file, for readPicture().
    function pictureFile(src) {
        var bytes = window.atob(src.slice(src.indexOf(',') + 1)), list = new Uint8Array(bytes.length), i;

        for (i = 0; i < bytes.length; i++) {
            list[i] = bytes.charCodeAt(i);
        }

        return new Blob([list], { type: src.slice(5, src.indexOf(';')) });
    }

    // The drawing an import answered, in the document as one undo step; its
    // pictures come in as ones dropped from this computer do. A promise.
    Editor.prototype.svgImportAnswer = function (r, name) {
        var self = this, left = r.left || [], types = r.out || [];

        if (!r.layers) {
            if (!this.svgImport(r.svg, name)) {
                this.showMessage(t('importError'), true);
            } else if (left.length || types.length) {
                this.showMessage(picturesNotice(0, left, types), true);
            }

            return Promise.resolve();
        }

        return Promise.all(r.pictures.map(function (src) {
            return self.readPicture(pictureFile(src)).then(function (pic) {
                return self.picture(pic.src).then(function () { return pic.src; });
            }).catch(function () { return null; });
        })).then(function (sources) {
            if (self.finished) {
                return;
            }

            // One whose bytes are broken is left out like an unknown type.
            types = types.concat(r.pictures.filter(function (src, n) { return !sources[n]; }).map(function (src) {
                return src.slice(11, src.indexOf(';')).toUpperCase();
            }));

            var layers = picturesLayers(r, sources, self.viewRect(), name), out = layers.filter(function (l) { return l.type === 'image'; }).length;

            if (layers.length) {
                self.toSelect();
                self.addLayers(layers, 0);
            }

            self.showMessage(picturesNotice(out, left, types), !!(left.length || types.length));
        });
    };
}(window.PgImageEditor.parts));
