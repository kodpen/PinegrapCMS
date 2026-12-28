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

require_once(__DIR__ . '/helpers/source_reader.php');

function workspace_task_bin_hunt_body($file, $function)
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . $file);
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

function test_workspace_task_bin_hunt_bin_read_holds_only_ones_own()
{
	pg_assert_same("(creator_id = '7')", ws_task_bin_mine_sql_for(7, array()), 'manages no channel');
	pg_assert_same("(t.creator_id = '7' OR t.channel_id IN (3,5))", ws_task_bin_mine_sql_for(7, array('3', 0, 5), 't'), 'the channels they manage');

	foreach (array('ws_task_bin_list', 'ws_task_bin_count') as $function) {
		pg_assert_contains('ws_task_bin_mine_sql(', workspace_task_bin_hunt_body('/includes/fn/ws_task_bin.php', $function), $function . ' narrows the read itself');
	}

	pg_assert_contains('ws_task_bin_mine_sql(', workspace_task_bin_hunt_body('/includes/workspace/api_task_bin.php', 'ws_api_tasks_binned_list'), 'GET /workspace/tasks?deleted=1 too');
}

function test_workspace_task_bin_hunt_parent_counted_again()
{
	foreach (array('ws_task_delete', 'ws_task_restore') as $function) {
		pg_assert_contains('ws_task_bin_settle(', workspace_task_bin_hunt_body('/includes/fn/ws_task_bin.php', $function), $function);
	}

	pg_assert_contains('ws_task_progress_refresh((int) $task[\'parent_task_id\'])', workspace_task_bin_hunt_body('/includes/fn/ws_task_bin.php', 'ws_task_bin_settle'), 'the parent\'s checklist');
	pg_assert_contains('SET parent_task_id = 0 WHERE parent_task_id', workspace_task_bin_hunt_body('/includes/fn/ws_task_bin.php', 'ws_task_delete_final'), 'deleted for good, its sub-tasks are part of nothing');
}

function test_workspace_task_bin_hunt_unread_lines_leave_the_badges()
{
	pg_assert_contains('ws_inbox_task_binned(', workspace_task_bin_hunt_body('/includes/fn/ws_task_bin.php', 'ws_task_bin_settle'), 'a delete and a restore tell the inbox');
	pg_assert_contains('ws_bell_sync_read(', workspace_task_bin_hunt_body('/includes/workspace/notify.php', 'ws_inbox_task_binned'), 'the bell follows');
	pg_assert_contains('ws_inbox_delete(', workspace_task_bin_hunt_body('/includes/fn/ws_task_bin.php', 'ws_task_delete_final'), 'deleted for good, its lines go');
}

function test_workspace_task_bin_hunt_card_says_deleted()
{
	$messages = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/messages.php');

	pg_assert_contains("lang('This task was deleted.')", $messages, 'the card of a deleted task');
	pg_assert_contains('touched_at', workspace_task_bin_hunt_body('/includes/fn/ws_task_bin.php', 'ws_task_bin_settle'), 'a channel open on a screen draws it again');
}

function test_workspace_task_bin_hunt_links_leave_out_deleted()
{
	$map = workspace_task_bin_hunt_body('/includes/workspace/task_links.php', 'ws_task_links_map');

	pg_assert_contains("ws_task_live_sql('w')", $map, 'the waiting end');
	pg_assert_contains("ws_task_live_sql('b')", $map, 'the blocking end');
	pg_assert_contains('ws_task_links_map(', workspace_task_bin_hunt_body('/includes/workspace/task_links.php', 'ws_task_links_detail'), 'Dependencies');
	pg_assert_contains('ws_task_links_map(', workspace_task_bin_hunt_body('/includes/workspace/api_resources.php', 'ws_api_tasks_known'), 'blocked_by and blocks in the API');
}

function test_workspace_task_bin_hunt_question_closes_on_a_quick_press()
{
	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace.js');
	$start = strpos($js, '    function ask(message, okLabel, danger, details, options)');
	$body = substr($js, $start, strpos($js, '    function askClosed()', $start) - $start);

	pg_assert_contains('pgUI.dialog.hide(dialog);', $body, 'waits for the opening, then closes');
	pg_assert_false(strpos($body, "\n                modal.hide();"), 'Bootstrap drops a hide asked while it opens');
}

function test_workspace_task_bin_hunt_view_follows()
{
	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace.js');

	pg_assert_contains('function taskBinRows(container, channelId, redraw, alive)', $js, 'a late answer asks whether the view is still shown');
	pg_assert_contains('return mine === serial; }', $js, 'the Tasks screen');
	pg_assert_contains('taskBinRefused(error, redraw)', $js, 'a row somebody else took is drawn away');
	pg_assert_contains('views.counts(data.view_counts || {});', $js, 'the views\' counts');
}

function test_workspace_task_bin_hunt_card_menu_deletes()
{
	pg_assert_contains('[\'task_can_delete\'] = $task_cards[(int) $row[\'task_id\']][\'can_delete\'];', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/messages.php'), 'the card says who may');
	pg_assert_contains('=> ws_task_can_delete(', workspace_task_bin_hunt_body('/includes/workspace/tasks.php', 'ws_task_cards'), 'who may');
	pg_assert_contains('can_delete: canDelete', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace.js'), 'the card\'s menu');
}
