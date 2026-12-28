<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Artifact Canvas's hold on the keyboard over the screen it is
 * opened from: a button that switches off under the focus, a key pressed with
 * nothing focused, the fields that keep Ctrl+Z, the File Manager's and the
 * design home's own key handlers, and what the top bar gives up where its
 * row is too short (run under Node).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once __DIR__ . '/image_editor_side_panel_hunt_test.php';
require_once __DIR__ . '/helpers/source_reader.php';

// Undo at the last step switches its button off while it has the focus. The
// button still reads as the active element then: the stage takes the focus.
function test_image_editor_keys_behind_switched_off_button()
{
	$r = image_editor_side_panel_run(array(''), <<<'JS'
var e = editor(), out = {};
e.dialog = document.body.appendChild(new Node_('dialog')); e.undoBtn = e.dialog.appendChild(new Node_('button')); e.stage = e.dialog.appendChild(new Node_('main')); e.panel = e.dialog.appendChild(new Node_('aside'));
e.undoBtn.focus(); e.focusBack({ list: [] }, -1, null); out.on = document.activeElement.tagName;
e.undoBtn.disabled = true; e.focusBack({ list: [] }, -1, null); out.off = document.activeElement.tagName;
console.log(JSON.stringify(out));
JS
	);

	if ($r === null) {
		return;
	}

	pg_assert_same(array('on' => 'BUTTON', 'off' => 'MAIN'), $r);
}

// A key on the page body goes to the stage, or to the box in front of it; a
// window opened over the canvas keeps it, and one behind the canvas does not.
function test_image_editor_keys_behind_stray_key()
{
	$r = image_editor_side_panel_run(array(''), <<<'JS'
var e = editor(), open = [], boxes = [], got = [];
global.KeyboardEvent = function (type, init) { Object.assign(this, init); this.type = type; };
document.documentElement = new Node_('html');
document.querySelectorAll = function () { return open; };
Node_.prototype.dispatchEvent = function (ev) { got.push(this.tagName + ':' + (ev.ctrlKey ? 'Ctrl+' : '') + ev.key); return ev.key !== 'Delete'; };
Node_.prototype.getClientRects = function () { return this.hidden ? [] : [1]; };
Node_.prototype.querySelector = function () { return this.all().filter(function (n) { return n.tagName === 'BUTTON'; })[0] || null; };
e.dialog = document.body.appendChild(new Node_('dialog')); e.dialog.open = true; e.root = e.dialog.appendChild(new Node_('div')); e.stage = e.root.appendChild(new Node_('main'));
e.root.querySelectorAll = function () { return boxes; };
var behind = new Node_('dialog'), over = new Node_('dialog');
e.behind = [behind];
var press = function (target, key, ctrl) {
	var ev = { target: target, key: key, ctrlKey: !!ctrl, held: false, stopped: false, preventDefault: function () { this.held = true; }, stopImmediatePropagation: function () { this.stopped = true; } };
	got = []; document.activeElement = document.body; e.strayKey(ev);
	return [got.join(), document.activeElement.tagName, ev.stopped, ev.held];
};
var out = {};
open = [behind, e.dialog];
out.del = press(document.body, 'Delete'); out.undo = press(document.documentElement, 'z', true); out.own = press(e.stage, 'Delete');
var box = new Node_('div'); box.appendChild(new Node_('button')); boxes = [box];
out.box = press(document.body, 'Escape'); boxes = [];
open = [behind, e.dialog, over]; out.over = press(document.body, 'Delete');
open = [e.dialog]; e.finished = true; out.closed = press(document.body, 'Delete');
console.log(JSON.stringify(out));
JS
	);

	if ($r === null) {
		return;
	}

	pg_assert_same(array(
		'del' => array('MAIN:Delete', 'MAIN', true, true),
		'undo' => array('MAIN:Ctrl+z', 'MAIN', true, false),
		'own' => array('', 'BODY', false, false),
		'box' => array('BUTTON:Escape', 'BUTTON', true, false),
		'over' => array('', 'BODY', false, false),
		'closed' => array('', 'BODY', false, false)
	), $r);
}

// Ctrl+Z on a field no letters are typed into is the editor's; a text field
// keeps its own, and a list keeps its letters and arrows.
function test_image_editor_keys_behind_undo_from_a_field()
{
	$r = image_editor_side_panel_run(array(''), <<<'JS'
var e = editor(), out = {}, done = [];
Editor.keys = []; e.undo = function () { done.push('undo'); }; e.redo = function () { done.push('redo'); }; e.cropping = function () { return false; };
var press = function (tag, type, key, ctrl) {
	var n = new Node_(tag); n.type = type; done = [];
	e.zoomBy = function () { done.push('zoom'); };
	e.onKey({ target: n, key: key, ctrlKey: ctrl, preventDefault: function () {} });
	return done.join();
};
['color', 'range', 'checkbox', 'file', 'text', 'number', 'search'].forEach(function (type) { out[type] = [press('input', type, 'z', true), press('input', type, 'y', true), press('input', type, '+', false)]; });
out.select = [press('select', 'select-one', 'z', true), press('select', 'select-one', 'y', true), press('select', 'select-one', '+', false)];
out.textarea = [press('textarea', 'textarea', 'z', true), press('textarea', 'textarea', 'y', true), press('textarea', 'textarea', '+', false)];
console.log(JSON.stringify(out));
JS
	);

	if ($r === null) {
		return;
	}

	$ours = array('undo', 'redo', 'zoom');
	$its = array('', '', '');

	pg_assert_same(array(
		'color' => $ours, 'range' => $ours, 'checkbox' => $ours, 'file' => $ours,
		'text' => $its, 'number' => $its, 'search' => $its,
		'select' => array('undo', 'redo', ''), 'textarea' => $its
	), $r);
}

// The screens behind ask for any open <dialog>: the canvas has no class of
// Bootstrap's, so a selector naming one let Delete through.
function test_image_editor_keys_behind_screens_ask_for_any_dialog()
{
	$files = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/view_folders.php');
	$home = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/designer_home.js');

	pg_assert_contains("if (document.querySelector('dialog[open], .drawer[open]')) { return; }", $files, 'the shortcuts');
	pg_assert_contains("document.querySelector('dialog[open], .drawer[open], .office-slides-present", $files, 'Quick Look\'s Escape');
	pg_assert_true(strpos($files, "querySelector('.dialog[open]") === false, 'no handler of the File Manager names the class');
	pg_assert_contains("document.querySelector('dialog[open], .drawer[open]')", $home, 'the design home');

	// The designer's Help key listens on the way down, before the canvas.
	$designer = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	$help = substr($designer, (int) strpos($designer, 'function _sdHelpKey(e)'), 900);

	pg_assert_contains("if (document.querySelector('.pgie-dialog[open]')) return false;", $help, 'the designer\'s Help key');
}

// The bar gives up the size, then the state's words, then the words of the
// slot's buttons, and no more than it must.
function test_image_editor_keys_behind_bar_gives_up_in_order()
{
	$r = image_editor_side_panel_run(array(''), <<<'JS'
var e = editor(), out = {}, room = 0;
var top = new Node_('div'), ident = new Node_('div'), name = new Node_('span');
var has = function (c) { return top.classList.contains(c); };
// The name asks 190 px, the size 96, the state 180, its dot 20; the slot's words 200.
var left = function () { return room + (has('pgie-top--glyphs') ? 200 : 0) - (has('pgie-top--nosize') ? 0 : 96) - (has('pgie-top--nostate') ? 20 : 180); };
Object.defineProperty(name, 'scrollWidth', { get: function () { return 190; } });
Object.defineProperty(name, 'clientWidth', { get: function () { return Math.max(0, Math.min(190, left())); } });
Object.defineProperty(ident, 'clientWidth', { get: function () { return 100; } });
Object.defineProperty(ident, 'scrollWidth', { get: function () { return (left() < 0) ? 101 : 100; } });
top.querySelector = function () { return ident; }; e.head = { root: top }; e.nameEl = name;
[500, 366, 365, 270, 269, 110, 109, 10, 500].forEach(function (w, i) { room = w; e.fitHead(); out[i + ':' + w] = top.className.replace(/pgie-top--/g, ''); });
console.log(JSON.stringify(out));
JS
	);

	if ($r === null) {
		return;
	}

	pg_assert_same(array(
		'0:500' => '', '1:366' => '', '2:365' => 'nosize', '3:270' => 'nosize', '4:269' => 'nosize nostate', '5:110' => 'nosize nostate',
		'6:109' => 'nosize nostate glyphs', '7:10' => 'nosize nostate glyphs', '8:500' => ''
	), $r);
}
