<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for leaving a flow (includes/workspace/flow_leave.php): the leave
 * rules as the graph keeps and checks them, the events offered, what an
 * event names (its record and that record's contact), which rule of a run
 * an event matches, what a box of a run that left says, which event that
 * came before a queued run was written takes it out, and, read from the
 * source, that the events' run wakes the hook and a left run is its own
 * state.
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

// Each rule is one event, kept once, in the order written; junk dropped.
function test_workspace_flow_leave_normalize()
{
	pg_assert_same(array(), ws_flow_leave_normalize(null));
	pg_assert_same(array(), ws_flow_leave_normalize('order.created'));
	pg_assert_same(
		array(array('event' => 'order.created'), array('event' => 'contact_group.joined')),
		ws_flow_leave_normalize(array(array('event' => ' order.created '), 'x', array('event' => ''), array('event' => 'contact_group.joined'), array('event' => 'order.created'), array('event' => 'bad event!')))
	);
}

// The graph keeps the rules; an empty graph has none; more than the limit
// is a problem a draft may hold.
function test_workspace_flow_leave_in_the_graph()
{
	pg_assert_same(array(), ws_flow_graph_empty()['leave']);
	pg_assert_same(array(array('event' => 'order.created')), ws_flow_graph_normalize(array('leave' => array(array('event' => 'order.created'))))['leave']);

	$many = array();

	for ($i = 0; $i <= WS_FLOW_MAX_LEAVE; $i++) {
		$many[] = array('event' => 'event.n' . $i);
	}

	$codes = array_column(ws_flow_graph_check(array('nodes' => array(), 'leave' => $many)), 'code');

	pg_assert_true(in_array('too_many', $codes, true));
	pg_assert_same(10, WS_FLOW_MAX_LEAVE);
}

// Offered: the catalogue's events about a person or a record; never one
// about nothing or a channel, one kept only on demand, or the workspace's own.
function test_workspace_flow_leave_offered()
{
	$catalog = array(
		'order.created'           => array('record' => 'order'),
		'contact_group.joined'    => array('record' => 'contact'),
		'campaign.sent'           => array('record' => ''),
		'workspace.mail.received' => array('record' => 'channel'),
		'inventory.changed'       => array('record' => 'product'),
		'workspace.task.completed' => array('record' => 'task'),
	);

	pg_assert_same(array('order.created', 'contact_group.joined'), ws_flow_leave_offered($catalog, array('inventory.changed'), array('workspace.task.completed')));
}

// An event names its record and, for a record with a person, that
// person's contact first; a contact's event names the contact once.
function test_workspace_flow_leave_subjects()
{
	$contact_of = function ($type, $id) {
		return (($type === 'order') && ($id === 7)) ? 40 : 0;
	};

	pg_assert_same(array(array('contact', 40), array('order', 7)), ws_flow_leave_subjects('order.created', array('id' => 7), $contact_of));
	pg_assert_same(array(array('order', 8)), ws_flow_leave_subjects('order.created', array('id' => 8), $contact_of));
	pg_assert_same(array(array('contact', 12)), ws_flow_leave_subjects('contact_group.joined', array('id' => 12), $contact_of));
	pg_assert_same(array(), ws_flow_leave_subjects('order.created', array(), $contact_of));
	pg_assert_same(array(), ws_flow_leave_subjects('campaign.sent', array('id' => 3), $contact_of));
}

// The run of a contact who orders: its rule matches by the event's name,
// the first such rule; an event no rule names leaves it as it is.
function test_workspace_flow_leave_rule_match()
{
	$leave = array(array('event' => 'contact_group.joined'), array('event' => 'order.created'));

	pg_assert_same(1, ws_flow_leave_rule($leave, 'order.created', array('id' => 7)));
	pg_assert_same(0, ws_flow_leave_rule($leave, 'contact_group.joined', array('id' => 3)));
	pg_assert_same(-1, ws_flow_leave_rule($leave, 'order.shipped', array('id' => 7)));
	pg_assert_same(-1, ws_flow_leave_rule(array(), 'order.created', array('id' => 7)));
	pg_assert_same(-1, ws_flow_leave_rule(null, 'order.created', array('id' => 7)));
}

// An event a flow's own box caused (it carries a chain depth) ends no run,
// so a run never ends itself through what it does.
function test_workspace_flow_leave_not_by_a_box()
{
	$leave = array(array('event' => 'customer.updated'));

	pg_assert_same(-1, ws_flow_leave_rule($leave, 'customer.updated', array('id' => 3, '_depth' => 1)));
	pg_assert_same(0, ws_flow_leave_rule($leave, 'customer.updated', array('id' => 3, '_depth' => 0)));
}

// A run's subject at its start: the first thing the event names.
function test_workspace_flow_leave_run_subject()
{
	$contact_of = function ($type, $id) {
		return ($type === 'form') ? 9 : 0;
	};

	pg_assert_same(array('contact', 9), ws_flow_leave_run_subject('form.submitted', array('id' => 4), $contact_of));
	pg_assert_same(array('', 0), ws_flow_leave_run_subject('campaign.sent', array(), $contact_of));
	pg_assert_same(array('', 0), ws_flow_leave_run_subject('', array('id' => 4), $contact_of));
}

// An open box of a run that left says which rule ended it; a task stays,
// an approval request stays open.
function test_workspace_flow_leave_box_result()
{
	pg_assert_true(strpos(ws_flow_leave_result('', 'An order is placed'), 'An order is placed') !== false);
	pg_assert_true(strpos(ws_flow_leave_result('task:5', 'An order is placed'), 'task') !== false);
	pg_assert_true(strpos(ws_flow_leave_result('approval:5', 'An order is placed'), 'approval') !== false);
}

// Left is a run state of its own, swept as the other ended ones, kept off
// a converted action's failure; the events' run calls the hook.
function test_workspace_flow_leave_wired()
{
	pg_assert_true(isset(ws_flow_run_statuses()['left']));
	pg_assert_same('skipped', ws_flow_anchor_run_status('left'));

	$runs = file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/flow_runs.php');
	$watch = file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/watch.php');

	pg_assert_true(strpos($runs, "status IN ('done', 'failed', 'cancelled', 'left')") !== false);
	pg_assert_true(strpos($watch, 'ws_flow_leave((string) $row[\'event\'], $payload)') !== false);
}

// A run that leaves ends its assistants' jobs at once, as a cancelled run
// does, so a later run of the box is not turned away by a job still open.
function test_workspace_flow_leave_ends_assistant_jobs()
{
	require_once(__DIR__ . '/helpers/source_reader.php');

	$source = pg_test_function_source('ws_flow_run_leave');

	pg_assert_true(strpos($source, 'ws_assist_jobs_end_with_run((int) $run[\'id\'])') !== false, 'the left run\'s jobs end with it');
	pg_assert_true(strpos($source, 'ws_assist_jobs_end_with_run') > strpos($source, 'ws_flow_anchor_run_ended'), 'only after this request took the run');
}

// The number of the event that started a run, read from the start's mark.
function test_workspace_flow_leave_start_event_id()
{
	pg_assert_same(41, ws_flow_leave_start_event_id(array('id' => 7, '_event' => '41-1764500000')));
	pg_assert_same(0, ws_flow_leave_start_event_id(array('id' => 7)));
	pg_assert_same(0, ws_flow_leave_start_event_id(array('_event' => 'x-1')));
	pg_assert_same(0, ws_flow_leave_start_event_id(array('_event' => array(41))));
}

// The first event after the start that a rule names for the run's subject:
// the same contact or the same record, by the match of an ordinary leave.
function test_workspace_flow_leave_missed_event()
{
	$contact_of = function ($type, $id) {
		return (($type === 'order') && ($id === 7)) ? 40 : 0;
	};
	$leave = array(array('event' => 'order.created'), array('event' => 'order.shipped'));
	$row = function ($event, $payload) {
		return array('event' => $event, 'payload' => json_encode($payload));
	};

	pg_assert_same('order.created', ws_flow_leave_missed_event($leave, array('contact', 40), array($row('order.created', array('id' => 7))), $contact_of), 'the contact of the order');
	pg_assert_same('order.shipped', ws_flow_leave_missed_event($leave, array('order', 8), array($row('order.shipped', array('id' => 8))), $contact_of), 'the same record');
	pg_assert_same('order.shipped', ws_flow_leave_missed_event($leave, array('order', 7), array($row('order.shipped', array('id' => 7))), $contact_of), 'the record, though it has a contact by now');
	pg_assert_same('', ws_flow_leave_missed_event($leave, array('contact', 41), array($row('order.created', array('id' => 7))), $contact_of), 'another customer');
	pg_assert_same('', ws_flow_leave_missed_event($leave, array('order', 9), array($row('order.shipped', array('id' => 8))), $contact_of), 'another record');
	pg_assert_same('', ws_flow_leave_missed_event($leave, array('contact', 40), array($row('order.paid', array('id' => 7))), $contact_of), 'no rule names it');
	pg_assert_same('', ws_flow_leave_missed_event($leave, array('contact', 40), array($row('order.created', array('id' => 7, '_depth' => 1))), $contact_of), 'a box caused it');
	pg_assert_same('', ws_flow_leave_missed_event($leave, array('', 0), array($row('order.created', array('id' => 7))), $contact_of), 'a run about nothing');
	pg_assert_same('', ws_flow_leave_missed_event($leave, array('contact', 40), array(array('event' => 'order.created', 'payload' => 'broken')), $contact_of));
	pg_assert_same('order.shipped', ws_flow_leave_missed_event($leave, array('contact', 40), array($row('order.created', array('id' => 8)), $row('order.shipped', array('id' => 7)), $row('order.created', array('id' => 7))), $contact_of), 'the first that matches');
}

// Asked once the run is written and before any box of it can be claimed;
// only the events after the start's own, of the kinds the rules name.
function test_workspace_flow_leave_before_start_wired()
{
	require_once(__DIR__ . '/helpers/source_reader.php');

	$start = pg_test_function_source('ws_flow_anchor_start');
	$asked = strpos($start, 'ws_flow_leave_before_start(');

	pg_assert_true($asked !== false);
	pg_assert_true($asked > strpos($start, 'INSERT INTO ws_flow_runs'), 'the run is written, so an event taken from now on finds it');
	pg_assert_true($asked < strpos($start, 'ws_flow_run_refresh('), 'and none of its boxes is ready');

	$source = pg_test_function_source('ws_flow_leave_before_start');

	pg_assert_contains('WHERE id > \'" . (int) $event_id . "\' AND event IN (', $source);
	pg_assert_contains('LIMIT " . WS_FLOW_LEAVE_MISSED', $source);
	pg_assert_true(strpos($source, 'return false;') < strpos($source, 'db_items('), 'a flow without rules reads nothing');
	pg_assert_contains('ws_flow_run_leave(', $source);
}

// A booking keeps no contact id: its person is found by its address, account
// or phone, one event alone and several at once.
function test_workspace_flow_leave_booking_person()
{
	foreach (array('ws_flow_leave_contact_of', 'ws_flow_leave_contacts_of') as $name) {
		pg_assert_contains('ws_flow_leave_booking_contacts(', pg_test_function_source($name), $name);
	}

	pg_assert_contains('pg_contact_bookings_contact_ids(', pg_test_function_source('ws_flow_leave_booking_contacts'));
}

// A run about a booking still open follows that booking alone when one is
// confirmed, moved, cancelled or done; a new booking, and any event once the
// run's own booking is over, counts for the person.
function test_workspace_flow_leave_other_booking()
{
	$context = function ($event, $id) {
		return array('event' => $event, 'event_payload' => array('id' => $id));
	};

	pg_assert_same(true, ws_flow_leave_other_booking($context('booking.confirmed', 5), 'booking.cancelled', array('id' => 6)), 'another visit is cancelled');
	pg_assert_same(false, ws_flow_leave_other_booking($context('booking.confirmed', 5), 'booking.cancelled', array('id' => 5)), 'its own is cancelled');
	pg_assert_same(true, ws_flow_leave_other_booking($context('booking.created', 5), 'booking.confirmed', array('id' => 6)), 'another request is confirmed');
	pg_assert_same(false, ws_flow_leave_other_booking($context('booking.confirmed', 5), 'booking.created', array('id' => 6)), 'a new booking');
	pg_assert_same(false, ws_flow_leave_other_booking($context('booking.completed', 5), 'booking.completed', array('id' => 6)), 'the next visit is done');
	pg_assert_same(false, ws_flow_leave_other_booking($context('booking.cancelled', 5), 'booking.confirmed', array('id' => 6)), 'booked again after a cancel');
	pg_assert_same(false, ws_flow_leave_other_booking($context('order.created', 5), 'booking.cancelled', array('id' => 6)), 'a run an order started');
	pg_assert_same(false, ws_flow_leave_other_booking(array(), 'booking.cancelled', array('id' => 6)), 'a run started by hand');

	pg_assert_contains('ws_flow_leave_other_booking(', pg_test_function_source('ws_flow_leave'));

	$row = array('event' => 'booking.cancelled', 'payload' => json_encode(array('id' => 6)));
	$contact_of = function () {
		return 40;
	};

	pg_assert_same('', ws_flow_leave_missed_event(array(array('event' => 'booking.cancelled')), array('contact', 40), array($row), $contact_of, $context('booking.confirmed', 5)));
	pg_assert_same('booking.cancelled', ws_flow_leave_missed_event(array(array('event' => 'booking.cancelled')), array('contact', 40), array($row), $contact_of, $context('booking.completed', 5)));
}
