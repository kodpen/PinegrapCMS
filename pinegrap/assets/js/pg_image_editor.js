/**
 * Pinegrap - Enterprise Website Platform
 *
 * Image editor: window.PgImageEditor.
 *
 * The modal every screen edits pictures in. pg_image_editor_includes()
 * prints window.pgImageEditor, which loads this bundle on the first open and
 * calls PgImageEditor.open(options):
 *
 *   pgImageEditor.open({
 *       src: url, fileId: id, fileName: name,    a picture, or
 *       blank: { width, height, background },    an empty artboard
 *       clip: { id, name, url },                  with blank: a video from
 *                                                 Files as its one clip, the
 *                                                 canvas at the video's size
 *       presentation: true,                       with blank: the New image
 *                                                 dialog as "New presentation"
 *                                                 (the 16:9 size, its name)
 *                                                 and the scene strip open;
 *                                                 the saved canvas is a canvas
 *       save: { mode, folderId, name, url, label },  how Save writes (below)
 *       profile: 'photo' | 'canvas' | 'annotate' | 'optimise',
 *       tools: ['arrow', ...],                    a subset: the mini bar
 *       theme: 'light' | 'dark',                  default: the panel's
 *       fullscreen: true,                         open filling the window
 *       ratio: { value: 16 / 9, label: '16:9' },  the shape a page shows it in:
 *                                                 the crop panel's first ratio
 *       dataShow: { table, show },               open the Data picker on that
 *                                                 table's views (show 'chart' or
 *                                                 'table'; pg_image_editor_data.js)
 *       onSave: function (result) {},            result.doc, result.file
 *       onClose: function () {}
 *   }).then(function (result) {});              null when closed unsaved
 *
 * Save goes to image_editor_api.php (pgImageEditorConfig.api): a file
 * (fileId) is written over ('replace', or 'copy' when the server says it may
 * not be) and an artboard given save.folderId becomes a new file ('new');
 * result.file is the saved file. A file named by fileName alone is looked up
 * by its name. save.url ('url') sends what a replace sends, the document and
 * the overlay, to that address instead (Workspace); for an artboard the PNG
 * drawn here (picture) in place of the overlay; save.label names its
 * button. save.ask with options.send and no save.url: the main button
 * first asks for the channel (the send list) and posts there. opts.doc with opts.blank opens a canvas saved before with its
 * layers (M.canvasOpenDoc()). Without any of these, or with save.mode 'callback', the document
 * goes to onSave and nothing is written.
 *
 * One editor is open at a time. Labels come from
 * window.pgImageEditorConfig.strings, geometry from PgImageEditorModel
 * (assets/js/pg_image_editor_model.js). docs/memory/ui/image-editor-modal.md
 * describes the parts, docs/memory/platform/image-editor-save.md the save.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2026 Erdal Güral. All rights reserved.
 * @license     Proprietary, see license-editors.txt
 */

(function () {
    'use strict';

    var M = window.PgImageEditorModel;
    var SVGNS = 'http://www.w3.org/2000/svg';
    var PAD = 32;
    var ZOOM_STEP = 1.25;
    // The pause before a picture that did not arrive is asked for again.
    var RETRY_MS = 800;
    // Cmd, not Ctrl, makes a press Select's on a Mac (M.pressSelects()).
    var MAC = (typeof navigator !== 'undefined') && /Mac|iPhone|iPad/.test(navigator.platform || navigator.userAgent || '');

    var ICONS = {
        select: 'M6 3.5l12 7.1-5.2 1.5-2.5 5.1z',
        crop: 'M7 3v12a2 2 0 0 0 2 2h12M3 7h12a2 2 0 0 1 2 2v12',
        adjust: 'M4 7h9M17 7h3M15 4.5v5M4 12h3M11 12h9M9 9.5v5M4 17h11M19 17h1M17 14.5v5',
        draw: 'M4 20l1.2-4.6L15.4 5.2a2.1 2.1 0 0 1 3 0l.4.4a2.1 2.1 0 0 1 0 3L8.6 18.8zM13.6 7l3.4 3.4',
        text: 'M5 7.5V5h14v2.5M12 5v14M9 19h6',
        redact: 'M4 4h6v6H4zM14 4h6v6h-6zM4 14h6v6H4zM14 14h6v6h-6z',
        sticker: 'M3.5 11.8V4.6a1.1 1.1 0 0 1 1.1-1.1h7.2l8.3 8.3a1.5 1.5 0 0 1 0 2.1l-6.1 6.1a1.5 1.5 0 0 1-2.1 0zM8 8h.01',
        frame: 'M3.5 3.5h17v17h-17zM7 7h10v10H7z',
        vector: 'M5 18.5C6 10 13 6 19 5.5M3.5 17h3v3h-3zM17.5 4h3v3h-3zM11 6.5l-5 1.5',
        photo: 'M3.5 8h3.5l2-2.5h6L17 8h3.5v11h-17zM12 10.5a3.5 3.5 0 1 0 0 7 3.5 3.5 0 0 0 0-7z',
        vectors: 'M12 3.5l5.5 8.5-5.5 8.5-5.5-8.5zM12 3.5v7M12 10.5a1.5 1.5 0 1 0 0 3 1.5 1.5 0 0 0 0-3z',
        image: 'M3.5 5.5h17v13h-17zM3.5 15.5l5-5 4.5 4.5 2.5-2.5 5 5M15.5 9.5h.01',
        artboard: 'M7 3v4M3 7h4M17 3v4M21 7h-4M7 21v-4M3 17h4M17 21v-4M21 17h-4M7 7h10v10H7z',
        export: 'M12 4v11M7.5 10.5L12 15l4.5-4.5M4.5 15v4.5h15V15',
        arrow: 'M5 19L19 5M10.5 5H19v8.5',
        line: 'M5 19L19 5',
        rect: 'M4 6.5h16v11H4z',
        ellipse: 'M12 5.5c4.7 0 8.5 2.9 8.5 6.5s-3.8 6.5-8.5 6.5-8.5-2.9-8.5-6.5S7.3 5.5 12 5.5z',
        pen: 'M3.5 16.5c2.5-5 4.5-7.5 6.5-5.5s.5 5.5 3 5.5 3.5-6 7.5-8.5',
        layers: 'M12 3.5l8.5 4.5-8.5 4.5L3.5 8zM3.5 12l8.5 4.5 8.5-4.5M3.5 16l8.5 4.5 8.5-4.5',
        undo: 'M9 14L4.5 9.5 9 5M4.5 9.5H14a5.5 5.5 0 0 1 0 11h-3',
        redo: 'M15 14l4.5-4.5L15 5M19.5 9.5H10a5.5 5.5 0 0 0 0 11h3',
        close: 'M6 6l12 12M18 6L6 18',
        arrowleft: 'M19.5 12h-15M10.5 6l-6 6 6 6',
        dots: 'M5.5 12h.01M12 12h.01M18.5 12h.01',
        expand: 'M4 9V4h5M15 4h5v5M20 15v5h-5M9 20H4v-5',
        shrink: 'M9 4v5H4M15 4v5h5M20 15h-5v5M4 15h5v5',
        plus: 'M12 5v14M5 12h14',
        minus: 'M5 12h14',
        fit: 'M4 9V4h5M15 4h5v5M20 15v5h-5M9 20H4v-5M9 9h6v6H9z',
        rotl: 'M3.5 12a8.5 8.5 0 1 0 2.5-6L3.5 8.5M3.5 3.5v5h5',
        rotr: 'M20.5 12a8.5 8.5 0 1 1-2.5-6l2.5 2.5M20.5 3.5v5h-5',
        fliph: 'M12 3v18M8.5 7L4 12l4.5 5zM15.5 7l4.5 5-4.5 5z',
        flipv: 'M3 12h18M7 8.5L12 4l5 4.5zM7 15.5l5 4.5 5-4.5z',
        chev: 'M6.5 9.5l5.5 5.5 5.5-5.5',
        chevRight: 'M9 6l6 6-6 6',
        eye: 'M2.5 12s3.5-6.5 9.5-6.5 9.5 6.5 9.5 6.5-3.5 6.5-9.5 6.5S2.5 12 2.5 12zM12 9.5a2.5 2.5 0 1 0 0 5 2.5 2.5 0 0 0 0-5z',
        eyeoff: 'M3.5 3.5l17 17M10.4 5.7A9 9 0 0 1 12 5.5c6 0 9.5 6.5 9.5 6.5a16 16 0 0 1-2.9 3.7M6.6 6.6C4 8.3 2.5 12 2.5 12s3.5 6.5 9.5 6.5a8.8 8.8 0 0 0 4.1-1',
        lock: 'M6.5 11h11v9h-11zM8.5 11V8a3.5 3.5 0 0 1 7 0v3',
        unlock: 'M6.5 11h11v9h-11zM8.5 11V8a3.5 3.5 0 0 1 6.8-1.2',
        front: 'M12 20V9M7 14l5-5 5 5M5 4.5h14',
        forward: 'M12 19V5M7 10l5-5 5 5',
        backward: 'M12 5v14M7 14l5 5 5-5',
        back: 'M12 4v11M7 10l5 5 5-5M5 19.5h14',
        alignleft: 'M4 3v18M8 7h10v4H8zM8 14h6v4H8z',
        aligncenter: 'M12 3v18M6 7h12v4H6zM8 14h8v4H8z',
        alignright: 'M20 3v18M6 7h10v4H6zM10 14h6v4h-6z',
        aligntop: 'M3 4h18M7 8h4v10H7zM14 8h4v6h-4z',
        alignmiddle: 'M3 12h18M7 6h4v12H7zM14 8h4v8h-4z',
        alignbottom: 'M3 20h18M7 6h4v10H7zM14 10h4v6h-4z',
        distx: 'M4 3v18M20 3v18M9.5 8h5v8h-5z',
        disty: 'M3 4h18M3 20h18M8 9.5h8v5H8z',
        duplicate: 'M8.5 8.5h11v11h-11zM4.5 15.5v-11h11',
        trash: 'M4 7h16M10 11v6M14 11v6M6 7l1 13h10l1-13M9 7V4h6v3',
        help: 'M12 3.5a8.5 8.5 0 1 0 0 17 8.5 8.5 0 0 0 0-17zM9.6 9.6a2.4 2.4 0 1 1 3.4 2.2c-.6.3-1 .9-1 1.6v.6M12 16.8h.01'
    };

    var current = null, serial = 0;

    function config() {
        return window.pgImageEditorConfig || {};
    }

    // Every request to the server: body as JSON (binary: raw bytes after its
    // line), to the editor's endpoint or to url; resolves to the Response.
    // The form token is read when it is sent. An editor left open overnight
    // holds the token of a session that is gone; the page's keeper
    // (window.pgPanelToken, pg_token_retry.js) renews it and sends once more.
    var tokenHeld = false;

    function post(body, url, binary) {
        var keeper = window.pgPanelToken;

        function once() {
            var cfg = config(), json = JSON.stringify(Object.assign({}, body, { token: cfg.token || '' }));

            return fetch(url || cfg.api, {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'Content-Type': binary ? 'application/octet-stream' : 'application/json', Accept: 'application/json, */*' },
                body: binary ? new Blob([json + '\n', binary]) : json
            });
        }

        if (!keeper || !keeper.fetch) {
            return once();
        }

        if (!tokenHeld) {
            tokenHeld = true;
            keeper.hold(function (token) {
                config().token = token;
            });
        }

        return keeper.fetch(once);
    }

    // A layer of doc by id.
    function find(doc, id) {
        for (var i = 0; i < doc.layers.length; i++) {
            if (doc.layers[i].id === id) {
                return doc.layers[i];
            }
        }

        return null;
    }

    function t(key) {
        var s = config().strings || {};

        return (s[key] !== undefined) ? s[key] : key;
    }

    // A DOM element: attributes (on* are listeners, text is the text) and
    // children (strings become text).
    function el(tag, attrs, children) {
        var n = document.createElement(tag);

        Object.keys(attrs || {}).forEach(function (k) {
            var v = attrs[k];

            if ((v === null) || (v === undefined) || (v === false)) {
                return;
            }

            if (k === 'class') {
                n.className = v;
            } else if (k === 'text') {
                n.textContent = v;
            } else if (k.slice(0, 2) === 'on') {
                n.addEventListener(k.slice(2), v);
            } else {
                n.setAttribute(k, (v === true) ? '' : String(v));
            }
        });

        // A site page's theme gives its inputs a display that outranks the
        // hidden attribute: a file input kept out of sight says it inline.
        if (attrs && attrs.hidden && (attrs.type === 'file')) {
            n.style.display = 'none';
        }

        (children || []).forEach(function (c) {
            if (c) {
                n.appendChild((typeof c === 'string') ? document.createTextNode(c) : c);
            }
        });

        return n;
    }

    function icon(name) {
        var s = document.createElementNS(SVGNS, 'svg'), p = document.createElementNS(SVGNS, 'path');

        s.setAttribute('viewBox', '0 0 24 24');
        s.setAttribute('aria-hidden', 'true');
        s.setAttribute('focusable', 'false');
        s.setAttribute('class', 'pgie-ic');
        p.setAttribute('d', ICONS[name] || '');
        s.appendChild(p);

        return s;
    }

    // The document head's icons (Bootstrap Icons names) drawn as the
    // canvas's own; the kind's tile is the Design Canvas's icon.
    var HEAD_ICONS = {
        'bi-arrow-left': 'arrowleft',
        'bi-arrow-counterclockwise': 'undo',
        'bi-arrow-clockwise': 'redo',
        'bi-three-dots': 'dots',
        'bi-arrows-fullscreen': 'expand',
        'bi-x-lg': 'close',
        'bi-question-circle': 'help'
    };

    function headIcon(name) {
        if (name === 'canvas') {
            var brand = el('span', { class: 'pgie-brand', 'aria-hidden': 'true' });

            if (config().brandIcon) {
                brand.innerHTML = config().brandIcon;
            }

            return brand;
        }

        var own = HEAD_ICONS[name] || name;

        return ICONS[own] ? icon(own) : null;
    }

    // A panel section: a label line (with an optional value on the right) and
    // its control.
    function section(label, control, value) {
        return el('div', { class: 'pgie-sec' }, [el('div', { class: 'pgie-lbl' }, [el('span', { text: label }), value || null]), control]);
    }

    function tile(iconName, label, onClick) {
        var b = el('button', { type: 'button', class: 'pgie-tile', onclick: onClick });

        b.appendChild(icon(iconName));
        b.appendChild(el('span', { text: label }));

        return b;
    }

    // A number with the panel's decimal separator.
    function decimal(v) {
        var cfg = window.pgImageEditorConfig, sep = (cfg && cfg.decimal) || '.';

        return String(Math.round(v * 10) / 10).replace('.', sep);
    }

    // A percentage in the panel language's form (71% in English, %71 in
    // Turkish): the label 'percent' is lang('{var:1}%').
    function pct(v) {
        return String(t('percent')).replace('{var:1}', String(v));
    }

    // The crop shape as a border radius on screen: rounded corners take 12 %
    // of the shorter side, a circle is the ellipse in the box.
    function shapeRadius(shape, box, k) {
        if (shape === 'circle') {
            return '50%';
        }

        return (shape === 'rounded') ? (Math.min(box.w, box.h) * k * 0.12) + 'px' : '';
    }

    // An icon button named by its label; withText also shows the label.
    function button(cls, label, iconName, onClick, withText) {
        var b = el('button', { type: 'button', class: cls, title: label, 'aria-label': withText ? null : label, onclick: onClick });

        if (iconName) {
            b.appendChild(icon(iconName));
        }

        if (withText) {
            b.appendChild(el('span', { text: label }));
        }

        return b;
    }

    // The shared palette: a colour and its label's key.
    var COLORS = [['#ffffff', 'colorWhite'], ['#1a1c1e', 'colorBlack'], ['#e53935', 'colorRed'], ['#fb8c00', 'colorOrange'],
        ['#fdd835', 'colorYellow'], ['#43a047', 'colorGreen'], ['#1e88e5', 'colorBlue'], ['#8e24aa', 'colorPurple']];

    // Rows a part puts before the shared swatches (the site colours of
    // pg_image_editor_colors.js): each is called with the chosen colour and
    // pick, and answers an element or null.
    var swatchRows = [];

    // Buttons a part puts at the end of the palette's row, after the colour
    // input (the eyedropper of pg_image_editor_style.js): each is called
    // with the chosen colour and pick, and answers an element or null.
    var swatchTools = [];

    // The colour control, a part: the site's colours (swatchRows) and the
    // shared palette as two rows of dots at the same spacing, the chosen
    // one ringed, the last dot the colour input; the colour's code can be
    // typed in the head. value is the chosen colour.
    // pick(color, live): live is true while the colour input moves (one undo
    // step), false for a dot, the input's change or a typed code.
    // opts.custom (default true) adds the colour input and the tools after
    // it (swatchTools); opts.transparent puts a transparent dot (none) first.
    function swatches(label, value, pick, opts) {
        var now = String(value || '').toLowerCase(), list = COLORS.slice(), known = false;
        var row = el('div', { class: 'pgie-colors-row', role: 'group', 'aria-label': label });
        var colors = el('div', { class: 'pgie-colors' }, [row]);
        var code = el('input', { type: 'text', value: M.hexText(now), 'aria-label': label, autocomplete: 'off', spellcheck: 'false', maxlength: '7' });
        var hex = el('label', { class: 'pgie-num pgie-num-sm pgie-hex' }, [el('i', { text: '#', 'aria-hidden': 'true' }), code]);
        var typed = function () {
            var c = M.hexParse(code.value);

            if (!c) {
                code.value = M.hexText(now);
            } else if (c !== now) {
                pick(c, false);
            }
        };

        opts = opts || {};

        if (opts.transparent) {
            list.unshift(['transparent', 'colorTransparent']);
        }

        list.forEach(function (c) {
            var on = (c[0] === now), none = (c[0] === 'transparent');

            known = known || on;
            row.appendChild(el('button', { type: 'button', class: 'pgie-dot' + (none ? ' pgie-checker' : '') + (on ? ' on' : ''),
                style: none ? null : 'background: ' + c[0], 'aria-pressed': on ? 'true' : 'false', 'aria-label': t(c[1]), title: t(c[1]),
                onclick: function () { pick(c[0], false); } }));
        });

        swatchRows.forEach(function (make) {
            var extra = make(now, pick);

            if (extra) {
                colors.insertBefore(extra, row);
            }
        });

        if (opts.custom !== false) {
            var input = el('input', { type: 'color', class: 'pgie-dot pgie-any' + ((!known && M.hexParse(now)) ? ' on' : ''), value: M.hexParse(now) || '#000000',
                'aria-label': t('customColor'), title: t('customColor') });

            input.addEventListener('input', function () { pick(input.value, true); });
            input.addEventListener('change', function () { pick(input.value, false); });
            row.appendChild(input);

            swatchTools.forEach(function (make) {
                var tool = make(now, pick);

                if (tool) {
                    row.appendChild(tool);
                }
            });
        }

        code.addEventListener('change', typed);
        code.addEventListener('keydown', function (e) {
            if (e.key === 'Enter') {
                e.preventDefault();
                typed();
            }
        });

        return part(label, [arrowKeys(colors)], hex);
    }

    // ---- the panel's parts (docs/memory/ui/image-editor-panel-parts.md) ----

    // The arrows move the focus along a row of buttons (tiles, an icon row,
    // the mode bar, a tab line): left and up back, right and down on. The
    // editor's own arrow keys (moving layers) stay out of it.
    function arrowKeys(group) {
        group.addEventListener('keydown', function (e) {
            var dir = { ArrowLeft: -1, ArrowUp: -1, ArrowRight: 1, ArrowDown: 1 }[e.key];

            if (!dir || e.ctrlKey || e.metaKey || e.altKey || (e.target.tagName !== 'BUTTON')) {
                return;
            }

            var list = Array.prototype.filter.call(group.querySelectorAll('button'), function (b) { return !b.disabled; });
            var next = list[list.indexOf(e.target) + dir];

            e.preventDefault();
            e.stopPropagation();

            if (next) {
                next.focus();
            }
        });

        return group;
    }

    // A part of the panel: a hairline above, its head (the label and, on
    // its right, the chosen value as text or one small action), then its
    // controls. A null label leaves the head out.
    function part(label, controls, value) {
        var head = (label === null) ? null : el('div', { class: 'pgie-part-head' }, [
            el('span', { text: label }),
            (typeof value === 'string') ? el('span', { class: 'pgie-val', text: value }) : (value || null)
        ]);

        return el('div', { class: 'pgie-part' }, [head].concat(controls));
    }

    // The tab line: words on a hairline, the open one underlined. tabs:
    // [{ id, label, cls }] (cls adds to the tab's classes); sub draws a
    // tool's own tabs, lower.
    function tabLine(label, tabs, open, pick, sub) {
        var line = el('div', { class: 'pgie-tabline' + (sub ? ' pgie-subtabs' : ''), role: 'tablist', 'aria-label': label });

        tabs.forEach(function (tab) {
            var on = (tab.id === open);

            line.appendChild(el('button', { type: 'button', role: 'tab', class: (on ? 'on' : '') + (tab.cls ? ' ' + tab.cls : ''), 'aria-selected': on ? 'true' : 'false', 'data-tab': tab.id, text: tab.label,
                onclick: function () { pick(tab.id); } }));
        });

        return arrowKeys(line);
    }

    // A choice tile: the option's own shape over its name. shape is
    // { w, h, radius, free } in px (M.tileShape() for a ratio); attrs adds
    // to the button's attributes.
    function ratioTile(shape, label, on, onClick, attrs) {
        var i = el('i', { class: shape.free ? 'pgie-free' : null, style: 'width:' + shape.w + 'px;height:' + shape.h + 'px' + (shape.radius ? ';border-radius:' + shape.radius : '') });
        var a = { type: 'button', class: 'pgie-ratio' + (on ? ' on' : ''), 'aria-pressed': on ? 'true' : 'false', onclick: onClick };

        Object.keys(attrs || {}).forEach(function (k) {
            a[k] = (k === 'class') ? a[k] + ' ' + attrs[k] : attrs[k];
        });

        return el('button', a, [el('span', { class: 'pgie-ratio-shape' }, [i]), el('span', { text: label })]);
    }

    // The tiles' grid: four columns, three with three.
    function ratioTiles(label, list, three) {
        return arrowKeys(el('div', { class: 'pgie-ratios' + (three ? ' pgie-three' : ''), role: 'group', 'aria-label': label }, list));
    }

    // A joined row of icon buttons: items [{ icon, label, onClick, on, off,
    // title }]; on true or false makes the button an on-off one
    // (aria-pressed), off disables it, title replaces its tooltip; an item
    // without an icon shows its label, a choice among short words.
    function iconRow(label, items) {
        return arrowKeys(el('div', { class: 'pgie-iconrow', role: 'group', 'aria-label': label }, items.map(function (item) {
            var b = button((item.on === true) ? 'on' : '', item.label, item.icon, item.onClick, !item.icon);

            if ((item.on === true) || (item.on === false)) {
                b.setAttribute('aria-pressed', item.on ? 'true' : 'false');
            }

            b.disabled = !!item.off;

            if (item.title) {
                b.title = item.title;
            }

            return b;
        })));
    }

    // A choice among words: two to four short ones as an icon row of words,
    // one pressed; five or more, or a long one, as the editor's select.
    // items: [[value, label]]; pick(value) on a choice; off disables it.
    function choice(label, items, value, pick, off) {
        var long = items.some(function (item) { return String(item[1]).length > 9; });

        if ((items.length <= 4) && !long) {
            return iconRow(label, items.map(function (item) {
                return { label: String(item[1]), on: (item[0] === value), off: off, onClick: function () { pick(item[0]); } };
            }));
        }

        var select = el('select', { class: 'pgie-select', 'aria-label': label, disabled: !!off });

        items.forEach(function (item) {
            var o = el('option', { value: String(item[0]), text: String(item[1]) });

            o.selected = (item[0] === value);
            select.appendChild(o);
        });
        select.addEventListener('change', function () {
            pick(items[select.selectedIndex][0]);
        });

        return select;
    }

    // The number field: its letter and unit inside, no frame. o: value,
    // label (the screen reader's name), letter, unit, min, max, step (1),
    // signed (a plus above 0), small (28 px, beside a slider or a ruler),
    // off (disabled, beside a slider that is),
    // change(v) once a value is set (typed, an arrow key, the letter
    // let go), live(v) while the letter is dragged.
    // The arrows step by one, by ten with Shift; dragging the letter steps
    // a value a pixel.
    function numField(o) {
        var sep = config().decimal || '.', step = o.step || 1, now = Number(o.value) || 0;
        var input = el('input', { type: 'text', inputmode: 'decimal', value: M.numText(now, sep, o.signed), 'aria-label': o.label, autocomplete: 'off', spellcheck: 'false', disabled: !!o.off });
        var letter = o.letter ? el('i', { text: o.letter, 'aria-hidden': 'true' }) : null;
        var box = el('label', { class: 'pgie-num' + (o.small ? ' pgie-num-sm' : '') }, [letter, input, o.unit ? el('u', { text: o.unit, 'aria-hidden': 'true' }) : null]);
        var show = function (v) {
            now = v;
            input.value = M.numText(v, sep, o.signed);
        };
        var set = function (v) {
            show(v);

            if (o.change) {
                o.change(v);
            }
        };
        var commit = function () {
            var v = M.numParse(input.value, sep);

            if (isNaN(v)) {
                show(now);
                return;
            }

            v = M.clamp(M.stepRound(v, Math.min(step, 0.1)), (o.min === undefined) ? -Infinity : o.min, (o.max === undefined) ? Infinity : o.max);

            if (v !== now) {
                set(v);
            } else {
                show(v);
            }
        };

        input.addEventListener('change', commit);
        input.addEventListener('keydown', function (e) {
            if ((e.key === 'ArrowUp') || (e.key === 'ArrowDown')) {
                var base = M.numParse(input.value, sep);

                e.preventDefault();
                set(M.numStep(isNaN(base) ? now : base, (e.key === 'ArrowUp') ? 1 : -1, e.shiftKey, step, o.min, o.max));
            } else if (e.key === 'Enter') {
                e.preventDefault();
                commit();
            }
        });

        if (letter) {
            var drag = null;

            letter.addEventListener('pointerdown', function (e) {
                if (e.button > 0) {
                    return;
                }

                e.preventDefault();
                drag = { id: e.pointerId, x: e.clientX, from: now, moved: false };
                box.classList.add('is-scrub');

                try {
                    letter.setPointerCapture(e.pointerId);
                } catch (err) {
                    // The pointer is already gone.
                }
            });
            letter.addEventListener('pointermove', function (e) {
                if (!drag || (e.pointerId !== drag.id)) {
                    return;
                }

                var v = M.numScrub(drag.from, e.clientX - drag.x, e.shiftKey, step, o.min, o.max);

                if (v !== now) {
                    drag.moved = true;
                    show(v);

                    if (o.live) {
                        o.live(v);
                    }
                }
            });

            var end = function (e) {
                if (!drag || (e.pointerId !== drag.id)) {
                    return;
                }

                var moved = drag.moved;

                drag = null;
                box.classList.remove('is-scrub');

                if (moved && o.change) {
                    o.change(now);
                } else if (!moved) {
                    input.focus();
                    input.select();
                }
            };

            letter.addEventListener('pointerup', end);
            letter.addEventListener('pointercancel', end);
        }

        box.numInput = input;
        box.setValue = show;

        return box;
    }

    // The slider row: name, track and value on one line. The range input
    // stays (the keys, the screen reader, one undo step a drag) over the
    // track it draws: the fill runs from 0, a notch marks 0 in a plus and
    // minus range. o: label, min, max, step, value, signed, unit, off (it
    // cannot be moved now), input(v) while it moves, change(v) when let go
    // or typed; a double click sets 0 (or o.zero).
    function slideRow(o) {
        var fill = el('i'), knob = el('b'), notch = el('s');
        var range = el('input', { type: 'range', class: 'pgie-trackin', min: String(o.min), max: String(o.max), step: String(o.step || 1), value: String(o.value || 0), 'aria-label': o.label, disabled: !!o.off });
        var track = el('div', { class: 'pgie-track' }, [notch, fill, knob, range]);
        var num, paint = function (v) {
            var f = M.slideFill(v, o.min, o.max);

            track.style.setProperty('--from', f.from + '%');
            track.style.setProperty('--len', f.len + '%');
            track.style.setProperty('--at', f.at + '%');
            notch.style.left = f.zero + '%';
            notch.hidden = !f.notch;
        };
        var moved = function (v, done) {
            paint(v);
            num.setValue(v);

            if (o.input) {
                o.input(v);
            }

            if (done && o.change) {
                o.change(v);
            }
        };

        num = numField({ value: o.value || 0, label: o.label, min: o.min, max: o.max, step: o.step || 1, signed: o.signed, small: true, unit: o.unit, off: o.off,
            change: function (v) { range.value = String(v); moved(v, true); } });
        range.addEventListener('input', function () { moved(Number(range.value), false); });
        range.addEventListener('change', function () {
            if (o.change) {
                o.change(Number(range.value));
            }
        });
        range.addEventListener('dblclick', function () {
            var z = (o.zero === undefined) ? 0 : o.zero;

            range.value = String(z);
            moved(Number(range.value), true);
        });
        range.addEventListener('focus', function () { track.classList.add('is-focus'); });
        range.addEventListener('blur', function () { track.classList.remove('is-focus'); });
        paint(Number(o.value) || 0);

        // A name longer than its column wraps onto a second line; the
        // tooltip holds it whole.
        return el('div', { class: 'pgie-slide' + (o.off ? ' pgie-off' : '') }, [el('span', { text: o.label, title: o.label }), track, num]);
    }

    // The straightening ruler: dragged under a needle that stays at the
    // middle, a tick every 2 degrees, a long one every 10; the angle can be
    // typed beside it. The arrows, Home, End and the page keys move it as
    // the range input it replaces did. o: label, min, max, step, value,
    // input(v) while it moves (one undo step a drag), change(v) once set.
    function ruler(o) {
        var sep = config().decimal || '.', step = o.step || 0.5, now = Number(o.value) || 0;
        var zero = el('em'), num;
        var bar = el('div', { class: 'pgie-ruler', role: 'slider', tabindex: '0', 'aria-label': o.label, 'aria-valuemin': String(o.min), 'aria-valuemax': String(o.max) }, [zero, el('b')]);
        var paint = function (v) {
            var off = M.rulerOffset(v);

            now = v;
            bar.style.setProperty('--pgie-ruler-at', off + 'px');
            zero.style.left = 'calc(50% + ' + off + 'px)';
            bar.setAttribute('aria-valuenow', String(v));
            bar.setAttribute('aria-valuetext', M.numText(v, sep, true) + '°');
        };
        var moved = function (v, done) {
            if (v === now) {
                return;
            }

            paint(v);
            num.setValue(v);

            if (o.input) {
                o.input(v);
            }

            if (done && o.change) {
                o.change(v);
            }
        };
        var drag = null;

        num = numField({ value: now, label: o.label, min: o.min, max: o.max, step: step, signed: true, small: true, unit: '°',
            change: function (v) { paint(v); if (o.input) { o.input(v); } if (o.change) { o.change(v); } } });

        bar.addEventListener('keydown', function (e) {
            var page = (o.max - o.min) / 10;
            var to = { ArrowLeft: now - step, ArrowDown: now - step, ArrowRight: now + step, ArrowUp: now + step, PageDown: now - page, PageUp: now + page, Home: o.min, End: o.max }[e.key];

            if ((to === undefined) || e.ctrlKey || e.metaKey || e.altKey) {
                return;
            }

            e.preventDefault();
            moved(M.clamp(M.stepRound(to, step), o.min, o.max), true);
        });
        bar.addEventListener('pointerdown', function (e) {
            if (e.button > 0) {
                return;
            }

            e.preventDefault();
            bar.focus({ preventScroll: true });
            drag = { id: e.pointerId, x: e.clientX, from: now };

            try {
                bar.setPointerCapture(e.pointerId);
            } catch (err) {
                // The pointer is already gone.
            }
        });
        bar.addEventListener('pointermove', function (e) {
            if (drag && (e.pointerId === drag.id)) {
                moved(M.rulerAngle(drag.from, e.clientX - drag.x, o.min, o.max, step), false);
            }
        });

        var end = function (e) {
            if (drag && (e.pointerId === drag.id)) {
                drag = null;

                if (o.change) {
                    o.change(now);
                }
            }
        };

        bar.addEventListener('pointerup', end);
        bar.addEventListener('pointercancel', end);
        bar.addEventListener('dblclick', function () { moved(0, true); });
        paint(now);

        return el('div', { class: 'pgie-ruler-row' }, [bar, num]);
    }

    // The bar of a tool that is applied, at the panel's foot whatever is
    // scrolled: Reset quiet on the left, Cancel and Apply on the right. o:
    // reset, cancel, apply (functions; a missing one leaves its button out).
    function footBar(o) {
        return el('div', { class: 'pgie-bar' }, [
            o.reset ? el('button', { type: 'button', class: 'pgie-btn pgie-quiet', text: t('reset'), onclick: o.reset }) : null,
            el('span', { class: 'pgie-grow' }),
            o.cancel ? el('button', { type: 'button', class: 'pgie-btn pgie-soft', text: t('cancel'), onclick: o.cancel }) : null,
            o.apply ? el('button', { type: 'button', class: 'pgie-btn pgie-primary', text: t('apply'), onclick: o.apply }) : null
        ]);
    }

    function panelTheme() {
        var a = document.documentElement.getAttribute('data-bs-theme');

        return (a === 'dark') ? 'dark' : 'light';
    }

    function Editor(opts, resolve) {
        var save = opts.save || {}, self = this;

        this.opts = opts;
        this.resolve = resolve;
        // replace, copy, new or callback: see the top of this file.
        this.saveMode = save.mode || (save.url ? 'url' : (opts.fileId ? 'replace' : ((opts.blank && save.folderId) ? 'new' : 'callback')));

        if (!config().api || ((this.saveMode === 'url') && !save.url && !this.asksChannel())) {
            this.saveMode = 'callback';
        }

        this.saving = false;
        this.saveMenu = null;
        // A presentation's save: the slides drawn for it, "Save as a
        // presentation" asked, what the last save wrote and whether the
        // .png canvas was told it may become one.
        this.pptxSlides = null;
        this.asPresentation = false;
        this.lastSaveKind = '';
        this.lastSaveTo = false;
        this.pptxSaid = false;
        this.fxId = 'pgie-fx-' + (++serial);
        // Layers: the selected ids, a drag on the stage, copied layers,
        // loaded pictures by address, and whether the SVG is out of date.
        this.sel = [];
        this.drag = null;
        this.clip = null;
        this.guides = null;
        this.pictures = {};
        this.layersDirty = true;
        this.tools = M.resolveTools(opts.blank ? (opts.profile || 'canvas') : opts.profile, opts.tools);
        this.tool = this.tools.list[0];
        // The mode each rail group opened last (group id to tool).
        this.railLast = {};
        // On a small screen the panel is a sheet (pg_image_editor.src.css):
        // open for a tool, closed for Select until it is asked for.
        this.sheetOpen = (this.tool !== 'select');
        this.tap = null;
        this.lastTouch = 0;
        this.doc = M.newDocument(opts);
        // A canvas saved before (opts.doc with opts.blank) opens with its
        // layers, texts still editable.
        this.reopened = (opts.blank && opts.doc) ? M.canvasOpenDoc(opts.doc) : null;

        if (this.reopened) {
            this.doc = this.reopened;
        }

        this.history = new M.History(100);
        this.dirty = false;
        // The last save wrote the picture without its layers (keepOpen()).
        this.unkept = false;
        this.unkeptText = '';
        // The document as it opened: dirty is any difference from it.
        this.opening = null;
        this.ready = false;
        this.view = { k: 1, x: 0, y: 0 };
        this.fitMode = true;
        this.full = !!opts.fullscreen;
        this.space = false;
        this.selectKey = false;
        this.press = null;
        this.pointers = {};
        this.pan = null;
        this.returnFocus = document.activeElement;
        Editor.inits.forEach(function (init) { init.call(self); });

        // The New image dialog has nothing to ask of a canvas opened again,
        // nor of one that takes a video's size or opens on a table's data.
        if ((this.reopened || (opts.blank && (opts.clip || opts.dataShow))) && this.board) {
            this.board.ask = false;
        }

        this.build();
        this.load();
    }

    // What the tool files (pg_image_editor_<tool>.js, bundled after this
    // one) hang on the editor, so a tool lives in its own file; this is the
    // editor in every function:
    //   inits                     [fn()]: sets the tool's own fields, before
    //                             the dialog is built
    //   panels[tool](body)        fills the tool's panel
    //   headers[tool]()           an element for the panel's header, or null
    //   hints[tool]               the string key of the footer's hint
    //   pointers[tool]            { down(e), move(e), up(e), double(e) }: a
    //                             press with one finger or the left button;
    //                             down sets this.drag while it drags; double
    //                             is true when it used a double click (else
    //                             the view zooms)
    //   selectTools               [tool]: tools that show the selection's
    //                             handles and take its keys (Select's own
    //                             press is this.startDrag(e))
    //   selectPresses[tool]       { down, move, up, double }: Select's press
    //                             in the tool, given with Ctrl or Cmd held
    //                             (M.pressSelects()); Editor.pointers.select
    //                             where the tool names none
    //   layerTypes[type]          node(l): an SVG element in the rotated
    //                             space; paint(g, l): onto a canvas; and as
    //                             needed: ratio (a corner keeps the shape),
    //                             ready(l) (a promise of what painting needs:
    //                             a picture, a font), name(l) (the layers
    //                             list's), hit(l, p, slack) (false when p, in
    //                             the layer's frame, misses the drawing),
    //                             edit(l) (a double click: type in place),
    //                             panel(body, layers) (controls for selected
    //                             layers of the type), handles(l) (more
    //                             handles [{ h, x, y, title }] in the layer's
    //                             frame from its box's corner; box: false
    //                             leaves out the box's), drag(start, h, x, y,
    //                             e) (the fields such a handle changes),
    //                             resize(start, box, h) (the fields a box
    //                             handle changes, box from M.resizeBox())
    //   keys                      [fn(e, mod, key)]: true when it used the key
    //   escapes                   [fn()]: true when it used Escape (ends a
    //                             tool's own state before the selection)
    //   views                     [fn()]: run by every redraw of the stage
    //   saveHooks                 [fn(body, mode)]: add to a save request
    //   keptHooks                 [fn(result, mode)]: run after a save that
    //                             leaves the canvas open (keepOpen()); one
    //                             still asking the server sets keepPending
    //                             and ends it with keptDone()
    //   topItems, menuItems       [fn()]: an element for the top bar (before
    //                             Save) or the save menu, or null
    //   footItems                 [fn()]: an element for the end of the
    //                             footer, or null
    //   stillNotes                [fn()]: run after a still output of the
    //                             canvas (stillSay()); may add to the line
    Editor.inits = [];
    Editor.panels = {};
    Editor.headers = {};
    Editor.hints = {};
    Editor.pointers = {};
    Editor.selectTools = [];
    Editor.selectPresses = {};
    Editor.layerTypes = {};
    Editor.keys = [];
    Editor.escapes = [];
    Editor.views = [];
    Editor.saveHooks = [];
    Editor.keptHooks = [];
    Editor.topItems = [];
    Editor.menuItems = [];
    Editor.footItems = [];
    Editor.stillNotes = [];

    // The parts as a tool's panel uses them, on the editor.

    // A tile that draws its option as an icon (a kind, a frame, a set).
    Editor.prototype.iconTile = function (name, label, on, onClick) {
        var b = ratioTile({ w: 0, h: 0 }, label, on, onClick, { title: label });

        b.firstChild.textContent = '';
        b.firstChild.appendChild(icon(name));

        return b;
    };

    // A choice among short words (choices [[value, word]]): an icon row with
    // the words, equal widths; from five choices on, the editor's select.
    Editor.prototype.wordRow = function (label, choices, value, pick) {
        if (choices.length > 4) {
            var select = el('select', { class: 'pgie-select', 'aria-label': label }, choices.map(function (c) {
                return el('option', { value: c[0], text: c[1] });
            }));

            select.value = value;
            select.addEventListener('change', function () { pick(select.value); });

            return select;
        }

        var row = iconRow(label, choices.map(function (c) {
            return { label: c[1], on: (c[0] === value), onClick: function () { pick(c[0]); } };
        }));

        row.classList.add('pgie-words');
        Array.prototype.forEach.call(row.children, function (b, i) {
            b.textContent = choices[i][1];
            b.removeAttribute('aria-label');
        });

        return row;
    };

    // The slider row of a part: set(v, true) while it moves, one undo step
    // a drag; letting go or a typed value ends the step and redraws. o adds
    // to slideRow()'s options (unit, step, signed, zero).
    Editor.prototype.slide = function (label, min, max, value, set, o) {
        var self = this, opts = { label: label, min: min, max: max, step: 1, value: value,
            input: function (v) { set(v, true); },
            change: function () {
                self.history.key = null;
                self.render();
            } };

        Object.keys(o || {}).forEach(function (k) {
            opts[k] = o[k];
        });

        return slideRow(opts);
    };

    // The canvas's head of the document family (pgDocHead.build(),
    // assets/js/pg_doc_head.js): the rose tile, the name, "W × H px", the
    // save state, Undo and Redo, the parts' top items in the slot, the Save
    // split button as the main button, Help, Full screen and Close at the
    // right end. The icons are the canvas's own, as a site page may have no
    // Bootstrap Icons; the words are the head's (config().docHead).
    Editor.prototype.buildHead = function (name) {
        var self = this, mini = this.tools.mini;
        var items = mini ? [] : Editor.topItems.map(function (item) { return item.call(self); }).filter(Boolean);
        var slot = null;

        if (items.length) {
            slot = el('div', { class: 'pg-doc-head-slot-items' }, items);
        }

        return window.pgDocHead.build({
            kind: { icon: 'canvas', tone: 'rose', label: t('dialog') },
            name: name,
            undo: mini ? null : {
                onUndo: function () { self.undo(); },
                onRedo: function () { self.redo(); }
            },
            slot: slot,
            main: { node: this.saveBox },
            // The documentation page at the open tool's section; the server
            // gives no address on a private-labelled site.
            menu: config().help ? { help: { label: t('help'), icon: 'help', onClick: function () { self.openHelp(); } } } : null,
            grow: { label: t('fullscreen'), icon: 'expand', onClick: function () { self.setFull(!self.full); } },
            close: { label: mini ? t('cancel') : t('close'), onClick: function () { self.requestClose(); } },
            icon: headIcon,
            words: config().docHead || null
        });
    };

    // The name of a blank canvas opened without one: "Untitled presentation"
    // when opened as a presentation (opts.presentation), else "New image".
    Editor.prototype.blankName = function () {
        return t(M.blankStart(!!this.opts.presentation, 0, 0).name);
    };

    Editor.prototype.build = function () {
        var self = this, mini = this.tools.mini;
        var theme = (this.opts.theme === 'dark' || this.opts.theme === 'light') ? this.opts.theme : panelTheme();
        var name = this.opts.fileName || (this.opts.blank ? this.blankName() : '');

        // A new presentation's head names the file Save writes.
        if (name && this.opts.presentation && !this.opts.fileId && !/\.pptx$/i.test(name)) {
            name += '.pptx';
        }

        this.saveBox = el('div', { class: 'pgie-savebox' });
        this.head = this.buildHead(name || t('dialog'));

        // The mini bar keeps its own Undo and Redo; the head's otherwise.
        if (mini) {
            this.undoBtn = button('pgie-ibtn', t('undo'), 'undo', function () { self.undo(); });
            this.redoBtn = button('pgie-ibtn', t('redo'), 'redo', function () { self.redo(); });
        } else {
            this.undoBtn = this.head.root.querySelector('.pg-doc-head-undo');
            this.redoBtn = this.head.root.querySelector('.pg-doc-head-redo');
        }

        this.fullBtn = this.head.root.querySelector('.pg-doc-head-grow');
        this.fullBtn.classList.add('pgie-fullbtn');
        this.closeBtn = this.head.root.querySelector('.pg-doc-head-close');
        this.backBtn = this.head.root.querySelector('.pg-doc-head-back');
        this.nameEl = this.head.root.querySelector('.pg-doc-head-name');

        var top = this.head.root;

        top.classList.add('pgie-top');

        this.renderSave();

        this.img = null;
        this.layersSvg = document.createElementNS(SVGNS, 'svg');
        this.layersSvg.setAttribute('class', 'pgie-layers');
        this.layersSvg.setAttribute('aria-hidden', 'true');
        // The colour step and sharpening as an SVG filter on the picture, the
        // vignette as a gradient over it (renderColor()).
        this.fxSvg = document.createElementNS(SVGNS, 'svg');
        this.fxSvg.setAttribute('class', 'pgie-fx');
        this.fxSvg.setAttribute('aria-hidden', 'true');
        this.fxSvg.innerHTML = '<filter id="' + this.fxId + '" color-interpolation-filters="sRGB" x="0" y="0" width="100%" height="100%">'
            + '<feColorMatrix type="matrix" values="1 0 0 0 0 0 1 0 0 0 0 0 1 0 0 0 0 0 1 0"/>'
            + '<feComponentTransfer><feFuncR type="gamma" exponent="1"/><feFuncG type="gamma" exponent="1"/><feFuncB type="gamma" exponent="1"/></feComponentTransfer>'
            + '<feConvolveMatrix order="3" kernelMatrix="0 0 0 0 1 0 0 0 0" preserveAlpha="true" edgeMode="duplicate"/></filter>';
        this.vignette = el('div', { class: 'pgie-vignette' });
        this.frame = el('div', { class: 'pgie-frame' }, [this.vignette, this.layersSvg]);
        this.notice = el('div', { class: 'pgie-notice', role: 'status', text: this.opts.blank ? '' : t('loading') });
        this.cropEl = el('div', { class: 'pgie-cropbox' }, [
            el('span', { class: 'pgie-third pgie-v1' }), el('span', { class: 'pgie-third pgie-v2' }),
            el('span', { class: 'pgie-third pgie-h1' }), el('span', { class: 'pgie-third pgie-h2' })
        ]);
        ['nw', 'n', 'ne', 'e', 'se', 's', 'sw', 'w'].forEach(function (h) {
            self.cropEl.appendChild(el('span', { class: 'pgie-h', 'data-h': h }));
        });
        this.cropEl.addEventListener('pointerdown', function (e) { self.startCropDrag(e); });
        this.cropEl.addEventListener('pointermove', function (e) { self.moveCropDrag(e); });
        this.cropEl.addEventListener('pointerup', function (e) { self.endCropDrag(e); });
        this.cropEl.addEventListener('pointercancel', function (e) { self.endCropDrag(e); });
        this.selEl = el('div', { class: 'pgie-sel' });
        this.stage = el('main', { class: 'pgie-stage', tabindex: '-1' }, [this.frame, this.selEl, this.cropEl, this.notice]);

        var body = el('div', { class: 'pgie-body' });

        if (mini) {
            this.mini = el('div', { class: 'pgie-mini', role: 'toolbar', 'aria-label': t('tools') });
            this.stage.appendChild(this.mini);
            body.appendChild(this.stage);
        } else {
            this.rail = el('nav', { class: 'pgie-rail', 'aria-label': t('tools') });
            this.panel = el('aside', { class: 'pgie-panel' });
            this.holdPanelFocus();
            body.appendChild(this.rail);
            body.appendChild(this.stage);
            body.appendChild(this.panel);
        }

        this.zoomLabel = el('button', { type: 'button', class: 'pgie-zoomval', title: t('zoomActual'), onclick: function () { self.zoomTo(1); } });
        this.sizeLabel = el('span', { class: 'pgie-size' });

        this.hint = el('span', { class: 'pgie-hint', text: t('hintView') });

        var foot = el('footer', { class: 'pgie-foot' }, [
            this.hint,
            el('div', { class: 'pgie-grow' }),
            this.sizeLabel,
            button('pgie-ibtn sm', t('zoomOut'), 'minus', function () { self.zoomBy(1 / ZOOM_STEP); }),
            this.zoomLabel,
            button('pgie-ibtn sm', t('zoomIn'), 'plus', function () { self.zoomBy(ZOOM_STEP); }),
            button('pgie-ibtn sm', t('zoomFit'), 'fit', function () { self.fit(); })
        ].concat(Editor.footItems.map(function (item) { return item.call(self); })));

        this.confirmBox = null;
        this.root = el('div', { class: 'pgie' + (theme === 'dark' ? ' pgie-dark' : '') + (mini ? ' pgie-ismini' : '') }, [this.fxSvg, top, body, foot]);
        this.dialog = el('dialog', { class: 'pgie-dialog', 'aria-label': name ? t('dialog') + ': ' + name : t('dialog') }, [this.root]);

        // Escape is handled on keydown (onKey), whose prevented default
        // sends no cancel; this catches the other close requests (a back
        // gesture). The browser may refuse to hold a second cancel without a
        // click between, so a close the editor did not make reopens it. A
        // file input's cancel (Cancel in the computer's file chooser) bubbles
        // up here from inside the dialog and is no close request.
        this.dialog.addEventListener('cancel', function (e) {
            if (e.target !== self.dialog) {
                return;
            }

            e.preventDefault();
            self.onEscape();
        });
        this.dialog.addEventListener('close', function () { self.onDialogClosed(); });
        this.dialog.addEventListener('keydown', function (e) {
            self.holdSelectKey(e);
            self.onKey(e);

            // The screen behind has keys of its own (the designer's Delete
            // takes the selected element away). Escape and Tab go on: a menu
            // or a tip drawn by the page closes with them.
            if ((e.key !== 'Escape') && (e.key !== 'Tab')) {
                e.stopPropagation();
            }
        });
        this.onStrayKey = function (e) { self.strayKey(e); };
        window.addEventListener('keydown', this.onStrayKey, true);
        this.dialog.addEventListener('paste', function (e) { self.onPaste(e); });
        // A press outside the save menu closes it.
        this.dialog.addEventListener('pointerdown', function (e) {
            if (self.saveMenu && !self.saveBox.contains(e.target)) {
                self.toggleSaveMenu(false);
            }
        }, true);
        this.dialog.addEventListener('keyup', function (e) {
            self.holdSelectKey(e);

            if (e.key === ' ' || e.code === 'Space') {
                self.space = false;
                self.stage.classList.remove('pgie-panning');
            }
        });
        this.stage.addEventListener('wheel', function (e) { self.onWheel(e); }, { passive: false });
        this.stage.addEventListener('pointerdown', function (e) { self.onDown(e); });
        this.stage.addEventListener('pointermove', function (e) {
            self.holdSelectKey(e);
            self.onMove(e);
        });
        this.stage.addEventListener('pointerup', function (e) { self.onUp(e); });
        this.stage.addEventListener('pointercancel', function (e) { self.onUp(e); });
        // Touch has its own double tap (onTap); a dblclick the browser makes
        // from those taps is left out.
        this.stage.addEventListener('dblclick', function (e) {
            if (Date.now() - self.lastTouch > 700) {
                self.onDouble(e);
            }
        });

        this.onFullscreenChange = function () {
            if (!document.fullscreenElement && self.full) {
                self.setFull(false, true);
            }
        };
        document.addEventListener('fullscreenchange', this.onFullscreenChange);

        if (typeof ResizeObserver !== 'undefined') {
            this.resizer = new ResizeObserver(function () { self.onResize(); });
            this.resizer.observe(this.stage);

            // The bar's width, and what a new state, size or button took of
            // it. The same widths give the same step, so it settles at once.
            if (!this.tools.mini) {
                this.headSizer = new ResizeObserver(function () { self.fitHead(); });
                Array.prototype.forEach.call(this.head.root.querySelectorAll('.pg-doc-head-state, .pg-doc-head-meta, .pg-doc-head-slot, .pgie-savebox'), function (n) { self.headSizer.observe(n); });
                this.headSizer.observe(this.head.root);
            }
        } else {
            this.onWindowResize = function () { self.onResize(); };
            window.addEventListener('resize', this.onWindowResize);
        }

        // The windows open behind the canvas (strayKey()).
        this.behind = Array.prototype.slice.call(document.querySelectorAll('dialog[open]'));
        document.body.appendChild(this.dialog);
        this.dialog.classList.toggle('pgie-dialog--full', this.full);
        this.dialog.showModal();
        // The stage takes the focus, so the keys work at once and no button
        // is drawn focused on opening.
        this.stage.focus();
        this.renderTools();
        this.render();
    };

    // ---- the picture ----

    Editor.prototype.load = function () {
        var self = this;

        if (this.doc.artboard) {
            this.paintGround(this.doc.artboard);
            this.setReady();

            // A plain video from Files opens as a canvas holding it.
            if (this.opts.clip && this.opts.clip.url && this.clipOpen) {
                this.clipOpen(this.opts.clip);
            }

            return;
        }

        if (((this.saveMode === 'replace') || (this.saveMode === 'copy')) && (this.opts.fileId || this.opts.fileName)) {
            this.openRequest(0);

            return;
        }

        this.loadImage(this.opts.src || '');
    };

    // The server names the file, its address and whether a save may write over
    // it; a file asked for by name gets its id here. A request that never came
    // back, or came back as no JSON (a gateway's error page), is lost: made
    // once more by itself, then once a press of "Try again". The server's own
    // refusal is final. Only the newest request counts, as in loadImage().
    Editor.prototype.openRequest = function (tries) {
        var self = this, turn = this.loadTurn = (this.loadTurn || 0) + 1;

        function current() {
            return (self.loadTurn === turn) && !self.finished;
        }

        function again() {
            self.openRequest(tries + 1);
        }

        function lost() {
            if (!current()) {
                return;
            }

            if (tries) {
                self.fail(t('loadError'), again);
                return;
            }

            setTimeout(function () {
                if (current()) {
                    again();
                }
            }, RETRY_MS);
        }

        this.request(this.opts.fileId ? { action: 'open', file_id: this.opts.fileId } : { action: 'open', file_name: this.opts.fileName }).then(function (r) {
            if (!r) {
                lost();
                return;
            }

            if (!current()) {
                return;
            }

            if (r.status !== 'success') {
                self.fail(r.message || t('loadError'));
                return;
            }

            self.file = r.file;
            // The version opened: a canvas's Save sends it (after).
            self.fileVersion = Number(r.version) || 0;
            self.opts.fileId = r.file.id;
            self.doc.source.fileId = r.file.id;

            if (!r.file.replace && (self.saveMode === 'replace')) {
                self.saveMode = 'copy';
                self.renderSave();
            }

            self.head.setName(r.file.name);
            self.dialog.setAttribute('aria-label', t('dialog') + ': ' + r.file.name);

            if (r.file.notice) {
                self.showMessage(r.file.notice);
            }

            self.openFile(r);
        }, lost);
    };

    // The open answer's picture into the stage; the versions part loads the
    // version a saved document was drawn on instead.
    Editor.prototype.openFile = function (r) {
        this.loadImage(this.opts.src || r.file.url);
    };

    // A file that could not be opened: the message stays on the stage and
    // only Close (Back on a phone) is left working; every tool, the panel
    // and Save are switched off, as there is nothing to edit or save. again,
    // where asking once more can help, is the work of a "Try again" button
    // under the message.
    Editor.prototype.fail = function (message, again) {
        var self = this, keep = this.closeBtn, back = this.backBtn, off = this.failOff = [], retry;

        this.notice.textContent = message;
        this.notice.classList.add('pgie-error');
        this.failed = true;
        this.root.classList.add('pgie-failed');

        Array.prototype.forEach.call(this.root.querySelectorAll('button, input, select, textarea'), function (c) {
            if ((c !== keep) && (c !== back) && !c.disabled) {
                c.disabled = true;
                off.push(c);
            }
        });

        if (again) {
            retry = el('button', { type: 'button', class: 'pgie-btn', text: t('tryAgain'), onclick: function () {
                self.unfail();
                again();
            } });
            this.notice.appendChild(retry);
        }

        if (retry || keep) {
            (retry || keep).focus({ preventScroll: true });
        }
    };

    // Back to the state of opening: what fail() switched off works again,
    // what was off before it stays off.
    Editor.prototype.unfail = function () {
        this.failed = false;
        this.root.classList.remove('pgie-failed');
        this.notice.classList.remove('pgie-error');
        this.notice.textContent = t('loading');
        this.failOff.forEach(function (c) { c.disabled = false; });
        this.failOff = [];
        // The pressed button is gone with the message.
        this.stage.focus({ preventScroll: true });
    };

    // The address of a picture's request number tries: from the second on
    // one of its own, so that a kept failure is not the answer. Another
    // site's address stays as it is: a signed one refuses an added word.
    function againSrc(src, tries) {
        var cut = src.indexOf('#'), path = (cut < 0) ? src : src.slice(0, cut), own;

        try {
            own = new URL(src, document.baseURI).origin === window.location.origin;
        } catch (err) {
            own = false;
        }

        return (tries && own) ? path + ((path.indexOf('?') < 0) ? '?' : '&') + 'retry=' + Date.now() + '-' + tries + ((cut < 0) ? '' : src.slice(cut)) : src;
    }

    // The picture into the stage. A request that fails is made once more by
    // itself, then "Try again" makes one a press. Only the newest request
    // counts: one that answers after it, or after the end, draws nothing.
    Editor.prototype.loadImage = function (src, tries) {
        var self = this, n = tries || 0, turn = this.loadTurn = (this.loadTurn || 0) + 1;
        var img = new Image();

        function current() {
            return (self.loadTurn === turn) && !self.finished;
        }

        function again() {
            self.loadImage(src, n + 1);
        }

        img.className = 'pgie-img';
        img.alt = '';
        img.draggable = false;
        img.onload = function () {
            if (!current()) {
                return;
            }

            self.doc.source.width = img.naturalWidth;
            self.doc.source.height = img.naturalHeight;
            img.style.width = img.naturalWidth + 'px';
            img.style.height = img.naturalHeight + 'px';
            self.img = img;
            self.frame.insertBefore(img, self.vignette);
            self.setReady();
        };
        img.onerror = function () {
            if (!current()) {
                return;
            }

            // No address, or bytes that are already here (a version's
            // picture): the same answer every time.
            if (!src || /^(blob|data):/i.test(src)) {
                self.fail(t('loadError'));
            } else if (n) {
                self.fail(t('loadError'), again);
            } else {
                setTimeout(function () {
                    if (current()) {
                        again();
                    }
                }, RETRY_MS);
            }
        };
        img.src = againSrc(src, n);
    };

    Editor.prototype.setReady = function () {
        if (!this.opening) {
            this.opening = M.clone(this.doc);
        }

        this.ready = true;
        this.notice.textContent = '';
        this.renderMeta();
        this.fit();
        // The panel was drawn before the picture and its document arrived:
        // a document opened from a version (saved layers, an animation)
        // shows its layers only once the panel is drawn again.
        this.render();
    };

    // The size the picture will be saved at, under the file name.
    Editor.prototype.renderMeta = function () {
        var out = M.saveSize(this.doc);

        this.sizeLabel.textContent = out.w + ' × ' + out.h + ' px';
        this.head.setMeta(this.sizeLabel.textContent);
    };

    // The head gives up what its row has no room for, one step after another
    // until the name keeps some 90 px and nothing runs under Undo and Redo:
    // the size (the foot bar shows it), the state's words (its dot and title
    // stay), the words of the slot's buttons. Measured, as the words' length
    // is the language's and the slot's buttons are the picture's. The classes
    // act from 640 px up; below, the head has its phone rules.
    Editor.prototype.fitHead = function () {
        var top = this.head.root, ident = top.querySelector('.pg-doc-head-ident'), name = this.nameEl, step;

        for (step = 0; step <= 3; step++) {
            top.classList.toggle('pgie-top--nosize', step > 0);
            top.classList.toggle('pgie-top--nostate', step > 1);
            top.classList.toggle('pgie-top--glyphs', step > 2);

            if ((ident.scrollWidth <= ident.clientWidth) && (name.clientWidth >= Math.min(name.scrollWidth, 90))) {
                return;
            }
        }
    };

    // ---- geometry ----

    Editor.prototype.cropping = function () {
        return (this.tool === 'crop') && !!this.doc.source;
    };

    Editor.prototype.turns = function () {
        var g = this.doc.geometry, src = this.doc.source;

        return M.flipRot(src.width, src.height, g.rot, g.flipX, g.flipY);
    };

    // The part of the rotated space the frame shows: all of it while
    // cropping, else what a save draws (the crop box, or the canvas around
    // it: M.saveBox()); a blank document's artboard.
    Editor.prototype.viewRect = function () {
        if (!this.doc.source) {
            return { x: 0, y: 0, w: this.doc.artboard.width, h: this.doc.artboard.height };
        }

        if (this.cropping()) {
            var fr = this.turns();

            return { x: 0, y: 0, w: fr.rw, h: fr.rh };
        }

        return M.saveBox(this.doc);
    };

    // A point of the page in the rotated space.
    Editor.prototype.toDoc = function (clientX, clientY) {
        var r = this.stage.getBoundingClientRect(), v = this.view, vr = this.viewRect();

        return [(clientX - r.left - v.x) / v.k + vr.x, (clientY - r.top - v.y) / v.k + vr.y];
    };

    // ---- view ----

    // stageInset: the height a bar along the stage's bottom takes (the
    // Animate tool's play bar), which a fitted picture stays above.
    Editor.prototype.stageSize = function () {
        return { w: this.stage.clientWidth, h: this.stage.clientHeight - (this.stageInset || 0) };
    };

    Editor.prototype.fit = function () {
        if (!this.ready) {
            return;
        }

        var vr = this.viewRect(), st = this.stageSize();

        this.cover = this.panelCover();
        this.fitMode = true;
        this.view = M.fitView(vr.w, vr.h, st.w, st.h, this.cover, (st.w < 600) ? 12 : PAD);
        this.renderView();
    };

    // How much of the stage's right side an open panel sheet covers
    // (pg_image_editor.src.css: an absolute panel on a small or short
    // screen); 0 where the panel sits beside or below the stage.
    Editor.prototype.panelCover = function () {
        if (!this.panel || !this.sheetOpen || (window.getComputedStyle(this.panel).position !== 'absolute')) {
            return 0;
        }

        var s = this.stage.getBoundingClientRect(), p = this.panel.getBoundingClientRect();

        return (p.width > 0) ? Math.max(0, Math.round(s.right - p.left)) : 0;
    };

    Editor.prototype.zoomBy = function (factor, px, py) {
        if (!this.ready) {
            return;
        }

        var st = this.stageSize();

        this.fitMode = false;
        this.view = M.zoomAt(this.view, factor, (px === undefined) ? st.w / 2 : px, (py === undefined) ? st.h / 2 : py);
        this.renderView();
    };

    Editor.prototype.zoomTo = function (k) {
        this.zoomBy(k / this.view.k);
    };

    Editor.prototype.onResize = function () {
        this.fitRail();

        if (this.fitMode) {
            this.fit();
        }
    };

    Editor.prototype.renderView = function () {
        if (!this.ready) {
            return;
        }

        var vr = this.viewRect(), v = this.view, k = v.k;

        this.frame.style.transform = 'translate(' + v.x + 'px, ' + v.y + 'px)';
        this.frame.style.width = (vr.w * k) + 'px';
        this.frame.style.height = (vr.h * k) + 'px';
        // The crop shape is the picture's: the whole frame only while the
        // canvas is the picture's own; a canvas that reaches past it keeps
        // its corners and the mat cuts the picture (the artboard part).
        this.frame.style.borderRadius = (this.cropping() || M.saveLayout(this.doc)) ? '' : shapeRadius(this.doc.geometry.cropShape, vr, k);
        // While cropping the frame shows the picture's own space: the layers
        // of a picture placed on its canvas are carried into it.
        var lr = vr, place = this.cropping() ? M.picturePlace(this.doc) : null;

        if (place) {
            lr = { x: vr.x * place.k + place.x, y: vr.y * place.k + place.y, w: vr.w * place.k, h: vr.h * place.k };
        }

        this.layersSvg.setAttribute('viewBox', [lr.x, lr.y, lr.w, lr.h].join(' '));

        if (this.img) {
            var m = M.mul(M.mul(M.scale(k), M.translate(-vr.x, -vr.y)), this.cropping() ? M.pictureMatrix(this.doc) : M.placedMatrix(this.doc));

            this.img.style.transform = 'matrix(' + m.map(function (n) { return Math.round(n * 1e6) / 1e6; }).join(', ') + ')';
        }

        this.zoomLabel.textContent = pct(Math.round(k * 100));

        var self = this;

        Editor.views.forEach(function (view) { view.call(self); });
    };

    Editor.prototype.onWheel = function (e) {
        if (!this.ready) {
            return;
        }

        e.preventDefault();

        var r = this.stage.getBoundingClientRect();

        if (e.ctrlKey || e.metaKey) {
            this.zoomBy(Math.exp(-e.deltaY * 0.0025), e.clientX - r.left, e.clientY - r.top);
            return;
        }

        this.fitMode = false;
        this.view = { k: this.view.k, x: this.view.x - (e.shiftKey ? e.deltaY : e.deltaX), y: this.view.y - (e.shiftKey ? 0 : e.deltaY) };
        this.renderView();
    };

    // Moving the view: the middle button, Space and drag, or two fingers
    // (which also pinch to zoom). One finger and the left button belong to
    // the tools.
    Editor.prototype.onDown = function (e) {
        this.pointers[e.pointerId] = { x: e.clientX, y: e.clientY };

        var ids = Object.keys(this.pointers);

        // A second finger while one layer moves turns it (startTwist()).
        if ((ids.length === 2) && (e.pointerType === 'touch') && this.startTwist && this.startTwist(ids)) {
            e.preventDefault();

            try {
                this.stage.setPointerCapture(e.pointerId);
            } catch (err) {
                // The pointer is already gone.
            }

            return;
        }

        if ((e.button === 1) || this.space || (ids.length === 2)) {
            // A second finger ends a tool's drag where it is.
            if (this.drag && this.pressOn()) {
                this.pressOn().up.call(this, e);
            }

            this.press = null;

            e.preventDefault();
            this.startPan();

            try {
                this.stage.setPointerCapture(e.pointerId);
            } catch (err) {
                // The pointer is already gone.
            }
        } else if ((e.button === 0) && (ids.length === 1) && this.ready) {
            // Ctrl or Cmd held: Select's press, the tool and its panel kept.
            this.press = M.pressSelects(this.tool, this.pressState(), e) ? (Editor.selectPresses[this.tool] || Editor.pointers.select) : null;

            if (this.pressOn()) {
                this.pressOn().down.call(this, e);
            }
        }
    };

    // The pointers of the press under way: Select's when it began with Ctrl
    // or Cmd held, else the tool's own (or none).
    Editor.prototype.pressOn = function () {
        return this.press || Editor.pointers[this.tool] || null;
    };

    // What M.pressSelects() asks of the tool's own work under way.
    Editor.prototype.pressState = function () {
        return {
            mac: MAC, cropping: this.cropping(), typing: !!this.textEdit, placing: !!(this.vdraft || this.areaPoly),
            editing: !!this.nodeEdit, recording: !!this.recording
        };
    };

    // Whether Ctrl or Cmd is held where it makes a press Select's: the
    // selection's box and handles then show in every tool.
    Editor.prototype.selectShown = function () {
        return !!this.selectKey && M.pressSelects(this.tool, this.pressState(), { ctrlKey: true, metaKey: true, button: 0 });
    };

    // Ctrl or Cmd pressed or let go (a key or a pointer event tells): the
    // selection is drawn again in a tool that does not show it.
    Editor.prototype.holdSelectKey = function (e) {
        var on = !!(MAC ? e.metaKey : e.ctrlKey);

        if (on === this.selectKey) {
            return;
        }

        this.selectKey = on;

        if (this.ready && this.renderSelection && (Editor.selectTools.indexOf(this.tool) < 0)) {
            this.renderSelection();
        }
    };

    Editor.prototype.startPan = function () {
        var ids = Object.keys(this.pointers);

        this.pan = { view: this.view, at: this.centroid(ids), dist: this.spread(ids), count: ids.length };
        this.fitMode = false;
        this.stage.classList.add('pgie-panning');
    };

    Editor.prototype.centroid = function (ids) {
        var x = 0, y = 0, self = this;

        ids.forEach(function (id) { x += self.pointers[id].x; y += self.pointers[id].y; });

        return { x: x / ids.length, y: y / ids.length };
    };

    Editor.prototype.spread = function (ids) {
        if (ids.length < 2) {
            return 0;
        }

        var a = this.pointers[ids[0]], b = this.pointers[ids[1]];

        return Math.hypot(a.x - b.x, a.y - b.y);
    };

    Editor.prototype.onMove = function (e) {
        if (!this.pointers[e.pointerId]) {
            return;
        }

        this.pointers[e.pointerId] = { x: e.clientX, y: e.clientY };

        if (this.drag && (this.drag.kind === 'twist')) {
            this.moveTwist(e);
            return;
        }

        if (this.drag && this.pressOn()) {
            this.pressOn().move.call(this, e);
            return;
        }

        if (!this.pan) {
            return;
        }

        var ids = Object.keys(this.pointers);

        if (ids.length !== this.pan.count) {
            this.startPan();
            return;
        }

        var c = this.centroid(ids), r = this.stage.getBoundingClientRect();
        var v = { k: this.pan.view.k, x: this.pan.view.x + c.x - this.pan.at.x, y: this.pan.view.y + c.y - this.pan.at.y };

        if (this.pan.dist > 0) {
            v = M.zoomAt(v, this.spread(ids) / this.pan.dist, c.x - r.left, c.y - r.top);
        }

        this.view = v;
        this.renderView();
    };

    Editor.prototype.onUp = function (e) {
        delete this.pointers[e.pointerId];

        // Either finger ends a twist; the other one then does nothing.
        if (this.drag && (this.drag.kind === 'twist')) {
            this.endDrag();
            return;
        }

        if (this.drag && this.pressOn()) {
            this.pressOn().up.call(this, e);
        }

        this.press = null;

        if (!this.pan) {
            this.onTap(e);
            return;
        }

        if (Object.keys(this.pointers).length) {
            this.startPan();
            return;
        }

        this.pan = null;

        if (!this.space) {
            this.stage.classList.remove('pgie-panning');
        }
    };

    // A double click, or two taps of a finger close together, on the stage:
    // the actual size at that point from the fitted view, else the fitted
    // view again. Not on the mini bar's buttons.
    Editor.prototype.onDouble = function (e) {
        var tool = (this.ready && M.pressSelects(this.tool, this.pressState(), e)) ? (Editor.selectPresses[this.tool] || Editor.pointers.select) : Editor.pointers[this.tool];

        if (!this.ready || (e.target && e.target.closest && e.target.closest('.pgie-mini'))) {
            return;
        }

        if (tool && tool.double && tool.double.call(this, e)) {
            return;
        }

        if (this.fitMode) {
            var r = this.stage.getBoundingClientRect();

            this.zoomBy(1 / this.view.k, e.clientX - r.left, e.clientY - r.top);
        } else {
            this.fit();
        }
    };

    Editor.prototype.onTap = function (e) {
        if (e.pointerType !== 'touch') {
            return;
        }

        var now = Date.now(), last = this.tap;

        this.lastTouch = now;
        this.tap = { t: now, x: e.clientX, y: e.clientY };

        if (last && (now - last.t < 320) && (Math.hypot(e.clientX - last.x, e.clientY - last.y) < 30)) {
            this.tap = null;
            this.onDouble(e);
        }
    };

    // ---- tools ----

    Editor.prototype.renderTools = function () {
        var self = this, host = this.tools.mini ? this.mini : this.rail;

        host.textContent = '';
        this.toolButtons = {};
        // The rail joins the photo tools and the vector tools in one item
        // each (M.railItems()); the mini bar keeps a button per tool.
        this.railItems = this.tools.mini ? this.tools.list.map(function (id) { return { id: id, modes: [id] }; }) : M.railItems(this.tools.list);

        this.railItems.forEach(function (item) {
            var b = button(self.tools.mini ? 'pgie-mtool' : 'pgie-tool', t('tool_' + item.id), item.id, function () { self.pickItem(item); }, true);

            self.toolButtons[item.id] = b;
            host.appendChild(b);
        });

        if (this.tools.mini) {
            host.appendChild(el('span', { class: 'pgie-sepv' }));
            host.appendChild(this.undoBtn);
            host.appendChild(this.redoBtn);
        } else {
            host.appendChild(el('div', { class: 'pgie-grow' }));

            // The rail's foot: the layers list, from any tool (the layers
            // part, toggleLayers()); a call without Select has no layers.
            this.layersBtn = null;

            if (this.toggleLayers && (this.tools.list.indexOf('select') >= 0)) {
                this.layersBtn = button('pgie-tool pgie-layersbtn', t('layers'), 'layers', function () { self.toggleLayers(); }, true);
                host.appendChild(this.layersBtn);
            }

            this.fitRail();
        }
    };

    // A rail too short for its buttons draws them closer, then keeps only
    // their icons (each button's title still names it). What does not fit
    // even then scrolls, under the Layers button that stays at the foot
    // (pg_image_editor.src.css). Run on a new rail and on a resize only, as
    // it measures the rail.
    Editor.prototype.fitRail = function () {
        var rail = this.rail;

        if (!rail || this.tools.mini) {
            return;
        }

        rail.classList.remove('pgie-rail-tight', 'pgie-rail-icons');

        ['pgie-rail-tight', 'pgie-rail-icons'].forEach(function (cls) {
            if (rail.scrollHeight > rail.clientHeight + 1) {
                rail.classList.add(cls);
            }
        });

        this.fitRailLabels();
    };

    // A rail label of one word (Turkish "Animasyon", "Katmanlar",
    // "Fotoğraf") is kept on one line: it is shrunk a little until it fits
    // the button's width, down to a floor, instead of breaking inside the
    // word. A label of several words ("Dışa Aktar") still wraps between
    // them; a single word that does not fit even at the floor falls back to
    // breaking, never running over the button (#6613).
    Editor.prototype.fitRailLabels = function () {
        var rail = this.rail, min = 8.5;

        if (!rail || this.tools.mini || rail.classList.contains('pgie-rail-icons')) {
            return;
        }

        Array.prototype.forEach.call(rail.querySelectorAll('.pgie-tool > span'), function (span) {
            var size;

            span.style.whiteSpace = '';
            span.style.fontSize = '';

            if (/\s/.test(span.textContent) || !span.clientWidth) {
                return;
            }

            span.style.whiteSpace = 'nowrap';
            size = parseFloat(window.getComputedStyle(span).fontSize) || 10.5;

            while ((span.scrollWidth > span.clientWidth) && (size > min)) {
                size -= 0.5;
                span.style.fontSize = size + 'px';
            }

            if (span.scrollWidth > span.clientWidth) {
                span.style.whiteSpace = '';
                span.style.fontSize = '';
            }
        });
    };

    // A rail item: the tool it shows again (its sheet toggles), else the
    // mode it opened last, its first the first time.
    Editor.prototype.pickItem = function (item) {
        this.pickTool((item.modes.indexOf(this.tool) >= 0) ? this.tool : M.railOpen(item, this.railLast, !!this.doc.source));
    };

    // The mode bar at the top of a rail group's panel: one row that never
    // wraps (more than five modes scroll sideways); the open mode shows its
    // icon and name and takes the width left, the others their icon, their
    // name in the tooltip and for a screen reader. Null for a tool that is
    // an item of its own. Pressing the open mode again picks nothing; a
    // tool may answer it with modeAgain(mode).
    Editor.prototype.modeSwitch = function () {
        var self = this, item = M.railItemOf(this.railItems, this.tool);

        if (!item || (item.modes.length < 2)) {
            return null;
        }

        var strings = config().strings || {};
        var bar = el('div', { class: 'pgie-modebar', role: 'group', 'aria-label': t('railMode') });

        item.modes.forEach(function (m) {
            var on = (m === self.tool), label = t((strings['mode_' + m] !== undefined) ? 'mode_' + m : 'tool_' + m), key = M.toolKey(m, self.tools.list);
            var b = el('button', { type: 'button', class: on ? 'on' : '', 'aria-pressed': on ? 'true' : 'false', title: label, onclick: function () {
                if (m !== self.tool) {
                    self.pickTool(m);
                } else if (self.modeAgain) {
                    self.modeAgain(m);
                }
            } }, [ICONS[m] ? icon(m) : null, el('span', { text: label })]);

            // The mode's letter, as a tool button carries its own.
            if (key) {
                b.title = label + ' (' + key + ')';
                b.setAttribute('aria-keyshortcuts', key);
            }

            bar.appendChild(b);
        });

        return arrowKeys(bar);
    };

    Editor.prototype.pickTool = function (id) {
        if (this.tools.list.indexOf(id) < 0) {
            return;
        }

        // Another tool after Crop keeps the crop.
        if (this.cropping() && (id !== 'crop')) {
            this.applyCrop(id);
            return;
        }

        var entering = (id === 'crop') && (this.tool !== 'crop') && !!this.doc.source;

        // A tool opens the sheet; pressing the active tool again closes or
        // opens it; Select opens it only on that second press. A tool closes
        // the layers list.
        this.sheetOpen = ((id === this.tool) && !this.layersOpen) ? !this.sheetOpen : (id !== 'select');
        this.layersOpen = false;
        this.tool = id;

        if (entering) {
            this.enterCrop();
            this.fit();
        }

        this.render();
    };

    // Opens the canvas's documentation in a new tab at the section of what
    // is open (M.helpAnchor()).
    Editor.prototype.openHelp = function () {
        var types = (this.tool === 'select') ? this.selected().map(function (l) { return l.type; }) : [];
        var anchor = M.helpAnchor(this.tool, {
            layersOpen: !!this.layersOpen,
            versionsOpen: !!this.versionsOpen,
            types: types,
            artboard: !!this.doc.artboard,
            motion: M.hasMotion(this.doc)
        });
        var win = window.open(String(config().help).split('#')[0] + '#' + anchor, '_blank', 'noopener');

        if (win) {
            win.opener = null;
        }
    };

    Editor.prototype.renderPanel = function () {
        if (!this.panel) {
            return;
        }

        // The title names what the panel shows: the layers list, the
        // selection's type, the canvas, or the tool (M.panelTitle()).
        var types = (this.tool === 'select') ? this.selected().map(function (l) { return l.type; }) : [];
        var key = M.panelTitle(this.tool, types, !!this.doc.artboard, !!this.layersOpen);

        // A clip of an animated picture is no video.
        if ((key === 'layer_video') && this.selected().every(function (l) { return !!l.picture; })) {
            key = 'clipPictureName';
        }

        var strings = config().strings || {}, title = t((strings[key] !== undefined) ? key : 'layers');
        var body = el('div', { class: 'pgie-pb' });
        var header = (!this.layersOpen && Editor.headers[this.tool]) ? Editor.headers[this.tool].call(this) : null;
        var modes = this.layersOpen ? null : this.modeSwitch();
        var self = this;
        var close = button('pgie-ibtn sm pgie-sheet-close', t('closePanel'), 'close', function () {
            self.sheetOpen = false;
            self.render();
        });

        if (this.layersOpen) {
            this.layerList(body);
        } else if (Editor.panels[this.tool]) {
            Editor.panels[this.tool].call(this, body);
        }

        this.panel.textContent = '';
        this.panel.setAttribute('aria-label', title);
        // A body built of the panel's parts runs to the panel's foot, where
        // its foot bar stays.
        this.panel.classList.toggle('pgie-panel-parts', body.classList.contains('pgie-parts'));

        // A rail group's panel starts with its mode bar, which names the
        // open mode: no title row. The sheet's close stands at the bar's
        // end, the panel's one action (Reset) at the right of a part head
        // over the body. A tool of its own keeps its title row.
        if (modes) {
            this.panel.appendChild(el('div', { class: 'pgie-modehead' }, [modes, close]));

            if (header) {
                body.insertBefore(el('div', { class: 'pgie-part-head pgie-headact' }, [el('span'), header]), body.firstChild);
            }
        } else {
            this.panel.appendChild(el('div', { class: 'pgie-ph pgie-headrow' }, [
                el('h2', { text: title }),
                el('div', { class: 'pgie-grow' }),
                header,
                close
            ]));
        }

        this.panel.appendChild(body);
    };

    Editor.prototype.render = function () {
        var self = this, group = M.railItemOf(this.railItems, this.tool);

        // A group reopens the mode shown last, however it was reached (its
        // switch, a letter, leaving Crop).
        if (group && (group.modes.length > 1)) {
            this.railLast[group.id] = this.tool;
        }

        // While the layers list is open its button is the one pressed; a
        // group's is pressed in each of its modes.
        (this.railItems || []).forEach(function (item) {
            var id = item.id, on = (item.modes.indexOf(self.tool) >= 0) && !self.layersOpen;

            self.toolButtons[id].classList.toggle('on', on);
            self.toolButtons[id].setAttribute('aria-pressed', on ? 'true' : 'false');
        });

        if (this.layersBtn) {
            this.layersBtn.classList.toggle('on', !!this.layersOpen);
            this.layersBtn.setAttribute('aria-pressed', this.layersOpen ? 'true' : 'false');
        }

        this.root.classList.toggle('pgie-sheet-closed', !this.sheetOpen);

        // An opened or closed panel sheet changes the room a fitted picture has.
        if (this.fitMode && this.ready && (this.panelCover() !== (this.cover || 0))) {
            this.fit();
        }
        this.hint.textContent = t(Editor.hints[this.tool] || 'hintView');
        // The status line cuts a long hint with an ellipsis; its full text,
        // the Ctrl+V sentence at its end too, stays readable on hover.
        this.hint.title = this.hint.textContent;
        this.undoBtn.disabled = !this.history.canUndo();
        this.redoBtn.disabled = !this.history.canRedo();

        var before = this.panelControls(), index = before.nodes.indexOf(document.activeElement);

        this.renderPanel();
        this.renderView();
        this.focusBack(before, index, null);
    };

    // A button a redraw took away leaves the focus on the page body, where
    // the editor's keys no longer arrive: its new copy in the panel takes it
    // back, else the stage. before is the panel's controls as they were
    // (panelControls()), index the focused one's place there, caret a
    // field's [start, end] or null.
    Editor.prototype.focusBack = function (before, index, caret) {
        var now = document.activeElement;

        // A button switched off under the focus (Undo at the last step) still
        // reads as the active element here; the browser drops it to the page
        // body a moment later.
        if (now && !now.disabled && this.dialog.contains(now)) {
            return;
        }

        var after = this.panelControls(), back = after.nodes[M.focusMatch(before.list, index, after.list)];

        if (back) {
            back.focus({ preventScroll: true });
        }

        // One the change disabled (Bring to front, at the front) or hid
        // (Reset, with nothing set) cannot hold it.
        if (!back || (document.activeElement !== back)) {
            this.stage.focus({ preventScroll: true });
        } else if (caret) {
            back.setSelectionRange(caret[0], caret[1]);
        }
    };

    // The panel drawn alone (an answer that arrived, a style set with no
    // layer selected) keeps the focus as render() does, with a field's
    // caret. Set on the editor itself, so it runs around every part's own
    // renderPanel().
    Editor.prototype.holdPanelFocus = function () {
        var draw = this.renderPanel;

        this.renderPanel = function () {
            var before = this.panelControls(), had = document.activeElement, index = before.nodes.indexOf(had), caret = null;

            // Only a text field tells its caret; other inputs answer null.
            if ((index >= 0) && (typeof had.selectionStart === 'number')) {
                caret = [had.selectionStart, had.selectionEnd];
            }

            draw.apply(this, arguments);

            if (index >= 0) {
                this.focusBack(before, index, caret);
            }
        };
    };

    // The panel's focusable controls in order, each described for
    // M.focusMatch() by its tag and label (name) and its tag and classes (cls).
    Editor.prototype.panelControls = function () {
        var nodes = this.panel ? Array.prototype.slice.call(this.panel.querySelectorAll('button, input, select, textarea, a[href], [tabindex]')) : [];

        return {
            nodes: nodes,
            list: nodes.map(function (n) {
                var label = n.getAttribute('aria-label') || n.getAttribute('title') || (n.textContent || '').trim();

                return { name: n.tagName + '|' + (n.type || '') + '|' + label, cls: n.tagName + '|' + (n.getAttribute('class') || '') };
            })
        };
    };

    // ---- document changes ----

    // Every change goes through here: the history keeps the document as it
    // was, mutate() changes it. Calls with the same key in a row (a slider
    // drag) are one undo step.
    // viewOnly redraws the stage and the undo buttons but not the panel, so
    // a slider being dragged keeps its place.
    Editor.prototype.change = function (mutate, key, viewOnly) {
        var before = M.clone(this.doc);

        mutate(this.doc);
        // A crop of a picture placed on its canvas keeps the canvas.
        M.keepCanvas(before, this.doc);
        // Followers of a moved target go with it; a deleted target's let go.
        M.attachKeep(before, this.doc, this.attachFit.bind(this));

        // A step that would undo nothing is not kept (the colour input's
        // closing change after its live ones, the same swatch pressed
        // again); it still ends the step before it.
        if (!this.history.continues(key) && M.sameDocument(before, this.doc)) {
            this.history.key = null;
        } else {
            this.history.push(before, key);
        }

        // A change that brings the opening document back (a filter put
        // back, a slider back at 0) leaves nothing to save.
        this.settleDirty();
        this.layersDirty = true;
        // A ratio, a shape or a box drag can change the saved size.
        this.renderMeta();

        if (viewOnly) {
            this.undoBtn.disabled = !this.history.canUndo();
            this.redoBtn.disabled = !this.history.canRedo();
            this.renderView();
            return;
        }

        this.render();
    };

    // A follower scaled with its target (M.attachKeep()): copy c of layer
    // o with its type's own resize redone (a text's letters).
    Editor.prototype.attachFit = function (o, c) {
        var own = (Editor.layerTypes[o.type] || {}).resize, box = { x: c.x, y: c.y, w: c.w, h: c.h };

        return own ? Object.assign(c, own.call(this, o, box, 'se'), box) : c;
    };

    // A whole new document from the model (a turn, a flip, a reset).
    Editor.prototype.replaceDoc = function (next, key) {
        this.history.push(M.clone(this.doc), key);
        this.doc = next;
        this.settleDirty();
        this.layersDirty = true;
        this.renderMeta();
        this.fit();
        this.render();
    };

    // Changed is different from the opening document: Cancel, undo or four
    // quarter turns that bring it back leave nothing to save.
    Editor.prototype.settleDirty = function () {
        this.dirty = !M.sameDocument(this.doc, this.opening);
        this.showState();
    };

    // The head's state: "Saving…" while a save or a send runs, "Unsaved
    // changes" once the document differs from the one opened or saved, or
    // the last save lost its layers, "Saved" with the time after a save,
    // else none.
    Editor.prototype.showState = function () {
        if (this.head) {
            var unsaved = this.dirty || this.unkept;

            if (this.saving || unsaved || !this.savedAt) {
                this.head.setState(this.saving ? 'saving' : (unsaved ? 'unsaved' : null));
            } else {
                this.head.setState('saved', { time: this.savedAt });
            }
        }
    };

    Editor.prototype.restore = function (snapshot) {
        if (!snapshot) {
            return;
        }

        this.doc = snapshot;

        // An undone or redone deletion of the picture changes the kind.
        if (this.syncKind) {
            this.syncKind();
        }

        this.settleDirty();
        this.layersDirty = true;
        this.keepSelection();
        this.setReady();
        this.render();
    };

    Editor.prototype.undo = function () {
        this.restore(this.history.undo(M.clone(this.doc)));
    };

    Editor.prototype.redo = function () {
        this.restore(this.history.redo(M.clone(this.doc)));
    };

    // ---- keys ----

    // What M.ownsKey() and M.typesIn() ask of an element.
    function fieldInfo(n) {
        return (n && n.tagName) ? {
            tag: n.tagName,
            type: n.type,
            role: n.getAttribute ? n.getAttribute('role') : null,
            editable: n.isContentEditable
        } : null;
    }

    // A key pressed while nothing holds the focus (its button switched off, a
    // press on the bare bar) goes to the page body, past the editor and on to
    // the screen behind it: there Delete binned the edited picture. The box
    // in front, else the stage, takes the focus and the key instead. A window
    // opened over the canvas keeps its keys.
    Editor.prototype.strayKey = function (e) {
        var self = this, tg = e.target, boxes, home, again;

        if (this.finished || !this.dialog.open || ((tg !== document.body) && (tg !== document.documentElement))) {
            return;
        }

        if (Array.prototype.some.call(document.querySelectorAll('dialog[open]'), function (d) {
            return (d !== self.dialog) && (self.behind.indexOf(d) < 0);
        })) {
            return;
        }

        boxes = Array.prototype.filter.call(this.root.querySelectorAll('[aria-modal="true"]'), function (n) { return n.getClientRects().length > 0; });
        home = boxes[boxes.length - 1];
        home = home ? (home.querySelector('button:not(:disabled), input:not(:disabled)') || home) : this.stage;
        home.focus({ preventScroll: true });
        e.stopImmediatePropagation();

        again = new KeyboardEvent('keydown', {
            key: e.key, code: e.code, location: e.location, repeat: e.repeat, isComposing: e.isComposing, bubbles: true, cancelable: true,
            ctrlKey: e.ctrlKey, metaKey: e.metaKey, shiftKey: e.shiftKey, altKey: e.altKey
        });

        if (!home.dispatchEvent(again)) {
            e.preventDefault();
        }
    };

    Editor.prototype.onKey = function (e) {
        var mod = e.ctrlKey || e.metaKey, k = e.key, tg = e.target;
        // A slider, a checkbox, a colour or a button keeps the editor's keys
        // (M.typesIn()); a list keeps its own, but has no undo.
        var typing = M.typesIn(fieldInfo(tg)) || (((tg && tg.tagName) === 'SELECT') && !(mod && /^[zy]$/i.test(k)));

        // A focused button, link or field that uses Enter or Space itself
        // gets pressed instead of the editor's shortcut.
        var owns = M.ownsKey(fieldInfo(tg), k);

        if (e.isComposing) {
            return;
        }

        // Tab stays in the editor and in an open box (trapTab()).
        if ((k === 'Tab') && !mod && this.trapTab && this.trapTab(e)) {
            return;
        }

        if (this.saving) {
            e.preventDefault();
            return;
        }

        // Escape on the key itself, in every state: the dialog's cancel
        // event can no longer be held after one press without a click.
        if (k === 'Escape') {
            e.preventDefault();

            if (this.saveMenu) {
                this.toggleSaveMenu(false);
                (this.menuBtn || this.saveBtn).focus();
            } else {
                this.onEscape();
            }

            return;
        }

        // A file that could not be opened answers only Escape (above).
        if (this.failed) {
            return;
        }

        if (mod && (k === 's' || k === 'S')) {
            e.preventDefault();
            this.save();
            return;
        }

        if (this.confirmBox || this.saveMenu || typing) {
            return;
        }

        // A focused slider or radio button steps its own value with the
        // arrows, Home, End and the page keys; Ctrl+Z still reaches the editor.
        if (owns && !mod && (k !== 'Enter') && (k !== ' ')) {
            return;
        }

        for (var i = 0; i < Editor.keys.length; i++) {
            if (Editor.keys[i].call(this, e, mod, k)) {
                e.preventDefault();
                return;
            }
        }

        if (this.cropping() && (k === 'Enter') && !owns) {
            e.preventDefault();
            this.applyCrop();
            return;
        }

        if (mod && (k === 'z' || k === 'Z')) {
            e.preventDefault();

            if (e.shiftKey) {
                this.redo();
            } else {
                this.undo();
            }

            return;
        }

        if (mod && (k === 'y' || k === 'Y')) {
            e.preventDefault();
            this.redo();
            return;
        }

        if (mod) {
            return;
        }

        if (k === ' ' && owns) {
            return;
        } else if (k === ' ' && !this.space) {
            e.preventDefault();
            this.space = true;
            this.stage.classList.add('pgie-panning');
        } else if (k === '+' || k === '=') {
            this.zoomBy(ZOOM_STEP);
        } else if (k === '-' || k === '_') {
            this.zoomBy(1 / ZOOM_STEP);
        } else if (k === '0') {
            this.fit();
        } else if (k === '1') {
            this.zoomTo(1);
        }
    };

    // After a tool's own state, the question and a crop, Escape clears what
    // is selected, what shows first: layers the tool outlines, then the
    // selected area's marching ants (shown with every tool), then layers
    // the tool holds without outlining them. Then it leaves full screen,
    // then closes.
    Editor.prototype.onEscape = function () {
        var outlined;

        if (this.saving) {
            return;
        }

        for (var i = 0; i < Editor.escapes.length; i++) {
            if (!this.confirmBox && Editor.escapes[i].call(this)) {
                return;
            }
        }

        outlined = (Editor.selectTools.indexOf(this.tool) >= 0) && (this.sel.length > 0);

        if (this.confirmBox) {
            this.closeConfirm();
        } else if (this.cropping()) {
            this.cancelCrop();
        } else if (outlined) {
            this.select([]);
        } else if (this.areaSelected && this.areaSelected()) {
            this.areaClear();
        } else if (this.sel.length) {
            this.select([]);
        } else if (this.full) {
            this.setFull(false);
        } else {
            this.requestClose();
        }
    };

    // ---- full screen ----

    // The class fills the window; the Fullscreen API, where the browser
    // allows it, then fills the screen. Leaving the browser's full screen
    // (its own Escape) drops back to the window too. The screen is asked of
    // the inner box (.pgie): the Fullscreen API refuses <dialog> elements,
    // and the box stays inside the modal dialog, so its keys and focus
    // still work.
    Editor.prototype.setFull = function (on, fromBrowser) {
        this.full = !!on;
        this.dialog.classList.toggle('pgie-dialog--full', this.full);
        this.fullBtn.textContent = '';
        this.fullBtn.appendChild(icon(this.full ? 'shrink' : 'expand'));
        this.fullBtn.title = this.full ? t('exitFullscreen') : t('fullscreen');
        this.fullBtn.setAttribute('aria-label', this.fullBtn.title);
        this.fullBtn.setAttribute('aria-pressed', this.full ? 'true' : 'false');

        if (fromBrowser) {
            return;
        }

        try {
            if (this.full && this.root.requestFullscreen && !document.fullscreenElement) {
                this.root.requestFullscreen().catch(function () { /* the window class stays */ });
            } else if (!this.full && document.fullscreenElement && document.exitFullscreen) {
                document.exitFullscreen().catch(function () { /* already left */ });
            }
        } catch (err) {
            // No Fullscreen API: the window class is enough.
        }
    };

    // ---- save and close ----

    // The main button, and beside it a narrow chevron button flush on its
    // right that opens the canvas's own menu when it has a choice
    // (M.sendMenu()): Save as a copy when Save writes over a file, the
    // sends to Workspace channels the caller allows (options.send), Download.
    Editor.prototype.renderSave = function () {
        var self = this, mini = this.tools.mini;

        this.saveBox.textContent = '';
        this.saveMenu = null;
        this.saveBtn = button('pgie-btn pgie-primary pgie-savebtn', this.saveLabel(), null, function () { self.save(); }, false);
        this.saveBtn.appendChild(el('span', { class: 'pgie-savefull' }));
        this.saveBtn.appendChild(el('span', { class: 'pgie-saveshort', 'aria-hidden': 'true' }));
        this.labelSave(this.saveLabel());
        this.saveBox.appendChild(this.saveBtn);
        this.menuBtn = null;

        if (!mini && (M.sendMenu(this.sendContext()).length || this.partsMenu())) {
            this.menuBtn = button('pgie-btn pgie-primary pgie-caret', t('moreSave'), 'chev', function () { self.toggleSaveMenu(); });
            this.menuBtn.setAttribute('aria-haspopup', 'menu');
            this.menuBtn.setAttribute('aria-expanded', 'false');
            this.saveBox.appendChild(this.menuBtn);
        }

        this.saveBox.classList.toggle('pgie-split', !!this.menuBtn);
    };

    // Whether a part offers an item of its own in the save menu (a channel's
    // menu keeps to its own), so the chevron is drawn without a main one.
    Editor.prototype.partsMenu = function () {
        if (this.sendContext().channel) {
            return false;
        }

        return Editor.menuItems.some(function (item) { return !!item.call(this); }, this);
    };

    // What the main button's menu offers depends on (M.sendMenu()).
    // options.send: { channels() -> Promise of [{id, name}] the person may
    // write in, url(id) -> where a canvas is posted in that channel,
    // current: the channel the main button posts in, if any }.
    Editor.prototype.sendContext = function () {
        var send = this.opts.send;
        var ok = !!send && (typeof send.channels === 'function') && (typeof send.url === 'function');

        return {
            channel: ok && (this.saveMode === 'url'),
            // A main button that asks for the channel sends nowhere else.
            send: ok && !this.asksChannel(),
            // Save to Files: someone who may edit a folder (the server asks
            // again of the folder chosen at every save).
            files: !!config().filesEdit && !!config().api,
            replace: this.saveMode === 'replace',
            motion: M.hasMotion(this.doc) || (M.sceneCount(this.doc) > 1),
            artboard: !!this.doc.artboard,
            // A photo of Files: the server draws its picture for the copy
            // sent as a canvas (canvasCopy()).
            convert: !this.doc.artboard && !!this.opts.fileId && !!config().api
        };
    };

    // save.ask: the main button posts in a channel it asks for first.
    Editor.prototype.asksChannel = function () {
        var send = this.opts.send;

        return !!(this.opts.save || {}).ask && !!send && (typeof send.channels === 'function') && (typeof send.url === 'function');
    };

    // The send list under the main button; the channel chosen is where the
    // main button's save goes (save.url).
    Editor.prototype.askChannel = function () {
        var self = this;

        this.toggleSaveMenu(false);
        this.saveMenu = el('div', { class: 'pgie-menu', role: 'menu', 'aria-label': t('sendChannel').replace(/\u2026$/, '') });
        this.saveBox.appendChild(this.saveMenu);
        this.openSendList(function (channel) {
            self.opts.save.url = self.opts.send.url(channel.id);
            self.save('url');
        });
    };

    // A file that opens as a canvas only once its answer came: the chevron
    // follows when its menu gains or loses every choice.
    Editor.views.push(function () {
        if (this.saveBox && !this.tools.mini && !this.saving && !this.saveMenu
            && (!!this.menuBtn !== (M.sendMenu(this.sendContext()).length > 0))) {
            this.renderSave();
        }
    });

    // The main button's words: the full ones, and under 576 px the caller's
    // short form (save.short) shown in their place by the stylesheet; the
    // full words stay its title and aria-label at every width.
    Editor.prototype.labelSave = function (full, short) {
        var save = this.opts.save || {};

        if (short === undefined) {
            short = ((this.saveMode === 'url') && save.short) ? String(save.short) : full;
        }

        this.saveBtn.title = full;
        this.saveBtn.setAttribute('aria-label', full);
        this.saveBtn.querySelector('.pgie-savefull').textContent = full;
        this.saveBtn.querySelector('.pgie-saveshort').textContent = short;
    };

    // A caller's own word for its save (save.label), else Done or Save.
    Editor.prototype.saveLabel = function () {
        var save = this.opts.save || {};

        if ((this.saveMode === 'url') && save.label) {
            return String(save.label);
        }

        return this.tools.mini ? t('done') : t('save');
    };

    Editor.prototype.toggleSaveMenu = function (open) {
        var self = this, c;

        open = (open === undefined) ? !this.saveMenu : open;

        if (this.saveMenu) {
            this.saveBox.removeChild(this.saveMenu);
            this.saveMenu = null;
        }

        if (!this.menuBtn) {
            return;
        }

        this.menuBtn.setAttribute('aria-expanded', open ? 'true' : 'false');

        if (!open) {
            return;
        }

        c = this.sendContext();

        var acts = {
            saveCopy: function () { self.save('copy'); },
            sendOther: function () { self.openSendList(); },
            sendChannel: function () { self.openSendList(); },
            savePicture: function () { self.openFilesPick('picture'); },
            saveVideo: function () { self.openFilesPick('video'); },
            download: function () { self.downloadCanvas(); }
        };
        var items = M.sendMenu(c).filter(function (key) { return !!acts[key]; }).map(function (key) {
            return el('button', { type: 'button', role: 'menuitem', text: t(key), onclick: function () {
                // The channel list opens in the same menu.
                if ((key !== 'sendOther') && (key !== 'sendChannel')) {
                    self.toggleSaveMenu(false);
                }

                acts[key]();
            } });
        });

        // The parts' own items after the main button's, in their order
        // (an item's order, 50 without one): the scene's picture, video,
        // GIF, the PDF, Export settings, Save as template. A channel's menu
        // keeps to its own.
        if (!c.channel) {
            items = items.concat(Editor.menuItems.map(function (item, i) {
                return { item: item, at: ((typeof item.order === 'number') ? item.order : 50) * 1000 + i };
            }).sort(function (a, b) { return a.at - b.at; }).map(function (row) { return row.item.call(self); }));
        }

        this.saveMenu = el('div', { class: 'pgie-menu', role: 'menu', 'aria-label': t('moreSave') }, items);
        this.saveBox.appendChild(this.saveMenu);

        if (items[0]) {
            items[0].focus();
        }
    };

    // The channels the person may write in, inside the open menu: a find
    // field once there are more than eight, one button a channel. A press
    // posts the canvas there as the person's own message; the editor stays
    // open, as nothing was saved where its main button saves. Given pick
    // (askChannel()), a press hands it the channel instead, a find field
    // always above.
    Editor.prototype.openSendList = function (pick) {
        var self = this, menu = this.saveMenu, send = this.opts.send, c = this.sendContext();

        if (!menu || !send) {
            return;
        }

        var title = t((c.channel && !pick) ? 'sendOther' : 'sendChannel').replace(/\u2026$/, '');
        var list = el('div', { class: 'pgie-sendlist', role: 'group', 'aria-label': title });
        var status = el('p', { class: 'pgie-sendnote', role: 'status', text: t('sendLoading') });

        menu.textContent = '';
        menu.classList.add('pgie-sendmenu');
        menu.appendChild(el('div', { class: 'pgie-menuhead', text: title }));
        menu.appendChild(status);
        menu.appendChild(list);

        Promise.resolve().then(function () { return send.channels(); }).then(function (channels) {
            if (self.saveMenu !== menu) {
                return;
            }

            channels = M.sendChannels(channels, send.current);

            if (!channels.length) {
                status.textContent = t('sendNone');
                return;
            }

            status.textContent = '';
            status.hidden = true;

            var draw = function (words) {
                list.textContent = '';
                M.sendFilter(channels, words).forEach(function (ch) {
                    list.appendChild(el('button', { type: 'button', role: 'menuitem', text: ch.name, onclick: function () {
                        self.toggleSaveMenu(false);

                        if (pick) {
                            pick(ch);
                        } else {
                            self.sendTo(ch);
                        }
                    } }));
                });
            };

            if (pick || (channels.length > 8)) {
                var find = el('input', { type: 'search', class: 'pgie-sendfind', placeholder: t('sendFind'), 'aria-label': t('sendFind') });

                find.addEventListener('input', function () { draw(find.value); });
                menu.insertBefore(find, list);
                draw('');
                find.focus();
                return;
            }

            draw('');

            if (list.firstChild) {
                list.firstChild.focus();
            }
        }, function () {
            if (self.saveMenu === menu) {
                status.textContent = t('sendError');
            }
        });
    };

    // A canvas posted in another channel (options.send.url()): the same body
    // its main button sends, to that channel's address. A photo goes as a
    // copy turned into a canvas (canvasCopy(), the artboard part); the open
    // document stays as it is.
    Editor.prototype.sendTo = function (channel) {
        var self = this;

        if (!this.ready || this.saving) {
            return;
        }

        if (this.cropping()) {
            this.applyCrop();
        }

        this.hideMessage();
        this.setSaving(true);
        this.canvasCopy().then(function (copy) {
            return self.withDoc(copy.doc, function () { return self.layersReady(); }).then(function () { return copy; });
        }).then(function (copy) {
            self.send('url', { url: self.opts.send.url(channel.id), name: channel.name, doc: copy.doc, photo: copy.photo });
        }, function (err) {
            self.setSaving(false);
            self.showMessage((err && (err.name === 'Error') && err.message) || t('sendError'), true);
        });
    };

    // fn() run with doc as the editor's document, then the editor's own back:
    // a copy is drawn and its body built by the code that draws the open one.
    Editor.prototype.withDoc = function (doc, fn) {
        var own = this.doc;

        this.doc = doc;

        try {
            return fn();
        } finally {
            this.doc = own;
        }
    };

    // Save to Files from a channel's canvas: a small window with the
    // folders the person may edit (action folders) as an indented list, the
    // last one chosen picked again (this browser's storage). A picture is
    // the canvas's PNG with its document, a new file in that folder; a
    // video goes through Save animation into it (filesFolder). The message
    // in the channel stays as it is: this is a copy.
    Editor.prototype.openFilesPick = function (kind) {
        var self = this;

        if (!this.ready || this.saving || this.confirmBox) {
            return;
        }

        var title = t(kind === 'video' ? 'saveVideo' : 'savePicture');
        var select = el('select', { id: 'pgie-files-folder', class: 'pgie-select', disabled: true });
        var note = el('p', { id: 'pgie-confirm-text', class: 'pgie-note', role: 'status', text: t('filesLoading') });
        var cancel = el('button', { type: 'button', class: 'pgie-btn', text: t('cancel'), onclick: function () { self.closeConfirm(); } });
        var go = el('button', { type: 'button', class: 'pgie-btn pgie-primary', text: t(kind === 'video' ? 'filesNext' : 'save'), disabled: true, onclick: function () {
            var opt = select.options[select.selectedIndex];

            if (!opt) {
                return;
            }

            var folder = { id: Number(opt.value), name: opt.getAttribute('data-name') || '' };

            M.filesRemember(folder.id, function (key, value) {
                try {
                    window.localStorage.setItem(key, value);
                } catch (err) {
                    // No storage: the list starts at its top next time.
                }
            });
            self.closeConfirm();

            if (kind === 'video') {
                self.filesFolder = folder;
                self.openAnimation();
            } else {
                self.saveToFiles(folder);
            }
        } });

        this.confirmBox = el('div', { class: 'pgie-confirm', role: 'dialog', 'aria-modal': 'true', 'aria-labelledby': 'pgie-confirm-title', 'aria-describedby': 'pgie-confirm-text' }, [
            el('div', { class: 'pgie-confirm-box pgie-files-box' }, [
                el('h2', { id: 'pgie-confirm-title', text: title }),
                el('label', { class: 'pgie-files-label', for: 'pgie-files-folder', text: t('filesFolder') }),
                select,
                note,
                this.dataStillLine ? this.dataStillLine() : null,
                this.framesEmptyLine ? this.framesEmptyLine() : null,
                el('div', { class: 'pgie-confirm-actions' }, [cancel, go])
            ])
        ]);
        this.confirmReturn = this.menuBtn;
        this.root.appendChild(this.confirmBox);
        cancel.focus();

        var box = this.confirmBox;

        this.request({ action: 'folders' }).then(function (r) {
            if (self.confirmBox !== box) {
                return;
            }

            if (!r || (r.status !== 'success')) {
                note.textContent = (r && r.message) || t('filesError');
                return;
            }

            if (!r.folders || !r.folders.length) {
                note.textContent = t('filesNone');
                return;
            }

            var last = M.filesRemembered(function (key) {
                try {
                    return window.localStorage.getItem(key);
                } catch (err) {
                    return null;
                }
            });

            r.folders.forEach(function (f) {
                var opt = el('option', { value: String(f.id), 'data-name': f.name, text: M.filesIndent(f.depth) + f.name });

                if (Number(f.id) === last) {
                    opt.selected = true;
                }

                select.appendChild(opt);
            });

            note.textContent = '';
            note.hidden = true;
            select.disabled = false;
            go.disabled = false;
            select.focus();
        }, function () {
            if (self.confirmBox === box) {
                note.textContent = t('filesError');
            }
        });
    };

    // The canvas's PNG and its document as a new file in a folder of Files
    // (save mode new); the editor stays open on the channel's canvas.
    Editor.prototype.saveToFiles = function (folder) {
        var self = this;

        if (!this.ready || this.saving || !this.doc.artboard) {
            return;
        }

        this.hideMessage();
        this.setSaving(true);
        this.layersReady().then(function () {
            self.send('new', { folder: folder });
        }, function () {
            self.setSaving(false);
            self.showMessage(t('saveError'), true);
        });
    };

    // A canvas's save that wrote the picture but could not keep its layers
    // (kept false in the answer): the server's sentence in place of
    // "Saved". It stays until Close or the next line: closing the canvas
    // now loses the layers.
    Editor.prototype.showUnkept = function (text) {
        var self = this;

        this.showMessage(text, true);
        clearTimeout(this.toastTimer);

        if (this.toastEl) {
            // The stage under the line takes presses for its tools: this
            // one stays the button's.
            this.toastEl.appendChild(el('span', { class: 'pgie-toastnote' }, [
                el('button', { type: 'button', class: 'pgie-toastlink', text: t('close'), onpointerdown: function (e) {
                    e.stopPropagation();
                }, onclick: function (e) {
                    e.stopPropagation();
                    self.hideMessage();
                } })
            ]));
        }
    };

    // "Saved to Files > folder" with a link that opens the folder in the
    // File Manager.
    Editor.prototype.showFilesSaved = function (folder) {
        var self = this;

        this.showMessage(t('filesSaved').replace('{folder}', function () { return folder.name; }));

        if (this.toastEl && config().filesUrl) {
            this.toastEl.appendChild(document.createTextNode(' '));
            this.toastEl.appendChild(el('a', { href: config().filesUrl + '?folder=' + encodeURIComponent(folder.id), target: '_blank', rel: 'noopener', text: t('filesOpen') }));
            clearTimeout(this.toastTimer);
            this.toastTimer = setTimeout(function () { self.hideMessage(); }, 10000);
        }
    };

    // The canvas as a PNG on this computer, drawn as a save draws it.
    Editor.prototype.downloadCanvas = function () {
        var self = this;

        if (!this.ready || this.saving || !this.doc.artboard) {
            return;
        }

        this.layersReady().then(function () {
            var a = el('a', { href: self.drawArtboard(), download: M.sendFileName(self.opts.fileName || self.blankName()) });

            document.body.appendChild(a);
            a.click();
            document.body.removeChild(a);

            if (self.dataStillSay) {
                self.dataStillSay();
            }

            self.stillSay();
        }, function () {
            self.showMessage(t('saveError'), true);
        });
    };

    // url: another endpoint that takes the same body (save.url).
    Editor.prototype.request = function (body, url) {
        return post(body, url).then(function (res) {
            // A refusal is JSON too; anything else reads as no answer, save
            // a body the web server or PHP turned away for its size.
            return res.json().catch(function () {
                return (res.status === 413) ? { status: 'error', message: t('saveTooLarge') } : null;
            });
        });
    };

    // An artboard as the PNG a new file starts from: its fill and layers.
    Editor.prototype.drawArtboard = function () {
        var a = this.doc.artboard, canvas = document.createElement('canvas'), g;

        canvas.width = a.width;
        canvas.height = a.height;
        g = canvas.getContext('2d');

        this.paintGroundOn(g, a);
        this.paintLayers(g, { x: 0, y: 0, w: a.width, h: a.height }, a.width, a.height);

        return canvas.toDataURL('image/png');
    };

    Editor.prototype.setSaving = function (on) {
        this.saving = on;
        this.showState();
        this.root.classList.toggle('pgie-busy', on);
        this.root.setAttribute('aria-busy', on ? 'true' : 'false');
        this.saveBtn.disabled = on;
        if (on) {
            this.labelSave(t('saving'), t('saving'));
        } else {
            this.labelSave(this.saveLabel());
        }

        if (this.menuBtn) {
            this.menuBtn.disabled = on;
        }

        // A button disabled while it had the focus drops it to the page,
        // where the editor's keys no longer arrive.
        if (!on && !this.dialog.contains(document.activeElement)) {
            this.stage.focus({ preventScroll: true });
        }
    };

    // A line over the stage: what the server said, gone after a while.
    Editor.prototype.showMessage = function (message, isError) {
        var self = this;

        this.hideMessage();
        this.toastEl = el('div', { class: 'pgie-toast' + (isError ? ' pgie-error' : ''), role: isError ? 'alert' : 'status', text: message });

        // A dock on the stage's foot (the scenes, the animation bar) stays
        // in sight: the notice stands 16 px above it.
        if (this.stageBar && (this.stageBar.parentNode === this.stage)) {
            this.toastEl.style.bottom = (this.stageBar.offsetHeight + 16) + 'px';
        }

        this.stage.appendChild(this.toastEl);
        this.toastTimer = setTimeout(function () { self.hideMessage(); }, isError ? 8000 : 5000);
    };

    Editor.prototype.hideMessage = function () {
        clearTimeout(this.toastTimer);

        if (this.toastEl && this.toastEl.parentNode) {
            this.toastEl.parentNode.removeChild(this.toastEl);
        }

        this.toastEl = null;
    };

    // mode: the editor's own (saveMode) or 'copy' from the menu. The server
    // makes the pixels from the original and answers with the saved file.
    // again: the second go of a save already answered for (over a newer
    // version), which asks nothing twice.
    Editor.prototype.save = function (mode, again) {
        if (!this.ready || this.saving) {
            return;
        }

        // A crop being drawn is kept, as leaving the tool keeps it.
        if (this.cropping()) {
            this.applyCrop();
        }

        mode = mode || this.saveMode;

        // No channel yet (save.ask): asked first, then saved there.
        if ((mode === 'url') && !(this.opts.save || {}).url) {
            this.askChannel();
            return;
        }

        // Nothing changed is nothing to write over; export settings are a
        // change (the export part). Save over a file leaves the canvas open
        // as it is; a canvas posted elsewhere (url) closes, and a new one
        // with nothing on it says so. One whose last save lost its layers is
        // written again.
        if ((mode !== 'callback') && !this.dirty && !this.unkept && !(this.exportRequest && this.exportRequest())) {
            var unchanged = M.saveUnchanged({ mode: mode, blank: !!this.opts.blank, reopened: !!this.reopened, doc: this.doc });

            if (unchanged !== 'save') {
                if (unchanged === 'close') {
                    this.finish(null);
                } else if (unchanged === 'empty') {
                    this.showMessage(t('canvasEmpty'), true);
                }

                return;
            }
        }

        this.writeSave(mode, again);
    };

    // The save itself, once save() knows there is something to write and
    // where; a part that asks before a save asks here (the frames part).
    Editor.prototype.writeSave = function (mode) {
        var self = this;

        if (mode === 'callback') {
            var result = { doc: M.clone(this.doc), fileId: this.doc.source ? this.doc.source.fileId : 0 };

            if (typeof this.opts.onSave === 'function') {
                this.opts.onSave(result);
            }

            this.finish(result);
            return;
        }

        this.hideMessage();
        this.setSaving(true);
        this.layersReady().then(function () {
            // A presentation sends a picture of each scene at rest.
            return (self.saveKind(mode) === 'pptx') ? self.drawSlides().then(function (slides) { self.pptxSlides = slides; }) : null;
        }).then(function () {
            self.send(mode);
        }, function () {
            self.pptxSlides = null;
            self.asPresentation = false;
            self.setSaving(false);
            self.showMessage(t('saveError'), true);
        });
    };

    // What a canvas's save writes over, as or beside its file: pptx, a slide
    // per scene (M.canvasSaveKind(); "Save as a presentation" asks for it on
    // a .png canvas), or png. A picture's save, a canvas posted elsewhere
    // (url, the Workspace) and a copy sent away (to) are pictures.
    Editor.prototype.saveKind = function (mode, to) {
        if (!this.doc.artboard || to || ((mode !== 'new') && (mode !== 'replace') && (mode !== 'copy'))) {
            return 'png';
        }

        if (this.asPresentation) {
            return 'pptx';
        }

        return M.canvasSaveKind({ presentation: !!this.opts.presentation, scenes: M.sceneCount(this.doc), file: this.opts.fileId ? (this.opts.fileName || '') : '' });
    };

    // to: { url, name } posts the canvas in another channel instead
    // (sendTo()), { folder } writes it as a new file into that folder of
    // Files (saveToFiles()); either way the editor stays open.
    Editor.prototype.send = function (mode, to) {
        var self = this, copy = (to && to.doc && (to.doc !== this.doc)) ? to.doc : null;
        var fail = function () {
            self.premixBase = null;
            self.setSaving(false);
            self.showMessage(t('saveError'), true);
        };
        // A copy (to.doc) is drawn and described instead of the open document.
        var own = function (fn) { return copy ? self.withDoc(copy, fn) : fn(); };

        // A blend over a photo first fetches the base its overlay is
        // premixed against (premixReady(), the layers part); a failed fetch
        // stops the save.
        Promise.resolve(this.premixReady ? own(function () { return self.premixReady(); }) : null).then(function () {
            var body = own(function () { return self.sendBody(mode, to); });

            self.premixBase = null;

            if (!body) {
                return;
            }

            self.request(body, to ? (to.url || '') : ((mode === 'url') ? self.opts.save.url : '')).then(function (r) {
                self.sent(r, to, mode);
            }, fail);
        }, fail);
    };

    // The body of a save: the document, the picture or overlay drawn here,
    // and what the parts add (saveHooks); null after a refusal shown.
    Editor.prototype.sendBody = function (mode, to) {
        var self = this, body = { action: 'save', mode: mode, doc: this.doc };

        // Without Imagick the server takes the colour step from here.
        if (!this.doc.artboard && !config().serverColor && M.colorMatrix(M.colorValues(this.doc))) {
            body.colour = this.drawColour();

            if (!body.colour) {
                this.setSaving(false);
                this.showMessage(t('saveError'), true);
                return;
            }
        }

        // An artboard is the PNG drawn here: a new file, or a canvas another
        // endpoint keeps (save.url, Workspace).
        if (this.doc.artboard) {
            if (mode === 'new') {
                body.folder_id = (to && to.folder) ? to.folder.id : ((this.opts.save && this.opts.save.folderId) || 0);
            }

            body.name = (this.opts.save && this.opts.save.name) || this.opts.fileName || (this.opts.presentation ? t('presentationName') : '');

            if ((this.saveKind(mode, to) === 'pptx') && this.pptxSlides) {
                body.kind = 'pptx';
                body.slides = this.pptxSlides;
                this.pptxSlides = null;
            } else {
                // The Workspace's file keeps its data layers' frames, no rows.
                body.picture = (this.drawArtboardBare && M.dataSendBare(mode, to)) ? this.drawArtboardBare() : this.drawArtboard();
            }
        } else {
            if (mode !== 'url') {
                body.file_id = this.opts.fileId;
            }

            body.overlay = this.drawOverlay();
        }

        Editor.saveHooks.forEach(function (hook) { hook.call(self, body, mode); });

        // The layer a photo became in a copy sent to a channel: refused there
        // with its own sentence when too large to be kept.
        if (to && to.photo) {
            body.photo = to.photo;
        }

        return body;
    };

    // The server's answer to send(). A copy sent elsewhere (to) leaves the
    // open document as it is: its pictures are not pointed at the files
    // written there, and the editor stays open.
    Editor.prototype.sent = function (r, to, mode) {
        var presentation = !to && this.asPresentation;

        this.asPresentation = false;
        this.lastSaveKind = (r && r.kind) || 'png';
        this.lastSaveTo = !!to;

        // A newer version came in since the canvas was opened: nothing was
        // written; the versions part asks what to do with the work here.
        if (r && (r.status === 'conflict') && !to && r.newest && this.saveConflict) {
            this.setSaving(false);
            this.saveConflict(r.newest);
            return;
        }

        if (!r || (r.status !== 'success')) {
            this.setSaving(false);
            this.showMessage((r && r.message) || t((to && to.url) ? 'sendError' : 'saveError'), true);
            return;
        }

        if (to && to.folder) {
            this.setSaving(false);

            if (r.kept === false) {
                this.showUnkept(r.why_text);
                return;
            }

            this.showFilesSaved(to.folder);
            this.stillSay();
            return;
        }

        if (to) {
            this.setSaving(false);

            var where = t('sendSent').replace('{name}', function () { return to.name; });

            // The open canvas keeps its layers; the copy there has none.
            if ((r.kept === false) && r.why_text) {
                this.showUnkept(where + ' ' + r.why_text);
            } else {
                this.showMessage(where);
            }

            if (typeof this.opts.send.onSent === 'function') {
                this.opts.send.onSent(r);
            }

            return;
        }

        // Pictures the save kept as files: their layers point at them.
        if (this.takePictures) {
            this.takePictures(r.pictures, r.turns);
        }

        // "Save as a presentation" wrote a .pptx beside a .png canvas: the
        // canvas goes on in that file, as after a new file's first save.
        this.saved({ file: r, doc: M.clone(this.doc), fileId: r.id }, (presentation && (mode === 'copy')) ? 'new' : mode);
    };

    // A save written: the caller hears it (onSave). Save into Files only
    // saves: the canvas stays open, the unsaved mark clears and a line says
    // it was saved; Close closes it and still hands over the last save. A
    // canvas posted elsewhere (url) or handed back (callback) closes.
    Editor.prototype.saved = function (result, mode) {
        if (typeof this.opts.onSave === 'function') {
            this.opts.onSave(result);
        }

        mode = mode || this.saveMode;

        if (Editor.keepsOpen(mode)) {
            this.keepOpen(result, mode);
            return;
        }

        this.finish(result);
    };

    // The saves that leave the canvas open: over its file, as a copy beside
    // it, as a new file in Files.
    Editor.keepsOpen = function (mode) {
        return (mode === 'replace') || (mode === 'copy') || (mode === 'new');
    };

    // The canvas after a save, still open: what was saved is the new
    // opening, so a change from here on is the next unsaved one. A new file
    // is the canvas's own file from now on: Save writes over it.
    Editor.prototype.keepOpen = function (result, mode) {
        var file = result.file || {};

        this.savedResult = result;
        this.savedAt = Date.now();
        this.opening = M.clone(this.doc);
        this.unkeptText = (file.kept === false) ? file.why_text : '';

        // A copy leaves the canvas on its own file, whose layers are kept.
        if (mode !== 'copy') {
            this.unkept = (file.kept === false);
        }

        if ((mode === 'new') && file.id) {
            this.opts.fileId = file.id;
            this.opts.fileName = file.name || this.opts.fileName;
            this.opts.save = Object.assign({}, this.opts.save || {}, { mode: 'replace', name: file.name || '' });
            this.saveMode = 'replace';
            this.file = { id: file.id, name: file.name, url: file.url, replace: true };

            if (this.doc.source) {
                this.doc.source.fileId = file.id;
            }

            if (file.name) {
                this.head.setName(file.name);
                this.dialog.setAttribute('aria-label', t('dialog') + ': ' + file.name);
            }

            this.renderSave();
        }

        this.keepPending = false;
        Editor.keptHooks.forEach(function (hook) { hook.call(this, result, mode); }, this);

        if (!this.keepPending) {
            this.keptDone();
        }
    };

    // The save over: Save at hand again, the state and the line.
    Editor.prototype.keptDone = function () {
        this.keepPending = false;
        this.setSaving(false);
        this.settleDirty();

        if (this.unkeptText) {
            this.showUnkept(this.unkeptText);
            return;
        }

        this.showMessage(t('saved'));
        this.stillSay();
    };

    // After a still output of the canvas (a save, Save to Files, a
    // download): the parts' notes about what it took, in the line just
    // shown (the scenes part says which scene).
    Editor.prototype.stillSay = function () {
        Editor.stillNotes.forEach(function (note) { note.call(this); }, this);
    };

    // Close: the editing ends with the last save the canvas made while it
    // was open (the caller's promise hears it), or as unsaved. Layers the
    // last save could not keep are lost on closing, so they ask too.
    Editor.prototype.requestClose = function () {
        if (!this.dirty && !this.unkept) {
            this.finish(this.savedResult || null);
            return;
        }

        var self = this;
        var keep = el('button', { type: 'button', class: 'pgie-btn', text: t('keepEditing'), onclick: function () { self.closeConfirm(); } });
        var drop = el('button', { type: 'button', class: 'pgie-btn pgie-danger', text: t('discard'), onclick: function () { self.finish(self.savedResult || null); } });

        this.confirmBox = el('div', { class: 'pgie-confirm', role: 'alertdialog', 'aria-modal': 'true', 'aria-labelledby': 'pgie-confirm-title', 'aria-describedby': 'pgie-confirm-text' }, [
            el('div', { class: 'pgie-confirm-box' }, [
                el('h2', { id: 'pgie-confirm-title', text: t('unsavedTitle') }),
                el('p', { id: 'pgie-confirm-text', text: t('unsavedText') }),
                el('div', { class: 'pgie-confirm-actions' }, [keep, drop])
            ])
        ]);
        // Closing the question gives the focus back to this control.
        this.confirmReturn = document.activeElement;
        this.root.appendChild(this.confirmBox);
        keep.focus();
    };

    // The focused button goes with the question, which would leave the focus
    // on the page body where the editor's keys no longer arrive: the control
    // that had it before the question takes it back, else the stage.
    Editor.prototype.closeConfirm = function () {
        if (!this.confirmBox) {
            return;
        }

        var back = this.confirmReturn;

        this.confirmBox.parentNode.removeChild(this.confirmBox);
        this.confirmBox = null;
        this.confirmReturn = null;
        ((back && !back.disabled && this.dialog.contains(back)) ? back : this.stage).focus({ preventScroll: true });
    };

    // The dialog closed without finish(): the browser let a close request
    // through. Show it again with its state, the question too if open;
    // where it cannot be shown again, end the editing as unsaved so the
    // promise settles and the editor opens again.
    Editor.prototype.onDialogClosed = function () {
        if (this.finished) {
            return;
        }

        try {
            this.dialog.showModal();
        } catch (err) {
            this.finish(this.savedResult || null);
            return;
        }

        var keep = this.confirmBox && this.confirmBox.querySelector('button');

        (keep || this.stage).focus();
    };

    Editor.prototype.finish = function (result) {
        if (this.finished) {
            return;
        }

        this.finished = true;
        this.hideMessage();
        this.head.closeMenu();

        if (this.resizer) {
            this.resizer.disconnect();
        }

        if (this.headSizer) {
            this.headSizer.disconnect();
        }

        if (this.onWindowResize) {
            window.removeEventListener('resize', this.onWindowResize);
        }

        document.removeEventListener('fullscreenchange', this.onFullscreenChange);
        window.removeEventListener('keydown', this.onStrayKey, true);

        if (document.fullscreenElement === this.root && document.exitFullscreen) {
            document.exitFullscreen().catch(function () { /* already left */ });
        }

        this.dialog.close();

        if (this.dialog.parentNode) {
            this.dialog.parentNode.removeChild(this.dialog);
        }

        if (this.returnFocus && this.returnFocus.focus) {
            try {
                this.returnFocus.focus();
            } catch (err) {
                // The element left the page.
            }
        }

        current = null;

        if (!result && (typeof this.opts.onClose === 'function')) {
            this.opts.onClose();
        }

        this.resolve(result);
    };

    window.PgImageEditor = {
        version: 1,

        open: function (options) {
            if (current) {
                return current.promise;
            }

            var holder = {};

            holder.promise = new Promise(function (resolve) {
                holder.editor = new Editor(options || {}, resolve);
            });
            current = holder;

            return holder.promise;
        },

        // The open editor, for the panel's own scripts and the browser tests.
        current: function () {
            return current ? current.editor : null;
        },

        // For the tool files: the editor and the helpers they build with.
        parts: {
            Editor: Editor, M: M, SVGNS: SVGNS, icons: ICONS, config: config, post: post, find: find, t: t, el: el, icon: icon,
            section: section, tile: tile, decimal: decimal, pct: pct, shapeRadius: shapeRadius, button: button, colors: COLORS, swatches: swatches, swatchRows: swatchRows, swatchTools: swatchTools,
            arrowKeys: arrowKeys, part: part, tabLine: tabLine, ratioTile: ratioTile, ratioTiles: ratioTiles, iconRow: iconRow, choice: choice, numField: numField, slideRow: slideRow, ruler: ruler, footBar: footBar
        }
    };
}());
