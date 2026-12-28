<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A model assistant's answer that holds nothing: its thinking used up the
 * length of the answer, or its provider withheld it. Each further call is
 * paid for, so the request ends soon and says why. Runs through
 * ws_ai_step() (includes/workspace/ai.php) with a stand-in for the provider.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function workspace_model_nothing_said_run($answers, $agent = array())
{
	if (!function_exists('proc_open') || !extension_loaded('pdo_sqlite')) {
		return null;
	}

	$process = proc_open(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/ai_request_refused_run.php'), array(array('pipe', 'r'), array('pipe', 'w'), array('pipe', 'w')), $pipes);
	fwrite($pipes[0], json_encode(array(
		'agent'   => $agent + array('id' => 4, 'name' => 'Mira', 'handle' => 'mira', 'provider' => 'gemini', 'model' => 'test', 'key_plain' => 'invented-0000000001', 'door_url' => '', 'door_failures' => 0, 'door_error' => '', 'app_id' => 0),
		'answers' => $answers,
		'steps'   => 1,
		'state'   => array('messages' => array(array('role' => 'system', 'content' => 'Rules.'), array('role' => 'user', 'content' => 'Which orders are late?'))),
	)));
	fclose($pipes[0]);
	$said = stream_get_contents($pipes[1]);
	fclose($pipes[1]);
	fclose($pipes[2]);
	proc_close($process);
	$parts = explode('@@RESULT@@', (string) $said, 2);
	$read = json_decode($parts[1] ?? '', true);
	pg_assert_true(is_array($read) && (trim($parts[0]) === ''), 'the run answers cleanly: ' . mb_substr($said, 0, 600));

	return is_array($read) ? $read : null;
}

function workspace_model_nothing_said_answer($finish, $content = '', $calls = array())
{
	return array('http' => 200, 'json' => array('choices' => array(array('finish_reason' => $finish,
		'message' => array('role' => 'assistant', 'content' => $content) + ($calls ? array('tool_calls' => $calls) : array())))));
}

function test_workspace_model_nothing_said_thinking_used_up_the_answer()
{
	$left = workspace_model_nothing_said_run(array(workspace_model_nothing_said_answer('length')));

	if ($left === null) {
		return;
	}

	pg_assert_same(array('step', 'done'), $left['steps'], 'once more, then the end');
	pg_assert_same(array(3000, 3000 + WS_MODEL_THINK_ROOM), $left['rooms'], 'the second call has more room');
	pg_assert_same(array('Mira used up the length of its answer before it wrote anything. Ask for less at once, or choose another model for it.'), $left['ended'], 'the reason is said');
}

function test_workspace_model_nothing_said_provider_withheld_the_answer()
{
	$left = workspace_model_nothing_said_run(array(workspace_model_nothing_said_answer('content_filter')));

	if ($left === null) {
		return;
	}

	pg_assert_same(array('done'), $left['steps'], 'the same question gets the same refusal: not asked again');
	pg_assert_same(array('The model provider of Mira withheld the answer to this request.'), $left['ended'], 'the reason is said');
}

function test_workspace_model_nothing_said_with_no_reason_is_asked_twice_more()
{
	$left = workspace_model_nothing_said_run(array(workspace_model_nothing_said_answer('stop')));

	if ($left === null) {
		return;
	}

	pg_assert_same(array('step', 'step', 'done'), $left['steps'], 'three calls in all');
	pg_assert_same(array('Mira could not finish the answer.'), $left['ended']);
}

// An answer cut at its length read as whole: it now says so itself.
function test_workspace_model_nothing_said_cut_answer_says_so()
{
	$note = 'The answer was cut off here: it reached its length limit.';
	$cut = workspace_model_nothing_said_run(array(workspace_model_nothing_said_answer('length', 'Order 12 is late, order 14 is')));

	if ($cut === null) {
		return;
	}

	pg_assert_same(array("Order 12 is late, order 14 is\n\n" . $note), $cut['ended'], 'the words, then the note');

	$whole = workspace_model_nothing_said_run(array(workspace_model_nothing_said_answer('stop', 'Order 12 is late.')));
	pg_assert_same(array('Order 12 is late.'), $whole['ended'], 'a whole answer has none');
}

// Some services give their calls no id, or all of them the same one: each
// result then has to find its own call.
function test_workspace_model_nothing_said_calls_without_an_id()
{
	$call = function ($id) {
		return array('id' => $id, 'type' => 'function', 'function' => array('name' => 'answer', 'arguments' => 'not json'));
	};
	$left = workspace_model_nothing_said_run(array(
		workspace_model_nothing_said_answer('tool_calls', '', array($call(''), $call(''), $call('a'), $call('a'))),
		workspace_model_nothing_said_answer('stop', 'Order 12 is late.'),
	));

	if ($left === null) {
		return;
	}

	$ids = array();
	$answered = array();

	foreach ($left['state']['messages'] as $message) {
		$ids = array_merge($ids, array_column($message['tool_calls'] ?? array(), 'id'));

		if ($message['role'] === 'tool') {
			$answered[] = $message['tool_call_id'];
		}
	}

	pg_assert_same(4, count($ids), 'four calls kept');
	pg_assert_false(in_array('', $ids, true), 'each has an id');
	pg_assert_same($ids, array_values(array_unique($ids)), 'of its own');
	pg_assert_same($ids, $answered, 'and its result names it');
	pg_assert_true(in_array('a', $ids, true), 'an id that came is kept');
}
