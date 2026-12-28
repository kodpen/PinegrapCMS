<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the view moving while a board's card is held
 * (assets/js/workspace_board_channel.js): the speed by the pointer's distance
 * from the edge, what the browser's own scrolling takes off a step, and that
 * a column reaches as far down as the tallest one. The Node parts are skipped
 * where Node cannot run.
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

function workspace_board_edge_scroll_test_source()
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_board_channel.js');
}

// Runs a script after the named functions and the EDGE values of the board,
// and answers what it printed as JSON; null without Node.
function workspace_board_edge_scroll_test_node($names, $script)
{
	$source = workspace_board_edge_scroll_test_source();
	$code = '';

	pg_assert_true(preg_match_all('/\n    var EDGE\w* = \d+;/', $source, $values) >= 3, 'the zone and the two speeds are named');
	$code .= implode('', $values[0]);

	foreach ($names as $name) {
		pg_assert_true(preg_match('/\n    function ' . $name . '\([^)]*\) \{\n.*?\n    \}\n/s', $source, $match) === 1, $name . '() is there');
		$code .= isset($match[0]) ? $match[0] : '';
	}

	if (!function_exists('exec')) {
		return null;
	}

	$out = array();
	$status = 1;
	@exec('node --version 2>&1', $out, $status);

	if ($status !== 0) {
		return null;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgedge');

	if ($file === false) {
		return null;
	}

	file_put_contents($file, $code . "\n" . $script);
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $status);
	@unlink($file);
	pg_assert_same(0, $status, implode("\n", $out));

	return json_decode(implode("\n", $out), true);
}

function test_workspace_board_edge_speed_grows_toward_the_edge()
{
	$result = workspace_board_edge_scroll_test_node(array('edgeSpeed'), '
var at = function (y) { return Math.round(edgeSpeed(y, 50, 900)); };
console.log(JSON.stringify({
	middle: at(475), out: [at(50 + 72), at(900 - 72)], in: [at(50 + 71), at(900 - 71)],
	half: [at(50 + 36), at(900 - 36)], edge: [at(50), at(900)], past: [at(10), at(940)], away: [at(-40), at(990)],
	phone: [Math.round(edgeSpeed(390, 0, 390)), edgeSpeed(320, 0, 390), edgeSpeed(195, 0, 390)], none: edgeSpeed(0, 0, 0)
}));');

	if ($result === null) {
		return;
	}

	pg_assert_same(0, $result['middle'], 'still away from the edges');
	pg_assert_same(array(0, 0), $result['out'], 'still where the zone begins');
	pg_assert_true(($result['in'][0] < 0) && ($result['in'][1] > 0), 'up near the top, down near the bottom');
	pg_assert_true(($result['in'][1] < $result['half'][1]) && ($result['half'][1] < $result['edge'][1]), 'faster the nearer the edge');
	pg_assert_same($result['half'][1], -$result['half'][0], 'the same both ways');
	pg_assert_same(array(-1360, 1360), $result['edge']);
	pg_assert_same($result['edge'], $result['past'], 'as fast over the bar beside the edge');
	pg_assert_same(array(0, 0), $result['away'], 'still once the pointer is far past it');
	pg_assert_same(624, $result['phone'][0], 'a phone\'s width in more than half a second');
	pg_assert_same(array(0, 0), array($result['phone'][2], $result['none']));
}

function test_workspace_board_edge_step_counts_the_browsers_own_scrolling()
{
	$result = workspace_board_edge_scroll_test_node(array('edgeMove'), '
var move = function (stands, by, was) { return edgeMove({ s: stands }, "s", by, was); };
console.log(JSON.stringify([move(100, 10, 100), move(104, 10, 100), move(130, 10, 100), move(96, -10, 100), move(90, 10, 100), move(100, 0, 100)]));');

	if ($result === null) {
		return;
	}

	pg_assert_same(array(110, 110, 130, 90, 100, 100), $result, 'alone; the rest of the step; nothing on top; upward; against it; no speed');
}

function test_workspace_board_columns_take_a_drop_all_the_way_down()
{
	$css = (string) pg_test_css_bundle_text('assets/css/backend.min.css');
	$source = workspace_board_edge_scroll_test_source();

	pg_assert_true(preg_match('/\n\.ws-cb-col \{[^}]*align-self: stretch;/', $css) === 1, 'a column is as tall as the tallest one');
	pg_assert_true(preg_match('/\.ws-cb-held \{\s*scroll-snap-type: none;/', $css) === 1, 'My Tasks\' phone strip does not snap while a card is held');
	pg_assert_contains("card.classList.add('ws-cb-dragging');\n                edgeStart(self, self.colsNode, self.colsNode, true);", $source);
	pg_assert_contains("self.drag = null;\n                edgeStop(self);", $source, 'letting go ends it');
	pg_assert_contains('markInSight(self, list);', $source, 'the drop mark stays where it is seen');
}
