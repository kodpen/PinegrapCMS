/**
 * Pinegrap - Enterprise Website Platform
 *
 * Image editor: the font of the words left in a drawing (an svg layer). A
 * picture made of SVG loads no web font, so each face its words name goes
 * into the layer's picture as data, from the file the outlines read (action
 * font). The stage draws the same words from the same bytes.
 *
 * Every face has a family name of its own here (pgie-w-...), so one weight
 * added to the page changes neither the panel's texts nor a text layer in
 * that family. The names stand on copies only: the document's markup, a
 * saved SVG and what the server gets keep the words as written.
 *
 * A part of window.PgImageEditor, bundled after pg_image_editor_svg.js
 * (pg_js_bundles()); it hangs its code on the editor through
 * PgImageEditor.parts (docs/memory/ui/image-editor-svg-fonts.md).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2026 Erdal Güral. All rights reserved.
 * @license     Proprietary, see license-editors.txt
 */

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
            // the weight or the italic answers with the nearest it has, which
            // the browser then thickens or slants as it does a page's text.
            var facts = M.svgFontFacts(buf, word.weight, word.italic), style = facts.italic ? 'italic' : 'normal';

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
