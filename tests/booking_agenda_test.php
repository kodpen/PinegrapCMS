<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the staff agenda's pure parts (includes/fn/booking_agenda.php):
 * the view and its period (day, week from the site's first day, list), the
 * steps of the period navigator across a clock change, the bookings laid
 * out by day in the site's zone, the status chips, who sees which staff
 * member, the cancel reason kept in the notes and the edit form's checks.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/php_run.php');
require_once(__DIR__ . '/helpers/source_reader.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_agenda.php');

// Unix time of a wall-clock moment in a zone.
function booking_agenda_test_at($local, $zone)
{
	$moment = new DateTime($local, new DateTimeZone($zone));

	return $moment->getTimestamp();
}

function test_booking_agenda_view_falls_back_to_week()
{
	pg_assert_same('day', pg_booking_agenda_view('day'));
	pg_assert_same('list', pg_booking_agenda_view('list'));
	pg_assert_same('week', pg_booking_agenda_view('month'));
	pg_assert_same('week', pg_booking_agenda_view(array('day')));
	pg_assert_same('week', pg_booking_agenda_view(null));
}

function test_booking_agenda_day_period()
{
	$zone = 'Europe/Istanbul';
	$now = booking_agenda_test_at('2026-11-04 15:00', $zone);
	$period = pg_booking_agenda_period('day', '2026-11-10', $now, 1, $zone);

	pg_assert_same('2026-11-10', $period['date']);
	pg_assert_same(array('2026-11-10'), $period['days']);
	pg_assert_same(booking_agenda_test_at('2026-11-10 00:00', $zone), $period['start']);
	pg_assert_same(booking_agenda_test_at('2026-11-11 00:00', $zone), $period['end']);
	pg_assert_same('2026-11-09', $period['previous']);
	pg_assert_same('2026-11-11', $period['next']);
	pg_assert_same('2026-11-04', $period['today']);
}

function test_booking_agenda_bad_date_is_today()
{
	$zone = 'Europe/Istanbul';
	$now = booking_agenda_test_at('2026-11-04 01:30', $zone);

	foreach (array('', '2026-02-30', 'tomorrow', array('2026-11-10')) as $bad) {
		$period = pg_booking_agenda_period('day', $bad, $now, 1, $zone);
		pg_assert_same('2026-11-04', $period['date']);
	}
}

function test_booking_agenda_week_starts_on_the_first_day()
{
	$zone = 'Europe/Istanbul';
	$now = booking_agenda_test_at('2026-11-04 12:00', $zone);

	// Wednesday 4 November 2026: a Monday week and a Sunday week.
	$monday = pg_booking_agenda_period('week', '2026-11-04', $now, 1, $zone);
	pg_assert_same('2026-11-02', $monday['days'][0]);
	pg_assert_same('2026-11-08', $monday['days'][6]);
	pg_assert_same('2026-10-26', $monday['previous']);
	pg_assert_same('2026-11-09', $monday['next']);

	$sunday = pg_booking_agenda_period('week', '2026-11-04', $now, 0, $zone);
	pg_assert_same('2026-11-01', $sunday['days'][0]);
	pg_assert_same('2026-11-07', $sunday['days'][6]);
	pg_assert_same(booking_agenda_test_at('2026-11-08 00:00', $zone), $sunday['end']);
}

function test_booking_agenda_week_across_a_clock_change()
{
	$zone = 'Europe/Berlin';
	$now = booking_agenda_test_at('2026-10-20 12:00', $zone);

	// 25 October 2026 is the autumn change in Berlin: the week is seven whole
	// days of wall clock, one hour longer in real time.
	$week = pg_booking_agenda_period('week', '2026-10-22', $now, 1, $zone);

	pg_assert_same(7, count($week['days']));
	pg_assert_same('2026-10-25', $week['days'][6]);
	pg_assert_same(booking_agenda_test_at('2026-10-26 00:00', $zone), $week['end']);
	pg_assert_same((7 * 86400) + 3600, $week['end'] - $week['start']);
}

function test_booking_agenda_list_period_is_a_month_from_the_date()
{
	$zone = 'Europe/Istanbul';
	$now = booking_agenda_test_at('2026-11-04 12:00', $zone);
	$period = pg_booking_agenda_period('list', '2026-11-04', $now, 1, $zone);

	pg_assert_same('2026-11-01', $period['days'][0]);
	pg_assert_same('2026-11-30', $period['days'][count($period['days']) - 1]);
	pg_assert_same('2026-10-01', $period['previous']);
	pg_assert_same('2026-12-01', $period['next']);
}

function test_booking_agenda_by_day_in_the_site_zone()
{
	$zone = 'Europe/Istanbul';
	$days = array('2026-11-02', '2026-11-03');

	$rows = array(
		array('id' => 3, 'start_at' => booking_agenda_test_at('2026-11-03 10:00', $zone)),
		array('id' => 1, 'start_at' => booking_agenda_test_at('2026-11-02 23:30', $zone)),
		array('id' => 2, 'start_at' => booking_agenda_test_at('2026-11-03 09:00', $zone)),
		array('id' => 4, 'start_at' => booking_agenda_test_at('2026-11-05 09:00', $zone)),
	);

	$by_day = pg_booking_agenda_by_day($rows, $days, $zone);

	pg_assert_same(array('2026-11-02', '2026-11-03'), array_keys($by_day));
	pg_assert_same(array(1), array_column($by_day['2026-11-02'], 'id'));
	pg_assert_same(array(2, 3), array_column($by_day['2026-11-03'], 'id'));
}

function test_booking_agenda_status_chips()
{
	// No choice: every status a person made, cancelled and holds left out.
	pg_assert_same(array('requested', 'confirmed', 'no_show', 'done'), pg_booking_agenda_status_filter(null));
	pg_assert_same(array('requested', 'confirmed', 'no_show', 'done'), pg_booking_agenda_status_filter(array()));
	pg_assert_same(array('confirmed', 'cancelled'), pg_booking_agenda_status_filter(array('cancelled', 'confirmed', 'bogus', 'confirmed')));
	pg_assert_same(array('requested'), pg_booking_agenda_status_filter('requested'));
	pg_assert_same(array('held'), pg_booking_agenda_status_filter(array('held')));
}

function test_booking_agenda_scope_by_role()
{
	// Managers and up see every staff member; a staff member of role 3
	// sees their own bookings; anyone else sees none.
	pg_assert_same(null, pg_booking_agenda_scope(0, 0));
	pg_assert_same(null, pg_booking_agenda_scope(2, 7));
	pg_assert_same(7, pg_booking_agenda_scope(3, 7));
	pg_assert_same(false, pg_booking_agenda_scope(3, 0));
	pg_assert_same(false, pg_booking_agenda_scope(4, 7));
}

function test_booking_agenda_staff_filter_keeps_to_the_scope()
{
	pg_assert_same(0, pg_booking_agenda_staff_filter('', null, array(4, 7)));
	pg_assert_same(7, pg_booking_agenda_staff_filter('7', null, array(4, 7)));
	pg_assert_same(0, pg_booking_agenda_staff_filter('9', null, array(4, 7)));
	pg_assert_same(7, pg_booking_agenda_staff_filter('', 7, array(4, 7)));
	pg_assert_same(7, pg_booking_agenda_staff_filter('4', 7, array(4, 7)));
	pg_assert_same(PG_BOOKING_AGENDA_UNSTAFFED, pg_booking_agenda_staff_filter('-1', null, array(4, 7)), 'the bookings no staff member takes');
	pg_assert_same(7, pg_booking_agenda_staff_filter('-1', 7, array(4, 7)), 'not for who sees only their own');
	pg_assert_same('view_bookings.php?staff=-1', pg_booking_agenda_link(array('staff' => PG_BOOKING_AGENDA_UNSTAFFED)), 'the choice stays in the links');
	pg_assert_contains("bookings.staff_id = '0'", pg_booking_agenda_rows_where(1, 2, PG_BOOKING_AGENDA_UNSTAFFED, false)['sql']);
	pg_assert_same(false, strpos(pg_booking_agenda_rows_where(1, 2, 0, false)['sql'], 'staff_id'), 'every booking');
}

function test_booking_agenda_cancel_reason_goes_into_the_notes()
{
	pg_assert_same('Cancelled: Ill', pg_booking_cancel_notes('', ' Ill ', 'Cancelled'));
	pg_assert_same("Bring the report\n\nCancelled: Ill", pg_booking_cancel_notes("Bring the report\n", 'Ill', 'Cancelled'));
	pg_assert_same('Bring the report', pg_booking_cancel_notes('Bring the report', '  ', 'Cancelled'));
}

function test_booking_agenda_check_new_booking()
{
	$staff = array(4 => array('service_ids' => array(1, 2)), 7 => array('service_ids' => array(2)));
	$services = array(1 => array('length_minutes' => 30), 2 => array('length_minutes' => 60));

	$good = array('service_id' => 2, 'staff_id' => 7, 'start_at' => 1800000000, 'name' => 'Ayşe', 'email' => 'ayse@example.com', 'phone' => '');
	pg_assert_same(array(), pg_booking_agenda_check($good, $services, $staff));

	// A service the staff member does not give, no name, a bad address.
	$bad = array('service_id' => 1, 'staff_id' => 7, 'start_at' => 0, 'name' => ' ', 'email' => 'ayse@', 'phone' => '');
	$errors = pg_booking_agenda_check($bad, $services, $staff);
	pg_assert_same(array('service_id', 'start_at', 'name', 'email'), array_keys($errors));

	// No way to reach the customer at all.
	$unreachable = array('service_id' => 2, 'staff_id' => 4, 'start_at' => 1800000000, 'name' => 'Ayşe', 'email' => '', 'phone' => '');
	pg_assert_same(array('email'), array_keys(pg_booking_agenda_check($unreachable, $services, $staff)));

	// A phone alone is enough.
	$phone = array('service_id' => 2, 'staff_id' => 4, 'start_at' => 1800000000, 'name' => 'Ayşe', 'email' => '', 'phone' => '+90 555 000 00 00');
	pg_assert_same(array(), pg_booking_agenda_check($phone, $services, $staff));

	// An unknown staff member.
	$nobody = array('service_id' => 2, 'staff_id' => 9, 'start_at' => 1800000000, 'name' => 'Ayşe', 'email' => 'a@example.com', 'phone' => '');
	pg_assert_same(array('staff_id'), array_keys(pg_booking_agenda_check($nobody, $services, $staff)));
}

// The contact rule a change to a booking shares with a new one.
function test_booking_agenda_contact_error()
{
	pg_assert_same('', pg_booking_agenda_contact_error('ayse@example.com', ''));
	pg_assert_same('', pg_booking_agenda_contact_error('', '+90 555 000 00 00'), 'a phone alone is enough');
	pg_assert_same('', pg_booking_agenda_contact_error(' ayse@example.com ', '555'));
	pg_assert_same(lang('Enter an e-mail address or a phone number.'), pg_booking_agenda_contact_error(' ', ' '), 'neither');
	pg_assert_same(lang('Enter a valid e-mail address.'), pg_booking_agenda_contact_error('ayse@', '555'), 'a bad address with a phone');
	pg_assert_same(lang('Type a phone number of at least three digits.'), pg_booking_agenda_contact_error('', 'abc'), 'a phone box without a number reaches nobody');
	pg_assert_same('', pg_booking_agenda_contact_error('ayse@example.com', 'abc'), 'an address is enough');

	$services = array(2 => array('id' => 2));
	$staff = array(4 => array('service_ids' => array(2)));
	$typed = array('service_id' => 2, 'staff_id' => 4, 'start_at' => 1800000000, 'name' => 'Ayşe', 'email' => '', 'phone' => 'abc');
	pg_assert_same(array('phone'), array_keys(pg_booking_agenda_check($typed, $services, $staff)), 'said at the phone box');

	$booking = array('status' => 'confirmed', 'name' => 'Ayşe', 'email' => '', 'phone' => 'see notes');
	pg_assert_same(array(), pg_booking_agenda_change_errors($booking, 'completed', 'Ayşe', '', 'see notes'), 'one booked that way before can still be closed');
	pg_assert_same(array('phone'), array_keys(pg_booking_agenda_change_errors($booking, 'confirmed', 'Ayşe', '', 'abc')), 'a number typed now is read');

	pg_assert_contains('pg_booking_agenda_contact_error($email, $phone)', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/booking_agenda.php'), 'a change to a booking applies it (pg_booking_agenda_change_errors())');
}

function test_booking_agenda_source_label()
{
	pg_assert_same(lang('Online booking'), pg_booking_agenda_source_label('site'));
	pg_assert_same(lang('Panel'), pg_booking_agenda_source_label('panel'));
	pg_assert_same(lang('Meeting link'), pg_booking_agenda_source_label('link'));
	pg_assert_same(lang('API'), pg_booking_agenda_source_label('api'));
	pg_assert_same('import', pg_booking_agenda_source_label('import'), 'an unknown value as stored');
}

function test_booking_agenda_status_moves_offered()
{
	pg_assert_same(array('confirmed', 'cancelled'), pg_booking_agenda_moves('requested'));
	pg_assert_same(array('cancelled', 'no_show', 'done'), pg_booking_agenda_moves('confirmed'));
	pg_assert_same(array(), pg_booking_agenda_moves('done'));
	pg_assert_same(array(), pg_booking_agenda_moves('cancelled'));
}

function test_booking_agenda_expired_hold_only_cancels()
{
	$now = 1800000000;

	pg_assert_same(array('confirmed', 'cancelled'), pg_booking_agenda_moves_now(array('status' => 'held', 'hold_until' => $now + 60), $now));
	pg_assert_same(array('cancelled'), pg_booking_agenda_moves_now(array('status' => 'held', 'hold_until' => $now - 60), $now));
	pg_assert_same(array('cancelled', 'no_show', 'done'), pg_booking_agenda_moves_now(array('status' => 'confirmed', 'hold_until' => 0, 'start_at' => $now - 60), $now));
}

function test_booking_agenda_audit_fields_leave_the_customer_out()
{
	$fields = pg_booking_agenda_audit_fields(array('id' => 5, 'service_id' => '2', 'staff_id' => '4', 'start_at' => '100', 'end_at' => '200',
		'status' => 'confirmed', 'source' => 'panel', 'name' => 'Ayşe', 'email' => 'a@example.com', 'phone' => '555', 'notes' => 'Çay'));

	pg_assert_same(array('service_id' => 2, 'staff_id' => 4, 'start_at' => 100, 'end_at' => 200, 'status' => 'confirmed', 'source' => 'panel', 'notes_length' => 3), $fields);
	pg_assert_same(array(), pg_booking_agenda_audit_fields(array()));
}

// A scope reaches every booking (null), the staff member's own (an id) or
// none (false).
function test_booking_agenda_scope_allows()
{
	pg_assert_true(pg_booking_agenda_scope_allows(null, 7), 'roles 0-2: any staff member');
	pg_assert_true(pg_booking_agenda_scope_allows(null, 0), 'roles 0-2: a booking without a staff member');
	pg_assert_true(pg_booking_agenda_scope_allows(7, 7), 'the staff member\'s own');
	pg_assert_false(pg_booking_agenda_scope_allows(7, 8), 'another staff member\'s');
	pg_assert_false(pg_booking_agenda_scope_allows(false, 7), 'no agenda');
	pg_assert_false(pg_booking_agenda_scope_allows(0, 0), 'a zero scope reaches nothing');
}

// The free times of a staff-made booking: an all-day event takes its last
// second too, and a holiday read from a calendar and left out under
// Workspace settings ("Do not count", ws_events.skipped) takes no time.
function test_booking_agenda_ws_ranges_leave_out_skipped_days()
{
	pg_assert_same(
		array(array(100, 200), array(500, 600)),
		pg_booking_agenda_ws_ranges(array(
			array('starts_at' => 100, 'ends_at' => 199, 'all_day' => 1, 'skipped' => 0),
			array('starts_at' => '300', 'ends_at' => '399', 'all_day' => '1', 'skipped' => '1'),
			array('starts_at' => 500, 'ends_at' => 600, 'all_day' => 0),
		)),
		'a day left out takes no time');

	$reflection = new ReflectionFunction('pg_booking_agenda_ws_busy');
	$source = implode('', array_slice(pg_test_read_source_lines($reflection->getFileName()), $reflection->getStartLine() - 1, $reflection->getEndLine() - $reflection->getStartLine() + 1));
	pg_assert_contains("pg_schema_has('ws_events', 'skipped')", $source, 'the agenda reads ws_events.skipped where it exists');
}

// A Workspace holiday marked "Every year" closes its day in the later years
// too, as the Workspace calendar shows it; a one-off holiday does not.
function test_booking_agenda_ws_busy_holds_yearly_holidays()
{
	$zone = 'Europe/Istanbul';
	$yearly = array('starts_at' => booking_agenda_test_at('2026-01-01 00:00:00', $zone),
		'ends_at' => booking_agenda_test_at('2026-01-01 23:59:59', $zone), 'all_day' => 1, 'skipped' => 0, 'yearly' => 1);
	$once = array_merge($yearly, array('yearly' => 0));
	$from = booking_agenda_test_at('2027-01-01 00:00:00', $zone);
	$until = booking_agenda_test_at('2027-01-02 00:00:00', $zone);

	pg_assert_same(
		array(array($from, $until)),
		pg_booking_agenda_ws_ranges(pg_booking_ws_yearly(array($yearly, $once), $from, $until, new DateTimeZone($zone))),
		'1 January 2027 is taken by the yearly holiday only');

	$reflection = new ReflectionFunction('pg_booking_agenda_ws_busy');
	$source = implode('', array_slice(pg_test_read_source_lines($reflection->getFileName()), $reflection->getStartLine() - 1, $reflection->getEndLine() - $reflection->getStartLine() + 1));
	pg_assert_contains('pg_booking_ws_yearly(', $source, 'the agenda adds the later years of yearly holidays');
	pg_assert_contains("pg_schema_has('ws_events', 'yearly')", $source, 'the agenda reads ws_events.yearly where it exists');
}

// Bookings › New booking offers only the starts its save would take: a
// booked row keeps its service's buffers, and the larger of the two sides
// counts, in either order (#10805).
function test_booking_agenda_free_slots_keep_the_booked_buffers()
{
	$zone = 'Europe/Istanbul';
	$now = booking_agenda_test_at('2026-11-01 12:00', $zone);
	$nine = booking_agenda_test_at('2026-11-02 09:00', $zone);
	$staff = array('hours' => array('1' => array(array('09:00', '17:00'))));
	$times = function (array $slots) use ($zone) {
		$out = array();
		foreach ($slots as $start) {
			$out[] = (new DateTime('@' . $start))->setTimezone(new DateTimeZone($zone))->format('H:i');
		}
		return $out;
	};

	// A (60 minutes, 30 after) booked first at 09:00, then B (30 minutes) looked for.
	$a_row = array('start_at' => $nine, 'end_at' => $nine + 3600, 'status' => 'confirmed', 'hold_until' => 0, 'buffer_before' => '0', 'buffer_after' => '30');
	$b = array('length_minutes' => 30, 'buffer_before' => 0, 'buffer_after' => 0);
	$free = $times(pg_booking_agenda_free_from_rows($b, $staff, '2026-11-02', array($a_row), array(), $now, $zone));
	pg_assert_false(in_array('10:00', $free, true), 'B at 10:00 is within A\'s buffer after');
	pg_assert_true(in_array('10:30', $free, true), 'B at 10:30 is offered');

	// B booked first at 10:00, then C (60 minutes, 40 before) looked for.
	$b_row = array('start_at' => $nine + 3600, 'end_at' => $nine + 5400, 'status' => 'confirmed', 'hold_until' => 0, 'buffer_before' => '20', 'buffer_after' => '0');
	$c = array('length_minutes' => 60, 'buffer_before' => 40, 'buffer_after' => 0);
	$free = $times(pg_booking_agenda_free_from_rows($c, $staff, '2026-11-02', array($b_row), array(), $now, $zone));
	pg_assert_false(in_array('09:00', $free, true), 'C at 09:00 ends inside B\'s buffer before');
	pg_assert_false(in_array('11:00', $free, true), 'C at 11:00 is within its own 40 minutes before');
	pg_assert_true(in_array('12:00', $free, true), 'C at 12:00 is offered');

	// The larger buffer, not the sum: B before 20, a 30-minute service with 30 after.
	$d = array('length_minutes' => 30, 'buffer_before' => 0, 'buffer_after' => 30);
	$free = $times(pg_booking_agenda_free_from_rows($d, $staff, '2026-11-02', array($b_row), array(), $now, $zone));
	pg_assert_true(in_array('09:00', $free, true), 'D at 09:00 ends 30 minutes before B: 30, not 50');

	// The day's query reads each booking with its service's buffers.
	$reflection = new ReflectionFunction('pg_booking_agenda_free_slots');
	$source = implode('', array_slice(pg_test_read_source_lines($reflection->getFileName()), $reflection->getStartLine() - 1, $reflection->getEndLine() - $reflection->getStartLine() + 1));
	pg_assert_contains('COALESCE(booking_services.buffer_before, 0) AS buffer_before', $source, 'the bookings carry their buffer before');
	pg_assert_contains('COALESCE(booking_services.buffer_after, 0) AS buffer_after', $source, 'the bookings carry their buffer after');
	pg_assert_contains('LEFT JOIN booking_services ON booking_services.id = bookings.service_id', $source, 'joined to their service');
}

function test_booking_agenda_list_columns_and_row()
{
	$columns = pg_booking_agenda_list_columns();
	pg_assert_same(array('time', 'status', 'customer', 'contact', 'service', 'staff'), array_keys($columns));
	pg_assert_same('link', $columns['time']['kind']);

	$row = pg_booking_agenda_list_row(array(
		'id' => '12', 'staff_id' => '3', 'name' => 'A<b', 'email' => 'a@example.com', 'phone' => '',
		'start_at' => '1700000000', 'status' => 'confirmed', 'service_name' => null,
	), array(3 => array('id' => 3, 'name' => 'Ece')), '<i>d</i>');

	pg_assert_same(12, $row['id']);
	pg_assert_same(array('time', 'status', 'customer', 'contact', 'service', 'staff'), array_keys($row['cells']), 'cells keyed by column');
	pg_assert_contains('href="edit_booking.php?id=12"', $row['cells']['time']['html']);
	pg_assert_contains('data-pg-open', $row['cells']['time']['html'], 'the time opens the booking');
	pg_assert_same('1700000000', $row['cells']['time']['attributes']['data-pg-sort-value'], 'sorted by its Unix time');
	pg_assert_contains('<i>d</i>', $row['cells']['status']['html'], 'deposit badge beside the status');
	pg_assert_same('A&lt;b', $row['cells']['customer']['html']);
	pg_assert_same('a@example.com', $row['cells']['contact']['html'], 'no line break without a phone');
	pg_assert_same('Ece', $row['cells']['staff']['html']);
}

// Any id other than 0 is an existing booking to load: a negative one ends on
// "Record not found." instead of the existing-booking form with an empty row
// (0 alone is a new booking).
function test_booking_agenda_edit_loads_any_non_zero_id()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_booking.php');

	pg_assert_contains('if ($booking_id !== 0) {' . "\n" . '    $booking = pg_booking_agenda_with_rooms(db_item("SELECT *" . pg_booking_row_took_sql() . " FROM bookings', $source, 'a negative id is looked up too');
	pg_assert_false(strpos($source, '$booking_id > 0') !== false, 'no branch reads only the ids above zero');
}

// A visitor's hold has no customer yet (the widget holds the time before the
// details step): cancelling it, or keeping it, asks for no name or contact.
// Every other change keeps the rules of a new booking.
function test_booking_agenda_change_errors_spare_a_hold_without_customer()
{
	$hold = array('status' => 'held', 'name' => '', 'email' => '', 'phone' => '');

	pg_assert_same(array(), pg_booking_agenda_change_errors($hold, 'cancelled', '', '', ''), 'a hold is cancelled without details');
	pg_assert_same(array(), pg_booking_agenda_change_errors($hold, 'held', '', '', ''), 'a hold kept as it is');
	pg_assert_same(array('name', 'email'), array_keys(pg_booking_agenda_change_errors($hold, 'confirmed', '', '', '')), 'a hold confirmed needs the customer');
	pg_assert_same(array('email'), array_keys(pg_booking_agenda_change_errors($hold, 'cancelled', '', 'ayse@', '')), 'a typed address is still checked');

	$booked = array('status' => 'confirmed', 'name' => 'Ayşe', 'email' => 'ayse@example.com', 'phone' => '');

	pg_assert_same(array('name', 'email'), array_keys(pg_booking_agenda_change_errors($booked, 'cancelled', ' ', '', '')), 'a booking with a customer keeps them');
	pg_assert_same(array(), pg_booking_agenda_change_errors($booked, 'done', 'Ayşe', '', '555'));

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_booking.php');
	pg_assert_contains('pg_booking_agenda_change_errors($booking, $status, $name, $email, $phone)', $source, 'the edit screen applies it');
}

// A booking in a final status posts no status field: after a refused save the
// form must still show what was typed, so the stored values are put in only
// when no name (posted by every form) waits in the session.
function test_booking_agenda_edit_keeps_typed_values_of_a_final_booking()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_booking.php');
	$at = strpos($source, '// An existing booking.');

	pg_assert_true($at !== false, 'the existing booking part is there');
	pg_assert_contains("\$typed = \$liveform->field_in_session('name');\n\nif (!\$typed) {", substr($source, $at, 300), 'the stored values wait for a field every form posts');
}

// In a zone whose clock skips midnight (Santiago, 7 September 2025, 00:00 to
// 01:00), the week opened from that day starts at the first day's midnight,
// as the same week opened from any other day does: bookings between 00:00
// and 01:00 of the first day are not left out.
function test_booking_agenda_week_from_a_day_without_midnight()
{
	$zone = 'America/Santiago';
	$now = booking_agenda_test_at('2025-09-03 12:00', $zone);

	$from_skip_day = pg_booking_agenda_period('week', '2025-09-07', $now, 1, $zone);
	$from_wednesday = pg_booking_agenda_period('week', '2025-09-03', $now, 1, $zone);

	pg_assert_same('2025-09-01', $from_skip_day['days'][0]);
	pg_assert_same(booking_agenda_test_at('2025-09-01 00:00', $zone), $from_skip_day['start']);
	pg_assert_same($from_wednesday['start'], $from_skip_day['start']);
	pg_assert_same($from_wednesday['end'], $from_skip_day['end']);
}

// A request confirmed from the agenda or the API takes its slot again: a
// deposit paid after its hold ran out leaves a request without one
// (slot_at NULL), and confirmed without it the unique key let another
// booking sit on the same start. A cancel frees the slot; other moves keep it.
function test_booking_agenda_status_sets()
{
	pg_assert_same(', slot_at = start_at', pg_booking_agenda_status_sets('requested', 'confirmed'));
	pg_assert_same(', slot_at = NULL, hold_until = 0', pg_booking_agenda_status_sets('requested', 'cancelled'));
	pg_assert_same(', slot_at = NULL, hold_until = 0', pg_booking_agenda_status_sets('confirmed', 'cancelled'));
	pg_assert_same('', pg_booking_agenda_status_sets('cancelled', 'cancelled'));
	pg_assert_same('', pg_booking_agenda_status_sets('confirmed', 'confirmed'));
	pg_assert_same('', pg_booking_agenda_status_sets('confirmed', 'done'));
	pg_assert_same('', pg_booking_agenda_status_sets('confirmed', 'no_show'));

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/booking_agenda.php');
	pg_assert_contains('pg_booking_agenda_status_sets((string) $booking[\'status\'], (string) $status, ', $source, 'the status write uses it');
}

// The booking form carries the updated_at it was drawn from: a second press of
// Save (or a form drawn before another screen changed the booking) is refused
// instead of writing the old notes over the cancel reason the first save kept.
// A form drawn without the field is not refused.
function test_booking_agenda_form_stale()
{
	$booking = array('id' => 7, 'updated_at' => 1700000500);

	pg_assert_false(pg_booking_agenda_form_stale('1700000500', $booking), 'drawn from this row');
	pg_assert_true(pg_booking_agenda_form_stale('1700000400', $booking), 'drawn before a change');
	pg_assert_false(pg_booking_agenda_form_stale(null, $booking), 'no field');
	pg_assert_false(pg_booking_agenda_form_stale('', $booking), 'empty field');
	pg_assert_true(pg_booking_agenda_form_stale('abc', $booking), 'not a time');
	pg_assert_true(pg_booking_agenda_form_stale(array('1700000500'), $booking), 'a list');

	$page = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_booking.php');
	pg_assert_contains('name="updated_at_was"', $page, 'the form carries it');
	pg_assert_contains('pg_booking_agenda_form_stale($_POST[\'updated_at_was\'] ?? $_POST[\'updated_at\'] ?? null, $booking)', $page, 'the save checks it');
}

// A refused status write tells a taken start (1062), a failed query and a
// booking changed meanwhile apart; a failed query (a note too long for its
// column) was reported as "changed meanwhile" and failed again on every save.
function test_booking_agenda_write_error()
{
	pg_assert_same('Another booking has this time. Move or cancel it before confirming this one.', pg_booking_agenda_write_error(1062));
	pg_assert_same('The booking could not be saved.', pg_booking_agenda_write_error(1406));
	pg_assert_same('The booking was changed meanwhile. Check it and save again.', pg_booking_agenda_write_error(0));

	$page = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_booking.php');
	pg_assert_contains('pg_booking_agenda_write_error(pg_booking_agenda_write_errno())', $page, 'the screen uses it');

	foreach (array('ok' => 0, 'changed' => 0, 'taken' => 1062) as $answer => $errno) {
		pg_booking_agenda_write_errno($answer);
		pg_assert_same($errno, pg_booking_agenda_write_errno(), $answer . ' is kept for the reader after it');
	}
}

// No-show and Done wait for the start: one minute before it they are not
// offered and the reason is given; one minute after they are.
function test_booking_agenda_finish_moves_wait_for_start()
{
	$zone = 'Europe/Istanbul';
	$start = booking_agenda_test_at('2026-12-20 10:00', $zone);
	$booking = array('status' => 'confirmed', 'hold_until' => 0, 'start_at' => $start, 'end_at' => $start + 2700);

	pg_assert_same(array('cancelled'), pg_booking_agenda_moves_now($booking, $start - 60));
	pg_assert_same(array('no_show', 'done'), array_keys(pg_booking_agenda_moves_waiting($booking, $start - 60)));

	foreach (array('no_show', 'done') as $to) {
		pg_assert_true(pg_booking_agenda_move_wait($booking, $to, $start - 60) !== '');
		pg_assert_same('', pg_booking_agenda_move_wait($booking, $to, $start));
		pg_assert_same('', pg_booking_agenda_move_wait($booking, $to, $start + 60));
	}

	pg_assert_same(array('cancelled', 'no_show', 'done'), pg_booking_agenda_moves_now($booking, $start + 60));
	pg_assert_same(array(), pg_booking_agenda_moves_waiting($booking, $start + 60));
	pg_assert_same('', pg_booking_agenda_move_wait($booking, 'cancelled', $start - 60));
}

// The start is an instant: the same rule holds on a day the clock changes.
function test_booking_agenda_finish_moves_across_clock_change()
{
	$zone = 'Europe/Berlin';
	$start = booking_agenda_test_at('2026-10-25 02:30', $zone);
	$booking = array('status' => 'confirmed', 'hold_until' => 0, 'start_at' => $start, 'end_at' => $start + 3600);

	pg_assert_same(array('cancelled'), pg_booking_agenda_moves_now($booking, $start - 60));
	pg_assert_same(array('cancelled', 'no_show', 'done'), pg_booking_agenda_moves_now($booking, $start + 60));
}

// A booking cancelled before its end tells the customer; one already over
// is a record correction and sends nothing.
function test_booking_agenda_cancel_tells_customer_until_end()
{
	$zone = 'Europe/Istanbul';
	$start = booking_agenda_test_at('2026-12-20 10:00', $zone);
	$booking = array('status' => 'confirmed', 'start_at' => $start, 'end_at' => $start + 2700);

	pg_assert_true(pg_booking_cancel_tells_customer($booking, $start - 60));
	pg_assert_true(pg_booking_cancel_tells_customer($booking, $start + 2700 - 60));
	pg_assert_true(!pg_booking_cancel_tells_customer($booking, $start + 2700));
	pg_assert_true(!pg_booking_cancel_tells_customer($booking, $start + 2700 + 60));
}

// A booking is never drawn without a word on whose it is: a deleted panel
// account, a member taken off the list.
function test_booking_agenda_staff_label_and_state()
{
	$staff = array(
		1 => array('id' => 1, 'user_id' => 75, 'name' => '', 'account_enabled' => false),
		2 => array('id' => 2, 'user_id' => 76, 'name' => 'Mehmet Demir', 'account_enabled' => false),
		3 => array('id' => 3, 'user_id' => 77, 'name' => 'Zeynep', 'account_enabled' => true),
	);

	pg_assert_same('Deleted user #75', pg_booking_agenda_staff_label($staff, 1));
	pg_assert_same('Mehmet Demir', pg_booking_agenda_staff_label($staff, 2));
	pg_assert_same('Removed staff member', pg_booking_agenda_staff_label($staff, 9));

	pg_assert_same('Panel account deleted', pg_booking_agenda_staff_state($staff, 1));
	pg_assert_same('Panel account switched off', pg_booking_agenda_staff_state($staff, 2));
	pg_assert_same('', pg_booking_agenda_staff_state($staff, 3));
	pg_assert_same('', pg_booking_agenda_staff_state($staff, 9));

	$booking = array('id' => '12', 'staff_id' => '1', 'name' => 'A', 'email' => '', 'phone' => '5', 'start_at' => '1700000000', 'status' => 'confirmed', 'service_name' => 'Check-up');
	pg_assert_same('Deleted user #75', pg_booking_agenda_list_row($booking, $staff)['cells']['staff']['html'], 'the list names it');

	foreach (array('view_bookings.php', 'edit_booking.php', 'includes/dashboard/v2/cards/bookings.php') as $file) {
		pg_assert_contains('pg_booking_agenda_staff_label(', (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file), $file);
	}
}

// What a callback answers with the site's zone set to this one.
function booking_agenda_test_in_zone($zone, $callback)
{
	$before = date_default_timezone_get();
	date_default_timezone_set($zone);

	try {
		return $callback();
	} finally {
		date_default_timezone_set($before);
	}
}

// A whole day read "12:00 AM – 12:00 AM" on Bookings and Edit Booking: the
// end names its day when it is a whole day or falls on another date.
function test_booking_agenda_range_names_the_day_of_its_end()
{
	$zones = array(
		'America/Chicago' => array('2027-03-13', '2027-03-14', '2027-11-07'),
		'Europe/Berlin'   => array('2027-03-28', '2027-10-31'),
		'Australia/Sydney' => array('2027-04-04', '2027-10-03'),
		'Europe/Istanbul' => array('2027-03-28', '2027-12-31'),
	);

	foreach ($zones as $zone => $days) {
		booking_agenda_test_in_zone($zone, function () use ($zone, $days) {
			foreach ($days as $day) {
				$start = booking_agenda_test_at($day . ' 00:00', $zone);
				$next = (new DateTime($day . ' 12:00', new DateTimeZone($zone)))->modify('+1 day')->format('Y-m-d');
				$end = booking_agenda_test_at($next . ' 00:00', $zone);

				pg_assert_same($end, pg_booking_end_at($start, 1440), $zone . ' ' . $day);
				pg_assert_same(pg_booking_agenda_time($start) . ' – ' . pg_booking_agenda_time($end, true), pg_booking_agenda_range($start, $end), $zone . ' ' . $day . ' as a whole day');
				pg_assert_same(pg_booking_agenda_time($start, true) . ' – ' . pg_booking_agenda_time($end, true), pg_booking_agenda_range($start, $end, true), 'both dates');
			}

			$at = function ($local) use ($zone) {
				return booking_agenda_test_at($local, $zone);
			};

			pg_assert_same(pg_booking_agenda_time($at('2027-08-31 22:00')) . ' – ' . pg_booking_agenda_time($at('2027-09-01 02:00'), true), pg_booking_agenda_range($at('2027-08-31 22:00'), $at('2027-09-01 02:00')), 'past midnight');
			pg_assert_same(pg_booking_agenda_time($at('2027-08-31 18:00')) . ' – ' . pg_booking_agenda_time($at('2027-09-01 00:00')), pg_booking_agenda_range($at('2027-08-31 18:00'), $at('2027-09-01 00:00')), 'an evening until midnight keeps its times');
			pg_assert_same(pg_booking_agenda_time($at('2027-08-31 09:00')) . ' – ' . pg_booking_agenda_time($at('2027-08-31 09:45')), pg_booking_agenda_range($at('2027-08-31 09:00'), $at('2027-08-31 09:45')), 'any other booking');
		});
	}
}

// The end is written in the site's date order and on its clock.
function test_booking_agenda_range_in_the_site_formats()
{
	$expected = array(
		'month_day twelve_hours'        => '3/13/2027 12:00 AM – 3/14/2027 12:00 AM',
		'day_month twenty_four_hours'   => '13/3/2027 00:00 – 14/3/2027 00:00',
	);

	foreach ($expected as $formats => $text) {
		list($date, $time) = explode(' ', $formats);
		$out = pg_test_php_run('define("DATE_FORMAT", "' . $date . '"); define("TIME_FORMAT", "' . $time . '");'
			. 'require $pg_dir . "/functions.php"; require_once $pg_dir . "/includes/fn/booking_agenda.php"; date_default_timezone_set("America/Chicago");'
			. 'echo json_encode(array(pg_booking_agenda_range(strtotime("2027-03-13 00:00"), strtotime("2027-03-14 00:00"), true)));');

		if ($out === null) {
			return;
		}

		pg_assert_same(array($text), $out, $formats);
	}
}

// On the night the clocks go back an hour comes twice: what touches
// it names its zone.
function test_booking_agenda_range_in_the_repeated_hour()
{
	booking_agenda_test_in_zone('America/Chicago', function () {
		// 1:00 CDT, 1:30 CDT, 1:00 CST, 1:30 CST, 2:00 CST.
		$first = gmmktime(6, 0, 0, 11, 7, 2027);
		$clock = function ($start, $end) {
			return date(pg_time_format_code(), $start) . ' – ' . date(pg_time_format_code(), $end);
		};

		pg_assert_same(str_replace(' – ', ' CDT – ', $clock($first, $first + 3600)) . ' CST', pg_booking_agenda_range($first, $first + 3600), 'an hour that ends at the clock time it starts');

		$starts = array($first - 1800, $first, $first + 1800, $first + 3600, $first + 5400);
		$labels = pg_booking_agenda_slot_labels($starts, 30);

		pg_assert_same($starts, array_keys($labels));
		pg_assert_same(5, count(array_unique($labels)), 'no two times read the same');
		pg_assert_same($clock($first - 1800, $first) . ' CDT', $labels[$first - 1800], 'an end that comes twice');
		pg_assert_same($clock($first, $first + 1800) . ' CDT', $labels[$first]);
		pg_assert_same($clock($first + 3600, $first + 5400) . ' CST', $labels[$first + 3600]);
	});
}

// The end offered is the end stored, and one helper writes every range.
function test_booking_agenda_screens_write_the_range()
{
	booking_agenda_test_in_zone('America/Chicago', function () {
		foreach (array('2027-03-14' => '2027-03-15', '2027-11-07' => '2027-11-08') as $day => $next) {
			$start = booking_agenda_test_at($day . ' 00:00', 'America/Chicago');

			pg_assert_same(
				array($start => pg_booking_agenda_time($start) . ' – ' . pg_booking_agenda_time(booking_agenda_test_at($next . ' 00:00', 'America/Chicago'), true)),
				pg_booking_agenda_slot_labels(array($start), 1440), $day);
		}
	});

	foreach (array('edit_booking.php' => 'pg_booking_agenda_slot_labels(', 'view_bookings.php' => 'pg_booking_agenda_range(', 'includes/fn/booking_move.php' => 'pg_booking_agenda_slot_labels(') as $file => $call) {
		$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);

		pg_assert_contains($call, $source, $file);
		pg_assert_same(0, preg_match('/ – \' \. (h\()?pg_booking_agenda_time\(/', $source), $file . ' puts no range together itself');
	}
}

// The second argument of log_activity() is a user name: the Site Log named a
// user "ACTIVITY" or "ACCESS DENIED" in place of who did it.
function test_booking_agenda_screens_log_who_did_it()
{
	foreach (array('edit_booking.php', 'view_bookings.php') as $file) {
		$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);

		pg_assert_contains('log_activity(', $source, $file);
		pg_assert_same(0, preg_match("/log_activity\\(.*, 'A[A-Z ]+'\\);/", $source), $file . ' passes no word as the user name');
	}
}

// A day of the agenda holds every booking that stands on it, not only those
// that start on it: the staff of the second day would read the place as free.
function test_booking_agenda_by_day_over_midnight()
{
	$zone = 'Europe/Istanbul';
	$at = function ($wall) use ($zone) {
		return booking_agenda_test_at($wall, $zone);
	};
	$days = array('2026-11-02', '2026-11-03', '2026-11-04');
	$by_day = pg_booking_agenda_by_day(array(
		array('id' => 1, 'start_at' => $at('2026-11-02 22:00'), 'end_at' => $at('2026-11-03 02:00')),
		array('id' => 2, 'start_at' => $at('2026-11-03 00:00'), 'end_at' => $at('2026-11-04 00:00')),
		array('id' => 3, 'start_at' => $at('2026-11-02 18:00'), 'end_at' => $at('2026-11-03 00:00')),
		array('id' => 4, 'start_at' => $at('2026-11-01 22:00'), 'end_at' => $at('2026-11-02 02:00')),
		array('id' => 5, 'start_at' => $at('2026-11-04 23:00'), 'end_at' => $at('2026-11-05 01:00')),
		array('id' => 6, 'start_at' => $at('2026-11-03 09:00'), 'end_at' => $at('2026-11-03 09:00')),
	), $days, $zone);

	pg_assert_same(array(4, 3, 1), array_column($by_day['2026-11-02'], 'id'), 'one begun before the period opens its first day');
	pg_assert_same(array(1, 2, 6), array_column($by_day['2026-11-03'], 'id'), 'the night goes on, an evening until midnight does not');
	pg_assert_same(array(5), array_column($by_day['2026-11-04'], 'id'), 'a whole day ends with its day');

	pg_assert_same($at('2026-11-02 22:00'), $by_day['2026-11-02'][2]['piece_start'], 'the first day keeps the real start');
	pg_assert_same($at('2026-11-03 00:00'), $by_day['2026-11-03'][0]['piece_start'], 'the second day opens at midnight');
	pg_assert_same($at('2026-11-02 22:00'), $by_day['2026-11-03'][0]['start_at'], 'and still knows when it began');
	pg_assert_same($at('2026-11-02 00:00'), $by_day['2026-11-02'][0]['piece_start'], 'the piece carried into the period');
}

// The clocks change: the piece starts at the day's first minute, which is
// 01:00 where the change skips midnight, and a 23 or 25 hour day stays one.
function test_booking_agenda_by_day_over_a_clock_change()
{
	foreach (array(
		array('America/Chicago', '2027-03-13', '2027-03-14', '2027-03-15'),
		array('America/Chicago', '2027-11-06', '2027-11-07', '2027-11-08'),
		array('America/Santiago', '2025-09-06', '2025-09-07', '2025-09-08'),
	) as $case) {
		list($zone, $before, $day, $after) = $case;
		$midnight = booking_agenda_test_at($day . ' 00:00', $zone);
		$next = booking_agenda_test_at($after . ' 00:00', $zone);
		$by_day = pg_booking_agenda_by_day(array(
			array('id' => 1, 'start_at' => booking_agenda_test_at($before . ' 22:00', $zone), 'end_at' => $midnight + 7200),
			array('id' => 2, 'start_at' => $midnight, 'end_at' => $next),
			array('id' => 3, 'start_at' => booking_agenda_test_at($before . ' 18:00', $zone), 'end_at' => $midnight),
		), array($before, $day, $after), $zone);

		pg_assert_same(array(3, 1), array_column($by_day[$before], 'id'), $day . ' the day before');
		pg_assert_same(array(1, 2), array_column($by_day[$day], 'id'), $day);
		pg_assert_same($midnight, $by_day[$day][0]['piece_start'], $day . ' the first minute');
		pg_assert_same(array(), $by_day[$after], $day . ' the whole day ends with its day');
	}
}

function test_booking_agenda_began_line()
{
	$zone = date_default_timezone_get();

	try {
		date_default_timezone_set('Europe/Istanbul');
		$start = strtotime('2026-11-02 22:00');
		$end = strtotime('2026-11-03 02:00');

		pg_assert_same('', pg_booking_agenda_began(array('start_at' => $start, 'end_at' => $end, 'piece_start' => $start)), 'nothing on the day it starts');
		pg_assert_contains(pg_booking_agenda_time($start, true), pg_booking_agenda_began(array('start_at' => $start, 'end_at' => $end, 'piece_start' => strtotime('2026-11-03 00:00'))), 'the day and hour it began');
	} finally {
		date_default_timezone_set($zone);
	}
}

// Only the day and week views ask for the bookings already under way: the
// month's list would name one twice, and the scope's condition stays on both.
function test_booking_agenda_rows_under_way_sql()
{
	$plain = pg_booking_agenda_rows_where(1000000, 1086400, 0, false);
	pg_assert_same('bookings.start_at >= ? AND bookings.start_at < ?', $plain['sql']);
	pg_assert_same(array(1000000, 1086400), $plain['params']);

	$running = pg_booking_agenda_rows_where(1000000, 1086400, 7, true);
	pg_assert_same("bookings.start_at >= ? AND bookings.start_at < ? AND (bookings.start_at >= ? OR bookings.end_at > ?) AND bookings.staff_id = '7'", $running['sql']);
	pg_assert_same(array(1000000 - 172800, 1086400, 1000000, 1000000), $running['params'], 'bounded below, so the index on start_at serves it');

	$screen = (string) file_get_contents(PG_FUNCTIONS_DIR . '/view_bookings.php');
	pg_assert_same(1, substr_count($screen, '$bookings_staff_id, $bookings_statuses, true, $bookings_resource_id)'), 'the day and week views');
	pg_assert_same(1, substr_count($screen, '$bookings_staff_id, $bookings_statuses, false, $bookings_resource_id)'), 'the month\'s list names a booking once');
}
