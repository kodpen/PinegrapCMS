<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the agents' request queue (includes/workspace/agent_queue.php)
 * that need no database: the agent value of a request, the wake rules, the
 * push door's body and signature, the routes, and that a message's ask and
 * the queue's carry-on reach the registry's agents.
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

function test_workspace_agent_request_value()
{
	pg_assert_same('agent:4', ws_agent_request_value(array('kind' => 'app', 'id' => 4)));
	pg_assert_same('model:9', ws_agent_request_value(array('kind' => 'model', 'id' => '9')));
	pg_assert_same('', ws_agent_request_value(array('kind' => 'claude', 'id' => 1)), 'Claude keeps its own queue');
	pg_assert_same('', ws_agent_request_value(array('kind' => 'app', 'id' => 0)));
	pg_assert_same(9, ws_model_agent_id_of(ws_agent_request_value(array('kind' => 'model', 'id' => 9))), 'the model loop reads it back');
}

function test_workspace_agent_request_value_apart_from_proposals()
{
	// Agent 5 and application 5: the agent's requests and the application's
	// proposals never share a value, so neither's readers take the other's.
	$request = ws_agent_request_value(array('kind' => 'app', 'id' => 5, 'app_id' => 5));
	$proposal = ws_proposal_agent_key(0, 5);

	pg_assert_same('agent:5', $request);
	pg_assert_same('app:5', $proposal);
	pg_assert_true($request !== $proposal);
	pg_assert_same(array('kind' => 'app', 'id' => 5), ws_agent_request_parse($request), 'the request names agent 5');
	pg_assert_same(null, ws_agent_request_parse($proposal), 'the proposal names no registry agent');
	pg_assert_same(array('kind' => 'app', 'id' => 5), ws_proposal_agent_parse($proposal), 'the proposal names application 5');
	pg_assert_same(null, ws_proposal_agent_parse($request), 'the request is no proposal');
	pg_assert_true(strlen($request) <= 16, 'it fits ws_ai_requests.agent');
	pg_assert_same(null, ws_agent_wake_of(array('agent' => $proposal, 'message_id' => 0, 'ai_state' => ws_agent_wake_state('at', '', 1))));
}

function test_workspace_agent_queue_expired_where()
{
	$where = ws_agent_queue_expired_where(1700000000);
	pg_assert_contains("agent LIKE 'agent:%'", $where, 'only app agents: the others have their own watchdogs');
	pg_assert_contains("status IN ('queued', 'sent')", $where, 'never one claimed');
	pg_assert_contains("created_at < '" . (1700000000 - WS_AI_QUEUE_TTL) . "'", $where, 'a day old');
}

function test_workspace_agent_queue_stalled()
{
	$now = 1700000000;
	$where = ws_agent_queue_stalled_where($now);
	pg_assert_contains("agent LIKE 'agent:%'", $where, 'only app agents');
	pg_assert_contains("status = 'running'", $where, 'only a claimed one');
	pg_assert_contains("claimed_at < '" . ($now - WS_AI_QUEUE_TTL) . "'", $where, 'claimed a day ago or more');

	$row = array('status' => 'running', 'claimed_at' => $now - WS_AI_QUEUE_TTL - 10, 'ai_state' => null);
	pg_assert_true(ws_agent_request_stalled($row, $now), 'a day of silence since the claim');
	pg_assert_true(!ws_agent_request_stalled(array('claimed_at' => $now - 60) + $row, $now), 'claimed a minute ago');

	$noted = array('ai_state' => ws_agent_progress_state(null, 'back by 22:30', $now - 3600)) + $row;
	pg_assert_true(!ws_agent_request_stalled($noted, $now), 'a note an hour ago starts the day again');

	$old_note = array('ai_state' => ws_agent_progress_state(null, 'still on it', $now - WS_AI_QUEUE_TTL - 1)) + $row;
	pg_assert_true(ws_agent_request_stalled($old_note, $now), 'the last note a day old too');

	pg_assert_true(!ws_agent_request_stalled(array('status' => 'queued') + $row, $now), 'never one nobody claimed: that expiry is the other one');
	pg_assert_true(!ws_agent_request_stalled(array('claimed_at' => 0) + $row, $now), 'no claim time read');
}

function test_workspace_agent_wake_matches()
{
	$row = array('handle' => 'ci', 'app_id' => 7, 'wake_rule' => 'mention', 'wake_prefix' => '');

	pg_assert_true(ws_agent_wake_matches($row, '@ci run it', false));
	pg_assert_true(ws_agent_wake_matches($row, 'please, @CI.', false), 'any case, punctuation after');
	pg_assert_true(ws_agent_wake_matches($row, 'ask <@app:7> now', false), 'its application tag');
	pg_assert_true(!ws_agent_wake_matches($row, '@circle', false), 'a longer handle');
	pg_assert_true(!ws_agent_wake_matches($row, 'mail me@ci.example', false), 'an address');
	pg_assert_true(!ws_agent_wake_matches($row, 'ci is red', false), 'no @');
	pg_assert_true(!ws_agent_wake_matches($row, 'thanks', true), 'mention only: a reply does not wake it');

	pg_assert_true(ws_agent_wake_matches(array('wake_rule' => 'all') + $row, 'anything', false));
	pg_assert_true(!ws_agent_wake_matches(array('wake_rule' => 'all') + $row, '  ', false), 'an empty message wakes nobody');

	$prefix = array('wake_rule' => 'prefix', 'wake_prefix' => '[ci]') + $row;
	pg_assert_true(ws_agent_wake_matches($prefix, ' [CI] build 12 red', false));
	pg_assert_true(!ws_agent_wake_matches($prefix, 'build [ci] red', false), 'only at the start');
	pg_assert_true(!ws_agent_wake_matches(array('wake_prefix' => '') + $prefix, 'x', false), 'no prefix, no wake');

	$replies = array('wake_rule' => 'replies') + $row;
	pg_assert_true(ws_agent_wake_matches($replies, 'ok, go on', true));
	pg_assert_true(!ws_agent_wake_matches($replies, 'ok, go on', false));
}

function test_workspace_agent_wake_matches_by_writer_kind()
{
	$row = array('handle' => 'prmerge', 'app_id' => 7, 'wake_rule' => 'mention', 'wake_prefix' => '');

	pg_assert_true(ws_agent_wake_matches($row, 'ready for @prmerge', false, true), 'an agent naming it wakes it');
	pg_assert_true(ws_agent_wake_matches($row, 'see <@app:7>', false, true), 'its application tag from an agent');
	pg_assert_true(!ws_agent_wake_matches($row, 'ready for review', false, true), 'naming nobody wakes nobody');

	pg_assert_true(!ws_agent_wake_matches(array('wake_rule' => 'all') + $row, '[ci] build 12 green', false, true), 'all never matches an application\'s line');
	pg_assert_true(ws_agent_wake_matches(array('wake_rule' => 'all') + $row, 'anything', false, false), 'all still matches a person');
	pg_assert_true(ws_agent_wake_matches(array('wake_rule' => 'all') + $row, 'ping @prmerge', false, true), 'a mention still wakes under all');

	$prefix = array('wake_rule' => 'prefix', 'wake_prefix' => '[ci]') + $row;
	pg_assert_true(!ws_agent_wake_matches($prefix, '[ci] build 12 red', false, true), 'prefix never matches an application\'s line');
	pg_assert_true(ws_agent_wake_matches($prefix, '[ci] build 12 red', false, false), 'prefix still matches a person');

	$replies = array('wake_rule' => 'replies') + $row;
	pg_assert_true(ws_agent_wake_matches($replies, 'done', true, true), 'an agent answering its message wakes it');
	pg_assert_true(!ws_agent_wake_matches($replies, 'done', false, true));
}

function test_workspace_agent_brake_line_due()
{
	pg_assert_true(ws_agent_brake_line_due(false, false), 'under a person\'s message');
	pg_assert_true(ws_agent_brake_line_due(false, true), 'under every person\'s message');
	pg_assert_true(ws_agent_brake_line_due(true, false), 'between agents the first time');
	pg_assert_true(!ws_agent_brake_line_due(true, true), 'between agents once an hour, not per message');
}

function test_workspace_agent_asker_app()
{
	pg_assert_same(13, ws_agent_asker_app(array('sender_kind' => 'app', 'sender_id' => '13')));
	pg_assert_same(0, ws_agent_asker_app(array('sender_kind' => 'user', 'sender_id' => 4)), 'a person');
	pg_assert_same(0, ws_agent_asker_app(null), 'a wake has no message');

	$tags = array(13 => array('handle' => 'mimar', 'name' => 'ADNAN Mimar'));
	pg_assert_same(array('app_id' => 13, 'handle' => 'mimar', 'name' => 'ADNAN Mimar'), ws_agent_asker_named(13, $tags, 'Architect app'));
	pg_assert_same(array('app_id' => 9, 'handle' => '', 'name' => 'CI'), ws_agent_asker_named(9, $tags, ' CI '), 'an application with no agent');

	pg_assert_same('the agent @mimar (ADNAN Mimar)', ws_agent_brief_asker_name(ws_agent_asker_named(13, $tags, '')));
	pg_assert_same('the application CI', ws_agent_brief_asker_name(ws_agent_asker_named(9, $tags, 'CI')));

	$lines = implode("\n", ws_agent_brief_asker_lines(ws_agent_asker_named(13, $tags, '')));
	pg_assert_contains('not from a person', $lines);
	pg_assert_contains('@mimar or <@app:13>', $lines, 'how to wake the asker');
	pg_assert_contains('no_answer', $lines);
}

function test_workspace_agent_answer_text()
{
	pg_assert_same('<@user:4> done', ws_agent_answer_text('done', 4, false), 'the person who asked is mentioned');
	pg_assert_same('thanks <@user:4>', ws_agent_answer_text('thanks <@user:4>', 4, false), 'not twice');
	pg_assert_same('done', ws_agent_answer_text('done', 4, true), 'an agent\'s request or a wake mentions nobody');
}

function test_workspace_agent_answer_route_wakes()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/api_agent_requests.php');
	$answer = substr($source, strpos($source, 'function ws_api_agent_request_answer('));
	$answer = substr($answer, 0, strpos($answer, 'function ws_api_agent_request_fail('));

	pg_assert_contains('ws_answer_wake($row, (int) $agent[\'app_id\'], $place[\'writer\'], $place[\'channel\'], $reply_id, $text)', $answer, 'an agent\'s answer wakes the agents it names');
	pg_assert_true(strpos($answer, 'ws_message_ask_assistants(') === false, 'and asks no assistant');

	$api = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/api_resources.php');
	pg_assert_contains('ws_agent_after_app_send($viewer, $channel, $row[\'id\'], (string) $params[\'text\'])', $api, 'an application\'s message wakes the agents it names');
}

function test_workspace_agent_knock_routine_form()
{
	$url = 'https://api.anthropic.com/v1/claude_code/routines/trig_01AbC/fire';
	$knock = ws_agent_knock_request($url, 'https://site.example/integration.php', 'prmerge', 79, 'tok', 1700000000);

	pg_assert_true($knock['routine'], 'a routine address is knocked in the routine form');
	pg_assert_same(array('text' => 'site: https://site.example/integration.php · agent: @prmerge · request: 79'), json_decode($knock['body'], true));
	pg_assert_same(array(
		'Authorization: Bearer tok',
		'anthropic-beta: ' . WS_CLAUDE_BETA,
		'anthropic-version: 2023-06-01',
		'Content-Type: application/json',
	), $knock['headers']);

	foreach ($knock['headers'] as $header) {
		pg_assert_true(stripos($header, 'X-Pinegrap') === false, 'no webhook signature on a routine knock');
	}

	pg_assert_same(ws_agent_knock_routine_body('s', '@ci', 1), ws_agent_knock_routine_body('s', 'ci', 1), 'one @ before the handle');
}

function test_workspace_agent_knock_webhook_form_unchanged()
{
	foreach (array('https://hooks.example/knock', 'https://api.anthropic.com/v1/claude_code/routines/x/fire?y=1') as $url) {
		$knock = ws_agent_knock_request($url, 'https://site.example/integration.php', 'ci', 12, 's3cret', 1700000000);
		$body = ws_agent_knock_body('https://site.example/integration.php', 'ci', 12);

		pg_assert_true(!$knock['routine'], $url);
		pg_assert_same($body, $knock['body']);
		pg_assert_same(ws_agent_knock_headers($body, 's3cret', 1700000000), $knock['headers']);
	}
}

function test_workspace_agent_knock_reason()
{
	pg_assert_same('Missing field text', ws_agent_knock_reason('{"type":"error","error":{"type":"invalid_request_error","message":"Missing field text"}}'));
	pg_assert_same('Bad request: no body', ws_agent_knock_reason("  Bad request:\n\tno body  "));
	pg_assert_same('', ws_agent_knock_reason(''));
	pg_assert_same('', ws_agent_knock_reason("\xC3\x28"), 'broken UTF-8 is left out');
	pg_assert_same('{"error":"plain"}', ws_agent_knock_reason('{"error":"plain"}'), 'no error.message: the text itself');

	$long = ws_agent_knock_reason(str_repeat('ab ', 100));
	pg_assert_true(mb_strlen($long) <= 120, 'at most 120 characters');
	pg_assert_same('…', mb_substr($long, -1));
}

function test_workspace_agent_knock_refusal()
{
	pg_assert_same(lang(array('string' => 'claude.ai refused the routine\'s address or token (HTTP {var:1}). Generate a new token for the routine and enter it again.', 'vars' => 401)), ws_agent_knock_refusal(401, '', true));
	pg_assert_same(lang('The routine\'s daily run allowance is used up.'), ws_agent_knock_refusal(429, '{}', true));
	pg_assert_same(lang(array('string' => 'The push door answered HTTP {var:1}.', 'vars' => 401)), ws_agent_knock_refusal(401, '', false), 'a webhook door keeps the plain sentence');
	pg_assert_same(lang(array('string' => 'The push door answered HTTP {var:1}: {var:2}', 'vars' => array(400, 'Missing field text'))),
		ws_agent_knock_refusal(400, '{"error":{"message":"Missing field text"}}', true));
	pg_assert_true(strpos(workspace_agent_queue_test_source('ws_agent_knock'), 'ws_agent_knock_refusal(') !== false, 'the knock uses the refusal sentence');
}

function test_workspace_agent_knock_body_and_headers()
{
	$body = ws_agent_knock_body('https://site.example/integration.php', 'ci', 12);
	pg_assert_same(array('event' => 'workspace.agent_request', 'site' => 'https://site.example/integration.php', 'agent' => 'ci', 'request_id' => 12), json_decode($body, true));
	pg_assert_true(strpos($body, 'text') === false, 'no words in a knock');

	$headers = ws_agent_knock_headers($body, 's3cret', 1700000000);
	pg_assert_true(in_array('Authorization: Bearer s3cret', $headers, true));
	pg_assert_true(in_array('X-Pinegrap-Timestamp: 1700000000', $headers, true));
	pg_assert_true(in_array('X-Pinegrap-Signature: sha256=' . hash_hmac('sha256', '1700000000.' . $body, 's3cret'), $headers, true));

	foreach (ws_agent_knock_headers($body, '', 1) as $header) {
		pg_assert_true((stripos($header, 'Authorization') === false) && (stripos($header, 'Signature') === false), 'no secret, nothing signed');
	}
}

function test_workspace_agent_request_routes()
{
	$ids = array();

	foreach (ws_agent_request_api_routes() as $route) {
		$ids[$route['id']] = $route;
		pg_assert_true(!isset($route['mcp']) || in_array($route['mcp'], array(false, 'agent'), true), $route['id'] . ': the key used as itself, a tool only for the agent\'s own key');

		if ($route['method'] === 'POST') {
			pg_assert_true(!empty($route['dry_run']), $route['id'] . ' rehearses');
		}
	}

	pg_assert_same(array('workspace.agent_requests.list', 'workspace.agent_requests.claim', 'workspace.agent_requests.answer', 'workspace.agent_requests.fail',
		'workspace.agent_requests.progress', 'workspace.agent_requests.added', 'workspace.agent_requests.brief', 'workspace.agent_requests.records.search', 'workspace.agent_requests.records.get',
		'workspace.agent_requests.records.update', 'workspace.agent_requests.page', 'workspace.agent_wake.get', 'workspace.agent_wake.set', 'workspace.agent_feedback.get', 'workspace.agent_report.set'), array_keys($ids));

	$routes = array_column(ws_api_routes(), 'id');
	pg_assert_true(in_array('workspace.agent_requests.answer', $routes, true), 'merged into the module routes');
}

// A function's source without its comment lines.
function workspace_agent_queue_test_source($function)
{
	$reflection = new ReflectionFunction($function);
	$lines = file($reflection->getFileName());

	return preg_replace('~^\s*//.*$~m', '', implode('', array_slice($lines, $reflection->getStartLine() - 1, $reflection->getEndLine() - $reflection->getStartLine() + 1)));
}

function test_workspace_agent_queue_wiring()
{
	pg_assert_true(strpos(workspace_agent_queue_test_source('ws_message_ask_assistants'), 'ws_agent_after_send(') !== false, 'a message asks the registry agents');
	pg_assert_true(strpos(workspace_agent_queue_test_source('ws_api_assistants_carry_on'), "\$asked['models']") !== false, 'a model agent is carried on as Pinegrap AI is');
	pg_assert_true(strpos(workspace_agent_queue_test_source('ws_ai_kick'), 'ws_agent_knocks_retry(') !== false, 'failed knocks are tried again');

	$after = workspace_agent_queue_test_source('ws_agent_after_send');
	pg_assert_true(strpos($after, 'ws_agent_brake(') < strpos($after, 'INSERT INTO ws_ai_requests'), 'the brakes come before the request');

	$answer = workspace_agent_queue_test_source('ws_api_agent_request_answer');
	pg_assert_true(strpos($answer, 'api_dry_run_stop(') < strpos($answer, 'ws_message_send($'), 'the answer is rehearsed before it is written');
}

// An answer closes the request before it writes the reply, so a second
// answer (a retried call, a second run) or one after a person's Cancel, the
// day's expiry or a clear finds it closed and writes nothing.
function test_workspace_agent_answer_closes_before_writing()
{
	$answer = workspace_agent_queue_test_source('ws_api_agent_request_answer');
	$close = strpos($answer, 'db(ws_answer_close_sql(');
	$checked = ($close === false) ? false : strpos($answer, 'mysqli_affected_rows(db::$con) < 1', $close);
	$write = strpos($answer, 'ws_message_send($');

	pg_assert_true(($close !== false) && (strrpos(substr($answer, 0, (int) $close), 'api_dry_run_stop(') !== false), 'a dry run stops before the close');
	pg_assert_true(($checked !== false) && ($checked < $write), 'closed meanwhile, a close without text answers 409');
	pg_assert_contains("'closed'", (string) substr($answer, (int) $checked, 200));

	// With text, ws_message_send() closes it in the message's own
	// transaction (workspace_agent_answer_write_test.php).
	pg_assert_contains("array('closes' => array(", (string) substr($answer, (int) $write, 200));
	pg_assert_true(strpos($answer, 'ws_answer_lock(') < $write, 'under the lock its agents are woken under');
	pg_assert_contains('ws_api_agent_answer_closed(ws_api_agent_request_or_404(', (string) substr($answer, (int) $write), 'the call that lost is told whose answer stands');

	$send = workspace_agent_queue_test_source('ws_message_send');
	pg_assert_true(strpos($send, 'ws_message_send_check(') < strpos($send, 'ws_answer_write('), 'refused before anything is closed');
	pg_assert_true(strpos($send, 'ws_answer_write(') < strpos($send, 'ws_message_notify_mentions('), 'nobody is told before it stands');
}

// A fail closes the request before its reason is written under the asking
// message: a second fail, or one after an answer or a Cancel, writes no
// second line and answers 409 closed.
function test_workspace_agent_fail_closes_before_writing()
{
	$fail = workspace_agent_queue_test_source('ws_api_agent_request_fail');
	$close = strpos($fail, "UPDATE ws_ai_requests SET status = 'failed'");
	$write = strpos($fail, 'ws_message_send(');
	$checked = ($close === false) ? false : strpos($fail, 'mysqli_affected_rows(db::$con) < 1', $close);

	pg_assert_true(($close !== false) && ($write !== false) && ($close < $write), 'closed before the reason is written');
	pg_assert_true(strpos($fail, 'api_dry_run_stop(') < $close, 'a dry run stops before the close');
	pg_assert_true(($checked !== false) && ($checked < $write), 'a request closed meanwhile answers 409');
	pg_assert_contains("'closed'", (string) substr($fail, (int) $checked, 200));
	pg_assert_true(strpos($fail, "ws_task_delegation_told(\$row, 'failed')") > $checked, 'the task\'s asker is told once');
}

// A request the agent never took is cancelled after a day, and its message
// is stamped, so the line under it changes on the open screens as well.
function test_workspace_agent_queue_expire_redraws()
{
	$expire = workspace_agent_queue_test_source('ws_agent_queue_expire');

	pg_assert_contains('ws_agent_queue_expired_where($now)', $expire);
	pg_assert_contains('ws_message_touch(', $expire, 'the message is stamped');
	pg_assert_true(strpos($expire, "status = 'cancelled'") < strpos($expire, 'ws_message_touch('), 'after the cancel');

	// A flow's agent box waiting on the cancelled request goes on at once,
	// not at its hourly look.
	$cancel = substr($expire, strpos($expire, "status = 'cancelled'"), strpos($expire, 'ws_agent_queue_stalled_where($now)') - strpos($expire, "status = 'cancelled'"));
	pg_assert_contains('ws_step_agent_request_closed(', $cancel, 'the unclaimed cancel settles a waiting flow box');
}

function test_workspace_agent_queue_expire_closes_stalled()
{
	$expire = workspace_agent_queue_test_source('ws_agent_queue_expire');

	pg_assert_contains('ws_agent_queue_stalled_where($now)', $expire);
	pg_assert_contains('ws_agent_request_stalled($row, $now)', $expire, 'each row decided by its last note');
	pg_assert_contains("status = 'failed'", $expire);
	pg_assert_contains("status = 'running'", $expire, 'closed only while still running: a late answer or a Cancel wins');
	pg_assert_contains("The agent did not finish it within a day.", $expire);
	pg_assert_contains("'👀', false", $expire, 'the eye taken off');
	pg_assert_contains('ws_step_agent_request_closed(', $expire);
}

// The brief of a request is read only while the agent still reaches where it
// was asked: removed from the channel, it would read the channel's memory,
// decisions and the message as they are now through any old request id.
function test_workspace_agent_brief_reach_refused()
{
	$asked = array('channel_id' => 12, 'task_id' => 0, 'assist_job_id' => 0);

	pg_assert_false(ws_agent_brief_reach_refused($asked, 4, false, array(3, 4), ''), 'still allowed in the channel');
	pg_assert_true(ws_agent_brief_reach_refused($asked, 4, false, array(3), ''), 'removed from the channel');
	pg_assert_true(ws_agent_brief_reach_refused($asked, 4, false, array(), ''), 'the channel allows no agent any more');
	pg_assert_false(ws_agent_brief_reach_refused(array('channel_id' => 0, 'task_id' => 0, 'assist_job_id' => 0), 4, true, array(), ''), 'a wake made in no channel');
	pg_assert_false(ws_agent_brief_reach_refused($asked, 4, true, array(), ''), 'a wake lists the channels it reaches now');
	pg_assert_true(ws_agent_brief_reach_refused(array('channel_id' => 0, 'task_id' => 8, 'assist_job_id' => 0), 4, false, array(), 'may not be asked'), 'a task whose channel no longer allows it');
	pg_assert_false(ws_agent_brief_reach_refused(array('channel_id' => 0, 'task_id' => 8, 'assist_job_id' => 0), 4, false, array(), ''), 'a task it may still take');
	pg_assert_false(ws_agent_brief_reach_refused(array('channel_id' => 12, 'task_id' => 0, 'assist_job_id' => 5), 4, false, array(), ''), 'a flow job has its own hand-over check');

	$brief = workspace_agent_queue_test_source('ws_api_agent_request_brief');
	$check = strpos($brief, 'ws_api_agent_request_reach_stop(');
	$stop = workspace_agent_queue_test_source('ws_api_agent_request_reach_stop');

	pg_assert_true($check !== false, 'the route asks');
	pg_assert_true($check < strpos($brief, 'ws_agent_brief($agent'), 'before the brief is written');
	pg_assert_contains("api_fail(403, 'forbidden'", (string) substr($stop, (int) strpos($stop, 'ws_agent_brief_reach_refused('), 400));
}

// A task run's or a flow job's answer or fail that finds the request closed
// meanwhile (a retried call, a second run, a person's Stop) answers 409
// closed, as the channel answer does, never 200 for a close it did not make.
function test_workspace_agent_queue_task_and_job_race_answers_closed()
{
	$task = workspace_agent_queue_test_source('ws_api_agent_task_answer');
	$closed = strpos($task, 'if (!ws_task_delegation_answer(');

	pg_assert_true($closed !== false, 'the task answer checks the close');
	pg_assert_contains("api_fail(409, 'closed'", (string) substr($task, (int) $closed, 200));

	$job = workspace_agent_queue_test_source('ws_assist_agent_api_answer');
	$closed = strpos($job, 'if (!ws_assist_claude_answer(');

	pg_assert_true($closed !== false, 'the job answer checks the close');
	pg_assert_contains('ws_assist_answer_closed(', (string) substr($job, (int) $closed, 200));
	pg_assert_contains("api_fail(409, 'closed'", pg_test_function_text('includes/workspace/assist_finish.php', 'ws_assist_answer_closed'));
	pg_assert_contains('return true;', workspace_agent_queue_test_source('ws_assist_claude_answer'));

	$fail = workspace_agent_queue_test_source('ws_assist_agent_api_fail');
	$closed = strpos($fail, 'if (!ws_ai_finish_fail(');

	pg_assert_true($closed !== false, 'the job fail checks the close');
	pg_assert_contains("api_fail(409, 'closed'", (string) substr($fail, (int) $closed, 200));
	pg_assert_contains('return $closed;', workspace_agent_queue_test_source('ws_ai_finish_fail'));
}

// An agent taken out of the channel claims none of its old requests there:
// the claim would leave its eye and "is working on it" under the message.
function test_workspace_agent_queue_claim_needs_reach()
{
	$claim = workspace_agent_queue_test_source('ws_api_agent_request_claim');
	$check = strpos($claim, 'ws_api_agent_request_reach_stop(');

	pg_assert_true($check !== false, 'the claim asks');
	pg_assert_true($check < strpos($claim, 'api_dry_run_stop('), 'before a dry run stops');
	pg_assert_contains('ws_api_agent_request_reach_stop(', workspace_agent_queue_test_source('ws_api_agent_request_brief'), 'the brief asks the same');
	pg_assert_contains('ws_agent_brief_reach_refused(', workspace_agent_queue_test_source('ws_api_agent_request_reach_stop'));
}

// A voice request's brief gives its transcript as words in a block of its
// own; with none it says why and that the agent says it could not hear it;
// a written request gets no line.
function test_workspace_agent_brief_voice_lines()
{
	$name = 'voice-20261216-101500.weba';
	$heard = ws_voice_brief_lines($name, " let us work\n this plan out <@user:4> ", '');

	pg_assert_same(array(
		'The request was spoken: this is the site\'s written copy of it, a machine transcript (a word may have been misheard). Answer what it says.',
		pg_ai_data_block('voice transcript', 'let us work this plan out'),
	), $heard, 'a transcript, cleaned, in its own block');

	$unheard = ws_voice_brief_lines($name, '', 'off');

	pg_assert_same(1, count($unheard));
	pg_assert_contains('The request is a voice message the site has no written copy of: voice message transcripts are switched off on this site.', $unheard[0], 'why');
	pg_assert_contains('Say in your answer that you could not hear it and why; do not guess at what was said.', $unheard[0], 'what to answer');
	pg_assert_contains('no written copy of. Say in your answer that you could not hear it;', ws_voice_brief_lines($name, '', '')[0], 'no reason known: none named');

	pg_assert_same(array(), ws_voice_brief_lines('plan.pdf', 'any', ''), 'a written request with a file: no voice line');
	pg_assert_same(array(), ws_voice_brief_lines('', '', ''), 'a written request: no voice line');
	pg_assert_same(array(), ws_voice_message_brief_lines(array('id' => 5, 'file_id' => 0, 'file_name' => '', 'deleted_at' => 0, 'channel_id' => 1)), 'a message with no recording');

	$answered = ws_voice_brief_lines($name, 'which one?', '', 812);
	pg_assert_contains('The message the request answers (message 812) was spoken', $answered[0], 'the message it answers');
	pg_assert_contains('The message the request answers (message 812) is a voice message', ws_voice_brief_lines($name, '', 'pending', 812)[0]);
}

// The app agent's brief gives the voice lines under "The request:", even
// when the body is empty, and those of the message the request answers.
function test_workspace_agent_brief_voice_wiring()
{
	$brief = workspace_agent_queue_test_source('ws_agent_brief');

	pg_assert_contains('ws_voice_message_brief_lines($asking)', $brief, 'the request');
	pg_assert_contains("ws_voice_message_brief_lines(\$answered, (int) \$answered['id'])", $brief, 'the message it answers');
	pg_assert_contains("if ((trim(\$request) !== '') || !empty(\$voice_lines) || \$forward_lines)", $brief, 'a recording or a forward without words still gets the request heading');
	pg_assert_true(strpos($brief, '$voice_lines') < strpos($brief, 'ws_file_group_brief_lines('), 'the words before the files');
}
