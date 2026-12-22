<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the icons of the task statuses (ws_task_status_icons(),
 * includes/workspace/channel_board.php): one for every status, written in
 * one place and read by the boards and the dashboard's tasks.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/tasks.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/channel_board.php');

function test_workspace_task_status_icons_name_every_status()
{
	pg_assert_same(array_keys(ws_task_statuses()), array_keys(ws_task_status_icons()), 'one icon a status, in the statuses\' order');
}

function test_workspace_task_status_icons_are_the_columns_icons()
{
	$icons = array();

	foreach (ws_tasks_status_board(array(), 'all', '2026-11-25')['columns'] as $column) {
		$icons[$column['key']] = $column['icon'];
	}

	pg_assert_same(ws_task_status_icons(), $icons, 'My Tasks\' Board');
}

function test_workspace_task_status_icons_are_written_once()
{
	$found = array();

	foreach (array_merge(glob(PG_FUNCTIONS_DIR . '/includes/workspace/*.php'), glob(PG_FUNCTIONS_DIR . '/includes/dashboard/widgets/*.php')) as $file) {
		$count = preg_match_all("/'(?:waiting|doing)'[^\\n]{0,30}'bi-(?:pause|play)-circle'/", (string) file_get_contents($file));

		if ($count) {
			$found[basename($file)] = $count;
		}
	}

	pg_assert_same(array('channel_board.php' => 2), $found, 'the list stands in ws_task_status_icons() alone');
}
