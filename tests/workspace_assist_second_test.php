<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the second assistant of the "Complete with an assistant" flow
 * box (includes/workspace/assist_second.php): "If it does not answer" (the
 * settings kept, the hand-over point, the line the card and the record
 * show) and "Second pair of eyes" (the settings kept, the review request's
 * mark, the hand-over text, how the answer is read, a row set aside never
 * applied).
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

// "If it does not answer": a second assistant other than the first, after 15 minutes unless set
function test_workspace_assist_fallback_kept()
{
	pg_assert_same(array('assistant' => '', 'after' => 15), ws_step_assist_fallback_normalize(null, 'ai'), 'none by default');
	pg_assert_same(array('assistant' => 'model:4', 'after' => 15), ws_step_assist_fallback_normalize(array('assistant' => 'model:4'), 'ai'));
	pg_assert_same(array('assistant' => 'claude', 'after' => 30), ws_step_assist_fallback_normalize(array('assistant' => 'claude', 'after' => '30'), 'ai'));
	pg_assert_same('', ws_step_assist_fallback_normalize(array('assistant' => 'ai'), 'ai')['assistant'], 'never the first again');
	pg_assert_same('', ws_step_assist_fallback_normalize(array('assistant' => 'app:3'), 'ai')['assistant'], 'no other kind');
	pg_assert_same(WS_ASSIST_FALLBACK_MIN, ws_step_assist_fallback_normalize(array('assistant' => 'claude', 'after' => 1), 'ai')['after']);
	pg_assert_same(WS_ASSIST_FALLBACK_MAX, ws_step_assist_fallback_normalize(array('assistant' => 'claude', 'after' => 9999), 'ai')['after']);

	$config = ws_step_assist_normalize(array('assistant' => 'ai', 'fallback' => array('assistant' => 'agent:7', 'after' => 5)));
	pg_assert_same(array('assistant' => 'agent:7', 'after' => 5), $config['fallback'], 'kept by the box');
	pg_assert_same(array('assistant' => ''), ws_step_assist_normalize(array('assistant' => 'ai'))['second'], 'a box saved before has none');
}

// "Second pair of eyes": None by default, never the first assistant itself
function test_workspace_assist_second_kept()
{
	pg_assert_same(array('assistant' => ''), ws_step_assist_second_normalize(null, 'ai'));
	pg_assert_same(array('assistant' => 'claude'), ws_step_assist_second_normalize(array('assistant' => 'claude'), 'ai'));
	pg_assert_same(array('assistant' => ''), ws_step_assist_second_normalize(array('assistant' => 'claude'), 'claude'));
	pg_assert_same(array('assistant' => 'mcp:2'), ws_step_assist_normalize(array('assistant' => 'ai', 'second' => array('assistant' => 'mcp:2')))['second']);
}

// the hand-over point: the job's own request still open once "after" has passed, once a job
function test_workspace_assist_fallback_due()
{
	$now = 1800000000;
	$config = array('assistant' => 'ai', 'fallback' => array('assistant' => 'model:4', 'after' => 15));
	$request = array('id' => 9, 'status' => 'queued', 'message_id' => 0, 'note_text' => 'Keep the blog current', 'created_at' => $now - 15 * 60);

	pg_assert_true(ws_assist_fallback_due($config, $request, $now), 'not answered in 15 minutes');
	pg_assert_true(ws_assist_fallback_due($config, array('status' => 'running') + $request, $now), 'taken up but silent');
	pg_assert_true(!ws_assist_fallback_due($config, array('created_at' => $now - 14 * 60) + $request, $now), 'before its time');
	pg_assert_true(!ws_assist_fallback_due($config, array('status' => 'answered') + $request, $now), 'answered');
	pg_assert_true(!ws_assist_fallback_due($config, array('message_id' => 55) + $request, $now), 'an answer or a reply on the card is not handed over');
	pg_assert_true(!ws_assist_fallback_due($config, array('note_text' => ws_assist_second_note(array(3))) + $request, $now), 'nor a second pair of eyes');
	pg_assert_true(!ws_assist_fallback_due(array('passed' => array('from' => 'ai', 'to' => 'model:4', 'at' => $now - 60)) + $config, $request, $now), 'handed over once');
	pg_assert_true(!ws_assist_fallback_due(array('fallback' => array('assistant' => '', 'after' => 15)) + $config, $request, $now), 'none set');
	pg_assert_true(!ws_assist_fallback_due($config, null, $now), 'no request');

	pg_assert_same($now + 60, ws_assist_fallback_wake($config, array('created_at' => $now - 14 * 60) + $request, $now), 'the look comes back when it is due');
	pg_assert_same(0, ws_assist_fallback_wake($config, array('status' => 'answered') + $request, $now));
}

// card and record name both assistants and the time of the hand-over
function test_workspace_assist_passed_text()
{
	$at = mktime(9, 15, 0, 3, 2, 2026);

	pg_assert_same('The job passed from Pinegrap AI to Atölye GPT at 09:15.', ws_assist_passed_text('Pinegrap AI', 'Atölye GPT', $at));
}

// a review request is told apart by its mark, which names the proposals it looks at
function test_workspace_assist_second_note()
{
	$note = ws_assist_second_note(array(12, '13', 12, 0));

	pg_assert_same(array(12, 13), ws_assist_second_ids($note));
	pg_assert_same(null, ws_assist_second_ids('Keep the blog current'), 'the job\'s own request');
	pg_assert_same(null, ws_assist_second_ids(''), 'nothing');
}

// the answer read: a line for each proposal; one not named is set aside
function test_workspace_assist_second_verdicts()
{
	$text = "#12 suitable\n#13 not suitable: the tariff date has no source\nSomething else said.";
	$verdicts = ws_assist_second_verdicts($text, array(12, 13, 14));

	pg_assert_same(array('ok' => true, 'reason' => ''), $verdicts[12]);
	pg_assert_same(array('ok' => false, 'reason' => 'the tariff date has no source'), $verdicts[13]);
	pg_assert_true(!$verdicts[14]['ok'], 'not named is set aside');
	pg_assert_true($verdicts[14]['reason'] !== '', 'with its reason');

	$loose = ws_assist_second_verdicts("- #12: Suitable.\n* #13 — NOT SUITABLE - too long", array(12, 13));
	pg_assert_true($loose[12]['ok'], 'marks and case');
	pg_assert_same('too long', $loose[13]['reason']);

	pg_assert_same(array(), ws_assist_second_verdicts('#99 suitable', array()), 'only the proposals asked about');
}

// the row's line, and the rows set aside: never applied at once nor by the time's end
function test_workspace_assist_second_aside()
{
	pg_assert_same('Second pair of eyes: suitable', ws_assist_second_line(array('ok' => true, 'reason' => '')));
	pg_assert_same('Second pair of eyes: not suitable · "no source"', ws_assist_second_line(array('ok' => false, 'reason' => 'no source')));
	pg_assert_same('Second pair of eyes: looking', ws_assist_second_line(null));

	$config = array('second' => array('assistant' => 'claude'), 'second_seen' => array('12' => array('ok' => true, 'reason' => ''), '13' => array('ok' => false, 'reason' => 'no source')));

	pg_assert_same(array(13), ws_assist_second_aside_ids($config));
	pg_assert_true(ws_assist_second_may_apply($config, 12), 'suitable: the gate decides');
	pg_assert_true(!ws_assist_second_may_apply($config, 13), 'set aside under Applies');
	pg_assert_true(!ws_assist_second_may_apply($config, 14), 'not looked at yet');
	pg_assert_true(ws_assist_second_may_apply(array(), 14), 'a box with no second pair of eyes');

	// "When the time ends: Apply" leaves a row set aside to a person.
	pg_assert_same(array(12 => true, 13 => false), ws_assist_second_close_filter(array(12 => true, 13 => true), $config));
}

// the hand-over gives the instruction, the record and the proposals as data, and how to answer
function test_workspace_assist_second_handover_text()
{
	$text = ws_assist_second_handover_text(array(
		'instruction' => 'Keep the blog current.',
		'records'     => array('<<<record>>>title: Winter care<<<end record>>>'),
		'proposals'   => array(array('id' => 12, 'type' => 'page', 'action' => 'update', 'record_id' => 5, 'fields' => array(array('name' => 'title', 'value' => 'Winter garden care')), 'reason' => 'Clearer')),
		'answer'      => 'POST /workspace/claude/requests/40/answer',
	));

	pg_assert_true(strpos($text, 'Keep the blog current.') !== false, 'the instruction');
	pg_assert_true(strpos($text, 'Winter care') !== false, 'the record');
	pg_assert_true(strpos($text, '#12') !== false, 'each proposal by its number');
	pg_assert_true(strpos($text, 'Winter garden care') !== false, 'its values');
	pg_assert_true(strpos($text, '<<<proposal 12>>>') !== false, 'as data');
	pg_assert_true(strpos($text, 'not suitable') !== false, 'how to answer');
	pg_assert_true(strpos($text, 'Change nothing') !== false, 'read only');
	pg_assert_true(strpos($text, '/answer') !== false, 'the answer route');
}

function test_workspace_assist_second_verdicts_never_overturned()
{
	// A proposal found not suitable stays set aside, whatever a later line
	// says of it: two answers for one proposal are no clear answer.
	$verdicts = ws_assist_second_verdicts("#12 not suitable: the price is made up\n#13 suitable\n\n#12 suitable", array(12, 13));
	pg_assert_false($verdicts[12]['ok'], 'a later suitable does not overturn not suitable');
	pg_assert_same('the price is made up', $verdicts[12]['reason'], 'its reason is kept');
	pg_assert_true($verdicts[13]['ok'], 'another proposal is read as given');

	$verdicts = ws_assist_second_verdicts("#12 suitable\n#12 not suitable: too long", array(12));
	pg_assert_false($verdicts[12]['ok'], 'a later not suitable sets it aside');
	pg_assert_same('too long', $verdicts[12]['reason'], 'with its reason');
}

function test_workspace_assist_second_review_reads_add_no_record()
{
	// A review reads records to check proposals against them; a record it
	// reads is no record of the job: no item (a list's cursor and its
	// counts are its items), its read line kept on the job.
	$state = ws_assist_second_state('system', 'brief', array('form:4', 'product:9'));
	pg_assert_true(array_key_exists('item', $state) && ($state['item'] === 0), 'the review works on no item of the job');
	pg_assert_same(array(), $state['proposals']['changes'], 'it proposes nothing');
	pg_assert_same(0, $state['changes_max'], 'and may propose nothing');
	pg_assert_true(in_array('form:4', $state['seen'], true) && in_array('product:9', $state['seen'], true), 'the proposals\' records are known to it');

	$read = pg_test_function_source('ws_assist_tool_run');
	pg_assert_contains("isset(\$state['item']) ? (int) \$state['item']", $read, 'read_record takes the turn\'s item when the state names one');
}

// "If it does not answer" handed the job to the box's own second pair of
// eyes: nobody reviews its proposals, a person decides on each
function test_workspace_assist_second_did_job_waits_for_a_person()
{
	$passed = array('from' => 'ai', 'to' => 'claude', 'at' => 1800000000, 'from_name' => 'Pinegrap AI', 'to_name' => 'Claude');
	$config = array('assistant' => 'claude', 'fallback' => array('assistant' => 'claude', 'after' => 5), 'second' => array('assistant' => 'claude'), 'passed' => $passed);

	pg_assert_true(ws_assist_second_did_job($config), 'the second pair of eyes did the job itself');
	pg_assert_true(!ws_assist_second_may_apply($config, 12), 'not applied at once');
	pg_assert_same(array(12 => false, 13 => false), ws_assist_second_close_filter(array(12 => true, 13 => true), $config), 'not applied when the time ends');
	pg_assert_same(array(), ws_assist_second_aside_ids($config), 'not kept aside: approving one by one and Approve all apply them');
	pg_assert_contains('ws_assist_second_did_job(', pg_test_function_source('ws_assist_apply_at_once'), 'no caller applies them at once');

	// No hand-over: the second pair of eyes reviews the first as today.
	$usual = array('assistant' => 'ai', 'second' => array('assistant' => 'claude'), 'second_seen' => array('12' => array('ok' => true, 'reason' => '')));
	pg_assert_true(!ws_assist_second_did_job($usual), 'no hand-over');
	pg_assert_true(ws_assist_second_may_apply($usual, 12), 'found suitable: the gate decides');
	pg_assert_true(!ws_assist_second_may_apply($usual, 13), 'not looked at yet');

	// A hand-over the channel refused leaves the job with the first.
	$refused = array('assistant' => 'ai', 'second' => array('assistant' => 'claude'), 'passed' => array('refused' => 1) + $passed);
	pg_assert_true(!ws_assist_second_did_job($refused), 'refused hand-over');

	// A fallback other than the second pair of eyes: it still reviews.
	$other = array('assistant' => 'model:4', 'second' => array('assistant' => 'claude'), 'passed' => array('to' => 'model:4') + $passed,
		'second_seen' => array('12' => array('ok' => true, 'reason' => '')));
	pg_assert_true(!ws_assist_second_did_job($other), 'different assistants');
	pg_assert_true(ws_assist_second_may_apply($other, 12), 'reviewed: the gate decides');
	pg_assert_true(!ws_assist_second_may_apply($other, 13), 'waits for the review');

	// No hand-over and no second: applied where the gate says so.
	pg_assert_true(!ws_assist_second_did_job(array('assistant' => 'ai')), 'a box with neither');
	pg_assert_true(ws_assist_second_may_apply(array('assistant' => 'ai', 'passed' => array('to' => 'claude') + $passed), 12), 'a hand-over with no second pair of eyes');
}

// the card says why a person decides, its rows keep their buttons
function test_workspace_assist_second_did_job_card()
{
	$passed = array('from' => 'ai', 'to' => 'claude', 'at' => 1800000000, 'from_name' => 'Pinegrap AI', 'to_name' => 'Claude');
	$job = array('config' => json_encode(array('assistant' => 'claude', 'second' => array('assistant' => 'claude'), 'passed' => $passed)));
	$card = array('line' => '', 'rows' => array(array('change' => 12, 'line' => '', 'buttons' => array('diff', 'apply'), 'pill' => array('label' => 'Proposal'))), 'foot' => array('approve' => 1));
	$out = ws_assist_second_card($card, $job);

	pg_assert_contains('Claude is also the second pair of eyes and did the job itself; a person decides on its proposals.', $out['line'], 'the line says why');
	pg_assert_same(array('diff', 'apply'), $out['rows'][0]['buttons'], 'the row is approved as any other');
	pg_assert_same(1, $out['foot']['approve'], 'Approve all counts it');
	pg_assert_true(strpos($out['rows'][0]['line'], 'Second pair of eyes') === false, 'no review is shown as looking');
}

/**
 * What ws_assist_second_keep() applies, with whose rights, for a job of an
 * assistant while assistant 9 checks.
 */
function workspace_assist_second_test_applied($assistant, $actor = 5, $ok = true)
{
	if (!function_exists('PgAssistSecondKeep\ws_assist_second_keep')) {
		eval('namespace PgAssistSecondKeep; class S { public static $job; public static $applied = array(); } '
			. pg_test_function_source('ws_assist_second_keep') . pg_test_function_source('ws_assist_second_keep_own') . pg_test_function_source('ws_assist_second_item') . '
			function ws_keeper_second_keep($job, $request, $verdicts) { return array(); }
			function ws_keeper_second_again($job, $actor, $ids) { return false; }
			function ws_assist_job($id) { return S::$job; }
			function ws_assist_second_name($agent) { return "Nine"; }
			function ws_assist_config_change($id, $change) { }
			function ws_assist_job_tokens_set($id) { return "x = 1"; }
			function db($sql) { }
			function e($text) { return $text; }
			function db_value($sql) { return 0; }
			function db_item($sql) { return array("id" => 3, "record_type" => "product", "action" => "update", "record_id" => 8); }
			function ws_ai_viewer($id) { return array("id" => $id); }
			function ws_assist_item_type($type) { return $type; }
			function ws_assist_log($id, $kind, $values, $item) { }
			function ws_message_touch($id) { }
			function ws_assist_job_settle($id) { }
			function ws_model_agent_row($id) { return ($id === 4) ? array("id" => 4, "app_id" => 40) : null; }
			function ws_assist_apply_at_once($job, $actor, $change, $item) { S::$applied[] = \ws_model_running(); return true; }');
	}

	\PgAssistSecondKeep\S::$job = array('id' => 7, 'assistant' => $assistant, 'actor_id' => $actor, 'message_id' => 0, 'config' => '');
	\PgAssistSecondKeep\S::$applied = array();
	$checker = array('id' => 9, 'app_id' => 90);

	return ws_model_run_as($checker, function () use ($ok, $checker) {
		\PgAssistSecondKeep\ws_assist_second_keep(array('id' => 6, 'assist_job_id' => 7, 'agent' => 'model:9'), array(3 => array('ok' => $ok, 'reason' => '')));

		return array(\PgAssistSecondKeep\S::$applied, ws_model_running() === $checker);
	});
}

// What a second assistant checked is applied with the rights of the job's own.
function test_workspace_assist_second_applies_as_the_jobs_own_assistant()
{
	$own = array('id' => 4, 'app_id' => 40);

	pg_assert_same(array(array($own), true), workspace_assist_second_test_applied('model:4'), 'and the one that checks goes on after it');
	pg_assert_same(array(array($own), true), workspace_assist_second_test_applied('model:4', PG_SITE_KEEPER_ID), 'a job of the Site keeper');
	pg_assert_same(array(array(null), true), workspace_assist_second_test_applied('ai'), 'Pinegrap AI\'s own');
	pg_assert_same(array(array(), true), workspace_assist_second_test_applied('model:5'), 'an assistant that is gone: it stays a proposal');
	pg_assert_same(array(array(), true), workspace_assist_second_test_applied('model:4', 5, false), 'not suitable');
}
