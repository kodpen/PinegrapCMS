<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The bin of Workspace tasks after its bug hunt: a reminder that went does
 * not go again after a restore.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function workspace_task_bin_hunt_body($file, $function)
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . $file);
	$start = strpos($source, 'function ' . $function . '(');

	return ($start === false) ? '' : substr($source, $start, strpos($source, "\n}\n", $start) - $start);
}

function test_workspace_task_bin_hunt_reminder_sent_stays_sent()
{
	$delete = workspace_task_bin_hunt_body('/includes/fn/ws_task_bin.php', 'ws_task_delete');

	pg_assert_true($delete !== '', 'ws_task_delete()');
	pg_assert_false(strpos($delete, 'reminded_at = 0'), 'a delete does not forget that the reminder went');
	pg_assert_contains('ws_task_reminder_sync(', workspace_task_bin_hunt_body('/includes/fn/ws_task_bin.php', 'ws_task_restore'), 'a restore works the moment out again');
	pg_assert_contains('ws_task_live_sql()', workspace_task_bin_hunt_body('/includes/workspace/reminders.php', 'ws_task_reminders_run'), 'the run reads no binned task');
}
