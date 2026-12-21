<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the hourly answer time record of includes/fn/db_maintenance.php:
 * the keep-48 rule, when the run is due, the six-hour median that decides
 * System Status's row, and the day's range the Database Engine screen shows.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// A record with one median an hour, the newest at $now.
function pg_test_answer_record($now, $medians)
{
	$record = pg_db_answer_record_clean(null);
	$count = count($medians);

	foreach (array_values($medians) as $i => $ms) {
		$record = pg_db_answer_record_add($record, $now - ($count - 1 - $i) * 3600, $ms);
	}

	return $record;
}

function test_db_answer_record_clean_takes_any_file()
{
	$empty = array('checked_at' => 0, 'medians' => array());

	pg_assert_same($empty, pg_db_answer_record_clean(null), 'no file');
	pg_assert_same($empty, pg_db_answer_record_clean('broken'), 'not an array');
	pg_assert_same(
		array('checked_at' => 7, 'medians' => array(array('at' => 5, 'ms' => 1.5))),
		pg_db_answer_record_clean(array('checked_at' => '7', 'medians' => array(array('at' => 5, 'ms' => '1.5'), array('at' => 6), 'x'))),
		'a broken row is dropped'
	);
}

function test_db_answer_record_keeps_the_last_48()
{
	$now = 1700000000;
	$record = pg_test_answer_record($now, range(1, 50));

	pg_assert_same(48, count($record['medians']));
	pg_assert_same(3.0, $record['medians'][0]['ms'], 'the two oldest dropped');
	pg_assert_same(50.0, $record['medians'][47]['ms'], 'the newest kept last');
	pg_assert_same($now, $record['checked_at']);
}

function test_db_answer_record_run_without_figure_only_stamps()
{
	$record = pg_db_answer_record_add(pg_test_answer_record(1000, array(2.0)), 5000, null);

	pg_assert_same(5000, $record['checked_at']);
	pg_assert_same(1, count($record['medians']));
}

function test_db_answer_record_due_once_an_hour()
{
	pg_assert_true(pg_db_answer_record_due(null, 1700000000), 'never run');
	pg_assert_false(pg_db_answer_record_due(array('checked_at' => 1000), 1000 + 3599), 'within the hour');
	pg_assert_true(pg_db_answer_record_due(array('checked_at' => 1000), 1000 + 3600), 'an hour on');
	pg_assert_true(pg_db_answer_record_due(array('checked_at' => 1000 + 7200), 1000), 'a stamp in the future (the clock was set back) does not stop the run until then');
}

function test_db_answer_slow_row_reads_the_last_six_hours()
{
	$now = 1700000000;

	pg_assert_same(null, pg_db_answer_slow_row(null, $now), 'no record: no row');
	pg_assert_same(null, pg_db_answer_slow_row(pg_test_answer_record($now, array(0.1, 0.1, 0.2, 0.1, 0.1, 0.1)), $now), 'healthy: no row');
	pg_assert_same(null, pg_db_answer_slow_row(pg_test_answer_record($now, array(0.1, 0.1, 0.2, 0.1, 0.1, 40.0)), $now), 'one slow hour: no row');
	pg_assert_same(6.5, pg_db_answer_slow_row(pg_test_answer_record($now, array(4.0, 6.0, 8.0, 5.0, 7.0, 9.0)), $now), 'slow: the median');
	pg_assert_same(5.0, pg_db_answer_slow_row(pg_test_answer_record($now, array(5.0)), $now), 'the threshold itself is slow');

	// Slow a day ago, healthy for the last six hours.
	$record = pg_test_answer_record($now, array_merge(array_fill(0, 10, 20.0), array_fill(0, 6, 0.2)));
	pg_assert_same(null, pg_db_answer_slow_row($record, $now), 'old slow hours do not count');

	// A record that stopped a day ago draws nothing.
	pg_assert_same(null, pg_db_answer_slow_row(pg_test_answer_record($now - 86400, array(20.0, 20.0)), $now), 'stale record');
}

function test_db_answer_day_range()
{
	$now = 1700000000;

	pg_assert_same(null, pg_db_answer_day_range(null, $now), 'no record');

	$record = pg_test_answer_record($now, array_merge(array(90.0), array_fill(0, 23, 2.0), array(0.5, 12.0)));
	$range = pg_db_answer_day_range($record, $now);

	pg_assert_same(0.5, $range['low']);
	pg_assert_same(12.0, $range['high']);
	pg_assert_same(24, $range['runs'], 'only the last 24 hours');
}

function test_db_answer_day_label()
{
	pg_assert_same('', pg_db_answer_day_label(null));
	pg_assert_contains('–22 ms', pg_db_answer_day_label(array('low' => 4.1, 'high' => 22.0, 'runs' => 3)));
	pg_assert_contains('4.1', pg_db_answer_day_label(array('low' => 4.1, 'high' => 22.0, 'runs' => 3)));
}

function test_db_answer_day_label_one_figure()
{
	$one = pg_db_answer_day_label(array('low' => 6.2, 'high' => 6.2, 'runs' => 1));
	pg_assert_contains(pg_db_answer_ms(6.2) . ' ms', $one, 'one run prints its figure');
	pg_assert_false(strpos($one, '–') !== false, 'one run is no range: ' . $one);

	$same = pg_db_answer_day_label(array('low' => 6.21, 'high' => 6.24, 'runs' => 2));
	pg_assert_false(strpos($same, '–') !== false, 'two runs that print alike are no range: ' . $same);
}

function test_db_answer_hourly_run_leaves_a_held_lock_alone()
{
	$path = pg_db_answer_record_path();
	$kept = is_file($path) ? file_get_contents($path) : null;

	if (!is_dir(dirname($path))) {
		@mkdir(dirname($path), 0755, true);
	}

	file_put_contents($path, json_encode(array('checked_at' => 1000, 'medians' => array())));

	// Another tick holds the run.
	$held = fopen($path . '.lock', 'c');
	flock($held, LOCK_EX);

	pg_db_answer_hourly_run(function ($sql) {
		return true;
	});

	$after = pg_db_answer_record_read();

	flock($held, LOCK_UN);
	fclose($held);

	if ($kept === null) {
		@unlink($path);
	} else {
		file_put_contents($path, $kept);
	}

	pg_assert_same(1000, $after['checked_at'], 'a tick that finds the run held does not stamp or measure');
}
