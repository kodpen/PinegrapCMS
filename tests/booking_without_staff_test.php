<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a service no staff member takes (booking_services.own_hours):
 * its times, the write of its booking under its rooms' locks alone, the
 * settings that switch it on, and the readers of bookings.staff_id, which
 * find 0 there.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_agenda.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_move.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_links.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_deposits.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_messages.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_settings.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_resource_settings.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/widgets_booking.php');
require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/run.php');
require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/cards/bookings.php');

// A desk service open on Mondays from nine to one.
function booking_without_staff_test_service($more = array())
{
	return $more + array('id' => 4, 'name' => 'Desk', 'length_minutes' => 60, 'buffer_before' => 0, 'buffer_after' => 0,
		'enabled' => 1, 'needs_resources' => 1, 'own_hours' => '{"1":[["09:00","13:00"]]}');
}

function booking_without_staff_test_member($id, $services)
{
	return array('id' => $id, 'user_id' => 10 + $id, 'name' => 'Member ' . $id, 'service_ids' => $services, 'enabled' => 1, 'account_enabled' => true, 'hours' => '', 'exceptions' => '');
}

function test_booking_without_staff_who_takes_a_service()
{
	$staff = array(booking_without_staff_test_member(1, array(4, 5)), booking_without_staff_test_member(2, array(5)));

	pg_assert_same(array(0), array_column(pg_booking_service_staff(booking_without_staff_test_service(), $staff), 'id'), 'nobody, although a member still names it');
	pg_assert_same(array(1), array_column(pg_booking_service_staff(booking_without_staff_test_service(array('own_hours' => null)), $staff), 'id'), 'its members while it has no hours of its own');
	pg_assert_same(array(1), array_column(pg_booking_service_staff(array('id' => 4), $staff), 'id'), 'before the upgrade');
	pg_assert_same(array(), pg_booking_service_staff(booking_without_staff_test_service(array('needs_resources' => 0)), $staff), 'without a room or device nothing says when it is free');
}

function test_booking_without_staff_times_are_its_own_hours_and_rooms()
{
	$zone = new DateTimeZone('UTC');
	$at = function ($hour) use ($zone) { return (new DateTime('2027-03-01 ' . $hour, $zone))->getTimestamp(); };
	$taken = array(array($at('10:00'), $at('11:00')));
	$hours = function ($rooms, $busy = array()) use ($at) {
		$service = booking_without_staff_test_service(array('needs' => array(1 => array_keys($rooms)), 'needs_busy' => $rooms));

		return array_map(function ($start) use ($at) { return 9 + (($start - $at('09:00')) / 3600); },
			pg_booking_slots($service, pg_booking_service_staff($service, array())[0], '2027-03-01', $busy, $at('00:00'), array('zone' => 'UTC', 'lead_minutes' => 0, 'horizon_days' => 60)));
	};

	pg_assert_same(array(9, 11, 12), $hours(array(7 => $taken)), 'the only desk is taken at ten');
	pg_assert_same(array(9, 10, 11, 12), $hours(array(7 => $taken, 8 => array())), 'another one is free');
	pg_assert_same(array(), $hours(array(7 => array()), array(array($at('00:00'), $at('24:00')))), 'a holiday closes the day');
}

function test_booking_without_staff_only_the_holidays_of_the_company_close_it()
{
	$event = function ($kind, $scope) {
		return array('kind' => $kind, 'scope' => $scope, 'starts_at' => 500, 'ends_at' => 600, 'department_id' => 3, 'people' => array(0));
	};
	$count = function ($event) {
		return count(pg_booking_ws_busy(array($event), array(array('id' => 0, 'user_id' => 0, 'exceptions' => '')), array())[0] ?? array());
	};

	pg_assert_same(1, $count($event('holiday', 'company')));
	pg_assert_same(0, $count($event('meeting', 'company')), 'a company meeting closes no room');
	pg_assert_same(0, $count($event('holiday', 'people')), 'nor does one person\'s day');
}

// Runs steps on pg_booking_insert() with a database that keeps the whole text
// of each statement and answers with two resources, one need each.
function booking_without_staff_test_run($steps)
{
	$source = '';

	foreach (array('pg_booking_insert', 'pg_booking_takes_resources', 'pg_booking_clear_expired_hold', 'pg_booking_insert_answer', 'pg_booking_unstaffed', 'pg_booking_staff_lock', 'pg_booking_staff_unlock') as $name) {
		$source .= str_replace(array('mysqli_errno(db::$con)', 'mysqli_insert_id(db::$con)', 'mysqli_affected_rows(db::$con)'), array('0', '77', '1'), pg_test_function_source($name)) . "\n";
	}

	return pg_test_php_run('
		define("PG_FUNCTIONS_DIR", $pg_dir);
		class db { public static $con; }
		$GLOBALS["sql"] = array();
		$GLOBALS["taken"] = array();
		$GLOBALS["needs"] = array(array("service_id" => 4, "resource_id" => 9, "need_group" => 1), array("service_id" => 4, "resource_id" => 7, "need_group" => 2));
		function e($text) { return $text; }
		function pg_schema_has() { return true; }
		function pg_booking_ready() { return true; }
		function pg_booking_lock_name($id) { return "s" . $id; }
		function pg_booking_end_at($start, $minutes) { return $start + 60 * $minutes; }
		function pg_booking_rows_near() { $GLOBALS["sql"][] = "near"; return array(); }
		function pg_booking_busy_from_rows($rows, $now) { return $rows ? array(array(0, 9999999999)) : array(); }
		function pg_booking_overlaps($start, $service, $busy) { return (bool) $busy; }
		function pg_booking_customer($booking) { return array("user_id" => 0, "name" => "", "email" => "", "phone" => "", "notes" => ""); }
		function pg_booking_exceptions_clean($exceptions) { return array(); }
		function kept($sql) { $GLOBALS["sql"][] = trim(preg_replace("/\s+/", " ", $sql)); }
		function db_value($sql) { kept($sql); return (strpos($sql, "_LOCK(") !== false) ? 1 : 0; }
		function db_values($sql) { kept($sql); return array(); }
		function db_item($sql) { kept($sql); return array(); }
		function db_items($sql) {
			kept($sql);
			if (strpos($sql, "need_group") !== false) { return $GLOBALS["needs"]; }
			if (strpos($sql, "booking_resource_uses") !== false) { return $GLOBALS["taken"]; }
			return (strpos($sql, "FROM booking_resources") !== false) ? array(array("id" => 7, "enabled" => 1, "exceptions" => ""), array("id" => 9, "enabled" => 1, "exceptions" => "")) : array();
		}
		function db_q($sql, $values = array()) { kept($sql); return true; }
		function said($word) { return array_values(preg_grep("/" . $word . "/", $GLOBALS["sql"])); }
		' . $source . '
		$desk = array("id" => 4, "length_minutes" => 60, "buffer_before" => 0, "buffer_after" => 0, "needs_resources" => "1", "own_hours" => "{\"1\":[[\"09:00\",\"13:00\"]]}");
		$booking = array("service" => $desk, "service_id" => 4, "staff_id" => 0, "start_at" => 1800000000);
		$out = array();
		' . $steps . '
		echo json_encode($out);');
}

function test_booking_without_staff_is_written_under_its_rooms_locks()
{
	$out = booking_without_staff_test_run('
		$out[] = pg_booking_insert($booking, "held", 9, "site", 1);
		$out[] = array_map(function ($sql) { preg_match("/(GET|RELEASE)_LOCK\(.(\w+)/", $sql, $m); return $m[1] . " " . $m[2]; }, said("_LOCK\("));
		$out[] = in_array("near", $GLOBALS["sql"], true);
		$out[] = said("INSERT INTO bookings");
		$out[] = count(said("AND lane = 9 AND id <> 0"));');

	if ($out === null) {
		return;
	}

	pg_assert_same('ok', $out[0]['answer'] ?? $out);
	pg_assert_same(array('GET s0r7', 'GET s0r9', 'RELEASE s0r9', 'RELEASE s0r7'), $out[1], 'the rooms\' locks, the lower id first, and no staff member\'s');
	pg_assert_same(false, $out[2], 'no other booking without staff is asked for: another desk is no overlap');
	pg_assert_contains('updated_at, lane)', $out[3][0] ?? '');
	pg_assert_contains('?, 9)', $out[3][0] ?? '', 'the lane is the first need\'s');
	pg_assert_true($out[4] > 0, 'a hold that ran out is cleared in its lane alone');
}

function test_booking_without_staff_is_refused_without_a_free_room()
{
	$out = booking_without_staff_test_run('
		$GLOBALS["needs"] = array();
		$out[] = pg_booking_insert($booking, "held", 9, "site", 1)["answer"];
		$out[] = pg_booking_insert(array("staff_id" => 5) + $booking, "held", 9, "site", 1)["answer"];
		$staffed = array("service" => array("own_hours" => null) + $desk) + $booking;
		$out[] = pg_booking_insert($staffed, "held", 9, "site", 1)["answer"];
		$out[] = said("INSERT INTO bookings");');

	if ($out === null) {
		return;
	}

	pg_assert_same(array('invalid', 'invalid', 'invalid', array()), $out, 'no need left, a staff member on a service nobody takes, nobody on a service with staff');
}

// A site without such a service sends what it sent before the lane.
function test_booking_without_staff_leaves_a_staff_members_statements_alone()
{
	$out = booking_without_staff_test_run('
		$out[] = pg_booking_insert(array("service" => array("own_hours" => null) + $desk, "staff_id" => 5) + $booking, "held", 9, "site", 1)["answer"];
		$out[] = said("lane");
		$out[] = said("INSERT INTO bookings");');

	if ($out === null) {
		return;
	}

	pg_assert_same(array('ok', array()), array_slice($out, 0, 2), 'no statement names the lane, which an older database does not have');
	pg_assert_contains("updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, '', ?, ?, ?, ?)", $out[2][0] ?? '');
	pg_assert_false(strpos(pg_booking_deposit_mark_paid_query(3, 'held', 'confirm', 9)['sql'], 'lane') !== false, 'nor does the paid deposit');
	pg_assert_contains('bookings.lane = 7, ', pg_booking_deposit_mark_paid_query(3, 'cancelled', 'rebook', 9, false, 7)['sql']);
}

function test_booking_without_staff_agenda_and_move()
{
	$desk = booking_without_staff_test_service();
	$staff = array(1 => booking_without_staff_test_member(1, array(4)), 2 => booking_without_staff_test_member(2, array(4)));
	$booking = array('id' => 7, 'service_id' => 4, 'staff_id' => 0, 'start_at' => 1800000000, 'status' => 'confirmed');

	pg_assert_same($staff, pg_booking_agenda_takers(array('own_hours' => null) + $desk, $staff, null));
	pg_assert_same(array(0 => lang('No staff member')), array_map(function ($row) { return $row['name']; }, pg_booking_agenda_takers($desk, $staff, null)));
	pg_assert_same(array(), pg_booking_agenda_takers($desk, $staff, 1), 'a member who sees only their own bookings makes none that is nobody\'s');

	pg_assert_same(array(0), array_keys(pg_booking_move_targets($staff, $booking, null, $desk)));
	pg_assert_same(array(1, 0), array_keys(pg_booking_move_targets($staff, array('staff_id' => 1) + $booking, null, $desk)), 'one made with a member may stay with them');
	pg_assert_same(array(1, 2), array_keys(pg_booking_move_targets($staff, $booking, null, array('own_hours' => null) + $desk)), 'back with staff: it is handed to one');
	pg_assert_same(0, pg_booking_move_target(null, array(0 => array()), 0));
	pg_assert_same(null, pg_booking_move_target(null, array(1 => array(), 2 => array()), 0), 'one must be chosen');
	pg_assert_same(false, pg_booking_move_member_gone($staff, 0), 'nobody is no member who left');
	pg_assert_same('edit_booking.php?id=7&move=1&staff_id=0', pg_booking_move_url(7, array('staff_id' => 0, 'date' => '')));

	$fields = array('service_id' => 4, 'staff_id' => 0, 'start_at' => 1800000000, 'name' => 'Ann', 'email' => 'ann@example.com', 'phone' => '');
	$errors = function ($fields, $service) use ($staff) {
		return array_keys(pg_booking_agenda_check($fields, array(4 => $service), pg_booking_agenda_takers($service, $staff, null)));
	};
	pg_assert_same(array(), $errors($fields, $desk));
	pg_assert_same(array('staff_id'), $errors(array('staff_id' => 1) + $fields, $desk), 'a member on a service nobody takes');
	pg_assert_same(array('staff_id'), $errors($fields, array('own_hours' => null) + $desk), 'nobody on a service with staff');
}

function test_booking_without_staff_api_staff_id()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/bookings.php');

	$desk = booking_without_staff_test_service() + array('id' => 4);
	$cut = array('own_hours' => null) + $desk;
	$member = array(1 => array('id' => 1, 'name' => 'Ada', 'service_ids' => array(4)));
	$errors = function ($params, $service) use ($member) {
		$fields = array('service_id' => 4, 'staff_id' => api_booking_create_staff($params), 'start_at' => 1800010800, 'name' => 'Ada', 'email' => 'a@example.com');

		return pg_booking_agenda_check($fields, array(4 => $service), pg_booking_agenda_takers($service, $member, null));
	};

	pg_assert_same(array(), $errors(array(), $desk), 'nobody takes it: left out');
	pg_assert_same(array(), $errors(array('staff_id' => 0), $desk), 'nobody takes it: 0');
	pg_assert_same(array('staff_id' => lang('No staff member takes this service: leave the staff member out.')), $errors(array('staff_id' => 1), $desk), 'nobody takes it: a member');
	pg_assert_same(array('staff_id' => lang('Choose a staff member.')), $errors(array(), $cut), 'staff take it: left out');
	pg_assert_same(array('staff_id' => lang('Choose a staff member.')), $errors(array('staff_id' => 0), $cut), 'staff take it: 0');
	pg_assert_same(array(), $errors(array('staff_id' => 1), $cut), 'staff take it: a member');

	pg_assert_true(api_booking_move_crosses(array('staff_id' => 0), array('staff_id' => 1)), 'to none, no time named');
	pg_assert_true(api_booking_move_crosses(array('staff_id' => 1), array('staff_id' => 0)), 'to a member, no time named');
	pg_assert_false(api_booking_move_crosses(array('staff_id' => 1, 'start' => 1800010800), array('staff_id' => 0)), 'with the time');
	pg_assert_false(api_booking_move_crosses(array('staff_id' => 2), array('staff_id' => 1)), 'from member to member');
	pg_assert_false(api_booking_move_crosses(array('start' => 1800010800), array('staff_id' => 0)), 'the time alone');
}

function test_booking_without_staff_widget_asks_for_nobody()
{
	$staff = array(booking_without_staff_test_member(1, array(4, 5)));
	$map = pg_booking_widget_staff_map(array(booking_without_staff_test_service(), array('id' => 5)), $staff);

	pg_assert_same(array(array('id' => 0, 'name' => '')), $map['4'] ?? ($map[4] ?? $map), 'one entry, so the step is passed over');
	pg_assert_same(array(5), array_column(pg_booking_link_services(array(booking_without_staff_test_service(), array('id' => 5)), $staff[0]), 'id'), 'a member\'s own link never offers it');
}

function test_booking_without_staff_settings()
{
	$row = array('name' => 'Desk', 'length' => '60', 'before' => '', 'after' => '', 'price' => '', 'enabled' => '1');
	$hours = array('alone_seen' => '1', 'alone' => '1', 'h1a' => '09:00', 'h1b' => '13:00');

	pg_assert_same(false, array_key_exists('own_hours', pg_booking_settings_service_clean($row)['values']), 'a drawer without the switch changes nothing');
	pg_assert_same('', pg_booking_settings_service_clean($row + array('alone_seen' => '1'))['values']['own_hours']);
	pg_assert_same('hours', pg_booking_settings_service_clean($row + array('alone_seen' => '1', 'alone' => '1'))['error']);

	$clean = pg_booking_settings_service_clean($row + $hours);
	pg_assert_same(array('', '{"1":[["09:00","13:00"]]}'), array($clean['error'], $clean['values']['own_hours']));

	$known = array(4 => booking_without_staff_test_service(), 5 => array('id' => 5, 'own_hours' => null));
	pg_assert_same(array(4), pg_booking_settings_unstaffed(array(), $known));
	pg_assert_same(array(5, 4), pg_booking_settings_unstaffed(array(5 => array('own_hours' => 'x')), $known), 'as posted, else as stored');
	pg_assert_same(array(), pg_booking_settings_unstaffed(array(4 => array('own_hours' => '')), $known), 'back with staff');

	pg_assert_same(array(5), pg_booking_needs_missing(array(4, 5), array(), array(4 => array(1 => array(7)))), 'none stored');
	pg_assert_same(array(4), pg_booking_needs_missing(array(4), array(4 => array()), array(4 => array(1 => array(7)))), 'the last one taken off');
	pg_assert_same(array(), pg_booking_needs_missing(array('new'), array('new' => array(1 => array(7))), array()));

	pg_assert_same(array(), pg_booking_settings_services_to_write(array(5 => array('own_hours' => '')), $known), 'an empty column that stays empty writes nothing');
	pg_assert_contains(lang('No staff member'), pg_booking_settings_service_line(booking_without_staff_test_service(array('price' => 0)), array('.', ','), ''));
}

function test_booking_without_staff_names_nobody()
{
	$row = array('id' => 7, 'service_id' => 4, 'staff_id' => 0, 'name' => 'Ann', 'email' => '', 'phone' => '', 'start_at' => 1800000000, 'end_at' => 1800003600,
		'status' => 'confirmed', 'hold_until' => 0, 'source' => 'site', 'service_name' => 'Desk');

	pg_assert_same(lang('No staff member'), pg_booking_agenda_staff_label(array(), 0));
	pg_assert_same('Ann', pg_dashboard_v2_bookings_view(array($row), array(), null, 0, 1799999000, '')['rows'][0]['meta'], 'the dashboard card: no "with"');
	pg_assert_false(strpos(pg_booking_ics($row + array('staff_name' => ''), array('host' => 'example.com', 'store' => 'Shop'), 1), 'DESCRIPTION') !== false, 'the calendar file has no line for them');
}

function test_booking_without_staff_schema()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/migrations/2026.11.0.php');
	$body = substr($source, (int) strpos($source, 'function upgrade_2026_11_0_booking_without_staff()'));

	pg_assert_contains("install_add_column('booking_services', 'own_hours', \"TEXT NULL", $body);
	pg_assert_contains("install_add_column('bookings', 'lane', \"INT UNSIGNED NOT NULL DEFAULT 0", $body);
	pg_assert_contains('ADD UNIQUE INDEX idx_staff_slot (staff_id, lane, slot_at)', $body);

	$baseline = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/install/baseline.sql');
	pg_assert_contains('UNIQUE KEY `idx_staff_slot` (`staff_id`,`lane`,`slot_at`)', $baseline);
	pg_assert_contains("`own_hours` text DEFAULT NULL", $baseline);
}

/**
 * pg_booking_staff_for() never answers the stand-in of a service nobody takes,
 * so a door that asks it by itself turns such a service away.
 */
function test_every_door_asks_who_takes_the_service_the_same_way()
{
	$asks = array();

	foreach (glob(dirname(__DIR__) . '/pinegrap/includes/fn/*.php') as $file) {
		$asks[basename($file)] = preg_match_all('/(?<!function )pg_booking_staff_for\(\$/', file_get_contents($file));
	}

	pg_assert_same(array('bookings.php' => 1), array_filter($asks), 'only pg_booking_service_staff() asks it');
}
