<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the roadmap of a person's own plan
 * (includes/workspace/personal_plan_steps.php): the steps the drawer sends,
 * how a step follows its task, the progress, and that every read starts
 * from the plan's gate.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_kind_files.php');

function test_workspace_personal_plan_steps_clean_keeps_the_order_and_drops_empty_rows()
{
	$clean = ws_personal_plan_steps_clean(array(
		array('id' => '4', 'title' => ' Draft ', 'day' => '2026-11-20', 'done' => 1),
		array('id' => 0, 'title' => '   ', 'day' => ''),
		array('title' => 'Send', 'day' => '', 'done' => '0'),
		'not a step',
	));

	pg_assert_same(2, count($clean['steps']), 'a row with no title is dropped');
	pg_assert_same(array('id' => 4, 'title' => 'Draft', 'day' => '2026-11-20', 'done' => true), $clean['steps'][0]);
	pg_assert_same(array('id' => 0, 'title' => 'Send', 'day' => '', 'done' => false), $clean['steps'][1]);

	$json = ws_personal_plan_steps_clean('[{"title":"From JSON","day":"2026-12-01"}]');
	pg_assert_same('From JSON', $json['steps'][0]['title'], 'a JSON list is read too');
}

function test_workspace_personal_plan_steps_clean_refuses()
{
	pg_assert_true(isset(ws_personal_plan_steps_clean(array(array('title' => 'x', 'day' => '2026-02-30')))['error']), 'no such day');
	pg_assert_true(isset(ws_personal_plan_steps_clean(array(array('title' => 'x', 'day' => '20.11.2026')))['error']), 'not Y-m-d');

	$many = array();

	for ($i = 0; $i <= WS_PERSONAL_PLAN_STEP_MAX; $i++) {
		$many[] = array('title' => 'Step ' . $i);
	}

	pg_assert_true(isset(ws_personal_plan_steps_clean($many)['error']), 'more steps than a roadmap keeps');
	pg_assert_same(array(), ws_personal_plan_steps_clean(null)['steps'], 'nothing sent: no steps');
}

function test_workspace_personal_plan_step_follows_its_task()
{
	$rows = array(
		array('id' => 1, 'title' => 'Own', 'day' => '0000-00-00', 'done_at' => 1700000000, 'task_id' => 0),
		array('id' => 2, 'title' => 'Tied, done', 'day' => '2026-11-20', 'done_at' => 0, 'task_id' => 30),
		array('id' => 3, 'title' => 'Tied, open', 'day' => '2026-11-21', 'done_at' => 1700000000, 'task_id' => 31),
		array('id' => 4, 'title' => 'Task deleted', 'day' => '2026-11-22', 'done_at' => 0, 'task_id' => 32),
		array('id' => 5, 'title' => 'Task hidden', 'day' => '2026-11-23', 'done_at' => 0, 'task_id' => 33),
	);
	$tasks = array(
		30 => array('status' => 'done', 'number' => 'T-30', 'visible' => true),
		31 => array('status' => 'in_progress', 'number' => 'T-31', 'visible' => true),
		33 => array('status' => 'done', 'number' => 'T-33', 'visible' => false),
	);
	$steps = ws_personal_plan_steps_state($rows, $tasks);

	pg_assert_true($steps[0]['done'], 'an untied step keeps its own mark');
	pg_assert_same('', $steps[0]['day'], 'no day');
	pg_assert_true($steps[1]['done'], 'done while its task is');
	pg_assert_true($steps[1]['follows']);
	pg_assert_same('T-30', $steps[1]['task_number']);
	pg_assert_false($steps[2]['done'], 'an open task: not done, whatever the old mark');
	pg_assert_false($steps[3]['follows'], 'a deleted task leaves the step its own mark');
	pg_assert_true($steps[4]['done'], 'a task the reader may not see still moves the step');
	pg_assert_same(0, $steps[4]['task_id'], 'but its id is not given');
	pg_assert_same('', $steps[4]['task_number'], 'nor its number');
	pg_assert_same('', $steps[4]['task_status'], 'nor its status');

	pg_assert_same(array('total' => 5, 'done' => 3, 'percent' => 60), ws_personal_plan_progress($steps));
	pg_assert_same(array('total' => 0, 'done' => 0, 'percent' => 0), ws_personal_plan_progress(array()), 'no steps');
}

// The done mark a save writes: a step following a task that still exists
// keeps the one it has (null, the column is left); a step whose task was
// deleted is ticked or cleared from the drawer again, as the drawer offers.
function test_workspace_personal_plan_step_save_writes_the_mark_the_drawer_shows()
{
	$now = 1800000000;
	$own = array('id' => 1, 'done_at' => 0, 'task_id' => 0);
	$own_done = array('id' => 2, 'done_at' => 1700000000, 'task_id' => 0);
	$tied = array('id' => 3, 'done_at' => 0, 'task_id' => 30);
	$orphan = array('id' => 4, 'done_at' => 0, 'task_id' => 32);
	$orphan_done = array('id' => 5, 'done_at' => 1700000000, 'task_id' => 32);
	$live = array(30);

	pg_assert_same($now, ws_personal_plan_step_done_at(null, true, $now, $live), 'a new step ticked now');
	pg_assert_same(0, ws_personal_plan_step_done_at(null, false, $now, $live), 'a new open step');
	pg_assert_same($now, ws_personal_plan_step_done_at($own, true, $now, $live), 'an own step ticked now');
	pg_assert_same(1700000000, ws_personal_plan_step_done_at($own_done, true, $now, $live), 'a step done before keeps its moment');
	pg_assert_same(0, ws_personal_plan_step_done_at($own_done, false, $now, $live), 'an own step cleared');
	pg_assert_same(null, ws_personal_plan_step_done_at($tied, true, $now, $live), 'a step following its task keeps its column');
	pg_assert_same($now, ws_personal_plan_step_done_at($orphan, true, $now, $live), 'a step whose task was deleted is ticked from the drawer');
	pg_assert_same(0, ws_personal_plan_step_done_at($orphan_done, false, $now, $live), 'and cleared from it');
}

// A task in the bin is a deleted one to the drawer (its step is ticked there
// again), so the save reads the live tasks alone, as the drawer does.
function test_workspace_personal_plan_step_save_counts_a_binned_task_as_deleted()
{
	$module = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/personal_plan_steps.php');
	$save = substr($module, (int) strpos($module, 'function ws_personal_plan_steps_save('));
	$save = substr($save, 0, (int) strpos($save, "\n}\n"));

	pg_assert_same(1, preg_match('/SELECT id FROM ws_tasks WHERE [^;]*ws_task_live_sql\(\)/', $save), 'the tick of a step whose task is in the bin is saved');
	pg_assert_same(0, preg_match('/task_id = [^0]/', $save), 'and its tie stays, for a restore');
}

// Two tabs of one plan: the save of the one opened first removes what was
// removed in it, not the step the other tab added since.
function test_workspace_personal_plan_step_save_keeps_what_another_tab_added()
{
	pg_assert_same(array('removed' => array(2), 'others' => array(9)), ws_personal_plan_steps_left_out(array(1, 2, 9), array(1, 0), array(1, 2)));
	pg_assert_same(array('removed' => array(), 'others' => array(1, 2)), ws_personal_plan_steps_left_out(array(1, 2), array(0), array()), 'a drawer that read none removes none');
	pg_assert_same(array('removed' => array(2, 9), 'others' => array()), ws_personal_plan_steps_left_out(array(1, 2, 9), array(1), null), 'nothing said: the list is all there is');

	$actions = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/actions.php');
	pg_assert_contains("isset(\$request['known']) ? (array) \$request['known'] : null", $actions, 'the ids read reach the save');
}

// Every read of the steps starts from a plan the gate let through, and only
// the owner changes them.
function test_workspace_personal_plan_steps_are_read_through_the_gate()
{
	$module = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/personal_plan_steps.php');

	foreach (array('ws_personal_plan_roadmap', 'ws_personal_plan_steps_save', 'ws_personal_plan_step_task') as $function) {
		$start = strpos($module, 'function ' . $function . '(');
		$body = substr($module, $start, 400);
		pg_assert_same(1, preg_match('/\$plan = ws_personal_plan\(/', $body), $function . ' reads the plan through the gate first');
	}

	pg_assert_contains('ws_personal_plan_can_see((int) $viewer[\'id\'], $plan, $team)', $module, 'the calendar progress asks the gate');
	pg_assert_same(3, substr_count($module, 'ws_personal_plan_can_edit($user_id, $plan)'), 'saving, tying and writing a plan with its steps are the owner\'s');
	pg_assert_contains('ws_can_see_task($viewer, $task)', $module, 'a step is tied only to a task its owner may see');
}

// The plan drawer on a phone: the hidden posted date and time inputs keep
// their 1 px (.pg-input after them in the same layer gave them full width
// and scrolled the drawer body sideways), a step's open calendar takes its
// own row, and the step's date box says what it is.
function test_workspace_personal_plan_drawer_fits_a_phone()
{
	$css = (string) pg_test_css_bundle_text('assets/css/backend.min.css');
	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_my_calendar_roadmap.js');

	pg_assert_same(1, preg_match('/\.pg-field-native\.pg-field-native \{[^}]*width: 1px;/', $css), 'the hidden field beats .pg-input');
	pg_assert_true(strpos($css, '.pg-field-native.pg-field-native {') < strpos($css, "\n.pg-input {"), 'checked against the .pg-input rule it must beat');
	pg_assert_same(1, preg_match('/\.ws-roadmap-step > \.pg-date-inline \{[^}]*grid-column: 1 \/ -1;/', $css), 'the calendar takes a row of its own');
	pg_assert_same(1, preg_match('/\.ws-roadmap-tools \{[^}]*grid-row: 1;/', $css), 'the step tools stay on its first row');
	pg_assert_same(1, preg_match('/\.ws-plan-who \.pg-seg-item \{[^}]*white-space: normal;/', $css), 'Who can see breaks a long label');
	pg_assert_contains("day.placeholder = s('step_day');", $js, 'the step date box says what it is');
	pg_assert_contains("'step_day'         => lang('Day of the step')", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/personal_plan_steps.php'));
}

// The roadmap as ws_personal_plan_steps_state() gives it: a plain step, one
// done, and one that follows a task.
function workspace_personal_plan_steps_test_state()
{
	$row = array('day' => '', 'done_at' => 0, 'task_id' => 0);

	return ws_personal_plan_steps_state(array(
		array('id' => 4, 'title' => 'Draft', 'day' => '2026-11-20') + $row,
		array('id' => 5, 'title' => 'Send', 'done_at' => 9) + $row,
		array('id' => 6, 'title' => 'Print', 'task_id' => 12) + $row,
	), array(12 => array('status' => 'done', 'visible' => true, 'number' => '12')));
}

// What a step sent by its id leaves out stays; the task's mark is the task's.
function test_workspace_personal_plan_steps_laid_keeps_what_is_left_out()
{
	$state = workspace_personal_plan_steps_test_state();
	$laid = ws_personal_plan_steps_laid(array(array('id' => 4, 'done' => true), array('id' => '5', 'title' => 'Send it', 'done' => 'false'), array('id' => 6, 'done' => false), array('title' => 'New', 'day' => '2027-01-02')), $state)['steps'];

	pg_assert_same(array(
		array('id' => 4, 'title' => 'Draft', 'day' => '2026-11-20', 'done' => true),
		array('id' => 5, 'title' => 'Send it', 'day' => '', 'done' => false),
		array('id' => 6, 'title' => 'Print', 'day' => '', 'done' => true, 'task_id' => 12),
		array('id' => 0, 'title' => 'New', 'day' => '2027-01-02', 'done' => false),
	), $laid);
	pg_assert_same($laid, ws_personal_plan_steps_laid($laid, $state)['steps'], 'laid twice, the same');
	pg_assert_same(ws_personal_plan_steps_kept($state, $state), ws_personal_plan_steps_laid(json_encode(array(array('id' => 4), array('id' => 5), array('id' => 6))), $state)['steps'], 'only the ids: nothing changes');
}

function test_workspace_personal_plan_steps_laid_new_and_removed()
{
	$state = workspace_personal_plan_steps_test_state();
	$laid = ws_personal_plan_steps_laid(array(array('id' => 4), array('id' => 4, 'title' => 'Twice'), array('id' => 99, 'title' => 'Another plan\'s')), $state)['steps'];

	pg_assert_same(array(4, 0, 0), array_column($laid, 'id'), 'an id used twice or of another plan is a new step');
	pg_assert_same(array(5, 6), ws_personal_plan_steps_removed($laid, $state));
	pg_assert_same(array(4, 5, 6), ws_personal_plan_steps_removed(array(), $state), 'an empty list removes them all');
	pg_assert_true(isset(ws_personal_plan_steps_laid(array(array('title' => 'A', 'day' => 'soon')), array())['error']), 'a day that is none is refused');
	pg_assert_same('2030-05-01', ws_personal_plan_steps_laid(array(array('title' => 'Later', 'day' => '2030-05-01')), array())['steps'][0]['day'], 'a step may fall after the plan');
}

// The API's route and the assistant's change save a plan the same way.
function test_workspace_personal_plan_write_is_the_one_way()
{
	$api = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/api_personal_plans.php');

	pg_assert_contains('ws_personal_plan_write_check($viewer, $data, $row, $steps)', $api);
	pg_assert_contains('ws_personal_plan_write($viewer, $data, $plan_id, $steps)', $api);
	pg_assert_false(strpos($api, 'ws_personal_plan_save($viewer') !== false, 'no second way');
	pg_assert_contains('ws_personal_plan_write($viewer, ', pg_test_function_source('ws_ai_pk_own_plan_put'));

	$write = pg_test_function_source('ws_personal_plan_write');
	pg_assert_true(strpos($write, 'ws_personal_plan_can_edit(') < strpos($write, 'ws_personal_plan_save('), 'the owner alone');
	pg_assert_true(strpos($write, 'ws_personal_plan_write_check(') < strpos($write, 'ws_personal_plan_save('), 'checked before a part is written');

	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_personal_plans.php');
	$params = array();

	foreach (ws_personal_plan_api_routes() as $route) {
		$params[$route['id']] = array_column($route['params'], 'type', 'name');
	}

	pg_assert_same('list', $params['workspace.personal_plans.create']['steps'] ?? '');
	pg_assert_same('list', $params['workspace.personal_plans.update']['steps'] ?? '');
	pg_assert_false(isset($params['workspace.personal_plans.delete']['steps']));
}
