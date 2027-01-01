<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The closing words of an assistant job follow what became of its changes,
 * on its card and in the values of its box, and a tagged record in them is
 * named for the card's reader and for nobody in a value
 * (includes/workspace/assist_words.php).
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
require_once(__DIR__ . '/helpers/function_text.php');

function workspace_flow_assist_words_test_run()
{
	static $result = null;

	if ($result === null) {
		$output = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/assist_words_run.php') . ' 2>&1');
		$marker = strrpos($output, '@@RESULT@@');
		$result = ($marker === false) ? null : json_decode(substr($output, $marker + 10), true);
		pg_assert_true(is_array($result) && (trim(substr($output, 0, $marker)) === ''), 'it runs: ' . substr($output, 0, 800));
	}

	return (array) $result;
}

function test_workspace_flow_assist_words_after_an_answered_question()
{
	$run = workspace_flow_assist_words_test_run();

	pg_assert_same('I proposed no change. Which price?', $run['asked']['card']);
	$said = "Applied 1 change.\n\nWritten when it was proposed:\nI propose the price; it waits for your approval.";
	pg_assert_same($said, $run['answered']['text'], 'words written before the job applied it stand apart');
	pg_assert_same('Applied 1 change.', $run['answered']['card'], 'the summary says nothing else');
	pg_assert_same(0, $run['same']['touched'], 'nothing is written where nothing changed');
	pg_assert_same($said, $run['replied']['text'], 'a reply keeps the words');
	pg_assert_same('1 change undone.', $run['undone']['card']);
	pg_assert_same(1, $run['undone']['touched'], 'the open card is drawn again');
	pg_assert_same('Prices', $run['config']['flow_name'], 'the job\'s other settings stay');
}

// An application's changes route tells it what became of each change before
// it answers, so its words are true of them.
function test_workspace_flow_assist_words_of_an_assistant_that_was_told()
{
	$run = workspace_flow_assist_words_test_run();

	pg_assert_same('Applied 1 change. I changed the price.', $run['told']['text']);
	pg_assert_same('Applied 1 change. I changed the price.', $run['told']['card']);
	pg_assert_same('Applied 2 changes.', $run['told_then_applied']['card'], 'not of one a person applied since');
	$answered = pg_test_function_source('ws_assist_answered');
	pg_assert_contains(', $told);', $answered);
	// The changes route tells what became of a change; one proposed with a tool
	// of the job is decided after the answer, whoever wrote it.
	pg_assert_true((strpos($answered, '$told = ((int) $logged > 0);') < strpos($answered, '$told = false;')) && (strpos($answered, '$told = false;') < strpos($answered, 'ws_assist_apply_at_once(')));
}

// The shared rule on proposing names no person who decides in a job's text.
function test_workspace_flow_assist_words_prompt_of_a_job()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_words.php');
	$prompt = "The job:\n- Read.\n" . implode("\n", pg_ai_prompt_rules('assistant'));
	$start = array('ok' => true, 'error' => '', 'state' => array('messages' => array(array('role' => 'system', 'content' => $prompt), array('role' => 'user', 'content' => $prompt))));
	$done = ws_assist_words_started(array('id' => 0, 'assist_job_id' => 0), $start);
	$told = $done['state']['messages'][0]['content'];

	pg_assert_same("The job:\n- Read.\n" . implode("\n", pg_ai_prompt_rules('job')), $told);
	pg_assert_same(false, strpos($told, 'a person decides'));
	pg_assert_same($prompt, $done['state']['messages'][1]['content'], 'the system text alone');
	$failed = array('ok' => false, 'error' => 'no', 'state' => null);
	pg_assert_same($failed, ws_assist_words_started(array('id' => 0, 'assist_job_id' => 0), $failed));
	pg_assert_contains('ws_assist_words_started($row, ws_assist_start($row, $asker))', pg_test_function_source('ws_ai_start'));
}

function test_workspace_flow_assist_words_after_a_person_decides()
{
	$run = workspace_flow_assist_words_test_run();
	$said = 'The design is ready as a proposal. A person must approve it. Three blocks.';

	pg_assert_same($said, $run['design']['text']);
	pg_assert_same('Applied 1 change.', $run['design_applied']['card']);
	pg_assert_same("Applied 1 change.\n\nWritten when it was proposed:\n" . $said, $run['design_applied']['text'], 'its report is not lost');
	pg_assert_same('1 change undone.', $run['design_undone']['card']);

	pg_assert_same('The changes are proposed on the work card; nothing is changed until they are applied.', $run['two']['card']);
	pg_assert_same('Applied 1 of 2 changes; the rest is on the work card.', $run['one_of_two']['card']);
	pg_assert_same('Applied 1 of 2 changes.', $run['one_dismissed']['text']);
	pg_assert_same('None of the proposed changes was applied.', $run['none']['text']);
	pg_assert_same('Applied 1 change.', $run['replaced']['card'], 'a replaced proposal is not counted');
	pg_assert_same('Applied 1 change.', $run['design_replaced']['card'], 'nor a replaced page design');
	pg_assert_same('Applied 1 of 2 changes.', $run['design_refused']['card'], 'one a person dismissed is');
	pg_assert_same("Applied 1 change.\n\nWritten when it was proposed:\nI changed the second.", $run['list']['text']);
	pg_assert_same('As it was.', $run['older']['text']);
}

// Words written before a run of the Site keeper applied all of its changes by
// itself were never true: they are left out and kept with the job. Where a
// person applied one, they are why it was proposed.
function test_workspace_flow_assist_words_of_a_keeper_run_that_applied_all()
{
	$run = workspace_flow_assist_words_test_run();
	$said = 'The article was not published, it waits for approval.';
	$under = "\n\nWritten when it was proposed:\n" . $said;

	pg_assert_same('Applied 2 changes.', $run['alone_applied']['text']);
	pg_assert_same('Applied 2 changes.', $run['alone_applied']['card']);
	pg_assert_same($said, $run['alone_kept'], 'the words are not lost');
	pg_assert_same('Applied 2 changes.', $run['alone_design']['text'], 'a page design is noted with itself');

	pg_assert_same('Applied 2 changes.' . $under, $run['person_applied']['text'], 'a person read them and said yes');
	pg_assert_same('Applied 2 changes.' . $under, $run['both_applied']['text'], 'one of the two by a person');
	pg_assert_same('Applied 2 changes.' . $under, $run['person_design']['text']);
	pg_assert_same("Applied 1 change.\n\nWritten when it was proposed:\nIt waits.", $run['alone_told']['text'], 'words of one that was told stay');

	pg_assert_same($said, $run['alone_waiting']['text'], 'they are true while it waits');
	pg_assert_same('Applied 1 of 2 changes; the rest is on the work card.', $run['alone_one_of_two']['text']);
	pg_assert_same('Applied 1 of 2 changes.' . $under, $run['alone_one_dismissed']['text']);
}

// An undo does not make them true: the run had applied the change, and
// nothing of it waits.
function test_workspace_flow_assist_words_of_a_keeper_run_undone_later()
{
	$run = workspace_flow_assist_words_test_run();
	$under = "\n\nWritten when it was proposed:\nThe article was not published, it waits for approval.";

	pg_assert_same('Applied 1 of 2 changes.', $run['alone_one_undone']['text'], 'one undone, one standing');
	pg_assert_same('Applied 1 of 2 changes.', $run['alone_one_undone']['card']);
	pg_assert_same('2 changes undone.', $run['alone_undone']['text']);
	pg_assert_same('Applied 1 of 2 changes.', $run['alone_design_undone']['text'], 'a page design taken back');

	pg_assert_same('1 change undone.' . $under, $run['alone_undone_and_dismissed']['text'], 'one was never applied');
	pg_assert_same('The article was not published, it waits for approval.', $run['alone_undone_and_waiting']['text'], 'true of the one that waits');
	pg_assert_same('Applied 1 of 2 changes.' . $under, $run['person_one_undone']['text'], 'a person had applied them');
	pg_assert_same('2 changes undone.' . $under, $run['person_undone']['text']);
	pg_assert_same('Applied 1 of 2 changes.' . $under, $run['both_job_undone']['text'], 'the one that stands is by a person');
	pg_assert_same('Applied 1 of 2 changes.' . $under, $run['both_person_undone']['text'], 'the one undone was by a person');
	pg_assert_same('Applied 1 of 2 changes.' . $under, $run['person_design_undone']['text']);
	pg_assert_same("1 change undone.\n\nWritten when it was proposed:\nIt waits.", $run['alone_told_undone']['text'], 'words of one that was told stay');

	pg_assert_same('Applied 1 of 2 changes.' . $under, $run['flow_one_undone']['text'], 'any other flow keeps them');
	pg_assert_same('2 changes undone.' . $under, $run['flow_undone']['text']);
}

// The boxes after any other job read the assistant's words, also where the
// job applied everything by itself.
function test_workspace_flow_assist_words_reach_the_boxes_after_a_job()
{
	$run = workspace_flow_assist_words_test_run();
	$words = "Applied 2 changes.\n\nWritten when it was proposed:\nThe article was not published, it waits for approval.";
	$data = ws_assist_result_data($run['flow_job'], array());

	pg_assert_same($words, $run['flow_applied']['text']);
	pg_assert_same('Applied 2 changes.', $run['flow_applied']['card']);
	pg_assert_same($words, $data['answer']);
	pg_assert_same('Applied 2 changes.', $data['summary']);
}

function test_workspace_flow_assist_words_approved_at_once()
{
	$counts = array('proposed' => 1, 'applied' => 1, 'pending' => 0, 'undone' => 0);
	$said = array('text' => 'The name was changed and waits for your approval.', 'total' => 1, 'applied' => 0, 'claims' => true);

	pg_assert_same('Applied 1 change.', ws_assist_words_test_now($said, $counts)['short'], 'words written before the approval stand apart');
	pg_assert_same('Applied 1 change.', ws_assist_words_test_now(array('applied' => 1) + $said, $counts)['short'], 'and so do those written before the job applied it');
	pg_assert_same('', ws_assist_words_test_now(array('applied' => 1, 'told' => true) + $said, $counts)['short']);
	pg_assert_same('Applied 1 change.', ws_assist_words_test_now(array('text' => '', 'claims' => false) + $said, $counts)['text']);
}

function ws_assist_words_test_now($said, $counts)
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_words.php');

	return ws_assist_words_now($said, $counts);
}

// A value holds a word of the record's kind, and its lines as written.
function test_workspace_flow_assist_words_values_hold_no_names()
{
	$job = array('id' => 1, 'mode' => 'single', 'summary' => "Looked at <#product:203>.\n- **<#page:4>** next.");
	$items = array(array('title' => 'Shoe', 'record_type' => 'product', 'record_id' => 203, 'url' => '', 'state' => 'question', 'question' => 'Is <#product:203> on sale?'));
	$data = ws_assist_result_data($job, $items);

	pg_assert_same("Looked at a product.\n- **a page** next.", $data['answer']);
	pg_assert_false(strpos($data['summary'], '<#'));
	pg_assert_same('Shoe: Is a product on sale?', $data['questions']);
	pg_assert_same('Looked at', ws_assist_words_short(array('summary' => 'Looked at <#product:20')), 'a tag cut by the length');
}

// A tag written with &lt; or without its brackets is kept as the tag it is,
// and left out beside the name its person reads.
function test_workspace_flow_assist_words_keep_a_loose_tag_as_a_tag()
{
	$run = workspace_flow_assist_words_test_run();

	pg_assert_same('Read <#product:203>, Adult ticket and Product (<#product:205>). Then Adult ticket.', $run['tags']['text']);

	// Words kept before, and a question, which is kept as it came.
	$job = array('id' => 1, 'mode' => 'single', 'summary' => 'Looked at &lt;#product:203&gt; and (#page:4), colour #fff000.');
	$items = array(array('title' => 'Shoe', 'record_type' => 'product', 'record_id' => 203, 'url' => '', 'state' => 'question', 'question' => 'Is #product:203 on sale?'));
	$data = ws_assist_result_data($job, $items);

	pg_assert_same('Looked at a product and (a page), colour #fff000.', $data['summary']);
	pg_assert_same('Shoe: Is a product on sale?', $data['questions']);
	pg_assert_same(2, substr_count(pg_test_function_source('ws_assist_words_named'), 'ws_loose_tags_read('), 'the card\'s line and its questions');
}

// The card names it by its reader's rights: a locked record by its kind.
function test_workspace_flow_assist_words_card_names_for_its_reader()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_words.php');
	$plain = array(5 => array('line' => 'No <b>tag</b> **here**', 'rows' => array(), 'questions' => array()));
	pg_assert_same($plain, ws_assist_words_named(array(), $plain), 'nothing is read for a card without a tag');

	$named = pg_test_function_source('ws_assist_words_named');
	pg_assert_same(1, substr_count($named, 'ws_refs_resolve($viewer, $tokens)'), 'one read for all the cards');
	pg_assert_contains('ws_plain_line($viewer, $text, $refs)', $named);
	pg_assert_contains('ws_assist_words_named($viewer, $cards)', pg_test_function_source('ws_assist_cards_map'));
}

function test_workspace_flow_assist_words_are_renewed()
{
	pg_assert_contains('ws_assist_words_kept($row, ', pg_test_function_source('ws_assist_answered'));
	pg_assert_contains('ws_assist_words_renew($job_id);', pg_test_function_source('ws_assist_job_settle'));
	pg_assert_contains("ws_assist_words_renew((int) \$change['assist_job_id']);", pg_test_function_source('ws_agent_undo_said'));
}

function test_workspace_flow_assist_words_renewed_by_every_take_back()
{
	// Taking back is not deciding: no settle follows, so each says it itself.
	foreach (array('designer_ai.php' => 'pg_design_ai_revert', 'workspace/agent_tiers.php' => 'ws_agent_undo_said') as $file => $function) {
		preg_match('/^function ' . $function . '\(.*?^}$/ms', file_get_contents(dirname(__DIR__) . '/pinegrap/includes/' . $file), $code);
		pg_assert_true(strpos($code[0] ?? '', 'ws_assist_words_renew(') !== false, $function);
	}
}

// A run that made one new record and had one more proposal refused must not
// say that none could be made.
function test_workspace_flow_assist_words_refused_beside_a_made_one()
{
	$run = workspace_flow_assist_words_test_run();
	$none = 'A new record could not be made.';
	$more = 'One more proposal for a new record was not accepted.';
	$expected = array('alone' => $none, 'waiting' => $more, 'applied' => $more, 'undone' => $more, 'dismissed' => $none, 'failed' => $none, 'stale' => $none,
		'other_kind' => $none, 'product' => 'One more proposal for a new product was not accepted.', 'trial' => $more);

	foreach ($expected as $case => $line) {
		pg_assert_same(0, strpos((string) ($run['refused_' . $case]['text'] ?? ''), $line), $case);
	}
}
