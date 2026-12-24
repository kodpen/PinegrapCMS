<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a task whole in one proposal
 * (includes/workspace/task_whole.php): its steps as a list, several items
 * added, ticked or cleared in one change, which item a text names, ticks that
 * follow a changed description, its links and field values, and the parts an
 * Undo puts back.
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

require_once(PG_FUNCTIONS_DIR . '/includes/api/router.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/schema.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');
require_once(__DIR__ . '/helpers/source_reader.php');

function test_ws_task_whole_steps_are_read_as_a_list()
{
	pg_assert_same(array('Buy tiles, grey', 'Call Ada'), ws_task_whole_steps(array('Buy tiles, grey', ' Call   Ada ', '')), 'a comma stays inside its item, an empty one goes');
	pg_assert_same(array('Buy tiles, grey'), ws_task_whole_steps('Buy tiles, grey'), 'one text is one item');
	pg_assert_same(array('Buy', 'Call', 'Pay'), ws_task_whole_steps("- [ ] Buy\n* [x] Call\n- Pay"), 'the marks of a list are not its words');
	pg_assert_same(array('Buy', 'Buy'), ws_task_whole_steps(array('Buy', 'Buy')), 'two equal steps are two');
	pg_assert_same(array('Buy'), ws_task_whole_steps(array(array('text' => 'Buy'))), 'an item as the API gives it');
	pg_assert_same(null, ws_task_whole_steps(array(array('a' => 1))), 'an object with no words');
}

function test_ws_task_items_added_go_after_the_last_item()
{
	pg_assert_same("- [ ] a\n- [ ] b", ws_task_items_added('', array('a', 'b')));
	pg_assert_same("Text\n\n- [ ] a", ws_task_items_added('Text', array('a')));
	pg_assert_same("- [x] a\n- [ ] b\n- [ ] c\nafter", ws_task_items_added("- [x] a\nafter", array('b', 'c')), 'in their order');
	pg_assert_same("```\ncode\n```\n\n- [ ] a", ws_task_items_added("```\ncode", array('a')), 'an open block of code is closed first');
	pg_assert_same('Text', ws_task_items_added('Text', array()));
}

function test_ws_task_whole_ticks_name_one_item()
{
	$items = ws_checklist_items("- [ ] Buy tiles\n- [ ] Call Ada\n- [ ] Buy tiles\n- [ ] 2026");
	$pick = function ($value) use ($items) {
		return ws_task_whole_ticks($items, $value);
	};

	pg_assert_same(array(1), $pick('call  ada')['items'], 'by its words, case and spaces not counted');
	pg_assert_same(array(0, 1), $pick(array(0, 'Call Ada'))['items'], 'numbers and words together');
	pg_assert_same(array(1), $pick(array(1, 'Call Ada'))['items'], 'one item named twice');
	pg_assert_same(array(3), $pick('2026')['items'], 'a text of digits that is no item number');

	$twice = $pick('Buy tiles');
	pg_assert_same(array(), $twice['items'], 'two items with the same words: neither');
	pg_assert_contains('0, 2', $twice['error'], 'and their numbers are said');

	$gone = $pick(array(1, 9));
	pg_assert_same(array(), $gone['items'], 'a number that is gone refuses the whole');
	pg_assert_contains('9', $gone['error']);
	pg_assert_contains('Call Ada', $gone['error'], 'with the items there are');
	pg_assert_contains('Order grout', $pick('Order grout')['error']);
}

// A text that is both a number of the list and an item's words.
function test_ws_task_whole_ticks_never_guess_a_number()
{
	$items = ws_checklist_items("- [ ] a\n- [ ] b\n- [ ] 1");

	pg_assert_same(array(1), ws_task_whole_ticks($items, 1)['items'], 'a number is a number');
	pg_assert_true(ws_task_whole_ticks($items, array('1'))['error'] !== '', 'the text "1" could be either');
}

function test_ws_checks_follow_their_items()
{
	$row = function ($item) {
		return array('item' => $item, 'checked' => 1);
	};
	$items = function ($rows, $old, $new) {
		return array_column(ws_checks_remap_rows($rows, $old, $new), 'item');
	};
	$old = "- [ ] A\n- [ ] A\n- [ ] B";

	pg_assert_same(array(1), $items(array($row(1)), $old, $old . "\n- [ ] C"), 'the second of two equal items keeps its own tick');
	pg_assert_same(array(2), $items(array($row(1)), $old, "- [ ] B\n- [ ] A\n- [ ] A"), 'wherever it moved');
	pg_assert_same(array(0), $items(array($row(1)), $old, "- [ ] A\n- [ ] B"), 'one of the two is left: the tick stays on it');
	pg_assert_same(array(), $items(array($row(2)), $old, "- [ ] A"), 'an item that is gone takes its tick');
	pg_assert_same(array(0 => 0, 1 => 1), ws_checks_places($old, "- [ ] A\n- [ ] A"));
}

// A tick kept with its words is laid against the list as it is by then.
function test_ws_change_ticks_kept_as_a_list()
{
	$task = array('description' => "- [ ] A\n- [ ] B\n- [ ] C");
	$kept = ws_change_item_kept('task', array('name' => 'item_checked', 'from' => null, 'to' => array(0, 2)), $task);

	pg_assert_same(array('A', 'C'), $kept['from']);
	pg_assert_false(ws_change_item_moved('task', $kept, $task));
	pg_assert_false(ws_change_item_moved('task', $kept, array('description' => "- [ ] A\n- [ ] x\n- [ ] C")), 'an item it does not name changed');
	pg_assert_true(ws_change_item_moved('task', $kept, array('description' => "- [ ] New\n- [ ] A\n- [ ] B\n- [ ] C")), 'an item put above them');
	pg_assert_same('A · C', ws_change_item_show('task', $kept));

	$twins = array('description' => "- [ ] A\n- [ ] A");
	$second = ws_change_item_kept('task', array('name' => 'item_checked', 'from' => null, 'to' => array(1)), $twins);
	pg_assert_true(ws_change_item_moved('task', $second, array('description' => "- [ ] A\n- [ ] A\n- [ ] A")), 'one more equal item: which one it meant is not known');
}

function test_ws_task_whole_estimate_as_a_person_writes_it()
{
	foreach (array('90' => 90, '1.5 saat' => 90, '2 hours' => 120, '2h' => 120, '1 h 30 min' => 90, '45 dk' => 45, '0' => 0, '' => 0) as $text => $minutes) {
		pg_assert_same($minutes, ws_task_whole_minutes((string) $text), (string) $text);
	}

	pg_assert_same(null, ws_task_whole_minutes('soon'));
	pg_assert_same(null, ws_task_whole_minutes('2 parsecs'));
}

function test_ws_task_whole_refs_in_each_form()
{
	pg_assert_same(array('order:5', 'product:7'), ws_task_whole_refs(array('<#order:5>', array('type' => 'product', 'id' => 7), 'order:5')));
	pg_assert_same(array('order:5', 'product:7'), ws_task_whole_refs('<#order:5>, product:7'));
	pg_assert_same(array(), ws_task_whole_refs(''), 'none');
	pg_assert_same(null, ws_task_whole_refs(array('user:5')), 'a person is no record');
	pg_assert_same(null, ws_task_whole_refs(array('nothing')));
}

function test_ws_task_whole_field_values_by_name()
{
	$fields = array(
		array('id' => 3, 'name' => 'Budget', 'type' => 'number', 'options' => array('decimals' => 0)),
		array('id' => 4, 'name' => 'Stage', 'type' => 'status', 'options' => array('choices' => array(array('key' => 'c1', 'label' => 'Design', 'color' => 'gray')))),
	);

	pg_assert_same(array(3 => 500, 4 => 'c1'), ws_task_whole_field_values($fields, array('budget' => '500', '4' => 'design')), 'a field by its name, a choice by its label');
	pg_assert_same(array(3 => null), ws_task_whole_field_values($fields, array('3' => '')), 'an empty value clears');
	pg_assert_contains('Colour', ws_task_whole_field_values($fields, array('Colour' => 'x')));
	pg_assert_contains('Budget', ws_task_whole_field_values($fields, array('Colour' => 'x')), 'the fields there are');
}

// What the kind takes: the steps of a new task are reversible as its other
// fields, a channel is asked for every time.
function test_ws_change_types_task_whole()
{
	$types = pg_test_ws_change_types();
	$task = $types['task'];

	pg_assert_true(isset($task['create']['checklist']), 'a new task\'s steps');

	foreach (array('fields', 'refs', 'blocked_by', 'department_id', 'remind_minutes') as $name) {
		pg_assert_true(isset($task['fields'][$name]), $name);
	}

	pg_assert_same(array('ids', 'task'), array_slice($task['fields']['blocked_by'], 0, 2), 'so a new task may be named: new:a');
	pg_assert_same(2, ws_change_tier('task', 'create', array('title', 'checklist', 'labels', 'fields'), $types));
	pg_assert_same(3, ws_change_tier('task', 'create', array('title', 'checklist', 'channel_id'), $types));
}

// The check and the write are one rule, and the write goes through the
// functions of the task's own screen.
function test_ws_task_whole_writes_with_the_screens_functions()
{
	$create = pg_test_function_source('ws_task_whole_create');
	pg_assert_contains('ws_task_whole_new(', $create, 'checked again as it is written');
	pg_assert_contains('ws_task_create(', $create);
	pg_assert_contains('ws_task_delete(', $create, 'a part refused leaves no half task');

	$update = pg_test_function_source('ws_task_whole_update');
	pg_assert_contains('ws_task_whole_next(', $update);
	pg_assert_contains('ws_task_update(', pg_test_function_source('ws_task_whole_put'));
	pg_assert_contains('ws_task_whole_back(', $update, 'a part refused puts the others back');

	pg_assert_contains('ws_can_assign_to(', pg_test_function_source('ws_task_create_check'));
	pg_assert_contains('ws_task_whole_new(', pg_test_function_source('ws_ai_ws_task_check'));
}

function test_ws_task_whole_undo_keeps_what_changed()
{
	$before = array('title' => 'A', 'description' => "- [ ] a", 'ticks' => array(false), 'labels' => array());
	$after = array('title' => 'A', 'description' => "- [ ] a\n- [ ] b", 'ticks' => array(true, false), 'labels' => array());

	pg_assert_same(array('before' => array('description' => "- [ ] a", 'ticks' => array(false)), 'after' => array('description' => "- [ ] a\n- [ ] b", 'ticks' => array(true, false))),
		ws_task_whole_changed($before, $after));

	$row = array('record_type' => 'task', 'action' => 'update', 'record_id' => 5,
		'fields' => json_encode(array(array('name' => 'checklist_add', 'from' => '', 'to' => array('b')))),
		'snapshot' => json_encode(array('task_undo' => ws_task_whole_changed($before, $after))));
	$types = pg_test_ws_change_types();

	pg_assert_same('update', ws_agent_undo_reverse($row, $types)['action'], 'items added are taken back');
	pg_assert_same(null, ws_agent_undo_reverse(array('snapshot' => null) + $row, $types), 'a change that kept nothing is not');
	pg_assert_same('delete', ws_agent_undo_reverse(array('action' => 'create', 'fields' => json_encode(array(array('name' => 'checklist', 'to' => array('b')))),
		'snapshot' => json_encode(array('task_undo' => array('after' => $after)))) + $row, $types)['action'], 'a new task goes with its steps');
}

// The route takes the steps as a list, checked before a dry run stops it.
function test_ws_api_tasks_create_takes_a_checklist()
{
	foreach (ws_api_routes() as $route) {
		if ($route['id'] === 'workspace.tasks.create') {
			$params = array_column($route['params'], null, 'name');
			pg_assert_same('list', $params['checklist']['type']);
			pg_assert_same('string', $params['checklist']['of']);
		}
	}

	$body = pg_test_function_source('ws_api_tasks_create');
	pg_assert_true(strpos($body, "'checklist'") < strpos($body, 'api_dry_run_stop('), 'a dry run meets the same refusal');
}

// The assistant's tools: a task whole in one call.
function test_ws_ai_propose_task_whole()
{
	pg_assert_same(array(), ws_ai_task_whole_parts(array('title' => 'A', 'description' => 'x', 'priority' => 'high', 'new' => 'a', 'labels' => array())), 'a plain task stays one anybody in the channel opens');
	pg_assert_same(array('checklist', 'estimate'), ws_ai_task_whole_parts(array('title' => 'A', 'checklist' => array('b'), 'estimate' => '2h')));

	$fields = ws_ai_task_whole_fields(array('title' => 'A', 'checklist' => array('b'), 'estimate' => '2h', 'department' => 'Design', 'fields' => '{"Budget": 5}', 'new' => 'a'), 7);
	pg_assert_same(array('title' => 'A', 'checklist' => array('b'), 'estimate_minutes' => '2h', 'department_id' => 'Design', 'fields' => array('Budget' => 5)), $fields, 'a department\'s task is given to nobody');
	pg_assert_same(array(7), ws_ai_task_whole_fields(array('title' => 'A', 'column' => 'Doing'), 7)['assignees'], 'any other to the person who asked');

}

// A person who lives by another clock than the site's.
function test_ws_ai_person_clock_line()
{
	$now = gmmktime(9, 0, 0, 12, 24, 2026);

	pg_assert_same('', ws_ai_person_clock_line('Europe/Istanbul', 'Europe/Istanbul', $now));
	pg_assert_same('', ws_ai_person_clock_line('Asia/Riyadh', 'Europe/Istanbul', $now), 'another name of the same clock');
	pg_assert_contains('America/New_York, where it is 2026-12-24 04:00', ws_ai_person_clock_line('America/New_York', 'Europe/Istanbul', $now));
}
