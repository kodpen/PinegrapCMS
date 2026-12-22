<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests Page Design Studio worked with the keys alone: the focus kept over a
 * redraw of the Options panel and the Overview (_sdFocusHold()), Enter in a
 * field of the right panel (_sdEnterCommits()), the keys on an Overview row,
 * the windows and menus that take the focus and give it back (_sdWinKeep(),
 * showCtxMenu()), "?" opening one window (_sdHelpKey()), the focus rings and
 * the buttons that park a side panel. The functions run under Node; skipped
 * where there is no Node.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once __DIR__ . '/designer_overview_move_test.php';

function designer_keyboard_focus_css()
{
	return str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/css/style_designer.css'));
}

// A page small enough for the focus: E() makes an element that takes and
// loses the focus, document knows which one has it.
function designer_keyboard_focus_stubs()
{
	return <<<'JS'
function out(v) { console.log(JSON.stringify(v)); }
var body = { tagName: 'BODY', name: 'body', isConnected: true };
var document = { activeElement: body, body: body, getElementById: function () { return null; }, querySelectorAll: function () { return []; }, querySelector: function () { return null; } };
function E(name, more) {
    var el = { name: name, tagName: 'BUTTON', tabIndex: 0, isConnected: true, style: {}, on: {}, kids: [], classList: { contains: function () { return false; } },
        focus: function () { if (this.isConnected) document.activeElement = this; },
        blur: function () { if (document.activeElement === this) document.activeElement = body; },
        click: function () { this.clicked = (this.clicked || 0) + 1; },
        remove: function () { this.isConnected = false; this.kids.concat([this]).forEach(function (k) { k.isConnected = false; k.blur(); }); },
        contains: function (x) { return x === this || this.kids.indexOf(x) !== -1; },
        querySelectorAll: function () { return this.kids; }, querySelector: function () { return null; },
        closest: function () { return null; }, getClientRects: function () { return this.isConnected ? [1] : []; },
        addEventListener: function (t, f) { this.on[t] = f; } };
    for (var k in more || {}) el[k] = more[k];
    return el;
}
function K(key, target, more) {
    var e = { key: key, target: target, defaultPrevented: false, stopped: false,
        preventDefault: function () { this.defaultPrevented = true; }, stopPropagation: function () { this.stopped = true; } };
    for (var k in more || {}) e[k] = more[k];
    return e;
}
function at() { return document.activeElement.name; }
JS;
}

// A redraw takes the focused control away: after a key its new copy has the
// focus, after a pointer nothing is moved, and a control that took the focus
// meanwhile keeps it.
function test_designer_keyboard_focus_stays_over_a_redraw()
{
	$got = designer_overview_move_run('style_designer.src.js', array('_sdFocusHold'), designer_keyboard_focus_stubs() . <<<'JS'

var _sdFocusByKey = true, _sdFocusTab = 0;
function _sdFocusStep() {}
function run(byKey, meanwhile) {
    _sdFocusByKey = byKey;
    var old = E('old'), copy = E('copy'), root = E('panel', { kids: [old] });
    old.focus();
    _sdFocusHold(root, function (el) { return el.name; }, function (kept) { return kept === 'old' ? copy : null; });
    old.remove();
    if (meanwhile) E('other').focus();
    return Promise.resolve().then(function () {}).then(at);
}
(async function () { out([await run(true), await run(false), await run(true, true)]); })();
JS
	);

	if ($got === null) {
		return;
	}

	pg_assert_same(array('copy', 'body', 'other'), $got[0], 'after a key, after a pointer, with the focus taken meanwhile');

	$js = designer_overview_move_js('style_designer.src.js');
	pg_assert_contains('_sdFocusHold(panel, _sdPropsFocusTake, _sdPropsFocusFind);', designer_overview_move_fn($js, 'renderProperties'), 'the Options panel holds it');
}

// Enter in a text field writes the value and stays in the field; a button, a
// switch and a key the field answered itself are left alone.
function test_designer_keyboard_focus_enter_commits_a_text_field()
{
	$got = designer_overview_move_run('style_designer.src.js', array('_sdEnterCommits'), designer_keyboard_focus_stubs() . <<<'JS'

function press(tag, type, done) {
    var left = 0, el = E('field', { tagName: tag, type: type });
    var blur = el.blur;
    el.blur = function () { left++; blur.call(el); };
    el.focus();
    var e = K('Enter', el, { defaultPrevented: !!done });
    _sdEnterCommits(e);
    return [left, at(), e.stopped];
}
out(press('INPUT', 'text'));
out(press('INPUT', 'text', true));
out(press('INPUT', 'checkbox'));
out(press('DIV', ''));
out(press('BUTTON', 'button'));
JS
	);

	if ($got === null) {
		return;
	}

	pg_assert_same(array(1, 'field', true), $got[0], 'a text field commits and keeps the focus');

	foreach (array(1 => 'an answered key', 2 => 'a switch', 3 => 'a section head', 4 => 'a button') as $i => $what) {
		pg_assert_same(array(0, 'field', false), $got[$i], $what . ' is left alone');
	}
}

// Enter and Space select the row the focus is on; the selected row leaves
// them to the page.
function test_designer_keyboard_focus_enter_selects_an_overview_row()
{
	$got = designer_overview_move_run('style_designer.src.js', array('_sdTreeRowKeydown'), designer_keyboard_focus_stubs() . <<<'JS'

var went = [], selectedNode = { id: 1 }, other = { id: 2 }, _sdTreeCut = null;
function _sdTreeRowGo(li) { went.push(li._sdNode.id); }
function _sdTreeRowKey() { return ''; }
[['Enter', other], [' ', other], ['Enter', selectedNode]].forEach(function (p) {
    var e = K(p[0], E('row', { tagName: 'LI', _sdNode: p[1] }));
    _sdTreeRowKeydown(e);
    went.push(e.defaultPrevented);
});
out(went);
JS
	);

	if ($got === null) {
		return;
	}

	pg_assert_same(array(2, true, 2, true, false), $got[0], 'an unselected row is selected, the selected one is not');

	$tree = designer_overview_move_fn(designer_overview_move_js('style_designer.src.js'), 'renderTree');
	$hold = strpos($tree, '_sdFocusHold(list,');
	pg_assert_true($hold !== false && $hold < strpos($tree, "list.innerHTML = ''"), 'the Overview holds it before its rows go');
}

// A window keeps Tab in itself and gives the focus back.
function test_designer_keyboard_focus_windows_keep_and_return_it()
{
	$got = designer_overview_move_run('style_designer.src.js', array('_sdFocusSeen', '_sdWinKeep'), designer_keyboard_focus_stubs() . <<<'JS'

var _sdFocusStops = '*', treeAsked = 0;
function _sdTreeFocusSel() { treeAsked++; }
var opener = E('opener'), a = E('a'), b = E('b'), win = E('win', { kids: [a, b] });
opener.focus();
var back = _sdWinKeep(win);
b.focus(); win.on.keydown(K('Tab', b)); var seen = [at()];
win.on.keydown(K('Tab', a, { shiftKey: true })); seen.push(at());
back(); seen.push(at());
a.focus(); opener.isConnected = false; back(); seen.push(treeAsked);
out(seen);
JS
	);

	if ($got === null) {
		return;
	}

	pg_assert_same(array('a', 'b', 'opener', 1), $got[0], 'round forward, round back, returned, and the Overview when the opener is gone');

	$js = designer_overview_move_js('style_designer.src.js');

	foreach (array('openNotesPopup', 'openCommandPalette', 'openSnapshotsPanel') as $name) {
		pg_assert_contains('_sdWinKeep(', designer_overview_move_fn($js, $name), $name . '() keeps the focus');
	}

	pg_assert_contains('K._sdWinKeep(', designer_overview_move_js('style_designer_findreplace.js'), 'Find & Replace keeps the focus');
	pg_assert_true(strpos(designer_overview_move_fn($js, 'openNotesPopup'), 'setTimeout(') === false, 'the note takes the focus at once, or a key right after N acts on the element');
}

// The keys of an open menu.
function test_designer_keyboard_focus_menu_keys()
{
	$got = designer_overview_move_run('style_designer.src.js', array('_sdCtxMenuEnd', '_sdCtxMenuKey'), designer_keyboard_focus_stubs() . <<<'JS'

var a = E('a', { tagName: 'DIV' }), b = E('b', { tagName: 'DIV' }), back = 0;
var menu = E('menu', { kids: [a, b], _sdBack: function () { back++; } });
function key(k, more) { var e = K(k, document.activeElement, more); _sdCtxMenuKey.call(menu, e); return e; }
a.focus();
var seen = [];
['ArrowDown', 'ArrowDown', 'ArrowUp', 'Home', 'End'].forEach(function (k) { key(k); seen.push(at()); });
seen.push(key('Delete').stopped);
key('Enter'); seen.push(b.clicked);
key('Escape'); seen.push(back, menu.isConnected);
out(seen);
JS
	);

	if ($got === null) {
		return;
	}

	pg_assert_same(array('b', 'a', 'b', 'a', 'b', true, 1, 1, false), $got[0], 'arrows, Home, End, Delete kept from the page, Enter, Escape');

	$open = designer_overview_move_fn(designer_overview_move_js('style_designer.src.js'), 'showCtxMenu');
	pg_assert_contains("menu.setAttribute('role', 'menu')", $open, 'a menu by role');
	pg_assert_contains("el.setAttribute('role', 'menuitem')", $open, 'entries by role');
	pg_assert_contains('_sdWinKeep(menu, true)', $open, 'the focus goes in and comes back');
}

// "?" opens the studio's Help and is taken from the panel's own list of
// shortcuts; typed in a text it is a letter.
function test_designer_keyboard_focus_help_key_opens_one_window()
{
	$got = designer_overview_move_run('style_designer.src.js', array('_sdHelpKey'), designer_keyboard_focus_stubs() . <<<'JS'

var opened = 0;
function openShortcutsModal() { opened++; }
function press(k, el, more) { opened = 0; var e = K(k, E('t', el), more); _sdHelpKey(e); return [opened, e.defaultPrevented]; }
out([press('?', {}), press('F1', {}), press('?', { tagName: 'INPUT' }), press('?', { isContentEditable: true }), press('?', {}, { ctrlKey: true }), press('a', {})]);
JS
	);

	if ($got === null) {
		return;
	}

	$no = array(0, false);
	pg_assert_same(array(array(1, true), array(1, true), $no, $no, $no, $no), $got[0], '?, F1, in a field, in a text, with Ctrl, another key');

	$js = designer_overview_move_js('style_designer.src.js');
	pg_assert_contains("document.addEventListener('keydown', _sdHelpKey, true);", $js, 'heard before the panel\'s own "?"');
	pg_assert_contains('_sdHelpKey(e)', designer_overview_move_fn($js, '_sdShortcutKeydown'), 'from the canvas too');
}

// --sd-focus-ring is a whole shadow: used as a colour the rule is dropped
// and no ring is drawn.
function test_designer_keyboard_focus_ring_is_never_a_colour()
{
	$text = designer_keyboard_focus_css();

	foreach (glob(PG_FUNCTIONS_DIR . '/assets/js/style_designer*.js') as $file) {
		$text .= (substr($file, -7) === '.min.js') ? '' : file_get_contents($file);
	}

	preg_match_all('/[^;{}]*[a-z0-9)] +var\(--sd-focus-ring\)/', $text, $bad);
	pg_assert_same(array(), $bad[0], 'no colour made of the ring');

	foreach (array('.sd-search-box:focus-within', '.sd-move-search:focus-within', '.sd-help-row:focus-visible', '.sd-tree-ctx-item:focus-visible') as $rule) {
		pg_assert_contains($rule, $text, $rule . ' is drawn');
	}
}

// The button that parks a side panel is a button, and a parked panel's
// controls are out of the Tab order.
function test_designer_keyboard_focus_dock_toggle()
{
	$js = designer_overview_move_js('style_designer.src.js');
	$fn = designer_overview_move_fn($js, '_sdAddDockToggle');

	pg_assert_contains("var tog = document.createElement('button');", $fn, 'a button');
	pg_assert_contains('.sd-dock-toggle:focus-visible', designer_keyboard_focus_css(), 'with a ring');
	pg_assert_contains('_sdDockRailFocus(side)', $fn, 'the strip\'s button takes the focus');
	pg_assert_contains("setAttribute('aria-label'", designer_overview_move_fn($js, '_sdDockSyncToggle'), 'with a name');
	pg_assert_true((bool) preg_match('/\.sd-body\.sd-dock-left  > \.sd-panel-left,\n\.sd-body\.sd-dock-right > \.sd-panel-right \{[^}]*visibility: hidden;/', designer_keyboard_focus_css()), 'a parked panel is hidden');
}
