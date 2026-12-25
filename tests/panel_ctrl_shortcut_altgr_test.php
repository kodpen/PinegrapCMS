<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The panel's Ctrl (Cmd) shortcuts and AltGr (assets/js/backend.src.js).
 * Windows reports AltGr as Ctrl+Alt, and AltGr types characters on many
 * keyboards: on Turkish Q, AltGr+Q is "@" and AltGr+E is "€". The shortcut
 * handler read every Ctrl+letter, so typing "@" in a panel field opened the
 * notifications drawer and the "@" never arrived. pgCtrlShortcut() gives
 * the shortcut's letter, and none for Ctrl+Alt or an AltGraph key.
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

function panel_ctrl_shortcut_altgr_test_source()
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/backend.src.js');
}

// Runs pgCtrlShortcut() on each event under node; null when the function is
// missing, false without node.
function panel_ctrl_shortcut_altgr_test_run($events)
{
	if (!preg_match('/^window\.pgCtrlShortcut = function \(event\) \{.*?^\};$/ms', panel_ctrl_shortcut_altgr_test_source(), $m)) {
		return null;
	}

	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return false;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgctrl');

	if ($file === false) {
		return false;
	}

	// An event with "altgr" gets getModifierState('AltGraph') true, as a
	// browser that reports AltGr on its own does.
	file_put_contents($file, 'var window = {};' . "\n" . $m[0] . "\n"
		. 'console.log(JSON.stringify(' . json_encode($events) . '.map(function (e) {'
		. ' if (e.altgr) { e.getModifierState = function (k) { return k === "AltGraph"; }; }'
		. ' if (e.wrapped) { return window.pgCtrlShortcut({ which: e.which, ctrlKey: e.ctrlKey, metaKey: e.metaKey, altKey: e.altKey, originalEvent: e }); }'
		. ' return window.pgCtrlShortcut(e); })));');
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	return json_decode(implode("\n", $out), true);
}

function test_panel_ctrl_shortcut_leaves_altgr_alone()
{
	$letters = panel_ctrl_shortcut_altgr_test_run(array(
		array('which' => 81, 'ctrlKey' => true),
		array('which' => 83, 'metaKey' => true),
		array('which' => 81, 'ctrlKey' => true, 'altKey' => true),
		array('which' => 69, 'ctrlKey' => true, 'altKey' => true),
		array('which' => 81, 'ctrlKey' => true, 'altgr' => true, 'wrapped' => true),
		array('which' => 81),
		array('which' => 81, 'altKey' => true),
	));

	pg_assert_true($letters !== null, 'backend.src.js defines window.pgCtrlShortcut');

	if ($letters === false) {
		return;
	}

	pg_assert_same(array('q', 's', '', '', '', '', ''), $letters, 'Ctrl or Cmd with a letter is a shortcut; Ctrl+Alt (AltGr: "@", "€") and an AltGraph key are typing; no Ctrl is no shortcut');
}

function test_panel_ctrl_shortcut_used_by_the_handlers()
{
	$source = panel_ctrl_shortcut_altgr_test_source();

	pg_assert_contains('switch (window.pgCtrlShortcut(event)) {', $source, 'the Ctrl+D/E/G/Q/S handler reads its letter through pgCtrlShortcut()');
	pg_assert_contains("if ((window.pgCtrlShortcut(event) !== '') && (String(event.key).toLowerCase() === 'k')) {", (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_panel_search.js'), 'Ctrl+K leaves AltGr alone');
}
