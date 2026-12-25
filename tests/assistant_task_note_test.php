<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what an assistant proposes on a task and in a note
 * (includes/workspace/assistant_task_note.php): proposed tasks as new
 * records, the note's one line, and the places that decide, draw and refuse
 * the cards.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai.php');
require_once(__DIR__ . '/helpers/source_reader.php');

// A proposed task becomes a new record: its people as ids, the asker's own
// when it names nobody, empty parts left out, its name kept.
function test_assistant_task_note_drafts_as_changes()
{
	$changes = ws_ai_drafts_as_changes(array(
		array('title' => 'Call the printer', 'description' => '', 'assignees' => '4,7', 'left_out' => array(), 'due_date' => '2026-12-30', 'priority' => 'high', 'new' => 'a'),
		array('title' => 'Order paper', 'description' => 'A4', 'assignees' => '', 'due_date' => '', 'priority' => 'normal'),
	), 3);

	pg_assert_same(array(
		array('type' => 'task', 'action' => 'create', 'fields' => array('title' => 'Call the printer', 'assignees' => array(4, 7), 'priority' => 'high', 'due_date' => '2026-12-30'), 'new' => 'a'),
		array('type' => 'task', 'action' => 'create', 'fields' => array('title' => 'Order paper', 'assignees' => array(3), 'priority' => 'normal', 'description' => 'A4')),
	), $changes);
	pg_assert_same(array(), ws_ai_drafts_as_changes(array(), 3));
}

// The link to the cards is the answer's last line and is never what a full
// note cuts.
function test_assistant_task_note_line_kept_whole()
{
	$tail = '[Proposals](https://a.test/workspace.php?channel=4&message=9)';

	pg_assert_same("Done.\n\n" . $tail, ws_note_answer_fit('', '**Claude:**', 'Done.', $tail));
	pg_assert_same('Done.', ws_note_answer_fit('', '**Claude:**', 'Done.'));

	$body = str_repeat('x', WS_NOTE_MAX - 200);
	$fit = ws_note_answer_fit($body, '**Claude:**', str_repeat('y', 500), $tail);

	pg_assert_same("…\n\n" . $tail, mb_substr($fit, -mb_strlen($tail) - 3), 'the words are shortened, the link stays');
	pg_assert_true(mb_strlen($body . "\n" . '**Claude:**' . "\n" . $fit . "\n") <= WS_NOTE_MAX, 'within the note\'s limit');
	pg_assert_same(null, ws_note_answer_fit(str_repeat('x', WS_NOTE_MAX - 90), '**Claude:**', 'Done.', $tail), 'no room for both: set aside');
}

// A card is decided where it stands: every door asks the same question.
function test_assistant_task_note_place()
{
	foreach (array('ws_flow_draft_open_held', 'ws_flow_draft_card_source', 'ws_scheduled_draft_flow_open', 'ws_agent_change_undo_check') as $function) {
		$source = pg_test_function_source($function);

		pg_assert_contains('ws_change_place_open($viewer, ', $source, $function);
		pg_assert_false(strpos($source, 'ws_can_post_channel(') !== false, $function . ' asks no channel of a task\'s card');
	}
}

// An application still proposes neither a flow nor a bulk change on a task;
// an assistant does.
function test_assistant_task_note_application_kept_out()
{
	$source = pg_test_function_source('ws_changes_input');

	pg_assert_contains("(((int) \$task_id > 0) && \$for_proposal)", $source, 'a flow');
	pg_assert_contains("((\$action === 'bulk') && \$for_proposal)", $source, 'many records');
}

// Asked again after a permission was given, a request keeps its place.
function test_assistant_task_note_asked_again()
{
	$source = pg_test_function_source('ws_ai_permission_ask_again');

	pg_assert_contains("'note_id', 'task_id'", $source, 'the place goes along');
	pg_assert_contains('ws_task_delegation_run_check($asker, $task, $agent)', $source, 'a run\'s own checks, for the asker');
	pg_assert_contains("ws_note_for(\$asker, (int) \$row['note_id'], 'edit')", $source, 'the asker may still write in the note');
}

// The drawer draws the channel's cards, not a second set of its own.
function test_assistant_task_note_one_card()
{
	$drawer = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_task_delegate.js');
	$shared = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace.js');

	pg_assert_contains('h.changeCards(', $drawer);
	pg_assert_false(strpos($drawer, 'function changeCard(') !== false, 'no card of its own');
	pg_assert_contains('changeCards: changeCards', $shared, 'lent with the other helpers');
	pg_assert_contains('pgAssistantPermission.card(item.permission', $drawer, 'the card "Permission needed"');
}
