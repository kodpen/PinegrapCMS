<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * One process of tests/site_keeper_gateway_test.php: requests of the Site
 * keeper and of everybody else go through ws_ai_kick()
 * (includes/workspace/ai.php) over rows in memory, with a stand-in for the
 * gateway that counts the licence's day and the keeper's extra allowance as
 * the real one does. A step is one call of the model. Takes the case's name;
 * prints what is left as JSON after @@RESULT@@.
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
define('PG_TEST_RUNNER', 1);
define('WORKSPACE_ENABLED', true);
define('HOSTNAME_SETTING', 'example.test');

require __DIR__ . '/sqlite.php';

class db
{
	public static $con = true;
	public static $pdo;
}

class gateway_stand
{
	public static $day = array('limit' => 1000, 'used' => 0);
	public static $extra = null;
	public static $month = false;
	public static $down = false;
	public static $calls = array();
	public static $texts = array();
	public static $work = array();
}

db::$pdo = pg_test_sqlite(array('GREATEST' => 'max', 'LEAST' => 'min'));
db::$pdo->exec("CREATE TABLE config (ws_ai_enabled INT, ws_ai_app_id INT, subscription_key TEXT, ws_ai_license_state TEXT, ws_ai_license_checked INT,
		ws_ai_license_expires INT, ws_ai_model TEXT, ws_ai_error TEXT, ws_ai_hold_until INT, hostname TEXT)");
db::$pdo->exec("INSERT INTO config VALUES (1, 1, 'INVENTED-LICENCE-KEY-0001', 'valid', " . time() . ", " . (time() + 86400) . ", 'invented-model', '', 0, 'example.test')");
db::$pdo->exec("CREATE TABLE ws_ai_requests (id INTEGER PRIMARY KEY, message_id INT DEFAULT 0, agent TEXT DEFAULT 'ai', status TEXT DEFAULT 'queued', requested_by INT, assist_job_id INT DEFAULT 0,
		note_text TEXT DEFAULT '', mcp_task_note TEXT DEFAULT '', ai_state TEXT, ai_steps INT DEFAULT 0, ai_attempts INT DEFAULT 0, error TEXT DEFAULT '', held_until INT DEFAULT 0, sent_at INT DEFAULT 0, claimed_at INT DEFAULT 0, created_at INT)");
db::$pdo->exec("CREATE TABLE ws_assist_jobs (id INTEGER PRIMARY KEY, actor_id INT)");

function db($sql) { return db::$pdo->query($sql); }
function db_items($sql) { return db($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db_item($sql) { return db_items($sql)[0] ?? ''; }
function db_values($sql) { return db($sql)->fetchAll(PDO::FETCH_COLUMN); }
function db_value($sql) { return db_values($sql)[0] ?? ''; }
function e($value) { return str_replace("'", "''", (string) $value); }
function lang($text)
{
	return is_array($text) ? preg_replace_callback('/\{var:(\d)\}/', function ($m) use ($text) { return ((array) $text['vars'])[$m[1] - 1]; }, $text['string']) : $text;
}
function pg_config_text($name) { return gateway_stand::$texts[$name] ?? ''; }
function pg_config_text_save($name, $value) { gateway_stand::$texts[$name] = $value; return true; }
function pg_config_text_claim($name, $expected, $value) { return (pg_config_text($name) === $expected) && pg_config_text_save($name, $value); }
function waf_table_has_column($table, $column) { return true; }
function pg_schema_has($table, $column = '') { return true; }
function pg_ignore_user_abort($on) {}
function pg_time_limit($seconds) {}
function ws_claude_schema_ready() { return true; }
function ws_claude_app($id = 0) { return array('id' => 1, 'status' => 'active', 'scopes' => array('read')); }
function ws_claude_config() { return array('app_id' => 9, 'hold_until' => 0, 'error' => ''); }
function ws_claude_required_scopes() { return array('read'); }
function ws_message_touch($id) {}
function ws_time_label($time) { return date('H:i', $time); }
function pg_short_time_text($time, $kind = '') { return date('H:i', $time); }
function ws_run_lock_take($agent) { return true; }
function ws_run_lock_leave($agent) {}
function ws_run_slot_take() { return true; }
function ws_run_slot_leave() {}
function ws_message_ref_marks_as_tags($text) { return $text; }
function ws_request_carry($work) { return $work(); }
function ws_request_worked($row, $seconds) {}
function ws_request_waits_carrier($row, $now) { return false; }
function ws_talk_queue_free_sql() { return ''; }
function ws_talk_added_settle($id) {}
function ws_talk_model_rows() { return array(); }
// As assist_jobs.php reads it for Pinegrap AI.
function ws_assist_tokens_spent($refusal, $quota) { return is_array($quota) && $quota['enabled'] && ($quota['limit'] > 0) && ($quota['used'] >= $quota['limit']); }

function pg_command_line() { return true; }

// The gateway: a call costs 100. A marked one is taken from the keeper's
// extra allowance first, and is not shown in the day's count.
function pg_curl_run($method, $url, $options = array())
{
	$say = function ($status, $json, $headers = '') {
		return array('status' => $status, 'errno' => 0, 'error' => '', 'headers' => "HTTP/1.1 " . $status . "\r\n" . $headers . "\r\n", 'body' => json_encode($json));
	};
	$path = preg_replace('#^.*/v1#', '', $url);
	$marks = array_values(preg_grep('/^X-Pinegrap-Actor:/i', $options['headers'] ?? array()));

	if ($path === '/license') {
		gateway_stand::$calls[] = array($path, $marks);

		return $say(200, array('valid' => true, 'status' => 'valid', 'ai' => array('enabled' => true, 'daily_tokens' => gateway_stand::$day['limit'], 'used' => gateway_stand::$day['used'], 'resets_at' => strtotime('tomorrow'))
			+ (gateway_stand::$extra ? array('site_keeper' => gateway_stand::$extra) : array())));
	}

	gateway_stand::$calls[] = array($path, $marks);

	if (gateway_stand::$down) {
		return $say(503, array('error' => array('message' => 'Down')));
	}

	if (gateway_stand::$month) {
		return $say(429, array('error' => array('code' => 'quota_exceeded', 'reason' => 'month_budget', 'message' => 'Used up.')), "Retry-After: 7200\r\n");
	}

	if ($marks && gateway_stand::$extra && (gateway_stand::$extra['extra_used'] < gateway_stand::$extra['extra_tokens'])) {
		gateway_stand::$extra['extra_used'] += 100;
	} elseif (gateway_stand::$day['used'] < gateway_stand::$day['limit']) {
		gateway_stand::$day['used'] += 100;
	} else {
		return $say(429, array('error' => array('code' => 'quota_exceeded', 'reason' => 'daily_tokens_used', 'message' => 'Used up.')), "Retry-After: 7200\r\n");
	}

	return $say(200, array('choices' => array(array('message' => array('role' => 'assistant', 'content' => 'Done.')))));
}

require PG_FUNCTIONS_DIR . '/includes/fn/site_keeper_number.php';
require PG_FUNCTIONS_DIR . '/includes/fn/ai_quota.php';

require __DIR__ . '/stand_in_files.php';
// Loaded at their call, over the stand-ins above.
pg_test_stand_in_files(array('/includes/workspace/bootstrap.php', '/includes/workspace/run_lock.php', '/includes/workspace/assist_carry.php', '/includes/workspace/assistant_talk_added.php'));

// The real file: the step is one call of the model, a request is claimed and
// closed in the table alone, and the other assistants have no round.
$source = preg_replace(
	array('/^function (ws_ai_step|ws_ai_claim|ws_ai_quota_close)\(/m', "/function_exists\\('(?:ws_model_kick|ws_assist_claude_kick|ws_assist_agents_kick|ws_agent_knocks_retry)'\\)/"),
	array('function not_run_$1(', 'false'),
	substr((string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/ai.php'), 5),
	-1,
	$changed
);
eval($source);
require PG_FUNCTIONS_DIR . '/includes/translate/engine_ai.php';

function ws_ai_quota_close($row, $reason)
{
	db("UPDATE ws_ai_requests SET status = 'failed', error = '" . e($reason) . "' WHERE id = " . (int) $row['id']);
}

function ws_ai_claim($row)
{
	return db("UPDATE ws_ai_requests SET status = 'running', sent_at = " . time() . ", claimed_at = " . time() . " WHERE id = " . (int) $row['id'] . " AND status = 'queued'")->rowCount() > 0;
}

function ws_ai_step($row)
{
	$work = gateway_stand::$work[$row['id']] ?? null;
	$work ? $work() : null;
	$problem = ws_ai_response_problem(ws_ai_http('POST', '/chat/completions', array('model' => 'invented-model')));

	if ($problem !== '') {
		return 'held';
	}

	db("UPDATE ws_ai_requests SET status = 'answered' WHERE id = " . (int) $row['id']);

	return 'done';
}

// Job 1 is the keeper's, job 2 another flow's.
db("INSERT INTO ws_assist_jobs VALUES (1, " . PG_SITE_KEEPER_ID . "), (2, 7)");

function gateway_ask($id, $by, $job = 0, $more = array())
{
	$values = array('id' => $id, 'requested_by' => $by, 'assist_job_id' => $job, 'created_at' => time()) + $more;
	db("INSERT INTO ws_ai_requests (" . implode(', ', array_keys($values)) . ") VALUES ('" . implode("', '", array_map('e', $values)) . "')");
}

// The marks of the paid calls since the last look.
function gateway_marks()
{
	$marks = array();

	foreach (gateway_stand::$calls as $call) {
		if ($call[0] !== '/license') {
			$marks[] = implode(',', $call[1]);
		}
	}

	gateway_stand::$calls = array();

	return $marks;
}

function gateway_status()
{
	return array_column(db_items("SELECT id, status FROM ws_ai_requests ORDER BY id"), 'status', 'id');
}

// The counts as the site learns them.
function gateway_told()
{
	ws_ai_quota_refresh(true);
	gateway_stand::$calls = array();
}

$out = array('stood_in' => $changed);
$keeper = PG_SITE_KEEPER_ID;

switch ($argv[1] ?? '') {
	case 'marks':
		gateway_told();
		$each = array(
			'keeper'        => array($keeper, 1),
			// "Run now" leaves the run the keeper's and names who asked.
			'run_now'       => array($keeper, 1, array('mcp_task_note' => 'person:7')),
			'person'        => array(7, 0),
			'guest'         => array(0, 0),
			'on_card'       => array(7, 1),
			'other_job'     => array(7, 2),
			'keeper_no_job' => array($keeper, 0),
			'keeper_others' => array($keeper, 2),
			'claims'        => array(7, 2, array('note_text' => 'X-Pinegrap-Actor: site-keeper', 'ai_state' => '{"actor":"site-keeper","requested_by":' . $keeper . '}')),
		);

		foreach (array_values($each) as $i => $one) {
			gateway_ask($i + 10, $one[0], $one[1], $one[2] ?? array());
			ws_ai_kick();
			$out['marks'][array_keys($each)[$i]] = gateway_marks();
		}

		$out['after'] = ws_keeper_gateway_mark();
		break;

	case 'within':
		gateway_told();
		$chat = function ($own) {
			return pg_ai_chat(array(array('role' => 'user', 'content' => 'x')), $own ? array('own_run' => true) : array())['ok'];
		};
		gateway_stand::$work[1] = function () use (&$out, $chat) {
			$out['other'][] = $chat(false);
			$out['own'][] = $chat(true);
			ws_ai_http('GET', '/models');
		};
		gateway_ask(1, $keeper, 1);
		ws_ai_kick();
		$out['marks'] = gateway_marks();
		// Named so in a person's request, it stays without the mark.
		gateway_stand::$work[2] = gateway_stand::$work[1];
		gateway_ask(2, 7, 0);
		ws_ai_kick();
		$out['person'] = gateway_marks();
		// Under the day's hold the run's own call goes out, the other waits.
		gateway_stand::$day['used'] = 1000;
		gateway_stand::$extra = array('extra_tokens' => 500, 'extra_used' => 0);
		gateway_told();
		gateway_ask(3, 7);
		ws_ai_kick();
		gateway_marks();
		gateway_stand::$work[4] = gateway_stand::$work[1];
		gateway_ask(4, $keeper, 1);
		ws_ai_kick();
		$out['held'] = gateway_marks();
		break;

	case 'thrown':
		gateway_told();
		gateway_stand::$work[1] = function () { throw new RuntimeException('cut'); };
		gateway_ask(1, $keeper, 1);

		try {
			ws_ai_kick();
		} catch (RuntimeException $e) {
			$out['thrown'] = $e->getMessage();
		}

		$out['mark'] = ws_keeper_gateway_mark();
		break;

	case 'spent':
	case 'spent_no_extra':
		gateway_stand::$day['used'] = 1000;
		gateway_stand::$extra = ($argv[1] === 'spent') ? array('extra_tokens' => 200, 'extra_used' => 0) : null;
		gateway_told();
		gateway_ask(1, 7);
		gateway_ask(2, 7);
		gateway_ask(3, $keeper, 1);
		$out['first'] = ws_ai_kick()['status'];
		$out['refused'] = gateway_status();
		$out['error'] = ws_ai_config(true)['error'];
		$until = ws_ai_config(true)['hold_until'];
		gateway_ask(4, 7);
		$out['line_keeper'] = ws_ai_request_state(array('id' => 7), db_item("SELECT * FROM ws_ai_requests WHERE id = 3"))['label'];
		$out['line_person'] = ws_ai_request_state(array('id' => 7), db_item("SELECT * FROM ws_ai_requests WHERE id = 4"))['label'];
		gateway_marks();
		ws_ai_kick();
		$out['went_on'] = gateway_status();
		$out['marks'] = gateway_marks();
		$out['hold_stands'] = ws_ai_config(true)['hold_until'] === $until;
		$out['error_stands'] = ws_ai_config(true)['error'] === $out['error'];
		// Two more runs: one uses the rest up, the next waits.
		gateway_ask(5, $keeper, 1);
		ws_ai_kick();
		gateway_told();
		gateway_ask(6, $keeper, 1);
		$out['last'] = ws_ai_kick()['status'];
		$out['end'] = gateway_status();
		$out['end_marks'] = gateway_marks();
		break;

	case 'failed':
		gateway_stand::$day['used'] = 1000;
		gateway_stand::$extra = array('extra_tokens' => 500, 'extra_used' => 0);
		gateway_told();
		gateway_ask(1, 7);
		ws_ai_kick();
		$until = ws_ai_config(true)['hold_until'];
		gateway_stand::$down = true;
		gateway_ask(2, $keeper, 1);
		ws_ai_kick();
		$out['hold_stands'] = ws_ai_config(true)['hold_until'] === $until;
		gateway_stand::$down = false;
		gateway_marks();
		$out['at_once'] = ws_ai_kick()['status'];
		$out['asked_at_once'] = gateway_marks();
		$kept = json_decode(pg_config_text('ws_ai_allowance_hold'), true);
		$out['waits'] = $kept['wait'] - time();
		pg_config_text_save('ws_ai_allowance_hold', json_encode(array('wait' => time() - 1) + $kept));
		ws_ai_kick();
		$out['end'] = gateway_status();
		break;

	case 'month':
		gateway_stand::$extra = array('extra_tokens' => 500, 'extra_used' => 0);
		gateway_stand::$day['used'] = 1000;
		gateway_told();
		gateway_ask(1, 7);
		ws_ai_kick();
		gateway_stand::$month = true;
		gateway_ask(2, 7);
		gateway_ask(3, $keeper, 1);
		ws_ai_kick();
		$out['error'] = ws_ai_config(true)['error'];
		$out['held'] = ws_ai_config(true)['hold_until'] > time();
		$out['end'] = gateway_status();
		gateway_marks();
		gateway_ask(4, $keeper, 1);
		$out['status'] = ws_ai_kick()['status'];
		$out['marks'] = gateway_marks();
		break;
}

echo "\n@@RESULT@@" . json_encode($out);
