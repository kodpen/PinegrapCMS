<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests the Page Design Studio's shortcuts with Shift, with Caps Lock and on
 * keyboards of another script, pressed on the canvas (_sdShortcutKeydown())
 * and in the editor around it (initKeyboard()): both handlers run under Node
 * with the editor's actions recorded. Skipped where there is no Node.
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

// Runs both key handlers of the editor. A press is press(where, key, more):
// what was asked for, '-' when the key was left to the browser.
function designer_shortcut_letter_run($script)
{
	return designer_overview_move_run('style_designer.src.js', array(
		'_sdKeyLetter', '_sdIsSaveKey', '_sdKeyTyped', '_sdCtrlKey', '_sdCtrlShortcut', '_sdOutlineKey', '_sdMoveKey', '_sdSimKey',
		'_sdSimOffered', '_sdLinesKey', '_sdAiKey', '_sdAltMoveKey', '_sdShortcutKeydown', 'initKeyboard',
	), <<<'JS'
var log = [], docs = [], wins = [];
function did(name) { return function () { log.push(name); }; }
function control(name) { return { click: did(name) }; }
var document = {
    addEventListener: function (t, f, c) { if (!c) docs.push(f); },
    getElementById: function (id) { return id === 'sd-vb-outline' ? control('outline') : (id === 'sd-rcol-tab-assistant' ? {} : null); },
    querySelector: function (q) { return q === '[data-bs-target="#styleSettingsModal"]' ? control('settings') : null; }
};
var window = { addEventListener: function (t, f) { wins.push(f); }, _sdExitDesigner: did('exit') };
var canvasDoc = { name: 'canvas' };
var _collab = { mayEdit: true }, _sdProto = { open: false }, _sdLines = { on: false }, _sdClipStamp = '', canvasZoom = 1, highlighted = false;
var tree = { type: 'root', props: {} }, node = { type: 'semantic', props: {} };
var selectedNode = node, selectedNodes = [node], clipboardNodes = [node];
var undo = did('undo'), redo = did('redo'), openCommandPalette = did('palette'), openPreview = did('preview'), _pgPagesOpen = did('pages');
var openFindReplaceModal = did('find'), _collabOpenNote = did('note'), _sdSaveShortcut = did('save'), _sdReadOnlyNudge = did('nudge');
var onDuplicate = did('duplicate'), _sdClipCopy = did('copy'), _sdPasteNodes = did('paste'), _sdMoveOpen = did('move'), _sdSimOpen = did('similar');
var _sdAiToggleTab = did('assistant'), _sdLinesShow = did('lines');
function _sdHelpKey() { return false; }
function _sdTextInnerKey() { return false; }
function _sdIsContentLevel() { return false; }
function _sdGuidesOff() { return false; }
function _sdPartUrls() { return {}; }
function _sdHasTextSelection() { return highlighted; }
function hasLockedAncestor() { return false; }
function setCanvasZoom() { log.push('zoom'); }
initKeyboard();
function press(where, key, m) {
    m = m || {};
    log = [];
    var e = { key: key, code: m.code || '', ctrlKey: !!m.ctrl, metaKey: !!m.meta, altKey: !!m.alt, shiftKey: !!m.shift, defaultPrevented: false, stopped: false,
        preventDefault: function () { this.defaultPrevented = true; }, stopPropagation: function () { this.stopped = true; },
        target: { tagName: m.tag || 'BODY', isContentEditable: !!m.writing, ownerDocument: where === 'canvas' ? canvasDoc : document,
            closest: function (q) { return m.inside && q.split(', ').indexOf(m.inside) !== -1 ? {} : null; } } };
    if (where === 'canvas') _sdShortcutKeydown(e);
    else {
        docs.forEach(function (f) { f(e); });
        if (!e.stopped) wins.forEach(function (f) { f(e); });
    }
    return log.join('+') || (e.defaultPrevented ? 'taken' : '-');
}
// The same presses on the canvas and in the editor, one line each.
function both(list) {
    ['canvas', 'editor'].forEach(function (w) {
        console.log(JSON.stringify(list.map(function (p) { return press(w, p[0], p[1]); })));
    });
}

JS
	. $script);
}

function designer_shortcut_letter_check($want, $script, $why)
{
	$got = designer_shortcut_letter_run($script);

	if ($got === null) {
		return;
	}

	pg_assert_same(array($want, $want), $got, $why . ' (the canvas, then the editor around it)');
}

// Shift and Ctrl with Z is a redo, whichever case the browser reports.
function test_designer_shortcut_letter_shift_redoes()
{
	designer_shortcut_letter_check(array('redo', 'redo', 'redo', 'redo'), <<<'JS'
both([['Z', { ctrl: 1, shift: 1 }], ['z', { ctrl: 1, shift: 1 }], ['Z', { meta: 1, shift: 1 }], ['y', { ctrl: 1 }]]);
JS
	, 'Ctrl+Shift+Z, the same with Caps Lock, Cmd+Shift+Z and Ctrl+Y redo');
}

// Caps Lock turns the letter over and changes nothing else.
function test_designer_shortcut_letter_caps_lock()
{
	designer_shortcut_letter_check(
		array('undo', 'redo', 'duplicate', 'copy', 'paste', 'pages', 'find', 'assistant', 'move', 'similar', 'note', 'outline'),
		<<<'JS'
both([['Z', { ctrl: 1 }], ['Y', { ctrl: 1 }], ['D', { ctrl: 1 }], ['C', { ctrl: 1 }], ['V', { ctrl: 1 }], ['P', { ctrl: 1 }], ['F', { ctrl: 1 }],
    ['J', { ctrl: 1 }], ['M'], ['S'], ['N'], ['O']]);
JS
		, 'with Caps Lock on each shortcut does what it does without'
	);

	// The editor's own Ctrl+G is a listener of its own (designer_exit_target_test.php).
	$got = designer_shortcut_letter_run("console.log(JSON.stringify(press('canvas', 'G', { ctrl: 1 })));");

	if ($got !== null) {
		pg_assert_same(array('exit'), $got, 'Ctrl+G on the canvas');
	}
}

// What the menus and the Help window show works from both places.
function test_designer_shortcut_letter_from_both_places()
{
	designer_shortcut_letter_check(
		array('undo', 'duplicate', 'copy', 'paste', 'find', 'settings', 'pages', 'palette', 'preview', 'assistant', 'note', 'move', 'similar', 'outline', 'lines'),
		<<<'JS'
both([['z', { ctrl: 1 }], ['d', { ctrl: 1 }], ['c', { ctrl: 1 }], ['v', { ctrl: 1 }], ['f', { ctrl: 1 }], [',', { ctrl: 1 }], ['p', { ctrl: 1 }],
    ['P', { ctrl: 1, shift: 1 }], ['p', { ctrl: 1, alt: 1 }], ['j', { ctrl: 1 }], ['n'], ['m'], ['s'], ['o'], ['G', { shift: 1 }]]);
JS
		, 'each shortcut runs once'
	);
}

// The letter is the one the keyboard types; only a keyboard without Latin
// letters is read by the key's place.
function test_designer_shortcut_letter_other_keyboards()
{
	designer_shortcut_letter_check(
		array('undo', 'redo', 'duplicate', 'move', 'undo', 'undo', '-', '-', '-'),
		<<<'JS'
both([['я', { ctrl: 1, code: 'KeyZ' }], ['Я', { ctrl: 1, shift: 1, code: 'KeyZ' }], ['В', { ctrl: 1, code: 'KeyD' }], ['ь', { code: 'KeyM' }], ['ζ', { ctrl: 1, code: 'KeyZ' }],
    ['z', { ctrl: 1, code: 'KeyN' }], ['j', { ctrl: 1, shift: 1, code: 'KeyZ' }], ['ü', { ctrl: 1, code: 'KeyG' }], ['ç', { ctrl: 1, code: 'KeyC' }]]);
JS
		, 'Cyrillic and Greek by place, Turkish F by its letters, its ü and ç no shortcut'
	);
}

// Typed text, AltGr and the browser's own keys are left alone.
function test_designer_shortcut_letter_left_to_the_browser()
{
	designer_shortcut_letter_check(
		array('-', '-', '-', '-', '-', '-', '-', '-', '-', '-', '-'),
		<<<'JS'
var list = [];
['z', 'Z', 'd', 'c', 'v', 'f'].forEach(function (k) { list.push([k, { ctrl: 1, writing: 1 }]); });
list.push(['O', { tag: 'INPUT' }], ['D', { ctrl: 1, tag: 'TEXTAREA' }], ['z', { ctrl: 1, alt: 1 }], ['C', { ctrl: 1, shift: 1 }], ['V', { ctrl: 1, shift: 1 }]);
both(list);
JS
		, 'a text being written, a field, Ctrl+Alt and Ctrl+Shift+C / V'
	);
}

// Nothing to act on, highlighted text, view mode, a window over the editor.
function test_designer_shortcut_letter_when_not()
{
	designer_shortcut_letter_check(array('-', '-', 'nudge', 'nudge'), <<<'JS'
['canvas', 'editor'].forEach(function (w) {
    var out = [];
    selectedNode = null; selectedNodes = [];
    out.push(press(w, 'd', { ctrl: 1 }));
    selectedNode = node; selectedNodes = [node];
    highlighted = true;
    out.push(press(w, 'c', { ctrl: 1 }));
    highlighted = false;
    _collab.mayEdit = false;
    out.push(press(w, 'Z', { ctrl: 1 }), press(w, 'D', { ctrl: 1 }));
    _collab.mayEdit = true;
    console.log(JSON.stringify(out));
});
JS
	, 'nothing selected, text highlighted, view mode');

	$got = designer_shortcut_letter_run(<<<'JS'
var out = [press('editor', 'f', { ctrl: 1, inside: 'dialog' }), press('editor', 'o', { inside: 'dialog' }), press('editor', 'f', { ctrl: 1, inside: '.cm-editor' }), press('editor', 'd', { ctrl: 1, inside: '.cm-editor' })];
_sdProto.open = true;
out.push(press('editor', 'f', { ctrl: 1 }), press('editor', 'o'));
console.log(JSON.stringify(out));
JS
	);

	if ($got !== null) {
		pg_assert_same(array(array('-', '-', '-', '-', '-', '-')), $got, 'a window, the code editor and the Prototype view keep Ctrl+F and O');
	}
}

// No handler compares the raw key with a letter again.
function test_designer_shortcut_letter_is_read_in_one_place()
{
	$js = designer_overview_move_js('style_designer.src.js');

	preg_match_all('/^.*(?:\.key(?:\s*\|\|\s*\'\')?\)?(?:\.toLowerCase\(\))?\s*[!=]==?\s*\'[A-Za-z]\').*$/m', $js, $raw);
	pg_assert_same(array(), $raw[0], 'a shortcut asks _sdKeyLetter()');
}
