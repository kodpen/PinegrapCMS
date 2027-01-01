<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for an event's places left after its size or its limit changed with
 * tickets sold: what the event has less what its living orders hold. The writes run over an in-memory database
 * (tests/helpers/event_places_resized_run.php).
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

function event_places_resized_test_run()
{
	static $run = null;

	if ($run === null) {
		$output = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/event_places_resized_run.php') . ' 2>&1');
		$parts = explode('@@RESULT@@', $output);
		$run = (count($parts) === 2) ? json_decode($parts[1], true) : null;
		pg_assert_true(is_array($run), 'the stories run: ' . substr($output, 0, 800));
	}

	return $run;
}

function test_event_places_resized_smaller_than_sold()
{
	$run = event_places_resized_test_run();

	pg_assert_same(array(0, array(1, 1, 1, 1, 1, 0, 0, 0), 0, array(), 0, 0, 1, 2, array(1, 1, 1, 1, 1, 1, 1, 0)), $run['smaller'], 'no cancel sells a place the event no longer has');
	pg_assert_same(array(1, array(1, 1, 1, 1, 1, 1, 1, 1), 2), $run['larger again'], 'an event that grew covers its orders first');
	pg_assert_same(array(0, 5, 4, 8, 5), $run['typed'], 'the same with the places left typed');
	pg_assert_same(array(1, 12, 12), $run['added by hand'], 'places added by hand make no order short');
	pg_assert_same(array(0, array(4, 2), 2, array(4, 4)), $run['family'], 'a ticket of four places keeps a part of them');
	pg_assert_same(array(4, array(2)), $run['other change'], 'a save of anything else moves no place');
}

function test_event_places_resized_limit_switched_on_again()
{
	$run = event_places_resized_test_run();

	pg_assert_same(array(4, 7, null, array(), 8), $run['limit again'], 'each date is counted from its orders');
	pg_assert_same(array(0, 0, 10), $run['limit over'], 'more sold than the event has');
	pg_assert_same(array(0, array(6), 4), $run['limit family'], 'a line left with a part of its places keeps the size of its pieces');
	pg_assert_same(3, $run['limit typed'], 'a number typed in the save stands');
}

function test_event_places_resized_limit_switched_off_tells_the_waiting()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/calendar_event_places.php');
	$limited = array('reservations' => '1', 'limit_reservations' => '1');

	pg_assert_true(pg_calendar_event_places_unlimited($limited, array('limit_reservations' => '0') + $limited), 'a full date can be reserved again');
	pg_assert_false(pg_calendar_event_places_unlimited($limited, $limited), 'nothing changed');
	pg_assert_false(pg_calendar_event_places_unlimited(array('limit_reservations' => '0') + $limited, $limited), 'the limit switched on');
	pg_assert_false(pg_calendar_event_places_unlimited($limited, array('reservations' => '0', 'limit_reservations' => '0')), 'reservations switched off');
	pg_assert_true((bool) preg_match('/pg_calendar_event_places_unlimited\([^{]+\{\s*pg_event_ticket_kinds_told\(/', pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_calendar_event.php')), 'Edit Event tells them');
}

function test_event_places_resized_doors()
{
	$edit = pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_calendar_event.php');

	pg_assert_true(strpos($edit, 'pg_calendar_event_places_left(') < strpos($edit, 'pg_calendar_event_spots_follow('), 'Edit Event reads the places before its save');
	pg_assert_true(strpos($edit, 'pg_calendar_event_spots_follow(') < strpos($edit, 'pg_calendar_event_places_settle('), 'and settles them after every other write');
}
