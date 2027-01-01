<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Asks for a one-time code in a process of its own, with the SMS queue in
 * SQLite: pg_sms_code_send(), what it leaves for the end of the request and
 * the queue's run are the real functions, the provider is the test's and no
 * message is sent. Not a test file: a test requires it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/php_run.php');

/**
 * @param array $case answer_first (whether the server can send the answer
 *                    before the request ends), answers (the provider's, in
 *                    order: sent, later, refused, uncertain, throws; sent
 *                    when none is left), job ('during': the general job runs
 *                    while the code is being sent; 'before': the request ends
 *                    while the job is sending it), then (SQL run after the
 *                    request, before one more run of the job)
 * @return array|null send (pg_sms_code_send()'s answer), before (the row as
 *                    the request goes on), events (answer, send, in order),
 *                    session (whether the code's hash was stored and the
 *                    session let go when the answer left), limits (the time
 *                    limits of each provider call), limits_after, row (after
 *                    the request), later (after the job's run, with then),
 *                    errors
 */
function pg_test_sms_code_send_run(array $case)
{
	if (!class_exists('SQLite3')) {
		return null;
	}

	return pg_test_php_run('$case = ' . var_export($case, true) . ";\n" . <<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
class db { public static $con = null; }
$sqlite = new SQLite3(':memory:');
$sqlite->enableExceptions(true);
$sqlite->createFunction('UNIX_TIMESTAMP', 'time');
$sqlite->exec("CREATE TABLE sms_outbox (id INTEGER PRIMARY KEY, created_at INT DEFAULT 0, send_after INT DEFAULT 0, expires_at INT DEFAULT 0, status TEXT DEFAULT 'queued', attempts INT DEFAULT 0, last_error TEXT DEFAULT '', claimed_at INT DEFAULT 0, sent_at INT DEFAULT 0, kind TEXT DEFAULT '', recipient TEXT DEFAULT '', body TEXT DEFAULT '', reference TEXT UNIQUE, provider TEXT DEFAULT '', provider_id TEXT DEFAULT '')");
$out = array('events' => array(), 'limits' => array(), 'errors' => array(), 'session' => null);
$answers = $case['answers'] ?? array();
$job = $case['job'] ?? '';

function t_rows($sql) { global $sqlite; $rows = array(); $result = $sqlite->query($sql); while ($row = $result->fetchArray(SQLITE3_ASSOC)) { $rows[] = $row; } return $rows; }
function db_items($sql) { return t_rows($sql); }
function db_item($sql) { return t_rows($sql)[0] ?? null; }
function db_value($sql) { $row = db_item($sql); return $row ? reset($row) : null; }
function db($sql) { global $sqlite; $sqlite->exec($sql); }
function db_q($sql, $params = array()) { global $sqlite; $statement = $sqlite->prepare($sql); foreach (array_values($params) as $at => $value) { $statement->bindValue($at + 1, $value); } return $statement->execute(); }
function t_affected() { global $sqlite; return $sqlite->changes(); }
function t_insert_id() { global $sqlite; return $sqlite->lastInsertRowID(); }
function e($text) { return SQLite3::escapeString((string) $text); }
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function log_activity($text, $user = '') {}
function pg_staff_lang(callable $build) { return $build(); }
function pg_error_entry($level, $type, $message, $file, $line, $trace) { return array($type, $message); }
function pg_error_trace_short($trace) { return array(); }
function pg_error_write($entry) { global $out; $out['errors'][] = $entry; }
function pg_ignore_user_abort($on = true) { return true; }
function pg_mail_clip($text, $length) { return substr((string) $text, 0, $length); }
function pg_mail_max_attempts() { return 6; }
function pg_sms_kinds() { return array('otp' => false); }
function pg_sms_check($to, $text, $kind) { return array('ok' => true, 'number' => ltrim($to, '+'), 'text' => $text, 'error' => ''); }
function pg_sms_site_refusal() { return ''; }
function pg_sms_queue_ready() { return true; }
function pg_sms_ready() { return true; }
function pg_sms_provider() { return 'test'; }
function pg_sms_dial($number) { return '+' . $number; }
function pg_sms_number($input, $country = '') { return ltrim((string) $input, '+'); }
function pg_sms_message_settings() { return array('cod_code' => array('on' => true)); }
function pg_sms_message_events() { return array('cod_code' => array('kind' => 'otp')); }
function pg_sms_message_text($event, $fields) { return 'Code ' . $fields['code']; }

function pg_finish_request_works() { global $case; return !empty($case['answer_first']); }
function pg_finish_request() {
	global $case, $out;
	$stored = (string) @file_get_contents(session_save_path() . '/sess_' . session_id());
	$out['events'][] = 'answer';
	$out['session'] = (session_status() !== PHP_SESSION_ACTIVE) && (strpos($stored, 'hash') !== false);
	return !empty($case['answer_first']);
}

function pg_sms_send($to, $text, $kind, $queued = false) {
	global $answers, $job, $out;
	$out['events'][] = 'send';
	$out['limits'][] = pg_sms_http_limits();
	$now = $job;
	$job = '';
	if ($now === 'during') { pg_sms_queue_run(); }
	if ($now === 'before') { pg_sms_code_send_queued((int) db_value('SELECT id FROM sms_outbox')); }
	$answer = $answers ? array_shift($answers) : 'sent';
	if ($answer === 'throws') { throw new RuntimeException('provider'); }
	return array('ok' => ($answer === 'sent'), 'id' => 'x', 'code' => '', 'error' => ($answer === 'sent') ? '' : $answer, 'retry' => ($answer === 'later'), 'uncertain' => ($answer === 'uncertain'));
}

// The real functions, gathered and compiled once.
$source = '';
foreach (array(
	'includes/fn/mail_queue.php' => array('pg_mail_backoff'),
	'includes/fn/sms.php' => array('pg_sms_http_limits', 'pg_sms_enqueue', 'pg_sms_queue_row', 'pg_sms_queue_outcome', 'pg_sms_queue_lanes', 'pg_sms_queue_marketing_per_pass', 'pg_sms_queue_pass_lanes', 'pg_sms_queue_next_id', 'pg_sms_queue_sent_kept', 'pg_sms_queue_send_row', 'pg_sms_queue_run'),
	'includes/fn/sms_codes.php' => array('pg_sms_code_purposes', 'pg_sms_code_lifetime', 'pg_sms_code_new', 'pg_sms_code_hash', 'pg_sms_code_keep', 'pg_sms_code_queue_options', 'pg_sms_code_event', 'pg_sms_code_on', 'pg_sms_code_masked', 'pg_sms_code_limits', 'pg_sms_code_throttled', 'pg_sms_code_wait_limits', 'pg_sms_code_after_answer', 'pg_sms_code_send_queued', 'pg_sms_code_send'),
) as $file => $names) {
	$text = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file));
	foreach ($names as $name) {
		if (preg_match('/^function ' . $name . '\(.*?^}/ms', $text, $match)) { $source .= $match[0] . "\n"; }
	}
}
eval(strtr($source, array('mysqli_affected_rows(db::$con)' => 't_affected()', 'mysqli_insert_id(db::$con)' => 't_insert_id()')));

$folder = sys_get_temp_dir() . '/pgsess' . bin2hex(random_bytes(6));
mkdir($folder);
session_save_path($folder);
ini_set('session.use_cookies', '0');
ini_set('session.cache_limiter', '');
session_start();

$out['send'] = pg_sms_code_send('cod', 'order:12', '905321234567');
$out['before'] = db_item('SELECT * FROM sms_outbox');
if ($job === 'before') { pg_sms_queue_run(); }

// Runs after what the code left for the end of the request.
register_shutdown_function(function () {
	global $case, $out, $folder;
	$out['limits_after'] = pg_sms_http_limits();
	$out['row'] = db_item('SELECT * FROM sms_outbox');
	if (isset($case['then'])) {
		if ($case['then'] !== '') { db($case['then']); }
		pg_sms_queue_run();
		$out['later'] = db_item('SELECT * FROM sms_outbox');
	}
	array_map('unlink', glob($folder . '/*'));
	rmdir($folder);
	echo json_encode($out);
});
PHP
	);
}
