<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for work given out, or changed, as one bulk card
 * (includes/workspace/bulk_work.php): its rows as they are sent, the counts
 * in words, a row decided alone or taken out, what each row came to, and
 * what an Undo puts back.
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

require_once(PG_FUNCTIONS_DIR . '/includes/api/router.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/schema.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');

// A card of three rows, as it is kept.
function pg_test_bulk_work_spec($action = 'create', $rows = 3)
{
	$spec = array('type' => 'task', 'action' => $action, 'rows' => array());

	for ($key = 1; $key <= $rows; $key++) {
		$spec['rows'][$key] = array('id' => ($action === 'create') ? 0 : $key, 'fields' => array(array('name' => 'title', 'from' => null, 'to' => 'Row ' . $key)));
	}

	return $spec;
}

function test_ws_bulk_work_is_a_bulk_kind()
{
	foreach (ws_bulk_work_types() as $type) {
		pg_assert_true(in_array($type, ws_bulk_types(), true), $type . ' is changed in bulk');
		pg_assert_true(in_array($type, ws_bulk_create_types(), true), $type . ' is made in bulk');
	}

	pg_assert_false(ws_bulk_work_is(array('type' => 'product')));
	pg_assert_true(ws_bulk_work_row_is(array('record_type' => 'task', 'action' => 'bulk')));
	pg_assert_false(ws_bulk_work_row_is(array('record_type' => 'task', 'action' => 'create')), 'a card of its own');
}

function test_ws_bulk_work_new_rows()
{
	$sent = ws_bulk_work_new(array('id' => 7), 'task', array(
		array('title' => 'Mine'),
		array('title' => 'For Lucas', 'assignees' => array(9)),
		array('title' => 'For nobody', 'assignees' => array()),
		array('title' => 'The team\'s', 'department_id' => 'Design'),
	));

	pg_assert_same('', $sent['error']);
	pg_assert_same(array(7), $sent['rows'][0]['fields']['assignees'], 'one that names nobody is the asker\'s own');
	pg_assert_same(array(9), $sent['rows'][1]['fields']['assignees']);
	pg_assert_same(array(), $sent['rows'][2]['fields']['assignees'], 'said to be nobody\'s');
	pg_assert_false(isset($sent['rows'][3]['fields']['assignees']), 'a department\'s names no person');
	pg_assert_false(isset(ws_bulk_work_new(array('id' => 7), 'plan_item', array(array('title' => 'x')))['rows'][0]['fields']['assignees']), 'a plan item has none');

	$twice = ws_bulk_work_new(array('id' => 7), 'task', array(array('title' => 'a', 'priority' => 'low'), array('priority' => 'low', 'title' => 'a')));
	pg_assert_contains('rows[1]', $twice['error'], 'the same row twice, whatever the order of its fields');
	pg_assert_contains('rows[0]', $twice['error']);
	pg_assert_same('', ws_bulk_work_new(array('id' => 7), 'task', array(array('title' => 'a', 'assignees' => array(1)), array('title' => 'a', 'assignees' => array(2))))['error'], 'one title for two people is two tasks');
	pg_assert_true(ws_bulk_work_new(array('id' => 7), 'task', array())['error'] !== '');
	pg_assert_true(ws_bulk_work_new(array('id' => 7), 'task', array('title' => 'a'))['error'] !== '', 'one object is no list');
	pg_assert_contains((string) WS_BULK_CREATE_MAX, ws_bulk_work_new(array('id' => 7), 'task', array_fill(0, WS_BULK_CREATE_MAX + 1, array('title' => 'a')))['error']);
}

// What is written wrong never widens what is changed.
function test_ws_bulk_work_changes_are_refused_when_unclear()
{
	$asker = array('id' => 7);

	foreach (array(
		'no records named'         => array('field' => 'status', 'value' => 'done'),
		'every task'               => array('scope' => 'all', 'field' => 'status', 'value' => 'done'),
		'ids and a filter'         => array('ids' => '1,2', 'filter' => array('person' => 3), 'field' => 'status', 'value' => 'done'),
		'a filter it does not know' => array('filter' => array('who' => 3), 'field' => 'status', 'value' => 'done'),
		'a filter with no value'   => array('filter' => array('person' => ''), 'field' => 'status', 'value' => 'done'),
		'person 0'                 => array('filter' => array('person' => 0), 'field' => 'status', 'value' => 'done'),
		'a status nobody knows'    => array('filter' => array('status' => 'soon'), 'field' => 'priority', 'value' => 'low'),
		'an operation'             => array('ids' => '1', 'operation' => 'percent', 'field' => 'status', 'value' => '5'),
		'nothing to set'           => array('ids' => '1'),
		'a hand-over to nobody'    => array('ids' => '1', 'operation' => 'hand_over', 'from' => 3),
		'a hand-over from nobody'  => array('ids' => '1', 'operation' => 'hand_over', 'value' => 3),
		'no values'                => array('operation' => 'values', 'field' => 'due_date'),
	) as $what => $bulk) {
		$out = ws_bulk_work_changes($asker, 'task', $bulk);
		pg_assert_true($out['error'] !== '', $what);
		pg_assert_same(array(), $out['rows'], $what);
	}

	pg_assert_true(ws_bulk_work_changes($asker, 'plan_item', array('filter' => array('person' => 3), 'field' => 'title', 'value' => 'x'))['error'] !== '', 'plan items go by ids');
}

function test_ws_bulk_work_changes_by_ids_and_values()
{
	$set = ws_bulk_work_changes(array('id' => 7), 'task', array('ids' => '4, 5,4', 'fields' => '{"due_date":"2027-01-05","priority":"low"}'));
	pg_assert_same(array(4, 5), array_column($set['rows'], 'id'), 'each once');
	pg_assert_same(array('due_date' => '2027-01-05', 'priority' => 'low'), $set['rows'][1]['fields']);

	$own = ws_bulk_work_changes(array('id' => 7), 'task', array('operation' => 'values', 'values' => '{"4":{"due_date":"2027-01-05"},"5":{"assignees":[9]}}'));
	pg_assert_same(array('assignees' => array(9)), $own['rows'][1]['fields'], 'a value of its own each');
	pg_assert_same(array('due_date' => '2027-01-06'), ws_bulk_work_changes(array('id' => 7), 'plan_item', array('operation' => 'values', 'field' => 'due_date', 'values' => array(4 => '2027-01-06')))['rows'][0]['fields']);
}

function test_ws_bulk_work_counts_one_and_many()
{
	pg_assert_same('Open 1 task', ws_bulk_work_count('task:create', 1));
	pg_assert_same('Open 6 tasks', ws_bulk_work_count('task:create', 6));
	pg_assert_same('1 item was added to the plan.', ws_bulk_work_count('plan_item:create:done', 1));

	foreach (ws_bulk_work_types() as $type) {
		foreach (array('create', 'update') as $action) {
			foreach (array('', ':ask', ':done', ':undone') as $part) {
				pg_assert_true(ws_bulk_work_count($type . ':' . $action . $part, 2) !== '', $type . ':' . $action . $part);
			}
		}
	}
}

function test_ws_bulk_work_when_in_the_sites_order()
{
	pg_assert_same('', ws_bulk_work_when('task', array()), 'no day');
	pg_assert_same(pg_short_time_text(mktime(12, 0, 0, 12, 28, 2026), 'date'), ws_bulk_work_when('task', array('due_date' => '2026-12-28')));
	pg_assert_same(pg_short_time_text(mktime(14, 0, 0, 12, 28, 2026)), ws_bulk_work_when('task', array('due_date' => '2026-12-28', 'due_time' => '14:00')));

	$plan = array('start_date' => '2026-12-28', 'start_time' => '14:00', 'end_time' => '15:30');
	pg_assert_same(pg_short_time_text(mktime(14, 0, 0, 12, 28, 2026)) . ' – ' . pg_short_time_text(mktime(15, 30, 0, 12, 28, 2026), 'time'), ws_bulk_work_when('plan_item', $plan));
	pg_assert_same(pg_short_time_text(mktime(12, 0, 0, 12, 28, 2026), 'date'), ws_bulk_work_when('plan_item', $plan + array('all_day' => true)), 'a whole day has no hour');
	pg_assert_same(pg_short_time_text(mktime(12, 0, 0, 12, 28, 2026), 'date') . ' – ' . pg_short_time_text(mktime(12, 0, 0, 12, 30, 2026), 'date'),
		ws_bulk_work_when('plan_item', array('start_date' => '2026-12-28', 'end_date' => '2026-12-30')));
}

function test_ws_bulk_work_rows_decided_and_waiting()
{
	$spec = pg_test_bulk_work_spec();
	$state = array('rows' => array(2 => array('done', '')));

	pg_assert_same(array(1, 3), ws_bulk_work_open($spec, $state));
	pg_assert_same(array('done' => 1, 'skipped' => 0, 'failed' => 0), ws_bulk_work_tally($state));

	$left = ws_bulk_work_without($spec, $state + array('sample' => array(array('row' => 1), array('row' => 2), array('row' => 3), array('row' => 0))), 3);
	pg_assert_same(array(1, 2), array_keys($left['spec']['rows']));
	pg_assert_same(array(1, 2, 0), array_column($left['state']['sample'], 'row'), 'a refused row stays named');
	pg_assert_same(null, ws_bulk_work_without($left['spec'], $left['state'], 1), 'the last that waits is dismissed, not taken out');
	pg_assert_same(null, ws_bulk_work_without($spec, $state, 2), 'a row that was applied stays');

	$state['rows'] += array(1 => array('lost', 'x'), 3 => array('left', ''));
	pg_assert_same(array(), ws_bulk_work_open($spec, $state), 'a row the work stopped at is never written again');
	pg_assert_same('1 task was opened. 1 was left out. 1 could not be written.', ws_bulk_work_said($spec, $state));
	pg_assert_same('1 task was taken away.', ws_bulk_work_said($spec, $state + array('undone' => array('done' => 1, 'left' => 0))));
}

function test_ws_bulk_work_buttons()
{
	$bulk = array('open' => 2, 'said' => '', 'confirm' => 'x');

	pg_assert_true(ws_bulk_work_entry($bulk, true, false)['each']);
	pg_assert_false(ws_bulk_work_entry($bulk, false, false)['each'], 'a reader who may not apply it');
	pg_assert_false(ws_bulk_work_entry($bulk, true, true)['take_out'], 'a job has its own deciders');
	pg_assert_false(ws_bulk_work_entry(array('open' => 1) + $bulk, true, false)['each'], 'one row is the card');
}

function test_ws_bulk_work_undo_holds_only_what_was_written()
{
	$change = array('record_type' => 'task', 'action' => 'bulk', 'status' => 'applied', 'decided_at' => 1000, 'applied_by_kind' => 'user',
		'snapshot' => json_encode(array('undo' => array(2 => array('id' => 5, 'after' => array('title' => 'a')), 3 => array('id' => 0, 'after' => array())))));

	pg_assert_same(array(2), array_keys(ws_bulk_work_undo_of($change)));
	pg_assert_true(ws_agent_undo_open($change, 2000), 'whoever applied it');
	pg_assert_false(ws_agent_undo_open(array('action' => 'create') + $change, 2000), 'a card of one task the person applied');
	pg_assert_same(array('action' => 'bulk', 'fields' => array()), ws_agent_undo_reverse($change, array('task' => array('fields' => array()))));
	pg_assert_same(null, ws_agent_undo_reverse(array('snapshot' => '{}') + $change, array('task' => array('fields' => array()))), 'nothing was written');

	pg_assert_same(array('before' => array('b' => 2), 'after' => array('b' => 3)), ws_bulk_work_changed(array('a' => 1, 'b' => 2), array('a' => 1, 'b' => 3)));
	pg_assert_same(array('after' => array('a' => 1)), ws_bulk_work_changed(array(), array('a' => 1)), 'a new record has no before');
}

function test_ws_bulk_work_asks_the_permission_and_the_ids()
{
	pg_assert_contains('tasks:write', ws_bulk_work_refusal(array('type' => 'task'), array(), array('tasks:read')));
	pg_assert_contains('tasks:write', ws_bulk_work_refusal(array('type' => 'plan_item'), array(), array('tasks:read')));
	pg_assert_contains('filter', ws_bulk_work_refusal(array('type' => 'task', 'ids' => '4,5'), array('task:4'), array('tasks:write')), 'an id nobody read');
	pg_assert_same('', ws_bulk_work_refusal(array('type' => 'task', 'ids' => '4'), array('task:4'), array('tasks:write')));
	pg_assert_contains('read_module', ws_bulk_work_refusal(array('type' => 'plan_item', 'operation' => 'values', 'values' => '{"9":{"title":"x"}}'), array(), array('tasks:read', 'tasks:write')));
}

// The words that ask for tasks, or for a change, both bring the bulk tool.
function test_ws_bulk_work_tool_is_given_for_tasks()
{
	$tools = array(array('function' => array('name' => 'propose_bulk_change')), array('function' => array('name' => 'propose_change')));
	$names = function ($called) use ($tools) {
		return array_map(function ($tool) {
			return $tool['function']['name'];
		}, ws_ai_tools_pick($tools, $called));
	};

	pg_assert_true(in_array('propose_bulk_change', $names(array('task')), true));
	pg_assert_true(in_array('propose_change', $names(array('task')), true), 'always there, short (ai_change_short.php)');
	pg_assert_true(in_array('propose_bulk_change', $names(array('change')), true));
	pg_assert_same(array('propose_change', 'load_tools'), $names(array()));
	pg_assert_contains('hand_over', ws_bulk_work_guide());
}

function test_ws_bulk_work_told_names_the_rows_left_out()
{
	$told = ws_bulk_work_told(array('matched' => 2, 'sample' => array(array('label' => 'a', 'to' => ''), array('label' => 'For Lucas', 'to' => 'You may not.', 'state' => 'refused'))));

	pg_assert_same(array(array('row' => 'For Lucas', 'why' => 'You may not.')), $told['left_out']);
	pg_assert_false(isset(ws_bulk_work_told(array('matched' => 1, 'sample' => array()))['left_out']));
}
