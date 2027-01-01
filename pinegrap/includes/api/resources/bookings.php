<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// Appointment bookings (includes/fn/bookings.php): the staff agenda over the
// external API. An application lists and reads bookings, asks for a day's
// free times, books one for a customer as the agenda does, moves a booking's
// status, moves it to another time or staff member and cancels it.
//
// Every write goes through the agenda's own functions
// (includes/fn/booking_agenda.php): the same checks, the same slot engine,
// the same INSERT under the staff member's lock (a slot taken meanwhile is
// refused), the same status UPDATE that names the status it moves from, and
// the same audit trail line. booking.* events and the customer's messages
// come from pg_booking_changed() (includes/fn/booking_messages.php).
//
// An owner with the user role (3) reaches only their own staff member's
// bookings, as on the agenda; rows of another are 404.

if (!defined('PG_API_ENTRY') && !defined('PG_API_PANEL')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_agenda.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_move.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_resources.php');
require_once(dirname(dirname(__FILE__)) . '/list_order.php');
require_once(dirname(dirname(__FILE__)) . '/record_numbers.php');

// A booking row as the API shows it. $services and $staff are
// pg_booking_agenda_services() and pg_booking_agenda_staff(), $took the rooms
// and devices of this booking (pg_booking_resource_uses()). The manage token
// never leaves the site. Pure.
function api_booking_present($row, $services, $staff, $took = array()) {

	$service_id = (int)$row['service_id'];

	$staff_id = (int)$row['staff_id'];

	$text = function ($value) {

		$value = (string)$value;

		return ($value !== '') ? $value : null;

	};

	// The deposit order, its payment and what went back
	// (pg_booking_deposit_rows() reads the order); null before the deposit columns.
	$deposit = pg_booking_deposit_view($row);

	return array(
		'id'           => (int)$row['id'],
		'service_id'   => $service_id,
		'service_name' => isset($services[$service_id]) ? (string)$services[$service_id]['name'] : null,
		'staff_id'     => $staff_id,
		'staff_name'   => isset($staff[$staff_id]) ? $text($staff[$staff_id]['name']) : null,
		'user_id'      => ((int)$row['user_id'] > 0) ? (int)$row['user_id'] : null,
		'name'         => (string)$row['name'],
		'email'        => pg_privacy_shown_address($text($row['email']), 'api') ?: null,
		'phone'        => $text($row['phone']),
		'notes'        => $text($row['notes']),
		'start_at'     => api_time($row['start_at']),
		'end_at'       => api_time($row['end_at']),
		'status'       => (string)$row['status'],
		'time_freed'   => pg_booking_time_freed($row),
		'source'       => (string)$row['source'],
		'hold_until'   => ((string)$row['status'] === 'held') ? api_time($row['hold_until']) : null,
		'order_id'     => ($deposit['order_id'] > 0) ? $deposit['order_id'] : null,
		'order_number' => api_record_number($deposit['order_number'], 'orders:read'),
		'paid_at'      => ($deposit['paid_at'] > 0) ? api_time($deposit['paid_at']) : null,
		'deposit_state'    => pg_booking_deposit_state_name($deposit),
		'deposit_refunded' => ($deposit['order_id'] > 0) ? (int)($deposit['back']['back'] ?? 0) : null,
		'resources'    => array_map(function ($resource) {

			return array('id' => (int)$resource['id'], 'name' => (string)$resource['name'], 'customer_sees' => ((int)$resource['customer_sees'] === 1));

		}, array_values((array)$took)),
		'created_at'   => api_time($row['created_at']),
		'updated_at'   => api_time($row['updated_at']),
	);

}

// What api_booking_present() returns.
function api_booking_schema() {

	return array(
		'id'           => 'integer',
		'service_id'   => 'integer',
		'service_name' => 'string?',
		'staff_id'     => 'integer',
		'staff_name'   => 'string?',
		'user_id'      => 'integer?',
		'name'         => 'string',
		'email'        => 'string?',
		'phone'        => 'string?',
		'notes'        => 'string?',
		'start_at'     => 'datetime?',
		'end_at'       => 'datetime?',
		'status'       => 'string',
		'time_freed'   => 'boolean',
		'source'       => 'string',
		'hold_until'   => 'datetime?',
		'order_id'     => 'integer?',
		'order_number' => 'string?',
		'paid_at'      => 'datetime?',
		'deposit_state'    => 'string?',
		'deposit_refunded' => 'integer?',
		'resources'    => 'BookingTaken[]',
		'created_at'   => 'datetime?',
		'updated_at'   => 'datetime?',
	);

}

// A room or device a booking took. customer_sees false: its name is for the
// staff alone.
function api_booking_taken_schema() {

	return array(
		'id'            => 'integer',
		'name'          => 'string',
		'customer_sees' => 'boolean',
	);

}

// One free time of GET /bookings/slots.
function api_booking_slot_schema() {

	return array(
		'staff_id'   => 'integer',
		'staff_name' => 'string',
		'start_at'   => 'datetime',
		'end_at'     => 'datetime',
	);

}

// The free times of a day as the API lists them: by start, then staff
// member. $starts is staff id => the unix starts pg_booking_slots() offered.
// Pure.
function api_booking_slots_present($starts, $service, $staff) {

	$out = array();

	foreach ($starts as $staff_id => $list) {

		foreach ((array)$list as $start) {

			$out[] = array(
				'staff_id'   => (int)$staff_id,
				'staff_name' => isset($staff[$staff_id]) ? (string)$staff[$staff_id]['name'] : '',
				'start_at'   => api_time($start),
				'end_at'     => api_time(pg_booking_end_at($start, $service['length_minutes'])),
				'_start'     => (int)$start,
			);

		}

	}

	usort($out, function ($a, $b) {

		return ($a['_start'] <=> $b['_start']) ?: ($a['staff_id'] <=> $b['staff_id']);

	});

	foreach ($out as $key => $slot) {

		unset($out[$key]['_start']);

	}

	return $out;

}

// The statuses GET /bookings lists when none is asked for: every one but a
// visitor's hold. Pure.
function api_booking_list_statuses($value) {

	$all = pg_booking_statuses();

	$value = trim((string)$value);

	if ($value === '') {

		return array_values(array_diff($all, array('held')));

	}

	$asked = array();

	foreach (explode(',', $value) as $status) {

		$status = trim($status);

		if (!in_array($status, $all, true)) {

			return null;

		}

		$asked[] = $status;

	}

	return array_values(array_unique($asked));

}

// The event a status move announces, as the agenda's: a booking becoming
// confirmed or cancelled, or completed when marked done. A hold confirmed is
// announced by pg_booking_confirm() itself, and a hold cancelled was never
// announced. Pure.
function api_booking_move_event($from, $to) {

	return pg_booking_status_event((string)$from, (string)$to);

}

// 503 until the upgrade created the tables.
function api_bookings_ready_or_fail() {

	if (!pg_booking_ready()) {

		api_fail(503, 'service_unavailable', lang('The database has not been upgraded yet. Run the software update first.'));

	}

}

// Which staff member's bookings the owner reaches: null for every one, a
// staff id for a role-3 staff member. The scope ceiling keeps anyone else
// out; this is the second safety. $owner is the calling application's when
// left out; a caller without one (Pinegrap AI's read in a panel request)
// passes the person who asked.
function api_bookings_scope($owner = null) {

	$scope = pg_booking_agenda_user_scope(api_reads_for($owner));

	if ($scope === false) {

		api_fail(403, 'forbidden', lang('Access denied'));

	}

	return $scope;

}

function api_booking_load_or_fail($id, $scope) {

	$row = api_row("SELECT * FROM bookings WHERE bookings.id = '" . (int)$id . "'" . pg_booking_agenda_scope_sql($scope) . " LIMIT 1");

	if (!$row) {

		api_fail_not_found(lang('Booking'));

	}

	return $row;

}

function api_booking_answer($id, $scope, $status_code = 200) {

	$row = api_booking_load_or_fail($id, $scope);
	$row = pg_booking_deposit_rows(array($row))[0];

	$took = pg_booking_resource_uses(array((int)$row['id']));

	api_ok(api_booking_present($row, pg_booking_agenda_services(), pg_booking_agenda_staff(), $took[(int)$row['id']] ?? array()), $status_code);

}

// The enabled staff members with an enabled account the owner may book for,
// by id.
function api_bookings_offered_staff($scope) {

	return pg_booking_offered_staff(pg_booking_agenda_staff(), $scope);

}

// The enabled services, by id.
function api_bookings_offered_services() {

	$out = array();

	foreach (pg_booking_agenda_services() as $id => $service) {

		if ((int)$service['enabled'] === 1) {

			$out[$id] = $service;

		}

	}

	return $out;

}

function api_bookings_list($params) {

	api_bookings_list_for(api_current_app()['owner'], $params);

}

// api_bookings_list() for one owner: the calling application's, or the
// person who asked an assistant.
function api_bookings_list_for($owner, $params) {

	api_bookings_ready_or_fail();

	$scope = api_bookings_scope($owner);

	$statuses = api_booking_list_statuses(isset($params['status']) ? $params['status'] : '');

	if ($statuses === null) {

		api_fail_validation(lang(array('string' => '{var:1} must be one of: {var:2}', 'vars' => array('status', implode(', ', pg_booking_statuses())))), 'status');

	}

	$where = array("bookings.status IN ('" . implode("', '", $statuses) . "')");

	if (isset($params['staff_id'])) {

		$where[] = "bookings.staff_id = '" . (int)$params['staff_id'] . "'";

	}

	if (isset($params['service_id'])) {

		$where[] = "bookings.service_id = '" . (int)$params['service_id'] . "'";

	}

	if (isset($params['resource_id'])) {

		$where[] = pg_booking_took_one_sql($params['resource_id']);

	}

	if (isset($params['from'])) {

		$where[] = "bookings.start_at >= '" . (int)$params['from'] . "'";

	}

	if (isset($params['to'])) {

		$where[] = "bookings.start_at <= '" . (int)$params['to'] . "'";

	}

	// sort=newest walks the same start time and id the other way, the latest
	// start first (list_order.php).
	$descending = api_list_descending($params);

	$cursor = api_list_cursor($params, $descending);

	if ($cursor !== null) {

		$where[] = api_list_keyset_sql('bookings.start_at', 'bookings.id', $cursor, $descending);

	}

	$limit = (int)$params['limit'];

	$rows = api_rows("SELECT * FROM bookings
		WHERE " . implode(' AND ', $where) . pg_booking_agenda_scope_sql($scope) . "
		ORDER BY " . api_list_order_sql('bookings.start_at', 'bookings.id', $descending) . "
		LIMIT " . ($limit + 1));

	$next = null;

	if (count($rows) > $limit) {

		array_pop($rows);

		$last = end($rows);

		$next = api_list_cursor_encode((int)$last['start_at'], (int)$last['id'], $descending);

	}

	$services = pg_booking_agenda_services();

	$staff = pg_booking_agenda_staff();

	$took = pg_booking_resource_uses(array_column($rows, 'id'));

	$out = array();

	foreach (pg_booking_deposit_rows($rows) as $row) {

		$out[] = api_booking_present($row, $services, $staff, $took[(int)$row['id']] ?? array());

	}

	api_ok_list($out, $limit, $next);

}

function api_bookings_get($params) {

	api_bookings_get_for(api_current_app()['owner'], $params);

}

// api_bookings_get() for one owner, as api_bookings_list_for().
function api_bookings_get_for($owner, $params) {

	api_bookings_ready_or_fail();

	api_booking_answer($params['id'], api_bookings_scope($owner));

}

function api_bookings_slots($params) {

	api_bookings_slots_for(api_current_app()['owner'], $params);

}

// api_bookings_slots() for one owner, as api_bookings_list_for().
function api_bookings_slots_for($owner, $params) {

	api_bookings_ready_or_fail();

	$scope = api_bookings_scope($owner);

	$day = (string)$params['day'];

	if (!pg_booking_date_valid($day)) {

		api_fail_validation(lang(array('string' => '{var:1} must be a date, in ISO-8601 or YYYY-MM-DD form.', 'vars' => 'day')), 'day');

	}

	$now = time();

	// The times of a booking being moved: its own service, also one switched
	// off for new bookings, and the staff members it may go to.
	$booking = isset($params['booking']) ? api_booking_load_or_fail($params['booking'], $scope) : null;

	if ($booking) {

		$services = pg_booking_agenda_services();

		$service_id = (int)$booking['service_id'];

		if (isset($params['service']) && ((int)$params['service'] !== $service_id)) {

			api_fail_validation(lang('This is not the service of the booking. Leave service out: a booking keeps its own.'), 'service');

		}

		if (!pg_booking_move_open($booking, isset($services[$service_id]) ? $services[$service_id] : null, $now)) {

			api_booking_move_fail('closed');

		}

		$staff = pg_booking_move_targets(pg_booking_agenda_staff(), $booking, $scope, $services[$service_id]);

	} else {

		if (!isset($params['service'])) {

			api_fail_validation(lang('Send service, or the booking whose free times are asked for.'), 'service');

		}

		$services = api_bookings_offered_services();

		$service_id = (int)$params['service'];

		if (!isset($services[$service_id])) {

			api_fail_not_found((lang(array('string' => 'Service (booked)', 'if_known' => true)) ?? lang('Service')));

		}

		// A service no staff member takes: its own times, under staff_id 0.
		$staff = pg_booking_agenda_takers($services[$service_id], api_bookings_offered_staff($scope), $scope);

	}

	if (isset($params['staff'])) {

		if (!isset($staff[(int)$params['staff']])) {

			api_fail_not_found(lang('Staff member'));

		}

		$staff = array((int)$params['staff'] => $staff[(int)$params['staff']]);

	}

	$starts = array();

	foreach ($staff as $id => $member) {

		if (in_array($service_id, $member['service_ids'], true) || pg_booking_unstaffed($services[$service_id])) {

			$starts[$id] = $booking
				? pg_booking_move_slots($booking, $services[$service_id], $member, $day, $now)
				: pg_booking_agenda_free_slots($services[$service_id], $member, $day, $now);

		}

	}

	api_ok(array(
		'day'        => $day,
		'timezone'   => date_default_timezone_get(),
		'service_id' => $service_id,
		'slots'      => api_booking_slots_present($starts, $services[$service_id], $staff),
	));

}

// A booking for a customer, as the agenda makes it: the time must be one
// GET /bookings/slots offers for its day.
function api_bookings_create($params) {

	api_bookings_ready_or_fail();

	$scope = api_bookings_scope();

	$fields = array(
		'service_id' => (int)$params['service_id'],
		'staff_id'   => api_booking_create_staff($params),
		'start_at'   => (int)$params['start_at'],
		'name'       => isset($params['name']) ? (string)$params['name'] : '',
		'email'      => isset($params['email']) ? (string)$params['email'] : '',
		'phone'      => isset($params['phone']) ? (string)$params['phone'] : '',
		'notes'      => isset($params['notes']) ? (string)$params['notes'] : '',
	);

	$services = api_bookings_offered_services();

	$staff = pg_booking_agenda_takers($services[$fields['service_id']] ?? null, api_bookings_offered_staff($scope), $scope);

	foreach (pg_booking_agenda_check($fields, $services, $staff) as $field => $message) {

		api_fail_validation($message, $field);

	}

	$now = time();

	$service = $services[$fields['service_id']];

	if (!in_array($fields['start_at'], pg_booking_agenda_free_slots($service, $staff[$fields['staff_id']], date('Y-m-d', $fields['start_at']), $now), true)) {

		api_fail(409, 'slot_taken', lang('This time has just been taken. Choose another one.'), 'start_at');

	}

	$status = (isset($params['status']) && ($params['status'] === 'requested')) ? 'requested' : 'confirmed';

	api_dry_run_stop('created', 'booking', array('status' => $status, 'end_at' => api_time(pg_booking_end_at($fields['start_at'], $service['length_minutes']))));

	$written = pg_booking_confirm(array('service' => $service) + $fields, $status, $now, 'api');

	if ($written['answer'] === 'taken') {

		api_fail(409, 'slot_taken', lang('This time has just been taken. Choose another one.'), 'start_at');

	}

	if ($written['answer'] !== 'ok') {

		api_fail(500, 'server_error', lang('The booking could not be saved.'));

	}

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_agenda_rooms.php');
	pg_booking_agenda_audit('create', $written['id'], array(), pg_booking_agenda_with_rooms((array)api_row("SELECT *" . pg_booking_row_took_sql() . " FROM bookings WHERE id = '" . (int)$written['id'] . "'")));

	api_booking_answer($written['id'], $scope, 201);

}

// Whether a booking may not be confirmed for want of its customer: a
// visitor's hold is written before the details step, with no name, e-mail
// address or phone. The agenda's rule (pg_booking_agenda_change_errors());
// the other moves need no customer. Pure.
function api_booking_confirm_blocked($row, $status) {

	return ($status === 'confirmed') && (bool)pg_booking_agenda_change_errors($row, $status, $row['name'], $row['email'], $row['phone']);

}

// The booking a status move is for, once the agenda offers the move for it
// now: 409 booking_state otherwise.
function api_bookings_move_check($params, $status, $scope) {

	api_bookings_ready_or_fail();

	$row = api_booking_load_or_fail($params['id'], $scope);

	if (!in_array($status, pg_booking_agenda_moves_now($row, time()), true)) {

		// No-show and Done before the start say why they wait.
		$wait = pg_booking_agenda_move_wait($row, $status, time());

		api_fail(409, 'booking_state', ($wait !== '') ? $wait : lang('This status cannot be chosen for the booking.'));

	}

	if (api_booking_confirm_blocked($row, $status)) {

		api_fail(409, 'booking_state', lang('The booking has no customer details yet, so it cannot be confirmed.'));

	}

	return $row;

}

// The status and code of a refused status write, from
// pg_booking_agenda_write_errno(): another booking on the start or in a room
// it needs (1062, a request without its slot confirmed), a failed query (any other number), or no row matched because
// the booking was changed meanwhile. pg_booking_agenda_write_error() has the
// words. Pure.
function api_booking_write_failure($errno) {

	$errno = (int)$errno;

	if ($errno === 1062) {

		return array(409, 'slot_taken');

	}

	return ($errno !== 0) ? array(500, 'server_error') : array(409, 'booking_state');

}

// Moves the booking through the agenda's write; $reason is a cancel's
// reason, added to the notes, $free_rest gives back the remaining time of a
// booking done before its end.
function api_bookings_move_write($row, $status, $reason, $scope, $free_rest = false) {

	$now = time();

	$customer = pg_booking_customer($row);

	if ($status === 'cancelled') {

		$customer['notes'] = pg_booking_cancel_notes($customer['notes'], $reason, lang('Cancelled'));

	}

	// A live hold confirmed goes through the visitor's confirm, which stores
	// the manage token and announces the booking.
	if (($row['status'] === 'held') && ($status === 'confirmed')) {

		$written = pg_booking_confirm(array('id' => (int)$row['id']) + $customer, $status, $now, 'api');

		$done = ($written['answer'] === 'ok');

		pg_booking_agenda_write_errno($written['answer']);

	} else {

		$done = pg_booking_agenda_status_write($row, $status, $customer, $now, array(), $free_rest);

	}

	if (!$done) {

		$errno = pg_booking_agenda_write_errno();

		$failure = api_booking_write_failure($errno);

		api_fail($failure[0], $failure[1], pg_booking_agenda_write_error($errno));

	}

	pg_booking_agenda_audit(($status === 'cancelled') ? 'cancel' : 'update', $row['id'], $row, (array)api_row("SELECT * FROM bookings WHERE id = '" . (int)$row['id'] . "'"));

	// A cancel after the booking's end announces the event but mails nobody.
	pg_booking_agenda_move_announce($row, $status, $now, array('user_id' => (int)api_current_app()['owner']['id']));

	api_booking_answer($row['id'], $scope);

}

function api_bookings_status($params) {

	$scope = api_bookings_scope();

	$status = (string)$params['status'];

	$free_rest = !empty($params['free_rest']);

	if ($free_rest && ($status !== 'done')) {

		api_fail_validation(lang('Send free_rest only with the status done.'), 'free_rest');

	}

	$row = api_bookings_move_check($params, $status, $scope);

	api_dry_run_stop('updated', 'booking', array('id' => (int)$row['id'], 'from' => (string)$row['status'], 'to' => $status, 'time_freed' => $free_rest && pg_booking_rest_can_be_freed($row, $status, time())));

	api_bookings_move_write($row, $status, '', $scope, $free_rest);

}

// The staff id a create call asks for: 0 when it is left out, which
// pg_booking_agenda_check() takes only for a service no staff member takes. Pure.
function api_booking_create_staff($params) {

	return isset($params['staff_id']) ? (int)$params['staff_id'] : 0;

}

// Whether a move that names no time would take the booking from a staff member
// to none or back: only a call that sends start too does that. Pure.
function api_booking_move_crosses($params, $row) {

	return isset($params['staff_id']) && !isset($params['start'])
		&& (((int)$params['staff_id'] === 0) !== ((int)$row['staff_id'] === 0));

}

// Where a move takes the booking: what the call leaves out stays as the
// booking has it. day is the start's in the site's zone. Pure.
function api_booking_move_choice($params, $row) {

	$start = isset($params['start']) ? (int)$params['start'] : (int)$row['start_at'];

	return array(
		'staff_id' => isset($params['staff_id']) ? (int)$params['staff_id'] : (int)$row['staff_id'],
		'start_at' => $start,
		'day'      => date('Y-m-d', $start),
	);

}

// Whether the booking stands there already, so there is nothing to move. Pure.
function api_booking_move_stands($choice, $row) {

	return ($choice['staff_id'] === (int)$row['staff_id']) && ($choice['start_at'] === (int)$row['start_at']);

}

// Refuses a move for what pg_booking_move() or pg_booking_move_refusal()
// answered: a code of its own for each reason, and what to do next.
function api_booking_move_fail($answer) {

	switch ($answer) {

		case 'closed':

			api_fail(409, 'booking_state', lang('This booking can no longer be moved: only a requested or confirmed one that has not started and whose service still exists can be. Make a new booking instead.'));

		case 'staff':

			api_fail(422, 'booking_staff', lang('The booking cannot be with this staff member. Send the staff_id of one who takes bookings and gives its service; GET /bookings/slots with the booking lists them.'), 'staff_id');

		case 'time':

			api_fail_validation(lang('Send start, one of the free times of GET /bookings/slots with the booking.'), 'start');

		case 'taken':

			api_fail(409, 'slot_taken', lang('This time is not free with the staff member. Send one of the free times of GET /bookings/slots with the booking.'), 'start');

		case 'changed':

			api_fail(409, 'booking_changed', lang('The booking was changed meanwhile and was not moved. Read it again, then send the move again if it is still wanted.'));

	}

	api_fail(500, 'server_error', lang('The booking could not be moved. Send the move again in a moment.'));

}

// Moves a booking to another time, to another staff member, or both, with the
// panel's own function ("Move or hand over", includes/fn/booking_move.php).
function api_bookings_move($params) {

	api_bookings_ready_or_fail();

	$scope = api_bookings_scope();

	$row = api_booking_load_or_fail($params['id'], $scope);

	if (!isset($params['staff_id']) && !isset($params['start'])) {

		api_fail_validation(lang('Send start, staff_id or both: the time or the staff member the booking moves to.'), 'start');

	}

	$now = time();

	$services = pg_booking_agenda_services();

	$service = isset($services[(int)$row['service_id']]) ? $services[(int)$row['service_id']] : null;

	if (!pg_booking_move_open($row, $service, $now)) {

		api_booking_move_fail('closed');

	}

	$choice = api_booking_move_choice($params, $row);

	if (api_booking_move_stands($choice, $row)) {

		api_fail_validation(lang('The booking is already with this staff member at this time. Send another start or staff_id.'), isset($params['start']) ? 'start' : 'staff_id');

	}

	$targets = pg_booking_move_targets(pg_booking_agenda_staff(), $row, $scope, $service);

	if (isset($targets[$choice['staff_id']]) && api_booking_move_crosses($params, $row)) {

		api_fail_validation(lang('Send start too: staff_id alone does not take a booking from a staff member to none or back.'), 'start');

	}

	$tell = !isset($params['notify']) || (bool)$params['notify'];

	if (api_dry_run_requested()) {

		$starts = isset($targets[$choice['staff_id']])
			? pg_booking_move_slots($row, $service, $targets[$choice['staff_id']], $choice['day'], $now)
			: array();

		$refusal = pg_booking_move_refusal($row, $service, $targets, $choice, $starts, $now);

		if ($refusal !== '') {

			api_booking_move_fail($refusal);

		}

	}

	api_dry_run_stop('moved', 'booking', array(
		'id'     => (int)$row['id'],
		'from'   => array('staff_id' => (int)$row['staff_id'], 'start_at' => api_time($row['start_at'])),
		'to'     => array('staff_id' => $choice['staff_id'], 'start_at' => api_time($choice['start_at']), 'end_at' => api_time(pg_booking_end_at($choice['start_at'], $service['length_minutes']))),
		'notify' => $tell,
	));

	$answer = pg_booking_move($row, $service, $targets, $choice, $now, $tell, (string)api_current_app()['owner']['username']);

	if ($answer !== 'ok') {

		api_booking_move_fail($answer);

	}

	api_booking_answer($row['id'], $scope);

}

function api_bookings_cancel($params) {

	$scope = api_bookings_scope();

	$row = api_bookings_move_check($params, 'cancelled', $scope);

	api_dry_run_stop('cancelled', 'booking', array('id' => (int)$row['id'], 'from' => (string)$row['status']));

	api_bookings_move_write($row, 'cancelled', isset($params['reason']) ? (string)$params['reason'] : '', $scope);

}
