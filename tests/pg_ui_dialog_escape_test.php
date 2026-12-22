<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A window asked to close by Escape, or closed by the browser itself
 * (assets/js/pg_ui.js). Chromium lets a page refuse a dialog's close request
 * only once between two clicks: the next Escape closes the <dialog> without
 * a cancel event, past Bootstrap. Runs under Node against stand-ins that
 * keep that rule and DialogBase's (nothing is refused or done while a
 * transition runs). A file input's cancel event, which bubbles, is not the
 * window's own.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The scenarios' JSON; null without Node, array('error' => output) when the
// script fails.
function pg_ui_dialog_escape_test_run()
{
	static $result = false;

	if ($result !== false) {
		return $result;
	}

	if (!function_exists('exec')) {
		return $result = null;
	}

	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return $result = null;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pguiesc');

	if ($file === false) {
		return $result = null;
	}

	file_put_contents($file, 'var SOURCE = require("fs").readFileSync(' . json_encode(dirname(__DIR__) . '/pinegrap/assets/js/pg_ui.js') . ', "utf8");' . "\n"
		. pg_ui_dialog_escape_test_harness());
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);
	$text = implode("\n", $out);
	$json = json_decode($text, true);

	return $result = ($code === 0 && is_array($json)) ? $json : array('error' => $text);
}

function pg_ui_dialog_escape_test_harness()
{
	return <<<'JS'
var ANIMATION = 20;

function target() {
    var on = {};
    return {
        on: on,
        add: function (t, f, o) { (on[t] = on[t] || []).push({ f: f, capture: o === true || !!(o && o.capture), once: !!(o && o.once) }); },
        remove: function (t, f) { on[t] = (on[t] || []).filter(function (x) { return x.f !== f; }); },
        run: function (ev, capture, self) {
            (on[ev.type] || []).slice().forEach(function (x) { if (capture === null || x.capture === capture) { x.f.call(self, ev); if (x.once) { on[ev.type].splice(on[ev.type].indexOf(x), 1); } } });
        }
    };
}

function Ev(type, init) {
    this.type = type;
    this.bubbles = !!(init && init.bubbles);
    this.cancelable = !!(init && init.cancelable);
    this.defaultPrevented = false;
}
Ev.prototype.preventDefault = function () { if (this.cancelable) { this.defaultPrevented = true; } };
Ev.prototype.stopPropagation = function () { this.stopped = true; };

// A page: its dialogs in the order they were opened, and Escape as Chromium
// answers it. `held` is the one refusal a click gives.
function load() {
    var docT = target(), winT = target(), layer = [], held = true;
    var doc = { addEventListener: docT.add };
    function El(tag) {
        var self = this, list = [];
        this.tagName = tag;
        this.nodeType = 1;
        this.isConnected = true;
        this.open = false;
        this.modal = false;
        this.log = [];
        this.t = target();
        this.addEventListener = this.t.add;
        this.removeEventListener = this.t.remove;
        this.classList = {
            add: function (c) { if (list.indexOf(c) < 0) { list.push(c); } },
            remove: function (c) { list = list.filter(function (x) { return x !== c; }); },
            contains: function (c) { return list.indexOf(c) !== -1; }
        };
        this.getAttribute = this.querySelector = function () { return null; };
        this.hasAttribute = this.contains = function () { return false; };
        this.setAttribute = this.removeAttribute = this.focus = function () {};
        this.querySelectorAll = function () { return []; };
        this.closest = function () { return self.tagName === 'DIALOG' ? self : (self.inside || (self.parentElement ? self.parentElement.closest() : null)); };
        this.matches = function (s) { return s === ':modal' ? (self.open && self.modal) : false; };
    }
    El.prototype.dispatchEvent = function (ev) {
        ev.target = this;
        this.log.push(ev.type);
        docT.run(ev, true, doc);
        this.t.run(ev, null, this);
        for (var up = this.parentElement; ev.bubbles && !ev.stopped && up; up = up.parentElement) { up.t.run(ev, false, up); }
        if (ev.bubbles && !ev.stopped) { docT.run(ev, false, doc); winT.run(ev, null, win); }
        return !ev.defaultPrevented;
    };
    El.prototype.fire = function (type) {
        var ev = new Ev(type, { bubbles: true, cancelable: true });
        this.dispatchEvent(ev);
        return ev;
    };
    El.prototype.close = function () {
        var self = this;
        if (!this.open) { return; }
        this.open = false;
        layer = layer.filter(function (x) { return x !== self; });
        setTimeout(function () { self.dispatchEvent(new Ev('close')); }, 0);
    };
    doc.body = new El('BODY');
    doc.documentElement = new El('HTML');
    doc.querySelectorAll = function (s) { return /dialog\[open\]/.test(s) ? layer.slice() : []; };
    doc.querySelector = function (s) { return doc.querySelectorAll(s)[0] || null; };

    function component(ev) {
        function C(el, opts) {
            var self = this;
            this._element = el;
            this._isTransitioning = false;
            this._config = Object.assign({ backdrop: true, keyboard: true, modal: true }, opts);
            el.addEventListener('cancel', function (e) {
                e.preventDefault();
                if (self._config.keyboard) { self.hide(); } else { el.bounced = (el.bounced || 0) + 1; }
            });
        }
        C.getOrCreateInstance = function (el, opts) { el.inst = el.inst || {}; return el.inst[ev] || (el.inst[ev] = new C(el, opts)); };
        C.getInstance = function (el) { return (el.inst && el.inst[ev]) || null; };
        C.prototype.show = async function () {
            var el = this._element, self = this;
            if (el.open || this._isTransitioning || el.fire('show.bs.' + ev).defaultPrevented) { return; }
            this._isTransitioning = true;
            el.open = true;
            el.modal = this._config.modal;
            layer.push(el);
            await wait(ANIMATION);
            self._isTransitioning = false;
            el.fire('shown.bs.' + ev);
        };
        C.prototype.hide = async function () {
            var el = this._element, self = this;
            if (!el.open || this._isTransitioning || el.fire('hide.bs.' + ev).defaultPrevented) { return; }
            this._isTransitioning = true;
            el.classList.add('hiding');
            await wait(ANIMATION);
            el.close();
            el.classList.remove('hiding');
            self._isTransitioning = false;
            el.fire('hidden.bs.' + ev);
        };
        C.prototype.dispose = function () { this._element.close(); this._element.inst[ev] = null; };
        return C;
    }

    var win = { document: doc, setTimeout: setTimeout, clearTimeout: clearTimeout, Event: Ev, CustomEvent: Ev,
        addEventListener: winT.add,
        getComputedStyle: function () { return { visibility: 'visible' }; },
        matchMedia: function () { return { matches: false }; },
        bootstrap: { Dialog: component('dialog'), Drawer: component('drawer'), Menu: component('menu') } };
    new Function('window', 'document', 'Event', 'CustomEvent', SOURCE)(win, doc, Ev, Ev);

    return {
        ui: win.pgUI, El: El, doc: doc,
        covered: function () { return doc.documentElement.classList.contains('pg-page-covered'); },
        click: function () { held = true; },
        // The keydown; not prevented, the browser asks the top dialog to
        // close: with a cancel event once, without one after that.
        escape: function (from, key) {
            var top = layer[layer.length - 1], ev = new Ev('keydown', { bubbles: true, cancelable: true }), ask;
            ev.key = key || 'Escape';
            (from || top || doc.body).dispatchEvent(ev);
            if (ev.defaultPrevented || !top || !top.modal) { return ev; }
            if (held) {
                held = false;
                ask = new Ev('cancel', { cancelable: true });
                top.dispatchEvent(ask);
                if (ask.defaultPrevented) { return ev; }
            }
            top.close();
            return ev;
        },
        // The phone's Back once its refusal is spent: no keydown, no cancel.
        back: function () { var top = layer[layer.length - 1]; if (top) { top.close(); } }
    };
}

function wait(ms) { return new Promise(function (r) { setTimeout(r, ms); }); }
function count(el, type) { return el.log.filter(function (x) { return x === type; }).length; }

(async function () {
    var out = {}, p, a, b;

    // A window that only its buttons close.
    p = load(); a = new p.El('DIALOG');
    p.ui.dialog.show(a, { backdrop: 'static', keyboard: false });
    await wait(60);
    p.escape(); p.escape(); p.escape();
    await wait(60);
    out.fixed = [a.open, a.bounced];

    // A window whose hide a screen refuses to ask about unsaved changes.
    p = load(); a = new p.El('DIALOG');
    a.addEventListener('hide.bs.dialog', function (e) { e.preventDefault(); });
    p.ui.dialog.show(a);
    await wait(60);
    p.escape(); p.escape();
    await wait(60);
    out.refused = [a.open, count(a, 'hide.bs.dialog')];

    // Twice while it opens: it closes once open, the ordinary way.
    p = load(); a = new p.El('DIALOG');
    p.ui.dialog.show(a);
    p.escape(); p.escape();
    await wait(120);
    out.opening = [a.open, count(a, 'hide.bs.dialog'), count(a, 'hidden.bs.dialog'), p.covered()];

    // The top one of two, and only it.
    p = load(); a = new p.El('DIALOG'); b = new p.El('DIALOG');
    p.ui.drawer.show(a); await wait(40); p.ui.dialog.show(b); await wait(40);
    p.escape();
    await wait(60);
    out.top = [a.open, b.open, p.covered()];

    // Left alone: another key, a key a screen used, a search field with
    // words in it, a dialog Bootstrap does not know, no dialog.
    p = load(); a = new p.El('DIALOG');
    p.ui.dialog.show(a); await wait(40);
    out.otherKey = p.escape(null, 'a').defaultPrevented;
    p = load(); a = new p.El('DIALOG'); b = new p.El('INPUT'); b.type = 'search'; b.value = 'x'; b.inside = a;
    p.ui.dialog.show(a); await wait(40);
    out.search = p.escape(b).defaultPrevented;
    b.value = '';
    out.emptySearch = p.escape(b).defaultPrevented;
    p = load();
    out.none = p.escape().defaultPrevented;

    // Closed by the browser alone: the screen hears hidden, once.
    p = load(); a = new p.El('DIALOG');
    p.ui.dialog.show(a); await wait(40);
    p.back(); await wait(60);
    out.native = [a.open, count(a, 'hidden.bs.dialog'), p.covered(), p.ui.covered()];
    p.ui.dialog.show(a); await wait(40);
    out.again = [a.open, p.covered()];
    p.ui.dialog.hide(a); await wait(60);
    out.ordinary = [count(a, 'hidden.bs.dialog'), p.covered()];

    // The same while it opens: after shown, so Bootstrap is done with it.
    p = load(); a = new p.El('DIALOG');
    p.ui.drawer.show(a); await wait(2);
    p.back(); await wait(80);
    out.nativeOpening = [a.log.filter(function (x) { return /bs\.drawer$/.test(x); }).join(' '), p.covered()];

    // Disposed while open: the page is free, nobody is told.
    p = load(); a = new p.El('DIALOG');
    p.ui.dialog.show(a); await wait(40);
    p.ui.dialog.dispose(a);
    a.isConnected = false;
    await wait(20);
    out.disposed = [p.covered(), count(a, 'hidden.bs.dialog')];

    // Cancel in the computer's file chooser: the event of a file input
    // bubbles to the window it stands in. Its own listeners hear it, the
    // window does not, however deep the input stands and however often.
    out.chooser = {};
    for (var kind of ['dialog', 'drawer']) {
        for (var deep of [false, true]) {
            p = load(); a = new p.El('DIALOG'); b = new p.El('INPUT'); b.type = 'file'; b.heard = 0;
            b.parentElement = a;
            if (deep) { b.parentElement = new p.El('DIV'); b.parentElement.parentElement = a; }
            b.addEventListener('cancel', function () { this.heard++; });
            p.ui[kind].show(a); await wait(40);
            b.dispatchEvent(new Ev('cancel', { bubbles: true }));
            b.dispatchEvent(new Ev('cancel', { bubbles: true }));
            await wait(60);
            out.chooser[kind + (deep ? ' deep' : '')] = [a.open, b.heard, count(a, 'hide.bs.' + kind)];
            p.escape(); await wait(60);
            out.chooser[kind + (deep ? ' deep' : '')].push(a.open);
        }
    }

    // The browser's own request to the window still closes it.
    p = load(); a = new p.El('DIALOG');
    p.ui.dialog.show(a); await wait(40);
    a.dispatchEvent(new Ev('cancel', { cancelable: true })); await wait(60);
    out.ownCancel = [a.open, count(a, 'hidden.bs.dialog')];

    // A file input that stands in no window: the page hears it.
    p = load(); b = new p.El('INPUT'); a = 0;
    p.doc.addEventListener('cancel', function () { a++; });
    b.dispatchEvent(new Ev('cancel', { bubbles: true }));
    out.pageCancel = a;

    // A window beside the page, and one that said show and never opened.
    p = load(); a = new p.El('DIALOG');
    p.ui.dialog.show(a, { modal: false }); await wait(40);
    out.beside = p.covered();
    p = load(); a = new p.El('DIALOG');
    a.fire('show.bs.dialog'); await wait(10);
    out.neverOpened = p.covered();

    console.log(JSON.stringify(out));
})();
JS;
}

function pg_ui_dialog_escape_test_result()
{
	$r = pg_ui_dialog_escape_test_run();

	if ($r === null) {
		pg_assert_true(true, 'node is not installed');

		return null;
	}

	pg_assert_true(!isset($r['error']), 'harness ran: ' . (isset($r['error']) ? $r['error'] : ''));

	return isset($r['error']) ? null : $r;
}

function test_pg_ui_dialog_escape_never_closes_unasked()
{
	$r = pg_ui_dialog_escape_test_result();

	if ($r === null) {
		return;
	}

	pg_assert_same(array(true, 3), $r['fixed'], 'a window only its buttons close stays open however often Escape is pressed');
	pg_assert_same(array(true, 2), $r['refused'], 'a window that asks about unsaved changes asks each time');
	pg_assert_same(array(false, 1, 1, false), $r['opening'], 'Escape while it opens closes it once open, with its events');
	pg_assert_same(array(true, false, true), $r['top'], 'Escape closes the top window only; the page stays covered');
	pg_assert_same(false, $r['otherKey'], 'another key is left alone');
	pg_assert_same(false, $r['search'], 'a search field with words in it keeps its Escape');
	pg_assert_same(true, $r['emptySearch'], 'an empty one closes the window');
	pg_assert_same(false, $r['none'], 'no window, nothing taken');
}

function test_pg_ui_dialog_closed_by_the_browser_is_told()
{
	$r = pg_ui_dialog_escape_test_result();

	if ($r === null) {
		return;
	}

	pg_assert_same(array(false, 1, false, 0), $r['native'], 'a window the browser closed gives its hidden event once and frees the page');
	pg_assert_same(array(true, true), $r['again'], 'it opens again and covers the page');
	pg_assert_same(array(2, false), $r['ordinary'], 'an ordinary close gives hidden once, Bootstrap\'s own');
	pg_assert_same(array('show.bs.drawer shown.bs.drawer hidden.bs.drawer', false), $r['nativeOpening'], 'closed while it opened: hidden comes after shown');
	pg_assert_same(array(false, 0), $r['disposed'], 'a window disposed while open frees the page and gives no event');
}

function test_pg_ui_file_chooser_cancel_leaves_the_window_open()
{
	$r = pg_ui_dialog_escape_test_result();

	if ($r === null) {
		return;
	}

	foreach (array('dialog', 'dialog deep', 'drawer', 'drawer deep') as $case) {
		pg_assert_same(array(true, 2, 0, false), $r['chooser'][$case], $case . ': Cancel in the file chooser reaches the input, never the window; Escape still closes it');
	}

	pg_assert_same(array(false, 1), $r['ownCancel'], 'a cancel sent to the window itself closes it');
	pg_assert_same(1, $r['pageCancel'], 'a file input outside a window keeps its event');
}

function test_pg_ui_only_a_window_over_the_page_covers_it()
{
	$r = pg_ui_dialog_escape_test_result();

	if ($r === null) {
		return;
	}

	pg_assert_same(false, $r['beside'], 'a window that leaves the page in use does not stop it');
	pg_assert_same(false, $r['neverOpened'], 'a window that said show and did not open does not either');
}
