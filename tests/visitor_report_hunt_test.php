<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the visitor report screen (view_visitor_report.php) and its
 * helpers in includes/fn/visitor_report.php: the detail page a request
 * lands on, the shares of the Grand Total row, the currency option with
 * commerce off and the export links.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function visitor_report_hunt_source()
{
	return (string) file_get_contents(PG_FUNCTIONS_DIR . '/view_visitor_report.php');
}

// A page past the last one (a pager link kept after the range shrank) lands
// on the last page, not on an empty list headed "Showing 1,001 to 600".
function test_visitor_report_detail_page_stays_in_range()
{
	pg_assert_same(1, pg_visitor_report_detail_page(1, 600, 500), 'first page');
	pg_assert_same(2, pg_visitor_report_detail_page(2, 600, 500), 'second page');
	pg_assert_same(2, pg_visitor_report_detail_page(5, 600, 500), 'past the end: the last page');
	pg_assert_same(1, pg_visitor_report_detail_page(3, 0, 500), 'no visit: page one');
	pg_assert_same(1, pg_visitor_report_detail_page(0, 600, 500), 'below one: page one');
	pg_assert_same(1, pg_visitor_report_detail_page(-4, 600, 500), 'negative: page one');
	pg_assert_same(1, pg_visitor_report_detail_page('x', 600, 500), 'not a number: page one');
	pg_assert_same(1, pg_visitor_report_detail_page(array(2), 600, 500), 'an array: page one');
	pg_assert_same(2, pg_visitor_report_detail_page('2', 1000, 500), 'exactly two pages');
	pg_assert_same(2, pg_visitor_report_detail_page(3, 1000, 500), 'one past exactly two pages');
}

// The screen counts the rows before it reads a page, so the page is clamped.
function test_visitor_report_detail_page_read_after_count()
{
	$source = visitor_report_hunt_source();
	$count = strpos($source, '$detail_total = $raw_count;');
	$clamp = strpos($source, '$detail_page = pg_visitor_report_detail_page(');
	$limit = strpos($source, 'LIMIT $detail_page_size OFFSET $detail_offset');

	pg_assert_true($count !== false && $clamp !== false && $limit !== false, 'count, clamp and page read are there');
	pg_assert_true($count < $clamp && $clamp < $limit, 'the page is clamped between the count and the read');
}

// A share is 0 over nothing: an empty report's Grand Total row read 100.00%
// beside 0 visitors, 0 page views and a 0 order total.
function test_visitor_report_share_over_nothing()
{
	pg_assert_same(0.0, pg_visitor_report_share(0, 0), 'nothing over nothing');
	pg_assert_same(100.0, pg_visitor_report_share(40, 40), 'the whole');
	pg_assert_same(25.0, pg_visitor_report_share(10, 40), 'a quarter');
	pg_assert_same(0.0, pg_visitor_report_share(5, -1), 'a negative whole');

	$source = visitor_report_hunt_source();
	pg_assert_false(strpos($source, "pg_format_number(100, 2)") !== false, 'no fixed 100% in the Grand Total row');

	foreach (array('$grand_count, $grand_count', '$grand_page_views, $grand_page_views', '$grand_order_total, $grand_order_total') as $pair) {
		pg_assert_contains('pg_visitor_report_share(' . $pair . ')', $source, 'Grand Total share ' . $pair);
	}
}

// With commerce off a kept multi-currency setting offered a Currency level
// and a Currency filter on a site that sells nothing; Visit Details already
// asks for both settings.
function test_visitor_report_currency_needs_commerce()
{
	$source = visitor_report_hunt_source();

	pg_assert_same(2, substr_count($source, 'if ((ECOMMERCE == true) && (ECOMMERCE_MULTICURRENCY == true)) {'), 'the level and the filter ask for commerce too');
	pg_assert_false(strpos($source, 'if (ECOMMERCE_MULTICURRENCY == true) {') !== false, 'no currency option on the multi-currency setting alone');
}

// Export All to CSV and Export to Excel stood only in the detail pager, so a
// report with detail off, or with 500 visits or fewer, could not be exported.
function test_visitor_report_export_links_without_pager()
{
	$source = visitor_report_hunt_source();
	$bar = strpos($source, 'if ($grand_count > 0) {', (int) strpos($source, '// ── Export and detail pager'));
	$pager = strpos($source, 'if ($detail_on && $detail_total > $detail_page_size) {', (int) $bar);
	$pager_end = strpos($source, '$csv_params = $_GET;', (int) $pager);
	$csv = strpos($source, "h(lang('Export All to CSV'))", (int) $pager_end);
	$excel = strpos($source, 'pg_list_excel_link($csv_url, ', (int) $pager_end);

	pg_assert_true($bar !== false && $pager !== false && $pager_end !== false, 'the bar asks for a visit, the pager for more than one page');
	pg_assert_true($csv !== false && $excel !== false, 'both export links are built outside the pager');
}

// The groups of a date report are read by quarter of an hour, so the date is
// worked out once a quarter; the outer totals carry the names of the inner.
function test_visitor_report_date_groups_by_quarter()
{
	$from = strtotime('2026-01-05 00:00:00 UTC');
	$to = strtotime('2026-01-06 00:00:00 UTC');
	$expressions = array("FROM_UNIXTIME(visitors.start_timestamp, '%Y')", "FROM_UNIXTIME(CASE WHEN visitors.start_timestamp < 900 THEN visitors.start_timestamp + 3600 ELSE visitors.start_timestamp END, '%m')");
	$totals = 'COUNT(*) AS row_count, COALESCE(SUM(visitors.page_views), 0) AS page_views';

	pg_assert_same(
		"SELECT FROM_UNIXTIME(quarters.quarter, '%Y') AS sb1, FROM_UNIXTIME(CASE WHEN quarters.quarter < 900 THEN quarters.quarter + 3600 ELSE quarters.quarter END, '%m') AS sb2, SUM(quarters.row_count) AS row_count, SUM(quarters.page_views) AS page_views"
		. ' FROM (SELECT MIN(visitors.start_timestamp) AS quarter, ' . $totals . ' FROM visitors WHERE 1 GROUP BY visitors.start_timestamp DIV 900) AS quarters',
		pg_visitor_report_date_groups_sql($expressions, array('year', 'month'), $totals, 'FROM visitors WHERE 1', $from, $to),
		'year and month'
	);
	pg_assert_same('', pg_visitor_report_date_groups_sql($expressions, array('year', 'country'), $totals, 'FROM visitors', $from, $to), 'a country among them');
	pg_assert_same('', pg_visitor_report_date_groups_sql(array(), array(), $totals, 'FROM visitors', $from, $to), 'no grouping');
	pg_assert_same('', pg_visitor_report_date_groups_sql($expressions, array('year'), $totals, 'FROM visitors', $from, $to), 'names and expressions do not match');
}

// A day never cuts a quarter of an hour: the offsets and clock changes fall on
// one. A window with a change that does not keeps the plain query.
function test_visitor_report_zones_change_on_a_quarter()
{
	$from = strtotime('2012-01-01 00:00:00 UTC');
	$to = strtotime('2030-01-01 00:00:00 UTC');
	$sql = function ($from, $to, $zone) {
		return pg_visitor_report_date_groups_sql(array('visitors.start_timestamp'), array('day'), 'COUNT(*) AS row_count', 'FROM visitors', $from, $to, $zone);
	};

	foreach (array('Europe/Istanbul', 'Europe/Berlin', 'America/St_Johns', 'Asia/Kathmandu', 'Australia/Lord_Howe', 'Pacific/Chatham', 'UTC') as $zone) {
		pg_assert_true($sql($from, $to, $zone) !== '', $zone);
	}

	pg_assert_same('', $sql(strtotime('2009-01-01 00:00:00 UTC'), strtotime('2010-01-01 00:00:00 UTC'), 'America/St_Johns'), 'the clocks changed at 00:01');
}
