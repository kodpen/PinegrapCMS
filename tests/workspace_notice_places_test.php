<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for where a Workspace notification is counted in the list of the main
 * menu (includes/workspace/notice_places.php): a channel's lines on its row,
 * a discussion's on its row or its parent's, the rest left out, and the sum;
 * a line with no channel on the tools dock's cell of the screen it opens, and
 * what reads it.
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
require_once(__DIR__ . '/helpers/source_reader.php');

// The list's rows as ws_channels_for() and ws_threads_for() give them.
function workspace_notice_places_test_rows($ids)
{
	return array_map(function ($id) {
		return array('id' => $id, 'name' => 'row ' . $id);
	}, $ids);
}

function test_workspace_notice_places_counts_a_channel_on_its_row()
{
	// Channel 3 is public and not joined: ws_channels_for() still lists it.
	$places = ws_notice_places(array(3 => 2, 4 => 1), workspace_notice_places_test_rows(array(3, 4, 5)), array(), array());

	pg_assert_same(array(3 => 2, 4 => 1), $places['channels']);
	pg_assert_same(array(), $places['threads']);
	pg_assert_same(3, $places['sum']);
}

function test_workspace_notice_places_counts_a_listed_discussion_on_its_row()
{
	$places = ws_notice_places(array(20 => 4), workspace_notice_places_test_rows(array(3)), workspace_notice_places_test_rows(array(20)), array(20 => 3));

	pg_assert_same(array(20 => 4), $places['threads'], 'the discussion of "My discussions" holds its own count');
	pg_assert_same(array(), $places['channels'], 'not its parent as well');
	pg_assert_same(4, $places['sum']);
}

function test_workspace_notice_places_counts_an_unlisted_discussion_on_its_parent()
{
	// A mention inside a discussion the reader is no member of.
	$places = ws_notice_places(array(3 => 1, 21 => 2), workspace_notice_places_test_rows(array(3)), array(), array(21 => 3));

	pg_assert_same(array(3 => 3), $places['channels'], 'the parent row adds it to its own');
	pg_assert_same(3, $places['sum']);
}

function test_workspace_notice_places_leaves_out_a_line_without_a_place()
{
	// 22: a discussion whose parent is archived or a mailbox room (not a row);
	// 9: a channel the list does not draw; 23: no parent known.
	$places = ws_notice_places(array(22 => 1, 9 => 5, 23 => 1, 3 => 1), workspace_notice_places_test_rows(array(3)), array(), array(22 => 8));

	pg_assert_same(array(3 => 1), $places['channels']);
	pg_assert_same(array(), $places['threads']);
	pg_assert_same(1, $places['sum'], 'the sum is only what was placed');
}

function test_workspace_notice_places_sum_is_the_total_of_both_maps()
{
	$places = ws_notice_places(
		array(3 => 2, 4 => 1, 20 => 3, 21 => 4, 22 => 7),
		workspace_notice_places_test_rows(array(3, 4)),
		workspace_notice_places_test_rows(array(20)),
		array(21 => 4, 22 => 99)
	);

	pg_assert_same(array_sum($places['channels']) + array_sum($places['threads']), $places['sum']);
	pg_assert_same(10, $places['sum']);
}

function test_workspace_notice_places_takes_an_empty_input()
{
	pg_assert_same(array('channels' => array(), 'threads' => array(), 'tools' => array(), 'sum' => 0), ws_notice_places(array(), array(), array(), array()));
	pg_assert_same(array('channels' => array(), 'threads' => array(), 'tools' => array(), 'sum' => 0), ws_notice_places(array(3 => 1), array(), array(), array()), 'no rows, no place');
}

function test_workspace_notice_places_reads_ids_given_as_strings()
{
	$places = ws_notice_places(
		array('3' => '2', '21' => '1'),
		array(array('id' => '3')),
		array(),
		array('21' => '3')
	);

	pg_assert_same(array(3 => 3), $places['channels']);
	pg_assert_same(3, $places['sum']);
}

// No viewer in the team: every row carries 0 and nothing is read.
function test_workspace_notice_apply_gives_every_row_its_count()
{
	$applied = ws_notice_apply(array('id' => 5, 'member' => false), workspace_notice_places_test_rows(array(3)), workspace_notice_places_test_rows(array(20)));

	pg_assert_same(0, $applied['channels'][0]['notices']);
	pg_assert_same(0, $applied['threads'][0]['notices']);
	pg_assert_same('row 3', $applied['channels'][0]['name'], 'the row keeps its fields');
	pg_assert_same(0, $applied['sum']);
}

// The parents are read in one query, only for the ids in neither list; the
// menu's count is one bounded COUNT(*) on the same rule ws_channels_for()
// draws with.
function test_workspace_notice_queries_are_bounded()
{
	$apply = pg_test_function_source('ws_notice_apply');

	pg_assert_same(1, substr_count($apply, 'db_items('), 'one read of the parents');
	pg_assert_contains('if (!empty($missing) && ws_threads_ready())', $apply, 'only when a line has no row');
	pg_assert_same(1, substr_count(pg_test_function_source('ws_notice_lines'), 'db_items('), 'one grouped read of the lines');
	pg_assert_contains('GROUP BY channel_id', pg_test_function_source('ws_notice_lines'));

	$count = pg_test_function_source('ws_notice_count');

	pg_assert_same(1, substr_count($count, 'db_value('), 'one count');
	pg_assert_contains('static $cache', $count);
	pg_assert_contains('ws_notice_channel_count_sql(', $count);

	$count = pg_test_function_source('ws_notice_channel_count_sql');

	pg_assert_contains("p.archived_at = 0 AND p.kind NOT IN ('thread', 'mailbox', 'direct', 'assistant')", $count, 'no archived channel, mailbox room, direct message or talk with an assistant');
	pg_assert_contains("(p.kind = 'public' OR m.user_id IS NOT NULL)", $count, 'public, or the reader is a member');
	pg_assert_contains('i.read_at = 0 AND i.channel_id > 0', $count, 'unread lines of a channel only');
}

/* ---------------------------------------------------------------------------
   The tools dock's cells
   --------------------------------------------------------------------------- */

// A line with no channel as ws_notice_tool_lines() groups it.
function workspace_notice_places_test_line($kind, $count = 1, $task_id = 0, $note_id = 0, $flow_id = 0)
{
	return array('kind' => $kind, 'task_id' => $task_id, 'note_id' => $note_id, 'flow_id' => $flow_id, 'lines_count' => $count);
}

// Every cell the list can draw.
function workspace_notice_places_test_cells()
{
	return array('tasks' => true, 'notes' => true, 'wtables' => true, 'flows' => true, 'calendar' => true, 'my_calendar' => true, 'board' => true, 'timeline' => true);
}

function workspace_notice_places_test_tools(array $lines, $cells = null, $kinds = null)
{
	return ws_notice_places(array(), array(), array(), array(), $lines, ($cells === null) ? workspace_notice_places_test_cells() : $cells, $kinds)['tools'];
}

function test_workspace_notice_places_counts_a_line_on_its_cell()
{
	$tools = workspace_notice_places_test_tools(array(
		workspace_notice_places_test_line('wtable_shared', 2),
		workspace_notice_places_test_line('meeting_soon'),
		workspace_notice_places_test_line('plan_reminder', 3),
	));

	pg_assert_same(array('wtables' => 2, 'calendar' => 1, 'my_calendar' => 3), $tools, 'a line that names no record counts one');
}

function test_workspace_notice_places_counts_a_task_once()
{
	$tools = workspace_notice_places_test_tools(array(
		workspace_notice_places_test_line('assigned', 1, 7),
		workspace_notice_places_test_line('task_note', 2, 7),
		workspace_notice_places_test_line('task_reminder', 1, 9),
		// A task kind that names no task has no row to stand on.
		workspace_notice_places_test_line('task_overdue', 4, 0),
	));

	pg_assert_same(array('tasks' => 2), $tools, 'two tasks, however many lines');
}

function test_workspace_notice_places_counts_a_note_once_and_a_group_line_by_line()
{
	$tools = workspace_notice_places_test_tools(array(
		workspace_notice_places_test_line('note_shared', 1, 0, 12),
		workspace_notice_places_test_line('note_updated', 3, 0, 12),
		// The note is gone: the line is read with the screen, one each.
		workspace_notice_places_test_line('note_updated', 2, 0, 0),
		workspace_notice_places_test_line('note_group_shared', 1),
	));

	pg_assert_same(array('notes' => 4), $tools, 'one note, two lines whose note is gone, one group');
}

function test_workspace_notice_places_counts_a_finished_run_by_its_flow()
{
	$tools = workspace_notice_places_test_tools(array(
		workspace_notice_places_test_line('flow_finished', 3, 0, 0, 4),
		workspace_notice_places_test_line('flow_finished', 1, 0, 0, 5),
		// The run or its flow is gone.
		workspace_notice_places_test_line('flow_finished', 2, 0, 0, 0),
		workspace_notice_places_test_line('flow_shared', 1),
	));

	pg_assert_same(array('flows' => 5), $tools, 'two flows, two lines without one, one shared');
}

function test_workspace_notice_places_leaves_out_a_cell_not_drawn()
{
	$lines = array(
		workspace_notice_places_test_line('note_shared', 1, 0, 12),
		workspace_notice_places_test_line('flow_shared', 1),
		workspace_notice_places_test_line('assigned', 1, 7),
	);
	$places = ws_notice_places(array(), array(), array(), array(), $lines, array('tasks' => true));

	pg_assert_same(array('tasks' => 1), $places['tools'], 'notes and flows are off: their lines stay in the bell');
	pg_assert_same(1, $places['sum']);
	pg_assert_same(array(), workspace_notice_places_test_tools($lines, array()), 'no cell, no count');
}

function test_workspace_notice_places_leaves_a_mail_line_in_the_bell()
{
	$tools = workspace_notice_places_test_tools(array(
		workspace_notice_places_test_line('mail_customer', 2),
		workspace_notice_places_test_line('mail_remind'),
		workspace_notice_places_test_line('scheduled_message'),
		workspace_notice_places_test_line('a_kind_nobody_writes'),
	));

	pg_assert_same(array(), $tools);
}

// A failed scheduled action opens the flow list where Flows lists the
// reader's scheduled actions, else the scheduled screen, which is no cell.
function test_workspace_notice_places_places_a_failed_action_by_its_list()
{
	$lines = array(workspace_notice_places_test_line('scheduled_failed', 2));

	pg_assert_same(array('flows' => 2), workspace_notice_places_test_tools($lines, null, ws_notice_tool_kinds(true)));
	pg_assert_same(array(), workspace_notice_places_test_tools($lines, null, ws_notice_tool_kinds(false)));
}

function test_workspace_notice_places_sum_holds_the_cells()
{
	$places = ws_notice_places(
		array(3 => 2, 20 => 1),
		workspace_notice_places_test_rows(array(3)),
		workspace_notice_places_test_rows(array(20)),
		array(),
		array(workspace_notice_places_test_line('assigned', 2, 7), workspace_notice_places_test_line('wtable_shared', 1)),
		workspace_notice_places_test_cells()
	);

	pg_assert_same(array('tasks' => 1, 'wtables' => 1), $places['tools']);
	pg_assert_same(5, $places['sum'], 'two on the channel, one on the discussion, two on the cells');
	pg_assert_same(array_sum($places['channels']) + array_sum($places['threads']) + array_sum($places['tools']), $places['sum']);
}

// No viewer in the team: every cell carries 0, and the cells given keep
// their fields.
function test_workspace_notice_apply_gives_every_cell_its_count()
{
	$tools = array(
		array('key' => 'tasks', 'label' => 'My Tasks'),
		array('key' => 'board', 'label' => 'Planning Board'),
	);
	$applied = ws_notice_apply(array('id' => 5, 'member' => false), array(), array(), $tools);

	pg_assert_same(0, $applied['tools'][0]['notices']);
	pg_assert_same(0, $applied['tools'][1]['notices']);
	pg_assert_same('My Tasks', $applied['tools'][0]['label']);
	pg_assert_same(array('tasks' => 0), $applied['tool_notices'], 'only a cell a notification can count on');
	pg_assert_same(0, $applied['sum']);
}

// Every kind ws_notify() is called with under pinegrap/, read from the
// calls' second argument (both sides of a kind chosen in the call).
function workspace_notice_places_test_notify_kinds()
{
	$kinds = array();
	$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(PG_FUNCTIONS_DIR, FilesystemIterator::SKIP_DOTS));

	foreach ($files as $file) {
		if (substr($file->getFilename(), -4) !== '.php') {
			continue;
		}

		$code = (string) pg_test_read_source($file->getPathname());

		if (strpos($code, 'ws_notify(') === false) {
			continue;
		}

		$tokens = token_get_all($code);
		$total = count($tokens);

		for ($i = 0; $i < $total; $i++) {
			if (!is_array($tokens[$i]) || ($tokens[$i][0] !== T_STRING) || ($tokens[$i][1] !== 'ws_notify')) {
				continue;
			}

			// Not the definition.
			$back = $i - 1;

			while (($back >= 0) && is_array($tokens[$back]) && ($tokens[$back][0] === T_WHITESPACE)) {
				$back--;
			}

			if (($back >= 0) && is_array($tokens[$back]) && ($tokens[$back][0] === T_FUNCTION)) {
				continue;
			}

			$depth = 0;
			$argument = 0;

			for ($j = $i + 1; $j < $total; $j++) {
				$text = is_array($tokens[$j]) ? $tokens[$j][1] : $tokens[$j];

				if (in_array($text, array('(', '[', '{'), true)) {
					$depth++;
				} elseif (in_array($text, array(')', ']', '}'), true)) {
					$depth--;

					if ($depth === 0) {
						break;
					}
				} elseif (($text === ',') && ($depth === 1)) {
					$argument++;
				} elseif (($argument === 1) && ($depth === 1) && is_array($tokens[$j]) && ($tokens[$j][0] === T_CONSTANT_ENCAPSED_STRING)) {
					$kinds[trim($text, '\'"')] = true;
				}
			}
		}
	}

	ksort($kinds);

	return array_keys($kinds);
}

// Every kind written has its place: a cell, or the bell alone (''). A new
// kind placed nowhere fails here.
function test_workspace_notice_tool_kinds_place_every_kind_written()
{
	$written = workspace_notice_places_test_notify_kinds();
	$kinds = ws_notice_tool_kinds();

	pg_assert_true(count($written) > 30, 'the calls were found (' . count($written) . ')');
	pg_assert_true(in_array('mail_no_answer', $written, true) && in_array('mail_remind', $written, true), 'both sides of a kind chosen in the call');

	foreach ($written as $kind) {
		pg_assert_true(array_key_exists($kind, $kinds), 'ws_notice_tool_kinds() places ' . $kind);
	}

	foreach ($kinds as $kind => $key) {
		pg_assert_true(($key === '') || isset(ws_notice_tool_cells()[$key]), $kind . ' counts on a cell that can count');
	}

	// The note kinds that name a note are the ones opening it reads.
	foreach (ws_note_inbox_kinds() as $kind) {
		pg_assert_same('notes', $kinds[$kind] ?? null, $kind . ' is read by opening its note');
	}
}

// What each cell's screen reads when it is opened; My Tasks reads nothing,
// each task does.
function test_workspace_notice_tool_read_kinds_per_cell()
{
	pg_assert_same(array('always' => array('note_group_shared'), 'gone' => array('note_shared', 'note_updated', 'note_answer', 'note_answer_ai', 'note_group_added')), ws_notice_tool_read_kinds('notes'));
	pg_assert_same(array('always' => array('flow_shared', 'flows_stopped', 'flow_taken_over', 'scheduled_failed'), 'gone' => array('flow_finished')), ws_notice_tool_read_kinds('flows'));
	pg_assert_same(array('always' => array('flow_shared', 'flows_stopped', 'flow_taken_over'), 'gone' => array('flow_finished')), ws_notice_tool_read_kinds('flows', false), 'a failed action is the scheduled screen\'s');
	pg_assert_same(array('always' => array('wtable_shared', 'wtable_taken'), 'gone' => array()), ws_notice_tool_read_kinds('wtables'));
	pg_assert_same(array('always' => array('meeting_soon', 'leave_entered', 'leave_changed', 'leave_removed'), 'gone' => array()), ws_notice_tool_read_kinds('calendar'));
	pg_assert_same(array('always' => array('plan_reminder'), 'gone' => array()), ws_notice_tool_read_kinds('my_calendar'));
	pg_assert_same(array('always' => array(), 'gone' => array()), ws_notice_tool_read_kinds('tasks'));

	// Every kind a screen reads counts on that screen's cell, and every
	// kind of a cell is read by its screen or its record.
	$kinds = ws_notice_tool_kinds();

	foreach (array('notes', 'flows', 'wtables', 'calendar', 'my_calendar') as $key) {
		$read = ws_notice_tool_read_kinds($key);
		$all = array_merge($read['always'], $read['gone']);

		foreach ($all as $kind) {
			pg_assert_same($key, $kinds[$kind], $kind . ' is read on ' . $key);
		}

		foreach ($kinds as $kind => $cell) {
			if ($cell === $key) {
				pg_assert_true(in_array($kind, $all, true), $kind . ' has a reader on ' . $key);
			}
		}
	}
}

// The menu's count names the same kinds as the list's places.
function test_workspace_notice_tool_count_sql_names_the_same_kinds()
{
	$kinds = ws_notice_tool_kinds();
	$sql = ws_notice_tool_count_sql(5, workspace_notice_places_test_cells(), $kinds, array('note' => true, 'flow' => true));

	foreach ($kinds as $kind => $key) {
		if ($key === '') {
			pg_assert_false(strpos($sql, "'" . $kind . "'") !== false, $kind . ' stays out of the count');
		} else {
			pg_assert_contains("'" . $kind . "'", $sql, $kind . ' is counted');
		}
	}

	pg_assert_contains("i.user_id = '5' AND i.read_at = 0 AND i.channel_id = 0", $sql, 'unread lines with no channel');
	pg_assert_contains('COUNT(DISTINCT IF(', $sql, 'records, not lines');
	pg_assert_contains('i.task_id > 0, i.task_id', $sql);
	pg_assert_contains('LEFT JOIN ws_notes nt ON nt.id = i.note_id', $sql);
	pg_assert_contains('LEFT JOIN ws_flows f ON f.id = r.flow_id AND f.binned_at = 0', $sql);

	$tasks = ws_notice_tool_count_sql(5, array('tasks' => true), $kinds, array('note' => true, 'flow' => true));

	pg_assert_false(strpos($tasks, "'note_shared'") !== false, 'a cell not drawn is not counted');
	pg_assert_same('', ws_notice_tool_count_sql(5, array('board' => true), $kinds, array()), 'nothing to count');

	$count = pg_test_function_source('ws_notice_count');

	pg_assert_contains('ws_notice_tool_count_sql(', $count, 'the menu adds the cells');
	pg_assert_contains('ws_notice_tool_kinds(', $count);
	pg_assert_same(1, substr_count(pg_test_function_source('ws_notice_tool_lines'), 'db_items('), 'one grouped read of the lines with no channel');
	pg_assert_contains("i.channel_id = 0\n        GROUP BY i.kind, i.task_id", pg_test_function_source('ws_notice_tool_lines'));
}

// What reads a cell's line: the record opened, or the cell's screen opened
// (its first load, never its poll), each through the bell's own read.
function test_workspace_notice_readers_are_where_the_record_or_screen_opens()
{
	$actions = pg_test_function_source('ws_handle_action');
	$case = function ($name, $next) use ($actions) {
		$part = substr($actions, strpos($actions, "case '" . $name . "':"));

		return substr($part, 0, strpos($part, "case '" . $next . "':"));
	};

	pg_assert_contains("ws_inbox_mark_task_read(\$viewer['id'], \$task['id']);", $case('ws_task_get', 'ws_task_check'), 'a task opened');
	pg_assert_contains("ws_notice_flow_read((int) \$viewer['id'], (int) \$flow['id']);", $case('ws_flow_get', 'ws_flow_from_draft'), 'a flow opened');
	pg_assert_contains("if (!\$runnable && ws_enabled()) {\n                ws_notice_tool_read(\$viewer, 'flows');", $case('ws_flow_list', 'ws_flow_get'), 'the flow list, not the composer\'s list of runnable flows');
	pg_assert_contains("if (!empty(\$request['screen'])) {\n                ws_notice_tool_read(\$viewer, 'notes');", $case('ws_notes', 'ws_note_groups'), 'the notes screen\'s first load only');
	pg_assert_contains("ws_notice_tool_read(\$viewer, 'calendar');", $case('ws_calendar', 'ws_my_calendar'));
	pg_assert_contains("ws_notice_tool_read(\$viewer, 'my_calendar');", $case('ws_my_calendar', 'ws_personal_plan_get'));
	pg_assert_contains("ws_notice_tool_read(\$viewer, 'wtables');", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/workspace_wtables.php'), 'the Data screen');
	pg_assert_false(strpos($case('ws_bootstrap', 'ws_side'), 'ws_notice_tool_read(') !== false, 'the start-up reads nothing');
	pg_assert_false(strpos($case('ws_side', 'ws_channels'), 'ws_notice_tool_read(') !== false, 'nor the list');

	pg_assert_contains('ws_inbox_mark_task_read(', pg_test_function_source('ws_api_tasks_get'), 'the API\'s read of one task');
	pg_assert_contains('ws_notice_flow_read(', pg_test_function_source('ws_api_flows_get'), 'and of one flow');
	pg_assert_contains('ws_inbox_mark_read($user_id, $ids);', pg_test_function_source('ws_notice_tool_read'), 'the bell is read with it');
	pg_assert_contains('ws_inbox_mark_read($user_id, $ids);', pg_test_function_source('ws_notice_flow_read'));

	// The notes screen's poll asks without the flag.
	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace.js');

	pg_assert_contains("api('ws_notes', { search: search, screen: opened ? 1 : 0 })", $js);
	pg_assert_same(1, substr_count($js, 'loadList(true)'), 'opened once');
}

/* ---------------------------------------------------------------------------
   The records a cell counts, found on its screen
   --------------------------------------------------------------------------- */

// The records ws_notice_records() hands the screens are as many as the cell
// says, for the same lines: a task, a note and a flow once each.
function test_workspace_notice_records_match_the_cell_counts()
{
	$lines = array(
		workspace_notice_places_test_line('assigned', 1, 7),
		workspace_notice_places_test_line('task_note', 2, 7),
		workspace_notice_places_test_line('completed', 1, 9),
		workspace_notice_places_test_line('task_overdue', 1, 0),
		workspace_notice_places_test_line('note_updated', 3, 0, 4),
		workspace_notice_places_test_line('note_shared', 1, 0, 4),
		workspace_notice_places_test_line('flow_finished', 2, 0, 0, 11),
		workspace_notice_places_test_line('flow_finished', 1, 0, 0, 12),
		workspace_notice_places_test_line('mail_customer', 4, 7),
	);
	$cells = workspace_notice_places_test_cells();
	$kinds = ws_notice_tool_kinds();
	$sorted = ws_notice_tool_sort($lines, $cells, $kinds);
	$counts = ws_notice_tool_counts($lines, $cells, $kinds);

	pg_assert_same(array(7 => 3, 9 => 1), $sorted['records']['tasks'], 'a task once, with its own lines; a line of no task and an e-mail nowhere');
	pg_assert_same(array(4 => 4), $sorted['records']['notes']);
	pg_assert_same(array(11 => 2, 12 => 1), $sorted['records']['flows']);
	pg_assert_same(array(), $sorted['plain'], 'every line here names a record');

	foreach (array('tasks', 'notes', 'flows') as $key) {
		pg_assert_same($counts[$key], count($sorted['records'][$key]), 'the ' . $key . ' rows marked are the number on the cell');
	}
}

function test_workspace_notice_records_keep_out_a_cell_not_drawn_and_plain_lines()
{
	$lines = array(
		workspace_notice_places_test_line('note_group_shared', 2),
		workspace_notice_places_test_line('flow_shared'),
		workspace_notice_places_test_line('flow_finished', 1, 0, 0, 0),
		workspace_notice_places_test_line('assigned', 1, 5),
	);
	$sorted = ws_notice_tool_sort($lines, array('notes' => true, 'flows' => true), ws_notice_tool_kinds());

	pg_assert_same(array('tasks' => array(), 'notes' => array(), 'flows' => array()), $sorted['records'], 'no record named, and My Tasks not drawn');
	pg_assert_same(array('notes' => 2, 'flows' => 2), $sorted['plain'], 'counted line by line on the cell, with no row to mark');
}

function test_workspace_notice_mark_rows_names_each_row_with_its_lines()
{
	$rows = ws_notice_mark_rows(array(array('id' => 7), array('id' => '9'), array('id' => 3)), array(7 => 3, 9 => 1));

	pg_assert_same(array(3, 1, 0), array_column($rows, 'notice'));
}

// The Notes list marks a note from ws_note_news_map(), which reads the kinds
// of ws_note_inbox_kinds(): every Notes kind that names a note is among them.
function test_workspace_notice_records_of_notes_are_the_notes_list_dot()
{
	$named = array();

	foreach (ws_notice_tool_kinds() as $kind => $key) {
		if (($key === 'notes') && ($kind !== 'note_group_shared')) {
			$named[] = $kind;
		}
	}

	sort($named);
	$read = ws_note_inbox_kinds();
	sort($read);

	pg_assert_same($named, $read);
}

function test_workspace_notice_records_reach_my_tasks_and_the_flow_list()
{
	$actions = pg_test_function_source('ws_handle_action');
	$tasks = substr($actions, strpos($actions, "case 'ws_tasks':"));
	$tasks = substr($tasks, 0, strpos($tasks, "case 'ws_board':"));
	$flows = substr($actions, strpos($actions, "case 'ws_flow_list':"));
	$flows = substr($flows, 0, strpos($flows, "case 'ws_flow_get':"));

	pg_assert_contains("\$noticed_lines = ws_notice_records(\$viewer)['tasks'];", $tasks);
	pg_assert_contains('$tasks = ws_notice_mark_rows($tasks, $noticed_lines);', $tasks, 'a dot on a row of the date groups and of the board');
	pg_assert_contains("'scope'  => 'all',\n                'status' => 'all',\n                'ids'    => array_keys(\$noticed_lines),", $tasks, 'the group holds them whatever the view, the state or the filters');
	pg_assert_contains("'noticed'        => \$noticed,", $tasks);
	pg_assert_true(strpos($tasks, '$board = ') > strpos($tasks, 'ws_notice_mark_rows($tasks'), 'the board is built from the marked rows');
	pg_assert_contains("'notice'         => (int) (\$brief['notice'] ?? 0),", pg_test_function_source('ws_channel_board_task_card'));
	pg_assert_contains("\$noticed = ws_notice_records(\$viewer)['flows'];", $flows);
	pg_assert_contains('$all = ws_flows_rows_merge($rows, $closed);', $flows, 'every row of the list');
	pg_assert_contains('}, $all), $noticed)));', $flows, 'each of them marked');

	// ws_tasks_list() keeps its rule of who may see a task for the ids.
	$list = pg_test_function_source('ws_tasks_list');

	pg_assert_contains('$narrowed = ws_tasks_filters_sql($filters);', $list, 'the ids are read by the shared filters');
	pg_assert_contains("\$where[] = empty(\$only) ? '0 = 1' : \"t.id IN (\" . implode(',', \$only) . \")\";", pg_test_function_source('ws_tasks_filters_sql'));
	pg_assert_contains('if (!ws_can_see_task($viewer, $row, $assignees[$task_id] ?? array())) {', $list);
}
