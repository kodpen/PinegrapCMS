<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the filter chips of the assistant box's list on the flow canvas
 * (chipText() in assets/js/workspace_flow.js): a filter with a number of its
 * own draws that number, as the server's words (ws_assist_filter_label()) do.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');

// chipText() as the canvas script holds it, cut out of assistRecordsField().
function workspace_flow_assist_chip_test_source()
{
	$flow = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_flow.js');
	$found = preg_match('/var chipText = function \(filter\) \{.*?\n        \};/s', $flow, $match);

	pg_assert_same(1, $found, 'chipText() is in assistRecordsField()');

	return $found ? $match[0] : '';
}

// Runs chipText() in node with t() writing "key:value"; null without node.
function workspace_flow_assist_chip_test_run($filters)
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

	$lists = array('days' => 30, 'filters' => array(
		array('kind' => 'not_looked', 'label' => 'Not looked at', 'days' => true),
		array('kind' => 'asked', 'label' => 'Asked for at least 5 times', 'days' => false),
		array('kind' => 'unanswered', 'label' => 'Unanswered', 'days' => false),
	));
	$script = "var t = function (key, value) { return key + ':' + value; };\n"
		. 'var lists = ' . json_encode($lists) . ";\n"
		. "var filterOf = function (kind) { return lists.filters.filter(function (item) { return item.kind === kind; })[0] || null; };\n"
		. workspace_flow_assist_chip_test_source() . "\n"
		. 'process.stdout.write(JSON.stringify(' . json_encode($filters) . '.map(chipText)));';
	$file = tempnam(sys_get_temp_dir(), 'pgchip');
	file_put_contents($file, $script);
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);
	pg_assert_same(0, $code, 'node ran: ' . implode("\n", $out));

	return json_decode(implode("\n", $out), true);
}

function test_workspace_flow_assist_chip_template()
{
	$strings = ws_flow_js_strings();

	pg_assert_true(isset($strings['fl_assist_filter_times']), 'the canvas has the asked-for template');
	pg_assert_contains('{1}', (string) ($strings['fl_assist_filter_times'] ?? ''), 'its number is a hole');
}

function test_workspace_flow_assist_chip_uses_own_number()
{
	$out = workspace_flow_assist_chip_test_run(array(
		array('kind' => 'asked', 'days' => 0, 'times' => 12),
		array('kind' => 'asked', 'days' => 0),
		array('kind' => 'not_looked', 'days' => 9),
		array('kind' => 'not_looked', 'days' => 0),
		array('kind' => 'unanswered', 'days' => 0),
	));

	if ($out === null) {
		pg_assert_contains("t('fl_assist_filter_times', filter.times)", workspace_flow_assist_chip_test_source(), 'the chip reads times');

		return;
	}

	pg_assert_same(array(
		'fl_assist_filter_times:12',
		'Asked for at least 5 times',
		'fl_assist_filter_days:9',
		'fl_assist_filter_days:30',
		'Unanswered',
	), $out, 'a filter with a number of its own draws it');
}
