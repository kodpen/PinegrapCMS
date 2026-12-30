<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for how the Workspace's Pinegrap AI loop (includes/workspace/ai.php)
 * reads the gateway's refusal for the licence's allowance (HTTP 429,
 * quota_exceeded, with its reason and Retry-After), the sentence the asker is
 * shown for it, and the answer an earlier step already wrote.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Function definitions only: nothing in this file runs a query when loaded.
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai.php');

// A stand-in 429 of the gateway, as ws_ai_http() keeps it.
function workspace_ai_allowance_429($reason, $retry_after = null)
{
	$json = array('error' => array(
		'code'    => 'quota_exceeded',
		'reason'  => $reason,
		'message' => 'Today\'s AI tokens of this licence are used up (2000000 a day). They renew at 00:00 Istanbul time.',
	));

	$headers = "HTTP/1.1 429 Too Many Requests\r\nContent-Type: application/json\r\n"
		. (($retry_after !== null) ? 'retry-after: ' . $retry_after . "\r\n" : '') . "\r\n";

	return array('http' => 429, 'json' => $json, 'body' => json_encode($json), 'headers' => $headers, 'errno' => 0, 'error' => '');
}

function test_workspace_ai_allowance_reads_each_reason()
{
	foreach (array('daily_tokens_used', 'month_budget', 'call_too_large', 'calls_running') as $reason) {
		pg_assert_same(array('reason' => $reason, 'retry_after' => 3600), ws_ai_quota_refusal(workspace_ai_allowance_429($reason, '3600')), $reason);
	}
}

function test_workspace_ai_allowance_retry_after_is_optional_and_bounded()
{
	pg_assert_same(0, ws_ai_quota_refusal(workspace_ai_allowance_429('daily_tokens_used'))['retry_after'], 'no header');
	pg_assert_same(0, ws_ai_quota_refusal(workspace_ai_allowance_429('daily_tokens_used', 'soon'))['retry_after'], 'not a number');
	pg_assert_same(31 * 86400, ws_ai_quota_refusal(workspace_ai_allowance_429('month_budget', '99999999'))['retry_after'], 'capped at 31 days');

	// A redirect's header block before the 429's: the last block counts.
	$response = workspace_ai_allowance_429('daily_tokens_used', '120');
	$response['headers'] = "HTTP/1.1 302 Found\r\nRetry-After: 5\r\n\r\n" . $response['headers'];
	pg_assert_same(120, ws_ai_quota_refusal($response)['retry_after'], 'the last header block');
}

function test_workspace_ai_allowance_other_answers_are_no_refusal()
{
	$none = array('reason' => '', 'retry_after' => 0);

	pg_assert_same($none, ws_ai_quota_refusal(array('http' => 429, 'json' => array('error' => array('message' => 'Slow down')), 'headers' => '')), 'a 429 without the code');
	pg_assert_same($none, ws_ai_quota_refusal(workspace_ai_allowance_429('something_new', '60')), 'an unknown reason');

	$ok = workspace_ai_allowance_429('daily_tokens_used', '60');
	$ok['http'] = 503;
	pg_assert_same($none, ws_ai_quota_refusal($ok), 'not a 429');
	pg_assert_same($none, ws_ai_quota_refusal(array()), 'nothing');
}

function test_workspace_ai_allowance_sentence_is_pinegraps_own()
{
	$now = mktime(21, 0, 0, 12, 20, 2026);

	$daily = ws_ai_quota_sentence('daily_tokens_used', 3 * 3600, $now);
	pg_assert_same(lang(array('string' => 'Today\'s Pinegrap AI allowance is used up. It renews at {var:1}.', 'vars' => pg_short_time_text($now + 3 * 3600, 'time'))), $daily, 'the day, with its renewal');
	pg_assert_false(strpos($daily, 'Istanbul') !== false, 'not the gateway\'s words');

	pg_assert_same(lang('Today\'s Pinegrap AI allowance is used up.'), ws_ai_quota_sentence('daily_tokens_used', 0, $now), 'the day, no Retry-After');
	pg_assert_same(lang('This month\'s Pinegrap AI budget is used up.'), ws_ai_quota_sentence('month_budget', 3 * 3600, $now), 'the month: its Retry-After is not when it renews');
	pg_assert_same(lang('This month\'s Pinegrap AI budget is used up.'), ws_ai_quota_sentence('month_budget', 0, $now), 'the month, no Retry-After');
	pg_assert_true(ws_ai_quota_sentence('call_too_large', 0, $now) !== '', 'a call too large');
	pg_assert_true(ws_ai_quota_sentence('calls_running', 10, $now) !== '', 'calls running');
	pg_assert_same('', ws_ai_quota_sentence('', 0, $now), 'no refusal');
}

function test_workspace_ai_allowance_http_error_uses_the_sentence()
{
	$said = ws_ai_http_error(workspace_ai_allowance_429('call_too_large'));

	pg_assert_same(ws_ai_quota_sentence('call_too_large', 0, time()), $said, 'a known reason in Pinegrap\'s words');
	pg_assert_false(strpos($said, 'HTTP 429') !== false, 'no HTTP code');

	$other = ws_ai_http_error(array('http' => 429, 'json' => array('error' => array('message' => 'Slow down')), 'errno' => 0, 'error' => ''));
	pg_assert_true(strpos($other, 'Slow down') !== false, 'an unknown 429 keeps the gateway\'s words');
}

function test_workspace_ai_allowance_written_answer_is_found()
{
	$state = array('messages' => array(
		array('role' => 'system', 'content' => 'rules'),
		array('role' => 'user', 'content' => 'How many orders today?'),
		array('role' => 'assistant', 'content' => 'Today there are 12 orders.', 'tool_calls' => array(array('id' => 'c1'))),
		array('role' => 'tool', 'tool_call_id' => 'c1', 'content' => '{}'),
	));

	pg_assert_same('Today there are 12 orders.', ws_ai_written_answer($state), 'the last turn\'s words');

	$state['messages'][] = array('role' => 'assistant', 'content' => '', 'tool_calls' => array(array('id' => 'c2')));
	pg_assert_same('', ws_ai_written_answer($state), 'a later turn without words: nothing written');

	pg_assert_same('', ws_ai_written_answer(array('messages' => array(array('role' => 'user', 'content' => 'Hi')))), 'no turn yet');
	pg_assert_same('', ws_ai_written_answer(null), 'no state');
	pg_assert_same('', ws_ai_written_answer(array('messages' => array(array('role' => 'assistant', 'content' => 'functions.read_record({"kind":"order"})')))), 'a tool call written as words');
}

// The attempt given back while the licence's other calls run: the column is
// unsigned, and one taken off a count that an edit set back to 0 fails the
// query before GREATEST(…, 0) reads it.
function test_workspace_ai_allowance_attempt_given_back_never_below_zero()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/ai.php');

	pg_assert_contains('ai_attempts = IF(ai_attempts > 0, ai_attempts - 1, 0)', $source);
	pg_assert_true(strpos($source, 'GREATEST(ai_attempts - 1') === false, 'no difference is taken before the count is asked');
}
