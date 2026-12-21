<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for sub-tasks (includes/workspace/subtasks.php): which item of a
 * task's own checklist each sub-task was made of, the ticks that follow the
 * sub-tasks, when the last one has closed, the tag drawn beside an item and
 * an item that follows its sub-task drawn closed to a press.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/refs.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/render.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/commands.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/interact.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/tasks.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/task_work.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/subtasks.php');

function test_workspace_subtasks_pair_items_by_words()
{
	$description = "Launch:\n- [ ] Write the text\n- [ ] Book the hall\n- [x] Write the text";
	$rows = array(
		array('id' => 151, 'description' => 'Book the hall', 'status' => 'doing'),
		array('id' => 152, 'description' => 'Write the text', 'status' => 'done'),
		array('id' => 153, 'description' => 'Order chairs', 'status' => 'todo'),
	);

	$items = ws_subtask_items($description, $rows);

	pg_assert_same(2, count($items), 'two items have a sub-task');
	pg_assert_same(151, (int) $items[1]['id'], 'by its words');
	pg_assert_same(152, (int) $items[0]['id'], 'the first item with the words');
	pg_assert_false(isset($items[2]), 'the second "Write the text" has none');

	// Changed words untie the item: the sub-task stays a task.
	pg_assert_same(array(), ws_subtask_items("- [ ] Book the big hall", $rows));
}

function test_workspace_subtasks_ticks_follow_the_subtask()
{
	$ticks = array(0 => true, 1 => true, 2 => false);
	$items = array(
		0 => array('id' => 151, 'status' => 'doing'),
		2 => array('id' => 152, 'status' => 'done'),
	);

	pg_assert_same(array(0 => false, 1 => true, 2 => true), ws_subtask_ticks($ticks, $items), 'a hand tick gives way to the sub-task\'s state');
}

// A cancelled sub-task unties its item: the item counts by its own tick. A
// reopened one is followed again; a done one ticks it.
function test_workspace_subtasks_cancelled_unties_the_item()
{
	$list = ws_checklist_items("- [ ] a\n- [x] b\n- [ ] c");

	pg_assert_same(1, ws_checklist_done_count($list, ws_subtask_ticks(array(), array(1 => array('status' => 'cancelled')))), 'as written, when nobody ticked it');
	pg_assert_same(array(0 => true, 1 => false), ws_subtask_ticks(array(0 => true, 1 => false), array(0 => array('status' => 'cancelled'))), 'the hand tick stands');
	pg_assert_same(array(0 => false), ws_subtask_ticks(array(0 => true), array(0 => array('status' => 'todo'))), 'reopened: follows again');
	pg_assert_same(array(0 => true), ws_subtask_ticks(array(0 => false), array(0 => array('status' => 'done'))), 'done: ticked');
	pg_assert_true(ws_subtask_follows(array('status' => 'waiting')));
	pg_assert_false(ws_subtask_follows(array('status' => 'cancelled')));
}

function test_workspace_subtasks_list_checks_of_a_cancelled_subtask()
{
	$own = array('checked' => true, 'name' => 'Ayşe', 'at' => 'now', 'user_id' => 7);
	$items = array(
		0 => array('id' => 151, 'status' => 'cancelled'),
		1 => array('id' => 152, 'status' => 'doing'),
		2 => array('id' => 153, 'status' => 'cancelled'),
	);
	$checks = ws_subtask_list_checks(array(0 => $own, 1 => $own), $items, array(151 => true, 152 => true, 153 => false));

	pg_assert_same($own, $checks[0], 'cancelled: its own tick, not locked');
	pg_assert_false(isset($checks[2]), 'cancelled and never ticked: drawn as written');
	pg_assert_true($checks[1]['locked'], 'open: locked');
	pg_assert_false($checks[1]['checked'], 'open: follows, the hand tick gives way');
	pg_assert_same('Follows T-152', $checks[1]['title']);

	$checks = ws_subtask_list_checks(array(0 => $own), array(0 => array('id' => 151, 'status' => 'todo')), array(151 => true));

	pg_assert_true($checks[0]['locked'], 'reopened: locked again');
	pg_assert_false($checks[0]['checked'], 'reopened: the tick comes from the status');

	// The tag stays beside the untied item, and the box takes a press.
	$tag = ws_subtask_tag_html(array('id' => 151, 'title' => 'Book the hall', 'status' => 'cancelled', 'due_date' => null), null, true);
	$html = ws_render_body("- [ ] Book the hall", array(), array(), true, null, array('tasks' => array(), 'html' => array(0 => $tag), 'make' => true, 'pill' => true));

	pg_assert_contains('ws-subtask-state is-cancelled', $html, 'the "Cancelled" tag stays');
	pg_assert_contains('data-ws-subtask="151"', $html, 'the T-n link stays');
	pg_assert_same(0, substr_count($html, ' disabled'), 'the box takes a press');
	pg_assert_same(0, substr_count($html, 'is-followed'), 'not drawn as followed');
}

function test_workspace_subtasks_all_closed()
{
	pg_assert_true(ws_subtasks_all_closed(array('done', 'cancelled')));
	pg_assert_false(ws_subtasks_all_closed(array('done', 'waiting')), 'one still open');
	pg_assert_false(ws_subtasks_all_closed(array()), 'no sub-task, nothing closed');
}

function test_workspace_subtasks_tag_and_followed_item()
{
	$row = array('id' => 151, 'title' => 'Book the hall', 'status' => 'done', 'due_date' => null);
	$tag = ws_subtask_tag_html($row, array('name' => 'Ayşe', 'avatar' => '/a.png'), true, '2026-12-04');

	pg_assert_contains('data-ws-subtask="151"', $tag);
	pg_assert_contains('ws-subtask-state is-done', $tag, 'a closed one shows its status');
	pg_assert_contains('src="/a.png"', $tag, 'the face');

	$hidden = ws_subtask_tag_html($row, null, false);

	pg_assert_false(strpos($hidden, '151') !== false, 'a reader who may not see it reads no number');

	$body = "- [ ] Book the hall\n- [ ] Order chairs";
	$checks = array(0 => array('checked' => true, 'name' => '', 'at' => '', 'locked' => true, 'title' => 'Follows T-151'));
	$html = ws_render_body($body, array(), $checks, true, null, array('tasks' => array(), 'html' => array(0 => $tag), 'make' => true, 'pill' => true));

	pg_assert_contains('is-followed', $html, 'the followed item');
	pg_assert_contains('title="Follows T-151"', $html);
	pg_assert_same(1, substr_count($html, ' disabled'), 'only the followed item takes no press');
	pg_assert_same(1, substr_count($html, 'data-ws-item-task="1"'), 'the other item offers the button');
	pg_assert_contains('ws-check-make-pill', $html, 'in words, as a pill');
	pg_assert_same(0, substr_count($html, 'ws-check-who'), 'no "who ticked" on the followed item');
}

function test_workspace_subtasks_row_end_part()
{
	$tag = ws_subtask_tag_html(array('id' => 151, 'title' => 'Book the hall', 'status' => 'todo', 'due_date' => null), null, true);
	$body = "- [ ] Book the hall\n- [ ] Order chairs";
	$html = ws_render_body($body, array(), array(), true, null, array('tasks' => array(), 'html' => array(0 => $tag), 'make' => true, 'pill' => true));

	pg_assert_same(1, substr_count($html, 'ws-check-make-pill'), 'the pill on the item without a task');
	pg_assert_same(1, substr_count($html, 'data-ws-item-more="1"'), '"⋯" beside the pill, for a screen that cannot point');
	pg_assert_contains('bi-three-dots', $html);
	pg_assert_contains('aria-label="Item actions"', $html);
	pg_assert_same(0, substr_count($html, 'data-ws-item-more="0"'), 'an item made into a task shows its tag, no "⋯"');
	pg_assert_contains('class="ws-check-task"', $html);

	// A reader who may not change the task: no end part.
	$html = ws_render_body($body, array(), array(), false, null, array('tasks' => array(), 'html' => array(), 'make' => false, 'pill' => true));

	pg_assert_same(0, substr_count($html, 'data-ws-item-task'), 'no pill');
	pg_assert_same(0, substr_count($html, 'data-ws-item-more'), 'no "⋯"');

	// A channel message's checklist keeps its icon button and gets no "⋯".
	$html = ws_render_body($body, array(), array(), true, null, array('tasks' => array(), 'make' => true));

	pg_assert_same(2, substr_count($html, 'data-ws-item-task'));
	pg_assert_same(0, substr_count($html, 'data-ws-item-more'));
}

function test_workspace_subtasks_parent_counts_again_when_the_words_change()
{
	$sub = array('id' => 152, 'parent_task_id' => 151, 'description' => 'Write the text');

	pg_assert_same(151, ws_subtask_parent_to_count($sub, array('description' => 'Write the long text')), 'new words untie the item: the parent counts again');
	pg_assert_same(0, ws_subtask_parent_to_count($sub, array('description' => 'Write the text')), 'the same words keep the tie');
	pg_assert_same(0, ws_subtask_parent_to_count($sub, array('title' => 'Text')), 'the description unchanged');
	pg_assert_same(0, ws_subtask_parent_to_count(array('id' => 151, 'parent_task_id' => 0, 'description' => 'a'), array('description' => 'b')), 'a task with no parent');
}
