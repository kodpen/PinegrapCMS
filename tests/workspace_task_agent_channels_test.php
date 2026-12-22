<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the agent channel filter over the task lists
 * (includes/workspace/tasks.php, ws_tasks_agent_rule()): My Tasks, the
 * Planning Board, the Work Calendar and GET /workspace/tasks leave an agent
 * channel's tasks out unless asked for or named; a task assigned to the
 * reader stays in "Mine".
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

// Two agent channels (5, 7) and a discussion (11) under 5, as
// ws_tasks_agent_channels() gives them.
function workspace_task_agent_channels_fixture()
{
	return array(
		5  => array('id' => 5, 'name' => 'dev', 'agent_channel' => 1, 'parent_id' => 0),
		7  => array('id' => 7, 'name' => 'tests', 'agent_channel' => 1, 'parent_id' => 0),
		11 => array('id' => 11, 'name' => 'dev', 'agent_channel' => 1, 'parent_id' => 5),
	);
}

// Which of the tasks' channels a rule keeps: 0 (no channel), 3 (a team
// channel), the agent channels and the discussion.
function workspace_task_agent_kept($rule)
{
	return array_values(array_filter(array(0, 3, 5, 7, 11), function ($id) use ($rule) {
		return ws_tasks_agent_keeps($rule, $id);
	}));
}

function test_workspace_task_agents_left_out_by_default()
{
	$rule = ws_tasks_agent_rule(workspace_task_agent_channels_fixture(), '');

	pg_assert_same(array(0, 3), workspace_task_agent_kept($rule), 'agent channels and their discussions are left out');
	pg_assert_same('t.channel_id NOT IN (5,7,11)', ws_tasks_agent_sql($rule), 'as SQL');
}

function test_workspace_task_agents_include_and_only()
{
	$agents = workspace_task_agent_channels_fixture();

	pg_assert_same(null, ws_tasks_agent_rule($agents, 'include'), 'include filters nothing');
	pg_assert_same(array(0, 3, 5, 7, 11), workspace_task_agent_kept(ws_tasks_agent_rule($agents, 'include')), 'include keeps all');

	$only = ws_tasks_agent_rule($agents, 'only');
	pg_assert_same(array(5, 7, 11), workspace_task_agent_kept($only), 'only keeps the agent channels alone');
	pg_assert_same('channel_id IN (5,7,11)', ws_tasks_agent_sql($only, 'channel_id'), 'only as SQL');
}

function test_workspace_task_agents_named_channel_is_kept()
{
	$agents = workspace_task_agent_channels_fixture();

	pg_assert_same(array(0, 3, 5), workspace_task_agent_kept(ws_tasks_agent_rule($agents, '', 5)), 'a named agent channel is kept');
	pg_assert_same(array(3, 5, 7, 11), workspace_task_agent_kept(ws_tasks_agent_rule($agents, 'only', 3)), 'a named team channel is kept under only');
}

// W3: the reader's own tasks keep a task assigned to them whatever its
// channel; the toggle still narrows them to the agent channels.
function test_workspace_task_agents_mine_keeps_own_tasks()
{
	$agents = workspace_task_agent_channels_fixture();

	pg_assert_same(null, ws_tasks_agent_rule($agents, '', 0, true), 'mine filters nothing');
	pg_assert_same('', ws_tasks_agent_sql(ws_tasks_agent_rule($agents, '', 0, true)), 'no SQL for mine');
	pg_assert_same(array(5, 7, 11), workspace_task_agent_kept(ws_tasks_agent_rule($agents, 'only', 0, true)), 'mine, only: the agent channels alone');
}

// My Tasks' switch, switched off, leaves them out of "Mine" too, and of the
// views' counts; the Planning Board reads out as its own default.
function test_workspace_task_agents_out_leaves_them_out_of_mine()
{
	$agents = workspace_task_agent_channels_fixture();

	pg_assert_same('out', ws_agent_channel_mode('out'), 'a mode of its own');
	pg_assert_same(array(0, 3), workspace_task_agent_kept(ws_tasks_agent_rule($agents, 'out', 0, true)), 'mine, out: none of the agent channels');
	pg_assert_same(ws_tasks_agent_rule($agents, ''), ws_tasks_agent_rule($agents, 'out'), 'elsewhere the same as left out');

	$groups = array(
		array('channel_id' => 5, 'department_id' => 0, 'assigned' => 1, 'created' => 0, 'app' => 0, 'n' => 2),
		array('channel_id' => 3, 'department_id' => 0, 'assigned' => 1, 'created' => 0, 'app' => 0, 'n' => 4),
	);
	$context = array('scopes' => array('mine'), 'pressed' => 'mine', 'agents' => $agents);

	pg_assert_same(array('views' => array('mine' => 4), 'agents' => 2), ws_tasks_view_counts_tally($groups, $context + array('agent_mode' => 'out')), 'off: not counted in the view, still beside the switch');
	pg_assert_same(array('views' => array('mine' => 6), 'agents' => 2), ws_tasks_view_counts_tally($groups, $context + array('agent_mode' => 'include')), 'on: counted with the rest');
}

// Before the upgrade there is no agent channel, so nothing is left out and
// "only" shows nothing.
function test_workspace_task_agents_none_known()
{
	pg_assert_same(null, ws_tasks_agent_rule(array(), ''), 'nothing to leave out');
	pg_assert_same('', ws_tasks_agent_sql(null), 'no SQL');
	pg_assert_same('0 = 1', ws_tasks_agent_sql(ws_tasks_agent_rule(array(), 'only')), 'only with none shows none');
}

// GET /workspace/tasks names the parameter, as GET /workspace/decisions.
function test_workspace_task_agents_api_parameter()
{
	$found = null;

	foreach (ws_api_routes() as $route) {
		if (($route['id'] ?? '') === 'workspace.tasks.list') {
			foreach ($route['params'] as $param) {
				if ($param['name'] === 'agent_channels') {
					$found = $param;
				}
			}
		}
	}

	pg_assert_true(is_array($found), 'agent_channels is a parameter');
	pg_assert_same(array('include', 'only'), $found['values'], 'its values');
}

// W5: the Team card's count of its people's open and late tasks leaves an
// agent channel's task out, by the one rule.
function test_workspace_task_agents_team_count_leaves_them_out()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/cards/team.php');

	$agent_sql = ws_tasks_agent_out_sql('t.channel_id', workspace_task_agent_channels_fixture());
	$sql = pg_dashboard_v2_team_counts_sql(array(3, 4), '2026-11-16', $agent_sql);

	pg_assert_same('t.channel_id NOT IN (5,7,11)', $agent_sql, 'the rule over the agent channels and their discussions');
	pg_assert_true(substr($sql, -strlen(' AND ' . $agent_sql)) === ' AND ' . $agent_sql, 'the team count applies it');
}

// W3 in the counts: a task assigned to the reader counts whatever its
// channel; one they opened in an agent channel and do not do is left out.
function test_workspace_task_agents_own_task_stays_in_its_count()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/cards/pipeline.php');

	$agent_sql = ws_tasks_agent_out_sql('ws_tasks.channel_id', workspace_task_agent_channels_fixture());
	$sql = pg_dashboard_v2_pipeline_tasks_sql(8, $agent_sql);

	pg_assert_same("((ws_tasks.creator_id = '8' AND ws_tasks.channel_id NOT IN (5,7,11)) OR EXISTS (SELECT 1 FROM ws_task_assignees a WHERE a.task_id = ws_tasks.id AND a.user_id = '8'))", $sql, 'opened: not in an agent channel; given: whatever its channel');
	pg_assert_same(null, ws_tasks_agent_rule(workspace_task_agent_channels_fixture(), '', 0, true), 'the reader\'s own list leaves nothing out');
}

// Before the upgrade there is no agent channel: the counts are the same as
// before the change.
function test_workspace_task_agents_counts_unchanged_before_the_upgrade()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/cards/team.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/cards/pipeline.php');

	pg_assert_same('', ws_tasks_agent_out_sql('t.channel_id', array()), 'nothing to leave out');
	pg_assert_same("SELECT COUNT(DISTINCT t.id) AS open_tasks,
            COUNT(DISTINCT CASE WHEN t.due_date IS NOT NULL AND t.due_date > '0000-00-00' AND t.due_date < '2026-11-16' THEN t.id END) AS late
        FROM ws_tasks t INNER JOIN ws_task_assignees a ON a.task_id = t.id
        WHERE a.user_id IN (3,4) AND t.status IN ('todo', 'doing', 'waiting') AND " . ws_task_live_sql('t'), pg_dashboard_v2_team_counts_sql(array(3, 4), '2026-11-16', ''), 'the team count as it was');
	pg_assert_same("((ws_tasks.creator_id = '8') OR EXISTS (SELECT 1 FROM ws_task_assignees a WHERE a.task_id = ws_tasks.id AND a.user_id = '8'))", pg_dashboard_v2_pipeline_tasks_sql(8, ''), 'the tasks box as it was');
}
