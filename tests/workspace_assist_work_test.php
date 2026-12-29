<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the tasks, notes, scheduled actions, drafted posts and documents
 * of a "Complete with an assistant" flow box (includes/workspace/
 * assist_work.php, assist_making.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_tool_files.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_making.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_design.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_work.php');

ws_ai_cards_load();

// The windows' tools, said for a job nobody sits at.
function test_workspace_assist_work_words()
{
	$tool = function ($name, $description) {
		return $description;
	};
	$row = array('id' => 1, 'channel_id' => 5);
	$said = array(ws_ai_task_tool($tool, false), ws_ai_task_note_tool($tool), ws_scheduled_draft_ai_tool($tool), ws_ai_posts_tools($tool, $row, array('id' => 1))[2]);

	foreach ($said as $text) {
		pg_assert_true(ws_assist_work_words($text) !== $text, $text);

		foreach (array('under your answer', 'the person who asked', 'only when the request', 'one click') as $words) {
			pg_assert_same(false, strpos(ws_assist_work_words($text), $words), $words . ': ' . $text);
		}
	}
}

// A drafted post takes one of the run's places and is no picture (m1).
function test_workspace_assist_work_posts_count()
{
	$config = array(
		'made'  => array(array('id' => 'm1', 'token' => '', 'file_id' => 4, 'kind' => 'document', 'name' => 'Plan.md')),
		'posts' => array(array('id' => 'm1', 'token' => '', 'file_id' => 0, 'record_id' => 71, 'name' => 'Spring care', 'home' => 'Blog'), array('id' => 'm2', 'token' => 'x', 'file_id' => 0)),
	);
	$job = array('id' => 991, 'config' => json_encode(array('made_max' => 5) + $config));

	pg_assert_same(array(71), array_column(ws_assist_made_done($config, 'posts'), 'record_id'), 'one still being written is none yet');
	pg_assert_same(array(4, 4, 3), array(ws_assist_made_room($job, $config, 'made'), ws_assist_made_room($job, $config, 'posts'), ws_assist_made_room($job, $config, 'live_pages')), 'one number for all');
	$brief = ws_assist_made_brief($config);
	pg_assert_contains('m1: a document, Plan.md', $brief);
	pg_assert_contains('a draft post 71 in Blog, Spring care', $brief);
}

// A document is a Markdown file by its title, with its title as the heading.
function test_workspace_assist_work_document()
{
	$made = ws_assist_making_document(array('title' => 'Sales: week 5/6?', 'text' => "Up **4 %**."));
	pg_assert_same(array('Sales week 5 6.md', "# Sales: week 5/6?\n\nUp **4 %**.\n"), array($made['name'], $made['bytes']));
	pg_assert_same("# Own\n\nText\n", ws_assist_making_document(array('title' => 'x', 'text' => "# Own\n\nText"))['bytes'], 'a heading of its own stays the only one');
	pg_assert_same(lang('Document') . '.md', ws_assist_making_document(array('title' => '...', 'text' => 'Text'))['name']);
	pg_assert_true(isset(ws_assist_making_document(array('title' => 'x', 'text' => ' '))['error']));
	pg_assert_true(isset(ws_assist_making_document(array('title' => 'x', 'text' => str_repeat('a', WS_TALK_DOCUMENT_MAX + 1)))['error']));

	$row = ws_assist_made_row(array('kind' => 'document', 'file_id' => 4), array('name' => 'Plan.md', 'edit' => true), '');
	pg_assert_same(array('', '', lang('Document')), array($row['thumb'], $row['edit'], $row['line']), 'no thumbnail, no canvas');
	pg_assert_same(lang('A document'), ws_assist_made_row(array('kind' => 'document', 'file_id' => 4), null, 'right')['title']);
}

// Scheduled actions, drafted or waiting to be, are changes toward the limit.
function test_workspace_assist_work_limit()
{
	$state = array('proposals' => array('changes' => array('task:create:a' => array()), 'scheduled' => array(array())), 'scheduled_todo' => array('Every day'));
	pg_assert_same(3, ws_ai_changes_count(ws_assist_design_counted($state)));
	pg_assert_true(ws_assist_change_refusal(ws_assist_design_counted($state), 'flow:draft:new', 3) !== '');
	pg_assert_same('', ws_assist_change_refusal(ws_assist_design_counted($state), 'flow:draft:new', 4));
}

// The draft opens for whom it waits, is never approved, and says how it ended.
function test_workspace_assist_work_flow_row()
{
	$row = function ($state, $status, $entry, $error = '') {
		return ws_assist_work_flow_row($state, array('id' => 8, 'status' => $status, 'error' => $error), $entry);
	};
	$mine = array('record_label' => 'Every Monday', 'draft' => array('data' => array()), 'can_dismiss' => true, 'reason' => 'Choose a channel.');

	$waits = $row('waiting', 'pending', $mine);
	pg_assert_same(array('Every Monday', array('open-flow', 'dismiss'), null), array($waits['title'], $waits['buttons'], $waits['pill']));
	pg_assert_contains('Choose a channel.', $waits['line']);
	pg_assert_contains('data-ws-assist="open-flow" data-change="8"', ws_assist_card_row_html($waits, function () {
		return '';
	}));

	$other = $row('waiting', 'pending', array('record_label' => '', 'draft' => null));
	pg_assert_same(array(lang('A scheduled action'), array(), lang('Proposal')), array($other['title'], $other['buttons'], $other['pill']['label']), 'nothing of it for another reader');
	pg_assert_same(array(), $row('working', 'pending', $mine)['buttons']);
	pg_assert_same(lang('Opened as a flow'), $row('finished', 'applied', $mine)['pill']['label']);
	$closed = $row('finished', 'dismissed', $mine, 'Closed unanswered.');
	pg_assert_same(lang('Dismissed'), $closed['pill']['label']);
	pg_assert_contains('Closed unanswered.', $closed['line']);
}

// A reply that corrects one new task leaves the others waiting.
function test_workspace_assist_work_replaced()
{
	$task = function ($id, $title, $type = 'task') {
		return array('id' => $id, 'record_type' => $type, 'record_id' => 0, 'status' => 'pending', 'fields' => json_encode(array(array('name' => ($type === 'task') ? 'title' : 'task_id', 'to' => ($type === 'task') ? $title : array($title)))));
	};
	$pending = array($task(1, 'Call Ada'), $task(2, 'Order paper'), $task(3, 7, 'task_note'), $task(4, 9, 'task_note'));

	pg_assert_same(array(2), ws_assist_replaced_ids($pending, array($task(9, 'order paper '))));
	pg_assert_same(array(3), ws_assist_replaced_ids($pending, array($task(9, 7, 'task_note'))));
	pg_assert_same('', ws_assist_work_name('product_new', '[]'), 'one new record of another kind replaces the one waiting');
}

// A new record keeps its row once it has an id: its title, its state, Undo.
function test_workspace_assist_work_new_record_keeps_its_item()
{
	$items = array(array('record_type' => 'task', 'record_id' => 0), array('record_type' => 'task', 'record_id' => 5), array('record_type' => 'page', 'record_id' => 3));
	$of = function ($type, $id) use ($items) {
		return ws_assist_change_item(array('record_type' => $type, 'record_id' => $id), $items);
	};

	pg_assert_same(array('task:0', 'task:0', 'task:5'), array($of('task', 0), $of('task', 81), $of('task', 5)));
	pg_assert_same(array('page:3', 'page:4'), array($of('page', 3), $of('page', 4)), 'a record of its own is no new one');
	pg_assert_same('page:3', $of('translation', 3));
}

// A box lets a job open tasks where it may change them.
function test_workspace_assist_work_area()
{
	pg_assert_same('workspace', ws_assist_area_of('task', 'create'));
	pg_assert_same('workspace', ws_assist_area_of('task_note', 'create'));
	pg_assert_same('', ws_assist_area_of('', 'schedule'), 'a scheduled action names its area itself');
	pg_assert_true(ws_change_asks_always('', 'schedule', array()), 'and is never applied by the job');
}

// What a job made has no record as it is proposed: the boxes after it are
// given a row for each, with its name and its record once it is there.
function test_workspace_assist_work_items_each()
{
	$item = function ($type, $id, $title, $status) {
		return array('record_type' => $type, 'record_id' => $id, 'title' => $title, 'status' => $status, 'question' => '');
	};
	$change = function ($type, $id, $status, $fields, $action = 'create') {
		return array('record_type' => $type, 'record_id' => $id, 'action' => $action, 'status' => $status, 'fields' => json_encode($fields));
	};
	$items = array($item('page', 4, 'Contact', 'applied'), $item('task', 0, '', 'applied'), $item('product', 0, '', 'applied'));
	$raise = array('type' => 'product', 'action' => 'update', 'scope' => 'ids', 'ids' => array(4, 5), 'field' => 'price', 'fields' => array('price'), 'operation' => 'percent', 'value' => 10);
	$rows = ws_assist_work_items_each($items, array(
		$change('page', 4, 'applied', array(array('name' => 'title', 'to' => 'x')), 'update'),
		$change('task', 21, 'applied', array(array('name' => 'title', 'to' => 'Call Ada'))),
		$change('task', 0, 'dismissed', array(array('name' => 'title', 'to' => 'Order paper'))),
		$change('product', 0, 'applied', $raise, 'bulk'),
	));

	pg_assert_same(array(
		array('Contact', 4, 'applied'), array('Call Ada', 21, 'applied'), array(ws_change_types()['task']['label'], 0, 'rejected'), array(ws_bulk_summary_unnamed($raise, 2), 0, 'applied'),
	), array_map(function ($row) {
		return array($row['title'], $row['record_id'], $row['status']);
	}, $rows));
	pg_assert_same($items, ws_assist_work_items_each($items, array()));

	$data = ws_assist_result_data(array(), array_map(function ($row) {
		return array('state' => $row['status'], 'url' => '') + $row;
	}, $rows));
	pg_assert_same("Contact\nCall Ada\n" . ws_bulk_summary_unnamed($raise, 2), $data['titles']);
	pg_assert_contains(ws_change_types()['task']['label'] . ': ' . lang('Rejected'), $data['report']);

	// The run settles by them, and a reader of the run is given the same rows.
	foreach (array('ws_assist_step_settle', 'ws_assist_result_as_read') as $function) {
		pg_assert_contains('ws_assist_work_items_each(', pg_test_function_source($function), $function);
	}
}
