<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * An AI service that refuses the request itself
 * (includes/workspace/ai_refusal.php): which answers are one, what the
 * person who asked reads, how often the service is called, whether other
 * requests are held, and what is written in the Site Log; for Pinegrap AI
 * and for a model assistant.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_refusal.php');

function workspace_ai_request_refused_answer($http, $body)
{
	$json = is_array($body) ? $body : json_decode($body, true);

	return array('http' => $http, 'json' => is_array($json) ? $json : null, 'body' => is_array($body) ? json_encode($body) : $body, 'headers' => '', 'errno' => 0, 'error' => '');
}

// OpenAI's answer to a conversation that is too long, words of it included.
function workspace_ai_request_refused_too_long()
{
	return array('http' => 400, 'json' => array('error' => array('message' => "This model's maximum context length is 128000 tokens. However, your messages resulted in 190000 tokens (Ayse Yilmaz asked).",
		'type' => 'invalid_request_error', 'param' => 'messages', 'code' => 'context_length_exceeded')));
}

// Runs a request through ws_ai_step() in a process of its own; null when PHP
// cannot be started again or has no SQLite.
function workspace_ai_request_refused_run($input)
{
	if (!function_exists('proc_open') || !defined('PHP_BINARY') || (PHP_BINARY === '') || !extension_loaded('pdo_sqlite')) {
		return null;
	}

	$input += array('steps' => 2, 'state' => array('messages' => array(
		array('role' => 'system', 'content' => 'Rules.'),
		array('role' => 'user', 'content' => 'Which orders are late?'),
	)));
	$process = proc_open(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/ai_request_refused_run.php'), array(array('pipe', 'r'), array('pipe', 'w'), array('pipe', 'w')), $pipes);
	fwrite($pipes[0], json_encode($input));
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

function workspace_ai_request_refused_agent()
{
	return array('id' => 4, 'name' => 'Mira', 'handle' => 'mira', 'provider' => 'openai', 'model' => 'gpt-test', 'key_plain' => 'sk-invented-0000000001', 'door_url' => '', 'door_failures' => 0, 'door_error' => '', 'app_id' => 0);
}

function test_workspace_ai_request_refused_reads_each_shape()
{
	$cases = array(
		'OpenAI, too long'      => array(400, workspace_ai_request_refused_too_long()['json'], 'too_long'),
		'OpenAI, a long string' => array(400, array('error' => array('message' => "Invalid 'messages[1].content': string too long.", 'code' => 'string_above_max_length')), 'too_long'),
		'Anthropic, too long'   => array(400, array('type' => 'error', 'error' => array('type' => 'invalid_request_error', 'message' => 'prompt is too long: 208310 tokens > 200000 maximum')), 'too_long'),
		'Anthropic, with room'  => array(400, array('type' => 'error', 'error' => array('type' => 'invalid_request_error', 'message' => 'input length and `max_tokens` exceed context limit: 188240 + 21333 > 200000')), 'too_long'),
		'Gemini, too long'      => array(400, array(array('error' => array('code' => 400, 'message' => 'The input token count (1200000) exceeds the maximum number of tokens allowed (1048576).', 'status' => 'INVALID_ARGUMENT'))), 'too_long'),
		'llama.cpp, too long'   => array(400, array('error' => array('code' => 400, 'message' => 'the request exceeds the available context size', 'type' => 'exceed_context_size_error')), 'too_long'),
		'plain text, too long'  => array(400, 'Request too large', 'too_long'),
		'413'                   => array(413, '<html>Request Entity Too Large</html>', 'too_long'),
		'plain text'            => array(400, 'Bad request', 'refused'),
		'nothing said'          => array(400, '', 'refused'),
		'a parameter'           => array(400, array('error' => array('message' => "Unsupported parameter: 'top_k' is not supported with this model.", 'type' => 'invalid_request_error')), 'refused'),
		'422'                   => array(422, array('detail' => 'Unprocessable'), 'refused'),
		'words of the room'     => array(400, array('error' => array('message' => 'max_tokens is too large: 90000. This model supports at most 16384 completion tokens.', 'type' => 'invalid_request_error')), 'refused'),
		'a model not served'    => array(400, array('error' => array('message' => 'The model `gpt-old` does not exist', 'code' => 'model_not_found')), ''),
		'a model gone'          => array(400, array('error' => array('message' => 'The model `x` has been decommissioned and is no longer supported.')), ''),
		'Gemini, a wrong key'   => array(400, array(array('error' => array('code' => 400, 'message' => 'API key not valid. Please pass a valid API key.', 'status' => 'INVALID_ARGUMENT'))), ''),
		'Anthropic, no credit'  => array(400, array('error' => array('type' => 'invalid_request_error', 'message' => 'Your credit balance is too low to access the Anthropic API.')), ''),
		'429'                   => array(429, array('error' => array('message' => 'Request too large for gpt-4o on tokens per min', 'code' => 'rate_limit_exceeded')), ''),
		'401'                   => array(401, array('error' => array('message' => 'Incorrect key')), ''),
		'404'                   => array(404, 'Not found', ''),
		'500'                   => array(500, 'context length', ''),
		'not reached'           => array(0, '', ''),
	);

	foreach ($cases as $name => $case) {
		pg_assert_same($case[2], ws_ai_refusal(workspace_ai_request_refused_answer($case[0], $case[1])), $name);
	}
}

function test_workspace_ai_request_refused_words_hold_nothing_of_the_service()
{
	$code = function ($code) {
		return ws_ai_refusal_code(workspace_ai_request_refused_answer(400, array('error' => array('message' => 'secret words', 'code' => $code))));
	};

	pg_assert_same('400, invalid_prompt', $code('invalid_prompt'), 'a code is told');
	pg_assert_same('400', $code('sk-abc123'), 'what looks like a key is not');
	pg_assert_same('400', $code("invalid_prompt\n"), 'nor a line break');
	pg_assert_same('400', $code('Ayse Yilmaz asked'), 'nor words');
	pg_assert_same('400', $code(400), 'nor a number');
	pg_assert_same('400', ws_ai_refusal_code(workspace_ai_request_refused_answer(400, 'secret words')), 'nor plain text');
}

function test_workspace_ai_request_refused_shortens_the_tool_answers()
{
	$block = "Note.\n<<<tool answer>>>\n" . str_repeat('ş', 9000) . "\n<<<end tool answer>>>";
	$messages = array(
		array('role' => 'system', 'content' => str_repeat('r', 9000)),
		array('role' => 'user', 'content' => 'Which orders?'),
		array('role' => 'assistant', 'content' => '', 'tool_calls' => array(array('id' => 'a'))),
		array('role' => 'tool', 'tool_call_id' => 'a', 'content' => $block),
		array('role' => 'assistant', 'content' => '', 'tool_calls' => array(array('id' => 'b'), array('id' => 'c'))),
		array('role' => 'tool', 'tool_call_id' => 'b', 'content' => $block),
		array('role' => 'tool', 'tool_call_id' => 'c', 'content' => 'short'),
	);
	$out = ws_ai_refusal_shorter($messages);

	pg_assert_same(count($messages), count($out), 'every message stays');
	pg_assert_same(array($messages[0], $messages[1], $messages[2], $messages[4], $messages[6]), array($out[0], $out[1], $out[2], $out[4], $out[6]), 'only long tool answers change');
	pg_assert_true(mb_strlen($out[3]['content']) < 700, 'an older one is cut more');
	pg_assert_true((mb_strlen($out[5]['content']) > 4000) && (mb_strlen($out[5]['content']) < 4100), 'one of the newest round less');

	foreach (array(3, 5) as $index) {
		pg_assert_same(" …[cut]\n<<<end tool answer>>>", mb_substr($out[$index]['content'], -29), 'the block stays closed and says it is cut');
	}

	pg_assert_same($out, ws_ai_refusal_shorter($out), 'a second time changes nothing');
}

function test_workspace_ai_request_refused_is_not_sent_again()
{
	$plain = array('http' => 400, 'body' => 'Ayse Yilmaz wrote something odd');
	$typed = array('http' => 422, 'json' => array('error' => array('message' => 'Ayse Yilmaz', 'type' => 'invalid_request_error')));
	$long = 'The conversation is too long for %s. Start a new conversation, or ask about fewer records at once.';

	foreach (array('Pinegrap AI' => null, 'Mira' => workspace_ai_request_refused_agent()) as $name => $agent) {
		foreach (array(array($plain, $name . ' refused the request (HTTP 400).'), array($typed, $name . ' refused the request (HTTP 422, invalid_request_error).'),
			array(workspace_ai_request_refused_too_long(), sprintf($long, $name))) as $case) {
			foreach (array(2, 7) as $steps) {
				$left = workspace_ai_request_refused_run(array('agent' => $agent, 'answers' => array($case[0]), 'steps' => $steps));

				if ($left === null) {
					return;
				}

				pg_assert_same(array($case[1]), $left['ended'], $name . ' says it');
				pg_assert_same(1, count($left['calls']), 'one call');
				pg_assert_true(!$left['held'] && ((int) $left['agent']['door_failures'] === 0), 'nobody else waits');
				pg_assert_same(1, count($left['log']), 'one line in the Site Log');
				pg_assert_true(strpos(implode('', $left['log']) . implode('', $left['ended']), 'Ayse') === false, 'with nobody\'s words');
				$kept = $left['error'] . $left['agent']['door_error'];
				pg_assert_same(strpos($case[1], 'too long') === false, $kept !== '', 'the administrator reads a refusal, not a long conversation');
			}
		}
	}
}

function test_workspace_ai_request_refused_too_long_is_asked_once_shorter()
{
	$state = array('messages' => array(
		array('role' => 'system', 'content' => 'Rules.'),
		array('role' => 'user', 'content' => 'Which orders are late?'),
		array('role' => 'assistant', 'content' => '', 'tool_calls' => array(array('id' => 'a', 'type' => 'function', 'function' => array('name' => 'find_records', 'arguments' => '{}')))),
		array('role' => 'tool', 'tool_call_id' => 'a', 'content' => "<<<tool answer>>>\n" . str_repeat('order ', 2000) . "\n<<<end tool answer>>>"),
	));

	foreach (array(null, workspace_ai_request_refused_agent()) as $agent) {
		$left = workspace_ai_request_refused_run(array('agent' => $agent, 'answers' => array(workspace_ai_request_refused_too_long()), 'state' => $state));

		if ($left === null) {
			return;
		}

		pg_assert_same(array('step', 'done'), $left['steps'], 'once more, then the end');
		pg_assert_same(2, count($left['calls']), 'two calls');
		pg_assert_true($left['calls'][1] < $left['calls'][0] - 7000, 'the second one shorter');
		pg_assert_contains('is too long for', implode('', $left['ended']));
		pg_assert_true(!$left['held'], 'nobody else waits');
	}
}

// At the first step the request is begun again: with a talk below half its
// limit nothing but talk_most makes it shorter.
function test_workspace_ai_request_refused_first_step_tells_less_of_the_talk()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_talk_told.php');
	$bound = strpos($source, "\$limit = min(\$limit, (int) \$row['talk_most']);");
	pg_assert_true(($bound !== false) && ($bound < strpos($source, '$told = ws_talk_told_text(ws_talk_told_turns(')), 'the talk is told within it');
	pg_assert_contains("'talk_most' => (int) ceil(ws_talk_tokens(\$sent) / 4)", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/ai_refusal.php'));
}

function test_workspace_ai_request_refused_other_failures_keep_three_tries()
{
	$cases = array(
		array(404, 'Pinegrap AI answered with an error (HTTP 404).', 'Mira answered with an error (HTTP 404).'),
		array(429, 'Pinegrap AI answered with an error (HTTP 429).', 'Mira answered with an error (HTTP 429).'),
		array(401, 'Pinegrap AI answered with an error (HTTP 401).', 'Mira refused the key (HTTP 401).'),
		array(503, 'Pinegrap AI could not be reached or took too long to answer.', 'Mira could not be reached or took too long to answer.'),
		array(0, 'Pinegrap AI could not be reached or took too long to answer.', 'Mira could not be reached or took too long to answer.'),
	);

	foreach ($cases as $case) {
		foreach (array(1 => null, 2 => workspace_ai_request_refused_agent()) as $at => $agent) {
			$left = workspace_ai_request_refused_run(array('agent' => $agent, 'answers' => array(array('http' => $case[0], 'body' => 'Error 400'))));

			if ($left === null) {
				return;
			}

			pg_assert_same(array($case[$at]), $left['ended'], 'HTTP ' . $case[0]);
			pg_assert_same(3, count($left['calls']), 'three calls');
			pg_assert_true($agent ? ((int) $left['agent']['door_failures'] === 3) : $left['held'], 'held as before');
		}
	}
}

function test_workspace_ai_request_refused_flow_boxes_do_not_ask_again()
{
	foreach (array('flow_ai_box.php', 'flow_post_box.php') as $file) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/' . $file);
		$refused = strpos($source, "if (!empty(\$reply['refused'])) {");
		pg_assert_true(($refused !== false) && ($refused < strpos($source, 'ws_step_ai_ask_later($step, $asked, ws_step_ai_unread($reply))')), $file);
	}
}
