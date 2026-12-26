<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the satisfaction surveys on their way out
 * (includes/fn/feedback_sends.php): which events queue a survey, the
 * filters, the sending hours, the queued row, the record's verdict before a
 * send, the consent rule of service and commercial surveys, the reminder,
 * the periodic round, the conversation closed event and the wiring of the
 * announcements, the cancels and the general job.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/outbound/webhooks.php');

function feedback_sends_test_survey($overrides = array())
{
	return array_merge(array(
		'id' => 7, 'kind' => PG_FEEDBACK_CSAT, 'touchpoint' => 'booking', 'filter' => array('service' => 0), 'delay_minutes' => 120,
		'channel' => 'email', 'purpose' => 0, 'enabled' => 1, 'archived_at' => 0,
	), $overrides);
}

function test_feedback_sends_event_record()
{
	pg_assert_same(array('touchpoint' => 'booking', 'type' => 'booking', 'id' => 4), pg_feedback_event_record('booking.completed', array('id' => 4)));
	pg_assert_same(array('touchpoint' => 'ticket', 'type' => 'ticket', 'id' => 9), pg_feedback_event_record('ticket.checked_in', array('id' => 9, 'calendar_event_id' => 3)));
	pg_assert_same(array('touchpoint' => 'course', 'type' => 'course', 'id' => 2), pg_feedback_event_record('course.completed', array('id' => 2, 'user_id' => 5)));
	pg_assert_same(array('touchpoint' => 'form', 'type' => 'form', 'id' => 31), pg_feedback_event_record('form.submitted', array('id' => 31, 'form_id' => 8)));
	pg_assert_same(array('touchpoint' => 'delivery', 'type' => 'order', 'id' => 12), pg_feedback_event_record('order.delivered', array('id' => 12, 'ship_to_id' => 3)));
	pg_assert_same(array('touchpoint' => 'mail', 'type' => 'conversation', 'id' => 310), pg_feedback_event_record('workspace.mail.closed', array('conversation_id' => 310)));
	pg_assert_same(array('touchpoint' => 'queue', 'type' => 'queue', 'id' => 58), pg_feedback_event_record('queue.served', array('id' => 58, 'place_id' => 3)));
	pg_assert_same(null, pg_feedback_event_record('queue.no_show', array('id' => 58)), 'a number not here asks nothing');
	pg_assert_same(null, pg_feedback_event_record('booking.confirmed', array('id' => 4)), 'a confirmed booking asks nothing');
	pg_assert_same(null, pg_feedback_event_record('booking.completed', array()), 'no record, no survey');

	foreach (array_keys(feedback_sends_test_touchpoints()) as $touchpoint) {
		pg_assert_true(in_array($touchpoint, array('booking', 'ticket', 'course', 'form', 'delivery', 'mail', 'queue', 'periodic'), true), $touchpoint . ' is followed');
	}
}

// The starting points of the Surveys tab, each followed by an event or by
// the periodic round.
function feedback_sends_test_touchpoints()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/feedback_surveys.php');

	return pg_feedback_touchpoints();
}

function test_feedback_sends_filter_takes()
{
	pg_assert_true(pg_feedback_filter_takes('booking', array('service' => 0), 5), '0 takes every service');
	pg_assert_true(pg_feedback_filter_takes('booking', array('service' => 5), 5));
	pg_assert_false(pg_feedback_filter_takes('booking', array('service' => 5), 6));
	pg_assert_false(pg_feedback_filter_takes('mail', array('box' => 2), 1), 'another mailbox');
	pg_assert_true(pg_feedback_filter_takes('delivery', array(), 0), 'a delivery has no filter');
	pg_assert_true(pg_feedback_filter_takes('queue', array('place' => 0), 4), '0 takes every queue place');
	pg_assert_false(pg_feedback_filter_takes('queue', array('place' => 3), 4), 'another queue place');
	pg_assert_false(pg_feedback_filter_takes('form', array('form' => 8, 'field' => 0, 'value' => ''), 9));
}

function test_feedback_sends_hours()
{
	$zone = 'Europe/Istanbul';
	$at = function ($utc) {
		return (int) (new DateTime($utc, new DateTimeZone('UTC')))->getTimestamp();
	};

	pg_assert_same($at('2026-11-20 06:00:00'), pg_feedback_send_time($at('2026-11-20 05:00:00'), $zone), '08:00 waits for 09:00');
	pg_assert_same($at('2026-11-20 06:00:00'), pg_feedback_send_time($at('2026-11-20 06:00:00'), $zone), '09:00 goes');
	pg_assert_same($at('2026-11-20 16:59:00'), pg_feedback_send_time($at('2026-11-20 16:59:00'), $zone), '19:59 goes');
	pg_assert_same($at('2026-11-21 06:00:00'), pg_feedback_send_time($at('2026-11-20 17:00:00'), $zone), '20:00 waits for the next morning');
	pg_assert_same($at('2026-11-21 06:00:00'), pg_feedback_send_time($at('2026-11-20 22:30:00'), $zone), '01:30 waits for that morning');
}

function test_feedback_sends_queue_row()
{
	$now = (int) (new DateTime('2026-11-20 08:00:00', new DateTimeZone('UTC')))->getTimestamp();
	$facts = array('email' => ' Ayse@Example.com', 'phone' => '905321112233', 'contact_id' => 44, 'subject_id' => 3, 'staff_user_id' => 12);
	$row = pg_feedback_queue_row(feedback_sends_test_survey(), array('type' => 'booking', 'id' => 418), $facts, $now, 'Europe/Istanbul');

	pg_assert_same('Ayse@Example.com', $row['recipient']);
	pg_assert_same(pg_feedback_person_hash('ayse@example.com'), $row['person_hash'], 'the hash of the folded address');
	pg_assert_same(array(7, 44, 'booking', 418, 3, 12, 'email', PG_FEEDBACK_QUEUED, $now), array($row['survey_id'], $row['contact_id'], $row['record_type'], $row['record_id'], $row['subject_id'], $row['staff_user_id'], $row['channel'], $row['status'], $row['created_at']));
	pg_assert_same($now + 7200, $row['due_at'], 'two hours later, 13:00 site time');

	$late = pg_feedback_queue_row(feedback_sends_test_survey(), array('type' => 'booking', 'id' => 418), $facts, $now + 8 * 3600, 'Europe/Istanbul');
	pg_assert_same($now + 22 * 3600, $late['due_at'], 'a delay ending at 21:00 goes at 09:00 the next day');

	$sms = pg_feedback_queue_row(feedback_sends_test_survey(array('channel' => 'sms')), array('type' => 'booking', 'id' => 418), $facts, $now, 'Europe/Istanbul');
	pg_assert_same('905321112233', $sms['recipient']);
	pg_assert_same(pg_feedback_person_hash('905321112233'), $sms['person_hash']);

	pg_assert_same(null, pg_feedback_queue_row(feedback_sends_test_survey(), array('type' => 'booking', 'id' => 1), array('email' => 'not an address'), $now, 'UTC'), 'no address, no row');
	pg_assert_same(null, pg_feedback_queue_row(feedback_sends_test_survey(array('channel' => 'whatsapp')), array('type' => 'booking', 'id' => 1), array('email' => 'a@example.com', 'phone' => ''), $now, 'UTC'), 'no number, no row');
}

function test_feedback_sends_record_verdict()
{
	$now = 2000000000;

	pg_assert_same('cancel', pg_feedback_record_verdict('booking', array(), array(), $now, $now), 'a record gone');
	pg_assert_same('send', pg_feedback_record_verdict('booking', array('state' => 'done'), array(), $now, $now));
	pg_assert_same('cancel', pg_feedback_record_verdict('booking', array('state' => 'cancelled'), array(), $now, $now), 'a cancelled booking');
	pg_assert_same('cancel', pg_feedback_record_verdict('ticket', array('state' => 'void'), array(), $now, $now), 'a void ticket');
	pg_assert_same('send', pg_feedback_record_verdict('ticket', array('state' => 'used'), array(), $now, $now));
	pg_assert_same('cancel', pg_feedback_record_verdict('order', array('state' => 'cancelled'), array(), $now, $now), 'a cancelled order');
	pg_assert_same('cancel', pg_feedback_record_verdict('order', array('state' => 'shipped', 'review_requested' => true), array(), $now, $now), 'its review request went in the last 30 days');
	pg_assert_same('send', pg_feedback_record_verdict('order', array('state' => 'shipped', 'review_requested' => false), array(), $now, $now));
	pg_assert_same('cancel', pg_feedback_record_verdict('order', array('state' => 'complete', 'refunded' => true), array(), $now, $now), 'every unit refunded');
	pg_assert_same('send', pg_feedback_record_verdict('order', array('state' => 'complete', 'refunded' => false), array(), $now, $now), 'something of it stands');
	pg_assert_contains("\$row['refunded'] = pg_return_order_fully_refunded(\$id);", pg_test_function_source('pg_feedback_record_facts'), 'the refunds are read before a send');
	pg_assert_same('send', pg_feedback_record_verdict('queue', array('state' => 'served', 'cleared_at' => 0), array(), $now, $now), 'a served number');
	pg_assert_same('cancel', pg_feedback_record_verdict('queue', array('state' => 'served', 'cleared_at' => $now), array(), $now, $now), 'its personal fields cleared');
	pg_assert_same('cancel', pg_feedback_record_verdict('queue', array('state' => 'left'), array(), $now, $now), 'a number no longer served');
	pg_assert_same('cancel', pg_feedback_record_verdict('conversation', array('state' => 'open'), array(), $now, $now), 'a conversation opened again');
	pg_assert_same('send', pg_feedback_record_verdict('conversation', array('state' => 'closed'), array(), $now, $now));
	pg_assert_same('send', pg_feedback_record_verdict('course', array('email' => 'a@example.com'), array(), $now, $now));

	$filter = array('form' => 8, 'field' => 21, 'value' => 'Solved');
	pg_assert_same('send', pg_feedback_record_verdict('form', array('value' => 'x'), array('form' => 8, 'field' => 0, 'value' => ''), $now, $now), 'a form without a field goes after its days');
	pg_assert_same('send', pg_feedback_record_verdict('form', array('value' => 'Solved'), $filter, $now, $now), 'the field took the value');
	pg_assert_same('wait', pg_feedback_record_verdict('form', array('value' => 'Open'), $filter, $now - 89 * 86400, $now), 'not yet');
	pg_assert_same('cancel', pg_feedback_record_verdict('form', array('value' => 'Open'), $filter, $now - 90 * 86400, $now), 'never within 90 days');
}

function test_feedback_sends_consent_rule()
{
	pg_assert_same('', pg_feedback_consent_refusal(0, 'email', array()), 'a service survey asks no consent');
	pg_assert_same('blocked', pg_feedback_consent_refusal(0, 'email', array('blocked' => true)), 'a bounced address, service survey');
	pg_assert_same('blocked', pg_feedback_consent_refusal(1, 'email', array('blocked' => true, 'opted_in' => true)), 'a bounced address, commercial survey');
	pg_assert_same('consent', pg_feedback_consent_refusal(1, 'email', array('opted_in' => false)), 'commercial needs marketing consent');
	pg_assert_same('iys', pg_feedback_consent_refusal(1, 'email', array('opted_in' => true, 'iys_refused' => true)), 'an İYS refusal');
	pg_assert_same('', pg_feedback_consent_refusal(1, 'email', array('opted_in' => true, 'iys_refused' => false)));
	pg_assert_same('consent', pg_feedback_consent_refusal(1, 'sms', array('number_refusal' => 'refused')), 'a number without permission');
	pg_assert_same('', pg_feedback_consent_refusal(0, 'whatsapp', array('number_refusal' => 'refused')), 'a service survey by WhatsApp');
	pg_assert_same('', pg_feedback_consent_refusal(1, 'whatsapp', array('number_refusal' => '')));
}

function test_feedback_sends_reminder_and_period()
{
	$now = 2000000000;
	$sent = array('status' => PG_FEEDBACK_SENT, 'sent_at' => $now - 3 * 86400, 'reminded_at' => 0, 'answered_at' => 0);

	pg_assert_true(pg_feedback_reminder_due($sent, $now), 'three days after');
	pg_assert_false(pg_feedback_reminder_due(array('sent_at' => $now - 2 * 86400) + $sent, $now), 'two days after');
	pg_assert_false(pg_feedback_reminder_due(array('reminded_at' => $now - 3600) + $sent, $now), 'one reminder only');
	pg_assert_false(pg_feedback_reminder_due(array('answered_at' => $now - 3600) + $sent, $now), 'answered');
	pg_assert_false(pg_feedback_reminder_due(array('status' => PG_FEEDBACK_ANSWERED) + $sent, $now), 'answered status');
	pg_assert_false(pg_feedback_reminder_due(array('stopped' => 1) + $sent, $now), "\"Don't ask me again\" said on the survey");
	pg_assert_true(pg_feedback_reminder_due(array('stopped' => 0) + $sent, $now), 'not stopped');
	pg_assert_false(pg_feedback_reminder_due(array('sent_at' => $now - 30 * 86400) + $sent, $now), 'its link no longer holds');

	$last = (int) (new DateTime('2026-05-20 10:00:00', new DateTimeZone('UTC')))->getTimestamp();
	pg_assert_true(pg_feedback_periodic_due(0, 6, $last), 'never asked');
	pg_assert_false(pg_feedback_periodic_due($last, 6, (int) (new DateTime('2026-11-20 09:59:00', new DateTimeZone('UTC')))->getTimestamp()), 'not six months yet');
	pg_assert_true(pg_feedback_periodic_due($last, 6, (int) (new DateTime('2026-11-20 10:00:00', new DateTimeZone('UTC')))->getTimestamp()), 'six months on');
}

// A round of the 31st is due on a short month's last day, not on the 3rd of
// the month after it, and the day is the site's own.
function test_feedback_sends_period_from_a_month_end()
{
	$zone = date_default_timezone_get();
	date_default_timezone_set('Australia/Sydney');

	$at = function ($time) {
		return (int) strtotime($time);
	};

	pg_assert_false(pg_feedback_periodic_due($at('2027-01-31 09:05:00'), 1, $at('2027-02-28 09:04:00')), 'not yet');
	pg_assert_true(pg_feedback_periodic_due($at('2027-01-31 09:05:00'), 1, $at('2027-02-28 09:05:00')), 'February is not skipped');
	pg_assert_true(pg_feedback_periodic_due($at('2027-08-31 09:05:00'), 6, $at('2028-02-29 09:05:00')), 'six months, a leap year');
	pg_assert_true(pg_feedback_periodic_due($at('2027-11-30 09:05:00'), 3, $at('2028-02-29 09:05:00')), 'three months');
	pg_assert_false(pg_feedback_periodic_due($at('2027-03-01 09:05:00'), 1, $at('2027-03-31 12:00:00')), 'the 1st stays the 1st: 1 March 09:05 in Sydney is 28 February in UTC');
	pg_assert_true(pg_feedback_periodic_due($at('2027-03-01 09:05:00'), 1, $at('2027-04-01 09:05:00')), 'the 1st of the next month');

	date_default_timezone_set($zone);
}

function test_feedback_sends_mail_closed_event()
{
	$conversation = array('id' => 310, 'channel_id' => 22, 'message_id' => 90300, 'box_id' => 1, 'assignee_id' => 12, 'status' => 'waiting');

	pg_assert_same(
		array('conversation_id' => 310, 'channel_id' => 22, 'message_id' => 90300, 'box_id' => 1, 'assignee_id' => 12, 'closed_by' => 5),
		ws_mail_conversation_closed_event($conversation, array('status' => 'closed', 'closed_at' => 1), 5));
	pg_assert_same(0, ws_mail_conversation_closed_event($conversation, array('status' => 'closed', 'assignee_id' => 0), 5)['assignee_id'], 'let go while closing');
	pg_assert_same(null, ws_mail_conversation_closed_event(array('status' => 'closed') + $conversation, array('status' => 'closed'), 5), 'already closed');
	pg_assert_same(null, ws_mail_conversation_closed_event($conversation, array('assignee_id' => 5), 5), 'only given to somebody');
	pg_assert_same(null, ws_mail_conversation_closed_event($conversation, array('status' => 'open'), 5));
}

function test_feedback_sends_wiring()
{
	pg_assert_contains('pg_feedback_heard($event, (array) $data);', pg_test_function_source('pg_announce_listeners'), 'every announcement is heard');
	pg_assert_contains("pg_feedback_heard('form.submitted', \$form_submitted_event);", (string) file_get_contents(PG_FUNCTIONS_DIR . '/custom_form.php'), 'a visitor\'s form, queued without pg_announce()');
	pg_assert_contains("pg_announce('workspace.mail.closed', \$closed);", pg_test_function_source('ws_mail_conversation_set'));
	pg_assert_contains("pg_feedback_cancel_record('conversation'", pg_test_function_source('ws_mail_conversation_set'), 'opened again');
	pg_assert_contains("pg_feedback_cancel_record('order', \$order_id);", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/ecommerce.php'), 'a cancelled order');
	pg_assert_contains("pg_feedback_cancel_record('order', \$order_id);", pg_test_function_source('pg_review_order_refunded'), 'a refunded order');
	pg_assert_contains('pg_feedback_job_run(time());', (string) file_get_contents(PG_FUNCTIONS_DIR . '/job.php'), 'the general job runs the pass');

	foreach (array('booking.completed', 'ticket.checked_in') as $event) {
		pg_assert_true(in_array($event, pg_event_workspace_events(), true), $event . ' reaches flows');
		pg_assert_true(api_webhook_event_is_valid($event), $event . ' is in the catalogue');
		pg_assert_true(isset(ws_flow_event_outputs()[$event]), $event . ' gives its values to a flow');
	}

	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');
	pg_assert_true(isset(ws_webhook_events()['workspace.mail.closed']), 'workspace.mail.closed is in the catalogue');
	pg_assert_same(array('booking', 41), ws_events_record_of('booking.completed', array('id' => 41)));
	pg_assert_same(array('calendar_event', 3), ws_events_record_of('ticket.checked_in', array('id' => 9, 'calendar_event_id' => 3)));
}

// A row sent long after its due time (a WhatsApp survey waiting for its
// template) gets its link signed again at the send, so the link holds as
// long as the 30 days the reminder and the no-answer rule count from it.
function test_feedback_sends_link_signed_at_the_send()
{
	$source = pg_test_function_source('pg_feedback_send_due');
	$claim = strpos($source, 'SET status = " . PG_FEEDBACK_SENT');
	$sign = strpos($source, 'pg_feedback_set_due($row[\'id\'], (int) $now, pg_feedback_key());');
	pg_assert_true(($claim !== false) && ($sign !== false) && ($sign > $claim), 'signed again once claimed');
	pg_assert_contains("'due_at' => (int) \$now", $source, 'the sender signs at the send time');
}

// The reminder looks again at the person since the send: "Don't ask me
// again" on any of their surveys, a bounced or complained address, or a
// commercial survey's consent withdrawn holds it back.
function test_feedback_sends_reminder_looks_again()
{
	$source = pg_test_function_source('pg_feedback_job_run');
	$remind = strpos($source, 'call_user_func($sender, $row, $survey, true);');
	$consent = strpos($source, 'pg_feedback_consent_refusal($survey[\'purpose\'], $row[\'channel\']');
	$stopped = strpos($source, 'SELECT MAX(stopped) FROM feedback_responses WHERE person_hash');
	pg_assert_true(($remind !== false) && ($consent !== false) && ($consent < $remind), 'consent and bounce looked at before the reminder');
	pg_assert_true(($stopped !== false) && ($stopped < $remind), 'a stop on any of the person\'s surveys');
	pg_assert_contains('(reminded_at = 0) AND (stopped = 0)', $source, 'a stopped row never fills the reminder page');
}

// A course survey's row keeps no member id: the send finds the member by the
// row's address, or every course survey was cancelled as a record gone.
function test_feedback_sends_course_found_at_the_send()
{
	pg_assert_contains("'email' => \$row['recipient']", pg_test_function_source('pg_feedback_send_due'), 'the send hands over the address');
	pg_assert_same(array('user.user_email', 'a@example.com'), pg_feedback_course_member(array('email' => 'a@example.com', 'contact_id' => 0)), 'the member by the address');
}

// A round started and finished in one page writes back the same stored
// value; pg_config_text_claim() counts an unchanged value as not claimed, so
// every round after the first of a site with one page of contacts queued
// nothing. The round's own claim on last_periodic_at already holds it.
function test_feedback_sends_periodic_one_page_round()
{
	$source = pg_test_function_source('pg_feedback_periodic_run');
	pg_assert_contains("(\$next !== \$read) && !pg_config_text_claim('feedback_periodic', \$read, \$next)", $source, 'an unchanged place needs no claim');
}

// The reminder looks again at the record as the send did: a booking no
// longer done, an order cancelled, a conversation opened again
// or a void ticket holds it back. Before, the reminder still asked.
function test_feedback_sends_reminder_looks_at_the_record()
{
	$source = pg_test_function_source('pg_feedback_job_run');
	$remind = strpos($source, 'call_user_func($sender, $row, $survey, true);');
	$verdict = strpos($source, "pg_feedback_record_verdict(\$row['record_type'], ");
	pg_assert_true(($remind !== false) && ($verdict !== false) && ($verdict < $remind), 'the record looked at before the reminder');
	pg_assert_contains("!== 'send'", substr($source, (int) $verdict, (int) $remind - (int) $verdict), 'only a record that may still be asked');
}

// A check-in undone at the door cancels the ticket's survey still waiting:
// the guest was not there. Before, the survey went all the same.
function test_feedback_sends_check_in_undo_cancels()
{
	$page = (string) file_get_contents(PG_FUNCTIONS_DIR . '/event_check_in.php');
	$undo = strpos($page, '$undone = pg_check_in_undo(');
	$cancel = strpos($page, 'pg_check_in_survey_after_undo($ticket);');
	pg_assert_true(($undo !== false) && ($cancel !== false) && ($cancel > $undo), 'cancelled after the undo');
	pg_assert_contains('if ($undone && pg_check_in_undo_cancels_survey(', $page, 'only when the undo changed the ticket');

	$door = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/event_check_in.php');
	$after = substr($door, (int) strpos($door, 'function pg_check_in_survey_after_undo('), 1400);
	pg_assert_contains("pg_feedback_cancel_record('ticket', \$id);", $after, 'the waiting survey is cancelled there');
}

// A WhatsApp survey's reminder waits, as its send does, while its template
// cannot be sent. Before, the pass claimed the reminder, the send failed and
// the reminder was lost.
function test_feedback_sends_reminder_waits_for_the_template()
{
	$source = pg_test_function_source('pg_feedback_job_run');
	$start = strpos($source, '(reminded_at = 0) AND (stopped = 0)');
	pg_assert_true($start !== false);
	pg_assert_contains('pg_feedback_due_channel_sql($whatsapp_ready)', substr($source, (int) $start, 400), 'the reminder page reads the sendable channels');
}

// A course survey by SMS or WhatsApp: the member's number comes from their
// contact, and the send, whose row holds a number and the contact, finds the
// member by that contact. Before, the course read no number, so such a
// survey was never queued, and the send looked the number up as an address.
function test_feedback_sends_course_member_by_number()
{
	pg_assert_same(array('user.user_id', 5), pg_feedback_course_member(array('user_id' => 5, 'email' => 'a@example.com', 'contact_id' => 9)), 'the event names the member');
	pg_assert_same(array('user.user_email', 'a@example.com'), pg_feedback_course_member(array('email' => 'a@example.com', 'contact_id' => 9)), 'an e-mail row by its address');
	pg_assert_same(array('user.user_contact', 9), pg_feedback_course_member(array('email' => '905321234567', 'contact_id' => 9)), 'an SMS row by its contact');
	pg_assert_same(null, pg_feedback_course_member(array('email' => '905321234567', 'contact_id' => 0)), 'nobody to find');
	pg_assert_same(null, pg_feedback_course_member(array()), 'nothing given');
	pg_assert_contains('contacts.mobile_phone AS phone', pg_test_function_source('pg_feedback_record_facts'), 'the member\'s number is read');
}

// Two general job ticks side by side (a tick running past the next minute,
// a second cron entry) both read the same due rows: two rows of one person
// both passed the 30-day check before either was claimed, and the person
// got two surveys. The sends run under one lock of their own.
function test_feedback_sends_pass_locked()
{
	$source = pg_test_function_source('pg_feedback_job_run');
	$claim = strpos($source, 'pg_cron_claim(PG_FEEDBACK_SEND_LOCK');
	$due = strpos($source, 'SELECT * FROM feedback_responses');
	$release = strrpos($source, 'pg_cron_release(PG_FEEDBACK_SEND_LOCK)');
	$remind = strpos($source, 'call_user_func($sender, $row, $survey, true);');
	pg_assert_true(($claim !== false) && ($due !== false) && ($claim < $due), 'claimed before the due rows are read');
	pg_assert_true(($release !== false) && ($remind !== false) && ($release > $remind), 'given back after the reminders');
	pg_assert_contains("register_shutdown_function('pg_cron_release', PG_FEEDBACK_SEND_LOCK)", $source, 'given back when the run ends inside the pass');
}

function test_feedback_hours_text_follows_the_sites_clock()
{
	pg_assert_same('Sent between 09:00 and 20:00, site time.', pg_feedback_hours_text('twenty_four_hours'));
	pg_assert_same('Sent between 9:00 AM and 8:00 PM, site time.', pg_feedback_hours_text('twelve_hours'));
	pg_assert_contains('h(pg_feedback_hours_text())', (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_feedback_survey.php'), 'the form asks for it');
}
