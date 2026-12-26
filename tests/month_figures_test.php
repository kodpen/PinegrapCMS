<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * One month's figures in every place: the Order Report opens on the range its
 * address names, the totals that keep the refunded money say so, the orders
 * list names the figures that are not the period's and its period on paper.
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

function _month_figures_source($path)
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $path);
}

// The range the Order Report holds after an opening: its own lines, run with
// the address ($get) and the range the session held before.
function _month_figures_report_range(array $get, $stored)
{
	$source = _month_figures_source('view_order_report.php');
	$start = strpos($source, "if ((isset(\$_SESSION['software']['ecommerce']['view_order_report'][\$session_index]['start_month']) == false)");
	$end = strpos($source, '// The arrows of the year unit step from');
	pg_assert_true(($start !== false) && ($end !== false) && ($start < $end), 'the lines that pick the range');

	$get_before = $_GET;
	$session_before = $_SESSION ?? null;
	$_GET = $get;
	$_SESSION = array('software' => array('ecommerce' => array('view_order_report' => ($stored === null) ? array() : array(0 => $stored))));

	$run = function ($code, $session_index, $report_now) {
		eval($code);

		return $_SESSION['software']['ecommerce']['view_order_report'][$session_index];
	};

	try {
		$range = $run(substr($source, $start, $end - $start), 0, mktime(12, 0, 0, 12, 23, 2026));
	} finally {
		$_GET = $get_before;
		$_SESSION = $session_before;
	}

	return $range['start_year'] . '-' . $range['start_month'] . '-' . $range['start_day']
		. ' ' . $range['stop_year'] . '-' . $range['stop_month'] . '-' . $range['stop_day'];
}

function test_month_figures_order_report_opens_on_the_asked_range()
{
	$october = array('start_month' => '10', 'start_day' => '01', 'start_year' => '2026', 'stop_month' => '10', 'stop_day' => '31', 'stop_year' => '2026');
	$september = array('start_month' => '09', 'start_day' => '01', 'start_year' => '2026', 'stop_month' => '09', 'stop_day' => '30', 'stop_year' => '2026');
	$impossible = array('start_month' => '13') + $october;

	pg_assert_same('2026-10-01 2026-10-31', _month_figures_report_range($october, null), 'the first opening in a session');
	pg_assert_same('2026-10-01 2026-10-31', _month_figures_report_range($october, $september), 'a later opening');
	pg_assert_same('2026-11-22 2026-12-23', _month_figures_report_range(array(), null), 'no range asked: the default');
	pg_assert_same('2026-11-22 2026-12-23', _month_figures_report_range($impossible, null), 'no real date: the default');
	pg_assert_same('2026-09-01 2026-09-30', _month_figures_report_range($impossible, $september), 'no real date: the range kept');
}

function test_month_figures_refunded_part_of_a_total()
{
	pg_assert_same('GREATEST(0, LEAST(CAST(orders.total AS SIGNED), CAST(COALESCE(orders.refunded_amount, 0) AS SIGNED)))', pg_customer_value_order_refunded_sql('orders', true), 'never more than the order');
	pg_assert_same('0', pg_customer_value_order_refunded_sql('orders', false), 'a store without the column');

	pg_assert_same('', pg_order_list_refunded_note_html(144866, 0), 'nothing refunded, no sentence');
	$note = pg_order_list_refunded_note_html(144866, 11900);
	pg_assert_contains(prepare_amount(119), $note, 'what is still in the total');
	pg_assert_contains(prepare_amount(1329.66), $note, 'what is left without it');
	pg_assert_contains('<p class="pg-text-meta fg-secondary', $note, 'a line of its own');
}

// The two screens whose total keeps the refunded money read it over the very
// orders they add up, in base units.
function test_month_figures_screens_say_what_the_total_holds()
{
	$orders = _month_figures_source('view_orders.php');
	$figures = _month_figures_source('includes/fn/order_list_figures.php');
	pg_assert_contains("pg_order_base_sql(\$refunded) . \" AS refunded", $figures, 'orders list, beside the total of the same order');
	pg_assert_contains("\$refunded = pg_customer_value_order_refunded_sql('orders', pg_schema_has('orders', 'refunded_amount'));", $figures, 'the refund kept on the order');
	pg_assert_contains("pg_order_list_refunded_note_html(\$filter_totals_minor, \$list_figures['refunded'])", $orders, 'printed on the list');

	$report = _month_figures_source('view_order_report.php');
	pg_assert_contains("SUM(\" . pg_order_base_sql(pg_customer_value_order_refunded_sql('orders', pg_schema_has('orders', 'refunded_amount'))) . \")", $report, 'Order Report');
	pg_assert_contains('pg_order_list_refunded_note_html($grand_total, ', $report, 'printed on the report');
}

// The first tile of the orders list is no figure of the period beside it.
function test_month_figures_online_total_says_all_time()
{
	$orders = _month_figures_source('view_orders.php');
	pg_assert_contains("\$strip_cell(\$online_orders_total_all, h(lang('Total Sales Amount')) . ' (' . h(lang('Online, all time')) . ')', '')", $orders, 'all time, in its label');
}

// The period stands in the button bar, which paper leaves out.
function test_month_figures_printed_orders_list_names_its_period()
{
	$orders = _month_figures_source('view_orders.php');
	$start = strpos($orders, '$output_order_stats = \'');
	$end = strpos($orders, '<section class="pg-card pg-figure-strip"', (int) $start);
	pg_assert_contains('<p class="d-none pg-print-block', substr($orders, (int) $start, (int) $end - (int) $start), 'a line for paper above the figures');
	pg_assert_contains("lang('Period')) . ': ' . \$output_date_range_time", substr($orders, (int) $start, (int) $end - (int) $start), 'the period as the button bar names it');
}

// Profitability takes off what return invoices took back, as Profit and loss does.
function test_month_figures_profitability_says_what_its_units_count()
{
	pg_assert_contains("lang('Units are the ones sold, less those a return invoice took back and those refunded before they were sent.')", _month_figures_source('erp_profitability.php'), 'under the tables');
}

// The assistant's sales report hands on the totals as charged.
function test_month_figures_assistant_knows_the_sales_total()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/report_ai.php');
	pg_assert_contains('refunds not taken off', ws_report_ai_catalogue()['sales']['about'], 'what the sales total holds');
}
