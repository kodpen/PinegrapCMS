<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for answering an assistant's question on its work card and for a
 * reply under the card read as a further instruction
 * (includes/workspace/assist_answers.php): the answer's request, who may
 * answer and reply, the proposal a new one replaces, the cap on replies,
 * a job held open by its questions until its decision time ends, and the
 * card's question box and answered rows. The parts that run queries are
 * read from the source.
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

// A function's source without its comment lines.
function workspace_flow_assist_answers_test_source($function)
{
	return (string) preg_replace('~^\s*(//|\*|/\*\*).*$~m', '', pg_test_function_source($function));
}

// A choice, a typed answer and "Leave it" as the card sends them.
function test_workspace_flow_assist_answers_input()
{
	pg_assert_same(array('answer' => 'Add a note', 'leave' => false), ws_assist_answer_input('  Add a note ', false));
	pg_assert_same(array('answer' => 'Keep it short', 'leave' => false), ws_assist_answer_input("Keep\n it   short", false));
	pg_assert_same(500, mb_strlen(ws_assist_answer_input(str_repeat('ğ', 600), false)['answer']));
	pg_assert_same(array('answer' => '', 'leave' => false), ws_assist_answer_input('   ', false), 'an empty answer is no answer');
	pg_assert_same(true, ws_assist_answer_input('', true)['leave']);
	pg_assert_same(array('answer' => '', 'leave' => false), ws_assist_answer_input(array('x'), false));
}

// The answer's request: the record, the question and the answer handed
// over as data, for that record only.
function test_workspace_flow_assist_answers_request()
{
	$item = array('record_type' => 'page', 'record_id' => 12, 'title' => 'Summer "sale" 2024');
	$brief = ws_assist_answer_brief($item, array('text' => 'Hide it or add a note?', 'choices' => array('Hide it', 'Add a note')), 'Add a note', 'Erdal', "title: Summer sale 2024");

	pg_assert_contains('<#page:12>', $brief);
	pg_assert_contains('Summer \'sale\' 2024', $brief, 'the title cannot close its quotes');
	pg_assert_contains(pg_ai_data_block('question', 'Hide it or add a note?'), $brief);
	pg_assert_contains(pg_ai_data_block('answer', 'Add a note'), $brief);
	pg_assert_contains(pg_ai_data_block('record', 'title: Summer sale 2024'), $brief);
	pg_assert_contains('Erdal', $brief);

	// Written as a request of the job, the item handed to it, the job open
	// again; the card is the message it answers.
	$answer = workspace_flow_assist_answers_test_source('ws_assist_answer') . workspace_flow_assist_answers_test_source('ws_assist_answer_write');
	pg_assert_contains('ws_assist_followup_add($job, (int) $job[\'message_id\']', $answer);
	pg_assert_contains("case 'ws_assist_answer':", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/actions.php'));
	pg_assert_true(isset(pg_panel_actions()['ws_assist_answer']));
	pg_assert_contains("\$input['leave'] ? 'nothing' : 'answered'", $answer);
	pg_assert_contains('request_id = ?', $answer);
	pg_assert_contains('ws_assist_answer_brief(', workspace_flow_assist_answers_test_source('ws_assist_followup_brief'));
	pg_assert_contains('ws_assist_followup_brief(', workspace_flow_assist_answers_test_source('ws_assist_start'));
}

// Only the box's deciders answer and reply; replies of others are not read.
function test_workspace_flow_assist_answers_who_may_reply()
{
	$owner = array('kind' => 'owner', 'ids' => array(), 'need' => 'one');
	$chosen = array('kind' => 'chosen', 'ids' => array(7, 8), 'need' => 'one');
	$channel = array('kind' => 'channel', 'ids' => array(), 'need' => 'one');

	pg_assert_same(true, ws_assist_reply_reader($owner, 5, 5, true, false, false));
	pg_assert_same(false, ws_assist_reply_reader($owner, 6, 5, true, true, true), 'staff set aside but do not instruct');
	pg_assert_same(true, ws_assist_reply_reader($chosen, 8, 5, true, false, false));
	pg_assert_same(false, ws_assist_reply_reader($chosen, 5, 5, true, true, false), 'the flow\'s owner is not one of the chosen');
	pg_assert_same(false, ws_assist_reply_reader($chosen, 7, 5, false, true, false), 'one who may not write in the channel');
	pg_assert_same(true, ws_assist_reply_reader($channel, 9, 5, true, true, false));
	pg_assert_same(false, ws_assist_reply_reader($channel, 9, 5, true, false, false));
	pg_assert_same(false, ws_assist_reply_reader($owner, 0, 0, true, true, true));

	$after = workspace_flow_assist_answers_test_source('ws_assist_reply_after_send');
	pg_assert_contains('ws_assist_reply_may($viewer, $job)', $after);
	pg_assert_contains("(string) \$job['status'] !== 'waiting'", $after);
	pg_assert_contains('ws_assist_reply_after_send(', workspace_flow_assist_answers_test_source('ws_message_ask_assistants'));
}

// At most five replies a job, inside its token budget.
function test_workspace_flow_assist_answers_cap()
{
	pg_assert_same('', ws_assist_reply_refusal(0, 0, 0));
	pg_assert_same('', ws_assist_reply_refusal(4, 900, 1000));
	pg_assert_contains('5', ws_assist_reply_refusal(5, 0, 0));
	pg_assert_same(true, ws_assist_reply_refusal(1, 1000, 1000) !== '', 'the budget is spent');
	pg_assert_same('', ws_assist_reply_refusal(1, 50000, 0), 'no budget set');
	pg_assert_same(5, WS_ASSIST_REPLIES_MAX);
}

// A new proposal for a record replaces the one still pending for it.
function test_workspace_flow_assist_answers_replaced()
{
	$pending = array(
		array('id' => 3, 'record_type' => 'page', 'record_id' => 4, 'status' => 'pending'),
		array('id' => 5, 'record_type' => 'page', 'record_id' => 6, 'status' => 'pending'),
		array('id' => 6, 'record_type' => 'form', 'record_id' => 4, 'status' => 'pending'),
		array('id' => 7, 'record_type' => 'page', 'record_id' => 8, 'status' => 'applied'),
	);
	$new = array(array('id' => 9, 'record_type' => 'page', 'record_id' => 4), array('id' => 10, 'record_type' => 'page', 'record_id' => 8));

	pg_assert_same(array(3), ws_assist_replaced_ids($pending, $new));
	pg_assert_same(array(), ws_assist_replaced_ids($pending, array()));
	pg_assert_same(array(), ws_assist_replaced_ids(array(array('id' => 9, 'record_type' => 'page', 'record_id' => 4, 'status' => 'pending')), $new), 'not itself');

	$answered = workspace_flow_assist_answers_test_source('ws_assist_replace_older');
	pg_assert_contains("SET status = 'dismissed', error = ?", $answered);
	pg_assert_contains("lang('Replaced')", $answered);
	pg_assert_contains('ws_assist_replace_older(', workspace_flow_assist_answers_test_source('ws_assist_answered'));
}

// The steps of one chain may touch one record and never replace each other; a
// chain that loses one waiting step loses them all.
function test_workspace_flow_assist_answers_replaced_chain()
{
	$row = array('record_type' => 'page', 'record_id' => 4, 'status' => 'pending');
	$chain = array(
		array('id' => 3, 'chain_id' => 7) + $row,
		array('id' => 4, 'chain_id' => 7, 'record_id' => 5) + $row,
		array('id' => 5, 'chain_id' => 7) + $row,
	);
	$single = array('id' => 2, 'chain_id' => 0, 'record_id' => 6) + $row;

	pg_assert_same(array(), ws_assist_replaced_ids($chain, $chain), 'its own steps');

	$new = array('id' => 9, 'chain_id' => 0, 'record_id' => 5) + $row;
	pg_assert_same(array(3, 4, 5), ws_assist_replaced_ids(array_merge(array($single), $chain, array($new)), array($new)), 'whole, and nothing beside it');

	$chain[0]['status'] = 'applied';
	pg_assert_same(array(4, 5), ws_assist_replaced_ids($chain, array($new)), 'what ran stays');

	$other = array('id' => 9, 'chain_id' => 8) + $row;
	pg_assert_same(array(4, 5), ws_assist_replaced_ids($chain, array($other)), 'by another chain');
	pg_assert_same(array(2), ws_assist_replaced_ids(array($single), array(array('id' => 9, 'chain_id' => 8, 'record_id' => 6) + $row)), 'a single one by a chain');

	pg_assert_contains("pg_schema_has('ws_ai_changes', 'chain_id')", workspace_flow_assist_answers_test_source('ws_assist_replace_older'));
}

// Open questions hold the job open until its decision time ends; then it
// ends "Has a question" as before.
function test_workspace_flow_assist_answers_job_holds()
{
	pg_assert_same(true, ws_assist_job_holds(1, 0, 0, 100));
	pg_assert_same(true, ws_assist_job_holds(0, 1, 0, 100), 'a question opens the decision time');
	pg_assert_same(true, ws_assist_job_holds(0, 1, 200, 100));
	pg_assert_same(false, ws_assist_job_holds(0, 1, 200, 200), 'the time ended');
	pg_assert_same(false, ws_assist_job_holds(0, 0, 0, 100));

	// An answered question is no question of the outcome; its item ends as
	// nothing unless its request proposed.
	$counts = ws_assist_counts(array(array('status' => 'answered'), array('status' => 'question')), array());
	pg_assert_same(1, $counts['questions']);
	pg_assert_same('nothing', ws_assist_item_state('answered', array(), false));

	$settle = workspace_flow_assist_answers_test_source('ws_assist_job_settle');
	pg_assert_contains('ws_assist_job_holds(', $settle);
	pg_assert_contains("(int) \$job['decide_until'] > 0", $settle, 'a further turn keeps the deadline');

	// A further request's time runs from its own start.
	$job = array('status' => 'running', 'decide_until' => 9000, 'started_at' => 1000, 'config' => json_encode(array('time' => 1800)));
	pg_assert_same('wait', ws_assist_recheck_verdict($job, array('status' => 'queued', 'created_at' => 5000), 5100));
	pg_assert_same('stale', ws_assist_recheck_verdict($job, array('status' => 'queued', 'created_at' => 5000), 6900));
	pg_assert_same('time', ws_assist_recheck_verdict($job, array('status' => 'running'), 2800));
}

// The card: choices as buttons with "Leave it" for who may answer; an
// answered question as a row "Answer: ...".
function test_workspace_flow_assist_answers_card()
{
	$job = array('id' => 9, 'flow_id' => 3, 'run_id' => 40, 'node_id' => 'job', 'mode' => 'one', 'status' => 'waiting', 'outcome' => '', 'error' => '',
		'config' => json_encode(array('box_title' => 'Blog upkeep')), 'log' => '', 'summary' => '', 'decide_until' => 5000, 'started_at' => 1000,
		'finished_at' => 0, 'tokens_in' => 0, 'tokens_out' => 0, 'left_over' => 0);
	$question = json_encode(array('text' => 'Hide it or add a note?', 'choices' => array('Hide it', 'Add a note')));
	$items = array(
		array('id' => 1, 'position' => 1, 'record_type' => 'page', 'record_id' => 1, 'title' => 'Summer sale', 'status' => 'question', 'note' => '', 'question' => $question, 'answer' => ''),
		array('id' => 2, 'position' => 2, 'record_type' => 'page', 'record_id' => 2, 'title' => 'Winter sale', 'status' => 'nothing', 'note' => 'Left as it is.', 'question' => $question, 'answer' => 'Hide it'),
	);
	$reader = array('sees' => array('page' => true), 'answers' => array(1 => true));
	$card = ws_assist_card_data($job, $items, array(), array(), $reader, 1000);

	pg_assert_same(1, count($card['questions']));
	pg_assert_same(1, $card['questions'][0]['item_id']);
	pg_assert_same(true, $card['questions'][0]['may_answer']);
	pg_assert_same('Winter sale', $card['rows'][0]['title']);
	pg_assert_contains('Answer: Hide it', $card['rows'][0]['line']);
	pg_assert_contains('Left as it is.', $card['rows'][0]['line']);

	$html = ws_assist_card_html($card);
	pg_assert_contains('data-ws-assist="answer" data-item="1" data-answer="Add a note"', $html);
	pg_assert_contains('data-ws-assist="leave" data-item="1"', $html);
	pg_assert_contains('data-ws-assist="answer-text"', $html);

	// Of a record they do not open a decider only leaves the question.
	$closed = ws_assist_card_html(ws_assist_card_data($job, $items, array(), array(), array('closed' => array('page' => array(1))) + $reader, 1000));
	pg_assert_contains('data-ws-assist="leave" data-item="1"', $closed);
	pg_assert_same(false, strpos($closed, 'data-ws-assist="answer'), 'no choice, no Send');
	pg_assert_same(false, strpos($closed, 'data-ws-assist-input'), 'no field');
	pg_assert_same(false, strpos($closed, 'Hide it or add'), 'nor the question');

	// Another reader reads the choices only.
	$plain = ws_assist_card_html(ws_assist_card_data($job, $items, array(), array(), array('sees' => array('page' => true)), 1000));
	pg_assert_same(false, strpos($plain, 'data-ws-assist="answer"'));
	pg_assert_contains('Choices: Hide it · Add a note', $plain);

	// A proposal made from an answer says the answer.
	$items[1]['status'] = 'proposed';
	$change = array('id' => 4, 'record_type' => 'page', 'record_id' => 2, 'status' => 'applied', 'error' => '');
	$done = ws_assist_card_data(array('status' => 'done', 'outcome' => 'changed') + $job, $items, array($change), array(4 => array('by_agent' => false, 'decided_by' => 'Erdal')), $reader, 1000);
	$rows = array_column($done['rows'], null, 'title');
	pg_assert_contains('Answer: Hide it', $rows['Winter sale']['line']);
	pg_assert_contains('approved by Erdal', $rows['Winter sale']['line']);
	pg_assert_same('bi-question-lg', $rows['Winter sale']['tile']['icon']);
}

// The drawer's "Have the assistant correct it" names the record for the
// reply field.
function test_workspace_flow_assist_answers_drawer()
{
	pg_assert_contains('data-ws-diff="correct" data-title="Shipping &quot;rates&quot;"', ws_assist_diff_correct_html(array('title' => 'Shipping "rates"', 'may_correct' => true)));
	pg_assert_same('', ws_assist_diff_correct_html(array('title' => 'x', 'may_correct' => false)));
	pg_assert_contains("(string) \$job['status'] === 'waiting'", workspace_flow_assist_answers_test_source('ws_assist_diff_data'));
}
