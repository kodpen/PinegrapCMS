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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/refs.php');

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

function test_workspace_task_duplicate_names_the_tags_of_the_description()
{
	$description = "See <#file:7004> and <#file:7005>, ask <@user:4>, <#file:7004> again, <#file:99> gone";
	$refs = array(
		'file:7004' => array('type' => 'file', 'id' => 7004, 'label' => 'landscape-photo[2].jpg', 'url' => '/a'),
		'file:7005' => array('type' => 'file', 'id' => 7005, 'label' => 'plan.pdf', 'url' => '/b'),
		'user:4'    => array('type' => 'user', 'id' => 4, 'label' => 'Ayşe', 'url' => ''),
	);

	$defaults = ws_task_duplicate_defaults(workspace_task_duplicate_row(), $description, array(), array(), $refs);

	pg_assert_same(array(
		'<#file:7004>' => 'landscape-photo[2].jpg',
		'<#file:7005>' => 'plan.pdf',
		'<@user:4>'    => 'Ayşe',
	), $defaults['description_labels'], 'every tag the reader may see is named');

	$tokens = array_map(function ($ref) { return $ref['token']; }, $defaults['refs']);
	pg_assert_same(array('<#file:7004>', '<#file:7005>'), $tokens, 'tagged records: each record once, no people');
	pg_assert_same('plan.pdf', $defaults['refs'][1]['label']);

	$plain = ws_task_duplicate_defaults(workspace_task_duplicate_row(), 'Words', array());
	pg_assert_same(array(), $plain['description_labels'], 'no tags');
	pg_assert_same(array(), $plain['refs'], 'no records');
}

function test_workspace_task_duplicate_carries_the_chosen_cover()
{
	$row = workspace_task_duplicate_row();
	$row['cover_file_id'] = 7005;

	pg_assert_same(7005, ws_task_duplicate_defaults($row, 'A <#file:7004> B <#file:7005>', array())['cover_file_id'], 'the chosen picture');
	pg_assert_false(array_key_exists('cover_file_id', ws_task_duplicate_defaults($row, 'A <#file:7004>', array())), 'a picture the copy does not tag');

	$row['cover_file_id'] = -1;
	pg_assert_same(-1, ws_task_duplicate_defaults($row, 'A <#file:7004>', array())['cover_file_id'], 'no cover stays no cover');

	$row['cover_file_id'] = 0;
	pg_assert_false(array_key_exists('cover_file_id', ws_task_duplicate_defaults($row, 'A <#file:7004>', array())), 'automatic');
}

function test_workspace_task_duplicate_cover_is_kept_only_when_tagged()
{
	pg_assert_same(7005, ws_task_duplicate_cover(7005, 'x <#file:7005>'));
	pg_assert_same(7005, ws_task_duplicate_cover('7005', 'x <#file:7005>'));
	pg_assert_same(0, ws_task_duplicate_cover(7005, 'x <#file:70050>'));
	pg_assert_same(0, ws_task_duplicate_cover(7005, ''));
	pg_assert_same(-1, ws_task_duplicate_cover(-1, ''));
	pg_assert_same(0, ws_task_duplicate_cover(-7, 'x'));
	pg_assert_same(0, ws_task_duplicate_cover(0, 'x <#file:0>'));
}

function test_workspace_task_duplicate_form_reads_the_labels_and_sends_the_cover()
{
	$file = PG_FUNCTIONS_DIR . '/assets/js/workspace.js';
	$js = is_file($file) ? str_replace("\r\n", "\n", (string) file_get_contents($file)) : '';

	pg_assert_contains('descRich.set(descStart, task ? task.description_labels : (defaults.description_labels || null));', $js, 'chips in the copy');
	pg_assert_contains('data.cover_file_id = this.defaults.cover_file_id;', $js, 'the cover is sent with the copy');
}

function test_workspace_task_duplicate_form_text_set_off_the_page_adds_no_range()
{
	$file = PG_FUNCTIONS_DIR . '/assets/js/workspace_editor.js';
	$js = is_file($file) ? str_replace("\r\n", "\n", (string) file_get_contents($file)) : '';
	$start = strpos($js, '        caretToEnd: function () {');
	$body = ($start === false) ? '' : substr($js, $start, 700);
	$guard = strpos($body, 'if (!document.documentElement.contains(this.node)) {');
	$add = strpos($body, 'selection.addRange(range);');

	pg_assert_true(($guard !== false) && ($add !== false) && ($guard < $add), 'no addRange() on a box not yet on the page');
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
	$start = strpos($js, '    function taskMenu(task, onChange, extra, opts) {');
	$menu = ($start === false) ? '' : substr($js, $start, 6000);

	pg_assert_contains("t('duplicate_task')", $menu, 'the menu row');
	pg_assert_contains("api('ws_task_duplicate', { task_id: task.id })", $menu, 'asks for the values');
	pg_assert_contains('taskDrawer.open(0, data.defaults', $menu, 'opens New task, writes nothing');
}

function test_workspace_task_duplicate_carries_the_task_field_values()
{
	$values = array('3' => 1250000, '6' => 'review');

	pg_assert_same($values, (array) ws_task_duplicate_defaults(workspace_task_duplicate_row(), '', array(), array(), array(), $values)['fields'], 'the values go along');
	pg_assert_false(array_key_exists('fields', ws_task_duplicate_defaults(workspace_task_duplicate_row(), '', array())), 'none, no key');

	$row = workspace_task_duplicate_row();
	$row['channel_id'] = 0;
	pg_assert_false(array_key_exists('fields', ws_task_duplicate_defaults($row, '', array(), array(), array(), $values)), 'no channel, no fields');
}
