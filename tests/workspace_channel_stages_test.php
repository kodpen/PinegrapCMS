<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a channel's own board columns (includes/workspace/
 * channel_stages.php): the five defaults, the column a task stands in, where
 * a new column goes, who takes a deleted column's tasks, the add, change,
 * move and delete rules, and the column fields of a task event.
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

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

if (!defined('PG_INIT_LOADED')) {
	define('PG_INIT_LOADED', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');

function ws_stages_test_statuses()
{
	return array('todo' => 'To do', 'doing' => 'In progress', 'waiting' => 'Waiting', 'done' => 'Done', 'cancelled' => 'Cancelled');
}

// A board: To do | Building, Review (doing) | Waiting | Shipped, Archived (done) | Cancelled.
function ws_stages_test_board()
{
	$rows = array(
		array(11, 'To do', 'todo'),
		array(12, 'Building', 'doing'),
		array(13, 'Review', 'doing'),
		array(14, 'Waiting', 'waiting'),
		array(15, 'Shipped', 'done'),
		array(16, 'Archived', 'done'),
		array(17, 'Cancelled', 'cancelled'),
	);
	$out = array();

	foreach ($rows as $position => $row) {
		$out[] = array('id' => $row[0], 'name' => $row[1], 'status' => $row[2], 'position' => $position, 'tone' => 'gray', 'work_limit' => 0);
	}

	return $out;
}

function test_workspace_channel_stages_defaults()
{
	$rows = ws_channel_stages_defaults(ws_stages_test_statuses());

	pg_assert_same(5, count($rows), 'one column a status');
	pg_assert_same(array('todo', 'doing', 'waiting', 'done', 'cancelled'), array_column($rows, 'status'), 'in the order of the statuses');
	pg_assert_same(array(0, 0, 0, 0, 0), array_column($rows, 'id'), 'not written yet');
	pg_assert_same('In progress', $rows[1]['name'], 'named as the status');
	pg_assert_same(array('gray', 'blue', 'amber', 'teal', 'rose'), array_column($rows, 'tone'), 'toned as the drawer\'s status pill');
	pg_assert_same(8, count(ws_channel_stage_tones()), 'the eight tones');
}

function test_workspace_channel_stages_sorted()
{
	$rows = array(
		array('id' => 3, 'position' => 1),
		array('id' => 2, 'position' => 0),
		array('id' => 1, 'position' => 1),
	);

	pg_assert_same(array(2, 1, 3), array_column(ws_channel_stages_sorted($rows), 'id'), 'by position, then by id');
}

function test_workspace_channel_stages_of_task()
{
	$board = ws_stages_test_board();

	pg_assert_same(12, ws_channel_stage_of_task($board, 'doing', 0)['id'], 'stage 0 reads as the first column of the status');
	pg_assert_same(13, ws_channel_stage_of_task($board, 'doing', 13)['id'], 'its own column');
	pg_assert_same(15, ws_channel_stage_of_task($board, 'done', 13)['id'], 'a column of another status gives way to the status\'s first');
	pg_assert_same(11, ws_channel_stage_of_task($board, 'todo', 99)['id'], 'a deleted column too');
	pg_assert_same(16, ws_channel_stage_of_task($board, 'done', 16)['id'], 'a second Done column holds its tasks');
	pg_assert_same(null, ws_channel_stage_of_task(array(), 'todo', 0), 'no column on a channel that made none');
}

function test_workspace_channel_stages_find()
{
	$board = ws_stages_test_board();

	pg_assert_same('Review', ws_channel_stage_find($board, 13)['name'], 'by id');
	pg_assert_same('Review', ws_channel_stage_find($board, '13')['name'], 'by id as text');
	pg_assert_same('Shipped', ws_channel_stage_find($board, 'done')['name'], 'a status names its first column');
	pg_assert_same(null, ws_channel_stage_find($board, 0), 'no column 0');
	pg_assert_same(null, ws_channel_stage_find($board, 'nope'), 'no such status');
	pg_assert_same('Waiting', ws_channel_stage_find(ws_channel_stages_defaults(ws_stages_test_statuses()), 'waiting')['name'], 'the defaults by status');
}

function test_workspace_channel_stages_insert_at()
{
	$board = ws_stages_test_board();

	pg_assert_same(3, ws_channel_stage_insert_at($board, 'doing'), 'after the last In progress column');
	pg_assert_same(4, ws_channel_stage_insert_at($board, 'waiting'), 'after Waiting, before Done');
	pg_assert_same(6, ws_channel_stage_insert_at($board, 'done'), 'after the last Done column');
	pg_assert_same(0, ws_channel_stage_insert_at(array(), 'todo'), 'at the end of an empty board');
}

function test_workspace_channel_stages_heir()
{
	$board = ws_stages_test_board();

	pg_assert_same(12, ws_channel_stage_heir($board, 13)['id'], 'the nearest column of its status on the left');
	pg_assert_same(13, ws_channel_stage_heir($board, 12)['id'], 'else the nearest on the right');
	pg_assert_same(15, ws_channel_stage_heir($board, 16)['id'], 'a Done column hands to the other');
	pg_assert_same(null, ws_channel_stage_heir($board, 11), 'the last column of a status has none');
	pg_assert_same(null, ws_channel_stage_heir($board, 17), 'nor has Cancelled');
	pg_assert_same(null, ws_channel_stage_heir($board, 99), 'nor a column not on the board');

	// A column moved away from its status's others still finds them.
	$moved = array($board[1], $board[0], $board[3], $board[2]);

	pg_assert_same(12, ws_channel_stage_heir($moved, 13)['id'], 'the left one, however far');
}

function test_workspace_channel_stages_add_rules()
{
	$board = ws_stages_test_board();
	$statuses = ws_stages_test_statuses();

	$ok = ws_channel_stage_add_rules($board, array('name' => '  Waiting   for parts ', 'status' => 'waiting'), $statuses);
	pg_assert_true($ok['ok'], 'a Waiting column may be added');
	pg_assert_same(array('name' => 'Waiting for parts', 'status' => 'waiting', 'tone' => 'amber', 'work_limit' => 0), $ok['clean'], 'the name folded, the status\'s tone');
	pg_assert_same(4, $ok['at'], 'after the last Waiting column');

	pg_assert_true(ws_channel_stage_add_rules($board, array('name' => 'Delivered', 'status' => 'done', 'tone' => 'green'), $statuses)['ok'], 'Done may hold several columns');
	pg_assert_same('status', ws_channel_stage_add_rules($board, array('name' => 'Dropped', 'status' => 'cancelled'), $statuses)['field'], 'Cancelled keeps one');
	pg_assert_same('status', ws_channel_stage_add_rules($board, array('name' => 'X', 'status' => 'later'), $statuses)['field'], 'not a status');
	pg_assert_same('name', ws_channel_stage_add_rules($board, array('name' => '   ', 'status' => 'todo'), $statuses)['field'], 'a name is asked');
	pg_assert_same('tone', ws_channel_stage_add_rules($board, array('name' => 'X', 'status' => 'todo', 'tone' => 'pink'), $statuses)['field'], 'one of the eight tones');
	pg_assert_same(5, ws_channel_stage_add_rules($board, array('name' => 'X', 'status' => 'doing', 'work_limit' => '5'), $statuses)['clean']['work_limit'], 'a work limit');
	pg_assert_same('work_limit', ws_channel_stage_add_rules($board, array('name' => 'X', 'status' => 'done', 'work_limit' => 3), $statuses)['field'], 'a Done column takes no work limit');

	$long = ws_channel_stage_add_rules($board, array('name' => str_repeat('ş', 80), 'status' => 'todo'), $statuses);
	pg_assert_same(WS_CHANNEL_STAGE_NAME_MAX, mb_strlen($long['clean']['name'], 'UTF-8'), 'cut at the longest name, by characters');

	$full = array();

	for ($i = 1; $i <= WS_CHANNEL_STAGES_MAX; $i++) {
		$full[] = array('id' => $i, 'name' => 'C' . $i, 'status' => 'todo', 'position' => $i, 'tone' => 'gray', 'work_limit' => 0);
	}

	pg_assert_false(ws_channel_stage_add_rules($full, array('name' => 'One more', 'status' => 'todo'), $statuses)['ok'], 'at most twelve columns');
}

function test_workspace_channel_stages_limit_rule()
{
	pg_assert_same(0, ws_channel_stage_limit_rule('', 'doing')['value'], 'empty is none');
	pg_assert_same(7, ws_channel_stage_limit_rule(' 7 ', 'todo')['value'], 'a whole number');
	pg_assert_false(ws_channel_stage_limit_rule('-1', 'todo')['ok'], 'not below none');
	pg_assert_false(ws_channel_stage_limit_rule('2.5', 'todo')['ok'], 'not a fraction');
	pg_assert_false(ws_channel_stage_limit_rule(WS_CHANNEL_STAGE_LIMIT_MAX + 1, 'todo')['ok'], 'not past the highest');
	pg_assert_true(ws_channel_stage_limit_rule(0, 'done')['ok'], 'none on a Done column');
	pg_assert_false(ws_channel_stage_limit_rule(2, 'cancelled')['ok'], 'no limit on Cancelled');
}

function test_workspace_channel_stages_change_rules()
{
	$board = ws_stages_test_board();

	$ok = ws_channel_stage_change_rules($board[2], array('name' => 'Code review', 'tone' => 'violet', 'work_limit' => '4'));
	pg_assert_same(array('name' => 'Code review', 'tone' => 'violet', 'work_limit' => 4), $ok['clean'], 'rename, recolour, limit');

	pg_assert_true(ws_channel_stage_change_rules($board[6], array('name' => 'Dropped', 'tone' => 'gray'))['ok'], 'Cancelled renamed and recoloured');
	pg_assert_same('work_limit', ws_channel_stage_change_rules($board[6], array('work_limit' => 1))['field'], 'but given no work limit');
	pg_assert_same('work_limit', ws_channel_stage_change_rules($board[4], array('work_limit' => 1))['field'], 'nor a Done column');
	pg_assert_same(array(), ws_channel_stage_change_rules($board[2], array('status' => 'done'))['clean'], 'the status never changes');
	pg_assert_false(ws_channel_stage_change_rules($board[2], array())['ok'], 'nothing to change');
	pg_assert_same('name', ws_channel_stage_change_rules($board[2], array('name' => ''))['field'], 'no empty name');
}

function test_workspace_channel_stages_move_rules()
{
	$board = ws_stages_test_board();

	pg_assert_same(array(11, 13, 12, 14, 15, 16, 17), ws_channel_stage_move_rules($board, 13, -1)['order'], 'one place left');
	pg_assert_same(array(11, 12, 13, 14, 16, 15, 17), ws_channel_stage_move_rules($board, 15, 1)['order'], 'one place right');
	pg_assert_false(ws_channel_stage_move_rules($board, 11, -1)['ok'], 'the first goes no further left');
	pg_assert_false(ws_channel_stage_move_rules($board, 17, 1)['ok'], 'the last no further right');
	pg_assert_false(ws_channel_stage_move_rules($board, 12, -1)['ok'], 'not past the first column of its status');
	pg_assert_false(ws_channel_stage_move_rules($board, 14, 1)['ok'], 'nor past its last');
	pg_assert_false(ws_channel_stage_move_rules($board, 99, 1)['ok'], 'a column not on the board');
}

function test_workspace_channel_stages_delete_rules()
{
	$board = ws_stages_test_board();

	$ok = ws_channel_stage_delete_rules($board, 16);
	pg_assert_true($ok['ok'], 'a second Done column may go');
	pg_assert_same(15, $ok['heir']['id'], 'its tasks go to the other');
	pg_assert_false(ws_channel_stage_delete_rules($board, 14)['ok'], 'the last Waiting column stays');
	pg_assert_false(ws_channel_stage_delete_rules($board, 17)['ok'], 'Cancelled stays');
	pg_assert_false(ws_channel_stage_delete_rules($board, 99)['ok'], 'a column not on the board');
}

function test_workspace_channel_stages_event_fields()
{
	// Without a database the channel has no columns: 0 and null.
	$task = array('id' => 5, 'title' => 'T', 'status' => 'todo', 'priority' => 'normal', 'due_date' => null, 'department_id' => 0, 'channel_id' => 3, 'creator_id' => 1, 'stage_id' => 0);

	pg_assert_same(array('stage_id' => 0, 'stage_name' => null), ws_task_stage_fields($task), 'a channel that made no column');

	$payload = ws_task_event_payload($task, array(2));
	pg_assert_true(array_key_exists('stage_id', $payload) && array_key_exists('stage_name', $payload), 'every task event carries the column');
	pg_assert_same('tasks:read', ws_webhook_event_scopes()['workspace.task.column_changed'] ?? '', 'the column event is read with tasks:read');
}

function test_workspace_channel_stages_chip()
{
	$board = ws_stages_test_board();

	pg_assert_same('Building', ws_channel_stage_chip($board[1], 'In progress'), 'a column named apart from its status');
	pg_assert_same('', ws_channel_stage_chip($board[0], 'To do'), 'a column named as its status adds nothing');
	pg_assert_same('', ws_channel_stage_chip(array('id' => 11, 'name' => 'to do ', 'status' => 'todo'), 'To do'), 'letter case and spaces aside');
	pg_assert_same('', ws_channel_stage_chip($board[0], 'Yapılacak'), 'a column written in English read in Turkish');
	pg_assert_same('', ws_channel_stage_chip(null, 'To do'), 'a channel that made no column');
	pg_assert_same('', ws_channel_stage_chip(array('id' => 0, 'name' => 'Backlog', 'status' => 'todo'), 'To do'), 'a default column is the status');
}

function test_workspace_channel_stages_menu()
{
	pg_assert_same(array(), ws_channel_stage_menu(ws_channel_stages_defaults(ws_stages_test_statuses()), ws_stages_test_statuses()), 'no own columns: the five statuses as before');
	pg_assert_same(array(), ws_channel_stage_menu(array(), ws_stages_test_statuses()), 'no board');

	$board = array_reverse(ws_stages_test_board());
	$menu = ws_channel_stage_menu($board, ws_stages_test_statuses());

	pg_assert_same(array('todo', 'doing', 'waiting', 'done', 'cancelled'), array_column($menu, 'status'), 'one group a status, in their order');
	pg_assert_same(array(12, 13), array_column($menu[1]['stages'], 'id'), 'its columns in the board\'s order');
	pg_assert_same('In progress', $menu[1]['label'], 'the group named as its status');
	pg_assert_same('blue', $menu[1]['tone'], 'in its status\'s tone');
	pg_assert_same(array('id' => 11, 'name' => 'To do', 'tone' => 'gray'), $menu[0]['stages'][0], 'a row: id, name, tone');
}

// The API gives a column with own false for the five a board that made none
// draws; a task's stage is null there.
function test_workspace_channel_stages_api_present()
{
	$board = ws_stages_test_board();
	$shown = ws_api_stage_present($board[1]);

	pg_assert_same(array('id' => 12, 'name' => 'Building', 'status' => 'doing', 'position' => 1, 'tone' => 'gray', 'work_limit' => 0, 'own' => true), $shown, 'an own column');
	pg_assert_same(array_keys(ws_api_stage_schema()), array_keys($shown), 'every field the schema declares');
	pg_assert_same(false, ws_api_stage_present(ws_channel_stages_defaults(ws_stages_test_statuses())[0])['own'], 'a default column');

	pg_assert_same(array('id' => 13, 'name' => 'Review', 'status' => 'doing', 'tone' => 'gray'), ws_api_task_stage_present($board[2]), 'a task\'s column');
	pg_assert_same(null, ws_api_task_stage_present(null), 'a channel that made no column');
	pg_assert_same(null, ws_api_task_stage_present(array('id' => 0, 'name' => 'To do', 'status' => 'todo', 'tone' => 'gray')), 'a default column is no stage');

	pg_assert_same(-1, ws_api_stage_direction('left'));
	pg_assert_same(1, ws_api_stage_direction('right'));
}

// A template carries a whole board or none; a task keeps only a "To do"
// column, and goes to the channel's column of the same name.
function test_workspace_channel_stages_template_columns()
{
	$statuses = ws_stages_test_statuses();
	$columns = array();

	foreach (ws_stages_test_board() as $stage) {
		$columns[] = array('name' => $stage['name'], 'status' => $stage['status'], 'tone' => 'nope', 'work_limit' => ($stage['status'] === 'doing') ? 3 : 0);
	}

	$clean = ws_template_columns_clean($columns, $statuses);

	pg_assert_same(7, count($clean), 'every column kept');
	pg_assert_same(array('name' => 'Building', 'status' => 'doing', 'tone' => ws_channel_stage_status_tone('doing'), 'work_limit' => 3), $clean[1], 'an unknown tone is the status\'s');

	$shuffled = array_reverse($columns);
	pg_assert_same('todo', ws_template_columns_clean($shuffled, $statuses)[0]['status'], 'put in the statuses\' order');

	pg_assert_same(array(), ws_template_columns_clean(array_slice($columns, 0, 6), $statuses), 'a status without a column drops the list');
	pg_assert_same(array(), ws_template_columns_clean(array_merge($columns, array(array('name' => 'Lost', 'status' => 'cancelled'))), $statuses), 'two cancelled columns');
	pg_assert_same(array(), ws_template_columns_clean(array_merge($columns, array(array('name' => ' ', 'status' => 'doing'))), $statuses), 'a column with no name');
	pg_assert_same(array(), ws_template_columns_clean('x', $statuses), 'not a list');
	pg_assert_same(array(), ws_template_columns_clean(array_fill(0, WS_CHANNEL_STAGES_MAX + 1, $columns[1]), $statuses), 'more than a board holds');

	$columns[] = array('name' => 'Ideas', 'status' => 'todo');
	$clean = ws_template_columns_clean($columns, $statuses);

	pg_assert_same('Ideas', $clean[1]['name'], 'a second "To do" column after the first');
	pg_assert_same(1, ws_template_task_column(1, $clean), 'a "To do" column');
	pg_assert_same(1, ws_template_task_column('1', $clean), 'a place written as text');
	pg_assert_same(null, ws_template_task_column(2, $clean), 'a column of another status');
	pg_assert_same(null, ws_template_task_column(99, $clean), 'no such column');
	pg_assert_same(null, ws_template_task_column(null, $clean), 'none');
	pg_assert_same(null, ws_template_task_column(true, $clean), 'not a place');

	$channel = array(array('id' => 40, 'name' => 'To do', 'status' => 'todo'), array('id' => 41, 'name' => 'IDEAS', 'status' => 'todo'), array('id' => 42, 'name' => 'Ideas', 'status' => 'doing'));

	pg_assert_same(41, ws_template_task_stage_id(1, $clean, $channel), 'the channel\'s "To do" column of the same name');
	pg_assert_same(0, ws_template_task_stage_id(1, $clean, array()), 'a channel without columns: the first');
	pg_assert_same(0, ws_template_task_stage_id(null, $clean, $channel), 'no column: the first');
}

// A template body keeps its columns and each task's column.
function test_workspace_channel_stages_template_body()
{
	$columns = array();

	foreach (ws_stages_test_board() as $stage) {
		$columns[] = array('name' => $stage['name'], 'status' => $stage['status']);
	}

	$clean = ws_template_body_clean(array('tasks' => array(array('title' => 'A', 'column' => 0), array('title' => 'B', 'column' => 1)), 'columns' => $columns));

	pg_assert_true($clean['ok']);
	pg_assert_same(7, count($clean['body']['columns']));
	pg_assert_same(0, $clean['body']['tasks'][0]['column'], 'a "To do" column kept');
	pg_assert_same(null, $clean['body']['tasks'][1]['column'], 'an "In progress" column dropped');
	pg_assert_same(array(), ws_template_body_clean(array('tasks' => array())) ['body']['columns'], 'a template without columns');
}

// The columns the flow canvas offers, by channel in the board's order.
function test_workspace_channel_stages_by_channel()
{
	$rows = array(
		array('id' => 31, 'channel_id' => 4, 'name' => 'Review', 'status' => 'doing', 'position' => 2),
		array('id' => 30, 'channel_id' => 4, 'name' => 'Ideas', 'status' => 'todo', 'position' => 1),
		array('id' => 40, 'channel_id' => 9, 'name' => 'To do', 'status' => 'todo', 'position' => 1),
	);

	pg_assert_same(array(
		4 => array(array(30, 'Ideas', 'todo'), array(31, 'Review', 'doing')),
		9 => array(array(40, 'To do', 'todo')),
	), ws_channel_stages_by_channel($rows));
	pg_assert_same(array(), ws_channel_stages_by_channel(array()), 'no channel made columns');
}

// A flow's task box opens its task in a column of an open status that is
// still on the board; otherwise in the first "To do" column.
function test_workspace_channel_stages_for_new_task()
{
	$board = ws_stages_test_board();

	pg_assert_same('Review', ws_channel_stage_for_new_task($board, 13)['name'], 'an In progress column');
	pg_assert_same('Waiting', ws_channel_stage_for_new_task($board, 14)['name'], 'a Waiting column');
	pg_assert_same(null, ws_channel_stage_for_new_task($board, 15), 'a Done column opens nothing finished');
	pg_assert_same(null, ws_channel_stage_for_new_task($board, 17), 'nor a Cancelled one');
	pg_assert_same(null, ws_channel_stage_for_new_task($board, 99), 'a column gone');
	pg_assert_same(null, ws_channel_stage_for_new_task($board, 0), 'none named');
	pg_assert_same(array(), ws_task_stage_new_fields(0, 13), 'a task with no channel has no column');
}

// "A task comes to a column": the rule's status holds the column's id.
function test_workspace_channel_stages_event_filter()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/watch.php');

	$payload = array('id' => 5, 'channel_id' => 4, 'stage_id' => 31, 'previous_stage_id' => 30);
	$rule = array('type' => 'event', 'event' => 'workspace.task.column_changed', 'status' => '31', 'channel_id' => 4);

	pg_assert_same('31', ws_events_filter_value('workspace.task.column_changed', $payload));
	pg_assert_true(ws_events_rule_matches($rule, 'workspace.task.column_changed', $payload), 'the column it came to');
	pg_assert_false(ws_events_rule_matches(array('status' => '30') + $rule, 'workspace.task.column_changed', $payload), 'the column it left');
	pg_assert_true(ws_events_rule_matches(array('status' => '') + $rule, 'workspace.task.column_changed', $payload), 'any column');
	pg_assert_true(ws_events_is_own('workspace.task.column_changed'), 'kept by ws_event()');
}

// The template screen lists a template's columns with their status and limit.
function test_workspace_channel_stages_template_rows()
{
	$columns = array();

	foreach (ws_stages_test_board() as $stage) {
		$columns[] = array('name' => $stage['name'], 'status' => $stage['status'], 'tone' => 'violet', 'work_limit' => ($stage['name'] === 'Review') ? 4 : 0);
	}

	$rows = ws_template_columns_rows($columns, ws_stages_test_statuses());

	pg_assert_same(7, count($rows));
	pg_assert_same(array('name' => 'Building', 'tone' => 'violet', 'line' => 'In progress'), $rows[1]);
	pg_assert_same('In progress · at most 4 tasks', $rows[2]['line']);
	pg_assert_same('', $rows[0]['line'], 'a column named as its status repeats nothing');

	$columns[3]['work_limit'] = 2;
	pg_assert_same('at most 2 tasks', ws_template_columns_rows($columns, ws_stages_test_statuses())[3]['line'], 'Waiting named as its status, with a limit');
	pg_assert_same(array(), ws_template_columns_rows(array_slice($columns, 0, 6), ws_stages_test_statuses()), 'columns that do not hold together are not listed');
	pg_assert_same(array(), ws_template_columns_rows(null, ws_stages_test_statuses()), 'a template with none');
}

// Two first writes at once on a board that made no column (two colours
// pressed quickly, two managers) each found no rows and each wrote the five:
// ten columns, two "Cancelled". ws_channel_stages_ensure() writes them under
// one named lock a channel; the name carries the database, as GET_LOCK
// names belong to the whole server, and stays within 64 characters.
function test_workspace_channel_stages_ensure_lock_name()
{
	$name = ws_channel_stages_lock_name(42, 'shop@localhost');

	pg_assert_same(0, strpos($name, 'pg_ws_stages_'), 'the lock is named for the board columns');
	pg_assert_true(strlen($name) <= 64, 'a lock name fits in 64 characters');
	pg_assert_true($name !== ws_channel_stages_lock_name(43, 'shop@localhost'), 'one lock a channel');
	pg_assert_true($name !== ws_channel_stages_lock_name(42, 'other@localhost'), 'one lock a database');
	pg_assert_same($name, ws_channel_stages_lock_name('42', 'shop@localhost'), 'the same channel, the same lock');
	pg_assert_true(strlen(ws_channel_stages_lock_name(4294967295, str_repeat('d', 200))) <= 64, 'a long database name keeps it short');

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/channel_stages.php');
	$start = strpos($source, 'function ws_channel_stages_ensure(');
	$body = substr($source, $start, strpos($source, "\n}\n", $start) - $start);

	pg_assert_contains('GET_LOCK', $body, 'the five are written under the lock');
	pg_assert_contains('RELEASE_LOCK', $body, 'the lock is let go');
}
