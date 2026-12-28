<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the fields of a proposed change that are moves
 * (includes/workspace/change_moves.php): a move alone is a change, a remark
 * alone is not, and the first field of a pair is kept until the second comes.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_kind_files.php');
require_once(__DIR__ . '/helpers/source_reader.php');

// A move alone is a change; a field that goes with one is not.
function test_workspace_change_moves_alone()
{
	$does = function ($type, $names) {
		$fields = array('title' => array('text', 10, 'Title', 'title'), 'reason' => array('long', 10, 'Reason', ''));

		return ws_change_does_something($type, $fields, array_map(function ($name) {
			return array('name' => $name, 'from' => null, 'to' => 1);
		}, $names));
	};

	foreach (array('flow_state' => 'run', 'note_keep' => 'group_id', 'note_group' => 'position', 'message_file' => 'cells') as $type => $name) {
		pg_assert_true($does($type, array($name)), $type . ' ' . $name);
	}

	foreach (array('checklist_add', 'item_checked', 'item_cleared') as $name) {
		pg_assert_true($does('task', array($name)), 'a task\'s ' . $name);
	}

	pg_assert_true($does('order', array('title')), 'a field with a column');
	pg_assert_false($does('order', array('reason')), 'a reason alone changes nothing');
	pg_assert_false($does('message_file', array('version', 'replace')), 'a version alone neither');
	pg_assert_contains('ws_change_does_something(', pg_test_function_source('ws_changes_input'), 'asked when a change is proposed');
	pg_assert_contains("if ((\$field[0] === 'answers') && (\$field[3] !== '')) {", pg_test_function_source('ws_changes_input'),
		'cells are laid over no stored answers');
}

// Every field listed is one of its kind's, without a column.
function test_workspace_change_moves_are_fields()
{
	$sources = array('task' => 'ws_change_types', 'variant_set' => 'ws_change_types', 'flow_state' => 'ws_ai_wk_kinds', 'note_keep' => 'ws_ai_nk_kinds', 'note_group' => 'ws_ai_nk_kinds', 'message_file' => 'ws_ai_wf_kinds', 'group_members' => 'ws_ai_cm_kinds', 'message_task' => 'ws_ai_tw_kinds')
		+ array_fill_keys(array('task_restore', 'task_item', 'task_repeat', 'task_handover', 'task_timer'), 'ws_ai_tk_kinds')
		+ array_fill_keys(array('board_column', 'board_field'), 'ws_ai_bk_kinds') + array('subscription' => 'ws_subscription_kind');

	foreach (ws_change_moves() as $type => $names) {
		foreach ($names as $name) {
			pg_assert_true(preg_match("/'" . $name . "' +=> array\\(.*, ''(, 'whole')?\\),/", pg_test_function_source($sources[$type])) === 1, $type . ' ' . $name);
		}
	}
}

// The first of two fields that go together says what it waits for.
function test_workspace_change_moves_wait()
{
	pg_assert_same(array('can_edit'), ws_change_waits_for('note_keep', array('share_channel_id')));
	pg_assert_same(array('share_channel_id'), ws_change_waits_for('note_keep', array('can_edit')));
	pg_assert_same(array(), ws_change_waits_for('note_keep', array('share_channel_id', 'can_edit')), 'both are there');
	pg_assert_same(array(), ws_change_waits_for('note_keep', array('group_id')), 'a group stands alone');
	pg_assert_same(array('cells or paragraphs or content'), ws_change_waits_for('message_file', array('version')));
	pg_assert_same(array('version'), ws_change_waits_for('message_file', array('cells')));
	pg_assert_same(array(), ws_change_waits_for('message_file', array('version', 'cells', 'replace')));
	pg_assert_same(array(), ws_change_waits_for('message_file', array('content')), 'a text stands alone');
	pg_assert_same(array(), ws_change_waits_for('product', array('price')), 'any other kind waits for nothing');

	// Beside a field that rules its pair out, a field waits for nothing.
	foreach (array(
		array('booking', 'notify', 'status'), array('booking', 'notify', 'reason'), array('task_handover', 'instruction', 'stop'),
		array('group_members', 'opt_in', 'remove'), array('note_keep', 'can_edit', 'group_id'), array('note_keep', 'share_channel_id', 'channel_id'),
		array('message_file', 'version', 'copy'), array('message_file', 'replace', 'copy'), array('message_file', 'cells', 'content'),
		array('message_file', 'paragraphs', 'cells'), array('variant_set', 'weight', 'remove'),
	) as $pair) {
		pg_assert_true(ws_change_waits_for($pair[0], array($pair[1])) !== array(), $pair[0] . ' ' . $pair[1] . ' alone waits');
		pg_assert_same(array(), ws_change_waits_for($pair[0], array($pair[1], $pair[2])), $pair[0] . ' ' . $pair[1] . ' beside ' . $pair[2]);
	}

	pg_assert_contains('ws_change_waits_for($type, array_keys($change[\'fields\']))', pg_test_function_source('ws_ai_propose_change'), 'Pinegrap AI keeps the first');
}

// A tick keeps the words of its item and a column its task's status, so an
// approval that comes late sees the list or the task moved on.
function test_workspace_change_moves_late()
{
	$task = array('description' => "Trip\n- [ ] Book the hotel\n- [ ] Buy the tickets", 'status' => 'open', 'stage_id' => 0);
	$tick = ws_change_item_kept('task', array('name' => 'item_checked', 'from' => null, 'to' => 1), $task);
	$column = ws_change_item_kept('task', array('name' => 'column', 'from' => 0, 'to' => 7), $task);
	$title = array('name' => 'title', 'from' => 'Trip', 'to' => 'Journey');

	pg_assert_same('Buy the tickets', $tick['from'], 'the words stand beside the number');
	pg_assert_same('open', $column['from_status']);
	pg_assert_same($title, ws_change_item_kept('task', $title, $task), 'any other field is kept as it is');

	pg_assert_false(ws_change_item_moved('task', $tick, $task), 'nothing moved');
	pg_assert_false(ws_change_item_moved('task', $tick, array('description' => $task['description'] . "\n- [ ] Pack") + $task), 'an item added below');
	pg_assert_true(ws_change_item_moved('task', $tick, array('description' => "- [ ] Pack\n" . $task['description']) + $task), 'an item added above');
	pg_assert_true(ws_change_item_moved('task', $tick, array('description' => 'Trip') + $task), 'the list is gone');
	pg_assert_false(ws_change_item_moved('task', $column, $task));
	pg_assert_true(ws_change_item_moved('task', $column, array('status' => 'done') + $task), 'completed meanwhile, the stored column still 0');
	pg_assert_false(ws_change_item_moved('task', array('name' => 'item_checked', 'from' => null, 'to' => 1), $task), 'a proposal kept without the words');

	pg_assert_contains('ws_change_item_kept(', pg_test_function_source('ws_changes_input'));
	pg_assert_contains('ws_change_item_moved(', pg_test_function_source('ws_change_apply_record_check'));
}

// The words are shown for the number, on the card, in the decision, over the
// API and in an assistant's Compare drawer, where they are not typed again.
function test_workspace_change_moves_item_words()
{
	$tick = array('name' => 'item_checked', 'from' => 'Buy the tickets <@user:5>', 'to' => 1);

	pg_assert_same('Buy the tickets', ws_change_item_show('task', $tick), 'no mention is written');
	pg_assert_same('1', ws_change_item_show('task', array('name' => 'item_checked', 'from' => null, 'to' => 1)));
	pg_assert_same('Journey', ws_change_item_show('task', array('name' => 'title', 'from' => 'Trip', 'to' => 'Journey')));

	$decision = ws_change_decision_text(ws_change_types(), 'task', 'update', array($tick), array('item_checked' => 1), array('title' => 'Trip'), 4, array('ok' => true));
	pg_assert_contains('Buy the tickets', $decision['body']);

	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_difference.php');

	foreach (array('ws_changes_map' => 'pair_show', 'ws_api_change_field_present' => 'pair_show', 'ws_change_pair_whole' => 'item_show', 'ws_assist_diff_tabs' => 'item_show') as $function => $shows) {
		pg_assert_contains('ws_change_' . $shows . '(', pg_test_function_source($function), $function);
	}

	$tab = ws_assist_diff_tabs('task', 'update', array($tick), null)[0];
	pg_assert_false($tab['editable']);
	pg_assert_contains('is_item', pg_test_function_source('ws_assist_diff_edit_refusal'));
}
