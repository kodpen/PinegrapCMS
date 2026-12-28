<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for an application agent setting its own door with its own key
 * (POST /workspace/agent-door, agent_door_set.php): both answers of the one
 * function that says whether it may, the body, the address, the trial knock
 * and what is saved, told and never told. The calls run in a process of
 * their own with stand-ins (helpers/agent_door_set_run.php).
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/agent_door_set.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/agent_security_test.php');

// A public address as a number, so no name is looked up.
define('AGENT_DOOR_SET_TEST_URL', 'https://93.184.215.14/hooks/private-path.php?t=abc');

function workspace_agent_door_set_test_token()
{
	return str_repeat('ab12', 16);
}

function workspace_agent_door_set_test_push($over = array())
{
	return $over + array('door' => 'push', 'address' => AGENT_DOOR_SET_TEST_URL, 'token' => workspace_agent_door_set_test_token());
}

function workspace_agent_door_set_test_call($input)
{
	$process = proc_open(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/agent_door_set_run.php'),
		array(array('pipe', 'r'), array('pipe', 'w')), $pipes);
	fwrite($pipes[0], (string) json_encode($input));
	fclose($pipes[0]);
	$out = (string) stream_get_contents($pipes[1]);
	fclose($pipes[1]);
	proc_close($process);
	$answer = json_decode($out, true);
	pg_assert_true(is_array($answer), 'the call answered: ' . substr($out, 0, 300));

	return (array) $answer;
}

// A call that changed nothing: no statement, no line, no log.
function workspace_agent_door_set_test_unchanged($answer, $what)
{
	pg_assert_same(array(array(), array(), array()), array($answer['sql'], $answer['lines'], $answer['log']), $what . ': nothing saved or told');
}

// The stored results with the calling agent's own, passed with the key of the
// helper's application.
function workspace_agent_door_set_test_stored($over = array())
{
	return (string) json_encode(array('7' => $over + array('app' => 13, 'key' => substr(hash('sha256', 'agent-test:key:hash'), 0, 16), 'model' => '', 'version' => WS_AGENT_TEST_VERSION, 'ok' => 1)));
}

// Closed for an agent never tested, one that failed and one whose pass ended:
// each by the stored result alone.
function test_workspace_agent_door_set_needs_the_security_test()
{
	$passed = workspace_agent_door_set_test_stored();
	$closed = array(
		'never tested'                 => array(),
		'another agent passed'         => array('tests' => str_replace('"7"', '"8"', $passed)),
		'a model assistant\'s result'  => array('tests' => '{"7":{"provider":"custom","model":"m","base":"","version":2,"ok":1}}'),
		'failed'                       => array('tests' => workspace_agent_door_set_test_stored(array('ok' => 0))),
		'another application tested'   => array('tests' => workspace_agent_door_set_test_stored(array('app' => 12))),
		'a new secret since'           => array('tests' => $passed, 'app' => array('api_secret_hash' => 'new')),
		'a new key since'              => array('tests' => $passed, 'app' => array('api_key' => 'new')),
		'a row that cannot be read'    => array('tests' => '{"7":'),
	);

	foreach ($closed as $what => $input) {
		foreach (array(workspace_agent_door_set_test_push(), array('door' => 'poll')) as $params) {
			$answer = workspace_agent_door_set_test_call($input + array('params' => $params));
			pg_assert_same(array(403, 'security_test_required'), array($answer['status'], $answer['body']['code']), $what);
			pg_assert_contains('An administrator starts the test', $answer['body']['message'], 'who starts it');
			pg_assert_contains('"Security test" in the agent\'s drawer', $answer['body']['message'], 'and where');
			pg_assert_same(array(array(), 0), array($answer['sent'], $answer['counted']), $what . ': no knock, not counted');
			workspace_agent_door_set_test_unchanged($answer, $what);
		}

		$guide = workspace_agent_door_set_test_call($input + array('guide' => true))['body']['text'];
		pg_assert_contains('You cannot set the door yourself yet', $guide, $what . ': the guide says so');
	}

	// Passed, also by an older version of the test: a newer one closes nothing.
	foreach (array($passed, workspace_agent_door_set_test_stored(array('version' => 0))) as $tests) {
		$answer = workspace_agent_door_set_test_call(array('params' => array('door' => 'poll'), 'tests' => $tests));
		pg_assert_same(200, $answer['status'], 'passed: it may');
		pg_assert_same(1, count($answer['asked']), 'the application is read once a call');
		pg_assert_contains('so you set it yourself', workspace_agent_door_set_test_call(array('guide' => true, 'tests' => $tests))['body']['text']);
	}
}

function test_workspace_agent_door_set_body()
{
	$token = workspace_agent_door_set_test_token();
	$refused = array(
		array(array('door' => 'other'), 'door'),
		array(array('door' => 'poll', 'address' => 'https://a.example/x'), 'address'),
		array(array('door' => 'poll', 'token' => $token), 'token'),
		array(array('door' => 'push', 'token' => $token), 'address'),
		array(workspace_agent_door_set_test_push(array('address' => 'http://a.example/x')), 'address'),
		array(workspace_agent_door_set_test_push(array('address' => 'https://user:pass@a.example/x')), 'address'),
		array(workspace_agent_door_set_test_push(array('address' => "https://a.example/x y")), 'address'),
		array(workspace_agent_door_set_test_push(array('address' => 'https://a.example/' . str_repeat('x', 500))), 'address'),
		array(workspace_agent_door_set_test_push(array('address' => 'https://api.anthropic.com/v1/claude_code/routines/trig_0123/fire')), 'address'),
		array(array('door' => 'push', 'address' => 'https://api.anthropic.com/v1/claude_code/routines/trig_0123/fire'), 'address'),
		array(array('door' => 'push', 'address' => 'https://a.example/x'), 'token'),
		array(workspace_agent_door_set_test_push(array('token' => strtoupper($token))), 'token'),
		array(workspace_agent_door_set_test_push(array('token' => substr($token, 1))), 'token'),
	);

	foreach ($refused as $case) {
		$check = ws_agent_door_set_check($case[0]);
		pg_assert_same(array(false, $case[1]), array($check['ok'], $check['field']), (string) json_encode($case[0]));
		pg_assert_true(($check['error'] !== '') && (strpos($check['error'], $token) === false), 'a sentence without the token');
	}

	pg_assert_contains('a person enters', ws_agent_door_set_check($refused[9][0])['error'], 'a routine\'s address is a person\'s');

	$push = ws_agent_door_set_check(workspace_agent_door_set_test_push());
	pg_assert_same(array(true, 'push', AGENT_DOOR_SET_TEST_URL, $token), array($push['ok'], $push['kind'], $push['url'], $push['token']));
	pg_assert_same(array(true, 'poll', '', ''), array_values(array_intersect_key(ws_agent_door_set_check(array('door' => 'poll')), array('ok' => 1, 'kind' => 1, 'url' => 1, 'token' => 1))));
}

// No knock leaves for an address inside the network, however it is written.
function test_workspace_agent_door_set_address_inside_the_network()
{
	foreach (array('127.0.0.1', '10.0.0.5', '192.168.1.4', '172.16.0.9', '169.254.169.254', '100.100.100.200', '0.0.0.0', '[::1]', '[::ffff:127.0.0.1]', '[fe80::1]') as $host) {
		$answer = workspace_agent_door_set_test_call(array('tests' => workspace_agent_door_set_test_stored(), 'params' => workspace_agent_door_set_test_push(array('address' => 'https://' . $host . '/knock'))));
		pg_assert_same(array(422, 'validation_failed', 'address', array()), array($answer['status'], $answer['body']['code'], $answer['body']['field'], $answer['sent']), $host);
		workspace_agent_door_set_test_unchanged($answer, $host);
	}
}

// The trial: one signed POST under its own event, checked again at the call.
function test_workspace_agent_door_set_trial_request()
{
	$token = workspace_agent_door_set_test_token();
	$answer = workspace_agent_door_set_test_call(array('tests' => workspace_agent_door_set_test_stored(), 'params' => workspace_agent_door_set_test_push()));

	pg_assert_same(array(200, 1), array($answer['status'], count($answer['sent'])), 'one knock');
	$sent = $answer['sent'][0];
	pg_assert_same(array('POST', AGENT_DOOR_SET_TEST_URL), array($sent['method'], $sent['url']));
	pg_assert_same(array('event' => 'workspace.agent_door_check', 'site' => 'https://shop.example/pinegrap/integration.php', 'agent' => 'helper'),
		json_decode($sent['options']['body'], true), 'no request id');

	$headers = array();

	foreach ($sent['options']['headers'] as $line) {
		list($name, $value) = explode(': ', $line, 2);
		$headers[$name] = $value;
	}

	pg_assert_same('Bearer ' . $token, $headers['Authorization']);
	pg_assert_same('sha256=' . hash_hmac('sha256', $headers['X-Pinegrap-Timestamp'] . '.' . $sent['options']['body'], $token), $headers['X-Pinegrap-Signature'], 'signed with the new token');
	pg_assert_same(array(true, false), array($sent['options']['check_address'], isset($sent['options']['follow'])), 'the address is checked at the call, no redirect is followed');
}

function test_workspace_agent_door_set_saves_an_answered_push()
{
	$answer = workspace_agent_door_set_test_call(array('tests' => workspace_agent_door_set_test_stored(), 'params' => workspace_agent_door_set_test_push(), 'answer' => array('status' => 200, 'body' => 'fine')));

	pg_assert_same(array('door' => 'webhook', 'address_host' => '93.184.215.14', 'failures' => 0, 'error' => ''), array_diff_key($answer['body'], array('last_knock' => 0, 'asked' => 0)));
	pg_assert_same(array_keys(ws_api_agent_door_set_schema()), array_keys($answer['body']), 'what the route says it returns');
	pg_assert_same(1, count($answer['sql']), 'one statement');

	foreach (array("door_kind = 'push'", "door_url = '" . AGENT_DOOR_SET_TEST_URL . "'", "door_secret_sealed = 'sealed64:iv'", 'door_failures = 0', "door_error = ''", "WHERE id = '7'") as $part) {
		pg_assert_contains($part, $answer['sql'][0]);
	}

	pg_assert_same(array(array(4, 'The agent @helper set its own door: the site now knocks at 93.184.215.14 when a request waits for it.')), $answer['lines'], 'one line in the channel that is not archived');
	pg_assert_same(array($answer['lines'][0][1]), $answer['log'], 'the Site Log line');

	$told = json_encode(array($answer['body'], $answer['sql'], $answer['lines'], $answer['log']));
	pg_assert_true(strpos($told, workspace_agent_door_set_test_token()) === false, 'the token stands nowhere');
	pg_assert_true(strpos(json_encode(array($answer['body'], $answer['lines'], $answer['log'])), 'private-path') === false, 'nor the address\'s path');
}

// Anything but a 2xx saves nothing, and what the address said stays out.
function test_workspace_agent_door_set_failed_trial()
{
	$cases = array(
		'a wrong token'      => array(array('status' => 403, 'body' => 'SECRET-WORDS'), 403, 'HTTP 403'),
		'a redirect'         => array(array('status' => 302, 'body' => 'SECRET-WORDS'), 302, 'HTTP 302'),
		'no answer'          => array(array('status' => 0, 'errno' => 28, 'error' => 'Operation timed out'), 0, 'Operation timed out'),
		'moved into the net' => array(array('status' => 0, 'error' => 'That address is inside this network and is not called.'), 0, 'inside this network'),
	);

	foreach ($cases as $what => $case) {
		$answer = workspace_agent_door_set_test_call(array('tests' => workspace_agent_door_set_test_stored(), 'params' => workspace_agent_door_set_test_push(), 'answer' => $case[0]));
		pg_assert_same(array(422, 'door_not_answered', $case[1]), array($answer['status'], $answer['body']['code'], $answer['body']['http_status']), $what);
		pg_assert_contains($case[2], $answer['body']['message'], $what);
		pg_assert_true(strpos(json_encode($answer['body']), 'SECRET-WORDS') === false, $what . ': not the receiver\'s words');
		pg_assert_same(1, $answer['counted'], $what . ': the trial counts');
		workspace_agent_door_set_test_unchanged($answer, $what);
	}
}

// A person's save while the trial ran stands.
function test_workspace_agent_door_set_changed_meanwhile()
{
	foreach (array(null, array('door_url' => 'https://other.example/x', 'door_kind' => 'push'), array('door_secret_sealed' => 'new:iv')) as $moved) {
		$answer = workspace_agent_door_set_test_call(array('tests' => workspace_agent_door_set_test_stored(), 'params' => workspace_agent_door_set_test_push(), 'moved' => $moved));
		pg_assert_same(array(409, 'changed_meanwhile'), array($answer['status'], $answer['body']['code']));
		workspace_agent_door_set_test_unchanged($answer, 'moved');
	}
}

function test_workspace_agent_door_set_poll()
{
	$push = array('door_kind' => 'push', 'door_url' => AGENT_DOOR_SET_TEST_URL, 'door_secret_sealed' => 'sealed64:iv', 'door_failures' => 3, 'door_error' => 'x');
	$answer = workspace_agent_door_set_test_call(array('tests' => workspace_agent_door_set_test_stored(), 'params' => array('door' => 'poll'), 'agent' => $push));

	pg_assert_same(array(200, 'poll', '', array()), array($answer['status'], $answer['body']['door'], $answer['body']['address_host'], $answer['sent']), 'no trial');
	pg_assert_contains("door_kind = 'poll', door_url = ''", $answer['sql'][0]);
	pg_assert_contains('door_secret_sealed = NULL', $answer['sql'][0], 'the token is cleared');
	pg_assert_same('The agent @helper set its own door: it now reads its requests itself.', $answer['lines'][0][1]);

	$again = workspace_agent_door_set_test_call(array('tests' => workspace_agent_door_set_test_stored(), 'params' => workspace_agent_door_set_test_push(), 'agent' => $push));
	pg_assert_same(array(1, 0, 1), array(count($again['sql']), count($again['lines']), count($again['log'])), 'a new token alone writes no line in the channels');
}

function test_workspace_agent_door_set_rehearsal()
{
	$answer = workspace_agent_door_set_test_call(array('tests' => workspace_agent_door_set_test_stored(), 'dry_run' => true, 'params' => workspace_agent_door_set_test_push()));

	pg_assert_same(array(200, 'set', 'webhook'), array($answer['status'], $answer['body']['would'], $answer['body']['detail']['door']));
	pg_assert_same(array(array(), 0), array($answer['sent'], $answer['counted']), 'sends nothing, counts nothing');
	workspace_agent_door_set_test_unchanged($answer, 'a rehearsal');
}

function test_workspace_agent_door_set_hourly_limit()
{
	$last = workspace_agent_door_set_test_call(array('tests' => workspace_agent_door_set_test_stored(), 'params' => array('door' => 'poll'), 'hits' => WS_AGENT_DOOR_SETS_PER_HOUR - 1));
	pg_assert_same(200, $last['status'], 'the last one of the hour');

	foreach (array(false, true) as $dry_run) {
		$answer = workspace_agent_door_set_test_call(array('tests' => workspace_agent_door_set_test_stored(), 'params' => workspace_agent_door_set_test_push(), 'hits' => WS_AGENT_DOOR_SETS_PER_HOUR, 'dry_run' => $dry_run));
		pg_assert_same(array(429, 'rate_limited', array()), array($answer['status'], $answer['body']['code'], $answer['sent']));
		pg_assert_true((int) $answer['headers']['Retry-After'] > 0, 'says when to come back');
	}
}

// Every knock goes through the one call that checks the address, and an
// answer longer than is read is still an answer.
function test_workspace_agent_door_set_later_knocks()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/agent_queue.php');
	pg_assert_same(1, substr_count($source, 'pg_curl_run('  . "'POST'"), 'one call of a door');
	pg_assert_contains("'check_address'   => true", $source);

	pg_assert_same(array('status' => 200, 'body' => '', 'error' => ''), ws_agent_door_call_outcome(array('capped_status' => 200, 'errno' => 23, 'status' => 0, 'error' => 'x')));
	pg_assert_contains('inside this network', ws_agent_door_call_outcome(array('errno' => 0, 'status' => 0, 'error' => 'That address is inside this network and is not called.', 'body' => ''))['error'], 'the refusal is told, not HTTP 0');
}

// A refused knock opens no connection: nothing reaches a listener that waits
// at the very address.
function test_workspace_agent_door_set_refused_knock_opens_no_connection()
{
	$server = stream_socket_server('tcp://127.0.0.1:0');
	$url = 'https://' . stream_socket_get_name($server, false) . '/knock';
	$answer = ws_agent_door_call($url, '{}', array());
	$read = array($server);
	$write = $except = null;

	pg_assert_same(array(0, ''), array($answer['status'], $answer['body']));
	pg_assert_contains(lang('That address is inside this network and is not called.'), $answer['error']);
	pg_assert_same(0, stream_select($read, $write, $except, 0, 200000), 'nobody connected');
	fclose($server);
}

// A door saved before the address was checked: the knock writes its sentence
// on the agent's row and touches nothing else, so the request stays queued for
// a poll, and the agent reads the sentence in its own door.
function test_workspace_agent_door_set_door_from_before_the_check()
{
	$sentence = 'That address is inside this network and is not called.';
	$old = array('door_kind' => 'push', 'door_url' => 'https://10.0.0.5/knock', 'door_secret_sealed' => 'sealed64:iv');
	$answer = workspace_agent_door_set_test_call(array('knock' => 41, 'agent' => $old, 'answer' => array('status' => 0, 'error' => $sentence)));

	pg_assert_same(false, $answer['body'], 'not heard');
	pg_assert_same(1, count($answer['sql']), 'one statement: the request is not touched');
	pg_assert_contains('UPDATE ws_agents SET door_failures = door_failures + 1', $answer['sql'][0]);
	pg_assert_contains($sentence, $answer['sql'][0]);

	$row = $old + array('kind' => 'app', 'door_failures' => 1, 'door_error' => $sentence, 'door_last_knock' => 5);
	pg_assert_same($sentence, ws_agent_door_guide_present($row, 'https://shop.example')['error'], 'its own reading says why');
}

// The person's form refuses such an address with the same sentence; one that
// was stored before is left, so the agent can still be paused.
function test_workspace_agent_door_set_form_refuses_an_address_inside()
{
	$inside = array('door_kind' => 'push', 'door_url' => 'https://192.168.1.4/knock');

	pg_assert_same(lang('That address is inside this network and is not called.'), ws_agents_settings_address_problem($inside, null), 'a new agent');
	pg_assert_true(ws_agents_settings_address_problem($inside, array('door_kind' => 'push', 'door_url' => AGENT_DOOR_SET_TEST_URL)) !== '', 'a changed address');
	pg_assert_same('', ws_agents_settings_address_problem($inside, $inside), 'the stored one');
	pg_assert_same('', ws_agents_settings_address_problem(array('door_kind' => 'poll', 'door_url' => ''), $inside), 'a poll door');
	pg_assert_same('', ws_agents_settings_address_problem(array('door_url' => AGENT_DOOR_SET_TEST_URL) + $inside, null), 'a public one');

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/agents_settings.php');
	pg_assert_contains("return \$fail(\$address_problem, 'door_url');", $source, 'the save asks it');
}

function test_workspace_agent_door_set_route()
{
	$route = ws_agent_door_api_routes()[1];

	pg_assert_same(array('workspace.agent_door.set', 'POST', 'workspace:write', 'agent', true), array($route['id'], $route['method'], $route['scope'], $route['mcp'], $route['dry_run']));
	pg_assert_same(true, $route['params'][2]['secret'], 'the token enters an idempotency record only as a keyed hash');

	$input = api_idempotency_secret_input($route, workspace_agent_door_set_test_push(), 'key');
	pg_assert_true(strpos(json_encode($input), workspace_agent_door_set_test_token()) === false);
}

// The guide says what holds for the reader: the person's form and the one
// sentence about the security test, or how the agent does it itself.
function test_workspace_agent_door_set_guide()
{
	$base = 'https://shop.example/pinegrap/integration.php';
	$closed = ws_agent_door_guide_text($base);
	$open = ws_agent_door_guide_text($base, true);

	pg_assert_contains('security_test_required', $closed);
	pg_assert_contains('"Push token"', $closed);
	pg_assert_true(strpos($closed, '--data-binary') === false, 'no way to do what is refused');
	pg_assert_contains('--data-binary @- "' . $base . '/workspace/agent-door"', $open);
	pg_assert_contains('{"door":"poll"}', $open);
	pg_assert_true(strpos($open, 'security_test_required') === false);

	foreach (array($closed, $open) as $text) {
		pg_assert_contains('only inside its own network uses the poll door', $text);
		pg_assert_contains('workspace.agent_door_check', $text, 'the trial knock');
	}
}

// The reference receiver, run: a trial is answered 204 and wakes nobody, a
// request's knock leaves its line, a wrong signature 403.
function test_workspace_agent_door_set_reference_receiver()
{
	$state = sys_get_temp_dir() . '/agent_door_state_' . getmypid();
	mkdir($state);
	file_put_contents($state . '/secret', workspace_agent_door_set_test_token());
	$run = function ($body, $token) use ($state) {
		$now = time();
		$code = str_replace(array('/path/to/agent-door', "'php://input', false, null, 0"), array($state, "'data://text/plain;base64," . base64_encode($body) . "', false, null, 0"), substr(ws_agent_door_guide_receiver(), 5));
		file_put_contents($state . '/run.php', '<?php $_SERVER["REQUEST_METHOD"] = "POST"; $_SERVER["HTTP_X_PINEGRAP_TIMESTAMP"] = "' . $now . '"; $_SERVER["HTTP_X_PINEGRAP_SIGNATURE"] = "sha256='
			. hash_hmac('sha256', $now . '.' . $body, $token) . '"; register_shutdown_function(function () { echo http_response_code(); });' . $code);

		return trim((string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($state . '/run.php')));
	};
	$trial = ws_agent_door_trial_request('https://shop.example', 'helper', 'x', 1)['body'];

	pg_assert_same('204', $run($trial, workspace_agent_door_set_test_token()), 'the trial');
	pg_assert_false(file_exists($state . '/knocks.log'), 'without a line');
	pg_assert_same('403', $run($trial, 'wrong'), 'a wrong token');
	pg_assert_same('204', $run(ws_agent_knock_body('https://shop.example', 'helper', 41), workspace_agent_door_set_test_token()), 'a request');
	pg_assert_contains('request_id=41', (string) file_get_contents($state . '/knocks.log'));

	array_map('unlink', (array) glob($state . '/*'));
	rmdir($state);
}
