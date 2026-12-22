<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the main menu's Ctrl+D (assets/js/backend.src.js): on a Mac, Ctrl
 * (not Cmd) in a text field edits the text (Ctrl+D deletes forward), so the
 * menu's shortcut leaves it alone there (window.pgCtrlKeyEdits()).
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

function menu_ctrl_d_mac_test_source()
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/backend.src.js');
}

// Runs pgCtrlKeyEdits() on each case ([event, mac]) under node; null when the
// function is missing, false without node.
function menu_ctrl_d_mac_test_run($cases)
{
	if (!preg_match('/^window\.pgCtrlKeyEdits = function \(event, mac\) \{.*?^\};$/ms', menu_ctrl_d_mac_test_source(), $m)) {
		return null;
	}

	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return false;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgctrld');

	if ($file === false) {
		return false;
	}

	file_put_contents($file, 'var window = {};' . "\n" . $m[0] . "\n"
		. 'console.log(JSON.stringify(' . json_encode($cases) . '.map(function (c) {'
		. ' if (c[0].target) { c[0].target.nodeType = 1; }'
		. ' return window.pgCtrlKeyEdits(c[0], c[1]); })));');
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	return json_decode(implode("\n", $out), true);
}

function test_menu_ctrl_d_leaves_a_mac_text_field_alone()
{
	$text = array('tagName' => 'INPUT', 'type' => 'text');
	$area = array('tagName' => 'TEXTAREA');
	$editable = array('tagName' => 'DIV', 'isContentEditable' => true);
	$box = array('tagName' => 'INPUT', 'type' => 'checkbox');
	$link = array('tagName' => 'A');

	$edits = menu_ctrl_d_mac_test_run(array(
		array(array('ctrlKey' => true, 'target' => $text), true),
		array(array('ctrlKey' => true, 'target' => $area), true),
		array(array('ctrlKey' => true, 'target' => $editable), true),
		array(array('ctrlKey' => true, 'target' => $box), true),
		array(array('ctrlKey' => true, 'target' => $link), true),
		array(array('metaKey' => true, 'target' => $text), true),
		array(array('ctrlKey' => true, 'target' => $text), false),
	));

	pg_assert_true($edits !== null, 'backend.src.js defines window.pgCtrlKeyEdits');

	if ($edits === false) {
		return;
	}

	pg_assert_same(array(true, true, true, false, false, false, false), $edits, 'Ctrl in a Mac text field edits; a check box, a link, Cmd or another keyboard keep the shortcut');
}

function test_menu_ctrl_d_handler_asks_it()
{
	$source = menu_ctrl_d_mac_test_source();
	$at = strpos($source, "case 'd':");

	pg_assert_true($at !== false, 'the Ctrl+D case is there');
	pg_assert_contains('if (window.pgCtrlKeyEdits(event, window.pgIsMacKeyboard())) {', substr($source, $at, 300), 'Ctrl+D asks before it takes the key');
}
