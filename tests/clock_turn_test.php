<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * helpers/clock_turn.php: a run the minute or the day turned in is made
 * again, any other is made once.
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

/** How many runs are made when the clock reads $times one after another. */
function clock_turn_test_runs($seconds, array $times)
{
	$runs = 0;
	$given = pg_test_in_one($seconds, function () use (&$runs) {
		return ++$runs;
	}, function () use (&$times) {
		return (count($times) > 1) ? array_shift($times) : $times[0];
	});
	pg_assert_same($runs, $given, 'the last run is the one given back');

	return $runs;
}

function test_clock_turn_run_is_made_again()
{
	$midnight = gmmktime(0, 0, 0, 12, 26, 2026);

	pg_assert_same(1, clock_turn_test_runs(PG_TEST_ONE_DAY, array($midnight - 9, $midnight - 1)), 'before midnight');
	pg_assert_same(2, clock_turn_test_runs(PG_TEST_ONE_DAY, array($midnight - 1, $midnight, $midnight, $midnight + 1)), 'over midnight');
	pg_assert_same(1, clock_turn_test_runs(PG_TEST_ONE_MINUTE, array($midnight, $midnight + 59)), 'one minute');
	pg_assert_same(2, clock_turn_test_runs(PG_TEST_ONE_MINUTE, array($midnight + 59, $midnight + 60)), 'the minute turned');

	// Midnight in zones half an hour and three quarters off the hour.
	foreach (array('Asia/Kolkata', 'Asia/Kathmandu', 'America/New_York') as $zone) {
		$there = (new DateTime('2026-12-26 00:00:00', new DateTimeZone($zone)))->getTimestamp();
		pg_assert_same(2, clock_turn_test_runs(PG_TEST_ONE_DAY, array($there - 1, $there)), $zone);
	}
}

function test_clock_turn_gives_up_after_five_runs()
{
	pg_assert_same(5, clock_turn_test_runs(PG_TEST_ONE_MINUTE, range(0, 6000, 60)));
}
