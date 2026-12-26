<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the rest of a task an assistant proposes
 * (includes/workspace/ai_task_kinds.php): a note changed or deleted, a task
 * restored or copied, a checklist item made a task, the repeat, the
 * hand-over, time and the timer. Each kind's check, refusal and writer, and
 * the card that is out of date.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_task_kinds.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_kind_files.php');
require_once(__DIR__ . '/helpers/source_reader.php');

// The part of a function's switch that handles one kind.
function workspace_ai_task_kinds_test_case($function, $kind)
{
	$source = pg_test_function_source($function);
	$start = strpos($source, "case '" . $kind . "':");
	pg_assert_true($start !== false, $function . ' handles ' . $kind);
	$next = strpos($source, "\n        case '", $start + 1);

	return ($next === false) ? substr($source, $start) : substr($source, $start, $next - $start);
}

// Each kind is asked for under its route's permissions, is checked when it
// is proposed, has its writer, is classed by the leave card and is offered
// by no flow.
function test_ws_ai_tk_kinds_are_registered()
{
	$check = pg_test_function_source('ws_change_check');
	$leave = ws_talk_leave_kinds();
	$kinds = array_keys(ws_ai_tk_scopes());

	pg_assert_same(array('task_note_edit', 'task_restore', 'task_copy', 'task_item', 'task_repeat', 'task_handover', 'task_time', 'task_timer'), $kinds);

	foreach ($kinds as $kind) {
		pg_assert_same('', ws_ai_wk_scope_refusal($kind, '', '', array('tasks:read', 'tasks:write')), $kind . ' with the task permissions');
		pg_assert_contains('tasks:write', ws_ai_wk_scope_refusal($kind, '', '', array('tasks:read')), $kind . ': the missing permission is named');
		pg_assert_contains("case '" . $kind . "':", $check, $kind . ' is checked');
		pg_assert_contains("ws_ai_tk_write(\$viewer, '" . $kind . "'", pg_test_function_source('ws_change_write_' . $kind), $kind . ' is written');
		pg_assert_true(isset($leave[$kind]), $kind . ' is classed');
	}

	pg_assert_contains('ws_ai_tk_check($viewer, $type, $action, $record, (array) $values)', $check);

	foreach (array('task_note_edit', 'task_copy', 'task_handover') as $kind) {
		pg_assert_same('asks', $leave[$kind], $kind . ' is asked every time');
	}

	pg_assert_same(array(), array_diff(array_merge($kinds, array('page_restore', 'bundle_publish', 'page_times')), ws_scheduled_change_skipped()), 'no flow makes one');
	pg_assert_contains("'task_handover', 'task_time', 'task_timer'), true)", pg_test_function_source('ws_scheduled_record_types'), 'nor waits on one');
	pg_assert_same(2, substr_count(pg_test_function_source('ws_ai_tk_kinds'), "'person_only' => true"), 'a person\'s own words and a hand-over are pressed');
}

// Every write goes through the function the drawer calls, after the check
// that function makes.
function test_ws_ai_tk_one_writer()
{
	$pairs = array(
		'task_note_edit' => array(array('ws_task_note_edit_check(', 'ws_task_note_delete_check('), array('ws_task_note_edit(', 'ws_task_note_delete(')),
		'task_restore'   => array(array('ws_task_restore_check('), array('ws_task_restore(')),
		'task_copy'      => array(array('ws_ai_tk_copy('), array('ws_ai_tk_copy(')),
		'task_item'      => array(array('ws_subtask_check('), array('ws_subtask_create(')),
		'task_repeat'    => array(array('ws_ai_tk_repeat_check('), array('ws_recurrence_save(', 'ws_recurrence_end(')),
		'task_handover'  => array(array('ws_ai_tk_handover_check('), array('ws_task_delegate(', 'ws_task_delegation_stop(')),
		'task_time'      => array(array('ws_task_time_add_check(', 'ws_task_time_update_check(', 'ws_task_time_delete_check('), array('ws_task_time_add(', 'ws_task_time_update(', 'ws_task_time_delete(')),
	);

	foreach ($pairs as $kind => $pair) {
		foreach (array('ws_ai_tk_check', 'ws_ai_tk_write') as $index => $function) {
			$case = workspace_ai_task_kinds_test_case($function, $kind);

			foreach ($pair[$index] as $call) {
				pg_assert_contains($call, $case, $kind . ' in ' . $function);
			}
		}
	}

	$write = pg_test_function_source('ws_ai_tk_write');
	pg_assert_true(strpos($write, 'ws_ai_tk_check(') < strpos($write, 'switch ('), 'checked again before anything is written');
	pg_assert_contains('ws_task_time_stop($viewer, $task_id) : ws_task_time_start($viewer, $task)', $write, 'the timer');
	pg_assert_false(strpos((string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/ai_task_kinds.php'), 'db("') !== false, 'the file writes no table itself');
	pg_assert_contains('ws_recurrence_save_check(', pg_test_function_source('ws_ai_tk_repeat_check'));
	pg_assert_contains('ws_task_delegate_check(', pg_test_function_source('ws_ai_tk_handover_check'));
	pg_assert_contains('ws_task_made_write(', pg_test_function_source('ws_ai_tk_copy'), 'a copy is finished as the route finishes it');
}

// A copy and a new time entry name one task.
function test_ws_ai_tk_task_named()
{
	$viewer = array('id' => 5, 'role' => 3, 'member' => true);

	foreach (array('task_copy', 'task_time') as $kind) {
		pg_assert_same(lang('task_id is one task.'), ws_ai_tk_check($viewer, $kind, 'create', null, array('minutes' => 5)), $kind . ' without a task');
		pg_assert_same(lang('task_id is one task.'), ws_ai_tk_check($viewer, $kind, 'create', null, array('task_id' => array(3, 4))), $kind . ' with two');
	}

	pg_assert_same(3, ws_ai_tk_task_id('task_copy', 'create', null, array('task_id' => array(3))));
	pg_assert_same(8, ws_ai_tk_task_id('task_time', 'delete', array('id' => 2, 'task_id' => 8), array()), 'an entry\'s task');
	pg_assert_same(2, ws_ai_tk_task_id('task_repeat', 'update', array('id' => 2), array()), 'the task itself');
}

// A time entry on an invoice, or somebody else's, is not deleted.
function test_ws_ai_tk_time_delete_refused()
{
	$member = array('id' => 5, 'role' => 3, 'member' => true);

	pg_assert_true(ws_task_time_delete_check($member, array('user_id' => 5, 'invoice_id' => 0))['ok']);
	pg_assert_false(ws_task_time_delete_check($member, array('user_id' => 6, 'invoice_id' => 0))['ok'], 'another person\'s');
	pg_assert_true(ws_task_time_delete_check(array('id' => 1, 'role' => 2, 'member' => true), array('user_id' => 6, 'invoice_id' => 0))['ok'], 'staff');
	pg_assert_contains('invoice draft', ws_task_time_delete_check($member, array('user_id' => 5, 'invoice_id' => 9))['error']);
}

// A repeat keeps what the change does not name.
function test_ws_ai_tk_repeat_rule()
{
	$now = array('__frequency' => 'weekly', '__interval' => 2, '__weekdays' => array(1, 3), '__end_date' => '2027-06-30');

	pg_assert_same(array('frequency' => 'weekly', 'interval' => 3, 'weekdays' => array(1, 3), 'end_date' => '2027-06-30'), ws_ai_tk_repeat_rule($now, array('interval' => 3)));
	pg_assert_same(array('frequency' => 'daily', 'interval' => 1, 'weekdays' => array(), 'end_date' => ''), ws_ai_tk_repeat_rule(array('__frequency' => '', '__interval' => 0), array('frequency' => 'daily')), 'a new one');
	pg_assert_same('none', ws_ai_tk_repeat_rule($now, array('frequency' => ''))['frequency'], 'an Undo of a new one');
}

// What cannot go together is refused before anything is looked up.
function test_ws_ai_tk_refused_together()
{
	$viewer = array('id' => 5, 'role' => 3, 'member' => true);
	$none = array('__frequency' => '', '__interval' => 0);

	pg_assert_contains('send end alone', ws_ai_tk_repeat_check($viewer, array('id' => 1), $none, array('end' => 'stop', 'interval' => 2)));
	pg_assert_same(lang('This task does not repeat.'), ws_ai_tk_repeat_check($viewer, array('id' => 1), $none, array('interval' => 2)));

	foreach (array(array('frequency' => 'monthly', 'weekdays' => array('2')), array('frequency' => 'weekly', 'weekdays' => array('9'))) as $values) {
		pg_assert_contains('from 1 (Monday) to 7', ws_ai_tk_repeat_check($viewer, array('id' => 1), $none, $values));
	}

	pg_assert_contains('send stop alone', ws_ai_tk_handover_check($viewer, array('id' => 1), array('stop' => 'stop', 'agent' => 'ai')));
	pg_assert_same(array('agent'), ws_change_waits_for('task_handover', array('instruction')), 'an instruction waits for its assistant');
}

// A card approved after the task moved on is out of date.
function test_ws_ai_tk_out_of_date()
{
	$moves = array(
		'task_repeat'   => array(array('name' => 'interval', 'from' => 2, 'to' => 3), array('__frequency' => 'weekly', '__interval' => 2), array('__frequency' => 'monthly', '__interval' => 2)),
		'task_handover' => array(array('name' => 'stop', 'from' => null, 'to' => 'stop'), array('delegate' => 'ai'), array('delegate' => '')),
		'task_restore'  => array(array('name' => 'restore', 'from' => null, 'to' => true), array('deleted_at' => 100), array('deleted_at' => 0)),
		'task_item'     => array(array('name' => 'item', 'from' => null, 'to' => 0), array('description' => '- [ ] Book the hotel'), array('description' => "- [ ] Pack\n- [ ] Book the hotel")),
	);

	foreach ($moves as $type => $move) {
		$kept = ws_change_item_kept($type, $move[0], $move[1]);
		pg_assert_false(ws_change_item_moved($type, $kept, $move[1]), $type . ': nothing moved');
		pg_assert_true(ws_change_item_moved($type, $kept, $move[2]), $type . ': moved meanwhile');
	}

	pg_assert_same(null, ws_ai_tk_state('task_timer', array()), 'the timer is checked against the person');

	// A note's text and a time entry's values are compared by their columns.
	$kinds = pg_test_function_source('ws_ai_tk_kinds');
	pg_assert_contains("lang('Note'), 'body')", $kinds);
	pg_assert_contains("lang('Duration'), 'minutes')", $kinds);
}

// The words of the drawer, and the words a decision leaves out.
function test_ws_ai_tk_words()
{
	pg_assert_same(lang('Weekly'), ws_ai_tk_show('task_repeat', 'frequency', 'weekly'));
	pg_assert_same(lang('Does not repeat'), ws_ai_tk_show('task_repeat', 'frequency', ''));
	pg_assert_same(lang('Monday') . ', ' . lang('Wednesday'), ws_ai_tk_show('task_repeat', 'weekdays', array('3', '1')));
	pg_assert_same(lang('Complete for good'), ws_ai_tk_show('task_repeat', 'end', 'complete'));
	pg_assert_same(lang('Take the task back'), ws_ai_tk_show('task_handover', 'stop', 'take_back'));
	pg_assert_same(lang('Start the timer'), ws_ai_tk_show('task_timer', 'timer', 'start'));
	pg_assert_same(null, ws_ai_tk_show('task_time', 'note', 'x'), 'printed as any other');
	pg_assert_same(array('text'), ws_change_decision_left_out('task_note_edit'));
	pg_assert_same(array('note'), ws_change_decision_left_out('task_time'));
	pg_assert_same('<#task:4>', ws_change_decision_name(array('label' => 'Deleted task', 'tag' => '', 'done_tag' => 'task'), 'task_restore', '', 4), 'a task brought back has its tag again');
	pg_assert_true(ws_ai_tk_sees(array('id' => 5, 'role' => 3), 'task_time', array('record_id' => 0, 'requested_by' => 5)), 'the person who asked for a new one');
	pg_assert_true(ws_ai_tk_sees(array('id' => 5, 'role' => 2), 'task_note_edit', array('record_id' => 3, 'requested_by' => 5)), 'a manager who asked');
}

// What a read gave is known to propose_change, and nothing else.
function test_ws_ai_tk_seen()
{
	$state = array();
	ws_ai_tk_seen($state, array('kind' => 'task_parts', 'read' => array('task' => '<#task:9>', 'data' => array(array('id' => 4)), 'time' => array(array('id' => 6)))));
	ws_ai_tk_seen($state, array('kind' => 'task_bin', 'read' => array('data' => array(array('id' => 12)))));
	ws_ai_tk_seen($state, array('kind' => 'plan_items', 'read' => array('data' => array(array('id' => 40)))));

	pg_assert_same(array('task_note_edit:4', 'task_time:6', 'task:9', 'task_restore:12'), $state['seen']);
}
