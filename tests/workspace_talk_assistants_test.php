<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the one list of a talk's assistants (ws_talk_assistants(),
 * includes/workspace/access.php) with model assistants in it: who is listed,
 * what the list costs, who reads and writes a model assistant's talk, what
 * closes it, and where the list is read. The gates run against SQLite in a
 * PHP of their own; whether a test holds is answered by that PHP alone.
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

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

if (!defined('PG_INIT_LOADED')) {
	define('PG_INIT_LOADED', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/digest.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/assistant_panel.php');

/**
 * Runs $scenario on a site of three people and four model assistants: 3 and
 * 4 of one provider and active, 5 switched off, 6 without its application.
 * $GLOBALS['passed'] holds the ones whose test holds: 3, 4, 5 and 6.
 *
 * @param string $scenario echoes one JSON value
 * @return array|null null without SQLite
 */
function workspace_talk_assistants_run($scenario)
{
	if (!class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
		return null;
	}

	$world = <<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
define('PATH', '/');
define('SOFTWARE_DIRECTORY', 'pinegrap');
define('WS_AI_PER_PERSON', 3);
define('WS_CLAUDE_PER_PERSON', 3);
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$passed = array('model:3', 'model:4', 'model:5', 'model:6');
$asked = array();
$sql = array();
$system = array();
$affected = 0;
$app = null;
class db { public static $con = null; }
function ws_model_test_passed($assistant, $part = '') { $GLOBALS['asked'][] = $assistant; return ($assistant === '') ? (count($GLOBALS['passed']) > 0) : in_array($assistant, $GLOBALS['passed'], true); }
function e($value) { return str_replace("'", "''", (string) $value); }
function h($value) { return htmlspecialchars((string) $value); }
function lang($text) { if (!is_array($text)) { return $text; } $out = $text['string']; foreach ((array) $text['vars'] as $i => $v) { $out = str_replace('{var:' . ($i + 1) . '}', $v, $out); } return $out; }
function db($query) { $GLOBALS['sql'][] = $query; $r = $GLOBALS['pdo']->query(str_replace('INSERT IGNORE', 'INSERT OR IGNORE', $query)); $GLOBALS['affected'] = $r->rowCount(); return $r; }
function db_items($query) { return db($query)->fetchAll(PDO::FETCH_ASSOC); }
function db_item($query) { $rows = db_items($query); return $rows ? $rows[0] : null; }
function db_values($query) { return db($query)->fetchAll(PDO::FETCH_COLUMN); }
function db_value($query) { $rows = db_values($query); return $rows ? $rows[0] : null; }
function pg_schema_has($table, $column = '') { return true; }
function pg_schema_column_type($table, $column) { return "enum('assistant')"; }
function api_current_app() { return $GLOBALS['app']; }
function pg_ai_prompt_version_insert() { return array('', ''); }
function ws_message_system($channel, $line) { $GLOBALS['system'][] = $line; }
function ws_message_touch($id) {}
function ws_model_agent_row($id) { return db_item("SELECT * FROM ws_agents WHERE id = " . (int) $id . " AND kind = 'model'"); }
function ws_model_agent_missing($agent) { return ''; }
function ws_agent_face($agent) { return array('avatar' => '/mark.svg', 'avatar_kind' => 'mark'); }
function ws_assistant_face($key) { return array('avatar' => '/mark.svg', 'avatar_kind' => 'mark'); }
function ws_model_agent_lack($agent) { return ''; }
$pdo->exec("CREATE TABLE user (user_id INT, user_role INT, manage_workspace INT, user_disabled_at INT DEFAULT 0, use_assistants INT DEFAULT 1);
INSERT INTO user (user_id, user_role, manage_workspace) VALUES (1, 3, 1), (2, 3, 1), (9, 0, 1);
CREATE TABLE config (ws_ai_enabled INT, ws_claude_enabled INT);
INSERT INTO config VALUES (1, 0);
CREATE TABLE ws_agents (id INT, handle TEXT, name TEXT, avatar TEXT DEFAULT '', kind TEXT DEFAULT 'model', status TEXT DEFAULT 'active', app_id INT, provider TEXT DEFAULT 'custom');
INSERT INTO ws_agents (id, handle, name, status, app_id) VALUES (3, 'zed', 'Zed', 'active', 13), (4, 'anna', 'Anna', 'active', 14), (5, 'off', 'Off', 'paused', 15), (6, 'bare', 'Bare', 'active', 0);
CREATE TABLE ws_channels (id INTEGER PRIMARY KEY, name TEXT, kind TEXT, topic TEXT, owner_user_id INT, contact_id INT, department_id INT, created_by INT, created_at INT, last_message_at INT, last_message_id INT DEFAULT 0, assistant TEXT, archived_at INT DEFAULT 0);
CREATE TABLE ws_channel_members (channel_id INT, user_id INT, role TEXT, last_read_id INT, notify TEXT, joined_at INT);
CREATE TABLE ws_ai_requests (id INTEGER PRIMARY KEY, channel_id INT, message_id INT, requested_by INT, status TEXT, agent TEXT, created_at INT);");
foreach (array('access.php', 'assistant_talk.php', 'assistant_talk_ask.php', 'agent_shown.php', 'assistant_talk_side.php') as $file) {
	eval('?>' . str_replace(array("require_once(PG_FUNCTIONS_DIR . '/includes/workspace/agent_faces.php');", '$ready = ws_ready()', 'mysqli_insert_id(db::$con)', 'mysqli_affected_rows(db::$con)'), array('', '$ready = true', '$GLOBALS[\'pdo\']->lastInsertId()', '$GLOBALS[\'affected\']'), file_get_contents($pg_dir . '/includes/workspace/' . $file)));
}
preg_match('/^function ws_model_channel_allowed\(.*?^\}/ms', file_get_contents($pg_dir . '/includes/workspace/model_agents.php'), $match);
eval($match[0]);
function person($id, $role = 3) { return array('id' => $id, 'role' => $role, 'member' => true); }
function talk($id) { return db_item("SELECT * FROM ws_channels WHERE id = " . (int) $id); }
// What a request asks once more at its next step, or the next page.
function again() { $GLOBALS['ws_person_asks'] = ($GLOBALS['ws_person_asks'] ?? 0) + 1; foreach (array(1, 2, 9) as $id) { ws_person_ask_again($id); } }
function gates($viewer, $id) { again(); return array(ws_can_read_channel($viewer, talk($id)), ws_can_post_channel($viewer, talk($id)), ws_talk_closed_reason(talk($id)['assistant'])); }
PHP;

	$result = pg_test_php_run($world . "\n" . $scenario);

	if (is_array($result) && isset($result['error']) && is_string($result['error']) && (count($result) === 1)) {
		pg_assert_same('', $result['error'], 'the scenario ran');
	}

	return $result;
}

function test_workspace_talk_assistants_tags()
{
	pg_assert_same(3, ws_talk_model_id('model:3'));

	foreach (array('', 'ai', 'model', 'model:', 'model:0', 'model:03', 'model:3 ', "model:3\n", 'model:-3', 'model:3x', 'agent:3', 'MODEL:3', 'model:12345678901') as $tag) {
		pg_assert_same(0, ws_talk_model_id($tag), json_encode($tag));
	}

	pg_assert_true(ws_talk_assistant_known('model:3'), 'a talk may carry it');
	pg_assert_false(ws_talk_assistant_known("model:3' OR 1"), 'and nothing longer');
	pg_assert_true(strlen('model:4294967295') <= 16, 'the longest tag fits ws_channels.assistant and ws_ai_requests.agent');
}

// Nothing passes a test yet, so no model assistant is offered anywhere.
function test_workspace_talk_assistants_none_passed()
{
	pg_assert_same(array('ai', 'claude'), ws_talk_assistants());
	pg_assert_same(array(), ws_talk_model_rows());

	$run = workspace_talk_assistants_run(<<<'PHP'
$passed = array();
$list = ws_talk_assistants();
ws_talk_assistant_on('model:3');
echo json_encode(array($list, count($sql), $asked, ws_talk_open(person(1), 'model:3')['ok']));
PHP
	);

	if ($run !== null) {
		pg_assert_same(array(array('ai', 'claude'), 0, array(''), false), $run, 'no query, one question, no talk opened');
	}
}

function test_workspace_talk_assistants_listed()
{
	$run = workspace_talk_assistants_run(<<<'PHP'
$out = array('list' => ws_talk_assistants());
ws_talk_assistants(); ws_talk_assistant_on('model:3'); ws_talk_assistant_name('model:4');
$out['queries'] = count($sql);
$out['names'] = array(ws_talk_assistant_name('model:3'), ws_talk_assistant_name('model:5'), ws_talk_assistant_name('model:77'));
$passed = array('model:4');
$out['kept'] = ws_talk_assistants();
again();
$out['anew'] = ws_talk_assistants();
echo json_encode($out);
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same(array('ai', 'claude', 'model:4', 'model:3'), $run['list'], 'the two, then the active ones with an application by handle');
	pg_assert_same(1, $run['queries'], 'one query, however often it is asked');
	pg_assert_same(array('Zed', 'Off', 'Removed assistant'), $run['names'], 'each by its own name, a removed one said so');
	pg_assert_same($run['list'], $run['kept'], 'kept for the request');
	pg_assert_same(array('ai', 'claude', 'model:4'), $run['anew'], 'and read anew when rights are asked again');
}

// Two of one provider have two talks; a talk is its person's alone, an
// Administrator's and an application's eyes included.
function test_workspace_talk_assistants_talk_of_its_person()
{
	$run = workspace_talk_assistants_run(<<<'PHP'
$me = person(1);
$a = ws_talk_open($me, 'model:3'); $b = ws_talk_open($me, 'model:4'); $again = ws_talk_open($me, 'model:3'); $other = ws_talk_open(person(2), 'model:3');
$out = array('ids' => array($a['channel_id'], $b['channel_id'], $again['channel_id'], $other['channel_id']), 'tag' => talk($a['channel_id'])['assistant']);
$out['mine'] = gates($me, $a['channel_id']);
$out['colleague'] = gates(person(2), $a['channel_id']);
$out['admin'] = gates(person(9, 0), $a['channel_id']);
$pdo->exec("INSERT INTO ws_channel_members VALUES (1, 2, 'member', 0, 'all', 0)");
$out['put in'] = gates(person(2), $a['channel_id']);
$out['off team'] = gates(array('member' => false) + $me, $a['channel_id']);
$app = array('id' => 13);
$out['its app'] = gates($me, $a['channel_id']);
$app = null;
// Its own assistant without a channel row, and never another.
again();
$out['asks'] = array(ws_model_channel_allowed(ws_model_agent_row(3), talk($a['channel_id'])), ws_model_channel_allowed(ws_model_agent_row(4), talk($a['channel_id'])));
echo json_encode($out);
PHP
	);

	if ($run === null) {
		return;
	}

	$none = array(false, false, '');
	pg_assert_same(array(1, 2, 1, 3), $run['ids'], 'one talk for each assistant and person');
	pg_assert_same('model:3', $run['tag']);
	pg_assert_same(array(true, true, ''), $run['mine'], 'its person reads and writes');

	foreach (array('colleague', 'admin', 'put in', 'off team', 'its app') as $who) {
		pg_assert_same($none, $run[$who], $who . ' neither reads nor writes');
	}

	pg_assert_same(array(true, false), $run['asks'], 'the talk asks its own assistant alone');
}

// "May use assistants", the switch, the application, the test: each asked
// anew, and what closes the talk leaves it to read.
function test_workspace_talk_assistants_what_closes_a_talk()
{
	$run = workspace_talk_assistants_run(<<<'PHP'
$me = person(1);
$id = ws_talk_open($me, 'model:3')['channel_id'];
$pdo->exec("UPDATE ws_channels SET last_message_id = 50 WHERE id = $id");
$out = array();
$try = function ($name) use (&$out, $me, $id) {
	$out[$name] = gates($me, $id);
	$GLOBALS['system'] = array();
	$agent = ws_model_agent_row(3);
	$out[$name][] = $agent ? ws_model_channel_allowed($agent, talk($id)) : false;
	$out[$name][] = ws_talk_ask_model($me, talk($id), 51, 'model:3');
	$out[$name][] = ws_talk_open($me, 'model:3')['ok'];
	$out[$name][] = array_column(ws_talk_side_closed($me, array('model:3' => talk($id))), 'key');
	$GLOBALS['pdo']->exec("DELETE FROM ws_ai_requests");
};
$try('open');
$pdo->exec("UPDATE user SET use_assistants = 0 WHERE user_id = 1"); $try('right'); $pdo->exec("UPDATE user SET use_assistants = 1");
$passed = array('model:4'); $try('test'); $passed = array(); $try('no test'); $passed = array('model:3', 'model:4');
$pdo->exec("UPDATE ws_agents SET status = 'paused' WHERE id = 3"); $try('off'); $pdo->exec("UPDATE ws_agents SET status = 'active'");
$pdo->exec("UPDATE ws_agents SET app_id = 0 WHERE id = 3"); $try('app'); $pdo->exec("UPDATE ws_agents SET app_id = 13 WHERE id = 3");
$try('back');
$pdo->exec("DELETE FROM ws_agents WHERE id = 3"); $try('removed');
echo json_encode($out);
PHP
	);

	if ($run === null) {
		return;
	}

	$open = array(true, true, '', true, '', true, array());
	pg_assert_same($open, $run['open']);
	pg_assert_same($open, $run['back'], 'what is put right opens it again');
	pg_assert_same(array(false, false), array_slice($run['right'], 0, 2), 'without the right the talk is not read');
	pg_assert_same(false, $run['right'][5], 'nor opened');
	pg_assert_same(array(), $run['right'][6], 'nor listed');

	foreach (array('test' => 'has to pass its test again', 'no test' => 'has to pass its test again', 'off' => 'is switched off', 'app' => 'is switched off', 'removed' => 'was removed') as $name => $words) {
		list($read, $post, $why, $allowed, $line, $opened, $listed) = $run[$name];
		pg_assert_same(array(true, false), array($read, $post), $name . ': read, not written');
		pg_assert_contains($words, $why, $name . ': the sentence');
		pg_assert_same($why, $line, $name . ': a line asks nobody and says why');
		pg_assert_same(array(false, false), array($allowed, $opened), $name . ': not asked, not opened anew');
		pg_assert_same(array('model:3'), $listed, $name . ': still found in the list');
	}
}

// A person's waiting requests are counted for each assistant alone.
function test_workspace_talk_assistants_ask_limit()
{
	$run = workspace_talk_assistants_run(<<<'PHP'
$me = person(1);
$a = ws_talk_open($me, 'model:3')['channel_id']; $b = ws_talk_open($me, 'model:4')['channel_id'];
$out = array();
for ($i = 1; $i <= 4; $i++) { $out[] = ws_talk_ask_model($me, talk($a), $i, 'model:3'); }
$out[] = ws_talk_ask_model($me, talk($b), 9, 'model:4');
$out[] = db_values("SELECT agent FROM ws_ai_requests WHERE status = 'queued' AND requested_by = 1 ORDER BY id");
echo json_encode($out);
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same(array('', '', ''), array_slice($run, 0, 3));
	pg_assert_same('Zed already has 3 requests of yours waiting. Please wait for those to be answered.', $run[3], 'at its limit, by its name');
	pg_assert_same('', $run[4], 'the other one is still asked');
	pg_assert_same(array('model:3', 'model:3', 'model:3', 'model:4'), $run[5], 'each request carries its assistant');
}

// The column never answers for a named model assistant with another one.
function test_workspace_talk_assistants_column_pick()
{
	$list = array(array('key' => 'ai'), array('key' => 'claude'), array('key' => 'model:4'));

	pg_assert_same('model:4', pg_assistant_panel_pick($list, 'model:4'));
	pg_assert_same('model:3', pg_assistant_panel_pick($list, 'model:3'), 'a closed talk opens as itself');
	pg_assert_same('ai', pg_assistant_panel_pick($list, 'model:0'));
}

// A note asks one by its tag; a typed handle becomes the tag first
// (ws_note_asking_text(), workspace_note_ask_test.php).
function test_workspace_talk_assistants_note_tag()
{
	$rows = array('model:4' => array('app_id' => 14), 'model:3' => array('app_id' => 13));

	pg_assert_same('model:3', ws_note_model_asked('<@app:13> what is left?', $rows));
	pg_assert_same('', ws_note_model_asked('<@app:1> what is left?', $rows), 'another application');
	pg_assert_same('', ws_note_model_asked('@zed app:13', $rows), 'words are no tag');
	pg_assert_same('', ws_note_model_asked('<@app:0>', array('model:6' => array('app_id' => 0))), 'one without its application');
	pg_assert_same('**Pinegrap AI:**', ws_note_answer_heading('ai'));
	pg_assert_same('**Claude:**', ws_note_answer_heading('claude'));

	$ask = pg_test_function_source('ws_note_claude_ask');
	pg_assert_contains('$rows = ws_talk_model_rows();', $ask, 'of the one list');
	pg_assert_contains('ws_note_model_asked($asking, $rows)', $ask);
	pg_assert_true(strpos($ask, 'ws_user_may_use_assistants((int) $viewer[\'id\'])') < strpos($ask, 'INSERT INTO ws_ai_requests'), 'the person\'s right first');
	pg_assert_true(strpos($ask, 'ws_note_locked_by_owner($note)') < strpos($ask, 'ws_note_model_asked('), 'a locked note asks none');
}

// The digest's writer is one of the list, and only while it can be asked.
function test_workspace_talk_assistants_digest_writer()
{
	pg_assert_false(ws_digest_writer_ready('model:3'), 'a model assistant that passed no test writes nothing');
	pg_assert_false(ws_digest_writer_ready('model_3'));
	pg_assert_contains('ws_talk_assistants()', pg_test_function_source('ws_digest_writers'), 'the one list');
	pg_assert_contains('ws_digest_writer_ready(', pg_test_function_source('ws_digest_ai_queue'), 'asked again when it is queued');
	pg_assert_contains('ws_talk_closed_reason((string) $row[\'agent\'])', pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/request_place.php'), 'and at every step');

	$digest = array('on' => true, 'writer' => 'model:3', 'channel_id' => 5);
	pg_assert_same('channel', ws_digest_problem($digest, array('id' => 5, 'kind' => 'public', 'archived_at' => 0, 'ai_access' => 0), true), 'a channel it was not let into');
}

// A list of its own beside the one would leave a model assistant out.
function test_workspace_talk_assistants_places_read_the_list()
{
	foreach (array(
		'includes/fn/assistant_panel.php'            => array('pg_assistant_panel_assistants'),
		'includes/workspace/assistant_talk_side.php' => array('ws_talk_side_assistants'),
		'includes/workspace/digest.php'              => array('ws_digest_writers'),
	) as $file => $functions) {
		foreach ($functions as $function) {
			pg_assert_contains('ws_talk_assistants()', pg_test_function_source($function), $file . ' ' . $function);
		}
	}

	// The pair by itself stands only where it was chosen.
	$found = array();

	foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(PG_FUNCTIONS_DIR . '/includes', FilesystemIterator::SKIP_DOTS)) as $file) {
		if ((substr($file->getFilename(), -4) === '.php') && (strpos((string) file_get_contents($file->getPathname()), 'ws_talk_assistants_own()') !== false)) {
			$found[] = str_replace('\\', '/', substr($file->getPathname(), strlen(PG_FUNCTIONS_DIR . '/includes') + 1));
		}
	}

	sort($found);
	pg_assert_same(array('workspace/access.php', 'workspace/assistant_talk_channel.php', 'workspace/digest.php'), $found);
}

// The answer of the test comes from the kept result alone: no request,
// constant or address decides it.
function test_workspace_talk_assistants_test_has_no_side_door()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/model_test.php');

	pg_assert_same(0, preg_match('/\$_(GET|POST|REQUEST|COOKIE|SERVER|SESSION|ENV)|getenv/', $source));
	pg_assert_same(1, preg_match_all('/pg_config_text\(/', $source), 'one kept row');

	$agent = array('provider' => 'custom', 'model' => 'm', 'door_url' => 'https://ai.example/v1');
	$result = array('provider' => 'custom', 'model' => 'm', 'base' => 'https://ai.example/v1', 'ok' => 1);
	pg_assert_true(ws_model_test_holds($result, $agent));
	pg_assert_false(ws_model_test_holds(null, $agent), 'never run');
	pg_assert_false(ws_model_test_holds(array('ok' => 0) + $result, $agent), 'not passed');
	pg_assert_false(ws_model_test_holds(array('ok' => '1') + $result, $agent), 'only as the run wrote it');

	foreach (array('provider', 'model', 'door_url') as $name) {
		pg_assert_false(ws_model_test_holds($result, array($name => 'x') + $agent), 'a changed ' . $name);
	}
}

// An application that was switched off or closed answers for nobody: its
// model assistant waits, as Pinegrap AI and Claude do.
function test_workspace_talk_assistants_application_not_active()
{
	$got = pg_test_php_run(<<<'PHP'
function lang($text) { return $text; }
function ws_model_providers() { return array('custom' => array('key' => false)); }
function ws_model_base_problem($provider, $url) { return ''; }
function ws_model_agent_key($agent) { return ''; }
function db_items($sql) {
	$rows = array();
	foreach (array(1 => 'active', 2 => 'disabled', 3 => 'revoked') as $id => $status) {
		if (strpos($sql, 'IN (' . $id . ')') !== false) { $rows[] = array('id' => $id, 'status' => $status); }
	}
	return $rows;
}
preg_match_all('/^function ws_model_agent(?:s_read|_lack|_missing)\(.*?^\}/ms', file_get_contents($pg_dir . '/includes/workspace/model_agents.php'), $match);
eval(implode("\n", $match[0]));
$out = array();
foreach (array(1, 2, 3, 4, 0) as $app) {
	$out[] = ws_model_agent_missing(array('status' => 'active', 'provider' => 'custom', 'door_url' => 'x', 'app_id' => $app));
}
echo json_encode($out);
PHP
	);
	$closed = 'The application it writes through is not active.';
	$none = 'It has no application to write through: open it in Site Settings and save it, and one is made.';

	pg_assert_same(array('', $closed, $closed, $none, $none), $got);
}

// The Context figure counts the tools a request is sent, not every tool of
// the site: the rest go only where a request calls for them.
function test_workspace_talk_assistants_context_counts_the_tools_sent()
{
	pg_assert_contains('ws_ai_tools_offered($row, $state, $tools)', pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_talk_context.php'));
}

// The writing box's Context is not built where the box is not drawn: a
// closed talk's lines stay readable.
function test_workspace_talk_assistants_closed_talk_draws_no_box()
{
	$js = file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_assistant_talk.js');

	pg_assert_contains('if (window.pgAssistantContext && !closed) {', $js);
	pg_assert_contains('var aboutOn = !!about && !closed;', $js);
}

// The address of an old talk opens that talk; what is in it is asked of the
// server, which gives it to its person alone.
function test_workspace_talk_assistants_address_of_an_old_talk()
{
	$assistants = array(array('key' => 'ai'), array('key' => 'model:3'));

	pg_assert_same('model:3', ws_talk_side_asked(array('assistant' => 'model:3'), $assistants));
	pg_assert_same('model:5', ws_talk_side_asked(array('assistant' => 'model:5'), $assistants));
	pg_assert_same('ai', ws_talk_side_asked(array('assistant' => 'model:x'), $assistants));
	pg_assert_same('', ws_talk_side_asked(array('assistant' => 'model:5'), array()));
}
