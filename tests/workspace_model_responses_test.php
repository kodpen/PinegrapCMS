<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Responses API of a model assistant's provider
 * (includes/workspace/model_responses.php): the request, the answer and the
 * items a tool round hands back, on the shapes the providers document. The
 * calls run in a process of their own (tests/helpers/model_call_run.php)
 * against a stand-in for the provider. Also held here: what the chat and
 * Anthropic ways send.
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

if (!defined('PG_INIT_LOADED')) {
	define('PG_INIT_LOADED', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/model_responses.php');

// The calls made through the stand-in: sent (method, url, raw, body), the
// answers as the loop reads them, the error sentences, whether the file was
// loaded before and after. null where no process can be started.
function workspace_model_responses_test_run($calls, $answers, $agent = array(), $think = false)
{
	if (!function_exists('proc_open') || !defined('PHP_BINARY') || (PHP_BINARY === '')) {
		return null;
	}

	$agent += array('provider' => 'openai', 'model' => 'm-1', 'name' => 'Helper', 'door_url' => '', 'key_plain' => 'stand-in-key-000');
	$process = proc_open(escapeshellarg(PHP_BINARY) . ' -d display_errors=stderr -d error_reporting=-1 ' . escapeshellarg(__DIR__ . '/helpers/model_call_run.php'), array(array('pipe', 'r'), array('pipe', 'w'), array('pipe', 'w')), $pipes);
	pg_assert_true(is_resource($process));
	fwrite($pipes[0], (string) json_encode(array('agent' => $agent, 'calls' => $calls, 'answers' => $answers, 'think' => $think)));
	fclose($pipes[0]);
	$said = (string) stream_get_contents($pipes[1]);
	$errors = (string) stream_get_contents($pipes[2]);
	fclose($pipes[1]);
	fclose($pipes[2]);
	proc_close($process);
	pg_assert_same('', trim($errors));

	$out = json_decode($said, true);
	pg_assert_true(is_array($out), $said);

	foreach ($out['sent'] as $at => $sent) {
		$out['sent'][$at]['body'] = json_decode($sent['raw'], true);
	}

	return $out;
}

function workspace_model_responses_test_answer($output, $more = array())
{
	return array('status' => 200, 'body' => $more + array(
		'id' => 'resp_1', 'object' => 'response', 'status' => 'completed', 'error' => null, 'incomplete_details' => null, 'model' => 'm-1',
		'output' => $output,
		'usage' => array('input_tokens' => 100, 'input_tokens_details' => array('cached_tokens' => 40), 'output_tokens' => 20, 'output_tokens_details' => array('reasoning_tokens' => 12), 'total_tokens' => 120),
	));
}

function workspace_model_responses_test_words($text, $more = array())
{
	return $more + array('id' => 'msg_1', 'type' => 'message', 'status' => 'completed', 'role' => 'assistant', 'content' => array(array('type' => 'output_text', 'annotations' => array(), 'text' => $text)));
}

function workspace_model_responses_test_reasoning($id, $sealed)
{
	return array('id' => $id, 'type' => 'reasoning', 'summary' => array(), 'content' => null, 'encrypted_content' => $sealed);
}

function workspace_model_responses_test_call($id, $name, $arguments)
{
	return array('id' => 'fc_' . $id, 'type' => 'function_call', 'status' => 'completed', 'call_id' => $id, 'name' => $name, 'arguments' => $arguments);
}

function workspace_model_responses_test_payload($say)
{
	return array(
		'say'         => $say,
		'tools'       => array(
			array('type' => 'function', 'function' => array('name' => 'read_record', 'description' => 'Reads a record.', 'parameters' => array('type' => 'object', 'properties' => array('id' => array('type' => 'integer'), 'part' => array('type' => 'string')), 'required' => array('id')))),
			array('type' => 'function', 'function' => array('name' => 'list_records', 'parameters' => array())),
		),
		'tool_choice' => 'required', 'temperature' => 0.2, 'reasoning_effort' => 'low', 'max_tokens' => 3000, 'stream' => false,
	);
}

function test_workspace_model_responses_request()
{
	$payload = workspace_model_responses_test_payload(array());
	unset($payload['say']);
	$payload['messages'] = array(
		array('role' => 'system', 'content' => 'You are helpful.'),
		array('role' => 'user', 'content' => 'Find order 5.'),
		array('role' => 'assistant', 'content' => '', 'tool_calls' => array(array('id' => 'c1', 'type' => 'function', 'function' => array('name' => 'read_record', 'arguments' => '{"id":5}')))),
		array('role' => 'tool', 'tool_call_id' => 'c1', 'content' => ''),
	);

	foreach (array('openai', 'xai') as $provider) {
		$sent = ws_model_payload($provider, 'any-model', $payload);
		pg_assert_same(array('model', 'input', 'store', 'tools', 'tool_choice', 'max_output_tokens', 'temperature'), array_keys($sent), $provider . ': no field beside these');
		pg_assert_same('any-model', $sent['model']);
		pg_assert_same(false, $sent['store'], 'the provider keeps nothing');
		pg_assert_same('required', $sent['tool_choice']);
		pg_assert_same(3000, $sent['max_output_tokens']);
		pg_assert_same(array(
			array('role' => 'system', 'content' => 'You are helpful.'),
			array('role' => 'user', 'content' => 'Find order 5.'),
			array('type' => 'function_call', 'call_id' => 'c1', 'name' => 'read_record', 'arguments' => '{"id":5}'),
			array('type' => 'function_call_output', 'call_id' => 'c1', 'output' => ''),
		), $sent['input']);
		pg_assert_same(array('type' => 'function', 'name' => 'read_record', 'description' => 'Reads a record.', 'parameters' => $payload['tools'][0]['function']['parameters'], 'strict' => false), $sent['tools'][0]);
		pg_assert_same('{"type":"function","name":"list_records","parameters":{"type":"object","properties":{}},"strict":false}', json_encode($sent['tools'][1]), 'a tool without parameters has an object');
	}
}

function test_workspace_model_responses_choices_and_formats()
{
	$tools = workspace_model_responses_test_payload(array())['tools'];
	$ask = function ($more, $marks = array('forced' => true, 'parallel' => true)) use ($tools) {
		return ws_model_responses_request($more + array('model' => 'm', 'messages' => array(), 'tools' => $tools), 'p|m', $marks);
	};
	$named = array('type' => 'function', 'function' => array('name' => 'read_record'));

	pg_assert_same(array('type' => 'function', 'name' => 'read_record'), $ask(array('tool_choice' => $named))['tool_choice']);
	pg_assert_same('none', $ask(array('tool_choice' => 'none'))['tool_choice']);
	pg_assert_same('auto', $ask(array('tool_choice' => 'required'), array('forced' => false))['tool_choice'], 'a refused forced choice is not sent');
	pg_assert_same('auto', $ask(array('tool_choice' => $named), array('forced' => false))['tool_choice']);

	pg_assert_true(!isset($ask(array())['parallel_tool_calls']), 'not sent unasked');
	pg_assert_same(false, $ask(array('parallel_tool_calls' => false))['parallel_tool_calls']);
	pg_assert_true(!isset($ask(array('parallel_tool_calls' => false), array('forced' => true, 'parallel' => false))['parallel_tool_calls']), 'only where the mark allows it');

	$schema = array('type' => 'object', 'properties' => array('a' => array('type' => 'string')), 'required' => array('a'), 'additionalProperties' => false);
	$sent = $ask(array('response_format' => array('type' => 'json_schema', 'json_schema' => array('name' => 'found', 'strict' => true, 'schema' => $schema))));
	pg_assert_same(array('format' => array('type' => 'json_schema', 'name' => 'found', 'strict' => true, 'schema' => $schema)), $sent['text']);
	pg_assert_same(array('format' => array('type' => 'json_object')), $ask(array('response_format' => array('type' => 'json_object')))['text']);

	$plain = ws_model_responses_request(array('model' => 'm', 'messages' => array(array('role' => 'user', 'content' => 'Hi')), 'tool_choice' => 'auto'), 'p|m', array('forced' => true, 'parallel' => true));
	pg_assert_same(array('model', 'input', 'store'), array_keys($plain), 'no tools, no choice');
}

function test_workspace_model_responses_parts()
{
	$parts = array(
		array('type' => 'text', 'text' => 'See:'),
		array('type' => 'image_url', 'image_url' => array('url' => 'https://site.example/a.png', 'detail' => 'low')),
		array('type' => 'image_url', 'image_url' => array('url' => 'data:image/png;base64,AAAA')),
		array('type' => 'file', 'file' => array('filename' => 'a.pdf', 'file_data' => 'data:application/pdf;base64,AAAA')),
		array('type' => 'unknown'),
	);
	$named = array(
		array('type' => 'input_text', 'text' => 'See:'),
		array('type' => 'input_image', 'image_url' => 'https://site.example/a.png', 'detail' => 'low'),
		array('type' => 'input_image', 'image_url' => 'data:image/png;base64,AAAA'),
		array('type' => 'input_file', 'filename' => 'a.pdf', 'file_data' => 'data:application/pdf;base64,AAAA'),
	);

	pg_assert_same(array(array('role' => 'user', 'content' => $named)), ws_model_responses_input(array('role' => 'user', 'content' => $parts), 'p|m'));
	pg_assert_same($named, ws_model_responses_input(array('role' => 'tool', 'tool_call_id' => 'c', 'content' => $parts), 'p|m')[0]['output'], 'a tool may answer with a picture');
	pg_assert_same(array(array('role' => 'assistant', 'content' => 'See:')), ws_model_responses_input(array('role' => 'assistant', 'content' => $parts), 'p|m'), 'an assistant\'s turn is words');
	pg_assert_same(array(), ws_model_responses_input(array('role' => 'assistant', 'content' => ''), 'p|m'));
}

function test_workspace_model_responses_answer()
{
	$read = function ($output, $more = array()) {
		return ws_model_responses_answer(workspace_model_responses_test_answer($output, $more)['body']);
	};

	$words = $read(array(workspace_model_responses_test_reasoning('rs_1', 'x'), workspace_model_responses_test_words('Paid.')));
	pg_assert_same(array('role' => 'assistant', 'content' => 'Paid.'), $words['choices'][0]['message']);
	pg_assert_same('stop', $words['choices'][0]['finish_reason']);

	$calls = $read(array(workspace_model_responses_test_call('c1', 'read_record', '{"id":5}'), workspace_model_responses_test_call('c2', 'list_records', '{}')))['choices'][0];
	pg_assert_same('tool_calls', $calls['finish_reason']);
	pg_assert_same(array('c1', 'c2'), array_column($calls['message']['tool_calls'], 'id'), 'the id the answers are given under');
	pg_assert_same(array('name' => 'read_record', 'arguments' => '{"id":5}'), $calls['message']['tool_calls'][0]['function']);

	$cut = array('status' => 'incomplete', 'incomplete_details' => array('reason' => 'max_output_tokens'));
	pg_assert_same('length', $read(array(workspace_model_responses_test_words('Pai')), $cut)['choices'][0]['finish_reason']);
	$empty = $read(array(workspace_model_responses_test_reasoning('rs_1', 'x')), $cut)['choices'][0];
	pg_assert_same(array('', 'length'), array($empty['message']['content'], $empty['finish_reason']), 'the whole room went to reasoning');
	pg_assert_same('content_filter', $read(array(), array('status' => 'incomplete', 'incomplete_details' => array('reason' => 'content_filter')))['choices'][0]['finish_reason']);

	$refusal = $read(array(array('type' => 'message', 'role' => 'assistant', 'content' => array(array('type' => 'refusal', 'refusal' => 'I cannot help with that.')))))['choices'][0];
	pg_assert_same(array('I cannot help with that.', 'content_filter'), array($refusal['message']['content'], $refusal['finish_reason']));

	pg_assert_same(array('in' => 100, 'out' => 20, 'cache_read' => 40), array_intersect_key(ws_ai_usage_tokens($words), array('in' => 1, 'out' => 1, 'cache_read' => 1)), 'counted for the usage row');

	$failed = $read(array(), array('status' => 'failed', 'error' => array('code' => 'server_error', 'message' => 'It broke.')));
	pg_assert_true(!isset($failed['choices']), 'a failed answer is no answer');
	pg_assert_contains('It broke.', ws_model_http_error(array('name' => 'H', 'provider' => 'openai', 'key_plain' => ''), array('http' => 200, 'json' => $failed, 'body' => '')));

	$error = array('error' => array('message' => 'No'));
	pg_assert_same($error, ws_model_responses_answer($error));
	pg_assert_same(null, ws_model_responses_answer(null));
}

function test_workspace_model_responses_rounds()
{
	$first = array(
		workspace_model_responses_test_reasoning('rs_1', 'sealed-1'),
		workspace_model_responses_test_words('Looking.', array('phase' => 'commentary')),
		workspace_model_responses_test_call('c1', 'read_record', '{"id":5}'),
		workspace_model_responses_test_call('c2', 'list_records', '{}'),
	);
	$second = array(workspace_model_responses_test_reasoning('rs_2', 'sealed-2'), workspace_model_responses_test_call('c3', 'read_record', 'not json'));

	$run = workspace_model_responses_test_run(array(
		workspace_model_responses_test_payload(array(array('role' => 'user', 'content' => 'Find order 5.'))),
		array('tool_choice' => 'auto') + workspace_model_responses_test_payload(array(array('role' => 'tool', 'tool_call_id' => 'c1', 'content' => 'Order 5: paid'), array('role' => 'tool', 'tool_call_id' => 'c2', 'content' => 'None'))),
		array('say' => array(array('role' => 'tool', 'tool_call_id' => 'c3', 'content' => 'Not valid JSON.')), 'max_tokens' => 3000),
	), array(
		workspace_model_responses_test_answer($first),
		workspace_model_responses_test_answer($second),
		workspace_model_responses_test_answer(array(workspace_model_responses_test_words('Order 5 is paid.'))),
	));

	if ($run === null) {
		return;
	}

	pg_assert_same(array(false, true), $run['loaded'], 'read only when such a provider is asked');
	pg_assert_same(array('https://api.openai.com/v1/responses'), array_values(array_unique(array_column($run['sent'], 'url'))));

	$input = $run['sent'][2]['body']['input'];
	pg_assert_same(array(null, 'reasoning', 'message', 'function_call', 'function_call', 'function_call_output', 'function_call_output', 'reasoning', 'function_call', 'function_call_output'), array_map(function ($item) {
		return $item['type'] ?? null;
	}, $input), 'every round in its order');
	pg_assert_same(array('id' => 'rs_1', 'type' => 'reasoning', 'summary' => array(), 'encrypted_content' => 'sealed-1'), $input[1], 'the reasoning as it came');
	pg_assert_same($first[1], $input[2], 'the words with their phase');
	pg_assert_same(array($first[2], $first[3]), array_slice($input, 3, 2), 'both parallel calls, once each');
	pg_assert_same(array('c1', 'c2'), array_column(array_slice($input, 5, 2), 'call_id'));
	pg_assert_same('{}', $input[8]['arguments'], 'arguments that are no JSON are not sent back');
	pg_assert_same('Order 5 is paid.', $run['answers'][2]['choices'][0]['message']['content']);

	foreach ($run['sent'] as $sent) {
		pg_assert_same(false, $sent['body']['store']);
		pg_assert_true(strpos($sent['raw'], 'model_items') === false);
	}
}

function test_workspace_model_responses_items_belong_to_their_model()
{
	$items = array('by' => 'openai|m-1', 'output' => array(workspace_model_responses_test_reasoning('rs_1', 'sealed-1'), workspace_model_responses_test_call('c1', 'read_record', '{}')));
	$message = array('role' => 'assistant', 'content' => 'Hm.', 'tool_calls' => array(
		array('id' => 'c1', 'function' => array('name' => 'read_record', 'arguments' => '{}')),
		array('id' => 'text_0_0', 'function' => array('name' => 'list_records', 'arguments' => '{}')),
	), 'model_items' => $items);

	$same = ws_model_responses_input($message, 'openai|m-1');
	pg_assert_same(array('c1', 'text_0_0'), array_column($same, 'call_id'), 'a call read out of the words is added');
	pg_assert_same('sealed-1', $same[0]['encrypted_content']);

	pg_assert_same(array('role', 'type', 'type'), array_map('key', ws_model_responses_input($message, 'openai|m-2')), 'another model gets the words and the calls alone');

	$body = array('model' => 'x', 'messages' => array($message), 'max_tokens' => 9);
	$plain = $body;
	unset($plain['messages'][0]['model_items']);

	foreach (array('azure', 'custom', 'anthropic', 'openrouter') as $provider) {
		pg_assert_same(json_encode(ws_model_payload($provider, 'm', $plain)), json_encode(ws_model_payload($provider, 'm', $body)), $provider . ' never gets them');
	}

	$reasoning = workspace_model_responses_test_reasoning('rs_1', 'x');
	$call = workspace_model_responses_test_call('c1', 'read_record', '{}');
	pg_assert_same(null, ws_model_responses_items(array('output' => array($call)), 'b'), 'no reasoning, nothing to keep');
	pg_assert_same(null, ws_model_responses_items(array('output' => array($reasoning)), 'b'), 'no calls, no next round');
	pg_assert_same(null, ws_model_responses_items(array('output' => array(array('encrypted_content' => null) + $reasoning, $call)), 'b'), 'unsealed reasoning could not be found again');
	pg_assert_same(null, ws_model_responses_items(null, 'b'));
}

function test_workspace_model_responses_refused_reasoning_and_sampling()
{
	$sampling = array('status' => 400, 'body' => array('error' => array('message' => "Unsupported parameter: 'temperature' is not supported with this model.", 'param' => 'temperature', 'code' => 'unsupported_parameter')));
	$sealed = array('status' => 400, 'body' => array('code' => 'invalid-argument', 'error' => 'Could not decrypt the provided encrypted_content.'));

	$run = workspace_model_responses_test_run(array(
		workspace_model_responses_test_payload(array(array('role' => 'user', 'content' => 'Go.'))),
		workspace_model_responses_test_payload(array(array('role' => 'tool', 'tool_call_id' => 'c1', 'content' => 'Done'))),
	), array(
		$sampling,
		workspace_model_responses_test_answer(array(workspace_model_responses_test_reasoning('rs_1', 'sealed-1'), workspace_model_responses_test_call('c1', 'read_record', '{"id":1}'))),
		$sampling,
		$sealed,
		workspace_model_responses_test_answer(array(workspace_model_responses_test_words('Done.'))),
	), array('provider' => 'xai'));

	if ($run === null) {
		return;
	}

	pg_assert_same(array('', ''), $run['errors']);
	pg_assert_same(5, count($run['sent']));
	pg_assert_true(isset($run['sent'][0]['body']['temperature']) && !isset($run['sent'][1]['body']['temperature']));
	pg_assert_contains('sealed-1', $run['sent'][3]['raw']);
	pg_assert_true(strpos($run['sent'][4]['raw'], 'sealed-1') === false, 'asked again without the reasoning');
	pg_assert_true(!isset($run['sent'][4]['body']['temperature']), 'and still without temperature');
	pg_assert_same(array('function_call', 'function_call_output'), array_column($run['sent'][4]['body']['input'], 'type'));
}

/**
 * The provider names one fault at a time and in its own order: the reasoning
 * first, the temperature once that is gone. Each is put right once.
 */
function test_workspace_model_responses_refusals_in_either_order()
{
	$sampling = array('status' => 400, 'body' => array('error' => array('message' => "Unsupported parameter: 'temperature' is not supported with this model.", 'param' => 'temperature', 'code' => 'unsupported_parameter')));
	$sealed = array('status' => 400, 'body' => array('code' => 'invalid-argument', 'error' => 'Could not decrypt the provided encrypted_content.'));
	$calls = array(
		workspace_model_responses_test_payload(array(array('role' => 'user', 'content' => 'Go.'))),
		workspace_model_responses_test_payload(array(array('role' => 'tool', 'tool_call_id' => 'c1', 'content' => 'Done'))),
	);
	$first = workspace_model_responses_test_answer(array(
		workspace_model_responses_test_reasoning('rs_1', 'x'),
		workspace_model_responses_test_call('c1', 'read_record', '{}'),
	));
	$last = workspace_model_responses_test_answer(array(workspace_model_responses_test_words('Fine.')));

	foreach (array('reasoning first' => array($sealed, $sampling), 'temperature first' => array($sampling, $sealed)) as $order => $refusals) {
		$run = workspace_model_responses_test_run($calls, array_merge(array($first), $refusals, array($last)));

		if ($run === null) {
			return;
		}

		$sent = $run['sent'];

		pg_assert_same(4, count($sent), $order);
		pg_assert_same('Fine.', $run['answers'][1]['choices'][0]['message']['content'] ?? null, $order);
		pg_assert_same(false, strpos($sent[3]['raw'], '"temperature"'), $order);
		pg_assert_same(false, strpos($sent[3]['raw'], 'encrypted_content'), $order);
	}

	// The same refusal twice is not asked a third time.
	$run = workspace_model_responses_test_run($calls, array($first, $sealed, $sealed, $last));
	pg_assert_same(3, count($run['sent']));
}

/**
 * "Think deeply": the reasoning's effort goes with the tools, the thought
 * comes back with the next call, and a model that refuses the setting is
 * asked without it, whichever fault it names first.
 */
function test_workspace_model_responses_think()
{
	$sampling = array('status' => 400, 'body' => array('error' => array('message' => "Unsupported parameter: 'temperature' is not supported with this model.", 'param' => 'temperature', 'code' => 'unsupported_parameter')));
	$effort = array('status' => 400, 'body' => array('error' => array('message' => "Unsupported parameter: 'reasoning.effort' is not supported with this model.", 'param' => 'reasoning.effort', 'code' => 'unsupported_parameter')));
	$sealed = array('status' => 400, 'body' => array('code' => 'invalid-argument', 'error' => 'Could not decrypt the provided encrypted_content.'));
	$calls = array(
		workspace_model_responses_test_payload(array(array('role' => 'user', 'content' => 'Go.'))),
		workspace_model_responses_test_payload(array(array('role' => 'tool', 'tool_call_id' => 'c1', 'content' => 'Done'))),
	);
	$first = workspace_model_responses_test_answer(array(
		workspace_model_responses_test_reasoning('rs_1', 'sealed-1'),
		workspace_model_responses_test_call('c1', 'read_record', '{}'),
	));
	$last = workspace_model_responses_test_answer(array(workspace_model_responses_test_words('Fine.')));

	foreach (array('openai', 'xai') as $provider) {
		$agent = array('provider' => $provider);
		$run = workspace_model_responses_test_run($calls, array($first, $last), $agent, true);

		if ($run === null) {
			return;
		}

		foreach ($run['sent'] as $sent) {
			pg_assert_contains('/responses', $sent['url']);
			pg_assert_same(array('effort' => 'high'), $sent['body']['reasoning'], $provider);
			pg_assert_same(3000 + WS_MODEL_THINK_ROOM, $sent['body']['max_output_tokens'], $provider);
			pg_assert_same(2, count($sent['body']['tools']), $provider);
		}

		pg_assert_contains('sealed-1', $run['sent'][1]['raw']);
		pg_assert_same(array(true, 0), array($run['think'], $run['dropped']), $provider . ': thought through');

		foreach (array(array($effort, $sampling), array($sampling, $effort)) as $refusals) {
			$run = workspace_model_responses_test_run(array($calls[0]), array_merge($refusals, array($last)), $agent, true);
			$body = $run['sent'][2]['body'];

			pg_assert_same(3, count($run['sent']), $provider);
			pg_assert_true(!isset($body['reasoning']) && !isset($body['temperature']), $provider);
			pg_assert_same(3000, $body['max_output_tokens'], $provider);
			pg_assert_same('Fine.', $run['answers'][0]['choices'][0]['message']['content'] ?? null, $provider);
			pg_assert_same(array(false, 1), array($run['think'], $run['dropped']), $provider . ': not said to be thought through');
		}

		// Reasoning that can not be read costs the thought, not the setting.
		$run = workspace_model_responses_test_run($calls, array($first, $sealed, $last), $agent, true);
		pg_assert_same(array('effort' => 'high'), $run['sent'][2]['body']['reasoning'], $provider);
		pg_assert_same(array(true, 0), array($run['think'], $run['dropped']), $provider);

		$run = workspace_model_responses_test_run(array($calls[0]), array($last), $agent);
		pg_assert_true(!isset($run['sent'][0]['body']['reasoning']), $provider . ': an ordinary question');
	}
}

function test_workspace_model_responses_refused_model()
{
	$advice = lang('Choose a model that the provider serves in its Responses API.');
	$say = function ($http, $json, $provider = 'openai') {
		return ws_model_http_error(array('name' => 'Helper', 'provider' => $provider, 'key_plain' => 'stand-in-key-000'), array('http' => $http, 'json' => $json, 'body' => ''));
	};

	$openai = $say(404, array('error' => array('message' => 'The model `old-one` does not exist or you do not have access to it.', 'code' => 'model_not_found', 'param' => null)));
	pg_assert_contains('old-one', $openai, 'the provider\'s words');
	pg_assert_contains($advice, $openai, 'and ours');
	pg_assert_contains($advice, $say(400, array('error' => array('message' => 'This model is not supported in the Responses API.', 'param' => 'model'))));
	pg_assert_contains($advice, $say(400, array('code' => 'invalid-argument', 'error' => 'Model not found: old-one'), 'xai'));

	$long = $say(404, array('error' => array('message' => str_repeat('Long words. ', 60))));
	pg_assert_true((mb_strlen($long) <= 250) && (strpos($long, $advice) !== false), 'the advice fits the card\'s line');

	pg_assert_true(strpos($say(400, array('error' => array('message' => "'temperature' is not supported with this model.", 'param' => 'temperature'))), $advice) === false);
	pg_assert_true(strpos($say(429, array('error' => array('message' => 'Rate limit reached for model x'))), $advice) === false);
	pg_assert_true(strpos($say(404, array('error' => array('message' => 'The model does not exist')), 'custom'), $advice) === false, 'only where the Responses API is asked');
	pg_assert_true(strpos($say(400, array('error' => array('message' => 'Bad key stand-in-key-000 for the model'))), 'stand-in-key') === false, 'no key in the sentence');
}

// The bodies of the providers asked another way, as they were sent before
// the Responses API was written: a change here changes what running
// assistants send. The picture is the data URL the loop writes; Anthropic's
// body holds it as its image block.
function test_workspace_model_chat_and_anthropic_bodies_byte_for_byte()
{
	$body = array(
		'model'    => 'gpt-oss',
		'messages' => array(
			array('role' => 'system', 'content' => 'You are helpful.'),
			array('role' => 'user', 'content' => array(array('type' => 'text', 'text' => 'Find order 5: ğ/é'), array('type' => 'image_url', 'image_url' => array('url' => 'data:image/png;base64,AAAA')))),
			array('role' => 'assistant', 'content' => 'Looking.', 'tool_calls' => array(array('id' => 'call_1', 'type' => 'function', 'function' => array('name' => 'read_record', 'arguments' => '{"id":5}')))),
			array('role' => 'tool', 'tool_call_id' => 'call_1', 'content' => 'Order 5: paid'),
		),
		'tools'    => array(array('type' => 'function', 'function' => array('name' => 'read_record', 'description' => 'Reads.', 'parameters' => array('type' => 'object', 'properties' => array('id' => array('type' => 'integer')))))),
		'tool_choice' => 'required', 'temperature' => 0.2, 'reasoning_effort' => 'low', 'max_tokens' => 3000, 'stream' => false,
	);
	$sent = array(
		'alibaba'    => 'b07e1b5627088bb23d7bf01fa44e897d2a84fa74',
		'anthropic'  => 'f75bbbea578de5865b400b4115a9fa9321c02f60',
		'azure'      => 'c020ec7217347a673caeeeda2c59b4a3785d3f42',
		'custom'     => '5526a659d2c2772291db75a72c3f713b1dc814fa',
		'deepseek'   => 'b07e1b5627088bb23d7bf01fa44e897d2a84fa74',
		'gemini'     => '5526a659d2c2772291db75a72c3f713b1dc814fa',
		'mistral'    => '5526a659d2c2772291db75a72c3f713b1dc814fa',
		'openrouter' => '5526a659d2c2772291db75a72c3f713b1dc814fa',
		'perplexity' => 'c020ec7217347a673caeeeda2c59b4a3785d3f42',
	);

	foreach ($sent as $provider => $sum) {
		// The precision PHP 7.1 and later write a float with, whatever the
		// server's ini says.
		$before = ini_set('serialize_precision', '-1');
		$json = json_encode(ws_model_payload($provider, 'm', $body), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
		ini_set('serialize_precision', (string) $before);
		pg_assert_same($sum, sha1($json), $provider . ': ' . $json);
	}
}

// A chat provider's call never reads the file.
function test_workspace_model_responses_not_loaded_for_chat()
{
	$run = workspace_model_responses_test_run(array(array('say' => array(array('role' => 'user', 'content' => 'Hi')), 'max_tokens' => 9)), array(array('status' => 200, 'body' => array('choices' => array(array('message' => array('role' => 'assistant', 'content' => 'OK')))))), array('provider' => 'custom', 'door_url' => 'http://localhost:11434/v1'));

	if ($run === null) {
		return;
	}

	pg_assert_same(array(false, false), $run['loaded']);
	pg_assert_same('http://localhost:11434/v1/chat/completions', $run['sent'][0]['url']);
	pg_assert_same('{"messages":[{"role":"user","content":"Hi"}],"max_tokens":9,"model":"m-1"}', $run['sent'][0]['raw']);
}

// The loop keeps the items on the turn it stores.
function test_workspace_model_responses_loop_keeps_the_items()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/ai.php');
	pg_assert_contains("['model_items'] = \$response['items'];", $source);
}
