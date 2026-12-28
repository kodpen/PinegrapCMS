<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what an assistant is handed for an answer others read, and of a
 * long talk: a list that was cut says so, and what became of a proposal is
 * told (ai.php, ai_answer_shapes.php, ai_task_kinds.php, runs_ai.php,
 * assistant_channel_cards.php, assistant_talk_told.php).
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_files.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_answer_shapes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_channel_cards.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/answer_readers.php');
require_once(__DIR__ . '/helpers/source_reader.php');

// The product's functions over rows of $GLOBALS['waor']: tasks and notes
// (how many there are), messages, older, changes, drafts, inbox, minutes.
function workspace_answers_others_read_load()
{
	static $loaded = false;

	if ($loaded) {
		return;
	}

	$loaded = true;
	$source = "namespace ws_answers_others_read_test;\n" . <<<'PHP'
function given($name) { return $GLOBALS['waor'][$name] ?? 0; }
function db_value($sql) {
	if (strpos($sql, 'SUM(minutes)') !== false) { return given('minutes'); }
	return given('older') ? 1 : null;
}
function db_items($sql) {
	if (strpos($sql, 'FROM ws_ai_changes') !== false) { return (array) (given('changes') ?: array()); }
	if (strpos($sql, 'FROM ws_ai_drafts') !== false) { return (array) (given('drafts') ?: array()); }
	$count = (strpos($sql, 'ws_task_notes') !== false) ? given('notes') : ((strpos($sql, 'ws_task_time') !== false) ? given('time') : 0);
	$count = preg_match('/LIMIT (\d+)/', $sql, $most) ? min($count, (int) $most[1]) : $count;
	$rows = array();
	for ($i = 1; $i <= $count; $i++) { $rows[] = array('id' => $i, 'body' => 'note ' . $i, 'note' => '', 'sender_kind' => 'user', 'sender_id' => 5, 'user_id' => 5, 'created_at' => 1000, 'minutes' => 60, 'worked_on' => '2026-12-01', 'billable' => 0, 'started_at' => 0); }
	return $rows;
}
function ws_channel_floor($id) { return 0; }
function ws_messages_page($id, $before, $limit) { return (array) (given('messages') ?: array()); }
function ws_rows_as_read($viewer, $rows) { return $rows; }
function ws_refs_resolve($viewer, $tokens) { return array(); }
function ws_voice_transcripts($rows) { return array(); }
function ws_forwards_told($viewer, $rows) { return array(); }
function ws_mail_items_map($rows) { return array(); }
function ws_ai_answers_made_told($viewer, $rows, $per, $whole) { return array(); }
function ws_ai_author($row, $mail = array()) { return 'Ada'; }
function ws_ai_text($viewer, $text, $refs = null, $limit = 0) { return $text; }
function ws_ai_public_told($channel) { return 'public'; }
function ws_ai_channel_people_told($viewer, $channel) { return 'In this channel (1 of the team'; }
function ws_tasks_list($viewer, $args) {
	$rows = array();
	for ($i = 1; $i <= min(given('tasks'), $args['limit']); $i++) { $rows[] = array('id' => $i, 'number' => 'T-' . $i, 'title' => 'Pack', 'status' => 'todo', 'assignees' => array()); }
	return $rows;
}
function ws_task($id) { return array('id' => $id, 'title' => 'Pack', 'description' => '', 'status' => 'todo', 'priority' => 'normal', 'start_date' => null, 'due_date' => null, 'channel_id' => 0, 'delegate' => ''); }
function ws_people($ids) { return array(); }
function ws_task_assignee_ids($id) { return array(); }
function ws_task_number($id) { return 'T-' . $id; }
function ws_task_work_ready() { return true; }
function ws_task_time_ready() { return true; }
function ws_row_ahead($name, $id) { return false; }
function ws_search_ai_task_reached($asker, $task) { return true; }
function ws_person_name($id) { return 'Ada'; }
function ws_recurrence_detail($task) { return null; }
function ws_checklist_items($text) { return array(); }
function ws_ai_reads_rows_fit($body) { return $body; }
function ws_approvals_waiting($asker, $limit) { return array(); }
function ws_agent_questions_for($asker, $limit) { return array(); }
function ws_ai_seen_add(&$state, $text) {}
function ws_runs_ai_inbox($asker, $limit) { return array_fill(0, min($limit, given('inbox')), array('kind' => 'mention')); }
PHP;

	foreach (array('ws_ai_channel_context', 'ws_ai_answers_cards_told', 'ws_ai_task_notes_sql', 'ws_ai_task_words', 'ws_ai_tk_read', 'ws_runs_ai_list_waiting') as $function) {
		$source .= "\n" . str_replace("'ws_ai_answer_cards_line'", "'\\\\ws_ai_answer_cards_line'", pg_test_function_source($function));
	}

	eval($source);
}

function workspace_answers_others_read_context($given, $budget = 3500, $rest = null)
{
	workspace_answers_others_read_load();
	$GLOBALS['waor'] = $given;
	$text = ws_answers_others_read_test\ws_ai_channel_context(array('id' => 5), array('id' => 1, 'name' => 'sales', 'kind' => 'public', 'summary' => ''), 30, 400, $budget, 'read_channel reads them', $rest);
	unset($GLOBALS['waor']);

	return $text;
}

function workspace_answers_others_read_message($id, $kind = 'user')
{
	return array('id' => $id, 'sender_kind' => $kind, 'sender_id' => 5, 'body' => 'line ' . $id, 'created_at' => 1000, 'deleted_at' => 0, 'parent_id' => 0, 'task_id' => 0, 'file_id' => 0, 'file_name' => '');
}

function test_workspace_answers_others_read_open_tasks_cut_is_said()
{
	$cut = workspace_answers_others_read_context(array('tasks' => 37));
	pg_assert_same(15, substr_count($cut, '- <#task:'));
	pg_assert_contains('the first 15 by due date (there are more, so this is not their number)', $cut);

	$whole = workspace_answers_others_read_context(array('tasks' => 15));
	pg_assert_same(15, substr_count($whole, '- <#task:'));
	pg_assert_contains("Open tasks of the channel:\n", $whole);

	pg_assert_contains('the first 30 by due date', workspace_answers_others_read_context(array('tasks' => 31), 0, 'tasks'), 'the read for the tasks says it too');
}

function test_workspace_answers_others_read_earlier_messages_are_said()
{
	$messages = array(workspace_answers_others_read_message(100), workspace_answers_others_read_message(101));

	pg_assert_contains('(Earlier messages are left out; read_channel reads them.)', workspace_answers_others_read_context(array('messages' => $messages, 'older' => true)));
	pg_assert_same(false, strpos(workspace_answers_others_read_context(array('messages' => $messages)), 'left out'), 'a channel told whole says nothing');
	pg_assert_contains('the channel has earlier ones that were not read', workspace_answers_others_read_context(array('messages' => $messages, 'older' => true), 0, ''));
	pg_assert_same(false, strpos(workspace_answers_others_read_context(array('messages' => $messages), 0, ''), 'earlier ones'));
}

function test_workspace_answers_others_read_what_became_of_a_proposal()
{
	$text = workspace_answers_others_read_context(array(
		'messages' => array(workspace_answers_others_read_message(7, 'app'), workspace_answers_others_read_message(8, 'app')),
		'changes'  => array(array('answer' => 7, 'status' => 'dismissed', 'cards' => 1), array('answer' => 7, 'status' => 'applied', 'cards' => 2)),
		'drafts'   => array(array('answer' => 8, 'status' => 'pending', 'cards' => 1)),
	));

	pg_assert_contains("line 7\n(what it proposed, as it stands now: 2 applied; 1 dismissed, never applied)", $text);
	pg_assert_contains("line 8\n(what it proposed, as it stands now: 1 still waiting for a person, nothing changed yet)", $text);
	pg_assert_same('', ws_ai_answer_cards_line(array()));
	pg_assert_contains('1 made into a task', ws_ai_answer_cards_line(array('accepted' => 1)));

	// Every state a card's row can have is told.
	foreach (array('pending', 'applying', 'applied', 'dismissed', 'stale', 'failed', 'undone', 'accepted') as $status) {
		pg_assert_true(ws_ai_answer_cards_line(array($status => 1)) !== '', $status);
	}

	pg_assert_contains("ws_ai_answers_cards_told('request_id'", pg_test_function_source('ws_ai_briefing'), 'an earlier answer on the task too');
}

function test_workspace_answers_others_read_task_notes_cut_is_said()
{
	workspace_answers_others_read_load();
	$GLOBALS['waor'] = array('notes' => 17);
	$words = ws_answers_others_read_test\ws_ai_task_words(array('id' => 5), ws_answers_others_read_test\ws_task(3));
	pg_assert_same(10, count($words['notes']));
	pg_assert_contains('there are earlier ones', $words['notes_left_out'] ?? '');

	$GLOBALS['waor'] = array('notes' => 10);
	$words = ws_answers_others_read_test\ws_ai_task_words(array('id' => 5), ws_answers_others_read_test\ws_task(3));
	pg_assert_same(10, count($words['notes']));
	pg_assert_false(isset($words['notes_left_out']));
	unset($GLOBALS['waor']);
}

function test_workspace_answers_others_read_time_of_a_task_is_its_whole()
{
	workspace_answers_others_read_load();
	$GLOBALS['waor'] = array('time' => 25, 'notes' => 25, 'minutes' => 1500);
	$read = ws_answers_others_read_test\ws_ai_tk_read(array('id' => 5), 'task_parts', array('id' => 3));
	pg_assert_same(array(20, 20), array(count($read['time']), count($read['data'])));
	pg_assert_same(1500, $read['time_minutes'] ?? null, 'the total is of every entry');
	pg_assert_true(isset($read['time_left_out'], $read['notes_left_out']));

	$GLOBALS['waor'] = array('time' => 20, 'notes' => 20, 'minutes' => 1200);
	$read = ws_answers_others_read_test\ws_ai_tk_read(array('id' => 5), 'task_parts', array('id' => 3));
	pg_assert_same(20, count($read['time']));
	pg_assert_false(isset($read['time_left_out']) || isset($read['notes_left_out']));
	unset($GLOBALS['waor']);
}

function test_workspace_answers_others_read_waiting_list_cut_is_said()
{
	workspace_answers_others_read_load();
	$state = array();
	$GLOBALS['waor'] = array('inbox' => 14);
	$read = ws_answers_others_read_test\ws_runs_ai_list_waiting(array('id' => 5), $state, array());
	pg_assert_same(10, count($read['inbox']));
	pg_assert_contains('Only the first 10 are listed of: inbox.', $read['more'] ?? '');

	$GLOBALS['waor'] = array('inbox' => 10);
	$read = ws_answers_others_read_test\ws_runs_ai_list_waiting(array('id' => 5), $state, array());
	pg_assert_same(10, count($read['inbox']));
	pg_assert_false(isset($read['more']));
	pg_assert_contains('Unread direct messages are not looked at.', $read['note']);
	unset($GLOBALS['waor']);
}

function test_workspace_answers_others_read_a_shortened_turn_counts_its_cards()
{
	$cards = array();

	for ($i = 1; $i <= 5; $i++) {
		$cards[] = array('title' => 'update product #' . $i, 'state' => 'applied', 'rows' => array_fill(0, 8, 'Price: 10'), 'handle' => 'c' . $i);
	}

	$turn = array('id' => 9, 'at' => 1000, 'place' => '', 'words' => 'Raise them', 'answer' => 'Done', 'cards' => $cards);
	pg_assert_contains('[card c3]; and 2 more cards', ws_talk_turn_line($turn));
	pg_assert_contains('(and 2 more on the card)', ws_talk_turn_whole($turn));

	$turn['cards'] = array(array('rows' => array_fill(0, 6, 'Price: 10')) + $cards[0]);
	pg_assert_same(false, strpos(ws_talk_turn_line($turn) . ws_talk_turn_whole($turn), ' more '));
}

function test_workspace_answers_others_read_the_talk_is_not_the_whole_day()
{
	pg_assert_contains('asked what you did today or lately', pg_test_function_source('ws_talk_told_parts'));
}

function test_workspace_answers_others_read_a_card_says_when_it_was_decided()
{
	$at = mktime(9, 12, 0, 12, 28, 2026);
	$card = array('record_type' => 'product', 'action' => 'update', 'record_id' => 3, 'decided_at' => $at, 'undone_at' => 0);

	pg_assert_contains('applied on 2026-12-28 09:12', ws_talk_card(array('status' => 'applied') + $card)['state']);
	pg_assert_same('pending', ws_talk_card(array('status' => 'pending') + $card)['state']);
	pg_assert_same('applied', ws_talk_card(array('status' => 'applied', 'decided_at' => 0) + $card)['state']);
	pg_assert_contains('undone on 2026-12-28 10:12', ws_talk_card(array('status' => 'undone', 'undone_at' => $at + 3600) + $card)['state']);
	pg_assert_same('opened on 2026-12-28 09:12', ws_ai_card_task_told(array('status' => 'accepted', 'decided_at' => $at))['state']);
	pg_assert_contains('chain_position, decided_at, undone_at FROM ws_ai_changes', pg_test_function_source('ws_talk_told_turns'));
}

function test_workspace_answers_others_read_who_is_in_the_channel()
{
	pg_assert_same('In this channel (2 of the team): Ada, Can.', ws_ai_channel_people_line(array('Ada', 'Can'), 2, false));
	pg_assert_same('In this channel (32 of the team, the others may open it): Ada, Can and 30 more.', ws_ai_channel_people_line(array('Ada', 'Can'), 32, true));
	pg_assert_same('In this channel (4 of the team); their names are not told where a guest reads.', ws_ai_channel_people_line(array(), 4, false));
	pg_assert_same('', ws_ai_channel_people_line(array(), 0, true));

	// The reader's right to the channel comes before any read of its people.
	$body = pg_test_function_source('ws_ai_channel_people_told');
	pg_assert_true(strpos($body, '!ws_can_read_channel($viewer, $channel)') < strpos($body, 'ws_channel_members'));
	pg_assert_contains('In this channel (1 of the team', workspace_answers_others_read_context(array()));
}
