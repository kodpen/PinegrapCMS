<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a column's menu on the Board tab (assets/js/workspace_board_channel.js,
 * stageMenuOpen()): the work limit's stepper, which steps from "No limit"
 * to 999 and gives "No limit" again below 1, and the menu's parts: the name
 * field at its top, the tone dots with a tick on the chosen one, the
 * stepper and the two move buttons side by side.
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

function ws_column_menu_test_js()
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_board_channel.js');
}

// Runs stageLimitStep() in Node over the given [limit, delta] pairs and
// returns its answers, or null when Node is not installed (skipped).
function ws_column_menu_test_steps($pairs)
{
	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return null;
	}

	$js = ws_column_menu_test_js();
	$from = strpos($js, "\n    function stageLimitStep(");
	$to = ($from !== false) ? strpos($js, "\n    function ", $from + 10) : false;
	pg_assert_true(($from !== false) && ($to !== false), 'stageLimitStep() is found');

	if (($from === false) || ($to === false)) {
		return null;
	}

	$script = substr($js, $from, $to - $from) . "\nconsole.log(JSON.stringify(" . json_encode($pairs) . ".map(function (p) { return stageLimitStep(p[0], p[1]); })));\n";
	$file = tempnam(sys_get_temp_dir(), 'pgcolmenu');
	file_put_contents($file, $script);
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	unlink($file);

	$printed = implode("\n", $out);
	pg_assert_same(0, $code, $printed);

	return json_decode($printed, true);
}

function test_workspace_column_menu_limit_steps()
{
	$steps = ws_column_menu_test_steps(array(
		array(0, 1),
		array(0, -1),
		array(1, -1),
		array(1, 1),
		array(5, -1),
		array(998, 1),
		array(999, 1),
		array(2000, -1),
		array(-3, 1),
		array(null, 1),
	));

	if ($steps === null) {
		return;
	}

	pg_assert_same(array(1, 0, 0, 2, 4, 999, 999, 998, 1, 1), $steps, 'plus from "No limit" gives 1, minus at 1 gives "No limit", 999 at most');
}

function test_workspace_column_menu_parts()
{
	$js = ws_column_menu_test_js();
	$from = strpos($js, 'function stageMenuOpen(');
	$open = ($from !== false) ? substr($js, $from, strpos($js, "\n    }\n", $from) - $from) : '';

	pg_assert_contains("'ws-cb-namefield'", $open, 'the name is a field at the top of the menu');
	pg_assert_contains("'bi-check2'", $open, 'the chosen tone carries a tick');
	pg_assert_contains("'ws-cb-stepper'", $open, 'the work limit is a stepper');
	pg_assert_contains("t('cb_stage_no_limit')", $open, 'an empty limit reads "No limit"');
	pg_assert_contains("'ws-cb-moves'", $open, 'the two moves side by side');
	pg_assert_true(strpos($js, 'function stageRename(') === false, 'no rename in the column head');
}
