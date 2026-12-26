<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the flows and scheduled messages of a deleted account
 * (includes/workspace/gone_flows.php).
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
require_once(PG_FUNCTIONS_DIR . '/includes/notifications.php');

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_shares.php');

if (is_file(PG_FUNCTIONS_DIR . '/includes/workspace/gone_flows.php')) {
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/gone_flows.php');
}

// One sentence for the team and for whoever deletes; nothing stopped,
// nothing said.
function test_workspace_gone_flows_sentence()
{
	pg_assert_same('', ws_gone_flows_text('Ada', array('flows' => 0, 'messages' => 0)), 'nothing was closed');
	pg_assert_same('The account of Ada was deleted. Flows taken out of use: 2. Scheduled messages and actions cancelled: 3.', ws_gone_flows_text('Ada', array('flows' => 2, 'messages' => 3)));
	pg_assert_same('The account of Ada was deleted. Flows taken out of use: 1.', ws_gone_flows_text('Ada', array('flows' => 1, 'messages' => 0)), 'only what there is');
	pg_assert_same('The account of Ada was deleted. Scheduled messages and actions cancelled: 1.', ws_gone_flows_text('Ada', array('flows' => 0, 'messages' => 1)));
	pg_assert_contains('of b', ws_gone_flows_text('<b', array('flows' => 1)), 'no mark in a name is read as one');
}

// Whoever deletes reads it on the screen, and hears nothing twice.
function test_workspace_gone_flows_who_is_told()
{
	$team = array(
		array('id' => 1, 'role' => 0),
		array('id' => 2, 'role' => 2),
		array('id' => 3, 'role' => 3),
		array('id' => 4, 'role' => 1),
	);

	pg_assert_same(array(2, 4), ws_gone_flows_told($team, 9, 1), 'the staff but the one who deletes');
	pg_assert_same(array(1, 4), ws_gone_flows_told($team, 2, 0), 'never the deleted account');
}

// A stopped flow of a deleted account is a row for a manager, and for nobody
// while its owner is there; the inside stays with who reached it.
function test_workspace_gone_flows_row()
{
	$paused = array('id' => 5, 'owner_id' => 9, 'name' => 'Reminder', 'status' => 'paused', 'draft' => '{"nodes":[]}');
	$manager = array('id' => 2, 'member' => true, 'role' => 2);

	pg_assert_same(true, ws_flow_gone_row($manager, $paused, true), 'a manager sees it');
	pg_assert_same(true, ws_flow_gone_row(array('role' => 0) + $manager, $paused, true), 'an administrator too');
	pg_assert_same(false, ws_flow_gone_row(array('role' => 3) + $manager, $paused, true), 'a User does not');
	pg_assert_same(false, ws_flow_gone_row(array('member' => false) + $manager, $paused, true), 'nor somebody outside the team');
	pg_assert_same(false, ws_flow_gone_row($manager, $paused, false), 'its owner is there: a row for nobody');
	pg_assert_same(false, ws_flow_gone_row($manager, array('status' => 'live') + $paused, true), 'only a stopped one');

	pg_assert_same('', ws_flow_access_level(array('owner' => false, 'staff' => true, 'status' => 'paused')), 'the manager does not open it');

	$brief = ws_flow_gone_brief($manager, $paused, 3, 'deleted');

	pg_assert_same('', $brief['access'], 'no access is given');
	pg_assert_same(array('id', 'name', 'status', 'access', 'mine', 'version', 'last_run', 'owner_gone', 'owner_state', 'take', 'gone_bin'), array_keys($brief), 'nothing of the inside');
	pg_assert_contains('ws_flow_gone_row(', pg_test_function_source('ws_flow_gone_bin'), 'the deletion asks the same');
	pg_assert_true(strpos((string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/api_flows.php'), 'ws_flows_gone_rows') === false, 'the API list is as it was');
}

// The row gives a manager Delete and nothing else: resume, publish, pause and
// share ask for the flow's access or its owner, and never for the row.
function test_workspace_gone_flows_row_gives_only_delete()
{
	$access = ws_flow_access_level(array('owner' => false, 'staff' => true, 'status' => 'paused'));

	pg_assert_true(ws_flow_access_rank($access) < ws_flow_access_rank('view'), 'not even read');
	pg_assert_same(false, ws_flow_share_manages(false, $access), 'neither published, resumed nor shared');

	$actions = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/actions.php');
	$case = substr($actions, (int) strpos($actions, "case 'ws_flow_publish':\n"), 1200);

	pg_assert_contains("if ((\$action === 'ws_flow_bin') && ws_flow_gone_bin(", $case, 'only Delete asks for the row');
	pg_assert_contains("\$flow = ws_flow_for(\$viewer, (int) (\$request['flow_id'] ?? 0), 'edit');", $case, 'the others need edit access');
	pg_assert_same(1, substr_count($actions, 'ws_flow_gone_bin('), 'in one place');

	foreach (array('ws_flow_publish_check' => 'ws_flow_share_manager(', 'ws_flow_resume_check' => 'ws_flow_share_manager(', 'ws_flow_pause_check' => "ws_flow_access(\$viewer, \$flow) !== 'edit'", 'ws_flow_share_remove_check' => 'ws_flow_share_manager(') as $check => $asks) {
		$source = pg_test_function_source($check);

		pg_assert_contains($asks, $source, $check);
		pg_assert_true(strpos($source, 'gone') === false, $check . ' does not read the row');
	}
}

// Both ways an account goes close them before its row goes.
function test_workspace_gone_flows_both_doors()
{
	$delete = pg_test_function_source('pg_user_delete');
	$close = strpos($delete, 'ws_gone_flows_user_deleted(');

	pg_assert_true($close !== false, 'the deletion closes them');
	pg_assert_true($close < strpos($delete, 'DELETE FROM user WHERE'), 'before the account goes');
	pg_assert_contains('ws_gone_flows_user_deleted((int) $user_id, 0, $name)', pg_test_function_source('_pg_privacy_erase_apply_user'), 'an erasure too, under the replaced name');
}

// What reaches nobody once the account is gone goes with it.
function test_user_delete_takes_watchers_and_site_notifications()
{
	$delete = pg_test_function_source('pg_user_delete');

	pg_assert_contains('DELETE FROM watchers WHERE user_id = ?', $delete);
	pg_assert_contains('pg_site_push_forget_user($user_id)', $delete);
	pg_assert_contains('pg_site_push_subscription_drop(', pg_test_function_source('pg_site_push_forget_user'), 'with its queue rows and waits');
}

// The state is the one a flow switched off by hand gets, written by the same
// function; a cancelled row lets its claim and its waiting starts go.
function test_workspace_gone_flows_writes()
{
	pg_assert_contains('ws_flow_pause_write(', pg_test_function_source('ws_flow_pause'), 'by hand');
	pg_assert_contains('ws_flow_pause_write(', pg_test_function_source('ws_gone_flows_pause'), 'with the account');

	$cancel = pg_test_function_source('ws_gone_scheduled_cancel');

	pg_assert_contains("status = 'cancelled'", $cancel);
	pg_assert_contains('running_at = 0', $cancel);
	pg_assert_contains("status = 'dropped'", $cancel);
	pg_assert_true(strpos($cancel, 'ws_notify(') === false, 'nothing is written to the account');
}

// A line of its own: it counts on the Flows cell, is read as the list opens
// and shows with the Workspace off while flows run.
function test_workspace_gone_flows_notice_kind()
{
	pg_assert_same('flows', ws_notice_tool_kinds()['flows_stopped'] ?? '');
	pg_assert_true(in_array('flows_stopped', ws_notice_tool_read_kinds('flows')['always'], true));
	pg_assert_true(in_array('flows_stopped', pg_notification_flow_kinds(), true));
}

// Edit User and the Users list say the sentence after the deletion.
function test_workspace_gone_flows_said_on_the_screens()
{
	foreach (array('edit_user.php', 'delete_users.php') as $screen) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $screen);

		pg_assert_true((bool) preg_match('/\$closed\w* = pg_user_delete\(/', $source), $screen . ' keeps what the deletion says');
	}
}
