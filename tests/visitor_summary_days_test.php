<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the day order of the daily visitor summary in
 * includes/fn/visitor_retention.php: which days a run writes and in what
 * order, when the last two days are written again, and up to which day the
 * summary covers the raw rows without a gap.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Nothing summarized, retention off: yesterday first, then every day back
// to the oldest visit.
function test_visitor_summary_days_due_from_nothing_without_retention()
{
	pg_assert_same(
		array('2026-11-02', '2026-11-01', '2026-10-31', '2026-10-30', '2026-10-29'),
		pg_visitor_summary_days_due(array(), '2026-10-29', '2026-11-02', '', false)
	);
}

// Summarized days are skipped; a hole in the middle is filled on the way back.
function test_visitor_summary_days_due_skips_written_days()
{
	pg_assert_same(
		array('2026-11-02', '2026-10-30'),
		pg_visitor_summary_days_due(array('2026-10-29', '2026-10-31', '2026-11-01'), '2026-10-29', '2026-11-02', '', false)
	);
}

// The last two days are written again when that is due, whether they are
// summarized or not, and first.
function test_visitor_summary_days_due_rewrites_the_last_two_days()
{
	$summarized = array('2026-10-29', '2026-10-30', '2026-10-31', '2026-11-01', '2026-11-02');

	pg_assert_same(array(), pg_visitor_summary_days_due($summarized, '2026-10-29', '2026-11-02', '', false));
	pg_assert_same(
		array('2026-11-02', '2026-11-01'),
		pg_visitor_summary_days_due($summarized, '2026-10-29', '2026-11-02', '', true)
	);
	pg_assert_same(
		array('2026-11-02', '2026-11-01', '2026-10-30'),
		pg_visitor_summary_days_due(array('2026-10-29', '2026-11-01', '2026-11-02', '2026-10-31'), '2026-10-29', '2026-11-02', '', true)
	);
}

// With a retention period, the days the removal waits for come right after
// the recent ones, oldest first; the rest then backwards from yesterday.
function test_visitor_summary_days_due_puts_the_removal_days_first()
{
	pg_assert_same(
		array('2026-11-02', '2026-11-01', '2026-10-25', '2026-10-26', '2026-10-31', '2026-10-30', '2026-10-29', '2026-10-28', '2026-10-27'),
		pg_visitor_summary_days_due(array('2026-10-24'), '2026-10-24', '2026-11-02', '2026-10-27', true)
	);
}

// A site whose first visit is today has no day to write; one whose first
// visit was yesterday writes yesterday alone.
function test_visitor_summary_days_due_on_a_new_site()
{
	pg_assert_same(array(), pg_visitor_summary_days_due(array(), '2026-11-03', '2026-11-02', '', true));
	pg_assert_same(array('2026-11-02'), pg_visitor_summary_days_due(array(), '2026-11-02', '2026-11-02', '', true));
	pg_assert_same(array(), pg_visitor_summary_days_due(array(), '', '2026-11-02', '', true));
}

// The month and year turn, and a daylight saving change, step one calendar day.
function test_visitor_summary_days_due_across_month_and_dst()
{
	$zone = date_default_timezone_get();
	date_default_timezone_set('Europe/Berlin');

	try {
		pg_assert_same(
			array('2026-03-30', '2026-03-29', '2026-03-28'),
			pg_visitor_summary_days_due(array(), '2026-03-28', '2026-03-30', '', false)
		);
		pg_assert_same(
			array('2026-01-01', '2025-12-31'),
			pg_visitor_summary_days_due(array(), '2025-12-31', '2026-01-01', '', false)
		);
	} finally {
		date_default_timezone_set($zone);
	}
}

// The removal may go up to the first day from the oldest visit on that is
// not summarized, and never past the retention boundary.
function test_visitor_summary_covered_until()
{
	pg_assert_same('2026-10-27', pg_visitor_summary_covered_until(array('2026-10-24', '2026-10-25', '2026-10-26', '2026-10-27'), '2026-10-24', '2026-10-27'));
	pg_assert_same('2026-10-25', pg_visitor_summary_covered_until(array('2026-10-24', '2026-10-26'), '2026-10-24', '2026-10-27'));
	pg_assert_same('2026-10-24', pg_visitor_summary_covered_until(array(), '2026-10-24', '2026-10-27'));
	pg_assert_same('2026-10-27', pg_visitor_summary_covered_until(array(), '2026-10-28', '2026-10-27'), 'no visit before the boundary');
	pg_assert_same('2026-10-27', pg_visitor_summary_covered_until(array(), '', '2026-10-27'), 'no visit at all');
}

// The last two days are written again on the first run of a day and then at
// most once an hour.
function test_visitor_summary_recent_due()
{
	$now = 1793000000;

	pg_assert_true(pg_visitor_summary_recent_due(array(), '2026-11-02', $now), 'never written');
	pg_assert_true(pg_visitor_summary_recent_due(array('recent_day' => '2026-11-01', 'recent_at' => $now - 60), '2026-11-02', $now), 'a new day');
	pg_assert_false(pg_visitor_summary_recent_due(array('recent_day' => '2026-11-02', 'recent_at' => $now - 60), '2026-11-02', $now), 'a minute ago');
	pg_assert_true(pg_visitor_summary_recent_due(array('recent_day' => '2026-11-02', 'recent_at' => $now - 3600), '2026-11-02', $now), 'an hour ago');
}

// The oldest visit is read past rows with no start time (0), as the partition
// plan, the removal preview and the text pruning read it. A single such row
// gave MIN() = 0, the oldest day read as "no visits", the summary wrote no
// day and the removal went up to the retention boundary with nothing summed.
function test_visitor_oldest_day_skips_rows_without_a_start()
{
	$reflection = new ReflectionFunction('pg_visitor_oldest_day');
	$lines = file($reflection->getFileName());
	$body = implode('', array_slice($lines, $reflection->getStartLine() - 1, $reflection->getEndLine() - $reflection->getStartLine() + 1));

	pg_assert_contains('MIN(start_timestamp) FROM visitors WHERE start_timestamp > 0', $body, 'zero start times are not the oldest visit');
}

// A day's rows run from its midnight to the next day's midnight. Where the
// clock springs forward at midnight (Cairo, Santiago, Asuncion) the first
// moment of the day is 01:00, and "+1 day" from it ended the day at 01:00 of
// the next one: the next day's first hour was summarized in both days.
function test_visitor_day_bounds_meet_across_a_midnight_clock_change()
{
	$zone = date_default_timezone_get();

	foreach (array('Africa/Cairo' => '2025-04-25', 'America/Santiago' => '2025-09-07', 'Europe/Istanbul' => '2026-11-02', 'Europe/Berlin' => '2026-03-29') as $tz => $day) {

		date_default_timezone_set($tz);

		$bounds = pg_visitor_day_bounds($day);
		$next = pg_visitor_day_bounds(pg_visitor_day_add($day, 1));

		pg_assert_same($next[0], $bounds[1], $tz . ': the day ends where the next one starts');
		pg_assert_same(pg_visitor_day_add($day, 1), date('Y-m-d', $bounds[1]), $tz . ': the end is on the next day');
		pg_assert_same($day, date('Y-m-d', $bounds[1] - 1), $tz . ': the last second is on the day');
		pg_assert_same($day, date('Y-m-d', $bounds[0]), $tz . ': the start is on the day');
	}

	date_default_timezone_set($zone);
}

// A row without a start time (0) lies before any boundary and is removed.
// The last id before the boundary was looked up only when the latest start
// there was above 0, so where every row before the boundary had start 0 the
// removal found nothing to do, while the card went on counting them as
// older than the period.
function test_visitor_last_id_before_counts_rows_without_a_start()
{
	$reflection = new ReflectionFunction('pg_visitor_last_id_before');
	$lines = file($reflection->getFileName());
	$body = implode('', array_slice($lines, $reflection->getStartLine() - 1, $reflection->getEndLine() - $reflection->getStartLine() + 1));

	pg_assert_true(strpos($body, '$last_start > 0') === false, 'a start of 0 is a row to remove, not "none"');
	pg_assert_contains('$last_start === null', $body, 'only no row at all means none');
}
