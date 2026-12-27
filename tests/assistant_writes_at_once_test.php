<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the writes an assistant makes with no card: once the person's
 * own plans or memory were read in a conversation, each asks whether others
 * would read what it writes (ws_request_writes_shared_at_once(),
 * includes/workspace/ai_own_plans.php).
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_windows.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_talk_added.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_memory_write.php');

// Each mark by itself, for every tool that writes with no card.
function test_assistant_writes_at_once_are_refused_after_a_read()
{
	foreach (ws_ai_own_marks() as $mark) {
		$read = array($mark => 1);

		pg_assert_false(ws_request_writes_shared_at_once($read), $mark);

		foreach (array('add_task_note', 'draft_post') as $name) {
			pg_assert_true(ws_ai_own_plans_kept_in($read, $name, array()) !== '', $name . ' after ' . $mark);
			pg_assert_same('', ws_ai_own_plans_kept_in(array('own_plans' => 1, $mark => 0), $name, array()), $name . ' with nothing read');
		}

		pg_assert_true(ws_ai_own_plans_kept_in($read, 'draw_picture', array(), true) !== '', 'the Studio\'s picture lies in the design\'s folder');
		pg_assert_same('', ws_ai_own_plans_kept_in($read, 'draw_picture', array()), 'a talk\'s picture stays in the talk');

		foreach (array('read_page', 'page_set', 'draw_canvas', 'edit_canvas', 'change_canvas', 'edit_live_page', 'send_voice_message', 'propose_task', 'propose_flow') as $name) {
			pg_assert_same('', ws_ai_own_plans_kept_in($read, $name, array(), true), $name);
		}
	}
}

// The sentence says what was read; a card is refused after plans alone.
function test_assistant_writes_at_once_say_what_was_read()
{
	$memory = ws_ai_own_plans_kept_in(array('own_memory_read' => 1), 'add_task_note', array());

	pg_assert_contains('own memory', $memory);
	pg_assert_false(strpos($memory, 'plans') !== false, 'no plan was read');
	pg_assert_contains('task_note', $memory, 'the way that asks the person');
	pg_assert_contains('own plans', ws_ai_own_plans_kept_in(array('own_plans_read' => 1), 'draft_post', array()));

	foreach (ws_ai_own_plans_channel_kinds() as $kind) {
		pg_assert_same('', ws_ai_own_plans_kept_in(array('own_memory_read' => 1), 'propose_change', array('type' => $kind)), $kind . ' waits on a card');
	}
}

// Under "For this job" a later answer's changes are written unseen.
function test_assistant_writes_at_once_leave_the_job_its_own_plans()
{
	$rows = array(
		array('id' => 1, 'record_type' => 'task', 'record_id' => 4),
		array('id' => 2, 'record_type' => 'own_plan', 'record_id' => 0),
		array('id' => 3, 'record_type' => 'own_plan', 'record_id' => 7),
		array('id' => 4, 'record_type' => 'own_plan', 'record_id' => 8),
		array('id' => 5, 'record_type' => 'own_plan', 'record_id' => 9),
	);
	$plan = function ($id) {
		$seen = array(7 => 'me', 8 => 'team');

		return isset($seen[$id]) ? array('visibility' => $seen[$id]) : null;
	};

	pg_assert_same($rows, ws_ai_own_rows_at_once(array('own_plans' => 1), $rows, $plan), 'nothing read');

	foreach (ws_ai_own_marks() as $mark) {
		pg_assert_same(array(2, 3), array_column(ws_ai_own_rows_at_once(array($mark => 1), $rows, $plan), 'id'), 'a plan nobody else sees, after ' . $mark);
	}

	pg_assert_contains('ws_ai_own_rows_at_once(', pg_test_function_source('ws_talk_leave_at_once'));
	pg_assert_contains('ws_talk_leave_at_once(', pg_test_function_source('ws_talk_job_leave_run'));
}

// A card held back under the leave says why.
function test_assistant_writes_at_once_a_held_card_says_why()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_talk_cards.php');
	$cards = ws_talk_cards_asks(array(array('id' => 5, 'status' => 'pending'), array('id' => 6, 'status' => 'applied'), array('id' => 7, 'status' => 'pending')), array(7), array(5, 6));

	pg_assert_same(lang('Your own plans or memory were opened in this conversation, so what others read is asked.'), $cards[0]['asks']);
	pg_assert_same('', $cards[1]['asks'], 'decided');
	pg_assert_same(lang('This is asked of you each time.'), $cards[2]['asks']);
}

// Where a write at once is made without ws_ai_tool_run(), and what marks.
function test_assistant_writes_at_once_doors_ask()
{
	$picture = pg_test_function_source('ws_api_claude_picture');

	pg_assert_contains('ws_ai_own_plans_kept_in(', $picture, 'Claude\'s own route');
	pg_assert_true(strpos($picture, 'ws_ai_own_plans_kept_in(') < strpos($picture, 'api_dry_run_stop('), 'a dry run is told too');
	pg_assert_contains('ws_ai_own_marks()', pg_test_function_source('ws_talk_added_plans_known'), 'a late line takes every mark');
	pg_assert_contains('ws_assistant_memory_own_read(', pg_test_function_source('ws_memory_records_stored'), 'a record written stays in the talk as one read');
	pg_assert_contains("\$window === 'studio'", pg_test_function_source('ws_ai_tool_run'));
}

// A new tool is put on one of the lists: what it writes at once either asks
// or is read by the person alone, or it writes nothing.
function test_assistant_writes_at_once_every_tool_is_placed()
{
	$asks = array('add_task_note', 'draft_post', 'draw_picture', 'remember', 'correct_memory', 'forget_memory');
	// Into the talk itself, the person's open canvas or their open form.
	$own = array('send_voice_message', 'make_live_page', 'edit_live_page', 'draw_canvas', 'edit_canvas', 'change_canvas', 'draw_3d', 'make_video', 'write_document', 'fill_screen');
	// Refused in a talk (ws_ai_channel_rule()); no own read is made elsewhere.
	$channel = ws_ai_channel_tool_names();
	// Waits for the person: a card, a question, a button.
	$waits = array('propose_change', 'propose_bulk_change', 'propose_task', 'propose_scheduled_action', 'propose_flow', 'match_product_pictures', 'draft_feedback', 'ask_person', 'ask_to_watch_screen', 'ask_page_design', 'console_run',
		'page_set', 'page_replace', 'page_insert', 'page_remove', 'page_css', 'page_rewrite', 'page_details', 'design_details', 'replace_text_many', 'place_component', 'bind_list', 'move_to_variables',
		'add_site_part', 'add_folder', 'add_form', 'add_page', 'add_capability', 'place_photo', 'draw_illustration');
	$abilities = ws_assistant_abilities();
	// A flow's job has no own plans or memory to read.
	unset($abilities['job_work']);

	foreach (array_diff(array_merge(...array_values($abilities)), $asks, $own, $channel, $waits) as $name) {
		pg_assert_true((bool) preg_match('/^(read|find|list|search|look|view|console_read|check|answer|fail|load)/', $name), $name . ' is on none of the lists');
	}
}
