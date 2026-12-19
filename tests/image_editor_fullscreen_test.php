<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the image editor's full screen button (Editor.prototype.setFull()
 * in assets/js/pg_image_editor.js, run under Node on an editor without a
 * page). The browser's full screen is asked of the editor's inner box, never
 * of the <dialog>: the Fullscreen API refuses dialog elements, so Chromium
 * rejected the old request and only the window-filling class was left.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Runs $script with a bare editor from fake(): a dialog and its inner box
// that record full screen requests, a full screen button and a document
// whose fullscreenElement the script sets. Answers the script's JSON, null
// without Node.
function image_editor_fullscreen_node($script)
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

	$file = @tempnam(sys_get_temp_dir(), 'pgiefull');

	if ($file === false) {
		return null;
	}

	$js = PG_FUNCTIONS_DIR . '/assets/js/';
	$head = 'var log = [];' . "\n"
		. 'function node() { return { setAttribute: function () {}, appendChild: function () {} }; }' . "\n"
		. 'global.window = global; global.document = { activeElement: null, fullscreenElement: null, addEventListener: function () {},' . "\n"
		. ' createElementNS: node, createElement: node,' . "\n"
		. ' exitFullscreen: function () { log.push("exit"); return Promise.resolve(); } };' . "\n"
		. 'var M = require(' . json_encode($js . 'pg_image_editor_model.js') . '); window.PgImageEditorModel = window.PgImageEditorModel || M;' . "\n"
		. 'require(' . json_encode($js . 'pg_image_editor.js') . ');' . "\n"
		. 'var Editor = window.PgImageEditor.parts.Editor;' . "\n"
		. 'function box(name) {' . "\n"
		. ' var b = { classes: {}, classList: { toggle: function (c, on) { b.classes[c] = !!on; } } };' . "\n"
		. ' b.requestFullscreen = function () { log.push(name); return Promise.resolve(); };' . "\n"
		. ' return b;' . "\n"
		. '}' . "\n"
		. 'function fake() {' . "\n"
		. ' var e = Object.create(Editor.prototype);' . "\n"
		. ' e.dialog = box("dialog"); e.root = box("root"); e.full = false;' . "\n"
		. ' e.fullBtn = { attrs: {}, textContent: "", appendChild: function () {}, setAttribute: function (k, v) { this.attrs[k] = v; } };' . "\n"
		. ' return e;' . "\n"
		. '}' . "\n";

	file_put_contents($file, $head . $script);

	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	return ($code === 0) ? json_decode(implode("\n", $out), true) : array('error' => implode("\n", $out));
}

// The button asks the browser's full screen of the inner box, never of the
// dialog, and the dialog takes the window-filling class.
function test_image_editor_full_screen_asks_inner_box()
{
	$r = image_editor_fullscreen_node(
		'var e = fake(); e.setFull(true);' . "\n"
		. 'console.log(JSON.stringify({ log: log, full: e.full, cls: e.dialog.classes["pgie-dialog--full"], pressed: e.fullBtn.attrs["aria-pressed"] }));'
	);

	if ($r === null) {
		return;
	}

	pg_assert_same(array('root'), isset($r['log']) ? $r['log'] : $r, 'the inner box is asked, not the dialog');
	pg_assert_same(true, $r['full'], 'the editor is full');
	pg_assert_same(true, $r['cls'], 'the dialog fills the window');
	pg_assert_same('true', $r['pressed'], 'the button shows pressed');
}

// Pressing it again leaves the browser's full screen; a change the browser
// made itself (its own Escape) only follows, asking nothing.
function test_image_editor_full_screen_leaves_and_follows()
{
	$r = image_editor_fullscreen_node(
		'var e = fake(); e.setFull(true); document.fullscreenElement = e.root; e.setFull(false);' . "\n"
		. 'var off = { log: log.slice(), full: e.full, cls: e.dialog.classes["pgie-dialog--full"] };' . "\n"
		. 'log.length = 0; var f = fake(); f.full = true; document.fullscreenElement = null; f.setFull(false, true);' . "\n"
		. 'console.log(JSON.stringify({ off: off, browser: log, full: f.full, pressed: f.fullBtn.attrs["aria-pressed"] }));'
	);

	if ($r === null) {
		return;
	}

	pg_assert_same(array('root', 'exit'), isset($r['off']) ? $r['off']['log'] : $r, 'asked, then left');
	pg_assert_same(false, $r['off']['full'], 'the editor is no longer full');
	pg_assert_same(false, $r['off']['cls'], 'the window class is dropped');
	pg_assert_same(array(), $r['browser'], 'a change from the browser asks nothing');
	pg_assert_same(false, $r['full'], 'and the editor follows it');
	pg_assert_same('false', $r['pressed'], 'the button shows released');
}
