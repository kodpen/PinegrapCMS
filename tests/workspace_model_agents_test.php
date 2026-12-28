<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the model assistants (includes/workspace/model_agents.php) that
 * need no database: the providers, the address and headers of a call, the
 * body made fit for each API, the request's agent, the hold, the address
 * check, the config a running assistant sees, that ai.php reaches the
 * gateway's licence and hold only for Pinegrap AI's own requests, that the
 * loop's failure sentences name the assistant, that its own row in a
 * channel decides whether it is asked there, and that the Site Log line of
 * its answer names it, and that a scheduled-action draft in its request asks
 * its own readiness, and Anthropic's cache marks.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

if (!defined('PG_INIT_LOADED')) {
	define('PG_INIT_LOADED', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');

function test_workspace_model_providers_complete()
{
	$providers = ws_model_providers();
	pg_assert_same(array('alibaba', 'anthropic', 'azure', 'deepseek', 'gemini', 'mistral', 'openai', 'openrouter', 'perplexity', 'xai', 'custom'), array_keys($providers));

	foreach ($providers as $id => $provider) {
		pg_assert_true(strlen($id) <= 32, 'fits ws_agents.provider');
		pg_assert_true($provider['terms'] !== '', $id . ' says what it does with what is sent');
		pg_assert_true(($provider['base'] === '') || (strpos($provider['base'], 'https://') === 0), $id . ' fixed base is https');
		pg_assert_true(lang($provider['terms']) !== '', $id . ' terms translate');
	}

	pg_assert_true(!$providers['custom']['key'], 'a local server may have no key');
	pg_assert_true($providers['custom']['http'] && !$providers['azure']['http'], 'only a custom address may be plain http');
	pg_assert_same('', ws_model_provider_terms('nope'));

	$anthropic = $providers['anthropic'];

	foreach (array('name', 'base', 'key', 'header', 'http', 'tokens', 'model_hint', 'terms', 'terms_url') as $field) {
		pg_assert_true(array_key_exists($field, $anthropic), 'anthropic has ' . $field);
	}

	pg_assert_same('https://api.anthropic.com/v1', $anthropic['base']);
	pg_assert_true($anthropic['key'] && !$anthropic['http'], 'Anthropic needs a key and https');
	pg_assert_same('anthropic', ws_model_api('anthropic'));
	pg_assert_same('responses', ws_model_api('openai'));
	pg_assert_same('chat', ws_model_api('mistral'));
	pg_assert_same('chat', ws_model_api('nope'));
	pg_assert_true(lang($anthropic['model_hint']) !== '', 'the hint is a sentence to translate');
	pg_assert_true(strpos($anthropic['terms_url'], 'https://') === 0);
}

function test_workspace_model_providers_order_is_the_alphabet()
{
	$names = array_column(ws_model_providers(), 'name');
	pg_assert_same('Custom address', array_pop($names), 'the custom address is last');

	$sorted = $names;
	usort($sorted, 'strcasecmp');
	pg_assert_same($sorted, $names, 'the others by name, whoever they are');
}

function test_workspace_model_marks_every_row()
{
	foreach (ws_model_providers() as $id => $provider) {
		foreach (array('tools', 'pictures', 'files', 'forced', 'parallel', 'names') as $field) {
			pg_assert_true(array_key_exists($field, $provider), $id . ' has ' . $field);
		}

		$marks = ws_model_marks($id);
		pg_assert_same(array('tools', 'pictures', 'files', 'typed_address', 'api', 'tools_api', 'forced', 'parallel', 'think', 'echo'), array_keys($marks), $id);
		pg_assert_same(array(), array_diff($marks['pictures'], array('url', 'data')), $id . ' names known picture forms');
		pg_assert_true(in_array($marks['files'], array('', 'file', 'document', 'document_url'), true), $id . ' names a known file part');
		pg_assert_true(in_array($marks['tools_api'], array('chat', 'anthropic', 'responses'), true), $id);
		pg_assert_same($marks['api'], $marks['tools_api'], $id . ': called where its tools are');
		pg_assert_same(ws_model_api($id), $marks['api'], $id . ': called by the API it is written for');
		pg_assert_same($provider['base'] === '', $marks['typed_address'], $id);
		pg_assert_same($marks['typed_address'], isset($provider['base_example']), $id . ': a typed address has an example');
	}

	$typed = array_values(array_filter(array_keys(ws_model_providers()), function ($id) {
		return ws_model_marks($id)['typed_address'];
	}));
	pg_assert_same(array('alibaba', 'azure', 'custom'), $typed);

	$responses = array_values(array_filter(array_keys(ws_model_providers()), function ($id) {
		return ws_model_marks($id)['tools_api'] === 'responses';
	}));
	pg_assert_same(array('openai', 'xai'), $responses);
	pg_assert_same('responses', ws_model_marks('openai')['api'], 'called where its models call tools');
	pg_assert_same('chat', ws_model_marks('azure')['api'], 'a deployment stays on chat completions');
	pg_assert_same('chat', ws_model_marks('openrouter')['api']);
	pg_assert_same('chat', ws_model_marks('custom')['api']);
	pg_assert_same(array('data'), ws_model_marks('gemini')['pictures']);
	pg_assert_same(array('data'), ws_model_marks('custom')['pictures'], 'a local server takes the picture itself');
	pg_assert_same(
		array('tools' => false, 'pictures' => array(), 'files' => '', 'typed_address' => false, 'api' => 'chat', 'tools_api' => 'chat', 'forced' => false, 'parallel' => false, 'think' => array(), 'echo' => array('message' => '', 'call' => '')),
		ws_model_marks('nope'),
		'an unknown provider can do nothing'
	);
}

function test_workspace_model_provider_named()
{
	$expected = array(
		'ChatGPT' => 'openai', 'chat gpt' => 'openai', '@ChatGPT' => 'openai', 'Gemini' => 'gemini', "GEM\u{0130}N\u{0130}" => 'gemini', "gem\u{0131}n\u{0131}" => 'gemini',
		'Le Chat' => 'mistral', 'le-chat' => 'mistral', 'Grok' => 'xai', 'xAI' => 'xai', 'Qwen' => 'alibaba', 'Perplexity' => 'perplexity',
		'deepseek' => 'deepseek', 'Azure OpenAI' => 'azure', 'Ollama' => 'custom',
	);

	foreach ($expected as $typed => $provider) {
		$found = ws_model_provider_named($typed);
		pg_assert_same($provider, $found['provider'] ?? null, $typed);
		pg_assert_same('', $found['note'], $typed . ' needs no sentence');
	}

	foreach (array('Copilot', 'microsoft copilot', 'Microsoft 365 Copilot') as $typed) {
		$found = ws_model_provider_named($typed);
		pg_assert_same('azure', $found['provider'], $typed);
		pg_assert_contains('no model API of its own', $found['note'], $typed);
	}

	foreach (array('', ' ', '@', 'Claude', 'chat', 'Ayşe', '通义') as $typed) {
		pg_assert_same(null, ws_model_provider_named($typed), 'no provider: ' . $typed);
	}

	$seen = array();

	foreach (ws_model_providers() as $id => $provider) {
		foreach ($provider['names'] as $name) {
			$plain = ws_model_name_plain($name);
			pg_assert_true($plain !== '' && !isset($seen[$plain]), $name . ' leads to one provider');
			$seen[$plain] = $id;
		}
	}
}

// What an assistant set up before a row changed is called with: its
// address, headers and body, by provider.
function test_workspace_model_existing_assistants_are_called_as_before()
{
	$body = array('model' => 'x', 'messages' => array(), 'reasoning_effort' => 'low', 'max_tokens' => 3000, 'tool_choice' => 'required');
	$typed = array('azure' => 'https://r.openai.azure.com/openai/v1', 'custom' => 'http://localhost:11434/v1');
	$addresses = array(
		'anthropic'  => 'https://api.anthropic.com/v1/messages',
		'gemini'     => 'https://generativelanguage.googleapis.com/v1beta/openai/chat/completions',
		'mistral'    => 'https://api.mistral.ai/v1/chat/completions',
		'deepseek'   => 'https://api.deepseek.com/v1/chat/completions',
		'openrouter' => 'https://openrouter.ai/api/v1/chat/completions',
		'azure'      => 'https://r.openai.azure.com/openai/v1/chat/completions',
		'custom'     => 'http://localhost:11434/v1/chat/completions',
	);

	foreach ($addresses as $provider => $address) {
		pg_assert_same($address, ws_model_endpoint($provider, $typed[$provider] ?? ''), $provider);
		pg_assert_same('', ws_model_base_problem($provider, $typed[$provider] ?? ''), $provider . ' still saves');

		if ($provider === 'anthropic') {
			continue;
		}

		pg_assert_true(in_array('Authorization: Bearer k', ws_model_headers($provider, 'k'), true), $provider);

		$limit = ($provider === 'azure') ? 'max_completion_tokens' : 'max_tokens';
		// DeepSeek answers a forced choice with HTTP 400 while its model
		// thinks, which it does unless told not to.
		$choice = ($provider === 'deepseek') ? 'auto' : 'required';
		$sent = ws_model_payload($provider, 'kept-model', $body);
		ksort($sent);
		$wanted = array($limit => 3000, 'messages' => array(), 'model' => 'kept-model', 'tool_choice' => $choice);
		ksort($wanted);
		pg_assert_same($wanted, $sent, $provider);
	}
}

function test_workspace_model_new_rows_are_called_by_their_marks()
{
	$body = array('messages' => array(), 'max_tokens' => 9, 'tool_choice' => 'required', 'reasoning_effort' => 'low');

	pg_assert_same('https://api.perplexity.ai/orchestrator/v1/chat/completions', ws_model_endpoint('perplexity', ''));
	pg_assert_same('https://api.grok.com/v1/responses', ws_model_endpoint('xai', ''));
	pg_assert_same('https://w.ap-southeast-1.maas.aliyuncs.com/compatible-mode/v1/chat/completions', ws_model_endpoint('alibaba', 'https://w.ap-southeast-1.maas.aliyuncs.com/compatible-mode/v1/'));

	pg_assert_same('required', ws_model_payload('perplexity', 'm', $body)['tool_choice']);
	pg_assert_same(9, ws_model_payload('perplexity', 'm', $body)['max_completion_tokens']);
	pg_assert_same('auto', ws_model_payload('alibaba', 'm', $body)['tool_choice'], 'a refused forced choice is not sent');
	pg_assert_same('none', ws_model_payload('alibaba', 'm', array('tool_choice' => 'none') + $body)['tool_choice'], 'any other choice is kept');
	pg_assert_true(!isset(ws_model_payload('alibaba', 'm', array('messages' => array()))['tool_choice']), 'none is added');

	pg_assert_contains('maas.aliyuncs.com', ws_model_base_problem('alibaba', ''), 'the sentence shows that provider\'s own example');
	pg_assert_contains('openai.azure.com', ws_model_base_problem('azure', ''));
	pg_assert_true(ws_model_base_problem('alibaba', 'http://w.example/v1') !== '', 'https alone');
}

function test_workspace_model_anthropic_endpoint_and_headers()
{
	pg_assert_same('https://api.anthropic.com/v1/messages', ws_model_endpoint('anthropic', ''));
	pg_assert_same('https://api.anthropic.com/v1/messages', ws_model_endpoint('anthropic', 'https://evil.example/v1'), 'the fixed base wins');
	pg_assert_same('https://api.anthropic.com/v1/models', ws_model_endpoint('anthropic', '', '/models'));

	$headers = ws_model_headers('anthropic', ' sk-ant ');
	pg_assert_true(in_array('x-api-key: sk-ant', $headers, true));
	pg_assert_true(in_array('anthropic-version: ' . WS_MODEL_ANTHROPIC_VERSION, $headers, true));
	pg_assert_true(in_array('Content-Type: application/json', $headers, true));

	foreach ($headers as $header) {
		pg_assert_true(stripos($header, 'Authorization') === false, 'no bearer for Anthropic');
	}

	pg_assert_same(array('Accept: application/json', 'Content-Type: application/json', 'Authorization: Bearer sk-1'), ws_model_headers('openai', 'sk-1'), 'the others are unchanged');
}

// A loop's body as ws_ai_step() writes it after one round of two tool calls.
function workspace_model_agents_test_loop_body()
{
	return array(
		'model'       => 'gpt-oss',
		'messages'    => array(
			array('role' => 'system', 'content' => 'You are helpful.'),
			array('role' => 'user', 'content' => 'Find order 5.'),
			array('role' => 'assistant', 'content' => 'Looking.', 'tool_calls' => array(
				array('id' => 'call_1', 'type' => 'function', 'function' => array('name' => 'read_record', 'arguments' => '{"kind":"order","id":5}')),
				array('id' => 'call.2', 'type' => 'function', 'function' => array('name' => 'list_records', 'arguments' => '{}')),
			)),
			array('role' => 'tool', 'tool_call_id' => 'call_1', 'content' => 'Order 5: paid'),
			array('role' => 'tool', 'tool_call_id' => 'call.2', 'content' => ''),
		),
		'tools'       => array(
			array('type' => 'function', 'function' => array('name' => 'read_record', 'description' => 'Reads a record.', 'parameters' => array('type' => 'object', 'properties' => array('id' => array('type' => 'integer'))))),
			array('type' => 'function', 'function' => array('name' => 'list_records', 'parameters' => array())),
		),
		'tool_choice' => 'required',
		'temperature' => 0.2,
		'reasoning_effort' => 'low',
		'max_tokens'  => 3000,
		'stream'      => false,
	);
}

function test_workspace_model_anthropic_request()
{
	$body = workspace_model_agents_test_loop_body();
	$out = ws_model_payload('anthropic', 'model-a', $body);

	pg_assert_same(array('model', 'max_tokens', 'messages', 'system', 'tools', 'tool_choice'), array_keys($out), 'no temperature, stream or reasoning_effort');
	pg_assert_same('model-a', $out['model']);
	pg_assert_same(3000, $out['max_tokens']);
	pg_assert_same('You are helpful.', $out['system']);
	pg_assert_same(array('type' => 'auto'), $out['tool_choice'], 'required is asked as auto: the newest models refuse any');

	pg_assert_same(array('name' => 'read_record', 'input_schema' => array('type' => 'object', 'properties' => array('id' => array('type' => 'integer'))), 'description' => 'Reads a record.'), $out['tools'][0]);
	pg_assert_same('{"name":"list_records","input_schema":{"type":"object"}}', json_encode($out['tools'][1]), 'an empty schema is an object');

	pg_assert_same(array('user', 'assistant', 'user'), array_column($out['messages'], 'role'));
	pg_assert_same(array(array('type' => 'text', 'text' => 'Find order 5.')), $out['messages'][0]['content']);

	$assistant = $out['messages'][1]['content'];
	pg_assert_same(array('type' => 'text', 'text' => 'Looking.'), $assistant[0]);
	pg_assert_same('{"type":"tool_use","id":"call_1","name":"read_record","input":{"kind":"order","id":5}}', json_encode($assistant[1]));
	pg_assert_same('{"type":"tool_use","id":"call_2","name":"list_records","input":{}}', json_encode($assistant[2]), 'an id Anthropic refuses is cleaned; {} stays an object');

	pg_assert_same(array(
		array('type' => 'tool_result', 'tool_use_id' => 'call_1', 'content' => 'Order 5: paid'),
		array('type' => 'tool_result', 'tool_use_id' => 'call_2', 'content' => '(empty)'),
	), $out['messages'][2]['content'], 'two tool answers in one user message');

	$body['tool_choice'] = 'auto';
	unset($body['max_tokens']);
	$out = ws_model_payload('anthropic', 'model-a', $body);
	pg_assert_same(array('type' => 'auto'), $out['tool_choice']);
	pg_assert_same(WS_MODEL_ANTHROPIC_MAX_TOKENS, $out['max_tokens'], 'the API requires a limit');

	$bad = ws_model_anthropic_input('{"kind": ');
	pg_assert_same('{"raw_arguments":"{\\"kind\\":"}', json_encode($bad), 'broken JSON is kept as words');
	pg_assert_same('{}', json_encode(ws_model_anthropic_input('[]')));
}

function test_workspace_model_anthropic_request_final()
{
	// ws_ai_final(): no tools, a user message after the tool answers.
	$body = workspace_model_agents_test_loop_body();
	unset($body['tools'], $body['tool_choice']);
	$body['messages'][] = array('role' => 'user', 'content' => 'Write your final answer now.');
	$out = ws_model_payload('anthropic', 'model-a', $body);

	pg_assert_true(!isset($out['tools']) && !isset($out['tool_choice']));
	pg_assert_same(array('user', 'assistant', 'user'), array_column($out['messages'], 'role'), 'roles alternate');

	foreach ($out['messages'] as $message) {
		foreach ($message['content'] as $block) {
			pg_assert_same('text', $block['type'], 'no tool blocks without tool definitions');
		}
	}

	pg_assert_contains('read_record {"kind":"order","id":5}', $out['messages'][1]['content'][1]['text']);
	pg_assert_contains('Order 5: paid', $out['messages'][2]['content'][0]['text']);
	pg_assert_same('Write your final answer now.', end($out['messages'][2]['content'])['text']);

	// A short call: one user line.
	$try = ws_model_payload('anthropic', 'model-a', array('messages' => array(array('role' => 'user', 'content' => 'Reply with the single word: OK')), 'max_tokens' => 200, 'stream' => false));
	pg_assert_same(array('model' => 'model-a', 'max_tokens' => 200, 'messages' => array(array('role' => 'user', 'content' => array(array('type' => 'text', 'text' => 'Reply with the single word: OK'))))), $try);

	// A history that starts with the assistant gets a user line first.
	$odd = ws_model_payload('anthropic', 'model-a', array('messages' => array(array('role' => 'assistant', 'content' => 'Hi'))));
	pg_assert_same('user', $odd['messages'][0]['role']);
}

function test_workspace_model_anthropic_cache_marks()
{
	$mark = array('type' => 'ephemeral');
	$long = str_repeat('Rule. ', WS_MODEL_ANTHROPIC_CACHE_MIN);

	// A loop's request: tools, a long system text, the briefing, a call and its answers.
	$body = workspace_model_agents_test_loop_body();
	$body['messages'][0]['content'] = $long;
	$out = ws_model_payload('anthropic', 'model-a', $body);

	pg_assert_same(array(array('type' => 'text', 'text' => trim($long), 'cache_control' => $mark)), $out['system'], 'the end of the system text is marked');
	pg_assert_true(!isset($out['tools'][0]['cache_control']) && !isset($out['tools'][1]['cache_control']), 'the tools alone are too short');

	$before = $out['messages'][1]['content'];
	pg_assert_same($mark, end($before)['cache_control'], 'the message before the newest ends with a mark');
	pg_assert_true(!isset($before[0]['cache_control']), 'only its last block');

	foreach ($out['messages'][2]['content'] as $block) {
		pg_assert_true(!isset($block['cache_control']), 'the newest message is never marked');
	}

	pg_assert_true(substr_count(json_encode($out), '"cache_control"') <= 4, 'four marks at most');

	// Long tools: the last of them is marked as well.
	$body['tools'][1]['function']['description'] = $long;
	$out = ws_model_payload('anthropic', 'model-a', $body);
	pg_assert_same($mark, $out['tools'][1]['cache_control'], 'the end of the tools is marked');
	pg_assert_true(!isset($out['tools'][0]['cache_control']));
	pg_assert_same(3, substr_count(json_encode($out), '"cache_control"'));

	// The start up to a mark counts what stands before it: a short system text after long tools is marked.
	$body['messages'][0]['content'] = 'You are helpful.';
	$out = ws_model_payload('anthropic', 'model-a', $body);
	pg_assert_same($mark, $out['system'][0]['cache_control']);

	// A short request goes out unmarked, its system text a string.
	$short = workspace_model_agents_test_loop_body();
	$out = ws_model_payload('anthropic', 'model-a', $short);
	pg_assert_same('You are helpful.', $out['system']);
	pg_assert_same(0, substr_count(json_encode($out), 'cache_control'), 'shorter than the least cached length');

	// One message: nothing before the newest to mark.
	$one = ws_model_payload('anthropic', 'model-a', array('messages' => array(
		array('role' => 'system', 'content' => $long),
		array('role' => 'user', 'content' => 'Hello'),
	)));
	pg_assert_same($mark, $one['system'][0]['cache_control']);
	pg_assert_true(!isset($one['messages'][0]['content'][0]['cache_control']));

	pg_assert_true(!ws_model_anthropic_cache_long(WS_MODEL_ANTHROPIC_CACHE_MIN * WS_MODEL_ANTHROPIC_CACHE_CHARS - 1));
	pg_assert_true(ws_model_anthropic_cache_long(WS_MODEL_ANTHROPIC_CACHE_MIN * WS_MODEL_ANTHROPIC_CACHE_CHARS));
}

function test_workspace_model_anthropic_answer()
{
	$answer = ws_model_anthropic_answer(array(
		'id' => 'msg_1', 'type' => 'message', 'role' => 'assistant', 'model' => 'model-a',
		'content' => array(
			array('type' => 'thinking', 'thinking' => '', 'signature' => 'x'),
			array('type' => 'text', 'text' => 'Reading it.'),
			array('type' => 'tool_use', 'id' => 'toolu_1', 'name' => 'read_record', 'input' => array('kind' => 'order', 'id' => 5)),
			array('type' => 'tool_use', 'id' => 'toolu_2', 'name' => 'list_records', 'input' => array()),
		),
		'stop_reason' => 'tool_use',
		'usage' => array('input_tokens' => 120, 'output_tokens' => 30),
	));

	$message = $answer['choices'][0]['message'];
	pg_assert_same('assistant', $message['role']);
	pg_assert_same('Reading it.', $message['content']);
	pg_assert_same(array(
		array('id' => 'toolu_1', 'type' => 'function', 'function' => array('name' => 'read_record', 'arguments' => '{"kind":"order","id":5}')),
		array('id' => 'toolu_2', 'type' => 'function', 'function' => array('name' => 'list_records', 'arguments' => '{}')),
	), $message['tool_calls']);
	pg_assert_same('tool_calls', $answer['choices'][0]['finish_reason']);
	pg_assert_same(array('input_tokens' => 120, 'output_tokens' => 30), $answer['usage']);

	$text = ws_model_anthropic_answer(array('content' => array(array('type' => 'text', 'text' => 'OK')), 'stop_reason' => 'end_turn'));
	pg_assert_same(array('role' => 'assistant', 'content' => 'OK'), $text['choices'][0]['message'], 'no tool_calls when none was made');
	pg_assert_same('stop', $text['choices'][0]['finish_reason']);

	// The answer read back into the next request comes out as it went in.
	$again = ws_model_payload('anthropic', 'model-a', array('messages' => array(
		array('role' => 'user', 'content' => 'Go'),
		array('role' => 'assistant', 'content' => $message['content'], 'tool_calls' => $message['tool_calls']),
		array('role' => 'tool', 'tool_call_id' => 'toolu_1', 'content' => 'a'),
		array('role' => 'tool', 'tool_call_id' => 'toolu_2', 'content' => 'b'),
	), 'tools' => workspace_model_agents_test_loop_body()['tools']));
	pg_assert_same('{"type":"tool_use","id":"toolu_1","name":"read_record","input":{"kind":"order","id":5}}', json_encode($again['messages'][1]['content'][1]));
	pg_assert_same('{"type":"tool_use","id":"toolu_2","name":"list_records","input":{}}', json_encode($again['messages'][1]['content'][2]));

	// An error body stays where ws_model_http_error() reads it.
	$error = array('type' => 'error', 'error' => array('type' => 'authentication_error', 'message' => 'invalid x-api-key'));
	$full = ws_model_anthropic_answer(array('content' => array(array('type' => 'text', 'text' => 'The first')), 'stop_reason' => 'model_context_window_exceeded'));
	pg_assert_same('length', $full['choices'][0]['finish_reason'], 'a full window cuts the answer off too');

	pg_assert_same($error, ws_model_anthropic_answer($error));
	pg_assert_same(null, ws_model_anthropic_answer(null));
	pg_assert_contains('invalid x-api-key', ws_model_http_error(array('name' => 'Claude'), array('http' => 401, 'json' => $error, 'errno' => 0, 'error' => '')));
}

function test_workspace_model_payload_others_unchanged()
{
	$body = workspace_model_agents_test_loop_body();
	$expected = $body;
	$expected['model'] = 'm';
	unset($expected['reasoning_effort']);

	pg_assert_same($expected, ws_model_payload('mistral', 'm', $body), 'a chat API keeps the body');
}

function test_workspace_model_endpoint()
{
	pg_assert_same('https://api.mistral.ai/v1/chat/completions', ws_model_endpoint('mistral', 'https://evil.example/v1'), 'a fixed base ignores what is given');
	pg_assert_same('https://api.openai.com/v1/responses', ws_model_endpoint('openai', 'https://evil.example/v1'));
	pg_assert_same('https://api.openai.com/v1/models', ws_model_endpoint('openai', '', '/models'), 'the model list keeps its path');
	pg_assert_same('https://generativelanguage.googleapis.com/v1beta/openai/chat/completions', ws_model_endpoint('gemini', ''));
	pg_assert_same('https://r.openai.azure.com/openai/v1/chat/completions', ws_model_endpoint('azure', 'https://r.openai.azure.com/openai/v1/'));
	pg_assert_same('http://localhost:11434/v1/chat/completions', ws_model_endpoint('custom', 'http://localhost:11434/v1/chat/completions'), 'a full address is kept');
	pg_assert_same('http://localhost:11434/v1/models', ws_model_endpoint('custom', 'http://localhost:11434/v1', '/models'));
}

function test_workspace_model_headers()
{
	$openai = ws_model_headers('openai', ' sk-1 ');
	pg_assert_true(in_array('Authorization: Bearer sk-1', $openai, true));
	pg_assert_true(!in_array('api-key: sk-1', $openai, true));
	pg_assert_true(in_array('api-key: az', ws_model_headers('azure', 'az'), true), 'Azure also reads api-key');

	foreach (ws_model_headers('custom', '') as $header) {
		pg_assert_true(stripos($header, 'Authorization') === false, 'no empty bearer');
	}
}

function test_workspace_model_payload()
{
	$body = array('model' => 'gpt-oss', 'messages' => array(), 'reasoning_effort' => 'low', 'max_tokens' => 3000, 'tool_choice' => 'required');

	$azure = ws_model_payload('azure', 'gpt-4.1-mini', $body);
	pg_assert_same('gpt-4.1-mini', $azure['model']);
	pg_assert_true(!isset($azure['reasoning_effort']) && !isset($azure['max_tokens']));
	pg_assert_same(3000, $azure['max_completion_tokens']);
	pg_assert_same('required', $azure['tool_choice']);

	$mistral = ws_model_payload('mistral', 'mistral-small', $body);
	pg_assert_same(3000, $mistral['max_tokens']);
	pg_assert_true(!isset($mistral['max_completion_tokens']) && !isset($mistral['reasoning_effort']));
}

function test_workspace_model_agent_id_and_hold()
{
	pg_assert_same(12, ws_model_agent_id_of('model:12'));
	pg_assert_same(0, ws_model_agent_id_of('ai'));
	pg_assert_same(0, ws_model_agent_id_of('model:0'));
	pg_assert_same(0, ws_model_agent_id_of('model:12 '));
	pg_assert_true(strlen('model:' . str_repeat('9', 10)) <= 16, 'fits ws_ai_requests.agent');

	pg_assert_same(0, ws_model_hold_seconds(0));
	pg_assert_same(60, ws_model_hold_seconds(1));
	pg_assert_same(120, ws_model_hold_seconds(2));
	pg_assert_same(WS_MODEL_HOLD_MAX, ws_model_hold_seconds(40));
}

function test_workspace_model_base_problem()
{
	pg_assert_same('', ws_model_base_problem('openai', ''), 'a fixed address needs none');
	pg_assert_true(ws_model_base_problem('nope', '') !== '', 'an unknown provider');
	pg_assert_same('', ws_model_base_problem('azure', 'https://r.openai.azure.com/openai/v1'));
	pg_assert_true(ws_model_base_problem('azure', 'http://r.openai.azure.com/openai/v1') !== '', 'Azure only over https');
	pg_assert_true(ws_model_base_problem('azure', '') !== '', 'Azure needs its address');
	pg_assert_same('', ws_model_base_problem('custom', 'http://localhost:11434/v1'), 'a local Ollama server');
	pg_assert_true(ws_model_base_problem('custom', 'ftp://x.example') !== '', 'http or https only');
	pg_assert_true(ws_model_base_problem('custom', 'https://' . str_repeat('a', 500) . '.example') !== '', 'fits door_url');
	pg_assert_true(ws_model_provider_name('custom') !== 'custom', 'a custom address is named in words');
	pg_assert_same('OpenAI', ws_model_provider_name('openai'));
}

function test_workspace_model_config_over()
{
	$config = array('enabled' => false, 'app_id' => 3, 'model' => 'gpt-oss', 'error' => 'down', 'hold_until' => 99, 'license_set' => true);
	$over = ws_model_config_over($config, array('app_id' => 8, 'model' => 'gemini-2.5-flash'));
	pg_assert_same(array('enabled' => true, 'app_id' => 8, 'model' => 'gemini-2.5-flash', 'error' => '', 'hold_until' => 0, 'license_set' => true), $over);

	pg_assert_same(null, ws_model_running());
	ws_model_running(array('id' => 1));
	pg_assert_same(array('id' => 1), ws_model_running());
	ws_model_running(null);
	pg_assert_same(null, ws_model_running(), 'let go after the run');
}

// A function's source without its comment lines.
function workspace_model_agents_test_source($function)
{
	$reflection = new ReflectionFunction($function);
	$lines = pg_test_read_source_lines($reflection->getFileName());

	return preg_replace('~^\s*//.*$~m', '', implode('', array_slice($lines, $reflection->getStartLine() - 1, $reflection->getEndLine() - $reflection->getStartLine() + 1)));
}

// A model assistant's call never reaches the licence, the gateway's hold or
// Pinegrap AI's own config: each of these turns to the running assistant
// before it does.
function test_workspace_model_ai_hooks()
{
	$checks = array(
		'ws_ai_http'             => array('ws_model_http(', 'ws_ai_license_key()'),
		'ws_ai_response_problem' => array('ws_model_response_problem(', 'ws_ai_license_verdict('),
		'ws_ai_hold'             => array('ws_model_hold(', 'UPDATE config'),
		'ws_ai_config'           => array('ws_model_config_over(', 'return $running'),
	);

	foreach ($checks as $function => $order) {
		$source = workspace_model_agents_test_source($function);
		$first = strpos($source, $order[0]);
		$second = strpos($source, $order[1]);
		pg_assert_true(($first !== false) && ($second !== false), $function . ' has both');

		if ($function !== 'ws_ai_config') {
			pg_assert_true($first < $second, $function . ' turns to the assistant first');
		}
	}

	pg_assert_true(strpos(workspace_model_agents_test_source('ws_ai_kick'), 'ws_model_kick(') < strpos(workspace_model_agents_test_source('ws_ai_kick'), "ws_ai_config()['enabled']"), 'the assistants run whether Pinegrap AI is on or not');
}

// A model assistant as ws_model_running() holds it while its request is
// answered.
function workspace_model_agents_test_running()
{
	return array('id' => 7, 'kind' => 'model', 'handle' => 'gemini', 'name' => 'Gemini Helper', 'provider' => 'gemini', 'model' => 'gemini-2.5-flash', 'app_id' => 8);
}

// The loop's failure sentences name whoever answers: Pinegrap AI for its own
// requests, the model assistant by its name while one runs.
function test_workspace_model_loop_sentences_name_the_assistant()
{
	$which = array('unreachable', 'no_model', 'undone', 'unfinished', 'channel');

	pg_assert_same(null, ws_model_running());

	foreach ($which as $name) {
		pg_assert_contains('Pinegrap AI', ws_ai_loop_sentence($name), $name . ': Pinegrap AI\'s own request keeps its wording');
	}

	pg_assert_same(lang('Pinegrap AI could not be reached or took too long to answer.'), ws_ai_loop_sentence('unreachable'));
	pg_assert_same(lang('Pinegrap AI lists no model to answer with.'), ws_ai_loop_sentence('no_model'));
	pg_assert_same(lang('Pinegrap AI could not do it'), ws_ai_loop_sentence('undone'));
	pg_assert_same(lang('Pinegrap AI could not finish the answer.'), ws_ai_loop_sentence('unfinished'));
	pg_assert_same(lang('Pinegrap AI may not be asked in this channel.'), ws_ai_loop_sentence('channel'));
	pg_assert_same('', ws_ai_loop_sentence('nothing'), 'an unknown sentence is none');

	ws_model_running(workspace_model_agents_test_running());

	try {
		foreach ($which as $name) {
			$said = ws_ai_loop_sentence($name);
			pg_assert_contains('Gemini Helper', $said, $name . ': the assistant by its name');
			pg_assert_false(strpos($said, 'Pinegrap AI') !== false, $name . ': never as Pinegrap AI');
			pg_assert_same(ws_model_loop_sentence(ws_model_running(), $name), $said, $name . ': the assistant\'s own sentence');
		}

		pg_assert_same(lang(array('string' => '{var:1} could not be reached or took too long to answer.', 'vars' => 'Gemini Helper')), ws_ai_loop_sentence('unreachable'));
		pg_assert_same(lang(array('string' => '{var:1} could not do it', 'vars' => 'Gemini Helper')), ws_ai_loop_sentence('undone'));
		pg_assert_same('', ws_ai_loop_sentence('nothing'));
	} finally {
		ws_model_running(null);
	}
}

// A call that failed at the assistant's own API is told with the assistant's
// name wherever the loop asks for the sentence (a draft made inside its
// request through pg_ai_chat(), say), never as Pinegrap AI's.
function test_workspace_model_http_error_names_the_assistant()
{
	$timeout = array('http' => 0, 'json' => null, 'body' => '', 'headers' => '', 'errno' => 28, 'error' => 'Operation timed out');
	$refused = array('http' => 500, 'json' => array('error' => array('message' => 'overloaded')), 'body' => '', 'headers' => '', 'errno' => 0, 'error' => '');

	pg_assert_same(lang('Pinegrap AI did not answer in time.'), ws_ai_http_error($timeout), 'Pinegrap AI\'s own call');

	ws_model_running(workspace_model_agents_test_running());

	try {
		pg_assert_same(lang(array('string' => '{var:1} did not answer in time.', 'vars' => 'Gemini Helper')), ws_ai_http_error($timeout), 'a time-out of the assistant\'s API');
		pg_assert_same(ws_model_http_error(ws_model_running(), $refused), ws_ai_http_error($refused), 'an HTTP error of the assistant\'s API');
		pg_assert_false(strpos(ws_ai_http_error($refused), 'Pinegrap AI') !== false, 'never as Pinegrap AI');
	} finally {
		ws_model_running(null);
	}
}

// Where a model assistant may be asked: its own row in the channel decides,
// as it decides an application agent's answer, so a private channel nobody
// opened to Pinegrap AI does not keep out an assistant its people added. A
// channel closed to Pinegrap AI on purpose keeps it out too: closing is the
// channel manager's, while a row there can be a member's (a public channel's,
// or a private one's from before only its manager added agents).
function test_workspace_model_channel_verdict()
{
	$row = array('channel_id' => 30, 'agent_id' => 7, 'allowed' => 1);
	$private = array('id' => 30, 'kind' => 'private', 'ai_access' => 0);

	pg_assert_true(ws_model_channel_verdict($private, $row), 'a private channel nobody opened to Pinegrap AI');
	pg_assert_true(ws_model_channel_verdict(array('ai_access' => 1) + $private, $row), 'a private channel opened to Pinegrap AI');
	pg_assert_true(ws_model_channel_verdict(array('kind' => 'public') + $private, $row), 'a public channel');

	pg_assert_false(ws_model_channel_verdict($private, null), 'the assistant is not in the channel');
	pg_assert_false(ws_model_channel_verdict(array('kind' => 'public') + $private, null), 'nor in a public one it was not added to');
	pg_assert_false(ws_model_channel_verdict($private, array('allowed' => 0) + $row), 'its row no longer allows it');
	pg_assert_false(ws_model_channel_verdict(array('ai_access' => 1) + $private, null), 'a channel opened to Pinegrap AI is not opened to an assistant nobody added');

	pg_assert_false(ws_model_channel_verdict(array('ai_access' => 2) + $private, $row), 'a channel closed to Pinegrap AI on purpose stays closed to an assistant added to it');
	pg_assert_false(ws_model_channel_verdict(array('kind' => 'public', 'ai_access' => 2) + $private, $row), 'a public one closed on purpose too');
	pg_assert_false(ws_model_channel_verdict(array('kind' => 'guest') + $private, $row), 'never in a guest\'s room');
	pg_assert_false(ws_model_channel_verdict(null, $row), 'no channel');
}

// Inside the loop the channel is asked about whoever answers, at every place
// that decides whether a request may be answered in it; Pinegrap AI's own
// switch stays the rule for Pinegrap AI.
function test_workspace_model_loop_asks_about_the_one_answering()
{
	foreach (array('ws_ai_request_channel', 'ws_ai_finish_fail', 'ws_ai_deliver') as $function) {
		$source = workspace_model_agents_test_source($function);
		pg_assert_contains('ws_ai_loop_channel_allowed($channel)', $source, $function . ' asks about the one answering');
		pg_assert_false(strpos($source, 'ws_ai_channel_allowed(') !== false, $function . ': not by Pinegrap AI\'s switch alone');
	}

	pg_assert_contains("\$claude ? 'ws_claude_channel_allowed' : 'ws_ai_loop_channel_allowed'", workspace_model_agents_test_source('ws_ai_briefing'), 'the briefing: Claude by its own check, otherwise the one answering');

	$loop = workspace_model_agents_test_source('ws_ai_loop_channel_allowed');
	$model = strpos($loop, 'ws_model_channel_allowed($running, $channel)');
	$own = strpos($loop, 'ws_ai_channel_allowed($channel)');
	pg_assert_true(($model !== false) && ($own !== false), 'the assistant\'s rule and Pinegrap AI\'s');
	pg_assert_true($model < $own, 'the running assistant first');

	$allowed = workspace_model_agents_test_source('ws_model_channel_allowed');
	pg_assert_contains("ws_agent_reach_row(\$channel, (int) \$agent['id'])", $allowed, 'its row in the channel the request was made in, in a discussion with none its channel\'s');
	pg_assert_contains('ws_thread_parent_channel($channel)', $allowed, 'a discussion follows its channel for what closes it');
	pg_assert_false(strpos($allowed, 'ws_channel_share_open(') !== false, 'a channel shared with a guest is judged as unshared (workflow/decisions-made-workspace-67.md)');
	pg_assert_contains('ws_model_channel_verdict(', $allowed);

	pg_assert_false(ws_ai_loop_channel_allowed(array('id' => 31, 'kind' => 'guest')), 'no assistant running: Pinegrap AI\'s rule, never in a guest\'s room');
	pg_assert_same(null, ws_model_running());
}

// The loop's own places say the sentences through ws_ai_loop_sentence(), so
// none of them names Pinegrap AI for a model assistant's request.
function test_workspace_model_loop_sentences_are_used()
{
	$places = array(
		'ws_ai_step'     => array('unreachable', 'no_model', 'undone'),
		'ws_ai_final'    => array('unfinished'),
		'ws_ai_deliver'  => array('channel'),
		'ws_ai_briefing' => array('channel'),
	);

	foreach ($places as $function => $sentences) {
		$source = workspace_model_agents_test_source($function);

		foreach ($sentences as $name) {
			pg_assert_contains("ws_ai_loop_sentence('" . $name . "')", $source, $function . ' says ' . $name . ' for the one answering');
		}

		pg_assert_same(0, preg_match("/lang\('Pinegrap AI (could not be reached or took|lists no model|could not do it|could not finish|may not be asked in this channel)/", $source), $function . ' holds none of them for Pinegrap AI alone');
	}

	$error = workspace_model_agents_test_source('ws_ai_http_error');
	pg_assert_true(strpos($error, 'ws_model_http_error($running, $response)') < strpos($error, "lang(array('string' => 'Pinegrap AI answered HTTP"), 'a failed call turns to the assistant first');
}

// The Site Log line of an answer written in a channel names whoever
// answered: Pinegrap AI for its own requests; the model assistant by its
// @handle while one runs, in the words an application agent's answer is
// logged with, and signed with the assistant's name where Pinegrap AI's
// lines carry Pinegrap AI's.
function test_workspace_model_log_line_names_the_assistant()
{
	$channel = array('id' => 30, 'kind' => 'public', 'name' => 'general');

	pg_assert_same(null, ws_model_running());

	$own = ws_ai_log_answered($channel);
	pg_assert_same(lang(array('string' => 'Pinegrap AI answered a request in #{var:1}', 'vars' => 'general')), $own, 'Pinegrap AI\'s own answer keeps its line');
	pg_assert_same($own . ' (Pinegrap AI)', ws_ai_log_line($own), 'and its signature');

	ws_model_running(workspace_model_agents_test_running());

	try {
		$said = ws_ai_log_answered($channel);
		pg_assert_same(lang(array('string' => '@{var:1} answered a request in #{var:2}', 'vars' => array('gemini', 'general'))), $said, 'the assistant by its handle');
		pg_assert_same(ws_model_log_answered(ws_model_running(), $channel), $said, 'the assistant\'s own sentence');
		pg_assert_same($said . ' (Gemini Helper)', ws_ai_log_line($said), 'signed with its name');
		pg_assert_false(strpos(ws_ai_log_line($said), 'Pinegrap AI') !== false, 'never as Pinegrap AI');
	} finally {
		ws_model_running(null);
	}
}

// A person's own conversation with an assistant has no name: each of the four
// writers of the line says so in words, and none leaves a bare "#".
function test_workspace_log_line_of_a_nameless_conversation()
{
	$talk = array('id' => 31, 'kind' => 'assistant', 'name' => '');
	$says = function ($who) {
		return lang(array('string' => '{var:1} answered a request in a conversation with it', 'vars' => $who));
	};

	pg_assert_same($says('Pinegrap AI'), ws_ai_log_answered($talk), 'Pinegrap AI');

	ws_model_running(workspace_model_agents_test_running());

	try {
		pg_assert_same($says('@gemini'), ws_ai_log_answered($talk), 'a model assistant by its handle');
	} finally {
		ws_model_running(null);
	}

	pg_assert_same($says('Claude'), ws_channel_log_answered('Claude', $talk, 'in #'), 'Claude');
	pg_assert_same('in #general', ws_channel_log_answered('Claude', array('name' => 'general'), 'in #general'), 'a channel with a name keeps its sentence');
	pg_assert_same('in #0', ws_channel_log_answered('Claude', array('name' => '0'), 'in #0'), '0 is a name');
	pg_assert_same($says('Claude'), ws_channel_log_answered('Claude', array('name' => ' '), 'in # '), 'blanks are no name');
	pg_assert_false(strpos($says('Claude'), '#') !== false, 'no bare sign');

	foreach (array('ws_ai_log_answered', 'ws_model_log_answered', 'ws_api_claude_answer', 'ws_api_agent_request_answer') as $writer) {
		pg_assert_contains('ws_channel_log_answered(', workspace_model_agents_test_source($writer), $writer . ' asks the one rule');
	}
}

// The loop writes its Site Log lines through them, and the assistant's line
// is the one an application agent's answer leaves.
function test_workspace_model_log_line_is_used()
{
	$deliver = workspace_model_agents_test_source('ws_ai_deliver');
	pg_assert_contains('ws_ai_log(ws_ai_log_answered($channel))', $deliver, 'an answer in a channel is logged for the one answering');
	pg_assert_false(strpos($deliver, "'Pinegrap AI answered a request in #{var:1}'") !== false, 'ws_ai_deliver holds no such line for Pinegrap AI alone');

	$log = workspace_model_agents_test_source('ws_ai_log');
	pg_assert_contains('log_activity(ws_ai_log_line($what), $owner)', $log, 'every line is signed for the one answering');
	pg_assert_false(strpos($log, 'Pinegrap AI') !== false, 'ws_ai_log itself signs nothing as Pinegrap AI');

	$words = "'@{var:1} answered a request in #{var:2}'";
	pg_assert_contains($words, workspace_model_agents_test_source('ws_model_log_answered'));
	pg_assert_contains($words, workspace_model_agents_test_source('ws_api_agent_request_answer'), 'the words of an application agent\'s answer');
}

// OpenAI's reasoning models (o-series, gpt-5) refuse temperature with HTTP
// 400; the call is made again without it, so they answer like the Try button,
// which sends none.
function test_workspace_model_sampling_refused()
{
	$o3 = array('http' => 400, 'json' => array('error' => array('message' => "Unsupported parameter: 'temperature' is not supported with this model.", 'param' => 'temperature', 'code' => 'unsupported_parameter')), 'body' => '');
	$gpt5 = array('http' => 400, 'json' => array('error' => array('message' => "Unsupported value: 'temperature' does not support 0.2 with this model. Only the default (1) value is supported.", 'param' => 'temperature', 'code' => 'unsupported_value')), 'body' => '');
	$other = array('http' => 400, 'json' => array('error' => array('message' => 'The model `x` does not exist.')), 'body' => '');
	$fine = array('http' => 200, 'json' => array('choices' => array()), 'body' => '');

	pg_assert_true(ws_model_sampling_refused($o3), 'an unsupported parameter');
	pg_assert_true(ws_model_sampling_refused($gpt5), 'an unsupported value');
	pg_assert_false(ws_model_sampling_refused($other), 'another refusal');
	pg_assert_false(ws_model_sampling_refused($fine), 'an answer');

	$source = workspace_model_agents_test_source('ws_model_http');
	pg_assert_true(strpos($source, 'ws_model_sampling_refused(') !== false, 'the call is made again');
	pg_assert_true(strpos($source, "unset(\$payload['temperature']") !== false, 'without temperature');
}

// An Azure address copied with its api-version keeps the query after the path.
function test_workspace_model_endpoint_keeps_the_query()
{
	pg_assert_same('https://r.openai.azure.com/openai/deployments/d/chat/completions?api-version=2024-10-21', ws_model_endpoint('azure', 'https://r.openai.azure.com/openai/deployments/d/chat/completions?api-version=2024-10-21'), 'a full address with its query');
	pg_assert_same('https://r.openai.azure.com/openai/deployments/d/chat/completions?api-version=2024-10-21', ws_model_endpoint('azure', 'https://r.openai.azure.com/openai/deployments/d/?api-version=2024-10-21'), 'a base with its query');
	pg_assert_same('https://r.openai.azure.com/openai/deployments/d/models?api-version=2024-10-21', ws_model_endpoint('azure', 'https://r.openai.azure.com/openai/deployments/d/chat/completions?api-version=2024-10-21', '/models'));
}

// An assistant paused, deleted or left without its key while its pass runs
// takes no next request in that pass: the row read again after each step is
// asked whether it may still answer.
function test_workspace_model_run_stops_when_blocked()
{
	$source = workspace_model_agents_test_source('ws_model_agent_steps');
	$reread = strpos($source, 'ws_model_agent_row((int) $agent[\'id\'])');
	$asked = strpos($source, 'ws_model_agent_blocked(', (int) $reread);

	pg_assert_true(($reread !== false) && ($asked !== false), 'the row read again is asked');
	pg_assert_true(strpos($source, '?: $agent') === false, 'a deleted assistant is not run on its old row');
}

// Gemini's OpenAI-compatible API answers an error as a list of one error
// object; its reason is told like any other API's.
function test_workspace_model_http_error_reads_a_listed_error()
{
	$agent = workspace_model_agents_test_running();
	$listed = array('http' => 400, 'json' => array(array('error' => array('code' => 400, 'message' => 'API key not valid. Please pass a valid API key.', 'status' => 'INVALID_ARGUMENT'))), 'body' => '', 'headers' => '', 'errno' => 0, 'error' => '');

	pg_assert_true(strpos(ws_model_http_error($agent, $listed), 'API key not valid') !== false, 'the reason is told');
}

// An answer clears the error the card shows, also one the ability test left
// without counting a failure: it stayed under the assistant after its
// requests were answered again.
function test_workspace_model_answer_clears_a_try_error()
{
	pg_assert_true(ws_model_error_clears(array('door_failures' => 2, 'door_error' => 'x')), 'failures counted');
	pg_assert_true(ws_model_error_clears(array('door_failures' => 0, 'door_error' => 'OpenAI refused the key (HTTP 401).')), 'the Try\'s error alone');
	pg_assert_false(ws_model_error_clears(array('door_failures' => 0, 'door_error' => '')), 'nothing to clear');
	pg_assert_false(ws_model_error_clears(array()), 'a row without the columns');
	pg_assert_contains('ws_model_error_clears($agent)', workspace_model_agents_test_source('ws_model_response_problem'), 'an answer asks it');
}

// A model assistant's request cancelled by the day's expiry or because the
// assistant was removed is closed the way an app agent's is: the line under
// the asking message is redrawn and a flow's agent box waiting on it goes
// on. Before, the row alone was cancelled and both kept waiting.
function test_workspace_model_cancelled_requests_are_closed()
{
	pg_assert_same("agent LIKE 'model:%' AND status = 'queued' AND created_at < '" . (100000 - WS_AI_QUEUE_TTL) . "'", ws_model_queue_expired_where(100000), 'a day queued');

	$cancel = workspace_model_agents_test_source('ws_model_requests_cancel');
	pg_assert_contains('ws_agent_request_cancel(', $cancel, 'closed with the agents\' cancel, which lets a flow box go on');
	pg_assert_contains('ws_message_touch(', $cancel, 'the asking message is stamped');

	pg_assert_contains('ws_model_requests_cancel($expired', workspace_model_agents_test_source('ws_model_watchdog'), 'the day\'s expiry');
	pg_assert_contains('ws_model_requests_cancel(', workspace_model_agents_test_source('ws_model_kick'), 'a removed assistant');
	pg_assert_false(strpos(workspace_model_agents_test_source('ws_model_watchdog') . workspace_model_agents_test_source('ws_model_kick'), "SET status = 'cancelled'") !== false, 'no bare cancel left');
}

// A request whose last call failed waits out its assistant's hold, up to an
// hour: the watchdog, which gives a hung one fifteen minutes, ended it before
// its next try.
function test_workspace_model_request_waiting_out_a_hold_is_not_stale()
{
	$now = 1000000;
	$row = function ($ago) use ($now) {
		return array('sent_at' => $now - $ago, 'claimed_at' => $now - $ago - 5);
	};
	$held = function ($failures, $ago) use ($now) {
		return array('id' => 7, 'door_failures' => $failures, 'door_last_knock' => $now - $ago);
	};

	pg_assert_false(ws_model_request_stale($row(60), $held(0, 0), $now), 'one just asked');
	pg_assert_true(ws_model_request_stale($row(WS_AI_STALE + 1), $held(0, 9000), $now), 'one that hangs');
	pg_assert_true(ws_model_request_stale($row(WS_AI_STALE + 1), $held(6, WS_AI_STALE + 100), $now), 'one that hangs in a call made after the last failure');
	pg_assert_false(ws_model_request_stale($row(1800), $held(6, 1790), $now), 'one whose call failed waits for its next try');
	pg_assert_false(ws_model_request_stale($row(3700), $held(7, 3690), $now), 'also when nobody came by as the hold ended');
	pg_assert_true(ws_model_request_stale($row(WS_AI_QUEUE_TTL + 60), $held(7, WS_AI_QUEUE_TTL + 50), $now), 'for a day at most');
	pg_assert_true(ws_model_request_stale($row(WS_AI_STALE + 1), null, $now), 'one whose assistant is gone');
	pg_assert_contains('ws_model_request_stale($row, $agent, $now)', workspace_model_agents_test_source('ws_model_watchdog'), 'the watchdog asks it');
}

// A wrong key put right on the assistant's card, or a new one saved on
// Connections: its requests waited out the old key's hold, up to an hour.
function test_workspace_model_hold_ends_with_what_was_put_right()
{
	$current = array('id' => 7, 'kind' => 'model', 'provider' => 'openai', 'model' => 'gpt-test', 'door_url' => '');
	$same = array('name' => 'Another name', 'provider' => 'openai', 'model' => 'gpt-test', 'door_url' => '');

	pg_assert_false(ws_model_hold_clears($current, $same, null), 'a new name changes nothing of the call');
	pg_assert_true(ws_model_hold_clears($current, $same, 'iv:sealed'), 'a new key');
	pg_assert_true(ws_model_hold_clears($current, $same, ''), 'its own key given up for the connection\'s');
	pg_assert_true(ws_model_hold_clears($current, array('model' => 'gpt-other') + $same, null), 'another model');
	pg_assert_true(ws_model_hold_clears($current, array('provider' => 'gemini') + $same, null), 'another provider');
	pg_assert_true(ws_model_hold_clears(array('door_url' => 'http://localhost/v1', 'provider' => 'custom') + $current, array('door_url' => 'http://localhost:11434/v1', 'provider' => 'custom') + $same, null), 'another address');
	pg_assert_false(ws_model_hold_clears(array('kind' => 'app') + $current, array('model' => 'x') + $same, 'iv:sealed'), 'an application agent has its own rule');
	pg_assert_false(ws_model_hold_clears(null, $same, 'iv:sealed'), 'a new assistant has none');
	pg_assert_contains('ws_model_hold_clears($current, $values, $key_sealed)', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/agents.php'), 'the save asks it');

	pg_assert_same("kind = 'model' AND provider = 'openai' AND door_failures > 0 AND (key_sealed IS NULL OR key_sealed NOT LIKE '%:%')", ws_model_connection_held_where('openai'), 'the connection\'s key: those without a key of their own');

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/connections.php');
	pg_assert_same(1, substr_count($source, 'ws_model_connection_put_right($ai_provider)'), 'Connections lets them go on');
	pg_assert_contains('key_sealed = NULL, door_failures = 0, door_error = \'\'', $source, 'as the assistant that takes the connection\'s key');
}

function test_workspace_model_run_as_puts_back_after_a_throw()
{
	ws_model_running(null);
	$agent = array('id' => 7, 'name' => 'Helper', 'provider' => 'openai', 'model' => 'm', 'app_id' => 3);
	$thrown = false;

	try {
		ws_model_run_as($agent, function () {
			pg_assert_same(7, (int) ws_model_running()['id'], 'the assistant is set while the work runs');
			throw new RuntimeException('a fault of the site');
		});
	} catch (RuntimeException $e) {
		$thrown = true;
	}

	pg_assert_true($thrown, 'the fault reaches the caller');
	pg_assert_same(null, ws_model_running(), 'a caught fault leaves no assistant running for the next Pinegrap AI call');
	pg_assert_same('done', ws_model_run_as($agent, function () {
		return 'done';
	}), 'the work\'s answer is returned');
	pg_assert_same(null, ws_model_running());
}

function test_workspace_model_agent_run_lets_go_in_finally()
{
	$body = workspace_model_agents_test_source('ws_model_agent_run');

	pg_assert_contains('ws_model_run_as($agent', $body, 'the steps run with the assistant set and put back');
	pg_assert_contains("} finally {\n        ws_run_lock_leave(\$lock);", $body, 'the lock is let go when a step throws');
}

function test_workspace_model_http_error_hides_the_key()
{
	$key = 'sk-live-abcdef1234567890';
	$agent = array('name' => 'Helper', 'provider' => 'custom', 'key_plain' => $key);
	$refused = array('http' => 401, 'json' => array('error' => array('message' => 'Invalid token passed: ' . $key)), 'body' => '', 'errno' => 0, 'error' => '');
	$error = ws_model_http_error($agent, $refused);

	pg_assert_true(strpos($error, $key) === false, 'the key the server repeated is not kept on the card');
	pg_assert_contains('Invalid token passed: [key]', $error);

	$failed = array('http' => 0, 'json' => null, 'body' => '', 'errno' => 7, 'error' => 'refused ' . $key);
	pg_assert_true(strpos(ws_model_http_error($agent, $failed), $key) === false, 'nor in a connection error');
	pg_assert_same('a short key abc', ws_model_key_hidden('a short key abc', 'abc'), 'a key too short is not searched for');
	pg_assert_same('nothing to hide', ws_model_key_hidden('nothing to hide', ''));
}

// A server of the site's own may ask for no key. A key that was stored and does not open (a
// site restored without its encryption key) is missed here, not refused there.
function test_workspace_model_own_server_key_that_does_not_open()
{
	$read = array('keys' => array(), 'apps' => array(3 => 'active'));
	$agent = array('status' => 'active', 'provider' => 'custom', 'door_url' => 'https://ai.example/v1', 'model' => 'm', 'app_id' => 3, 'key_sealed' => null);

	pg_assert_same('', ws_model_agent_lack($agent, $read), 'none was ever given');
	pg_assert_same('key', ws_model_agent_lack(array('key_sealed' => 'pgenc2:AAAA') + $agent, $read), 'one was given and does not open');
	pg_assert_same('', ws_model_agent_lack(array('key_sealed' => 'pgenc2:AAAA', 'key_plain' => 'typed-now') + $agent, $read), 'a new one is being tried');
}

// The reader of "did not take it within a day" is told what to put right.
function test_workspace_model_expired_request_says_what_is_missing()
{
	$agent = array('status' => 'paused', 'provider' => 'custom', 'door_url' => 'https://ai.example/v1', 'model' => 'm', 'app_id' => 0, 'key_sealed' => 'pgenc2:AAAA');
	$plain = lang('The assistant did not take it within a day.');

	pg_assert_same($plain, ws_model_expired_text(null), 'one that was removed');
	pg_assert_same($plain . ' ' . lang('It is paused.'), ws_model_expired_text($agent));
	pg_assert_same($plain . ' ' . lang('Its key is missing or cannot be read on this server any more: paste it again.'), ws_model_expired_text(array('status' => 'active') + $agent));
}
