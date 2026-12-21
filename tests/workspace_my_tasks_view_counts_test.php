<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the counts of My Tasks' views (ws_tasks_view_counts_tally(),
 * includes/workspace/tasks.php): what each view would list with the bar's
 * filters, who may see a group of tasks, and how many agent channels' tasks
 * the pressed view holds with the "Agent channels" switch on or off.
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

if (!defined('PG_INIT_LOADED')) {
	define('PG_INIT_LOADED', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');

function ws_view_counts_test_group($channel, $department, $assigned, $created, $n, $app = false)
{
	return array('channel_id' => $channel, 'department_id' => $department, 'assigned' => $assigned ? 1 : 0, 'created' => $created ? 1 : 0, 'app' => $app ? 1 : 0, 'n' => $n);
}

// Channel 50 is an agent channel the reader reads, 60 an agent channel they
// may not read, 10 a team channel they read, 20 one they may not.
function ws_view_counts_test_context($extra = array())
{
	return $extra + array(
		'scopes'           => array('mine', 'created', 'department', 'all'),
		'pressed'          => 'mine',
		'department_id'    => 0,
		'my_departments'   => array(3),
		'lead_departments' => array(),
		'board'            => true,
		'readable'         => array(10 => true, 20 => false, 50 => true, 60 => false),
		'agents'           => array(50 => array('agent_channel' => 1, 'parent_id' => 0), 60 => array('agent_channel' => 1, 'parent_id' => 0)),
		'agent_mode'       => '',
		'made_by'          => '',
		'app_ready'        => true,
	);
}

function ws_view_counts_test_groups()
{
	return array(
		ws_view_counts_test_group(0, 0, true, false, 2),    // given to me, no channel
		ws_view_counts_test_group(10, 3, false, true, 4),   // made by me in my department
		ws_view_counts_test_group(10, 0, false, false, 5),  // others', a channel I read
		ws_view_counts_test_group(20, 3, false, false, 6),  // a channel I may not read
		ws_view_counts_test_group(50, 0, true, false, 1),   // an agent channel's, given to me
		ws_view_counts_test_group(50, 0, false, false, 7),  // an agent channel's
		ws_view_counts_test_group(60, 0, false, false, 9),  // an agent channel I may not read
		ws_view_counts_test_group(0, 4, false, false, 3),   // another department, no channel
	);
}

function test_workspace_my_tasks_view_counts_count_every_view()
{
	$tally = ws_tasks_view_counts_tally(ws_view_counts_test_groups(), ws_view_counts_test_context());

	// Mine keeps a task given to the reader whatever its channel.
	pg_assert_same(3, $tally['views']['mine'], 'mine: 2 + the agent channel\'s 1');
	pg_assert_same(4, $tally['views']['created'], 'given by me');
	pg_assert_same(4, $tally['views']['department'], 'my departments: the unread channel\'s 6 are not seen');
	pg_assert_same(14, $tally['views']['all'], 'everyone: 2 + 4 + 5 + 3, agent channels left out');
	pg_assert_same(1, $tally['agents'], 'the pressed view holds one agent channel\'s task');
}

function test_workspace_my_tasks_view_counts_with_the_agent_switch_on()
{
	$tally = ws_tasks_view_counts_tally(ws_view_counts_test_groups(), ws_view_counts_test_context(array('agent_mode' => 'only', 'pressed' => 'all')));

	pg_assert_same(1, $tally['views']['mine'], 'mine: the agent channel\'s task alone');
	pg_assert_same(0, $tally['views']['created'], 'given by me: none in an agent channel');
	pg_assert_same(8, $tally['views']['all'], 'everyone: the readable agent channel\'s 1 + 7');
	pg_assert_same(8, $tally['agents'], 'the count beside the switch');

	$off = ws_tasks_view_counts_tally(ws_view_counts_test_groups(), ws_view_counts_test_context(array('pressed' => 'all')));

	pg_assert_same(8, $off['agents'], 'the same count with the switch off');
}

function test_workspace_my_tasks_view_counts_leave_out_what_the_reader_may_not_see()
{
	$context = ws_view_counts_test_context(array('board' => false, 'scopes' => array('mine', 'created', 'department')));
	$groups = array(
		ws_view_counts_test_group(0, 3, false, false, 5),  // my department, no channel, I do not lead it
		ws_view_counts_test_group(0, 5, false, false, 2),  // a department I lead, not mine
	);

	pg_assert_same(0, ws_tasks_view_counts_tally($groups, $context)['views']['department'], 'a member who does not lead it sees none');
	pg_assert_same(5, ws_tasks_view_counts_tally($groups, array('lead_departments' => array(3)) + $context)['views']['department'], 'its lead sees them');
	pg_assert_same(false, isset(ws_tasks_view_counts_tally($groups, $context)['views']['all']), 'no Everyone without the board');
}

function test_workspace_my_tasks_view_counts_read_the_department_filter()
{
	$tally = ws_tasks_view_counts_tally(ws_view_counts_test_groups(), ws_view_counts_test_context(array('department_id' => 4)));

	pg_assert_same(3, $tally['views']['department'], 'the department chosen, not the reader\'s');
	pg_assert_same(3, $tally['views']['mine'], 'the other views do not read it');
}

function test_workspace_my_tasks_view_counts_read_made_by_agents()
{
	$groups = array(
		ws_view_counts_test_group(0, 0, true, true, 2),
		ws_view_counts_test_group(0, 0, true, true, 3, true),
	);

	$all = ws_tasks_view_counts_tally($groups, ws_view_counts_test_context());

	pg_assert_same(5, $all['views']['mine'], 'mine: both');
	pg_assert_same(2, $all['views']['created'], 'given by me leaves an application\'s tasks out');

	$apps = ws_tasks_view_counts_tally($groups, ws_view_counts_test_context(array('made_by' => 'apps')));

	pg_assert_same(3, $apps['views']['mine'], 'them alone');
	pg_assert_same(3, $apps['views']['created'], 'given by me lists them when they alone are asked');
}

function test_workspace_my_tasks_made_by_keeps_as_the_list_filters()
{
	pg_assert_same(true, ws_task_made_by_keeps('', 'mine', true, true), 'all');
	pg_assert_same(false, ws_task_made_by_keeps('', 'created', true, true), 'created by me: people');
	pg_assert_same(false, ws_task_made_by_keeps('people', 'all', true, true), 'without them');
	pg_assert_same(true, ws_task_made_by_keeps('apps', 'all', true, true), 'them alone');
	pg_assert_same(false, ws_task_made_by_keeps('apps', 'all', false, false), 'before the upgrade none is an application\'s');
	pg_assert_same(true, ws_task_made_by_keeps('people', 'all', false, false), 'before the upgrade every task is a person\'s');
}
