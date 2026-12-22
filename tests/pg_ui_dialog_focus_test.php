<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Focus going into a Bootstrap 6 dialog or drawer once it is shown
 * (assets/js/pg_ui.js): Bootstrap opens it with showModal() while it is
 * still hidden, which leaves focus on <body> behind the inert page. A modal
 * one without focus inside gets it: its [autofocus] element, else its first
 * field, else the dialog itself; never a button; the dialog itself on a
 * touch screen. Run under Node against a small fake document.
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
function pg_ui_dialog_focus_test_run()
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

	$file = @tempnam(sys_get_temp_dir(), 'pguifocus');

	if ($file === false) {
		return $result = null;
	}

	$script = 'var SOURCE = require("fs").readFileSync(' . json_encode(dirname(__DIR__) . '/pinegrap/assets/js/pg_ui.js') . ', "utf8");' . "\n"
		. pg_ui_dialog_focus_test_harness();
	file_put_contents($file, $script);
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);
	$text = implode("\n", $out);
	$json = json_decode($text, true);

	return $result = ($code === 0 && is_array($json)) ? $json : array('error' => $text);
}

function pg_ui_dialog_focus_test_harness()
{
	return <<<'JS'
var FOCUSABLE = { BUTTON: 1, INPUT: 1, SELECT: 1, TEXTAREA: 1, A: 1 };

// One page per scenario: `bootstrap` is the window.bootstrap it has, `touch`
// whether the screen is touch only.
function page(bootstrap, touch) {
    var doc = { activeElement: null, listeners: {} };
    function El(tag, attrs) {
        this.tagName = tag.toUpperCase(); this.children = []; this.parentNode = null; this.attributes = {};
        this.disabled = false; this.open = false; this.modal = false; this.hidden = false; this.id = ''; this.type = '';
        this.tabIndex = FOCUSABLE[this.tagName] ? 0 : -1;
        var self = this;
        this.classList = { contains: function () { return false; } };
        for (var k in (attrs || {})) {
            if (k === 'id' || k === 'type' || k === 'disabled' || k === 'hidden') { self[k] = attrs[k]; } else { self.setAttribute(k, attrs[k]); }
        }
    }
    El.prototype.setAttribute = function (k, v) { this.attributes[k] = String(v); if (k === 'tabindex') { this.tabIndex = +v; } };
    El.prototype.getAttribute = function (k) { return k in this.attributes ? this.attributes[k] : null; };
    El.prototype.hasAttribute = function (k) { return k in this.attributes; };
    El.prototype.add = function (c) { c.parentNode = this; this.children.push(c); return c; };
    El.prototype.contains = function (n) { for (; n; n = n.parentNode) { if (n === this) { return true; } } return false; };
    El.prototype.closest = function (sel) {
        for (var n = this; n; n = n.parentNode) {
            if (sel === '[inert]' && n.hasAttribute('inert')) { return n; }
            if (sel === '.menu' && n.className === 'menu') { return n; }
        }
        return null;
    };
    El.prototype.matches = function (sel) {
        if (sel === ':modal') { return this.tagName === 'DIALOG' && this.open && this.modal; }
        return false;
    };
    El.prototype.getClientRects = function () { for (var n = this; n; n = n.parentNode) { if (n.hidden) { return []; } } return [{}]; };
    // A closed <details>' content keeps its boxes in Chromium (its slot is
    // content-visibility: hidden) but cannot take focus.
    El.prototype.checkVisibility = function () { for (var n = this.parentNode; n; n = n.parentNode) { if (n.shut) { return false; } } return true; };
    El.prototype.querySelectorAll = function (sel) {
        var found = [], auto = sel === '[autofocus]';
        (function walk(n) {
            n.children.forEach(function (c) {
                var field = (c.tagName === 'INPUT' && c.type !== 'hidden') || c.tagName === 'SELECT' || c.tagName === 'TEXTAREA';
                if (auto ? c.hasAttribute('autofocus') : field) { found.push(c); }
                walk(c);
            });
        })(this);
        return found;
    };
    El.prototype.querySelector = function (sel) {
        return this.children.filter(function (c) { return sel === '[data-bs-toggle="menu"]' && c.attributes['data-bs-toggle'] === 'menu'; })[0] || null;
    };
    El.prototype.focus = function (opts) { doc.activeElement = this; this.focusOptions = opts || null; };
    doc.createElement = function (tag) { return new El(tag); };
    doc.body = new El('body');
    doc.activeElement = doc.body;
    doc.addEventListener = function (t, f) { (doc.listeners[t] = doc.listeners[t] || []).push(f); };
    doc.fire = function (t, target) { (doc.listeners[t] || []).slice().forEach(function (f) { f({ type: t, target: target }); }); };
    var win = { document: doc, bootstrap: bootstrap,
        getComputedStyle: function () { return { visibility: 'visible' }; },
        matchMedia: function (q) { return { matches: !!touch && q === '(hover: none) and (pointer: coarse)' }; } };
    new Function('window', 'document', SOURCE)(win, doc);
    return { doc: doc, el: function (tag, attrs) { return new El(tag, attrs); } };
}

var six = { Dialog: function () {} }, five = { Modal: function () {} };
function dialog(p, kids, modal) {
    var d = p.doc.body.add(p.el('dialog'));
    d.open = true;
    d.modal = modal !== false;
    kids.forEach(function (k) { d.add(k); });
    return d;
}
function focused(p) { var a = p.doc.activeElement; return a ? (a.id || a.tagName) : null; }
var out = {};

// The first field, past a button, a hidden input, a disabled one, an
// undrawn one and one in an inert part.
var p = page(six);
var inert = p.el('div', { inert: '' });
inert.add(p.el('input', { id: 'inert' }));
var undrawn = p.el('div', { hidden: true });
undrawn.add(p.el('input', { id: 'undrawn' }));
var body = p.el('div');
[p.el('button', { id: 'close' }), p.el('input', { id: 'store', type: 'hidden' }), p.el('input', { id: 'off', disabled: true }),
    p.el('input', { id: 'minus', tabindex: '-1' }), undrawn, inert, p.el('input', { id: 'name' }), p.el('select', { id: 'kind' })].forEach(function (k) { body.add(k); });
var d = dialog(p, [body]);
p.doc.fire('shown.bs.dialog', d);
out.firstField = [focused(p), !!(p.doc.activeElement.focusOptions && p.doc.activeElement.focusOptions.preventScroll)];

// A field inside a closed <details> is passed over: it has boxes but
// cannot take focus, which left focus on <body>.
p = page(six);
var folded = p.el('details');
folded.shut = true;
folded.add(p.el('input', { id: 'folded' }));
d = dialog(p, [p.el('button', { id: 'close' }), folded, p.el('input', { id: 'name' })]);
p.doc.fire('shown.bs.drawer', d);
out.closedDetails = focused(p);

// [autofocus] comes before the first field.
p = page(six);
d = dialog(p, [p.el('input', { id: 'name' }), p.el('textarea', { id: 'note', autofocus: '' })]);
p.doc.fire('shown.bs.dialog', d);
out.autofocus = focused(p);

// A first field that opens a calendar on focus (a drawn date or time box,
// or a site-format date field): the dialog itself, so the calendar does not
// open over the dialog as it is shown.
p = page(six);
var dateBox = p.el('input', { id: 'datebox' });
dateBox.className = 'form-control pg-date-box';
d = dialog(p, [p.el('input', { id: 'store', type: 'hidden' }), dateBox, p.el('input', { id: 'from' })]);
d.id = 'pickup';
p.doc.fire('shown.bs.dialog', d);
out.calendarBox = focused(p);
p = page(six);
d = dialog(p, [p.el('input', { id: 'day', 'data-pg-date': '' }), p.el('input', { id: 'name' })]);
d.id = 'holiday';
p.doc.fire('shown.bs.drawer', d);
out.calendarField = focused(p);
p = page(six);
d = dialog(p, [p.el('input', { id: 'day', 'data-pg-date': '' }), p.el('input', { id: 'name', autofocus: '' })]);
p.doc.fire('shown.bs.dialog', d);
out.calendarAutofocus = focused(p);

// A drawer.
p = page(six);
d = dialog(p, [p.el('button', { id: 'close' }), p.el('textarea', { id: 'note' })]);
p.doc.fire('shown.bs.drawer', d);
out.drawer = focused(p);

// No field: the dialog itself, never its buttons.
p = page(six);
d = dialog(p, [p.el('button', { id: 'close' }), p.el('button', { id: 'yes' })]);
d.id = 'confirm';
p.doc.fire('shown.bs.dialog', d);
out.noField = [focused(p), d.getAttribute('tabindex')];

// Focus a screen's own code already put inside stays.
p = page(six);
var own = p.el('button', { id: 'own' });
d = dialog(p, [p.el('input', { id: 'name' }), own]);
p.doc.activeElement = own;
p.doc.fire('shown.bs.dialog', d);
out.ownFocus = focused(p);

// A non-modal one is left alone: the page behind it is not inert.
p = page(six);
d = dialog(p, [p.el('input', { id: 'name' })], false);
p.doc.fire('shown.bs.drawer', d);
out.nonModal = focused(p);

// A touch screen: the dialog itself, no on-screen keyboard over it.
p = page(six, true);
d = dialog(p, [p.el('input', { id: 'name' })]);
d.id = 'dlg';
p.doc.fire('shown.bs.dialog', d);
out.touch = focused(p);

// Opened from a menu's item: the menu is shut when the dialog closes, so
// its button takes the focus; focus a screen set itself stays; a dialog
// opened from a plain button is the browser's own to give back.
function fromMenu(own) {
    var p = page(six), wrap = p.doc.body.add(p.el('div'));
    Object.defineProperty(wrap, 'parentElement', { value: p.doc.body });
    wrap.add(p.el('button', { id: 'more', 'data-bs-toggle': 'menu' }));
    var menu = wrap.add(p.el('ul')), item = menu.add(p.el('button', { id: 'item' }));
    menu.className = 'menu';
    menu.parentElement = wrap;
    var d = dialog(p, [p.el('button', { id: 'yes' })]);
    p.doc.activeElement = item;
    p.doc.fire('show.bs.dialog', d);
    menu.hidden = true;
    p.doc.activeElement = own ? p.doc.body.add(p.el('input', { id: 'own' })) : p.doc.body;
    p.doc.fire('hidden.bs.dialog', d);
    return focused(p);
}
out.fromMenu = [fromMenu(false), fromMenu(true)];

// Bootstrap 5 moves focus itself.
p = page(five);
d = dialog(p, [p.el('input', { id: 'name' })]);
p.doc.fire('shown.bs.dialog', d);
out.five = focused(p);

console.log(JSON.stringify(out));
JS;
}

function test_pg_ui_focus_goes_into_a_shown_dialog()
{
	$r = pg_ui_dialog_focus_test_run();

	if ($r === null) {
		pg_assert_true(true, 'node is not installed');

		return;
	}

	pg_assert_same(null, isset($r['error']) ? $r['error'] : null, 'the harness runs');
	pg_assert_same(array('name', true), $r['firstField'], 'the first drawn, enabled field in the tab order takes focus, without scrolling');
	pg_assert_same('note', $r['autofocus'], 'an [autofocus] element comes first');
	pg_assert_same('name', isset($r['closedDetails']) ? $r['closedDetails'] : null, 'a field in a closed details is passed over');
	pg_assert_same('note', $r['drawer'], 'a drawer gets focus too');
	pg_assert_same(array('confirm', '-1'), $r['noField'], 'with no field the dialog itself takes focus, never a button');
	pg_assert_same('own', $r['ownFocus'], 'focus already inside the dialog stays');
	pg_assert_same('BODY', $r['nonModal'], 'a non-modal dialog is left alone');
	pg_assert_same('dlg', $r['touch'], 'on a touch screen the dialog itself takes focus');
	pg_assert_same('BODY', $r['five'], 'under Bootstrap 5 nothing is moved');
	pg_assert_same('pickup', isset($r['calendarBox']) ? $r['calendarBox'] : null, 'a first field that opens a calendar leaves focus on the dialog');
	pg_assert_same('holiday', isset($r['calendarField']) ? $r['calendarField'] : null, 'a site-format date field too');
	pg_assert_same('name', isset($r['calendarAutofocus']) ? $r['calendarAutofocus'] : null, 'an [autofocus] element still comes first');
}

function test_pg_ui_focus_returns_to_the_menu_that_opened_the_dialog()
{
	$r = pg_ui_dialog_focus_test_run();

	if ($r === null) {
		pg_assert_true(true, 'node is not installed');

		return;
	}

	pg_assert_same(array('more', 'own'), isset($r['fromMenu']) ? $r['fromMenu'] : (isset($r['error']) ? $r['error'] : null), 'the menu\'s button takes the focus, unless a screen put it elsewhere');
}
