<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// The rooms and devices of appointment bookings and what each service needs
// of them, over the external API. The rules and the readers are those of the
// panel (includes/fn/booking_resources.php); which rooms a booking took is on
// the booking itself (bookings.php).

if (!defined('PG_API_ENTRY') && !defined('PG_API_PANEL')) {
	exit;
}

require_once(dirname(__FILE__) . '/bookings.php');

// A room or device as the API shows it; $position is its place in the list,
// from 1. Pure.
function api_booking_room_present($row, $position) {

	$days = array();

	foreach (pg_booking_exceptions_clean($row['exceptions']) as $day => $ranges) {

		$days[] = array(
			'day'   => (string)$day,
			'hours' => array_map(function ($range) {

				return array('from' => $range[0], 'until' => $range[1]);

			}, $ranges),
		);

	}

	return array(
		'id'              => (int)$row['id'],
		'name'            => (string)$row['name'],
		'enabled'         => ((int)$row['enabled'] === 1),
		'customer_sees'   => ((int)$row['customer_sees'] === 1),
		'position'        => (int)$position,
		'days_out_of_use' => $days,
		'created_at'      => api_time($row['created_at']),
		'updated_at'      => api_time($row['updated_at']),
	);

}

// What api_booking_room_present() returns.
function api_booking_room_schema() {

	return array(
		'id'              => 'integer',
		'name'            => 'string',
		'enabled'         => 'boolean',
		'customer_sees'   => 'boolean',
		'position'        => 'integer',
		'days_out_of_use' => 'BookingResourceClosedDay[]',
		'created_at'      => 'datetime?',
		'updated_at'      => 'datetime?',
	);

}

// A day out of use: the whole day, or in use for its hours alone.
function api_booking_room_closed_day_schema() {

	return array(
		'day'   => 'string',
		'hours' => 'BookingResourceHours[]',
	);

}

function api_booking_room_hours_schema() {

	return array(
		'from'  => 'string',
		'until' => 'string',
	);

}

// A room's day. $rows are pg_booking_resource_rows() of the day, whose window
// is wider by the buffers. $scope is null for every booking, or the staff
// member whose bookings the reader sees: of the others only when they are.
// Pure.
function api_booking_room_day_present($room, $day, $rows, $services, $staff, $scope, $now, $zone) {

	$from = pg_booking_wall_time($day, '00:00', $zone);

	$until = pg_booking_wall_time($day, '24:00', $zone);

	$rows = array_filter($rows, function ($row) use ($from, $until, $now) {

		return ((int)$row['start_at'] < $until) && ((int)$row['end_at'] > $from) && (pg_booking_slot_holder($row, $now) === 'taken');

	});

	usort($rows, function ($a, $b) {

		return ((int)$a['start_at'] <=> (int)$b['start_at']) ?: ((int)$a['booking_id'] <=> (int)$b['booking_id']);

	});

	$bookings = array();

	foreach ($rows as $row) {

		$own = ($scope === null) || ((int)$row['staff_id'] === (int)$scope);

		$bookings[] = array(
			'id'            => $own ? (int)$row['booking_id'] : null,
			'status'        => $own ? (string)$row['status'] : null,
			'service_name'  => ($own && isset($services[(int)$row['service_id']])) ? (string)$services[(int)$row['service_id']]['name'] : null,
			'staff_name'    => ($own && isset($staff[(int)$row['staff_id']])) ? (string)$staff[(int)$row['staff_id']]['name'] : null,
			'start_at'      => api_time($row['start_at']),
			'end_at'        => api_time($row['end_at']),
			'buffer_before' => (int)$row['buffer_before'],
			'buffer_after'  => (int)$row['buffer_after'],
		);

	}

	$closed = pg_booking_resource_closed(array_intersect_key(pg_booking_exceptions_clean($room['exceptions']), array($day => true)), $zone);

	return array(
		'resource_id' => (int)$room['id'],
		'name'        => (string)$room['name'],
		'enabled'     => ((int)$room['enabled'] === 1),
		'day'         => $day,
		'timezone'    => $zone->getName(),
		'out_of_use'  => array_map(function ($range) {

			return array('start_at' => api_time($range[0]), 'end_at' => api_time($range[1]));

		}, $closed),
		'bookings'    => $bookings,
	);

}

// What api_booking_room_day_present() returns.
function api_booking_room_day_schema() {

	return array(
		'resource_id' => 'integer',
		'name'        => 'string',
		'enabled'     => 'boolean',
		'day'         => 'string',
		'timezone'    => 'string',
		'out_of_use'  => 'BookingResourceRange[]',
		'bookings'    => 'BookingResourceBooking[]',
	);

}

function api_booking_room_range_schema() {

	return array(
		'start_at' => 'datetime',
		'end_at'   => 'datetime',
	);

}

// A booking in a room's day; the first four are null for one of another
// staff member's that the reader may not open.
function api_booking_room_booking_schema() {

	return array(
		'id'            => 'integer?',
		'status'        => 'string?',
		'service_name'  => 'string?',
		'staff_name'    => 'string?',
		'start_at'      => 'datetime',
		'end_at'        => 'datetime',
		'buffer_before' => 'integer',
		'buffer_after'  => 'integer',
	);

}

// A service with what it needs. $needs is its groups => resource ids
// (pg_booking_service_needs()), $resources every room and device. Pure.
function api_booking_service_present($service, $needs, $resources) {

	$known = array_column($resources, null, 'id');

	$list = array();

	foreach ($needs as $ids) {

		$names = array();

		$met = false;

		foreach ($ids as $id) {

			if (isset($known[$id])) {

				$names[] = (string)$known[$id]['name'];

				$met = $met || ((int)$known[$id]['enabled'] === 1);

			}

		}

		$list[] = array('resource_ids' => array_values($ids), 'names' => $names, 'can_be_met' => $met);

	}

	return array(
		'id'             => (int)$service['id'],
		'name'           => (string)$service['name'],
		'length_minutes' => (int)$service['length_minutes'],
		'enabled'        => ((int)$service['enabled'] === 1),
		'needs'          => $list,
	);

}

// What api_booking_service_present() returns.
function api_booking_service_schema() {

	return array(
		'id'             => 'integer',
		'name'           => 'string',
		'length_minutes' => 'integer',
		'enabled'        => 'boolean',
		'needs'          => 'BookingNeed[]',
	);

}

function api_booking_need_schema() {

	return array(
		'resource_ids' => 'integer[]',
		'names'        => 'string[]',
		'can_be_met'   => 'boolean',
	);

}

// Every room and device as the API shows it, in the list's order, by id.
function api_booking_rooms_shown() {

	$out = array();

	foreach (pg_booking_resources() as $index => $row) {

		$out[(int)$row['id']] = api_booking_room_present($row, $index + 1);

	}

	return $out;

}

// Answers one page of a list held whole, whose order is a place from 1: the
// cursor is the place of the last row shown.
function api_booking_rooms_page($rows, $params) {

	$cursor = api_list_cursor($params, false);

	$after = ($cursor !== null) ? max(0, (int)$cursor['v']) : 0;

	$limit = (int)$params['limit'];

	$page = array_slice(array_values($rows), $after, $limit);

	$more = (count($rows) > ($after + $limit));

	api_ok_list($page, $limit, $more ? api_list_cursor_encode($after + $limit, 0, false) : null);

}

function api_booking_rooms_list($params) {

	api_booking_rooms_list_for(api_current_app()['owner'], $params);

}

// api_booking_rooms_list() for one owner: the calling application's, or the
// person who asked an assistant.
function api_booking_rooms_list_for($owner, $params) {

	api_bookings_ready_or_fail();

	api_bookings_scope($owner);

	api_booking_rooms_page(api_booking_rooms_shown(), $params);

}

function api_booking_rooms_get($params) {

	api_booking_rooms_get_for(api_current_app()['owner'], $params);

}

// api_booking_rooms_get() for one owner, as api_booking_rooms_list_for().
function api_booking_rooms_get_for($owner, $params) {

	api_bookings_ready_or_fail();

	api_bookings_scope($owner);

	$rooms = api_booking_rooms_shown();

	if (!isset($rooms[(int)$params['id']])) {

		api_fail_not_found(lang('Room or device'));

	}

	api_ok($rooms[(int)$params['id']]);

}

function api_booking_rooms_day($params) {

	api_booking_rooms_day_for(api_current_app()['owner'], $params);

}

// api_booking_rooms_day() for one owner, as api_booking_rooms_list_for().
function api_booking_rooms_day_for($owner, $params) {

	api_bookings_ready_or_fail();

	$scope = api_bookings_scope($owner);

	$day = (string)$params['day'];

	if (!pg_booking_date_valid($day)) {

		api_fail_validation(lang(array('string' => '{var:1} must be a date, in ISO-8601 or YYYY-MM-DD form.', 'vars' => 'day')), 'day');

	}

	$rooms = array_column(pg_booking_resources(), null, 'id');

	if (!isset($rooms[(int)$params['id']])) {

		api_fail_not_found(lang('Room or device'));

	}

	$zone = new DateTimeZone(date_default_timezone_get());

	$rows = pg_booking_resource_rows(array((int)$params['id']), pg_booking_wall_time($day, '00:00', $zone), pg_booking_wall_time($day, '24:00', $zone), array());

	api_ok(api_booking_room_day_present($rooms[(int)$params['id']], $day, $rows, pg_booking_agenda_services(), pg_booking_agenda_staff(), $scope, time(), $zone));

}

function api_booking_services_list($params) {

	api_booking_services_list_for(api_current_app()['owner'], $params);

}

// api_booking_services_list() for one owner, as api_booking_rooms_list_for().
function api_booking_services_list_for($owner, $params) {

	api_bookings_ready_or_fail();

	api_bookings_scope($owner);

	$services = pg_booking_agenda_services();

	$needs = pg_booking_service_needs(array_keys($services));

	$resources = pg_booking_resources();

	api_booking_rooms_page(array_map(function ($service) use ($needs, $resources) {

		return api_booking_service_present($service, $needs[(int)$service['id']] ?? array(), $resources);

	}, $services), $params);

}
