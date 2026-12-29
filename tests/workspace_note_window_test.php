<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the note window of My Notes and of a channel: the frame of a
 * table cell chosen with the mouse, the share rows of a locked note shut
 * with the reason, a refused share told in its own window, which stays
 * open, and the Link tool beside the other inserts.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/workspace_note_head_test.php');

// Runs $script in Node and answers the JSON it prints; null without Node.
function workspace_note_window_test_node($script)
{
	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return null;
	}

	$file = tempnam(sys_get_temp_dir(), 'pgnotewin');
	file_put_contents($file, $script);
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	unlink($file);
	pg_assert_same(0, $code, 'the Node script runs: ' . implode("\n", array_slice($out, 0, 8)));

	return json_decode(implode("\n", $out), true);
}

// How strong a selector is, as [classes, types]; the pseudo-class :not()
// counts as what it holds. Enough for the selectors compared here.
function workspace_note_window_test_weight($selector)
{
	$inner = preg_replace('/:not\(([^,)]*)[^)]*\)/', '$1', $selector);

	return array(
		preg_match_all('/\.[\w-]+|\[[^\]]+\]|:[\w-]+/', $inner),
		preg_match_all('/(?:^|[\s>])[a-z][a-z0-9]*/', $inner),
	);
}

// A click leaves no ring in the Workspace (:focus without :focus-visible
// clears box-shadow); the chosen cell's frame is a box-shadow, so its rule
// must be the stronger one, for a header cell and for a body cell.
function test_workspace_note_window_mouse_chosen_cell_is_framed()
{
	$css = workspace_note_head_test_source('assets/css/backend.src.css');
	$cleared = 'body.workspace *:focus:not(:focus-visible)';
	$frame = '.ws-table-window .office-sheet [data-column].office-selected';

	pg_assert_contains($cleared . ',', $css, 'a click leaves no ring in the Workspace');
	pg_assert_true((bool) preg_match('/' . preg_quote($frame, '/') . '[^{}]*\{\s*box-shadow: inset 0 0 0 2px/', $css), 'the chosen cell has its frame');
	pg_assert_true(
		workspace_note_window_test_weight($frame) > workspace_note_window_test_weight($cleared),
		'the frame outranks the cleared shadow'
	);
}

// The share rows of a note's menu: as they are on an open note, shut with
// the server's sentence behind the lock, where a press tells it again and
// opens no window.
function test_workspace_note_window_share_rows_of_a_locked_note()
{
	$source = workspace_note_head_test_source('assets/js/workspace.js');
	$items = workspace_note_head_test_function($source, 'function shareItems(note)');

	pg_assert_true($items !== '', 'shareItems() is found');

	$answer = workspace_note_window_test_node("var said = [], ran = [];\n"
		. "function t(key) { return key; }\nfunction toast(text) { said.push(text); }\n"
		. "function sharePeople(note) { ran.push('people' + note.id); }\nfunction shareChannel(note) { ran.push('channel' + note.id); }\nfunction toChannel(note) { ran.push('new' + note.id); }\n"
		. "var window = { PGWsNoteLock: { behind: function (note) { return !!(note.locked || note.lock_group); } } };\n"
		. $items . "\n"
		. "var out = [{ id: 1 }, { id: 2, locked: true }, { id: 3, lock_group: true }].map(function (note) {\n"
		. "said = []; ran = []; var rows = shareItems(note); rows.forEach(function (row) { row.action(); });\n"
		. "return { shut: rows.map(function (row) { return row.shut; }), said: said, ran: ran }; });\n"
		. 'console.log(JSON.stringify(out));');

	if ($answer === null) {
		return;
	}

	$sentence = array('nlock_no_share', 'nlock_no_share', 'nlock_no_share');
	pg_assert_same(array('shut' => array('', '', ''), 'said' => array(), 'ran' => array('people1', 'channel1', 'new1')), $answer[0], 'an open note is shared');
	pg_assert_same(array('shut' => $sentence, 'said' => $sentence, 'ran' => array()), $answer[1], 'a locked note is not');
	pg_assert_same(array('shut' => $sentence, 'said' => $sentence, 'ran' => array()), $answer[2], 'nor one in a locked group');

	pg_assert_contains('shareItems(note)', workspace_note_head_test_function($source, 'function noteMenu(note)'), 'the note\'s menu has them');
	pg_assert_contains('shareItems(current)', workspace_note_head_test_function($source, 'function drawHead()'), 'and the head\'s Share');

	// The rows say what the server says.
	$sentence = "lang('A locked note cannot be shared. Unlock it first.')";
	pg_assert_contains("'nlock_no_share'      => " . $sentence, workspace_note_head_test_source('includes/workspace/note_lock_screen.php'), 'the screen\'s sentence');
	pg_assert_contains('return ' . $sentence, workspace_note_head_test_source('includes/workspace/note_lock.php'), 'is the server\'s');
}

// A shut row reaches the head's menu with its reason, and stays pressable.
function test_workspace_note_window_shut_row_in_the_head_menu()
{
	$row = workspace_note_head_test_node('
		var f = function () {};
		var menu = P.headMenu([{ icon: "bi-hash", label: "Share in a channel", shut: "Locked", action: f }, { icon: "bi-pin", label: "Pin", shut: "", action: f }], null);
		return menu.own.map(function (one) { return [one.shut || "", typeof one.onClick]; });
	');

	if ($row !== null) {
		pg_assert_same(array(array('Locked', 'function'), array('', 'function')), $row, 'headMenu() hands the reason on');
	}

	$head = workspace_note_head_test_source('assets/js/pg_doc_head.js');
	$item = workspace_note_head_test_function($head, 'function menuItem(row)');
	pg_assert_contains("item.setAttribute('aria-disabled', 'true')", $item, 'the row is dim and says so');
	pg_assert_contains('item.title = row.shut', $item, 'its hint is the reason');
	pg_assert_contains('moreButton.focus(', $item, 'a press gives the focus back');
}

// ask() with a run: the question stays open while it is sent, tells a
// refusal in itself and closes on success; without a run, or with nothing
// to send, a press closes it at once.
function test_workspace_note_window_refused_share_stays_open()
{
	$source = workspace_note_head_test_source('assets/js/workspace.js');
	$ask = workspace_note_head_test_function($source, 'function ask(message, okLabel, danger, details, options)');

	pg_assert_true($ask !== '', 'ask() is found');

	$answer = workspace_note_window_test_node(<<<'JS'
var log = [], corner = [], nodes = {}, listeners = {}, dialog = null, askUp = false, askQueue = [];
function node() {
	var on = {};
	return {
		attrs: {}, classes: {}, kids: [], textContent: '', disabled: false,
		classList: { add: function (c) { on[c] = true; }, remove: function (c) { delete on[c]; } },
		has: function (c) { return !!on[c]; },
		setAttribute: function (k, v) { this.attrs[k] = v; }, removeAttribute: function (k) { delete this.attrs[k]; },
		getAttribute: function (k) { return this.attrs[k] || null; },
		appendChild: function (kid) { this.kids.push(kid); return kid; }, focus: function () { log.push('focus'); },
		querySelector: function (s) { return nodes[s] || (nodes[s] = node()); }
	};
}
function el(tag, className) { var made = node(); if (/d-none/.test(className || '')) { made.classList.add('d-none'); } return made; }
function clear(box) { box.kids = []; return box; }
function t(key) { return key; }
function fail(error) { corner.push(error.message); }
function hasName() { return true; }
var document = { body: node() };
var pgUI = { dialog: {
	on: function (target, name, fn, how) { if (how) { (listeners[name] = listeners[name] || []).push(fn); } },
	get: function () { return { show: function () {} }; },
	hide: function () { log.push('hide'); ['hide', 'hidden'].forEach(function (name) { var all = listeners[name] || []; listeners[name] = []; all.forEach(function (fn) { fn(); }); }); }
} };
JS
		. "\n" . $ask . "\n" . <<<'JS'
var ok, box;
function open(options) { log = []; corner = []; listeners = {}; var said = { yes: null }; ask('q', 'ok', false, null, options).then(function (yes) { said.yes = yes; }); ok = nodes['[data-ws-ask-ok]']; box = nodes['[data-ws-ask-details]']; return said; }
function tick() { return new Promise(function (done) { setTimeout(done, 5); }); }
function told() { var last = box.kids[box.kids.length - 1]; return last ? [last.has('d-none'), last.textContent] : null; }
(async function () {
	var out = {}, said;
	said = open(); ok.onclick(); await tick(); out.plain = [log, said.yes, told()];
	said = open({ run: function () { return null; } }); ok.onclick(); await tick(); out.nothing = [log, said.yes];
	said = open({ run: function () { return Promise.reject(new Error('Locked')); } }); ok.onclick(); out.busy = [ok.disabled, ok.attrs['aria-busy'], log.slice()]; await tick(); out.refused = [log, said.yes, ok.disabled, told(), corner];
	said = open({ run: function () { return Promise.resolve(); } }); ok.onclick(); await tick(); out.sent = [log, said.yes, told()];
	var late; said = open({ run: function () { return new Promise(function (yes, no) { late = no; }); } }); ok.onclick(); pgUI.dialog.hide(); late(new Error('Late')); await tick(); out.left = [said.yes, corner, told()];
	open(); out.next = ok.disabled;
	console.log(JSON.stringify(out));
}());
JS
	);

	if ($answer === null) {
		return;
	}

	pg_assert_same(array(array('hide'), true, null), $answer['plain'], 'a plain question closes on its press');
	pg_assert_same(array(array('hide'), true), $answer['nothing'], 'nothing to send: it closes');
	pg_assert_same(array(true, 'true', array()), $answer['busy'], 'open and busy while it is sent');
	pg_assert_same(array(array('focus'), null, false, array(false, 'Locked'), array()), $answer['refused'], 'a refusal is told in the open window');
	pg_assert_same(array(array('hide'), true, array(true, '')), $answer['sent'], 'a share that went closes it');
	pg_assert_same(array(false, array('Late'), array(true, '')), $answer['left'], 'closed meanwhile: told in the corner');
	pg_assert_same(false, $answer['next'], 'the next question starts with an open button');

	foreach (array('sharePeople', 'shareChannel') as $name) {
		$share = workspace_note_head_test_function($source, 'function ' . $name . '(note)');
		pg_assert_contains('{ run: function () {', $share, $name . '() sends from its window');
		pg_assert_contains('sendShare(note, {', $share, $name . '() through sendShare()');
	}
}

// The Link tool stands beside the table in both notes' rows.
function test_workspace_note_window_link_tool()
{
	pg_assert_contains("var blocks = ['checklist', 'table', 'calc', 'link', 'codeblock'];", workspace_note_head_test_source('assets/js/workspace.js'), 'My Notes');
	pg_assert_contains("['table', 'link', 'codeblock']", workspace_note_head_test_source('assets/js/workspace_channel_notes.js'), 'a channel\'s note');
}

// The link tip's place: the caret's own box, else the letter or node beside
// it (an empty line), else the first line of the writing box.
function test_workspace_note_window_link_tip_place()
{
	$place = workspace_note_head_test_function(workspace_note_head_test_source('assets/js/workspace_editor.js'), 'function caretRect(surface, range)');

	pg_assert_true($place !== '', 'caretRect() is found');

	$answer = workspace_note_window_test_node("var asked = null, beside = { height: 20, top: 60 };\n"
		. "var document = { createRange: function () { var r = []; return { setStart: function (n, at) { r[0] = at; }, setEnd: function (n, at) { r[1] = at; asked = r; }, getBoundingClientRect: function () { return beside; } }; } };\n"
		. "var surface = { contains: function () { return true; }, getBoundingClientRect: function () { return { left: 10, width: 300, top: 40, bottom: 400 }; } };\n"
		. "function range(node, at, height) { return { startContainer: node, startOffset: at, getBoundingClientRect: function () { return { height: height, top: 5 }; } }; }\n"
		. $place . "\nvar text = { nodeType: 3, nodeValue: 'ab' }, box = { nodeType: 1, childNodes: [1, 2, 3] }, out = [];\n"
		. "function put(r) { asked = null; out.push([caretRect(surface, r).top, asked]); }\n"
		. "put(range(text, 1, 18)); put(range(text, 2, 0)); put(range(box, 1, 0)); put(range({ nodeType: 1, childNodes: [] }, 0, 0)); put(null); beside = { height: 0, top: 0 }; put(range(text, 0, 0));\n"
		. "out.push(caretRect(surface, null)); console.log(JSON.stringify(out));");

	if ($answer === null) {
		return;
	}

	pg_assert_same(array(5, null), $answer[0], 'the caret\'s own box');
	pg_assert_same(array(60, array(1, 2)), $answer[1], 'at the end of the words, the letter before');
	pg_assert_same(array(60, array(1, 2)), $answer[2], 'between nodes, the one after');
	pg_assert_same(array(40, null), $answer[3], 'an empty box, its first line');
	pg_assert_same(array(40, null), $answer[4], 'no caret, the same');
	pg_assert_same(array(40, array(0, 1)), $answer[5], 'nothing beside is drawn, the same');
	pg_assert_same(array('left' => 10, 'width' => 300, 'top' => 40, 'bottom' => 68), $answer[6], 'one line high');
}

// A locked note dragged into a shared group is not promised to its people.
function test_workspace_note_window_locked_note_into_a_shared_group()
{
	$place = workspace_note_head_test_function(workspace_note_head_test_source('assets/js/workspace_note_groups.js'), 'function placeNote(');

	pg_assert_contains("note.locked ? 'notes_group_into_shared_shut' : 'notes_group_into_shared'", $place, 'the question says who sees it');
}
