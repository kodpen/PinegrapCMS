<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for an agent's request for a push door at a routine's fire address
 * (includes/workspace/agent_door_ask.php): what the call may ask, one card at
 * a time, the week it waits and the hour after a dismissal, who may press the
 * card's buttons, and that the token is stored only after an answered trial
 * and stands in no answer, row or log. The calls are made by
 * tests/helpers/agent_door_set_run.php.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/agent_door_ask.php');

define('AGENT_DOOR_ASK_TEST_URL', 'https://api.anthropic.com/v1/claude_code/routines/trig_01AbCd/fire');
define('AGENT_DOOR_ASK_TEST_TOKEN', 'sk-routine-0123456789');

function workspace_agent_door_ask_test_run($input)
{
	$process = proc_open(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/agent_door_set_run.php'), array(array('pipe', 'r'), array('pipe', 'w')), $pipes);
	fwrite($pipes[0], (string) json_encode($input + array('tests' => json_encode(array('7' => array('app' => 13, 'key' => substr(hash('sha256', 'agent-test:key:hash'), 0, 16), 'version' => 1, 'ok' => 1))))));
	fclose($pipes[0]);
	$out = (string) stream_get_contents($pipes[1]);
	fclose($pipes[1]);
	proc_close($process);
	$answer = json_decode($out, true);
	pg_assert_true(is_array($answer), 'the call answered: ' . substr($out, 0, 400));

	return (array) $answer;
}

function workspace_agent_door_ask_test_params($over = array())
{
	return $over + array('door' => 'push', 'address' => AGENT_DOOR_ASK_TEST_URL, 'reason' => 'I run in the cloud.', 'channel_id' => 4);
}

// A row as it is stored, its moments counted back from now by the helper's
// own clock being the server's: far enough from every limit.
function workspace_agent_door_ask_test_row($over = array())
{
	return (string) json_encode($over + array('state' => 'waiting', 'address' => AGENT_DOOR_ASK_TEST_URL, 'reason' => 'I run in the cloud.', 'channel' => 4, 'at' => 4000000000, 'app' => 13));
}

function workspace_agent_door_ask_test_press($press, $params = array(), $over = array())
{
	$row = $over['ask'] ?? workspace_agent_door_ask_test_row();

	return workspace_agent_door_ask_test_run($over + array('press' => $press, 'ask' => $row, 'params' => $params + array('agent_id' => 7, 'mark' => ws_agent_door_ask_mark(array('text' => $row)), 'routine_token' => AGENT_DOOR_ASK_TEST_TOKEN)));
}

function test_workspace_agent_door_ask_what_may_be_asked()
{
	$ok = ws_agent_door_ask_check(workspace_agent_door_ask_test_params(array('reason' => "  Two\n lines\t<b>x</b>\u{200b} " . str_repeat('ş', 300))), array(4, 9));
	pg_assert_true($ok['ok']);
	pg_assert_same(200, mb_strlen($ok['reason']));
	pg_assert_same(0, strpos($ok['reason'], 'Two lines <b>x</b> ş'), 'one line, as it was written');

	foreach (array(
		'address' => array(AGENT_DOOR_ASK_TEST_URL . '?a=1', AGENT_DOOR_ASK_TEST_URL . '#x', str_replace('https', 'http', AGENT_DOOR_ASK_TEST_URL), 'https://api.anthropic.com/v1/messages', 'https://u:p@api.anthropic.com/v1/claude_code/routines/trig_01AbCd/fire'),
		'token'   => array('abc'),
		'reason'  => array('', " \n "),
		'channel_id' => array(0, 5),
	) as $field => $values) {
		foreach ($values as $value) {
			$refused = ws_agent_door_ask_check(workspace_agent_door_ask_test_params(array($field => $value)), array(4, 9));
			pg_assert_same(array(false, $field), array($refused['ok'], $refused['field']), $field . ' ' . $value);
		}
	}

	// Every address of that host goes to a person, never to the trial knock.
	foreach (array(AGENT_DOOR_ASK_TEST_URL . '?a=1', 'http://API.anthropic.com/x') as $url) {
		pg_assert_true(ws_agent_door_ask_is($url), $url);
	}
	pg_assert_false(ws_agent_door_ask_is('https://hooks.example/api.anthropic.com'));
}

function test_workspace_agent_door_ask_state_over_time()
{
	$agent = array('id' => 7, 'app_id' => 13);
	$at = 1800000000;
	$row = workspace_agent_door_ask_test_row(array('at' => $at));

	pg_assert_same('waiting', ws_agent_door_ask_state($row, $agent, $at + WS_AGENT_DOOR_ASK_TTL - 1)['state']);
	$lapsed = ws_agent_door_ask_state($row, $agent, $at + WS_AGENT_DOOR_ASK_TTL);
	pg_assert_same(array('dismissed', 0, $at + WS_AGENT_DOOR_ASK_TTL), array($lapsed['state'], $lapsed['by'], $lapsed['decided']), 'after seven days');
	pg_assert_false(isset($lapsed['address']));
	pg_assert_same('', ws_agent_door_ask_state($row, array('app_id' => 14) + $agent, $at)['state'], 'another application\'s is not its own');
	pg_assert_same('', ws_agent_door_ask_state('', $agent, $at)['state']);
}

function test_workspace_agent_door_ask_one_card()
{
	$first = workspace_agent_door_ask_test_run(array('params' => workspace_agent_door_ask_test_params()));
	pg_assert_same(array(200, 'poll', 'waiting'), array($first['status'], $first['body']['door'], $first['body']['asked']['state']));
	pg_assert_same(array('state', 'address', 'reason', 'channel', 'at', 'app'), array_keys(json_decode($first['row'], true)));
	pg_assert_same(array(array(), array(), array()), array($first['sql'], $first['sent'], $first['lines']), 'nothing set, knocked at or said in a channel');

	$second = workspace_agent_door_ask_test_run(array('params' => workspace_agent_door_ask_test_params(array('reason' => 'Another')), 'ask' => workspace_agent_door_ask_test_row()));
	pg_assert_same(array(200, 'waiting'), array($second['status'], $second['body']['asked']['state']));
	pg_assert_false(isset($second['row']), 'the card that waits stays as it is');

	$dry = workspace_agent_door_ask_test_run(array('params' => workspace_agent_door_ask_test_params(), 'dry_run' => true));
	pg_assert_same('asked', $dry['body']['would']);
	pg_assert_false(isset($dry['row']));

	$untested = workspace_agent_door_ask_test_run(array('params' => workspace_agent_door_ask_test_params(), 'tests' => ''));
	pg_assert_same(array(403, 'security_test_required'), array($untested['status'], $untested['body']['code']), 'one that did not pass cannot ask');
	pg_assert_false(isset($untested['row']));

	// An hour after a dismissal, by a moment far ahead or long past.
	$held = workspace_agent_door_ask_test_run(array('params' => workspace_agent_door_ask_test_params(), 'ask' => (string) json_encode(array('state' => 'dismissed', 'by' => 74, 'decided' => 4000000000, 'app' => 13))));
	pg_assert_same(429, $held['status']);
	pg_assert_contains('at ' . (4000000000 + WS_AGENT_DOOR_ASK_HOLD), $held['body']['message'], 'it says when');
	pg_assert_false(isset($held['row']));
	$free = workspace_agent_door_ask_test_run(array('params' => workspace_agent_door_ask_test_params(), 'ask' => (string) json_encode(array('state' => 'dismissed', 'by' => 74, 'decided' => 1000000000, 'app' => 13))));
	pg_assert_same('waiting', $free['body']['asked']['state']);

	// The agent is told how it stands and nothing of who or why.
	pg_assert_same(array('state', 'at'), array_keys(ws_agent_door_ask_present(array('state' => 'dismissed', 'by' => 74, 'decided' => 1000000000))));
}

function test_workspace_agent_door_ask_saved_after_an_answer()
{
	$saved = workspace_agent_door_ask_test_press('ws_agent_door_ask_token', array(), array('answer' => array('status' => 200)));
	pg_assert_same(array('success', 'saved'), array($saved['body']['status'], $saved['body']['data']['state']));
	pg_assert_same(1, count($saved['sent']));
	pg_assert_same(AGENT_DOOR_ASK_TEST_URL, $saved['sent'][0]['url']);
	pg_assert_true(in_array('Authorization: Bearer ' . AGENT_DOOR_ASK_TEST_TOKEN, $saved['sent'][0]['options']['headers'], true));
	pg_assert_contains("door_kind = 'push'", $saved['sql'][0]);
	pg_assert_same(array(), $saved['lines'], 'no line in the channel');
	pg_assert_same(array('state', 'by', 'decided', 'app'), array_keys(json_decode($saved['row'], true)), 'the row keeps who, what and when');

	unset($saved['sent']);
	pg_assert_false(strpos((string) json_encode($saved), AGENT_DOOR_ASK_TEST_TOKEN), 'the token is in no answer, row, statement or log');

	foreach (array(array('status' => 401, 'body' => AGENT_DOOR_ASK_TEST_TOKEN), array('status' => 0, 'errno' => 7, 'error' => 'refused')) as $answer) {
		$failed = workspace_agent_door_ask_test_press('ws_agent_door_ask_token', array(), array('answer' => $answer));
		pg_assert_same('error', $failed['body']['status']);
		pg_assert_same(array(array(), array(), false), array($failed['sql'], $failed['log'], isset($failed['row'])), 'nothing saved');
		pg_assert_false(strpos((string) json_encode($failed['body']), AGENT_DOOR_ASK_TEST_TOKEN));
	}

	$raced = workspace_agent_door_ask_test_press('ws_agent_door_ask_token', array(), array('raced' => true));
	pg_assert_same(array('error', array()), array($raced['body']['status'], $raced['sql']), 'decided by somebody else during the trial');
}

function test_workspace_agent_door_ask_who_may_press()
{
	foreach (array('ws_agent_door_ask_token', 'ws_agent_door_ask_dismiss') as $press) {
		foreach (array(
			'a designer'        => array(array(), array('person' => array('role' => 1))),
			'a guest'           => array(array(), array('person' => array('guest_id' => 5))),
			'no member'         => array(array(), array('person' => array('member' => false))),
			'a closed channel'  => array(array(), array('unread' => true)),
			'an older card'     => array(array('mark' => 'x'), array()),
			'no mark'           => array(array('mark' => array('x')), array()),
			'one decided'       => array(array(), array('ask' => (string) json_encode(array('state' => 'saved', 'by' => 74, 'decided' => 4000000000, 'app' => 13)))),
			'one that lapsed'   => array(array(), array('ask' => workspace_agent_door_ask_test_row(array('at' => 1000000000)))),
		) as $who => $case) {
			$answer = workspace_agent_door_ask_test_press($press, $case[0], $case[1]);
			pg_assert_same(array('error', array(), array(), false), array($answer['body']['status'], $answer['sql'], $answer['sent'], isset($answer['row'])), $press . ': ' . $who);
		}
	}

	$dismissed = workspace_agent_door_ask_test_press('ws_agent_door_ask_dismiss');
	pg_assert_same('dismissed', $dismissed['body']['data']['state']);
	pg_assert_same(array(array(), array(), array()), array($dismissed['sql'], $dismissed['sent'], $dismissed['lines']));

	foreach (array('', "a b", str_repeat('x', 501), array('x')) as $token) {
		$answer = workspace_agent_door_ask_test_press('ws_agent_door_ask_token', array('routine_token' => $token));
		pg_assert_same(array('error', array()), array($answer['body']['status'], $answer['sent']), 'no such token is sent');
	}

	// Its body never reaches the answers kept for a write sent again.
	$panel = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/panel/workspace.php');
	pg_assert_true(strpos($panel, 'ws_agent_door_ask_action(') < strpos($panel, 'sent_once.php'));
	pg_assert_true(strpos($panel, 'validate_token();') < strpos($panel, 'ws_agent_door_ask_action('));
}

function test_workspace_agent_door_ask_cards_are_an_administrators()
{
	foreach (array(1, 2, 3) as $role) {
		pg_assert_same(null, ws_agent_door_asks_here(array('id' => 5, 'role' => $role, 'member' => true), array('id' => 4, 'kind' => 'public')), 'role ' . $role);
	}

	pg_assert_same(null, ws_agent_door_asks_here(array('id' => 5, 'role' => 0, 'guest_id' => 2), array('id' => 4, 'kind' => 'public')));
	pg_assert_same(null, ws_agent_door_asks_here(array('id' => 5, 'role' => 0), array('id' => 4, 'kind' => 'thread')));

	// Nothing of the API's or the sync's reads the row.
	foreach (glob(PG_FUNCTIONS_DIR . '/includes/workspace/api_*.php') as $path) {
		if (basename($path) !== 'api_agent_door.php') {
			pg_assert_false(strpos((string) file_get_contents($path), 'door_ask') !== false, basename($path));
		}
	}
}

function test_workspace_agent_door_ask_ends_when_the_door_is_set_another_way()
{
	$waits = workspace_agent_door_ask_test_row();
	$save = function ($door, $sealed = null) use ($waits) {
		return json_decode((string) (workspace_agent_door_ask_test_run(array('ask' => $waits, 'save' => $door, 'sealed' => $sealed))['row'] ?? ''), true);
	};

	$other = $save(array('door_kind' => 'push', 'door_url' => 'https://agent.example/wake'), 'sealed');
	pg_assert_same(array('dismissed', 74, 13), array($other['state'] ?? '', $other['by'] ?? 0, $other['app'] ?? 0), 'a person chose another door: the card would write over it');

	$same = $save(array('door_kind' => 'push', 'door_url' => AGENT_DOOR_ASK_TEST_URL), 'sealed');
	pg_assert_same(array('saved', 74), array($same['state'] ?? '', $same['by'] ?? 0), 'a person entered the asked door in the form');
	pg_assert_same(null, $save(array('door_kind' => 'push', 'door_url' => AGENT_DOOR_ASK_TEST_URL)), 'its token is still wanted: the card stays');
	pg_assert_same(null, $save(array('name' => 'Another name')), 'a save that leaves the door leaves the card');

	$own = workspace_agent_door_ask_test_run(array('ask' => $waits, 'params' => array('door' => 'poll')));
	pg_assert_same(200, $own['status']);
	pg_assert_same('', json_decode((string) ($own['row'] ?? ''), true)['state'] ?? 'waiting', 'the agent chose another door itself');
	pg_assert_same('', $own['body']['asked']['state'], 'and is told so in the same answer');

	$dry = workspace_agent_door_ask_test_run(array('ask' => $waits, 'dry_run' => true, 'params' => array('door' => 'poll')));
	pg_assert_false(isset($dry['row']), 'a dry run writes nothing');
}
