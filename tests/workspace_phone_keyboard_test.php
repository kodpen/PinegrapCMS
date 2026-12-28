<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what stands above a phone's keyboard in the Workspace:
 * keyboardRoom() (assets/js/workspace.js, run under node) says what the
 * keyboard leaves to be seen, the stylesheet's rules for drawers, dialogs,
 * sheets, the board's column menu and the call card read it, and a floating
 * box with a field of its own stays open and moves above the keyboard.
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

function workspace_phone_keyboard_test_source($path)
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/' . $path);
}

// keyboardRoom() over the cases ([view, whole, tablet, touch]); null when
// node is missing.
function workspace_phone_keyboard_test_rooms($cases)
{
	$source = workspace_phone_keyboard_test_source('js/workspace.js');

	pg_assert_true(preg_match('/^    function toastHidden\(view, whole\) \{.*?^    \}$/ms', $source, $hidden) === 1, 'toastHidden() is found');
	pg_assert_true(preg_match('/^    function keyboardRoom\(view, whole, tablet, touch\) \{.*?^    \}$/ms', $source, $room) === 1, 'keyboardRoom() is found');

	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);
	$file = ($code === 0) ? @tempnam(sys_get_temp_dir(), 'pgwskeyboard') : false;

	if ($file === false) {
		return null;
	}

	file_put_contents($file, $hidden[0] . "\n" . $room[0] . "\n" . 'console.log(JSON.stringify(' . json_encode($cases)
		. '.map(function (c) { var r = keyboardRoom(c[0], c[1], c[2], c[3]); return [r.under, r.over, r.low]; })));');
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	return json_decode(implode("\n", $out), true);
}

function test_workspace_phone_keyboard_room()
{
	$view = function ($top, $height, $scale) {
		return array('offsetTop' => $top, 'height' => $height, 'scale' => $scale);
	};
	$rooms = workspace_phone_keyboard_test_rooms(array(
		array($view(0, 508, 1), 844, false, true),
		array($view(100, 508, 1), 844, false, true),
		array($view(0, 190, 1), 390, false, true),
		array($view(0, 844, 1), 844, false, true),
		array($view(100, 422, 2), 844, false, true),
		array($view(0, 708, 1), 768, true, true),
		array($view(0, 368, 1), 768, true, true),
		array($view(0, 799, 1), 844, false, true),
		array($view(0, 200, 1), 200, false, true),
		array($view(0, 200, 1), 200, false, false),
		array(null, 844, false, true),
	));

	if ($rooms === null) {
		return;
	}

	pg_assert_same(array(336, 0, false), $rooms[0], 'the keyboard over a phone');
	pg_assert_same(array(236, 100, false), $rooms[1], 'the page moved up to show the field');
	pg_assert_same(array(200, 0, true), $rooms[2], 'a phone on its side: little is left');
	pg_assert_same(array(0, 0, false), $rooms[3], 'the keyboard closed');
	pg_assert_same(array(0, 0, false), $rooms[4], 'zoomed in, as without a keyboard');
	pg_assert_same(array(0, 0, false), $rooms[5], 'the shortcut bar of a tablet\'s plugged-in keyboard');
	pg_assert_same(array(400, 0, false), $rooms[6], 'a tablet\'s own keyboard');
	pg_assert_same(array(45, 0, false), $rooms[7], 'the same bar on a phone hides its sheet\'s buttons');
	pg_assert_same(array(0, 0, true), $rooms[8], 'the browser shortened the window itself');
	pg_assert_same(array(0, 0, false), $rooms[9], 'a short window with a mouse');
	pg_assert_same(array(0, 0, false), $rooms[10], 'a browser without visualViewport');
}

// One script measures; the places read its value in the stylesheet.
function test_workspace_phone_keyboard_one_measure()
{
	$read = workspace_phone_keyboard_test_source('js/workspace_task_read.js');
	$style = workspace_phone_keyboard_test_source('css/backend.src.css');

	pg_assert_same(0, substr_count($read, 'visualViewport'), 'the task drawer measures nothing itself');
	pg_assert_same(0, substr_count($style, '--ws-tr-kb'), 'no second variable');

	foreach (array(
		'a drawer from the side' => '/html\.ws-kb-up \.drawer:is\(\.drawer-start, \.drawer-end, \.drawer-fullscreen\)\) \{\s*inset-block:[^}]*--ws-kb-top[^}]*--ws-kb,/',
		'a sheet from the bottom' => '/html\.ws-kb-up \.drawer\.drawer-bottom:not\(\.ws-qs-sheet\) \{\s*bottom:[^}]*--ws-kb,/',
		'a dialog' => '/html\.ws-kb-up \.dialog:modal \{\s*inset-block:[^}]*--ws-kb,/',
		'New task' => '/\.ws-tr-new\.drawer \{[^}]*bottom: calc\([^}]*--ws-kb,/',
		'a task value\'s picker' => '/\.ws-tr-anchor > \.ws-tr-pick \{\s*position: fixed;[^}]*bottom: var\(--ws-kb, 0px\);/',
		'the label and cover sheet' => '/\.ws-cv-box \{\s*top: auto;[^}]*bottom: var\(--ws-kb, 0px\);/',
		'the column menu' => '/\.ws-cb-sheet-layer \{[^}]*padding-block: var\(--ws-kb-top, 0px\) var\(--ws-kb, 0px\);/',
		'the call card' => '/\.ws-call:not\(\.is-stage\) \{\s*bottom: calc\([^}]*--ws-kb,/',
	) as $place => $rule) {
		pg_assert_same(1, preg_match($rule, $style), $place . ' stands above the keyboard');
	}
}

// The emoji list opened from a message: its search opens the keyboard, which
// scrolls the conversation and may resize the window; the list moves.
function test_workspace_phone_keyboard_box_with_a_field_stays()
{
	$source = workspace_phone_keyboard_test_source('js/workspace.js');

	pg_assert_contains('ctxAfterChange(ctxWidth, window.innerWidth, !!ctxAnchor || ctxOwnField())', $source);
	pg_assert_contains('ctxAfterScroll(!!ctxAnchor || own, ctxUntilSettled || own,', $source);
	pg_assert_contains('if (ctxNode && (ctxAnchor || ctxOwnField())) {', $source);
	pg_assert_same(1, preg_match('/function ctxOwnField\(\) \{[^}]*touchScreen\(\)/', $source), 'with a mouse a resize closes it as before');
	pg_assert_contains('box.style.top = Math.max(seen.top + 8, Math.min(y, seen.bottom - height - 8))', $source);
}

// The rules serve every drawer and dialog of the panel, and workspace.js is
// loaded on the Workspace's pages only: pg_ui.js, loaded on every panel
// screen, tells the same values, and the two measures never part.
function test_workspace_phone_keyboard_told_on_every_screen()
{
	$source = workspace_phone_keyboard_test_source('js/pg_ui.js');

	foreach (array("'--ws-kb'", "'--ws-kb-top'", "'ws-kb-up'", "'ws-kb-low'") as $name) {
		pg_assert_contains($name, $source, 'pg_ui.js tells ' . $name);
	}
	pg_assert_contains("view.addEventListener('resize', tellKeyboard)", $source);
	pg_assert_contains("view.addEventListener('scroll', tellKeyboard)", $source);
	pg_assert_contains("field.closest('.drawer, .dialog')", $source, 'the field written in is brought into sight');

	$workspace = workspace_phone_keyboard_test_source('js/workspace.js');
	$same = function ($name, $args) use ($source, $workspace) {
		$rule = '/^    function ' . $name . '\(' . $args . '\) \{.*?^    \}$/ms';
		pg_assert_same(1, preg_match($rule, $source, $here), $name . '() in pg_ui.js');
		pg_assert_same(1, preg_match($rule, $workspace, $there), $name . '() in workspace.js');
		pg_assert_same($there[0], $here[0], $name . '() is one measure');
	};
	$same('toastHidden', 'view, whole');
	$same('keyboardRoom', 'view, whole, tablet, touch');
}
