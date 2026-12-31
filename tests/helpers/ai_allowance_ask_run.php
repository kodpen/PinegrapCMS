<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * One process of tests/workspace_ai_allowance_ask_test.php: the hold of a
 * spent daily allowance (includes/workspace/ai.php, ai_allowance.php) over
 * rows in memory, with a stand-in for the licence server. Takes the case's
 * name; prints what is left as JSON after @@RESULT@@.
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
date_default_timezone_set('Europe/Istanbul');

define('PG_FUNCTIONS_DIR', dirname(__DIR__, 2) . '/pinegrap');
define('HOSTNAME_SETTING', 'example.test');

class db
{
	public static $con = true;
	public static $pdo;
}

// The licence server's answer, how often it was asked, the kept texts.
class allowance_stand
{
	public static $answer = null;
	public static $asked = 0;
	public static $texts = array();
	public static $touched = array();
}

db::$pdo = new PDO('sqlite::memory:');
db::$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
db::$pdo->exec("CREATE TABLE config (ws_ai_enabled INT, ws_ai_app_id INT, subscription_key TEXT, ws_ai_license_state TEXT, ws_ai_license_checked INT,
		ws_ai_license_expires INT, ws_ai_model TEXT, ws_ai_error TEXT, ws_ai_hold_until INT, hostname TEXT);
	INSERT INTO config VALUES (1, 1, 'INVENTED-LICENCE-KEY-0001', 'valid', 0, 0, 'invented-model', '', 0, 'example.test');
	CREATE TABLE ws_ai_requests (id INTEGER PRIMARY KEY, message_id INT, agent TEXT, status TEXT, ai_state TEXT, error TEXT DEFAULT '', held_until INT DEFAULT 0)");

function db($sql) { return db::$pdo->query($sql); }
function db_items($sql) { return db($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db_item($sql) { return db_items($sql)[0] ?? ''; }
function db_values($sql) { return db($sql)->fetchAll(PDO::FETCH_COLUMN); }
function db_value($sql) { return db_values($sql)[0] ?? ''; }
function e($value) { return str_replace("'", "''", (string) $value); }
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
function pg_config_text($name) { return allowance_stand::$texts[$name] ?? ''; }
function pg_config_text_save($name, $value) { allowance_stand::$texts[$name] = $value; return true; }
function pg_config_text_claim($name, $expected, $value)
{
	if ((pg_config_text($name) !== $expected) || ($value === $expected)) {
		return false;
	}

	return pg_config_text_save($name, $value);
}
function waf_table_has_column($table, $column) { return true; }
function ws_claude_schema_ready() { return true; }
function ws_claude_config() { return array('hold_until' => 0, 'error' => ''); }
function ws_claude_request_is_claudes($value) { return in_array((string) $value, array('', 'claude'), true); }
function ws_claude_request_state_own($viewer, $row)
{
	return ($row['agent'] === 'ai') ? ws_ai_request_state($viewer, $row) : array('label' => '@' . $row['agent'] . ' ' . $row['status']);
}
function pg_schema_has($table, $column = "") { return true; }
function ws_message_touch($id) { allowance_stand::$touched[] = (int) $id; }
function ws_time_label($time) { return date('d.m.Y H:i', $time); }
function pg_short_time_text($time, $kind = '') { return date('H:i', $time); }
function pg_curl_run($method, $url, $options = array())
{
	allowance_stand::$asked++;
	$json = allowance_stand::$answer;

	return ($json === null)
		? array('status' => 0, 'errno' => 28, 'error' => 'Timed out', 'headers' => '', 'body' => '')
		: array('status' => 200, 'errno' => 0, 'error' => '', 'headers' => "HTTP/1.1 200 OK\r\n\r\n", 'body' => json_encode($json));
}

require PG_FUNCTIONS_DIR . '/includes/fn/ai_quota.php';
require PG_FUNCTIONS_DIR . '/includes/workspace/ai.php';
require PG_FUNCTIONS_DIR . '/includes/workspace/ai_allowance.php';
require PG_FUNCTIONS_DIR . '/includes/workspace/assistant_talk_ask.php';

$midnight = strtotime('tomorrow');

function allowance_answer($limit, $used)
{
	return array('valid' => true, 'ai' => array('enabled' => true, 'daily_tokens' => $limit, 'used' => $used, 'resets_at' => strtotime('tomorrow')));
}

function allowance_refused($reason = 'daily_tokens_used')
{
	$json = array('error' => array('code' => 'quota_exceeded', 'reason' => $reason, 'message' => 'Used up.'));
	$response = array('http' => 429, 'json' => $json, 'body' => json_encode($json), 'headers' => "HTTP/1.1 429\r\nRetry-After: 7200\r\n\r\n", 'errno' => 0, 'error' => '');

	return ws_ai_response_problem($response);
}

// The minutes that pass between two looks.
function allowance_later($seconds)
{
	$kept = json_decode(pg_config_text('ws_ai_allowance_hold'), true);
	$kept['asked'] -= $seconds;
	pg_config_text_save('ws_ai_allowance_hold', json_encode($kept));
}

// A screen that waits, as ws_ai_kick() goes on or not.
function allowance_look()
{
	$hold = ws_ai_config(true)['hold_until'];

	return ($hold <= time()) || (ws_ai_allowance_holds($hold) && ws_ai_allowance_ask());
}

$spent = allowance_answer(10000000, 9984104);
pg_ai_quota_save(pg_ai_quota_from($spent, time() - 5));
$out = array();
$ask = function () {
	db("INSERT INTO ws_ai_requests (id, message_id, agent, status) VALUES (7, 70, 'ai', 'queued')");
};

switch ($argv[1] ?? '') {
	case 'spent':
		allowance_refused();
		$ask();
		allowance_stand::$answer = $spent;
		// Ten questions, each looked at every ten seconds for an hour.
		for ($second = 0; $second < 3600; $second += 10) {
			for ($question = 0; $question < 10; $question++) {
				$out['ran'] = ($out['ran'] ?? false) || allowance_look();
			}
			allowance_later(10);
		}
		$row = db_item("SELECT * FROM ws_ai_requests WHERE id = 7");
		$out['line'] = ws_request_waits_line(array('id' => 1), $row);
		break;

	case 'raised':
		allowance_refused();
		$ask();
		allowance_stand::$answer = allowance_answer(20000000, 9984104);
		$out['at_once'] = allowance_look();
		$out['asked_at_once'] = allowance_stand::$asked;
		allowance_later(300);
		allowance_stand::$touched = array();
		$out['later'] = allowance_look();
		$out['line'] = ws_request_waits_line(array('id' => 1), db_item("SELECT * FROM ws_ai_requests WHERE id = 7"));
		break;

	case 'spent_again':
		allowance_refused();
		allowance_stand::$answer = allowance_answer(20000000, 9984104);
		allowance_later(300);
		$out['first'] = allowance_look();
		allowance_stand::$answer = allowance_answer(20000000, 19990000);
		ws_ai_quota_refresh(true);
		allowance_refused();
		$ask();
		allowance_later(300);
		$out['second'] = allowance_look();
		break;

	case 'no_answer':
		allowance_refused();
		$ask();
		allowance_later(300);
		$out['first'] = allowance_look();
		$out['second'] = allowance_look();
		allowance_stand::$answer = allowance_answer(20000000, 9984104);
		allowance_later(300);
		$out['answered'] = allowance_look();
		break;

	case 'unread':
		// The licence did not answer at the refusal: the count kept is old.
		pg_ai_quota_save(pg_ai_quota_from(allowance_answer(10000000, 2000000), time() - 600));
		allowance_refused();
		$ask();
		allowance_later(300);
		allowance_stand::$answer = allowance_answer(10000000, 10000000);
		$out['spent'] = allowance_look();
		allowance_later(300);
		allowance_stand::$answer = allowance_answer(12000000, 10000000);
		$out['raised'] = allowance_look();
		break;

	case 'renewed':
		$notices = function () {
			return ws_ai_error_now(ws_ai_config(true), time());
		};
		allowance_refused();
		$out['during'] = $notices();
		db("UPDATE config SET ws_ai_hold_until = " . (time() - 5));
		pg_config_text_save('ws_ai_allowance_hold', json_encode(array('until' => time() - 5)));
		$out['after'] = $notices();
		pg_config_text_save('ws_ai_allowance_hold', '');
		db("UPDATE config SET ws_ai_error = 'Pinegrap AI answered HTTP 502.'");
		$out['fault'] = $notices();
		break;

	case 'month':
	case 'passing':
		if ($argv[1] === 'month') {
			allowance_refused('month_budget');
		} else {
			// An older day's hold is kept, and the service failed since.
			allowance_refused();
			ws_ai_hold(60, 'Pinegrap AI answered HTTP 502.');
		}
		$ask();
		allowance_stand::$answer = allowance_answer(20000000, 0);
		pg_config_text_save('ws_ai_allowance_hold', str_replace((string) time(), '1', pg_config_text('ws_ai_allowance_hold')));
		$out['ran'] = allowance_look();
		$out['line'] = ws_request_waits_line(array('id' => 1), db_item("SELECT * FROM ws_ai_requests WHERE id = 7"));
		break;

	case 'turn':
		$line = function ($id) {
			return ws_request_waits_line(array('id' => 1), db_item("SELECT * FROM ws_ai_requests WHERE id = " . $id));
		};
		db("CREATE TABLE ws_agents (id INT, kind TEXT, status TEXT, provider TEXT, door_url TEXT, key_plain TEXT, app_id INT, door_failures INT, door_last_knock INT)");
		db("INSERT INTO ws_agents VALUES (3, 'model', 'active', 'openai', '', 'invented-key', 1, 0, 0)");
		db("CREATE TABLE api_apps (id INT, status TEXT)");
		db("INSERT INTO api_apps VALUES (1, 'active')");
		$ask();
		$out['alone'] = $line(7);
		db("INSERT INTO ws_ai_requests (id, message_id, agent, status) VALUES (6, 60, 'ai', 'running'), (8, 80, 'model:3', 'queued')");
		$out['behind'] = $line(7);
		$out['runs'] = $line(6);
		$out['other_agent'] = $line(8);
		db("UPDATE ws_agents SET door_failures = 1, door_last_knock = " . time());
		$out['model_held'] = $line(8);
		db("UPDATE ws_ai_requests SET status = 'running' WHERE id = 8");
		$out['model_held_running'] = $line(8);
		db("UPDATE ws_ai_requests SET status = 'cancelled' WHERE id = 8");
		$out['model_stopped'] = $line(8);
		break;

	case 'talk':
		// The count is at its limit, so a new line of a talk would be refused.
		pg_ai_quota_save(pg_ai_quota_from(allowance_answer(10000000, 10000001), time() - 900));
		allowance_stand::$answer = allowance_answer(10000000, 10000001);
		$out['spent'] = array(ws_talk_ai_spent(), ws_talk_ai_spent());
		$out['asked_spent'] = allowance_stand::$asked;
		allowance_refused();
		allowance_stand::$answer = allowance_answer(20000000, 10000001);
		allowance_later(300);
		$out['raised'] = ws_talk_ai_spent();
		break;
}

$config = ws_ai_config(true);
$out += array(
	'asked'   => allowance_stand::$asked,
	'held'    => $config['hold_until'] > time(),
	'error'   => $config['error'],
	'touched' => allowance_stand::$touched,
	'limit'   => pg_ai_quota()['limit'],
);

echo "\n@@RESULT@@" . json_encode($out);
