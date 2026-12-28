<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Workspace's writes an assistant proposes
 * (includes/workspace/ai_ws_kinds.php): the permission Pinegrap AI's
 * application needs for each kind, a mail sent asking for its own; a table
 * row's cells by column name and back; the moves a flow takes; a plan
 * item's data; a flow run and a mail sent never applied under a leave.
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

// The flow and mail kinds as ws_ai_wk_kinds() makes them, without the
// modules' readiness probes.
function workspace_ai_ws_kinds_test_types()
{
	return array(
		'flow_state' => array('actions' => array('update'), 'tier3' => array('run'),
			'fields' => array('live' => array('bool', 0, 'Switched on', '__live'), 'run' => array('bool', 0, 'Run now', ''))),
		'mail_reply' => array('actions' => array('create'), 'tier3' => array('send'),
			'fields' => array('conversation_id' => array('int', array(1, 2147483647), 'Conversation', ''), 'text' => array('long', 50000, 'Text', ''), 'send' => array('bool', 0, 'Send now', ''))),
		'table_row'  => array('actions' => array('create', 'update'), 'create_reversible' => true,
			'fields' => array('cells' => array('answers', array(50, 4000), 'Cells', '__cells')), 'create' => array('table_id' => array('int', array(1, 2147483647), 'Table', ''))),
	);
}

// Each kind asks the scopes its Site API route asks; a mail sent asks
// workspace:mail_send on top, a draft does not.
function test_ws_ai_wk_scope_refusal_names_the_permission()
{
	$workspace = array('workspace:read', 'workspace:write');

	pg_assert_same('', ws_ai_wk_scope_refusal('table_row', 'cells', '{}', $workspace), 'a row with the workspace permissions');
	pg_assert_same('', ws_ai_wk_scope_refusal('plan_item', 'title', 'x', array('tasks:read', 'tasks:write')), 'a plan item with the task permissions');
	pg_assert_same('', ws_ai_wk_scope_refusal('product', 'name', 'x', array()), 'a kind of changes.php is not asked here');
	pg_assert_same('', ws_ai_wk_scope_refusal('mail_reply', 'text', 'Hello', $workspace), 'a drafted answer');
	pg_assert_same('', ws_ai_wk_scope_refusal('mail_reply', 'send', 'false', $workspace), 'send off asks nothing more');

	$refused = ws_ai_wk_scope_refusal('mail_reply', 'send', 'true', $workspace);
	pg_assert_contains('workspace:mail_send', $refused, 'a send asks for mail_send');
	pg_assert_contains('Site Settings > Assistants and agents', $refused, 'where it is granted');
	pg_assert_contains(pg_agent_guide_hint('insufficient_scope')['hint'], $refused, 'with the hint Claude gets');

	$plan = ws_ai_wk_scope_refusal('plan_item', 'title', 'x', array('tasks:read'));
	pg_assert_contains('tasks:write', $plan, 'the missing write is named');
	pg_assert_true(strpos($plan, 'tasks:read ') === false, 'a permission held is not named');
}

// Stored cells read by column name (a status by its label, a list one item
// a line, an empty cell as '') and written back by column id.
function test_ws_ai_wk_cells_round_trip()
{
	$columns = array(
		'4' => array('name' => 'Customer', 'type' => 'text'),
		'5' => array('name' => 'Stage', 'type' => 'status', 'options' => array('choices' => array(array('key' => 's1', 'label' => 'New'), array('key' => 's2', 'label' => 'Won')))),
		'6' => array('name' => 'Tags', 'type' => 'list'),
		'7' => array('name' => '', 'type' => 'number'),
		'8' => array('name' => 'Empty', 'type' => 'text'),
	);

	$named = ws_ai_wk_cells_named($columns, array('4' => 'Acme', '5' => 's2', '6' => array('a', 'b'), '7' => 12, '8' => ''));
	pg_assert_same(array('Customer' => 'Acme', 'Stage' => 'Won', 'Tags' => "a\nb", 'column 7' => '12', 'Empty' => ''), $named, 'by name, as the model reads them');

	$back = ws_ai_wk_cells_by_id($columns, array('customer' => 'Beta', 'Stage' => 'new', 'column 7' => '3', 'Owner' => 'x'));
	pg_assert_same(array('4' => 'Beta', '5' => 's1', '7' => '3'), $back['cells'], 'names matched without case, a status label to its key');
	pg_assert_same(array('Owner'), $back['unknown'], 'a name no column has');

	pg_assert_same('s2', ws_ai_wk_cells_by_id($columns, array('Stage' => 's2'))['cells']['5'], 'a key given stays');
}

// Switched on only from paused, off only from live, run only while live;
// one move a change.
function test_ws_ai_wk_flow_moves()
{
	pg_assert_same('', ws_ai_wk_flow_refusal('live', array('live' => false)), 'pause a live flow');
	pg_assert_same('', ws_ai_wk_flow_refusal('paused', array('live' => true)), 'resume a paused flow');
	pg_assert_same('', ws_ai_wk_flow_refusal('live', array('run' => true)), 'run a live flow');

	pg_assert_true(ws_ai_wk_flow_refusal('live', array('live' => true)) !== '', 'a live flow is not switched on again');
	pg_assert_true(ws_ai_wk_flow_refusal('draft', array('live' => true)) !== '', 'a draft is published, not resumed');
	pg_assert_true(ws_ai_wk_flow_refusal('paused', array('live' => false)) !== '', 'a paused flow is not paused again');
	pg_assert_true(ws_ai_wk_flow_refusal('paused', array('run' => true)) !== '', 'a paused flow does not run');
	pg_assert_true(ws_ai_wk_flow_refusal('live', array('live' => false, 'run' => true)) !== '', 'one move a change');
	pg_assert_true(ws_ai_wk_flow_refusal('live', array('run' => false)) !== '', 'run false changes nothing');
}

// A plan item is about the person who applies it; the end day is the start
// day when left out; times only when not all day, and only as HH:MM.
function test_ws_ai_wk_plan_data()
{
	$data = ws_ai_wk_plan_data(array('title' => 'Visit', 'kind' => 'visit', 'start_date' => '2026-12-22', 'start_time' => '14:00', 'end_time' => '15:30'));
	pg_assert_same('visit', $data['kind'], 'the kind');
	pg_assert_same('people', $data['scope'], 'about people');
	pg_assert_same(array(), $data['people'], 'nobody named: the person who applies it');
	pg_assert_same('2026-12-22', $data['end'], 'the end day is the start day');
	pg_assert_same('14:00', $data['start_time'], 'the start time');

	$day = ws_ai_wk_plan_data(array('start_date' => '2026-12-22', 'end_date' => '2026-12-24', 'all_day' => true, 'start_time' => '09:00'));
	pg_assert_same('meeting', $day['kind'], 'a meeting when no kind is named');
	pg_assert_same('2026-12-24', $day['end'], 'the end day given');
	pg_assert_same('', $day['start_time'], 'no time on an all-day item');

	pg_assert_same(array('error' => 'end_time'), ws_ai_wk_plan_data(array('start_date' => '2026-12-22', 'end_time' => '25:00')), 'a time that is none');
}

// People, a department, the company, a call and a customer as they are named;
// what is not named is not sent.
function test_ws_ai_wk_plan_data_takes_who_it_is_for()
{
	$data = ws_ai_wk_plan_data(array('start_date' => '2026-12-22', 'people' => array(3, 5), 'kind' => 'visit', 'contact_id' => 12, 'meeting_url' => 'https://meet.example.com/a'));
	pg_assert_same(array('people', array(3, 5), 12, 'https://meet.example.com/a'), array($data['scope'], $data['people'], $data['contact_id'], $data['meeting_url']));

	$data = ws_ai_wk_plan_data(array('start_date' => '2026-12-22', 'scope' => 'department', 'department_id' => 4));
	pg_assert_same(array('department', 4), array($data['scope'], $data['department_id']));
	pg_assert_true(!array_key_exists('contact_id', $data) && !array_key_exists('meeting_url', $data), 'neither is named');

	pg_assert_same('company', ws_ai_wk_plan_data(array('start_date' => '2026-12-22', 'scope' => 'company'))['scope']);
}

// A flow run and a mail sent are tier 3: never applied under a leave; a
// switch, a draft and a row may be.
function test_ws_ai_wk_run_and_send_always_ask()
{
	$types = workspace_ai_ws_kinds_test_types();

	pg_assert_same(WS_TIER_IRREVERSIBLE, ws_change_tier('flow_state', 'update', array('run'), $types), 'a run cannot be taken back');
	pg_assert_same(WS_TIER_IRREVERSIBLE, ws_change_tier('mail_reply', 'create', array('conversation_id', 'text', 'send'), $types), 'a mail sent cannot be taken back');
	pg_assert_same(WS_TIER_REVERSIBLE, ws_change_tier('flow_state', 'update', array('live'), $types), 'a switch can');
	pg_assert_same(WS_TIER_REVERSIBLE, ws_change_tier('mail_reply', 'create', array('conversation_id', 'text'), $types), 'a draft can');
	pg_assert_same(WS_TIER_REVERSIBLE, ws_change_tier('table_row', 'create', array('table_id', 'cells'), $types), 'a new row goes to the bin like any row');

	pg_assert_true(!ws_talk_leave_may('flow_state', 'update', array('run'), $types), 'no leave runs a flow');
	pg_assert_true(!ws_talk_leave_may('mail_reply', 'create', array('conversation_id', 'text', 'send'), $types), 'no leave sends a mail');
	pg_assert_true(ws_talk_leave_may('mail_reply', 'create', array('conversation_id', 'text'), $types), 'a leave may keep a draft');

	foreach (array('table_row', 'flow_state', 'plan_item', 'memory', 'mail_reply') as $kind) {
		pg_assert_true(isset(ws_talk_leave_kinds()[$kind]), $kind . ' is classed for a leave');
	}
}
