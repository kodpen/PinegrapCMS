<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a note's document head: My Notes' note card (workspace.js
 * drawHead()) and a channel note's Edit window (workspace_channel_notes.js
 * edit()) draw pgDocHead.build() (assets/js/pg_doc_head.js); the note's
 * menu put in the head's groups (PGWsNotePage.headMenu(), run in Node,
 * skipped where Node cannot run); Undo and Redo leaving the rows of tools;
 * the head's script on the Workspace screens.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');

function workspace_note_head_test_source($path)
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $path);
}

// The source of one function of a script, from its line to the next
// function at the same indent.
function workspace_note_head_test_function($source, $signature)
{
	$at = strpos($source, $signature);

	if ($at === false) {
		return '';
	}

	preg_match('#^( *)#', substr($source, strrpos(substr($source, 0, $at), "\n") + 1), $indent);
	$next = strpos($source, "\n" . $indent[1] . 'function ', $at + strlen($signature));

	return substr($source, $at, ($next === false) ? strlen($source) : $next - $at);
}

// Runs $body against the note page script in Node; null when Node cannot run.
function workspace_note_head_test_node($body)
{
	if (!function_exists('exec')) {
		return null;
	}

	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return null;
	}

	$script = "var window = {};\n" . workspace_note_head_test_source('assets/js/workspace_note_page.js') . "\n"
		. "var P = window.PGWsNotePage.pure;\n"
		. 'console.log(JSON.stringify((function () {' . $body . '}())));';

	$file = @tempnam(sys_get_temp_dir(), 'pghead');

	if ($file === false) {
		return null;
	}

	file_put_contents($file, $script);
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	pg_assert_same(0, $code, 'the Node script runs: ' . implode("\n", array_slice($out, 0, 8)));

	return json_decode(implode("\n", $out), true);
}

// The note's menu in the head's groups: known rows by key with the note's
// own words, the rest in order, the header, the lines and Open left out.
function test_workspace_note_head_menu_groups_the_rows()
{
	$result = workspace_note_head_test_node('
		var f = function () {};
		var menu = P.headMenu([
			{ header: "My note" },
			{ icon: "bi-box-arrow-in-right", label: "Open the note", key: "self", action: f },
			{ icon: "bi-pin-angle", label: "Pin", action: f },
			"-",
			{ icon: "bi-link-45deg", label: "Copy the link", key: "copyLink", action: f },
			{ icon: "bi-folder-symlink", label: "Move", action: f },
			{ icon: "bi-printer", label: "Print", key: "print", action: f },
			{ icon: "bi-trash", label: "Delete", danger: true, key: "delete", action: f },
			{ icon: "bi-x", label: "No action" }
		], { label: "Earlier versions", count: 3, onClick: f });
		var empty = P.headMenu([{ header: "x" }, "-"], null);
		var keys = Object.keys(menu).sort();

		return {
			keys: keys,
			own: menu.own.map(function (row) { return row.label; }),
			link: menu.copyLink.label,
			linkIcon: menu.copyLink.icon,
			danger: !!menu["delete"].danger,
			versions: menu.versions.count,
			empty: Object.keys(empty)
		};
	');

	if ($result === null) {
		return;
	}

	pg_assert_same(array('copyLink', 'delete', 'own', 'print', 'versions'), $result['keys'], 'the known rows by key');
	pg_assert_same(array('Pin', 'Move'), $result['own'], 'the note\'s own rows in their order; Open and a row with no action left out');
	pg_assert_same('Copy the link', $result['link'], 'a known row keeps the note\'s words');
	pg_assert_same('bi-link-45deg', $result['linkIcon']);
	pg_assert_true($result['danger'], 'Delete stays rose');
	pg_assert_same(3, $result['versions'], 'Versions with its count');
	pg_assert_same(array(), $result['empty'], 'nothing to show, no row');
}

// My Notes' note: the head is the document head; Undo and Redo left the
// row of tools; the meta line and its classes are gone.
function test_workspace_note_head_my_notes()
{
	$main = workspace_note_head_test_source('assets/js/workspace.js');
	$draw = workspace_note_head_test_function($main, 'function drawHead() {');
	$tools = workspace_note_head_test_function($main, 'function toolbar() {');

	pg_assert_contains('window.pgDocHead.build(options)', $draw, 'drawHead() builds the document head');
	pg_assert_contains("kind: { icon: 'bi-journal-text', tone: 'amber' }", $draw, 'the amber note tile');
	pg_assert_contains('options.rename = function (name)', $draw, 'renamed in place');
	pg_assert_contains('title.value = name;', $draw, 'a rename sets the title on the sheet');
	pg_assert_contains('options.undo = {', $draw, 'Undo and Redo in the head');
	pg_assert_contains('window.PGWsNotePage.headMenu(noteMenu(note)', $draw, 'the head\'s menu is the note\'s');
	pg_assert_contains("backButton.classList.add('lg:d-none')", $draw, 'Back only below 1024 px');
	pg_assert_false(strpos($tools, "['undo', 'redo']") !== false, 'the row of tools has no Undo and Redo');
	pg_assert_contains('field.rich.watch(headUndo);', $main, 'the head follows the box\'s history');
	pg_assert_contains("headNode = el('div', 'ws-nb-doc-head');", $main);
	pg_assert_false(strpos($main, "'ws-nb-meta'") !== false, 'no meta line of its own');

	foreach (array("key: 'copyLink'", "key: 'export'", "key: 'print'", "key: 'self'") as $key) {
		pg_assert_contains($key, workspace_note_head_test_function($main, 'function noteMenu(note) {'), 'noteMenu() marks ' . $key);
	}
}

// A channel note's Edit window: the head with Save and Close, no foot;
// Close asks while unsaved.
function test_workspace_note_head_channel_edit()
{
	$channel = workspace_note_head_test_source('assets/js/workspace_channel_notes.js');
	$edit = workspace_note_head_test_function($channel, 'function edit(kit, hooks, card) {');
	$write = workspace_note_head_test_function($channel, 'function write(kit, hooks) {');

	pg_assert_contains('window.pgDocHead.build({', $edit, 'Edit draws the document head');
	pg_assert_contains('main: { label: kit.t(\'save\'), gate: true', $edit, 'Save as the main button, dim until a change');
	pg_assert_contains('close: {', $edit, 'Close in the head');
	pg_assert_contains('headWindow(kit, head)', $edit, 'a window with no foot');
	pg_assert_false(strpos($edit, 'win.footer') !== false, 'no foot');
	pg_assert_contains("pgUI.dialog.on(win.node, 'hide'", $edit, 'closing is watched');
	pg_assert_contains("kit.ask(kit.t('cn_close_unsaved'), kit.t('cn_close_discard'), true)", $edit, 'unsaved: the confirm dialog asks');
	pg_assert_contains('note.labels, true);', $edit, 'its writing box leaves Undo and Redo to the head');

	$words = workspace_note_head_test_source('includes/workspace/notes.php');

	pg_assert_contains("'cn_close_unsaved'", $words);
	pg_assert_contains("'cn_close_discard'", $words);
}

// The channel's Write a note window (Insert › "Document"): the same head
// as Edit, its name in place of the Title field, the split button in the
// head and no foot; without the head's script today's framed window.
function test_workspace_note_head_channel_write()
{
	$channel = workspace_note_head_test_source('assets/js/workspace_channel_notes.js');
	$write = workspace_note_head_test_function($channel, 'function write(kit, hooks) {');
	$split = workspace_note_head_test_function($channel, 'function sendButton(kit, hooks, below) {');

	pg_assert_contains('window.pgDocHead.build({', $write, 'Write a note draws the document head');
	pg_assert_contains("kind: { icon: 'bi-journal-text', tone: 'amber'", $write, 'the amber note tile');
	pg_assert_contains("name: kit.t('notes_untitled')", $write, 'named "Untitled note" until renamed');
	pg_assert_contains('nameMax: 200', $write, 'the name stops at the title\'s limit');
	pg_assert_contains('main: { node: button.node }', $write, 'the split button stands in the head as it is');
	pg_assert_contains('win = headWindow(kit, head);', $write, 'a window with no foot');
	pg_assert_contains("writingBox(kit, hooks, win.body, null, '', {}, true);", $write, 'no Title field; Undo and Redo leave the row for the head');
	pg_assert_contains("kit.ask(kit.t(headed ? 'cn_close_unsaved' : 'window_close_unsaved'), kit.t(headed ? 'cn_close_discard' : 'window_close_discard'), true)", $write, 'the Edit window\'s closing words');
	pg_assert_contains("windowNode(kit, kit.t('cn_write'), 'bi-journal-plus');", $write, 'without the head: today\'s framed window');
	pg_assert_contains("below ? place.bottom + 6 : place.top - 6", $split, 'the arrow\'s menu opens below it in the head, above it in a foot');
	pg_assert_contains("cn_save_note", $split, 'the main part reads "Save as a note"');
}

// The head's script and words are printed on the Workspace screens, before
// the bundle, never on a record's screen (its drawer loads on demand).
function test_workspace_note_head_script_on_the_screens()
{
	$screen = workspace_note_head_test_source('includes/workspace/screen.php');
	$assets = workspace_note_head_test_function($screen, 'function ws_screen_assets(');
	$record = workspace_note_head_test_function($screen, 'function ws_record_drawer_parts(');
	$head = strpos($assets, 'pg_doc_head_includes()');

	pg_assert_true($head !== false, 'the head is printed');
	pg_assert_true($head < strpos($assets, "pg_js_bundle_tags('assets/js/workspace.min.js');"), 'before the bundle');
	pg_assert_contains('ws_screen_config($viewer, \'record\')', $record, 'a record\'s drawer has its own read');
	pg_assert_same(false, strpos($record, 'pg_doc_head'), 'which carries no head');
}

// My Notes' head renamed a note past the title's 200 characters: the head
// and the title on the sheet showed the whole name, the server kept 200 and
// the rest was gone after the next visit. The head's field stops where the
// title's does.
function test_workspace_note_head_my_notes_rename_keeps_the_title_limit()
{
	$draw = workspace_note_head_test_function(workspace_note_head_test_source('assets/js/workspace.js'), 'function drawHead() {');

	pg_assert_contains('title.maxLength = 200;', $draw, 'the title on the sheet stops at 200');
	pg_assert_contains('nameMax: title.maxLength,', $draw, 'the head\'s name field takes the title\'s limit');
}

// Pin in the head's "⋯" pinned the note, but the head's menu was built once
// and still said "Pin": pressed again, it took the pin off. The head is drawn
// again once the pin has changed, so its row says "Unpin".
function test_workspace_note_head_pin_redraws_the_head()
{
	$pin = workspace_note_head_test_function(workspace_note_head_test_source('assets/js/workspace.js'), 'function pin(note) {');

	pg_assert_contains('current.pinned = !note.pinned;', $pin);
	pg_assert_contains('drawHead();', $pin, 'the head\'s menu follows the pin');
}

// Lock in the head's "⋯" locked the open note and ended its shares, but the
// head kept "Lock", Share's channel and the shares line: only the list was
// read again. The open note is read again too, its head drawn with it.
function test_workspace_note_head_lock_reads_the_open_note_again()
{
	$main = workspace_note_head_test_source('assets/js/workspace.js');
	$ctx = workspace_note_head_test_function($main, 'function lockCtx() {');
	$refresh = workspace_note_head_test_function($main, 'function refresh(note) {');

	pg_assert_contains('refresh(current);', $ctx, 'a lock or unlock reads the open note again');
	pg_assert_contains("'locked'", $refresh, 'the open note takes its lock from the server');
	pg_assert_contains('drawHead();', $refresh, 'and draws its head again');
	pg_assert_contains("error.code === 'note_locked'", $refresh, 'locked behind a closed lock, the head still learns it');
}

// A channel note's Edit window closed while its Save ran: the save had
// cleared the unsaved mark, so Close did not ask, and a save that then
// failed (a conflict, no connection) lost the words with the window. Close
// now waits for the running save and asks if it did not keep them.
function test_workspace_note_head_channel_edit_close_waits_for_the_save()
{
	$edit = workspace_note_head_test_function(workspace_note_head_test_source('assets/js/workspace_channel_notes.js'), 'function edit(kit, hooks, card) {');

	pg_assert_contains("sending = kit.api('ws_note_save', {", $edit, 'the running save is kept');
	pg_assert_contains('sending.then(function () { pgUI.dialog.hide(win.node); });', $edit, 'Close waits for it, then tries again');
	pg_assert_true(substr_count($edit, 'sending = null;') >= 2, 'the save is let go on success and on failure');
}
