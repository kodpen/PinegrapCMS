<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the plan and own-setting writes an assistant proposes
 * (includes/workspace/ai_plan_kinds.php): a plan item changed with what is
 * not named kept, its delete always asked, and the asker's own status and
 * quiet hours, proposed and written only in their own talk.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_plan_kinds.php');
require_once(__DIR__ . '/helpers/source_reader.php');

// A meeting of 10:00-11:30, as ws_ai_pk_record_of() gives it.
function workspace_ai_plan_kinds_test_item($over = array())
{
	return $over + array(
		'id' => 7, 'kind' => 'meeting', 'scope' => 'people', 'department_id' => 0, 'title' => 'Weekly', 'note' => 'Room 2', 'all_day' => 0,
		'__start_date' => '2026-12-22', '__end_date' => '2026-12-22', '__start_time' => '10:00', '__end_time' => '11:30', '__people' => array(3, 5),
	);
}

// What a change does not name stays, the people among it.
function test_ws_ai_pk_plan_data_keeps_the_rest()
{
	$data = ws_ai_pk_plan_data(workspace_ai_plan_kinds_test_item(), array('title' => 'Monthly'));

	pg_assert_same(array(7, 'meeting', array(3, 5), 'Monthly', 'Room 2'), array($data['id'], $data['kind'], $data['people'], $data['title'], $data['note']));
	pg_assert_same(array('2026-12-22', '10:00', '2026-12-22', '11:30'), array($data['start'], $data['start_time'], $data['end'], $data['end_time']));
	pg_assert_true(!array_key_exists('contact_id', $data) && !array_key_exists('meeting_url', $data), 'the customer and the call are not sent, so they are kept');
}

// What a change names of the people, the scope, the customer and the call is
// laid over the item; an empty call and a customer of 0 are sent, so they go.
function test_ws_ai_pk_plan_data_takes_who_it_is_for()
{
	$data = ws_ai_pk_plan_data(workspace_ai_plan_kinds_test_item(), array('scope' => 'department', 'department_id' => 4));
	pg_assert_same(array('department', 4, array(3, 5)), array($data['scope'], $data['department_id'], $data['people']));

	$data = ws_ai_pk_plan_data(workspace_ai_plan_kinds_test_item(), array('people' => array(8), 'meeting_url' => 'https://meet.example.com/a', 'contact_id' => 12));
	pg_assert_same(array('people', array(8), 'https://meet.example.com/a', 12), array($data['scope'], $data['people'], $data['meeting_url'], $data['contact_id']));

	$data = ws_ai_pk_plan_data(workspace_ai_plan_kinds_test_item(), array('meeting_url' => '', 'contact_id' => 0));
	pg_assert_same(array('', 0), array($data['meeting_url'], $data['contact_id']));
}

// What Undo puts back: everything the write moved, named or not, against what
// the item holds after it.
function test_ws_ai_pk_plan_kept()
{
	$fields = array(
		'title' => array('text', 255, 'Title', 'title'), 'kind' => array('enum', array('meeting', 'visit'), 'Kind', 'kind'),
		'scope' => array('enum', array('people', 'department', 'company'), 'For', 'scope'), 'department_id' => array('int', array(0, 99), 'Department', 'department_id'),
		'people' => array('ids', 'person', 'People', '__people'), 'contact_id' => array('int', array(0, 99), 'Customer', 'contact_id'),
	);
	$before = array('title' => 'Weekly', 'kind' => 'visit', 'scope' => 'people', 'department_id' => 0, '__people' => array(3, 5), 'contact_id' => 12);

	$kept = ws_ai_pk_plan_kept($fields, array(array('name' => 'scope', 'from' => 'people', 'to' => 'company')), $before, array('scope' => 'company', '__people' => array()) + $before);
	pg_assert_same(array(array('name' => 'scope', 'from' => 'people', 'to' => 'company'), array('name' => 'people', 'from' => array(3, 5), 'to' => array())), $kept, 'the people the company scope took away');

	$kept = ws_ai_pk_plan_kept($fields, array(array('name' => 'kind', 'from' => 'visit', 'to' => 'meeting')), $before, array('kind' => 'meeting', 'contact_id' => 0) + $before);
	pg_assert_same(array('name' => 'contact_id', 'from' => 12, 'to' => 0), $kept[1], 'the customer a meeting does not have');

	$kept = ws_ai_pk_plan_kept($fields, array(array('name' => 'title', 'from' => 'Weekly', 'to' => 'Monthly')), $before, array('title' => 'Monthly') + $before);
	pg_assert_same(array(array('name' => 'title', 'from' => 'Weekly', 'to' => 'Monthly')), $kept, 'nothing else moved, nothing else kept');

	$kept = ws_ai_pk_plan_kept($fields, array(array('name' => 'people', 'from' => null, 'to' => array(5, 3))), null, $before);
	pg_assert_same(array(array('name' => 'people', 'from' => null, 'to' => array(3, 5))), $kept, 'a new item: what it names as it was written');
}

// An item that had nobody by name goes back by its scope alone: the people
// field takes no empty list.
function test_ws_ai_pk_undo_leaves_an_empty_list_out()
{
	$types = array('plan_item' => array('actions' => array('create', 'update', 'delete'), 'fields' => array(
		'scope' => array('enum', array('people', 'company'), 'For', 'scope'), 'people' => array('ids', 'person', 'People', '__people'),
	)));
	$row = array('record_type' => 'plan_item', 'action' => 'update', 'record_id' => 7, 'fields' => json_encode(array(
		array('name' => 'scope', 'from' => 'company', 'to' => 'people'), array('name' => 'people', 'from' => array(), 'to' => array(3)),
	)));

	pg_assert_same(array(array('name' => 'scope', 'from' => 'people', 'to' => 'company')), ws_agent_undo_reverse($row, $types)['fields']);
}

// The card's words: the scope as the drawer has it, a customer never by name
// or number here (the reader's own card names them), nothing as empty.
function test_ws_ai_pk_show()
{
	pg_assert_same(lang('The whole company'), ws_change_show('plan_item', 'scope', 'company'));
	pg_assert_same(lang('A department'), ws_change_show('plan_item', 'scope', 'department'));
	pg_assert_same(lang('A customer'), ws_change_show('plan_item', 'contact_id', 12));
	pg_assert_same(lang('(empty)'), ws_change_show('plan_item', 'contact_id', 0));
	pg_assert_same(lang('(empty)'), ws_change_show('plan_item', 'department_id', 0));
	pg_assert_same(null, ws_ai_pk_show('order', 'contact_id', 12), 'no other kind');

	pg_assert_same('<#contact:12>', ws_change_point_tag('plan_item', 'contact_id', 12), 'the tag each reader resolves for themselves');
	pg_assert_same('', ws_change_point_tag('plan_item', 'contact_id', 0));

	$refs = array('contact:12' => array('known' => false, 'label' => ''));
	pg_assert_same(null, ws_change_point_show(array('id' => 3), 'contact', 12, $refs), 'a reader who may not open the contact');
	$refs = array('contact:12' => array('known' => true, 'label' => 'Ada Lovelace', 'url' => '', 'type' => 'contact', 'id' => 12, 'icon' => 'bi-person', 'meta' => '', 'status' => ''));
	pg_assert_same('Ada Lovelace', ws_change_point_show(array('id' => 3), 'contact', 12, $refs)['to'], 'and one who may');
}

// A start moved alone keeps the item's length.
function test_ws_ai_pk_plan_data_moves()
{
	$when = function ($values, $over = array()) {
		$data = ws_ai_pk_plan_data(workspace_ai_plan_kinds_test_item($over), $values);

		return isset($data['error']) ? $data['error'] : trim($data['start'] . ' ' . $data['start_time']) . ' - ' . trim($data['end'] . ' ' . $data['end_time']);
	};
	$whole = array('kind' => 'other', 'all_day' => 1, '__end_date' => '2026-12-23', '__start_time' => '', '__end_time' => '');

	pg_assert_same('2026-12-22 15:00 - 2026-12-22 16:30', $when(array('start_time' => '15:00')), 'an hour and a half later on');
	pg_assert_same('2026-12-22 23:00 - 2026-12-23 00:30', $when(array('start_time' => '23:00')), 'over midnight');
	pg_assert_same('2026-12-22 09:00 - 2026-12-22 12:00', $when(array('start_time' => '9:00', 'end_time' => '12:00')), 'both given');
	pg_assert_same('2026-12-30 10:00 - 2026-12-30 11:30', $when(array('start_date' => '2026-12-30')), 'another day, the same hours');
	pg_assert_same('2026-12-22 10:00 - 2026-12-24 11:30', $when(array('end_date' => '2026-12-24')), 'a later end');
	pg_assert_same('2026-12-30 - 2026-12-31', $when(array('start_date' => '2026-12-30'), $whole), 'two whole days stay two');
	pg_assert_same('2026-12-22 14:00 - 2026-12-22 15:00', $when(array('start_time' => '14:00'), array('__end_date' => '2026-12-22') + $whole), 'a whole-day item given a time takes an hour');
	pg_assert_same('2026-12-22 - 2026-12-22', $when(array('all_day' => true)), 'made a whole day');
	pg_assert_same('2026-12-22 - 2026-12-22', $when(array('kind' => 'leave')), 'leave is whole days');
	pg_assert_same('whole_day', $when(array('kind' => 'leave', 'start_time' => '09:00')), 'and takes no time');
	pg_assert_same('whole_day', $when(array('all_day' => true, 'end_time' => '09:00')), 'nor does a whole day');
	pg_assert_same('end_time', $when(array('end_time' => '25:00')), 'a time that is none');
}

// The kind is proposed for a change and a delete, which is asked every time.
function test_ws_ai_pk_plan_item_kind()
{
	$types = ws_ai_wk_kinds();

	pg_assert_same(array('create', 'update', 'delete'), $types['plan_item']['actions']);
	pg_assert_true(ws_talk_leave_may('plan_item', 'update', array('title', 'start_date', 'start_time'), $types), 'a change may go at once under a leave');
	pg_assert_true(!ws_talk_leave_may('plan_item', 'delete', array(), $types), 'a delete is asked');

	// An item somebody else made is refused before anything is read.
	$other = array('created_by' => 9) + workspace_ai_plan_kinds_test_item();
	$viewer = array('id' => 3, 'member' => true, 'settings' => false);
	pg_assert_true(ws_ai_pk_check($viewer, 'plan_item', 'delete', $other, array()) !== '', 'not theirs to delete');
	pg_assert_same('', ws_ai_pk_check($viewer, 'plan_item', 'delete', array('created_by' => 3) + $other, array()), 'their own');
	pg_assert_true(ws_ai_pk_check(array('member' => false) + $viewer, 'plan_item', 'delete', array('created_by' => 3) + $other, array()) !== '', 'nobody outside the team');

	$write = pg_test_function_source('ws_ai_pk_plan_write');
	pg_assert_true(strpos($write, 'ws_ai_pk_check(') < strpos($write, 'ws_event_delete('), 'checked before it is written');
	pg_assert_contains('ws_event_save($viewer', $write, 'the function the route calls');
}

// The items a read gave are known to propose_change, and nothing else is.
function test_ws_ai_pk_seen()
{
	$state = array();
	ws_ai_pk_seen($state, array('kind' => 'plan_items', 'read' => array('data' => array(array('id' => 4), array('id' => 6)))));
	ws_ai_pk_seen($state, array('kind' => 'plan_items', 'read' => array('id' => 9)));
	ws_ai_pk_seen($state, array('kind' => 'memory', 'read' => array('id' => 11)));
	$answer = array('error' => 'no');
	pg_assert_same($answer, ws_ai_pk_seen($state, $answer), 'a refusal goes back as it was');
	pg_assert_same(array('plan_item:4', 'plan_item:6', 'plan_item:9'), $state['seen']);
}

function test_ws_ai_pk_status_request()
{
	pg_assert_same(array('kind' => ''), ws_ai_pk_status_request(array('kind' => 'clear', 'note' => 'x')), 'clear sends no kind');
	pg_assert_same(array('kind' => 'busy', 'note' => '', 'end' => ''), ws_ai_pk_status_request(array('kind' => 'busy')), 'the kind\'s own end');
	pg_assert_same(array('kind' => 'out', 'note' => 'Back soon', 'end' => '4h'), ws_ai_pk_status_request(array('kind' => 'out', 'note' => 'Back soon', 'end' => '4h')));

	$request = ws_ai_pk_status_request(array('kind' => 'busy', 'end' => '1h', 'until' => '2026-12-22 18:00:00'));
	pg_assert_same('at', $request['end'], 'a chosen time stands instead of an end');

	$read = pg_person_status_input($request, strtotime('2026-12-22 10:00 UTC'), 'UTC');
	pg_assert_same(strtotime('2026-12-22 18:00 UTC'), $read['value']['until'], 'and is read by the status rule');
}

function test_ws_ai_pk_quiet_request()
{
	pg_assert_same(array('start' => '22:00', 'end' => '07:00', 'off_days' => 0), ws_ai_pk_quiet_request(array('hours' => '22:00-7:00')));
	pg_assert_same(1, ws_ai_pk_quiet_request(array('hours' => '22:00 – 07:00'), array('off_days' => 1))['off_days'], 'the days off stay as they are');
	pg_assert_same(0, ws_ai_pk_quiet_request(array('hours' => '22:00-07:00', 'off_days' => false), array('off_days' => 1))['off_days'], 'unless named');
	pg_assert_same(array('start' => '', 'end' => '', 'off_days' => 0), ws_ai_pk_quiet_request(array('hours' => 'off')), 'off clears them');

	foreach (array('', '22:00', '24:00-07:00', '22:00-22:00', 'at night') as $hours) {
		pg_assert_same(null, ws_ai_pk_quiet_request(array('hours' => $hours)), $hours . ' is no range');
	}
}

// The own kinds are for the asker's own talk alone.
function test_ws_ai_pk_own_talk_only()
{
	$talk = array('id' => 8, 'kind' => 'assistant', 'created_by' => 3);

	pg_assert_true(ws_ai_pk_own_talk($talk, 3), 'their own talk');
	pg_assert_true(!ws_ai_pk_own_talk($talk, 4), 'somebody else\'s');
	pg_assert_true(!ws_ai_pk_own_talk(array('kind' => 'channel') + $talk, 3), 'a channel');
	pg_assert_true(!ws_ai_pk_own_talk(null, 3), 'no channel');

	foreach (ws_ai_pk_own_kinds() as $kind) {
		pg_assert_contains('own talk', ws_ai_pk_place_refusal(array('requested_by' => 3, 'channel_id' => 8, 'task_id' => 5), $kind), $kind . ': not on a task, and it says where');
		pg_assert_contains('own talk', ws_ai_pk_place_refusal(array('requested_by' => 3, 'channel_id' => 8, 'assist_job_id' => 5), $kind), $kind . ': not in a flow job');

		// With no card of a talk in hand (a flow, a record drawer), nothing is written.
		$done = call_user_func('ws_change_write_' . $kind, array('id' => 3, 'member' => true), 'create', null, array('kind' => 'busy', 'hours' => '22:00-07:00'));
		pg_assert_same(false, $done['ok'], $kind . ': written only from a card of the talk');

		pg_assert_same(0, ws_proposal_closed_change(array(array('type' => $kind)), array($kind => array('tag' => ''))), $kind . ': no application proposes it');
		pg_assert_true(in_array($kind, ws_scheduled_change_skipped(), true), $kind . ': no flow sets it');
		pg_assert_same('may', ws_talk_leave_kinds()[$kind], $kind . ' is classed for a leave');
		pg_assert_contains('workspace:write', ws_ai_wk_scope_refusal($kind, '', '', array('workspace:read')), $kind . ': the missing permission is named');
	}

	pg_assert_same('', ws_ai_pk_place_refusal(array('task_id' => 5), 'plan_item'), 'a plan item is proposed anywhere');
	pg_assert_contains('ws_ai_pk_place_refusal($row, $type)', pg_test_function_source('ws_ai_propose_change'), 'asked when it is proposed');
}
