<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * When the order and visitor reports' "Report settings" drawer opens by
 * itself (pg_list_period_settings_open(), assets/js/pg_report_view.js): on
 * arriving at a plain new report and after a save that came back with an
 * error, never on a change of the period, on Back, Forward or a reload.
 * The script's part runs in Node; skipped where Node cannot run.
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

function test_report_settings_open_on_arriving_at_a_new_report()
{
	pg_assert_same('new', pg_list_period_settings_open(array(), false, false));
	pg_assert_same('new', pg_list_period_settings_open(array('utm_source' => 'x'), false, false), 'an address part that is no period');
	pg_assert_same('', pg_list_period_settings_open(array('id' => '5'), true, false), 'a saved or ready report shows its results');
	pg_assert_same('', pg_list_period_settings_open(array('id' => '5', 'p' => '7d'), true, false), 'and with another period');
}

function test_report_settings_stay_shut_on_a_change_of_period()
{
	pg_assert_same('', pg_list_period_settings_open(array('p' => '7d'), false, false), 'a preset');
	pg_assert_same('', pg_list_period_settings_open(array('p' => 'custom', 'from' => '2026-11-01', 'to' => '2026-11-30'), false, false), 'a custom range');
	pg_assert_same('', pg_list_period_settings_open(array('p' => '7d', 'detail_page' => '2'), false, false));
	pg_assert_same('', pg_list_period_settings_open(array('detail_page' => '2'), false, false), 'a page of the visitor list');

	// The week of a shop that starts it on Sunday and of one that starts it
	// on Monday, one that runs over the new year included.
	foreach (array(0, 1) as $first_day) {
		$range = pg_list_period_week(mktime(12, 0, 0, 12, 30, 2026), 0, $first_day);
		pg_assert_same('', pg_list_period_settings_open($range, false, false), 'week starting on ' . $first_day);
	}
}

// The error is in the drawer, so it opens whatever the address says.
function test_report_settings_open_after_a_save_with_an_error()
{
	pg_assert_same('error', pg_list_period_settings_open(array(), false, true), 'a new report');
	pg_assert_same('error', pg_list_period_settings_open(array('id' => '5'), true, true), 'a saved one');
	pg_assert_same('error', pg_list_period_settings_open(array('p' => '7d'), false, true), 'with a period');
}

// Both screens ask the one rule and hand its answer to the script.
function test_report_screens_share_the_settings_rule()
{
	foreach (array('view_order_report.php', 'view_visitor_report.php') as $file) {
		$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);

		pg_assert_contains("\$open_settings_at_load = pg_list_period_settings_open(\$_GET, isset(\$_GET['id']) || (\$ready_report !== null), \$returned_with_error);", $source, $file);
		pg_assert_contains("((\$open_settings_at_load !== '') ? ' data-pg-open-at-load=\"' . \$open_settings_at_load . '\"' : '')", $source, $file);
	}
}

// How often the script opens the drawer for each [attribute, navigation
// type]; null when Node cannot run.
function report_settings_drawer_open_node($cases)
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

	$script = "var source = " . json_encode((string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_report_view.js')) . ";\n"
		. 'var cases = ' . json_encode($cases) . ";\n"
		. <<<'JS'
console.log(JSON.stringify(cases.map(function (one) {
	var shown = 0;
	var drawer = {getAttribute: function () { return one[0]; }};
	var document = {
		readyState: 'complete',
		querySelector: function (selector) { return selector.indexOf("dialog") !== 0 ? null : one[0] === null ? null : drawer; },
		getElementById: function () { return null; }
	};
	var window = {
		pgUI: {ready: function (run) { run(); }, drawer: {show: function () { shown++; }}},
		performance: one[1] === null ? undefined : {getEntriesByType: function () { return one[1] === '' ? [] : [{type: one[1]}]; }}
	};
	new Function('window', 'document', source)(window, document);
	return shown;
})));
JS;

	$file = @tempnam(sys_get_temp_dir(), 'pgdrawer');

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

function test_report_settings_script_opens_on_arrival_alone()
{
	$cases = array(
		array('new', 'navigate', 1),
		array('new', 'back_forward', 0),
		array('new', 'reload', 0),
		array('new', '', 1),
		array('new', null, 1),
		array('error', 'navigate', 1),
		array('error', 'back_forward', 1),
		array('error', 'reload', 1),
		array(null, 'navigate', 0),
	);
	$shown = report_settings_drawer_open_node($cases);

	if ($shown === null) {
		return;
	}

	foreach ($cases as $index => $case) {
		pg_assert_same($case[2], $shown[$index], json_encode(array($case[0], $case[1])));
	}
}
