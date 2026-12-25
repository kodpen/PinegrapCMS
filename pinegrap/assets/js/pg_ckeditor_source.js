/**
 * Pinegrap - Enterprise Website Platform
 *
 * The rich text editor's (CKEditor 4) HTML source in the code editor facade
 * (window.PgCodeEditor, assets/js/pg_code_editor.js), the editor every other
 * code field of the panel uses.
 *
 * A CKEditor plugin, "pgcodeeditor", for the two places CKEditor shows its
 * HTML: the Source mode (the sourcearea plugin, a textarea in place of the
 * editing area) and the Source dialog (the sourcedialog plugin, a textarea in
 * a dialog). In both the facade's editor takes the textarea's place and
 * writes every edit back into it, so CKEditor reads the HTML from the
 * textarea as it always did and nothing about saving changes.
 *
 * The facade and its engine are fetched the first time either opens: through
 * window.pgCodeEditorUse() on a panel screen (backend.src.js), from
 * window.pgCodeEditorConfig.facade on a site page, where an editor edits a
 * region or a visitor fills a rich text field. When neither can be had the
 * textarea stays, which is what CKEditor shows without a code editor.
 *
 * It also reads the answer of a pasted picture's upload and cleans the HTML
 * pasted from another program (window.pgCkeditorPasteRules).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */
(function () {
    'use strict';

    if (typeof CKEDITOR === 'undefined' || CKEDITOR.plugins.get('pgcodeeditor')) {
        return;
    }

    var waiting = null;     // callbacks while the facade loads on a site page

    // Runs `run` once the facade is on the page (or once it is known that it
    // will not be).
    function useFacade(run) {
        if (window.PgCodeEditor) {
            if (window.pgCodeEditorConfig) {
                window.PgCodeEditor.configure(window.pgCodeEditorConfig);
            }
            run();
            return;
        }

        if (typeof window.pgCodeEditorUse === 'function') {
            window.pgCodeEditorUse(run);
            return;
        }

        var config = window.pgCodeEditorConfig || {};

        if (!config.facade) {
            run();
            return;
        }

        if (waiting) {
            waiting.push(run);
            return;
        }

        waiting = [run];

        var script = document.createElement('script');
        script.src = config.facade;
        script.onload = script.onerror = function () {
            var callbacks = waiting;
            waiting = null;
            if (window.PgCodeEditor) {
                window.PgCodeEditor.configure(config);
            }
            callbacks.forEach(function (callback) {
                try { callback(); } catch (e) {}
            });
        };
        document.head.appendChild(script);
    }

    // The panel's colour scheme, as the panel stores it; a site page without
    // that choice follows the system's.
    function theme() {
        try {
            if (document.cookie.indexOf('prefers-color-scheme=dark') !== -1) return 'dark';
            if (document.cookie.indexOf('prefers-color-scheme=light') !== -1) return 'light';
        } catch (e) {}
        return (window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches) ? 'dark' : 'light';
    }

    // The facade's editor over `textarea`, `height` tall (and `extra`
    // options, the dialog's width and isolation). Calls `done` with the
    // instance, or with null when there is no editor to be had.
    function attachTo(textarea, height, done, extra) {
        useFacade(function () {
            if (!window.PgCodeEditor || !textarea.parentNode) {
                done(null);
                return;
            }

            var options = {
                language: 'html',
                theme: theme(),
                height: height,
                className: 'pg-cke-source',
                labels: (window.pgCodeEditorConfig && window.pgCodeEditorConfig.labels) || {}
            };

            for (var key in (extra || {})) {
                if (Object.prototype.hasOwnProperty.call(extra, key)) options[key] = extra[key];
            }

            window.PgCodeEditor.attach(textarea, options).then(done, function () { done(null); });
        });
    }

    // CKEditor's dialog presses OK on Enter and moves the focus on Tab. In
    // the code both belong to the editor, as does a key the editor used
    // (Escape closing its search or its completion list), so those stop at
    // the editor. Escape the editor leaves alone still cancels the dialog.
    function keepKeys(container) {
        container.addEventListener('keydown', function (event) {
            if ((event.key === 'Enter') || (event.key === 'Tab') || event.defaultPrevented) {
                event.stopPropagation();
            }
        });
    }

    // The caption a field's textarea stands for: its aria-label, else the
    // text of its aria-labelledby elements, else its first label without the
    // hidden parts (the required marker's "*"). The rule of the code
    // editor's pgCeTextareaName() (pg_code_editor.js), which is not loaded
    // yet when the rich text editor starts.
    function fieldName(textarea) {
        var name = textarea.getAttribute('aria-label') || '';
        var ids = textarea.getAttribute('aria-labelledby');
        if (!name && ids) {
            name = ids.split(/\s+/).map(function (id) {
                var el = id ? document.getElementById(id) : null;
                return el ? el.textContent : '';
            }).join(' ');
        }
        if (!name.trim() && textarea.labels && textarea.labels.length) {
            var copy = textarea.labels[0].cloneNode(true);
            var hidden = copy.querySelectorAll('[aria-hidden="true"]');
            for (var i = 0; i < hidden.length; i++) hidden[i].parentNode.removeChild(hidden[i]);
            name = copy.textContent;
        }
        return name.replace(/\s+/g, ' ').trim();
    }

    // CKEDITOR.replace() for the field `id` with `config` shared by every
    // field of the page. The editor is named by the field's caption: the
    // editing frame's title and its body's aria-label (config.title), and the
    // voice label of the role=application wrapper (config.applicationTitle,
    // which otherwise reads "Rich Text Editor, <element id>"). CKEditor puts
    // the voice label into its markup without encoding it, so it gets the
    // HTML-encoded name. Without a caption the shared config stays as it is.
    // CKEditor hides the textarea, so a click on its label would reach
    // nothing; it focuses the editor instead.
    window.pgCkeditorReplace = function (id, config) {
        var textarea = document.getElementById(id);
        var name = textarea ? fieldName(textarea) : '';
        var own = config;

        if (name) {
            own = CKEDITOR.tools.extend({}, config);
            own.title = name;
            own.applicationTitle = CKEDITOR.tools.htmlEncode(name);
        }

        var editor = CKEDITOR.replace(id, own);
        var labels = (textarea && textarea.labels) || [];

        for (var i = 0; i < labels.length; i++) {
            labels[i].addEventListener('click', function (event) {
                event.preventDefault();
                if (editor.status === 'ready') {
                    editor.focus();
                }
            });
        }

        return editor;
    };

    // Says under an editor in Source mode that Tab indents and which key
    // makes it move to the next field (the facade's Ctrl+M, Shift+Alt+M on a
    // Mac), as pg_code_editor_attach() does under a code field. Returns the
    // line, or null without the text.
    function keysHint(editor) {
        var labels = (window.pgCodeEditorConfig && window.pgCodeEditorConfig.labels) || {};

        if (!labels.keysHint || !editor.container) {
            return null;
        }

        var platform = (navigator.userAgentData && navigator.userAgentData.platform) || navigator.platform || navigator.userAgent || '';
        var hint = document.createElement('div');
        hint.id = 'cke_' + editor.name + '_keys_hint';
        hint.className = 'form-text';
        hint.textContent = String(labels.keysHint).replace('{var}', /mac|iphone|ipad|ipod/i.test(platform) ? 'Shift+Alt+M' : 'Ctrl+M');

        var container = editor.container.$;
        container.parentNode.insertBefore(hint, container.nextSibling);

        return hint;
    }

    // CKEditor's keystroke handler listens on the editable, the source
    // textarea the code editor hides; keys typed in the code editor never
    // reach it. Alt+F10 (toolbar, where the Source button leaves Source mode)
    // and Alt+0 (accessibility help) are passed on from the editor's host.
    function forwardKeys(editor, container) {
        container.addEventListener('keydown', function (event) {
            if (!event.altKey || event.ctrlKey || event.metaKey || event.shiftKey) {
                return;
            }

            var command = (event.key === 'F10') ? 'toolbarFocus'
                : ((event.code === 'Digit0') || (event.key === '0')) ? 'a11yHelp'
                : '';

            if (command && editor.getCommand(command)) {
                event.preventDefault();
                event.stopPropagation();
                editor.execCommand(command);
            }
        });
    }

    CKEDITOR.plugins.add('pgcodeeditor', {
        init: function (editor) {

            // ── Source mode ────────────────────────────────────────────────
            var source = null;      // the facade's editor while Source is on
            var hint = null;        // the line under it that says how Tab leaves
            var turn = 0;           // which entry into Source mode is current

            function leaveSource() {
                turn++;

                if (source) {
                    // The textarea already holds the text: attach() writes
                    // every edit into it, and CKEditor reads it from there.
                    source.destroy();
                    source = null;
                }

                if (hint) {
                    if (hint.parentNode) hint.parentNode.removeChild(hint);
                    hint = null;
                }
            }

            editor.on('mode', function () {
                if (editor.mode !== 'source') {
                    return;
                }

                var editable = editor.editable();
                var textarea = editable ? editable.$ : null;

                if (!textarea || textarea.tagName !== 'TEXTAREA') {
                    return;
                }

                var mine = ++turn;

                // CKEditor names the source textarea only in an inline
                // editor; the code editor takes its name from there.
                if (editor.title && !textarea.getAttribute('aria-label')) {
                    textarea.setAttribute('aria-label', editor.title);
                }

                hint = keysHint(editor);

                attachTo(textarea, '100%', function (instance) {
                    // Left Source mode while the editor was on its way.
                    if (!instance || mine !== turn || editor.mode !== 'source') {
                        if (instance) instance.destroy();
                        // No code editor: the plain textarea stays, where Tab
                        // moves on, so the line would be wrong.
                        if (!instance && (mine === turn) && hint) {
                            if (hint.parentNode) hint.parentNode.removeChild(hint);
                            hint = null;
                        }
                        return;
                    }

                    source = instance;
                    forwardKeys(editor, instance.container || instance.host);
                    // editor.focus() (Escape from the toolbar, a click on the
                    // field's label) focuses the editable, which is the
                    // hidden textarea now.
                    editable.focus = function () {
                        if (source) source.focus();
                    };
                    // CKEditor's own events still say the content changed, for
                    // the undo stack and the screen's unsaved-changes checks.
                    instance.textarea.addEventListener('input', function () {
                        editor.fire('change');
                    });
                    instance.focus();
                }, hint ? { describedBy: hint.id } : null);
            });

            editor.on('beforeModeUnload', leaveSource);
            editor.on('destroy', leaveSource);
        }
    });

    // ── Dialog field defaults ──────────────────────────────────────────────
    // config.dialogFieldsDefaultValues ({dialog: {tab: {field: value}}}) as
    // the default of each named field. CKEditor 4 has no such setting of
    // its own: the Table dialog's width 100% and border 0 were never read,
    // and a new table was 500 px wide with a border.
    CKEDITOR.on('dialogDefinition', function (event) {
        var config = event.editor && event.editor.config;
        var values = config && config.dialogFieldsDefaultValues && config.dialogFieldsDefaultValues[event.data.name];
        var definition = event.data.definition;

        if (!values || !definition) {
            return;
        }

        for (var tab in values) {
            if (!Object.prototype.hasOwnProperty.call(values, tab)) continue;
            var contents = definition.getContents(tab);
            if (!contents) continue;
            for (var field in values[tab]) {
                if (!Object.prototype.hasOwnProperty.call(values[tab], field)) continue;
                var element = contents.get(field);
                if (element) element['default'] = values[tab][field];
            }
        }
    });

    // ── Pictures uploaded by a paste ───────────────────────────────────────
    // editor_add_file.php answers every upload with the script the dialogs'
    // hidden frame runs: callFunction(number, address, message). A pasted
    // picture is sent by XMLHttpRequest, where CKEditor expects JSON; it
    // took the script for a failure and removed the picture from the text.
    // Returns {url, message}, or null when the answer is something else.
    function uploadAnswer(text) {
        var string = '"((?:[^"\\\\]|\\\\[\\s\\S])*)"';
        var found = new RegExp('callFunction\\(\\s*' + string + '\\s*,\\s*' + string + '\\s*,\\s*' + string + '\\s*\\)').exec(String(text || ''));

        function plain(value) {
            return value.replace(/\\([\s\S])/g, function (all, sign) { return (sign === 'n') ? '\n' : sign; });
        }

        return found ? { url: plain(found[2]), message: plain(found[3]) } : null;
    }

    function onUploadResponse(event) {
        var answer = uploadAnswer(event.data.fileLoader.xhr.responseText);

        if (!answer) {
            return;
        }

        event.stop();

        if (answer.url) {
            event.data.url = answer.url;
        } else {
            if (answer.message) event.data.message = answer.message;
            event.cancel();
        }
    }

    CKEDITOR.on('instanceCreated', function (event) {
        event.editor.on('fileUploadResponse', onUploadResponse);
    });

    // ── Text pasted from another program ───────────────────────────────────
    // [red, green, blue] of a CSS colour; null for one not read here (a name
    // beyond these, a see-through colour, a variable).
    function colorParts(value) {
        var text = String(value).trim().toLowerCase();
        var names = { black: '#000000', windowtext: '#000000', white: '#ffffff', window: '#ffffff',
            yellow: '#ffff00', lime: '#00ff00', aqua: '#00ffff', cyan: '#00ffff', fuchsia: '#ff00ff', silver: '#c0c0c0' };
        var hex = /^#([0-9a-f]{3}|[0-9a-f]{6})$/.exec(names[text] || text);
        var rgb = /^rgba?\(\s*(\d+)[\s,]+(\d+)[\s,]+(\d+)\s*(?:[,\/]\s*1(?:\.0+)?\s*)?\)$/.exec(text);

        if (rgb) return [+rgb[1], +rgb[2], +rgb[3]];
        if (!hex) return null;

        var digits = (hex[1].length === 3) ? hex[1].replace(/./g, '$&$&') : hex[1];
        return [0, 2, 4].map(function (at) { return parseInt(digits.substr(at, 2), 16); });
    }

    // The near-black (or near-white) every program gives plain text (or the
    // paper under it), not a colour the writer chose.
    function plainDark(value) {
        var parts = colorParts(value);
        return !!parts && Math.max.apply(null, parts) <= 72 && (Math.max.apply(null, parts) - Math.min.apply(null, parts)) <= 24;
    }

    function plainLight(value) {
        var parts = colorParts(value);
        return !!parts && Math.min.apply(null, parts) >= 244;
    }

    // The value of one property of a style attribute, '' without it.
    function styleValue(style, name) {
        var found = new RegExp('(?:^|;)\\s*' + name + '\\s*:\\s*([^;]*)', 'i').exec(style || '');
        return found ? found[1].replace(/\s*!important\s*$/i, '').trim() : '';
    }

    // Takes the named properties out of the element's style and adds `more`.
    function restyle(element, names, more) {
        var style = (element.attributes.style || '').replace(new RegExp('(^|;)\\s*(?:' + names + ')\\s*:[^;]*(?=;|$)', 'gi'), '$1');
        style = (style + (more ? ';' + more : '')).replace(/;(\s*;)+/g, ';').replace(/^[\s;]+|[\s;]+$/g, '');

        if (style) {
            element.attributes.style = style;
        } else {
            delete element.attributes.style;
        }
    }

    // The background an element shows on its own, '' without one.
    function ownBackground(element) {
        var attributes = element.attributes || {};
        var value = styleValue(attributes.style, 'background-color') || styleValue(attributes.style, 'background') || attributes.bgcolor || '';
        return /^(?:transparent|none|initial|inherit|unset|auto|rgba\(.*[,\/]\s*0(?:\.0+)?\s*\))?$/i.test(value) ? '' : value;
    }

    function backgroundAbove(element) {
        for (var above = element.parent; above; above = above.parent) {
            var value = ownBackground(above);
            if (value) return value;
        }
        return '';
    }

    // The colours Word (its themes of 2007, 2013 and 2024) and Google Docs give
    // a heading by default: the program's choice, not the writer's. The same
    // colour outside a heading was picked.
    var programHeading = /^(?:365f91|4f81bd|243f60|2e74b5|1f4d78|2f5496|1f3763|0f4761|666666)$/;

    function programHeadingColor(element, value) {
        var parts = colorParts(value);
        var hex = parts ? parts.map(function (part) { return ('0' + part.toString(16)).slice(-2); }).join('') : '';

        if (!programHeading.test(hex)) return false;

        for (var at = element; at; at = at.parent) {
            if (/^h[1-6]$/.test(at.name || '')) return true;
        }
        return false;
    }

    // A plain black border keeps its line and loses its colour: a border
    // without one draws in the text's colour, on a dark page too. The word
    // currentcolor says the same, but not every mail program reads it, and
    // campaign e-mails are written here as well.
    function plainBorders(element) {
        var attributes = element.attributes;

        if (attributes.bordercolor && plainDark(attributes.bordercolor)) {
            delete attributes.bordercolor;
        }

        if (!/border/i.test(attributes.style || '')) return;

        attributes.style = attributes.style.replace(/(^|;)(\s*border(?:-(?:top|right|bottom|left))?(-color)?\s*:\s*)([^;]*)/gi, function (all, before, name, color, value) {
            var words = value.match(/[a-z-]+\([^)]*\)|[^\s(]+/gi) || [];
            var kept = words.filter(function (word) { return !plainDark(word); });

            if (kept.length === words.length) return all;
            // A border-color with another colour in it names its sides by
            // their order; with none left it goes.
            if (color) return kept.filter(function (word) { return !/^!/.test(word); }).length ? all : before;
            return before + name + kept.join(' ');
        });
        restyle(element, 'border(?:-(?:top|right|bottom|left))?(?=\\s*:\\s*(?:;|$))');
    }

    // Plain text takes the page's own colour: Word and Google Docs write
    // black on white on every line, unreadable on a dark page. On a
    // background the writer chose, the text colour stays, and a light one
    // without a text colour of its own gets black, or a dark page's white
    // text would stand on it.
    function plainColors(element) {
        var attributes = element.attributes;
        var above = backgroundAbove(element);
        var background = ownBackground(element);

        if (background && !above && plainLight(background)) {
            restyle(element, 'background(?:-color)?');
            delete attributes.bgcolor;
            background = '';
        }

        var color = styleValue(attributes.style, 'color') || ((element.name === 'font') ? attributes.color : '') || '';

        if (!background && !above) plainBorders(element);

        if (color && !background && !above && (plainDark(color) || plainLight(color) || programHeadingColor(element, color))) {
            restyle(element, 'color');
            if (element.name === 'font') delete attributes.color;
        } else if (background && !color) {
            var parts = colorParts(background);
            if (parts && (parts[0] * 0.299 + parts[1] * 0.587 + parts[2] * 0.114) > 150) {
                restyle(element, 'color', 'color:#000000');
            }
        }
    }

    // A width in pixels from a style or a width attribute, 0 without one.
    function pixels(element) {
        var attributes = element.attributes || {};
        var found = /^([\d.]+)(px|pt|cm|in)?$/i.exec(styleValue(attributes.style, 'width') || String(attributes.width || '').trim());
        var unit = { pt: 4 / 3, cm: 37.8, 'in': 96 };
        return found ? parseFloat(found[1]) * (unit[(found[2] || '').toLowerCase()] || 1) : 0;
    }

    function firstRow(element) {
        for (var i = 0; i < (element.children || []).length; i++) {
            var child = element.children[i];
            var row = (child.name === 'tr') ? child : (/^(?:thead|tbody|tfoot)$/.test(child.name || '') ? firstRow(child) : null);
            if (row) return row;
        }
        return null;
    }

    // What is wider than the narrowest phone takes the width of its place: a
    // table 100%, its columns the same shares of it, a picture at most 100%.
    function fluidWidth(element) {
        var attributes = element.attributes;

        if (element.name === 'table') {
            var row = firstRow(element);
            var cells = row ? row.children.reduce(function (sum, cell) { return sum + pixels(cell); }, 0) : 0;
            var wide = Math.max(pixels(element), cells);

            if (wide > 320) {
                element.pgWidth = cells || wide;
                delete attributes.width;
                restyle(element, 'width|min-width|table-layout', 'width:100%');
            }
        } else if (/^(?:td|th|col)$/.test(element.name)) {
            var table = element.parent;
            while (table && table.name !== 'table') table = table.parent;

            if (table && table.pgWidth) {
                var share = Math.round(pixels(element) / table.pgWidth * 1000) / 10;
                delete attributes.width;
                delete attributes.nowrap;
                restyle(element, 'width|min-width|white-space', (share > 0 && share <= 100) ? 'width:' + share + '%' : '');
            }
        } else if (element.name === 'img' && pixels(element) > 320) {
            attributes.width = String(Math.round(pixels(element)));
            delete attributes.height;
            restyle(element, 'width|height|max-width', 'max-width:100%;height:auto');
        }
    }

    // A picture address only the writer's own program or sign-in can open.
    function privatePicture(src) {
        return /^\s*(?:file|cid|blob|webkit-fake-url|about|chrome|moz-extension|chrome-extension|ms-appdata|x-apple[a-z-]*):/i.test(src)
            || /^\s*https?:\/\/(?:mail\.google\.com|attachments\.office(?:365)?\.net)\//i.test(src);
    }

    // The rules a paste from outside the editor goes through, for
    // CKEDITOR.htmlParser.filter: false leaves the element out, an element
    // without a name keeps only its content. `left` is told what was left
    // out, by the key of its text in config.pgPaste.
    window.pgCkeditorPasteRules = function (left) {
        return {
            elements: {
                $: function (element) {
                    var attributes = element.attributes;

                    // Word prints a comment as a block at the end of the
                    // text and a mark in it, and deleted text as <del>.
                    if (/(?:^|\s)(?:msocom(?:txt|off|anchor)|MsoComment(?:Text|Reference|Subject))(?:\s|$)/i.test(attributes['class'] || '')
                        || (element.name === 'del' && /^mailto:/i.test(attributes.cite || ''))) {
                        left.comments = true;
                        return false;
                    }

                    if (element.name === 'ins' && /^mailto:/i.test(attributes.cite || '')) {
                        delete element.name;
                        return element;
                    }

                    // The commented words stand in an <a> without an
                    // address, which a site draws as a link.
                    if (element.name === 'a' && !attributes.href && !attributes.name && !attributes.id) {
                        delete element.name;
                        return element;
                    }

                    // What runs or styles the page the text was copied from.
                    if (/^(?:script|noscript|style|link|meta|base|title|object|embed|applet)$/.test(element.name)) {
                        return false;
                    }

                    for (var name in attributes) {
                        if (/^on/i.test(name) || /^srcdoc$/i.test(name)) delete attributes[name];
                    }

                    if (element.name === 'img' && privatePicture(attributes.src || '')) {
                        left.pictures = true;
                        return false;
                    }

                    if (element.name === 'img' && /^https:\/\/[a-z0-9-]+\.googleusercontent\.com\/docsz\//i.test(attributes.src || '')) {
                        left.docsPictures = true;
                    }

                    if (element.name === 'a' && /^\s*file:/i.test(attributes.href || '')) {
                        left.links = true;
                        delete element.name;
                        return element;
                    }

                    if (element.name === 'a' && /^[\s\u0000-\u001f]*(?:javascript|vbscript|data):/i.test(attributes.href || '')) {
                        delete element.name;
                        return element;
                    }

                    plainColors(element);
                    fluidWidth(element);
                    return element;
                }
            }
        };
    };

    // After Word's and Google Docs' own clean-up and the upload of pasted
    // pictures (priority 10 and below), before the text goes in (1000). Text
    // moved or copied inside the editor stays as it is.
    function onPaste(event) {
        var data = event.data;
        var editor = event.editor;

        if (!data.dataValue || data.type === 'text' || !data.dataTransfer
            || data.dataTransfer.getTransferType(editor) !== CKEDITOR.DATA_TRANSFER_EXTERNAL) {
            return;
        }

        var left = {};
        var fragment = CKEDITOR.htmlParser.fragment.fromHtml(data.dataValue);
        var writer = new CKEDITOR.htmlParser.basicWriter();

        new CKEDITOR.htmlParser.filter(window.pgCkeditorPasteRules(left)).applyTo(fragment);
        fragment.writeHtml(writer);
        data.dataValue = writer.getHtml();

        var texts = editor.config.pgPaste || {};
        var said = Object.keys(left).map(function (key) { return texts[key]; }).filter(Boolean);

        if (said.length) {
            if (editor.pgPasteNotice) editor.pgPasteNotice.hide();
            // Stays until it is closed (duration 0).
            editor.pgPasteNotice = editor.showNotification(said.map(function (text) { return CKEDITOR.tools.htmlEncode(text); }).join('<br>'), 'info', 0);
        }
    }

    CKEDITOR.on('instanceCreated', function (event) {
        event.editor.on('paste', onPaste, null, null, 900);
    });

    // An uploaded picture takes its place in the text with its own size, the
    // width of a screenshot of a large screen; it too is at most as wide as
    // that place.
    CKEDITOR.on('instanceCreated', function (event) {
        event.editor.on('widgetDefinition', function (event) {
            var definition = event.data;

            if (definition.name !== 'uploadimage') {
                return;
            }

            var onUploaded = definition.onUploaded;

            definition.onUploaded = function (upload) {
                var width = (this.parts && this.parts.img) ? this.parts.img.$.naturalWidth : 0;

                if (width > 320) {
                    this.replaceWith('<img src="' + CKEDITOR.tools.htmlEncodeAttr(upload.url) + '" alt="" width="' + width + '" style="max-width:100%;height:auto" />');
                } else {
                    onUploaded.apply(this, arguments);
                }
            };
        });
    });

    // ── Source dialog ──────────────────────────────────────────────────────
    CKEDITOR.on('dialogDefinition', function (event) {
        if (event.data.name !== 'sourcedialog') {
            return;
        }

        var definition = event.data.definition;
        var onShow = definition.onShow;
        var onHide = definition.onHide;

        definition.onShow = function () {
            if (onShow) onShow.apply(this, arguments);

            var dialog = this;
            var field = dialog.getContentElement('main', 'data');
            var textarea = field ? field.getInputElement().$ : null;

            if (!textarea) {
                return;
            }

            var mine = dialog._pgCodeTurn = (dialog._pgCodeTurn || 0) + 1;

            // The textarea gives the dialog its size (sourcedialog sets it
            // from the window); the editor takes the same once it is hidden,
            // or the dialog shrinks to its narrowest. The dialog resets every
            // element inside it, so the editor lives in a shadow root.
            attachTo(textarea, (textarea.offsetHeight || 400) + 'px', function (instance) {
                if (!instance || mine !== dialog._pgCodeTurn) {
                    if (instance) instance.destroy();
                    return;
                }
                keepKeys(instance.container || instance.host);
                dialog._pgCodeEditor = instance;
                instance.focus();
            }, { width: (textarea.offsetWidth || 800) + 'px', isolate: true });
        };

        definition.onHide = function () {
            this._pgCodeTurn = (this._pgCodeTurn || 0) + 1;

            if (this._pgCodeEditor) {
                this._pgCodeEditor.destroy();
                this._pgCodeEditor = null;
            }

            if (onHide) onHide.apply(this, arguments);
        };
    });
})();
