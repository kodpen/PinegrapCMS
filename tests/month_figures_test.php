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
