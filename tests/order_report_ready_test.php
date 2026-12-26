<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the ready reports (includes/fn/ready_reports.php): the
 * registry's shape, reading the address parameter, and sales by region
 * counting what the dashboard's Sales map card counts.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/clock_turn.php');
require_once(__DIR__ . '/helpers/source_reader.php');
require_once(PG_FUNCTIONS_DIR . '/includes/sales_map.php');

// Every entry carries its key, screen, title, levels, filters and period.
function test_ready_reports_registry_shape()
{
	$reports = pg_ready_reports();

	pg_assert_true(count($reports) > 0, 'at least one entry');

	foreach ($reports as $key => $report) {
		pg_assert_same($key, $report['key'], $key . ' key');
		pg_assert_true(in_array($report['screen'], array('order_report', 'visitor_report'), true), $key . ' screen');
		pg_assert_true(is_string($report['title']) && ($report['title'] !== ''), $key . ' title');
		pg_assert_true(is_array($report['levels']) && (count($report['levels']) >= 1) && (count($report['levels']) <= 3), $key . ' one to three levels');

		foreach ($report['levels'] as $level) {
			pg_assert_same(array('by', 'order'), array_keys($level), $key . ' level');
			$orders = ($report['screen'] === 'order_report')
				? array('alphabet', 'number of orders', 'total')
				: array('alphabet', 'number of visitors', 'number of page views', 'order total');
			pg_assert_true(in_array($level['order'], $orders, true), $key . ' order by');
		}

		foreach ($report['filters'] as $filter) {
			pg_assert_same(array('field', 'operator', 'value'), array_keys($filter), $key . ' filter');
		}

		pg_assert_true(is_int($report['period']) && ($report['period'] >= 0), $key . ' period');
	}
}

// A known key opens its entry; anything else opens the plain new report.
function test_ready_report_requested_reads_the_parameter()
{
	$report = pg_ready_report_requested('sales_by_region', 'order_report');

	pg_assert_same('sales_by_region', $report['key'] ?? null, 'a known key');
	pg_assert_same(null, pg_ready_report_requested('nope', 'order_report'), 'an unknown key');
	pg_assert_same(null, pg_ready_report_requested('', 'order_report'), 'empty');
	pg_assert_same(null, pg_ready_report_requested(null, 'order_report'), 'not sent');
	pg_assert_same(null, pg_ready_report_requested(array('sales_by_region'), 'order_report'), 'an array (?ready[]=x)');
	pg_assert_same(null, pg_ready_report_requested('Sales_By_Region', 'order_report'), 'keys are exact');
	pg_assert_same(null, pg_ready_report_requested('sales_by_region', 'visitor_report'), 'another screen');
}

// Every entry's levels are levels the order report offers.
function test_ready_reports_levels_exist_on_the_screen()
{
	$screens = array(
		'order_report' => (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/view_order_report.php'),
		'visitor_report' => (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/view_visitor_report.php'),
	);

	foreach (pg_ready_reports() as $key => $report) {
		$screen = $screens[$report['screen']];

		foreach ($report['levels'] as $level) {
			pg_assert_true(strpos($screen, "] = '" . $level['by'] . "';") !== false, $key . ': ' . $level['by'] . ' is a level of the screen');
		}

		if ($report['screen'] === 'order_report') {
			pg_assert_same(pg_order_report_default_filters(), $report['filters'], $key . ': the orders the shop cards sum');
		}
	}

	pg_assert_same(array('sales_by_region', 'sales_over_time', 'sales_by_payment_method', 'sales_by_source', 'sales_by_offer'), array_keys(array_filter(pg_ready_reports(), function ($report) {
		return $report['screen'] === 'order_report';
	})));
	pg_assert_same(array('year', 'month', 'day'), array_column(pg_ready_reports()['sales_over_time']['levels'], 'by'));
	pg_assert_same(array('payment_method'), array_column(pg_ready_reports()['sales_by_payment_method']['levels'], 'by'));
	pg_assert_same(array('utm_source'), array_column(pg_ready_reports()['sales_by_source']['levels'], 'by'));
	pg_assert_same(array('offer'), array_column(pg_ready_reports()['sales_by_offer']['levels'], 'by'));
}

// A period from the address: digits only, 1 to 366; anything else is the
// entry's own.
function test_ready_report_days_reads_only_a_day_count()
{
	pg_assert_same(1, pg_ready_report_days('1'));
	pg_assert_same(7, pg_ready_report_days('7'));
	pg_assert_same(366, pg_ready_report_days('366'));
	pg_assert_same(7, pg_ready_report_days(7));

	foreach (array(null, '', '0', '367', '-7', '7.5', ' 7', '7 ', '1e2', '0x1', '0007', array('7'), true, 7.0) as $bad) {
		pg_assert_same(0, pg_ready_report_days($bad), var_export($bad, true));
	}
}

// The days given replace the entry's period in the date changer's range,
// which ends today; the filters carry no order date, so the report shows its
// period and the period control as every order report does.
function test_ready_report_range_takes_the_days_given()
{
	$report = pg_ready_reports()['sales_over_time'];
	$now = strtotime('2026-11-15 15:00:00');
	$part = function ($date) {
		return array(
			'start_month' => substr($date[0], 5, 2), 'start_day' => substr($date[0], 8, 2), 'start_year' => substr($date[0], 0, 4),
			'stop_month' => substr($date[1], 5, 2), 'stop_day' => substr($date[1], 8, 2), 'stop_year' => substr($date[1], 0, 4),
		);
	};

	pg_assert_same($part(array('2026-11-15', '2026-11-15')), pg_ready_report_range($report, 1, $now), 'today');
	pg_assert_same($part(array('2026-11-09', '2026-11-15')), pg_ready_report_range($report, 7, $now), 'a week');
	pg_assert_same($part(array('2026-10-17', '2026-11-15')), pg_ready_report_range($report, 0, $now), 'its own 30 days');
	pg_assert_same($part(array('2025-12-31', '2026-01-01')), pg_ready_report_range($report, 2, strtotime('2026-01-01 00:10:00')), 'across a year');

	foreach (pg_ready_reports() as $key => $entry) {
		foreach (pg_ready_report_filters($entry) as $filter) {
			pg_assert_true($filter['field'] !== 'order_date', $key . ': no order date filter');
		}
	}
}

// The strip lists the screen's ready reports whose levels it offers.
function test_ready_report_strip()
{
	$levels = array('year', 'month', 'day', 'billing_country', 'billing_state', 'payment_method', 'utm_source');
	$strip = pg_ready_report_strip('order_report', $levels, 'sales_by_source');

	pg_assert_same(array('sales_by_region', 'sales_over_time', 'sales_by_payment_method', 'sales_by_source'), array_column($strip, 'key'));
	pg_assert_same(array(false, false, false, true), array_column($strip, 'current'));
	pg_assert_same('view_order_report.php?ready=sales_by_payment_method', $strip[2]['url']);
	pg_assert_same('Sales by payment method', $strip[2]['title']);

	$without = pg_ready_report_strip('order_report', array('year', 'month', 'day', 'payment_method'));

	pg_assert_same(array('sales_over_time', 'sales_by_payment_method'), array_column($without, 'key'), 'only those the levels can give');
	pg_assert_same(array('visitors_over_time'), array_column(pg_ready_report_strip('visitor_report', $levels), 'key'), 'another screen: its own entries only');
}

// Sales by region: billing country, then billing state, both by total, so
// both of the card's views (its home country's regions, or its countries)
// are in the report; the billing state level exists on the screen already.
function test_ready_report_sales_by_region_levels()
{
	$report = pg_ready_reports()['sales_by_region'];

	pg_assert_same(array('billing_country', 'billing_state'), array_column($report['levels'], 'by'));
	pg_assert_same(array('total', 'total'), array_column($report['levels'], 'order'));

	$screen = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/view_order_report.php');

	pg_assert_contains("\$summarize_by_options[lang('Billing State')] = 'billing_state';", $screen, 'billing state level');
	pg_assert_contains("\$summarize_by_options[lang('Billing Country')] = 'billing_country';", $screen, 'billing country level');

	// The card reads the same two columns.
	$map = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/sales_map.php');

	pg_assert_contains("orders.billing_country,\n            orders.billing_state,", $map, 'the card groups by the billing address');
}

// The card sums orders complete or exported; the entry leaves out the
// other two statuses an order can have.
function test_ready_report_sales_by_region_counts_the_cards_orders()
{
	$report = pg_ready_reports()['sales_by_region'];
	$map = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/sales_map.php');

	pg_assert_contains("WHERE orders.status IN ('complete', 'exported')", $map, 'the card\'s statuses');

	$statuses = array('incomplete', 'complete', 'exported', 'cancelled');
	$kept = array();

	foreach ($statuses as $status) {
		$keep = true;

		foreach ($report['filters'] as $filter) {
			pg_assert_same('order_status', $filter['field'], 'status filters only');
			pg_assert_same('is not equal to', $filter['operator']);

			if ($filter['value'] === $status) {
				$keep = false;
			}
		}

		if ($keep) {
			$kept[] = $status;
		}
	}

	pg_assert_same(array('complete', 'exported'), $kept, 'the orders the card sums');
}

// Last 30 days: the order date from 29 days before today, as the card's
// d30 period starts at today's midnight minus 29 days.
function test_ready_report_sales_by_region_period()
{
	$report = pg_ready_reports()['sales_by_region'];

	pg_assert_same(30, $report['period']);

	$filters = pg_ready_report_filters($report);

	pg_assert_same(count($report['filters']), count($filters), 'the period is no filter');

	// The date changer counts from the range's first day at midnight in the
	// site's time; the card from that same midnight.
	list($today, $card_from, $range) = pg_test_in_one(PG_TEST_ONE_DAY, function () use ($report) {
		return array(date('Y-m-d'), pg_sales_map_periods()['d30']['from'], pg_ready_report_range($report));
	});

	pg_assert_same($card_from, mktime(0, 0, 0, (int) $range['start_month'], (int) $range['start_day'], (int) $range['start_year']), 'the first moment counted');
	pg_assert_same($today, $range['stop_year'] . '-' . $range['stop_month'] . '-' . $range['stop_day'], 'through today');

	// Late in the evening and early in the morning, and over a clock change.
	$zone = date_default_timezone_get();
	date_default_timezone_set('Europe/Berlin');

	foreach (array('2026-03-30 00:10:00', '2026-03-30 23:50:00', '2026-11-11 12:00:00') as $now_text) {
		$now = strtotime($now_text);
		$range = pg_ready_report_range($report, 0, $now);

		pg_assert_same(date('Y-m-d', strtotime('-29 days', strtotime(date('Y-m-d', $now)))), $range['start_year'] . '-' . $range['start_month'] . '-' . $range['start_day'], $now_text);
	}

	date_default_timezone_set($zone);

	// Statuses come through as plain filters.
	pg_assert_same('incomplete', $filters[0]['value']);
	pg_assert_same('', $filters[0]['dynamic_value']);
}

function test_ready_report_without_a_period_adds_no_date()
{
	$entry = array('filters' => array(), 'period' => 0);

	pg_assert_same(array(), pg_ready_report_filters($entry));
	pg_assert_same(array(), pg_ready_report_range($entry), 'the range last chosen stays');
}

function test_ready_report_url()
{
	pg_assert_same('view_order_report.php?ready=sales_by_region', pg_ready_report_url('sales_by_region'));
	pg_assert_same('view_order_report.php?ready=sales_over_time&days=7', pg_ready_report_url('sales_over_time', 7));
	pg_assert_same('view_order_report.php?ready=sales_over_time', pg_ready_report_url('sales_over_time', 0));
}

// The screen reads ?ready= only for a new report and fills its form from the
// entry, filters with their dynamic values; otherwise the plain defaults.
function test_order_report_screen_opens_a_ready_report()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/view_order_report.php');

	pg_assert_contains("\$ready_report = isset(\$_GET['id']) ? null : pg_ready_report_requested(\$_GET['ready'] ?? null, 'order_report');", $source, 'read once, an id wins');

	$start = strpos($source, "if ((isset(\$_GET['id']) == false) && !\$form_submitted) {");
	$end = strpos($source, "\$liveform->assign_field_value('last_filter_number', (string) \$default_filter_number);");

	pg_assert_true(($start !== false) && ($end !== false) && ($start < $end), 'the new report block');

	$block = substr($source, $start, $end - $start);

	pg_assert_contains('if ($ready_report !== null) {', $block);
	pg_assert_contains("\$liveform->assign_field_value('summarize_by_' . \$level, \$ready_report['levels'][\$level - 1]['by'] ?? '');", $block, 'levels');
	pg_assert_contains("\$liveform->assign_field_value('order_by_' . \$level, \$ready_report['levels'][\$level - 1]['order'] ?? '');", $block, 'order by');
	pg_assert_contains('$default_filters = pg_ready_report_filters($ready_report);', $block, 'filters and period');
	pg_assert_contains('$default_filters = pg_order_report_default_filters();', $block, 'the plain new report keeps its defaults');
	pg_assert_contains("\$liveform->assign_field_value('summarize_by_1', 'year');", $block, 'the plain new report keeps year, month, day');
	pg_assert_contains("'_dynamic_value', \$default_filter['dynamic_value'] ?? '');", $block, 'dynamic value');
	pg_assert_contains("'_dynamic_value_attribute', \$default_filter['dynamic_value_attribute'] ?? '');", $block, 'day count');

	// The period goes into the date changer's range, which a step of its
	// arrows (start_month in the address) then moves; its links keep the key.
	pg_assert_contains("if ((\$ready_report !== null) && !isset(\$_GET['start_month'])) {", $source, 'the range set on opening');
	pg_assert_contains('$ready_range = pg_ready_report_range($ready_report, $ready_days, $report_now);', $source);
	pg_assert_contains("\$output_date_changer_query_string_id = '&ready=' . rawurlencode(\$ready_report['key']);", $source, 'the arrows keep the ready report');
}

// The Sales map card's "See all" names the ready report; each place's own
// link still opens the orders list.
function test_sales_map_card_see_all_opens_sales_by_region()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/cards/salesmap.php');

	pg_assert_contains("'url'        => pg_ready_report_url('sales_by_region'),", $source);
	pg_assert_same(0, substr_count($source, "'view_order_report.php'"), 'no plain new report link');
	pg_assert_contains('pg_sales_map_orders_url(', $source, 'places keep their orders link');
	pg_assert_true(isset(pg_ready_reports()['sales_by_region']), 'the key exists');
}

// The screen reads the day count only with a ready report, draws the strip
// over the report, and a Save of a ready report inserts a new report: the
// form posts no id and no ready key, and the saved report opens by its id.
function test_order_report_screen_strip_days_and_save()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/view_order_report.php');

	pg_assert_contains("\$ready_days = (\$ready_report === null) ? 0 : pg_ready_report_days(\$_GET['days'] ?? null);", $source);
	pg_assert_contains('$default_filters = pg_ready_report_filters($ready_report);', $source);
	pg_assert_contains("\$ready_strip = pg_ready_report_strip('order_report', array_values(array_filter(\$summarize_by_options, function (\$value) {", $source);
	pg_assert_contains('class="pg-seg-item\' . ($ready_item[\'current\'] ? \' is-active" aria-current="page"\'', $source, 'the open one is marked');
	pg_assert_contains('<nav class="pg-report-strip" aria-label="\' . h(lang(\'Ready reports\')) . \'"><span class="pg-report-label" aria-hidden="true">\' . h(lang(\'Ready reports\')) . \'</span><div class="pg-seg">', $source, 'a named segmented row that wraps on a phone');

	$toolbar = strpos($source, "    ' . \$output_edit_button . '\n    ' . \$output_ready_strip . '\n");
	pg_assert_true($toolbar !== false, 'the strip sits under the toolbar');

	pg_assert_contains('<form name="form" id="edit_form" action="view_order_report.php" method="post">', $source, 'no ready key in the form address');
	pg_assert_false(strpos($source, "'name'=>'ready'") !== false, 'no ready field in the form');
	pg_assert_contains("\$output_hidden_id_field = \$liveform->output_field(array('type'=>'hidden', 'name'=>'id', 'value'=>\$_GET['id']));", $source, 'the id is posted only for a saved report');
	pg_assert_contains("if (\$liveform->field_in_session('id') == false) {\n            \$query =\n                \"INSERT INTO order_reports (", $source, 'without an id a Save inserts a new report');
}

// A new report saved keeps the period that was on screen: the new report's
// range sits under index 0 and the saved one is read under its id, so the
// "results appear below" after Save were of the default 31 days, not of the
// ready report's days or the range the arrows had reached.
function test_order_report_saved_range_keeps_the_period_on_screen()
{
	$range = array('start_month' => '12', 'start_day' => '06', 'start_year' => '2026', 'stop_month' => '12', 'stop_day' => '12', 'stop_year' => '2026');

	pg_assert_same(array(0 => $range, 41 => $range), pg_order_report_saved_range(array(0 => $range), 41), 'carried to the new id');
	pg_assert_same(array(), pg_order_report_saved_range(array(), 41), 'nothing on screen, nothing carried');
	pg_assert_same(array(0 => $range), pg_order_report_saved_range(array(0 => $range), 0), 'no id, nothing changes');
	pg_assert_same(array(), pg_order_report_saved_range(null, 41), 'no session yet');

	$src = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/view_order_report.php');
	pg_assert_true(strpos($src, "\$_SESSION['software']['ecommerce']['view_order_report'] = pg_order_report_saved_range(\$_SESSION['software']['ecommerce']['view_order_report'] ?? array(), \$id);") !== false, 'the screen carries it on create');
}
