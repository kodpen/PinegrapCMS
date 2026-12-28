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
// panel (includes/fn/booking_resources.php), the checks, their words and the
// writes those of its Rooms and equipment row and a service's Needs
// (includes/fn/booking_resource_settings.php); which rooms a booking took is
// on the booking itself (bookings.php). A room is switched off, never deleted.

if (!defined('PG_API_ENTRY') && !defined('PG_API_PANEL')) {
	exit;
}

require_once(dirname(__FILE__) . '/bookings.php');

// Days out of use as the API shows them: each day with the hours it can still
// be booked in, none for a whole day. Pure.
function api_booking_room_days_present($exceptions) {

	$days = array();

	foreach (pg_booking_exceptions_clean($exceptions) as $day => $ranges) {

		$days[] = array(
			'day'        => (string)$day,
			'open_hours' => array_map(function ($range) {

				return array('from' => $range[0], 'until' => $range[1]);

			}, $ranges),
		);

	}

	return $days;

}

// A room or device as the API shows it; $position is its place in the list,
// from 1. Pure.
function api_booking_room_present($row, $position) {

	return array(
		'id'              => (int)$row['id'],
		'name'            => (string)$row['name'],
		'enabled'         => ((int)$row['enabled'] === 1),
		'customer_sees'   => ((int)$row['customer_sees'] === 1),
		'position'        => (int)$position,
		'days_out_of_use' => api_booking_room_days_present($row['exceptions']),
		'created_at'      => api_time($row['created_at']),
		'updated_at'      => api_time($row['updated_at']),
	);

}

// What a changed room or device is answered with: warnings only when bookings
// are left in one taken out of use.
function api_booking_room_changed_schema() {

	return api_booking_room_schema() + array('warnings' => 'string[]');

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

// A day out of use: the whole day, or all of it but its open hours.
function api_booking_room_closed_day_schema() {

	return array(
		'day'        => 'string',
		'open_hours' => 'BookingResourceHours[]',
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
		'place'          => (string)($service['place'] ?? ''),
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
		'place'          => 'string',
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

/* ---------------------------------------------------------------------------
   Writes
   --------------------------------------------------------------------------- */

// Only who may open Site Settings changes a room or a need: a staff member
// with the user role reads them. $owner as api_booking_rooms_list_for().
function api_booking_rooms_writer_or_fail($owner = null) {

	api_bookings_ready_or_fail();

	if (api_bookings_scope($owner) !== null) {

		api_fail(403, 'forbidden', lang('Access denied'));

	}

	if (!pg_booking_resources_ready()) {

		api_fail(503, 'service_unavailable', lang('The database has not been upgraded yet. Run the software update first.'));

	}

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_resource_settings.php');

}

// days_out_of_use as the rows the screen's drawer posts: a row a range of
// hours, one without hours for a whole day. What is no day is given as text
// no day reads, so the screen's own check refuses it. $key is the name an item
// holds its hours under. Pure.
function api_booking_room_day_rows($days, $key = 'open_hours') {

	$rows = array('x_from' => array(), 'x_to' => array(), 'x_open' => array(), 'x_close' => array());

	$text = function ($item, $key) {

		$value = (is_array($item) && isset($item[$key])) ? $item[$key] : '';

		return is_scalar($value) ? trim((string)$value) : '-';

	};

	foreach ((array)$days as $item) {

		$hours = (is_array($item) && isset($item[$key])) ? $item[$key] : array();

		foreach (is_array($hours) ? ($hours ?: array(null)) : array('-') as $range) {

			$open = $text($range, 'from');

			$close = $text($range, 'until');

			$rows['x_from'][] = ($text($item, 'day') !== '') ? $text($item, 'day') : '-';
			$rows['x_to'][] = $text($item, 'last_day');
			$rows['x_open'][] = (($range !== null) && ($open === '')) ? '-' : $open;
			$rows['x_close'][] = (($range !== null) && ($close === '')) ? '-' : $close;

		}

	}

	return $rows;

}

// What a day keeps open once a stretch of it is closed. $open and $closed are
// ranges as pg_booking_ranges_clean() gives them. Pure.
function api_booking_room_hours_left($open, $closed) {

	foreach ($closed as $shut) {

		$left = array();

		foreach ($open as $range) {

			// Times are HH:MM up to 24:00, so they compare as text; a part that
			// ends where it starts is dropped below.
			$left[] = array($range[0], min($range[1], $shut[0]));

			$left[] = array(max($range[0], $shut[1]), $range[1]);

		}

		$open = pg_booking_ranges_clean($left);

	}

	return $open;

}

// Days out of use once closed_hours are taken out of them: a day that kept
// hours keeps what is left of those, a day out of use stays so, any other day
// keeps the rest of itself, as a room has no weekly hours. An item without
// hours closes its days whole. $closed are items of day, last_day and hours.
// Answers exceptions, and error: '' or a reason of
// pg_booking_resource_refusal_text(). Pure.
function api_booking_room_closed_out($exceptions, $closed, $today) {

	$days = pg_booking_exceptions_clean($exceptions);

	$rows = api_booking_room_day_rows($closed, 'hours');

	// A row at a time: read together, the later of two rows over one day would
	// take the place of the earlier one.
	foreach (array_keys($rows['x_from']) as $index) {

		$read = pg_booking_settings_exceptions_from_rows(array($rows['x_from'][$index]), array($rows['x_to'][$index]), array($rows['x_open'][$index]), array($rows['x_close'][$index]), $today);

		if ($read['bad'] || $read['long']) {

			return array('exceptions' => $days, 'error' => $read['bad'] ? 'days' : 'long');

		}

		foreach ($read['exceptions'] as $day => $shut) {

			$days[$day] = $shut ? api_booking_room_hours_left($days[$day] ?? array(array('00:00', '24:00')), $shut) : array();

		}

	}

	return array('exceptions' => pg_booking_exceptions_clean($days), 'error' => '');

}

// What is said of hours in days_out_of_use that do not say which they are.
function api_booking_room_which_hours_text() {

	return lang('Say which hours these are: the hours of a day in days_out_of_use are the ones it can still be booked in, given as open ("open 09:00-12:00" in a proposal, open_hours over the API). Hours it is closed go in closed_hours.');

}

// What a write of a room is, checked with the screen's own check against the
// rooms there are now; refused in its words. $id 0 for a new one; what $params
// leaves out stays. $rooms are pg_booking_resources(). Answers id, row (the
// columns to write, null when nothing changes) and position (null when not
// asked).
function api_booking_room_prepare($params, $id, $rooms, $today) {

	$known = array_column($rooms, null, 'id');

	$key = ($id > 0) ? (int)$id : 'new';

	$room = ($id > 0) ? $known[$id] : array('name' => '', 'enabled' => 1, 'customer_sees' => 1, 'exceptions' => null);

	$days = isset($params['days_out_of_use']) ? $params['days_out_of_use'] : api_booking_room_days_present($room['exceptions']);

	// Passed over, they would close the whole day.
	foreach ((array)$days as $item) {

		if (is_array($item) && array_key_exists('hours', $item)) {

			api_fail_validation(api_booking_room_which_hours_text(), 'days_out_of_use');

		}

	}

	$rows = api_booking_room_day_rows($days);

	if (!empty($params['closed_hours'])) {

		$read = pg_booking_settings_exceptions_from_rows($rows['x_from'], $rows['x_to'], $rows['x_open'], $rows['x_close'], $today);

		// A list that is not right is refused below, as without closed hours.
		if (!$read['bad'] && !$read['long']) {

			$left = api_booking_room_closed_out($read['exceptions'], $params['closed_hours'], $today);

			if ($left['error'] !== '') {

				api_fail_validation(pg_booking_resource_refusal_text($left['error']), 'closed_hours');

			}

			$rows = api_booking_room_day_rows(api_booking_room_days_present($left['exceptions']));

		}

	}

	$checked = pg_booking_resources_checked(array($key => array(
		'name'          => isset($params['name']) ? (string)$params['name'] : (string)$room['name'],
		'enabled'       => isset($params['enabled']) ? (bool)$params['enabled'] : !empty($room['enabled']),
		'customer_sees' => isset($params['customer_sees']) ? (bool)$params['customer_sees'] : !empty($room['customer_sees']),
	) + $rows), $rooms, $today, true);

	foreach ($checked['errors'] as $refused) {

		api_fail_validation(pg_booking_resource_refusal_text($refused[2]), ($refused[1] === 'x_from') ? 'days_out_of_use' : 'name');

	}

	return array(
		'id'       => (int)$id,
		'row'      => ($id > 0) ? ($checked['rows'][(int)$id] ?? null) : $checked['new'],
		'position' => isset($params['position']) ? (int)$params['position'] : null,
	);

}

// The ids in the order that puts one at a place counted from 1, past the end
// for the last, as the screen posts it. Pure.
function api_booking_room_order($rooms, $id, $position) {

	$ids = array_values(array_diff(array_map('intval', array_column($rooms, 'id')), array((int)$id)));

	array_splice($ids, max(0, (int)$position - 1), 0, array((int)$id));

	return implode(',', $ids);

}

// Writes what api_booking_room_prepare() checked; answers the room's id, 0
// when it could not be saved.
function api_booking_room_save($prepared, $now) {

	$id = $prepared['id'];

	$new = ($id === 0) ? $prepared['row'] : null;

	if (!pg_booking_resources_save((($id > 0) && $prepared['row']) ? array($id => $prepared['row']) : array(), $new, array(), $now)) {

		return 0;

	}

	$rooms = pg_booking_resources();

	// Its name stands once in the list, so it is the one just made.
	foreach ($new ? $rooms : array() as $room) {

		if ((string)$room['name'] === $new['name']) {

			$id = max($id, (int)$room['id']);

		}

	}

	if (($id > 0) && ($prepared['position'] !== null)
		&& !pg_booking_resources_save(array(), null, pg_booking_resources_places(api_booking_room_order($rooms, $id, $prepared['position']), $rooms), $now)) {

		return 0;

	}

	return $id;

}

// What the change leaves standing in a room or device taken out of use: the
// sentence Site Settings says after its save, none for a new one or one that
// is free then. $rooms are the rows before the write.
function api_booking_room_left($prepared, $rooms, $now) {

	return (($prepared['id'] > 0) && $prepared['row'])
		? pg_booking_resources_left_warnings($rooms, array($prepared['id'] => $prepared['row']), $now)
		: array();

}

// $warnings is answered only when there is one.
function api_booking_room_written($id, $sentence, $status_code, $warnings = array()) {

	if ($id <= 0) {

		api_fail(500, 'server_error', lang('The room or device could not be saved.'));

	}

	$room = api_booking_rooms_shown()[$id];

	log_activity(lang(array('string' => $sentence, 'vars' => $room['name'])), (string)api_current_app()['owner']['username']);

	api_ok($room + ($warnings ? array('warnings' => $warnings) : array()), $status_code);

}

function api_booking_rooms_create($params) {

	api_booking_rooms_writer_or_fail();

	$prepared = api_booking_room_prepare($params, 0, pg_booking_resources(), date('Y-m-d'));

	api_dry_run_stop('created', 'booking_resource', array('name' => $prepared['row']['name']));

	api_booking_room_written(api_booking_room_save($prepared, time()), 'Room or device ({var:1}) was created.', 201);

}

function api_booking_rooms_update($params) {

	api_booking_rooms_writer_or_fail();

	$rooms = pg_booking_resources();

	$id = (int)$params['id'];

	if (!in_array($id, array_map('intval', array_column($rooms, 'id')), true)) {

		api_fail_not_found(lang('Room or device'));

	}

	$prepared = api_booking_room_prepare($params, $id, $rooms, date('Y-m-d'));

	$now = time();

	$warnings = api_booking_room_left($prepared, $rooms, $now);

	api_dry_run_stop('updated', 'booking_resource', array('id' => $id) + ($warnings ? array('warnings' => $warnings) : array()));

	api_booking_room_written(api_booking_room_save($prepared, $now), 'Room or device ({var:1}) was changed.', 200, $warnings);

}

// A service's needs as sent, checked with the screen's own check: one no
// staff member takes keeps a need, or nobody would offer it. $services is
// pg_booking_agenda_services(). Answers needs: the lists to write, null when
// they are what the service has.
function api_booking_needs_prepare($needs, $service_id, $services) {

	$posted = array('seen' => 1);

	foreach (array_values((array)$needs) as $index => $need) {

		$ids = (is_array($need) && isset($need['resource_ids'])) ? $need['resource_ids'] : array();

		$posted[$index] = is_array($ids) ? $ids : array($ids);

	}

	$stored = pg_booking_service_needs(array($service_id));

	$checked = pg_booking_needs_checked(array($service_id => $posted), array_keys($services), $stored, pg_booking_resources());

	foreach ($checked['errors'] as $refused) {

		api_fail_validation(pg_booking_need_refusal_text($refused[2], $refused[3]), 'needs');

	}

	if (pg_booking_unstaffed($services[$service_id] ?? array()) && pg_booking_needs_missing(array($service_id), $checked['needs'], $stored)) {

		api_fail_validation(pg_booking_need_refusal_text('alone'), 'needs');

	}

	return array('needs' => $checked['needs'][$service_id] ?? null);

}

function api_booking_services_needs($params) {

	api_booking_rooms_writer_or_fail();

	$services = pg_booking_agenda_services();

	$id = (int)$params['id'];

	if (!isset($services[$id])) {

		api_fail_not_found((lang(array('string' => 'Service (booked)', 'if_known' => true)) ?? lang('Service')));

	}

	$prepared = api_booking_needs_prepare($params['needs'], $id, $services);

	api_dry_run_stop('updated', 'booking_service', array('id' => $id));

	if ($prepared['needs'] !== null) {

		if (!pg_booking_needs_save($id, $prepared['needs'])) {

			api_fail(500, 'server_error', lang('What the service needs could not be saved.'));

		}

		log_activity(lang(array('string' => 'What the service ({var:1}) needs was changed.', 'vars' => (string)$services[$id]['name'])), (string)api_current_app()['owner']['username']);

	}

	$needs = pg_booking_service_needs(array($id));

	api_ok(api_booking_service_present($services[$id], $needs[$id] ?? array(), pg_booking_resources()));

}
