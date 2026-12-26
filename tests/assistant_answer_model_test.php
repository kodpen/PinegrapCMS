<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what still differs when a model assistant answers: the model an
 * answer names (includes/workspace/assistant_answer_model.php), what the
 * model is told of itself, "Think deeply" by the provider's own setting
 * (includes/workspace/model_agents.php), the permission that stays with the
 * assistant that asked (includes/fn/assistant_permission.php,
 * includes/workspace/assistant_permission_card.php) and the run's lock after
 * a lost connection (includes/workspace/run_lock.php). What needs a database
 * runs against SQLite in a PHP of its own.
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
require_once(__DIR__ . '/helpers/php_run.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/model_agents.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_answer_model.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_own_plans.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_feedback.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/api_gate.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_permission_needs.php');

/**
 * Runs $scenario with SQLite for the database.
 *
 * @param string $scenario echoes one JSON value
 * @return array|null null without SQLite
 */
function assistant_answer_model_run($scenario, $home = '')
{
	if (!class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
		return null;
	}

	$world = <<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$sql = array();
$files = array();
$writes = 0;
function e($value) { return str_replace("'", "''", (string) $value); }
function db_items($query) { $GLOBALS['sql'][] = $query; return $GLOBALS['pdo']->query($query)->fetchAll(PDO::FETCH_ASSOC); }
function db_item($query) { $rows = db_items($query); return $rows ? $rows[0] : null; }
// The part of a file of the product: its named functions alone.
function take($file, $names) { global $pg_dir; $source = file_get_contents($pg_dir . $file); foreach ($names as $name) { preg_match('/^function ' . $name . '\(.*?^\}/ms', $source, $match); eval($match[0]); } }
function ws_talk_work_file($id) { return $GLOBALS['files'][$id] ?? array(); }
function ws_talk_work_file_change($id, $change) { $new = $change(ws_talk_work_file($id)); if ($new !== null) { $GLOBALS['files'][$id] = $new; $GLOBALS['writes']++; } }
PHP;
	if ($home !== '') {
		$world = str_replace("'PG_FUNCTIONS_DIR', \$pg_dir", "'PG_FUNCTIONS_DIR', " . var_export($home, true), $world);
	}

	$result = pg_test_php_run($world . "\n" . $scenario);

	if (is_array($result) && isset($result['error']) && is_string($result['error']) && (count($result) === 1)) {
		pg_assert_same('', $result['error'], 'the scenario ran');
	}

	return $result;
}

/* ---------------------------------------------------------------------------
   The model an answer names
   ------------------------------------------------------------------------ */

function test_assistant_answer_model_is_the_one_asked_then()
{
	$run = assistant_answer_model_run(<<<'PHP'
take('/includes/workspace/assistant_answer_model.php', array('ws_answer_model_clean', 'ws_answer_model_keep', 'ws_answer_model_of', 'ws_answer_models_map'));
$pdo->exec("CREATE TABLE ws_ai_requests (id INT, reply_message_id INT, agent TEXT);
INSERT INTO ws_ai_requests VALUES (1, 101, 'model:3'), (2, 102, 'model:3'), (3, 103, 'ai'), (4, 104, 'model:4');");
$agent = array('id' => 3, 'model' => 'first-model');
ws_answer_model_keep(1, $agent); ws_answer_model_keep(1, $agent);
$out = array('writes' => $writes);
$agent['model'] = 'second-model';
ws_answer_model_keep(2, $agent);
ws_answer_model_keep(0, $agent); ws_answer_model_keep(4, array('id' => 4, 'model' => ''));
$files[3] = array('model' => 'never read');
$sql = array();
$out['map'] = ws_answer_models_map(array(101, '102', 103, 104, 0, 101));
$out['queries'] = count($sql);
$out['none'] = ws_answer_models_map(array());
$out['queries_none'] = count($sql);
echo json_encode($out);
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same(1, $run['writes'], 'the file is written once, not at every step');
	pg_assert_same(array(101 => 'first-model', 102 => 'second-model'), $run['map'], 'each names the model asked then; Pinegrap AI\'s and one from before name none');
	pg_assert_same(1, $run['queries'], 'one query for a page of lines');
	pg_assert_same(array(), $run['none']);
	pg_assert_same(1, $run['queries_none'], 'none for a list with no answers');
}

function test_assistant_answer_model_is_plain_words()
{
	pg_assert_same('a b', ws_answer_model_clean(" a\nb\x00 "));
	pg_assert_same('', ws_answer_model_clean(array('x')));
	pg_assert_same(100, mb_strlen(ws_answer_model_clean(str_repeat('m', 300))));
}

function test_assistant_answer_model_is_kept_and_drawn()
{
	pg_assert_contains("ws_answer_model_keep((int) \$row['id'], \$agent);", pg_test_function_source('ws_model_agent_steps'), 'kept while the request is asked');
	pg_assert_contains("(\$models[\$id] ?? '')", pg_test_function_source('ws_guest_messages') ?: pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/guests.php'), 'a guest reads the model asked then');
	pg_assert_contains("'model'       => \$deleted ? ''", pg_test_function_source('ws_message_payload'), 'a deleted answer names none');

	$script = pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_assistant_talk.js');
	pg_assert_contains('assistant.name + " · " + item.model', $script, 'beside the assistant\'s name');
	pg_assert_contains('assistant.think_tip || words.think_tip', $script);
	pg_assert_contains("el('span', 'ws-msg-model', message.model)", pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace.js'));
}

/* ---------------------------------------------------------------------------
   "Think deeply"
   ------------------------------------------------------------------------ */

function test_assistant_answer_think_is_the_providers_own_setting()
{
	$body = array('messages' => array(array('role' => 'user', 'content' => 'Hi')), 'max_tokens' => 1000, 'reasoning_effort' => 'high');

	foreach (ws_model_providers() as $id => $provider) {
		$fields = ws_model_marks($id)['think'];
		$plain = ws_model_payload($id, 'any-model', $body);
		$deep = ws_model_payload($id, 'any-model', $body, true);

		pg_assert_same($provider['think'] ?? array(), $fields, $id);

		foreach ($fields as $field => $value) {
			pg_assert_false(isset($plain[$field]), $id . ': an ordinary question names no setting');
			pg_assert_same($value, $deep[$field], $id . ': the setting as its page writes it');
		}

		if (!$fields) {
			pg_assert_same($plain, $deep, $id . ': no setting named, nothing guessed');
		} else {
			pg_assert_same(1000 + WS_MODEL_THINK_ROOM, $deep['max_tokens'] ?? $deep['max_completion_tokens'] ?? $deep['max_output_tokens'], $id . ': room for the thought beside the answer');
		}
	}

	pg_assert_same(ws_model_payload('custom', 'deepseek-reasoner', $body), ws_model_payload('custom', 'deepseek-reasoner', $body, true), 'nothing is read off a model\'s name');
}

// A refused setting: asked once without it, and the answer does not say it
// was thought through deeply.
function test_assistant_answer_think_refused_is_asked_without_it()
{
	$run = assistant_answer_model_run(<<<'PHP'
function lang($text) { return $text; }
$calls = array(); $dropped = array(); $on = true;
function ws_ai_thinking($set = null) { if ($set !== null) { $GLOBALS['on'] = $set; } return $GLOBALS['on']; }
function ws_ai_usage_request() { return 12; }
function ws_talk_think_drop($id) { $GLOBALS['dropped'][] = $id; }
function ws_model_marks($id) { return array('think' => ($id === 'none') ? array() : array('deep' => true)); }
function ws_model_headers($p, $k) { return array(); }
function ws_model_agent_key($a) { return ''; }
function ws_model_own_payload($payload, $name) { return $payload; }
function ws_model_sampling_refused($out) { return false; }
function ws_model_api($id) { return 'chat'; }
function ws_model_http_once($agent, $method, $path, $payload, $options, $think = false) { $GLOBALS['calls'][] = $think; return array('http' => array_shift($GLOBALS['answers'])); }
take('/includes/workspace/model_agents.php', array('ws_model_http'));
$out = array();
foreach (array('taken' => array('some', array(200)), 'refused' => array('some', array(400, 200)), 'both' => array('some', array(400, 400)), 'unnamed' => array('none', array(200))) as $name => $case) {
	$calls = array(); $dropped = array(); $on = true; $answers = $case[1];
	$http = ws_model_http(array('provider' => $case[0], 'name' => 'Zed'), 'POST', '/chat/completions', array());
	$out[$name] = array($http['http'], $calls, $dropped, $on);
}
echo json_encode($out);
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same(array(200, array(true), array(), true), $run['taken']);
	pg_assert_same(array(200, array(true, false), array(12), false), $run['refused'], 'asked again without it, the mark taken off');
	pg_assert_same(array(400, array(true, false), array(), true), $run['both'], 'refused for another reason: the mark stays');
	pg_assert_same(array(200, array(false), array(), true), $run['unnamed']);
}

function test_assistant_answer_think_goes_back_with_the_calls()
{
	ws_model_running(null);
	pg_assert_same(array(), ws_model_echo('message', array('reasoning_content' => 'x')), 'nothing for Pinegrap AI');

	foreach (ws_model_providers() as $id => $provider) {
		ws_model_running(array('id' => 3, 'provider' => $id));

		foreach (ws_model_marks($id)['echo'] as $part => $field) {
			$expected = ($field === '') ? array() : array($field => 'kept');
			pg_assert_same($expected, ws_model_echo($part, array('content' => 'a', ($field === '' ? 'other' : $field) => 'kept')), $id . ' ' . $part);
		}
	}

	ws_model_running(null);
}

function test_assistant_answer_content_in_pieces_is_read()
{
	$pieces = array('choices' => array(array('message' => array('content' => array(
		array('type' => 'thinking', 'thinking' => array(array('type' => 'text', 'text' => 'secret'))),
		array('type' => 'text', 'text' => 'Hello'),
		array('type' => 'text', 'text' => ' there'),
	)))));

	pg_assert_same('Hello there', ws_model_chat_answer($pieces)['choices'][0]['message']['content'], 'the answer without the thought');
	pg_assert_same(null, ws_model_chat_answer(null));
	pg_assert_same(array('choices' => array(array('message' => array('content' => 'x')))), ws_model_chat_answer(array('choices' => array(array('message' => array('content' => 'x'))))));
}

/* ---------------------------------------------------------------------------
   What the model is told of itself
   ------------------------------------------------------------------------ */

// Every tool's words and every refusal that speaks of the answering one.
function test_assistant_answer_own_words()
{
	$told = ws_model_own_words('Pinegrap AI\'s application lacks the permission "Read orders"', 'Zed');
	pg_assert_same('Your application lacks the permission "Read orders"', $told);
	pg_assert_same('Pinegrap AI writes a flow\'s boxes', ws_model_own_words('Pinegrap AI writes a flow\'s boxes', 'Zed'), 'what only Pinegrap AI does stays its own');
	pg_assert_contains('the site writes the text', ws_model_own_words('generate (instruction: Pinegrap AI writes the text of field)', 'Zed'));
	pg_assert_same(array('n' => 3, 't' => array('Site Settings > Assistants and agents > Zed')), ws_model_own_words(array('n' => 3, 't' => array('Site Settings > Assistants and agents > Pinegrap AI')), 'Zed'));

	$payload = ws_model_own_payload(array(
		'messages' => array(
			array('role' => 'system', 'content' => 'You act within Pinegrap AI\'s permissions.'),
			array('role' => 'user', 'content' => 'What is within Pinegrap AI\'s permissions?'),
		),
		'tools' => array(array('function' => array('description' => 'Runs within Pinegrap AI\'s permissions.'))),
	), 'Zed');

	pg_assert_same('You act within your permissions.', $payload['messages'][0]['content']);
	pg_assert_same('What is within Pinegrap AI\'s permissions?', $payload['messages'][1]['content'], 'what a person wrote stays as written');
	pg_assert_same('Runs within your permissions.', $payload['tools'][0]['function']['description']);
}

// The lines the answer's place writes to people name the one that answered.
function test_assistant_answer_places_name_the_assistant()
{
	ws_model_running(array('id' => 3, 'name' => 'Zed', 'handle' => 'zed', 'provider' => 'custom'));

	foreach (array('note', 'task', 'studio') as $where) {
		$line = ws_ai_log_answered_at($where, 'T-4');
		pg_assert_contains('Zed', $line, $where);
		pg_assert_true(strpos($line, 'Pinegrap AI') === false, $where . ' names no other assistant');
	}

	pg_assert_contains('Zed', ws_ai_loop_sentence('task_channel'));
	pg_assert_same('Done.', ws_ai_clean('@zed, Done.'), 'its own handle at the start is dropped');
	pg_assert_same('@zed-two Done.', ws_ai_clean('@zed-two Done.'), 'another\'s is not');

	// What it is not given is not named to it.
	$plans = ws_ai_own_plans_rule();
	$report = ws_ai_feedback_rules(true)[0];
	pg_assert_true(strpos($plans . $report, 'Pinegrap AI') === false);
	pg_assert_true((strpos($plans, 'own_plan') === false) && (strpos($report, 'draft_feedback') === false), 'no tool it lacks');
	pg_assert_contains('My calendar', $plans);
	pg_assert_contains('Help & Support > Feedback', $report);
	pg_assert_same(array(), ws_ai_feedback_rules(false));

	ws_model_running(null);
	pg_assert_contains('own_plan', ws_ai_own_plans_rule());
	pg_assert_contains('draft_feedback', ws_ai_feedback_rules(true)[0]);
	pg_assert_contains('Pinegrap AI', ws_ai_log_answered_at('studio'));
	pg_assert_contains('Pinegrap AI', ws_ai_loop_sentence('task_channel'));
}

/* ---------------------------------------------------------------------------
   The permission stays with the one that asked
   ------------------------------------------------------------------------ */

// Every ordered pair: each assistant's tag finds its own application, and
// none of the others', whichever assistant runs meanwhile.
function test_assistant_answer_permission_each_pair()
{
	$run = assistant_answer_model_run(<<<'PHP'
define('WORKSPACE_ENABLED', false);
$pdo->exec("CREATE TABLE ws_agents (id INT, app_id INT, name TEXT, kind TEXT, status TEXT);
INSERT INTO ws_agents VALUES (3, 13, 'Zed', 'model', 'active'), (4, 14, 'Anna', 'model', 'active'), (6, 0, 'Bare', 'model', 'active'), (8, 18, 'Outside', 'app', 'active');");
$running = null; $ready = array('ai' => true, 'claude' => true);
function pg_assistant_permission_load() {}
function ws_agents_ready() { return true; }
function ws_model_agent_row($id) { return db_item("SELECT * FROM ws_agents WHERE id = " . (int) $id . " AND kind = 'model'"); }
function ws_model_agent_missing($agent) { return ($agent['status'] === 'active') ? '' : 'off'; }
function ws_model_running() { return $GLOBALS['running']; }
function ws_model_run_as($agent, $work) { $was = $GLOBALS['running']; $GLOBALS['running'] = $agent; try { return $work(); } finally { $GLOBALS['running'] = $was; } }
function ws_claude_app($id = 0) { return array('id' => $id ? $id : 12); }
function ws_ai_app() { return array('id' => $GLOBALS['running'] ? (int) $GLOBALS['running']['app_id'] : 11); }
function ws_ai_ready() { return $GLOBALS['ready']['ai']; }
function ws_claude_ready() { return $GLOBALS['ready']['claude']; }
function ws_ai_channel_allowed($channel) { return in_array('ai', $channel['open'], true); }
function ws_claude_channel_allowed($channel) { return in_array('claude', $channel['open'], true); }
function ws_model_channel_allowed($agent, $channel) { return in_array('model:' . $agent['id'], $channel['open'], true); }
$source = str_replace("require_once(PG_FUNCTIONS_DIR . '/includes/workspace/model_agents.php');", '', file_get_contents($pg_dir . '/includes/fn/assistant_permission.php'));
foreach (array('pg_assistant_permission_model', 'pg_assistant_permission_app') as $name) { preg_match('/^function ' . $name . '\(.*?^\}/ms', $source, $match); eval($match[0]); }
take('/includes/workspace/assistant_permission_card.php', array('ws_ai_permission_agent_ready', 'ws_ai_permission_agent_allowed', 'ws_ai_permission_press_refusal', 'ws_ai_permission_state'));
$tags = array('ai', 'claude', 'model:3', 'model:4');
$out = array('apps' => array(), 'open' => array());
foreach ($tags as $asked) {
	foreach (array(null, 3, 4) as $id) {
		$running = $id ? ws_model_agent_row($id) : null;
		$out['apps'][$asked][] = pg_assistant_permission_app($asked)['id'];
	}
	$running = null;
	foreach ($tags as $other) { $out['open'][$asked][$other] = ws_ai_permission_agent_allowed($asked, array('open' => array($other))); }
}
$out['nobody'] = array();
foreach (array('model:6', 'model:8', 'model:99', 'model:3x', 'agent:3', 'mcp:3', '', 'model:') as $tag) { $out['nobody'][$tag] = pg_assistant_permission_app($tag); }
// The one that asked is off while the others are on, and the other way round.
$ready = array('ai' => false, 'claude' => true);
$out['ai_off'] = array_map('ws_ai_permission_agent_ready', $tags);
$ready = array('ai' => true, 'claude' => true);
$pdo->exec("UPDATE ws_agents SET status = 'paused' WHERE id = 3");
$out['model_off'] = array_map('ws_ai_permission_agent_ready', $tags);
$out['unknown'] = array(ws_ai_permission_agent_ready('agent:3'), ws_ai_permission_agent_ready('model:99'), ws_ai_permission_agent_allowed('agent:3', array('open' => array('agent:3'))));
echo json_encode($out);
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same(array('ai' => array(11, 11, 11), 'claude' => array(12, 12, 12), 'model:3' => array(13, 13, 13), 'model:4' => array(14, 14, 14)), $run['apps'], 'each its own application, whoever runs');

	foreach ($run['open'] as $asked => $by) {
		foreach ($by as $other => $allowed) {
			pg_assert_same($asked === $other, $allowed, $asked . ' in a channel open to ' . $other);
		}
	}

	foreach ($run['nobody'] as $tag => $app) {
		pg_assert_same(null, $app, 'no application for "' . $tag . '"');
	}

	pg_assert_same(array(false, true, true, true), $run['ai_off'], 'Pinegrap AI off: nobody answers for it');
	pg_assert_same(array(true, true, false, true), $run['model_off'], 'a paused one is not replaced');
	pg_assert_same(array(false, false, false), $run['unknown']);
}

// The stop is kept with the tag of the one asked, and a card kept for one
// application is refused for another's.
function test_assistant_answer_permission_card_of_its_own()
{
	$kept = ws_ai_permission_merge(null, array('orders:read'), 13, 'model:3', 1766000000);
	pg_assert_same(array('model:3', 13), array($kept['by'], $kept['app_id']));
	pg_assert_same('message', ws_ai_permission_origin(array('agent' => 'model:3', 'message_id' => 9, 'channel_id' => 4)));
	pg_assert_same('', ws_ai_permission_origin(array('agent' => 'model:', 'message_id' => 9, 'channel_id' => 4)));

	$row = array('id' => 1, 'agent' => 'model:3', 'status' => 'answered');

	foreach (array(11, 12, 14) as $other) {
		pg_assert_same('Another application is chosen for this assistant now.', ws_ai_permission_press_refusal($row, $kept, array('id' => $other, 'status' => 'active', 'scopes' => array('orders:read')), ''));
	}

	pg_assert_contains('Zed', ws_ai_permission_question('model:3', 'Zed'));
	pg_assert_true(strpos(ws_ai_permission_question('model:3', ''), 'Pinegrap AI') === false, 'a removed one is not called by another name');
	pg_assert_contains('Claude', ws_ai_permission_question('claude', ''));
	pg_assert_contains('Pinegrap AI', ws_ai_permission_question('ai', ''));
}

/* ---------------------------------------------------------------------------
   The run's lock after a lost connection
   ------------------------------------------------------------------------ */

function test_assistant_answer_run_lock_after_a_lost_connection()
{
	$home = sys_get_temp_dir() . '/pg_run_lock_' . getmypid();
	$run = assistant_answer_model_run(<<<'PHP'
// Another process's try of the lock's file.
function other_takes() {
	$file = fopen(glob(PG_FUNCTIONS_DIR . '/data/assistant_talk/pg_ws_model_run_3_*.lock')[0], 'c');
	$took = flock($file, LOCK_EX | LOCK_NB);
	fclose($file);
	return $took;
}
// One MySQL server's locks: name => connection.
$locks = array(); $me = 1; $steps = 4;
function db_value($query) {
	if (strpos($query, 'DATABASE()')) { return 'site'; }
	preg_match("/'([^']+)'/", $query, $m);
	if (strpos($query, 'IS_USED_LOCK')) { return isset($GLOBALS['locks'][$m[1]]) ? (int) ($GLOBALS['locks'][$m[1]] === $GLOBALS['me']) : null; }
	if (strpos($query, 'GET_LOCK')) { if (isset($GLOBALS['locks'][$m[1]]) && ($GLOBALS['locks'][$m[1]] !== $GLOBALS['me'])) { return 0; } $GLOBALS['locks'][$m[1]] = $GLOBALS['me']; return 1; }
	if (strpos($query, 'RELEASE_LOCK')) { unset($GLOBALS['locks'][$m[1]]); return 1; }
	return $GLOBALS['steps'];
}
require $pg_dir . '/includes/workspace/run_lock.php';
$row = array('id' => 7, 'ai_steps' => 4);
$out = array('no_lock' => ws_run_lock_kept($row));
$out['took'] = ws_run_lock_take('model:3');
$out['held'] = ws_run_lock_kept($row);
// The connection went; the server let the lock go; a new one is up.
$locks = array(); $me = 2;
$out['other_while_gone'] = other_takes();
$out['again'] = ws_run_lock_kept($row);
$out['holds'] = array_values($locks);
$steps = 5;
$out['another_came_and_went'] = ws_run_lock_kept($row);
ws_run_lock_leave('model:3');
$out['other_after'] = other_takes();
$file = fopen(glob(PG_FUNCTIONS_DIR . '/data/assistant_talk/pg_ws_model_run_3_*.lock')[0], 'c');
flock($file, LOCK_EX);
$out['while_other_holds'] = array(ws_run_lock_take('model:3'), $locks);
fclose($file);
$steps = 4; $me = 1; ws_run_lock_take('model:3');
$locks = array_fill_keys(array_keys($locks), 9); $me = 2;
$out['another_holds'] = ws_run_lock_kept($row);
$out['taken_by_another'] = ws_run_lock_take('model:3');
$out['others_free'] = array(ws_run_lock_take('model:4'), ws_run_lock_take('ai'));
echo json_encode($out);
PHP
	, $home);

	foreach ((array) glob($home . '/data/assistant_talk/*.lock') as $file) {
		unlink($file);
	}

	foreach (array('/data/assistant_talk', '/data', '') as $part) {
		if (is_dir($home . $part)) {
			rmdir($home . $part);
		}
	}

	if ($run === null) {
		return;
	}

	pg_assert_same(true, $run['no_lock'], 'a process that runs nobody asks nothing');
	pg_assert_same(true, $run['took']);
	pg_assert_same(true, $run['held']);
	pg_assert_same(true, $run['again'], 'free and the request untouched: the answer is saved');
	pg_assert_same(array(2), $run['holds'], 'by the new connection');
	pg_assert_same(false, $run['other_while_gone'], 'the model still thinks and the connection is gone: no other run asks it again');
	pg_assert_same(true, $run['other_after']);
	pg_assert_same(array(false, array()), $run['while_other_holds'], 'and the database\'s lock is not touched meanwhile');
	pg_assert_same(false, $run['another_came_and_went'], 'the request went on elsewhere: not written twice');
	pg_assert_same(false, $run['another_holds']);
	pg_assert_same(false, $run['taken_by_another']);
	pg_assert_same(array(true, true), $run['others_free'], 'one assistant\'s lock is no other\'s');
}
