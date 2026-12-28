<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for how a booking takes the rooms and devices its service needs
 * (includes/fn/booking_resource_take.php) and what that asks of the slot
 * engine and of a service that needs none.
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
require_once(__DIR__ . '/helpers/php_run.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/bookings.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_resource_take.php');

function booking_resource_take_test_service($more = array())
{
	return $more + array('id' => 1, 'length_minutes' => 60, 'buffer_before' => 0, 'buffer_after' => 0);
}

function test_booking_resource_take_slots_need_a_free_one_of_each_group()
{
	$zone = new DateTimeZone('UTC');
	$at = function ($hour) use ($zone) { return (new DateTime('2027-03-01 ' . $hour, $zone))->getTimestamp(); };
	$staff = array('hours' => array('1' => array(array('09:00', '13:00'))), 'exceptions' => array());
	$hours = function ($needs, $busy) use ($staff, $at, $zone) {
		$service = booking_resource_take_test_service(($needs === null) ? array() : array('needs' => $needs, 'needs_busy' => $busy));

		return array_map(function ($start) use ($at) { return 9 + (($start - $at('09:00')) / 3600); },
			pg_booking_slots($service, $staff, '2027-03-01', array(array($at('09:00'), $at('10:00'))), $at('00:00'), array('zone' => 'UTC', 'lead_minutes' => 0, 'horizon_days' => 60)));
	};
	$ten = array($at('10:00'), $at('11:00'));
	$eleven = array($at('11:00'), $at('12:00'));

	pg_assert_same(array(10, 11, 12), $hours(null, null), 'no needs: the staff member\'s own times');
	pg_assert_same(array(11, 12), $hours(array(1 => array(1)), array(1 => array($ten))), 'the only room is taken at ten');
	pg_assert_same(array(10, 11, 12), $hours(array(1 => array(1, 2)), array(1 => array($ten), 2 => array())), 'another room of the group is free');
	pg_assert_same(array(12), $hours(array(1 => array(1), 2 => array(3)), array(1 => array($ten), 3 => array($eleven))), 'each group has to have one');
	pg_assert_same(array(), $hours(array(1 => array(1)), array()), 'a room that is switched off is free at no time');
}

function test_booking_resource_take_keeps_what_the_booking_has()
{
	$service = booking_resource_take_test_service();
	$needs = array(1 => array(1, 2), 2 => array(3, 4));
	$free = array(1 => array(), 2 => array(), 3 => array(), 4 => array());
	$then = array(array(0, 3600));

	pg_assert_same(array(1, 3), pg_booking_resource_choose($needs, array(), $free, 0, $service, false), 'a new booking: the first of each');
	pg_assert_same(array(2, 4), pg_booking_resource_choose($needs, array(2, 4), $free, 0, $service, false), 'a moved one keeps its own');
	pg_assert_same(array(1, 4), pg_booking_resource_choose($needs, array(2, 4), array(2 => $then) + $free, 0, $service, false), 'and takes another only for the one that is not free');
	pg_assert_same(null, pg_booking_resource_choose($needs, array(2, 4), array(3 => $then, 4 => $then) + $free, 0, $service, false));
	pg_assert_same(array(), pg_booking_resource_choose(array(), array(2), $free, 0, $service, false), 'a service that needs nothing any more');
	pg_assert_same(array(2), pg_booking_resource_choose($needs, array(2), $free, 0, $service, true), 'a live hold stays as it was made');
	pg_assert_same(array(1, 3), pg_booking_resource_choose($needs, array(2), array(2 => $then) + $free, 0, $service, true), 'unless somebody else is there');
}

function test_booking_resource_take_locks_in_one_order()
{
	pg_assert_same(array(1, 3, 7, 9), pg_booking_resource_lock_order(array(1 => array(9, 3), 2 => array(7)), array('1', '9')));
	pg_assert_same(pg_booking_resource_lock_order(array(1 => array(4), 2 => array(5)), array()), pg_booking_resource_lock_order(array(1 => array(5), 2 => array(4)), array()), 'groups the other way round');
	pg_assert_same(array(), pg_booking_resource_lock_order(array(), array()));
}

// Runs steps with a database that writes down its statements and answers as
// one that has the three tables.
function booking_resource_take_test_run($steps)
{
	$source = '';

	foreach (array('pg_booking_insert', 'pg_booking_takes_resources', 'pg_booking_service_at', 'pg_booking_clear_expired_hold', 'pg_booking_insert_answer', 'pg_booking_unstaffed', 'pg_booking_staff_lock', 'pg_booking_staff_unlock') as $name) {
		$source .= str_replace(array('mysqli_errno(db::$con)', 'mysqli_insert_id(db::$con)', 'mysqli_affected_rows(db::$con)'), array('0', '77', '$GLOBALS["affected"]'), pg_test_function_source($name)) . "\n";
	}

	return pg_test_php_run('
		define("PG_FUNCTIONS_DIR", $pg_dir);
		class db { public static $con; }
		$GLOBALS["sql"] = array();
		$GLOBALS["affected"] = 1;
		$GLOBALS["asked"] = 0;
		function e($text) { return $text; }
		function pg_schema_has() { return true; }
		function pg_booking_ready() { return true; }
		function pg_booking_lock_name($id) { return "s" . $id; }
		function pg_booking_end_at($start, $minutes) { return $start + 60 * $minutes; }
		function pg_booking_rows_near() { $GLOBALS["sql"][] = "near"; return array(); }
		function pg_booking_busy_from_rows($rows, $now) { return array(); }
		function pg_booking_overlaps($start, $service, $busy) { return false; }
		function pg_booking_customer($booking) { return array("user_id" => 0, "name" => "", "email" => "", "phone" => "", "notes" => ""); }
		function pg_booking_exceptions_clean($exceptions) { return array(); }
		function kept($sql) { $GLOBALS["sql"][] = preg_match("/((?:GET|RELEASE)_LOCK)\(.(\w+)/", $sql, $m) ? $m[1] . " " . $m[2] : implode(" ", array_slice(preg_split("/\s+/", trim($sql)), 0, 3)); }
		function db_value($sql) { kept($sql); return (strpos($sql, "_LOCK(") !== false) ? 1 : $GLOBALS["asked"]; }
		function db_values($sql) { kept($sql); return array(); }
		function db_item($sql) { kept($sql); return array(); }
		function db_items($sql) {
			kept($sql);
			if (strpos($sql, "need_group") !== false) { return array(array("service_id" => 1, "resource_id" => 2, "need_group" => 1), array("service_id" => 1, "resource_id" => 1, "need_group" => 2)); }
			return (strpos($sql, "FROM booking_resources") !== false) ? array(array("id" => 1, "enabled" => 1, "exceptions" => ""), array("id" => 2, "enabled" => 1, "exceptions" => "")) : array();
		}
		function db_q($sql, $values = array()) { kept($sql); return true; }
		' . $source . '
		$service = array("id" => 1, "length_minutes" => 60, "buffer_before" => 0, "buffer_after" => 0);
		$booking = array("service_id" => 1, "staff_id" => 5, "start_at" => 1800000000);
		$out = array();
		' . $steps . '
		echo json_encode($out);');
}

function test_booking_resource_take_nothing_more_is_asked_without_needs()
{
	$out = booking_resource_take_test_run('
		$booking["service"] = $service + array("needs_resources" => "0");
		$out[] = pg_booking_insert($booking, "held", 9, "site", 1);
		$out[] = $GLOBALS["sql"];
		$GLOBALS["sql"] = array();
		$out[] = pg_booking_service_at($booking["service"], 0, 9, 1) === $booking["service"];
		$out[] = $GLOBALS["sql"];
		$out[] = function_exists("pg_booking_resource_claim");');

	if ($out === null) {
		return;
	}

	pg_assert_same('ok', $out[0]['answer'] ?? $out);
	pg_assert_same(array('GET_LOCK s5', 'DELETE bookings, booking_resource_uses', 'near', 'INSERT INTO bookings', 'RELEASE_LOCK s5'), $out[1], 'a hold sends what it sent before resources');
	pg_assert_same(array(true, array(), false), array_slice($out, 2), 'its times ask nothing and the file that takes them is not loaded');
}

function test_booking_resource_take_happens_inside_the_staff_lock()
{
	$out = booking_resource_take_test_run('
		$booking["service"] = $service + array("needs_resources" => "1");
		$out[] = pg_booking_insert($booking, "held", 9, "site", 1);
		$out[] = array_slice($GLOBALS["sql"], 4);');

	if ($out === null) {
		return;
	}

	pg_assert_same('ok', $out[0]['answer'] ?? $out);

	$locks = array_values(preg_grep('/LOCK/', $out[1]));
	pg_assert_same(array('GET_LOCK s0r1', 'GET_LOCK s0r2', 'RELEASE_LOCK s0r2', 'RELEASE_LOCK s0r1', 'RELEASE_LOCK s5'), $locks, 'the lower id first, all of them inside the staff member\'s');
	pg_assert_same(array('INSERT INTO bookings', 'INSERT INTO booking_resource_uses', 'RELEASE_LOCK s0r2'), array_slice($out[1], (int) array_search('INSERT INTO bookings', $out[1], true), 3), 'written before a lock is given back');
}

function test_booking_resource_take_row_write_asks_only_when_refused()
{
	$out = booking_resource_take_test_run('
		require PG_FUNCTIONS_DIR . "/includes/fn/booking_resources.php";
		$tries = array();
		$run = function ($answers) use (&$tries) {
			$tries = array();
			$GLOBALS["sql"] = array();
			$answer = pg_booking_row_write(8, function ($and) use (&$answers, &$tries) { $tries[] = ($and === "") ? "plain" : "guarded"; return array_shift($answers); },
				function ($write) use (&$tries) { $tries[] = "locked"; return $write(); });
			return array($answer, $tries, count($GLOBALS["sql"]));
		};
		$out[] = $run(array("ok"));
		$out[] = $run(array("taken"));
		$out[] = $run(array("changed"));
		$GLOBALS["asked"] = 1;
		$out[] = $run(array("changed", "ok"));');

	if ($out === null) {
		return;
	}

	pg_assert_same(array(
		array('ok', array('guarded'), 0),
		array('taken', array('guarded'), 0),
		array('changed', array('guarded'), 1),
		array('ok', array('guarded', 'locked', 'plain'), 1),
	), $out);
}

// A use goes with its booking: a new place that deletes bookings has to
// decide about them.
function test_booking_resource_take_uses_go_with_their_booking()
{
	$found = array();

	foreach (array_merge(glob(PG_FUNCTIONS_DIR . '/*.php'), glob(PG_FUNCTIONS_DIR . '/includes/{fn,api,workspace}/{,*/}*.php', GLOB_BRACE)) as $file) {
		if (preg_match('/DELETE\s+FROM\s+`?bookings\b/i', (string) file_get_contents($file))) {
			$found[] = basename($file);
		}
	}

	sort($found);

	pg_assert_same(array('booking_resource_take.php', 'booking_resources.php', 'booking_retention.php'), array_values(array_unique($found)));
	pg_assert_contains('pg_booking_resource_uses_gone()', pg_test_function_source('pg_booking_retention_run'));

	foreach (array('pg_booking_clear_expired_hold', 'pg_booking_release_session_hold') as $name) {
		pg_assert_contains('pg_booking_delete_sql(', pg_test_function_source($name), $name);
	}
}
