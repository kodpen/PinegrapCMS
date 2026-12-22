<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the period the Order Report opens on
 * (pg_order_report_default_range(), includes/fn/order_report.php): it starts
 * 31 calendar days before today, also when the clocks changed in between.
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

// The default period at a local time of $zone, as 'start stop'.
function _order_report_default_period_at($zone, $local)
{
	$before = date_default_timezone_get();
	date_default_timezone_set($zone);

	try {
		$range = pg_order_report_default_range(strtotime($local));
	} finally {
		date_default_timezone_set($before);
	}

	pg_assert_same(
		array('start_month', 'start_day', 'start_year', 'stop_month', 'stop_day', 'stop_year'),
		array_keys($range),
		'the six parts the session keeps'
	);

	return $range['start_year'] . '-' . $range['start_month'] . '-' . $range['start_day']
		. ' ' . $range['stop_year'] . '-' . $range['stop_month'] . '-' . $range['stop_day'];
}

// Northern half: forward on 2026-03-29, back on 2026-10-25.
function test_order_report_default_period_across_berlin_changes()
{
	pg_assert_same('2026-03-10 2026-04-10', _order_report_default_period_at('Europe/Berlin', '2026-04-10 00:30:00'), 'after the clocks went forward, just after midnight');
	pg_assert_same('2026-03-10 2026-04-10', _order_report_default_period_at('Europe/Berlin', '2026-04-10 23:30:00'), 'the same day, before midnight');
	pg_assert_same('2026-10-10 2026-11-10', _order_report_default_period_at('Europe/Berlin', '2026-11-10 23:30:00'), 'after the clocks went back, before midnight');
	pg_assert_same('2026-10-10 2026-11-10', _order_report_default_period_at('Europe/Berlin', '2026-11-10 00:30:00'), 'the same day, just after midnight');
}

// Southern half: back on 2026-04-05, forward on 2026-10-04.
function test_order_report_default_period_across_sydney_changes()
{
	pg_assert_same('2026-03-20 2026-04-20', _order_report_default_period_at('Australia/Sydney', '2026-04-20 23:30:00'), 'after the clocks went back, before midnight');
	pg_assert_same('2026-09-19 2026-10-20', _order_report_default_period_at('Australia/Sydney', '2026-10-20 00:30:00'), 'after the clocks went forward, just after midnight');
}

function test_order_report_default_period_without_a_change()
{
	pg_assert_same('2025-12-15 2026-01-15', _order_report_default_period_at('UTC', '2026-01-15 12:00:00'), 'across the year end');
	pg_assert_same('2028-02-01 2028-03-03', _order_report_default_period_at('UTC', '2028-03-03 00:00:00'), 'across a leap day');
}

// The screen reads the clock once for the default period and its links.
function test_order_report_screen_reads_one_moment()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/view_order_report.php');
	$start = strpos($source, '$report_now = time();');
	$end = strpos($source, '$site_time_from = $start_timestamp;');

	pg_assert_true(($start !== false) && ($end !== false) && ($start < $end), 'the date changer block');

	$block = substr($source, $start, $end - $start);

	pg_assert_contains('= pg_order_report_default_range($report_now);', $block, 'the default period');
	pg_assert_same(1, preg_match_all('/\btime\(\)/', $block), 'the clock is read once');
	pg_assert_same(0, preg_match("/date\('[a-zA-Z]'\)/", $block), 'no date() of its own moment');
	pg_assert_same(0, substr_count($source, '2678400'), 'no fixed seconds');
}
