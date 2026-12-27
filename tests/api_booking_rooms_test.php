<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the rooms and devices of bookings over the external API
 * (includes/api/resources/booking_rooms.php) and what a booking answers of
 * them: the objects as declared, a room's day (who sees whose booking, days
 * out of use, clock changes), what a service needs, the routes and that no
 * public route carries a room's name; who is refused each write, on the REST
 * road and the MCP one.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/booking_rooms.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/schema.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/scopes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/route_files.php');

if (!function_exists('api_time')) {
	function api_time($unix)
	{
		return ((int) $unix > 0) ? gmdate('Y-m-d\\TH:i:s\\Z', (int) $unix) : null;
	}
}

function api_booking_rooms_test_room($changes = array())
{
	return $changes + array('id' => '4', 'name' => 'Room 1', 'enabled' => '1', 'customer_sees' => '0', 'sort_order' => '7',
		'exceptions' => '{"2027-03-02":[],"2027-03-04":[["09:00","12:00"]]}', 'created_at' => '1793000000', 'updated_at' => '1793000100');
}

function api_booking_rooms_test_zone()
{
	return new DateTimeZone('Europe/Berlin');
}

function api_booking_rooms_test_at($local)
{
	return (new DateTime($local, api_booking_rooms_test_zone()))->getTimestamp();
}

function api_booking_rooms_test_row($from, $until, $changes = array())
{
	return $changes + array('resource_id' => '4', 'booking_id' => '12', 'service_id' => '3', 'staff_id' => '5', 'status' => 'confirmed', 'hold_until' => '0',
		'start_at' => (string) api_booking_rooms_test_at($from), 'end_at' => (string) api_booking_rooms_test_at($until), 'buffer_before' => '0', 'buffer_after' => '10');
}

function api_booking_rooms_test_day($day, $rows, $scope = null, $now = 0)
{
	return api_booking_room_day_present(api_booking_rooms_test_room(), $day, $rows, array(3 => array('name' => 'Haircut')), array(5 => array('name' => 'Bora')), $scope, $now, api_booking_rooms_test_zone());
}

function test_api_booking_rooms_present()
{
	$out = api_booking_room_present(api_booking_rooms_test_room(), 2);

	pg_assert_same(array_keys(api_booking_room_schema()), array_keys($out), 'declared as built');
	pg_assert_same(array(4, 'Room 1', true, false, 2), array($out['id'], $out['name'], $out['enabled'], $out['customer_sees'], $out['position']));
	pg_assert_same(array(
		array('day' => '2027-03-02', 'hours' => array()),
		array('day' => '2027-03-04', 'hours' => array(array('from' => '09:00', 'until' => '12:00'))),
	), $out['days_out_of_use']);
	pg_assert_same(array(), api_booking_room_present(api_booking_rooms_test_room(array('exceptions' => null)), 1)['days_out_of_use']);
}

function test_api_booking_rooms_booking_says_what_it_took()
{
	$row = array('id' => '12', 'service_id' => '3', 'staff_id' => '5', 'user_id' => '0', 'name' => 'Ada', 'email' => '', 'phone' => '', 'notes' => '',
		'start_at' => '1793440800', 'end_at' => '1793442600', 'status' => 'confirmed', 'source' => 'api', 'hold_until' => '0', 'created_at' => '1793000000', 'updated_at' => '1793000000');

	pg_assert_same(array(), api_booking_present($row, array(), array())['resources'], 'none is an empty list');

	$took = array(array('id' => 4, 'name' => 'Room 1', 'customer_sees' => 1), array('id' => 9, 'name' => 'Laser', 'customer_sees' => 0));
	$out = api_booking_present($row, array(), array(), $took);

	pg_assert_same(array_keys(api_booking_schema()), array_keys($out), 'declared as built');
	pg_assert_same(array(array('id' => 4, 'name' => 'Room 1', 'customer_sees' => true), array('id' => 9, 'name' => 'Laser', 'customer_sees' => false)), $out['resources']);
	pg_assert_same(array_keys(api_booking_taken_schema()), array_keys($out['resources'][0]));
}

function test_api_booking_rooms_day()
{
	$now = api_booking_rooms_test_at('2027-03-03 08:00');
	$out = api_booking_rooms_test_day('2027-03-03', array(
		api_booking_rooms_test_row('2027-03-03 14:00', '2027-03-03 15:00'),
		api_booking_rooms_test_row('2027-03-03 10:00', '2027-03-03 11:00', array('booking_id' => '13', 'status' => 'requested')),
		api_booking_rooms_test_row('2027-03-03 12:00', '2027-03-03 13:00', array('status' => 'no_show')),
		api_booking_rooms_test_row('2027-03-03 12:00', '2027-03-03 13:00', array('status' => 'held', 'hold_until' => (string) ($now - 1))),
		// Read for its buffer, but over before the day begins.
		api_booking_rooms_test_row('2027-03-02 23:00', '2027-03-03 00:00'),
	), null, $now);

	pg_assert_same(array_keys(api_booking_room_day_schema()), array_keys($out), 'declared as built');
	pg_assert_same(array(4, '2027-03-03', 'Europe/Berlin'), array($out['resource_id'], $out['day'], $out['timezone']));
	pg_assert_same(array(), $out['out_of_use']);
	pg_assert_same(array(13, 12), array_column($out['bookings'], 'id'), 'by start, only those that hold it');
	pg_assert_same(array_keys(api_booking_room_booking_schema()), array_keys($out['bookings'][0]));
	pg_assert_same(array('Haircut', 'Bora', 0, 10), array($out['bookings'][0]['service_name'], $out['bookings'][0]['staff_name'], $out['bookings'][0]['buffer_before'], $out['bookings'][0]['buffer_after']));
}

function test_api_booking_rooms_day_out_of_use()
{
	$day = function ($day) {
		return array_map(function ($range) {
			return array($range['start_at'], $range['end_at']);
		}, api_booking_rooms_test_day($day, array())['out_of_use']);
	};

	pg_assert_same(array(array('2027-03-01T23:00:00Z', '2027-03-02T23:00:00Z')), $day('2027-03-02'), 'the whole day, that day alone');
	pg_assert_same(array(array('2027-03-03T23:00:00Z', '2027-03-04T08:00:00Z'), array('2027-03-04T11:00:00Z', '2027-03-04T23:00:00Z')), $day('2027-03-04'), 'around the hours in use');
}

// A staff member with the user role reads when a room is taken, as the free
// times show it, and of others' bookings nothing more.
function test_api_booking_rooms_day_of_a_staff_member()
{
	$rows = array(
		api_booking_rooms_test_row('2027-03-03 10:00', '2027-03-03 11:00'),
		api_booking_rooms_test_row('2027-03-03 14:00', '2027-03-03 15:00', array('booking_id' => '14', 'staff_id' => '6')),
	);
	$out = api_booking_rooms_test_day('2027-03-03', $rows, 6)['bookings'];

	pg_assert_same(array(null, null, null, null), array($out[0]['id'], $out[0]['service_name'], $out[0]['staff_name'], $out[0]['status']), 'another\'s');
	pg_assert_same('2027-03-03T09:00:00Z', $out[0]['start_at'], 'when it is taken');
	pg_assert_same(14, $out[1]['id'], 'their own');
}

function test_api_booking_rooms_service_needs()
{
	$resources = array(api_booking_rooms_test_room(), api_booking_rooms_test_room(array('id' => '9', 'name' => 'Laser', 'enabled' => '0')));
	$service = array('id' => '3', 'name' => 'Haircut', 'length_minutes' => '30', 'enabled' => '1');
	$out = api_booking_service_present($service, array(0 => array(4, 9), 2 => array(9), 3 => array(77)), $resources);

	pg_assert_same(array_keys(api_booking_service_schema()), array_keys($out), 'declared as built');
	pg_assert_same(array(3, 'Haircut', 30, true), array($out['id'], $out['name'], $out['length_minutes'], $out['enabled']));
	pg_assert_same(array(array(4, 9), array(9), array(77)), array_column($out['needs'], 'resource_ids'));
	pg_assert_same(array('Room 1', 'Laser'), $out['needs'][0]['names']);
	pg_assert_same(array(), $out['needs'][2]['names'], 'one that is gone');
	pg_assert_same(array(true, false, false), array_column($out['needs'], 'can_be_met'), 'switched off or gone meets nothing');
	pg_assert_same(array_keys(api_booking_need_schema()), array_keys($out['needs'][0]));
	pg_assert_same(array(), api_booking_service_present($service, array(), $resources)['needs']);
}

function test_api_booking_rooms_routes()
{
	$routes = array_column(api_schema(), null, 'id');
	$order = array_flip(array_keys($routes));

	foreach (array('bookings.resources.list', 'bookings.resources.get', 'bookings.resources.day', 'bookings.services.list') as $id) {
		pg_assert_same('bookings:read', $routes[$id]['scope'] ?? '', $id);
		pg_assert_same('booking_rooms', api_route_file($id), $id . ' is not in the file every booking call loads');
		pg_assert_true($order[$id] < $order['bookings.get'], $id . ' is matched before /bookings/{id}');
	}

	foreach (array('bookings.resources.create', 'bookings.resources.update', 'bookings.services.needs') as $id) {
		pg_assert_same('bookings:write', $routes[$id]['scope'] ?? '', $id);
		pg_assert_same('POST', $routes[$id]['method'], $id);
		pg_assert_true(!empty($routes[$id]['dry_run']), $id . ' is rehearsable');
		pg_assert_same('booking_rooms', api_route_file($id));
	}

	foreach (array_keys($routes) as $id) {
		pg_assert_false((strpos($id, 'bookings.resources.') === 0) && (strpos($id, 'delete') !== false), 'a room is switched off, never deleted');
	}

	pg_assert_contains('resource_id', implode(' ', array_column($routes['bookings.list']['params'], 'name')), 'the bookings of one room');
}

// The names of rooms, also of one the customer is not told of, are read
// under bookings:read alone.
function test_api_booking_rooms_no_public_route_carries_a_room()
{
	$seen = 0;

	foreach (api_schema() as $route) {
		if (strpos(json_encode($route['returns'] ?? ''), 'Booking') === false) {
			continue;
		}

		$seen++;
		pg_assert_true(empty($route['public']), $route['id'] . ' is not public');
		pg_assert_contains('bookings:', (string) $route['scope'], $route['id']);
	}

	pg_assert_true($seen >= 11, 'routes looked at: ' . $seen);
}

// A refusal of a check, as the client reads it: its field and its words.
function api_booking_rooms_test_refusal($call)
{
	$was = api_send_capture();
	api_send_capture(true);

	try {
		$call();
	} catch (ApiAnswerCaptured $answer) {
		return array($answer->status, $answer->body['error']['field'] ?? '', $answer->body['error']['message'] ?? '');
	} finally {
		api_send_capture($was);
	}

	return array(200, '', '');
}

function test_api_booking_rooms_day_rows()
{
	$rows = api_booking_room_day_rows(array(
		array('day' => '2027-03-02', 'last_day' => '2027-03-05'),
		array('day' => '2027-03-09', 'hours' => array(array('from' => '09:00', 'until' => '12:00'), array('from' => '13:00', 'until' => '24:00'))),
	));
	$read = pg_booking_settings_exceptions_from_rows($rows['x_from'], $rows['x_to'], $rows['x_open'], $rows['x_close'], '2027-03-01');

	pg_assert_same(array(), array_merge($read['bad'], $read['long']));
	pg_assert_same(array('2027-03-02', '2027-03-03', '2027-03-04', '2027-03-05', '2027-03-09'), array_keys($read['exceptions']));
	pg_assert_same(array(array('09:00', '12:00'), array('13:00', '24:00')), $read['exceptions']['2027-03-09'], 'both ranges of one day');

	// Nothing that is no day is passed over in silence, or taken as a whole day.
	foreach (array(array(), 'x', array('day' => ''), array('day' => '2027-02-30'), array('day' => '2027-03-02', 'hours' => 'x'), array('day' => '2027-03-02', 'hours' => array(array())),
		array('day' => '2027-03-02', 'hours' => array(array('from' => '12:00', 'until' => '09:00'))), array('day' => '2027-03-02', 'hours' => array(array('from' => '12:00')))) as $item) {
		$rows = api_booking_room_day_rows(array($item));
		$read = pg_booking_settings_exceptions_from_rows($rows['x_from'], $rows['x_to'], $rows['x_open'], $rows['x_close'], '2027-03-01');
		pg_assert_same(array(0), $read['bad'], json_encode($item));
	}
}

function test_api_booking_rooms_write_is_checked_as_the_screen_checks()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_resource_settings.php');

	$rooms = array(api_booking_rooms_test_room(), api_booking_rooms_test_room(array('id' => '9', 'name' => 'Laser', 'exceptions' => null)));
	$prepare = function ($params, $id = 0) use ($rooms) {
		return api_booking_room_prepare($params, $id, $rooms, '2027-03-01');
	};

	$new = $prepare(array('name' => ' Room 2 '));
	pg_assert_same(array('name' => 'Room 2', 'enabled' => 1, 'customer_sees' => 1, 'exceptions' => array()), $new['row'], 'on and named to the customer');

	$off = $prepare(array('enabled' => false), 4);
	pg_assert_same(array('Room 1', 0, 0), array($off['row']['name'], $off['row']['enabled'], $off['row']['customer_sees']), 'the rest stays');
	pg_assert_same(array('2027-03-02', '2027-03-04'), array_keys($off['row']['exceptions']), 'its days too');
	pg_assert_same(null, $prepare(array('enabled' => true), 4)['row'], 'nothing changes, nothing is written');
	pg_assert_same(array(), $prepare(array('days_out_of_use' => array()), 4)['row']['exceptions'], 'an empty list takes them away');

	foreach (array(
		array(array('name' => ' '), 0, 'name', 'name'),
		array(array('name' => 'laser'), 0, 'name', 'twice'),
		array(array('name' => 'LASER'), 4, 'name', 'twice'),
		array(array('days_out_of_use' => array(array('day' => 'x'))), 4, 'days_out_of_use', 'days'),
		array(array('days_out_of_use' => array(array('day' => '2027-03-02', 'last_day' => '2029-03-02'))), 4, 'days_out_of_use', 'long'),
	) as $case) {
		pg_assert_same(array(422, $case[2], pg_booking_resource_refusal_text($case[3])), api_booking_rooms_test_refusal(function () use ($prepare, $case) {
			$prepare($case[0], $case[1]);
		}), json_encode($case[0]));
	}

	pg_assert_same('9,4', api_booking_room_order($rooms, 9, 1));
	pg_assert_same('9,4', api_booking_room_order($rooms, 4, 50), 'past the end is last');
	pg_assert_same('4,12,9', api_booking_room_order($rooms, 12, 2), 'a new one');
}

// The words live in one place, which the screen, the routes and the
// assistants' kinds read.
function test_api_booking_rooms_one_set_of_words()
{
	$save = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/settings/bookings.save.php');

	pg_assert_contains('pg_booking_resource_refusal_text(', $save);
	pg_assert_contains('pg_booking_need_refusal_text(', $save);
	pg_assert_false(strpos($save, "lang('Type a name for the room or device.')"), 'not written a second time');
}

// The three writes, called by a key that only reads, by one whose owner has
// the user role, and by a manager's, whose calls write: over a database, so a
// call that is not refused is seen by its rows
// (helpers/api_booking_rooms_doors_run.php).
function test_api_booking_rooms_writes_are_refused_without_the_right()
{
	$rows = array_values(array_filter(api_schema(), function ($route) {
		return in_array($route['id'], array('bookings.resources.create', 'bookings.resources.update', 'bookings.services.needs'), true);
	}));
	$output = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/api_booking_rooms_doors_run.php') . ' ' . escapeshellarg(base64_encode(json_encode($rows))) . ' 2>&1');
	$marker = strrpos($output, '@@RESULT@@');
	$out = ($marker === false) ? null : json_decode(substr($output, $marker + 10), true);

	pg_assert_true(is_array($out), 'the calls ran: ' . substr($output, 0, 600));

	if (!is_array($out)) {
		return;
	}

	$routes = array('create' => 'bookings.resources.create', 'update' => 'bookings.resources.update', 'patch' => 'bookings.resources.update', 'needs' => 'bookings.services.needs');

	foreach (array('rest', 'mcp') as $road) {
		foreach ($routes as $call => $route) {
			if (($road === 'mcp') && ($call === 'patch')) {
				continue;
			}

			$of = $road . ' ' . $call;

			$read = $out['read'][$road][$call];
			pg_assert_same($route, $read['route'], $of);
			pg_assert_same(array(403, 'insufficient_scope', false), array($read['status'], $read['code'], $read['written']), $of . ': a key with bookings:read alone');
			pg_assert_false($read['offered'], $of . ': no tool of that key');

			$staff = $out['staff'][$road][$call];
			pg_assert_true(in_array('bookings:write', $staff['scopes'], true), 'a staff member\'s key holds the permission, for their own bookings');
			pg_assert_same(array(403, 'forbidden', false), array($staff['status'], $staff['code'], $staff['written']), $of . ': a key whose owner has the user role');

			$full = $out['full'][$road][$call];
			pg_assert_same(array(($call === 'create') ? 201 : 200, '', true), array($full['status'], $full['code'], $full['written']), $of . ': a manager\'s key writes');
		}
	}
}
