<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A Bootstrap 6 dialog or drawer asked to hide while it is still showing
 * (assets/js/pg_ui.js): Bootstrap's hide() returns at once while the show
 * animation runs and its promise resolves, so the dialog stayed open while
 * the caller went on as if it had closed. pgUI.hide() waits for the show to
 * end, hides then and settles once the dialog is closed. Run under Node
 * against a stand-in that keeps Bootstrap 6's DialogBase rules: show and
 * hide refused while a transition runs, a hide event a screen can prevent,
 * close() at the end of the animation, events bubbling to the document.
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
function pg_ui_dialog_hide_while_showing_test_run()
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

	$file = @tempnam(sys_get_temp_dir(), 'pguihide');

	if ($file === false) {
		return $result = null;
	}

	$script = 'var SOURCE = require("fs").readFileSync(' . json_encode(dirname(__DIR__) . '/pinegrap/assets/js/pg_ui.js') . ', "utf8");' . "\n"
		. pg_ui_dialog_hide_while_showing_test_harness();
	file_put_contents($file, $script);
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);
	$text = implode("\n", $out);
	$json = json_decode($text, true);

	return $result = ($code === 0 && is_array($json)) ? $json : array('error' => $text);
}

function pg_ui_dialog_hide_while_showing_test_harness()
{
	return <<<'JS'
var ANIMATION = 30;

function page() {
    var doc = { listeners: {}, all: [] };
    function El(tag) {
        var self = this;
        this.tagName = tag.toUpperCase();
        this.open = false;
        this.className = '';
        this.listeners = {};
        this.parentNode = null;
        this.log = [];
        this.classList = {
            add: function (c) { if (!self.classList.contains(c)) { self.className = (self.className + ' ' + c).trim(); } },
            remove: function (c) { self.className = self.className.split(/\s+/).filter(function (x) { return x !== c; }).join(' '); },
            contains: function (c) { return self.className.split(/\s+/).indexOf(c) !== -1; },
            toggle: function (c, on) { if (on) { self.classList.add(c); } else { self.classList.remove(c); } }
        };
        doc.all.push(this);
    }
    El.prototype.addEventListener = function (t, f) { (this.listeners[t] = this.listeners[t] || []).push(f); };
    El.prototype.removeEventListener = function (t, f) { this.listeners[t] = (this.listeners[t] || []).filter(function (x) { return x !== f; }); };
    // A bubbling, cancelable event: the element's listeners, then the document's.
    El.prototype.trigger = function (type) {
        var self = this, ev = { type: type, target: this, defaultPrevented: false, preventDefault: function () { ev.defaultPrevented = true; } };
        this.log.push(type);
        (this.listeners[type] || []).slice().forEach(function (f) { f.call(self, ev); });
        (doc.listeners[type] || []).slice().forEach(function (f) { f(ev); });
        return ev;
    };
    El.prototype.closest = function () { return null; };
    El.prototype.querySelector = function () { return null; };
    El.prototype.matches = function () { return false; };
    El.prototype.getAttribute = function () { return null; };
    doc.createElement = function (tag) { return new El(tag); };
    doc.body = new El('body');
    doc.addEventListener = function (t, f) { (doc.listeners[t] = doc.listeners[t] || []).push(f); };
    doc.querySelectorAll = function () { return []; };
    doc.querySelector = function () { return null; };
    return doc;
}

// Bootstrap 6's DialogBase as far as showing and hiding go.
function component(ev) {
    function C(el) { this._element = el; this._isTransitioning = false; }
    C.getOrCreateInstance = function (el) { el.inst = el.inst || {}; return el.inst[ev] || (el.inst[ev] = new C(el)); };
    C.getInstance = function (el) { return (el.inst && el.inst[ev]) || null; };
    C.prototype.show = async function () {
        var el = this._element, self = this;
        if (el.open || this._isTransitioning) { return; }
        if (el.trigger('show.bs.' + ev).defaultPrevented) { return; }
        this._isTransitioning = true;
        el.open = true;
        await new Promise(function (r) { setTimeout(r, ANIMATION); });
        self._isTransitioning = false;
        el.trigger('shown.bs.' + ev);
    };
    C.prototype.hide = async function () {
        var el = this._element, self = this;
        if (!el.open || this._isTransitioning) { return; }
        if (el.trigger('hide.bs.' + ev).defaultPrevented) { return; }
        this._isTransitioning = true;
        el.classList.add('hiding');
        await new Promise(function (r) { setTimeout(r, ANIMATION); });
        el.open = false;
        el.classList.remove('hiding');
        self._isTransitioning = false;
        el.trigger('hidden.bs.' + ev);
    };
    C.prototype.toggle = function () { return this._element.open ? this.hide() : this.show(); };
    return C;
}

function load() {
    var doc = page();
    var win = { document: doc, setTimeout: setTimeout, clearTimeout: clearTimeout,
        getComputedStyle: function () { return { visibility: 'visible' }; },
        matchMedia: function () { return { matches: false }; },
        bootstrap: { Dialog: component('dialog'), Drawer: component('drawer'), Menu: component('menu') } };
    new Function('window', 'document', SOURCE)(win, doc);
    return win;
}

function wait(ms) { return new Promise(function (r) { setTimeout(r, ms); }); }

function state(el) {
    return { open: el.open, hiding: el.classList.contains('hiding'), hidden: el.log.filter(function (t) { return t.indexOf('hidden.') === 0; }).length };
}

async function main() {
    var out = {};
    var w = load(), ui = w.pgUI, doc = w.document;

    // Hide asked while the show animation runs: closed once settled.
    var a = doc.createElement('dialog');
    a.className = 'dialog';
    ui.dialog.show(a);
    await wait(5);
    await ui.dialog.hide(a);
    out.during_show = state(a);
    await wait(ANIMATION * 3);
    out.during_show_later = state(a);

    // Hide of a shown dialog: as before.
    var b = doc.createElement('dialog');
    b.className = 'dialog';
    await ui.dialog.show(b);
    await ui.dialog.hide(b);
    out.after_shown = state(b);

    // A screen's hide handler keeps it open: the promise still settles, no
    // second try.
    var c = doc.createElement('dialog');
    c.className = 'dialog';
    var tries = 0;
    c.addEventListener('hide.bs.dialog', function (e) { tries += 1; e.preventDefault(); });
    await ui.dialog.show(c);
    await ui.dialog.hide(c);
    await wait(ANIMATION * 3);
    out.prevented = { open: c.open, tries: tries };

    // A screen's show handler keeps it closed: a hide asked after it settles
    // at once.
    var d = doc.createElement('dialog');
    d.className = 'dialog';
    d.addEventListener('show.bs.dialog', function (e) { e.preventDefault(); });
    await ui.dialog.show(d);
    var t0 = Date.now();
    await ui.dialog.hide(d);
    out.show_prevented = { open: d.open, quick: Date.now() - t0 < ANIMATION };

    // Toggle while showing: it closes.
    var e = doc.createElement('dialog');
    e.className = 'dialog';
    ui.dialog.show(e);
    await wait(5);
    await ui.dialog.toggle(e);
    out.toggle_during_show = state(e);

    // A drawer behaves the same.
    var f = doc.createElement('dialog');
    f.className = 'drawer';
    ui.drawer.show(f);
    await wait(5);
    await ui.drawer.hide(f);
    out.drawer_during_show = state(f);

    // Hide asked while it is already hiding: settles once closed.
    var g = doc.createElement('dialog');
    g.className = 'dialog';
    await ui.dialog.show(g);
    ui.dialog.hide(g);
    await wait(5);
    await ui.dialog.hide(g);
    out.during_hide = state(g);

    // Shown again after an early hide: the next show and hide work.
    ui.dialog.show(a);
    await wait(5);
    await ui.dialog.hide(a);
    await ui.dialog.show(a);
    out.reopened = state(a);
    await ui.dialog.hide(a);
    out.reclosed = state(a);

    console.log(JSON.stringify(out));
}
main().catch(function (e) { console.log('ERROR ' + (e && e.stack || e)); process.exit(1); });
JS;
}

function pg_ui_dialog_hide_while_showing_test_result()
{
	$r = pg_ui_dialog_hide_while_showing_test_run();

	// Without Node there is nothing to run; CI has it.
	if (is_array($r) && isset($r['error'])) {
		pg_assert_true(false, 'the scenarios ran: ' . $r['error']);
	}

	return $r;
}

function test_pg_ui_hide_asked_while_showing_closes_the_dialog()
{
	$r = pg_ui_dialog_hide_while_showing_test_result();
	if (!is_array($r) || isset($r['error'])) {
		return;
	}

	pg_assert_same(array('open' => false, 'hiding' => false, 'hidden' => 1), $r['during_show'], 'closed when the promise settles');
	pg_assert_same(array('open' => false, 'hiding' => false, 'hidden' => 1), $r['during_show_later'], 'and stays closed');
	pg_assert_same(array('open' => false, 'hiding' => false, 'hidden' => 1), $r['toggle_during_show'], 'toggle while showing closes it');
	pg_assert_same(array('open' => false, 'hiding' => false, 'hidden' => 1), $r['drawer_during_show'], 'a drawer too');
}

function test_pg_ui_hide_keeps_what_other_screens_see()
{
	$r = pg_ui_dialog_hide_while_showing_test_result();
	if (!is_array($r) || isset($r['error'])) {
		return;
	}

	pg_assert_same(array('open' => false, 'hiding' => false, 'hidden' => 1), $r['after_shown'], 'a shown dialog hides as before');
	pg_assert_same(array('open' => true, 'tries' => 1), $r['prevented'], 'a prevented hide is not tried again');
	pg_assert_same(array('open' => false, 'quick' => true), $r['show_prevented'], 'a prevented show leaves nothing to wait for');
	pg_assert_same(array('open' => false, 'hiding' => false, 'hidden' => 1), $r['during_hide'], 'a second hide settles once closed');
	pg_assert_same(array('open' => true, 'hiding' => false, 'hidden' => 2), $r['reopened'], 'shown again after an early hide');
	pg_assert_same(array('open' => false, 'hiding' => false, 'hidden' => 3), $r['reclosed']);
}
