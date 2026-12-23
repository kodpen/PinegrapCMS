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
