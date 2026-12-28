<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for "Visitors by kind" (includes/fn/event_visitors.php): the month a
 * piece counts in, refunds and cancelled orders, people against pieces, a
 * series, whose events are shown, the months of the picker and the API's
 * route. The figures are read over an in-memory database
 * (tests/helpers/event_visitors_run.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/event_visitors.php');

function event_visitors_test_run()
{
	static $run = null;

	if ($run === null) {
		$output = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/event_visitors_run.php') . ' 2>&1');
		$parts = explode('@@RESULT@@', $output);
		$run = (count($parts) === 2) ? json_decode($parts[1], true) : null;
		pg_assert_true(is_array($run), 'the stories run: ' . substr($output, 0, 800));
	}

	return $run;
}

function test_event_visitors_counts_by_the_day_of_the_visit()
{
	$run = event_visitors_test_run();

	pg_assert_same(array(array(), array(), array(0, 0, 0), array()), $run['empty']);
	pg_assert_same(array('1/1 3 1 1', '1/2 1 0 4', '2/1 2 0 0'), $run['march'][0], 'sold, refunded and people; a family is one piece and four people, an open return and a cancelled order count nothing');
	pg_assert_same(array('Adult 5 1 1', 'Family 1 0 4'), $run['march'][1], 'both events\' adults are one kind, named without its markup');
	pg_assert_same(array(6, 1, 5), $run['march'][2]);
	pg_assert_same(array('1/1 4 0 4'), $run['april'][0], 'the same event\'s date in the next month');
}

function test_event_visitors_one_event_and_only_those_allowed()
{
	$run = event_visitors_test_run();

	pg_assert_same(array(array('2/1 2 0 0'), array(1, 2)), array($run['one event'][0], $run['one event'][3]), 'the others stay to be chosen');
	pg_assert_same(array(array('2/1 2 0 0'), array(2)), array($run['not allowed'][0], $run['not allowed'][3]));
}

function test_event_visitors_a_series_is_sold_once_and_entered_each_time()
{
	pg_assert_same(array(array('3/1 2 0 2'), array('3/1 0 0 1')), event_visitors_test_run()['series']);
}

function test_event_visitors_month()
{
	pg_assert_same(array('value' => '2028-02', 'from' => '2028-02-01', 'to' => '2028-02-29', 'read' => true), pg_event_visitors_month('2028-02', '2026-12-27'));

	foreach (array(null, '', '2026-13', '2026-1', "2026-01\n", '0000-01', array('2026-01')) as $wrong) {
		$month = pg_event_visitors_month($wrong, '2026-12-27');
		pg_assert_same(array('2026-12', false), array($month['value'], $month['read']));
	}

	$months = pg_event_visitors_months('2026-12', '2026-12-27');
	pg_assert_same(array(37, '2027-12', '2024-12'), array(count($months), $months[0], pg_test_last($months)));
	pg_assert_same('2020-01', pg_test_last(pg_event_visitors_months('2020-01', '2026-12-27')), 'a month asked for by its address stays chosen');
	pg_assert_same('2027-01', pg_event_visitors_months('2026-01', '2026-01-31')[0]);
}

function pg_test_last(array $list)
{
	return end($list);
}

function test_event_visitors_csv_names_are_text()
{
	pg_assert_same(array('\'=SUM(A1) "x"', 'Adult', 3, 1, 2), pg_event_visitors_csv_row(array('event' => 'plain', 'event_label' => '=SUM(A1) "x"', 'kind' => 'Adult', 'sold' => 3, 'refunded' => 1, 'people' => 2)), 'no formula, and quotes left to the writer');
}

function test_event_visitors_tells_events_of_one_name_apart()
{
	$event = function ($name, $start) {
		return array('name' => $name, 'start_time' => $start);
	};
	$hour = function ($event) {
		return substr($event['start_time'], 11, 5);
	};
	$date = function ($event) {
		return substr($event['start_time'], 0, 10);
	};

	pg_assert_same(array(1 => 'Aurora, 16:00', 2 => 'Aurora, 20:30', 3 => 'Cobalt'), pg_event_visitors_labels(array(
		1 => $event('Aurora', '2026-12-28 16:00:00'),
		2 => $event('Aurora', '2026-12-28 20:30:00'),
		3 => $event('Cobalt', '2026-12-28 20:30:00'),
	), $hour, $date), 'a film shown twice a day; a name that stands alone is left');
	pg_assert_same(array(1 => 'Aurora, 16:00, 2026-12-28', 4 => 'Aurora, 16:00, 2027-01-04', 5 => 'Aurora, 20:30', 7 => 'Yoga, 09:00, 2027-01-04 (#7)', 9 => 'Yoga, 09:00, 2027-01-04 (#9)'), pg_event_visitors_labels(array(
		1 => $event('Aurora', '2026-12-28 16:00:00'),
		4 => $event('Aurora', '2027-01-04 16:00:00'),
		5 => $event('Aurora', '2026-12-28 20:30:00'),
		7 => $event('Yoga', '2027-01-04 09:00:00'),
		9 => $event('Yoga', '2027-01-04 09:00:00'),
	), $hour, $date), 'the first date, then the number, where the hour is the same');
	pg_assert_same(array(), pg_event_visitors_labels(array(), $hour, $date));

	$api = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/api/resources/event_tickets.php');
	pg_assert_contains("'event_name' => \$line['event'],", $api, 'the API gives the event\'s own name beside its id');
}

function test_event_visitors_api_route()
{
	$schema = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/api/schema.php');
	$at = strpos($schema, "'calendars.visitors'");
	pg_assert_true($at !== false);
	pg_assert_contains("'scope'   => 'orders:read'", substr($schema, $at, 260), 'sales figures ask for the orders right, as an event\'s tickets do');
}
