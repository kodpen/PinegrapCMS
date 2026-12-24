<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a walk-in queue place that does not close at midnight
 * (pg_waiting_queue_days() in includes/fn/walk_in_queue.php): whoever waits or
 * is called at 00:00 stays in the queue, the new day's numbers follow the
 * highest of theirs, and the daily cap and the report count each day's own
 * rows. The conditions run on an in-memory SQLite database.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// 2026-11-27 is a Friday.
const WALK_IN_QUEUE_AROUND_WEEKEND = '{"5":[["18:00","24:00"]],"6":[["00:00","24:00"]],"7":[["00:00","02:00"]]}';

function _walk_in_queue_around_always()
{
	return array_fill(1, 7, array(array('00:00', '24:00')));
}

function _walk_in_queue_around_at($text, $zone = 'UTC')
{
	return (new DateTime($text, new DateTimeZone($zone)))->getTimestamp();
}

function _walk_in_queue_around_days($hours, $exceptions, $text, $zone = 'UTC')
{
	return pg_waiting_queue_days($hours, $exceptions, _walk_in_queue_around_at($text, $zone), new DateTimeZone($zone));
}

// Work run with the site in a zone, whatever the server's own is.
function _walk_in_queue_around_in_zone($zone, $work)
{
	$before = date_default_timezone_get();
	date_default_timezone_set($zone);

	try {
		return $work();
	} finally {
		date_default_timezone_set($before);
	}
}

// A database with these numbers: day, service, number, state, called_at.
// Null without SQLite.
function _walk_in_queue_around_db($rows)
{
	if (!extension_loaded('pdo_sqlite')) {
		return null;
	}

	$pdo = new PDO('sqlite::memory:');
	$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
	$pdo->exec("CREATE TABLE waiting_tickets (id INTEGER PRIMARY KEY, place_id INTEGER, day INTEGER, service TEXT, letter TEXT DEFAULT 'A', number INTEGER, state TEXT, desk_id INTEGER DEFAULT 1, called_at INTEGER, done_at INTEGER DEFAULT 0, UNIQUE (place_id, day, service, number))");
	$insert = $pdo->prepare('INSERT INTO waiting_tickets (place_id, day, service, number, state, called_at) VALUES (1, ?, ?, ?, ?, ?)');

	foreach ($rows as $row) {
		$insert->execute($row + array(4 => 0));
	}

	return $pdo;
}

// The number a service gives next, as pg_waiting_last_number() reads it.
function _walk_in_queue_around_next($pdo, $service, $days, $own_day = 0)
{
	return pg_waiting_next_count($pdo->query("SELECT MAX(number) FROM waiting_tickets WHERE place_id = 1 AND service = '" . $service . "' AND " . pg_waiting_counted_days_sql($days, $own_day))->fetchColumn());
}

function test_walk_in_queue_around_the_clock_people_waiting_at_midnight_stay()
{
	$always = _walk_in_queue_around_always();

	pg_assert_same(20261128, _walk_in_queue_around_days($always, array(), '2026-11-28 00:00')[0], 'a new day all the same');
	pg_assert_true(in_array(20261127, _walk_in_queue_around_days($always, array(), '2026-11-28 00:00'), true), 'and the evening before is still in the queue');
	pg_assert_same(PG_WAITING_AROUND_DAYS + 1, count(_walk_in_queue_around_days($always, array(), '2026-11-28 12:00')), 'back a week at most');

	// Friday evening to Sunday 02:00 without closing.
	$weekend = WALK_IN_QUEUE_AROUND_WEEKEND;
	pg_assert_same(array(20261127), _walk_in_queue_around_days($weekend, array(), '2026-11-27 23:50'));
	pg_assert_same(array(20261128, 20261127), _walk_in_queue_around_days($weekend, array(), '2026-11-28 00:00'));
	pg_assert_same(array(20261128, 20261127), _walk_in_queue_around_days($weekend, array(), '2026-11-29 01:59'));
	pg_assert_same(array(20261128, 20261127), _walk_in_queue_around_days($weekend, array(), '2026-11-29 02:01'), 'shut: the last people are still called');

	// Closed on Friday: Saturday has nobody from before.
	pg_assert_same(array(20261128), _walk_in_queue_around_days($weekend, array('2026-11-27' => array()), '2026-11-28 00:30'));

	// Special hours that open a Saturday around the clock.
	pg_assert_same(array(20261128, 20261127), _walk_in_queue_around_days('{"5":[["08:00","24:00"]]}', array('2026-11-28' => array(array('00:00', '24:00'))), '2026-11-28 03:00'));
}

function test_walk_in_queue_around_the_clock_other_places_have_the_one_day()
{
	$night = '{"5":[["18:00","24:00"]],"6":[["00:00","02:00"],["18:00","24:00"]],"7":[["00:00","02:00"]]}';

	foreach (array('2026-11-27 23:50' => 20261127, '2026-11-28 00:30' => 20261127, '2026-11-28 02:01' => 20261127, '2026-11-28 18:00' => 20261128, '2026-11-29 01:00' => 20261128) as $text => $day) {
		pg_assert_same(array($day), _walk_in_queue_around_days($night, array(), $text), $text);
	}

	pg_assert_same(array(20261128), _walk_in_queue_around_days('{"5":[["09:00","17:00"]]}', array(), '2026-11-28 10:00'), 'an office');
	pg_assert_same(array(20261128), _walk_in_queue_around_days(array(), array(), '2026-11-28 10:00'), 'no hours');
	pg_assert_same("day = '20261128'", pg_waiting_queue_days_sql(array(20261128)), 'and the statement it had');
	pg_assert_same("day = '20261128'", pg_waiting_counted_days_sql(array(20261128), 20261128));
}

function test_walk_in_queue_around_the_clock_numbers_follow_the_people_still_there()
{
	$days = array(20261128, 20261127);
	$pdo = _walk_in_queue_around_db(array(
		array(20261127, 's1', 44, 'served'), array(20261127, 's1', 45, 'waiting'), array(20261127, 's1', 46, 'waiting'), array(20261127, 's1', 47, 'waiting'),
		array(20261127, 's2', 120, 'served'), array(20261127, 's2', 121, 'left'),
		array(20261127, 's3', 9, 'called'), array(20261127, 's3', 12, 'no_show'),
	));

	if ($pdo === null) {
		pg_assert_true(true, 'no SQLite here');
		return;
	}

	pg_assert_same(48, _walk_in_queue_around_next($pdo, 's1', $days), 'three wait up to 047');
	pg_assert_same(1, _walk_in_queue_around_next($pdo, 's2', $days), 'nobody left of this service: 001');
	pg_assert_same(10, _walk_in_queue_around_next($pdo, 's3', $days), 'a called person holds their number too');
	pg_assert_same(48, _walk_in_queue_around_next($pdo, 's1', array(20261127)), 'before midnight as ever');
	pg_assert_same(1, _walk_in_queue_around_next($pdo, 's1', array(20261128)), 'a place that closed starts again');

	// 048 is given, then the three are served: the day goes on from its own.
	$pdo->exec("INSERT INTO waiting_tickets (place_id, day, service, number, state, called_at) VALUES (1, 20261128, 's1', 48, 'waiting', 0)");
	$pdo->exec("UPDATE waiting_tickets SET state = 'served' WHERE day = 20261127");
	pg_assert_same(49, _walk_in_queue_around_next($pdo, 's1', $days));

	// Someone of the evening is sent to s2, which gave 001 since: the new
	// number is free on the evening's own day too, and the next one follows.
	$pdo->exec("INSERT INTO waiting_tickets (place_id, day, service, number, state, called_at) VALUES (1, 20261128, 's2', 1, 'waiting', 0)");
	pg_assert_same(122, _walk_in_queue_around_next($pdo, 's2', $days, 20261127));
	$pdo->exec("INSERT INTO waiting_tickets (place_id, day, service, number, state, called_at) VALUES (1, 20261127, 's2', 122, 'waiting', 0)");
	pg_assert_same(123, _walk_in_queue_around_next($pdo, 's2', $days));
}

function test_walk_in_queue_around_the_clock_the_queue_is_who_waits_or_is_called()
{
	$pdo = _walk_in_queue_around_db(array(
		array(20261127, 's1', 45, 'served', 100), array(20261127, 's1', 46, 'called', 190), array(20261127, 's1', 47, 'waiting'),
		array(20261127, 's1', 44, 'served', 210), array(20261128, 's1', 48, 'waiting'), array(20261128, 's1', 49, 'served', 220),
	));

	if ($pdo === null) {
		pg_assert_true(true, 'no SQLite here');
		return;
	}

	$days = array(20261128, 20261127);
	$read = function ($where) use ($pdo) {
		return array_map('intval', $pdo->query('SELECT number FROM waiting_tickets WHERE place_id = 1 AND ' . $where . ' ORDER BY number')->fetchAll(PDO::FETCH_COLUMN));
	};

	pg_assert_same(array(47, 48), $read("state = 'waiting' AND " . pg_waiting_queue_days_sql($days)), 'desk, kiosk and count');
	pg_assert_same(array(46, 47, 48, 49), $read(pg_waiting_queue_days_sql($days)));

	// The day's own rows: what the cap and the report count.
	pg_assert_same(array(48, 49), $read("day = '20261128'"), 'the cap starts again');

	// The lobby screen: at a desk since before midnight, and whoever was done
	// with since, called before midnight or after. Midnight is at 200 here.
	$pdo->exec('UPDATE waiting_tickets SET done_at = 110 WHERE number = 45');
	$pdo->exec('UPDATE waiting_tickets SET done_at = 215 WHERE number = 44');
	$pdo->exec("INSERT INTO waiting_tickets (place_id, day, service, number, state, called_at, done_at) VALUES (1, 20261127, 's1', 43, 'served', 195, 205)");
	$calls = $pdo->query(pg_waiting_lobby_calls_sql(1, 20261128, array(20261127), 200))->fetchAll(PDO::FETCH_ASSOC);
	pg_assert_same(array(46, 49, 44, 43), array_map('intval', array_column($calls, 'number')));
}

function test_walk_in_queue_around_the_clock_waiting_since_yesterday_is_called_first()
{
	$midnight = _walk_in_queue_around_at('2026-11-28 00:00');
	$waiting = array(
		array('id' => 9, 'service' => 's1', 'joined_at' => $midnight + 60, 'priority' => '', 'booking_at' => 0),
		array('id' => 7, 'service' => 's1', 'joined_at' => $midnight - 600, 'priority' => '', 'booking_at' => 0),
	);

	pg_assert_same(7, pg_waiting_next($waiting, array('s1'), 0)['id']);
	pg_assert_same(1, pg_waiting_ahead($waiting, 9, 0));
}

function test_walk_in_queue_around_the_clock_closing_is_said_where_it_closes()
{
	$zone = new DateTimeZone('UTC');
	$now = _walk_in_queue_around_at('2026-11-27 23:50');

	pg_assert_same('', pg_waiting_join_refusal(3, 0, 7200, $now, pg_waiting_closes_at(_walk_in_queue_around_always(), array(), $now, $zone)), 'it never closes');
	pg_assert_same(_walk_in_queue_around_at('2026-11-29 02:00'), pg_waiting_closes_at(WALK_IN_QUEUE_AROUND_WEEKEND, array(), $now, $zone), 'over two midnights');

	// The next day is a day off: the place does close at midnight.
	$off = pg_waiting_closes_at(_walk_in_queue_around_always(), array('2026-11-28' => array()), $now, $zone);
	pg_assert_same(_walk_in_queue_around_at('2026-11-28 00:00'), $off);
	pg_assert_same('closing', pg_waiting_join_refusal(3, 0, 7200, $now, $off));
	pg_assert_same('cap', pg_waiting_join_refusal(3, 3, 0, $now, pg_waiting_closes_at(_walk_in_queue_around_always(), array(), $now, $zone)), 'the cap still holds');
}

function test_walk_in_queue_around_the_clock_whoever_gets_a_number_stays_until_the_close()
{
	$zone = new DateTimeZone('UTC');
	$start = _walk_in_queue_around_at('2026-11-23 00:00');
	$bad = array();

	for ($now = $start; $now < $start + 8 * 86400; $now += 1500) {
		$closes = pg_waiting_closes_at(WALK_IN_QUEUE_AROUND_WEEKEND, array(), $now, $zone);

		if (($closes > 0) && !in_array(pg_waiting_day(WALK_IN_QUEUE_AROUND_WEEKEND, array(), $now, $zone), pg_waiting_queue_days(WALK_IN_QUEUE_AROUND_WEEKEND, array(), $closes - 1, $zone), true)) {
			$bad[] = gmdate('D H:i', $now);
		}
	}

	pg_assert_same(array(), $bad);
}

function test_walk_in_queue_around_the_clock_over_a_clock_change()
{
	$always = _walk_in_queue_around_always();

	// Berlin 2026-10-25 has 25 hours, 2026-03-29 has 23; in Beirut midnight
	// itself is skipped on 2026-03-29; in Santiago on 2026-09-06.
	foreach (array(array('Europe/Berlin', '2026-10-25', 25), array('Europe/Berlin', '2026-03-29', 23), array('Asia/Beirut', '2026-03-29', 23), array('America/Santiago', '2026-09-06', 23)) as $case) {
		list($name, $date, $hours) = $case;
		$zone = new DateTimeZone($name);
		$begins = _walk_in_queue_around_at($date . ' 00:00', $name);
		$day = (int) str_replace('-', '', $date);
		$before = (int) str_replace('-', '', pg_waiting_date_shift($date, -1));

		pg_assert_same($before, pg_waiting_queue_days($always, array(), $begins - 1, $zone)[0], $name . ' the second before');
		pg_assert_same(array($day, $before), array_slice(pg_waiting_queue_days($always, array(), $begins, $zone), 0, 2), $name . ' the first moment');
		pg_assert_same(array($day, $before), array_slice(pg_waiting_queue_days($always, array(), $begins + $hours * 3600 - 1, $zone), 0, 2), $name . ' the last second');
		pg_assert_same($day, pg_waiting_queue_days($always, array(), $begins + $hours * 3600, $zone)[1], $name . ' the day after');
	}
}

function test_walk_in_queue_around_the_clock_the_day_is_the_places_not_the_servers()
{
	$place = array('hours' => _walk_in_queue_around_always(), 'exceptions' => array());

	// 2026-11-27 15:00 UTC is midnight in Tokyo; midnight in Honolulu is
	// 2026-11-28 10:00 UTC.
	foreach (array('Asia/Tokyo' => '2026-11-27 15:00', 'Pacific/Honolulu' => '2026-11-28 10:00') as $zone => $utc) {
		$midnight = _walk_in_queue_around_at($utc);
		_walk_in_queue_around_in_zone($zone, function () use ($place, $midnight, $zone) {
			pg_assert_same(20261127, pg_waiting_place_queue_days($place, $midnight - 1)[0], $zone);
			pg_assert_same(array(20261128, 20261127), array_slice(pg_waiting_place_queue_days($place, $midnight), 0, 2), $zone);

			// Pressed twice over midnight: the same number again.
			$kept = array('service' => 's1', 'state' => 'waiting', 'day' => 20261127, 'joined_at' => $midnight - 20);
			pg_assert_true(pg_waiting_take_repeated($kept, 's1', $place, $midnight + 20));
		});
	}
}

function test_walk_in_queue_around_the_clock_the_report_counts_the_day_a_number_was_taken()
{
	// Taken 23:40, called 23:59, served 00:05: one row with one day, so it is
	// in the evening's report and not in the next day's.
	_walk_in_queue_around_in_zone('UTC', function () {
		$called = _walk_in_queue_around_at('2026-11-27 23:59');
		$ticket = array('service' => 's1', 'state' => 'served', 'booking_at' => 0, 'desk_id' => 1, 'staff_user_id' => 2, 'joined_at' => $called - 19 * 60, 'called_at' => $called, 'done_at' => $called + 360, 'day' => 20261127);
		$acc = pg_waiting_report_new();
		pg_waiting_report_add($acc, $ticket, 0);

		pg_assert_same(1, $acc['total']['served']);
		pg_assert_same(array(19 * 60), $acc['total']['wait']);
		pg_assert_same(array(360), $acc['total']['handle']);
	});

	$pdo = _walk_in_queue_around_db(array(array(20261127, 's1', 46, 'served')));

	foreach (array(20261127 => 1, 20261128 => 0) as $day => $count) {
		$range = pg_waiting_report_range(1, $day);
		$pdo === null || pg_assert_same($count, (int) $pdo->query('SELECT COUNT(*) FROM waiting_tickets WHERE day BETWEEN ' . $range['from'] . ' AND ' . $range['to'])->fetchColumn(), (string) $day);
	}
}

function test_walk_in_queue_around_the_clock_one_place_reads_the_highest_number()
{
	pg_assert_contains('pg_waiting_last_number(', pg_test_function_source('pg_waiting_take_write'));
	pg_assert_contains('pg_waiting_last_number(', pg_test_function_source('pg_waiting_transfer_write'));

	foreach (array('tickets', 'desk') as $part) {
		$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/walk_in_queue_' . $part . '.php');
		pg_assert_same(($part === 'tickets') ? 1 : 0, substr_count($source, 'MAX(number)'), $part);
	}

	// One lock for the place: two people at the stroke of midnight.
	pg_assert_same(2, (new ReflectionFunction('pg_waiting_take_lock_name'))->getNumberOfParameters());
}

// Which of these bookings (id => local time) a person finds, the nearest
// first, by the window pg_waiting_booking_find() reads.
function _walk_in_queue_around_found($hours, $exceptions, $text, $bookings, $zone = 'UTC', $in_queue = array())
{
	return _walk_in_queue_around_in_zone($zone, function () use ($hours, $exceptions, $text, $bookings, $zone, $in_queue) {
		$now = _walk_in_queue_around_at($text, $zone);
		list($start, $end) = pg_waiting_booking_window(array('hours' => $hours, 'exceptions' => $exceptions), $now);
		$rows = array();

		foreach ($bookings as $id => $at) {
			$at = _walk_in_queue_around_at($at, $zone);

			if (($at >= $start) && ($at < $end)) {
				$rows[] = array('id' => $id, 'start_at' => $at, 'status' => 'confirmed', 'name' => '');
			}
		}

		$found = pg_waiting_booking_pick($rows, $in_queue, $now);

		return $found ? $found['id'] : 0;
	});
}

function test_walk_in_queue_around_the_clock_booking_is_found_past_midnight()
{
	$always = _walk_in_queue_around_always();

	pg_assert_same(1, _walk_in_queue_around_found($always, array(), '2026-11-27 23:50', array(1 => '2026-11-28 00:10')));
	pg_assert_same(1, _walk_in_queue_around_found($always, array(), '2026-11-28 00:05', array(1 => '2026-11-27 23:55')));
	pg_assert_same(2, _walk_in_queue_around_found($always, array(), '2026-11-27 23:50', array(1 => '2026-11-27 23:00', 2 => '2026-11-28 00:10')), 'the nearest');
	pg_assert_same(1, _walk_in_queue_around_found($always, array(), '2026-11-27 23:50', array(1 => '2026-11-27 23:00', 2 => '2026-11-28 00:10'), 'UTC', array(2)), 'but one with a number');

	// Two hours and no more.
	pg_assert_same(1, _walk_in_queue_around_found($always, array(), '2026-11-27 23:50', array(1 => '2026-11-28 01:59')));
	pg_assert_same(0, _walk_in_queue_around_found($always, array(), '2026-11-27 23:50', array(1 => '2026-11-28 02:00')));
	pg_assert_same(1, _walk_in_queue_around_found($always, array(), '2026-11-28 00:05', array(1 => '2026-11-27 22:00')));
	pg_assert_same(0, _walk_in_queue_around_found($always, array(), '2026-11-28 00:05', array(1 => '2026-11-27 21:59')));

	pg_assert_contains('pg_waiting_booking_window($place, $now)', pg_test_function_source('pg_waiting_booking_find'), 'the finder reads this window');
}

function test_walk_in_queue_around_the_clock_booking_day_of_a_place_that_closes_stays()
{
	$cases = array(
		'an office'             => array('{"5":[["09:00","17:00"]],"6":[["09:00","17:00"]]}', '2026-11-27 16:50'),
		'no hours'              => array(array(), '2026-11-27 23:50'),
		'open until midnight'   => array('{"5":[["18:00","24:00"]],"6":[["18:00","24:00"]]}', '2026-11-27 23:50'),
		'open until two'        => array('{"5":[["18:00","24:00"]],"6":[["00:00","02:00"],["18:00","24:00"]]}', '2026-11-28 00:30'),
		'the evening after it'  => array('{"5":[["18:00","24:00"]],"6":[["00:00","02:00"],["18:00","24:00"]]}', '2026-11-28 19:00'),
	);

	foreach ($cases as $name => $case) {
		_walk_in_queue_around_in_zone('UTC', function () use ($name, $case) {
			$place = array('hours' => $case[0], 'exceptions' => array());
			$now = _walk_in_queue_around_at($case[1]);
			pg_assert_same(pg_waiting_day_bounds($place, $now), pg_waiting_booking_window($place, $now), $name);
		});
	}

	// Friday 18:00 to Sunday 02:00: only the midnight it is open through.
	$weekend = WALK_IN_QUEUE_AROUND_WEEKEND;
	_walk_in_queue_around_in_zone('UTC', function () use ($weekend) {
		$place = array('hours' => $weekend, 'exceptions' => array());
		$at = '_walk_in_queue_around_at';
		pg_assert_same(array($at('2026-11-27 00:00'), $at('2026-11-28 02:00')), pg_waiting_booking_window($place, $at('2026-11-27 23:50')), 'Friday: past its end');
		pg_assert_same(array($at('2026-11-27 22:00'), $at('2026-11-29 02:00')), pg_waiting_booking_window($place, $at('2026-11-28 12:00')), 'Saturday: past its start, and to the closing time');
	});

	// Closed on Saturday by a special day: Friday ends at midnight.
	pg_assert_same(0, _walk_in_queue_around_found(_walk_in_queue_around_always(), array('2026-11-28' => array()), '2026-11-27 23:50', array(1 => '2026-11-28 00:10')));
}

// Berlin: 28 March 2027 has 23 hours, 31 October 2027 has 25. Santiago skips
// midnight on 5 September 2027.
function test_walk_in_queue_around_the_clock_booking_window_on_a_clock_change()
{
	$always = _walk_in_queue_around_always();

	foreach (array('2027-03-28' => 23, '2027-10-31' => 25) as $day => $hours) {
		_walk_in_queue_around_in_zone('Europe/Berlin', function () use ($always, $day, $hours) {
			list($start, $end) = pg_waiting_booking_window(array('hours' => $always, 'exceptions' => array()), _walk_in_queue_around_at($day . ' 12:00', 'Europe/Berlin'));
			pg_assert_same(($hours + 4) * 3600, $end - $start, $day);
		});

		$next = pg_waiting_date_shift($day, 1);
		$before = pg_waiting_date_shift($day, -1);
		pg_assert_same(1, _walk_in_queue_around_found($always, array(), $day . ' 23:50', array(1 => $next . ' 00:10'), 'Europe/Berlin'), $day);
		pg_assert_same(1, _walk_in_queue_around_found($always, array(), $day . ' 00:05', array(1 => $before . ' 23:55'), 'Europe/Berlin'), $day);
	}

	pg_assert_same(1, _walk_in_queue_around_found($always, array(), '2027-09-04 23:50', array(1 => '2027-09-05 01:10'), 'America/Santiago'), 'twenty minutes away: midnight is skipped');
	pg_assert_same(1, _walk_in_queue_around_found($always, array(), '2027-09-05 01:05', array(1 => '2027-09-04 23:55'), 'America/Santiago'));
}
