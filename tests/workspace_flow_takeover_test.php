<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for taking over a flow whose owner left the team, is disabled or was
 * deleted (includes/workspace/flow_takeover.php, gone_flows.php).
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
require_once(__DIR__ . '/helpers/source_reader.php');

if (is_file(PG_FUNCTIONS_DIR . '/includes/workspace/flow_takeover.php')) {
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_takeover.php');
}

function workspace_flow_takeover_test_file($relative)
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $relative);
}

// Whose owner is gone: the account is not there, or it is there and not in
// the team (taken out of it, without the right, disabled).
function test_workspace_flow_takeover_owner_states()
{
	pg_assert_same(array(7 => 'left', 9 => 'deleted'), ws_flow_owner_states(array(5, 7, 9), array(
		array('user_id' => '5', 'in_team' => '1'),
		array('user_id' => '7', 'in_team' => '0'),
	)), 'in the team, out of it, deleted');
	pg_assert_same(array(7 => 'left'), ws_flow_owner_states(array(7), array(array('user_id' => '7', 'in_team' => null))), 'a right never written is no right');
	pg_assert_same(array(), ws_flow_owner_states(array(), array()));

	$condition = ws_flow_owner_gone_where();

	pg_assert_contains(ws_team_condition(), $condition, 'the team\'s own condition, a disabled account included');
	pg_assert_contains('COALESCE(', $condition, 'an account that is not there answers too');
}

// A Manager, a Designer and an Administrator, for each state of the owner;
// nobody else, and no flow whose owner is there.
function test_workspace_flow_takeover_who_may()
{
	foreach (array('live', 'paused') as $status) {
		$flow = array('id' => 5, 'owner_id' => 9, 'status' => $status);

		foreach (array('deleted', 'left') as $state) {
			foreach (array(0, 1, 2) as $role) {
				pg_assert_same(true, ws_flow_take_offered(array('id' => 2, 'member' => true, 'role' => $role), $flow, $state), $status . ', ' . $state . ', role ' . $role);
			}

			pg_assert_same(false, ws_flow_take_offered(array('id' => 2, 'member' => true, 'role' => 3), $flow, $state), 'a User, shared with or not');
			pg_assert_same(false, ws_flow_take_offered(array('id' => 2, 'member' => false, 'role' => 2), $flow, $state), 'a Manager outside the team');
			pg_assert_same(false, ws_flow_take_offered(array(), $flow, $state), 'a guest');
		}

		pg_assert_same(false, ws_flow_take_offered(array('id' => 2, 'member' => true, 'role' => 0), $flow, ''), 'its owner is on the team');
	}

	foreach (array('draft', 'binned') as $status) {
		pg_assert_same(false, ws_flow_take_offered(array('id' => 2, 'member' => true, 'role' => 0), array('id' => 5, 'owner_id' => 9, 'status' => $status), 'deleted'), $status);
	}
}

// What a row says: Delete stays with the flow of a deleted account alone, as
// the owner of any other may come back to it.
function test_workspace_flow_takeover_row_words()
{
	$paused = array('id' => 5, 'owner_id' => 9, 'status' => 'paused');
	$manager = array('id' => 2, 'member' => true, 'role' => 2);
	$user = array('id' => 3, 'member' => true, 'role' => 3);

	pg_assert_same(array('owner_gone' => true, 'owner_state' => 'deleted', 'take' => true, 'gone_bin' => true), ws_flow_gone_words($manager, $paused, 'deleted'));
	pg_assert_same(array('owner_gone' => true, 'owner_state' => 'left', 'take' => true, 'gone_bin' => false), ws_flow_gone_words($manager, $paused, 'left'));
	pg_assert_same(array('owner_gone' => true, 'owner_state' => 'left', 'take' => false, 'gone_bin' => false), ws_flow_gone_words($user, $paused, 'left'), 'shared with: told, no button');
	pg_assert_same(array('owner_gone' => false, 'owner_state' => '', 'take' => false, 'gone_bin' => false), ws_flow_gone_words($manager, $paused, ''));
}

// The server asks, in one write that takes the flow only from the owner it
// was read with, while that owner is still gone.
function test_workspace_flow_takeover_is_one_conditional_write()
{
	$take = pg_test_function_source('ws_flow_take');

	pg_assert_contains('ws_flow_take_check(', $take);
	pg_assert_contains("f.owner_id = '\" . (int) \$flow['owner_id']", $take, 'a second person does not take it from the first');
	pg_assert_contains('ws_flow_owner_gone_where()', $take, 'an owner who came back keeps it');
	pg_assert_contains("f.status = 'paused'", $take, 'it arrives paused');
	pg_assert_contains('mysqli_affected_rows(db::$con) !== 1', $take);

	$check = pg_test_function_source('ws_flow_take_check');

	pg_assert_contains('ws_flow_take_offered(', $check);
	pg_assert_contains('ws_flow_max_per_owner(', $check);
	pg_assert_contains('ws_flow_take(', workspace_flow_takeover_test_file('includes/workspace/actions.php'));

	// No key, no connection and no assistant: the panel's action is the one door.
	foreach (array('includes/workspace/api_flows.php', 'includes/workspace/api.php', 'includes/workspace/ai_ws_kinds.php', 'includes/workspace/changes.php') as $file) {
		pg_assert_true(strpos(workspace_flow_takeover_test_file($file), 'ws_flow_take') === false, $file);
	}

	pg_assert_true(in_array('ws_flow_take', ws_flow_actions_without_workspace(), true), 'on a site whose Workspace is off too');
	pg_assert_contains("'ws_flow_take'", workspace_flow_takeover_test_file('includes/panel/actions.php'), 'registered with the session\'s token');
}

// Nothing of the old owner's goes on: the start, what waits to start it, the
// open runs.
function test_workspace_flow_takeover_closes_what_waits()
{
	$take = pg_test_function_source('ws_flow_take');
	$won = strpos($take, 'mysqli_affected_rows');

	foreach (array('ws_flow_anchor_set_status(', "UPDATE ws_scheduled_queue SET status = 'dropped'", 'ws_flow_runs_cancel_for_flow(', 'log_activity(', "ws_flow_announce_changed(\$flow['id'], 'taken_over'", 'ws_flow_take_tell(') as $part) {
		pg_assert_true((strpos($take, $part) !== false) && (strpos($take, $part) > $won), $part . ' after the flow was won');
	}

	pg_assert_true(in_array('taken_over', ws_flow_change_kinds(), true));
	pg_assert_contains('Cancelled: the flow was taken over.', $take);
}

// Whoever takes it over publishes: the version somebody else published is
// not resumed in their name.
function test_workspace_flow_takeover_is_not_resumed()
{
	pg_assert_same('', ws_flow_resume_refusal('paused', 4, 7, 7));
	pg_assert_same('not_own', ws_flow_resume_refusal('paused', 4, 7, 9), 'published by an earlier owner');
	pg_assert_same('not_paused', ws_flow_resume_refusal('live', 4, 7, 9));
	pg_assert_same('no_version', ws_flow_resume_refusal('paused', 0, 7, 0));
	pg_assert_contains("\$version['published_by']", pg_test_function_source('ws_flow_resume_check'));
	pg_assert_contains("'not_own'", pg_test_function_source('ws_flow_resume_check'));
}

// A home channel the publisher does not read is refused at the publish, not
// met by the first run.
function test_workspace_flow_takeover_publish_asks_the_home()
{
	$check = pg_test_function_source('ws_flow_publish_check');

	pg_assert_contains('ws_flow_home_refusal(', $check);
	pg_assert_true(ws_flow_home_refusal(array('id' => 4), false) !== '', 'a channel they do not read');
	pg_assert_same('', ws_flow_home_refusal(array('id' => 4), true));
	pg_assert_same('', ws_flow_home_refusal(null, false), 'no home, or one deleted since');
}

// The runs that acted for the owner before hold what that owner could read:
// an edit of the flow opens them no more, its channel does as for anybody.
function test_workspace_flow_takeover_earlier_runs()
{
	$flow = array('id' => 5, 'owner_id' => 7);

	pg_assert_same(true, ws_flow_run_before_owner($flow, array('actor_id' => '9')));
	pg_assert_same(false, ws_flow_run_before_owner($flow, array('actor_id' => '7')));
	pg_assert_same(false, ws_flow_run_before_owner($flow, array('actor_id' => '0')), 'a run that names nobody');

	$access = pg_test_function_source('ws_flow_run_access');

	pg_assert_contains('ws_flow_run_before_owner($flow, $run)', $access);
	pg_assert_true(strpos($access, 'ws_flow_run_before_owner(') < strpos($access, 'ws_flow_run_access_from('), 'before the access is given');

	// A box of theirs would act in the name of the account that is gone.
	pg_assert_contains('ws_flow_run_before_owner(', pg_test_function_source('ws_flow_run_mend_refusal'));
	pg_assert_contains('ws_flow_run_mend_refusal(', pg_test_function_source('ws_flow_step_mend_check'));
	pg_assert_contains("r.actor_id = '\" . (int) \$flow['owner_id']", pg_test_function_source('ws_flow_runs_again_check'));

	// Every read that asks the access brings the column it is decided by.
	foreach (array('ws_flows_running_count', 'ws_flow_counts') as $function) {
		$source = pg_test_function_source($function);

		preg_match_all('/SELECT (id, flow_id[^"]*?) FROM ws_flow_runs/', $source, $reads);
		pg_assert_true(!empty($reads[1]), $function);

		foreach ($reads[1] as $columns) {
			pg_assert_contains('actor_id', $columns, $function);
		}
	}

	pg_assert_contains('ws_flow_runs_before_owner(', pg_test_function_source('ws_flow_counts'), 'the counts are those of the runs they read');
	pg_assert_contains('ws_flow_run_before_owner(', pg_test_function_source('ws_api_flow_run_reachable'), 'nor does Claude read them for the new owner');
}

// The people it is shared with hear of it once, in a line of their own.
function test_workspace_flow_takeover_is_told()
{
	$shares = array(
		array('target_type' => 'user', 'target_id' => '4'),
		array('target_type' => 'user', 'target_id' => '7'),
		array('target_type' => 'channel', 'target_id' => '4'),
		array('target_type' => 'user', 'target_id' => '6'),
	);

	pg_assert_same(array(4, 6), ws_flow_take_told($shares, 7), 'the people, but whoever took it');
	pg_assert_same('flows', ws_notice_tool_kinds()['flow_taken_over'] ?? '');
	pg_assert_true(in_array('flow_taken_over', ws_notice_tool_read_kinds('flows')['always'], true));
	pg_assert_true(in_array('flow_taken_over', pg_notification_flow_kinds(), true));
	pg_assert_true(strlen('flow_taken_over') <= 20, 'fits VARCHAR(20)');
	pg_assert_contains("case 'flow_taken_over':", workspace_flow_takeover_test_file('includes/workspace/notify.php'));
	pg_assert_contains("'flow_taken_over'", workspace_flow_takeover_test_file('includes/workspace/rows_ahead.php'));
	pg_assert_contains('flow_taken_over', workspace_flow_takeover_test_file('includes/workspace/api.php'), 'the inbox route names the kind');
}

// The API's flow says it as the list does.
function test_workspace_flow_takeover_api_says_owner_gone()
{
	pg_assert_same('boolean', ws_api_flow_schema()['owner_gone'] ?? '');
	pg_assert_contains("'owner_gone'", pg_test_function_source('ws_api_flow_present'));
	pg_assert_contains('ws_flow_owners_gone(', pg_test_function_source('ws_api_flows_supervision'), 'one read for a whole list');
}

// The screen: the button only where the server offers it, Resume only where
// it would be taken.
function test_workspace_flow_takeover_screen()
{
	$script = workspace_flow_takeover_test_file('assets/js/workspace_flow.js');

	pg_assert_contains('if (flow.take) {', $script);
	pg_assert_contains("K.api('ws_flow_take', { flow_id: flow.id })", $script);
	pg_assert_contains("(flow.status === 'paused') && flow.manage && (flow.resumes !== false)", $script);
	pg_assert_contains("'resumes'", pg_test_function_source('ws_flow_detail'));
}
