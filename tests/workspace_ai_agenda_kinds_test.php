<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the calendars, the bookings and the submitted forms an
 * assistant proposes (includes/workspace/ai_agenda_kinds.php) and for a
 * comment deleted (includes/workspace/assist_upkeep.php): the permission
 * Pinegrap AI's application needs, the moves a booking takes, the
 * calendars a change may not touch, the answers a new submission takes,
 * the tiers a leave and a channel agent meet, and the hooks that join them
 * to the change catalogue and to search_records.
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

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/scopes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_kind_files.php');
require_once(__DIR__ . '/helpers/source_reader.php');

// Pinegrap AI proposes a calendar or a booking only with the kind's read
// and write permission; the refusal names what is missing.
function test_ws_ai_agenda_scope_refusal_names_the_permission()
{
	pg_assert_same('', ws_ai_store_scope_refusal('calendar', array('calendars:read', 'calendars:write')), 'a calendar with both');
	pg_assert_contains('calendars:write', ws_ai_store_scope_refusal('calendar', array('calendars:read')), 'a calendar without the write');
	pg_assert_same('', ws_ai_store_scope_refusal('booking', array('bookings:read', 'bookings:write')), 'a booking with both');

	$refused = ws_ai_store_scope_refusal('booking', array('calendars:read', 'calendars:write'));
	pg_assert_contains('bookings:read and bookings:write', $refused, 'both are named');
	pg_assert_contains('Site Settings > Assistants and agents', $refused, 'where it is granted');
}

// An application's proposal asks the kind's own read scope.
function test_ws_ai_agenda_proposals_ask_their_read_scope()
{
	$types = ws_ai_agenda_kinds(true);

	pg_assert_same(array('calendars:read'), ws_proposal_scopes(array(array('type' => 'calendar')), $types), 'calendar');
	pg_assert_same(array('bookings:read'), ws_proposal_scopes(array(array('type' => 'booking')), $types), 'booking');
	pg_assert_false(isset(ws_ai_agenda_kinds(false)['booking']), 'no booking kind before its tables');
}

// A new booking is confirmed or requested; a move is one the agenda offers
// now, a reason only with a cancellation.
function test_ws_ai_agenda_booking_refusal()
{
	pg_assert_true(ws_ai_agenda_booking_refusal('create', array('name' => 'Ada')) !== '', 'a card without a status would mail the customer unsaid');
	pg_assert_same('', ws_ai_agenda_booking_refusal('create', array('status' => 'confirmed')), 'confirmed');
	pg_assert_same('', ws_ai_agenda_booking_refusal('create', array('status' => 'requested')), 'requested');
	pg_assert_true(ws_ai_agenda_booking_refusal('create', array('status' => 'done')) !== '', 'a new one is not done');
	pg_assert_true(ws_ai_agenda_booking_refusal('create', array('reason' => 'x')) !== '', 'no reason on a new one');

	$moves = array('confirmed', 'cancelled');
	pg_assert_same('', ws_ai_agenda_booking_refusal('update', array('status' => 'confirmed'), $moves), 'confirmed');
	pg_assert_same('', ws_ai_agenda_booking_refusal('update', array('status' => 'cancelled', 'reason' => 'Ill'), $moves), 'cancelled with its reason');
	pg_assert_true(ws_ai_agenda_booking_refusal('update', array('status' => 'confirmed', 'reason' => 'x'), $moves) !== '', 'a reason without a cancellation');
	pg_assert_true(ws_ai_agenda_booking_refusal('update', array(), $moves) !== '', 'no status');
	pg_assert_same('It starts later.', ws_ai_agenda_booking_refusal('update', array('status' => 'done'), $moves, 'It starts later.'), 'the wait is told');
	pg_assert_same(lang('This status cannot be chosen for the booking.'), ws_ai_agenda_booking_refusal('update', array('status' => 'done'), $moves), 'not offered');
}

// A calendar keeps a unique name and is deleted only while empty.
function test_ws_ai_agenda_calendar_refusal()
{
	pg_assert_same('', ws_ai_agenda_calendar_refusal('create', array('name' => 'Events'), false), 'a free name');
	pg_assert_same(lang('The name that you entered is already in use, so please enter a different name.'), ws_ai_agenda_calendar_refusal('update', array('name' => 'Events'), true), 'a taken name');
	pg_assert_same(lang('Name is required.'), ws_ai_agenda_calendar_refusal('update', array('name' => ' '), false), 'no name');
	pg_assert_same('', ws_ai_agenda_calendar_refusal('delete', array(), false, 0), 'an empty one');
	pg_assert_same(lang('Please delete or remove all calendar events from this calendar before deleting this calendar.'), ws_ai_agenda_calendar_refusal('delete', array(), false, 3), 'one with events');
	pg_assert_true(ws_ai_agenda_calendar_refusal('delete', array(), false, null) !== '', 'a failed count');
}

// A new submission takes the form's text fields; a completed one leaves no
// required field empty, one saved for later may.
function test_ws_ai_agenda_form_answers_refusal()
{
	$fields = array(
		array('name' => 'full_name', 'label' => 'Full name', 'type' => 'text box', 'required' => 1),
		array('name' => 'email', 'label' => 'E-mail', 'type' => 'email address', 'required' => 0),
		array('name' => 'topic', 'label' => 'Topic', 'type' => 'pick list', 'multiple' => 1, 'required' => 0),
		array('name' => 'reason', 'label' => 'Reason', 'type' => 'pick list', 'multiple' => 0, 'required' => 0),
		array('name' => 'agree', 'label' => 'I agree', 'type' => 'check box', 'required' => 1),
	);

	pg_assert_same('', ws_ai_agenda_form_answers_refusal(array_slice($fields, 0, 4), array('full_name' => 'Ada', 'email' => 'ada@example.com'), true), 'filled');
	pg_assert_contains('nickname', ws_ai_agenda_form_answers_refusal($fields, array('nickname' => 'A'), false), 'an unknown field');
	pg_assert_contains('topic', ws_ai_agenda_form_answers_refusal($fields, array('topic' => 'A'), false), 'a choice of several');
	pg_assert_same('', ws_ai_agenda_form_answers_refusal($fields, array('reason' => 'A'), false), 'a choice of one answer is filled');
	pg_assert_contains('email', ws_ai_agenda_form_answers_refusal($fields, array('email' => 'no address'), false), 'a bad address');
	pg_assert_contains('Full name', ws_ai_agenda_form_answers_refusal($fields, array('email' => ''), true), 'a required text left empty');
	pg_assert_contains('I agree', ws_ai_agenda_form_answers_refusal($fields, array('full_name' => 'Ada'), true), 'a required choice stops it');
	pg_assert_contains('complete: false', ws_ai_agenda_form_answers_refusal($fields, array('full_name' => 'Ada'), true), 'with the way on');

	$days = array(array('name' => 'days', 'label' => 'Days', 'type' => 'check box', 'required' => 1, 'options' => array('Monday', 'Friday')));
	$refusal = ws_ai_agenda_form_answers_refusal($days, array(), true);
	pg_assert_contains('Days', $refusal);
	pg_assert_contains('Friday', $refusal, 'a choice of several names its choices');
	pg_assert_same(false, strpos($refusal, 'complete: false'), 'and is answered, not left to a person');
	pg_assert_same('', ws_ai_agenda_form_answers_refusal($days, array('days' => 'Friday'), true));
	pg_assert_same(false, strpos(ws_ai_agenda_form_answers_refusal($fields, array('email' => ''), true), 'complete: false'), 'which a text does not need');
	pg_assert_contains('files: {"cv": {"id": FILE_ID}}', ws_ai_agenda_form_answers_refusal(array(array('name' => 'cv', 'label' => 'CV', 'type' => 'file upload', 'required' => 1)), array(), true), 'a file is given in files');
	pg_assert_same('', ws_ai_agenda_form_answers_refusal($fields, array('full_name' => 'Ada'), false), 'saved for later');
}

// The card names the form a new submission is made on, not its number.
function test_ws_ai_agenda_form_named()
{
	pg_assert_contains('ws_ai_agenda_form_name((int) $value)', pg_test_function_source('ws_change_show'));
	pg_assert_contains("'form_name'      => ws_ai_agenda_form_name($" . 'form_id)', pg_test_function_source('ws_ai_agenda_form_write'), 'and the event says the same name');
}

// A start is read in the site's zone.
function test_ws_ai_agenda_start()
{
	$zone = date_default_timezone_get();
	date_default_timezone_set('Europe/Istanbul');

	try {
		pg_assert_same(gmmktime(7, 30, 0, 3, 2, 2027), ws_ai_agenda_start('2027-03-02 10:30:00'), 'Istanbul is UTC+3');
		pg_assert_same(0, ws_ai_agenda_start('tomorrow'), 'no time');
		pg_assert_same(0, ws_ai_agenda_start(''), 'empty');

		// Berlin's clocks go from 02:00 to 03:00 on 28 March 2027.
		date_default_timezone_set('Europe/Berlin');
		pg_assert_same(0, ws_ai_agenda_start('2027-03-28 02:30:00'), 'an hour the clocks skip is no time, not the hour after it');
		pg_assert_same(gmmktime(1, 30, 0, 3, 28, 2027), ws_ai_agenda_start('2027-03-28 03:30:00'), 'the hour after it stays');
		pg_assert_same(0, ws_ai_agenda_start('2027-02-30 10:00:00'), 'a day the month lacks');
	} finally {
		date_default_timezone_set($zone);
	}
}

// A calendar may go at once under a leave but for its delete; a booking is
// always asked; a deleted comment or submission is tier 3.
function test_ws_ai_agenda_tiers()
{
	$types = ws_ai_agenda_kinds(true);
	$leave = ws_talk_leave_kinds();

	pg_assert_same('may', $leave['calendar'], 'a calendar is classed may');
	pg_assert_same('asks', $leave['booking'], 'a booking is classed asks');
	pg_assert_true(ws_change_tier('calendar', 'update', array('name'), $types) < WS_TIER_IRREVERSIBLE, 'a rename');
	pg_assert_same(WS_TIER_IRREVERSIBLE, ws_change_tier('calendar', 'delete', array(), $types), 'a calendar deleted');
	pg_assert_same(WS_TIER_IRREVERSIBLE, ws_change_tier('booking', 'update', array('status'), $types), 'a booking moved');
	pg_assert_same(WS_TIER_IRREVERSIBLE, ws_change_tier('booking', 'create', array('service_id', 'staff_id', 'start_at', 'name'), $types), 'a booking made');
	pg_assert_true(!empty($types['booking']['ask_always']), 'never at once for a channel agent');

	$comment = ws_assist_up_types();
	pg_assert_true(in_array('delete', $comment['comment']['actions'], true), 'a comment is deleted');
	pg_assert_same(WS_TIER_IRREVERSIBLE, ws_change_tier('comment', 'delete', array(), $comment), 'a comment deleted');

	$form = array('form' => array('actions' => array('update', 'create', 'delete'), 'fields' => array('answers' => array('answers', array(50, 10000), 'Answers', '__answers')),
		'create' => array('form_id' => array('int', array(1, 2147483647), 'Form', ''))));
	pg_assert_same(WS_TIER_IRREVERSIBLE, ws_change_tier('form', 'delete', array(), $form), 'a submission deleted');
	pg_assert_same(WS_TIER_IRREVERSIBLE, ws_change_tier('form', 'create', array('form_id', 'answers'), $form), 'a submission made');
}

// The text limits fit the columns they are written to.
function test_ws_ai_agenda_limits_fit_their_columns()
{
	$types = ws_ai_agenda_kinds(true);

	pg_assert_same(100, $types['calendar']['fields']['name'][1], 'calendars.name');
	pg_assert_same(100, $types['booking']['create']['name'][1], 'bookings.name');
	pg_assert_same(191, $types['booking']['create']['email'][1], 'bookings.email');
	pg_assert_same(40, $types['booking']['create']['phone'][1], 'bookings.phone');
	pg_assert_same(array('calendar', 'booking', 'booking_room', 'booking_needs'), array_keys(ws_ai_agenda_read_kinds()), 'search_records kinds');
}

// The catalogue, its checks, its writers and search_records reach them.
function test_ws_ai_agenda_kinds_are_wired()
{
	pg_assert_contains('ws_ai_agenda_kinds()', pg_test_function_source('ws_ai_content_kinds'), 'the catalogue adds them');
	pg_assert_contains('ws_ai_agenda_scopes()', pg_test_function_source('ws_ai_content_scopes'), 'their permissions are asked');
	pg_assert_contains('ws_ai_agenda_allowed(', pg_test_function_source('ws_ai_content_allowed'), 'their rights are asked');
	pg_assert_contains('ws_ai_agenda_check(', pg_test_function_source('ws_change_check'), 'ws_change_check() checks them');
	pg_assert_contains('ws_ai_agenda_form_check(', pg_test_function_source('ws_change_check'), 'and a submission made or deleted');
	pg_assert_contains('ws_ai_agenda_form_write(', pg_test_function_source('ws_change_write_form'), 'which its writer writes');
	pg_assert_contains('ws_assist_up_comment_delete(', pg_test_function_source('ws_change_write_comment'), 'a comment deleted');
	pg_assert_contains('$action', pg_test_function_source('ws_change_check'), 'the comment check hears the action');
	pg_assert_contains('ws_ai_agenda_rows(', pg_test_function_source('ws_ai_content_rows'), 'search_records reads them');
	pg_assert_contains('ws_ai_seen_record(', pg_test_function_source('ws_ai_content_rows'), 'and marks the ids read');
	pg_assert_contains('pg_booking_agenda_moves_now(', pg_test_function_source('ws_change_write_booking'), 'a move is checked again at the write');
}

// The card of a booking moved says which booking: its number, service, time
// and staff member, never the customer, whom every member of the channel would read.
function test_ws_ai_agenda_booking_card_names_the_booking()
{
	$zone = date_default_timezone_get();
	date_default_timezone_set('Europe/Istanbul');

	try {
		$label = ws_ai_agenda_booking_label_of(array('id' => 12, 'service' => 'Haircut', 'start_at' => gmmktime(7, 30, 0, 3, 2, 2027), 'staff' => 'Maya Lind', 'name' => 'Ada Lovelace'));
	} finally {
		date_default_timezone_set($zone);
	}

	pg_assert_contains('#12', $label, 'its number');
	pg_assert_contains('Haircut', $label, 'its service');
	pg_assert_contains('10:30', $label, 'its time');
	pg_assert_contains('Maya Lind', $label, 'its staff member');
	pg_assert_true(strpos($label, 'Ada') === false, 'not the customer');
	pg_assert_same(lang('Booking'), ws_assist_up_change_label(array('record_type' => 'booking', 'action' => 'update', 'record_id' => 12, 'fields' => '[]', 'status' => 'pending')), 'the card asks for the record\'s label');
	pg_assert_same('', ws_assist_up_change_label(array('record_type' => 'booking', 'action' => 'create', 'record_id' => 0, 'fields' => '[]', 'status' => 'pending')), 'a new one is named by its fields');
	pg_assert_contains('ws_ai_agenda_booking_label(', pg_test_function_source('ws_assist_up_record_label'), 'which reads it');
}

// A hold with no customer details is not confirmed, as on the agenda.
function test_ws_ai_agenda_booking_confirmed_needs_its_customer()
{
	$hold = array('status' => 'held', 'name' => '', 'email' => '', 'phone' => '');

	pg_assert_true(ws_ai_agenda_booking_customer_refusal($hold, 'confirmed') !== '', 'nobody to mail or call');
	pg_assert_same('', ws_ai_agenda_booking_customer_refusal($hold, 'cancelled'), 'it is let go without them');
	pg_assert_same('', ws_ai_agenda_booking_customer_refusal(array('name' => 'Ada', 'phone' => '0555') + $hold, 'confirmed'), 'a name and a phone');
	pg_assert_contains('ws_ai_agenda_booking_customer_refusal(', pg_test_function_source('ws_ai_agenda_check'), 'asked at the proposal and the approval');
}

// A new submission takes over no row another record keeps.
function test_ws_ai_agenda_form_rows_refusal()
{
	$fields = array(array('id' => 4, 'name' => 'title'), array('id' => 5, 'name' => 'lines'));
	$kinds = array(5 => array('kind' => 'rows', 'reference_page_id' => 9));
	$asked = array();
	$refuse = function ($value, $page_id, $field_id, $name) use (&$asked) {
		$asked[] = array($value, $page_id, $field_id, $name);

		return 'kept elsewhere';
	};

	pg_assert_same('', ws_ai_agenda_form_rows_refusal($fields, array('title' => 'A'), $kinds, $refuse), 'a plain text');
	pg_assert_same(array(), $asked, 'is not asked');
	pg_assert_same('kept elsewhere', ws_ai_agenda_form_rows_refusal($fields, array('title' => 'A', 'lines' => 'ABC123'), $kinds, $refuse), 'a rows field is');
	pg_assert_same(array(array('ABC123', 9, 5, 'lines')), $asked, 'with its rows collection');

	$check = pg_test_function_source('ws_ai_agenda_form_check');
	pg_assert_contains('ws_ai_agenda_form_rows_refusal(', $check, 'the check asks it');
	pg_assert_contains('pg_coll_rows_outside_refusal(', $check, 'by the rule of the API');
}

// A user's own calendars are picked in the query, not among the newest 25.
function test_ws_ai_agenda_calendars_reached()
{
	pg_assert_same('', ws_ai_agenda_calendar_scope_sql(array('id' => 7, 'role' => 2)), 'a manager reaches every calendar');
	pg_assert_contains("user_id = '7'", ws_ai_agenda_calendar_scope_sql(array('id' => 7, 'role' => 3)), 'a user those given to them');
	pg_assert_contains('ws_ai_agenda_calendar_scope_sql(', pg_test_function_source('ws_ai_agenda_rows'), 'before the limit');
}
