<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Edge cases of includes/fn/site_time_sql.php: a window that starts or ends
 * on a clock change, a one-second window, the southern hemisphere, fixed
 * offset and blank zones, the site's own zone, and the MySQL date format
 * quoted into the SQL.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function pg_test_site_time_plain()
{
	return array(array('until' => null, 'shift' => 0));
}

// New York, 8 Mar 2026: clocks go from 02:00 EST to 03:00 EDT at 07:00 UTC.
// A window starting on the change is wholly summer; one ending on it splits
// at its last second.
function test_site_time_window_on_the_change()
{
	$change = strtotime('2026-03-08 07:00:00 UTC');
	$winter_now = strtotime('2026-01-15 12:00:00 UTC');

	pg_assert_same(array(array('until' => null, 'shift' => 3600)), pg_site_time_shifts($change, $change + 86400, 'America/New_York', $winter_now), 'starts on the change');
	pg_assert_same(array(array('until' => null, 'shift' => 0)), pg_site_time_shifts($change - 86400, $change - 1, 'America/New_York', $winter_now), 'ends a second before');
	pg_assert_same(
		array(array('until' => $change, 'shift' => 0), array('until' => null, 'shift' => 3600)),
		pg_site_time_shifts($change - 86400, $change, 'America/New_York', $winter_now),
		'ends on the change'
	);
}

// A one-second window, and a window given as numeric strings.
function test_site_time_one_second_and_string_window()
{
	$summer = strtotime('2026-07-01 00:00:00 UTC');
	$winter_now = strtotime('2026-01-15 12:00:00 UTC');

	pg_assert_same(array(array('until' => null, 'shift' => 3600)), pg_site_time_shifts($summer, $summer, 'Europe/Berlin', $winter_now), 'from equals to');
	pg_assert_same(array(array('until' => null, 'shift' => 3600)), pg_site_time_shifts((string) $summer, (string) ($summer + 60), 'Europe/Berlin', (string) $winter_now), 'numeric strings');
	pg_assert_same(pg_test_site_time_plain(), pg_site_time_shifts($summer, null, 'Europe/Berlin', $winter_now), 'no end');
	pg_assert_same(pg_test_site_time_plain(), pg_site_time_shifts(null, $summer, 'Europe/Berlin', $winter_now), 'no start');
}

// Sydney's summer is January: a year read under a July (winter) session
// shifts January to April and October to December forward an hour.
function test_site_time_southern_hemisphere()
{
	$from = strtotime('2026-01-01 00:00:00 UTC');
	$to = strtotime('2026-12-31 00:00:00 UTC');
	$segments = pg_site_time_shifts($from, $to, 'Australia/Sydney', strtotime('2026-07-01 00:00:00 UTC'));

	pg_assert_same(3, count($segments), 'summer, winter, summer');
	pg_assert_same(3600, $segments[0]['shift']);
	pg_assert_same(strtotime('2026-04-04 16:00:00 UTC'), $segments[0]['until'], 'first Sunday of April, 03:00 AEDT');
	pg_assert_same(0, $segments[1]['shift']);
	pg_assert_same(strtotime('2026-10-03 16:00:00 UTC'), $segments[1]['until'], 'first Sunday of October, 02:00 AEST');
	pg_assert_same(3600, $segments[2]['shift']);
	pg_assert_same(null, $segments[2]['until']);
}

// A fixed offset, an abbreviation, a blank name and a stray value have no
// changes (or no zone) and keep the plain reading, never an error.
function test_site_time_zones_without_changes()
{
	$from = strtotime('2026-01-01 00:00:00 UTC');
	$to = strtotime('2026-12-31 00:00:00 UTC');
	$now = strtotime('2026-07-01 00:00:00 UTC');

	pg_assert_same(pg_test_site_time_plain(), pg_site_time_shifts($from, $to, '+03:00', $now), 'fixed offset');
	pg_assert_same(pg_test_site_time_plain(), pg_site_time_shifts($from, $to, 'EST', $now), 'abbreviation');
	pg_assert_same(pg_test_site_time_plain(), pg_site_time_shifts($from, $to, '', $now), 'blank');
	pg_assert_same(pg_test_site_time_plain(), pg_site_time_shifts($from, $to, 'Europe/Istanbul', $now), 'Istanbul since 2016');
	pg_assert_same("FROM_UNIXTIME(t, '%Y-%m-%d')", pg_site_time_sql('t', '%Y-%m-%d', $from, $to, 'Not/AZone', $now), 'an unknown zone');
}

// No zone given: the site's own (PHP's default) is read.
function test_site_time_default_zone_is_the_sites()
{
	$saved = date_default_timezone_get();
	$from = strtotime('2026-01-01 00:00:00 UTC');
	$to = strtotime('2026-12-31 00:00:00 UTC');
	$now = strtotime('2026-07-01 00:00:00 UTC');

	date_default_timezone_set('Europe/Berlin');
	$berlin = pg_site_time_shifts($from, $to, null, $now);
	date_default_timezone_set('UTC');
	$utc = pg_site_time_shifts($from, $to, null, $now);
	date_default_timezone_set($saved);

	pg_assert_same(pg_site_time_shifts($from, $to, 'Europe/Berlin', $now), $berlin, 'Berlin site');
	pg_assert_same(pg_test_site_time_plain(), $utc, 'UTC site');
}

// The format is a MySQL string: a quote is doubled and a backslash
// escaped, so a format can never end the literal.
function test_site_time_sql_quotes_the_format()
{
	pg_assert_same("FROM_UNIXTIME(c, '%d''x\\\\')", pg_site_time_sql('c', "%d'x\\", 5, 5, 'UTC', 5));
	pg_assert_same("FROM_UNIXTIME(c, '')", pg_site_time_sql('c', null, 5, 5, 'UTC', 5), 'null format');
}

// A shift forward adds to the column as it is; only a shift back reads it
// as signed.
function test_site_time_sql_shift_forward_is_unsigned_safe()
{
	$summer = strtotime('2026-07-01 00:00:00 UTC');

	pg_assert_same(
		"FROM_UNIXTIME(v.ts + 3600, '%H')",
		pg_site_time_sql('v.ts', '%H', $summer, $summer + 3600, 'Europe/Berlin', strtotime('2026-01-15 12:00:00 UTC'))
	);
}

// A record's own date is read without a window: the changes of every year
// since 2000 have their shift, and a zone without one keeps the plain read.
function test_site_time_datetime_of_a_record()
{
	$winter = strtotime('2026-12-22 12:00:00 UTC');
	$sql = pg_site_datetime_sql('t', 'Europe/Berlin', $winter);

	pg_assert_contains('WHEN t < ' . strtotime('2026-03-29 01:00:00 UTC') . ' THEN t WHEN t < ' . strtotime('2026-10-25 01:00:00 UTC') . ' THEN t + 3600 ELSE t END)', $sql);
	pg_assert_same(0, strpos($sql, 'FROM_UNIXTIME(CASE WHEN t < ' . strtotime('2000-03-26 01:00:00 UTC') . ' THEN t '));
	pg_assert_same('FROM_UNIXTIME(t)', pg_site_datetime_sql('t', 'Asia/Tokyo', $winter), 'no change, no shift');
}

// Berlin's clocks went back on 25 October: an order of 1 October 00:20 is on
// 1 October, not on the day before.
function test_site_time_day_number_across_a_change()
{
	$from = strtotime('2026-09-25 22:00:00 UTC');
	$to = strtotime('2026-10-28 12:00:00 UTC');

	pg_assert_same(
		'FLOOR((CASE WHEN t < ' . strtotime('2026-10-25 01:00:00 UTC') . ' THEN t + 7200 ELSE t + 3600 END) / 86400)',
		pg_site_day_number_sql('t', $from, $to, 'Europe/Berlin')
	);
	pg_assert_same('FLOOR((t + 32400) / 86400)', pg_site_day_number_sql('t', $from, $to, 'Asia/Tokyo'));
	pg_assert_same('FLOOR((CAST(t AS SIGNED) - 25200) / 86400)', pg_site_day_number_sql('t', $from, $to, 'America/Los_Angeles'));

	$zone = date_default_timezone_get();
	date_default_timezone_set('Europe/Berlin');
	pg_assert_same($from, pg_site_day_number_start(intdiv(gmmktime(0, 0, 0, 9, 26, 2026), 86400)), 'midnight in summer time');
	date_default_timezone_set($zone);
}

// A DATETIME on the site's clock back to a timestamp, read under a winter
// session: what the SQL works out is what strtotime() says. The hour that comes twice
// is left out: PHP reads it as the first or the second by the zone.
function test_site_time_unixtime_of_a_site_clock()
{
	$now = strtotime('2026-03-20 12:00:00 UTC');
	$sql = pg_site_unixtime_sql('t', $now, $now + 250 * 86400, 'Europe/Berlin', $now);

	pg_assert_same(1, preg_match('/^CASE WHEN UNIX_TIMESTAMP\(t\) < (\d+) THEN UNIX_TIMESTAMP\(t\) WHEN UNIX_TIMESTAMP\(t\) < (\d+) THEN CAST\(UNIX_TIMESTAMP\(t\) AS SIGNED\) - 3600 ELSE UNIX_TIMESTAMP\(t\) END$/', $sql, $until), $sql);

	$zone = date_default_timezone_get();
	date_default_timezone_set('Europe/Berlin');

	foreach (array('2026-03-28 09:00:00', '2026-03-29 01:59:00', '2026-03-29 02:30:00', '2026-03-29 03:00:00', '2026-04-10 09:00:00', '2026-10-25 01:30:00', '2026-10-25 03:00:00', '2026-11-05 09:00:00') as $clock) {
		$session = strtotime($clock . ' +01:00');
		$read = ($session < (int) ($until[1] ?? 0)) ? $session : (($session < (int) ($until[2] ?? 0)) ? $session - 3600 : $session);

		pg_assert_same(strtotime($clock), $read, $clock);
	}

	date_default_timezone_set($zone);
	pg_assert_same('UNIX_TIMESTAMP(t)', pg_site_unixtime_sql('t', $now, $now + 250 * 86400, 'Asia/Tokyo', $now));
}
