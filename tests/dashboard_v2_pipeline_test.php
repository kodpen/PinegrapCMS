<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the new dashboard's pipeline card
 * (includes/dashboard/v2/cards/pipeline.php): the preset's line, the period
 * and its eight spans, the span sums and the step boxes.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_DASHBOARD_V2')) {
	define('PG_DASHBOARD_V2', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/widgets.php');
require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/cards.php');
require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/cards/pipeline.php');
require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/cards/visitors.php');
require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/cards/shop.php');

// The edit mode's Compare is 0 previous period, 1 last year, 2 off; the
// pipeline, Visitor Summaries and Ecommerce Summary cards read it alike.
function test_dashboard_v2_compare_means_the_same_on_every_card()
{
	$now = mktime(15, 0, 0, 3, 10, 2026);
	$midnight = mktime(0, 0, 0, 3, 10, 2026);

	$pipe = pg_dashboard_v2_pipeline_window(1, 0, $now);
	pg_assert_same($pipe['start'], $pipe['before'][1], 'pipeline: 0 ends where the period starts');
	pg_assert_same('2026-02-25', pg_dashboard_v2_visitor_dates(1, 0, $now)['compare'][0], 'visitors: 0 is the period before');
	pg_assert_same(mktime(0, 0, 0, 2, 25, 2026), pg_dashboard_v2_shop_windows(1, 0, $midnight)['before'][0], 'shop: 0 is the period before');

	pg_assert_same(strtotime('-1 year', pg_dashboard_v2_pipeline_window(1, 1, $now)['start']), pg_dashboard_v2_pipeline_window(1, 1, $now)['before'][0], 'pipeline: 1 is a year back');
	pg_assert_same('2025-03-04', pg_dashboard_v2_visitor_dates(1, 1, $now)['compare'][0], 'visitors: 1 is a year back');
	pg_assert_same(mktime(0, 0, 0, 3, 4, 2025), pg_dashboard_v2_shop_windows(1, 1, $midnight)['before'][0], 'shop: 1 is a year back');

	pg_assert_same(null, pg_dashboard_v2_pipeline_window(1, 2, $now)['before'], 'pipeline: 2 is off');
	pg_assert_same(array(), pg_dashboard_v2_visitor_dates(1, 2, $now)['compare'], 'visitors: 2 is off');
}

// Last year has no 29 February: it is set against the 28th, and a period that
// holds it against as many days, none of them twice.
function test_dashboard_v2_last_year_of_a_leap_day()
{
	$now = mktime(15, 0, 0, 2, 29, 2028);
	$midnight = mktime(0, 0, 0, 2, 29, 2028);

	pg_assert_same(array('2027-02-28'), pg_dashboard_v2_visitor_dates(0, 1, $now)['compare'], 'visitors today');
	pg_assert_same(array(mktime(0, 0, 0, 2, 28, 2027), mktime(15, 0, 0, 2, 28, 2027)), pg_dashboard_v2_shop_windows(0, 1, $midnight, $now)['before'], 'shop today so far');
	pg_assert_same(array(mktime(0, 0, 0, 2, 28, 2027), mktime(0, 0, 0, 3, 1, 2027)), pg_dashboard_v2_shop_windows(0, 1, $midnight)['before'], 'shop, whole days');
	pg_assert_same(array(mktime(0, 0, 0, 2, 28, 2027), mktime(15, 0, 0, 2, 28, 2027)), pg_dashboard_v2_pipeline_window(0, 1, $now)['before'], 'pipeline today');

	$after = mktime(15, 0, 0, 3, 2, 2028);
	pg_assert_same(
		array('2027-02-24', '2027-02-25', '2027-02-26', '2027-02-27', '2027-02-28', '2027-03-01', '2027-03-02'),
		pg_dashboard_v2_visitor_dates(1, 1, $after)['compare'],
		'visitors: seven days, 1 March once'
	);
	pg_assert_same(array(mktime(0, 0, 0, 2, 24, 2027), mktime(15, 0, 0, 3, 2, 2027)), pg_dashboard_v2_shop_windows(1, 1, mktime(0, 0, 0, 3, 2, 2028), $after)['before'], 'shop: the same seven days');
	pg_assert_same(array(mktime(0, 0, 0, 2, 24, 2027), mktime(15, 0, 0, 3, 2, 2027)), pg_dashboard_v2_pipeline_window(1, 1, $after)['before'], 'pipeline: the same seven days');
}

// The day before a leap day, and a year that follows a leap year.
function test_dashboard_v2_last_year_beside_a_leap_day()
{
	pg_assert_same(array(mktime(0, 0, 0, 2, 28, 2027), mktime(0, 0, 0, 3, 1, 2027)), pg_dashboard_v2_shop_windows(0, 1, mktime(0, 0, 0, 2, 28, 2028))['before'], '28 February of a leap year');
	pg_assert_same(array(mktime(0, 0, 0, 2, 28, 2028), mktime(0, 0, 0, 2, 29, 2028)), pg_dashboard_v2_shop_windows(0, 1, mktime(0, 0, 0, 2, 28, 2029))['before'], 'one day, not two');

	$now = mktime(15, 0, 0, 3, 2, 2029);
	pg_assert_same(array('2028-02-24', '2028-02-25', '2028-02-26', '2028-02-27', '2028-02-28', '2028-03-01', '2028-03-02'), pg_dashboard_v2_visitor_dates(1, 1, $now)['compare'], 'the same dates');
	pg_assert_same(mktime(0, 0, 0, 2, 24, 2028), pg_dashboard_v2_shop_windows(1, 1, mktime(0, 0, 0, 3, 2, 2029), $now)['before'][0], 'from the same date');
}

function test_dashboard_v2_pipeline_preset_falls_back_to_the_first_default()
{
	pg_assert_same('blog', pg_dashboard_v2_pipeline_preset('blog', true), 'a preset with a line keeps it');
	pg_assert_same('ecommerce', pg_dashboard_v2_pipeline_preset('simple', true), 'Simple takes the shop line with the shop on');
	pg_assert_same('corporate', pg_dashboard_v2_pipeline_preset('simple', false), 'Simple takes the request line without the shop');
	pg_assert_same('corporate', pg_dashboard_v2_pipeline_preset(null, false), 'nothing stored');

	foreach (pg_dashboard_v2_pipeline_presets() as $key => $line) {
		pg_assert_same(4, count($line['steps']), $key . ' has four steps');
		foreach ($line['steps'] as $step) {
			pg_assert_true(isset(pg_dashboard_v2_pipeline_gates()[$step]), $key . ' step ' . $step . ' has a gate');
		}
	}
}

function test_dashboard_v2_pipeline_window_cuts_the_period_in_eight()
{
	$now = mktime(15, 0, 0, 3, 10, 2026);
	$today = pg_dashboard_v2_pipeline_window(0, 0, $now);

	pg_assert_same(mktime(0, 0, 0, 3, 10, 2026), $today['start'], 'today starts at midnight');
	pg_assert_same(9, count($today['edges']), 'nine edges');
	pg_assert_same($now, $today['edges'][8], 'the last edge is now');
	pg_assert_same($today['start'] + 6750, $today['edges'][1], 'equal spans: 15 hours in eight');
	pg_assert_same(array($today['start'] - 15 * 3600, $today['start']), $today['before'], 'the previous period is as long');

	$month = pg_dashboard_v2_pipeline_window(2, 1, $now);
	pg_assert_same(mktime(0, 0, 0, 2, 9, 2026), $month['start'], '30 days count today');
	pg_assert_same(array(mktime(0, 0, 0, 2, 9, 2025), mktime(15, 0, 0, 3, 10, 2025)), $month['before'], 'last year');

	pg_assert_same(null, pg_dashboard_v2_pipeline_window(1, 2, $now)['before'], 'compare off');
}

function test_dashboard_v2_pipeline_sums_sql_leaves_the_last_span_open()
{
	$sql = pg_dashboard_v2_pipeline_sums_sql('t.c', array(10, 20, 30));

	pg_assert_same('SUM(CASE WHEN t.c >= 10 AND t.c < 20 THEN 1 ELSE 0 END) AS s0, SUM(CASE WHEN t.c >= 20 THEN 1 ELSE 0 END) AS s1', $sql, 'two spans');
}

function test_dashboard_v2_pipeline_hours_fall_in_their_span()
{
	$start = mktime(0, 0, 0, 3, 10, 2026);
	$edges = array();
	for ($i = 0; $i <= 8; $i++) {
		$edges[] = $start + $i * 3 * 3600;
	}

	$stats = array(
		'2026-03-09' => array(23 => array('visitors' => 50)),
		'2026-03-10' => array(
			0  => array('visitors' => 1, 'page_views' => 4),
			2  => array('visitors' => 2),
			3  => array('visitors' => 5),
			23 => array('visitors' => 7),
		),
	);

	pg_assert_same(array(3, 5, 0, 0, 0, 0, 0, 7), pg_dashboard_v2_pipeline_hours($stats, $edges, 'visitors'), 'the day before is left out');
	pg_assert_same(array(4, 0, 0, 0, 0, 0, 0, 0), pg_dashboard_v2_pipeline_hours($stats, $edges, 'page_views'), 'a missing column counts nothing');
}

function test_dashboard_v2_pipeline_box_and_flag()
{
	$box = pg_dashboard_v2_pipeline_box('forms', 'Forms', array(1, '2', 0, 4), 'note', 'list.php',
		pg_dashboard_v2_pipeline_flag(1, '{var:1} waiting for approval', 'warn'));

	pg_assert_same('7', $box['value'], 'the figure is the sum of the points');
	pg_assert_same(array(1, 2, 0, 4), $box['points'], 'points are numbers');
	pg_assert_same(array('text' => '1 waiting for approval', 'tone' => 'warn'), $box['flag'], 'the flag');

	pg_assert_same(null, pg_dashboard_v2_pipeline_flag(0, '{var:1} opened', 'warn'), 'no flag for nothing');
	pg_assert_same('2 refund requests', pg_dashboard_v2_pipeline_flag(2, '{var:1} refund request{suffix:1}', 'bad')['text'], 'plural');
	pg_assert_same('12', pg_dashboard_v2_pipeline_box('x', 'X', array(1), '', '', null, 12)['value'], 'a figure of its own');
}

// The Orders box counts what the Ecommerce Summary card and the orders list
// count, complete or exported orders of every type, and its link opens that
// list on the period: a cancelled or counter order no longer made the box
// say 20 where the list it opened showed 17 and the summary 18.
function test_dashboard_v2_pipeline_orders_box_counts_what_its_list_shows()
{
	pg_assert_same("AND status IN ('complete', 'exported')", pg_dashboard_v2_pipeline_orders_sql());

	$url = pg_dashboard_v2_pipeline_orders_url(strtotime('2026-10-31 00:00:00'), strtotime('2026-11-29 15:00:00'));
	parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

	pg_assert_same('view_orders.php', strtok($url, '?'));
	pg_assert_same(array('true', 'complete_or_exported', 'any'), array($query['reset'], $query['status'], $query['type']));
	pg_assert_same(array('10', '31', '2026', '11', '29', '2026'), array($query['start_month'], $query['start_day'], $query['start_year'], $query['stop_month'], $query['stop_day'], $query['stop_year']));
}

// The Carts box counts every cart started in the period, ordered or not (its
// note tells how many are still open); its link opens the Orders list on the
// same period with every status. Before, it opened the list's default month
// whatever the period, and then only the open carts, so "Carts 12" opened a
// list of 2.
function test_dashboard_v2_pipeline_carts_url_holds_the_period()
{
	$url = pg_dashboard_v2_pipeline_carts_url(strtotime('2026-12-02 00:00:00'), strtotime('2026-12-02 15:00:00'));
	parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

	pg_assert_same('view_orders.php', strtok($url, '?'));
	pg_assert_same(array('true', 'any', 'any'), array($query['reset'], $query['status'], $query['type']));
	pg_assert_same(array('12', '02', '2026', '12', '02', '2026'), array($query['start_month'], $query['start_day'], $query['start_year'], $query['stop_month'], $query['stop_day'], $query['stop_year']));
}

// The Delivered box opens the orders list on its Delivered Date filter over
// the same period, every status and type, so the list shows the orders the
// box counts. The Delivered quick filter read the order date instead.
function test_dashboard_v2_pipeline_delivered_url_holds_the_period()
{
	$url = pg_dashboard_v2_pipeline_delivered_url(strtotime('2026-11-20 00:00:00'), strtotime('2026-12-19 15:00:00'));
	parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

	pg_assert_same('view_orders.php', strtok($url, '?'));
	pg_assert_same(array('true', 'any', 'any', 'true', 'delivered_date'), array($query['reset'], $query['status'], $query['type'], $query['advanced_filters'], $query['date_type']));
	pg_assert_false(isset($query['quick']), 'no quick filter: it would drop an order not delivered at every address');
	pg_assert_same(array('11', '20', '2026', '12', '19', '2026'), array($query['start_month'], $query['start_day'], $query['start_year'], $query['stop_month'], $query['stop_day'], $query['stop_year']));
}

// The Visits and Page views boxes open Visitors over time for the card's
// period: today, 7 or 30 days.
function test_dashboard_v2_pipeline_visit_boxes_open_visitors_over_time()
{
	$now = mktime(15, 0, 0, 3, 10, 2026);
	pg_assert_same('view_visitor_report.php?ready=visitors_over_time&p=today', pg_dashboard_v2_pipeline_visits_url(pg_dashboard_v2_pipeline_window(0, 0, $now)), 'today');
	pg_assert_same('view_visitor_report.php?ready=visitors_over_time&p=7d', pg_dashboard_v2_pipeline_visits_url(pg_dashboard_v2_pipeline_window(1, 0, $now)), '7 days');
	pg_assert_same('view_visitor_report.php?ready=visitors_over_time&p=30d', pg_dashboard_v2_pipeline_visits_url(pg_dashboard_v2_pipeline_window(2, 0, $now)), '30 days');

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/cards/pipeline.php');
	pg_assert_true(strpos($source, 'view_visitor_reports.php') === false, 'no box opens the saved reports list');
}
