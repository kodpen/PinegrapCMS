/**
 * Pinegrap - Enterprise Website Platform
 *
 * The rich text editor's bridge to the picker (CKEditor 4): the Link dialog's
 * Browse Server opens the page dialog (pgPicker, kind page), with the short
 * links as its own entries for a manager, and a File button beside it opens
 * the file dialog; the Image dialog's Browse Server opens the picture dialog
 * (kind image) and an Unsplash button the Unsplash dialog (pgUnsplash). The
 * pick is written as an address into the dialog's URL field once the picker
 * has closed. The picker knows no editor; this file is the one that knows
 * both.
 *
 * On a site page in Edit mode the panel's dialog layer (pgUI) and styles are
 * not loaded: the picker then opens in a same-origin frame, picker_frame.php,
 * inside a native <dialog>; frameChild() runs there and posts the pick back.
 * Every message is checked for the origin, the frame's own window and a key
 * made for that opening. Unsplash and the source choice need pgUI and are
 * left out there. Without pgPicker or the config neither dialog has Browse
 * Server.
 * #pg_editor_bridge_config (pg_editor_bridge_script(), includes/fn/editor.php)
 * holds the site's path, the texts, whether short links are offered and the
 * Unsplash key.
 *
 * pgEditorPicker hands the same pickers to another editor (the visual
 * designer's link and picture fields): link() asks for a page or short link
 * or a file, image() for a picture of the site or from Unsplash, each a
 * promise of the address or null; pictures() hands a screen that keeps
 * files (software_image_picker() in backend.src.js) the picked files'
 * names and ids.
 *
 * pgCkeditorPicker.pure holds the helpers without the DOM
 * (tests/editor_bridge_js_test.php runs them in Node). Served in
 * assets/js/pg_editor_bridge.min.js (pg_js_bundles()); after editing run
 * `php tools/build_js.php`.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

(function (root) {
    'use strict';

    // A page or file name as a path, as encode_url_path() writes it: every
    // character rawurlencode() encodes, the slashes kept.
    function encodePath(name) {
        return encodeURIComponent(String(name || '')).replace(/[!'()*]/g, function (c) {
            return '%' + c.charCodeAt(0).toString(16).toUpperCase();
        }).replace(/%2F/g, '/');
    }

    // The address a pick goes into the content as: a page, a file or a
    // picture by its name, a short link (an entry of the page dialog's own
    // list) by its value, the short link's name. '' for nothing picked.
    function pickAddress(item, path) {
        if (!item) {
            return '';
        }
        var name = item.extra ? item.value : item.text;
        return (name === undefined || name === null || String(name) === '') ? '' : String(path || '/') + encodePath(name);
    }

    // The value the dialog opens on: the address in the URL field when it
    // is one of the site's own, as a name (a page by name is looked up as
    // the typed text, since the page kind stores ids).
    function nameFromAddress(url, path) {
        url = String(url || '');
        path = String(path || '/');
        if (url.indexOf(path) !== 0) {
            return '';
        }
        var name = url.slice(path.length).split(/[?#]/)[0];
        try {
            name = decodeURIComponent(name);
        } catch (e) {
            return '';
        }
        return name.indexOf('/') === -1 ? name : '';
    }

    // Finds an element definition by id in a dialog tab's definition, with
    // the list that holds it, through the hbox and vbox children.
    function findElement(elements, id) {
        for (var i = 0; elements && i < elements.length; i++) {
            if (elements[i] && elements[i].id === id) {
                return { list: elements, index: i, element: elements[i] };
            }
            var found = elements[i] && findElement(elements[i].children, id);
            if (found) {
                return found;
            }
        }
        return null;
    }

    // The picker's answer (one item, a list with multiple, or null) as the
    // files a screen keeps: [{name, id}], items without a name left out;
    // null when none is left.
    function pictureItems(picked) {
        var list = Array.isArray(picked) ? picked : (picked ? [picked] : []);
        var out = [];
        list.forEach(function (item) {
            var name = item ? (item.text || item.value) : '';
            if (name !== undefined && name !== null && String(name) !== '') {
                var pick = { name: String(name), id: parseInt(item.id, 10) || 0 };
                // The file's facts the dialog listed it with, for a screen
                // that shows them (the product screens' picture menu).
                ['folder', 'size', 'width', 'height'].forEach(function (key) {
                    if (item[key] !== undefined) {
                        pick[key] = parseInt(item[key], 10) || 0;
                    }
                });
                if (item.type !== undefined) {
                    pick.type = String(item.type);
                }
                if (item.optimized !== undefined) {
                    pick.optimized = !!item.optimized;
                }
                out.push(pick);
            }
        });
        return out.length ? out : null;
    }

    // The framed picker's address: the kind in the query, the opening's key
    // in the fragment, which is never sent to the server.
    function frameUrl(base, kind, key) {
        return String(base || '') + '?kind=' + encodeURIComponent(String(kind || '')) + '#' + String(key || '');
    }

    // A message of the framed picker for this opening: the data when it is
    // an object carrying the opening's key, else null. The origin and the
    // sending window are checked by the caller.
    function frameMessage(data, key) {
        if (!key || typeof key !== 'string' || !data || typeof data !== 'object' || data.pgPickerFrame !== key) {
            return null;
        }
        return data;
    }

    var pure = {
        encodePath: encodePath, pickAddress: pickAddress, nameFromAddress: nameFromAddress, findElement: findElement,
        pictureItems: pictureItems, frameUrl: frameUrl, frameMessage: frameMessage
    };

    var doc = root.document;

    if (!doc || !doc.createElement) {
        root.pgCkeditorPicker = { pure: pure };
        return;
    }

    var config = null;

    function conf() {
        if (!config) {
            var node = doc.getElementById('pg_editor_bridge_config');
            try {
                config = JSON.parse(node ? node.textContent : '{}') || {};
            } catch (e) {
                config = {};
            }
            config.texts = config.texts || {};
        }
        return config;
    }

    function t(key) {
        var text = conf().texts[key];
        return text === undefined ? key : text;
    }

    // The picker can open: in place where the panel's dialog layer is
    // loaded, else framed where the config names the frame page.
    function usable() {
        if (!(root.pgPicker && root.pgPicker.open && doc.getElementById('pg_editor_bridge_config'))) {
            return false;
        }
        return !!(root.pgUI || (conf().frame && (typeof root.HTMLDialogElement === 'function') && root.crypto && root.crypto.getRandomValues));
    }

    // ── The framed picker (a site page in Edit mode) ──────────────────────

    var framed = false;

    function frameKey() {
        var bytes = new Uint8Array(16);
        root.crypto.getRandomValues(bytes);
        return Array.prototype.map.call(bytes, function (b) { return ('0' + b.toString(16)).slice(-2); }).join('');
    }

    // The panel's colour scheme, as its head works it out, so the frame is
    // drawn see-through rather than on an opaque canvas of another scheme.
    function panelScheme() {
        var stored = null;
        try {
            stored = root.localStorage.getItem('pinegrap backend color scheme');
        } catch (e) {
            stored = null;
        }
        if (stored) {
            return stored;
        }
        return (root.matchMedia && root.matchMedia('(prefers-color-scheme: dark)').matches) ? 'dark' : 'light';
    }

    // Opens the picker in a frame over the page: opts as pgPicker.open()
    // takes them -> Promise of the pick or null, once the dialog has closed.
    // The page's styles are not trusted, so the few rules are inline.
    function openFramed(opts) {
        if (framed) {
            return Promise.resolve(null);
        }
        framed = true;
        return new Promise(function (resolve) {
            var key = frameKey();
            var origin = root.location.origin;
            var done = false;
            var dialog = doc.createElement('dialog');
            dialog.setAttribute('aria-label', String(opts.title || ''));
            // Stretched by its four edges rather than 100vw/100vh: those
            // reach under a desktop scrollbar and, on a phone, below the
            // browser's toolbar, where the picker's buttons were cut off.
            dialog.style.cssText = 'position:fixed;inset:0;width:auto;height:auto;max-width:none;max-height:none;margin:0;padding:0;border:0;background:transparent;overflow:hidden';
            var frame = doc.createElement('iframe');
            frame.title = String(opts.title || '');
            frame.style.cssText = 'display:block;width:100%;height:100%;border:0;background:transparent;color-scheme:' + panelScheme();
            // Until the picker answers (a page that failed, a sign-in form),
            // a button of the page's own closes the dialog.
            var close = doc.createElement('button');
            close.type = 'button';
            close.textContent = t('Close');
            close.style.cssText = 'position:absolute;top:12px;right:12px;padding:6px 14px;font:14px/1.4 system-ui,sans-serif;color:#111;background:#fff;border:1px solid #888;border-radius:6px;cursor:pointer';

            function finish(item) {
                if (done) {
                    return;
                }
                done = true;
                framed = false;
                root.removeEventListener('message', onMessage);
                if (dialog.open) {
                    dialog.close();
                }
                dialog.remove();
                resolve(item || null);
            }

            function onMessage(event) {
                if (event.origin !== origin || event.source !== frame.contentWindow) {
                    return;
                }
                var data = frameMessage(event.data, key);
                if (!data) {
                    return;
                }
                if (data.ready) {
                    // Inline, as a theme's button rule can outrank [hidden].
                    close.hidden = true;
                    close.style.display = 'none';
                    frame.contentWindow.postMessage({ pgPickerFrame: key, opts: opts }, origin);
                    frame.focus();
                } else if (data.done) {
                    finish(data.item);
                }
            }

            close.addEventListener('click', function () { finish(null); });
            dialog.addEventListener('cancel', function (event) {
                event.preventDefault();
                finish(null);
            });
            // A close request the browser does not offer as a cancel event
            // (a second Esc or a phone's Back without a click between) closes
            // the dialog directly: the opening ends there too, else the
            // picker would never open again on this page.
            dialog.addEventListener('close', function () { finish(null); });
            root.addEventListener('message', onMessage);
            frame.src = frameUrl(conf().frame, opts.kind, key);
            dialog.appendChild(frame);
            dialog.appendChild(close);
            doc.body.appendChild(dialog);
            dialog.showModal();
        });
    }

    // The picker in place when the panel's dialog layer is there, else framed.
    function openPicker(opts) {
        return root.pgUI ? root.pgPicker.open(opts) : openFramed(opts);
    }

    // Runs in picker_frame.php: tells the opener it is ready, opens the
    // picker with the options the opener posts (the kind is the page's own,
    // the one its rights were checked for) and posts the pick back.
    function frameChild() {
        var holder = doc.getElementById('pg_picker_frame');
        var opener = root.parent;
        var key = String(root.location.hash || '').slice(1);
        var origin = root.location.origin;
        var started = false;

        if (!holder || !key || !opener || (opener === root) || !root.pgPicker || !root.pgPicker.open) {
            return;
        }

        function send(message) {
            message.pgPickerFrame = key;
            opener.postMessage(message, origin);
        }

        root.addEventListener('message', function (event) {
            if (started || event.origin !== origin || event.source !== opener) {
                return;
            }
            var data = frameMessage(event.data, key);
            if (!data || !data.opts || typeof data.opts !== 'object') {
                return;
            }
            started = true;
            var opts = {};
            Object.keys(data.opts).forEach(function (name) { opts[name] = data.opts[name]; });
            opts.kind = holder.getAttribute('data-kind');
            root.pgPicker.open(opts).then(function (item) {
                send({ done: true, item: item ? JSON.parse(JSON.stringify(item)) : null });
            }, function () {
                send({ done: true, item: null });
            });
        });

        send({ ready: true });
    }

    // The short links, asked once per page.
    var shortLinks = null;

    function loadShortLinks() {
        if (!conf().short_links || !conf().endpoint) {
            return Promise.resolve([]);
        }
        if (!shortLinks) {
            shortLinks = root.fetch(conf().endpoint + '?kind=page&request=short_links', { credentials: 'same-origin', headers: { Accept: 'application/json' } })
                .then(function (response) { return response.ok ? response.json() : {}; })
                .then(function (body) { return Array.isArray(body.items) ? body.items : []; })
                .catch(function () { shortLinks = null; return []; });
        }
        return shortLinks;
    }

    // Writes an address into a dialog field and keeps the dialog on that tab.
    function writeUrl(dialog, tab, field, url) {
        if (!url || !dialog) {
            return;
        }
        var element = dialog.getContentElement(tab, field);
        if (!element) {
            return;
        }
        element.setValue(url);
        dialog.selectPage(tab);
        element.focus();
    }

    // ── The pickers by what they hand back: an address ─────────────────────

    // A page or a short link; the dialog opens on the name in `current`.
    function pickPage(current) {
        var name = nameFromAddress(current, conf().path);
        return loadShortLinks().then(function (links) {
            return openPicker({
                kind: 'page', title: t('Choose a page'), query: name,
                extra: links, extraLabel: t('Short links')
            });
        }).then(function (item) { return pickAddress(item, conf().path) || null; });
    }

    function pickFile() {
        return openPicker({ kind: 'file', title: t('Choose a file') }).then(function (item) {
            return pickAddress(item, conf().path) || null;
        });
    }

    function pickPicture(current) {
        var name = nameFromAddress(current, conf().path);
        return openPicker({ kind: 'image', title: t('Choose a picture'), value: name || undefined }).then(function (item) {
            return pickAddress(item, conf().path) || null;
        });
    }

    // A picture that holds the views of a turning object.
    function pickTurning(current) {
        var name = nameFromAddress(current, conf().path);
        return openPicker({ kind: 'turning_object', title: t('Choose a picture'), value: name || undefined }).then(function (item) {
            return pickAddress(item, conf().path) || null;
        });
    }

    function pickUnsplash() {
        return root.pgUnsplash.open({ key: conf().unsplash, texts: conf().texts });
    }

    // A small dialog asking where to choose from: choices [{key, label,
    // icon}] -> Promise of the key or null, once it has closed.
    function chooseSource(title, choices) {
        return new Promise(function (resolve) {
            var picked = null;
            var parts = root.pgUI.dialog.build({ size: 'sm', title: title, closeLabel: t('Close'), className: 'pg-source-choice' });
            // The Assistant column waits behind it (pg_assistant_panel.js).
            parts.root.setAttribute('data-pg-question', '');
            var list = doc.createElement('div');
            list.className = 'd-grid gap-3';
            choices.forEach(function (choice) {
                var button = doc.createElement('button');
                button.type = 'button';
                button.className = 'btn btn-outline theme-secondary text-start';
                var icon = doc.createElement('span');
                icon.className = 'bi ' + choice.icon + ' me-3';
                icon.setAttribute('aria-hidden', 'true');
                var label = doc.createElement('span');
                label.className = 'pg-btn-label';
                label.textContent = choice.label;
                button.appendChild(icon);
                button.appendChild(label);
                button.addEventListener('click', function () {
                    picked = choice.key;
                    root.pgUI.dialog.hide(parts.root);
                });
                list.appendChild(button);
            });
            parts.body.appendChild(list);
            var cancel = doc.createElement('button');
            cancel.type = 'button';
            cancel.className = 'btn btn-outline theme-secondary';
            cancel.textContent = t('Cancel');
            cancel.addEventListener('click', function () { root.pgUI.dialog.hide(parts.root); });
            parts.footer.appendChild(cancel);
            doc.body.appendChild(parts.root);
            root.pgUI.on(parts.root, 'dialog', 'hidden', function () {
                parts.root.remove();
                resolve(picked);
            }, { once: true });
            root.pgUI.dialog.show(parts.root).then(function () {
                var first = list.querySelector('button');
                if (first) {
                    first.focus();
                }
            });
        });
    }

    // A link: a page or a short link, or a file, asked first.
    function pickLink(current) {
        return chooseSource(t('Choose a link'), [
            { key: 'page', label: t('A page or a short link'), icon: 'bi-file-earmark-text' },
            { key: 'file', label: t('A file'), icon: 'bi-paperclip' }
        ]).then(function (key) {
            return key === 'page' ? pickPage(current) : (key === 'file' ? pickFile() : null);
        });
    }

    // A picture: from the site, or from Unsplash when the site has a key.
    function pickImage(current) {
        if (!conf().unsplash || !root.pgUnsplash) {
            return pickPicture(current);
        }
        return chooseSource(t('Choose a picture'), [
            { key: 'site', label: t('From the site'), icon: 'bi-images' },
            { key: 'unsplash', label: 'Unsplash', icon: 'bi-image' }
        ]).then(function (key) {
            return key === 'site' ? pickPicture(current) : (key === 'unsplash' ? pickUnsplash() : null);
        });
    }

    // Pictures for a screen that keeps files rather than addresses (the
    // product builder's pictures, a contact's photo): opts {multiple} ->
    // Promise of [{name, id}] in the order picked, an Unsplash photo as
    // [{url}], or null when nothing was chosen.
    function pickPictures(opts) {
        var multiple = !!(opts && opts.multiple);
        var site = function () {
            return root.pgPicker.open({ kind: 'image', title: t('Choose a picture'), multiple: multiple }).then(function (picked) {
                return pure.pictureItems(picked);
            });
        };
        if (!conf().unsplash || !root.pgUnsplash) {
            return site();
        }
        return chooseSource(t('Choose a picture'), [
            { key: 'site', label: t('From the site'), icon: 'bi-images' },
            { key: 'unsplash', label: 'Unsplash', icon: 'bi-image' }
        ]).then(function (key) {
            if (key === 'site') {
                return site();
            }
            return key === 'unsplash' ? pickUnsplash().then(function (url) { return url ? [{ url: String(url) }] : null; }) : null;
        });
    }

    // ── CKEditor ──────────────────────────────────────────────────────────

    // A page, a file and a short link are all addresses of the site: the
    // link type is URL and the protocol is the site's own.
    function writeLink(dialog, url) {
        if (!url) {
            return;
        }
        if (dialog.getContentElement('info', 'linkType')) {
            dialog.setValueOf('info', 'linkType', 'url');
        }
        writeUrl(dialog, 'info', 'url', url);
    }

    function browseLink(dialog) {
        pickPage(dialog.getValueOf('info', 'url')).then(function (url) { writeLink(dialog, url); });
    }

    function browseFile(dialog) {
        pickFile().then(function (url) { writeLink(dialog, url); });
    }

    function browseImage(dialog) {
        pickPicture(dialog.getValueOf('info', 'txtUrl')).then(function (url) {
            writeUrl(dialog, 'info', 'txtUrl', url);
        });
    }

    function browseUnsplash(dialog) {
        pickUnsplash().then(function (url) {
            writeUrl(dialog, 'info', 'txtUrl', url);
        });
    }

    // Runs after the filebrowser plugin (priority 10), which shows Browse
    // Server and hands it its window: the click is taken over here.
    function onDefinition(event) {
        if (!usable() || !event.data || !event.data.definition) {
            return;
        }
        var name = event.data.name;
        var tab = event.data.definition.getContents('info');
        if (!tab || ((name !== 'link') && (name !== 'image'))) {
            return;
        }
        var found = findElement(tab.elements, 'browse');
        if (!found) {
            return;
        }
        var browse = found.element;
        browse.hidden = false;

        if (name === 'link') {
            browse.label = t('Page…');
            browse.onClick = function () { browseLink(this.getDialog()); };
            found.list.splice(found.index + 1, 0, {
                type: 'button', id: 'pgBrowseFile', label: t('File…'),
                onClick: function () { browseFile(this.getDialog()); }
            });
            return;
        }

        browse.label = t('Picture…');
        browse.onClick = function () { browseImage(this.getDialog()); };
        if (conf().unsplash && root.pgUnsplash && root.pgUI) {
            found.list.splice(found.index + 1, 0, {
                type: 'button', id: 'pgBrowseUnsplash', label: 'Unsplash…', style: browse.style,
                onClick: function () { browseUnsplash(this.getDialog()); }
            });
        }
    }

    function hook() {
        if (root.CKEDITOR && root.CKEDITOR.on && !root.CKEDITOR.pgPickerBridge) {
            root.CKEDITOR.pgPickerBridge = true;
            root.CKEDITOR.on('dialogDefinition', onDefinition, null, null, 20);
        }
    }

    hook();
    if (!root.CKEDITOR) {
        doc.addEventListener('DOMContentLoaded', hook);
    }

    root.pgCkeditorPicker = { pure: pure, frameChild: frameChild };

    // The same pickers for another editor (the visual designer): each a
    // promise of an address or null; usable() says whether they can open.
    root.pgEditorPicker = {
        usable: usable, link: pickLink, page: pickPage, file: pickFile,
        image: pickImage, picture: pickPicture, pictures: pickPictures, turning: pickTurning
    };
})(typeof window !== 'undefined' ? window : this);
