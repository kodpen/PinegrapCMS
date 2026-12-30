<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that every list which names records from the visit counts asks the
 * one rule (pg_content_named_lists()) before it is cut: the most viewed
 * content, the busiest content of an hour and of a day, the joined pages,
 * and the Site API's two reports of them.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The run's answer; null where the run is not possible.
function visitor_records_told_run()
{
	static $answer = null;

	if (!function_exists('exec') || !extension_loaded('pdo_sqlite')) {
		return null;
	}

	if ($answer === null) {
		$lines = array();
		exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/visitor_records_told_run.php') . ' 2>&1', $lines);
		$answer = json_decode(implode("\n", $lines), true);
		pg_assert_true(is_array($answer), 'the run answers: ' . mb_substr(implode(' ', $lines), 0, 600));
	}

	return is_array($answer) ? $answer : null;
}

function test_visitor_records_told_most_viewed_content()
{
	if (($run = visitor_records_told_run()) === null) {
		return;
	}

	pg_assert_same(array('Record 1', 'product 1', 'about', 'product_group 1'), $run['user']['top']['says'], 'full, though forty are viewed more');
	pg_assert_same(array('Record 140', 'Record 139', 'Record 138', 'Record 137'), $run['manager']['top']['says'], 'others see all');
}

function test_visitor_records_told_joined_pages()
{
	if (($run = visitor_records_told_run()) === null) {
		return;
	}

	$pages = $run['user']['pages']['says'];
	pg_assert_same(array('/a/r-3', '/a/r-1', '/about'), $pages['paths'], 'full');
	pg_assert_same(array('Record 3', 'Record 1', null), $pages['titles']);
	pg_assert_same(array('a/r-1', 'a/r-3', 'about', 'contact', 'news/today', 'shop'), $run['user']['all_pages']['says'], 'a page named with a slash stays, an address without a record goes');
	pg_assert_same(6, $pages['total'], 'the total counts the rows they are told');
	pg_assert_same(47, $run['manager']['pages']['says']['total'], 'others see all');
	pg_assert_same('/b/r-103', $run['manager']['pages']['says']['paths'][0]);
}

function test_visitor_records_told_busiest_content_of_the_chart()
{
	if (($run = visitor_records_told_run()) === null) {
		return;
	}

	pg_assert_same(array('9' => 'Most viewed: form 1 (40)', '10' => 'Most viewed: about (25)', '12' => 'Most viewed: contact (3)'), $run['user']['hours']['says'], 'the hour\'s busiest of those told, none for an hour without');
	pg_assert_same(array('Most viewed: Record 1 (40)', 'Most viewed: Record 1 (40)'), $run['user']['days']['says']);
	pg_assert_same(array('9' => 'Most viewed: form 140 (640)', '10' => 'Most viewed: product 2 (90)', '11' => 'Most viewed: form 101 (5)', '12' => 'Most viewed: contact (3)'), $run['manager']['hours']['says']);
	pg_assert_same(array('Most viewed: Record 140 (640)', 'Most viewed: Record 140 (640)'), $run['manager']['days']['says']);
}

function test_visitor_records_told_asks_the_rule_once()
{
	if (($run = visitor_records_told_run()) === null) {
		return;
	}

	foreach (array('top', 'pages', 'hours', 'days') as $list) {
		pg_assert_same(1, $run['user'][$list]['judged'], $list . ': the rule once');
		pg_assert_same(0, $run['manager'][$list]['judged'], $list . ': not asked for others');
		pg_assert_same($run['user'][$list]['reads'], $run['twice'][$list]['reads'], $list . ': twice the records, the same reads');
		pg_assert_true($run['user'][$list]['reads'] <= $run['manager'][$list]['reads'] + 2, $list . ': the reads beside the rule\'s own');
	}
}

// The lists of the two dashboards are drawn with the whole screen, so what
// they pass on is read in their source.
function test_visitor_records_told_the_dashboards_ask_for_the_person()
{
	$old = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/dashboard/widgets/widget_5.php');
	$card = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/cards/visitors.php');

	pg_assert_same(1, substr_count($old, 'pg_visitor_records_told_sql('), 'once for every list of the widget');
	pg_assert_same(5, preg_match_all('/pg_visitor_(?:record_top_content|top_content_by_hour)\(.*?, \$vs5_told\)/', $old), 'every list');
	pg_assert_same(5, preg_match_all('/pg_visitor_(?:record_top_content|top_content_by_hour)\(/', $old));
	pg_assert_contains('pg_visitor_record_top_content($first, $last, 5, pg_visitor_records_told_sql($first, $last, $user))', $card);
}

// The assistants read the two reports with the rights of the person who asks.
function test_visitor_records_told_the_reports_take_a_person()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/report_ai.php');

	pg_assert_same(array(), array_values(array_intersect(array('reports.top_content', 'reports.pages'), ws_report_ai_plain_routes())));

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/api/resources/visitors.php');

	foreach (array('api_reports_top_content', 'api_reports_pages') as $handler) {
		pg_assert_contains($handler . '_for(api_reads_for(), $params);', $source);
		pg_assert_contains('function ' . $handler . '_for($owner, $params)', $source);
	}
}
