<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what an assistant proposes on a channel's board
 * (includes/workspace/ai_board_kinds.php): its columns, its task fields and
 * a Trello board brought in. Each kind's check, refusal and writer, what a
 * card says goes with it, who reads it, and the card that is out of date.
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

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_board_kinds.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_talk_leave.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_kind_files.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_module_reads.php');
require_once(__DIR__ . '/helpers/source_reader.php');

// A status field as ws_task_fields() gives one.
function workspace_ai_board_kinds_test_field()
{
	return array('id' => 4, 'channel_id' => 8, 'name' => 'Priority', 'type' => 'status', 'options' => array('card' => true, 'choices' => array(
		array('key' => 's1', 'label' => 'Low', 'color' => ''),
		array('key' => 's2', 'label' => 'High', 'color' => ''),
		array('key' => 's3', 'label' => 'Urgent', 'color' => ''),
	)));
}

// The import's own fixture as the reader gives it.
function workspace_ai_board_kinds_test_board()
{
	return ws_ai_bk_import_board(__DIR__ . '/fixtures/trello/board.json');
}

// Each kind is asked for under its routes' permissions, is checked when it
// is proposed, has its writer, is classed by the leave card and is offered
// by no flow.
function test_ws_ai_bk_kinds_are_registered()
{
	$check = pg_test_function_source('ws_change_check');
	$leave = ws_talk_leave_kinds();
	$kinds = array('board_column', 'board_statuses', 'board_field', 'board_import');

	pg_assert_same($kinds, array_keys(ws_ai_bk_scopes()));
	pg_assert_contains('ws_ai_bk_check($viewer, $type, $action, $record, (array) $values)', $check);
	pg_assert_contains('$kinds += ws_ai_bk_kinds();', pg_test_function_source('ws_ai_wk_kinds'));

	foreach ($kinds as $kind) {
		pg_assert_same('', ws_ai_wk_scope_refusal($kind, '', '', array('workspace:read', 'workspace:write')), $kind . ' with its permissions');
		pg_assert_contains('workspace:write', ws_ai_wk_scope_refusal($kind, '', '', array('workspace:read')), $kind . ': the missing permission is named');
		pg_assert_contains("case '" . $kind . "':", $check, $kind . ' is checked');
		pg_assert_contains("ws_ai_bk_write(\$viewer, '" . $kind . "'", pg_test_function_source('ws_change_write_' . $kind), $kind . ' is written');
		pg_assert_true(in_array($kind, ws_scheduled_change_skipped(), true), $kind . ': no flow makes one');
		pg_assert_contains("'" . $kind . "'", pg_test_function_source('ws_scheduled_record_types'), $kind . ': nor waits on one');
	}

	pg_assert_same(array('may', 'may', 'may', 'asks'), array($leave['board_column'], $leave['board_statuses'], $leave['board_field'], $leave['board_import']), 'an import is asked every time');
	pg_assert_contains("'tier3'             => array('choices')", pg_test_function_source('ws_ai_bk_kinds'), 'and so is a choice list, which may drop values');
	pg_assert_same(array('move'), ws_change_moves()['board_column']);
	pg_assert_same(array('move'), ws_change_moves()['board_field']);
}

// A deletion is never applied under a leave, whatever its kind's class.
function test_ws_ai_bk_deletion_is_asked()
{
	$types = array('board_field' => array('actions' => array('create', 'update', 'delete'), 'tier3' => array('choices'),
		'fields' => array('name' => array('text', 120, 'Name', 'name'), 'choices' => array('lines', array(50, 60), 'Choices', '__choices'))));

	pg_assert_true(ws_talk_leave_may('board_field', 'update', array('name'), $types), 'a rename may go at once');
	pg_assert_false(ws_talk_leave_may('board_field', 'update', array('choices'), $types), 'a choice list is asked');
	pg_assert_false(ws_talk_leave_may('board_field', 'delete', array(), $types), 'a deletion is asked');
	pg_assert_false(ws_talk_leave_may('board_import', 'create', array(), $types), 'an import is asked');
}

// Every write goes through the function the screen calls, after its check.
function test_ws_ai_bk_one_writer()
{
	$check = pg_test_function_source('ws_ai_bk_check');
	$write = pg_test_function_source('ws_ai_bk_write');

	foreach (array('add', 'change', 'move', 'delete') as $do) {
		pg_assert_contains('ws_channel_stage_' . $do . '_check(', $check, 'a column: ' . $do . ' is checked');
		pg_assert_contains('ws_channel_stage_' . $do . '(', $write, 'and written');
	}

	pg_assert_contains('ws_task_field_write_check(', $check);
	pg_assert_contains('ws_task_field_write(', $write);
	pg_assert_true(strpos($write, 'ws_ai_bk_check(') < strpos($write, 'ws_ai_bk_import_start('), 'checked again before anything is written');

	$start = pg_test_function_source('ws_ai_bk_import_start') . pg_test_function_source('ws_ai_bk_import_step');

	foreach (array('ws_board_import_stage_board(', 'ws_board_import_begin(', 'ws_board_import_batch(', 'ws_board_import_finish(') as $call) {
		pg_assert_contains($call, $start, $call . ' is the import window\'s');
	}

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/ai_board_kinds.php');
	pg_assert_false((bool) preg_match('/\bdb(_q)?\(|INSERT |UPDATE |DELETE /', $source), 'the file writes no table itself');
}

// Nobody outside the team, and nobody who does not read the channel, hears
// of its board.
function test_ws_ai_bk_out_of_sight()
{
	$guest = array('id' => 5, 'role' => 3, 'member' => false);

	foreach (array('board_column', 'board_field') as $type) {
		pg_assert_same(lang('That channel could not be found.'), ws_ai_bk_check($guest, $type, 'create', null, array('name' => 'x')), $type);
		pg_assert_same(lang('That channel could not be found.'), ws_ai_bk_check($guest, $type, 'delete', array('id' => 1, 'channel_id' => 0), array()), $type . ' deleted');
	}

	pg_assert_same(lang('Access denied.'), ws_ai_bk_import_file($guest, array('message_id' => 3))['error']);
	pg_assert_contains('ws_can_read_channel($viewer, $channel)', pg_test_function_source('ws_ai_bk_check'));
}

// An import names one file, and its size is measured before it is read.
function test_ws_ai_bk_import_file()
{
	$member = array('id' => 5, 'role' => 3, 'member' => true);
	$source = pg_test_function_source('ws_ai_bk_import_file');

	foreach (array(array(), array('message_id' => 3, 'file_id' => 4)) as $values) {
		pg_assert_contains('Name one board file', ws_ai_bk_import_file($member, $values)['error']);
	}

	pg_assert_contains('ws_library_file($viewer, $file_id)', $source, 'the file manager\'s own gate');
	pg_assert_contains('ws_can_read_channel($viewer, $channel)', $source, 'a message\'s file with its channel');
	pg_assert_contains('$size > ws_board_import_bytes_max()', $source, 'the window\'s limit');
	pg_assert_false(strpos($source, 'file_get_contents') !== false, 'nothing is read here');
}

// The choices of "Check" by name: what is not named keeps the preview's.
function test_ws_ai_bk_import_request()
{
	$board = workspace_ai_board_kinds_test_board();
	pg_assert_true($board['ok'], $board['error']);

	$names = array_column($board['board']['lists'], 'name');
	$keys = array_column($board['board']['lists'], 'key');
	$people = array(array('id' => 7, 'name' => 'Nobody Known', 'username' => 'nobody'));
	$plain = ws_ai_bk_import_request($board['board'], array(), $people);

	pg_assert_same(array_column($board['board']['lists'], 'status', 'key'), $plain['request']['lists'], 'the reader\'s guess');
	pg_assert_false($plain['request']['archived'], 'archived cards stay out');
	pg_assert_same($names, array_keys($plain['lists']), 'every list is written out');

	$asked = ws_ai_bk_import_request($board['board'], array('lists' => array($names[0] => 'waiting'), 'archived' => true), $people);
	pg_assert_same('waiting', $asked['request']['lists'][$keys[0]]);
	pg_assert_same('waiting', $asked['lists'][$names[0]]);
	pg_assert_true($asked['request']['archived']);

	pg_assert_contains('no list', ws_ai_bk_import_request($board['board'], array('lists' => array('Nowhere' => 'todo')), $people)['error']);
	pg_assert_false(ws_ai_bk_import_request($board['board'], array('lists' => array($names[0] => 'cancelled')), $people)['ok'], '"Cancelled" is no list\'s');

	$member = array_keys($plain['members'])[0];
	pg_assert_true(ws_ai_bk_import_request($board['board'], array('members' => array($member => '7')), $people)['ok']);
	pg_assert_contains('only give tasks', ws_ai_bk_import_request($board['board'], array('members' => array($member => '8')), $people)['error'], 'somebody they may not give tasks to');
	pg_assert_true(ws_ai_bk_import_request($board['board'], array('members' => array($member => '0')), $people)['ok'], 'nobody');
}

// Two lists of one name are told apart.
function test_ws_ai_bk_import_names()
{
	pg_assert_same(array('Doing' => 'a', 'Doing (2)' => 'b', 'c' => 'c'), ws_ai_bk_import_names(array(
		array('key' => 'a', 'name' => 'Doing'), array('key' => 'b', 'name' => 'Doing'), array('key' => 'c', 'name' => ' '),
	)));
}

// The press compares what the card said the import makes.
function test_ws_ai_bk_import_out_of_date()
{
	$check = pg_test_function_source('ws_ai_bk_check');

	pg_assert_contains("(string) (\$values['brief'] ?? '') === \$plan['brief']", $check);
	pg_assert_contains("'file'     => substr(\$read['hash'], 0, 16)", pg_test_function_source('ws_ai_bk_import_plan'), 'the file\'s bytes are part of it');
	pg_assert_contains('ws_ai_bk_import_fill($asker, $list)', pg_test_function_source('ws_changes_input'), 'written when it is proposed');
	pg_assert_contains("unset(\$values['brief']);", pg_test_function_source('ws_ai_bk_import_fill'), 'never the model\'s');

	$text = ws_ai_bk_show('board_import', 'brief', json_encode(array('tasks' => 84, 'columns' => 6, 'labels' => 9, 'comments' => 23, 'archived' => 4, 'left_out' => array('covers' => 3))));
	pg_assert_contains('84', $text);
	pg_assert_contains(lang(array('string' => 'Archived cards left out: {var:1}.', 'vars' => 4)), $text);
	pg_assert_contains(ws_board_import_warning_text('covers', 3), $text);
}

// An import that stopped goes on where its progress says, under the lock.
function test_ws_ai_bk_import_goes_on()
{
	$continue = pg_test_function_source('ws_ai_bk_import_continue');

	pg_assert_contains("\$lock['state'] !== 'held'", $continue, 'one writer at a time');
	pg_assert_true(strpos($continue, 'ws_api_board_import_lock(') < strpos($continue, 'ws_board_import_progress('), 'the progress is read under the lock');
	pg_assert_contains("empty(\$viewer['member'])", $continue, 'a person who left writes nothing more');
	pg_assert_contains('ws_ai_bk_import_continue(1)', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/actions.php'));
	pg_assert_contains('ws_ai_bk_import_continue(6)', (string) file_get_contents(PG_FUNCTIONS_DIR . '/workspace_recurring_job.php'));
}

// A card approved after the column or the field was renamed or moved is out
// of date; a deletion also when its tasks would go elsewhere or more values
// would be lost.
function test_ws_ai_bk_out_of_date()
{
	$record = array('id' => 5, 'name' => 'Review', '__beside' => array(4, 0));

	foreach (array('board_column', 'board_field') as $type) {
		$kept = ws_change_item_kept($type, array('name' => 'move', 'from' => null, 'to' => 'left'), $record);
		pg_assert_false(ws_change_item_moved($type, $kept, $record), $type . ': nothing moved');
		pg_assert_true(ws_change_item_moved($type, $kept, array('__beside' => array(3, 4)) + $record), $type . ': moved meanwhile');
		pg_assert_true(ws_change_item_moved($type, $kept, array('name' => 'Check') + $record), $type . ': renamed meanwhile');
	}

	pg_assert_same(null, ws_ai_bk_state('board_statuses', $record), 'compared by its names');
	pg_assert_same(array(2, 9), ws_ai_bk_beside(array(array('id' => 2), array('id' => 5), array('id' => 9)), 5));
	pg_assert_same(array(0, 9), ws_ai_bk_beside(array(array('id' => 5), array('id' => 9)), 5));
	pg_assert_same(array(0, 0), ws_ai_bk_beside(array(array('id' => 5)), 6), 'gone');

	$kinds = pg_test_function_source('ws_ai_bk_kinds');
	pg_assert_contains("lang('Its tasks go to'), '__heir')", $kinds);
	pg_assert_contains("lang('Tasks that hold a value'), '__tasks')", $kinds);
}

// What only a deletion's card shows is never set, and a move stands alone.
function test_ws_ai_bk_refused_values()
{
	$check = pg_test_function_source('ws_ai_bk_check');

	pg_assert_contains("array('heir', 'tasks')", $check);
	pg_assert_contains("isset(\$values['move']) && (count(\$values) > 1)", $check);
}

// A field's change is the Task fields window's own form.
function test_ws_ai_bk_field_call()
{
	$channel = array('id' => 8);
	$call = ws_ai_bk_field_call($channel, 'create', null, array('channel_id' => 8, 'name' => 'Stage', 'type' => 'status', 'choices' => array('New', 'Old'), 'on_card' => true));

	pg_assert_same('add', $call['do']);
	pg_assert_same('Stage', $call['data']['name']);
	pg_assert_same('status', $call['data']['type']);
	pg_assert_true($call['data']['on_card']);
	pg_assert_same(array('New', 'Old'), array_column($call['data']['options']['choices'], 'label'));

	$call = ws_ai_bk_field_call($channel, 'create', null, array('name' => 'Budget', 'type' => 'money', 'currency' => 'EUR'));
	pg_assert_same(array('currency' => 'EUR'), $call['data']['options'], 'the decimals are the type\'s own');
	pg_assert_same(array('time' => true), ws_ai_bk_field_call($channel, 'create', null, array('name' => 'When', 'type' => 'date', 'time' => true))['data']['options']);

	pg_assert_true((bool) preg_match("/'create' +=> array\\([^;]*'decimals' /s", pg_test_function_source('ws_ai_bk_kinds')), 'decimals and currency are a new field\'s only');
	pg_assert_contains('takes no currency', ws_ai_bk_field_call($channel, 'create', null, array('name' => 'Note', 'type' => 'text', 'currency' => 'EUR'))['error']);
}

// A choice that goes is named with its tasks; a rename is none.
function test_ws_ai_bk_choices_gone()
{
	$field = workspace_ai_board_kinds_test_field();

	pg_assert_same(array('s2' => 'High'), ws_ai_bk_choices_gone($field, array('Low', 'Urgent')));
	pg_assert_same(array(), ws_ai_bk_choices_gone($field, array('Low', 'Higher', 'Urgent')), 'renamed on its line');
	pg_assert_same(array(), ws_ai_bk_choices_gone($field, array('Low', 'High', 'Urgent', 'Later')), 'one added');
	pg_assert_contains('ws_ai_bk_choice_tasks(', pg_test_function_source('ws_ai_bk_card'));
}

// The names of a board without columns of its own, by status.
function test_ws_ai_bk_statuses_data()
{
	pg_assert_same(array('todo' => array('name' => 'Backlog', 'work_limit' => 5), 'done' => array('tone' => 'green')),
		ws_ai_bk_statuses_data(array('todo' => 'Backlog', 'done_tone' => 'green', 'todo_limit' => 5)));
}

// The words of the Board tab and the import window.
function test_ws_ai_bk_words()
{
	pg_assert_same(lang('Green'), ws_ai_tk_show('board_column', 'tone', 'green'));
	pg_assert_same(lang('Green'), ws_ai_tk_show('board_statuses', 'todo_tone', 'green'));
	pg_assert_same(lang('Move left'), ws_ai_tk_show('board_column', 'move', 'left'));
	pg_assert_same(lang('Move down'), ws_ai_tk_show('board_field', 'move', 'down'));
	pg_assert_same(lang('Private'), ws_ai_tk_show('board_import', 'kind', 'private'));
	pg_assert_same(lang('Everyone in the team'), ws_ai_tk_show('board_import', 'kind', 'public'));
	pg_assert_same('Backlog: ' . ws_task_statuses()['todo'] . ' · Done: ' . ws_task_statuses()['done'], ws_ai_tk_show('board_import', 'lists', array('Backlog' => 'todo', 'Done' => 'done')));
	pg_assert_same(null, ws_ai_tk_show('board_column', 'name', 'x'), 'printed as any other');
	pg_assert_same(null, ws_ai_tk_show('product', 'tone', 'x'), 'another kind');
}

// The decision is read by the whole channel: a board's names go only where
// the board is read, an import's stay out.
function test_ws_ai_bk_decision()
{
	$viewer = array('id' => 5, 'role' => 3, 'member' => true);

	pg_assert_true(ws_change_decision_named($viewer, 'board_column', array('id' => 1, 'channel_id' => 8), array('id' => 8, 'kind' => 'private')), 'in the board\'s channel');
	pg_assert_true(ws_change_decision_named($viewer, 'board_statuses', array('id' => 8), array('id' => 8, 'kind' => 'private')));
	pg_assert_same(array(), ws_change_decision_left_out('board_field', true));
	pg_assert_contains('name', ws_change_decision_left_out('board_import'));
	pg_assert_contains('ws_change_decision_left_out($type, $named)', pg_test_function_source('ws_change_decision_says'));
	pg_assert_contains('is_array($record) ? $record : $values', pg_test_function_source('ws_change_apply'), 'a new one is told by its channel');
	pg_assert_same('channel', ws_change_points_to('board_field', 'channel_id'));
	pg_assert_true(ws_ai_bk_sees($viewer, 'board_import', array('record_type' => 'board_import', 'requested_by' => 5, 'fields' => '[]')), 'the person who asked');
	pg_assert_false(ws_ai_bk_sees($viewer, 'board_import', array('record_type' => 'board_import', 'requested_by' => 6, 'fields' => '[]')), 'nobody without the file');
	pg_assert_false(ws_ai_bk_sees($viewer, 'board_import', array('record_type' => 'board_import', 'record_id' => 0, 'requested_by' => 6, 'fields' => json_encode(array(array('name' => 'kind', 'to' => 'private'))))), 'nor a private channel\'s before it is there');
}

// What a read gave is known to propose_change, and nothing else.
function test_ws_ai_bk_seen()
{
	$state = array();
	ws_ai_bk_seen($state, array('kind' => 'board_parts', 'read' => array('channel' => '<#channel:9>', 'data' => array(array('id' => 0), array('id' => 4)), 'fields' => array(array('id' => 6)))));
	ws_ai_bk_seen($state, array('kind' => 'board_file', 'read' => array('data' => array(array('id' => 12)))));

	pg_assert_same(array('board_column:4', 'board_field:6', 'channel:9'), $state['seen']);

	foreach (array('board_parts', 'board_file') as $kind) {
		pg_assert_same('workspace:read', ws_ai_module_reads_catalogue()[$kind]['scope'], $kind);
	}
}
