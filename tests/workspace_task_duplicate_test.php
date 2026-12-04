<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for "Duplicate" in a task's menu: the values "New task" opens with
 * (ws_task_duplicate_defaults(), includes/workspace/tasks.php), the checklist
 * of the copy unticked (ws_recurrence_description()) and the menu row that
 * asks for them (taskMenu() in assets/js/workspace.js).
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/recurrence.php');

function workspace_task_duplicate_row()
{
	return array(
		'id'             => 128,
		'title'          => 'Call the supplier',
		'description'    => "Ask about the price\n- [x] Get the list\n- [ ] Send the order",
		'priority'       => 'high',
		'department_id'  => 3,
		'channel_id'     => 7,
		'start_date'     => '2026-12-01',
		'due_date'       => '2026-12-05',
		'estimate_minutes' => 90,
		'status'         => 'doing',
	);
}

function test_workspace_task_duplicate_copies_the_named_fields_only()
{
	$defaults = ws_task_duplicate_defaults(workspace_task_duplicate_row(), 'Words', array(4, 9), array(2));

	pg_assert_same(128, $defaults['copy_of']);
	pg_assert_same('Call the supplier', $defaults['title']);
	pg_assert_same('Words', $defaults['description']);
	pg_assert_same(array(4, 9), $defaults['assignees']);
	pg_assert_same('high', $defaults['priority']);
	pg_assert_same(3, $defaults['department_id']);
	pg_assert_same(7, $defaults['channel_id']);
	pg_assert_same(array(2), $defaults['labels']);

	foreach (array('start_date', 'due_date', 'estimate_minutes', 'estimate_hours', 'status', 'recurrence', 'notes', 'parent_task_id') as $key) {
		pg_assert_false(array_key_exists($key, $defaults), $key . ' is not copied');
	}
}

function test_workspace_task_duplicate_cleans_people_labels_and_priority()
{
	$row = workspace_task_duplicate_row();
	$row['priority'] = 'whenever';

	$defaults = ws_task_duplicate_defaults($row, '', array(4, '4', 0, -1, '9'), array('2', 2, 0));

	pg_assert_same(array(4, 9), $defaults['assignees'], 'each person once');
	pg_assert_same(array(2), $defaults['labels'], 'each label once');
	pg_assert_same('normal', $defaults['priority'], 'an unknown priority');
}

function test_workspace_task_duplicate_keeps_the_column_only_in_a_channel()
{
	$row = workspace_task_duplicate_row();
	$row['stage_id'] = 11;

	pg_assert_same(11, ws_task_duplicate_defaults($row, '', array())['stage_id'], 'in its channel');
	pg_assert_false(array_key_exists('stage_id', ws_task_duplicate_defaults(workspace_task_duplicate_row(), '', array())), 'no column');

	$row['channel_id'] = 0;
	pg_assert_false(array_key_exists('stage_id', ws_task_duplicate_defaults($row, '', array())), 'no channel, no column');
}

function test_workspace_task_duplicate_starts_the_checklist_unticked()
{
	$row = workspace_task_duplicate_row();
	$row['checklist_message_id'] = 0;

	pg_assert_same("Ask about the price\n- [ ] Get the list\n- [ ] Send the order", ws_recurrence_description($row));
}

function test_workspace_task_duplicate_is_offered_in_the_task_menu()
{
	$file = PG_FUNCTIONS_DIR . '/assets/js/workspace.js';
	$js = is_file($file) ? str_replace("\r\n", "\n", (string) file_get_contents($file)) : '';
	$start = strpos($js, '    function taskMenu(task, onChange, extra) {');
	$menu = ($start === false) ? '' : substr($js, $start, 4000);

	pg_assert_contains("t('duplicate_task')", $menu, 'the menu row');
	pg_assert_contains("api('ws_task_duplicate', { task_id: task.id })", $menu, 'asks for the values');
	pg_assert_contains('taskDrawer.open(0, data.defaults', $menu, 'opens New task, writes nothing');
}
