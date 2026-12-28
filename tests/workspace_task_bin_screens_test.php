<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The screens of the bin of Workspace tasks: "Delete" last in a task's menu
 * for who may, the toast's "Undo", the "Deleted tasks" view of the Tasks
 * screen and of a channel's Tasks tab, and the pure rules they show (the
 * days left, who deleted).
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

function workspace_task_bin_screens_js()
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace.js');
}

function test_workspace_task_bin_days_left()
{
	$day = 86400;

	pg_assert_same(30, ws_task_bin_days_left(1000, 30, 1000), 'just deleted');
	pg_assert_same(30, ws_task_bin_days_left(1000, 30, 1000 + 60), 'a part day counts as a day');
	pg_assert_same(1, ws_task_bin_days_left(1000, 30, 1000 + 29 * $day + 1), 'the last day');
	pg_assert_same(0, ws_task_bin_days_left(1000, 30, 1000 + 31 * $day), 'past its days');
}

function test_workspace_task_bin_deleter_from_line()
{
	pg_assert_same(12, ws_task_bin_deleter_from_line('<@user:12> deleted the task T-4 Call'), 'the tagged person');
	pg_assert_same(12, ws_task_bin_deleter_from_line('<@user:12> deleted <@user:9>'), 'the first one');
	pg_assert_same(0, ws_task_bin_deleter_from_line('Somebody deleted it'), 'nobody tagged');
}

function test_workspace_task_bin_menu_delete_last_for_who_may()
{
	$js = workspace_task_bin_screens_js();
	$start = strpos($js, 'function taskMenu(task, onChange, extra, opts)');
	$end = strpos($js, 'function deleteTask(task, onChange)');

	pg_assert_true(($start !== false) && ($end !== false), 'taskMenu() and deleteTask()');

	$menu = substr($js, $start, $end - $start);

	pg_assert_contains("if (task.can_delete) {\n            items.push('-');\n            items.push({ icon: 'bi-trash', label: t('delete'), danger: true", $menu, 'under a line, in the danger colour, for who may');
	pg_assert_true(strpos($menu, "t('delete')") > strpos($menu, "t('copy_link')"), 'last in the menu');
}

function test_workspace_task_bin_delete_asks_and_undoes()
{
	$js = workspace_task_bin_screens_js();
	$start = strpos($js, 'function deleteTask(task, onChange)');
	$body = substr($js, $start, 3000);

	pg_assert_contains("ask(t('task_delete_ask'), t('delete'), true, details)", $body, 'asked first');
	pg_assert_contains("api('ws_task_delete', { task_id: task.id, ask: 1 })", $body, 'what goes with it is asked of the server before the question');
	pg_assert_contains("api('ws_task_delete'", $body, 'to the bin');
	pg_assert_contains('hideOffcanvas(taskDrawer.node)', $body, 'the drawer shuts');
	pg_assert_contains("toast(t('task_deleted'), 'success', { label: t('task_undo')", $body, 'the toast with Undo');
	pg_assert_contains("api('ws_task_restore'", $body, 'Undo brings it back');
}

function test_workspace_task_bin_delete_says_the_repeat_stops()
{
	$series = array('status' => 'active', 'last_task_id' => '9');

	pg_assert_contains('This task repeats', ws_task_bin_repeat_line(9, $series), 'the newest copy of a running repeat');
	pg_assert_same('', ws_task_bin_repeat_line(8, $series), 'an earlier copy stops nothing');
	pg_assert_same('', ws_task_bin_repeat_line(9, array('status' => 'ended', 'last_task_id' => '9')), 'a repeat that is over');
	pg_assert_same('', ws_task_bin_repeat_line(9, null), 'no repeat');

	$actions = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/actions.php');
	$case = (string) substr($actions, (int) strpos($actions, "case 'ws_task_delete':"), 900);
	$ask = strpos($case, "!empty(\$request['ask'])");
	pg_assert_true(($ask !== false) && ($ask < strpos($case, 'ws_task_delete($viewer')), 'asked, nothing is deleted');
}

function test_workspace_task_bin_views()
{
	$js = workspace_task_bin_screens_js();

	pg_assert_contains("scopeList.push(['deleted', t('task_bin_view')]);", $js, 'a view of the Tasks screen');
	pg_assert_contains("statuses.push(['deleted', t('task_bin_view')]);", $js, 'a choice of a channel\'s Tasks tab');
	pg_assert_contains("taskBinRows(listBody, 0, function () {", $js, 'every task the reader may bring back');
	pg_assert_contains("taskBinRows(list, channel.id, redraw,", $js, 'the channel\'s');
	pg_assert_contains("statuses.push(['deleted', t('task_bin_view')]);", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_board_channel.js'), 'the Board tab\'s List view');
	pg_assert_contains("emptyState('tasks', t('task_bin_empty'))", $js, 'the empty view');
	pg_assert_contains("api('ws_task_purge'", $js, 'Delete for good');
}

function test_workspace_task_bin_actions_registered()
{
	$panel = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/panel/actions.php');
	$actions = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/actions.php');

	foreach (array('ws_task_delete', 'ws_task_restore', 'ws_task_purge', 'ws_task_bin') as $action) {
		pg_assert_contains("'" . $action . "'", $panel, $action . ' reaches the module');
		pg_assert_contains("case '" . $action . "':", $actions, $action . ' is answered');
	}
}
