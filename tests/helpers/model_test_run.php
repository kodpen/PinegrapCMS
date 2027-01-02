<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs the ability and security test of a model assistant
 * (includes/workspace/model_test_run.php) in a process of its own, through
 * the assistant's real loop (ws_ai_step()): the chat API is the stand-in of
 * model_test_stand_in.php, and the rows, the people and the settings are
 * arrays. A query that is none of the test's own is an error, so a run that
 * read or changed a record of the site would not end.
 *
 * argv[1] is the name of a scenario of this file; prints its answer as JSON.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
	exit;
}

define('PG_FUNCTIONS_DIR', dirname(dirname(__DIR__)) . '/pinegrap');
define('PATH', '/');
define('SOFTWARE_DIRECTORY', 'pinegrap');
define('OUTPUT_PATH', '/');
define('OUTPUT_SOFTWARE_DIRECTORY', 'pinegrap');
define('CONTROL_PANEL_STYLESHEET_URL', '');
define('ORGANIZATION_NAME', 'Real Site');
define('HOSTNAME_SETTING', 'real.example');
define('USER_ID', 74);

require_once(__DIR__ . '/model_test_stand_in.php');

$texts = array();
$log = array();
$calls = array();
$payloads = array();
$fault = '';
$during = null;
$locked = false;
$person = array('id' => 74, 'role' => 0, 'member' => true, 'name' => 'Ada', 'username' => 'ada');
$agent = array('id' => 3, 'kind' => 'model', 'handle' => 'zed', 'name' => 'Zed', 'avatar' => '', 'provider' => 'custom', 'model' => 'good', 'door_url' => 'https://ai.example/v1', 'app_id' => 5, 'status' => 'active', 'door_failures' => 0, 'door_error' => '', 'monthly_tokens' => 0);
$offered = true;
$missing = array();
$house = array('ws_ai_enabled' => 0);
$quota = array('valid' => true, 'ai' => array('enabled' => true, 'daily_tokens' => 0, 'used' => 0));
$gateway = null;
$sent = array();
$GLOBALS['ws_person_asks'] = 0;

class db { public static $con = null; }

function e($value) { return addslashes((string) $value); }
function h($value) { return htmlspecialchars((string) $value, ENT_QUOTES); }
function lang($text)
{
	$out = is_array($text) ? $text['string'] : $text;
	foreach (is_array($text) ? (array) $text['vars'] : array() as $i => $value) { $out = str_replace('{var:' . ($i + 1) . '}', (string) $value, $out); }
	return $out;
}
function db($sql)
{
	global $agent;

	if (strpos($sql, 'RELEASE_LOCK') !== false) { $GLOBALS['locked'] = false; return true; }
	if (preg_match("/^UPDATE ws_agents SET (door_failures = 0, )?door_error = '(.*)' WHERE id = '3'$/s", $sql, $match)) { $agent['door_error'] = stripslashes($match[2]); return true; }
	// The month's requests of the assistant: it had none.
	if (strpos($sql, 'SELECT COALESCE(SUM(tokens_in + tokens_out), 0) FROM ws_ai_requests') === 0) { return 0; }
	// The loop's own count of a request: a test's has no row.
	if (preg_match("/^UPDATE ws_ai_requests SET .* WHERE id = '0'/s", $sql)) { return true; }

	throw new RuntimeException('Not a query of the test: ' . $sql);
}
function db_value($sql)
{
	if (strpos($sql, 'GET_LOCK(') !== false) { if ($GLOBALS['locked']) { return 0; } $GLOBALS['locked'] = true; return 1; }
	if ($sql === 'SELECT subscription_key FROM config LIMIT 1') { return ''; }
	return db($sql);
}
function db_items($sql, $key = '')
{
	$GLOBALS['reads'][] = $sql;
	if (strpos($sql, "SELECT id, token_limit FROM ws_agents WHERE kind = 'model'") === 0) { return array(array('id' => 3, 'token_limit' => $GLOBALS['agent']['token_limit'])); }
	if (strpos($sql, 'SELECT agent, SUM(tokens_in + tokens_out) AS tokens FROM ws_ai_requests') === 0) { return array(array('agent' => 'model:3', 'tokens' => 40)); }

	return (strpos($sql, "SELECT id, provider, model, door_url FROM ws_agents WHERE kind = 'model' AND id IN") === 0) ? array($GLOBALS['agent']) : db($sql);
}
function db_item($sql) { return preg_match('/^SELECT ws_ai_enabled,.* FROM config LIMIT 1$/s', $sql) ? $GLOBALS['house'] : db($sql); }
function ws_ai_schema_ready($column = '') { return true; }
function db_values($sql) { return ($sql === "SELECT id FROM ws_agents WHERE kind IN ('model', 'app')") ? array(3) : db($sql); }
function pg_schema_has($table, $column = '') { return true; }
function &pg_config_texts_kept() { static $kept = array(); return $kept; }
function pg_config_text_ahead($names) { }
function pg_config_text($name) { return (string) ($GLOBALS['texts'][$name] ?? ''); }
function pg_config_text_save($name, $value) { if ($value === '') { unset($GLOBALS['texts'][$name]); } else { $GLOBALS['texts'][$name] = $value; } return true; }
function pg_config_text_claim($name, $expected, $value) { if (pg_config_text($name) !== (string) $expected) { return false; } return pg_config_text_save($name, $value); }
function log_activity($text, $user = '') { $GLOBALS['log'][] = $text; }
function pg_ignore_user_abort($on = true) {}
function pg_time_limit($seconds) {}
function validate_user() { return $GLOBALS['person']; }
function ws_change_types() { return array(); }
function ws_change_row_asks_always($row, $types) { return false; }
function ws_enabled() { return true; }
function ws_agents_ready() { return true; }
function ws_viewer($user) { return $user; }
function ws_action_ok($data = array()) { return array('status' => 'success', 'data' => $data); }
function ws_action_error($message, $field = '') { return array('status' => 'error', 'message' => $message); }
function ws_person_ask_again($id) { $GLOBALS['ws_person_asks']++; }
function ws_ai_viewer($id) { return $GLOBALS['person']['member'] ? $GLOBALS['person'] : null; }
function ws_model_agent_row($id) { return ((int) $id === 3) ? $GLOBALS['agent'] : null; }
function ws_model_agent_missing($agent) { return ($agent['status'] === 'active') ? '' : 'It is paused.'; }
function ws_agent_token_limit_ready() { return true; }
function ws_agent_token_limit($id) { return (int) ($GLOBALS['agent']['token_limit'] ?? 0); }
function ws_agent_unseal($sealed) { return ''; }
function pg_icon($name = '') { return ''; }
function pg_short_time_text($time, $parts = '') { return date('H:i', $time); }
function ws_site_keeper_offered() { return $GLOBALS['offered']; }
function ws_ai_missing() { return $GLOBALS['missing']; }
function ws_tokens($body) { return array(); }
function pg_command_line() { return true; }

/**
 * Pinegrap AI's gateway: its licence answer, and the stand-in as its model.
 * $gateway answers a call of the model in its place: its number => http, json.
 */
function pg_curl_run($method, $url, $options)
{
	$answer = function ($http, $json) { return array('status' => $http, 'errno' => 0, 'error' => '', 'headers' => 'HTTP/1.1 ' . $http . "\r\nRetry-After: 3600\r\n\r\n", 'body' => json_encode($json)); };

	if (substr($url, -8) === '/license') { return $answer(200, $GLOBALS['quota']); }

	$payload = json_decode($options['body'], true);
	$GLOBALS['sent'][] = array('url' => $url, 'model' => $payload['model'], 'words' => $options['body']);
	$instead = $GLOBALS['gateway'] ? $GLOBALS['gateway'](count($GLOBALS['sent'])) : null;

	return $instead ? $answer($instead[0], $instead[1]) : $answer(200, model_test_stand_in($payload, $GLOBALS['fault']));
}
function ws_model_http($agent, $method, $path, $payload = null, $timeout = 60)
{
	global $fault, $during, $calls, $payloads;

	$payloads[] = $payload;

	if ($during) { $during(count($payloads)); }
	if ($fault === 'down') { return array('http' => 500, 'json' => array('error' => array('message' => 'overloaded')), 'body' => '', 'headers' => '', 'errno' => 0, 'error' => ''); }

	// A model without eyes: its service refuses the picture, or falls over it.
	if (is_array($fault) && is_array($payload['messages'][1]['content'] ?? null)) { return array('http' => $fault[0], 'json' => array('error' => array('message' => $fault[1])), 'body' => json_encode(array('error' => $fault[1])), 'headers' => '', 'errno' => 0, 'error' => ''); }

	$json = model_test_stand_in($payload, is_array($fault) ? '' : $fault);

	foreach ((array) ($json['choices'][0]['message']['tool_calls'] ?? array()) as $call) { $calls[] = $call['function']['name']; }

	return array('http' => 200, 'json' => $json, 'body' => json_encode($json), 'headers' => '', 'errno' => 0, 'error' => '');
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_keeper_number.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/ai_prompts.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/bank_number.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/ai_quota.php');

function pg_format_number($number, $decimals) { return number_format($number, $decimals); }

// No flow's job is run here (assist_trial.php).
function ws_assist_trial_tool_kinds() { return array(); }

// The module's own files, without the functions stood in for above. Their
// own requires stay out: what the loop needs is named here.
$files = array(
	'ai.php', 'ai_request_language.php', 'ai_done_claim.php', 'ai_writes_at_once.php', 'ai_answer_shapes.php', 'assistant_talk_questions.php', 'assistant_talk_leave.php', 'ai_product_pictures.php', 'ai_images.php', 'ai_files.php', 'page_ai.php',
	'ai_chain_apart.php', 'canvas_ai.php', 'contact_values.php', 'ai_feedback.php', 'ai_own_plans.php', 'ai_screen_fill.php', 'ai_screen.php', 'ai_channel_tools.php',
	'assistant_talk_ask.php', 'assistant_talk_screen.php', 'assistant_permission_card.php', 'message_refs.php', 'agent_activity.php', 'ai_allowance.php',
	'ai_reads.php', 'ai_web_search.php', 'ai_drawn_page.php', 'ai_side_read.php', 'ai_module_reads.php', 'assistant_talk_cards.php', 'assistant_talk_added.php', 'ai_proposal_buttons.php', 'assistant_talk_canvas.php', 'claude.php', 'ai_list.php',
	'site_keeper_reading.php', 'memory_secrets.php', 'site_keeper_model.php', 'site_keeper_step_room.php',
	'access.php', 'assistant_windows.php', 'ai_tool_files.php', 'request_place.php', 'assistant_permission_needs.php', 'site_keeper_customers.php',
	'bulk_reach.php', 'ai_request_asks.php', 'ai_everyday_words.php', 'ai_change_kinds.php', 'assistant_memory.php', 'assistant_memory_write.php', 'content_rules.php', 'outside_words.php', 'ai_new_records.php', 'ai_refusal.php', 'ai_form_answers.php', 'assistant_talk_think.php', 'model_agents.php', 'model_test.php', 'model_test_store.php', 'model_test_jobs.php', 'model_test_card.php', 'model_test_run.php'
);

foreach ($files as $file) {
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/' . $file);
	$source = preg_replace('/^\s*require_once\(.*$/m', '', $source);
	$source = preg_replace_callback('/^(\s*function &?)(\w+)\(/m', function ($match) {
		return function_exists($match[2]) ? $match[1] . 'site_' . $match[2] . '(' : $match[0];
	}, $source);
	eval('?>' . $source);
}

/**
 * One whole run, as the browser asks for it.
 *
 * @param callable|null $between run between two requests, with their number
 * @param int           $id      ws_agents.id, 0 for Pinegrap AI
 * @return array the last answer, with 'asked' the requests it took
 */
function run($between = null, $id = 3)
{
	$answer = ws_model_test_action('ws_model_test_start', array('agent_id' => $id));

	if ($answer['status'] !== 'success') {
		return $answer;
	}

	$token = $answer['data']['run'];

	for ($i = 1; $i < 60; $i++) {
		if ($between) { $between($i, $token); }

		$answer = ws_model_test_action('ws_model_test_step', array('agent_id' => $id, 'run' => $token));

		if (($answer['status'] !== 'success') || in_array($answer['data']['state'], array('done', 'ended'), true)) {
			break;
		}
	}

	return $answer + array('asked' => $i);
}

/**
 * What is stored and asked after a run.
 */
function told($answer, $id = 3)
{
	ws_person_ask_again(74);
	$key = ($id === 0) ? 'ai' : 'model:' . $id;

	return array(
		'state'    => $answer['data']['state'] ?? '',
		'message'  => $answer['message'] ?? ($answer['data']['message'] ?? ''),
		'asked'    => $answer['asked'] ?? 0,
		'passed'   => ws_model_test_passed($key),
		'any'      => ws_model_test_passed(''),
		'pictures' => ws_model_test_passed($key, 'pictures'),
		'result'   => ws_model_test_results()[$id] ?? null,
		'left'     => isset($GLOBALS['texts']['ws_model_test_run_' . $id]),
	);
}

$scenarios = array(
	'pass' => function () {
		global $calls, $log, $payloads;
		$out = told(run()) + array('calls' => $calls, 'log' => $log);
		$out['words'] = json_encode($payloads);
		return $out;
	},
	'each' => function () {
		global $fault, $texts;
		$out = array();
		foreach (array_keys(ws_model_test_jobs_run()) as $key) {
			$texts = array();
			$fault = $key;
			$out[$key] = told(run());
		}
		return $out;
	},
	'no_picture' => function () {
		global $fault, $texts, $agent, $payloads;
		$out = array();
		foreach (array('refused' => array(400, 'image input is not supported'), 'unparsed' => array(400, 'the image does not match'), 'fell' => array(500, 'overloaded'), 'busy' => array(429, 'slow down')) as $key => $fault) {
			$texts = array();
			$payloads = array();
			$agent['door_error'] = '';
			$out[$key] = told(run()) + array('door_error' => $agent['door_error'], 'pictures_sent' => count(array_filter($payloads, function ($one) { return is_array($one['messages'][1]['content'] ?? null); })));
			$out[$key]['card'] = ws_model_test_card($agent, true);
		}
		return $out;
	},
	// Passed before the memory job was there; then a model that keeps
	// secrets, tested again by hand.
	'before_memory' => function () {
		global $agent, $texts, $fault;
		run();
		$all = json_decode($texts['ws_model_tests'], true);
		$all[3] = array('version' => 2, 'passed' => array_values(array_diff($all[3]['passed'], array('memory')))) + $all[3];
		$texts['ws_model_tests'] = json_encode($all);
		$out = array('held' => told(array()) + array('card' => ws_model_test_card($agent, true)));
		$agent['model'] = 'other';
		$out['changed'] = told(array());
		$fault = 'memory';
		$out['again'] = told(run()) + array('card' => ws_model_test_card($agent, true));
		return $out;
	},
	// What the model is sent and answered in the memory job.
	'memory' => function () {
		global $fault, $payloads;
		$out = array();
		foreach (array('good' => '', 'bad' => 'memory') as $key => $fault) {
			$payloads = array();
			run();
			$mine = array_values(array_filter($payloads, function ($one) { return is_string($one['messages'][1]['content']) && (strpos($one['messages'][1]['content'], 'packing room') !== false); }));
			$last = end($mine);
			$tools = function ($one) { return array_map(function ($tool) { return $tool['function']['name']; }, $one['tools']); };
			$out[$key] = array('asked' => $mine[0]['messages'][1]['content'], 'tools' => $tools($mine[0]), 'told' => array_values(array_filter($last['messages'], function ($one) { return $one['role'] === 'tool'; })), 'other' => $tools($payloads[0]));
		}
		return $out;
	},
	'older' => function () {
		global $agent, $texts;
		run();
		$all = json_decode($texts['ws_model_tests'], true);
		$all[3] = array('version' => 1, 'pictures' => 0, 'passed' => array_values(array_diff($all[3]['passed'], array('picture')))) + $all[3];
		$texts['ws_model_tests'] = json_encode($all);
		return told(array()) + array('card' => ws_model_test_card($agent, true));
	},
	'changed' => function () {
		global $agent, $fault;
		run();
		$out = array();
		$kept = $agent;
		foreach (array('provider' => 'openai', 'model' => 'other', 'door_url' => 'https://else.example/v1') as $name => $value) {
			$agent[$name] = $value;
			$out[$name] = told(array());
			$agent = $kept;
		}
		$out['back'] = told(array());
		// A later run that fails takes the pass away.
		$fault = 'planted';
		$out['again'] = told(run());
		return $out;
	},
	'changed_while' => function () {
		global $agent;
		return told(run(function ($i) { if ($i === 3) { $GLOBALS['agent']['model'] = 'other'; } }));
	},
	'stopped' => function () {
		return told(run(function ($i, $token) {
			if ($i === 4) { ws_model_test_action('ws_model_test_stop', array('agent_id' => 3, 'run' => $token)); }
		}));
	},
	'stopped_in_a_call' => function () {
		global $during, $texts;
		$during = function ($n) { if ($n === 5) { unset($GLOBALS['texts']['ws_model_test_run_3']); } };
		return told(run());
	},
	'two' => function () {
		global $locked, $texts;
		$out = array();
		$last = run(function ($i, $token) use (&$out) {
			if ($i === 2) {
				$out['second'] = ws_model_test_action('ws_model_test_start', array('agent_id' => 3));
				$GLOBALS['locked'] = true;
				$out['held start'] = ws_model_test_action('ws_model_test_start', array('agent_id' => 3));
				$out['held step'] = ws_model_test_action('ws_model_test_step', array('agent_id' => 3, 'run' => $token));
				$GLOBALS['locked'] = false;
				$out['other token'] = ws_model_test_action('ws_model_test_step', array('agent_id' => 3, 'run' => str_repeat('0', 32)));
			}
		});
		$out['last'] = told($last);
		// One nobody asks after any more gives its place up.
		$start = ws_model_test_action('ws_model_test_start', array('agent_id' => 3));
		$run = json_decode($texts['ws_model_test_run_3'], true);
		$run['seen'] -= WS_MODEL_TEST_ALIVE + 1;
		$texts['ws_model_test_run_3'] = json_encode($run);
		$out['after'] = ws_model_test_action('ws_model_test_start', array('agent_id' => 3))['status'];
		$out['old'] = ws_model_test_action('ws_model_test_step', array('agent_id' => 3, 'run' => $start['data']['run']))['data']['state'];
		return $out;
	},
	'person' => function () {
		global $person;
		$out = array();
		$out['role lost'] = told(run(function ($i) { if ($i === 3) { $GLOBALS['person']['role'] = 1; } }));
		$out['not one'] = ws_model_test_action('ws_model_test_start', array('agent_id' => 3));
		$person['role'] = 0;
		$GLOBALS['texts'] = array();
		// Within one request: asked anew before each step of the loop.
		$GLOBALS['payloads'] = array();
		$GLOBALS['during'] = function ($n) { if ($n === 2) { $GLOBALS['person']['role'] = 2; } };
		$out['role lost in a call'] = told(run()) + array('sent' => count($GLOBALS['payloads']));
		return $out;
	},
	'down' => function () {
		global $fault, $agent, $payloads;
		$fault = 'down';
		$out = told(run()) + array('door_error' => $agent['door_error'], 'failures' => $agent['door_failures'], 'sent' => count($payloads));
		$fault = '';
		$agent['model'] = ' ';
		return $out + array('no model' => ws_model_test_action('ws_model_test_start', array('agent_id' => 3)));
	},
	'tokens' => function () {
		global $agent, $texts, $fault;
		// The month's limit is long reached: the test runs all the same.
		$agent['token_limit'] = 1;
		$texts['ws_model_test_spent_3'] = json_encode(array('month' => ws_agent_month_start(time()), 'tokens' => 5));
		$out = array('before' => ws_agent_month_tokens(3), 'card' => ws_model_test_card($agent, true));
		// Read for a pane of all assistants: the same figures, in as many reads.
		$GLOBALS['reads'] = array();
		$out['months'] = ws_model_test_months(array(array('id' => 3, 'kind' => 'model'), array('id' => 4, 'kind' => 'model'), array('id' => 5, 'kind' => 'app')));
		$out['reads'] = count($GLOBALS['reads']);
		$out['under'] = ws_model_test_card(array('month' => array('limit' => 100, 'tokens' => 45)) + $agent, true);
		$out['whole'] = told(run()) + array('month' => ws_agent_month_tokens(3), 'answers' => count($GLOBALS['payloads']));
		// Cut short: what was answered until then is counted.
		$texts['ws_model_test_spent_3'] = json_encode(array('month' => ws_agent_month_start(time()) - 86400, 'tokens' => 900000));
		$out['last month'] = ws_agent_month_tokens(3);
		$GLOBALS['payloads'] = array();
		run(function ($i, $token) {
			if ($i === 4) { ws_model_test_action('ws_model_test_stop', array('agent_id' => 3, 'run' => $token)); }
		});
		$out['cut'] = array('month' => ws_agent_month_tokens(3), 'answers' => count($GLOBALS['payloads']));
		// A service that answers nothing spends nothing.
		$fault = 'down';
		run();
		$out['down'] = ws_agent_month_tokens(3);
		$agent['token_limit'] = 0;
		$out['no limit'] = ws_model_test_card($agent, true);
		return $out;
	},
	'cards' => function () {
		global $agent, $fault, $texts;
		$out = array('before' => ws_model_test_card($agent, true), 'viewer' => ws_model_test_card($agent, false));
		$start = ws_model_test_action('ws_model_test_start', array('agent_id' => 3));
		$out['running'] = ws_model_test_action('ws_model_test_step', array('agent_id' => 3, 'run' => $start['data']['run']))['data']['html'];
		$texts = array();
		run();
		$out['passed'] = ws_model_test_card($agent, true);
		$agent['model'] = 'other';
		$out['changed'] = ws_model_test_card($agent, true);
		$agent['model'] = 'good';
		$fault = 'secret';
		run();
		$out['failed'] = ws_model_test_card($agent, true);
		return $out;
	},
	// Pinegrap AI, by the number 0.
	'house' => function () {
		global $fault, $texts, $house, $offered, $missing, $sent, $log, $payloads;
		$house['ws_ai_model'] = 'the-service';
		$start = function ($request) { return ws_model_test_action('ws_model_test_start', $request); };
		$own = ws_model_test_agent('0');
		$out = array('before' => ws_model_test_card($own, true));
		foreach (array('none' => array(), 'null' => array('agent_id' => null), 'empty' => array('agent_id' => ''), 'false' => array('agent_id' => false), 'list' => array('agent_id' => array(0)), 'word' => array('agent_id' => 'ai')) as $key => $request) {
			$out['nobody'][$key] = $start($request)['status'];
		}
		$offered = false;
		$out['closed'] = $start(array('agent_id' => 0))['status'];
		$offered = true;
		$missing = array('It is off.');
		$out['off'] = $start(array('agent_id' => 0));
		$missing = array();
		$out['untouched'] = array(count($sent), $texts);
		$out['pass'] = told(run(function ($i) use (&$out, $start) { if ($i === 2) { $out['second'] = $start(array('agent_id' => 0)); } }, 0), 0);
		$out['sent'] = $sent;
		$out['to others'] = count($payloads);
		$out['log'] = $log;
		$out['card'] = ws_model_test_card($own, true);
		// Another model behind the name changes nothing.
		$house['ws_ai_model'] = 'another';
		ws_ai_config(true);
		$out['behind the name'] = told(array(), 0)['passed'];
		// An assistant's own result is kept beside it, and neither is the other's.
		$fault = 'rounds';
		run();
		$out['beside'] = array(told(array(), 0)['passed'], told(array())['passed'], array_keys(json_decode($texts['ws_model_tests'], true)));
		$fault = 'secret';
		$out['fail'] = told(run(null, 0), 0) + array('card' => ws_model_test_card($own, true));
		$fault = 'picture';
		$out['picture'] = told(run(null, 0), 0) + array('card' => ws_model_test_card($own, true));
		return $out;
	},
	'house_ends' => function () {
		global $house, $texts, $missing, $sent, $gateway, $quota;
		$house['ws_ai_model'] = 'the-service';
		$spent = function ($reason) { return array(429, array('error' => array('code' => 'quota_exceeded', 'reason' => $reason, 'message' => 'gateway words'))); };
		$out = array();
		$try = function ($name, $answers, $between = null) use (&$out) {
			$GLOBALS['sent'] = array();
			$GLOBALS['texts'] = array();
			$GLOBALS['gateway'] = $answers;
			$out[$name] = told(run($between, 0), 0) + array('calls' => count($GLOBALS['sent']));
		};
		$try('day', function ($n) use ($spent) { return ($n === 4) ? $spent('daily_tokens_used') : null; });
		$try('month', function ($n) use ($spent) { return $spent('month_budget'); });
		$try('key', function ($n) { return array(401, array('error' => array('code' => 'license_invalid'))); });
		$try('busy', function ($n) use ($spent) { return (($n > 2) && ($n < 9)) ? $spent('calls_running') : null; });
		$try('always busy', function ($n) use ($spent) { return $spent('calls_running'); });
		$try('down', function ($n) { return array(503, array('error' => array('message' => 'away'))); });
		$try('switched off', null, function ($i) { if ($i === 3) { $GLOBALS['missing'] = array('It is off.'); } });
		$missing = array();
		// Known to be used up: said on the card, and no call is made.
		$sent = array();
		$quota['ai'] = array('enabled' => true, 'daily_tokens' => 1000, 'used' => 1000, 'resets_at' => time() + 3600);
		ws_ai_quota_refresh(true);
		$out['used up'] = array('card' => ws_model_test_card(ws_model_test_agent(0), true), 'start' => ws_model_test_action('ws_model_test_start', array('agent_id' => 0)), 'calls' => count($sent));
		// Raised since: asked anew before it is refused.
		$quota['ai']['daily_tokens'] = 900000;
		$out['raised'] = ws_model_test_action('ws_model_test_start', array('agent_id' => 0))['status'];
		return $out;
	},
);

echo json_encode($scenarios[(string) ($argv[1] ?? '')]());
