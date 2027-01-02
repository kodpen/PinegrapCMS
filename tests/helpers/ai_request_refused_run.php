<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * One process of tests/workspace_ai_request_refused_test.php: a request goes
 * through ws_ai_step() (includes/workspace/ai.php) over rows in memory, with
 * a stand-in for the AI service. Reads JSON: agent (a row of ws_agents, none
 * for Pinegrap AI), answers (http, body or json: one a call, the last again
 * for every further one), state (the conversation), steps (taken before).
 * Prints what is left as JSON after @@RESULT@@.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
	exit;
}

error_reporting(E_ALL);
ini_set('display_errors', '1');

define('PG_FUNCTIONS_DIR', dirname(__DIR__, 2) . '/pinegrap');
define('HOSTNAME_SETTING', 'example.test');

class db
{
	public static $con = true;
	public static $pdo;
}

class refused_stand
{
	public static $in;
	public static $calls = array();
	public static $rooms = array();
	public static $log = array();
	public static $ended = array();
	public static $state = null;
}

refused_stand::$in = json_decode((string) stream_get_contents(STDIN), true);
refused_stand::$state = refused_stand::$in['state'] ?? null;

db::$pdo = new PDO('sqlite::memory:');
db::$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
db::$pdo->exec("CREATE TABLE config (ws_ai_enabled INT, ws_ai_app_id INT, subscription_key TEXT, ws_ai_license_state TEXT, ws_ai_license_checked INT,
		ws_ai_license_expires INT, ws_ai_model TEXT, ws_ai_error TEXT, ws_ai_hold_until INT, hostname TEXT);
	INSERT INTO config VALUES (1, 0, 'INVENTED-LICENCE-KEY-0001', 'valid', 0, 0, 'invented-model', '', 0, 'example.test');
	CREATE TABLE ws_agents (id INTEGER PRIMARY KEY, name TEXT, door_failures INT, door_error TEXT, door_last_knock INT,
		kind TEXT DEFAULT 'model', status TEXT DEFAULT 'active', provider TEXT DEFAULT 'openai', model TEXT DEFAULT 'test', door_url TEXT DEFAULT '', app_id INT DEFAULT 3, key_plain TEXT DEFAULT 'sk-invented-0000000001');
	INSERT INTO ws_agents (id, name, door_failures, door_error, door_last_knock) VALUES (4, 'Mira', 0, '', 0);
	CREATE TABLE api_apps (id INTEGER PRIMARY KEY, status TEXT);
	INSERT INTO api_apps VALUES (3, 'active');
	CREATE TABLE ws_ai_requests (id INTEGER PRIMARY KEY, message_id INT, agent TEXT, status TEXT, ai_attempts INT, sent_at INT, claimed_at INT);
	INSERT INTO ws_ai_requests VALUES (0, 0, 'ai', 'running', 0, 0, 0)");

function db($sql) { return db::$pdo->query($sql); }
function db_items($sql) { return db($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db_item($sql) { return db_items($sql)[0] ?? ''; }
function db_values($sql) { return db($sql)->fetchAll(PDO::FETCH_COLUMN); }
function db_value($sql) { return db_values($sql)[0] ?? ''; }
function e($value) { return str_replace("'", "''", (string) $value); }
function pg_command_line() { return true; }

function lang($text)
{
	if (!is_array($text)) {
		return $text;
	}

	foreach (array_values((array) $text['vars']) as $i => $value) {
		$text['string'] = str_replace('{var:' . ($i + 1) . '}', (string) $value, $text['string']);
	}

	return $text['string'];
}
function pg_schema_has($table, $column = '') { return true; }
function waf_table_has_column($table, $column) { return true; }
function ws_claude_schema_ready() { return true; }
function pg_config_text($name) { return ''; }
function pg_config_text_save($name, $value) { return true; }
function log_activity($line, $owner = '') { refused_stand::$log[] = $line; }
function ws_message_touch($id) {}
function ws_channel_is_assistant_talk($channel) { return false; }
function ws_talk_canvas_asked($id) { return array(); }
function ws_talk_work_file($id) { return array(); }
function ws_claude_is_summary_request($row) { return false; }
function ws_model_test_tools() { return array(array('type' => 'function', 'function' => array('name' => 'answer'))); }

// The service: every call the same way, whoever is asked; the day's figure
// (/license), asked after a 429, is no call of the conversation.
function pg_curl_run($method, $url, $options = array())
{
	if (strpos($url, '/license') !== false) {
		return array('status' => 503, 'errno' => 0, 'error' => '', 'headers' => '', 'body' => '');
	}

	$answers = refused_stand::$in['answers'];
	$answer = $answers[min(count(refused_stand::$calls), count($answers) - 1)];
	refused_stand::$calls[] = strlen((string) ($options['body'] ?? ''));
	$asked = json_decode((string) ($options['body'] ?? ''), true);
	refused_stand::$rooms[] = $asked['max_completion_tokens'] ?? ($asked['max_tokens'] ?? 0);

	return array('status' => $answer['http'], 'errno' => ($answer['http'] === 0) ? 28 : 0, 'error' => '', 'headers' => '',
		'body' => isset($answer['json']) ? json_encode($answer['json']) : (string) ($answer['body'] ?? ''));
}

// A request with no row runs on a made-up site: its end and its conversation
// are kept here (ws_ai_test_site()).
function ws_model_test_now() { return array(); }
function ws_tokens($body) { return array(); }
function ws_model_test_step_ends($row) { return false; }
function ws_model_test_ended($how, $text) { refused_stand::$ended[] = $text; return true; }
function ws_model_test_saved($state, $steps)
{
	refused_stand::$state = $state;
	db("UPDATE ws_ai_requests SET ai_attempts = 0 WHERE id = 0");
}
// The answer is judged as outside a test, which is what is looked at here.
function ws_model_test_problem($agent, $response)
{
	if ($agent) {
		return ws_model_response_problem($agent, $response);
	}

	ws_ai_test_site(array(), false);
	$problem = ws_ai_response_problem($response);
	ws_ai_test_site(array(), true);

	return $problem;
}

require __DIR__ . '/stand_in_files.php';
// Loaded at their call, over the stand-ins above.
pg_test_stand_in_files(array('/includes/workspace/model_test_jobs.php', '/includes/workspace/model_test_run.php'));

require PG_FUNCTIONS_DIR . '/includes/fn/ai_prompts.php';
require PG_FUNCTIONS_DIR . '/includes/fn/ai_quota.php';
require PG_FUNCTIONS_DIR . '/includes/workspace/ai.php';
require PG_FUNCTIONS_DIR . '/includes/workspace/assistant_talk_screen.php';
require PG_FUNCTIONS_DIR . '/includes/workspace/message_refs.php';
require PG_FUNCTIONS_DIR . '/includes/workspace/ai_product_pictures.php';
require PG_FUNCTIONS_DIR . '/includes/workspace/ai_new_records.php';
require PG_FUNCTIONS_DIR . '/includes/workspace/ai_files.php';
require PG_FUNCTIONS_DIR . '/includes/workspace/assistant_talk_leave.php';

$agent = refused_stand::$in['agent'] ?? null;
ws_model_running($agent);
ws_ai_test_site(array(), true);
$steps = array();

for ($i = 0; $i < 6; $i++) {
	$row = array('id' => 0, 'agent' => 'ai', 'ai_steps' => refused_stand::$in['steps'] ?? 0, 'ai_state' => json_encode(refused_stand::$state)) + (array) db_item("SELECT * FROM ws_ai_requests WHERE id = 0");
	$steps[] = ws_ai_step($row);

	if (end($steps) === 'done') {
		break;
	}
}

$config = ws_ai_config(true);

echo "\n@@RESULT@@" . json_encode(array(
	'steps' => $steps,
	'calls' => refused_stand::$calls,
	'rooms' => refused_stand::$rooms,
	'ended' => refused_stand::$ended,
	'log'   => refused_stand::$log,
	'held'  => $config['hold_until'] > time(),
	'error' => (string) db_value("SELECT ws_ai_error FROM config"),
	'agent' => db_item("SELECT * FROM ws_agents WHERE id = 4"),
	'state' => refused_stand::$state,
));
