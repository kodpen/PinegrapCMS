<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a task an assistant proposes in a talk (a ws_ai_drafts row on
 * the answer): its card under the answer (ws_talk_task_card()), "Open the
 * task" and Dismiss routed through the channel's own actions
 * (ws_ai_draft_accept, ws_ai_draft_dismiss) for the talk's own proposals
 * only, and kept out of "Apply all". Reading the rows needs the database
 * and is held in source here.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_talk_view.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/assistant_panel.php');
require_once(__DIR__ . '/helpers/source_reader.php');

function pg_test_talk_task_draft($over = array())
{
	foreach (array('OUTPUT_PATH' => '/', 'OUTPUT_SOFTWARE_DIRECTORY' => 'pinegrap') as $name => $value) {
		if (!defined($name)) {
			define($name, $value);
		}
	}

	return array_merge(array(
		'id' => 5, 'title' => 'Call the supplier', 'description' => 'Ask about the late order.', 'people' => array('Ayşe', 'Mert'),
		'due' => '24.12.2026', 'priority' => 'high', 'priority_label' => 'High', 'status' => 'pending', 'task_id' => 0,
		'task_number' => '', 'decided_by' => '', 'can_decide' => true,
	), $over);
}

// Waiting: "Open the task" and Dismiss, its people, due day, priority and
// words; never counted by "Apply all".
function test_talk_task_card_waiting()
{
	$card = ws_talk_task_card(pg_test_talk_task_draft());

	pg_assert_same('task:5', $card['id'], 'a card id no change shares');
	pg_assert_same(5, ws_talk_task_of($card['id']));
	pg_assert_same(0, ws_talk_task_of(5), 'a change id is not a task');
	pg_assert_same(0, ws_talk_task_of('task:x'));
	pg_assert_same('pending', $card['status']);
	pg_assert_same(lang('Task'), $card['kind']);
	pg_assert_same('Call the supplier', $card['name']);
	pg_assert_same('bi-check2-square', $card['icon']);
	pg_assert_true($card['can_open'], 'opened with one click');
	pg_assert_same(lang('Open the task'), $card['open_flow'], 'the button\'s words');
	pg_assert_true($card['can_dismiss']);
	pg_assert_false($card['can_apply'] || $card['can_undo'], 'never applied or undone');
	pg_assert_same(array(
		array('label' => lang('People'), 'from' => '', 'to' => 'Ayşe, Mert', 'html' => ''),
		array('label' => lang('Due date'), 'from' => '', 'to' => '24.12.2026', 'html' => ''),
		array('label' => lang('Priority'), 'from' => '', 'to' => 'High', 'html' => ''),
		array('label' => '', 'from' => '', 'to' => 'Ask about the late order.', 'html' => ''),
	), $card['rows']);
	pg_assert_same(array(), $card['compare']);
	pg_assert_false(ws_talk_bulk_takes($card), 'not one of the answer\'s changes');
	pg_assert_same(null, ws_talk_bulk(array($card, ws_talk_task_card(pg_test_talk_task_draft(array('id' => 6))))), 'no row for tasks alone');

	$plain = ws_talk_task_card(pg_test_talk_task_draft(array('people' => array(), 'due' => '', 'priority' => 'normal', 'description' => '')));
	pg_assert_same(array(), $plain['rows'], 'no empty rows, no normal priority');

	$other = ws_talk_task_card(pg_test_talk_task_draft(array('can_decide' => false)));
	pg_assert_false($other['can_open'] || $other['can_dismiss'], 'no buttons for who may not decide');
}

// Opened: the line names the task and links it; set aside: who did.
function test_talk_task_card_decided()
{
	$opened = ws_talk_task_card(pg_test_talk_task_draft(array('status' => 'accepted', 'task_id' => 12, 'task_number' => 'T-12', 'decided_by' => 'Zehra', 'can_decide' => false)));
	pg_assert_same('applied', $opened['status']);
	pg_assert_same(lang(array('string' => 'Opened as {var:1} by {var:2}', 'vars' => array('T-12', 'Zehra'))), $opened['line']);
	pg_assert_same('/pinegrap/workspace_tasks.php?task=12', $opened['flow_url'], 'the task\'s own address');
	pg_assert_same(lang('Open the task'), $opened['flow_link']);
	pg_assert_false($opened['can_open'] || $opened['can_dismiss']);

	$dismissed = ws_talk_task_card(pg_test_talk_task_draft(array('status' => 'dismissed', 'decided_by' => 'Zehra', 'can_decide' => false)));
	pg_assert_same('dismissed', $dismissed['status']);
	pg_assert_same(lang(array('string' => 'Set aside by {var:1}', 'vars' => 'Zehra')), $dismissed['line']);
	pg_assert_same('', $dismissed['flow_url']);
}

// The talk's own proposals only, through the channel's actions; the answer
// draws them, and "Apply all" keeps them in its list.
function test_talk_task_card_decided_through_the_channel_actions()
{
	pg_assert_same(array('open' => 'ws_ai_draft_accept', 'dismiss' => 'ws_ai_draft_dismiss'), ws_talk_task_actions());

	$decide = pg_test_function_source('ws_talk_task_decide');
	pg_assert_contains("(int) \$row['channel_id'] !== (int) \$talk['id']", $decide, 'a proposal of another channel is refused');
	pg_assert_contains('ws_handle_action($actions[$decision]', $decide);
	pg_assert_false(strpos($decide, 'UPDATE ') !== false, 'nothing written here');

	pg_assert_contains('ws_talk_task_decide($viewer, $talk, $task, $decision)', pg_test_function_source('pg_assistant_talk_decide'));
	pg_assert_contains('ws_claude_drafts_map($viewer, $answers)', pg_test_function_source('ws_talk_extras'), 'the answer reads its proposed tasks');
	pg_assert_contains("array_map('ws_talk_task_card'", pg_test_function_source('ws_talk_extras'));
	pg_assert_contains('ws_talk_answer_task_cards($viewer, (int) $message_id)', pg_test_function_source('ws_talk_answer_all_cards'), 'Apply all keeps the task cards');
}
