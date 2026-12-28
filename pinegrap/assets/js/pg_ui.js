/**
 * Pinegrap - Enterprise Website Platform
 *
 * pgUI: the one place panel code reaches Bootstrap's JavaScript.
 *
 * The panel moved from Bootstrap 5.3 to 6 (docs/memory/ui/bootstrap-6.md).
 * Bootstrap 6 renames Modal, Offcanvas and Dropdown to Dialog, Drawer and Menu,
 * builds the first two on the native <dialog>, renames their events
 * (*.bs.dialog, *.bs.drawer, *.bs.menu), ships as an ES module without the
 * jQuery plugins and returns promises from show() and hide(). Code that goes
 * through pgUI works on both versions, so the switch changes this file and
 * the markup, not every caller.
 *
 * Components are named by their Bootstrap 6 kind: 'dialog', 'drawer', 'menu',
 * 'tooltip', 'popover', 'collapse', 'tab', 'toast', 'chips', 'combobox', 'datepicker'
 * (the last three Bootstrap 6 only: under 5 their get() answers null). A target is an element, a jQuery object or
 * a selector.
 *
 *   pgUI.ready(fn)                    after Bootstrap's script has run
 *   pgUI.show('dialog', el[, opts])   a promise, settled when it is shown
 *   pgUI.hide / toggle                the same
 *   pgUI.get / find / dispose         instance (created / existing / gone)
 *   pgUI.isOpen(kind, el), anyOpen(kind)
 *   pgUI.on(el, kind, 'hidden', fn[, {once: true}])   both event names; returns off()
 *   pgUI.dialog.build({...})          dialog markup for the loaded version
 *   pgUI.overlayHost(el)              where a floating layer must be appended
 *   pgUI.hostLayer(el)                a body-level layer into the top dialog, back on its hide
 *   pgUI.dialog.show(el), pgUI.menu.hide(el), ...   the same per kind
 *
 * A Bootstrap 6 modal dialog or drawer shown without focus inside gets it
 * here, for every screen (focusShown()); an open dialog whose body scrolls
 * carries pg-dialog-scrolls (watchScrolls()). A file input's cancel event
 * never reaches the <dialog> around it (foreignCancel()). A menu placed
 * against the window stays inside it (keepInside()). The stylesheet is told
 * of a phone's keyboard (tellKeyboard()).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */
(function (window, document) {
    'use strict';

    // Bootstrap 5 and 6 names of each component: the export and the event
    // namespace (shown.bs.<ev>), plus the class of the open state root.
    var KINDS = {
        dialog: { v5: 'Modal', v6: 'Dialog', ev5: 'modal', ev6: 'dialog' },
        drawer: { v5: 'Offcanvas', v6: 'Drawer', ev5: 'offcanvas', ev6: 'drawer' },
        menu: { v5: 'Dropdown', v6: 'Menu', ev5: 'dropdown', ev6: 'menu' },
        tooltip: { v5: 'Tooltip', v6: 'Tooltip', ev5: 'tooltip', ev6: 'tooltip' },
        popover: { v5: 'Popover', v6: 'Popover', ev5: 'popover', ev6: 'popover' },
        collapse: { v5: 'Collapse', v6: 'Collapse', ev5: 'collapse', ev6: 'collapse' },
        tab: { v5: 'Tab', v6: 'Tab', ev5: 'tab', ev6: 'tab' },
        toast: { v5: 'Toast', v6: 'Toast', ev5: 'toast', ev6: 'toast' },
        // Bootstrap 6 only: under 5 there is no constructor and get() is null.
        range: { v5: 'Range', v6: 'Range', ev5: 'range', ev6: 'range' }
    };

    // Kinds whose show() and hide() end with a shown/hidden event.
    var EVENTFUL = { dialog: true, drawer: true, menu: true, collapse: true, toast: true, tooltip: true, popover: true };

    // Bootstrap 6 only: under 5 there is no constructor and get() is null.
    KINDS.chips = { v5: 'Chips', v6: 'Chips', ev5: 'chips', ev6: 'chips' };
    KINDS.combobox = { v5: 'Combobox', v6: 'Combobox', ev5: 'combobox', ev6: 'combobox' };
    KINDS.datepicker = { v5: 'Datepicker', v6: 'Datepicker', ev5: 'datepicker', ev6: 'datepicker' };

    // A v5 transition that never reports back (an element removed while it
    // was opening) must not leave a caller's promise pending for good.
    var SETTLE_AFTER = 1500;

    function lib() {
        return window.bootstrap || null;
    }

    // 6 when Bootstrap 6 is loaded (it has Dialog), 5 for Bootstrap 5, 0 when
    // no Bootstrap is on the page yet.
    function version() {
        var b = lib();
        if (!b) {
            return 0;
        }
        return b.Dialog ? 6 : 5;
    }

    function names(kind) {
        var k = KINDS[kind];
        if (!k) {
            throw new Error('pgUI: unknown component "' + kind + '"');
        }
        return k;
    }

    function ctor(kind) {
        var b = lib(), k = names(kind);
        if (!b) {
            return null;
        }
        return b[version() === 6 ? k.v6 : k.v5] || null;
    }

    function node(target) {
        if (!target) {
            return null;
        }
        if (typeof target === 'string') {
            return document.querySelector(target);
        }
        if (target.jquery) {
            return target[0] || null;
        }
        return target;
    }

    // Options written for one version, read by the loaded one: Popper's
    // config became floatingConfig, Collapse lost `toggle`.
    function options(kind, opts) {
        var out = {}, key;
        opts = opts || {};
        for (key in opts) {
            if (Object.prototype.hasOwnProperty.call(opts, key)) {
                out[key] = opts[key];
            }
        }
        if (version() === 6) {
            if (out.popperConfig !== undefined && out.floatingConfig === undefined) {
                out.floatingConfig = out.popperConfig;
            }
            delete out.popperConfig;
            if (kind === 'collapse') {
                delete out.toggle;
            }
        } else if (out.floatingConfig !== undefined) {
            if (out.popperConfig === undefined) {
                out.popperConfig = out.floatingConfig;
            }
            delete out.floatingConfig;
        }
        return out;
    }

    function get(kind, target, opts) {
        var C = ctor(kind), el = node(target);
        if (!C || !el) {
            return null;
        }
        return C.getOrCreateInstance(el, options(kind, opts));
    }

    function find(kind, target) {
        var C = ctor(kind), el = node(target);
        if (!C || !el) {
            return null;
        }
        return C.getInstance(el) || null;
    }

    function dispose(kind, target) {
        var instance = find(kind, target), el = node(target);
        if (instance && typeof instance.dispose === 'function') {
            instance.dispose();
            // Bootstrap closes an open one without a 'hidden' event.
            if (el && el.tagName === 'DIALOG') {
                markCovered(covers.remove(el));
            }
        }
    }

    // Open state as the markup shows it: a v6 <dialog> is open, a v5 modal,
    // offcanvas, menu or collapse carries .show. Bootstrap 6 adds .hiding on
    // hide() and calls close() only after the animation, so a <dialog> on its
    // way out is still [open] for a moment: it counts as closed.
    function isOpen(kind, target) {
        var el = node(target);
        names(kind);
        if (!el) {
            return false;
        }
        if (el.tagName === 'DIALOG') {
            return !!el.open && !(el.classList && el.classList.contains('hiding'));
        }
        if (kind === 'menu' && el.getAttribute && el.getAttribute('aria-expanded') !== null) {
            return el.getAttribute('aria-expanded') === 'true';
        }
        return !!(el.classList && el.classList.contains('show'));
    }

    function anyOpen(kind) {
        var selectors = {
            dialog: 'dialog.dialog[open]:not(.hiding), .modal.show',
            drawer: 'dialog.drawer[open]:not(.hiding), .offcanvas.show'
        };
        names(kind);
        return !!(selectors[kind] && document.querySelector(selectors[kind]));
    }

    /**
     * Listens to a component event under both versions' names: 'hidden' on a
     * dialog listens to hidden.bs.modal and hidden.bs.dialog. Native listeners
     * only: Bootstrap 6 fires no jQuery events. Returns a function that
     * removes the listener.
     */
    function on(target, kind, name, handler, opts) {
        var el = node(target), k = names(kind), types, once = !!(opts && opts.once), done = false;
        if (!el) {
            return function () {};
        }
        types = [name + '.bs.' + k.ev5];
        if (k.ev6 !== k.ev5) {
            types.push(name + '.bs.' + k.ev6);
        }
        function listener(event) {
            if (once) {
                if (done) {
                    return;
                }
                done = true;
                off();
            }
            return handler.call(this, event);
        }
        function off() {
            for (var i = 0; i < types.length; i++) {
                el.removeEventListener(types[i], listener);
            }
        }
        for (var i = 0; i < types.length; i++) {
            el.addEventListener(types[i], listener);
        }
        return off;
    }

    // A Bootstrap 6 dialog or drawer between its 'show' and 'shown' events.
    // Bootstrap's hide() returns at once while a transition runs and its
    // promise still resolves, so a hide asked during the show animation
    // (a name window answered at once) was dropped: the window stayed open
    // under the next one while the caller went on as if it had closed.
    var opening = typeof WeakSet === 'function' ? new WeakSet() : null;

    function markOpening(event) {
        if (opening && event && event.target && !event.defaultPrevented) {
            opening.add(event.target);
        }
    }

    function clearOpening(event) {
        if (opening && event && event.target) {
            opening['delete'](event.target);
        }
    }

    ['dialog', 'drawer'].forEach(function (kind) {
        document.addEventListener('show.bs.' + kind, markOpening);
        document.addEventListener('shown.bs.' + kind, clearOpening);
        document.addEventListener('hidden.bs.' + kind, clearOpening);
    });

    // The windows that cover the page: every dialog or drawer between its
    // 'show' and 'hidden' events. Each element counts once, so a second
    // window, or one shown twice, does not clear the mark when the first
    // closes; one taken out of the page without its 'hidden' event drops out
    // at the next change.
    function coverSet() {
        var open = [];
        function alive(el) {
            return !!el && el.isConnected !== false;
        }
        return {
            add: function (el) {
                open = open.filter(alive);
                if (alive(el) && open.indexOf(el) === -1) {
                    open.push(el);
                }
                return open.length;
            },
            remove: function (el) {
                open = open.filter(function (one) { return one !== el && alive(one); });
                return open.length;
            },
            count: function () {
                return open.length;
            },
            has: function (el) {
                return open.indexOf(el) !== -1;
            },
            last: function () {
                return open[open.length - 1] || null;
            }
        };
    }

    // While a window covers the page <html> carries pg-page-covered: the
    // page behind pauses its endless animations and draws no
    // backdrop-filter (backend.src.css), so a browser drawing without a
    // graphics card does not redraw blurred cards under the window.
    var COVERED_CLASS = 'pg-page-covered';
    var covers = coverSet();

    function markCovered(count) {
        var root = document.documentElement;
        if (!root || !root.classList) {
            return;
        }
        if (count > 0) {
            root.classList.add(COVERED_CLASS);
        } else {
            root.classList.remove(COVERED_CLASS);
        }
    }

    // Bootstrap opens the <dialog> right after its 'show' event, so what
    // became of it is known when the script that asked has ended: one opened
    // beside the page (modal: false) leaves the page in use, and one whose
    // place the window before it refused to give never opened.
    function coverShow(event) {
        var el = event && event.target;
        if (!el || event.defaultPrevented) {
            return;
        }
        markCovered(covers.add(el));
        if (el.tagName === 'DIALOG') {
            Promise.resolve().then(function () {
                if (covers.has(el) && !(el.open && el.matches(':modal'))) {
                    markCovered(covers.remove(el));
                }
            });
        }
    }

    function coverHidden(event) {
        if (event && event.target) {
            markCovered(covers.remove(event.target));
        }
    }

    ['dialog', 'drawer'].forEach(function (kind) {
        [KINDS[kind].ev6, KINDS[kind].ev5].forEach(function (ev) {
            document.addEventListener('show.bs.' + ev, coverShow);
            document.addEventListener('hidden.bs.' + ev, coverHidden);
        });
    });

    // 'opening' or 'hiding' while a v6 <dialog> is on its way, else ''.
    function moving(el) {
        if (!el || el.tagName !== 'DIALOG' || !el.open) {
            return '';
        }
        if (el.classList && el.classList.contains('hiding')) {
            return 'hiding';
        }
        return (opening && opening.has(el)) ? 'opening' : '';
    }

    // The dialog or drawer Escape is for: the last one opened, unless a
    // window Bootstrap does not know (the image editor, a picker) or a
    // popover lies over it.
    function escapeTarget() {
        var open = document.querySelectorAll('dialog[open]'), i, top = covers.last();
        for (i = 0; i < open.length; i++) {
            if (open[i].matches(':modal') && !covers.has(open[i])) {
                return null;
            }
        }
        if (!top || top.tagName !== 'DIALOG' || !top.open || document.querySelector(':popover-open')) {
            return null;
        }
        return (find('dialog', top) || find('drawer', top)) ? top : null;
    }

    // Asks a dialog to close as the browser does; Bootstrap's own listener
    // and a screen's answer it.
    function askToClose(el) {
        if (el.open && !moving(el)) {
            el.dispatchEvent(new Event('cancel', { cancelable: true }));
        }
    }

    // Chromium lets a page refuse a dialog's close request once between two
    // clicks. The next Escape closed the window past Bootstrap: one only its
    // buttons close, one that asks about unsaved changes, one still opening.
    // So the key is taken here and the request made by hand, which can be
    // refused each time. On the window, after the screens' own listeners.
    function escapeKey(event) {
        var el = event.target, top;
        if (event.key !== 'Escape' || event.defaultPrevented || event.isComposing || version() !== 6) {
            return;
        }
        // The browser empties a search field with this key.
        if (el && el.tagName === 'INPUT' && el.type === 'search' && el.value !== '') {
            return;
        }
        top = escapeTarget();
        if (!top) {
            return;
        }
        event.preventDefault();
        if (moving(top) !== 'opening') {
            askToClose(top);
        } else if (!escaping || !escaping.has(top)) {
            if (escaping) {
                escaping.add(top);
            }
            settleOn(top, find('drawer', top) ? 'drawer' : 'dialog', ['shown', 'hidden']).then(function () {
                if (escaping) {
                    escaping['delete'](top);
                }
                askToClose(top);
            });
        }
    }

    // The dialogs with an Escape waiting for their 'shown'.
    var escaping = typeof WeakSet === 'function' ? new WeakSet() : null;

    if (window.addEventListener) {
        window.addEventListener('keydown', escapeKey);
    }

    // A <dialog> the browser closed by itself (a phone's Back, a second time)
    // gives no 'hidden' event, so its screen never cleaned up, a question
    // asked in it was never answered and the page stayed marked as covered.
    // The event is given here; one closed while it opened gets it after
    // 'shown', when Bootstrap is done with it. A dialog Bootstrap hides
    // carries .hiding until its own 'hidden'.
    function closedByBrowser(event) {
        var el = event.target, kind;
        if (!el || el.tagName !== 'DIALOG' || el.open || !covers.has(el) || el.classList.contains('hiding')) {
            return;
        }
        kind = find('drawer', el) ? 'drawer' : (find('dialog', el) ? 'dialog' : '');
        markCovered(covers.remove(el));
        function tell() {
            if (!el.open) {
                el.dispatchEvent(new CustomEvent('hidden.bs.' + kind, { bubbles: true }));
            }
        }
        if (!kind) {
            return;
        }
        if (opening && opening.has(el)) {
            settleOn(el, kind, ['shown']).then(tell);
        } else {
            tell();
        }
    }

    // The close event does not bubble, hence the capture phase.
    document.addEventListener('close', closedByBrowser, true);

    // Cancel in the computer's file chooser sends the file input a cancel
    // event that bubbles, unlike a dialog's own, and every <dialog> around the
    // input took it for Escape. It is stopped one step below the dialog: the
    // input and what stands between still hear it. The step is found in the
    // capture phase, so no window has to be prepared for it.
    function stopAtWindow(event) {
        event.stopPropagation();
    }

    function foreignCancel(event) {
        var el = event.target;
        if (!event.bubbles || !el || el.nodeType !== 1) {
            return;
        }
        while (el.parentElement && el.parentElement.tagName !== 'DIALOG') {
            el = el.parentElement;
        }
        if (el.parentElement) {
            el.addEventListener('cancel', stopAtWindow, { once: true });
        }
    }

    document.addEventListener('cancel', foreignCancel, true);

    // Settles on the first of the events named, or after SETTLE_AFTER.
    function settleOn(el, kind, events) {
        return new Promise(function (resolve) {
            var offs = [], timer;
            function done() {
                window.clearTimeout(timer);
                offs.forEach(function (off) { off(); });
                resolve();
            }
            events.forEach(function (name) {
                offs.push(on(el, kind, name, done, { once: true }));
            });
            timer = window.setTimeout(done, SETTLE_AFTER);
        });
    }

    // Calls show/hide/toggle and returns a promise settled when the change is
    // done: Bootstrap 6 returns one; under 5 the shown/hidden event settles it.
    // Under 6 a hide (or a toggle that hides) asked while the dialog is still
    // showing waits for 'shown' and hides then; one asked while it is hiding
    // settles on 'hidden'.
    function run(kind, target, method, opts) {
        var instance = get(kind, target, opts), el = node(target), result, wanted, state;
        if (!instance || typeof instance[method] !== 'function') {
            return Promise.resolve(null);
        }
        if (version() === 6) {
            state = (method === 'show') ? '' : moving(el);
            if (state === 'opening') {
                return settleOn(el, kind, ['shown', 'hidden']).then(function () {
                    return instance.hide();
                }).then(function () { return instance; });
            }
            if (state === 'hiding' && method === 'hide') {
                return settleOn(el, kind, ['hidden']).then(function () { return instance; });
            }
            result = instance[method]();
            return (result && typeof result.then === 'function') ? result.then(function () { return instance; }) : Promise.resolve(instance);
        }
        wanted = (method === 'toggle') ? (isOpen(kind, el) ? 'hide' : 'show') : method;
        if (!EVENTFUL[kind] || (wanted === 'show') === isOpen(kind, el)) {
            instance[method]();
            return Promise.resolve(instance);
        }
        return new Promise(function (resolve) {
            var timer = null;
            var off = on(el, kind, wanted === 'show' ? 'shown' : 'hidden', function () {
                window.clearTimeout(timer);
                resolve(instance);
            }, { once: true });
            timer = window.setTimeout(function () {
                off();
                resolve(instance);
            }, SETTLE_AFTER);
            instance[method]();
        });
    }

    /**
     * Where a floating layer (toast, select2 dropdown, date picker, popover
     * container) is appended. Bootstrap 6 dialogs sit in the browser's top
     * layer and make the rest of the page inert, so a layer for something
     * inside an open dialog must be inside that dialog. Under Bootstrap 5
     * z-index still works and the body stays the host. A dialog that is
     * closing (.hiding) is never chosen as the top one: it leaves the top
     * layer a moment later and takes the layer with it.
     */
    function overlayHost(target) {
        var el = node(target), open;
        if (version() !== 6) {
            return document.body;
        }
        if (el && el.closest) {
            open = el.closest('dialog[open]');
            if (open) {
                return open;
            }
        }
        open = document.querySelectorAll('dialog[open]:not(.hiding)');
        return open.length ? open[open.length - 1] : document.body;
    }

    /**
     * Moves a body-level floating layer (a toast container) into the top open
     * dialog or drawer, so it is not left under the ::backdrop of a modal
     * <dialog>, and back to the body when that dialog starts hiding: Bootstrap
     * hides every .toast.show inside a dialog right after its 'hide' event, so
     * 'hidden' is too late. The native 'close' covers a dialog closed without
     * Bootstrap. Returns the host.
     */
    function hostLayer(target) {
        var layer = node(target), host, kind, done = false, off;
        if (!layer) {
            return null;
        }
        host = overlayHost(null);
        if (layer.parentNode === host) {
            return host;
        }
        host.appendChild(layer);
        if (host === document.body) {
            return host;
        }
        kind = (host.classList && host.classList.contains('drawer')) ? 'drawer' : 'dialog';
        function back() {
            if (done) {
                return;
            }
            done = true;
            off();
            host.removeEventListener('close', back);
            if (layer.parentNode === host) {
                document.body.appendChild(layer);
            }
        }
        off = on(host, kind, 'hide', back, { once: true });
        host.addEventListener('close', back);
        return host;
    }

    function make(tag, classes, attrs) {
        var el = document.createElement(tag), key;
        if (classes) {
            el.className = classes;
        }
        for (key in attrs || {}) {
            if (Object.prototype.hasOwnProperty.call(attrs, key)) {
                el.setAttribute(key, attrs[key]);
            }
        }
        return el;
    }

    /**
     * Dialog markup for the loaded version, not yet in the document. Options:
     * id, title (text), size ('sm'|'lg'|'xl'|'fullscreen'), scrollable
     * (Bootstrap 5 only: a v6 dialog's body scrolls by the panel's rule),
     * centered (Bootstrap 5 only; a v6 dialog is centred), backdrop ('static'
     * or false), keyboard (false), className, closeLabel (the close button's
     * translated label), footer (false leaves it out). Returns the parts:
     * {root, header, title, body, footer, close}; the caller fills body and
     * footer, appends root and shows it with pgUI.show('dialog', root).
     */
    var dialogSeq = 0;

    function buildDialog(opts) {
        var o = opts || {}, k = KINDS.dialog, six = version() === 6, parts = {}, box, size;
        size = o.size ? (six ? 'dialog-' : 'modal-') + o.size : '';

        if (six) {
            parts.root = make('dialog', ['dialog', size, o.centered ? 'pg-dialog-centered' : '', o.className || ''].join(' ').replace(/\s+/g, ' ').trim());
            box = parts.root;
        } else {
            parts.root = make('div', ['modal', 'fade', o.className || ''].join(' ').trim(), { tabindex: '-1', 'aria-hidden': 'true' });
            var shell = make('div', ['modal-dialog', size, o.centered ? 'modal-dialog-centered' : '', o.scrollable ? 'modal-dialog-scrollable' : ''].join(' ').replace(/\s+/g, ' ').trim());
            box = make('div', 'modal-content');
            shell.appendChild(box);
            parts.root.appendChild(shell);
        }

        if (o.id) {
            parts.root.id = o.id;
        }
        if (o.backdrop !== undefined) {
            parts.root.setAttribute('data-bs-backdrop', String(o.backdrop));
        }
        if (o.keyboard === false) {
            parts.root.setAttribute('data-bs-keyboard', 'false');
        }

        var prefix = six ? 'dialog' : 'modal';
        parts.header = make('div', prefix + '-header');
        // The title names the dialog: without aria-labelledby a screen
        // reader announces it as an unnamed dialog.
        dialogSeq += 1;
        parts.title = make('h5', prefix + '-title');
        parts.title.id = (o.id || 'pg-dialog-' + dialogSeq) + '-title';
        parts.root.setAttribute('aria-labelledby', parts.title.id);
        if (o.title) {
            parts.title.textContent = o.title;
        }
        parts.close = make('button', 'btn-close', { type: 'button' });
        parts.close.setAttribute('data-bs-dismiss', six ? k.ev6 : k.ev5);
        if (o.closeLabel) {
            parts.close.setAttribute('aria-label', o.closeLabel);
        }
        parts.header.appendChild(parts.title);
        parts.header.appendChild(parts.close);
        parts.body = make('div', prefix + '-body');
        box.appendChild(parts.header);
        box.appendChild(parts.body);

        parts.footer = null;
        if (o.footer !== false) {
            parts.footer = make('div', prefix + '-footer');
            box.appendChild(parts.footer);
        }

        return parts;
    }

    // Resolves once Bootstrap's script has run. Bootstrap 5 is a classic
    // script before this one; Bootstrap 6 is a deferred module whose bridge
    // fires pg:bootstrap-ready (or resolves the promise it set up first).
    if (!window.pgBootstrapReady) {
        window.pgBootstrapReady = lib() ? Promise.resolve(lib()) : new Promise(function (resolve) {
            document.addEventListener('pg:bootstrap-ready', function (event) {
                resolve((event && event.detail) || lib());
            }, { once: true });
        });
    }

    function ready(fn) {
        return window.pgBootstrapReady.then(fn);
    }

    // Wrappers given to bubbleRange(), so a redrawn inspector disposes the
    // instances of the markup it replaced (Bootstrap keeps every instance in
    // a Map keyed by its element until dispose()).
    var ranges = [];

    // A Bootstrap 6 Range on a .form-range wrapper, with the value bubble.
    // Bootstrap starts only the ranges present at DOMContentLoaded, and
    // without a formatter, so an instance already there is replaced; markup
    // drawn later comes here too. format(value) gives the bubble's text.
    // Returns a promise of the instance (null under Bootstrap 5).
    function bubbleRange(target, format) {
        var el = node(target);
        return ready(function () {
            ranges = ranges.filter(function (r) {
                if (r.isConnected === false) {
                    dispose('range', r);
                    return false;
                }
                return r !== el;
            });
            if (!el) {
                return null;
            }
            dispose('range', el);
            var inst = get('range', el, { bubble: true, formatter: format || null });
            if (inst) {
                ranges.push(el);
            }
            return inst;
        });
    }

    // Bootstrap 6 opens a dialog or drawer with showModal() while it is still
    // visibility: hidden (the start of its opening transition), so the
    // browser's own dialog focusing finds nothing to focus and leaves focus
    // on <body>: a screen reader is not taken into the dialog, and the first
    // Tab lands on its Close button. Once it is shown, a modal one without
    // focus inside gets it: its [autofocus] element, else its first field
    // (an input, select or textarea, never a button, so Enter cannot answer
    // a confirmation), else the dialog itself. A screen's own code that
    // focuses a control on shown runs first (its listener sits on the
    // dialog) and is left alone. On a touch screen the dialog itself takes
    // it, so the on-screen keyboard does not cover the dialog as it opens.
    // A first field whose focus opens a calendar (pg_fields.js: a drawn date
    // or time box, or a site-format date field) leaves it to the dialog too,
    // or the calendar would open over the dialog's other fields and buttons.
    var FOCUS_FIRST = 'input:not([type=hidden]), select, textarea';

    function opensCalendar(el) {
        return el.hasAttribute('data-pg-date') || el.hasAttribute('data-pg-datetime') || el.hasAttribute('data-pg-time')
            || /(^|\s)pg-(date|time|datetime)-box(\s|$)/.test(String(el.className || ''));
    }

    function canFocus(el) {
        if (!el || el.disabled || el.tabIndex < 0 || (el.closest && el.closest('[inert]'))) {
            return false;
        }
        if (el.getClientRects && !el.getClientRects().length) {
            return false;
        }
        // Inside a closed <details> a field keeps its boxes in Chromium (the
        // content is content-visibility: hidden) yet cannot take focus.
        if (el.checkVisibility && !el.checkVisibility()) {
            return false;
        }
        var style = window.getComputedStyle ? window.getComputedStyle(el) : null;
        return !style || style.visibility !== 'hidden';
    }

    function firstOf(root, selector) {
        var list = root.querySelectorAll ? root.querySelectorAll(selector) : [];
        for (var i = 0; i < list.length; i++) {
            if (canFocus(list[i])) {
                return list[i];
            }
        }
        return null;
    }

    function isModal(el) {
        try {
            return el.matches(':modal');
        } catch (e) {
            // A browser without :modal: Bootstrap opens a dialog modal unless
            // asked not to, and marks the other kind.
            return !el.classList.contains('dialog-nonmodal');
        }
    }

    function touchOnly() {
        return !!(window.matchMedia && window.matchMedia('(hover: none) and (pointer: coarse)').matches);
    }

    function focusShown(event) {
        var el = event && event.target, active = document.activeElement;
        if (version() !== 6 || !el || el.tagName !== 'DIALOG' || !el.open || !isModal(el)) {
            return;
        }
        if (active && active !== document.body && el.contains(active)) {
            return;
        }
        var to = touchOnly() ? null : firstOf(el, '[autofocus]');
        if (!to && !touchOnly()) {
            to = firstOf(el, FOCUS_FIRST);
            if (to && opensCalendar(to)) {
                to = null;
            }
        }
        if (!to) {
            if (!el.hasAttribute('tabindex')) {
                el.setAttribute('tabindex', '-1');
            }
            to = el;
        }
        try {
            to.focus({ preventScroll: true });
        } catch (e) {
            to.focus();
        }
    }

    document.addEventListener('shown.bs.dialog', focusShown);
    document.addEventListener('shown.bs.drawer', focusShown);

    // A dialog or drawer with no name of its own is announced as "dialog"
    // alone: its title names it. By reference, so a title written later, or
    // changed while it is open, is the one read. An aria-labelledby that
    // finds no element names nothing either.
    var titleSeq = 0;

    function hasName(el) {
        var ids = String(el.getAttribute('aria-labelledby') || '').split(/\s+/).filter(Boolean);
        return !!String(el.getAttribute('aria-label') || '').trim() || ids.some(function (id) {
            return !!document.getElementById(id);
        });
    }

    function nameByTitle(event) {
        var el = event && event.target, title;
        if (!el || el.tagName !== 'DIALOG' || hasName(el)) {
            return;
        }
        title = el.querySelector('.dialog-title, .drawer-title');
        if (!title) {
            return;
        }
        if (!title.id) {
            title.id = 'pg_dialog_title_' + (++titleSeq);
        }
        el.setAttribute('aria-labelledby', title.id);
    }

    document.addEventListener('show.bs.dialog', nameByTitle);
    document.addEventListener('show.bs.drawer', nameByTitle);

    // A dialog or drawer opened from a menu's item (a list row's Cancel
    // Order): the menu is shut by the time the window closes, so the browser
    // cannot give the focus back to the item and leaves it on <body>. The
    // button that opens the menu takes it. A screen that puts the focus
    // somewhere itself is left alone.
    var menuButtons = typeof WeakMap === 'function' ? new WeakMap() : null;

    function menuButtonOf(el) {
        var menu = el && el.closest ? el.closest('.menu') : null, button = null;
        // A flyout's own button sits in a menu that is shut too: one level up.
        while (menu && menu.parentElement) {
            button = menu.parentElement.querySelector('[data-bs-toggle="menu"]') || button;
            menu = menu.parentElement.closest('.menu');
        }
        return button;
    }

    function rememberMenuButton(event) {
        var el = event && event.target, button;
        if (version() !== 6 || !el || el.tagName !== 'DIALOG' || !menuButtons) {
            return;
        }
        button = menuButtonOf(document.activeElement) || menuButtonOf(event.relatedTarget);
        if (button) {
            menuButtons.set(el, button);
        } else {
            menuButtons['delete'](el);
        }
    }

    function focusMenuButton(event) {
        var el = event && event.target, active = document.activeElement, button;
        if (!el || !menuButtons || !menuButtons.has(el)) {
            return;
        }
        button = menuButtons.get(el);
        menuButtons['delete'](el);
        if ((!active || active === document.body || !canFocus(active)) && canFocus(button)) {
            button.focus({ preventScroll: true });
        }
    }

    ['dialog', 'drawer'].forEach(function (kind) {
        document.addEventListener('show.bs.' + kind, rememberMenuButton);
        document.addEventListener('hidden.bs.' + kind, focusMenuButton);
    });

    // The body of a dialog that is not full screen scrolls inside its height
    // limit (backend.src.css). While it is open and its body has more than it
    // shows, the dialog carries pg-dialog-scrolls and its foot draws a line.
    // The body's box grows up to the limit as content comes in (an Ajax
    // fill), so a ResizeObserver on it sees the moment it starts scrolling.
    var SCROLL_BODY = ':scope > .dialog-body, :scope > form > .dialog-body';
    var scrollWatch = typeof WeakMap === 'function' ? new WeakMap() : null;

    function scrollBody(el) {
        try {
            return el.querySelector(SCROLL_BODY);
        } catch (e) {
            return null;
        }
    }

    function markScrolls(el) {
        var body = scrollBody(el);
        el.classList.toggle('pg-dialog-scrolls', !!body && body.scrollHeight > body.clientHeight + 1);
    }

    function isPanelDialog(el) {
        return version() === 6 && !!el && el.tagName === 'DIALOG' && !!el.classList && el.classList.contains('dialog');
    }

    function watchScrolls(event) {
        var el = event && event.target, body, observer;
        if (!isPanelDialog(el)) {
            return;
        }
        markScrolls(el);
        body = scrollBody(el);
        if (!body || !scrollWatch || scrollWatch.has(el) || typeof window.ResizeObserver !== 'function') {
            return;
        }
        observer = new window.ResizeObserver(function () {
            markScrolls(el);
        });
        observer.observe(body);
        scrollWatch.set(el, observer);
    }

    function unwatchScrolls(event) {
        var el = event && event.target;
        if (!isPanelDialog(el)) {
            return;
        }
        if (scrollWatch && scrollWatch.has(el)) {
            scrollWatch.get(el).disconnect();
            scrollWatch['delete'](el);
        }
        el.classList.remove('pg-dialog-scrolls');
    }

    document.addEventListener('shown.bs.dialog', watchScrolls);
    document.addEventListener('hidden.bs.dialog', unwatchScrolls);

    // Bootstrap 6's Menu moves the arrow keys, Home and End only between
    // items that are the menu's own children (<div class="menu"><button
    // class="menu-item">). The panel's menus are lists with each item in an
    // <li>, so the keys found nothing in the account menu, the toolbars'
    // menus or the file manager's, and Home or End on an open menu's toggle
    // threw: the toggle sits in no .menu, so the menu searched was null.
    // Where Bootstrap finds no item, an item in an <li> of the menu counts;
    // a nested menu's items stay out.
    var MENU_LIST_ITEMS = ':scope > li > .menu-item:not(.disabled):not(:disabled)';

    function shownMenuItem(el) {
        return el.getClientRects().length > 0 && window.getComputedStyle(el).visibility === 'visible';
    }

    function menuListItems(base) {
        var lookup = function (menu) {
            var target = menu || this._menu, items;
            if (!target) {
                return [];
            }
            items = base.call(this, target);
            if (items.length) {
                return items;
            }
            return Array.prototype.filter.call(target.querySelectorAll(MENU_LIST_ITEMS), shownMenuItem);
        };
        lookup.pgListItems = true;
        return lookup;
    }

    // A menu placed against the window (data-bs-strategy="fixed") does not
    // move with the page. In a low window, or one zoomed in, neither side of
    // its button may have the room, and Bootstrap only moves it sideways: the
    // foot of a list's Columns menu lay below the window for good. It slides
    // back inside, over its button if need be, and scrolls when it is taller
    // than the window.
    var MENU_EDGE = 8;

    function keepInside(state) {
        var box = state.elements.floating, height = state.rects.floating.height, room = window.innerHeight - 2 * MENU_EDGE;
        // The place is counted from the menu's containing block, which is
        // not the window's corner inside a transformed box.
        var shift = state.elements.reference.getBoundingClientRect().top - state.rects.reference.y;
        var top = state.y + shift, button = state.rects.reference.y + shift;
        // Its button scrolled out of sight takes the menu along.
        if (button + state.rects.reference.height < 0 || button > window.innerHeight) {
            return {};
        }
        if (height > room) {
            box.style.maxHeight = 'calc(100vh - ' + (2 * MENU_EDGE) + 'px)';
            box.style.overflowY = 'auto';
            height = room;
        }
        top = Math.max(MENU_EDGE, Math.min(top, window.innerHeight - MENU_EDGE - height));
        return { y: top - shift };
    }

    function menuInsideWindow(base) {
        var chain = function () {
            var list = base.apply(this, arguments);
            if (this._config && this._config.strategy === 'fixed') {
                list = list.concat({ name: 'pgInsideWindow', fn: keepInside });
            }
            return list;
        };
        chain.pgKeepsInside = true;
        return chain;
    }

    ready(function (b) {
        var proto = b && b.Menu && b.Menu.prototype;
        if (proto && typeof proto._getItemsInMenu === 'function' && !proto._getItemsInMenu.pgListItems) {
            proto._getItemsInMenu = menuListItems(proto._getItemsInMenu);
        }
        if (proto && typeof proto._getFloatingMiddleware === 'function' && !proto._getFloatingMiddleware.pgKeepsInside) {
            proto._getFloatingMiddleware = menuInsideWindow(proto._getFloatingMiddleware);
        }
    });

    // A phone's keyboard hides the foot of the window where the browser
    // shortens the visual viewport alone (iOS, Chrome on Android): the
    // Save and Cancel of an open drawer or dialog lay under it. The two
    // functions below measure it as workspace.js does, word for word, and
    // tellKeyboard() gives the stylesheet the same names, so on a Workspace
    // page both write the same values. Pure, both.
    function toastHidden(view, whole) {
        if (!view || (view.scale > 1.01)) {
            return 0;
        }

        return Math.max(0, Math.round(whole - view.offsetTop - view.height));
    }

    function keyboardRoom(view, whole, tablet, touch) {
        var under = toastHidden(view, whole);

        if (tablet && (under < 120)) {
            under = 0;
        }

        var over = under ? Math.max(0, Math.round(view.offsetTop)) : 0;

        return { under: under, over: over, low: !!touch && ((whole - under - over) < 240) };
    }

    // The field being written in, brought into the sight of the drawer or
    // dialog that has just become shorter; in a formatted box the line with
    // the caret counts, as the box is taller than its words.
    function seeField() {
        var field = document.activeElement;
        if (!field || !field.closest('.drawer, .dialog') || !(field.isContentEditable || field.matches('input, textarea, select'))) {
            return;
        }
        if (field.isContentEditable) {
            var caret = window.getSelection().focusNode;
            caret = (caret && caret.nodeType === 3) ? caret.parentNode : caret;
            field = (caret && field.contains(caret)) ? caret : field;
        }
        field.scrollIntoView({ block: 'nearest', inline: 'nearest' });
    }

    (function () {
        var root = document.documentElement, view = window.visualViewport, seen = 0;
        if (!window.matchMedia || !window.addEventListener || !root.style) {
            return;
        }
        var tablet = window.matchMedia('(min-width: 768px) and (min-height: 501px)');
        var finger = window.matchMedia('(pointer: coarse)');

        function tellKeyboard() {
            var whole = root.clientHeight, height = view ? view.height : whole;
            var room = keyboardRoom(view, whole, tablet.matches, finger.matches);
            if (room.under) {
                root.style.setProperty('--ws-kb', room.under + 'px');
                root.style.setProperty('--ws-kb-top', room.over + 'px');
            } else {
                root.style.removeProperty('--ws-kb');
                root.style.removeProperty('--ws-kb-top');
            }
            root.classList.toggle('ws-kb-up', room.under > 0);
            root.classList.toggle('ws-kb-low', room.low);
            // Only a shorter window hides the field: a finger moving the
            // page keeps what it moved to.
            if (finger.matches && height < seen) {
                seeField();
            }
            seen = height;
        }

        window.addEventListener('resize', tellKeyboard);
        if (view) {
            view.addEventListener('resize', tellKeyboard);
            view.addEventListener('scroll', tellKeyboard);
        }
        tellKeyboard();
    }());

    var pgUI = {
        version: version,
        names: names,
        options: options,
        ready: ready,
        get: get,
        find: find,
        dispose: dispose,
        isOpen: isOpen,
        anyOpen: anyOpen,
        on: on,
        coverSet: coverSet,
        covered: function () { return covers.count(); },
        overlayHost: overlayHost,
        hostLayer: hostLayer,
        show: function (kind, target, opts) { return run(kind, target, 'show', opts); },
        hide: function (kind, target) { return run(kind, target, 'hide'); },
        toggle: function (kind, target, opts) { return run(kind, target, 'toggle', opts); }
    };

    // pgUI.dialog.show(el), pgUI.menu.hide(el), ... for every kind.
    Object.keys(KINDS).forEach(function (kind) {
        pgUI[kind] = {
            get: function (target, opts) { return get(kind, target, opts); },
            find: function (target) { return find(kind, target); },
            show: function (target, opts) { return run(kind, target, 'show', opts); },
            hide: function (target) { return run(kind, target, 'hide'); },
            toggle: function (target, opts) { return run(kind, target, 'toggle', opts); },
            dispose: function (target) { dispose(kind, target); },
            isOpen: function (target) { return isOpen(kind, target); },
            on: function (target, name, handler, opts) { return on(target, kind, name, handler, opts); }
        };
    });
    pgUI.dialog.build = buildDialog;
    pgUI.range.bubble = bubbleRange;

    window.pgUI = pgUI;
})(window, document);
