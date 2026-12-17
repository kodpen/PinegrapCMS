<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the My goals card's script (assets/js/pg_dash_cards_personal.js),
 * run in Node: the pure helpers it hands out on window.pgDash.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Runs `$code` in Node with window.pgDash loaded as D; its `out` comes back
// decoded. Null when Node cannot run.
function dashboard_goals_js_test_node($code)
{
	if (!function_exists('exec')) {
		return null;
	}

	$out = array();
	$status = 1;
	@exec('node --version 2>&1', $out, $status);

	if ($status !== 0) {
		return null;
	}

	$file = PG_FUNCTIONS_DIR . '/assets/js/pg_dash_cards_personal.js';
	pg_assert_true(is_file($file), 'pg_dash_cards_personal.js exists');

	if (!is_file($file)) {
		return null;
	}

	$script = "var window = {};\n"
		. file_get_contents($file) . "\n"
		. "var D = window.pgDash || {}, out = null;\n"
		. $code . "\n"
		. 'console.log(JSON.stringify(out));';

	$tmp = @tempnam(sys_get_temp_dir(), 'pgdg');

	if ($tmp === false) {
		return null;
	}

	file_put_contents($tmp, $script);
	$out = array();
	@exec('node ' . escapeshellarg($tmp) . ' 2>&1', $out, $status);
	@unlink($tmp);

	pg_assert_same(0, $status, 'the Node script runs: ' . implode("\n", array_slice($out, 0, 8)));

	return json_decode(implode("\n", $out), true);
}

// A removed goal leaves the numbering when Remove is pressed, not when its
// save answers: a second Remove or a move made meanwhile reads the list the
// first one made, so it never takes the wrong goal.
function test_dashboard_goals_js_renumbered()
{
	$res = dashboard_goals_js_test_node('out = typeof D.goalsRenumbered !== "function" ? "missing" : ['
		. ' D.goalsRenumbered([0, 1, 2, 3], 1), D.goalsRenumbered([0, 1, 2], 2), D.goalsRenumbered([2, 0, 1], 0)];');

	if ($res === null) {
		return;
	}

	pg_assert_same(array(array(0, null, 1, 2), array(0, 1, null), array(1, null, 0)), $res);
}
